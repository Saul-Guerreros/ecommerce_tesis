<?php

namespace App\Http\Resources\Concerns;

/**
 * Nombre visible de un usuario del panel (quien validó, recibió, cobró o
 * anuló). Se concentra acá porque lo repiten cuatro recursos del módulo y
 * el formato tiene que ser el mismo en todas las tarjetas.
 */
trait NombreUsuario
{
    protected function nombreUsuario(mixed $usuario): ?string
    {
        $persona = $usuario?->persona;

        if (!$persona) {
            return null;
        }

        return trim(($persona->per_nombr1 ?? '') . ' ' . ($persona->per_apell1 ?? '')) ?: null;
    }
}