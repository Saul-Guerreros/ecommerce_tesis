<?php

namespace App\Services\Servicio;

use App\Models\Pedido\EstadoPago;
use App\Models\Pedido\MetodoPago;
use App\Models\Servicio\EntregaServicio;
use App\Models\Servicio\EstadoServicio;
use App\Models\Servicio\ServicioPago;
use App\Models\Servicio\SolicitudServicio;
use App\Models\Usuario;
use App\Models\Venta\VentaCab;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Illuminate\Support\Str;

/**
 * Operaciones PRESENCIALES del cobro del servicio (servicios.cobros.confirmar).
 *
 * El cajero DECLARA los medios (intención, PAGO_VERIFICAR) y en la misma
 * operación se emite la factura. El dinero se registra después con
 * PagoServicioVerificacionService::registrarCobro(), cuando la factura ya
 * tiene su documento (guía 29: "factura antes de registrar el cobro").
 *
 *   declararAnticipo()  medios del anticipo + factura de anticipo.
 *   generarFactura()    medios del saldo (opcional) + factura final.
 *   cobrarYEntregar()   A5: exige factura final; cobra el pendiente y entrega.
 */
class CobroMostradorService
{
    public function __construct(
        private EstadoPagoServicioService $estadoPago,
        private RegistroPagoServicio $registro,
        private SolicitudServicioService $solicitudes,
        private FacturaServicioService $facturas,
        private PagoServicioVerificacionService $verificacion,
        private EntregaServicioService $entregas,
        private PoliticaChequeServicio $politicaCheque,
    ) {}

    /** @param array{pagos: array<int, array{mpa_codigo: string, monto: int}>} $d */
    public function declararAnticipo(SolicitudServicio $s, array $d, Usuario $usuario): VentaCab
    {
        return DB::transaction(function () use ($s, $d, $usuario) {
            $s = $this->bloquear($s);

            if (!in_array($s->codigoServicio(), EstadoPagoServicioService::ESTADOS_ANTICIPO, true)) {
                throw ValidationException::withMessages([
                    'pagos' => 'El anticipo se registra con el equipo recibido y antes de que esté listo.',
                ]);
            }

            $this->estadoPago->exigirQueAdmitaPagos($s);
            $this->validarSucursal($s, $usuario);
            $this->estadoPago->exigirSinAnticipo($s);

            $medios = $this->armarMedios($d['pagos'] ?? []);
            $this->politicaCheque->exigir($s, array_column($medios, 'metodo'));

            if ($medios === []) {
                throw ValidationException::withMessages(['pagos' => 'Indique el medio y el monto del anticipo.']);
            }

            $monto = array_sum(array_column($medios, 'monto'));
            $tope  = $this->estadoPago->topeAnticipo($s);

            if ($tope !== null && $monto > $tope) {
                throw ValidationException::withMessages([
                    'pagos' => 'El anticipo supera lo aprobado en el presupuesto (Gs. ' . $this->gs($tope) . ').',
                ]);
            }

            $this->crearDeclarados($s, $medios, $usuario, ServicioPago::TIPO_ANTICIPO);

            return $this->facturas->generarAnticipo($s, $usuario);
        });
    }

