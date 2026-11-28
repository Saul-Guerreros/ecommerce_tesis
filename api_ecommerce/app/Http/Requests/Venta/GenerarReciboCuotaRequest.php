<?php

namespace App\Http\Requests\Venta;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Emisión del recibo de una o varias cuotas.
 *
 * Sólo viajan las cuotas. El número lo asigna NumeracionReciboService y el
 * monto lo arma el service sumando cco_monto: sin pagos parciales, un
 * monto que venga del cliente sólo podría divergir de la deuda.
 */
class GenerarReciboCuotaRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'cuotas'   => ['required', 'array', 'min:1'],
            'cuotas.*' => ['integer', 'distinct', 'exists:cta_cobrar,cco_id'],
        ];
    }

    public function messages(): array
    {
        return [
            'cuotas.required' => 'Seleccioná al menos una cuota para emitir el recibo.',
            'cuotas.*.exists' => 'Alguna de las cuotas seleccionadas no existe.',
        ];
    }
}