<?php

namespace App\Http\Controllers\Admin\Venta;

use App\Http\Controllers\Controller;
use App\Http\Requests\Venta\AbrirCajaRequest;
use App\Http\Requests\Venta\ArqueoCajaRequest;
use App\Models\Usuario;
use App\Models\Venta\AperturaCaja;
use App\Models\Venta\Arqueo;
use App\Models\Venta\Caja;
use App\Models\Venta\Denominacion;
use App\Models\Venta\Recibo;
use App\Services\Venta\CajaService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Pantalla «Caja» del panel (RF-035): apertura, resumen del turno, arqueo,
 * cierre e historial. Los cobros no se cargan acá: se registran solos al
 * confirmarse en pedidos, servicio técnico o cuentas a cobrar.
 */
class CajaController extends Controller
{
    public function __construct(private CajaService $caja) {}

    /** GET /admin/caja/estado — turno abierto del usuario y lo necesario para abrir o arquear. */
    public function estado(): JsonResponse
    {
        $usuario  = $this->usuario();
        $apertura = $this->caja->aperturaAbiertaDe($usuario);

        return response()->json([
            'data' => [
                'apertura'       => $apertura ? $this->serializarApertura($apertura, true) : null,
                'cajas_disponibles' => $this->caja->cajasDisponibles($usuario)->map(fn (Caja $c) => $this->serializarCaja($c))->values(),
                'cajas'          => Caja::with('sucursal')->where('caj_estado', 1)->orderBy('caj_sucid')->orderBy('caj_puntexp')
                    ->get()->map(fn (Caja $c) => $this->serializarCaja($c))->values(),
                'denominaciones' => Denominacion::where('den_estado', 1)->where('den_moneda', 'PYG')
                    ->orderByDesc('den_valor')->get(['den_id', 'den_valor', 'den_tipo'])
                    ->map(fn ($d) => ['den_id' => $d->den_id, 'valor' => (float) $d->den_valor, 'tipo' => $d->den_tipo])
                    ->values(),
            ],
        ]);
    }

    /** POST /admin/caja/abrir */
    public function abrir(AbrirCajaRequest $request): JsonResponse
    {
        $datos    = $request->validated();
        $apertura = $this->caja->abrir(
            $this->usuario(),
            (int) $datos['caja_id'],
            (float) $datos['monto_inicial'],
            $datos['observacion'] ?? null,
        );

        return response()->json([
            'message' => "Caja abierta: {$apertura->caja->caj_descri}.",
            'data'    => $this->serializarApertura($apertura, true),
        ], 201);
    }

    /** GET /admin/caja/aperturas — historial de turnos con filtros. */
    public function index(Request $request): JsonResponse
    {
        $request->validate([
            'desde'    => ['nullable', 'date_format:Y-m-d'],
            'hasta'    => ['nullable', 'date_format:Y-m-d'],
            'estado'   => ['nullable', 'in:1,2'],
            'caja_id'  => ['nullable', 'integer'],
            'tipo'     => ['nullable', 'in:1,2'],
            'per_page' => ['nullable', 'integer', 'min:5', 'max:100'],
        ]);

        // Turno cerrado: total «al cierre» (incluye lo anulado después del
        // cierre), igual que el resumen del detalle.
        $cobrado = Recibo::selectRaw('COALESCE(SUM(rec_monto), 0)')
            ->whereColumn('rec_apeid', 'apertura_caja.ape_id')
            ->where(fn ($q) => $q->where('rec_estado', Recibo::ESTADO_ACTIVO)
                ->orWhere(fn ($a) => $a->where('rec_estado', Recibo::ESTADO_ANULADO)
                    ->whereExists(fn ($c) => $c->selectRaw('1')->from('cierre_caja')
                        ->whereColumn('cierre_caja.cie_apeid', 'apertura_caja.ape_id')
                        ->whereColumn('recibo.rec_fecanu', '>=', 'cierre_caja.cie_creado'))));

        $pagina = AperturaCaja::query()
            ->select('apertura_caja.*')
            ->selectSub($cobrado, 'total_cobrado')
            ->with(['caja.sucursal', 'usuario.persona', 'cierre'])
            ->when($request->desde, fn ($q, $v) => $q->whereDate('ape_fecha', '>=', $v))
            ->when($request->hasta, fn ($q, $v) => $q->whereDate('ape_fecha', '<=', $v))
            ->when($request->estado, fn ($q, $v) => $q->where('ape_estado', (int) $v))
            ->when($request->caja_id, fn ($q, $v) => $q->where('ape_cajid', (int) $v))
            ->when($request->tipo, fn ($q, $v) => $q->whereHas('caja', fn ($c) => $c->where('caj_tipo', (int) $v)))
            ->orderByDesc('ape_creado')
            ->orderByDesc('ape_id')
            ->paginate((int) ($request->per_page ?? 15));

        return response()->json([
            'data' => collect($pagina->items())->map(fn (AperturaCaja $a) => $this->serializarApertura($a, false) + [
                'total_cobrado' => round((float) $a->total_cobrado, 2),
            ])->values(),
            'meta' => [
                'current_page' => $pagina->currentPage(),
                'last_page'    => $pagina->lastPage(),
                'total'        => $pagina->total(),
                'per_page'     => $pagina->perPage(),
            ],
        ]);
    }

