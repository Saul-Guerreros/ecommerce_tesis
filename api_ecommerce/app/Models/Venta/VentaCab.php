<?php

namespace App\Models\Venta;

use Illuminate\Database\Eloquent\Builder;
use App\Models\Cliente;
use App\Models\Credito\EstadoSolicitud;
use App\Models\Credito\SolicitudCredito;
use App\Models\Configuracion\Sucursal;
use App\Models\Configuracion\Timbrado;
use App\Models\Pedido\Pedido;
use App\Models\Usuario;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\Relations\HasManyThrough;


class VentaCab extends Model
{
    public const ESTADO_EMITIDA = 1;
    public const ESTADO_COBRADA = 2;
    public const ESTADO_ANULADA = 9;

    public const CONDICION_CONTADO = 1;
    public const CONDICION_CREDITO = 2;    
    public const TIPO_VENTA    = 'VENTA';
    public const TIPO_ANTICIPO = 'ANTICIPO';

    protected $table      = 'venta_cab';
    protected $primaryKey = 'ven_id';
    public    $timestamps = false;

    protected $fillable = [
        'ven_timid', 'ven_cajid', 'ven_cliid', 'ven_usuid', 'ven_sucid', 'ven_pedid',
        'ven_timbrado', 'ven_timb_inicio', 'ven_timb_venc', 'ven_emp_ruc', 'ven_emp_razon', 'ven_establec', 'ven_puntoexp', 'ven_numero', 'ven_fchaem',
        'ven_razonsocial', 'ven_ruc', 'ven_ci', 'ven_tipdoc', 'ven_direccion', 'ven_telefono', 'ven_email',
        'ven_condicion', 'ven_cant_cuotas', 'ven_nrorem',
        'ven_exenta', 'ven_grav5', 'ven_grav10', 'ven_subtotal', 'ven_total',
        'ven_iva5', 'ven_iva10', 'ven_totiva',
        'ven_estado', 'ven_obs', 'ven_anulado', 'ven_anusid', 'ven_motanu',
        'ven_tipo', 'ven_antvenid', 'ven_antapl', 'ven_antlib', 'ven_fechlib', 'ven_usulib', 'ven_ncvlib',
        'ven_fecree', 'ven_reepor',
    ];

    protected $casts = [
        'ven_id'          => 'integer',
        'ven_timid'       => 'integer',
        'ven_cajid'       => 'integer',
        'ven_cliid'       => 'integer',
        'ven_usuid'       => 'integer',
        'ven_sucid'       => 'integer',
        'ven_pedid'       => 'integer',
        'ven_numero'      => 'integer',
        'ven_condicion'   => 'integer',
        'ven_estado'      => 'integer',
        'ven_timb_inicio' => 'date',
        'ven_timb_venc'   => 'date',
        'ven_fchaem'      => 'date',
        'ven_exenta'      => 'decimal:2',
        'ven_grav5'       => 'decimal:2',
        'ven_grav10'      => 'decimal:2',
        'ven_subtotal'    => 'decimal:2',
        'ven_total'       => 'decimal:2',
        'ven_iva5'        => 'decimal:2',
        'ven_iva10'       => 'decimal:2',
        'ven_totiva'      => 'decimal:2',
        'ven_creado'      => 'datetime',
        'ven_anulado'     => 'datetime',
        'ven_antvenid'    => 'integer',
        'ven_antapl'      => 'decimal:2',
        'ven_antlib'      => 'decimal:2',
        'ven_fechlib'     => 'datetime',
        'ven_usulib'      => 'integer',
        'ven_ncvlib'      => 'integer',
        'ven_fecree'      => 'datetime',
        'ven_reepor'      => 'integer',
    ];

