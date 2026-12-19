<?php

namespace App\Models\Venta;

use Illuminate\Database\Eloquent\Model;

/** Billete o moneda que se cuenta en el arqueo. */
class Denominacion extends Model
{
    public const BILLETE = 1;
    public const MONEDA  = 2;

    protected $table      = 'denominacion';
    protected $primaryKey = 'den_id';
    public    $timestamps = false;

    protected $fillable = ['den_valor', 'den_tipo', 'den_moneda', 'den_estado'];

    protected $casts = [
        'den_id'     => 'integer',
        'den_valor'  => 'decimal:2',
        'den_tipo'   => 'integer',
        'den_estado' => 'integer',
    ];
}
