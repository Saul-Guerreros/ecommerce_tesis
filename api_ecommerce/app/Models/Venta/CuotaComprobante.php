<?php

namespace App\Models\Venta;

use App\Models\Usuario;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Comprobante de UN medio de pago, no de la declaración entera: un cobro
 * dividido en dos transferencias lleva dos archivos distintos.
 *
 * Las columnas de validación son el espejo de pedido_comprobante: el
 * admin compara el archivo con el extracto del banco y lo da por bueno.
 * Validar NO salda la cuota — habilita la emisión del recibo.
 */
class CuotaComprobante extends Model
{
    protected $table      = 'cuota_comprobante';
    protected $primaryKey = 'ccm_id';
    public    $timestamps = false;

    const CREATED_AT = 'ccm_subido';

    protected $fillable = [
        'ccm_cpmid', 'ccm_archiv', 'ccm_verifi',
        'ccm_observ', 'ccm_usuver', 'ccm_fechver',
    ];

    protected $casts = [
        'ccm_id'      => 'integer',
        'ccm_cpmid'   => 'integer',
        'ccm_usuver'  => 'integer',
        'ccm_verifi'  => 'boolean',
        'ccm_subido'  => 'datetime',
        'ccm_fechver' => 'datetime',
    ];

    public function medio(): BelongsTo
    {
        return $this->belongsTo(CuotaPagoMedio::class, 'ccm_cpmid', 'cpm_id');
    }

    public function usuarioValidador(): BelongsTo
    {
        return $this->belongsTo(Usuario::class, 'ccm_usuver', 'usu_id');
    }

    public function estaValidado(): bool
    {
        return (bool) $this->ccm_verifi;
    }
}