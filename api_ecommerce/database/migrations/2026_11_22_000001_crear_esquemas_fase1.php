<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * FASE 1: organiza en esquemas de PostgreSQL los 6 primeros módulos del sistema
 * (bounded contexts): autenticacion_perfil, compras, inventario, catalogo,
 * promociones y pedidos. Las tablas de los demás módulos (facturación, ventas,
 * crédito, servicio técnico, IA...) quedan en public hasta la fase 2.
 *
 * Es el primer paso hacia una arquitectura de microservicios a nivel de datos:
 * cada esquema agrupa las tablas de las que un módulo es dueño, y más adelante
 * cada esquema puede convertirse en la base de datos de un servicio propio.
 *
 * Qué hace:
 *  - Crea los esquemas y mueve cada tabla con ALTER TABLE ... SET SCHEMA.
 *    Es una operación de metadatos (no copia datos): las FK, los índices, los
 *    triggers y las secuencias de las columnas autoincrementales se mueven
 *    con la tabla y siguen funcionando.
 *  - Recrea la vista materializada busqueda_vocabulario, porque su consulta
 *    nombra public.indice_busqueda en texto y no se actualiza sola.
 *
 * Qué NO cambia:
 *  - Las FK entre esquemas se conservan; eliminarlas es un paso posterior.
 *  - Quedan en public: la tabla migrations, las colas (jobs, failed_jobs),
 *    las extensiones y las funciones compartidas (f_unaccent, normalizar_alias...).
 *
 * El código sigue funcionando sin cambios porque config/database.php incluye
 * todos los esquemas en el search_path (DB_SEARCH_PATH).
 *
 * IMPORTANTE para migraciones futuras: en Laravel 10, Schema::hasTable() y
 * Schema::hasColumn() solo miran el primer esquema del search_path (public).
 * Para una tabla movida hay que calificar el nombre: Schema::hasColumn('catalogo.producto', ...).
 */
