<?php

namespace App\Services\Venta;

use App\Models\Pedido\MetodoPago;
use App\Models\Usuario;
use App\Models\Venta\CtaCobrar;
use App\Models\Venta\CuotaPago;
use App\Models\Venta\CuotaPagoDetalle;
use App\Models\Venta\CuotaPagoMedio;
use App\Models\Venta\Recibo;
use App\Models\Venta\ReciboDetalle;
use App\Models\Venta\VentaCab;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Cobranza de cuotas en dos actos, igual que Gestión de Pedidos:
 *
 *   1. generarRecibo()   — emite el RECIBO como documento: lo numera y
 *      deja asentado en recibo_detalle qué cuotas cubre. No mueve plata
 *      ni salda nada. Es el equivalente de [GENERAR FACTURA].
 *
 *   2. registrarCobro()  — acá entra la plata: se completa el medio de
 *      pago, el N° de transacción y la fecha, el recibo pasa a ACTIVO y
 *      las cuotas quedan COBRADAS.
 *
 * Por qué separarlos: el recibo es el documento que se le entrega al
 * cliente, y emitirlo antes de registrar el cobro es lo que permite
 * exigir que la evidencia (comprobante validado, cheque recibido) esté
 * revisada ANTES de dar por saldada la deuda.
 *
 * Un recibo puede cubrir varias cuotas, pero siempre de UNA factura y
 * siempre consecutivas desde la más antigua pendiente: pagar la 4 dejando
 * viva la 3 hace que la mora y los vencimientos dejen de significar algo.
 *
 * Sin pagos parciales: el monto no se toma del request, se arma sumando
 * las cuotas. Si el admin pudiera escribirlo, cco_saldo y el total del
 * recibo podrían divergir.
 */
class CtaCobrarService
{
    public function __construct(
        private CuotaPagoService $pagos,
        private NumeracionReciboService $numeracion,
        private CajaService $caja,
    ) {
    }

    // ================================================================
    //  1. Emitir el recibo
    // ================================================================

    /**
     * Emite el recibo de una o varias cuotas.
     *
     * @param  int[]  $cuotaIds
     */
    public function generarRecibo(array $cuotaIds, Usuario $usuario): Recibo
    {
        $ids = array_values(array_unique(array_map('intval', $cuotaIds)));

        if (empty($ids)) {
            throw ValidationException::withMessages([
                'cuotas' => 'Seleccioná al menos una cuota para emitir el recibo.',
            ]);
        }

        return DB::transaction(function () use ($ids, $usuario) {
            // lockForUpdate: dos cajeros emitiendo el recibo de las mismas
            // cuotas a la vez no pueden pasar los dos por las validaciones.
            $cuotas = CtaCobrar::whereIn('cco_id', $ids)
                ->orderBy('cco_nrocuo')
                ->lockForUpdate()
                ->get();

            if ($cuotas->count() !== count($ids)) {
                throw ValidationException::withMessages([
                    'cuotas' => 'Alguna de las cuotas seleccionadas no existe.',
                ]);
            }

            $factura = $this->validarCuotas($cuotas);

            $this->validarSinReciboAbierto($factura);
            $this->validarSinReciboPrevio($cuotas);

            // Si el cliente declaró el pago, la evidencia tiene que estar
            // revisada. Sin declaración (cobro en mostrador) no hay nada
            // que validar: el admin tiene la plata delante.
            $declaracion = $this->declaracionDe($cuotas);

            if ($declaracion) {
                $this->validarEvidencia($declaracion);
            }

            $recibo = Recibo::create([
                'rec_numero' => $this->numeracion->siguiente(),
                'rec_venid'  => $factura->ven_id,

                // El medio se completa al registrar el cobro. Con pago
                // dividido queda NULL y manda cuota_pago_medio.
                'rec_mpaid'  => $declaracion?->cpa_mpaid,
                'rec_monto'  => round((float) $cuotas->sum('cco_monto'), 2),
                'rec_fecha'  => $this->fechaDeclarada($declaracion) ?? now()->toDateString(),
                'rec_ppaid'  => null,   // no nace del checkout
                'rec_cpaid'  => $declaracion?->cpa_id,
                'rec_usuid'  => $usuario->usu_id,
                'rec_estado' => Recibo::ESTADO_EMITIDO,
            ]);

            foreach ($cuotas as $cuota) {
                ReciboDetalle::create([
                    'rdt_recid' => $recibo->rec_id,
                    'rdt_ccoid' => $cuota->cco_id,
                    'rdt_monto' => $cuota->cco_monto,
                ]);
            }

            return $this->recargar($recibo);
        });
    }

    // ================================================================
    //  2. Registrar el cobro
    // ================================================================

