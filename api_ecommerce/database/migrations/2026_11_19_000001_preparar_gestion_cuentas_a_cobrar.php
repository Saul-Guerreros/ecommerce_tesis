<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Gestión de Cuentas a Cobrar en el panel: el pago que declara el cliente
 * en "Mis Cuotas" pasa por el mismo ciclo que en Gestión de Pedidos.
 *
 *   comprobante validado  ->  recibo emitido  ->  cobro registrado
 *
 * Dos cambios, uno por etapa del ciclo:
 *
 * 1. cuota_comprobante gana las columnas de validación (espejo exacto de
 *    pedido_comprobante). Hasta ahora sólo tenía ccm_verifi: quién validó
 *    y cuándo no quedaba registrado, y eso es justamente lo que la
 *    auditoría del módulo necesita.
 *
 * 2. recibo gana un estado intermedio EMITIDO (2). El recibo se genera
 *    como DOCUMENTO antes de que entre la plata, igual que la factura en
 *    un pedido; el cobro se registra después, contra ese recibo. Sin el
 *    estado intermedio no habría forma de distinguir "recibo generado,
 *    cobro pendiente" de "cobrado".
 *
 * rec_mpaid pasa a nullable por el mismo motivo que cpa_mpaid: al emitir
 * el recibo todavía no se sabe con qué medio se cobra, y con pago
 * dividido la pregunta no tiene una sola respuesta.
 */
return new class extends Migration
{
    public function up(): void
    {
        // ============================================================
        //  1. Validación del comprobante de cuotas
        // ============================================================

        Schema::table('cuota_comprobante', function (Blueprint $table) {
            $table->string('ccm_observ', 255)->nullable()->after('ccm_verifi');
            $table->unsignedInteger('ccm_usuver')->nullable()->after('ccm_observ');
            $table->timestamp('ccm_fechver')->nullable()->after('ccm_usuver');

            $table->foreign('ccm_usuver', 'fk_ccm_usuver')
                  ->references('usu_id')->on('usuario')
                  ->onUpdate('cascade')->onDelete('set null');
        });

        // Las declaraciones ya confirmadas con el flujo anterior tienen
        // ccm_verifi = true sin fecha. Se les asigna la de subida para que
        // el CHECK de abajo pueda crearse sobre datos coherentes.
        DB::statement('
            UPDATE cuota_comprobante
               SET ccm_fechver = ccm_subido
             WHERE ccm_verifi = true AND ccm_fechver IS NULL
        ');

        // Un comprobante validado tiene fecha de validación, y al revés.
        // Impide que un UPDATE parcial deje el dato a medias.
        DB::statement('ALTER TABLE cuota_comprobante ADD CONSTRAINT ck_ccm_validado
            CHECK (ccm_verifi = (ccm_fechver IS NOT NULL))');

        // ============================================================
        //  2. Estado EMITIDO en el recibo
        // ============================================================

        Schema::table('recibo', function (Blueprint $table) {
            // Declaración del cliente que originó el recibo. Espejo de
            // rec_ppaid, que cumple el mismo papel en la venta al contado.
            $table->unsignedBigInteger('rec_cpaid')->nullable()->after('rec_ppaid');

            $table->foreign('rec_cpaid', 'fk_rec_cpa')
                  ->references('cpa_id')->on('cuota_pago')
                  ->onUpdate('cascade')->onDelete('restrict');
        });

        DB::statement('ALTER TABLE recibo ALTER COLUMN rec_mpaid DROP NOT NULL');

        DB::statement('ALTER TABLE recibo DROP CONSTRAINT IF EXISTS ck_rec_estado');
        DB::statement('ALTER TABLE recibo ADD CONSTRAINT ck_rec_estado
            CHECK (rec_estado IN (0, 1, 2))');

        // El nullable de rec_mpaid existe para los recibos que todavía no
        // se cobraron (emitidos) y para los que se anularon antes de
        // cobrarse. Un recibo ACTIVO siempre tiene su medio de pago.
        DB::statement('ALTER TABLE recibo ADD CONSTRAINT ck_rec_mpa_cobrado
            CHECK (rec_estado <> 1 OR rec_mpaid IS NOT NULL)');

        // Como máximo UN recibo emitido por factura: dos documentos
        // abiertos sobre la misma deuda es justo lo que no puede pasar.
        DB::statement('CREATE UNIQUE INDEX uq_rec_emitido_venta
            ON recibo (rec_venid) WHERE rec_estado = 2');

        // Una declaración del cliente origina un solo recibo vivo.
        DB::statement('CREATE UNIQUE INDEX uq_rec_cpa_vivo
            ON recibo (rec_cpaid) WHERE rec_cpaid IS NOT NULL AND rec_estado <> 0');

        DB::statement('CREATE INDEX ix_rec_estado ON recibo (rec_estado)');
    }

    public function down(): void
    {
        DB::statement('DROP INDEX IF EXISTS ix_rec_estado');
        DB::statement('DROP INDEX IF EXISTS uq_rec_cpa_vivo');
        DB::statement('DROP INDEX IF EXISTS uq_rec_emitido_venta');

        DB::statement('ALTER TABLE recibo DROP CONSTRAINT IF EXISTS ck_rec_mpa_cobrado');
        DB::statement('ALTER TABLE recibo DROP CONSTRAINT IF EXISTS ck_rec_estado');

        // Los recibos emitidos nunca llegaron a cobrarse: se descartan para
        // poder volver al CHECK de dos estados y a rec_mpaid NOT NULL.
        DB::statement('DELETE FROM recibo_detalle WHERE rdt_recid IN
            (SELECT rec_id FROM recibo WHERE rec_estado = 2)');
        DB::statement('DELETE FROM recibo WHERE rec_estado = 2');

        DB::statement('ALTER TABLE recibo ADD CONSTRAINT ck_rec_estado
            CHECK (rec_estado IN (0, 1))');
        DB::statement('ALTER TABLE recibo ALTER COLUMN rec_mpaid SET NOT NULL');

        Schema::table('recibo', function (Blueprint $table) {
            $table->dropForeign('fk_rec_cpa');
            $table->dropColumn('rec_cpaid');
        });

        DB::statement('ALTER TABLE cuota_comprobante DROP CONSTRAINT IF EXISTS ck_ccm_validado');

        Schema::table('cuota_comprobante', function (Blueprint $table) {
            $table->dropForeign('fk_ccm_usuver');
            $table->dropColumn(['ccm_observ', 'ccm_usuver', 'ccm_fechver']);
        });
    }
};