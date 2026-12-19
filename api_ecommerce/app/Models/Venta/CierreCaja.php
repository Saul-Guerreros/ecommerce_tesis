<?php

namespace App\Models\Venta;

use App\Models\Usuario;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Cierre de un turno. Guarda una foto del efectivo esperado y del
 * declarado: si después se anula un cobro del turno, el cierre no cambia
 * (el reporte lo muestra como anulación posterior).
 */
class CierreCaja extends Model
{
    protected $table      = 'cierre_caja';
    protected $primaryKey = 'cie_id';
    public    $timestamps = false;

    protected $fillable = ['cie_apeid', 'cie_usuid', 'cie_auto', 'cie_monsis', 'cie_mondec', 'cie_obs', 'cie_creado'];

    protected $casts = [
        'cie_id'     => 'integer',
        'cie_apeid'  => 'integer',
        'cie_usuid'  => 'integer',
        'cie_auto'   => 'boolean',
        'cie_monsis' => 'decimal:2',
        'cie_mondec' => 'decimal:2',
        'cie_difere' => 'decimal:2',
        'cie_creado' => 'datetime',
    ];

    public function usuario(): BelongsTo
    {
        return $this->belongsTo(Usuario::class, 'cie_usuid', 'usu_id');
    }
}
