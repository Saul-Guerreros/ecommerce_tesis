<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Libro de Ventas: registro fiscal por período y sucursal.
 *
 *   libro_venta     : el período (mes) de una sucursal, que se cierra.
 *   det_libro_venta : una fila por comprobante emitido (factura o nota de
 *                     crédito), con los importes COPIADOS del documento.
 *
 * Diferencia con libro_compra: aquel es una sola tabla plana; este separa
 * la cabecera del período porque el libro de ventas se CIERRA (declaración
 * mensual) y desde ese momento no admite más filas.
 *
 * Importes con el mismo criterio que venta_cab: lo gravado ya incluye su
 * IVA (por dentro), así que total = exenta + grav5 + grav10.
 *
 * dlv_signo: la nota de crédito resta (-1). dlv_estado: una factura anulada
 * sigue figurando en el libro (la numeración consumida se declara), marcada
 * como anulada, igual que libro_compra.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('libro_venta', function (Blueprint $table) {
            $table->increments('lvn_id');
            $table->unsignedInteger('lvn_sucid');
            $table->smallInteger('lvn_anho');
            $table->smallInteger('lvn_mes');
            $table->smallInteger('lvn_estado')->default(1);      // 1=Abierto, 2=Cerrado
            $table->timestamp('lvn_feccie')->nullable();
            $table->unsignedInteger('lvn_usucie')->nullable();   // quién cerró el período
            $table->timestamp('lvn_creado')->useCurrent();

            $table->foreign('lvn_sucid', 'fk_lvn_suc')->references('suc_id')->on('sucursal')
                  ->onUpdate('cascade')->onDelete('restrict');
            $table->foreign('lvn_usucie', 'fk_lvn_usucie')->references('usu_id')->on('usuario')
                  ->onUpdate('cascade')->onDelete('restrict');

            $table->unique(['lvn_sucid', 'lvn_anho', 'lvn_mes'], 'uq_lvn_periodo');
        });

        DB::statement('ALTER TABLE libro_venta ADD CONSTRAINT ck_lvn_mes CHECK (lvn_mes BETWEEN 1 AND 12)');
        DB::statement('ALTER TABLE libro_venta ADD CONSTRAINT ck_lvn_anho CHECK (lvn_anho >= 2000)');
        DB::statement('ALTER TABLE libro_venta ADD CONSTRAINT ck_lvn_estado CHECK (lvn_estado IN (1, 2))');
        DB::statement('ALTER TABLE libro_venta ADD CONSTRAINT ck_lvn_cierre
            CHECK ((lvn_estado = 2) = (lvn_feccie IS NOT NULL))');

        Schema::create('det_libro_venta', function (Blueprint $table) {
            $table->increments('dlv_id');
            $table->unsignedInteger('dlv_lvnid');
            $table->char('dlv_tipo', 2);                         // 'FV' Factura de venta / 'NC' Nota de crédito
            $table->unsignedInteger('dlv_venid')->nullable();
            $table->unsignedInteger('dlv_ncvid')->nullable();
            $table->smallInteger('dlv_estado')->default(1);      // 1=Vigente, 2=Anulado
            $table->smallInteger('dlv_signo')->default(1);       // 1 suma, -1 resta

            $table->date('dlv_fecha');
            $table->string('dlv_nrodoc', 15);                    // 001-001-0000001
            $table->char('dlv_timbrado', 8);
            $table->string('dlv_docnro', 20);                    // C.I. o RUC del adquirente
            $table->string('dlv_raznom', 150);

            $table->decimal('dlv_exenta', 14, 2)->default(0);
            $table->decimal('dlv_grav5', 14, 2)->default(0);
            $table->decimal('dlv_grav10', 14, 2)->default(0);
            $table->decimal('dlv_iva5', 14, 2)->default(0);
            $table->decimal('dlv_iva10', 14, 2)->default(0);
            $table->decimal('dlv_total', 14, 2)->default(0);

            $table->timestamp('dlv_creado')->useCurrent();

            $table->foreign('dlv_lvnid', 'fk_dlv_lvn')->references('lvn_id')->on('libro_venta')
                  ->onUpdate('cascade')->onDelete('restrict');
            $table->foreign('dlv_venid', 'fk_dlv_ven')->references('ven_id')->on('venta_cab')
                  ->onUpdate('cascade')->onDelete('restrict');
            $table->foreign('dlv_ncvid', 'fk_dlv_ncv')->references('ncv_id')->on('nota_credito_venta')
                  ->onUpdate('cascade')->onDelete('restrict');

            $table->index(['dlv_lvnid', 'dlv_fecha'], 'ix_dlv_libro_fecha');
        });

        DB::statement("ALTER TABLE det_libro_venta ADD CONSTRAINT ck_dlv_tipo CHECK (dlv_tipo IN ('FV', 'NC'))");
        DB::statement('ALTER TABLE det_libro_venta ADD CONSTRAINT ck_dlv_estado CHECK (dlv_estado IN (1, 2))');
        DB::statement('ALTER TABLE det_libro_venta ADD CONSTRAINT ck_dlv_signo CHECK (dlv_signo IN (1, -1))');

        // Arco exclusivo, coherente con el tipo y con el signo.
        DB::statement("ALTER TABLE det_libro_venta ADD CONSTRAINT ck_dlv_arco_exclusivo CHECK (
            (dlv_tipo = 'FV' AND dlv_venid IS NOT NULL AND dlv_ncvid IS NULL AND dlv_signo = 1) OR
            (dlv_tipo = 'NC' AND dlv_ncvid IS NOT NULL AND dlv_venid IS NULL AND dlv_signo = -1)
        )");

        DB::statement('ALTER TABLE det_libro_venta ADD CONSTRAINT ck_dlv_importes CHECK (
            dlv_exenta >= 0 AND dlv_grav5 >= 0 AND dlv_grav10 >= 0
            AND dlv_iva5 >= 0 AND dlv_iva10 >= 0 AND dlv_total >= 0)');
        DB::statement('ALTER TABLE det_libro_venta ADD CONSTRAINT ck_dlv_total
            CHECK (dlv_total = dlv_exenta + dlv_grav5 + dlv_grav10)');

        // Un comprobante no puede registrarse dos veces en el libro.
        DB::statement('CREATE UNIQUE INDEX uq_dlv_venta ON det_libro_venta (dlv_venid)
            WHERE dlv_venid IS NOT NULL');
        DB::statement('CREATE UNIQUE INDEX uq_dlv_nota ON det_libro_venta (dlv_ncvid)
            WHERE dlv_ncvid IS NOT NULL');
    }

    public function down(): void
    {
        Schema::dropIfExists('det_libro_venta');
        Schema::dropIfExists('libro_venta');
    }
};
