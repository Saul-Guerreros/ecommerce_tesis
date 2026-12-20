<?php

namespace Tests\Feature\Servicio;

use App\Models\Persona;
use App\Models\Rol;
use App\Models\TipoDocumento;
use App\Models\Usuario;
use App\Models\Venta\AperturaCaja;
use App\Models\Venta\Caja;
use App\Models\Venta\CierreCaja;
use App\Models\Venta\Denominacion;
use App\Models\Venta\Recibo;
use App\Services\Venta\CajaService;

/**
 * Gestión básica de caja (RF-035) sobre el cobro de un servicio técnico
 * de mostrador: apertura, registro automático del cobro, arqueo y cierre.
 *
 * Mismo escenario que CobroMostradorTest (base del .env, transacción que
 * se revierte, factura electrónica simulada), pero la caja NO se abre sola:
 * cada caso decide si la abre.
 *
 *   php artisan test --filter=CajaServicioTest
 */
class CajaServicioTest extends EscenarioMostradorTestCase
{
    protected bool $abrirCajaAlElegirSucursal = false;

    public function test_cobro_presencial_sin_caja_abierta_se_rechaza(): void
    {
        $s = $this->servicioListo();
        $this->emitir($s, 'CONTRAENTREGA');

        $this->cobrar($s, ['monto_recibido' => 60000])
            ->assertStatus(422)
            ->assertJsonValidationErrors('caja');

        $this->assertFalse(Recibo::where('rec_spaid', $this->pagoId($s))->activo()->exists(), 'sin turno no hay cobro');
    }

    public function test_efectivo_entra_al_turno_y_suma_al_esperado(): void
    {
        $s        = $this->servicioListo();
        $apertura = $this->abrir($s->sse_sucid, 50000);
        $this->emitir($s, 'CONTRAENTREGA');

        $this->cobrar($s, ['monto_recibido' => 60000])->assertOk();

        $recibo = Recibo::where('rec_spaid', $this->pagoId($s))->activo()->firstOrFail();
        $this->assertSame($apertura['ape_id'], $recibo->rec_apeid);

        $resumen = $this->estado()['apertura']['resumen'];
        $this->assertEquals(60000, $resumen['efectivo_cobrado']);
        $this->assertEquals(110000, $resumen['efectivo_esperado']);
        $this->assertEquals(0, $resumen['otros_medios']);
    }

    public function test_transferencia_de_mostrador_no_suma_al_efectivo(): void
    {
        $s = $this->servicioListo();
        $this->abrir($s->sse_sucid, 20000);
        $this->emitir($s, 'TRANSFERENCIA');

        $this->cobrar($s, ['nro_transaccion' => 'TEST-TRX-CAJA', 'banco' => 'TEST Banco'])->assertOk();

        $resumen = $this->estado()['apertura']['resumen'];
        $this->assertEquals(20000, $resumen['efectivo_esperado']);
        $this->assertEquals(60000, $resumen['otros_medios']);
    }

    public function test_caja_de_otra_sucursal_no_recibe_el_cobro(): void
    {
        $s    = $this->servicioListo();
        $otra = Caja::where('caj_tipo', Caja::TIPO_FISICA)->where('caj_estado', 1)
            ->where('caj_sucid', '!=', $s->sse_sucid)->first();

        if (!$otra) {
            $this->markTestSkipped('Hace falta una segunda sucursal con caja física.');
        }

        $this->postAdmin('/api/admin/caja/abrir', ['caja_id' => $otra->caj_id, 'monto_inicial' => 0])->assertCreated();
        $this->emitir($s, 'CONTRAENTREGA');

        $this->cobrar($s, ['monto_recibido' => 60000])->assertStatus(422)->assertJsonValidationErrors('caja');
    }

    public function test_no_se_abren_dos_turnos_ni_la_caja_virtual(): void
    {
        $s = $this->servicioListo();
        $this->abrir($s->sse_sucid, 0);

        $otra = Caja::where('caj_tipo', Caja::TIPO_FISICA)->where('caj_estado', 1)
            ->whereDoesntHave('aperturas', fn ($q) => $q->where('ape_estado', AperturaCaja::ABIERTA))->first();

        if ($otra) {
            $this->postAdmin('/api/admin/caja/abrir', ['caja_id' => $otra->caj_id, 'monto_inicial' => 0])
                ->assertStatus(422)->assertJsonValidationErrors('caja_id');
        }

        $virtual = Caja::where('caj_tipo', Caja::TIPO_VIRTUAL)->firstOrFail();
        $this->postAdmin('/api/admin/caja/abrir', ['caja_id' => $virtual->caj_id, 'monto_inicial' => 0])
            ->assertStatus(422)->assertJsonValidationErrors('caja_id');
    }

