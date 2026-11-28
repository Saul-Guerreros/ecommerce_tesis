<?php

namespace App\Http\Requests\Venta;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Datos del modal «Rechazar pago» de una cuota.
 *
 * El detalle es obligatorio sólo para los motivos marcados con
 * mrp_requdet, y esa regla se valida en CuotaVerificacionService porque
 * depende de la fila del catálogo, no del payload.
 *
 * No lleva monto_verificado: en el pago de cuotas no hay pagos parciales.
 * Si el comprobante no cubre el total, el pago se rechaza y el cliente
 * declara uno nuevo; no existe el caso "cobro lo que vino".
 */
class RechazarPagoCuotaRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'motivo_id' => ['required', 'integer', 'exists:motivo_rechazo_pago,mrp_id'],

            // Texto que VE EL CLIENTE en su sección «Mis Cuotas».
            'detalle' => ['nullable', 'string', 'max:255'],
        ];
    }

    public function messages(): array
    {
        return [
            'motivo_id.required' => 'Seleccioná el motivo del rechazo.',
            'motivo_id.exists'   => 'El motivo de rechazo seleccionado no existe.',
            'detalle.max'        => 'El detalle no puede superar los 255 caracteres.',
        ];
    }
}