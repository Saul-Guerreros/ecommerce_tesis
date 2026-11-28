<?php

namespace App\Http\Resources\Venta;

use App\Models\Pedido\EstadoPago;
use App\Models\Venta\CuotaPagoMedio;
use App\Models\Venta\Recibo;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * El pago que el cliente declaró desde "Mis Cuotas", visto por el admin.
 *
 * Es la cabecera de la tarjeta Comprobante: cuánto declaró, sobre qué
 * cuotas y con cuántos medios. Los contadores (comprobantes sin validar,
 * cheques por recibir) son los que explican por qué [Generar Recibo]
 * todavía está deshabilitado.
 *
 * Declarar NO salda nada: el hecho es el recibo.
 *
 * @mixin \App\Models\Venta\CuotaPago
 */
class DeclaracionCuotaResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $this->resource->loadMissing([
            'estadoPago', 'metodoPago', 'detalle.cuota',
            'medios.metodoPago', 'medios.estadoPago', 'medios.motivoRechazo',
            'medios.comprobante.usuarioValidador.persona',
            'medios.cheque.usuarioReceptor.persona', 'medios.cheque.motivoRechazo',
            'medios.verificadoPor.persona',
        ]);

        $medios = $this->medios;

        // Una sola consulta para toda la declaración: cada medio la recibe
        // por constructor en vez de preguntarla por su cuenta.
        $reciboAbierto = Recibo::where('rec_cpaid', $this->cpa_id)->vigente()->exists();

        $pendientes = $medios->filter(
            fn (CuotaPagoMedio $m) => (bool) $m->metodoPago?->mpa_requcom
                && !$m->comprobante?->ccm_verifi
                && !$m->fueRechazado()
        );

        $cheques = $medios->filter(fn (CuotaPagoMedio $m) => $m->cheque !== null);

        return [
            'cpa_id' => (int) $this->cpa_id,
            'monto'  => round((float) $this->cpa_monto, 2),

            'estado' => [
                'codigo'      => $this->estadoPago?->epa_codigo,
                'descripcion' => $this->estadoPago?->epa_descri,
            ],

            'declarado' => $this->cpa_creado?->format('d/m/Y H:i'),

            // Con pago dividido no hay "un" método: manda la lista de medios.
            'dividido' => $medios->count() > 1,
            'cantidad' => $medios->count(),
            'metodo'   => $this->metodoPago?->mpa_descri,

            // Contadores que justifican el estado de los botones.
            'comprobantes_pendientes' => $pendientes->count(),
            'cheques_total'           => $cheques->count(),
            'cheques_recibidos'       => $cheques->filter(
                fn (CuotaPagoMedio $m) => (bool) $m->cheque?->fueRecibido()
            )->count(),
            'rechazados' => $medios->filter(
                fn (CuotaPagoMedio $m) => $m->fueRechazado()
            )->count(),

            // Qué cuotas cubre. Es el conjunto exacto que tiene que llevar
            // el recibo: emitirlo por un subconjunto dejaría la declaración
            // a medio confirmar.
            'cuotas' => $this->detalle->map(fn ($linea) => [
                'cco_id'  => (int) $linea->cpd_ccoid,
                'numero'  => (int) ($linea->cuota?->cco_nrocuo ?? 0),
                'importe' => round((float) $linea->cpd_monto, 2),
            ])->sortBy('numero')->values(),

            'medios' => $medios
                ->map(fn (CuotaPagoMedio $m) => (new CuotaMedioAdminResource($m, $reciboAbierto))
                    ->toArray($request))
                ->values(),

            // La evidencia está lista: lo que habilita [Generar Recibo].
            'evidencia_lista' => $this->estadoPago?->epa_codigo !== EstadoPago::RECHAZADO
                && $pendientes->isEmpty()
                && $cheques->every(fn (CuotaPagoMedio $m) => (bool) $m->cheque?->fueRecibido()),
        ];
    }
}