<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * CP-015a/b/c/d y CP-031a: el Vendedor recibia 403 al validar o rechazar
 * comprobantes, gestionar cheques y generar la factura del pedido.
 *
 * Esas rutas exigen "pedidos.pago.verificar", que RolPermisoSeeder vetaba
 * al Vendedor y que ademas no figuraba en OpcionesAdmin, asi que no habia
 * forma de asignarlo desde la pantalla Permisos. Ahora el permiso esta en
 * el catalogo (se puede quitar desde esa pantalla) y esta migracion se lo
 * otorga al Vendedor en las bases ya cargadas.
 */
return new class extends Migration
{
    private const PERMISOS = ['pedidos.pago.verificar', 'pedidos.gestionar'];

    public function up(): void
    {
        $rolId = DB::table('rol')->where('rol_descri', 'Vendedor')->value('rol_id');

        foreach (self::PERMISOS as $codigo) {
            $prmId = DB::table('permiso')->where('prm_descri', $codigo)->value('prm_id')
                ?? DB::table('permiso')->insertGetId(
                    ['prm_descri' => $codigo, 'prm_estado' => 1],
                    'prm_id'
                );

            if (!$rolId) {
                continue;
            }

            $existe = DB::table('det_rol_permiso')
                ->where('drp_rolid', $rolId)
                ->where('drp_prmid', $prmId)
                ->exists();

            if (!$existe) {
                DB::table('det_rol_permiso')->insert(['drp_rolid' => $rolId, 'drp_prmid' => $prmId]);
            }
        }
    }

    public function down(): void
    {
        // Sin reversion: quitar el permiso se hace desde la pantalla Permisos.
    }
};
