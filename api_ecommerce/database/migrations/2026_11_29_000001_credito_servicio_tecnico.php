<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Crédito para el servicio técnico.
 *
 * Reutiliza el circuito de crédito de pedidos (solicitud_credito y sus
 * tablas hijas, evaluación del admin, oferta y cronograma) con tres cambios:
 *
 *  1. plan_cuota_servicio: planes propios del servicio técnico (cantidad de
 *     cuotas, recargo y monto mínimo). Un servicio no es un producto, así que
 *     no puede usar configuracion_cuota (que es por producto).
 *
 *  2. solicitud_credito.scr_sseid: la solicitud nace de un servicio LISTO y
 *     no del carrito. scr_canal distingue si la cargó el cliente desde la
 *     tienda (WEB) o el cajero en el local (MOSTRADOR).
 *
 *  3. Columnas que dejan de ser obligatorias:
 *       - solicitud_credito_detalle.scd_prdid: la línea "Servicio técnico
 *         SS-..." no apunta a un producto del catálogo.
 *       - solicitud_credito.scr_usuid: un cliente de mostrador puede no
 *         tener cuenta web.
 *       - solicitud_credito.scr_email: idem, puede no tener correo.
 *     Un CHECK mantiene la regla original para las solicitudes WEB.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('plan_cuota_servicio', function (Blueprint $table) {
            $table->smallIncrements('pcs_id');
            $table->unsignedSmallInteger('pcs_cantidad');
            $table->decimal('pcs_recargo_pct', 5, 2)->default(0);
            // Monto mínimo a financiar para ofrecer el plan (0 = sin mínimo).
            $table->decimal('pcs_monto_min', 14, 2)->default(0);
            $table->boolean('pcs_estado')->default(true);
            $table->timestamp('pcs_creado')->useCurrent();

            $table->unique('pcs_cantidad', 'uq_pcs_cantidad');
        });

        DB::statement('ALTER TABLE plan_cuota_servicio ADD CONSTRAINT ck_pcs_cantidad CHECK (pcs_cantidad BETWEEN 2 AND 36)');
        DB::statement('ALTER TABLE plan_cuota_servicio ADD CONSTRAINT ck_pcs_recargo CHECK (pcs_recargo_pct >= 0 AND pcs_recargo_pct <= 200)');
        DB::statement('ALTER TABLE plan_cuota_servicio ADD CONSTRAINT ck_pcs_monto_min CHECK (pcs_monto_min >= 0)');

        // Planes de partida: el administrador los ajusta desde el panel.
        DB::table('plan_cuota_servicio')->insert([
            ['pcs_cantidad' => 3,  'pcs_recargo_pct' => 5,  'pcs_monto_min' => 300000, 'pcs_estado' => true],
            ['pcs_cantidad' => 6,  'pcs_recargo_pct' => 10, 'pcs_monto_min' => 600000, 'pcs_estado' => true],
            ['pcs_cantidad' => 12, 'pcs_recargo_pct' => 20, 'pcs_monto_min' => 1200000, 'pcs_estado' => true],
        ]);

        Schema::table('solicitud_credito', function (Blueprint $table) {
            $table->unsignedBigInteger('scr_sseid')->nullable();
            $table->string('scr_canal', 10)->default('WEB');

            $table->foreign('scr_sseid', 'fk_scr_sse')
                ->references('sse_id')->on('solicitud_servicio')
                ->restrictOnDelete();

            $table->index('scr_sseid', 'ix_scr_sseid');
        });

        DB::statement("ALTER TABLE solicitud_credito ADD CONSTRAINT ck_scr_canal
            CHECK (scr_canal IN ('WEB', 'MOSTRADOR'))");

        DB::statement('ALTER TABLE solicitud_credito ALTER COLUMN scr_usuid DROP NOT NULL');
        DB::statement('ALTER TABLE solicitud_credito ALTER COLUMN scr_email DROP NOT NULL');

        // La solicitud WEB la genera un cliente con cuenta: usuario y correo
        // siguen siendo obligatorios. Solo el mostrador puede omitirlos.
        DB::statement("ALTER TABLE solicitud_credito ADD CONSTRAINT ck_scr_web_usuario
            CHECK (scr_canal = 'MOSTRADOR' OR (scr_usuid IS NOT NULL AND scr_email IS NOT NULL))");

        // El mostrador solo existe para el servicio técnico.
        DB::statement("ALTER TABLE solicitud_credito ADD CONSTRAINT ck_scr_mostrador_servicio
            CHECK (scr_canal = 'WEB' OR scr_sseid IS NOT NULL)");

        DB::statement('ALTER TABLE solicitud_credito_detalle ALTER COLUMN scd_prdid DROP NOT NULL');
    }

    public function down(): void
    {
        DB::statement('DELETE FROM solicitud_credito_detalle WHERE scd_prdid IS NULL');
        DB::statement('ALTER TABLE solicitud_credito_detalle ALTER COLUMN scd_prdid SET NOT NULL');

        DB::statement('ALTER TABLE solicitud_credito DROP CONSTRAINT IF EXISTS ck_scr_mostrador_servicio');
        DB::statement('ALTER TABLE solicitud_credito DROP CONSTRAINT IF EXISTS ck_scr_web_usuario');
        DB::statement('ALTER TABLE solicitud_credito DROP CONSTRAINT IF EXISTS ck_scr_canal');

        Schema::table('solicitud_credito', function (Blueprint $table) {
            $table->dropForeign('fk_scr_sse');
            $table->dropIndex('ix_scr_sseid');
            $table->dropColumn(['scr_sseid', 'scr_canal']);
        });

        DB::statement('ALTER TABLE solicitud_credito ALTER COLUMN scr_email SET NOT NULL');
        DB::statement('ALTER TABLE solicitud_credito ALTER COLUMN scr_usuid SET NOT NULL');

        Schema::dropIfExists('plan_cuota_servicio');
    }
};
