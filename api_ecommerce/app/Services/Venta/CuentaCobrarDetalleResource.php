<?php

namespace App\Http\Resources\Venta;

use App\Models\Venta\CtaCobrar;
use App\Models\Venta\CuotaPago;
use App\Models\Venta\Recibo;
use App\Models\Venta\VentaCab;
use App\Models\Venta\VentaFe;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Pantalla de gestión de una cuenta a cobrar. Espejo de
 * PedidoDetalleResource: todas las acciones (validar, rechazar, emitir,
 * cobrar, anular) devuelven este mismo payload, así la pantalla se
 * refresca con la respuesta en lugar de volver a pedir el detalle.
 *
 * Las tarjetas del instructivo leen de acá:
 *
 *   resumen     -> cabecera
 *   cliente     -> Datos del Cliente        (columna lateral)
 *   factura     -> Factura a crédito        (columna lateral)
 *   origen      -> Origen de la deuda       (columna lateral)
 *   historial   -> Historial / auditoría    (columna lateral)
 *   cuotas      -> Cronograma de cuotas     (principal)
 *   declaracion -> Comprobante y Recepción de Cheque
 *   recibo      -> Recibo y Pago
 *
 * @mixin \App\Models\Venta\VentaCab
 */
class CuentaCobrarDetalleResource extends JsonResource
{
    /**
     * @param  array{cuotas_sugeridas: int[], puede_generar_recibo: bool, motivo_recibo: ?string}  $operacion
     * @param  array<int, array<string, mixed>>  $historial
     */
    public function __construct(
        VentaCab $factura,
        private ?CuotaPago $declaracion,
        private ?Recibo $recibo,
        private array $operacion,
        private float $deudaCliente,
        private array $historial = [],
        private bool $pdfDisponible = false,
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
                    'nombre' => $this->ven_cli_razon,
                    'doc'    => $this->ven_cli_doc,
                ],

                'factura' => [
                    'numero' => $this->ven_nrodoc,
                    'fecha'  => $this->ven_fchaem?->format('Y-m-d'),
                    'estado' => (int) $this->ven_estado,
                ],

                'estado_general' => $this->estadoGeneral($pendientes, $vencidas),

                'total_financiado' => round((float) $this->ven_total, 2),
                'saldo_pendiente'  => round((float) $pendientes->sum('cco_saldo'), 2),

                'cuotas_pagadas'  => $cobradas->count(),
                'cuotas_total'    => $cuotas->count(),
                'cuotas_vencidas' => $vencidas->count(),

