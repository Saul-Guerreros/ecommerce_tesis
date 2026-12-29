<?php

namespace App\Console\Commands;

use App\Models\Categoria;
use App\Models\Configuracion\PaginaNosotros;
use App\Models\ImagenProducto;
use App\Models\Persona;
use App\Models\Slider;
use App\Services\Imagen\OptimizadorImagen;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Storage;

/**
 * Convierte a WebP (con variantes) las imágenes subidas antes de que existiera
 * OptimizadorImagen. Es idempotente: una imagen ya convertida y con sus
 * variantes se salta, así que se puede volver a correr sin riesgo.
 *
 *   php artisan imagenes:optimizar --dry-run      muestra qué haría
 *   php artisan imagenes:optimizar                convierte y borra los originales
 *   php artisan imagenes:optimizar --conservar    convierte y deja los originales
 */
class OptimizarImagenes extends Command
{
    protected $signature = 'imagenes:optimizar
        {--dry-run : Solo lista lo que se convertiría}
        {--conservar : No borra los archivos originales}';

    protected $description = 'Convierte las imágenes existentes a WebP y genera las variantes para listados';

    /** [modelo, columna, carpeta por defecto] */
    private const ORIGENES = [
        [ImagenProducto::class, 'img_url', 'productos'],
        [Categoria::class, 'cat_imagen', 'categorias'],
        [Slider::class, 'sld_imagen', 'sliders'],
        [PaginaNosotros::class, 'pno_imagen', 'nosotros'],
        [Persona::class, 'per_avatar', 'avatars'],
    ];

    public function handle(OptimizadorImagen $optimizador): int
    {
        $disco = Storage::disk('public');
        $simulado = (bool) $this->option('dry-run');
        $totales = ['convertidas' => 0, 'omitidas' => 0, 'fallidas' => 0, 'bytes_antes' => 0, 'bytes_despues' => 0];

        foreach (self::ORIGENES as [$modelo, $columna, $carpetaDefecto]) {
            $consulta = $modelo::query()->whereNotNull($columna)->where($columna, '<>', '');
            if (method_exists($modelo, 'bootSoftDeletes')) {
                $consulta->withTrashed();
            }

            $this->info("{$columna} ({$consulta->count()} registros)");

            $consulta->orderBy((new $modelo)->getKeyName())->each(function ($registro) use (
                $optimizador, $disco, $simulado, $columna, $carpetaDefecto, &$totales
            ) {
                $ruta = OptimizadorImagen::normalizar($registro->{$columna});
                $carpeta = array_key_exists(explode('/', $ruta)[0], OptimizadorImagen::PERFILES)
                    ? explode('/', $ruta)[0]
                    : $carpetaDefecto;

                if (str_starts_with($ruta, 'http') || ! $disco->exists($ruta) || $this->yaOptimizada($ruta, $carpeta)) {
                    $totales['omitidas']++;
                    return;
                }

                $antes = $disco->size($ruta);

                if ($simulado) {
                    $this->line("  convertiría {$ruta} (" . $this->kb($antes) . ')');
                    $totales['convertidas']++;
                    $totales['bytes_antes'] += $antes;
                    return;
                }

                $nueva = $optimizador->convertirExistente($ruta, $carpeta);
                if ($nueva === null) {
                    $this->warn("  no se pudo convertir {$ruta}");
                    $totales['fallidas']++;
                    return;
                }

                // toBase(): actualiza solo la columna, sin tocar timestamps.
                $registro->newQuery()->whereKey($registro->getKey())->toBase()->update([$columna => $nueva]);

                if ($nueva !== $ruta && ! $this->option('conservar')) {
                    $disco->delete($ruta);
                }

                $despues = $disco->size($nueva);
                $totales['convertidas']++;
                $totales['bytes_antes'] += $antes;
                $totales['bytes_despues'] += $despues;
                $this->line("  {$ruta} -> {$nueva} (" . $this->kb($antes) . ' -> ' . $this->kb($despues) . ')');
            });
        }

        $this->newLine();
        $this->table(['Convertidas', 'Omitidas', 'Fallidas', 'Antes', 'Después'], [[
            $totales['convertidas'],
            $totales['omitidas'],
            $totales['fallidas'],
            $this->kb($totales['bytes_antes']),
            $simulado ? '(simulado)' : $this->kb($totales['bytes_despues']),
        ]]);

        return $totales['fallidas'] > 0 ? self::FAILURE : self::SUCCESS;
    }

    private function yaOptimizada(string $ruta, string $carpeta): bool
    {
        if (! str_ends_with($ruta, '.webp')) {
            return false;
        }

        foreach (OptimizadorImagen::PERFILES[$carpeta]['variantes'] ?? [] as $ancho) {
            if (! Storage::disk('public')->exists(OptimizadorImagen::rutaVariante($ruta, $ancho))) {
                return false;
            }
        }

        return true;
    }

    private function kb(int $bytes): string
    {
        return number_format($bytes / 1024, 0, ',', '.') . ' KB';
    }
}
