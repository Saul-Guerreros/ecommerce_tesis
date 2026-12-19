<?php

namespace App\Http\Requests\Venta;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Arqueo (parcial o de cierre). El efectivo se declara de una de dos
 * formas: el total contado, o la cantidad de cada billete y moneda (manda
 * esta si viene). Los medios que no son efectivo se confirman aparte.
 */
class ArqueoCajaRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'monto_contado'             => ['nullable', 'numeric', 'min:0', 'max:999999999999'],
            'denominaciones'            => ['nullable', 'array', 'max:50'],
            'denominaciones.*.den_id'   => ['required', 'integer'],
            'denominaciones.*.cantidad' => ['required', 'integer', 'min:0', 'max:100000'],
            'medios'                    => ['nullable', 'array', 'max:20'],
            'medios.*.mpa_id'           => ['required', 'integer', 'exists:metodo_pago,mpa_id'],
            'medios.*.monto'            => ['required', 'numeric', 'min:0', 'max:999999999999'],
            'observacion'               => ['nullable', 'string', 'max:150'],
        ];
    }

    public function messages(): array
    {
        return [
            'monto_contado.numeric'              => 'El efectivo contado tiene que ser un número.',
            'monto_contado.min'                  => 'El efectivo contado no puede ser negativo.',
            'denominaciones.*.cantidad.integer'  => 'La cantidad de billetes o monedas tiene que ser un número entero.',
            'denominaciones.*.cantidad.min'      => 'La cantidad de billetes o monedas no puede ser negativa.',
            'medios.*.mpa_id.exists'             => 'Uno de los medios de pago no existe.',
            'medios.*.monto.min'                 => 'El monto de un medio de pago no puede ser negativo.',
            'observacion.max'                    => 'La observación no puede superar los 150 caracteres.',
        ];
    }
}
