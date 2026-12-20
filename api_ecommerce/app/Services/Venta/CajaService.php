<?php

namespace App\Services\Venta;

use App\Models\Configuracion\Sucursal;
use App\Models\Pedido\MetodoPago;
use App\Models\Servicio\ServicioPago;
use App\Models\Usuario;
use App\Models\Venta\AperturaCaja;
use App\Models\Venta\Arqueo;
use App\Models\Venta\ArqueoMedio;
use App\Models\Venta\Caja;
use App\Models\Venta\CierreCaja;
use App\Models\Venta\Denominacion;
use App\Models\Venta\DetalleArqueo;
use App\Models\Venta\Recibo;
use App\Models\Venta\VentaCab;
use App\Services\Servicio\SolicitudServicioService;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;

/**
 * Gestión básica de caja (RF-035): apertura, registro automático de los
 * cobros, arqueo y cierre. Sirve igual para pedidos, servicio técnico y
 * cuotas, porque todos cobran con un Recibo.
 *
 * El "movimiento de caja" es el propio recibo: al confirmarse un cobro,
 * se le asigna la apertura (rec_apeid) en la misma transacción. Si la
 * asignación falla, el cobro tampoco se registra. Anular el cobro deja el
 * recibo en estado 0 y deja de sumar: no hace falta un contramovimiento.
 *
 * Fuera de alcance (trabajo futuro): egresos de caja, retiros de efectivo
 * y devoluciones de dinero en efectivo. Por eso el efectivo esperado es
 * fondo inicial + cobros en efectivo, sin restas.
 */
class CajaService
{
    /** Diferencia de arqueo que se considera cero (redondeo de guaraníes). */
    public const TOLERANCIA = 0.5;

    public function __construct(private SolicitudServicioService $solicitudes) {}

    // ================================================================
    //  ¿El cobro entra por la caja física o por la virtual?
    // ================================================================

    /**
     * Servicio técnico: lo cobrado en el mostrador, el efectivo y el cheque
     * (que se entrega en la sucursal) pasan por la caja física.
     */
    public static function presencialServicio(ServicioPago $pago, ?MetodoPago $metodo): bool
    {
        return $pago->spa_canal === ServicioPago::CANAL_MOSTRADOR || self::presencialPorMedio($metodo);
    }

    /** Pedido web: solo el efectivo contra entrega y el cheque llegan a la caja física. */
    public static function presencialPedido(?MetodoPago $metodo): bool
    {
        return self::presencialPorMedio($metodo);
    }

    /**
     * Cuota: sin declaración web el cliente pagó en el local; con
     * declaración web solo el efectivo o el cheque entran a la caja física.
     */
    public static function presencialCuota(Recibo $recibo, ?MetodoPago $metodo): bool
    {
        return $recibo->rec_cpaid === null || self::presencialPorMedio($metodo);
    }

    private static function presencialPorMedio(?MetodoPago $metodo): bool
    {
        return $metodo !== null && ($metodo->esEfectivo() || $metodo->mpa_codigo === MetodoPago::CHEQUE);
    }

    // ================================================================
    //  Registro automático del cobro
    // ================================================================

    /**
     * Asigna el recibo a la apertura que corresponde. DEBE llamarse dentro
     * de la transacción que confirma el cobro.
     *
     * Presencial: la apertura abierta del usuario que cobra. Si no tiene
     * caja abierta, el cobro se rechaza: sin turno no hay arqueo posible.
     *
     * Web: la apertura automática del día de la caja virtual.
     */
    public function asignarCobro(Recibo $recibo, bool $presencial, Usuario $usuario, ?int $sucursalEsperada = null): void
    {
        $apertura = $presencial
            ? $this->aperturaParaCobroPresencial($usuario, $sucursalEsperada)
            : $this->aperturaVirtualPara($recibo);

        if ($apertura) {
            $recibo->update(['rec_apeid' => $apertura->ape_id]);
        }
    }

