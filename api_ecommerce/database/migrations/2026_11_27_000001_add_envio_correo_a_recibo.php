<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('recibo', function (Blueprint $table) {
            // NULL = nunca se intentó enviar. true/false = resultado del último envío.
            $table->boolean('rec_correo_enviado')->nullable();
            $table->string('rec_correo_detalle', 255)->nullable();
            $table->timestamp('rec_correo_fecha')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('recibo', function (Blueprint $table) {
            $table->dropColumn(['rec_correo_enviado', 'rec_correo_detalle', 'rec_correo_fecha']);
        });
    }
};