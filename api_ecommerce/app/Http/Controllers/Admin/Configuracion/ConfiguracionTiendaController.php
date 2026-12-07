<?php

namespace App\Http\Controllers\Admin\Configuracion;

use App\Http\Controllers\Controller;
use App\Http\Requests\Configuracion\ConfiguracionTiendaRequest;
use App\Http\Resources\Configuracion\ConfiguracionTiendaResource;
use App\Models\Configuracion\ConfiguracionTienda;
use App\Models\Pedido\MetodoPago;
use App\Services\Chat\InstruccionesChat;
use Illuminate\Support\Facades\{Cache, DB};
use Illuminate\Http\JsonResponse;

class ConfiguracionTiendaController extends Controller
{
    // GET /api/admin/configuracion-tienda
    public function show(): JsonResponse
    {
        return response()->json([
            'data' => new ConfiguracionTiendaResource(ConfiguracionTienda::actual()),
        ], 200);
    }

    /**
     * PATCH /api/admin/configuracion-tienda
     *
     * Singleton: no hay id en la ruta ni store/destroy. Los cambios se ven
     * en la tienda en el siguiente request del Detalle del Producto (no hay
     * nada que recalcular ni cachear).
     */
    public function update(ConfiguracionTiendaRequest $request)
{
    $config = ConfiguracionTienda::actual();
    $datos  = $request->validated();
    $metodos = $datos['metodos_pago'] ?? [];
    unset($datos['metodos_pago']);

    DB::transaction(function () use ($config, $datos, $metodos) {
        $config->update($datos);   // solo pisa lo que vino en el body

        // CP-020a: un método deshabilitado deja de ofrecerse en el checkout
        // (CheckoutPagoService lista solo MetodoPago::activos()).
        foreach ($metodos as $codigo => $habilitado) {
            MetodoPago::where('mpa_codigo', $codigo)->update(['mpa_estado' => (bool) $habilitado]);
        }
    });

    // El chatbot informa los medios de pago habilitados (CP-041a).
    Cache::forget(InstruccionesChat::CACHE_FAQ);

    return response()->json([
        'message' => 'Configuración de la tienda actualizada.',
        'data' => new ConfiguracionTiendaResource($config->fresh()),
    ]);
}
}