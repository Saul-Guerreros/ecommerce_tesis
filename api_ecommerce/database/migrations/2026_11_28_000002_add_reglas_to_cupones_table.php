<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Reglas completas del cupón (documento "Cupón de descuento").
 *
 * cupones
 *   name              Nombre de la promoción (solo informativo para el admin).
 *   type_discount     Se amplía: 1 = porcentual, 2 = monto fijo, 3 = envío gratuito.
 *   fixed_mode        Solo para monto fijo: 1 = una sola vez por pedido,
 *                     2 = por unidad. NULL en los otros tipos.
 *   min_purchase      Monto mínimo de compra (sobre los productos elegibles).
 *   max_discount      Descuento máximo en guaraníes (tope), si corresponde.
 *   start_date / end_date   Vigencia (ambas fechas incluidas).
 *   num_use_customer  Límite de usos por cliente (NULL = sin límite).
 *   customer_type     1 = todos, 2 = minoristas, 3 = mayoristas.
 *   type_cupone       Se amplía: 4 = todos los productos.
 *
 * Los cupones de monto fijo que ya existían se descontaban por unidad: se
 * migran con fixed_mode = 2 para que no cambie su comportamiento.
 *
 * cupone_uso.cuo_desenv   Envío que el cupón le ahorró al cliente (cupón de
 *                         envío gratuito). cuo_monto sigue siendo el descuento
 *                         sobre los productos.
 *
 * detalle_pedido.dpd_tipdes   Ahora admite 3 (envío gratuito).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('cupones', function (Blueprint $table) {
            $table->string('name', 120)->nullable();
            $table->tinyInteger('fixed_mode')->nullable();
            $table->decimal('min_purchase', 14, 2)->nullable();
            $table->decimal('max_discount', 14, 2)->nullable();
            $table->date('start_date')->nullable();
            $table->date('end_date')->nullable();
            $table->unsignedInteger('num_use_customer')->nullable();
            $table->tinyInteger('customer_type')->default(1);
        });

        // Antes de las restricciones: los fijos existentes pasan a "por unidad".
        DB::table('cupones')->where('type_discount', 2)->update(['fixed_mode' => 2]);

        DB::statement("ALTER TABLE cupones ADD CONSTRAINT ck_cupones_tipo CHECK (type_discount IN (1,2,3))");
        DB::statement("ALTER TABLE cupones ADD CONSTRAINT ck_cupones_alcance CHECK (type_cupone IN (1,2,3,4))");
        DB::statement("ALTER TABLE cupones ADD CONSTRAINT ck_cupones_cliente CHECK (customer_type IN (1,2,3))");
        // CASE y no AND/OR: en PostgreSQL un CHECK que da NULL PASA, y "fixed_mode IN (1,2)"
        // da NULL cuando fixed_mode es NULL (justo el caso que se quiere impedir).
        DB::statement("ALTER TABLE cupones ADD CONSTRAINT ck_cupones_modo CHECK (
            CASE WHEN type_discount = 2 THEN COALESCE(fixed_mode IN (1,2), FALSE) ELSE fixed_mode IS NULL END
        )");
        DB::statement("ALTER TABLE cupones ADD CONSTRAINT ck_cupones_montos CHECK (
            (min_purchase IS NULL OR min_purchase >= 0) AND (max_discount IS NULL OR max_discount > 0)
        )");
        DB::statement("ALTER TABLE cupones ADD CONSTRAINT ck_cupones_vigencia CHECK (
            start_date IS NULL OR end_date IS NULL OR end_date >= start_date
        )");

        Schema::table('cupone_uso', function (Blueprint $table) {
            $table->decimal('cuo_desenv', 14, 2)->default(0);
        });

        DB::statement('ALTER TABLE detalle_pedido DROP CONSTRAINT IF EXISTS ck_dpd_tipdes');
        DB::statement("ALTER TABLE detalle_pedido ADD CONSTRAINT ck_dpd_tipdes CHECK (dpd_tipdes IS NULL OR dpd_tipdes IN (1,2,3))");
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE detalle_pedido DROP CONSTRAINT IF EXISTS ck_dpd_tipdes');
        DB::statement("ALTER TABLE detalle_pedido ADD CONSTRAINT ck_dpd_tipdes CHECK (dpd_tipdes IS NULL OR dpd_tipdes IN (1,2))");

        Schema::table('cupone_uso', function (Blueprint $table) {
            $table->dropColumn('cuo_desenv');
        });

        foreach (['ck_cupones_vigencia', 'ck_cupones_montos', 'ck_cupones_modo',
                  'ck_cupones_cliente', 'ck_cupones_alcance', 'ck_cupones_tipo'] as $restriccion) {
            DB::statement("ALTER TABLE cupones DROP CONSTRAINT IF EXISTS {$restriccion}");
        }

        Schema::table('cupones', function (Blueprint $table) {
            $table->dropColumn([
                'name', 'fixed_mode', 'min_purchase', 'max_discount',
                'start_date', 'end_date', 'num_use_customer', 'customer_type',
            ]);
        });
    }
};
