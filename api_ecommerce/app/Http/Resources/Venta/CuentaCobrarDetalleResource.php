<?php

namespace App\Http\Resources\Venta;

use App\Models\Venta\CtaCobrar;
use App\Models\Venta\CuotaPago;
use App\Models\Venta\Recibo;
use App\Models\Venta\VentaCab;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Pantalla de gestión de una cuenta a cobrar. Espejo de
 * PedidoDetalleResource: todas las acciones (validar, rechazar, emitir,
 * cobrar, anular) devuelven este mismo payload, así la pantalla se
 * refresca con la respuesta en lugar de volver a pedir el detalle. Evita
 * un segundo request y, sobre todo, evita que la pantalla quede un
 * instante mostrando datos viejos.
 *
 * Las cuatro tarjetas del instructivo leen de acá:
 *   resumen     -> cabecera
 *   declaracion -> tarjeta Comprobante (y Recepción de Cheque)
 *   recibo      -> tarjeta Recibo y tarjeta Pago
 *   cuotas      -> cronograma
 *
 * @mixin \App\Models\Venta\VentaCab
 */
class CuentaCobrarDetalleResource extends JsonResource
{
    /**
     * @param  array{cuotas_sugeridas: int[], puede_generar_recibo: bool, motivo_recibo: ?string}  $operacion
     */
    public function __construct(
        VentaCab $factura,
        private ?CuotaPago $declaracion,
        private ?Recibo $recibo,
        private array $operacion,
        private float $deudaCliente,
    ) {
        parent::__construct($factura);
    }

    public function toArray(Request $request): array
    {
        $cuotas     = $this->cuotas;
        $pendientes = $cuotas->where('cco_estado', CtaCobrar::ESTADO_PENDIENTE);
        $cobradas   = $cuotas->where('cco_estado', CtaCobrar::ESTADO_COBRADA);
        $vencidas   = $pendientes->filter(fn (CtaCobrar $c) => $c->estaVencida());

        return [
            'ven_id' => (int) $this->ven_id,

            // ---------- Cabecera: resumen de la cuenta ----------
            'resumen' => [
                'cliente' => [
                'cli_id' => (int) $this->ven_cliid,
                'nombre' => $this->nombreCliente(),
                'doc'    => $this->documentoCliente(),
            ],

                'factura' => [
                    'numero' => $this->ven_nrodoc,
                    'fecha'  => $this->ven_fchaem?->format('Y-m-d'),
                    'estado' => (int) $this->ven_estado,
                ],

                'estado_general' => $this->estadoGeneral($pendientes, $vencidas),

                // Total financiado = lo que se facturó a crédito.
                'total_financiado' => round((float) $this->ven_total, 2),
                'saldo_pendiente'  => round((float) $pendientes->sum('cco_saldo'), 2),

                'cuotas_pagadas' => $cobradas->count(),
                'cuotas_total'   => $cuotas->count(),
                'cuotas_vencidas' => $vencidas->count(),

                // Deuda del cliente en TODAS sus facturas, no sólo en ésta:
                // quien atiende el mostrador necesita verlo sin sumar filas.
                'deuda_cliente' => round($this->deudaCliente, 2),
            ],

            // ---------- Cronograma ----------
            'cuotas' => CtaCobrarResource::collection(
                $cuotas->sortBy('cco_nrocuo')->values()
            ),

            // ---------- Lo que declaró el cliente ----------
            'declaracion' => $this->declaracion
                ? (new DeclaracionCuotaResource($this->declaracion))->toArray($request)
                : null,

            // ---------- Documento de la operación ----------
            'recibo' => $this->recibo
                ? (new ReciboCuotaResource($this->recibo))->toArray($request)
                : null,

            // ---------- Habilitación del flujo ----------
            'operacion' => [
                // Cuotas que entran en el recibo a emitir: las que declaró
                // el cliente, o la próxima pendiente en el cobro de mostrador.
                'cuotas_sugeridas'     => $this->operacion['cuotas_sugeridas'],
                'puede_generar_recibo' => $this->operacion['puede_generar_recibo'],

                // Por qué [Generar Recibo] está deshabilitado. Se explica
                // para que el admin no quede mirando un botón gris.
                'motivo_recibo' => $this->operacion['motivo_recibo'],
            ],
        ];
    }

    /**
     * Estado general de la cuenta. No sale de una columna: se deriva de
     * las cuotas, que son las que dicen si hay deuda y si está vencida.
     */
    private function estadoGeneral($pendientes, $vencidas): array
    {
        if ((int) $this->ven_estado === VentaCab::ESTADO_ANULADA) {
            return ['codigo' => 'ANULADA', 'descripcion' => 'Factura anulada'];
        }

        if ($pendientes->isEmpty()) {
            return ['codigo' => 'CANCELADA', 'descripcion' => 'Cancelada'];
        }

        if ($vencidas->isNotEmpty()) {
            return [
                'codigo'      => 'VENCIDA',
                'descripcion' => $vencidas->count() === 1
                    ? '1 cuota vencida'
                    : "{$vencidas->count()} cuotas vencidas",
            ];
        }

        return ['codigo' => 'AL_DIA', 'descripcion' => 'Al día'];
    }

        /** Razón social congelada en la factura; si no está, el nombre de la persona. */
    private function nombreCliente(): ?string
    {
        if (!empty($this->ven_cli_razon)) {
            return $this->ven_cli_razon;
        }

        $persona = $this->cliente?->persona;
        if (!$persona) {
            return null;
        }

        $nombre = trim(implode(' ', array_filter([
            $persona->per_nombr1,
            $persona->per_nombr2,
            $persona->per_apell1,
            $persona->per_apell2,
        ])));

        return $nombre !== '' ? $nombre : null;
    }

    /** Documento congelado en la factura; si no está, RUC y luego cédula. */
    private function documentoCliente(): ?string
    {
        return $this->ven_cli_doc
            ?: ($this->cliente?->cli_ruc ?: $this->cliente?->persona?->per_cedula);
    }
}