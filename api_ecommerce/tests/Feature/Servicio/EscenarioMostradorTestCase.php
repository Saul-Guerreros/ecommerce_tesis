<?php

namespace Tests\Feature\Servicio;

use App\Models\Cliente;
use App\Models\Compras\TipoComprobante;
use App\Models\Configuracion\Timbrado;
use App\Models\Venta\AperturaCaja;
use App\Models\Venta\Caja;
use App\Models\Persona;
use App\Models\Rol;
use App\Models\Servicio\EstadoServicio;
use App\Models\Servicio\ServicioPago;
use App\Models\Servicio\SolicitudServicio;
use App\Models\TipoCliente;
use App\Models\TipoDocumento;
use App\Models\Usuario;
use App\Models\Venta\Recibo;
use App\Services\Servicio\TecnicoService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * Escenario compartido por los tests del mostrador de servicio técnico:
 * un servicio LISTO por Gs. 60.000 con un cliente de alta rápida, la
 * factura electrónica simulada con Http::fake() y atajos HTTP para emitir
 * y cobrar.
 *
 * Corre contra la base del .env (migrada y con los seeders de catálogos,
 * un administrador y un timbrado vigente), dentro de una transacción que se
 * revierte al final.
 */
abstract class EscenarioMostradorTestCase extends TestCase
{
    use DatabaseTransactions;

    /** La caja física se abre sola al elegir la sucursal (los tests de caja lo apagan). */
    protected bool $abrirCajaAlElegirSucursal = true;

    /** Cuerpos enviados a POST /facturas. */
    protected array $payloads = [];
    protected bool $rechazarFe = false;

    protected function setUp(): void
    {
        parent::setUp();

        // El mostrador no recibe equipos los domingos: sin esto la suite
        // falla cada domingo. Se corre en el día hábil siguiente, a media mañana.
        if (now()->isSunday()) {
            $this->travelTo(now()->addDay()->setTime(10, 0));
        }

        Storage::fake('public');
        Storage::fake('local');
        $this->withoutMiddleware(\Illuminate\Routing\Middleware\ThrottleRequests::class);

        config(['facturacion.activa' => true, 'facturacion.url' => 'https://facturacion.test.invalid/api']);

        Http::fake(function ($request) {
            if ($request->method() === 'POST' && str_ends_with($request->url(), '/facturas')) {
                $this->payloads[] = $request->data();

                return $this->rechazarFe
                    ? Http::response(['estado' => 'RECHAZADO', 'mensaje' => 'TEST: el documento no cumple el formato.'], 422)
                    : Http::response([
                        'estado'   => 'APROBADO',
                        'cdc'      => str_pad((string) random_int(1, 999999), 44, '0', STR_PAD_LEFT),
                        'xml'      => base64_encode('<rDE/>'),
                        'pdf'      => base64_encode('%PDF-TEST'),
                        'ambiente' => 'test',
                    ], 201);
            }

            return Http::response(null, 204);
        });

        if (!$this->admin()) {
            $this->markTestSkipped('No hay un usuario Administrador: corré los seeders.');
        }
    }

    // ---------- Escenario ----------