    private function aperturaParaCobroPresencial(Usuario $usuario, ?int $sucursalEsperada): AperturaCaja
    {
        // FOR UPDATE: si el cajero está cerrando el turno en este momento,
        // el cobro espera y luego ve la caja cerrada (no entra a un turno
        // ya arqueado).
        $apertura = AperturaCaja::abierta()
            ->where('ape_usuid', $usuario->usu_id)
            ->where('ape_auto', false)
            ->lockForUpdate()
            ->first();

        if (!$apertura) {
            throw ValidationException::withMessages([
                'caja' => 'No tenés una caja abierta. Abrí la caja (menú Caja) para registrar cobros presenciales.',
            ]);
        }

        if ($sucursalEsperada !== null && $apertura->ape_sucid !== $sucursalEsperada) {
            $sucursal = Sucursal::whereKey($sucursalEsperada)->value('suc_nombre') ?? "#{$sucursalEsperada}";

            throw ValidationException::withMessages([
                'caja' => "Este cobro corresponde a la sucursal {$sucursal} y tu caja abierta es de otra sucursal.",
            ]);
        }

        return $apertura;
    }

    private function aperturaVirtualPara(Recibo $recibo): ?AperturaCaja
    {
        $factura = VentaCab::find($recibo->rec_venid);
        $caja    = $this->cajaVirtualDe($factura);

        if (!$caja) {
            // No se bloquea un cobro web por falta de configuración: queda
            // sin turno y se avisa en el log para corregir las cajas.
            Log::warning('Caja: no hay una caja virtual activa para el cobro web', ['rec_id' => $recibo->rec_id]);

            return null;
        }

        return $this->aperturaVirtualDelDia($caja);
    }

    private function cajaVirtualDe(?VentaCab $factura): ?Caja
    {
        if ($factura?->ven_cajid) {
            $propia = Caja::whereKey($factura->ven_cajid)
                ->where('caj_tipo', Caja::TIPO_VIRTUAL)
                ->where('caj_estado', 1)
                ->first();

            if ($propia) {
                return $propia;
            }
        }

        return Caja::where('caj_tipo', Caja::TIPO_VIRTUAL)
            ->where('caj_estado', 1)
            ->when($factura?->ven_sucid, fn ($q, $suc) => $q->orderByRaw('caj_sucid = ? desc', [$suc]))
            ->orderBy('caj_id')
            ->first();
    }

    /**
     * La caja virtual se abre sola con el primer cobro web del día. Si
     * quedó abierto un turno de un día anterior (el comando no corrió),
     * se cierra primero.
     */
    public function aperturaVirtualDelDia(Caja $caja): AperturaCaja
    {
        // Serializa a los cobros simultáneos: solo uno crea la apertura.
        Caja::whereKey($caja->caj_id)->lockForUpdate()->first();

        $hoy     = now()->toDateString();
        $abierta = AperturaCaja::abierta()->where('ape_cajid', $caja->caj_id)->lockForUpdate()->first();

        if ($abierta && $abierta->ape_fecha->toDateString() === $hoy) {
            return $abierta;
        }

        if ($abierta) {
            $this->cerrarAutomatica($abierta);
        }

        return AperturaCaja::create([
            'ape_cajid'  => $caja->caj_id,
            'ape_sucid'  => $caja->caj_sucid,
            'ape_usuid'  => null,
            'ape_auto'   => true,
            'ape_fecha'  => $hoy,
            'ape_monini' => 0,
            'ape_estado' => AperturaCaja::ABIERTA,
            'ape_obs'    => 'Apertura automática de la caja virtual',
            'ape_creado' => now(),
        ]);
    }

    // ================================================================
    //  Apertura
    // ================================================================

    public function aperturaAbiertaDe(Usuario $usuario): ?AperturaCaja
    {
        return AperturaCaja::abierta()
            ->where('ape_usuid', $usuario->usu_id)
            ->where('ape_auto', false)
            ->with('caja.sucursal')
            ->first();
    }

