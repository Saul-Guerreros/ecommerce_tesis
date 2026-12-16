<?php

namespace App\Services\Credito;

use App\Models\Credito\EstadoSolicitud;
use App\Models\Credito\PlanCuotaServicio;
use App\Models\Credito\SolicitudCredito;
use App\Models\Credito\SolicitudCreditoDetalle;
use App\Models\Pedido\EstadoPago;
use App\Models\Servicio\EstadoServicio;
use App\Models\Servicio\ServicioPago;
use App\Models\Servicio\SolicitudServicio;
use App\Models\Usuario;
use App\Models\Venta\VentaCab;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Crédito del servicio técnico: genera la solicitud de crédito a partir de
 * un servicio LISTO, desde la tienda (WEB) o desde el local (MOSTRADOR).
 *
 * Reutiliza el circuito de crédito de productos:
 *   - misma tabla solicitud_credito y mismos estados;
 *   - mismos datos del solicitante (personal, laboral, referencias);
 *   - misma evaluación del admin (GestionSolicitudService) y misma oferta
 *     (OfertaCreditoService).
 *
 * Diferencias:
 *   - el detalle es UNA línea "Servicio técnico SS-..." sin producto;
 *   - el plan sale de plan_cuota_servicio, no de configuracion_cuota;
 *   - no reserva stock (los repuestos ya se usaron en la reparación);
 *   - no hay checkout: aceptada la oferta, el cajero emite la factura a
 *     crédito del servicio (FacturaServicioService::generarFinal).
 *
 * Se financia el SALDO: total del servicio menos el anticipo cobrado.
 */
class CreditoServicioService
{
    /** IVA del servicio técnico (prestación de servicios). */
    private const TASA_SERVICIO = 10.0;

    public function __construct(
        private SolicitudService $solicitudes,
        private SolicitudBorradorService $borrador,
    ) {}

    // ====================================================================
    //  Consulta
    // ====================================================================

    /**
     * Qué puede hacer el servicio con el crédito ahora mismo. Lo usan la
     * tienda (botón "Pagar a crédito") y el panel (sección Crédito).
     *
     * @return array{permitido: bool, motivo: ?string, total: float, anticipo: float,
     *               monto: float, planes: array, solicitud: ?array, ultima_cerrada: ?array,
     *               factura_a_credito: bool}
     */
    public function evaluar(SolicitudServicio $s): array
    {
        $total    = round((float) $s->sse_total, 2);
        $anticipo = $this->anticipoCobrado($s);
        $monto    = max(0.0, round($total - $anticipo, 2));
        $enCurso  = $s->creditoEnCurso();
        $motivo   = $this->motivoNoPermitido($s, $monto, $enCurso);

        $planes = $motivo === null
            ? PlanCuotaServicio::paraMonto($monto)->get()->map(fn ($p) => $p->oferta($monto))->values()->all()
            : [];

        if ($motivo === null && $planes === []) {
            $motivo = 'El saldo a financiar no alcanza el monto mínimo de ningún plan de cuotas.';
        }

        return [
            'permitido'         => $motivo === null,
            'motivo'            => $motivo,
            'total'             => $total,
            'anticipo'          => $anticipo,
            'monto'             => $monto,
            'planes'            => $planes,
            'solicitud'         => $enCurso ? $this->resumenSolicitud($enCurso) : null,
            // Sin solicitud en curso, la última que se cerró sin crédito
            // (rechazada por el admin, oferta rechazada o vencida): el
            // cajero ve por qué el servicio vuelve a cobrarse al contado.
            'ultima_cerrada'    => $enCurso ? null : $this->ultimaCerrada($s),
            'factura_a_credito' => (bool) $s->factura()->first()?->esACredito(),
        ];
    }

    /**
     * Totales con la misma forma que SolicitudService::resumenCredito(), para
     * que el wizard de la tienda los muestre sin distinguir el origen.
     */
    public function resumen(SolicitudServicio $s, int $cuotas): array
    {
        $monto = max(0.0, round((float) $s->sse_total - $this->anticipoCobrado($s), 2));
        $plan  = $this->plan($monto, $cuotas);
        $total = $plan->totalFinanciado($monto);

        return [
            'total_contado' => round($monto, 2),
            'recargo'       => round($total - $monto, 2),
            'total'         => round($total, 2),
            'impuestos'     => $this->ivaPorDentro($total),
            'plazo'         => (int) $plan->pcs_cantidad,
            'cuota_mensual' => $plan->montoCuota($monto),
            'planes_mixtos' => false,
        ];
    }

