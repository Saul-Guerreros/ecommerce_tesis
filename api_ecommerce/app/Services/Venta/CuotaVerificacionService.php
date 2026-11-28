<?php

namespace App\Services\Venta;

use App\Models\Pedido\EstadoPago;
use App\Models\Pedido\MotivoRechazoPago;
use App\Models\Pedido\PagoCheque;
use App\Models\Usuario;
use App\Models\Venta\CuotaPagoMedio;
use App\Models\Venta\Recibo;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Verificación de lo que el cliente declaró en "Mis Cuotas". Es el espejo
 * de PagoVerificacionService, pero sobre cuota_pago_medio.
 *
 * Qué hace y qué NO hace:
 *
 *   - validarComprobante()  — el admin compara el archivo con el extracto
 *     del banco y lo da por bueno. No salda la cuota ni mueve plata: lo
 *     único que habilita es la emisión del recibo.
 *
 *   - confirmarRecepcionCheque() — el papel llegó a la sucursal. A
 *     diferencia del cheque de un pedido, acá no descuenta stock ni
 *     adelanta estados: la mercadería ya se entregó.
 *
 *   - rechazarComprobante() / rechazarCheque() — el medio queda RECHAZADO
 *     y el cliente puede subir un comprobante nuevo desde su sección.
 *
 * La unidad de verificación es el MEDIO, no la declaración: con pago
 * dividido se rechaza una transferencia sin tocar la otra, igual que en
 * pedido_pago.
 */
class CuotaVerificacionService
{
    public function __construct(private CuotaPagoService $pagos)
    {
    }

    // ================================================================
    //  Comprobante
    // ================================================================

    /**
     * @param array{observacion: ?string, confirma_monto: bool} $datos
     */
    public function validarComprobante(int $medioId, array $datos, Usuario $usuario): CuotaPagoMedio
    {
        return DB::transaction(function () use ($medioId, $datos, $usuario) {
            $medio = $this->bloquear($medioId);

            $this->validarMedioOperable($medio);

            if (!$medio->metodoPago?->mpa_requcom) {
                throw ValidationException::withMessages([
                    'comprobante' => 'Este medio de pago no lleva comprobante: no hay nada que validar.',
                ]);
            }

            $comprobante = $medio->comprobante;

            if (!$comprobante) {
                throw ValidationException::withMessages([
                    'comprobante' => 'Este pago no tiene ningún comprobante cargado para validar.',
                ]);
            }

            if ($comprobante->estaValidado()) {
                throw ValidationException::withMessages([
                    'comprobante' => 'Este comprobante ya fue validado.',
                ]);
            }

            $comprobante->update([
                'ccm_verifi'  => true,
                'ccm_observ'  => $datos['observacion'] ?? null,
                'ccm_usuver'  => $usuario->usu_id,
                'ccm_fechver' => now(),
            ]);

            return $this->recargar($medio);
        });
    }

    /**
     * @param array{motivo_id: int, detalle: ?string} $datos
     */
    public function rechazarComprobante(int $medioId, array $datos, Usuario $usuario): CuotaPagoMedio
    {
        return DB::transaction(function () use ($medioId, $datos, $usuario) {
            $medio = $this->bloquear($medioId);

            $this->validarMedioOperable($medio);
            $this->validarSinReciboAbierto($medio);

            if (!$medio->metodoPago?->mpa_requcom) {
                throw ValidationException::withMessages([
                    'pago' => 'Este medio no se rechaza desde el comprobante. Si es un cheque, usá su propia tarjeta.',
                ]);
            }

            $motivo = $this->motivoDelAmbito(
                $datos['motivo_id'],
                MotivoRechazoPago::AMBITO_COMPROBANTE,
                $datos['detalle'] ?? null,
            );

            // El comprobante vuelve a "no validado": el que suba el cliente
            // tiene que validarse desde cero.
            $medio->comprobante?->update([
                'ccm_verifi'  => false,
                'ccm_observ'  => null,
                'ccm_usuver'  => null,
                'ccm_fechver' => null,
            ]);

            $this->pagos->rechazar(
                $medio,
                $motivo->mrp_id,
                $datos['detalle'] ?? $motivo->mrp_descri,
                $usuario,
            );

            return $this->recargar($medio);
        });
    }

    // ================================================================
    //  Cheque
    // ================================================================

    /**
     * @param array{confirma: bool, observacion: ?string} $datos
     */
    public function confirmarRecepcionCheque(int $medioId, array $datos, Usuario $usuario): CuotaPagoMedio
    {
        return DB::transaction(function () use ($medioId, $datos, $usuario) {
            $medio = $this->bloquear($medioId);

            $this->validarMedioOperable($medio);

            $cheque = $medio->cheque;

            if (!$cheque) {
                throw ValidationException::withMessages([
                    'cheque' => 'Este medio de pago no es un cheque.',
                ]);
            }

            if ($cheque->fueRecibido()) {
                throw ValidationException::withMessages([
                    'cheque' => 'La recepción de este cheque ya está confirmada.',
                ]);
            }

            if (!$cheque->estaPendiente()) {
                throw ValidationException::withMessages([
                    'cheque' => 'Este cheque no está en espera: su ciclo ya se cerró.',
                ]);
            }

            if (!$cheque->datosCompletos()) {
                throw ValidationException::withMessages([
                    'cheque' => 'Faltan datos del cheque (banco, titular, CI, número y, si es diferido, fecha de cobro).',
                ]);
            }

            $cheque->update([
                'cch_estado' => PagoCheque::RECIBIDO,
                'cch_frecep' => now(),
                'cch_usurec' => $usuario->usu_id,
                'cch_motdet' => $datos['observacion'] ?? null,
                'cch_mrpid'  => null,
            ]);

            return $this->recargar($medio);
        });
    }

