<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Asegura que existan TODOS los estados de la solicitud de crédito.
 *
 * ACEPTADA y CONVERTIDA se agregaron al EstadoSolicitudSeeder después de
 * que algunas bases ya estaban cargadas. Sin ellos, aceptar una oferta
 * falla con "No query results for model EstadoSolicitud" (porCodigo()).
 * Una migración corre sola con `php artisan migrate`; no depende de que
 * alguien recuerde volver a correr el seeder.
 *
 * Idempotente: no toca los estados que ya existen.
 */
return new class extends Migration
{
    private const ESTADOS = [
        ['esc_codigo' => 'PENDIENTE',   'esc_descri' => 'RECIBIDA',        'esc_orden' => 1],
        ['esc_codigo' => 'EN_REVISION', 'esc_descri' => 'EN EVALUACIÓN',   'esc_orden' => 2],
        ['esc_codigo' => 'APROBADA',    'esc_descri' => 'APROBADA',        'esc_orden' => 3],
        ['esc_codigo' => 'ACEPTADA',    'esc_descri' => 'ACEPTADA',        'esc_orden' => 4],
        ['esc_codigo' => 'RECHAZADA',   'esc_descri' => 'RECHAZADA',       'esc_orden' => 5],
        ['esc_codigo' => 'ANULADA',     'esc_descri' => 'ANULADA',         'esc_orden' => 6],
        ['esc_codigo' => 'CONVERTIDA',  'esc_descri' => 'PEDIDO GENERADO', 'esc_orden' => 7],
    ];

    public function up(): void
    {
        foreach (self::ESTADOS as $estado) {
            if (DB::table('estado_solicitud')->where('esc_codigo', $estado['esc_codigo'])->exists()) {
                continue;
            }

            DB::table('estado_solicitud')->insert($estado + ['esc_estado' => 1, 'esc_creado' => now()]);
        }
    }

    public function down(): void
    {
        // No se borran: otras solicitudes pueden estar usándolos.
    }
};