    /** Datos del servicio para el panel lateral / confirmación del wizard. */
    public function datosServicio(SolicitudServicio $s): array
    {
        $s->loadMissing(['tipoDispositivo', 'estadoServicio']);

        return [
            'numero'      => $s->sse_numero,
            'equipo'      => trim(($s->tipoDispositivo?->tdi_descri ?? 'Equipo') . ' '
                            . ($s->sse_marca ?? '') . ' ' . ($s->sse_modelo ?? '')),
            'estado'      => $s->estadoServicio?->ets_descri,
            'total'       => round((float) $s->sse_total, 2),
            'anticipo'    => $this->anticipoCobrado($s),
        ];
    }

    // ====================================================================
    //  Generación
    // ====================================================================

    /** Tienda: el cliente completó el wizard (borrador) y elige el plan. */
    public function generarWeb(Usuario $usuario, SolicitudServicio $s, int $cuotas): SolicitudCredito
    {
        $temporal = $this->borrador->borradorCompletoOFallar($usuario);
        $cliente  = $usuario->persona?->cliente;

        abort_if(! $cliente, 422, 'Tu cuenta todavía no tiene un perfil de cliente asociado.');
        abort_if((int) $s->sse_cliid !== (int) $cliente->cli_id, 404);

        return DB::transaction(function () use ($usuario, $s, $cuotas, $temporal, $cliente) {
            $solicitud = $this->generar(
                s: $s,
                personal: $temporal->stm_person,
                laboral: $temporal->stm_labora,
                referencias: $temporal->stm_refere,
                clienteId: $cliente->cli_id,
                usuarioId: $usuario->usu_id,
                canal: SolicitudCredito::CANAL_WEB,
                cuotas: $cuotas,
                registradaPor: $usuario->usu_id,
                observacion: "Solicitud generada por el cliente para el servicio técnico {$s->sse_numero}.",
            );

            $this->borrador->descartar($usuario);

            return $solicitud;
        });
    }

    /**
     * Mostrador: el cajero carga los datos del solicitante en el local.
     *
     * @param array $datos personal + laboral + referencias + cuotas (validados)
     */
    public function generarMostrador(SolicitudServicio $s, array $datos, Usuario $cajero): SolicitudCredito
    {
        $personal = array_intersect_key($datos, array_flip([
            'scr_cedula', 'scr_nombre', 'scr_apelli', 'scr_fechna', 'scr_celula', 'scr_email',
            'scr_ciuid', 'scr_barrio', 'scr_calle', 'scr_nrocasa', 'scr_referen',
            'scr_estciv', 'scr_tprid', 'scr_proid', 'scr_tipviv', 'scr_sertit', 'scr_relsti',
        ]));

        // Mismo criterio que el wizard (ck_scr_vivienda): sin casa propia no
        // hay datos de servicio ANDE/ESSAP.
        if (($personal['scr_tipviv'] ?? null) !== SolicitudCredito::VIVIENDA_PROPIA) {
            $personal['scr_sertit'] = null;
            $personal['scr_relsti'] = null;
        }

        $laboral = array_intersect_key($datos, array_flip([
            'scr_empres', 'scr_dirlab', 'scr_tellab', 'scr_cargo', 'scr_ingres', 'scr_fecing',
        ]));

        $referencias = collect($datos['referencias'])
            ->values()
            ->map(fn ($r, $i) => [
                'scf_orden'  => $i + 1,
                'scf_nombre' => $r['scf_nombre'],
                'scf_celula' => $r['scf_celula'],
                'scf_relaci' => $r['scf_relaci'],
            ])->all();

        return DB::transaction(function () use ($s, $datos, $cajero, $personal, $laboral, $referencias) {
            $s->loadMissing('cliente.persona.usuario');

            return $this->generar(
                s: $s,
                personal: $personal,
                laboral: $laboral,
                referencias: $referencias,
                clienteId: (int) $s->sse_cliid,
                // El cliente puede no tener cuenta web: entonces queda NULL.
                usuarioId: $s->cliente?->persona?->usuario?->usu_id,
                canal: SolicitudCredito::CANAL_MOSTRADOR,
                cuotas: (int) $datos['cuotas'],
                registradaPor: $cajero->usu_id,
                observacion: "Solicitud cargada en el local para el servicio técnico {$s->sse_numero}.",
            );
        });
    }