    /**
     * Registra la entrada de dinero contra un recibo ya emitido.
     *
     * @param array{rec_mpaid: int, rec_fecha: string, rec_nrotrx: ?string,
     *              rec_banco: ?string, rec_observ: ?string} $datos
     */
    public function registrarCobro(Recibo $recibo, array $datos, Usuario $usuario): Recibo
    {
        return DB::transaction(function () use ($recibo, $datos, $usuario) {
            $recibo = Recibo::where('rec_id', $recibo->rec_id)->lockForUpdate()->first();

            if (!$recibo) {
                throw ValidationException::withMessages([
                    'recibo' => 'El recibo no existe.',
                ]);
            }

            if ($recibo->estaAnulado()) {
                throw ValidationException::withMessages([
                    'recibo' => 'Este recibo está anulado: emití uno nuevo.',
                ]);
            }

            if ($recibo->estaActivo()) {
                throw ValidationException::withMessages([
                    'recibo' => 'Este recibo ya tiene el cobro registrado.',
                ]);
            }

            $ids = $recibo->detalle()->pluck('rdt_ccoid')->all();

            if (empty($ids)) {
                throw ValidationException::withMessages([
                    'recibo' => 'Este recibo no corresponde a cuotas: se gestiona desde el pedido.',
                ]);
            }

            $cuotas = CtaCobrar::whereIn('cco_id', $ids)
                ->orderBy('cco_nrocuo')
                ->lockForUpdate()
                ->get();

            // Se revalida todo: entre la emisión y el cobro pudo anularse
            // la factura o cobrarse una cuota por otra vía.
            $factura = $this->validarCuotas($cuotas);

                        $recibo->update([
                'rec_mpaid'  => $datos['rec_mpaid'],
                'rec_nrotrx' => $datos['rec_nrotrx'] ?? null,
                'rec_banco'  => $datos['rec_banco'] ?? null,
                'rec_fecha'  => $datos['rec_fecha'],
                'rec_observ' => $datos['rec_observ'] ?? null,
                'rec_estado' => Recibo::ESTADO_ACTIVO,

                // Quién asentó el cobro y cuándo. rec_fecha es la fecha del
                // extracto, que el admin puede corregir; esto es el momento
                // real del registro, y es lo que audita el historial.
                'rec_usucob' => $usuario->usu_id,
                'rec_feccob' => now(),
            ]);

            foreach ($cuotas as $cuota) {
                // Las tres columnas se mueven juntas: ck_cco_coherencia.
                $cuota->update([
                    'cco_estado' => CtaCobrar::ESTADO_COBRADA,
                    'cco_saldo'  => 0,
                    'cco_feccob' => $datos['rec_fecha'],
                ]);

                // Una declaración puede cubrir varias cuotas: se confirma
                // una sola vez, cuando ya no le queda ninguna pendiente.
                $declarado = $cuota->pagoVigente()->first();

                if ($declarado && !$this->leQuedanPendientes($declarado)) {
                    $this->pagos->confirmar($declarado, $usuario);
                }
            }

            // Gestión de caja: el cobro de la cuota queda en el turno.
            $this->caja->asignarCobro(
                $recibo,
                CajaService::presencialCuota($recibo, MetodoPago::find($datos['rec_mpaid'])),
                $usuario,
            );

            $this->actualizarEstadoFactura($factura);

            return $this->recargar($recibo);
        });
    }

    // ================================================================
    //  3. Anular
    // ================================================================

    /**
     * Anula un recibo. Sirve para los dos estados:
     *
     *   EMITIDO — el recibo se generó por error. Las cuotas nunca se
     *             saldaron, así que no hay nada que revertir.
     *   ACTIVO  — el cobro se registró. Todas sus cuotas vuelven a
     *             Pendiente y la factura deja de estar Cobrada.
     *
     * El recibo no se borra: queda con rec_estado = 0 y su motivo.
     */
    public function anularRecibo(Recibo $recibo, string $motivo, Usuario $usuario): Recibo
    {
        if ($recibo->estaAnulado()) {
            throw ValidationException::withMessages([
                'recibo' => 'Este recibo ya está anulado.',
            ]);
        }

        if ($recibo->detalle()->count() === 0) {
            throw ValidationException::withMessages([
                'recibo' => 'Este cobro no corresponde a cuotas: se anula desde la gestión del pedido.',
            ]);
        }

        return DB::transaction(function () use ($recibo, $motivo, $usuario) {
            $eraActivo = $recibo->estaActivo();

            $recibo->update([
                'rec_estado' => Recibo::ESTADO_ANULADO,
                'rec_fecanu' => now(),
                'rec_anusid' => $usuario->usu_id,
                'rec_motanu' => $motivo,
            ]);

            if ($eraActivo) {
                foreach ($recibo->detalle as $linea) {
                    $cuota = CtaCobrar::lockForUpdate()->find($linea->rdt_ccoid);

                    $cuota?->update([
                        'cco_estado' => CtaCobrar::ESTADO_PENDIENTE,
                        'cco_saldo'  => $cuota->cco_monto,
                        'cco_feccob' => null,
                    ]);
                }

                // La factura deja de estar Cobrada: vuelve a tener saldo.
                $factura = $recibo->factura()->lockForUpdate()->first();

                if ($factura && (int) $factura->ven_estado === VentaCab::ESTADO_COBRADA) {
                    $factura->update(['ven_estado' => VentaCab::ESTADO_EMITIDA]);
                }
            }

            return $this->recargar($recibo);
        });
    }