    /** GET /admin/caja/aperturas/{id} — detalle del turno: resumen, cobros, arqueos y cierre. */
    public function show(int $id): JsonResponse
    {
        $apertura = AperturaCaja::with(['caja.sucursal', 'usuario.persona', 'cierre.usuario.persona'])->find($id);

        if (!$apertura) {
            return response()->json(['message' => 'Turno de caja no encontrado.'], 404);
        }

        $cerradaEn = $apertura->cierre?->cie_creado;

        $recibos = Recibo::with([
                'metodoPago:mpa_id,mpa_codigo,mpa_descri,mpa_efectv',
                'factura:ven_id,ven_establec,ven_puntoexp,ven_numero,ven_pedid,ven_sseid',
                'factura.pedido:ped_id,ped_numero',
                'factura.servicio:sse_id,sse_numero',
                'cobradoPor.persona',
            ])
            ->withCount('detalle')
            ->where('rec_apeid', $apertura->ape_id)
            ->orderBy('rec_feccob')
            ->orderBy('rec_id')
            ->get()
            ->map(fn (Recibo $r) => [
                'rec_id'      => $r->rec_id,
                'numero'      => $r->rec_numero,
                'factura'     => $r->factura?->ven_nrodoc,
                'origen'      => $this->origen($r),
                'referencia'  => $r->factura?->pedido?->ped_numero ?? $r->factura?->servicio?->sse_numero,
                'metodo'      => $r->metodoPago?->mpa_descri,
                'efectivo'    => $r->metodoPago?->esEfectivo() ?? false,
                'monto'       => round((float) $r->rec_monto, 2),
                'cobrado_en'  => $r->rec_feccob?->toDateTimeString(),
                'cobrado_por' => $r->cobradoPor?->persona?->nombre_completo,
                'estado'      => $r->rec_estado,
                'anulado_en'  => $r->rec_fecanu?->toDateTimeString(),
                'motivo_anulacion'    => $r->rec_motanu,
                'anulado_post_cierre' => $r->estaAnulado() && $cerradaEn && $r->rec_fecanu && $r->rec_fecanu->gte($cerradaEn),
            ]);

        $arqueos = Arqueo::with(['detalle.denominacion', 'medios.metodoPago', 'usuario.persona'])
            ->where('arq_apeid', $apertura->ape_id)
            ->orderBy('arq_creado')
            ->get()
            ->map(fn (Arqueo $a) => [
                'arq_id'     => $a->arq_id,
                'tipo'       => $a->arq_tipo === Arqueo::CIERRE ? 'CIERRE' : 'PARCIAL',
                'fecha'      => $a->arq_creado?->toDateTimeString(),
                'usuario'    => $a->usuario?->persona?->nombre_completo ?? 'Sistema',
                'esperado'   => round((float) $a->arq_monsis, 2),
                'contado'    => round((float) $a->arq_mondec, 2),
                'diferencia' => round((float) $a->arq_difere, 2),
                'observacion' => $a->arq_obs,
                'denominaciones' => $a->detalle->map(fn ($d) => [
                    'valor'    => (float) $d->denominacion?->den_valor,
                    'cantidad' => $d->dar_cantid,
                    'subtotal' => (float) $d->denominacion?->den_valor * $d->dar_cantid,
                ])->sortByDesc('valor')->values(),
                'medios' => $a->medios->map(fn ($m) => [
                    'metodo'     => $m->metodoPago?->mpa_descri,
                    'registrado' => (float) $m->arm_monsis,
                    'declarado'  => (float) $m->arm_mondec,
                    'diferencia' => (float) $m->arm_difere,
                ])->values(),
            ]);

        return response()->json([
            'data' => $this->serializarApertura($apertura, true) + [
                'recibos' => $recibos,
                'arqueos' => $arqueos,
            ],
        ]);
    }

