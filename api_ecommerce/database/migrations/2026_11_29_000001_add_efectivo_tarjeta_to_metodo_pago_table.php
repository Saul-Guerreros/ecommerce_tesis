<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Dos banderas del catálogo metodo_pago que la caja necesita:
 *
 *   mpa_efectv : el método mueve billetes y monedas. Solo ese dinero entra
 *                al arqueo físico (detalle_arqueo); el resto se concilia
 *                por método en arqueo_medio.
 *   mpa_reqtar : el método exige registrar los datos de la tarjeta
 *                (recibo_tarjeta). Hoy ningún método activo la usa: la
 *                estructura queda lista para cuando exista una pasarela o
 *                un POS, sin tocar el checkout.
 *
 * Se agregan al catálogo existente en lugar de crear un medio_cobro
 * paralelo: dos catálogos de "forma de pago" terminarían desincronizados.
 *
 * Los códigos EFECTIVO y TARJETA_* todavía no existen en el seeder; cuando
 * se agreguen (venta en mostrador) nacen con la bandera correcta desde el
 * seeder, y este UPDATE solo cubre lo que ya está cargado.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('metodo_pago', function (Blueprint $table) {
            $table->boolean('mpa_efectv')->default(false)->after('mpa_requcom');
            $table->boolean('mpa_reqtar')->default(false)->after('mpa_efectv');
        });

        DB::statement("UPDATE metodo_pago SET mpa_efectv = true
                        WHERE mpa_codigo IN ('CONTRAENTREGA', 'EFECTIVO')");
        DB::statement("UPDATE metodo_pago SET mpa_reqtar = true
                        WHERE mpa_codigo IN ('TARJETA_CREDITO', 'TARJETA_DEBITO', 'TARJETA_CUOTAS')");
    }

    public function down(): void
    {
        Schema::table('metodo_pago', function (Blueprint $table) {
            $table->dropColumn(['mpa_efectv', 'mpa_reqtar']);
        });
    }
};
