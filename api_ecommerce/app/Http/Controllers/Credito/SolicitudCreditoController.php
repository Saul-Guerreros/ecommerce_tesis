<?php

namespace App\Http\Controllers\Credito;

use App\Http\Controllers\Controller;
use App\Http\Requests\Credito\AceptarOfertaRequest;
use App\Http\Requests\Credito\GenerarSolicitudRequest;
use App\Http\Requests\Credito\SolicitudLaboralRequest;
use App\Http\Requests\Credito\SolicitudPersonalRequest;
use App\Http\Requests\Credito\SolicitudReferenciasRequest;
use App\Http\Resources\Carrito\CarritoResource;
use App\Http\Resources\Credito\EstadoSolicitudResource;
use App\Http\Resources\Credito\ProfesionResource;
use App\Http\Resources\Credito\SolicitudCreditoResource;
use App\Http\Resources\Credito\SolicitudLaboralResource;
use App\Http\Resources\Credito\SolicitudOfertaResource;
use App\Http\Resources\Credito\SolicitudPersonalResource;
use App\Http\Resources\Credito\SolicitudReferenciaResource;
use App\Http\Resources\Credito\TipoProfesionResource;
use App\Models\Usuario;
use App\Services\Credito\CreditoServicioService;
use App\Services\Credito\OfertaCreditoService;
use App\Models\Servicio\SolicitudServicio;
use Illuminate\Http\Request;
use App\Services\Credito\SolicitudBorradorService;
use App\Services\Credito\SolicitudService;
use Illuminate\Http\JsonResponse;

/**
 * Wizard de Solicitud de Crédito (lado cliente del ecommerce).
 *
 * Mismo patrón de CheckoutController: GET de configuración + POST de
 * guardado por paso, y dos endpoints de cierre (confirmación / generar).
 * La diferencia es que acá son 3 pasos de datos en vez de 3 de checkout,
 * así que el controlador queda más largo pero cada método sigue el
 * mismo esquema.
 *
 * Además expone "Mis solicitudes" y la respuesta del cliente a la oferta
 * aprobada (aceptar / rechazar, etapa D).
 */
class SolicitudCreditoController extends Controller
{
    public function __construct(
        private SolicitudBorradorService $borrador,
        private SolicitudService $servicio,
        private OfertaCreditoService $ofertas,
        private CreditoServicioService $creditoServicio,
    ) {
        $this->middleware('auth:api');
    }

    // ---------- Configuración inicial (catálogos + precarga de perfil) ----------

    public function config(Request $request): JsonResponse
    {
        $usuario = $this->clienteAutenticado();
        $origen  = $this->origenServicio($request, $usuario);
        $datos   = $this->borrador->datosIniciales($usuario);
        $temporal = $this->borrador->borrador($usuario);

        return response()->json([
            'tipos_profesion' => TipoProfesionResource::collection($datos['tipos_profesion']),
            'profesiones'     => ProfesionResource::collection($datos['profesiones']),
            'estados_civiles' => $datos['estados_civiles'],
            'tipos_vivienda'  => $datos['tipos_vivienda'],
            'relaciones'      => $datos['relaciones'],
            'perfil'          => $datos['perfil'],

            // Totales del credito para el panel lateral del wizard,
            // visible en los 4 pasos (no solo en Confirmacion).
            'resumen' => $origen
                ? $this->creditoServicio->resumen($origen['servicio'], $origen['cuotas'])
                : $this->servicio->resumenDelCarrito($usuario),
            // Crédito de servicio técnico: lo que se financia (null = carrito).
            'servicio' => $origen ? $this->creditoServicio->datosServicio($origen['servicio']) : null,

            // El frontend usa esto para saltar directo al paso correcto
            // si el cliente vuelve a entrar con un borrador a medias.
            'paso_actual' => $temporal?->primerPasoPendiente() ?? 1,

            'personal'    => $temporal?->tienePersonal()
                ? new SolicitudPersonalResource($temporal->stm_person) : null,
            'laboral'     => $temporal?->tieneLaboral()
                ? new SolicitudLaboralResource($temporal->stm_labora) : null,
            'referencias' => $temporal?->tieneReferencias()
                ? SolicitudReferenciaResource::collection($temporal->stm_refere) : null,
        ], 200);
    }

