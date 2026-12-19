<?php

namespace App\Models\Venta;

use App\Models\Usuario;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * Turno de una caja: desde la apertura hasta el cierre.
 *
 *   Caja física  — la abre y la cierra un cajero (ape_usuid), con fondo
 *                  inicial en efectivo y arqueo.
 *   Caja virtual — la abre el sistema con el primer cobro web del día
 *                  (ape_auto) y la cierra el comando caja:cerrar-virtual.
 *
 * Los ingresos del turno son sus recibos (recibo.rec_apeid): no hay una
 * tabla de movimientos aparte que pueda desfasarse de los cobros.
 */
class AperturaCaja extends Model
{
    public const ABIERTA = 1;
    public const CERRADA = 2;

    protected $table      = 'apertura_caja';
    protected $primaryKey = 'ape_id';
    public    $timestamps = false;

    protected $fillable = [
        'ape_cajid', 'ape_sucid', 'ape_usuid', 'ape_auto', 'ape_fecha',
        'ape_monini', 'ape_estado', 'ape_obs', 'ape_creado',
    ];

    protected $casts = [
        'ape_id'     => 'integer',
        'ape_cajid'  => 'integer',
        'ape_sucid'  => 'integer',
        'ape_usuid'  => 'integer',
        'ape_auto'   => 'boolean',
        'ape_fecha'  => 'date',
        'ape_monini' => 'decimal:2',
        'ape_estado' => 'integer',
        'ape_creado' => 'datetime',
    ];

    public function scopeAbierta(Builder $q): Builder
    {
        return $q->where('ape_estado', self::ABIERTA);
    }

    public function estaAbierta(): bool
    {
        return $this->ape_estado === self::ABIERTA;
    }

    public function caja(): BelongsTo
    {
        return $this->belongsTo(Caja::class, 'ape_cajid', 'caj_id');
    }

    public function usuario(): BelongsTo
    {
        return $this->belongsTo(Usuario::class, 'ape_usuid', 'usu_id');
    }

    public function recibos(): HasMany
    {
        return $this->hasMany(Recibo::class, 'rec_apeid', 'ape_id');
    }

    public function arqueos(): HasMany
    {
        return $this->hasMany(Arqueo::class, 'arq_apeid', 'ape_id');
    }

    public function cierre(): HasOne
    {
        return $this->hasOne(CierreCaja::class, 'cie_apeid', 'ape_id');
    }
}
