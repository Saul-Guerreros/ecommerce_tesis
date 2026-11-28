<?php

namespace App\Http\Resources\Venta;

use App\Models\Venta\CtaCobrar;
use App\Models\Venta\Recibo;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Una cuota del cronograma, vista por el administrador.
 *
 * Diferencia con MiCuotaResource (la vista del cliente): acá interesa el
 * documento (qué recibo la cubre y en qué estado está) y la habilitación
 * de los botones del panel, no el "qué puedo hacer" del cliente.
 *
 * @mixin \App\Models\Venta\CtaCobrar
 */
class CtaCobrarResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $recibo = $this->relationLoaded('reciboVigente')
            ? $this->reciboVigente
            : $this->reciboVigente()->first();

        return [
            'cco_id'  => (int) $this->cco_id,
            'numero'  => (int) $this->cco_nrocuo,
            'emision' => $this->cco_femisi?->format('Y-m-d'),

            'vencimiento' => $this->cco_vencim?->format('Y-m-d'),
            'importe'     => round((float) $this->cco_monto, 2),
            'saldo'       => round((float) $this->cco_saldo, 2),

            // Composición como texto plano ("A + B"). Queda como respaldo
            // de la columna Productos: si el desglose no se pudo
            // reconstruir, al menos se ve de qué está hecha la cuota.
            'composicion' => $this->cco_compos,

            /**
             * Desglose por producto de ESTA cuota. Lo inyecta el
             * controlador con ComposicionCuotaService, igual que en la
             * pantalla del cliente: se recalcula desde el detalle
             * congelado de la solicitud en vez de persistirse, porque es
             * información derivada y el dato que manda sobre la deuda
             * sigue siendo cco_monto.
             */
            'productos' => $this->productos_cuota ?? [],

            'estado'      => $this->cco_estado,
            'vencida'     => $this->estaVencida(),
            'fecha_cobro' => $this->cco_feccob?->format('Y-m-d'),

            // Documento que la cubre: emitido (cobro pendiente) o cobrado.
            'recibo' => $recibo
                ? [
                    'rec_id'       => (int) $recibo->rec_id,
                    'numero'       => $recibo->rec_numero,
                    'estado'       => $recibo->rec_estado,
                    'estado_label' => $recibo->descripcionEstado(),
                    'emitido'      => $recibo->rec_estado === Recibo::ESTADO_EMITIDO,
                ]
                : null,

            /**
             * Elegible para entrar en un recibo nuevo. El orden
             * consecutivo no se resuelve acá (depende del conjunto, no de
             * la fila): lo aplica la pantalla al seleccionar y lo vuelve a
             * validar CtaCobrarService.
             */
            'puede_cobrar' => $this->cco_estado === CtaCobrar::ESTADO_PENDIENTE
                && $recibo === null,
        ];
    }
}