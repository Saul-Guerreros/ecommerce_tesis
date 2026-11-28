<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Quién registró el cobro del recibo, y cuándo.
 *
 * Hasta la instrucción 2 emitir el recibo y registrar el cobro eran el
 * mismo acto, así que rec_usuid y rec_creado alcanzaban para las dos
 * cosas. Ahora son dos pasos separados y pueden hacerlos personas
 * distintas en momentos distintos: sin estas dos columnas la tarjeta
 * Historial tendría que atribuir el cobro a quien emitió el documento,
 * que es exactamente el tipo de dato que una auditoría no perdona.
 *
 * rec_fecha sigue siendo la fecha del extracto bancario (la que el admin
 * carga); rec_feccob es cuándo se asentó en el sistema. No son lo mismo y
 * las dos importan: una para el arqueo por período, la otra para la
 * trazabilidad.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('recibo', function (Blueprint $table) {
            $table->unsignedInteger('rec_usucob')->nullable()->after('rec_usuid');
            $table->timestamp('rec_feccob')->nullable()->after('rec_usucob');

            $table->foreign('rec_usucob', 'fk_rec_usucob')
                  ->references('usu_id')->on('usuario')
                  ->onUpdate('cascade')->onDelete('restrict');
        });

        // Los recibos que ya estaban cobrados vienen del flujo de un solo
        // acto: ahí el cobrador ERA el emisor y la fecha, la de creación.
        // Se arrastra ese dato en vez de dejarlo en NULL para que el
        // historial de los cobros viejos no quede mudo.
        DB::statement('
            UPDATE recibo
               SET rec_usucob = rec_usuid,
                   rec_feccob = rec_creado
             WHERE rec_estado <> 2 AND rec_feccob IS NULL
        ');

        // Un recibo cobrado tiene siempre su fecha de cobro. Un anulado la
        // conserva si llegó a cobrarse, y la deja en NULL si se anuló
        // estando sólo emitido: por eso el CHECK sólo mira el estado 1.
        DB::statement('ALTER TABLE recibo ADD CONSTRAINT ck_rec_cobrado
            CHECK (rec_estado <> 1 OR rec_feccob IS NOT NULL)');

        DB::statement('CREATE INDEX ix_rec_feccob ON recibo (rec_feccob)');
    }

    public function down(): void
    {
        DB::statement('DROP INDEX IF EXISTS ix_rec_feccob');
        DB::statement('ALTER TABLE recibo DROP CONSTRAINT IF EXISTS ck_rec_cobrado');

        Schema::table('recibo', function (Blueprint $table) {
            $table->dropForeign('fk_rec_usucob');
            $table->dropColumn(['rec_usucob', 'rec_feccob']);
        });
    }
};