    /** Servicio de mostrador LISTO por Gs. 60.000, con un cliente de alta rápida. */
    protected function servicioListo(string $tipoDoc = 'CI', string $documento = '', array $persona = []): SolicitudServicio
    {
        $admin = $this->admin();
        $cfg   = $this->como($admin)->getJson('/api/admin/servicios/solicitudes/mostrador/config')->assertOk()->json();
        $cfg   = $cfg['data'] ?? $cfg;
        $suc   = $this->sucursalFacturable($cfg['sucursales'] ?? []);

        $cliente = $this->como($admin)->postJson('/api/admin/servicios/solicitudes/mostrador/clientes', $persona + [
            'per_tpdid'  => TipoDocumento::where('tpd_codigo', $tipoDoc)->value('tpd_id'),
            'per_cedula' => $documento ?: (string) random_int(3000000, 5999999),
            'per_nombr1' => 'MANUAL-Mostrador',
            'per_apell1' => 'Prueba',
            'celular'    => '0981' . random_int(100000, 999999),
        ])->assertSuccessful();

        $tecnico = $this->tecnico($suc);

        $r = $this->como($admin)->post('/api/admin/servicios/solicitudes/mostrador', [
            'sse_cliid' => $cliente->json('data.cli_id'), 'sse_sucid' => $suc, 'sse_garant' => false,
            'sse_tdiid' => $cfg['tipos_dispositivo'][0]['tdi_id'], 'sse_marca' => 'TEST', 'sse_modelo' => 'TEST-1',
            'sse_proble' => 'TEST: no enciende al presionar el botón', 'rse_tecid' => $tecnico->usu_id,
            'rse_estfis' => 'TEST: buen estado', 'fotos' => [UploadedFile::fake()->image('ingreso.jpg')],
            'acepta_condiciones' => '1',
        ], ['Accept' => 'application/json'])->assertSuccessful();

        $s = SolicitudServicio::findOrFail($r->json('data.sse_id'));

        // Atajo: el ciclo técnico (diagnóstico, presupuesto, reparación) no es
        // lo que se prueba. Una línea de envío equivale al total del servicio.
        $s->update([
            'sse_cosenv' => 60000,
            'sse_total'  => 60000,
            'sse_etsid'  => EstadoServicio::where('ets_codigo', EstadoServicio::LISTA)->value('ets_id'),
        ]);

        return $s->fresh();
    }

    protected function tecnico(int $sucId): Usuario
    {
        $rol = Rol::firstOrCreate(['rol_descri' => TecnicoService::ROL]);

        $persona = Persona::create([
            'per_tpdid'  => TipoDocumento::where('tpd_codigo', 'CI')->value('tpd_id'),
            'per_nombr1' => 'TEST', 'per_apell1' => 'Tecnico',
            'per_cedula' => (string) random_int(6000000, 6999999), 'per_estado' => 1,
        ]);

        $usuario = Usuario::create([
            'usu_perid'  => $persona->per_id,
            'usu_rolid'  => $rol->rol_id,
            'usu_login'  => 'test-tecnico-' . uniqid() . '@test.invalid',
            'usu_passwd' => bcrypt('secret123'),
            'usu_estado' => Usuario::ESTADO_ACTIVO,
        ]);

        DB::table('usuario_sucursal')->insert(['uss_usuid' => $usuario->usu_id, 'uss_sucid' => $sucId, 'uss_estado' => 1]);

        return $usuario;
    }

    // ---------- Atajos HTTP ----------

    /** Emite la factura y, si falla, muestra el mensaje de la API (no solo el código). */
    protected function emitir(SolicitudServicio $s, string $medio): void
    {
        $this->conMensaje($this->generar($s, $medio), 'generar factura');
    }

    protected function conMensaje($r, string $paso): void
    {
        $this->assertTrue(
            $r->isSuccessful(),
            "{$paso} respondió HTTP {$r->status()}: " . ($r->json('message') ?? $r->getContent()),
        );
    }

