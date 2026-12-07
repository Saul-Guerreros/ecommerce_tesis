<?php

namespace App\Http\Resources\Compra;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class MovimientoStockResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'mst_id'     => $this->mst_id,
            'mst_fecha'  => $this->mst_fecha,
            'mst_tipo'   => $this->mst_tipo,      // 'E' o 'S'
            'mst_cantid' => $this->mst_cantid,
            'mst_cosuni' => $this->mst_cosuni,
            'mst_salcan' => $this->mst_salcan,
            'mst_salcos' => $this->mst_salcos,
            'mst_obs'    => $this->mst_obs,

            // Origen del movimiento: compra, ajuste, o reversa de alguno de los dos.
            'mst_cmdid' => $this->mst_cmdid,
            'mst_aidid' => $this->mst_aidid,
            'mst_revid' => $this->mst_revid,
            'origen'    => $this->origen(),
            // Número del documento que originó el movimiento (CP-024a).
            'documento' => $this->documento(),
            // Usuario que registró el movimiento (CP-023a).
            'usuario'   => $this->whenLoaded('usuario', fn () => $this->usuario?->persona?->nombre_completo
                ?? $this->usuario?->usu_login),

            'prd_codinv' => $this->whenLoaded('producto', fn () => $this->producto->prd_codinv),
            'prd_descri' => $this->whenLoaded('producto', fn () => $this->producto->prd_descri),
            'dpo_nombre' => $this->whenLoaded('deposito', fn () => $this->deposito->dpo_nombre),
        ];
    }

    private function origen(): string
    {
        $base = match (true) {
            // La NC de compra también guarda mst_cmdid: se evalúa primero.
            (bool) $this->mst_dncid => 'Nota de crédito de compra',
            (bool) $this->mst_cmdid => 'Compra',
            (bool) $this->mst_aidid => 'Ajuste',
            (bool) $this->mst_dpdid => 'Venta (pedido)',
            (bool) $this->mst_dnvid => 'Nota de crédito de venta',
            (bool) $this->mst_osrid => 'Servicio técnico',
            default                 => '—',
        };

        return $this->mst_revid ? "Reversa de {$base}" : $base;
    }

    /** Número del documento de origen, si la relación vino cargada. */
    private function documento(): ?string
    {
        $cargado = fn (string $rel) => $this->relationLoaded($rel) && $this->{$rel};

        return match (true) {
            $cargado('detNotaCredito')      => $this->detNotaCredito->notaCredito
                ? 'NC ' . $this->detNotaCredito->notaCredito->ncr_numero : null,
            $cargado('compraDetalle')       => $this->compraDetalle->compraCab
                ? 'Factura ' . $this->compraDetalle->compraCab->com_nrodoc : null,
            $cargado('ajusteDetalle')       => 'Ajuste Nº ' . $this->ajusteDetalle->aid_ajiid
                . ($this->ajusteDetalle->ajuste?->aji_referencia ? " ({$this->ajusteDetalle->ajuste->aji_referencia})" : ''),
            $cargado('detallePedido')       => $this->detallePedido->pedido?->ped_numero,
            $cargado('detNotaCreditoVenta') => $this->detNotaCreditoVenta->notaCredito
                ? 'NC ' . $this->detNotaCreditoVenta->notaCredito->ncv_nrodoc : null,
            $cargado('repuestoServicio')    => $this->repuestoServicio->orden?->ose_numero ?? null,
            default                         => null,
        };
    }
}
