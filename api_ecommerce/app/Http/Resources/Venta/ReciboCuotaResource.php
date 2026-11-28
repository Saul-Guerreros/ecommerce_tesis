<?php

namespace App\Http\Resources\Venta;

use App\Http\Resources\Concerns\NombreUsuario;
use App\Models\Venta\Recibo;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * El recibo de la operación en curso: la tarjeta Recibo y la tarjeta Pago
 * leen de acá.
 *
 * Tres estados y un botón por estado:
 *   EMITIDO -> habilita [Registrar cobro] en la tarjeta Pago
 *   ACTIVO  -> ya cobrado; sólo queda [Anular recibo]
 *   ANULADO -> histórico, sin acciones
 *
 * @mixin \App\Models\Venta\Recibo
 */
class ReciboCuotaResource extends JsonResource
{
    use NombreUsuario;

    public function toArray(Request $request): array
    {
        $this->resource->loadMissing([
            'metodoPago', 'detalle.cuota', 'usuario.persona', 'anuladoPor.persona', 'cobradoPor.persona'
        ]);

        return [
            'rec_id' => (int) $this->rec_id,
            'numero' => $this->rec_numero,
            'monto'  => round((float) $this->rec_monto, 2),

            'estado'       => $this->rec_estado,
            'estado_label' => $this->descripcionEstado(),

            // Cuotas que cubre el documento. Se escriben al emitirlo, no al
            // cobrarlo: el recibo dice desde el minuto cero qué salda.
            'cuotas' => $this->detalle->map(fn ($linea) => [
                'cco_id'  => (int) $linea->rdt_ccoid,
                'numero'  => (int) ($linea->cuota?->cco_nrocuo ?? 0),
                'importe' => round((float) $linea->rdt_monto, 2),
            ])->sortBy('numero')->values(),

            // ---------- Emisión ----------
            'emision' => [
                'por'   => $this->nombreUsuario($this->usuario),
                'fecha' => $this->rec_creado?->format('d/m/Y H:i'),
            ],

            // ---------- Cobro registrado ----------
            'cobro' => $this->estaActivo()
                ? [
                    'metodo'          => $this->metodoPago?->mpa_descri,
                    'nro_transaccion' => $this->rec_nrotrx,
                    'banco'           => $this->rec_banco,
                    'fecha'           => $this->rec_fecha?->format('d/m/Y'),
                    'observacion'     => $this->rec_observ,
                    'por'             => $this->cobradoPor ? $this->nombreUsuario($this->cobradoPor) : null,
                    'registrado'      => $this->rec_feccob?->format('d/m/Y H:i'),
                ]
                : null,

            // ---------- Anulación ----------
            'anulacion' => $this->estaAnulado()
                ? [
                    'motivo' => $this->rec_motanu,
                    'por'    => $this->nombreUsuario($this->anuladoPor),
                    'fecha'  => $this->rec_fecanu?->format('d/m/Y H:i'),
                ]
                : null,

            // ---------- Envío al cliente ----------
            'correo' => $this->rec_correo_enviado !== null
                ? [
                    'enviado' => (bool) $this->rec_correo_enviado,
                    'detalle' => $this->rec_correo_detalle,
                    'fecha'   => $this->rec_correo_fecha?->format('d/m/Y H:i'),
                ]
                : null,

            'puede_reenviar' => $this->esDeCuotas() && !$this->estaAnulado(),

            // La regla real vive en CtaCobrarService; acá se repite para
            // que la pantalla sepa qué habilitar.
            'puede_cobrar' => $this->rec_estado === Recibo::ESTADO_EMITIDO,
            'puede_anular' => in_array(
                $this->rec_estado,
                [Recibo::ESTADO_EMITIDO, Recibo::ESTADO_ACTIVO],
                true,
            ),
        ];
    }
}