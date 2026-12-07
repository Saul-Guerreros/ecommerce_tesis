<?php

namespace App\Services\Catalogo;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Orquestador del buscador de la tienda: BM25 + trigramas y, solo cuando
 * hace falta, la capa LLM de rescate.
 *
 *   consulta ──► BM25 + trigramas ──► ¿alcanza? ── sí ──► resultados
 *                                        │
 *                                        no (sin resultados, coincidencia
 *                                        parcial o pide precio/comparación)
 *                                        ▼
 *                       LLM: consulta -> filtros JSON (validados)
 *                                        ▼
 *            BM25 sobre la consulta reescrita ∩ filtros del índice
 *                                        ▼
 *        ¿hay resultados? ── no ──► sin filtros técnicos ── no ──► BM25 original
 *
 * Resultado: las búsquedas simples son instantáneas y gratuitas; el LLM
 * solo interviene en sinónimos, intenciones y filtros en lenguaje natural.
 */
class BuscadorTiendaService
{
    /**
     * Palabras que indican algo que BM25 no puede evaluar: precios y
     * comparaciones ("menos de 4 millones", "más de 24 pulgadas") y
     * exclusiones ("que no sea Lenovo", "excepto HP"). Sin tildes.
     */
    private const PATRON_FILTROS = '/\b(menos|mas|hasta|entre|mayor|menor|minimo|maximo|desde|barat\w*|econom\w*|millon\w*|mil|gs|guaranies|no|excepto|salvo|ni)\b/';

    public function __construct(
        private BusquedaService $motor,
        private InterpreteConsultaService $interprete,
    ) {
    }

    public function buscar(string $consulta, ?string $ip = null): ResultadoBusqueda
    {
        if ($porCategoria = $this->buscarPorCategoria($consulta)) {
            return $porCategoria;
        }

        $lexico = $this->motor->buscar($consulta);

        if (! $this->necesitaIA($consulta, $lexico)) {
            return $lexico;
        }

        $interpretacion = $this->interprete->interpretar($consulta, $ip);

        if (! $interpretacion) {
            return $lexico; // IA no disponible: queda BM25
        }

        $resultado = $this->aplicar($interpretacion);

        // Si con los filtros técnicos no hay nada, se prueba sin ellos.
        if ($resultado->total() === 0 && $interpretacion->especificaciones) {
            $resultado = $this->aplicar($interpretacion->sinEspecificaciones(), relajado: true);
        }

        return $resultado->total() > 0 ? $resultado : $lexico;
    }

    /**
     * Anticipa si buscar($consulta) va a esperar al LLM, SIN llamarlo.
     * Lo usa la tienda para mostrar el aviso "Procesando búsqueda con IA"
     * mientras corre la búsqueda real. Devuelve false si no hay LLM
     * configurado o si la interpretación ya está en caché (será instantánea).
     */
    public function usaraIA(string $consulta): bool
    {
        if ($this->subcategoriaNombrada($consulta)) {
            return false;
        }

        if (! $this->interprete->disponible() || $this->interprete->estaEnCache($consulta)) {
            return false;
        }

        return $this->necesitaIA($consulta, $this->motor->buscar($consulta));
    }

    /** Regla de rescate: ¿la consulta necesita interpretación del LLM? */
    public function necesitaIA(string $consulta, ResultadoBusqueda $lexico): bool
    {
        if ($lexico->modo !== ResultadoBusqueda::TODOS) {
            return true; // sin resultados, coincidencia parcial o aproximada
        }

        $normal = Str::of($consulta)->ascii()->lower()->value();

        return (bool) preg_match(self::PATRON_FILTROS, $normal);
    }