    /** Cajas físicas que el usuario puede abrir: las de sus sucursales que no están en uso. */
    public function cajasDisponibles(Usuario $usuario): Collection
    {
        $sucursales = $this->solicitudes->sucursalesMostrador($usuario)->pluck('suc_id');

        return Caja::with('sucursal')
            ->where('caj_tipo', Caja::TIPO_FISICA)
            ->where('caj_estado', 1)
            ->whereIn('caj_sucid', $sucursales)
            ->whereNotExists(fn ($q) => $q->select(DB::raw(1))
                ->from('apertura_caja')
                ->whereColumn('ape_cajid', 'caj_id')
                ->where('ape_estado', AperturaCaja::ABIERTA))
            ->orderBy('caj_sucid')
            ->orderBy('caj_puntexp')
            ->get();
    }

    public function abrir(Usuario $usuario, int $cajaId, float $montoInicial, ?string $observacion): AperturaCaja
    {
        return DB::transaction(function () use ($usuario, $cajaId, $montoInicial, $observacion) {
            $caja = Caja::whereKey($cajaId)->lockForUpdate()->first();

            if (!$caja || $caja->caj_estado !== 1) {
                throw ValidationException::withMessages(['caja_id' => 'La caja no existe o está inactiva.']);
            }

            if ($caja->caj_tipo !== Caja::TIPO_FISICA) {
                throw ValidationException::withMessages([
                    'caja_id' => 'La caja virtual se abre y se cierra sola: no se abre a mano.',
                ]);
            }

            $permitidas = $this->solicitudes->sucursalesMostrador($usuario)->pluck('suc_id');

            if (!$permitidas->contains($caja->caj_sucid)) {
                throw ValidationException::withMessages([
                    'caja_id' => 'Solo podés abrir una caja de la sucursal en la que estás asignado.',
                ]);
            }

            if ($this->aperturaAbiertaDe($usuario)) {
                throw ValidationException::withMessages([
                    'caja_id' => 'Ya tenés una caja abierta: cerrala antes de abrir otra.',
                ]);
            }

            if (AperturaCaja::abierta()->where('ape_cajid', $caja->caj_id)->exists()) {
                throw ValidationException::withMessages([
                    'caja_id' => 'Esa caja ya está abierta por otro usuario.',
                ]);
            }

            return AperturaCaja::create([
                'ape_cajid'  => $caja->caj_id,
                'ape_sucid'  => $caja->caj_sucid,
                'ape_usuid'  => $usuario->usu_id,
                'ape_auto'   => false,
                'ape_fecha'  => now()->toDateString(),
                'ape_monini' => round($montoInicial, 2),
                'ape_estado' => AperturaCaja::ABIERTA,
                'ape_obs'    => $observacion,
                'ape_creado' => now(),
            ])->load('caja.sucursal');
        });
    }

    // ================================================================
    //  Resumen del turno
    // ================================================================

