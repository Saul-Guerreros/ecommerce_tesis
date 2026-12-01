<?php

namespace App\Services\Credito;

use App\Exceptions\EmisionFacturaException;
use App\Models\Credito\SolicitudCredito;
use App\Models\Venta\CtaCobrar;
use App\Models\Venta\VentaCab;

/**
 * Copia el cronograma aceptado de una solicitud de crédito a cta_cobrar,
 * en el momento en que se emite la factura a crédito.
 *
 * Lo usan las dos facturas a crédito del sistema:
 *   - VentaService         (pedido que nació de una solicitud de crédito)
 *   - FacturaServicioService (servicio técnico financiado)
 *
 * Es una COPIA, no una lectura por referencia: desde que la factura se
 * emite, el cronograma a cobrar es independiente de la solicitud. No hay
 * recálculo: importes y vencimientos son exactamente los que el cliente
 * aceptó.
 */
class CronogramaFacturaService
{
    public function generarCuotas(VentaCab $venta, SolicitudCredito $solicitud): void
    {
        $cronograma = $solicitud->cuotas()->get();

        if ($cronograma->isEmpty()) {
            throw new EmisionFacturaException(
                "La solicitud {$solicitud->scr_numero} no tiene cronograma: no se puede facturar a crédito."
            );
        }

        // La suma de las cuotas tiene que dar el total facturado. Si no da,
        // la factura y la deuda dirían cosas distintas: mejor no emitir.
        $sumaCuotas = round((float) $cronograma->sum('scc_import'), 2);
        $totalVenta = round((float) $venta->ven_total, 2);

        if (abs($sumaCuotas - $totalVenta) > 0.01) {
            throw new EmisionFacturaException(
                "El cronograma suma {$sumaCuotas} y la factura {$totalVenta}: no coinciden."
            );
        }

        // La emisión de la cuota es la fecha de la factura: antes de este
        // momento la deuda no existía.
        $emision = $venta->ven_fchaem;

        foreach ($cronograma as $cuota) {
            // ck_cco_vencim exige vencimiento >= emisión. Una cuota cuyo
            // vencimiento ya pasó (crédito aprobado hace tiempo, entrega
            // demorada) rompe esa regla: se corre al día de la emisión.
            $vencimiento = $cuota->scc_fecven->lt($emision) ? $emision : $cuota->scc_fecven;

            CtaCobrar::create([
                'cco_venid'  => $venta->ven_id,
                'cco_nrocuo' => $cuota->scc_numero,
                'cco_femisi' => $emision,
                'cco_vencim' => $vencimiento,
                'cco_monto'  => $cuota->scc_import,
                'cco_saldo'  => $cuota->scc_import,   // sin parciales: saldo = monto
                'cco_compos' => $cuota->scc_compos,
                'cco_estado' => CtaCobrar::ESTADO_PENDIENTE,
            ]);
        }
    }
}
