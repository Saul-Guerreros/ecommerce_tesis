<?php

namespace App\Http\Requests\Venta;

use Illuminate\Foundation\Http\FormRequest;

class ReenviarReciboRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'canal'   => ['required', 'in:CORREO,WHATSAPP'],
            'destino' => ['nullable', 'string', 'max:120'],
        ];
    }

    public function messages(): array
    {
        return [
            'canal.required' => 'Elegí el canal de envío.',
            'canal.in'       => 'Canal de envío no válido.',
        ];
    }
}