    /** POST /admin/caja/aperturas/{id}/arqueo — arqueo parcial (no cierra). */
    public function arquear(ArqueoCajaRequest $request, int $id): JsonResponse
    {
        $apertura = AperturaCaja::findOrFail($id);
        $arqueo   = $this->caja->arquear($apertura, $request->validated(), $this->usuario());

        return response()->json([
            'message' => $this->mensajeDiferencia('Arqueo registrado', (float) $arqueo->arq_difere),
            'data'    => $this->serializarApertura($apertura->refresh(), true),
        ], 201);
    }

    /** POST /admin/caja/aperturas/{id}/cerrar — arqueo de cierre y cierre del turno. */
    public function cerrar(ArqueoCajaRequest $request, int $id): JsonResponse
    {
        $apertura = AperturaCaja::findOrFail($id);
        $cierre   = $this->caja->cerrar($apertura, $request->validated(), $this->usuario());

        return response()->json([
            'message' => $this->mensajeDiferencia('Caja cerrada', (float) $cierre->cie_difere),
            'data'    => ['ape_id' => $apertura->ape_id, 'cie_id' => $cierre->cie_id],
        ]);
    }

    // ---------- Serialización ----------

    private function serializarApertura(AperturaCaja $a, bool $conResumen): array
    {
        $a->loadMissing(['caja.sucursal', 'usuario.persona', 'cierre']);

        $datos = [
            'ape_id'        => $a->ape_id,
            'caja'          => $a->caja ? $this->serializarCaja($a->caja) : null,
            'usuario'       => $a->usuario?->persona?->nombre_completo ?? ($a->ape_auto ? 'Sistema' : null),
            'ape_usuid'     => $a->ape_usuid,
            'automatica'    => $a->ape_auto,
            'fecha'         => $a->ape_fecha?->toDateString(),
            'abierta_en'    => $a->ape_creado?->toDateTimeString(),
            'fondo_inicial' => round((float) $a->ape_monini, 2),
            'estado'        => $a->estaAbierta() ? 'ABIERTA' : 'CERRADA',
            'observacion'   => $a->ape_obs,
            // Un turno abierto de un día anterior: la pantalla avisa que falta cerrarlo.
            'de_dia_anterior' => $a->estaAbierta() && $a->ape_fecha?->toDateString() < now()->toDateString(),
            'cierre'        => $a->cierre ? [
                'fecha'       => $a->cierre->cie_creado?->toDateTimeString(),
                'usuario'     => $a->cierre->usuario?->persona?->nombre_completo ?? ($a->cierre->cie_auto ? 'Sistema' : null),
                'automatico'  => $a->cierre->cie_auto,
                'esperado'    => round((float) $a->cierre->cie_monsis, 2),
                'declarado'   => round((float) $a->cierre->cie_mondec, 2),
                'diferencia'  => round((float) $a->cierre->cie_difere, 2),
                'observacion' => $a->cierre->cie_obs,
            ] : null,
        ];

        if ($conResumen) {
            $datos['resumen'] = $this->caja->resumen($a);
        }

        return $datos;
    }

    private function serializarCaja(Caja $c): array
    {
        return [
            'caj_id'    => $c->caj_id,
            'descripcion' => $c->caj_descri,
            'punto'     => $c->caj_puntexp,
            'tipo'      => $c->caj_tipo === Caja::TIPO_FISICA ? 'FISICA' : 'VIRTUAL',
            'sucursal'  => $c->sucursal?->suc_nombre,
        ];
    }

    private function origen(Recibo $r): string
    {
        return match (true) {
            $r->rec_spaid !== null    => 'Servicio técnico',
            $r->rec_ppaid !== null    => 'Pedido',
            $r->detalle_count > 0     => 'Cuota',
            default                   => 'Otro',
        };
    }

    private function mensajeDiferencia(string $accion, float $diferencia): string
    {
        if (abs($diferencia) <= CajaService::TOLERANCIA) {
            return "{$accion}: el efectivo coincide.";
        }

        $tipo = $diferencia > 0 ? 'sobrante' : 'faltante';

        return sprintf('%s con %s de Gs. %s.', $accion, $tipo, number_format(abs($diferencia), 0, ',', '.'));
    }

    private function usuario(): Usuario
    {
        return auth('api')->user();
    }
}