    /**
     * Totales del turno calculados desde sus recibos activos.
     *
     * @return array{fondo_inicial: float, efectivo_cobrado: float, efectivo_esperado: float,
     *               otros_medios: float, total_cobrado: float, cantidad_cobros: int,
     *               anulados: array{cantidad: int, total: float},
     *               medios: array<int, array{mpa_id: ?int, metodo: string, efectivo: bool, cantidad: int, total: float}>}
     */
    /**
     * Resumen del turno. Si el turno está cerrado se calcula «al cierre»:
     * cuenta también los recibos anulados después del cierre, porque en ese
     * momento estaban activos. Así las tarjetas coinciden con el cierre
     * guardado, y esas anulaciones se informan aparte.
     */
    public function resumen(AperturaCaja $apertura): array
    {
        $cerradaEn = $apertura->estaAbierta() ? null : $apertura->loadMissing('cierre')->cierre?->cie_creado;

        $porMedio = $this->recibosAlCierre(Recibo::where('rec_apeid', $apertura->ape_id), $cerradaEn)
            ->selectRaw('rec_mpaid, COUNT(*) AS cantidad, COALESCE(SUM(rec_monto), 0) AS total')
            ->groupBy('rec_mpaid')
            ->get();

        $metodos = MetodoPago::whereIn('mpa_id', $porMedio->pluck('rec_mpaid')->filter())->get()->keyBy('mpa_id');

        $medios = $porMedio->map(function ($fila) use ($metodos) {
            $metodo = $metodos->get($fila->rec_mpaid);

            return [
                'mpa_id'   => $fila->rec_mpaid ? (int) $fila->rec_mpaid : null,
                'metodo'   => $metodo?->mpa_descri ?? 'Sin medio',
                'efectivo' => $metodo?->esEfectivo() ?? false,
                'cantidad' => (int) $fila->cantidad,
                'total'    => round((float) $fila->total, 2),
            ];
        })->sortByDesc('efectivo')->values();

        $efectivo = round((float) $medios->where('efectivo', true)->sum('total'), 2);
        $total    = round((float) $medios->sum('total'), 2);
        $fondo    = round((float) $apertura->ape_monini, 2);

        $anulados = Recibo::where('rec_apeid', $apertura->ape_id)
            ->where('rec_estado', Recibo::ESTADO_ANULADO)
            ->selectRaw('COUNT(*) AS cantidad, COALESCE(SUM(rec_monto), 0) AS total')
            ->when($cerradaEn, fn ($q) => $q->selectRaw(
                'COUNT(*) FILTER (WHERE rec_fecanu >= ?) AS cant_post, '
                . 'COALESCE(SUM(rec_monto) FILTER (WHERE rec_fecanu >= ?), 0) AS total_post',
                [$cerradaEn, $cerradaEn]
            ))
            ->first();

        $cantPost  = (int) ($anulados->cant_post ?? 0);
        $totalPost = round((float) ($anulados->total_post ?? 0), 2);

        return [
            'fondo_inicial'     => $fondo,
            'efectivo_cobrado'  => $efectivo,
            'efectivo_esperado' => round($fondo + $efectivo, 2),
            'otros_medios'      => round($total - $efectivo, 2),
            'total_cobrado'     => $total,
            'cantidad_cobros'   => (int) $medios->sum('cantidad'),
            // Anulados antes del cierre (o en el turno abierto).
            'anulados'          => [
                'cantidad' => (int) ($anulados->cantidad ?? 0) - $cantPost,
                'total'    => round((float) ($anulados->total ?? 0) - $totalPost, 2),
            ],
            'al_cierre'           => $cerradaEn !== null,
            'anulados_post_cierre' => ['cantidad' => $cantPost, 'total' => $totalPost],
            'medios'            => $medios->all(),
        ];
    }

    /**
     * Recibos que cuentan para el turno: los activos y, si el turno está
     * cerrado, también los anulados después del cierre.
     */
    public function recibosAlCierre($query, $cerradaEn)
    {
        return $query->where(function ($q) use ($cerradaEn) {
            $q->where('rec_estado', Recibo::ESTADO_ACTIVO);

            if ($cerradaEn) {
                $q->orWhere(fn ($a) => $a->where('rec_estado', Recibo::ESTADO_ANULADO)
                    ->where('rec_fecanu', '>=', $cerradaEn));
            }
        });
    }

    // ================================================================
    //  Arqueo y cierre
    // ================================================================

    /**
     * @param array{monto_contado?: ?float, denominaciones?: array<int, array{den_id: int, cantidad: int}>,
     *              medios?: array<int, array{mpa_id: int, monto: float}>, observacion?: ?string} $datos
     */
    public function arquear(AperturaCaja $apertura, array $datos, Usuario $usuario): Arqueo
    {
        return DB::transaction(function () use ($apertura, $datos, $usuario) {
            $apertura = $this->bloquearParaOperar($apertura, $usuario);

            return $this->registrarArqueo($apertura, $datos, $usuario, Arqueo::PARCIAL);
        });
    }