    /**
     * @param array{motivo_id: int, detalle: ?string, confirma: bool} $datos
     */
    public function rechazarCheque(int $medioId, array $datos, Usuario $usuario): CuotaPagoMedio
    {
        return DB::transaction(function () use ($medioId, $datos, $usuario) {
            $medio = $this->bloquear($medioId);

            $this->validarMedioOperable($medio);
            $this->validarSinReciboAbierto($medio);

            $cheque = $medio->cheque;

            if (!$cheque) {
                throw ValidationException::withMessages([
                    'cheque' => 'Este medio de pago no es un cheque.',
                ]);
            }

            if ($cheque->fueAcreditado()) {
                throw ValidationException::withMessages([
                    'cheque' => 'Este cheque ya fue acreditado: no se puede rechazar.',
                ]);
            }

            $motivo = $this->motivoDelAmbito(
                $datos['motivo_id'],
                MotivoRechazoPago::AMBITO_CHEQUE,
                $datos['detalle'] ?? null,
            );

            $cheque->update([
                'cch_estado' => PagoCheque::RECHAZADO,
                'cch_mrpid'  => $motivo->mrp_id,
                'cch_motdet' => $datos['detalle'] ?? $motivo->mrp_descri,
            ]);

            // A diferencia del pedido, rechazar el cheque de una cuota no
            // cancela nada: la deuda sigue viva y el cliente puede volver a
            // declarar el pago desde "Mis Cuotas".
            $this->pagos->rechazar(
                $medio,
                $motivo->mrp_id,
                $datos['detalle'] ?? $motivo->mrp_descri,
                $usuario,
            );

            return $this->recargar($medio);
        });
    }

    // ================================================================
    //  Auxiliares
    // ================================================================

    private function bloquear(int $medioId): CuotaPagoMedio
    {
        $medio = CuotaPagoMedio::where('cpm_id', $medioId)->lockForUpdate()->first();

        if (!$medio) {
            throw ValidationException::withMessages([
                'pago' => 'El pago declarado no existe.',
            ]);
        }

        return $medio->load([
            'metodoPago', 'estadoPago', 'comprobante', 'cheque', 'pago.detalle',
        ]);
    }

    private function recargar(CuotaPagoMedio $medio): CuotaPagoMedio
    {
        return $medio->fresh([
            'metodoPago', 'estadoPago', 'motivoRechazo',
            'comprobante.usuarioValidador.persona',
            'cheque.usuarioReceptor.persona', 'cheque.motivoRechazo',
        ]);
    }

    /** Un medio cobrado o rechazado ya no admite verificación. */
    private function validarMedioOperable(CuotaPagoMedio $medio): void
    {
        $estado = $medio->estadoPago?->epa_codigo;

        if ($estado === EstadoPago::CONFIRMADO) {
            throw ValidationException::withMessages([
                'pago' => 'Este pago ya fue cobrado: no se vuelve a verificar.',
            ]);
        }

        if ($estado === EstadoPago::RECHAZADO) {
            throw ValidationException::withMessages([
                'pago' => 'Este pago está rechazado. Hay que esperar a que el cliente declare uno nuevo.',
            ]);
        }
    }

    /**
     * No se rechaza un pago con el recibo ya emitido: el documento está
     * numerado y entregable. Primero se anula el recibo. Es la misma regla
     * que impide rechazar un pago cuya factura ya se declaró.
     */
    private function validarSinReciboAbierto(CuotaPagoMedio $medio): void
    {
        $cpaId = $medio->cpm_cpaid;

        $recibo = Recibo::where('rec_cpaid', $cpaId)->vigente()->first();

        if ($recibo) {
            throw ValidationException::withMessages([
                'pago' => "Este pago ya tiene el recibo {$recibo->rec_numero} emitido. "
                    . 'Anulá ese recibo antes de rechazar el pago.',
            ]);
        }
    }

    /**
     * Motivo activo y del ámbito correcto. El detalle es obligatorio sólo
     * para los motivos marcados con mrp_requdet, y eso depende de la fila
     * del catálogo, no del payload: por eso se valida acá y no en el
     * FormRequest.
     */
    private function motivoDelAmbito(int $motivoId, string $ambito, ?string $detalle): MotivoRechazoPago
    {
        $motivo = MotivoRechazoPago::activos()->delAmbito($ambito)->find($motivoId);

        if (!$motivo) {
            throw ValidationException::withMessages([
                'motivo_id' => 'El motivo de rechazo no existe o no aplica a este tipo de pago.',
            ]);
        }

        if ($motivo->mrp_requdet && blank($detalle)) {
            throw ValidationException::withMessages([
                'detalle' => 'Este motivo exige un detalle para el cliente.',
            ]);
        }

        return $motivo;
    }
}