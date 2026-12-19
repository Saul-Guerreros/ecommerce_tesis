<?php

namespace App\Models\Venta;

use App\Models\Pedido\MetodoPago;
use App\Models\Pedido\PedidoPago;
use App\Models\Servicio\ServicioPago;
use App\Models\Usuario;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Recibo: cobro registrado contra una factura de venta. No se edita ni se
 * borra: se anula.
 *
 * Registra todos los cobros, pero sólo se entrega al cliente cuando
 * corresponde al pago de cuotas de un crédito: en una venta al contado el
 * documento del cliente es la factura, y rec_numero queda NULL.
 *
 * Tres estados, no dos:
 *
 *   EMITIDO (2) — el recibo existe como DOCUMENTO, numerado y con sus
 *                 cuotas en recibo_detalle, pero la plata todavía no se
 *                 registró. Es el equivalente de "factura generada, cobro
 *                 pendiente" en Gestión de Pedidos.
 *   ACTIVO  (1) — el cobro quedó registrado. Las cuotas están COBRADAS.
 *   ANULADO (0) — se dio de baja con fecha, usuario y motivo.
 *
 * Un recibo al contado nace ACTIVO: ahí no hay documento que emitir, el
 * cobro y el registro son el mismo acto (ver CobroVentaService).
 */
class Recibo extends Model
{
    public const ESTADO_ANULADO = 0;
    public const ESTADO_ACTIVO  = 1;
    public const ESTADO_EMITIDO = 2;

    protected $table      = 'recibo';
    protected $primaryKey = 'rec_id';
    public    $timestamps = false;

    protected $fillable = [
        'rec_numero', 'rec_venid', 'rec_apeid', 'rec_mpaid', 'rec_monto', 'rec_nrotrx',
        'rec_banco', 'rec_fecha', 'rec_observ', 'rec_ppaid', 'rec_cpaid','rec_spaid',
        'rec_usuid', 'rec_usucob', 'rec_feccob',
        'rec_estado', 'rec_fecanu', 'rec_anusid', 'rec_motanu',
        'rec_correo_enviado', 'rec_correo_detalle', 'rec_correo_fecha',
    ];

    protected $casts = [
        'rec_id'     => 'integer',
        'rec_venid'  => 'integer',
        'rec_apeid'  => 'integer',
        'rec_mpaid'  => 'integer',
        'rec_ppaid'  => 'integer',
        'rec_spaid'  => 'integer',
        'rec_cpaid'  => 'integer',
        'rec_usuid'  => 'integer',
        'rec_usucob' => 'integer',
        'rec_feccob' => 'datetime',
        'rec_monto'  => 'decimal:2',
        'rec_fecha'  => 'date',
        'rec_estado' => 'integer',
        'rec_creado' => 'datetime',
        'rec_fecanu' => 'datetime',
        'rec_correo_enviado' => 'boolean',
        'rec_correo_fecha'   => 'datetime',
    ];

    // ---------- Scopes ----------

    public function scopeActivo(Builder $query): Builder
    {
        return $query->where('rec_estado', self::ESTADO_ACTIVO);
    }

    public function scopeEmitido(Builder $query): Builder
    {
        return $query->where('rec_estado', self::ESTADO_EMITIDO);
    }

    /** Todo lo que no está anulado: el documento sigue en pie. */
    public function scopeVigente(Builder $query): Builder
    {
        return $query->whereIn('rec_estado', [self::ESTADO_EMITIDO, self::ESTADO_ACTIVO]);
    }

    // ---------- Estado ----------

    public function estaActivo(): bool
    {
        return $this->rec_estado === self::ESTADO_ACTIVO;
    }

    public function estaEmitido(): bool
    {
        return $this->rec_estado === self::ESTADO_EMITIDO;
    }

    public function estaAnulado(): bool
    {
        return $this->rec_estado === self::ESTADO_ANULADO;
    }

    /** Etiqueta del estado, para la tarjeta Recibo del panel. */
    public function descripcionEstado(): string
    {
        return match ($this->rec_estado) {
            self::ESTADO_EMITIDO => 'Emitido — cobro pendiente',
            self::ESTADO_ACTIVO  => 'Cobrado',
            default              => 'Anulado',
        };
    }

    /** Se entrega al cliente sólo si cubre cuotas. */
    public function esDeCuotas(): bool
    {
        return $this->rec_numero !== null;
    }

    // ---------- Relaciones ----------

    public function factura(): BelongsTo
    {
        return $this->belongsTo(VentaCab::class, 'rec_venid', 'ven_id');
    }

    public function apertura(): BelongsTo
    {
        return $this->belongsTo(AperturaCaja::class, 'rec_apeid', 'ape_id');
    }

    public function metodoPago(): BelongsTo
    {
        return $this->belongsTo(MetodoPago::class, 'rec_mpaid', 'mpa_id');
    }

    /** Intención de pago del checkout. Sólo en los cobros al contado. */
    public function pago(): BelongsTo
    {
        return $this->belongsTo(PedidoPago::class, 'rec_ppaid', 'ppa_id');
    }

    /** Pago del servicio técnico cobrado (excluyente con pago()). */
    public function pagoServicio(): BelongsTo
    {
        return $this->belongsTo(ServicioPago::class, 'rec_spaid', 'spa_id');
    
    }
    /** Declaración de "Mis Cuotas" que originó el recibo, si hubo una. */
    public function declaracion(): BelongsTo
    {
        return $this->belongsTo(CuotaPago::class, 'rec_cpaid', 'cpa_id');

    }

    public function usuario(): BelongsTo
    {
        return $this->belongsTo(Usuario::class, 'rec_usuid', 'usu_id');
    }

    /**
     * Quién registró el cobro. Puede no ser el emisor: emitir el recibo y
     * cobrarlo son dos pasos y los puede hacer gente distinta.
     */
    public function cobradoPor(): BelongsTo
    {
        return $this->belongsTo(Usuario::class, 'rec_usucob', 'usu_id');
    }

    public function anuladoPor(): BelongsTo
    {
        return $this->belongsTo(Usuario::class, 'rec_anusid', 'usu_id');
    }

    /** Cuotas que cubre. Vacío en un recibo de venta al contado. */
    public function detalle(): HasMany
    {
        return $this->hasMany(ReciboDetalle::class, 'rdt_recid', 'rec_id');
    }
}