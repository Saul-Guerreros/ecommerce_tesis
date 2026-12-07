<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Contador de rechazos de comprobante del pedido (CP-015b / CP-015d).
 *
 * El modelo Pedido, PagoVerificacionService::cancelarPorRechazos() y
 * PedidoDetalleResource ya usaban ped_rechaz, pero ninguna migracion la
 * creaba: rechazar un comprobante o un cheque terminaba en un 500
 * ("column ped_rechaz does not exist") y la transaccion se revertia.
 *
 * Algunos entornos ya la tienen (creada a mano). No se usa Schema::hasColumn():
 * con las tablas repartidas en esquemas (pedido vive en "pedidos") solo mira
 * el primer esquema del search_path (public) y no la encuentra.
 */
return new class extends Migration
{
    public function up(): void
    {
        if ($this->existeColumna()) {
            return;
        }

        Schema::table('pedido', function (Blueprint $table) {
            $table->unsignedSmallInteger('ped_rechaz')->default(0);
        });
    }

    public function down(): void
    {
        if ($this->existeColumna()) {
            Schema::table('pedido', function (Blueprint $table) {
                $table->dropColumn('ped_rechaz');
            });
        }
    }

    /** Busca la columna en cualquier esquema del search_path actual. */
    private function existeColumna(): bool
    {
        return DB::table('information_schema.columns')
            ->where('table_name', 'pedido')
            ->where('column_name', 'ped_rechaz')
            ->whereRaw('table_schema = ANY (current_schemas(false))')
            ->exists();
    }
};