    // ---------- Paso 1: Datos personales ----------

    public function guardarPersonal(SolicitudPersonalRequest $request): JsonResponse
    {
        $usuario = $this->clienteAutenticado();
        $bloque  = $this->borrador->guardarPersonal($usuario, $request->validated());

        return response()->json([
            'message' => 'Datos personales guardados.',
            'data'    => new SolicitudPersonalResource($bloque),
        ], 200);
    }

    // ---------- Paso 2: Datos laborales ----------

    public function guardarLaboral(SolicitudLaboralRequest $request): JsonResponse
    {
        $usuario = $this->clienteAutenticado();
        $bloque  = $this->borrador->guardarLaboral($usuario, $request->validated());

        return response()->json([
            'message' => 'Datos laborales guardados.',
            'data'    => new SolicitudLaboralResource($bloque),
        ], 200);
    }

    // ---------- Paso 3: Referencias personales ----------

    public function guardarReferencias(SolicitudReferenciasRequest $request): JsonResponse
    {
        $usuario = $this->clienteAutenticado();
        $bloque  = $this->borrador->guardarReferencias($usuario, $request->validated('referencias'));

        return response()->json([
            'message' => 'Referencias guardadas.',
            'data'    => SolicitudReferenciaResource::collection($bloque),
        ], 200);
    }

    // ---------- Paso 4: Confirmar solicitud ----------

    public function configConfirmacion(Request $request): JsonResponse
    {
        $usuario = $this->clienteAutenticado();
        $origen  = $this->origenServicio($request, $usuario);

        if ($origen) {
            $temporal = $this->borrador->borradorCompletoOFallar($usuario);

            return response()->json([
                'personal'    => new SolicitudPersonalResource($temporal->stm_person),
                'laboral'     => new SolicitudLaboralResource($temporal->stm_labora),
                'referencias' => SolicitudReferenciaResource::collection($temporal->stm_refere),
                'resumen'     => $this->creditoServicio->resumen($origen['servicio'], $origen['cuotas']),
                'items'       => [],
                'servicio'    => $this->creditoServicio->datosServicio($origen['servicio']),
            ], 200);
        }

        $datos   = $this->servicio->datosConfirmacion($usuario);

        return response()->json([
            'personal'    => new SolicitudPersonalResource($datos['personal']),
            'laboral'     => new SolicitudLaboralResource($datos['laboral']),
            'referencias' => SolicitudReferenciaResource::collection($datos['referencias']),
            'resumen'     => $datos['resumen'],
            'items'       => CarritoResource::collection($datos['items']),
        ], 200);
    }

    public function generar(GenerarSolicitudRequest $request): JsonResponse
    {
        $usuario   = $this->clienteAutenticado();
        $origen    = $this->origenServicio($request, $usuario);
        $solicitud = $origen
            ? $this->creditoServicio->generarWeb($usuario, $origen['servicio'], $origen['cuotas'])
            : $this->servicio->generar($usuario);

        $solicitud->load(['estado', 'ciudad.departamento', 'profesion', 'tipoProfesion', 'detalles', 'referencias']);

        return response()->json([
            'message' => 'Solicitud enviada correctamente.',
            'data'    => new SolicitudCreditoResource($solicitud),
        ], 201);
    }

    /**
     * GET /api/tienda/credito/disponibilidad
     *
     * Responde 200 siempre: no es un error que el cliente tenga una
     * solicitud abierta, es el dato que el guard necesita para decidir
     * si abre el wizard.
     */
    public function disponibilidad(): JsonResponse
    {
        $usuario = $this->clienteAutenticado();
        $enCurso = $this->servicio->solicitudEnCurso($usuario);

        return response()->json([
            'data' => [
                'disponible' => $enCurso === null,
                'solicitud'  => $enCurso ? [
                    'scr_id' => $enCurso->scr_id,
                    'numero' => $enCurso->scr_numero,
                    'estado' => $enCurso->estado?->esc_descri,
                ] : null,
            ],
        ], 200);
    }

    // ---------- "Mis solicitudes" ----------