    /**
     * Numero completo en formato paraguayo 3-3-7: 001-001-0000123.
     * Se arma, no se guarda: sus tres partes ya estan en columnas propias
     * y duplicarlas abriria la puerta a que queden desincronizadas.
     */
    public function getVenNrodocAttribute(): ?string
    {
        // Un borrador todavía no tiene número fiscal.
        if ($this->ven_numero === null) {
            return null;
        }

        return sprintf(
            '%s-%s-%s',
            $this->ven_establec,
            $this->ven_puntoexp,
            str_pad((string) $this->ven_numero, 7, '0', STR_PAD_LEFT)
        );
    }

    public function anulada(): bool
    {
        return $this->ven_estado === self::ESTADO_ANULADA;
    }

    /**
     * Una factura vigente es la que NO esta anulada (Emitida o Cobrada).
     * Es la condicion del indice uq_venta_pedido: un pedido puede tener
     * como maximo una factura vigente.
     */
    public function scopeVigente(Builder $query): Builder
    {
        return $query->where('ven_estado', '<>', self::ESTADO_ANULADA);
    }

    public function esVigente(): bool
    {
        return $this->ven_estado !== self::ESTADO_ANULADA;
    }

    // ---------- Factura final sin efecto (NC por el total) ----------

    /**
     * Condición SQL de una factura final AL CONTADO que quedó sin efecto:
     * tiene NC vigentes que cubren su total y ningún cobro registrado. Se
     * usa en SolicitudServicio::factura() para que el servicio la trate como
     * si no existiera y se pueda refacturar.
     */
    public static function sqlSinEfecto(): string
    {
        $anulada = NotaCreditoVenta::ESTADO_ANULADA;
        $reciboAnulado = Recibo::ESTADO_ANULADO;

        return "(venta_cab.ven_tipo = 'VENTA'
            AND venta_cab.ven_condicion = " . self::CONDICION_CONTADO . "
            AND EXISTS (SELECT 1 FROM nota_credito_venta n
                        WHERE n.ncv_venid = venta_cab.ven_id AND n.ncv_estado <> {$anulada})
            AND venta_cab.ven_total <= 0.01 + (SELECT COALESCE(SUM(n.ncv_total), 0) FROM nota_credito_venta n
                        WHERE n.ncv_venid = venta_cab.ven_id AND n.ncv_estado <> {$anulada})
            AND NOT EXISTS (SELECT 1 FROM recibo r
                        WHERE r.rec_venid = venta_cab.ven_id AND r.rec_estado <> {$reciboAnulado}))";
    }

    /** Facturas que siguen produciendo efecto: ni reemplazadas ni acreditadas por completo sin cobro. */
    public function scopeConEfecto(Builder $query): Builder
    {
        return $query->whereNull('venta_cab.ven_fecree')
            ->whereRaw('NOT ' . self::sqlSinEfecto());
    }

    /** Misma regla que sqlSinEfecto(), sobre el modelo cargado. */
    public function sinEfectoPorNotaCredito(): bool
    {
        return $this->esVigente()
            && !$this->esAnticipo()
            && !$this->esACredito()
            && $this->notasCreditoVigentes()->exists()
            && $this->totalAcreditado() + 0.01 >= (float) $this->ven_total
            && !$this->cobros()->where('rec_estado', '<>', Recibo::ESTADO_ANULADO)->exists();
    }

    public function fueReemplazada(): bool
    {
        return $this->ven_fecree !== null;
    }

    /** En una final reemplazada: la factura que la sustituye. */
    public function reemplazadaPor(): BelongsTo
    {
        return $this->belongsTo(self::class, 'ven_reepor', 'ven_id');
    }

    // ---------- Relaciones ----------

    public function detalle(): HasMany
    {
        return $this->hasMany(VentaDetalle::class, 'vnd_venid', 'ven_id')->orderBy('vnd_nroitem');
    }

    public function cliente(): BelongsTo
    {
        return $this->belongsTo(Cliente::class, 'ven_cliid', 'cli_id');
    }

    public function pedido(): BelongsTo
    {
        return $this->belongsTo(Pedido::class, 'ven_pedid', 'ped_id');
    }

    public function timbrado(): BelongsTo
    {
        return $this->belongsTo(Timbrado::class, 'ven_timid', 'tim_id');
    }

    public function caja(): BelongsTo
    {
        return $this->belongsTo(Caja::class, 'ven_cajid', 'caj_id');
    }

    public function sucursal(): BelongsTo
    {
        return $this->belongsTo(Sucursal::class, 'ven_sucid', 'suc_id');
    }

    public function usuario(): BelongsTo
    {
        return $this->belongsTo(Usuario::class, 'ven_usuid', 'usu_id');
    }

    public function fe(): HasOne
    {
        return $this->hasOne(VentaFe::class, 'vfe_venid', 'ven_id');
    }

        public function cobros(): HasMany
    {
    
            return $this->hasMany(Recibo::class, 'rec_venid', 'ven_id')->orderBy('rec_id');
    }

        /** Cuotas a cobrar de la factura. Vacio en una factura al contado. */
    /**
     * Solicitud de crédito que originó esta factura a crédito: la del pedido
     * o, si es de servicio técnico, la solicitud CONVERTIDA del servicio.
     */
    public function solicitudCreditoOrigen(): ?SolicitudCredito
    {
        if ($this->ven_pedid) {
            return $this->pedido?->solicitudCredito;
        }

        if (!$this->ven_sseid || !$this->esACredito()) {
            return null;
        }

        return SolicitudCredito::where('scr_sseid', $this->ven_sseid)
            ->whereHas('estado', fn ($q) => $q->where('esc_codigo', EstadoSolicitud::CONVERTIDA))
            ->orderByDesc('scr_id')
            ->first();
    }

    /** Servicio técnico facturado (NULL en facturas de pedidos). */
    public function servicio(): BelongsTo
    {
        return $this->belongsTo(\App\Models\Servicio\SolicitudServicio::class, 'ven_sseid', 'sse_id');
    }

    public function cuotas(): HasMany
    {
        return $this->hasMany(CtaCobrar::class, 'cco_venid', 'ven_id')
                    ->orderBy('cco_nrocuo');
    }

    public function esACredito(): bool
    {
        return (int) $this->ven_condicion === self::CONDICION_CREDITO;
    }

    /** Suma de los cobros activos. Cuando alcanza ven_total la factura pasa a Cobrada. */
    public function totalCobrado(): float{
        return (float) $this->cobros()->activo()->sum('rec_monto');
    }

    public function notasCredito(): HasMany{
        return $this->hasMany(NotaCreditoVenta::class, 'ncv_venid', 'ven_id')->orderByDesc('ncv_id');
    }

    /**
     * Solo las NC no anuladas. Relación aparte y SIN orderBy a propósito: así
     * sirve para withCount() en el listado (un ORDER BY dentro de un COUNT
     * rompe en PostgreSQL) y para el chequeo de anulación.
     */
    public function notasCreditoVigentes(): HasMany{
        return $this->hasMany(NotaCreditoVenta::class, 'ncv_venid', 'ven_id')
            ->where('ncv_estado', '<>', NotaCreditoVenta::ESTADO_ANULADA);
    }

    /**
     * Total acreditado por notas de crédito VIGENTES. Se calcula, no se
     * acumula en una columna: mismo criterio que totalCobrado(), porque un
     * saldo guardado se desincroniza en cuanto se anula una NC.
     */
    public function totalAcreditado(): float
    {
        return (float) $this->notasCredito()->vigente()->sum('ncv_total');
    }

    /** Lo que la factura todavía representa como deuda del cliente. */
    public function saldo(): float
    {
        return round((float) $this->ven_total - $this->totalAcreditado() - $this->totalCobrado(), 2);
    }

    // ---------- Anticipo ----------

    public function esAnticipo(): bool
    {
        return $this->ven_tipo === self::TIPO_ANTICIPO;
    }

    /** En una final: la factura de anticipo que aplica. */
    public function anticipoAplicado(): BelongsTo
    {
        return $this->belongsTo(self::class, 'ven_antvenid', 'ven_id');
    }

    /** En un anticipo: las finales que lo aplican (vigente, como máximo una). */
    public function aplicaciones(): HasMany
    {
        return $this->hasMany(self::class, 'ven_antvenid', 'ven_id');
    }

      /** En un anticipo: importe consumido por finales vigentes, menos lo liberado. */
    public function totalAplicado(): float
    {
        return (float) $this->aplicaciones()->vigente()
            ->selectRaw('COALESCE(SUM(ven_antapl - ven_antlib), 0) AS aplicado')
            ->value('aplicado');
    }

     /** En una final: ¿el anticipo que aplicó sigue consumido? */
    public function anticipoLiberado(): bool
    {
        return (float) $this->ven_antlib > 0;
    }

    /**
     * En un anticipo: lo que todavía se puede aplicar o devolver.
     * La API no lleva este saldo (guía 0.54.1, cap. 29): es de este sistema.
     */
    public function disponibleAnticipo(): float
    {
        if (!$this->esAnticipo() || !$this->esVigente()) {
            return 0.0;
        }

        return max(0.0, round(
            (float) $this->ven_total - $this->totalAcreditado() - $this->totalAplicado(), 2
        ));
    }

    /** En una final: total antes de aplicar el anticipo (neto + aplicado). */
    public function totalBruto(): float
    {
        return round((float) $this->ven_total + (float) $this->ven_antapl, 2);
    }

        /** Devoluciones de dinero respaldadas por las NC de esta factura. */
    public function devoluciones(): HasManyThrough
    {
        return $this->hasManyThrough(
            DevolucionVenta::class, NotaCreditoVenta::class,
            'ncv_venid', 'dev_ncvid', 'ven_id', 'ncv_id'
        );
    }

    public function totalDevuelto(): float
    {
        return (float) $this->devoluciones()
            ->where('devolucion_venta.dev_estado', DevolucionVenta::ESTADO_ACTIVA)
            ->sum('dev_monto');
    }

    /**
     * En un anticipo: dinero RECIBIDO que no se aplicó en la final ni se
     * devolvió todavía. Distinto de disponibleAnticipo(), que es el saldo
     * FISCAL (lo que falta acreditar con NC).
     */
    public function dineroAnticipoPorDevolver(): float
    {
        if (!$this->esAnticipo()) {
            return 0.0;
        }

        return max(0.0, round($this->totalCobrado() - $this->totalAplicado() - $this->totalDevuelto(), 2));
    }

    /**
     * Dinero cobrado de más que hay que devolver al cliente.
     *   Anticipo: recibido − aplicado − devuelto.
     *   Otra factura: cobrado − lo que sigue debiendo (total − NC) − devuelto.
     */
    public function dineroPorDevolver(): float
    {
        if ($this->esAnticipo()) {
            return $this->dineroAnticipoPorDevolver();
        }

        $deuda = max(0.0, (float) $this->ven_total - $this->totalAcreditado());

        return max(0.0, round($this->totalCobrado() - $deuda - $this->totalDevuelto(), 2));
    }
	
	    /**
     * Dinero del anticipo que de verdad hay que DEVOLVER al cliente: solo lo
     * acreditado con nota de crédito y todavía no devuelto. Mientras el
     * servicio sigue en curso el anticipo está "a cuenta", no por devolver.
     * (dineroAnticipoPorDevolver() se mantiene: es el bloqueo de entrega.)
     */
    public function dineroAnticipoADevolver(): float
    {
        if (!$this->esAnticipo()) {
            return 0.0;
        }

        $acreditadoSinDevolver = $this->totalAcreditado() - $this->totalDevuelto();

        return max(0.0, round(min($this->dineroAnticipoPorDevolver(), $acreditadoSinDevolver), 2));
    }

    /** Lo que el panel muestra como "Por devolver". */
    public function dineroADevolverAlCliente(): float
    {
        return $this->esAnticipo() ? $this->dineroAnticipoADevolver() : $this->dineroPorDevolver();
    }

        // ---------- Estado detallado (calculado) ----------

    public function anuladaPor(): BelongsTo
    {
        return $this->belongsTo(\App\Models\Usuario::class, 'ven_anusid', 'usu_id');
    }

    /**
     * Estado de negocio calculado a partir de datos existentes: no se
     * guarda ni amplía ck_ven_estado (ven_estado sigue siendo 1, 2 o 9).
     *
     * Final:    ANULADA · ACREDITADA_TOTAL · ACREDITADA_PARCIAL · COBRADA · PARCIAL · EMITIDA
     * Anticipo: ANULADO · APLICADO · DEVUELTO · ACREDITADO · APLICADO_PARCIAL ·
     *           ACREDITADO_PARCIAL · COBRADO · PARCIAL · EMITIDO
     *
     * @return array{codigo: string, etiqueta: string}
     */
    public function estadoDetalle(): array
    {
        $tol = 0.01;

        if ($this->anulada()) {
            return $this->esAnticipo() ? $this->etiquetaEstado('ANULADO', 'Anulado') : $this->etiquetaEstado('ANULADA', 'Anulada');
        }

        $total      = (float) $this->ven_total;
        $cobrado    = $this->totalCobrado();
        $acreditado = $this->totalAcreditado();

        if ($this->esAnticipo()) {
            $aplicado = $this->totalAplicado();

            if ($aplicado + $acreditado + $tol >= $total) {
                if ($aplicado > $tol) {
                    return $this->etiquetaEstado('APLICADO', 'Aplicado');
                }
                if ($cobrado > $tol && $this->totalDevuelto() + $tol >= $cobrado) {
                    return $this->etiquetaEstado('DEVUELTO', 'Devuelto');
                }
                return $this->etiquetaEstado('ACREDITADO', 'Acreditado');
            }

            return match (true) {
                $aplicado > $tol                         => $this->etiquetaEstado('APLICADO_PARCIAL', 'Aplicado parcial'),
                $acreditado > $tol                       => $this->etiquetaEstado('ACREDITADO_PARCIAL', 'Acreditado parcial'),
                $this->ven_estado === self::ESTADO_COBRADA => $this->etiquetaEstado('COBRADO', 'Cobrado'),
                $cobrado > $tol                          => $this->etiquetaEstado('PARCIAL', 'Pago parcial'),
                default                                  => $this->etiquetaEstado('EMITIDO', 'Emitido'),
            };
        }

        return match (true) {
            $total > $tol && $acreditado + $tol >= $total => $this->etiquetaEstado('ACREDITADA_TOTAL', 'Acreditada total'),
            $acreditado > $tol                         => $this->etiquetaEstado('ACREDITADA_PARCIAL', 'Acreditada parcial'),
            $this->ven_estado === self::ESTADO_COBRADA => $this->etiquetaEstado('COBRADA', 'Cobrada'),
            $cobrado > $tol                            => $this->etiquetaEstado('PARCIAL', 'Pago parcial'),
            default                                    => $this->etiquetaEstado('EMITIDA', 'Emitida'),
        };
    }

    /**
     * ¿Se puede anular en el sistema? Mismas reglas que VentaService::anular()
     * para servicio técnico; solo habilita el botón, la regla real vive allá.
     */
    public function anulableEnServicio(): bool
    {
        return !$this->anulada()
            && !$this->fe?->bloqueaAnulacion()
            && $this->totalAcreditado() <= 0
            && !$this->cobros()->activo()->exists()
            && !($this->esAnticipo() && $this->aplicaciones()->vigente()->exists());
    }

    /** @return array{codigo: string, etiqueta: string} */
    private function etiquetaEstado(string $codigo, string $etiqueta): array
    {
        return ['codigo' => $codigo, 'etiqueta' => $etiqueta];
    }
}