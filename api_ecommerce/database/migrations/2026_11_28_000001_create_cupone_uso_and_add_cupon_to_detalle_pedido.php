<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Aplicación del cupón de descuento en la tienda.
 *
 * 1) cupone_uso: bitácora de usos. Un pedido usa como máximo UN cupón, y
 *    esta tabla es la que permite controlar los cupones "limitados"
 *    (cupones.type_count = 2 / num_use). Un uso solo cuenta mientras su
 *    pedido no esté CANCELADO: al vencer o cancelarse un pedido, el cupón
 *    se "libera" solo, sin tocar nada más.
 *
 * 2) detalle_pedido: foto del descuento en cada línea. El carrito ya tenía
 *    car_codcup / car_tipdes / car_descue; acá se copian al pedido para que
 *    el historial no cambie si el admin edita o borra el cupón después.
 *    dpd_precio sigue siendo el precio de lista; dpd_subtot el unitario ya
 *    con descuento; dpd_total el total de la línea con descuento (es el que
 *    usa la factura).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('cupone_uso', function (Blueprint $table) {
            $table->id('cuo_id');
            $table->unsignedBigInteger('cuo_cupid');
            $table->unsignedBigInteger('cuo_pedid');
            $table->unsignedInteger('cuo_cliid');
            $table->string('cuo_codigo', 250);          // foto del código usado
            $table->decimal('cuo_monto', 14, 2);        // total descontado en el pedido
            $table->timestamp('cuo_creado')->useCurrent();

            $table->foreign('cuo_cupid')->references('id')->on('cupones')
                  ->onUpdate('cascade')->onDelete('restrict');
            $table->foreign('cuo_pedid')->references('ped_id')->on('pedido')
                  ->onUpdate('cascade')->onDelete('cascade');
            $table->foreign('cuo_cliid')->references('cli_id')->on('cliente')
                  ->onUpdate('cascade')->onDelete('restrict');

            $table->unique('cuo_pedid', 'uq_cuo_pedido');
            $table->index('cuo_cupid', 'ix_cuo_cupon');
        });

        Schema::table('detalle_pedido', function (Blueprint $table) {
            $table->string('dpd_codcup', 250)->nullable();             // código del cupón
            $table->unsignedSmallInteger('dpd_tipdes')->nullable();    // 1 = %, 2 = monto fijo (por unidad)
            $table->decimal('dpd_descue', 14, 2)->nullable();          // valor configurado del cupón
            $table->decimal('dpd_desmon', 14, 2)->default(0);          // total descontado en la línea
        });

        DB::statement("ALTER TABLE detalle_pedido ADD CONSTRAINT ck_dpd_tipdes CHECK (dpd_tipdes IS NULL OR dpd_tipdes IN (1,2))");
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE detalle_pedido DROP CONSTRAINT IF EXISTS ck_dpd_tipdes');

        Schema::table('detalle_pedido', function (Blueprint $table) {
            $table->dropColumn(['dpd_codcup', 'dpd_tipdes', 'dpd_descue', 'dpd_desmon']);
        });

        Schema::dropIfExists('cupone_uso');
    }
};
