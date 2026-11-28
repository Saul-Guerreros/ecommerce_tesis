<?php

namespace App\Http\Requests\Venta;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Anulación de un recibo de cuotas, en cualquiera de sus dos estados
 * vivos: emitido (se generó por error) o cobrado (hay que revertir).
 *
 * El motivo es obligatorio: un recibo no se borra, queda con su número y
 * su explicación, y eso es lo que después se audita.
 */
class AnularCobroCuotaRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'rec_motanu' => ['required', 'string', 'min:5', 'max:255'],
        ];
    }

    public function messages(): array
    {
        return [
            'rec_motanu.required' => 'Explicá por qué se anula el recibo.',
            'rec_motanu.min'      => 'El motivo es demasiado corto.',
            'rec_motanu.max'      => 'El motivo no puede superar los 255 caracteres.',
        ];
    }
}