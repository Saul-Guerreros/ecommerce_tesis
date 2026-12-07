<?php

namespace App\Rules;

use App\Services\Ruc\DigitoVerificador;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * RUC paraguayo con formato "1234567-8" y digito verificador correcto
 * (algoritmo modulo 11 de la DNIT, ver DigitoVerificador).
 *
 * Solo valida la consistencia matematica del numero: no confirma que el
 * RUC este activo en la DNIT. Se usa en todos los formularios que cargan
 * un RUC (dato fiscal del cliente, perfil y ficha de cliente del panel)
 * para que un numero mal tipeado no llegue a la factura electronica,
 * donde SIFEN lo rechazaria.
 */
class RucParaguayo implements ValidationRule
{
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        $texto = is_string($value) ? trim($value) : '';

        if (! preg_match('/^([0-9]{1,15})-([0-9])$/', $texto, $partes)) {
            $fail('El RUC debe tener el formato 1234567-8.');
            return;
        }

        [, $base, $digito] = $partes;
        $esperado = DigitoVerificador::digitoVerificador($base);

        if ((int) $digito !== $esperado) {
            $fail('El dígito verificador del RUC no es correcto. Revisá el número.');
        }
    }
}