    // ================================================================
    //  Validaciones
    // ================================================================

    /**
     * Verifica que las cuotas se puedan cobrar juntas y devuelve su
     * factura. Tres reglas: misma factura, todas pendientes, y
     * consecutivas desde la más antigua pendiente.
     */
    private function validarCuotas(Collection $cuotas): VentaCab
    {
        $facturas = $cuotas->pluck('cco_venid')->unique();

        if ($facturas->count() > 1) {
            throw ValidationException::withMessages([
                'cuotas' => 'Un recibo sólo puede cubrir cuotas de una misma factura.',
            ]);
        }

        foreach ($cuotas as $cuota) {
            if ($cuota->cco_estado === CtaCobrar::ESTADO_COBRADA) {
                throw ValidationException::withMessages([
                    'cuotas' => "La cuota N° {$cuota->cco_nrocuo} ya fue cobrada.",
                ]);
            }

            if ($cuota->cco_estado === CtaCobrar::ESTADO_ANULADA) {
                throw ValidationException::withMessages([
                    'cuotas' => "La cuota N° {$cuota->cco_nrocuo} está anulada.",
                ]);
            }
        }

        $factura = VentaCab::lockForUpdate()->find($facturas->first());

        if (!$factura || !$factura->esVigente()) {
            throw ValidationException::withMessages([
                'cuotas' => 'La factura de estas cuotas está anulada.',
            ]);
        }

        $this->validarConsecutivas($factura, $cuotas);

        return $factura;
    }

    /**
     * Las cuotas elegidas tienen que ser las N más antiguas pendientes.
     */
    private function validarConsecutivas(VentaCab $factura, Collection $cuotas): void
    {
        $pendientes = CtaCobrar::where('cco_venid', $factura->ven_id)
            ->where('cco_estado', CtaCobrar::ESTADO_PENDIENTE)
            ->orderBy('cco_nrocuo')
            ->pluck('cco_nrocuo', 'cco_id');

        $esperadas = $pendientes->take($cuotas->count())->keys()
            ->map(fn ($id) => (int) $id)->sort()->values()->all();

        $elegidas = $cuotas->pluck('cco_id')
            ->map(fn ($id) => (int) $id)->sort()->values()->all();

        if ($esperadas !== $elegidas) {
            $primera = $pendientes->first();

            throw ValidationException::withMessages([
                'cuotas' => "Las cuotas se cobran en orden. La próxima a cobrar es la N° {$primera}.",
            ]);
        }
    }

    /** Un solo documento abierto por factura: lo garantiza uq_rec_emitido_venta. */
    private function validarSinReciboAbierto(VentaCab $factura): void
    {
        $abierto = Recibo::where('rec_venid', $factura->ven_id)
            ->emitido()
            ->lockForUpdate()
            ->first();

        if ($abierto) {
            throw ValidationException::withMessages([
                'recibo' => "Ya hay un recibo emitido ({$abierto->rec_numero}) esperando el registro del cobro. "
                    . 'Registrá ese cobro o anulá el recibo antes de emitir otro.',
            ]);
        }
    }

    /** Ninguna de las cuotas puede estar ya incluida en un recibo vivo. */
    private function validarSinReciboPrevio(Collection $cuotas): void
    {
        $ocupada = ReciboDetalle::whereIn('rdt_ccoid', $cuotas->pluck('cco_id'))
            ->whereIn(
                'rdt_recid',
                Recibo::vigente()->select('rec_id'),
            )
            ->first();

        if ($ocupada) {
            throw ValidationException::withMessages([
                'cuotas' => 'Alguna de las cuotas seleccionadas ya está incluida en otro recibo.',
            ]);
        }
    }

