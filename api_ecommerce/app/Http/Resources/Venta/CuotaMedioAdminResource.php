<?php

namespace App\Http\Resources\Venta;

use App\Http\Resources\Concerns\NombreUsuario;
use App\Models\Pedido\EstadoPago;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Un medio de pago declarado, servido para las dos tarjetas que lo
 * muestran en la gestión de la cuenta:
 *
 *   - Comprobante        : el archivo que subió el cliente + su validación
 *   - Recepción de Cheque: el papel declarado + su recepción
 *
 * Espejo de PedidoPagoDetalleResource. Las banderas puede_* las calcula el
 * backend: la pantalla repite la regla, no la define. Si alguien llama la
 * API por fuera del panel, la que manda es CuotaVerificacionService.
 *
 * @mixin \App\Models\Venta\CuotaPagoMedio
 */
class CuotaMedioAdminResource extends JsonResource
{
    use NombreUsuario;

    /**
     * @param  mixed  $resource         el CuotaPagoMedio
     * @param  bool   $reciboAbierto    la declaración ya tiene recibo vivo
     *
     * Se recibe por constructor y no se consulta acá para no disparar una
     * query por medio: el dato es el mismo para toda la declaración.
     */
    public function __construct($resource, private bool $reciboAbierto = false)
    {
        parent::__construct($resource);
    }

    public function toArray(Request $request): array
    {
        $estado      = $this->estadoPago?->epa_codigo;
        $requcom     = (bool) $this->metodoPago?->mpa_requcom;
        $comprobante = $this->comprobante;
        $cheque      = $this->cheque;
        $validado    = (bool) $comprobante?->ccm_verifi;

        // Un recibo ya emitido congela la verificación: para rechazar hay
        // que anular el documento primero.
        $reciboAbierto = $this->reciboAbierto;

        $abierto = !in_array($estado, [EstadoPago::CONFIRMADO, EstadoPago::RECHAZADO], true);

        return [
            'cpm_id' => (int) $this->cpm_id,
            'orden'  => (int) $this->cpm_orden,

            'metodo' => [
                'mpa_id'  => $this->metodoPago?->mpa_id,
                'codigo'  => $this->metodoPago?->mpa_codigo,
                'descri'  => $this->metodoPago?->mpa_descri,
                'requcom' => $requcom,
            ],

            'monto' => round((float) $this->cpm_monto, 2),

            'estado' => [
                'codigo'      => $estado,
                'descripcion' => $this->estadoPago?->epa_descri,
            ],

            // Lo que el cliente declaró del pago, sin comprobante de por medio.
            'declarado' => [
                'nro_transaccion' => $this->cpm_nrotrx,
                'banco'           => $this->cpm_banco,
                'fecha'           => $this->cpm_fechpag?->format('d/m/Y'),
            ],

            // ---------- Tarjeta Comprobante ----------
            'comprobante' => $comprobante
                ? [
                    'ccm_id'  => (int) $comprobante->ccm_id,
                    'archivo' => basename($comprobante->ccm_archiv),

                    // Se sirve por la API y no por /storage: el comprobante
                    // bancario de un cliente no puede quedar accesible por
                    // URL pública sin autenticación.
                    'url'     => url("/api/admin/cuentas-por-cobrar/medios/{$this->cpm_id}/comprobante"),
                    'subido'  => $comprobante->ccm_subido?->format('d/m/Y H:i'),

                    'validado'   => $validado,
                    'validacion' => $comprobante->ccm_fechver
                        ? [
                            'observacion' => $comprobante->ccm_observ,
                            'por'         => $this->nombreUsuario($comprobante->usuarioValidador),
                            'fecha'       => $comprobante->ccm_fechver->format('d/m/Y H:i'),
                        ]
                        : null,
                ]
                : null,

            // ---------- Tarjeta Recepción de Cheque ----------
            'cheque' => $cheque
                ? [
                    'cch_id'       => (int) $cheque->cch_id,
                    'tipo'         => $cheque->cch_tipo,
                    'tipo_label'   => $cheque->descripcionTipo(),
                    'diferido'     => $cheque->esDiferido(),

                    'banco'        => $cheque->cch_banco,
                    'nombre'       => $cheque->cch_nombre,
                    'nrodoc'       => $cheque->cch_nrodoc,
                    'nro'          => $cheque->cch_nro,
                    'fecha_cobro'  => $cheque->cch_fecobr?->format('d/m/Y'),

                    'estado'       => $cheque->cch_estado,
                    'estado_label' => $cheque->descripcionEstado(),

                    // El plazo en ISO para la cuenta regresiva, pero el "ya
                    // venció" lo decide el backend: el reloj del navegador
                    // del administrador puede estar corrido.
                    'vence'       => $cheque->cch_fevcto?->toIso8601String(),
                    'vence_label' => $cheque->cch_fevcto?->format('d/m H:i'),
                    'vencido'     => $cheque->vencido(),

                    'recepcion' => $cheque->cch_frecep
                        ? [
                            'fecha'       => $cheque->cch_frecep->format('d/m/Y H:i'),
                            'por'         => $this->nombreUsuario($cheque->usuarioReceptor),
                            'observacion' => $cheque->cch_motdet,
                        ]
                        : null,

                    'rechazo' => $cheque->cch_mrpid
                        ? [
                            'motivo'  => $cheque->motivoRechazo?->mrp_descri,
                            'detalle' => $cheque->cch_motdet,
                        ]
                        : null,

                    'puede_recibir'  => $abierto && !$reciboAbierto
                        && $cheque->estaPendiente() && $cheque->datosCompletos(),
                    'puede_rechazar' => $abierto && !$reciboAbierto && !$cheque->fueAcreditado(),
                    'falta_datos'    => $cheque->estaPendiente() && !$cheque->datosCompletos(),
                ]
                : null,

            // ---------- Habilitación de los botones ----------
            'puede_validar' => $abierto && $requcom && $comprobante !== null && !$validado,

            'puede_rechazar' => $abierto && !$reciboAbierto && $requcom,

            'rechazo' => $this->cpm_mrpid
                ? [
                    'motivo_id'     => (int) $this->cpm_mrpid,
                    'motivo'        => $this->motivoRechazo?->mrp_descri,
                    'motivo_codigo' => $this->motivoRechazo?->mrp_codigo,
                    'detalle'       => $this->cpm_observ,
                ]
                : null,

            'verificado' => $this->cpm_fechver && !$this->cpm_mrpid
                ? [
                    'por'   => $this->nombreUsuario($this->verificadoPor),
                    'fecha' => $this->cpm_fechver->format('d/m/Y H:i'),
                ]
                : null,
        ];
    }
}