<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * CP-039a: la única falla de pantalla del catálogo era NB_PANTALLA (solo
 * notebooks). Para un celular, tablet o monitor con la pantalla rota la IA
 * no tenía falla compatible y la solicitud quedaba en la categoría "Otro".
 * Se agrega una falla de pantalla GENERAL asociada a "Pantalla y video".
 */
return new class extends Migration
{
    public function up(): void
    {
        if (DB::table('falla')->where('fll_codigo', 'PANTALLA_DANADA')->exists()) {
            return;
        }

        DB::table('falla')->insert([
            'fll_codigo' => 'PANTALLA_DANADA',
            'fll_descri' => 'Pantalla rota, con líneas o táctil que no responde',
            'fll_tdiid'  => null,
            'fll_estado' => 1,
            'fll_cafid'  => DB::table('categoria_falla')->where('caf_codigo', 'PANTALLA')->value('caf_id'),
            'fll_creado' => now(),
        ]);
    }

    public function down(): void
    {
        $id = DB::table('falla')->where('fll_codigo', 'PANTALLA_DANADA')->value('fll_id');
        $enUso = $id && (
            DB::table('clasificacion_solicitud')->where('cls_fllia', $id)->exists()
            || DB::table('diagnostico_preliminar_falla')->where('dpf_fllid', $id)->exists()
        );

        if ($id && ! $enUso) {
            DB::table('falla')->where('fll_id', $id)->delete();
        }
    }
};
