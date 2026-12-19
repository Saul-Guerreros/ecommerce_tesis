<?php

namespace App\Models\Venta;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Cantidad contada de un billete o moneda en un arqueo. */
class DetalleArqueo extends Model
{
    protected $table      = 'detalle_arqueo';
    protected $primaryKey = 'dar_id';
    public    $timestamps = false;

    protected $fillable = ['dar_arqid', 'dar_denid', 'dar_cantid'];

    protected $casts = [
        'dar_id'     => 'integer',
        'dar_arqid'  => 'integer',
        'dar_denid'  => 'integer',
        'dar_cantid' => 'integer',
    ];

    public function denominacion(): BelongsTo
    {
        return $this->belongsTo(Denominacion::class, 'dar_denid', 'den_id');
    }
}