    /**
     * Sucursal de mostrador que puede emitir: mismas condiciones que
     * NumeracionVentaService::tomarNumero y FacturaServicioService::resolverCaja
     * (timbrado de factura activo, vigente, con rango y empresa, y una caja
     * activa en su punto de expedición). Si no hay ninguna, el test se omite
     * explicando qué falta, en lugar de fallar con un 409.
     */
    protected function sucursalFacturable(array $sucursales): int
    {
        if (!$sucursales) {
            $this->markTestSkipped('El administrador no tiene sucursales de mostrador.');
        }

        $tipo = TipoComprobante::where('tco_codigo', TipoComprobante::CODIGO_FACTURA)->where('tco_estado', 1)->first();
        if (!$tipo) {
            $this->markTestSkipped('No hay un tipo de comprobante FACTURA activo.');
        }

        $hoy      = now()->toDateString();
        $motivos  = [];

        foreach ($sucursales as $suc) {
            $id = (int) $suc['suc_id'];
            // tomarNumero usa el PRIMER timbrado activo por punto de expedición.
            $tim = Timbrado::where('tim_sucid', $id)->where('tim_tcoid', $tipo->tco_id)
                ->where('tim_estado', 1)->orderBy('tim_puntexp')->first();

            $falta = match (true) {
                !$tim                                        => 'sin timbrado de factura activo',
                $tim->tim_fechin->toDateString() > $hoy      => "timbrado {$tim->tim_numero} aún no vigente",
                $tim->tim_fechfn->toDateString() < $hoy      => "timbrado {$tim->tim_numero} vencido",
                $tim->tim_nroact >= $tim->tim_nrofin         => "timbrado {$tim->tim_numero} sin numeración",
                !$tim->empresa                               => "timbrado {$tim->tim_numero} sin empresa",
                !Caja::where('caj_sucid', $id)->where('caj_puntexp', $tim->tim_puntexp)->where('caj_estado', 1)->exists()
                                                             => "sin caja activa en el punto {$tim->tim_puntexp}",
                default                                      => null,
            };

            if ($falta === null) {
                // Gestión de caja: sin turno abierto el cobro presencial se rechaza.
                if ($this->abrirCajaAlElegirSucursal) {
                    $this->abrirCaja($id);
                }

                return $id;
            }
            $motivos[] = ($suc['suc_nombre'] ?? "#{$id}") . ": {$falta}";
        }

        $this->markTestSkipped('Ninguna sucursal de mostrador puede emitir facturas → ' . implode('; ', $motivos));
    }

    /** Abre (o reutiliza) un turno de la caja física de la sucursal para el administrador. */
    protected function abrirCaja(int $sucId): void
    {
        $admin = $this->admin();

        if (AperturaCaja::abierta()->where('ape_usuid', $admin->usu_id)->where('ape_auto', false)->exists()) {
            return;
        }

        $caja = Caja::where('caj_sucid', $sucId)->where('caj_tipo', Caja::TIPO_FISICA)->where('caj_estado', 1)
            ->whereDoesntHave('aperturas', fn ($q) => $q->where('ape_estado', AperturaCaja::ABIERTA))
            ->first();

        if (!$caja) {
            $this->markTestSkipped("La sucursal #{$sucId} no tiene una caja física libre: corré las migraciones.");
        }

        $this->conMensaje($this->como($admin)->postJson('/api/admin/caja/abrir', [
            'caja_id' => $caja->caj_id, 'monto_inicial' => 0, 'observacion' => 'TEST',
        ]), 'abrir caja');
    }

    protected function generar(SolicitudServicio $s, string $medio)
    {
        return $this->como($this->admin())->postJson($this->url($s, '/factura/generar'), [
            'pagos' => [['mpa_codigo' => $medio, 'monto' => 60000]],
        ]);
    }

    protected function cobrar(SolicitudServicio $s, array $datos = [])
    {
        return $this->como($this->admin())->postJson(
            $this->url($s, '/pagos/' . $this->pagoId($s) . '/cobrar'),
            $datos + ['monto_verificado' => 60000],
        );
    }

    protected function pagoId(SolicitudServicio $s): int
    {
        return (int) ServicioPago::where('spa_sseid', $s->sse_id)->value('spa_id');
    }

    protected function url(SolicitudServicio $s, string $ruta = ''): string
    {
        return "/api/admin/servicios/cobros/{$s->sse_id}{$ruta}";
    }

    protected function admin(): ?Usuario
    {
        return Usuario::whereHas('rol', fn ($q) => $q->where('rol_descri', 'Administrador'))->first();
    }

    protected function como(Usuario $u): static
    {
        return $this->withHeader('Authorization', 'Bearer ' . auth('api')->login($u));
    }
}