                // Deuda del cliente en TODAS sus facturas, no sólo en ésta.
                'deuda_cliente' => round($this->deudaCliente, 2),
            ],

            // ---------- Tarjeta Datos del Cliente ----------
            'cliente' => $this->armarCliente(),

            // ---------- Tarjeta Factura a crédito ----------
            'factura' => $this->armarFactura(),

            // ---------- Tarjeta Origen de la deuda ----------
            'origen' => $this->armarOrigen(),

            // ---------- Tarjeta Cronograma ----------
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

            // ---------- Tarjeta Historial ----------
            'historial' => $this->historial,

            // ---------- Habilitación del flujo ----------
            'operacion' => [
                'cuotas_sugeridas'     => $this->operacion['cuotas_sugeridas'],
                'puede_generar_recibo' => $this->operacion['puede_generar_recibo'],
                'motivo_recibo'        => $this->operacion['motivo_recibo'],
            ],
        ];
    }

    // ================================================================
    //  Tarjeta Datos del Cliente
    // ================================================================

    /**
     * Datos para contactar al cliente ante una mora.
     *
     * El teléfono y el correo se toman primero de la FACTURA, que es un
     * snapshot congelado de lo que el cliente declaró para esta compra.
     * Cuando su ficha actual tiene otro valor se devuelve además en
     * contacto_actual: para cobrar una mora importa el número que
     * atiende hoy, pero el del documento no se puede pisar.
     */
    private function armarCliente(): array
    {
        $cliente = $this->cliente;
        $persona = $cliente?->persona;

        $telDoc    = $this->ven_telefono;
        $correoDoc = $this->ven_email;

        $telFicha = $this->contacto($persona, ['CELULAR', 'TELEFONO']);
        $correoFicha = $this->contacto($persona, ['EMAIL', 'CORREO'])
            ?? $persona?->usuario?->usu_login;

        $distinto = ($telFicha && $telFicha !== $telDoc)
            || ($correoFicha && $correoFicha !== $correoDoc);

        return [
            'cli_id' => $cliente?->cli_id !== null ? (int) $cliente->cli_id : null,

            // La razón social de la factura es la que vale para el documento.
            'nombre' => $this->ven_razonsocial ?: $this->ven_cli_razon,

            'tipo_doc'  => $this->ven_ruc ? 'RUC' : 'C.I.',
            'documento' => $this->ven_ruc ?: ($this->ven_ci ?: $this->ven_cli_doc),

            'telefono' => $telDoc ?: $telFicha,
            'correo'   => $correoDoc ?: $correoFicha,

            'direccion' => $this->ven_direccion,
            'tipo'      => $cliente?->tipoCliente?->tpc_descri ?? 'Consumidor Final',

            // Sólo cuando aporta algo distinto de lo que ya se muestra.
            'contacto_actual' => $distinto
                ? ['telefono' => $telFicha, 'correo' => $correoFicha]
                : null,
        ];
    }

    private function contacto(mixed $persona, array $tipos): ?string
    {
        if (!$persona || !$persona->relationLoaded('contactos')) {
            return null;
        }

        return $persona->contactos
            ->whereIn('con_tipo', $tipos)
            ->sortBy(fn ($c) => array_search($c->con_tipo, $tipos, true))
            ->first()?->con_valor;
    }

    // ================================================================
    //  Tarjeta Factura a crédito
    // ================================================================

    /**
     * Cabecera fiscal. Sale toda de venta_cab: el timbrado, las bases
     * gravadas y el IVA se congelaron ahí al emitir, así que la tarjeta
     * no depende de que el timbrado siga vigente ni de que la
     * configuración de la empresa no haya cambiado desde entonces.
     */
    private function armarFactura(): array
    {
        $fe = $this->fe;

        return [
            'ven_id'    => (int) $this->ven_id,
            'numero'    => $this->ven_nrodoc,
            'fecha'     => $this->ven_fchaem?->format('d/m/Y'),
            'condicion' => 'Crédito',
            'cuotas'    => (int) $this->ven_cant_cuotas,

            'estado'       => (int) $this->ven_estado,
            'estado_label' => match ((int) $this->ven_estado) {
                VentaCab::ESTADO_COBRADA => 'Cobrada',
                VentaCab::ESTADO_ANULADA => 'Anulada',
                default                  => 'Emitida',
            },

            'timbrado' => [
                'numero'      => $this->ven_timbrado,
                'inicio'      => $this->ven_timb_inicio?->format('d/m/Y'),
                'vencimiento' => $this->ven_timb_venc?->format('d/m/Y'),

                // Vigencia AL DÍA DE HOY: sirve para avisar que el próximo
                // documento necesita timbrado nuevo. No invalida esta
                // factura, que se emitió dentro del plazo.
                'vigente' => $this->ven_timb_venc === null
                    || !$this->ven_timb_venc->isPast(),
            ],

            'totales' => [
                'exentas'  => round((float) $this->ven_exenta, 2),
                'grav5'    => round((float) $this->ven_grav5, 2),
                'grav10'   => round((float) $this->ven_grav10, 2),
                'subtotal' => round((float) $this->ven_subtotal, 2),
                'iva5'     => round((float) $this->ven_iva5, 2),
                'iva10'    => round((float) $this->ven_iva10, 2),
                'total_iva' => round((float) $this->ven_totiva, 2),
                'total'    => round((float) $this->ven_total, 2),
            ],

            // Estado de la declaración electrónica (SIFEN).
            'fe' => $fe
                ? [
                    'estado'       => (int) $fe->vfe_estado,
                    'estado_label' => match ((int) $fe->vfe_estado) {
                        VentaFe::ESTADO_ENVIADO   => 'Aprobada por la DNIT',
                        VentaFe::ESTADO_RECHAZADO => 'Rechazada por la DNIT',
                        default                   => 'Pendiente de envío',
                    },
                    'cdc'      => $fe->vfe_cdc,
                    'mensaje'  => $fe->vfe_mensaje,
                    'error'    => $fe->vfe_error,
                    'aprobado' => $fe->vfe_aprobado?->format('d/m/Y H:i'),
                    'correo_enviado'  => $fe->vfe_correo_enviado,
                    'correo_detalle'  => $fe->vfe_correo_detalle,
                ]
                : null,

            // [Ver Factura] se habilita sólo si el KuDE está en disco.
            // Lo resuelve el controlador: el resource no toca Storage.
            'pdf_disponible' => $this->pdfDisponible,
        ];
    }

    // ================================================================
    //  Tarjeta Origen de la deuda
    // ================================================================

    /**
     * De dónde salió esta cuenta: el pedido que la generó y la solicitud
     * de crédito que la aprobó. Son enlaces, no copias de datos: cada
     * pantalla es dueña de lo suyo.
     */
    private function armarOrigen(): array
    {
        $pedido    = $this->pedido;
        $solicitud = $pedido?->solicitudCredito;

        return [
            'pedido' => $pedido
                ? [
                    'ped_id' => (int) $pedido->ped_id,
                    'numero' => $pedido->ped_numero,
                    'creado' => $pedido->ped_creado?->format('d/m/Y H:i'),
                ]
                : null,

            'solicitud' => $solicitud
                ? [
                    'scr_id' => (int) $solicitud->scr_id,
                    'numero' => $solicitud->scr_numero,
                    'plazo'  => (int) $solicitud->scr_plazo,
                    'cuota_mensual' => $solicitud->scr_cuomen !== null
                        ? round((float) $solicitud->scr_cuomen, 2)
                        : null,
                ]
                : null,
        ];
    }

    // ================================================================
    //  Estado general
    // ================================================================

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
}