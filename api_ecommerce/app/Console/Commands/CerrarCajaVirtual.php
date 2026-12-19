<?php

namespace App\Console\Commands;

use App\Services\Venta\CajaService;
use Illuminate\Console\Command;

/**
 * Cierra los turnos automáticos de la caja virtual de días anteriores.
 * El turno del día siguiente lo abre el primer cobro web.
 */
class CerrarCajaVirtual extends Command
{
    protected $signature   = 'caja:cerrar-virtual';
    protected $description = 'Cierra las aperturas automáticas de la caja virtual de días anteriores';

    public function handle(CajaService $caja): int
    {
        $cerradas = $caja->cerrarVirtualesVencidas();

        $this->info("Aperturas virtuales cerradas: {$cerradas}");

        return self::SUCCESS;
    }
}
