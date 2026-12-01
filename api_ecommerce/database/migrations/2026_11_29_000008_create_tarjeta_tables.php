<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Estructura para cobros con tarjeta. La tienda NO tiene pasarela ni POS
 * hoy; las tablas quedan listas para que conectarlos sea sumar código, no
 * rediseñar la base.
 *
 *   entidad        : bancos, financieras, procesadoras y billeteras.
 *   tarjeta        : marca y tipo (Visa crédito, Panal débito...).
 *   recibo_tarjeta : los datos de la operación, colgados del recibo.
 *                    Un recibo puede llevar más de una tarjeta (pago
 *                    dividido), por eso rtj_monto.
 *
 * Nunca se guarda el número completo de la tarjeta: solo los últimos 4
 * dígitos (rtj_ultdig), validados por CHECK.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('entidad', function (Blueprint $table) {
            $table->increments('ent_id');
            $table->string('ent_codigo', 10);
            $table->string('ent_descri', 60);
            $table->smallInteger('ent_tipo');                    // 1=Banco, 2=Financiera, 3=Procesadora, 4=Billetera
            $table->string('ent_telefo', 20)->nullable();
            $table->string('ent_direcc', 80)->nullable();
            $table->smallInteger('ent_estado')->default(1);      // 1=Activa, 0=Inactiva
            $table->timestamp('ent_creado')->useCurrent();

            $table->unique('ent_codigo', 'uq_ent_codigo');
        });

        DB::statement('ALTER TABLE entidad ADD CONSTRAINT ck_ent_tipo   CHECK (ent_tipo IN (1, 2, 3, 4))');
        DB::statement('ALTER TABLE entidad ADD CONSTRAINT ck_ent_estado CHECK (ent_estado IN (0, 1))');

        Schema::create('tarjeta', function (Blueprint $table) {
            $table->smallIncrements('tar_id');
            $table->string('tar_descri', 40);
            $table->smallInteger('tar_tipo');                    // 1=Crédito, 2=Débito
            $table->unsignedInteger('tar_entid')->nullable();    // emisora o procesadora
            $table->smallInteger('tar_estado')->default(1);
            $table->timestamp('tar_creado')->useCurrent();

            $table->foreign('tar_entid', 'fk_tar_ent')->references('ent_id')->on('entidad')
                  ->onUpdate('cascade')->onDelete('restrict');

            $table->unique(['tar_descri', 'tar_tipo'], 'uq_tar_descri_tipo');
        });

        DB::statement('ALTER TABLE tarjeta ADD CONSTRAINT ck_tar_tipo   CHECK (tar_tipo IN (1, 2))');
        DB::statement('ALTER TABLE tarjeta ADD CONSTRAINT ck_tar_estado CHECK (tar_estado IN (0, 1))');

        Schema::create('recibo_tarjeta', function (Blueprint $table) {
            $table->increments('rtj_id');
            $table->unsignedInteger('rtj_recid');
            $table->unsignedSmallInteger('rtj_tarid');
            $table->decimal('rtj_monto', 14, 2);                 // parte del recibo pagada con esta tarjeta
            $table->string('rtj_nroaut', 20);                    // nº de autorización
            $table->char('rtj_ultdig', 4)->nullable();           // últimos 4 dígitos, nunca el número completo
            $table->string('rtj_titula', 80)->nullable();
            $table->smallInteger('rtj_cuotas')->default(1);
            $table->string('rtj_lote', 20)->nullable();
            $table->timestamp('rtj_creado')->useCurrent();

            $table->foreign('rtj_recid', 'fk_rtj_rec')->references('rec_id')->on('recibo')
                  ->onUpdate('cascade')->onDelete('cascade');
            $table->foreign('rtj_tarid', 'fk_rtj_tar')->references('tar_id')->on('tarjeta')
                  ->onUpdate('cascade')->onDelete('restrict');

            $table->unique(['rtj_recid', 'rtj_nroaut'], 'uq_rtj_recibo_aut');
            $table->index('rtj_tarid', 'ix_rtj_tarjeta');
        });

        DB::statement('ALTER TABLE recibo_tarjeta ADD CONSTRAINT ck_rtj_monto  CHECK (rtj_monto > 0)');
        DB::statement('ALTER TABLE recibo_tarjeta ADD CONSTRAINT ck_rtj_cuotas CHECK (rtj_cuotas >= 1)');
        DB::statement("ALTER TABLE recibo_tarjeta ADD CONSTRAINT ck_rtj_ultdig
            CHECK (rtj_ultdig IS NULL OR rtj_ultdig ~ '^[0-9]{4}$')");
    }

    public function down(): void
    {
        Schema::dropIfExists('recibo_tarjeta');
        Schema::dropIfExists('tarjeta');
        Schema::dropIfExists('entidad');
    }
};
