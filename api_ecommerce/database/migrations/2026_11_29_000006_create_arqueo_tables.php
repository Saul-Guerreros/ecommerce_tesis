<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Arqueo = conteo de control de una apertura. Hay dos tipos:
 *   1 = PARCIAL (en cualquier momento del turno)
 *   2 = CIERRE  (el que precede al cierre; uno solo por apertura)
 *
 * Tiene doble detalle, porque controla dos cosas distintas:
 *
 *   detalle_arqueo : CUÁNTOS billetes y monedas hay (solo efectivo, caja
 *                    física). Su suma es arq_mondec.
 *   arqueo_medio   : cuánto hay POR MÉTODO DE PAGO (efectivo, transferencia,
 *                    billetera, cheque...), sistema contra declarado.
 *
 * En la caja virtual no hay billetes: el arqueo solo lleva arqueo_medio,
 * y ahí "sistema" es lo cobrado según los comprobantes validados y
 * "declarado" es lo facturado (la conciliación del cierre automático).
 *
 * arq_usuid NULL = lo generó el sistema (cierre automático de la virtual).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('arqueo', function (Blueprint $table) {
            $table->increments('arq_id');
            $table->unsignedInteger('arq_apeid');
            $table->unsignedInteger('arq_usuid')->nullable();
            $table->smallInteger('arq_tipo')->default(1);       // 1=Parcial, 2=Cierre
            $table->decimal('arq_monsis', 14, 2);               // efectivo según el sistema
            $table->decimal('arq_mondec', 14, 2);               // efectivo contado
            $table->string('arq_obs', 150)->nullable();
            $table->timestamp('arq_creado')->useCurrent();

            $table->foreign('arq_apeid', 'fk_arq_ape')->references('ape_id')->on('apertura_caja')
                  ->onUpdate('cascade')->onDelete('restrict');
            $table->foreign('arq_usuid', 'fk_arq_usu')->references('usu_id')->on('usuario')
                  ->onUpdate('cascade')->onDelete('restrict');

            $table->index('arq_apeid', 'ix_arq_apertura');
        });

        DB::statement('ALTER TABLE arqueo ADD COLUMN arq_difere NUMERIC(14,2)
            GENERATED ALWAYS AS (arq_mondec - arq_monsis) STORED');
        DB::statement('ALTER TABLE arqueo ADD CONSTRAINT ck_arq_tipo CHECK (arq_tipo IN (1, 2))');
        DB::statement('ALTER TABLE arqueo ADD CONSTRAINT ck_arq_montos
            CHECK (arq_monsis >= 0 AND arq_mondec >= 0)');

        // Un solo arqueo de cierre por apertura.
        DB::statement('CREATE UNIQUE INDEX uq_arq_cierre_unico
            ON arqueo (arq_apeid) WHERE arq_tipo = 2');

        // --- Conteo físico por denominación ---
        Schema::create('detalle_arqueo', function (Blueprint $table) {
            $table->increments('dar_id');
            $table->unsignedInteger('dar_arqid');
            $table->unsignedSmallInteger('dar_denid');
            $table->integer('dar_cantid');

            $table->foreign('dar_arqid', 'fk_dar_arq')->references('arq_id')->on('arqueo')
                  ->onUpdate('cascade')->onDelete('cascade');
            $table->foreign('dar_denid', 'fk_dar_den')->references('den_id')->on('denominacion')
                  ->onUpdate('cascade')->onDelete('restrict');

            $table->unique(['dar_arqid', 'dar_denid'], 'uq_dar_arqueo_den');
        });

        DB::statement('ALTER TABLE detalle_arqueo ADD CONSTRAINT ck_dar_cantid CHECK (dar_cantid > 0)');

        // --- Control por método de pago ---
        Schema::create('arqueo_medio', function (Blueprint $table) {
            $table->increments('arm_id');
            $table->unsignedInteger('arm_arqid');
            $table->unsignedSmallInteger('arm_mpaid');
            $table->decimal('arm_monsis', 14, 2)->default(0);
            $table->decimal('arm_mondec', 14, 2)->default(0);

            $table->foreign('arm_arqid', 'fk_arm_arq')->references('arq_id')->on('arqueo')
                  ->onUpdate('cascade')->onDelete('cascade');
            $table->foreign('arm_mpaid', 'fk_arm_mpa')->references('mpa_id')->on('metodo_pago')
                  ->onUpdate('cascade')->onDelete('restrict');

            $table->unique(['arm_arqid', 'arm_mpaid'], 'uq_arm_arqueo_metodo');
        });

        DB::statement('ALTER TABLE arqueo_medio ADD COLUMN arm_difere NUMERIC(14,2)
            GENERATED ALWAYS AS (arm_mondec - arm_monsis) STORED');
        DB::statement('ALTER TABLE arqueo_medio ADD CONSTRAINT ck_arm_montos
            CHECK (arm_monsis >= 0 AND arm_mondec >= 0)');
    }

    public function down(): void
    {
        Schema::dropIfExists('arqueo_medio');
        Schema::dropIfExists('detalle_arqueo');
        Schema::dropIfExists('arqueo');
    }
};
