<?php

namespace Tests\Feature\Seguridad;

use Illuminate\Routing\Route;
use Illuminate\Support\Facades\Route as Router;
use Tests\TestCase;

/**
 * Control de acceso declarado en las rutas (no toca la base).
 *
 * Revisa la tabla de rutas registrada para que no vuelvan los huecos
 * encontrados en las pruebas de permisos:
 *  - escrituras públicas (categorías y marcas se podían modificar sin sesión);
 *  - rutas del panel protegidas solo con 'dashboard.ver', que tienen TODOS
 *    los roles (el técnico podía editar roles, productos o timbrados);
 *  - recibos descargables por cualquier usuario con sesión.
 *
 *   php artisan test --filter=RutasProtegidasTest
 */
class RutasProtegidasTest extends TestCase
{
    /** Escrituras sin sesión permitidas a propósito (tienda pública y login). */
    private const ESCRITURAS_PUBLICAS = [
        'api/tienda/actividad/vista',
        'api/tienda/carrito/previsualizar',
        'api/tienda/chat/mensajes',
        'api/tienda/favoritos/previsualizar',
    ];

    /** Rutas del panel que cualquier usuario con sesión puede usar. */
    private const SOLO_SESION = [
        'api/admin/perfil',
        'api/admin/perfil/password',
    ];

    public function test_ninguna_escritura_de_la_api_queda_sin_sesion(): void
    {
        $abiertas = $this->rutas()
            ->filter(fn (Route $r) => str_starts_with($r->uri(), 'api/'))
            ->filter(fn (Route $r) => !str_starts_with($r->uri(), 'api/auth/'))
            ->filter(fn (Route $r) => $this->esEscritura($r))
            ->reject(fn (Route $r) => in_array($r->uri(), self::ESCRITURAS_PUBLICAS, true))
            ->reject(fn (Route $r) => $this->tieneSesion($r))
            ->map(fn (Route $r) => $this->etiqueta($r))
            ->values()
            ->all();

        $this->assertSame([], $abiertas, 'Escrituras sin auth:api: ' . implode(', ', $abiertas));
    }

    public function test_toda_ruta_del_panel_exige_sesion_y_un_permiso(): void
    {
        $sinPermiso = $this->rutasDelPanel()
            ->reject(fn (Route $r) => in_array($r->uri(), self::SOLO_SESION, true))
            ->filter(fn (Route $r) => !$this->tieneSesion($r) || $this->permisos($r) === [])
            ->map(fn (Route $r) => $this->etiqueta($r))
            ->values()
            ->all();

        $this->assertSame([], $sinPermiso, 'Rutas del panel sin permiso: ' . implode(', ', $sinPermiso));
    }

    public function test_dashboard_ver_solo_alcanza_para_listas_desplegables(): void
    {
        // 'dashboard.ver' lo tienen todos los roles: solo puede ser el ÚNICO
        // permiso de un GET de catálogo (select/config) o de menús.
        $indebidas = $this->rutasDelPanel()
            ->filter(fn (Route $r) => $this->permisos($r) !== [])
            ->filter(fn (Route $r) => collect($this->permisos($r))->every(fn ($g) => $g === ['dashboard.ver']))
            ->reject(fn (Route $r) => !$this->esEscritura($r)
                && (preg_match('#/(select|config)$#', $r->uri()) || $r->uri() === 'api/admin/ecommerce/menus'))
            ->map(fn (Route $r) => $this->etiqueta($r))
            ->values()
            ->all();

        $this->assertSame([], $indebidas, "Rutas que solo piden 'dashboard.ver': " . implode(', ', $indebidas));
    }

    public function test_recibos_exigen_permiso_de_cuentas_a_cobrar(): void
    {
        foreach (['api/admin/cuentas-por-cobrar/recibos/{recibo}/pdf', 'api/admin/cuentas-por-cobrar/recibos/{recibo}/reenviar'] as $uri) {
            $ruta = $this->rutas()->first(fn (Route $r) => $r->uri() === $uri);

            $this->assertNotNull($ruta, "No existe la ruta {$uri}");
            $this->assertTrue(
                collect($this->permisos($ruta))->flatten()->contains(fn ($p) => str_starts_with($p, 'cuentas-por-cobrar.')),
                "{$uri} tiene que exigir un permiso de Cuentas a cobrar."
            );
        }
    }

    // ------------------------------------------------------------ helpers

    private function rutas()
    {
        return collect(Router::getRoutes()->getRoutes());
    }

    private function rutasDelPanel()
    {
        return $this->rutas()->filter(fn (Route $r) => str_starts_with($r->uri(), 'api/admin/'));
    }

    private function esEscritura(Route $r): bool
    {
        return array_intersect($r->methods(), ['POST', 'PUT', 'PATCH', 'DELETE']) !== [];
    }

    private function tieneSesion(Route $r): bool
    {
        return collect($r->gatherMiddleware())->contains(fn ($m) => is_string($m) && str_starts_with($m, 'auth:api'));
    }

    /** @return array<int, array<int, string>> un grupo por middleware 'permiso' (se exigen todos; dentro, alcanza uno) */
    private function permisos(Route $r): array
    {
        return collect($r->gatherMiddleware())
            ->filter(fn ($m) => is_string($m) && str_starts_with($m, 'permiso:'))
            ->map(fn ($m) => explode(',', substr($m, strlen('permiso:'))))
            ->values()
            ->all();
    }

    private function etiqueta(Route $r): string
    {
        return implode('|', array_diff($r->methods(), ['HEAD'])) . ' ' . $r->uri();
    }
}
