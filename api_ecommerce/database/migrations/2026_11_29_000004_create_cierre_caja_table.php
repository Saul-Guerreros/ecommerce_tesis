<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Cierre del turno. 1:1 con apertura_caja.
 *
 *   cie_monsis : efectivo que el sistema calcula que debe haber
 *                (fondo inicial + cobros en efectivo - recaudaciones).
 *   cie_mondec : efectivo que el cajero declara tener.
 *   cie_difere : faltante (-) o sobrante (+), calculado por la base.
 *
 * En la caja virtual el cierre es automático (cie_auto = true, cie_usuid
 * NULL) y no maneja efectivo: ambos montos quedan en 0. Su control real es
 * el arqueo por método (arqueo_medio).
 *
 * Dos cierres para la misma apertura no pueden existir (uq_cie_apertura).
 * Marcar la apertura como cerrada (ape_estado = 2) es trabajo del service de
 * cierre, dentro de la misma transacción que inserta esta fila.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('cierre_caja', function (Blueprint $table) {
            $table->increments('cie_id');
            $table->unsignedInteger('cie_apeid');
            $table->unsignedInteger('cie_usuid')->nullable();   // NULL = cierre automático
            $table->boolean('cie_auto')->default(false);
            $table->decimal('cie_monsis', 14, 2);
            $table->decimal('cie_mondec', 14, 2);
            $table->string('cie_obs', 150)->nullable();
            $table->timestamp('cie_creado')->useCurrent();

            $table->foreign('cie_apeid', 'fk_cie_ape')->references('ape_id')->on('apertura_caja')
                  ->onUpdate('cascade')->onDelete('restrict');
            $table->foreign('cie_usuid', 'fk_cie_usu')->references('usu_id')->on('usuario')
                  ->onUpdate('cascade')->onDelete('restrict');

            $table->unique('cie_apeid', 'uq_cie_apertura');
        });

        DB::statement('ALTER TABLE cierre_caja ADD COLUMN cie_difere NUMERIC(14,2)
            GENERATED ALWAYS AS (cie_mondec - cie_monsis) STORED');

        DB::statement('ALTER TABLE cierre_caja ADD CONSTRAINT ck_cie_montos
            CHECK (cie_monsis >= 0 AND cie_mondec >= 0)');
        DB::statement('ALTER TABLE cierre_caja ADD CONSTRAINT ck_cie_operador
            CHECK (cie_auto OR cie_usuid IS NOT NULL)');
    }

    public function down(): void
    {
        Schema::dropIfExists('cierre_caja');
    }
};
