<?php

namespace App\Models\Venta;

use App\Models\Pedido\MetodoPago;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Control de un medio que no es efectivo (QR, transferencia, cheque):
 * lo que registró el sistema frente a lo que el cajero confirma en sus
 * comprobantes. Informativo: no entra en la diferencia del efectivo.
 */
class ArqueoMedio extends Model
{
    protected $table      = 'arqueo_medio';
    protected $primaryKey = 'arm_id';
    public    $timestamps = false;

    protected $fillable = ['arm_arqid', 'arm_mpaid', 'arm_monsis', 'arm_mondec'];

    protected $casts = [
        'arm_id'     => 'integer',
        'arm_arqid'  => 'integer',
        'arm_mpaid'  => 'integer',
        'arm_monsis' => 'decimal:2',
        'arm_mondec' => 'decimal:2',
        'arm_difere' => 'decimal:2',
    ];

    public function metodoPago(): BelongsTo
    {
        return $this->belongsTo(MetodoPago::class, 'arm_mpaid', 'mpa_id');
    }
}
