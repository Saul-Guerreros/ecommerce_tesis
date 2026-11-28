<?php

namespace App\Http\Requests\Venta;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Confirmación de que el cheque declarado para pagar la cuota llegó a la
 * sucursal.
 *
 * A diferencia del cheque de un pedido, acá confirmar la recepción no
 * descuenta stock ni adelanta ningún estado: la mercadería ya se entregó.
 * Lo único que habilita es la emisión del recibo.
 */
class RecibirChequeCuotaRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'confirma'    => ['accepted'],
            'observacion' => ['nullable', 'string', 'max:255'],
        ];
    }

    public function messages(): array
    {
        return [
            'confirma.accepted' => 'Confirmá que tenés el cheque en la sucursal y que sus datos coinciden con los declarados.',
            'observacion.max'   => 'La observación no puede superar los 255 caracteres.',
        ];
    }
}