<?php

namespace App\Http\Controllers\Admin\Credito;

use App\Http\Controllers\Controller;
use App\Http\Requests\Credito\SolicitudCreditoMostradorRequest;
use App\Models\Configuracion\Ciudad;
use App\Models\Credito\EstadoSolicitud;
use App\Models\Credito\Profesion;
use App\Models\Credito\SolicitudCredito;
use App\Models\Credito\SolicitudCreditoReferencia;
use App\Models\Credito\TipoProfesion;
use App\Models\Servicio\SolicitudServicio;
use App\Services\Credito\CreditoServicioService;
use App\Services\Credito\OfertaCreditoService;
use Illuminate\Http\JsonResponse;

/**
 * Crédito de servicio técnico desde el panel (cajero / mostrador):
 *   - consulta del crédito de un servicio (planes, solicitud en curso);
 *   - carga de la solicitud en el local;
 *   - aceptación o rechazo de la oferta firmada en el local.
 *
 * La evaluación (tomar, aprobar, rechazar, cambiar plan, cronograma) es la
 * misma pantalla "Gestión de créditos" de los pedidos.
 */
class CreditoServicioAdminController extends Controller
{
    public function __construct(
        private CreditoServicioService $creditos,
        private OfertaCreditoService $ofertas,
    ) {}

    // GET /api/admin/servicios/cobros/{id}/credito
    public function show(int $id): JsonResponse
    {
        $s = SolicitudServicio::with('cliente.persona')->findOrFail($id);

        return response()->json([
            'data' => $this->creditos->evaluar($s) + [
                // Precarga del formulario de mostrador con la ficha del cliente.
                'perfil' => [
                    'scr_cedula' => $s->cliente?->persona?->per_cedula,
                    'scr_nombre' => trim(($s->cliente?->persona?->per_nombr1 ?? '') . ' ' . ($s->cliente?->persona?->per_nombr2 ?? '')),
                    'scr_apelli' => trim(($s->cliente?->persona?->per_apell1 ?? '') . ' ' . ($s->cliente?->persona?->per_apell2 ?? '')),
                    'scr_fechna' => $s->cliente?->persona?->per_fechna?->format('Y-m-d'),
                ],
            ],
        ], 200);
    }

    /**
     * GET /api/admin/servicios/cobros/creditos
     *
     * Créditos de servicio en curso, para la bandeja de Cobros de servicios.
     * La bandeja lista pagos declarados y un servicio financiado no tiene
     * pagos: sin este bloque el cajero no llegaría a la sección Crédito
     * (aceptar la oferta en el local, generar la factura a crédito).
     */
    public function enCurso(): JsonResponse
    {
        $orden = [EstadoSolicitud::ACEPTADA, EstadoSolicitud::APROBADA, EstadoSolicitud::EN_REVISION, EstadoSolicitud::PENDIENTE];

        $filas = SolicitudCredito::whereNotNull('scr_sseid')
            ->whereHas('estado', fn ($q) => $q->whereIn('esc_codigo', $orden))
            ->with([
                'estado',
                'servicio:sse_id,sse_numero,sse_cliid,sse_sucid,sse_etsid,sse_total',
                'servicio.estadoServicio',
                'servicio.sucursal:suc_id,suc_nombre',
                'servicio.cliente.persona:per_id,per_nombr1,per_apell1,per_cedula',
            ])
            ->orderByDesc('scr_id')
            ->get()
            // Primero lo que el cajero tiene que resolver: aceptadas (facturar) y aprobadas (respuesta del cliente).
            ->sortBy(fn (SolicitudCredito $c) => array_search($c->estado?->esc_codigo, $orden, true))
            ->values()
            ->map(fn (SolicitudCredito $c) => [
                'scr_id'      => $c->scr_id,
                'numero'      => $c->scr_numero,
                'estado'      => $c->estado?->esc_codigo,
                'estado_desc' => $c->estado?->esc_descri,
                'canal'       => $c->scr_canal,
                'total'       => (float) $c->scr_total,
                'plazo'       => (int) $c->scr_plazo,
                'vigencia'    => $c->scr_vighas?->format('Y-m-d'),
                'servicio'    => [
                    'sse_id'     => $c->servicio?->sse_id,
                    'sse_numero' => $c->servicio?->sse_numero,
                    'estado'     => $c->servicio?->estadoServicio?->ets_descri,
                    'sucursal'   => $c->servicio?->sucursal?->suc_nombre,
                    'cliente'    => trim(($c->servicio?->cliente?->persona?->per_nombr1 ?? '') . ' ' . ($c->servicio?->cliente?->persona?->per_apell1 ?? '')),
                    'cedula'     => $c->servicio?->cliente?->persona?->per_cedula,
                ],
            ]);

        return response()->json(['data' => $filas], 200);
    }

    // GET /api/admin/credito/catalogos-solicitud
    public function catalogos(): JsonResponse
    {
        return response()->json([
            'tipos_profesion' => TipoProfesion::activos()->orderBy('tpr_id')->get(['tpr_id', 'tpr_descri']),
            'profesiones'     => Profesion::activas()->orderBy('pro_descri')->get(['pro_id', 'pro_descri']),
            'ciudades'        => Ciudad::where('ciu_estado', 1)->orderBy('ciu_descri')->get(['ciu_id', 'ciu_descri']),
            'estados_civiles' => SolicitudCredito::ESTADOS_CIVILES,
            'tipos_vivienda'  => SolicitudCredito::TIPOS_VIVIENDA,
            'relaciones'      => SolicitudCreditoReferencia::RELACIONES,
            'minimo_referencias' => SolicitudCreditoReferencia::MINIMO_REQUERIDO,
        ], 200);
    }

    // POST /api/admin/servicios/cobros/{id}/credito
    public function solicitar(SolicitudCreditoMostradorRequest $request, int $id): JsonResponse
    {
        $solicitud = $this->creditos->generarMostrador(
            SolicitudServicio::findOrFail($id),
            $request->validated(),
            auth('api')->user(),
        );

        return response()->json([
            'message' => "Solicitud de crédito {$solicitud->scr_numero} generada. Queda pendiente de evaluación en Gestión de créditos.",
            'data'    => ['scr_id' => $solicitud->scr_id, 'numero' => $solicitud->scr_numero],
        ], 201);
    }

    // POST /api/admin/credito/solicitudes/{id}/aceptar-mostrador
    public function aceptar(int $id): JsonResponse
    {
        $this->ofertas->aceptarEnMostrador($id, auth('api')->user());

        return response()->json(['message' => 'Aceptación del cliente registrada. Ya se puede emitir la factura a crédito del servicio.'], 200);
    }

    // POST /api/admin/credito/solicitudes/{id}/rechazar-mostrador
    public function rechazar(int $id): JsonResponse
    {
        $this->ofertas->rechazarEnMostrador($id, auth('api')->user());

        return response()->json(['message' => 'El cliente rechazó la oferta: la solicitud quedó anulada y el servicio se puede cobrar al contado.'], 200);
    }
}
