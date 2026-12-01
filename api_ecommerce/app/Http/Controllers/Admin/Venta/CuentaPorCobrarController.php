<?php

namespace App\Http\Controllers\Admin\Venta;

use App\Http\Controllers\Controller;
use App\Http\Requests\Venta\AnularCobroCuotaRequest;
use App\Http\Requests\Venta\GenerarReciboCuotaRequest;
use App\Http\Requests\Venta\RechazarChequeCuotaRequest;
use App\Http\Requests\Venta\RechazarPagoCuotaRequest;
use App\Http\Requests\Venta\RecibirChequeCuotaRequest;
use App\Http\Requests\Venta\RegistrarCobroCuotaRequest;
use App\Http\Requests\Venta\ValidarComprobanteCuotaRequest;
use App\Http\Resources\Venta\CuentaCobrarDetalleResource;
use App\Http\Resources\Venta\CuentaPorCobrarResource;
use App\Models\Pedido\EstadoPago;
use App\Models\Pedido\MotivoRechazoPago;
use App\Models\Pedido\PagoCheque;
use App\Models\Venta\CtaCobrar;
use App\Models\Venta\CuotaPago;
use App\Models\Venta\CuotaPagoDetalle;
use App\Models\Venta\CuotaPagoMedio;
use App\Models\Venta\Recibo;
use App\Models\Venta\VentaCab;
use App\Services\Credito\ComposicionCuotaService;
use App\Services\Venta\CtaCobrarService;
use App\Services\Venta\CuotaVerificacionService;
use App\Services\Venta\HistorialCuentaService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;
use App\Http\Requests\Venta\ReenviarReciboRequest;
use App\Services\Venta\ReciboEnvioService;
use RuntimeException;

use App\Models\Pedido\Pedido;
use Illuminate\Support\Carbon;

/**
 * Cuentas a Cobrar: cartera de ventas a crédito y gestión del cobro de
 * cada cuenta.
 *
 * La gestión replica el ciclo de Gestión de Pedidos, con el recibo en el
 * lugar que ahí ocupa la factura:
 *
 *   1. COMPROBANTE  -> validar / rechazar lo que declaró el cliente
 *   2. RECIBO       -> [Generar Recibo] emite el documento numerado
 *   3. PAGO         -> [Registrar cobro] da la cuota por saldada
 *
 * El controlador no persiste nada por su cuenta: delega en
 * CuotaVerificacionService y CtaCobrarService, que son los que abren la
 * transacción. Todas las acciones devuelven el detalle completo, para que
 * la pantalla se refresque con el payload de la respuesta.
 */
class CuentaPorCobrarController extends Controller
{
    /**
     * Eager loading del detalle.
     *
     * cuotas.reciboVigente queda FUERA a propósito: es un HasOneThrough con
     * orderBy + limit(1), y en una carga anticipada ese limit se aplica a
     * la consulta combinada, devolviendo una sola fila para todas las
     * cuotas. Se resuelve cuota por cuota en CtaCobrarResource; con un
     * cronograma de 3 a 12 filas el costo es irrelevante y el dato es
     * correcto.
     */
        private const RELACIONES_DETALLE = [
        'cuotas',

        // Tarjeta Datos del Cliente: el teléfono y el correo salen de los
        // contactos de la persona cuando la factura no los trae.
        'cliente.persona.contactos',
        'cliente.persona.usuario',
        'cliente.tipoCliente',

        // Tarjeta Factura a crédito: estado de la declaración electrónica.
        'fe',

        // Tarjeta Origen de la deuda, y el desglose por producto de cada
        // cuota, que se reconstruye desde el detalle de la solicitud.
        'pedido.solicitudCredito.detalles',

        // Historial: quién emitió la factura.
        'usuario.persona',
    ];

    public function __construct(
        private CtaCobrarService $service,
        private CuotaVerificacionService $verificacion,
        private ComposicionCuotaService $composicion,
        private HistorialCuentaService $historial,
        private ReciboEnvioService $envios,
    ) {
    }

    // ================================================================
    //  Cartera
    // ================================================================

