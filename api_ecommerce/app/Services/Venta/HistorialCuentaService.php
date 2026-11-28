<?php

namespace App\Services\Venta;

use App\Models\Venta\CtaCobrar;
use App\Models\Venta\CuotaPago;
use App\Models\Venta\CuotaPagoMedio;
use App\Models\Venta\Recibo;
use App\Models\Venta\VentaCab;
use Illuminate\Support\Carbon;

/**
 * Historial de auditoría de una cuenta a cobrar: quién verificó, rechazó,
 * recibió, cobró o anuló, y cuándo.
 *
 * No hay tabla de log. El historial se DERIVA de las columnas de
 * auditoría que ya escriben los services:
 *
 *   cuota_pago.cpa_creado            -> el cliente declaró un pago
 *   cuota_comprobante.ccm_fechver    -> comprobante validado
 *   cuota_pago_medio.cpm_fechver     -> pago rechazado
 *   cuota_cheque.cch_frecep          -> cheque recibido en sucursal
 *   recibo.rec_creado                -> recibo emitido
 *   recibo.rec_feccob                -> cobro registrado
 *   recibo.rec_fecanu                -> recibo anulado
 *
 * Por qué derivarlo y no persistir un log: un log paralelo puede
 * divergir de los hechos (una anulación que se registra en la tabla de
 * eventos pero no en el recibo, o al revés). Acá el historial no puede
 * contradecir a los datos porque ES los datos. El costo es una consulta
 * más por pantalla, que a esta escala no se nota.
 *
 * Cubre TODA la cuenta, no sólo la operación en curso: un cobro anulado
 * hace seis meses tiene que seguir visible.
 */
class HistorialCuentaService
{
    /**
     * @return array<int, array{iso: string, fecha: string, tipo: string,
     *                          titulo: string, detalle: ?string, por: ?string}>
     */
    public function deFactura(VentaCab $factura): array
    {
        $eventos = array_merge(
            $this->emisionDeFactura($factura),
            $this->deLasDeclaraciones($factura),
            $this->deLosRecibos($factura),
        );

        // Más reciente primero: es el orden en que se lee una auditoría.
        usort($eventos, fn (array $a, array $b) => strcmp($b['iso'], $a['iso']));

        return $eventos;
    }

    // ================================================================
    //  Origen
    // ================================================================

    private function emisionDeFactura(VentaCab $factura): array
    {
        $factura->loadMissing('usuario.persona');

        $momento = $factura->ven_creado
            ?? ($factura->ven_fchaem ? Carbon::parse($factura->ven_fchaem) : null);

        if (!$momento) {
            return [];
        }

        return [$this->evento(
            $momento,
            'FACTURA',
            "Factura a crédito {$factura->ven_nrodoc} emitida",
            sprintf(
                'Gs. %s en %d cuota(s)',
                $this->gs((float) $factura->ven_total),
                (int) $factura->ven_cant_cuotas,
            ),
            $this->nombre($factura->usuario),
        )];
    }

    // ================================================================
    //  Lo que declaró el cliente y su verificación
    // ================================================================

    private function deLasDeclaraciones(VentaCab $factura): array
    {
        $declaraciones = CuotaPago::with([
            'detalle.cuota', 'metodoPago', 'estadoPago',
            'medios.metodoPago', 'medios.motivoRechazo', 'medios.verificadoPor.persona',
            'medios.comprobante.usuarioValidador.persona',
            'medios.cheque.usuarioReceptor.persona', 'medios.cheque.motivoRechazo',
        ])
            ->whereHas('detalle.cuota', fn ($q) => $q->where('cco_venid', $factura->ven_id))
            ->orderBy('cpa_id')
            ->get();

        $eventos = [];

        foreach ($declaraciones as $declaracion) {
            $cuotas = $this->numerosDeCuota(
                $declaracion->detalle->pluck('cpd_ccoid')->all()
            );

            if ($declaracion->cpa_creado) {
                $eventos[] = $this->evento(
                    $declaracion->cpa_creado,
                    'DECLARACION',
                    'Pago declarado por el cliente',
                    sprintf(
                        'Gs. %s · %s · cuotas %s',
                        $this->gs((float) $declaracion->cpa_monto),
                        $declaracion->medios->count() > 1
                            ? 'pago dividido en ' . $declaracion->medios->count() . ' medios'
                            : ($declaracion->metodoPago?->mpa_descri ?? 'sin método'),
                        $cuotas,
                    ),
                    null,   // lo hizo el cliente desde la tienda
                );
            }

            foreach ($declaracion->medios as $medio) {
                $eventos = array_merge($eventos, $this->deUnMedio($medio));
            }
        }

        return $eventos;
    }

