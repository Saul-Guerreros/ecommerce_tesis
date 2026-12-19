<?php

namespace Tests\Unit\Venta;

use App\Models\Pedido\MetodoPago;
use App\Models\Servicio\ServicioPago;
use App\Models\Venta\Recibo;
use App\Services\Venta\CajaService;
use PHPUnit\Framework\TestCase;

/**
 * ¿A qué caja entra cada cobro? Física (turno del cajero, exige caja
 * abierta) o virtual (turno automático del día). Sin base de datos.
 */
class ReglaCajaTest extends TestCase
{
    public function test_efectivo_y_cheque_siempre_son_presenciales(): void
    {
        $this->assertTrue(CajaService::presencialPedido($this->metodo('CONTRAENTREGA')));
        $this->assertTrue(CajaService::presencialPedido($this->metodo('CHEQUE')));
        $this->assertTrue(CajaService::presencialPedido($this->metodo('OTRO', efectivo: true)));
    }

    public function test_pago_web_de_pedido_va_a_la_caja_virtual(): void
    {
        $this->assertFalse(CajaService::presencialPedido($this->metodo('TRANSFERENCIA')));
        $this->assertFalse(CajaService::presencialPedido($this->metodo('BILLETERA_MOVIL')));
        $this->assertFalse(CajaService::presencialPedido(null));
    }

    public function test_servicio_de_mostrador_es_presencial_aunque_pague_por_transferencia(): void
    {
        $mostrador = new ServicioPago(['spa_canal' => ServicioPago::CANAL_MOSTRADOR]);
        $web       = new ServicioPago(['spa_canal' => 'WEB']);

        $this->assertTrue(CajaService::presencialServicio($mostrador, $this->metodo('TRANSFERENCIA')));
        $this->assertFalse(CajaService::presencialServicio($web, $this->metodo('TRANSFERENCIA')));
        $this->assertTrue(CajaService::presencialServicio($web, $this->metodo('CONTRAENTREGA')));
    }

    public function test_cuota_sin_declaracion_web_se_cobro_en_el_local(): void
    {
        $enLocal = new Recibo(['rec_cpaid' => null]);
        $web     = new Recibo(['rec_cpaid' => 10]);

        $this->assertTrue(CajaService::presencialCuota($enLocal, $this->metodo('TRANSFERENCIA')));
        $this->assertFalse(CajaService::presencialCuota($web, $this->metodo('TRANSFERENCIA')));
        $this->assertTrue(CajaService::presencialCuota($web, $this->metodo('CHEQUE')));
    }

    private function metodo(string $codigo, bool $efectivo = false): MetodoPago
    {
        $m = new MetodoPago();
        $m->mpa_codigo = $codigo;
        $m->mpa_efectv = $efectivo;

        return $m;
    }
}
