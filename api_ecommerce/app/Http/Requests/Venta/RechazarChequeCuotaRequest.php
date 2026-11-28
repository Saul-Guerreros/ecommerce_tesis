<?php

namespace App\Http\Requests\Venta;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Rechazo del cheque declarado para pagar una cuota.
 *
 * El catálogo de motivos es el del ámbito CHEQUE, no el del comprobante:
 * el filtro lo aplica CuotaVerificacionService contra mrp_ambito, para que
 * la regla no quede repetida en Angular.
 */
class RechazarChequeCuotaRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'motivo_id' => ['required', 'integer', 'exists:motivo_rechazo_pago,mrp_id'],
            'detalle'   => ['nullable', 'string', 'max:255'],
            'confirma'  => ['accepted'],
        ];
    }

    public function messages(): array
    {
        return [
            'motivo_id.required' => 'Seleccioná el motivo del rechazo.',
            'motivo_id.exists'   => 'El motivo de rechazo seleccionado no existe.',
            'detalle.max'        => 'El detalle no puede superar los 255 caracteres.',
            'confirma.accepted'  => 'Confirmá el rechazo del cheque.',
        ];
    }
}