    // ====================================================================
    //  Auxiliares
    // ====================================================================

    private function generar(
        SolicitudServicio $s,
        array $personal,
        array $laboral,
        array $referencias,
        int $clienteId,
        ?int $usuarioId,
        string $canal,
        int $cuotas,
        ?int $registradaPor,
        string $observacion,
    ): SolicitudCredito {
        // Bloqueo del servicio: dos solicitudes simultáneas (dos pestañas,
        // web y mostrador a la vez) se ponen en fila y la segunda ve la
        // primera en curso.
        $s = SolicitudServicio::whereKey($s->sse_id)->lockForUpdate()->firstOrFail();

        $evaluacion = $this->evaluar($s);

        if (! $evaluacion['permitido']) {
            throw ValidationException::withMessages(['credito' => $evaluacion['motivo']]);
        }

        // Misma regla que el crédito de productos: una solicitud en curso por cliente.
        $this->solicitudes->exigirSinSolicitudEnCurso($clienteId);

        $monto   = $evaluacion['monto'];
        $plan    = $this->plan($monto, $cuotas);
        $resumen = $this->resumen($s, $cuotas);

        $solicitud = $this->solicitudes->crearSolicitud(
            personal: $personal,
            laboral: $laboral,
            referencias: $referencias,
            clienteId: $clienteId,
            usuarioId: $usuarioId,
            resumen: $resumen,
            extra: [
                'scr_sseid' => $s->sse_id,
                'scr_canal' => $canal,
            ],
            observacion: $observacion,
            registradaPor: $registradaPor,
        );

        $total = $plan->totalFinanciado($monto);

        SolicitudCreditoDetalle::create([
            'scd_scrid'  => $solicitud->scr_id,
            'scd_prdid'  => null,
            'scd_descri' => mb_substr($this->descripcionLinea($s, $evaluacion['anticipo']), 0, 150),
            'scd_cantid' => 1,
            'scd_preuni' => $monto,
            'scd_numcuo' => $plan->pcs_cantidad,
            'scd_recpct' => $plan->pcs_recargo_pct,
            'scd_moncuo' => $plan->montoCuota($monto),
            'scd_subtot' => $total,
            'scd_iva'    => $this->ivaPorDentro($total),
        ]);

        return $solicitud->fresh();
    }

    /** Plan activo con esa cantidad de cuotas que admite el monto. */
    public function plan(float $monto, int $cuotas): PlanCuotaServicio
    {
        $plan = PlanCuotaServicio::paraMonto($monto)->where('pcs_cantidad', $cuotas)->first();

        if (! $plan) {
            throw ValidationException::withMessages([
                'cuotas' => 'Ese plan de cuotas no está disponible para el saldo de este servicio.',
            ]);
        }

        return $plan;
    }