    /**
     * GET /api/admin/cuentas-por-cobrar?search=&cliente=&estado=&desde=&hasta=
     *
     * estado: pendientes (default) | vencidas | todas
     */
    public function index(Request $request): JsonResponse
    {
        $pendiente = fn ($q) => $q->where('cco_estado', CtaCobrar::ESTADO_PENDIENTE);
        $hoy       = now()->toDateString();

        // Próximo vencimiento y saldo pendiente de la factura, como subconsultas
        // correlacionadas: los filtros y el orden se resuelven en SQL para poder
        // paginar. Antes se traía TODA la cartera con get() y se filtraba en PHP,
        // lo que agotaba el memory_limit con muchas facturas a crédito.
        $estadoPend = CtaCobrar::ESTADO_PENDIENTE;
        $proxVenc   = '(SELECT MIN(c.cco_vencim) FROM cta_cobrar c
                         WHERE c.cco_venid = venta_cab.ven_id AND c.cco_estado = ?)';
        $saldoPend  = '(SELECT COALESCE(SUM(c.cco_saldo), 0) FROM cta_cobrar c
                         WHERE c.cco_venid = venta_cab.ven_id AND c.cco_estado = ?)';

        $base = VentaCab::query()
            ->where('ven_condicion', VentaCab::CONDICION_CREDITO)
            ->vigente();

        if ($request->filled('cliente')) {
            $base->where('ven_cliid', $request->cliente);
        }

        // Origen de la deuda: pedido a crédito o servicio técnico financiado.
        match ($request->query('origen')) {
            'PEDIDO'   => $base->whereNull('ven_sseid'),
            'SERVICIO' => $base->whereNotNull('ven_sseid'),
            default    => null,
        };

        if ($request->filled('search')) {
            $search = '%' . strtolower($request->search) . '%';

            $base->where(function ($q) use ($search) {
                $q->whereRaw('LOWER(ven_razonsocial) LIKE ?', [$search])
                  ->orWhereRaw('LOWER(ven_ruc) LIKE ?', [$search])
                  ->orWhereRaw('LOWER(ven_ci) LIKE ?', [$search])
                  ->orWhereRaw("LOWER(ven_establec || '-' || ven_puntoexp || '-' || ven_numero) LIKE ?", [$search])
                  ->orWhereHas('cliente.persona', function ($p) use ($search) {
                      $p->whereRaw("LOWER(per_nombr1 || ' ' || per_apell1) LIKE ?", [$search])
                        ->orWhereRaw('LOWER(CAST(per_cedula AS TEXT)) LIKE ?', [$search]);
                  });
            });
        }

        $estado = $request->input('estado', 'pendientes');

        if ($estado === 'vencidas') {
            $base->whereRaw("{$proxVenc} < ?", [$estadoPend, $hoy]);
        } elseif ($estado !== 'todas') {
            $base->whereRaw("{$saldoPend} > 0", [$estadoPend]);
        }

        // Rango sobre el proximo vencimiento: "que me vence esta semana".
        if ($request->filled('desde')) {
            $base->whereRaw("{$proxVenc} >= ?", [$estadoPend, $request->desde]);
        }

        if ($request->filled('hasta')) {
            $base->whereRaw("{$proxVenc} <= ?", [$estadoPend, $request->hasta]);
        }

        // Totales de TODA la cartera filtrada (no solo de la página visible).
        $totales = [
            'facturas' => (clone $base)->count(),
            'saldo'    => round((float) CtaCobrar::where('cco_estado', $estadoPend)
                ->whereIn('cco_venid', (clone $base)->select('ven_id'))
                ->sum('cco_saldo'), 2),
            'vencidas' => (clone $base)->whereRaw("{$proxVenc} < ?", [$estadoPend, $hoy])->count(),
        ];

        $perPage  = min(max((int) $request->query('per_page', 25), 5), 100);
        $facturas = (clone $base)
            ->withCount(['cuotas as cco_total'])
            ->withCount(['cuotas as cco_pendientes' => $pendiente])
            ->withSum(['cuotas as cco_saldo' => $pendiente], 'cco_saldo')
            ->withMin(['cuotas as cco_proxvencim' => $pendiente], 'cco_vencim')
            // Nombre y documento del cliente salen de su ficha cuando la factura
            // no guardó el dato: se carga de una vez para no consultar fila por fila.
            ->with(['cliente.persona', 'pedido:ped_id,ped_numero', 'servicio:sse_id,sse_numero'])
            // Las que no vencen nada van al final de la lista.
            ->orderByRaw("{$proxVenc} ASC NULLS LAST", [$estadoPend])
            ->orderByDesc('ven_id')
            ->paginate($perPage);

        // El recurso lee ven_cli_razon / ven_cli_doc: se completan con la ficha
        // del cliente para que la columna Cliente nunca quede vacía.
        foreach ($facturas->items() as $f) {
            $f->setAttribute('ven_cli_razon', $this->nombreCliente($f));
            $f->setAttribute('ven_cli_doc', $this->documentoCliente($f));
        }

        return response()->json([
            'data'    => CuentaPorCobrarResource::collection($facturas->items()),
            'meta'    => [
                'current_page' => $facturas->currentPage(),
                'last_page'    => $facturas->lastPage(),
                'per_page'     => $facturas->perPage(),
                'total'        => $facturas->total(),
                'from'         => $facturas->firstItem(),
                'to'           => $facturas->lastItem(),
            ],
            'totales' => $totales,
        ], 200);
    }

    /**
     * GET /api/admin/cuentas-por-cobrar/config
     *
     * Combos de la cartera: clientes con al menos una venta a crédito y
     * métodos de pago para el formulario de cobro.
     */
    public function config(): JsonResponse
    {
        // Nombre desde la ficha de la persona: la factura no siempre lo guarda.
        $clientes = DB::table('venta_cab as v')
            ->join('cliente as c', 'c.cli_id', '=', 'v.ven_cliid')
            ->join('persona as p', 'p.per_id', '=', 'c.cli_perid')
            ->where('v.ven_condicion', VentaCab::CONDICION_CREDITO)
            ->whereNotIn('v.ven_estado', [VentaCab::ESTADO_ANULADA])
            ->selectRaw("v.ven_cliid, TRIM(COALESCE(p.per_nombr1, '') || ' ' || COALESCE(p.per_apell1, '')) AS ven_cli_razon")
            ->distinct()
            ->orderBy('ven_cli_razon')
            ->get();

        $metodos = DB::table('metodo_pago')
            ->where('mpa_estado', 1)
            ->orderBy('mpa_descri')
            ->get(['mpa_id', 'mpa_descri', 'mpa_codigo']);

        return response()->json([
            'clientes' => $clientes,
            'metodos'  => $metodos,
        ], 200);
    }

    /**
     * GET /api/admin/cuentas-por-cobrar/gestion/config
     *
     * Catálogos de la pantalla de gestión. Los motivos se sirven separados
     * por ámbito: el modal del comprobante no debe ofrecer «El titular del
     * cheque no coincide» ni el del cheque «El comprobante es ilegible».
     * Filtrarlos en Angular dejaría la regla repetida en dos lugares.
     */
    public function configGestion(): JsonResponse
    {
        $motivos = MotivoRechazoPago::activos()->orderBy('mrp_id')->get();

        $mapear = fn ($coleccion) => $coleccion
            ->map(fn (MotivoRechazoPago $m) => [
                'mrp_id'      => $m->mrp_id,
                'mrp_codigo'  => $m->mrp_codigo,
                'mrp_descri'  => $m->mrp_descri,
                'mrp_requdet' => $m->mrp_requdet,
            ])
            ->values();

        return response()->json([
            'motivos_rechazo' => $mapear(
                $motivos->filter(fn ($m) => $m->aplicaA(MotivoRechazoPago::AMBITO_COMPROBANTE))
            ),
            'motivos_rechazo_cheque' => $mapear(
                $motivos->filter(fn ($m) => $m->aplicaA(MotivoRechazoPago::AMBITO_CHEQUE))
            ),

            'cheque' => [
                'tipos'       => PagoCheque::DESCRIPCIONES,
                'estados'     => PagoCheque::ESTADOS,
                'horas_plazo' => PagoCheque::HORAS_PLAZO,
            ],

            'metodos' => DB::table('metodo_pago')
                ->where('mpa_estado', 1)
                ->orderBy('mpa_descri')
                ->get(['mpa_id', 'mpa_descri', 'mpa_codigo']),
        ], 200);
    }

    // ================================================================
    //  Detalle
    // ================================================================

    /**
     * GET /api/admin/cuentas-por-cobrar/{venta}?cuota={cco_id}
     *
     * Sin ?cuota se muestra la operación en curso. Con ?cuota, las tarjetas
     * Comprobante, Recibo y Pago muestran lo de ESA cuota (consulta).
     */
    public function show(Request $request, int $venta): JsonResponse
    {
        $factura = $this->facturaACredito($venta);

        if ($factura instanceof JsonResponse) {
            return $factura;
        }

        $cuota = $request->filled('cuota') ? (int) $request->query('cuota') : null;

        return response()->json(['data' => $this->serializar($factura, $cuota)], 200);
    }
    
    // ================================================================
    //  1. Tarjeta Comprobante
    // ================================================================

    /**
     * POST /api/admin/cuentas-por-cobrar/medios/{medio}/comprobante/validar
     *
     * Primer paso del ciclo: el admin da por bueno el comprobante. No
     * salda la cuota ni mueve plata, sólo habilita [Generar Recibo].
     */
    public function validarComprobante(ValidarComprobanteCuotaRequest $request, int $medio): JsonResponse
    {
        $actualizado = $this->verificacion->validarComprobante(
            $medio,
            $request->validated(),
            auth('api')->user(),
        );

        return response()->json([
            'message' => 'Comprobante validado. Ya se puede generar el recibo.',
            'data'    => $this->serializarDesdeMedio($actualizado),
        ], 200);
    }

    /**
     * POST /api/admin/cuentas-por-cobrar/medios/{medio}/rechazar
     */
    public function rechazarPago(RechazarPagoCuotaRequest $request, int $medio): JsonResponse
    {
        $actualizado = $this->verificacion->rechazarComprobante(
            $medio,
            $request->validated(),
            auth('api')->user(),
        );

        return response()->json([
            'message' => 'Pago rechazado. El cliente podrá declarar el pago de nuevo.',
            'data'    => $this->serializarDesdeMedio($actualizado),
        ], 200);
    }

    /**
     * POST /api/admin/cuentas-por-cobrar/medios/{medio}/cheque/recibir
     */
    public function recibirCheque(RecibirChequeCuotaRequest $request, int $medio): JsonResponse
    {
        $actualizado = $this->verificacion->confirmarRecepcionCheque(
            $medio,
            $request->validated(),
            auth('api')->user(),
        );

        return response()->json([
            'message' => 'Recepción del cheque confirmada.',
            'data'    => $this->serializarDesdeMedio($actualizado),
        ], 200);
    }

    /**
     * POST /api/admin/cuentas-por-cobrar/medios/{medio}/cheque/rechazar
     */
    public function rechazarCheque(RechazarChequeCuotaRequest $request, int $medio): JsonResponse
    {
        $actualizado = $this->verificacion->rechazarCheque(
            $medio,
            $request->validated(),
            auth('api')->user(),
        );

        return response()->json([
            'message' => 'Cheque rechazado. La cuota sigue pendiente y el cliente puede declarar otro pago.',
            'data'    => $this->serializarDesdeMedio($actualizado),
        ], 200);
    }

    /**
     * GET /api/admin/cuentas-por-cobrar/medios/{medio}/comprobante
     *
     * Sirve el comprobante por la API en lugar de exponer /storage: el
     * comprobante bancario de un cliente no puede quedar accesible por URL
     * pública sin autenticación. Los comprobantes de cuotas viven en el
     * disco 'local' (ver CuotaPagoService), no en 'public'.
     */
    public function comprobante(int $medio): StreamedResponse
    {
        $registro = CuotaPagoMedio::with('comprobante')->findOrFail($medio);
        $archivo  = $registro->comprobante?->ccm_archiv;

        abort_if(!$archivo, 404, 'Este pago no tiene comprobante cargado.');

        $disco = Storage::disk('local');

        abort_if(
            !$disco->exists($archivo),
            404,
            'El archivo del comprobante ya no está disponible en el servidor.'
        );

        return $disco->response($archivo, basename($archivo));
    }

    // ================================================================
    //  2. Tarjeta Recibo
    // ================================================================

    /**
     * POST /api/admin/cuentas-por-cobrar/recibos/generar
     *
     * Emite el recibo de las cuotas indicadas. Las cuotas viajan en el
     * cuerpo, no en la URL: un recibo puede cubrir varias.
     */
    public function generarRecibo(GenerarReciboCuotaRequest $request): JsonResponse
    {
        $recibo = $this->service->generarRecibo(
            $request->validated()['cuotas'],
            auth('api')->user(),
        );

        $factura = $this->facturaDeRecibo($recibo);

        // El correo del cliente puede venir de la factura o de sus contactos:
        // se toma el mismo que muestra la tarjeta Datos del Cliente.
        $previo  = $this->serializar($factura);
        $destino = $factura->ven_email ?: ($previo['cliente']['correo'] ?? null);

        // Un fallo de correo NO deshace el recibo: queda emitido y el admin
        // puede usar [Reenviar recibo].
        $envio = $this->envios->enviarAlGenerar($recibo, $destino);

        $mensaje = $envio['enviado']
            ? "Recibo {$recibo->rec_numero} emitido y enviado a {$envio['detalle']}."
            : "Recibo {$recibo->rec_numero} emitido. Ya se puede registrar el cobro.";

        return response()->json([
            'message' => $mensaje,
            'envio'   => $envio,
            'data'    => $this->serializar($this->facturaDeRecibo($recibo)),
        ], 201);
    }

    // ================================================================
    //  3. Tarjeta Pago
    // ================================================================

    /**
     * POST /api/admin/cuentas-por-cobrar/recibos/{recibo}/cobrar
     *
     * Registra el cobro contra un recibo emitido: las cuotas quedan
     * COBRADAS y la declaración del cliente se confirma.
     */
    public function registrarCobro(RegistrarCobroCuotaRequest $request, int $recibo): JsonResponse
    {
        $registro = Recibo::with('detalle')->find($recibo);

        if (!$registro) {
            return response()->json(['message' => 'Recibo no encontrado'], 404);
        }

        $cobrado = $this->service->registrarCobro(
            $registro,
            $request->validated(),
            auth('api')->user(),
        );

        return response()->json([
            'message' => "Cobro registrado. Recibo {$cobrado->rec_numero}.",
            'data'    => $this->serializar($this->facturaDeRecibo($cobrado)),
        ], 200);
    }

    /**
     * PATCH /api/admin/cuentas-por-cobrar/recibos/{recibo}/anular
     *
     * Anula el recibo entero. Si ya estaba cobrado, TODAS sus cuotas
     * vuelven a Pendiente: no se puede anular una cuota suelta de un
     * recibo que cubre varias.
     */
    public function anularCobro(AnularCobroCuotaRequest $request, int $recibo): JsonResponse
    {
        $registro = Recibo::with('detalle')->find($recibo);

        if (!$registro) {
            return response()->json(['message' => 'Recibo no encontrado'], 404);
        }

        $anulado = $this->service->anularRecibo(
            $registro,
            $request->validated()['rec_motanu'],
            auth('api')->user(),
        );

        return response()->json([
            'message' => "Recibo {$anulado->rec_numero} anulado.",
            'data'    => $this->serializar($this->facturaDeRecibo($anulado)),
        ], 200);
    }

        /**
     * GET /api/admin/cuentas-por-cobrar/recibos/{recibo}/pdf
     *
     * [Ver recibo]. El PDF se genera en el momento, así refleja el estado
     * actual (emitido, cobrado o anulado). Exige token, por eso el panel lo
     * pide como blob.
     */
    public function reciboPdf(int $recibo)
    {
        $registro = Recibo::find($recibo);

        if (!$registro) {
            return response()->json(['message' => 'Recibo no encontrado'], 404);
        }

        $binario = $this->envios->pdf($registro);

        return response($binario, 200, [
            'Content-Type'        => 'application/pdf',
            'Content-Disposition' => 'inline; filename="' . $this->envios->nombreArchivo($registro) . '"',
        ]);
    }

    /**
     * POST /api/admin/cuentas-por-cobrar/recibos/{recibo}/reenviar
     */
    public function reenviarRecibo(ReenviarReciboRequest $request, int $recibo): JsonResponse
    {
        $registro = Recibo::find($recibo);

        if (!$registro) {
            return response()->json(['message' => 'Recibo no encontrado'], 404);
        }

        $datos = $request->validated();

        try {
            $destino = $this->envios->reenviar($registro, $datos['canal'], $datos['destino'] ?? null);
        } catch (RuntimeException $e) {
            return response()->json(['message' => $e->getMessage()], 502);
        }

        return response()->json([
            'message' => "Recibo {$registro->rec_numero} enviado a {$destino}.",
            'data'    => $this->serializar($this->facturaDeRecibo($registro)),
        ], 200);
    }
    

    // ================================================================
    //  Tarjeta Factura a crédito
    // ================================================================

    /**
     * GET /api/admin/cuentas-por-cobrar/{venta}/factura
     *
     * Botón [Ver Factura]: KuDE de la factura a crédito. Se sirve por la
     * API y no por /storage por el mismo motivo que el comprobante: exige
     * token y permiso. El PDF lo deja ahí el proceso de facturación
     * electrónica, en el disco 'local'.
     */
    public function facturaPdf(int $venta): StreamedResponse
    {
        $factura = VentaCab::with('fe')->findOrFail($venta);

        abort_if(!$factura->esACredito(), 409, 'Esta factura no es a crédito.');

        $ruta = $this->rutaPdfFactura($factura);

        abort_if(!$ruta, 404, 'La factura electrónica todavía no tiene PDF disponible.');

        return Storage::disk('local')->response(
            $ruta,
            "{$factura->ven_nrodoc}.pdf",
            ['Content-Type' => 'application/pdf'],
        );
    }

    /** Ruta del KuDE si existe en disco. Null habilita/bloquea el botón. */
    private function rutaPdfFactura(VentaCab $factura): ?string
    {
        $ruta = $factura->fe?->vfe_pdf_ruta;

        return $ruta && Storage::disk('local')->exists($ruta) ? $ruta : null;
    }

    // ================================================================
    //  Armado del detalle
    // ================================================================

        /**
     * Punto único de serialización: todas las acciones responden esto.
     *
     * $cuotaConsultada: cco_id de la cuota que el admin abrió en el
     * cronograma. Las acciones (validar, cobrar, etc.) no lo pasan, así que
     * después de actuar la pantalla vuelve a la operación en curso.
     */
    private function serializar(VentaCab $factura, ?int $cuotaConsultada = null): array
    {
        $factura->load(self::RELACIONES_DETALLE);

        // Desglose por producto de cada cuota, igual que en "Mis Cuotas":
        // se inyecta en el modelo y CtaCobrarResource lo lee de ahí.
        $desglose = $this->composicion->porCuota($factura->solicitudCreditoOrigen());

        $factura->cuotas->each(fn (CtaCobrar $c) => $c->setAttribute(
            'productos_cuota',
            $desglose[(int) $c->cco_nrocuo] ?? []
        ));

        // Cuota en curso: la primera pendiente. Es la que se gestiona.
        $enCurso = $factura->cuotas
            ->where('cco_estado', CtaCobrar::ESTADO_PENDIENTE)
            ->sortBy('cco_nrocuo')
            ->first();

        // Cuota que muestran las tarjetas: la pedida; si no hay pedida, la
        // en curso; y si ya no queda nada pendiente, la última del plan.
        $pedida   = $cuotaConsultada
            ? $factura->cuotas->firstWhere('cco_id', $cuotaConsultada)
            : null;
        $objetivo = $pedida
            ?? $enCurso
            ?? $factura->cuotas->sortByDesc('cco_nrocuo')->first();

        $esEnCurso = $objetivo === null
            || ($enCurso !== null && (int) $objetivo->cco_id === (int) $enCurso->cco_id);

        if ($esEnCurso) {
            $declaracion = $this->declaracionEnCurso($factura);
            $recibo      = $this->reciboEnCurso($factura, $declaracion);
            $operacion   = $this->operacion($factura, $declaracion, $recibo);
        } else {
            $declaracion = $objetivo->pagoUltimo()->first();
            $recibo      = $this->reciboDeCuota($objetivo, $declaracion);
            $operacion   = $this->operacionDeConsulta($objetivo);
        }

        $recurso = new CuentaCobrarDetalleResource(
            $factura,
            $declaracion,
            $recibo,
            $operacion,
            $this->deudaDelCliente($factura),
            $this->historial->deFactura($factura),
            $this->rutaPdfFactura($factura) !== null,
        );

        // «Cliente desde» y «Pedidos anteriores» para la tarjeta Cliente.
        $datos = $this->conExtrasCliente($recurso->resolve(), $factura);

        // Qué cuota están mostrando las tarjetas y si es la operación en curso.
        $datos['consulta'] = [
            'cuota_id' => $objetivo ? (int) $objetivo->cco_id : null,
            'numero'   => $objetivo ? (int) $objetivo->cco_nrocuo : null,
            'en_curso' => $esEnCurso,
        ];

        return $datos;
    }

    /** Idem, resolviendo la factura desde el medio que se acaba de tocar. */
    private function serializarDesdeMedio(CuotaPagoMedio $medio): array
    {
        $venId = CtaCobrar::whereIn(
            'cco_id',
            CuotaPagoDetalle::where('cpd_cpaid', $medio->cpm_cpaid)->select('cpd_ccoid'),
        )->value('cco_venid');

        abort_if(!$venId, 404, 'No se encontró la cuenta a cobrar de este pago.');

        return $this->serializar(VentaCab::findOrFail($venId));
    }

    /**
     * Declaración que el admin tiene que revisar.
     *
     * Se lee la ÚLTIMA (pagoUltimo) y no la vigente: una declaración
     * rechazada tiene que seguir visible, porque es la que explica por qué
     * no hay nada para cobrar y qué tiene que corregir el cliente.
     */
    private function declaracionEnCurso(VentaCab $factura): ?CuotaPago
    {
        $cuota = $factura->cuotas
            ->where('cco_estado', CtaCobrar::ESTADO_PENDIENTE)
            ->sortBy('cco_nrocuo')
            ->first();

        return $cuota?->pagoUltimo()->first();
    }

    /**
     * Documento de la operación en curso: el recibo emitido de la factura
     * o, si ya se cobró, el que originó la declaración.
     *
     * Los recibos de cobros anteriores no se muestran acá: aparecen cuota
     * por cuota en el cronograma.
     */
    private function reciboEnCurso(VentaCab $factura, ?CuotaPago $declaracion): ?Recibo
    {
        $emitido = Recibo::where('rec_venid', $factura->ven_id)->emitido()->first();

        if ($emitido) {
            return $emitido;
        }

        if (!$declaracion) {
            return null;
        }

        return Recibo::where('rec_cpaid', $declaracion->cpa_id)
            ->orderByDesc('rec_id')
            ->first();
    }

        /**
     * Recibo que cubre una cuota puntual: el vigente (emitido o cobrado) o,
     * si no hay, el que originó su declaración.
     */
    private function reciboDeCuota(CtaCobrar $cuota, ?CuotaPago $declaracion): ?Recibo
    {
        $vigente = $cuota->reciboVigente()->first();

        if ($vigente) {
            return $vigente;
        }

        if (!$declaracion) {
            return null;
        }

        return Recibo::where('rec_cpaid', $declaracion->cpa_id)
            ->orderByDesc('rec_id')
            ->first();
    }

    /** Consultando una cuota que no es la en curso: no se genera recibo desde acá. */
    private function operacionDeConsulta(CtaCobrar $cuota): array
    {
        $motivo = $cuota->cco_estado === 'COBRADA'
            ? "Estás consultando la cuota N° {$cuota->cco_nrocuo}, que ya está cobrada."
            : "Estás consultando la cuota N° {$cuota->cco_nrocuo}. Volvé a la cuota en curso para gestionarla.";

        return [
            'cuotas_sugeridas'     => [],
            'puede_generar_recibo' => false,
            'motivo_recibo'        => $motivo,
        ];
    }

    /**
     * Habilitación de [Generar Recibo] y cuotas que entran en él.
     *
     * El motivo del bloqueo se explica siempre: un botón gris sin
     * explicación obliga al admin a adivinar qué le falta.
     *
     * @return array{cuotas_sugeridas: int[], puede_generar_recibo: bool, motivo_recibo: ?string}
     */
    private function operacion(VentaCab $factura, ?CuotaPago $declaracion, ?Recibo $recibo): array
    {
        $pendientes = $factura->cuotas
            ->where('cco_estado', CtaCobrar::ESTADO_PENDIENTE)
            ->sortBy('cco_nrocuo')
            ->values();

        $bloqueo = fn (array $sugeridas, string $motivo) => [
            'cuotas_sugeridas'     => $sugeridas,
            'puede_generar_recibo' => false,
            'motivo_recibo'        => $motivo,
        ];

        if ((int) $factura->ven_estado === VentaCab::ESTADO_ANULADA) {
            return $bloqueo([], 'La factura está anulada: no admite cobros.');
        }

        if ($pendientes->isEmpty()) {
            return $bloqueo([], 'Esta cuenta no tiene cuotas pendientes.');
        }

        if ($recibo && $recibo->estaEmitido()) {
            return $bloqueo(
                $recibo->detalle->pluck('rdt_ccoid')->map(fn ($id) => (int) $id)->all(),
                "El recibo {$recibo->rec_numero} ya está emitido: registrá el cobro o anulalo.",
            );
        }

        // ----- Pago declarado por el cliente -----
        $estadoDeclaracion = $declaracion?->estadoPago?->epa_codigo;

        if ($declaracion && $estadoDeclaracion !== EstadoPago::CONFIRMADO) {
            $declaracion->loadMissing(['detalle', 'medios.metodoPago', 'medios.comprobante', 'medios.cheque']);

            $sugeridas = $declaracion->detalle
                ->pluck('cpd_ccoid')->map(fn ($id) => (int) $id)->all();

            if ($estadoDeclaracion === EstadoPago::RECHAZADO) {
                return $bloqueo(
                    $sugeridas,
                    'El pago declarado está rechazado. Esperá que el cliente declare uno nuevo, '
                        . 'o cobrá en mostrador seleccionando las cuotas del cronograma.',
                );
            }

            $sinValidar = $declaracion->medios->filter(
                fn (CuotaPagoMedio $m) => (bool) $m->metodoPago?->mpa_requcom
                    && !$m->comprobante?->ccm_verifi
            )->count();

            if ($sinValidar > 0) {
                return $bloqueo($sugeridas, $sinValidar === 1
                    ? 'Queda un comprobante sin validar.'
                    : "Quedan {$sinValidar} comprobantes sin validar.");
            }

            $chequesPendientes = $declaracion->medios->filter(
                fn (CuotaPagoMedio $m) => $m->cheque !== null && !$m->cheque->fueRecibido()
            )->count();

            if ($chequesPendientes > 0) {
                return $bloqueo($sugeridas, $chequesPendientes === 1
                    ? 'Falta confirmar la recepción del cheque en la sucursal.'
                    : "Faltan {$chequesPendientes} cheques por recibir en la sucursal.");
            }

            return [
                'cuotas_sugeridas'     => $sugeridas,
                'puede_generar_recibo' => true,
                'motivo_recibo'        => null,
            ];
        }

        // ----- Cobro en mostrador: no hay nada declarado que revisar -----
        return [
            'cuotas_sugeridas'     => [(int) $pendientes->first()->cco_id],
            'puede_generar_recibo' => true,
            'motivo_recibo'        => null,
        ];
    }

    /** Nombre del cliente: el de la factura y, si no lo guardó, el de su ficha. */
    private function nombreCliente(VentaCab $factura): ?string
    {
        if (filled($factura->ven_razonsocial)) {
            return $factura->ven_razonsocial;
        }

        $persona = $factura->cliente?->persona;

        if (!$persona) {
            return null;
        }

        $nombre = trim(($persona->per_nombr1 ?? '') . ' ' . ($persona->per_apell1 ?? ''));

        return $nombre !== '' ? $nombre : null;
    }

    /** Documento del cliente: RUC/CI de la factura y, si no lo guardó, el de su ficha. */
    private function documentoCliente(VentaCab $factura): ?string
    {
        $doc = $factura->ven_ruc
            ?: $factura->ven_ci
            ?: $factura->cliente?->persona?->per_cedula
            ?: $factura->cliente?->cli_ruc;

        return $doc !== null && $doc !== '' ? (string) $doc : null;
    }

    /** Deuda del cliente en TODAS sus facturas vigentes. */
    private function deudaDelCliente(VentaCab $factura): float
    {
        return (float) CtaCobrar::where('cco_estado', CtaCobrar::ESTADO_PENDIENTE)
            ->whereIn(
                'cco_venid',
                VentaCab::where('ven_cliid', $factura->ven_cliid)->vigente()->select('ven_id'),
            )
            ->sum('cco_saldo');
    }

    /**
     * Completa la tarjeta Cliente con el mismo criterio que Gestión de Pedidos.
     *
     * - Datos de la persona (nombre, documento, contacto, tipo): se toman de
     *   la ficha del cliente SOLO cuando el recurso no los trajo, para que la
     *   tarjeta nunca quede vacía. Lo que el recurso ya informó no se pisa.
     * - «Cliente desde»: la tabla cliente no guarda fecha de alta, así que se
     *   usa el primer pedido registrado.
     * - «Pedidos anteriores»: se excluye el pedido de esta factura.
     */
    private function conExtrasCliente(array $datos, VentaCab $factura): array
    {
        $cliId   = $factura->ven_cliid;
        $cliente = $factura->cliente;
        $persona = $cliente?->persona;
        $actual  = $factura->pedido?->ped_id;

        $contacto = function (array $tipos) use ($persona): ?string {
            if (!$persona || !$persona->relationLoaded('contactos')) {
                return null;
            }

            return $persona->contactos
                ->whereIn('con_tipo', $tipos)
                ->sortBy(fn ($c) => array_search($c->con_tipo, $tipos, true))
                ->first()?->con_valor;
        };

        $cedula = $persona?->per_cedula;

        $porDefecto = [
            'nombre'    => $persona
                ? trim(($persona->per_nombr1 ?? '') . ' ' . ($persona->per_apell1 ?? ''))
                : null,
            'tipo_doc'  => $cedula ? 'CI' : ($cliente?->cli_ruc ? 'RUC' : null),
            'documento' => $cedula ?: $cliente?->cli_ruc,
            'telefono'  => $contacto(['CELULAR', 'TELEFONO']),
            'correo'    => $factura->ven_email
                ?: $contacto(['EMAIL', 'CORREO'])
                ?: $persona?->usuario?->usu_login,
            'tipo'      => $cliente?->tipoCliente?->tpc_descri ?? 'Consumidor Final',
        ];

        // Lo que el recurso ya trajo con valor tiene prioridad.
        $informado = array_filter(
            $datos['cliente'] ?? [],
            fn ($v) => $v !== null && $v !== ''
        );

        $primero = $cliId ? Pedido::where('ped_cliid', $cliId)->min('ped_creado') : null;

        $anteriores = $cliId
            ? Pedido::where('ped_cliid', $cliId)
                ->when($actual, fn ($q) => $q->where('ped_id', '!=', $actual))
                ->count()
            : 0;

        $datos['cliente'] = array_merge($porDefecto, $informado, [
            'cliente_desde'      => $primero ? Carbon::parse($primero)->format('d/m/Y') : null,
            'pedidos_anteriores' => $anteriores,
        ]);

        return $datos;
    }

    // ================================================================
    //  Guardas
    // ================================================================

    private function facturaACredito(int $venta): VentaCab|JsonResponse
    {
        $factura = VentaCab::find($venta);

        if (!$factura) {
            return response()->json(['message' => 'Factura no encontrada'], 404);
        }

        if (!$factura->esACredito()) {
            return response()->json(['message' => 'Esta factura no es a crédito.'], 409);
        }

        return $factura;
    }

    private function facturaDeRecibo(Recibo $recibo): VentaCab
    {
        return VentaCab::findOrFail($recibo->rec_venid);
    }
}