    /**
     * Factura final. Si el cliente paga en el local, el cajero declara los
     * medios por el SALDO exacto (total − anticipo − pagos web ya declarados).
     * Sin medios: la factura usa los pagos web ya validados.
     *
     * @param array{pagos?: array<int, array{mpa_codigo: string, monto: int}>} $d
     */
    public function generarFactura(SolicitudServicio $s, array $d, Usuario $usuario): VentaCab
    {
        return DB::transaction(function () use ($s, $d, $usuario) {
            $s = $this->bloquear($s);

            if ($s->codigoServicio() !== EstadoServicio::LISTA) {
                throw ValidationException::withMessages(['factura' => 'La factura final se genera con el equipo LISTO.']);
            }

            $medios = $this->armarMedios($d['pagos'] ?? []);

            if ($medios !== []) {
                $this->validarSucursal($s, $usuario);
                $this->politicaCheque->exigir($s, array_column($medios, 'metodo'));

                $saldo    = $this->estadoPago->resumen($s)['saldo'];
                $asignado = array_sum(array_column($medios, 'monto'));

                if ($asignado !== $saldo) {
                    throw ValidationException::withMessages([
                        'pagos' => 'Los medios suman Gs. ' . $this->gs($asignado)
                            . ' y el saldo pendiente es Gs. ' . $this->gs($saldo) . '.',
                    ]);
                }

                // Final ya emitida y saldo reabierto (cheque rebotado, pago
                // rechazado): solo se declaran los medios nuevos.
                $existente = $s->factura()->first();

                if ($existente && !$existente->esACredito()) {
                    $this->crearDeclarados($s, $medios, $usuario);
                    $this->estadoPago->recalcular($s, $usuario->usu_id,
                        "Medios del saldo declarados para la factura {$existente->ven_nrodoc} — Gs. " . $this->gs($asignado));

                    return $existente->refresh();
                }

                $this->crearDeclarados($s, $medios, $usuario);
            }

            return $this->facturas->generarFinal($s, $usuario);
        });
    }

    /**
     * A5 "Cobrar y entregar": exige la factura final. Cobra el ÚNICO pago
     * pendiente (por su monto declarado) y registra la entrega en la misma
     * transacción. Con varios pendientes, se cobran uno por uno.
     *
     * @param array $cobro   nro_transaccion, banco, fecha_pago, observacion, comprobante
     * @param array $entrega campos del modal A5
     */
    public function cobrarYEntregar(SolicitudServicio $s, array $cobro, array $entrega, Usuario $usuario): EntregaServicio
    {
        return DB::transaction(function () use ($s, $cobro, $entrega, $usuario) {
            $s = $this->bloquear($s);

            if ($s->codigoServicio() !== EstadoServicio::LISTA) {
                throw ValidationException::withMessages(['pago' => 'Solo se cobra y entrega un equipo LISTO.']);
            }

            if ((float) $s->sse_total > 0 && !$s->sse_garant && !$s->factura()->exists()) {
                throw ValidationException::withMessages(['pago' => 'Generá la factura final antes de cobrar y entregar.']);
            }

            $pendientes = $s->pagos()
                    ->whereHas('estadoPago', fn ($q) => $q->where('epa_codigo', EstadoPago::PAGO_VERIFICAR))
                    ->whereDoesntHave('cheque')
                    ->get();

            if ($pendientes->count() > 1) {
                throw ValidationException::withMessages([
                    'pago' => 'Hay varios pagos pendientes: registrá cada cobro antes de entregar.',
                ]);
            }
			
			if ($pago = $pendientes->first()) {
                $cobro = $this->conciliarEfectivo($pago, $cobro);

                $s = $this->verificacion->registrarCobro($s, $pago->spa_id,
                    $cobro + ['monto_verificado' => (float) $pago->spa_monto], $usuario);
            }

            return $this->entregas->registrar($s->fresh(['estadoServicio', 'estadoPago']), $entrega, $usuario);
        });
    }

    // ---------- Helpers ----------

    /** @return array<int, array{metodo: MetodoPago, monto: int}> */
    private function armarMedios(array $pagos): array
    {
        $medios = [];

        foreach (array_values($pagos) as $p) {
            $monto = (int) ($p['monto'] ?? 0);

            if ($monto <= 0) {
                throw ValidationException::withMessages(['pagos' => 'Cada medio de pago necesita un monto mayor a cero.']);
            }

            $metodo = MetodoPago::porCodigo($p['mpa_codigo']);

            $medios[] = [
                'metodo' => $metodo,
                'monto'  => $monto,
                'cheque' => $this->registro->normalizarCheque($metodo, $p['cheque'] ?? null),
            ];
        }

        return $medios;
    }

