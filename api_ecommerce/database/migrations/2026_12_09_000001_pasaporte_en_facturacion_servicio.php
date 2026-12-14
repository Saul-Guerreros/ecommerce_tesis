<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Pasaporte como documento del adquirente (clientes de mostrador sin C.I.).
 *
 * Hasta ahora la factura sólo conocía CI y RUC: a un cliente registrado con
 * pasaporte se le quitaban las letras y se lo declaraba como C.I. con otro
 * número (o no se podía facturar si el pasaporte no tenía dígitos).
 *
 *   servicio_facturacion.sfa_tipdoc  admite 'PAS' (alfanumérico, 4 a 15).
 *   venta_cab.ven_tipdoc             tipo del documento guardado en ven_ci:
 *                                    NULL o 'CI' = cédula, 'PAS' = pasaporte.
 *                                    El RUC sigue en ven_ruc.
 *
 * ven_ci es varchar(15): un pasaporte más largo se rechaza al cargar los
 * datos de facturación, antes de emitir.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::statement('ALTER TABLE servicio_facturacion DROP CONSTRAINT IF EXISTS ck_sfa_tipdoc');
        DB::statement("ALTER TABLE servicio_facturacion ADD CONSTRAINT ck_sfa_tipdoc
            CHECK (sfa_tipdoc IN ('CI', 'RUC', 'PAS'))");

        DB::statement('ALTER TABLE servicio_facturacion DROP CONSTRAINT IF EXISTS ck_sfa_nrodoc');
        DB::statement("ALTER TABLE servicio_facturacion ADD CONSTRAINT ck_sfa_nrodoc CHECK (
            (sfa_tipdoc = 'CI'  AND sfa_nrodoc ~ '^[0-9]{1,15}$') OR
            (sfa_tipdoc = 'RUC' AND sfa_nrodoc ~ '^[0-9]{1,15}-[0-9]$') OR
            (sfa_tipdoc = 'PAS' AND sfa_nrodoc ~ '^[A-Z0-9]{4,15}$'))");

        if (!$this->existeColumna('venta_cab', 'ven_tipdoc')) {
            DB::statement('ALTER TABLE venta_cab ADD COLUMN ven_tipdoc varchar(3) NULL');
        }

        DB::statement('ALTER TABLE venta_cab DROP CONSTRAINT IF EXISTS ck_ven_tipdoc');
        DB::statement("ALTER TABLE venta_cab ADD CONSTRAINT ck_ven_tipdoc
            CHECK (ven_tipdoc IS NULL OR (ven_tipdoc IN ('CI', 'PAS') AND ven_ci IS NOT NULL))");
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE venta_cab DROP CONSTRAINT IF EXISTS ck_ven_tipdoc');

        if ($this->existeColumna('venta_cab', 'ven_tipdoc')) {
            DB::statement('ALTER TABLE venta_cab DROP COLUMN ven_tipdoc');
        }

        DB::statement('ALTER TABLE servicio_facturacion DROP CONSTRAINT IF EXISTS ck_sfa_nrodoc');
        DB::statement("ALTER TABLE servicio_facturacion ADD CONSTRAINT ck_sfa_nrodoc CHECK (
            (sfa_tipdoc = 'CI'  AND sfa_nrodoc ~ '^[0-9]{1,15}$') OR
            (sfa_tipdoc = 'RUC' AND sfa_nrodoc ~ '^[0-9]{1,15}-[0-9]$'))");

        DB::statement('ALTER TABLE servicio_facturacion DROP CONSTRAINT IF EXISTS ck_sfa_tipdoc');
        DB::statement("ALTER TABLE servicio_facturacion ADD CONSTRAINT ck_sfa_tipdoc
            CHECK (sfa_tipdoc IN ('CI', 'RUC'))");
    }

    /** Con esquemas separados, Schema::hasColumn sólo mira el primero del search_path. */
    private function existeColumna(string $tabla, string $columna): bool
    {
        return DB::table('information_schema.columns')
            ->where('table_name', $tabla)
            ->where('column_name', $columna)
            ->whereRaw('table_schema = ANY (current_schemas(false))')
            ->exists();
    }
};