    private function deUnMedio(CuotaPagoMedio $medio): array
    {
        $eventos = [];
        $metodo  = $medio->metodoPago?->mpa_descri ?? 'el pago';
        $monto   = 'Gs. ' . $this->gs((float) $medio->cpm_monto);

        // ----- Comprobante validado -----
        $comprobante = $medio->comprobante;

        if ($comprobante?->ccm_fechver && $comprobante->ccm_verifi) {
            $eventos[] = $this->evento(
                $comprobante->ccm_fechver,
                'VALIDACION',
                'Comprobante validado',
                trim("{$metodo} · {$monto}"
                    . ($comprobante->ccm_observ ? " · {$comprobante->ccm_observ}" : '')),
                $this->nombre($comprobante->usuarioValidador),
            );
        }

        // ----- Cheque recibido en la sucursal -----
        $cheque = $medio->cheque;

        if ($cheque?->cch_frecep) {
            $eventos[] = $this->evento(
                $cheque->cch_frecep,
                'CHEQUE_RECIBIDO',
                'Recepción de cheque confirmada',
                trim("{$cheque->descripcionTipo()} · {$cheque->cch_banco} N° {$cheque->cch_nro}"
                    . ($cheque->cch_motdet ? " · {$cheque->cch_motdet}" : '')),
                $this->nombre($cheque->usuarioReceptor),
            );
        }

        // ----- Rechazo -----
        // Un rechazo de cheque y uno de comprobante usan las mismas
        // columnas del medio; se distinguen por el título para que la
        // auditoría diga qué se rechazó realmente.
        if ($medio->fueRechazado() && $medio->cpm_fechver) {
            $eventos[] = $this->evento(
                $medio->cpm_fechver,
                'RECHAZO',
                $cheque ? 'Cheque rechazado' : 'Pago rechazado',
                trim("{$metodo} · {$monto}"
                    . ($medio->motivoRechazo?->mrp_descri ? " · {$medio->motivoRechazo->mrp_descri}" : '')
                    . ($medio->cpm_observ ? " · {$medio->cpm_observ}" : '')),
                $this->nombre($medio->verificadoPor),
            );
        }

        return $eventos;
    }

    // ================================================================
    //  Recibos
    // ================================================================

    private function deLosRecibos(VentaCab $factura): array
    {
        // Sólo los recibos de cuotas: los de una venta al contado no
        // llevan número y se auditan desde la gestión del pedido.
        $recibos = Recibo::with([
            'metodoPago', 'detalle', 'usuario.persona',
            'cobradoPor.persona', 'anuladoPor.persona',
        ])
            ->where('rec_venid', $factura->ven_id)
            ->whereNotNull('rec_numero')
            ->orderBy('rec_id')
            ->get();

        $eventos = [];

        foreach ($recibos as $recibo) {
            $cuotas = $this->numerosDeCuota($recibo->detalle->pluck('rdt_ccoid')->all());
            $monto  = 'Gs. ' . $this->gs((float) $recibo->rec_monto);

            if ($recibo->rec_creado) {
                $eventos[] = $this->evento(
                    $recibo->rec_creado,
                    'RECIBO_EMITIDO',
                    "Recibo {$recibo->rec_numero} emitido",
                    "{$monto} · cuotas {$cuotas}",
                    $this->nombre($recibo->usuario),
                );
            }

            if ($recibo->rec_feccob) {
                $eventos[] = $this->evento(
                    $recibo->rec_feccob,
                    'COBRO',
                    "Cobro del recibo {$recibo->rec_numero} registrado",
                    trim($monto
                        . ' · ' . ($recibo->metodoPago?->mpa_descri ?? 'sin método')
                        . ($recibo->rec_nrotrx ? " · N° {$recibo->rec_nrotrx}" : '')
                        . ($recibo->rec_banco ? " · {$recibo->rec_banco}" : '')
                        . ' · fecha de pago ' . ($recibo->rec_fecha?->format('d/m/Y') ?? '—')),

                    // En los cobros del flujo de un solo acto rec_usucob se
                    // rellenó con el emisor: por eso el fallback.
                    $this->nombre($recibo->cobradoPor ?? $recibo->usuario),
                );
            }

            if ($recibo->rec_fecanu) {
                $eventos[] = $this->evento(
                    $recibo->rec_fecanu,
                    'ANULACION',
                    "Recibo {$recibo->rec_numero} anulado",
                    $recibo->rec_motanu,
                    $this->nombre($recibo->anuladoPor),
                );
            }
        }

        return $eventos;
    }

    // ================================================================
    //  Auxiliares
    // ================================================================

    private function evento(
        Carbon|\DateTimeInterface $momento,
        string $tipo,
        string $titulo,
        ?string $detalle,
        ?string $por,
    ): array {
        $fecha = $momento instanceof Carbon ? $momento : Carbon::instance($momento);

        return [
            // El iso ordena; la fecha formateada se muestra. Se mandan los
            // dos para que la pantalla no tenga que parsear nada.
            'iso'     => $fecha->toIso8601String(),
            'fecha'   => $fecha->format('d/m/Y H:i'),
            'tipo'    => $tipo,
            'titulo'  => $titulo,
            'detalle' => $detalle ?: null,
            'por'     => $por,
        ];
    }

    /** "N° 1, N° 2" a partir de una lista de cco_id. */
    private function numerosDeCuota(array $ccoIds): string
    {
        if (empty($ccoIds)) {
            return '—';
        }

        $numeros = CtaCobrar::whereIn('cco_id', $ccoIds)
            ->orderBy('cco_nrocuo')
            ->pluck('cco_nrocuo');

        return $numeros->map(fn ($n) => "N° {$n}")->implode(', ');
    }

    private function nombre(mixed $usuario): ?string
    {
        $persona = $usuario?->persona;

        if (!$persona) {
            return null;
        }

        return trim(($persona->per_nombr1 ?? '') . ' ' . ($persona->per_apell1 ?? '')) ?: null;
    }

    private function gs(float $monto): string
    {
        return number_format($monto, 0, ',', '.');
    }
}