    public function index(): JsonResponse
    {
        $usuario = $this->clienteAutenticado();

        return response()->json([
            'data' => SolicitudOfertaResource::collection($this->servicio->listarDelCliente($usuario)),
        ], 200);
    }

    public function show(int $id): JsonResponse
    {
        $usuario = $this->clienteAutenticado();

        return response()->json([
            'data' => new SolicitudOfertaResource($this->servicio->detalleDelCliente($usuario, $id)),
        ], 200);
    }

    // ---------- Respuesta a la oferta aprobada (etapa D) ----------

    /** GET /tienda/credito/solicitudes/pendientes: número rojo del menú de cuenta. */
    public function pendientes(): JsonResponse
    {
        $usuario = $this->clienteAutenticado();

        return response()->json([
            'data' => ['cantidad' => $this->ofertas->pendientes($usuario)],
        ], 200);
    }

    public function aceptar(AceptarOfertaRequest $request, int $id): JsonResponse
    {
        $usuario = $this->clienteAutenticado();
        $this->ofertas->aceptar($usuario, $id);

        return response()->json([
            'message' => 'Aceptaste las condiciones del crédito.',
            'data'    => new SolicitudOfertaResource($this->servicio->detalleDelCliente($usuario, $id)),
        ], 200);
    }

    public function rechazar(int $id): JsonResponse
    {
        $usuario = $this->clienteAutenticado();
        $this->ofertas->rechazar($usuario, $id);

        return response()->json([
            'message' => 'La solicitud fue anulada.',
            'data'    => new SolicitudOfertaResource($this->servicio->detalleDelCliente($usuario, $id)),
        ], 200);
    }

    // ---------- Catálogo de estados (uso puntual del frontend, ej. leyenda) ----------

    public function estados(): JsonResponse
    {
        return response()->json([
            'data' => EstadoSolicitudResource::collection(
                \App\Models\Credito\EstadoSolicitud::where('esc_estado', 1)->orderBy('esc_orden')->get()
            ),
        ], 200);
    }

    // ---------- Crédito de servicio técnico ----------

    /** GET /api/tienda/servicios/{numero}/credito — planes y estado del crédito del servicio. */
    public function servicio(string $numero): JsonResponse
    {
        $usuario = $this->clienteAutenticado();

        return response()->json([
            // ultima_cerrada lleva el motivo interno del rechazo: solo para el panel.
            'data' => \Illuminate\Support\Arr::except(
                $this->creditoServicio->evaluar($this->servicioDelCliente($usuario, $numero)),
                ['ultima_cerrada'],
            ),
        ], 200);
    }

    /**
     * El wizard trae ?servicio=SS-...&cuotas=N cuando financia un servicio
     * técnico. Sin esos parámetros es el crédito del carrito, como siempre.
     *
     * @return array{servicio: SolicitudServicio, cuotas: int}|null
     */
    private function origenServicio(Request $request, Usuario $usuario): ?array
    {
        $numero = $request->input('servicio');

        if (! $numero) {
            return null;
        }

        $datos = $request->validate([
            'servicio' => ['string', 'regex:/^SS-[0-9]{4}-[0-9]+$/'],
            'cuotas'   => ['required', 'integer', 'min:2', 'max:36'],
        ], [
            'cuotas.required' => 'Elegí un plan de cuotas para el servicio.',
        ]);

        return [
            'servicio' => $this->servicioDelCliente($usuario, $datos['servicio']),
            'cuotas'   => (int) $datos['cuotas'],
        ];
    }

    private function servicioDelCliente(Usuario $usuario, string $numero): SolicitudServicio
    {
        $cliente = $usuario->persona?->cliente;
        abort_if(! $cliente, 422, 'Tu cuenta todavía no tiene un perfil de cliente asociado.');

        return SolicitudServicio::where('sse_cliid', $cliente->cli_id)
            ->where('sse_numero', $numero)
            ->firstOrFail();
    }

    private function clienteAutenticado(): Usuario
    {
        $usuario = auth('api')->user();
        $usuario->loadMissing('rol', 'persona');

        abort_if($usuario->rol?->rol_descri !== 'Cliente', 403, 'Este recurso es exclusivo para clientes.');

        return $usuario;
    }
}