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
class CobroMostradorTest extends EscenarioMostradorTestCase
{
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
}