    /**
     * Evidencia revisada antes de emitir el recibo. Es la regla que hace
     * útil separar los dos pasos: ningún recibo sale con un comprobante
     * sin mirar o un cheque que no llegó a la sucursal.
     */
    private function validarEvidencia(CuotaPago $declaracion): void
    {
        $declaracion->loadMissing([
            'medios.metodoPago', 'medios.estadoPago', 'medios.comprobante', 'medios.cheque',
        ]);

        foreach ($declaracion->medios as $medio) {
            $metodo = $medio->metodoPago?->mpa_descri ?? 'el pago declarado';

            if ($medio->fueRechazado()) {
                throw ValidationException::withMessages([
                    'recibo' => "El pago con {$metodo} está rechazado. El cliente tiene que declararlo de nuevo.",
                ]);
            }

            if ($medio->metodoPago?->mpa_requcom && !$medio->comprobante?->ccm_verifi) {
                throw ValidationException::withMessages([
                    'recibo' => "Falta validar el comprobante de {$metodo} antes de generar el recibo.",
                ]);
            }

            if ($medio->cheque && !$medio->cheque->fueRecibido()) {
                throw ValidationException::withMessages([
                    'recibo' => 'Falta confirmar la recepción del cheque en la sucursal.',
                ]);
            }
        }
    }

    // ================================================================
    //  Lectura auxiliar
    // ================================================================

    /**
     * Declaración vigente que cubre las cuotas elegidas, o null si el
     * cobro es de mostrador.
     *
     * Exige que la declaración cubra EXACTAMENTE esas cuotas: emitir un
     * recibo por un subconjunto dejaría la declaración a medio confirmar y
     * el cliente vería su pago eternamente "en revisión".
     */
    private function declaracionDe(Collection $cuotas): ?CuotaPago
    {
        $declaraciones = $cuotas
            ->map(fn (CtaCobrar $c) => $c->pagoVigente()->first())
            ->filter()
            ->unique('cpa_id')
            ->values();

        if ($declaraciones->isEmpty()) {
            return null;
        }

        if ($declaraciones->count() > 1) {
            throw ValidationException::withMessages([
                'cuotas' => 'Las cuotas elegidas pertenecen a pagos declarados distintos. Procesá uno por vez.',
            ]);
        }

        /** @var CuotaPago $declaracion */
        $declaracion = $declaraciones->first();
        $declaracion->loadMissing('detalle');

        $cubiertas = $declaracion->detalle->pluck('cpd_ccoid')
            ->map(fn ($id) => (int) $id)->sort()->values()->all();

        $elegidas = $cuotas->pluck('cco_id')
            ->map(fn ($id) => (int) $id)->sort()->values()->all();

        if ($cubiertas !== $elegidas) {
            $numeros = CtaCobrar::whereIn('cco_id', $cubiertas)
                ->orderBy('cco_nrocuo')
                ->pluck('cco_nrocuo')
                ->implode(', ');

            throw ValidationException::withMessages([
                'cuotas' => "El cliente declaró el pago de las cuotas {$numeros}: el recibo tiene que cubrir exactamente esas.",
            ]);
        }

        return $declaracion;
    }

    /**
     * Fecha que declaró el cliente. Con pago dividido se toma la más
     * reciente: es cuando quedó cubierto el total.
     */
    private function fechaDeclarada(?CuotaPago $declaracion): ?string
    {
        if (!$declaracion) {
            return null;
        }

        $declaracion->loadMissing('medios');

        $fecha = $declaracion->medios
            ->pluck('cpm_fechpag')
            ->filter()
            ->max();

        $fecha ??= $declaracion->cpa_fechpag;

        // Una fecha declarada futura no se acepta: rec_fecha alimenta los
        // arqueos por período.
        return $fecha && $fecha->lte(now()) ? $fecha->format('Y-m-d') : null;
    }

    /** ¿A esta declaración le queda alguna cuota sin cobrar? */
    private function leQuedanPendientes(CuotaPago $pago): bool
    {
        return CtaCobrar::whereIn(
            'cco_id',
            CuotaPagoDetalle::where('cpd_cpaid', $pago->cpa_id)->select('cpd_ccoid'),
        )
        ->where('cco_estado', CtaCobrar::ESTADO_PENDIENTE)
        ->exists();
    }

    /** Emitida -> Cobrada cuando no queda ninguna cuota pendiente. */
    private function actualizarEstadoFactura(VentaCab $factura): void
    {
        if ((int) $factura->ven_estado !== VentaCab::ESTADO_EMITIDA) {
            return;
        }

        $pendientes = CtaCobrar::where('cco_venid', $factura->ven_id)
            ->where('cco_estado', CtaCobrar::ESTADO_PENDIENTE)
            ->count();

        if ($pendientes === 0) {
            $factura->update(['ven_estado' => VentaCab::ESTADO_COBRADA]);
        }
    }

    private function recargar(Recibo $recibo): Recibo
    {
        return $recibo->fresh([
            'detalle.cuota', 'metodoPago', 'usuario.persona',
            'cobradoPor.persona', 'anuladoPor.persona',
        ]);
    }
}