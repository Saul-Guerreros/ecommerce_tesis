<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Retiro parcial de efectivo durante el turno (el cajero pasa el excedente
 * a resguardo). Resta del efectivo que cie_monsis espera encontrar al cierre.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('recaudacion', function (Blueprint $table) {
            $table->increments('rca_id');
            $table->unsignedInteger('rca_apeid');
            $table->unsignedInteger('rca_usuid');
            $table->decimal('rca_monto', 14, 2);
            $table->string('rca_obs', 150)->nullable();
            $table->timestamp('rca_creado')->useCurrent();

            $table->foreign('rca_apeid', 'fk_rca_ape')->references('ape_id')->on('apertura_caja')
                  ->onUpdate('cascade')->onDelete('restrict');
            $table->foreign('rca_usuid', 'fk_rca_usu')->references('usu_id')->on('usuario')
                  ->onUpdate('cascade')->onDelete('restrict');

            $table->index('rca_apeid', 'ix_rca_apertura');
        });

        DB::statement('ALTER TABLE recaudacion ADD CONSTRAINT ck_rca_monto CHECK (rca_monto > 0)');
    }

    public function down(): void
    {
        Schema::dropIfExists('recaudacion');
    }
};
