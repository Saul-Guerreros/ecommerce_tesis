<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Refacturar un servicio tras una NC por el TOTAL de su factura final.
 *
 * Una factura aprobada por la DNIT no se anula: se acredita con NC. Si la NC
 * cubre el total y no hay cobros, la factura queda "sin efecto" y el servicio
 * necesita una factura nueva (con los datos corregidos).
 *
 *   venta_cab.ven_fecree  fecha en que la factura fue reemplazada.
 *   venta_cab.ven_reepor  ven_id de la factura que la reemplazó.
 *
 * Los índices únicos de "una final vigente por servicio" y "un anticipo
 * aplicado por una sola final" pasan a ignorar las facturas reemplazadas.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::statement('ALTER TABLE venta_cab ADD COLUMN IF NOT EXISTS ven_fecree TIMESTAMP NULL');
        DB::statement('ALTER TABLE venta_cab ADD COLUMN IF NOT EXISTS ven_reepor BIGINT NULL');

        DB::statement('ALTER TABLE venta_cab DROP CONSTRAINT IF EXISTS fk_ven_reepor');
        DB::statement('ALTER TABLE venta_cab ADD CONSTRAINT fk_ven_reepor
            FOREIGN KEY (ven_reepor) REFERENCES venta_cab (ven_id) ON UPDATE CASCADE ON DELETE RESTRICT');

        DB::statement('DROP INDEX IF EXISTS uq_venta_servicio');
        DB::statement("CREATE UNIQUE INDEX uq_venta_servicio
            ON venta_cab (ven_sseid)
            WHERE ven_sseid IS NOT NULL AND ven_estado <> 9 AND ven_tipo = 'VENTA' AND ven_fecree IS NULL");

        DB::statement('DROP INDEX IF EXISTS uq_venta_anticipo_aplicado');
        DB::statement('CREATE UNIQUE INDEX uq_venta_anticipo_aplicado
            ON venta_cab (ven_antvenid)
            WHERE ven_antvenid IS NOT NULL AND ven_estado <> 9 AND ven_fecree IS NULL');
    }

    public function down(): void
    {
        DB::statement('DROP INDEX IF EXISTS uq_venta_anticipo_aplicado');
        DB::statement('CREATE UNIQUE INDEX uq_venta_anticipo_aplicado
            ON venta_cab (ven_antvenid)
            WHERE ven_antvenid IS NOT NULL AND ven_estado <> 9');

        DB::statement('DROP INDEX IF EXISTS uq_venta_servicio');
        DB::statement("CREATE UNIQUE INDEX uq_venta_servicio
            ON venta_cab (ven_sseid)
            WHERE ven_sseid IS NOT NULL AND ven_estado <> 9 AND ven_tipo = 'VENTA'");

        DB::statement('ALTER TABLE venta_cab DROP CONSTRAINT IF EXISTS fk_ven_reepor');
        DB::statement('ALTER TABLE venta_cab DROP COLUMN IF EXISTS ven_reepor');
        DB::statement('ALTER TABLE venta_cab DROP COLUMN IF EXISTS ven_fecree');
    }
};
