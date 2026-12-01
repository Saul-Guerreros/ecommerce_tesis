<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Turno de caja. Una apertura = un período en el que una caja recibe dinero
 * y emite comprobantes; todo lo que entra queda atado a ella.
 *
 *   Caja física (caj_tipo = 1): la abre un cajero (ape_usuid), a mano.
 *   Caja virtual (caj_tipo = 2): la abre el sistema a las 00:00
 *     (ape_auto = true, ape_usuid NULL) y es una por día.
 *   Que una caja virtual siempre se abra en automático (y la física nunca)
 *   lo valida el service, no la base: un CHECK no puede mirar otra tabla.
 *   Lo que la base sí garantiza: una sola abierta por caja, una automática
 *   por día, y que toda apertura tenga un cajero o sea automática.
 *
 * ape_sucid se repite a propósito: la FK compuesta contra caja
 * (caj_id, caj_sucid) garantiza que la apertura sea de la sucursal de SU
 * caja. Es el uso para el que caja ya trae uq_caj_id_suc.
 *
 * uq_ape_id_caja es el destino de la FK compuesta de venta_cab: una factura
 * solo puede apuntar a una apertura de la MISMA caja desde la que se emitió
 * (ven_cajid).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('apertura_caja', function (Blueprint $table) {
            $table->increments('ape_id');
            $table->unsignedInteger('ape_cajid');
            $table->unsignedInteger('ape_sucid');
            $table->unsignedInteger('ape_usuid')->nullable();   // NULL = apertura automática
            $table->boolean('ape_auto')->default(false);
            $table->date('ape_fecha')->default(DB::raw('CURRENT_DATE'));
            $table->decimal('ape_monini', 14, 2)->default(0);   // fondo inicial en efectivo
            $table->smallInteger('ape_estado')->default(1);     // 1=Abierta, 2=Cerrada
            $table->string('ape_obs', 150)->nullable();
            $table->timestamp('ape_creado')->useCurrent();      // momento exacto de la apertura

            $table->foreign(['ape_cajid', 'ape_sucid'], 'fk_ape_caja')
                  ->references(['caj_id', 'caj_sucid'])->on('caja')
                  ->onUpdate('cascade')->onDelete('restrict');
            $table->foreign('ape_usuid', 'fk_ape_usu')->references('usu_id')->on('usuario')
                  ->onUpdate('cascade')->onDelete('restrict');

            $table->unique(['ape_id', 'ape_cajid'], 'uq_ape_id_caja');
            $table->index(['ape_cajid', 'ape_fecha'], 'ix_ape_caja_fecha');
        });

        DB::statement('ALTER TABLE apertura_caja ADD CONSTRAINT ck_ape_monini CHECK (ape_monini >= 0)');
        DB::statement('ALTER TABLE apertura_caja ADD CONSTRAINT ck_ape_estado CHECK (ape_estado IN (1, 2))');
        DB::statement('ALTER TABLE apertura_caja ADD CONSTRAINT ck_ape_operador
            CHECK (ape_auto OR ape_usuid IS NOT NULL)');

        // Una sola apertura abierta por caja a la vez.
        DB::statement('CREATE UNIQUE INDEX uq_ape_una_abierta
            ON apertura_caja (ape_cajid) WHERE ape_estado = 1');

        // La automática es una por día.
        DB::statement('CREATE UNIQUE INDEX uq_ape_auto_dia
            ON apertura_caja (ape_cajid, ape_fecha) WHERE ape_auto');
    }

    public function down(): void
    {
        Schema::dropIfExists('apertura_caja');
    }
};
