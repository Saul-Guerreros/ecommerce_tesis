<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Billetes y monedas que el cajero cuenta en el arqueo físico.
 * Catálogo: se carga por seeder (DenominacionSeeder).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('denominacion', function (Blueprint $table) {
            $table->smallIncrements('den_id');
            $table->decimal('den_valor', 14, 2);
            $table->smallInteger('den_tipo');                   // 1=Billete, 2=Moneda
            $table->char('den_moneda', 3)->default('PYG');
            $table->smallInteger('den_estado')->default(1);     // 1=Activa, 0=Inactiva

            $table->unique(['den_moneda', 'den_valor'], 'uq_den_moneda_valor');
        });

        DB::statement('ALTER TABLE denominacion ADD CONSTRAINT ck_den_valor  CHECK (den_valor > 0)');
        DB::statement('ALTER TABLE denominacion ADD CONSTRAINT ck_den_tipo   CHECK (den_tipo IN (1, 2))');
        DB::statement('ALTER TABLE denominacion ADD CONSTRAINT ck_den_estado CHECK (den_estado IN (0, 1))');
    }

    public function down(): void
    {
        Schema::dropIfExists('denominacion');
    }
};