    public function test_cierre_con_diferencia_exige_observacion_y_bloquea_nuevos_cobros(): void
    {
        $s        = $this->servicioListo();
        $apertura = $this->abrir($s->sse_sucid, 0);
        $this->emitir($s, 'CONTRAENTREGA');
        $this->cobrar($s, ['monto_recibido' => 60000])->assertOk();

        $url = "/api/admin/caja/aperturas/{$apertura['ape_id']}/cerrar";

        $this->postAdmin($url, ['monto_contado' => 50000])
            ->assertStatus(422)->assertJsonValidationErrors('observacion');

        $this->postAdmin($url, ['monto_contado' => 50000, 'observacion' => 'MANUAL- faltante de prueba'])
            ->assertOk()->assertJsonPath('message', 'Caja cerrada con faltante de Gs. 10.000.');

        $cierre = CierreCaja::where('cie_apeid', $apertura['ape_id'])->firstOrFail();
        $this->assertEquals(60000, $cierre->cie_monsis);
        $this->assertEquals(-10000, $cierre->cie_difere);
        $this->assertNull($this->estado()['apertura'], 'el turno quedó cerrado');

        // Un segundo cobro presencial ya no tiene turno.
        $otro = $this->servicioListo();
        $this->emitir($otro, 'CONTRAENTREGA');
        $this->cobrar($otro, ['monto_recibido' => 60000])->assertStatus(422)->assertJsonValidationErrors('caja');
    }

    public function test_arqueo_por_denominaciones(): void
    {
        $s        = $this->servicioListo();
        $apertura = $this->abrir($s->sse_sucid, 0);
        $this->emitir($s, 'CONTRAENTREGA');
        $this->cobrar($s, ['monto_recibido' => 60000])->assertOk();

        $den = fn (int $valor) => Denominacion::where('den_moneda', 'PYG')->where('den_valor', $valor)->value('den_id');

        $this->postAdmin("/api/admin/caja/aperturas/{$apertura['ape_id']}/arqueo", [
            'denominaciones' => [
                ['den_id' => $den(50000), 'cantidad' => 1],
                ['den_id' => $den(10000), 'cantidad' => 1],
            ],
        ])->assertCreated()->assertJsonPath('message', 'Arqueo registrado: el efectivo coincide.');

        // El arqueo parcial no cierra el turno.
        $this->assertSame('ABIERTA', $this->estado()['apertura']['estado']);
    }

    public function test_anular_un_cobro_despues_del_cierre_no_altera_el_cierre(): void
    {
        $s        = $this->servicioListo();
        $apertura = $this->abrir($s->sse_sucid, 0);
        $this->emitir($s, 'CONTRAENTREGA');
        $this->cobrar($s, ['monto_recibido' => 60000])->assertOk();

        $this->postAdmin("/api/admin/caja/aperturas/{$apertura['ape_id']}/cerrar", ['monto_contado' => 60000])->assertOk();

        $recibo = Recibo::where('rec_spaid', $this->pagoId($s))->activo()->firstOrFail();
        $this->como($this->admin())
            ->patchJson($this->url($s, "/cobros/{$recibo->rec_id}/anular"), ['motivo' => 'MANUAL- anulación de prueba'])
            ->assertOk();

        $this->assertEquals(60000, CierreCaja::where('cie_apeid', $apertura['ape_id'])->value('cie_monsis'));

        $detalle = $this->como($this->admin())->getJson("/api/admin/caja/aperturas/{$apertura['ape_id']}")->assertOk()->json('data');
        $this->assertTrue($detalle['recibos'][0]['anulado_post_cierre']);

        // El resumen de un turno cerrado es el del cierre: coincide con lo guardado.
        $this->assertTrue($detalle['resumen']['al_cierre']);
        $this->assertEquals(60000, $detalle['resumen']['efectivo_cobrado']);
        $this->assertEquals(60000, $detalle['resumen']['efectivo_esperado']);
        $this->assertEquals(['cantidad' => 1, 'total' => 60000], $detalle['resumen']['anulados_post_cierre']);
        $this->assertEquals(0, $detalle['resumen']['anulados']['cantidad']);

        $fila = collect($this->como($this->admin())->getJson('/api/admin/caja/aperturas')->assertOk()->json('data'))
            ->firstWhere('ape_id', $apertura['ape_id']);
        $this->assertEquals(60000, $fila['total_cobrado']);
    }