    /**
     * Combina texto y filtros:
     *  - orden: primero los que cumplen los filtros Y coinciden por texto
     *    (en el orden de BM25), después los que solo cumplen los filtros;
     *  - sin filtros de índice: solo el texto reescrito.
     */
    private function aplicar(
        InterpretacionConsulta $interpretacion,
        bool $relajado = false,
        string $modo = ResultadoBusqueda::IA,
    ): ResultadoBusqueda {
        $porTexto = $interpretacion->consultaReescrita !== ''
            ? $this->motor->buscar($interpretacion->consultaReescrita)
            : ResultadoBusqueda::vacio();

        $permitidos = $this->motor->filtrarIndice($interpretacion);

        if ($permitidos === null) {
            $ids = $porTexto->ids;
        } else {
            $cumplen = array_flip($permitidos);
            $coinciden = array_values(array_filter($porTexto->ids, fn ($id) => isset($cumplen[$id])));
            $ids = array_values(array_merge($coinciden, array_diff($permitidos, $coinciden)));
        }

        $puntajes = array_intersect_key($porTexto->puntajes, array_flip($ids));

        return new ResultadoBusqueda(
            ids: $ids,
            puntajes: $puntajes,
            modo: $modo,
            consultaCorregida: null,
            interpretacion: $interpretacion,
            filtrosRelajados: $relajado,
        );
    }

    // =====================================================================
    // Intención de categoría (CP-009b)
    // =====================================================================

    /**
     * Si la consulta es el nombre de una subcategoría ("notebook",
     * "laptop" -> notebook, "monitores"), el cliente quiere ESE tipo de
     * producto: se devuelven los productos de la subcategoría, ordenados
     * por BM25. Sin esto "notebook" traía además los accesorios que solo
     * mencionan la palabra ("Base refrigerante para notebook") y "laptop"
     * (que pasaba por el LLM) no, así que dos sinónimos daban conjuntos
     * distintos. Es determinista y no consume la API.
     */
    private function buscarPorCategoria(string $consulta): ?ResultadoBusqueda
    {
        $subcategoria = $this->subcategoriaNombrada($consulta);

        if (! $subcategoria) {
            return null;
        }

        $resultado = $this->aplicar(
            new InterpretacionConsulta(
                consultaReescrita: $this->motor->terminos($consulta)[0],
                categorias: [$subcategoria['id']],
                marcas: [],
                precioMin: null,
                precioMax: null,
                especificaciones: [],
                explicacion: "Productos de la categoría {$subcategoria['nombre']}",
            ),
            modo: ResultadoBusqueda::CATEGORIA,
        );

        return $resultado->total() > 0 ? $resultado : null;
    }

    /** @return array{id:int, nombre:string}|null */
    private function subcategoriaNombrada(string $consulta): ?array
    {
        $terminos = $this->motor->terminos($consulta);

        if (count($terminos) !== 1) {
            return null;
        }

        $buscadas = $this->formasSingularPlural($terminos[0]);

        foreach ($this->subcategoriasPublicadas() as $subcategoria) {
            $nombre = Str::of($subcategoria['nombre'])->ascii()->lower()->value();

            if (! preg_match('/^[a-z0-9]+$/', $nombre)) {
                continue; // solo nombres de una palabra: "Notebooks", "Monitores"
            }

            if (array_intersect($buscadas, $this->formasSingularPlural($nombre))) {
                return $subcategoria;
            }
        }

        return null;
    }

    /** "monitores" -> [monitores, monitore, monitor]; "mouse" -> [mouse, mous]. */
    private function formasSingularPlural(string $palabra): array
    {
        return array_values(array_unique(array_filter([
            $palabra,
            preg_replace('/s$/', '', $palabra),
            preg_replace('/es$/', '', $palabra),
        ], fn ($p) => strlen($p) >= 3)));
    }

    /** Subcategorías con productos publicados (mismo criterio que el vocabulario del LLM). */
    private function subcategoriasPublicadas(): array
    {
        return Cache::remember('busqueda:subcategorias', now()->addMinutes(10), fn () => DB::table('indice_busqueda as i')
            ->join('categoria as c', 'c.cat_id', '=', 'i.ibu_catid')
            ->select('c.cat_id as id', 'c.cat_nombre as nombre')
            ->distinct()
            ->get()
            ->map(fn ($c) => ['id' => (int) $c->id, 'nombre' => $c->nombre])
            ->all());
    }
}