    /** Por qué el servicio no puede pedir crédito ahora (NULL = puede). */
    private function motivoNoPermitido(SolicitudServicio $s, float $monto, ?SolicitudCredito $enCurso): ?string
    {
        $s->loadMissing('estadoServicio');

        if ($s->sse_garant) {
            return 'Este servicio está cubierto por garantía: no genera cobros.';
        }

        if ($s->factura()->exists()) {
            return 'El servicio ya tiene su factura emitida.';
        }

        if ($enCurso) {
            return "El servicio ya tiene la solicitud de crédito {$enCurso->scr_numero} en curso ("
                . mb_strtolower((string) $enCurso->estado?->esc_descri) . ').';
        }

        if ($s->codigoServicio() !== EstadoServicio::LISTA) {
            return 'El crédito se solicita con el equipo LISTO, cuando el total del servicio ya es definitivo.';
        }

        if ((float) $s->sse_total <= 0) {
            return 'Este servicio no tiene montos a cobrar.';
        }

        $pagos = $s->pagos()->with('estadoPago')->get()
            ->filter(fn (ServicioPago $p) => $p->estadoPago?->epa_codigo !== EstadoPago::RECHAZADO);

        if ($pagos->contains(fn (ServicioPago $p) => ! $p->esAnticipo())) {
            return 'Ya hay pagos registrados para el saldo del servicio: se cobra al contado.';
        }

        $facturaAnticipo = $s->facturaAnticipo()->first();

        if ($pagos->contains(fn (ServicioPago $p) => $p->esAnticipo()) && ! $facturaAnticipo) {
            return 'Hay un anticipo declarado sin factura: emití su factura de anticipo antes de pedir el crédito.';
        }

        if ($facturaAnticipo && $facturaAnticipo->ven_estado !== VentaCab::ESTADO_COBRADA) {
            return "El anticipo (factura {$facturaAnticipo->ven_nrodoc}) todavía no está cobrado: registrá su cobro antes de pedir el crédito.";
        }

        if ($monto <= 0) {
            return 'El anticipo ya cubre el total del servicio: no hay saldo para financiar.';
        }

        return null;
    }

    /** Anticipo cobrado y todavía disponible para aplicar en la factura final. */
    private function anticipoCobrado(SolicitudServicio $s): float
    {
        $factura = $s->facturaAnticipo()->first();

        if (! $factura || $factura->ven_estado !== VentaCab::ESTADO_COBRADA) {
            return 0.0;
        }

        return min(round($factura->disponibleAnticipo(), 2), round((float) $s->sse_total, 2));
    }

    private function descripcionLinea(SolicitudServicio $s, float $anticipo): string
    {
        return $anticipo > 0
            ? "Servicio técnico {$s->sse_numero} (saldo, descontado el anticipo)"
            : "Servicio técnico {$s->sse_numero}";
    }

    private function ivaPorDentro(float $monto): float
    {
        return round($monto * self::TASA_SERVICIO / (100 + self::TASA_SERVICIO));
    }

    /**
     * La solicitud más reciente del servicio, solo si terminó RECHAZADA o
     * ANULADA. Si después se generó otra (en curso o convertida), no se
     * muestra: el aviso dejaría de ser actual.
     */
    private function ultimaCerrada(SolicitudServicio $s): ?array
    {
        $ultima = $s->solicitudesCredito()->with('estado')->first();
        $codigo = $ultima?->estado?->esc_codigo;

        if (! in_array($codigo, [EstadoSolicitud::RECHAZADA, EstadoSolicitud::ANULADA], true)) {
            return null;
        }

        // Último movimiento del historial: el que dejó la solicitud cerrada.
        $cierre = $ultima->historial()->reorder('sch_fecha', 'desc')->orderByDesc('sch_id')->first();

        $motivo = $codigo === EstadoSolicitud::RECHAZADA
            ? trim(($ultima->etiquetaMotivoRechazo() ?? 'Rechazada')
                . ($ultima->scr_detrec ? ': ' . $ultima->scr_detrec : ''))
            : $cierre?->sch_observ;

        return $this->resumenSolicitud($ultima) + [
            'motivo' => $motivo ?: null,
            'fecha'  => $cierre?->sch_fecha
                ? \Illuminate\Support\Carbon::parse($cierre->sch_fecha)->format('Y-m-d')
                : null,
        ];
    }

    private function resumenSolicitud(SolicitudCredito $c): array
    {
        $c->loadMissing('estado');

        return [
            'scr_id'      => $c->scr_id,
            'numero'      => $c->scr_numero,
            'estado'      => $c->estado?->esc_codigo,
            'estado_desc' => $c->estado?->esc_descri,
            'canal'       => $c->scr_canal,
            'total'       => (float) $c->scr_total,
            'plazo'       => (int) $c->scr_plazo,
            'cuota'       => (float) $c->scr_cuomen,
            'vigencia'    => $c->scr_vighas?->format('Y-m-d'),
            'oferta_vigente'   => $c->ofertaVigente(),
            'plazo_vigente'    => $c->plazoVigente(),
        ];
    }
}
