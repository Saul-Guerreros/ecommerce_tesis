<?php

namespace App\Http\Controllers\Admin\Credito;

use App\Http\Controllers\Controller;
use App\Http\Requests\Credito\PlanCuotaServicioRequest;
use App\Models\Credito\PlanCuotaServicio;
use Illuminate\Http\JsonResponse;

/**
 * Planes de cuotas del crédito de servicio técnico (panel admin).
 *
 * Cambiar un plan NO altera las solicitudes ya generadas: cada solicitud
 * congela cuotas y recargo en su detalle, igual que el crédito de productos.
 * Por eso no hay borrado físico: un plan se desactiva.
 */
class PlanCuotaServicioController extends Controller
{
    // GET /api/admin/credito/planes-servicio
    public function index(): JsonResponse
    {
        return response()->json([
            'data' => PlanCuotaServicio::orderBy('pcs_cantidad')->get()->map(fn ($p) => $this->fila($p)),
        ], 200);
    }

    // POST /api/admin/credito/planes-servicio
    public function store(PlanCuotaServicioRequest $request): JsonResponse
    {
        $plan = PlanCuotaServicio::create($request->validated());

        return response()->json([
            'message' => "Plan de {$plan->pcs_cantidad} cuotas creado.",
            'data'    => $this->fila($plan->refresh()),
        ], 201);
    }

    // PUT /api/admin/credito/planes-servicio/{id}
    public function update(PlanCuotaServicioRequest $request, int $id): JsonResponse
    {
        $plan = PlanCuotaServicio::findOrFail($id);
        $plan->update($request->validated());

        return response()->json([
            'message' => "Plan de {$plan->pcs_cantidad} cuotas actualizado.",
            'data'    => $this->fila($plan),
        ], 200);
    }

    private function fila(PlanCuotaServicio $p): array
    {
        return [
            'pcs_id'          => $p->pcs_id,
            'pcs_cantidad'    => (int) $p->pcs_cantidad,
            'pcs_recargo_pct' => (float) $p->pcs_recargo_pct,
            'pcs_monto_min'   => (float) $p->pcs_monto_min,
            'pcs_estado'      => (bool) $p->pcs_estado,
        ];
    }
}
