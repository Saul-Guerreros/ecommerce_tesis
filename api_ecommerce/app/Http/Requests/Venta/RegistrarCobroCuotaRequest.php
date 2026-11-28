<?php

namespace App\Http\Requests\Venta;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Datos del modal «Registrar cobro» de la tarjeta Pago.
 *
 * Reemplaza a CobroCuotaRequest: las cuotas ya no viajan acá, porque el
 * cobro se aplica contra un recibo YA EMITIDO que en recibo_detalle dice
 * qué cuotas cubre.
 *
 * No lleva monto, igual que antes: sin pagos parciales el importe es el
 * total del recibo. Lo que el admin confirma es que ese total ingresó; si
 * no ingresó completo, lo que corresponde es rechazar el comprobante.
 */
class RegistrarCobroCuotaRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'rec_mpaid'  => ['required', 'integer', 'exists:metodo_pago,mpa_id'],
            'rec_fecha'  => ['required', 'date_format:Y-m-d', 'before_or_equal:today'],
            'rec_nrotrx' => ['nullable', 'string', 'max:50'],
            'rec_banco'  => ['nullable', 'string', 'max:60'],
            'rec_observ' => ['nullable', 'string', 'max:255'],

            // El admin reconoce que el dinero ingresó por el total del recibo.
            'confirma_monto' => ['accepted'],
        ];
    }

    public function messages(): array
    {
        return [
            'rec_mpaid.required' => 'Indicá con qué método de pago se cobró.',
            'rec_mpaid.exists'   => 'El método de pago seleccionado no existe.',

            'rec_fecha.required'        => 'La fecha del cobro es obligatoria.',
            'rec_fecha.date_format'     => 'La fecha del cobro no tiene un formato válido.',
            'rec_fecha.before_or_equal' => 'La fecha del cobro no puede ser futura.',

            'rec_nrotrx.max' => 'El N° de transacción no puede superar los 50 caracteres.',
            'rec_banco.max'  => 'El nombre del banco o billetera no puede superar los 60 caracteres.',
            'rec_observ.max' => 'La observación no puede superar los 255 caracteres.',

            'confirma_monto.accepted' => 'Confirmá que ingresó el total del recibo.',
        ];
    }
}