return new class extends Migration
{
    /** Esquema => tablas de las que ese módulo es dueño. */
    public const ESQUEMAS = [
        // Módulo 1: Autenticación y Perfil (seguridad, personas y ubicaciones).
        'autenticacion_perfil' => [
            'usuario', 'rol', 'permiso', 'det_rol_permiso', 'usuario_sucursal',
            'sesion', 'intento_sesion', 'historial_password', 'token_verificacion',
            'vinculacion_cuenta', 'personal_access_tokens',
            'persona', 'tipo_documento', 'cliente', 'tipo_cliente', 'funcionario', 'cargo',
            'contacto', 'dato_fiscal', 'direccion', 'profesion', 'tipo_profesion',
            'departamento', 'ciudad', 'barrio', 'calle',
        ],
        // Módulo 2: Compras.
        'compras' => [
            'proveedor', 'tipo_proveedor', 'contacto_proveedor', 'timbrado_proveedor',
            'compra_cab', 'compra_detalle', 'cuota_compra', 'pago_compra',
            'libro_compra', 'nota_credito', 'det_nota_credito', 'garantia_proveedor',
            'tipo_comprobante',
        ],
        // Módulo 3: Inventario y Productos.
        'inventario' => [
            'producto', 'marca', 'unidad_medida', 'tipo_iva', 'producto_equivalencia',
            'configuracion_precio', 'stock', 'movimiento_stock', 'ajuste_inventario',
            'ajuste_inventario_detalle', 'tipo_ajuste', 'alerta_stock',
            'empresa', 'sucursal', 'deposito',
        ],
        // Módulo 4: Catálogo de Productos (publicación web y contenido de la tienda).
        'catalogo' => [
            'publicacion_web', 'categoria', 'atributo', 'propiedad', 'categoria_atributo',
            'especificacion_producto', 'imagen_producto', 'vitrina_producto',
            'favorito', 'indice_busqueda',
            'slider', 'faq_tienda', 'pagina_informativa', 'pagina_nosotros',
            'datos_contacto', 'configuracion_tienda',
        ],
        // Módulo 5: Promociones (cupones y campañas de descuento).
        'promociones' => [
            'cupones', 'cupone_brands', 'cupone_categories', 'cupone_products',
            'discounts', 'discount_brands', 'discount_categories', 'discount_products',
        ],
        // Módulo 6: Carrito y Pedidos.
        'pedidos' => [
            'carrito', 'pedido', 'detalle_pedido', 'estado_pedido',
            'pedido_entrega', 'pedido_historial_estado',
            'pedido_pago', 'pedido_temporal', 'pago_comprobante',
            'pago_cheque', 'pago_cheque_cambio', 'tarifa_envio', 'configuracion_envio',
            'tipo_entrega', 'resena',
        ],
    ];

    /**
     * Secuencias sin tabla dueña (las de columnas autoincrementales se mueven solas).
     * Fase 1 no mueve ninguna: recibo_numero_seq queda en public hasta la fase 2.
     */
    private const SECUENCIAS = [];

    public function up(): void
    {
        foreach (self::ESQUEMAS as $esquema => $tablas) {
            DB::statement("CREATE SCHEMA IF NOT EXISTS {$esquema}");

            foreach ($tablas as $tabla) {
                if ($this->existe('r', 'public', $tabla)) {
                    DB::statement("ALTER TABLE public.{$tabla} SET SCHEMA {$esquema}");
                }
            }
        }

        foreach (self::SECUENCIAS as $secuencia => $esquema) {
            $this->moverSecuencia($secuencia, 'public', $esquema);
        }

        $this->recrearVocabulario('catalogo');
        $this->usarSearchPath();
    }

    public function down(): void
    {
        foreach (self::ESQUEMAS as $esquema => $tablas) {
            foreach ($tablas as $tabla) {
                if ($this->existe('r', $esquema, $tabla)) {
                    DB::statement("ALTER TABLE {$esquema}.{$tabla} SET SCHEMA public");
                }
            }
        }

        foreach (self::SECUENCIAS as $secuencia => $esquema) {
            $this->moverSecuencia($secuencia, $esquema, 'public');
        }

        // Con las tablas ya en public; también elimina la copia de catalogo.
        $this->recrearVocabulario('public');

        foreach (array_keys(self::ESQUEMAS) as $esquema) {
            // RESTRICT (por defecto): falla si quedó algo que esta migración no conoce.
            DB::statement("DROP SCHEMA IF EXISTS {$esquema}");
        }
    }

    /**
     * Mueve una secuencia independiente. Si en el destino ya hay una con el mismo
     * nombre (sobrante de un `migrate:fresh`, que borra tablas pero no secuencias
     * sueltas), se conserva el valor más alto de ambas y se descarta la sobrante.
     */
    private function moverSecuencia(string $secuencia, string $origen, string $destino): void
    {
        if (! $this->existe('S', $origen, $secuencia)) {
            return;
        }

        if ($this->existe('S', $destino, $secuencia)) {
            DB::statement(
                "SELECT setval('{$origen}.{$secuencia}', GREATEST(
                    (SELECT last_value FROM {$origen}.{$secuencia}),
                    (SELECT last_value FROM {$destino}.{$secuencia})))"
            );
            DB::statement("DROP SEQUENCE {$destino}.{$secuencia}");
        }

        DB::statement("ALTER SEQUENCE {$origen}.{$secuencia} SET SCHEMA {$destino}");
    }

    /** ¿Existe el objeto (r = tabla, S = secuencia) en el esquema dado? */
    private function existe(string $tipo, string $esquema, string $nombre): bool
    {
        return DB::selectOne(
            'SELECT 1 AS ok FROM pg_class c JOIN pg_namespace n ON n.oid = c.relnamespace
              WHERE c.relkind = ? AND n.nspname = ? AND c.relname = ?',
            [$tipo, $esquema, $nombre]
        ) !== null;
    }

    /**
     * Recrea busqueda_vocabulario en el esquema donde está indice_busqueda.
     * Misma definición que 2026_10_05_000002, con el esquema actualizado.
     */
    private function recrearVocabulario(string $esquema): void
    {
        if (! $this->existe('r', $esquema, 'indice_busqueda')) {
            return;
        }

        DB::statement('DROP MATERIALIZED VIEW IF EXISTS public.busqueda_vocabulario');
        DB::statement('DROP MATERIALIZED VIEW IF EXISTS catalogo.busqueda_vocabulario');

        DB::unprepared(<<<SQL
            CREATE MATERIALIZED VIEW {$esquema}.busqueda_vocabulario AS
            SELECT word AS bvo_palabra,
                   ndoc AS bvo_docs
            FROM ts_stat(\$q\$
                SELECT to_tsvector('simple',
                    ibu_texto_corto || ' ' ||
                    lower(public.f_unaccent(coalesce(ibu_ficha_texto, '') || ' ' || coalesce(ibu_descripcion, '')))
                )
                FROM {$esquema}.indice_busqueda
            \$q\$)
            WHERE length(word) >= 3
        SQL);

        DB::statement("CREATE UNIQUE INDEX uq_busqueda_vocabulario ON {$esquema}.busqueda_vocabulario (bvo_palabra)");
        DB::statement("CREATE INDEX idx_busqueda_vocabulario_trgm ON {$esquema}.busqueda_vocabulario USING GIN (bvo_palabra gin_trgm_ops)");
    }

    /**
     * Aplica a la sesión actual el search_path con todos los esquemas, para que
     * las migraciones que corran después en el mismo `migrate` encuentren las
     * tablas aunque config/database.php todavía no se haya recargado.
     */
    private function usarSearchPath(): void
    {
        $esquemas = array_merge(['public'], array_keys(self::ESQUEMAS));

        DB::statement('SET search_path TO ' . implode(', ', $esquemas));
    }
};