    /** Cierre del turno: arqueo de cierre obligatorio + cierre_caja + apertura cerrada. */
    public function cerrar(AperturaCaja $apertura, array $datos, Usuario $usuario): CierreCaja
    {
        return DB::transaction(function () use ($apertura, $datos, $usuario) {
            $apertura = $this->bloquearParaOperar($apertura, $usuario);
            $arqueo   = $this->registrarArqueo($apertura, $datos, $usuario, Arqueo::CIERRE);

            $cierre = CierreCaja::create([
                'cie_apeid'  => $apertura->ape_id,
                'cie_usuid'  => $usuario->usu_id,
                'cie_auto'   => false,
                'cie_monsis' => $arqueo->arq_monsis,
                'cie_mondec' => $arqueo->arq_mondec,
                'cie_obs'    => $datos['observacion'] ?? null,
                'cie_creado' => now(),
            ]);

            $apertura->update(['ape_estado' => AperturaCaja::CERRADA]);

            return $cierre->refresh();
        });
    }

    /**
     * Cierre del sistema (caja virtual): no hay billetes que contar, así que
     * lo declarado es igual a lo registrado. DEBE llamarse en una transacción.
     */
    public function cerrarAutomatica(AperturaCaja $apertura): CierreCaja
    {
        $resumen = $this->resumen($apertura);

        $arqueo = Arqueo::create([
            'arq_apeid'  => $apertura->ape_id,
            'arq_usuid'  => null,
            'arq_tipo'   => Arqueo::CIERRE,
            'arq_monsis' => $resumen['efectivo_esperado'],
            'arq_mondec' => $resumen['efectivo_esperado'],
            'arq_obs'    => 'Cierre automático',
            'arq_creado' => now(),
        ]);

        $this->registrarMedios($arqueo, $resumen, []);

        $cierre = CierreCaja::create([
            'cie_apeid'  => $apertura->ape_id,
            'cie_usuid'  => null,
            'cie_auto'   => true,
            'cie_monsis' => $resumen['efectivo_esperado'],
            'cie_mondec' => $resumen['efectivo_esperado'],
            'cie_obs'    => 'Cierre automático',
            'cie_creado' => now(),
        ]);

        $apertura->update(['ape_estado' => AperturaCaja::CERRADA]);

        return $cierre;
    }

    /** Cierra las aperturas automáticas de días anteriores. Lo usa el scheduler. */
    public function cerrarVirtualesVencidas(): int
    {
        $ids = AperturaCaja::abierta()
            ->where('ape_auto', true)
            ->whereDate('ape_fecha', '<', now()->toDateString())
            ->pluck('ape_id');

        foreach ($ids as $id) {
            DB::transaction(function () use ($id) {
                $apertura = AperturaCaja::whereKey($id)->lockForUpdate()->first();

                if ($apertura?->estaAbierta()) {
                    $this->cerrarAutomatica($apertura);
                }
            });
        }

        return $ids->count();
    }

    // ---------- Internos ----------

    private function bloquearParaOperar(AperturaCaja $apertura, Usuario $usuario): AperturaCaja
    {
        $apertura = AperturaCaja::whereKey($apertura->ape_id)->lockForUpdate()->firstOrFail();

        if (!$apertura->estaAbierta()) {
            throw ValidationException::withMessages(['caja' => 'Esta caja ya está cerrada.']);
        }

        if ($apertura->ape_auto) {
            throw ValidationException::withMessages([
                'caja' => 'La caja virtual se cierra sola al terminar el día.',
            ]);
        }

        // El turno es del cajero; el administrador puede cerrar uno olvidado.
        if ($apertura->ape_usuid !== $usuario->usu_id && !$this->esAdministrador($usuario)) {
            throw ValidationException::withMessages([
                'caja' => 'Solo el usuario que abrió la caja (o un administrador) puede arquearla o cerrarla.',
            ]);
        }

        return $apertura;
    }

