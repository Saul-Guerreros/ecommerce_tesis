<?php

namespace App\Http\Resources\Tienda;

use App\Services\Imagen\OptimizadorImagen;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Producto para el catálogo PÚBLICO (GET /api/productos, sin sesión).
 *
 * A diferencia de App\Http\Resources\ProductoResource (pensado para el panel),
 * no expone datos internos: stock mínimo, proveedor, precios mayoristas,
 * ids de marca/IVA/unidad ni fechas de alta.
 */
class ProductoPublicoResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $publicacion = $this->publicacionWeb;
        $imagen = $publicacion?->imagenes->firstWhere('img_princi', 1) ?? $publicacion?->imagenes->first();

        return [
            'prd_id'     => $this->prd_id,
            'prd_codinv' => $this->prd_codinv, // SKU: ya se muestra en la ficha
            'prd_descri' => $this->prd_descri,
            'prd_precio' => $this->prd_pvtmin !== null ? (float) $this->prd_pvtmin : null,
            'publicacion_web' => $publicacion ? [
                'pub_id'     => $publicacion->pub_id,
                'pub_titulo' => $publicacion->pub_titulo,
                'pub_prevta' => $publicacion->pub_prevta !== null ? (float) $publicacion->pub_prevta : null,
                'categoria'  => $publicacion->categoria?->cat_nombre,
                'imagen_principal' => $imagen?->img_url,
                'imagen_url' => OptimizadorImagen::url($imagen?->img_url, 480),
            ] : null,
        ];
    }
}
