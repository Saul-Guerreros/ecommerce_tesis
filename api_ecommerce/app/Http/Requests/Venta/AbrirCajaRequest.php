<?php

namespace App\Http\Requests\Venta;

use Illuminate\Foundation\Http\FormRequest;

/** Apertura del turno de una caja física: caja y fondo inicial en efectivo. */
class AbrirCajaRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'caja_id'       => ['required', 'integer'],
            'monto_inicial' => ['required', 'numeric', 'min:0', 'max:999999999'],
            'observacion'   => ['nullable', 'string', 'max:150'],
        ];
    }

    public function messages(): array
    {
        return [
            'caja_id.required'       => 'Seleccioná la caja que vas a abrir.',
            'monto_inicial.required' => 'Ingresá el fondo inicial (0 si la caja empieza vacía).',
            'monto_inicial.numeric'  => 'El fondo inicial tiene que ser un número.',
            'monto_inicial.min'      => 'El fondo inicial no puede ser negativo.',
            'monto_inicial.max'      => 'El fondo inicial es demasiado alto.',
            'observacion.max'        => 'La observación no puede superar los 150 caracteres.',
        ];
    }
}
