<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Gestión básica de caja (RF-035): pone en funcionamiento las tablas
 * creadas el 2026-11-29 (apertura_caja, arqueo, cierre_caja, ...).
 *
 *  1. Caja física por sucursal. Hasta ahora solo existían las cajas
 *     virtuales ("Tienda Web 001") que crea CajaSeeder a partir del
 *     timbrado. El mostrador necesita una caja con cajón de efectivo
 *     (caj_tipo = 1) para abrir, arquear y cerrar el turno.
 *
 *     Su punto de expedición es el siguiente libre de la sucursal. Las
 *     facturas del mostrador SIGUEN emitiéndose con el punto del timbrado
 *     vigente: la caja física controla el dinero, no la numeración. Si más
 *     adelante se habilita un timbrado para ese punto, la misma caja pasa
 *     a emitir sin cambios.
 *
 *  2. Un cajero no puede tener dos turnos abiertos a la vez: si los
 *     tuviera, el sistema no sabría a cuál asignar el cobro.
 *
 *  3. mpa_efectv: la migración 2026_11_29_000001 lo marcaba con un UPDATE
 *     que no alcanza a las bases donde los métodos se cargan después (el
 *     seeder). Se vuelve a marcar: el arqueo depende de este dato.
 *
 *  4. Permisos caja.ver / caja.operar para el Vendedor (el actor del
 *     RF-035) y el Administrador. El backend deja pasar al Administrador
 *     sin listarlos, pero el menú y las rutas del panel se arman con los
 *     permisos del rol: sin la fila, el Administrador no vería "Caja".
 *
 *  5. Billetes y monedas de guaraníes vigentes, para el arqueo por
 *     denominación (opcional: también se puede declarar solo el total).
 */
return new class extends Migration
{
    private const PERMISOS = ['caja.ver', 'caja.operar'];

    /** [valor, tipo] — 1 = billete, 2 = moneda. */
    private const DENOMINACIONES = [
        [100000, 1], [50000, 1], [20000, 1], [10000, 1], [5000, 1], [2000, 1],
        [1000, 2], [500, 2], [100, 2], [50, 2],
    ];

    public function up(): void
    {
        // ---- 1. Caja física por sucursal ----
        $sucursales = DB::table('sucursal')->where('suc_estado', 1)->pluck('suc_id');

        foreach ($sucursales as $sucId) {
            $tieneFisica = DB::table('caja')
                ->where('caj_sucid', $sucId)
                ->where('caj_tipo', 1)
                ->exists();

            if ($tieneFisica) {
                continue;
            }

            $usados = DB::table('caja')->where('caj_sucid', $sucId)->pluck('caj_puntexp')
                ->merge(DB::table('timbrado')->where('tim_sucid', $sucId)->pluck('tim_puntexp'))
                ->map(fn ($p) => (int) $p)
                ->all();

            $punto = 2;
            while (in_array($punto, $usados, true)) {
                $punto++;
            }

            DB::table('caja')->insert([
                'caj_sucid'   => $sucId,
                'caj_puntexp' => str_pad((string) $punto, 3, '0', STR_PAD_LEFT),
                'caj_descri'  => 'Caja mostrador',
                'caj_tipo'    => 1,
                'caj_estado'  => 1,
            ]);
        }

        // ---- 2. Un turno abierto por cajero ----
        DB::statement('CREATE UNIQUE INDEX IF NOT EXISTS uq_ape_usuario_abierta
            ON apertura_caja (ape_usuid) WHERE ape_estado = 1 AND NOT ape_auto');

        // ---- 3. Métodos que mueven billetes ----
        DB::statement("UPDATE metodo_pago SET mpa_efectv = true
                        WHERE mpa_codigo IN ('CONTRAENTREGA', 'EFECTIVO')");

        // ---- 4. Permisos ----
        $roles = DB::table('rol')->whereIn('rol_descri', ['Administrador', 'Vendedor'])->pluck('rol_id');

        foreach (self::PERMISOS as $codigo) {
            $prmId = DB::table('permiso')->where('prm_descri', $codigo)->value('prm_id')
                ?? DB::table('permiso')->insertGetId(['prm_descri' => $codigo, 'prm_estado' => 1], 'prm_id');

            foreach ($roles as $rolId) {
                if (!DB::table('det_rol_permiso')->where('drp_rolid', $rolId)->where('drp_prmid', $prmId)->exists()) {
                    DB::table('det_rol_permiso')->insert(['drp_rolid' => $rolId, 'drp_prmid' => $prmId]);
                }
            }
        }

        // ---- 5. Denominaciones ----
        foreach (self::DENOMINACIONES as [$valor, $tipo]) {
            DB::table('denominacion')->updateOrInsert(
                ['den_moneda' => 'PYG', 'den_valor' => $valor],
                ['den_tipo' => $tipo, 'den_estado' => 1],
            );
        }
    }

    public function down(): void
    {
        DB::statement('DROP INDEX IF EXISTS uq_ape_usuario_abierta');

        $prmIds = DB::table('permiso')->whereIn('prm_descri', self::PERMISOS)->pluck('prm_id');
        DB::table('det_rol_permiso')->whereIn('drp_prmid', $prmIds)->delete();
        DB::table('permiso')->whereIn('prm_id', $prmIds)->delete();

        // Solo se quitan las cajas físicas que nunca se usaron.
        DB::table('caja')
            ->where('caj_tipo', 1)
            ->where('caj_descri', 'Caja mostrador')
            ->whereNotExists(fn ($q) => $q->select(DB::raw(1))->from('apertura_caja')->whereColumn('ape_cajid', 'caj_id'))
            ->whereNotExists(fn ($q) => $q->select(DB::raw(1))->from('venta_cab')->whereColumn('ven_cajid', 'caj_id'))
            ->delete();
    }
};
