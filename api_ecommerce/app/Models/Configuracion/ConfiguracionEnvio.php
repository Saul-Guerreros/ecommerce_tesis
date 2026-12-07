<?php

namespace App\Models\Configuracion;

use Illuminate\Database\Eloquent\Model;

class ConfiguracionEnvio extends Model
{
    protected $table = 'configuracion_envio';
    protected $primaryKey = 'cfe_id';
    public $timestamps = false;

    protected $fillable = ['cfe_modo', 'cfe_costo_fijo', 'cfe_monto_minimo'];

    protected $casts = [
        'cfe_id'           => 'integer',
        'cfe_costo_fijo'   => 'decimal:2',
        'cfe_monto_minimo' => 'decimal:2',
        'cfe_creado'       => 'datetime',
        'cfe_actualizado'  => 'datetime',
    ];

    private static ?self $memo = null;

    public static function actual(): self
    {
        return static::$memo ??= static::query()->first()
            ?? static::create(['cfe_modo' => 'fijo', 'cfe_costo_fijo' => 0]);
    }

    public const MODO_GRATIS   = 'gratis';
    public const MODO_FIJO     = 'fijo';
    public const MODO_SUCURSAL = 'sucursal';

    /**
     * Costo de envio de un carrito.
     *
     *  - gratis: siempre 0.
     *  - "gratis desde" (cfe_monto_minimo): 0 si el subtotal lo alcanza.
     *  - sucursal (CP-013a / CP-020b): la tarifa de "Tarifas de envio" para
     *    la ciudad de destino. Si varias sucursales despachan a esa ciudad
     *    se cobra la mas barata (mismo criterio que el retiro a domicilio
     *    de servicio tecnico). Sin tarifa para la ciudad, o sin ciudad
     *    todavia elegida, se usa el costo fijo como respaldo.
     *  - fijo: cfe_costo_fijo.
     */
    public function costoEnvioPara(float $subtotal, ?int $ciudadId = null): float
    {
        if ($this->cfe_modo === self::MODO_GRATIS) {
            return 0.0;
        }

        $minimo = (float) ($this->cfe_monto_minimo ?? 0);

        if ($minimo > 0 && $subtotal >= $minimo) {
            return 0.0;
        }

        if ($this->cfe_modo === self::MODO_SUCURSAL && $ciudadId) {
            $tarifa = self::tarifaParaCiudad($ciudadId);

            if ($tarifa !== null) {
                return $tarifa;
            }
        }

        return (float) ($this->cfe_costo_fijo ?? 0);
    }

    /** Tarifa mas baja configurada para la ciudad entre las sucursales activas, o null. */
    public static function tarifaParaCiudad(int $ciudadId): ?float
    {
        $costo = TarifaEnvio::where('tev_ciuid', $ciudadId)
            ->whereHas('sucursal', fn ($q) => $q->where('suc_estado', 1))
            ->min('tev_costo');

        return $costo === null ? null : (float) $costo;
    }
}