    public function test_solo_quien_abrio_o_un_administrador_cierra_el_turno(): void
    {
        $s        = $this->servicioListo();
        $apertura = $this->abrir($s->sse_sucid, 0);
        $vendedor = $this->vendedor();

        $this->como($vendedor)->getJson('/api/admin/caja/estado')->assertOk();

        $this->como($vendedor)
            ->postJson("/api/admin/caja/aperturas/{$apertura['ape_id']}/cerrar", ['monto_contado' => 0])
            ->assertStatus(422)->assertJsonValidationErrors('caja');
    }

    public function test_la_caja_virtual_se_abre_por_dia_y_cierra_la_anterior(): void
    {
        $virtual = Caja::where('caj_tipo', Caja::TIPO_VIRTUAL)->where('caj_estado', 1)->firstOrFail();
        AperturaCaja::where('ape_cajid', $virtual->caj_id)->abierta()->get()
            ->each(fn ($a) => app(CajaService::class)->cerrarAutomatica($a));

        $ayer = AperturaCaja::create([
            'ape_cajid' => $virtual->caj_id, 'ape_sucid' => $virtual->caj_sucid, 'ape_auto' => true,
            'ape_fecha' => now()->subDay()->toDateString(), 'ape_monini' => 0, 'ape_estado' => AperturaCaja::ABIERTA,
        ]);

        $servicio = app(CajaService::class);
        $hoy      = $servicio->aperturaVirtualDelDia($virtual);

        $this->assertNotSame($ayer->ape_id, $hoy->ape_id);
        $this->assertSame(AperturaCaja::CERRADA, $ayer->fresh()->ape_estado);
        $this->assertTrue((bool) CierreCaja::where('cie_apeid', $ayer->ape_id)->value('cie_auto'));
        $this->assertSame($hoy->ape_id, $servicio->aperturaVirtualDelDia($virtual)->ape_id, 'un turno por día');
    }

    // ---------- Atajos ----------

    /** Abre la caja física de la sucursal para el administrador y devuelve el turno. */
    private function abrir(int $sucId, int $fondo): array
    {
        $caja = Caja::where('caj_sucid', $sucId)->where('caj_tipo', Caja::TIPO_FISICA)->where('caj_estado', 1)->first();

        if (!$caja) {
            $this->markTestSkipped("La sucursal #{$sucId} no tiene caja física: corré las migraciones.");
        }

        return $this->postAdmin('/api/admin/caja/abrir', [
            'caja_id' => $caja->caj_id, 'monto_inicial' => $fondo, 'observacion' => 'MANUAL- apertura de prueba',
        ])->assertCreated()->json('data');
    }

    private function estado(): array
    {
        return $this->como($this->admin())->getJson('/api/admin/caja/estado')->assertOk()->json('data');
    }

    private function postAdmin(string $url, array $datos)
    {
        return $this->como($this->admin())->postJson($url, $datos);
    }

    private function vendedor(): Usuario
    {
        $rol = Rol::where('rol_descri', 'Vendedor')->first();

        if (!$rol) {
            $this->markTestSkipped('No existe el rol Vendedor.');
        }

        $persona = Persona::create([
            'per_tpdid'  => TipoDocumento::where('tpd_codigo', 'CI')->value('tpd_id'),
            'per_nombr1' => 'MANUAL-Vendedor', 'per_apell1' => 'Caja',
            'per_cedula' => (string) random_int(7000000, 7999999), 'per_estado' => 1,
        ]);

        return Usuario::create([
            'usu_perid'  => $persona->per_id,
            'usu_rolid'  => $rol->rol_id,
            'usu_login'  => 'test-vendedor-' . uniqid() . '@test.invalid',
            'usu_passwd' => bcrypt('secret123'),
            'usu_estado' => Usuario::ESTADO_ACTIVO,
        ]);
    }
}
