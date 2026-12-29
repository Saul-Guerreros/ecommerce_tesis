<?php

namespace App\Services\Imagen;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Convierte las imágenes subidas a WebP con un ancho máximo y genera una
 * variante chica para listados (tarjetas, menús).
 *
 * Convención de nombres, en el disco "public":
 *   productos/abc.webp        imagen principal (máx. 1600 px de ancho)
 *   productos/abc-w480.webp   variante para tarjetas
 *
 * La ruta guardada en la base sigue siendo la principal, así que todo el
 * código existente que arma la URL con asset('storage/'.$ruta) sigue
 * funcionando. Las tarjetas piden la variante con url($ruta, 480).
 *
 * Si GD no puede leer el archivo (GIF animado, SVG, formato raro), se guarda
 * el original sin tocar: nunca se rechaza una subida por no poder optimizarla.
 */
class OptimizadorImagen
{
    /** Perfiles por carpeta: ancho máximo de la principal y anchos de variantes. */
    public const PERFILES = [
        'productos'  => ['max' => 1600, 'variantes' => [480]],
        'categorias' => ['max' => 800,  'variantes' => [160]],
        'sliders'    => ['max' => 1920, 'variantes' => [960]],
        'nosotros'   => ['max' => 1600, 'variantes' => []],
        'avatars'    => ['max' => 400,  'variantes' => []],
    ];

    private const CALIDAD = 82;
    private const DISCO = 'public';
    private const MIMES_OPTIMIZABLES = ['image/jpeg', 'image/png', 'image/webp'];

    /**
     * Guarda el archivo subido en $carpeta y devuelve la ruta relativa
     * (lo mismo que devolvía $archivo->store($carpeta, 'public')).
     */
    public function guardar(UploadedFile $archivo, string $carpeta): string
    {
        if (in_array($archivo->getMimeType(), self::MIMES_OPTIMIZABLES, true)) {
            $ruta = $this->convertir(
                (string) file_get_contents($archivo->getRealPath()),
                $carpeta,
                Str::random(40)
            );

            if ($ruta !== null) {
                return $ruta;
            }
        }

        return $archivo->store($carpeta, self::DISCO);
    }

    /**
     * Convierte una imagen que ya está en el disco (para el comando
     * imagenes:optimizar). Devuelve la nueva ruta o null si no se pudo.
     */
    public function convertirExistente(string $ruta, string $carpeta): ?string
    {
        $disco = Storage::disk(self::DISCO);
        if (! $disco->exists($ruta)) {
            return null;
        }

        $nombre = pathinfo($ruta, PATHINFO_FILENAME);

        return $this->convertir((string) $disco->get($ruta), $carpeta, $nombre);
    }

    /**
     * URL pública de la imagen. Con $ancho, devuelve la variante si existe
     * (imágenes subidas antes de este cambio y no convertidas: la original).
     */
    public static function url(?string $ruta, ?int $ancho = null): ?string
    {
        $ruta = self::normalizar($ruta);
        if ($ruta === null) {
            return null;
        }

        if (str_starts_with($ruta, 'http')) {
            return $ruta;
        }

        if ($ancho !== null) {
            $variante = self::rutaVariante($ruta, $ancho);
            if (Storage::disk(self::DISCO)->exists($variante)) {
                $ruta = $variante;
            }
        }

        return asset('storage/' . $ruta);
    }

    /** Borra la imagen y todas sus variantes. */
    public static function eliminar(?string $ruta): void
    {
        $ruta = self::normalizar($ruta);
        if ($ruta === null) {
            return;
        }

        $disco = Storage::disk(self::DISCO);
        $carpeta = self::carpetaDe($ruta);
        $variantes = array_map(
            fn (int $ancho) => self::rutaVariante($ruta, $ancho),
            self::PERFILES[$carpeta]['variantes'] ?? []
        );

        $disco->delete(array_merge([$ruta], $variantes));
    }

    public static function rutaVariante(string $ruta, int $ancho): string
    {
        $info = pathinfo($ruta);
        $dir = ($info['dirname'] ?? '.') === '.' ? '' : $info['dirname'] . '/';

        return $dir . $info['filename'] . '-w' . $ancho . '.webp';
    }

    /** img_url no es homogéneo: puede venir con "/storage/" o "storage/" adelante. */
    public static function normalizar(?string $ruta): ?string
    {
        if ($ruta === null || trim($ruta) === '') {
            return null;
        }

        return preg_replace('#^/?storage/#', '', ltrim($ruta));
    }

    private static function carpetaDe(string $ruta): string
    {
        return explode('/', $ruta)[0];
    }

    private function convertir(string $bytes, string $carpeta, string $nombre): ?string
    {
        $perfil = self::PERFILES[$carpeta] ?? ['max' => 1600, 'variantes' => []];

        $imagen = @imagecreatefromstring($bytes);
        if ($imagen === false) {
            return null;
        }

        try {
            $imagen = $this->corregirOrientacion($imagen, $bytes);

            $ruta = $carpeta . '/' . $nombre . '.webp';
            if (! $this->escribirWebp($imagen, $perfil['max'], $ruta)) {
                return null;
            }

            foreach ($perfil['variantes'] as $ancho) {
                $this->escribirWebp($imagen, $ancho, self::rutaVariante($ruta, $ancho));
            }

            return $ruta;
        } catch (\Throwable $e) {
            Log::warning('No se pudo optimizar una imagen; se guarda la original.', [
                'carpeta' => $carpeta,
                'error' => $e->getMessage(),
            ]);

            return null;
        } finally {
            imagedestroy($imagen);
        }
    }

    private function escribirWebp(\GdImage $origen, int $anchoMax, string $ruta): bool
    {
        $ancho = imagesx($origen);
        $alto = imagesy($origen);

        $destino = $origen;
        if ($ancho > $anchoMax) {
            $nuevoAlto = (int) round($alto * $anchoMax / $ancho);
            $destino = imagecreatetruecolor($anchoMax, $nuevoAlto);
            // Conserva la transparencia de los PNG.
            imagealphablending($destino, false);
            imagesavealpha($destino, true);
            imagecopyresampled($destino, $origen, 0, 0, 0, 0, $anchoMax, $nuevoAlto, $ancho, $alto);
        } elseif (! imageistruecolor($destino)) {
            imagepalettetotruecolor($destino);
        }

        ob_start();
        $ok = imagewebp($destino, null, self::CALIDAD);
        $contenido = (string) ob_get_clean();

        if ($destino !== $origen) {
            imagedestroy($destino);
        }

        return $ok && $contenido !== '' && Storage::disk(self::DISCO)->put($ruta, $contenido);
    }

    /** Las fotos de celular traen la rotación en EXIF; GD no la aplica sola. */
    private function corregirOrientacion(\GdImage $imagen, string $bytes): \GdImage
    {
        if (! function_exists('exif_read_data') || ! str_starts_with($bytes, "\xFF\xD8")) {
            return $imagen;
        }

        $exif = @exif_read_data('data://image/jpeg;base64,' . base64_encode($bytes));
        $grados = match ((int) ($exif['Orientation'] ?? 1)) {
            3 => 180,
            6 => -90,
            8 => 90,
            default => 0,
        };

        if ($grados === 0) {
            return $imagen;
        }

        $rotada = imagerotate($imagen, $grados, 0);
        if ($rotada === false) {
            return $imagen;
        }

        imagedestroy($imagen);

        return $rotada;
    }
}
