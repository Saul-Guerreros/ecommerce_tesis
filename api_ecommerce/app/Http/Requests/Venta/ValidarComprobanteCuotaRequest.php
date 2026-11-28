<?php

namespace App\Http\Requests\Venta;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Datos del modal «Validar comprobante» de una cuota.
 *
 * confirma_monto es obligatorio y tiene que venir en true: el admin
 * declara que el comprobante cubre el monto que el cliente asignó a ese
 * medio de pago. No es un trámite — de esa confirmación depende que se
 * emita el recibo y se dé por saldada la cuota.
 *
 * El monto NO viaja en el payload: se lee de cuota_pago_medio. Si llegara
 * del cliente, bastaría con alterarlo para validar cualquier importe.
 */
class ValidarComprobanteCuotaRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;   // el permiso lo aplica el middleware de la ruta
    }

    public function rules(): array
    {
        return [
            'confirma_monto' => ['accepted'],
            'observacion'    => ['nullable', 'string', 'max:255'],
        ];
    }

    public function messages(): array
    {
        return [
            'confirma_monto.accepted' => 'Confirmá que el comprobante cubre el monto declarado para este pago.',
            'observacion.max'         => 'La observación no puede superar los 255 caracteres.',
        ];
    }
}