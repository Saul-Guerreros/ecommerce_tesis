<?php

namespace Tests\Feature\Servicio;

use App\Models\Cliente;
use App\Models\Compras\TipoComprobante;
use App\Models\Configuracion\Timbrado;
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
 * Cobro de un servicio técnico ingresado en el mostrador, con un cliente
 * SIN cuenta web (alta rápida).
 *
 * Corre contra la base del .env (migrada y con los seeders de catálogos,
 * un administrador y un timbrado vigente), dentro de una transacción que se
 * revierte al final. La API de facturación está simulada con Http::fake():
 * no sale ninguna petición real.
 *
 *   php artisan test --filter=CobroMostradorTest
 */
class CobroMostradorTest extends TestCase
{
    use DatabaseTransactions;

    /** Cuerpos enviados a POST /facturas. */
    private array $payloads = [];
    private bool $rechazarFe = false;

    protected function setUp(): void
    {
        parent::setUp();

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

    // ---------- Casos ----------

    public function test_efectivo_genera_factura_y_cobra_sin_error(): void
    {
        $s = $this->servicioListo();

        $this->emitir($s, 'CONTRAENTREGA');

        $this->cobrar($s, ['monto_recibido' => 100000])->assertOk();

        $recibo = Recibo::where('rec_spaid', $this->pagoId($s))->firstOrFail();
        $this->assertNotNull($recibo->rec_feccob, 'ck_rec_cobrado: el cobro registra su fecha');
        $this->assertSame('CONFIRMADO', $s->fresh('estadoPago')->estadoPago->epa_codigo);
    }

    public function test_transferencia_de_mostrador_no_exige_comprobante(): void
    {
        $s = $this->servicioListo();

        $this->emitir($s, 'TRANSFERENCIA');

        // Sin N° de transferencia: se pide la referencia, no un comprobante.
        $this->cobrar($s)->assertStatus(422)->assertJsonValidationErrors('nro_transaccion');

        $this->cobrar($s, ['nro_transaccion' => 'TEST-TRX-0001', 'banco' => 'TEST Banco'])->assertOk();
    }

    public function test_cobrar_y_entregar_en_un_paso(): void
    {
        $s = $this->servicioListo();
        $this->emitir($s, 'CONTRAENTREGA');

        $this->como($this->admin())->postJson($this->url($s, '/cobrar-entregar'), [
            'modalidad' => 'retiro',
            'ese_sucid' => $s->sse_sucid,
            'receptor'  => 'titular',
            'cobro'     => ['monto_recibido' => 60000],
        ])->assertSuccessful();

        $this->assertSame('CONFIRMADO', $s->fresh('estadoPago')->estadoPago->epa_codigo);
    }

    public function test_factura_rechazada_se_anula_y_reemite_sin_duplicar_pagos(): void
    {
        $s = $this->servicioListo();

        $this->rechazarFe = true;
        $this->emitir($s, 'CONTRAENTREGA');
        $this->cobrar($s, ['monto_recibido' => 60000])->assertStatus(422);

        $this->como($this->admin())->postJson($this->url($s, '/factura/anular'), ['motivo' => 'TEST rechazada'])->assertOk();

        // Los medios ya declarados se conservan: el saldo queda en cero.
        $acciones = $this->como($this->admin())->getJson($this->url($s))->assertOk()->json('data.acciones');
        $this->assertTrue($acciones['generar_factura']);
        $this->assertSame(0, (int) $acciones['saldo_por_declarar']);

        $this->rechazarFe = false;
        $this->conMensaje($this->como($this->admin())->postJson($this->url($s, '/factura/generar'), []), 'reemitir factura');

        $this->assertSame(1, ServicioPago::where('spa_sseid', $s->sse_id)->count());
        $this->cobrar($s, ['monto_recibido' => 60000])->assertOk();
    }

    public function test_pasaporte_viaja_con_su_tipo_y_numero(): void
    {
        $s = $this->servicioListo('PAS', 'TEST-ab 123456', ['correo' => 'test-pasaporte@test.invalid']);

        // Lo mismo que hace el panel: guarda los datos fiscales y después emite.
        $opciones = $this->como($this->admin())->getJson($this->url($s, '/facturacion'))->assertOk()->json('data');
        $this->assertSame('PAS', $opciones['titular']['documento']);
        $this->como($this->admin())->putJson($this->url($s, '/facturacion'), [
            'tipo_documento' => 'CI', 'recibe' => 'CORREO',
        ])->assertSuccessful();

        $this->emitir($s, 'CONTRAENTREGA');

        $cliente = end($this->payloads)['cliente'];
        $this->assertSame(config('facturacion.tipo_pasaporte'), $cliente['tipo']);
        $this->assertSame('TESTAB123456', $cliente['documento']);
        // Cliente sin cuenta web: el correo sale de su contacto.
        $this->assertSame('test-pasaporte@test.invalid', $cliente['email']);
    }

    public function test_nombre_sin_segundo_nombre_no_deja_espacios_dobles(): void
    {
        $s = $this->servicioListo('CI', '', ['per_nombr2' => '', 'per_apell2' => null]);

        $this->emitir($s, 'CONTRAENTREGA');

        $nombre = end($this->payloads)['cliente']['nombre'];
        $this->assertSame('MANUAL-Mostrador Prueba', $nombre);
        $this->assertStringNotContainsString('  ', $s->cliente->persona->nombre_completo);
    }

    // ---------- Escenario ----------

    /** Servicio de mostrador LISTO por Gs. 60.000, con un cliente de alta rápida. */
    private function servicioListo(string $tipoDoc = 'CI', string $documento = '', array $persona = []): SolicitudServicio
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

    private function tecnico(int $sucId): Usuario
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
    private function emitir(SolicitudServicio $s, string $medio): void
    {
        $this->conMensaje($this->generar($s, $medio), 'generar factura');
    }

    private function conMensaje($r, string $paso): void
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
    private function sucursalFacturable(array $sucursales): int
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
                return $id;
            }
            $motivos[] = ($suc['suc_nombre'] ?? "#{$id}") . ": {$falta}";
        }

        $this->markTestSkipped('Ninguna sucursal de mostrador puede emitir facturas → ' . implode('; ', $motivos));
    }

    private function generar(SolicitudServicio $s, string $medio)
    {
        return $this->como($this->admin())->postJson($this->url($s, '/factura/generar'), [
            'pagos' => [['mpa_codigo' => $medio, 'monto' => 60000]],
        ]);
    }

    private function cobrar(SolicitudServicio $s, array $datos = [])
    {
        return $this->como($this->admin())->postJson(
            $this->url($s, '/pagos/' . $this->pagoId($s) . '/cobrar'),
            $datos + ['monto_verificado' => 60000],
        );
    }

    private function pagoId(SolicitudServicio $s): int
    {
        return (int) ServicioPago::where('spa_sseid', $s->sse_id)->value('spa_id');
    }

    private function url(SolicitudServicio $s, string $ruta = ''): string
    {
        return "/api/admin/servicios/cobros/{$s->sse_id}{$ruta}";
    }

    private function admin(): ?Usuario
    {
        return Usuario::whereHas('rol', fn ($q) => $q->where('rol_descri', 'Administrador'))->first();
    }

    private function como(Usuario $u): static
    {
        return $this->withHeader('Authorization', 'Bearer ' . auth('api')->login($u));
    }
}