    private function registrarArqueo(AperturaCaja $apertura, array $datos, Usuario $usuario, int $tipo): Arqueo
    {
        $resumen  = $this->resumen($apertura);
        $esperado = $resumen['efectivo_esperado'];

        [$contado, $conteo] = $this->contado($datos);
        $diferencia = round($contado - $esperado, 2);

        if (abs($diferencia) > self::TOLERANCIA && blank($datos['observacion'] ?? null)) {
            throw ValidationException::withMessages([
                'observacion' => sprintf(
                    'Hay una diferencia de Gs. %s entre lo contado y lo esperado: explicá el motivo.',
                    number_format($diferencia, 0, ',', '.'),
                ),
            ]);
        }

        $arqueo = Arqueo::create([
            'arq_apeid'  => $apertura->ape_id,
            'arq_usuid'  => $usuario->usu_id,
            'arq_tipo'   => $tipo,
            'arq_monsis' => $esperado,
            'arq_mondec' => $contado,
            'arq_obs'    => $datos['observacion'] ?? null,
            'arq_creado' => now(),
        ]);

        foreach ($conteo as $denId => $cantidad) {
            DetalleArqueo::create(['dar_arqid' => $arqueo->arq_id, 'dar_denid' => $denId, 'dar_cantid' => $cantidad]);
        }

        $this->registrarMedios($arqueo, $resumen, $datos['medios'] ?? []);

        return $arqueo->refresh();
    }

    /**
     * Efectivo contado. Con denominaciones manda la suma de billetes y
     * monedas; sin ellas, el total que declara el cajero.
     *
     * @return array{0: float, 1: array<int, int>} [total, den_id => cantidad]
     */
    private function contado(array $datos): array
    {
        $conteo = collect($datos['denominaciones'] ?? [])
            ->filter(fn ($d) => (int) ($d['cantidad'] ?? 0) > 0)
            ->mapWithKeys(fn ($d) => [(int) $d['den_id'] => (int) $d['cantidad']]);

        if ($conteo->isEmpty()) {
            if (!isset($datos['monto_contado']) || $datos['monto_contado'] === '') {
                throw ValidationException::withMessages([
                    'monto_contado' => 'Ingresá el efectivo contado o la cantidad de billetes y monedas.',
                ]);
            }

            return [round((float) $datos['monto_contado'], 2), []];
        }

        $valores = Denominacion::whereIn('den_id', $conteo->keys())->where('den_estado', 1)->pluck('den_valor', 'den_id');

        if ($valores->count() !== $conteo->count()) {
            throw ValidationException::withMessages(['denominaciones' => 'Hay billetes o monedas que no existen o están inactivos.']);
        }

        $total = $conteo->reduce(fn ($suma, $cantidad, $denId) => $suma + $cantidad * (float) $valores[$denId], 0.0);

        return [round($total, 2), $conteo->all()];
    }

    /** Control informativo de los medios que no son efectivo. */
    private function registrarMedios(Arqueo $arqueo, array $resumen, array $declarados): void
    {
        $declarados = collect($declarados)->mapWithKeys(fn ($m) => [(int) $m['mpa_id'] => round((float) $m['monto'], 2)]);

        $sistema = collect($resumen['medios'])
            ->filter(fn ($m) => !$m['efectivo'] && $m['mpa_id'] !== null)
            ->mapWithKeys(fn ($m) => [$m['mpa_id'] => $m['total']]);

        foreach ($sistema->keys()->merge($declarados->keys())->unique() as $mpaId) {
            $registrado = (float) ($sistema[$mpaId] ?? 0);

            ArqueoMedio::create([
                'arm_arqid'  => $arqueo->arq_id,
                'arm_mpaid'  => $mpaId,
                'arm_monsis' => $registrado,
                'arm_mondec' => $declarados[$mpaId] ?? $registrado,
            ]);
        }
    }

    private function esAdministrador(Usuario $usuario): bool
    {
        return $usuario->rol?->rol_descri === 'Administrador';
    }
}