    /** Intenciones de pago del mostrador: quién las registró y en qué sucursal. */
    private function crearDeclarados(SolicitudServicio $s, array $medios, Usuario $usuario, ?string $tipo = null): void
    {
        $verificar = EstadoPago::porCodigo(EstadoPago::PAGO_VERIFICAR)->epa_id;
        $cubreTodo = $tipo === null && count($medios) === 1
            && $medios[0]['monto'] === (int) round((float) $s->sse_total);

        foreach ($medios as $m) {
            $this->registro->crear($s, [
                'metodo' => $m['metodo'],
                'monto'  => $m['monto'],
                'canal'  => ServicioPago::CANAL_MOSTRADOR,
                'epaid'  => $verificar,
                'tipo'   => $tipo,
                'usucob' => $usuario->usu_id,
                'sucid'  => $s->sse_sucid,
                'cheque' => $m['cheque'],
                'cheque_recibido_por' => $m['cheque'] ? $usuario->usu_id : null,
            ], $cubreTodo);
        }
    }
	
	    /**
     * Efectivo: el cajero informa cuánto recibió. Menos que lo declarado no se
     * cobra; de más, se entrega vuelto. El cobro queda por el monto declarado
     * (el vuelto no es ingreso) y lo recibido y el vuelto se dejan en la
     * observación del cobro. Otros métodos pasan sin cambios.
     *
     * @param  array<string, mixed> $cobro
     * @return array<string, mixed>
     */
    private function conciliarEfectivo(ServicioPago $pago, array $cobro): array
    {
        $recibido = $cobro['monto_recibido'] ?? null;
        unset($cobro['monto_recibido']);

        if ($pago->metodoPago?->mpa_codigo !== MetodoPago::CONTRAENTREGA) {
            return $cobro;
        }

        if ($recibido === null || $recibido === '') {
            throw ValidationException::withMessages([
                'cobro.monto_recibido' => 'Ingresá el efectivo recibido.',
            ]);
        }

        $esperado = (int) round((float) $pago->spa_monto);
        $recibido = (int) $recibido;

        if ($recibido < $esperado) {
            throw ValidationException::withMessages([
                'cobro.monto_recibido' => sprintf(
                    'Se recibieron Gs. %s de los Gs. %s a cobrar: el efectivo no alcanza.',
                    number_format($recibido, 0, ',', '.'),
                    number_format($esperado, 0, ',', '.'),
                ),
            ]);
        }

        $vuelto  = $recibido - $esperado;
        $detalle = 'Efectivo recibido Gs. ' . number_format($recibido, 0, ',', '.')
            . ($vuelto > 0 ? ' · Vuelto Gs. ' . number_format($vuelto, 0, ',', '.') : '');

        // cob_observ es varchar(255): lo recibido y el vuelto van primero.
        $nota = trim((string) ($cobro['observacion'] ?? ''));
        $cobro['observacion'] = Str::limit($nota !== '' ? "{$detalle} — {$nota}" : $detalle, 255, '');

        return $cobro;
    }

    private function validarSucursal(SolicitudServicio $s, Usuario $usuario): void
    {
        $permitida = $this->solicitudes->sucursalesMostrador($usuario)->contains('suc_id', $s->sse_sucid);

        if (!$s->sse_sucid || !$permitida) {
            throw ValidationException::withMessages([
                'pago' => 'Solo se cobra en la sucursal donde está el equipo y en la que usted está asignado.',
            ]);
        }
    }

    private function bloquear(SolicitudServicio $s): SolicitudServicio
    {
        return SolicitudServicio::whereKey($s->sse_id)->lockForUpdate()
            ->with(['estadoServicio', 'ordenServicio'])->firstOrFail();
    }

    private function gs(int|float $monto): string
    {
        return number_format($monto, 0, ',', '.');
    }
	
}