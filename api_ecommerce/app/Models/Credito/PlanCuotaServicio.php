<?php

namespace App\Models\Credito;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * Plan de cuotas del crédito de servicio técnico.
 *
 * Mismo cálculo que ConfiguracionCuota (crédito de productos), para que un
 * cliente vea las cuotas armadas con la misma regla en los dos circuitos:
 *
 *   precio con recargo = monto + monto × recargo% / 100   (redondeado)
 *   cuota              = precio con recargo / cuotas      (redondeada)
 *   total financiado   = cuota × cuotas
 *
 * El total se deriva de la cuota para que todas las cuotas sean iguales.
 */
class PlanCuotaServicio extends Model
{
    protected $table      = 'plan_cuota_servicio';
    protected $primaryKey = 'pcs_id';
    public    $timestamps = false;

    protected $fillable = ['pcs_cantidad', 'pcs_recargo_pct', 'pcs_monto_min', 'pcs_estado'];

    protected $casts = [
        'pcs_cantidad'    => 'integer',
        'pcs_recargo_pct' => 'decimal:2',
        'pcs_monto_min'   => 'decimal:2',
        'pcs_estado'      => 'boolean',
        'pcs_creado'      => 'datetime',
    ];

    public function scopeActivos(Builder $q): Builder
    {
        return $q->where('pcs_estado', true);
    }

    /** Planes activos que admiten financiar ese monto, de menor a mayor plazo. */
    public function scopeParaMonto(Builder $q, float $monto): Builder
    {
        return $q->activos()
            ->where('pcs_monto_min', '<=', $monto)
            ->orderBy('pcs_cantidad');
    }

    public function montoCuota(float $monto): float
    {
        $conRecargo = round($monto * (1 + ((float) $this->pcs_recargo_pct / 100)));

        return round($conRecargo / $this->pcs_cantidad);
    }

    public function totalFinanciado(float $monto): float
    {
        return $this->montoCuota($monto) * $this->pcs_cantidad;
    }

    /** Fila lista para mostrar en la tienda o en el panel. */
    public function oferta(float $monto): array
    {
        $total = $this->totalFinanciado($monto);

        return [
            'cantidad'    => (int) $this->pcs_cantidad,
            'recargo_pct' => (float) $this->pcs_recargo_pct,
            'monto_cuota' => $this->montoCuota($monto),
            'total'       => $total,
            'recargo'     => round($total - $monto, 2),
        ];
    }
}
