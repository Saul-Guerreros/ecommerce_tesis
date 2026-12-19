<?php

namespace App\Models\Venta;

use App\Models\Usuario;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Conteo del efectivo de un turno: compara lo que el sistema espera
 * (arq_monsis) con lo que el cajero contó (arq_mondec). La diferencia la
 * calcula la base (columna generada arq_difere).
 */
class Arqueo extends Model
{
    public const PARCIAL = 1;
    public const CIERRE  = 2;

    protected $table      = 'arqueo';
    protected $primaryKey = 'arq_id';
    public    $timestamps = false;

    protected $fillable = ['arq_apeid', 'arq_usuid', 'arq_tipo', 'arq_monsis', 'arq_mondec', 'arq_obs', 'arq_creado'];

    protected $casts = [
        'arq_id'     => 'integer',
        'arq_apeid'  => 'integer',
        'arq_usuid'  => 'integer',
        'arq_tipo'   => 'integer',
        'arq_monsis' => 'decimal:2',
        'arq_mondec' => 'decimal:2',
        'arq_difere' => 'decimal:2',
        'arq_creado' => 'datetime',
    ];

    public function apertura(): BelongsTo
    {
        return $this->belongsTo(AperturaCaja::class, 'arq_apeid', 'ape_id');
    }

    public function usuario(): BelongsTo
    {
        return $this->belongsTo(Usuario::class, 'arq_usuid', 'usu_id');
    }

    public function detalle(): HasMany
    {
        return $this->hasMany(DetalleArqueo::class, 'dar_arqid', 'arq_id');
    }

    public function medios(): HasMany
    {
        return $this->hasMany(ArqueoMedio::class, 'arm_arqid', 'arq_id');
    }
}
