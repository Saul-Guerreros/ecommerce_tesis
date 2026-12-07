<?php

namespace App\Http\Resources\Pedido;

use App\Models\Pedido\EstadoPago;
use App\Models\Pedido\EstadoPedido;
use App\Models\Pedido\PedidoHistorialEstado;

/**
 * Historial de cambios del pedido (CP-016a / CP-016b).
 *
 * pedido_historial_estado ya registraba cada cambio (estado nuevo, fecha,
 * usuario responsable y comentario) pero ningún resource lo exponía, así
 * que ni el panel ni la tienda podían mostrarlo.
 *
 *  - Panel: todos los movimientos, con el usuario responsable y el
 *    comentario.
 *  - Tienda: solo los cambios de estado del pedido y del pago, sin
 *    usuario ni comentario interno.
 */
trait DescribeHistorial
{
    private const TIPOS_VISIBLES_CLIENTE = ['PEDIDO', 'PAGO'];

    protected function armarHistorial(bool $paraCliente): array
    {
        $estadosPedido = EstadoPedido::pluck('est_descri', 'est_id');
        $estadosPago   = EstadoPago::pluck('epa_descri', 'epa_id');

        $historial = $this->relationLoaded('historial')
            ? $this->historial
            : $this->historial()->with('usuario.persona')->get();

        return $historial
            ->when($paraCliente, fn ($c) => $c->whereIn('peh_tipo', self::TIPOS_VISIBLES_CLIENTE))
            ->sortBy([['peh_fecha', 'asc'], ['peh_id', 'asc']])
            ->map(function (PedidoHistorialEstado $h) use ($paraCliente, $estadosPedido, $estadosPago) {
                $estado = match ($h->peh_tipo) {
                    'PEDIDO' => $estadosPedido[$h->peh_estid] ?? null,
                    'PAGO'   => $estadosPago[$h->peh_estid] ?? null,
                    default  => null,
                };

                $fila = [
                    'fecha'  => $h->peh_fecha ? \Illuminate\Support\Carbon::parse($h->peh_fecha)->toIso8601String() : null,
                    'tipo'   => $h->peh_tipo,
                    'estado' => $estado,
                ];

                if ($paraCliente) {
                    return $fila;
                }

                return $fila + [
                    'usuario'    => $h->usuario?->persona?->nombre_completo
                        ?? $h->usuario?->usu_login
                        ?? 'Sistema',
                    'comentario' => $h->peh_coment,
                ];
            })
            ->values()
            ->all();
    }
}
