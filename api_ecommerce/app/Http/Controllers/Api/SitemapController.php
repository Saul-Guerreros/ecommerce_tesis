<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\PublicacionWeb;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Cache;

/**
 * GET /api/sitemap.xml — mapa del sitio para buscadores.
 *
 * La tienda es una SPA servida por nginx, así que el sitemap lo genera la API
 * con las publicaciones activas. robots.txt de la tienda lo declara con su URL
 * completa (Google acepta un sitemap en otra ruta si robots.txt lo nombra).
 * Se cachea 1 hora: los buscadores lo piden seguido y la consulta recorre
 * todo el catálogo.
 */
class SitemapController extends Controller
{
    private const MINUTOS_CACHE = 60;

    /** Páginas fijas de la tienda: [ruta, prioridad, frecuencia]. */
    private const PAGINAS = [
        ['', '1.0', 'daily'],
        ['productos-busqueda', '0.8', 'daily'],
        ['servicio-tecnico', '0.7', 'monthly'],
        ['sobre-nosotros', '0.5', 'monthly'],
        ['contacto', '0.5', 'monthly'],
        ['preguntas-frecuentes', '0.4', 'monthly'],
        ['como-comprar', '0.4', 'monthly'],
        ['garantia', '0.3', 'yearly'],
        ['terminos-y-condiciones', '0.2', 'yearly'],
        ['politica-de-privacidad', '0.2', 'yearly'],
    ];

    public function __invoke(): Response
    {
        $xml = Cache::remember('sitemap.xml', now()->addMinutes(self::MINUTOS_CACHE), fn () => $this->generar());

        return response($xml, 200, [
            'Content-Type' => 'application/xml; charset=UTF-8',
            'Cache-Control' => 'public, max-age=3600',
        ]);
    }

    private function generar(): string
    {
        $base = rtrim((string) config('servicio.url_tienda', config('app.url')), '/') . '/';
        $urls = [];

        foreach (self::PAGINAS as [$ruta, $prioridad, $frecuencia]) {
            $urls[] = $this->url($base . $ruta, null, $frecuencia, $prioridad);
        }

        // Categorías con al menos una publicación activa.
        PublicacionWeb::publicadas()
            ->whereNotNull('pub_catid')
            ->distinct()
            ->orderBy('pub_catid')
            ->pluck('pub_catid')
            ->each(function ($catId) use ($base, &$urls) {
                $urls[] = $this->url($base . 'productos-busqueda?categoria=' . $catId, null, 'weekly', '0.6');
            });

        PublicacionWeb::publicadas()
            ->whereNotNull('pub_slug')
            ->orderBy('pub_id')
            ->select(['pub_id', 'pub_slug', 'pub_actualizado'])
            ->each(function (PublicacionWeb $pub) use ($base, &$urls) {
                $urls[] = $this->url(
                    $base . 'producto/' . rawurlencode($pub->pub_slug),
                    $pub->pub_actualizado?->toDateString(),
                    'weekly',
                    '0.7'
                );
            });

        return '<?xml version="1.0" encoding="UTF-8"?>' . "\n"
            . '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">' . "\n"
            . implode("\n", $urls) . "\n"
            . '</urlset>' . "\n";
    }

    private function url(string $loc, ?string $fecha, string $frecuencia, string $prioridad): string
    {
        return '  <url><loc>' . htmlspecialchars($loc, ENT_XML1) . '</loc>'
            . ($fecha ? '<lastmod>' . $fecha . '</lastmod>' : '')
            . '<changefreq>' . $frecuencia . '</changefreq>'
            . '<priority>' . $prioridad . '</priority></url>';
    }
}
