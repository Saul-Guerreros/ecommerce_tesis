<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * CP-045e: la IA elegía la falla correcta ("Pantalla rota o táctil sin
 * respuesta", cargada desde el panel), pero esa falla estaba asociada a la
 * categoría "Otro" (o sin categoría, que se resuelve como "Otro"), y el tipo
 * de problema de la solicitud quedaba en "Otro" en vez de "Pantalla y video".
 *
 * 1) Toda falla de pantalla/táctil/display sin categoría o en "Otro" pasa a
 *    "Pantalla y video". No toca las que el admin asignó a otra categoría.
 * 2) Las clasificaciones ya hechas con esas fallas se corrigen: la sugerencia
 *    de la IA (cls_cafia) siempre; la vigente (cls_cafid) solo si la dejó la
 *    IA (cls_estado = IA), para no pisar una corrección manual.
 */
return new class extends Migration
{
    public function up(): void
    {
        $pantalla = DB::table('categoria_falla')->where('caf_codigo', 'PANTALLA')->value('caf_id');
        $otro     = DB::table('categoria_falla')->where('caf_codigo', 'OTRO')->value('caf_id');

        if (! $pantalla) {
            return;   // catálogo de categorías sin cargar: nada que corregir
        }

        $fallas = DB::table('falla')
            ->where(fn ($q) => $q->whereNull('fll_cafid')->when($otro, fn ($q) => $q->orWhere('fll_cafid', $otro)))
            ->where(fn ($q) => $q->whereRaw("fll_descri ILIKE '%pantalla%'")
                ->orWhereRaw("fll_descri ILIKE '%táctil%'")
                ->orWhereRaw("fll_descri ILIKE '%tactil%'")
                ->orWhereRaw("fll_descri ILIKE '%display%'")
                ->orWhereRaw("fll_codigo ILIKE '%PANTALLA%'"))
            ->pluck('fll_id');

        if ($fallas->isEmpty()) {
            return;
        }

        DB::table('falla')->whereIn('fll_id', $fallas)->update(['fll_cafid' => $pantalla]);

        $sinCategoria = fn ($q, string $col) => $q->whereNull($col)->when($otro, fn ($q) => $q->orWhere($col, $otro));

        DB::table('clasificacion_solicitud')
            ->whereIn('cls_fllia', $fallas)
            ->where(fn ($q) => $sinCategoria($q, 'cls_cafia'))
            ->update(['cls_cafia' => $pantalla]);

        DB::table('clasificacion_solicitud')
            ->whereIn('cls_fllia', $fallas)
            ->where('cls_estado', 'IA')
            ->where(fn ($q) => $sinCategoria($q, 'cls_cafid'))
            ->update(['cls_cafid' => $pantalla]);
    }

    public function down(): void
    {
        // Corrección de datos: no se revierte (volvería a dejar el error).
    }
};
