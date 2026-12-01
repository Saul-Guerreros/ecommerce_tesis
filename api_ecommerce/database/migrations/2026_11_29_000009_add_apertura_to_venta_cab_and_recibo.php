<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Ata la factura y el recibo al turno de caja en el que se emitieron.
 *
 *   venta_cab.ven_apeid : turno en que se emitió la factura. FK COMPUESTA
 *                         (ven_apeid, ven_cajid) contra apertura_caja
 *                         (ape_id, ape_cajid): la apertura tiene que ser de
 *                         la misma caja (punto de expedición) de la factura.
 *   recibo.rec_apeid    : turno en que ENTRÓ el dinero. Puede ser otro que
 *                         el de la factura (cobro contra entrega al retirar
 *                         en el mostrador).
 *
 * NULLABLE por ahora, a propósito: el código que hoy emite facturas y
 * recibos no conoce las aperturas, y un NOT NULL lo rompería. Se pasa a
 * NOT NULL en una migración propia cuando los services ya asignen el
 * turno. Con la FK compuesta, un NULL en ven_apeid simplemente no se valida.
 *
 * Que la apertura esté ABIERTA (ape_estado = 1) al asignarla lo valida el
 * service que emite la factura o el recibo; la base no mira ese estado.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('venta_cab', function (Blueprint $table) {
            $table->unsignedInteger('ven_apeid')->nullable()->after('ven_cajid');

            $table->foreign(['ven_apeid', 'ven_cajid'], 'fk_ven_ape')
                  ->references(['ape_id', 'ape_cajid'])->on('apertura_caja')
                  ->onUpdate('cascade')->onDelete('restrict');

            $table->index('ven_apeid', 'ix_ven_apertura');
        });

        Schema::table('recibo', function (Blueprint $table) {
            $table->unsignedInteger('rec_apeid')->nullable()->after('rec_venid');

            $table->foreign('rec_apeid', 'fk_rec_ape')
                  ->references('ape_id')->on('apertura_caja')
                  ->onUpdate('cascade')->onDelete('restrict');

            $table->index('rec_apeid', 'ix_rec_apertura');
        });
    }

    public function down(): void
    {
        Schema::table('recibo', function (Blueprint $table) {
            $table->dropForeign('fk_rec_ape');
            $table->dropIndex('ix_rec_apertura');
            $table->dropColumn('rec_apeid');
        });

        Schema::table('venta_cab', function (Blueprint $table) {
            $table->dropForeign('fk_ven_ape');
            $table->dropIndex('ix_ven_apertura');
            $table->dropColumn('ven_apeid');
        });
    }
};
