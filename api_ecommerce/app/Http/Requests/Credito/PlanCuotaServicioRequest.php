<?php

namespace App\Http\Requests\Credito;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Alta y edición de un plan de cuotas del crédito de servicio técnico. */
class PlanCuotaServicioRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        $id = $this->route('id');

        return [
            'pcs_cantidad'    => [
                'required', 'integer', 'min:2', 'max:36',
                Rule::unique('plan_cuota_servicio', 'pcs_cantidad')->ignore($id, 'pcs_id'),
            ],
            'pcs_recargo_pct' => ['required', 'numeric', 'min:0', 'max:200'],
            'pcs_monto_min'   => ['required', 'numeric', 'min:0', 'max:99999999999'],
            'pcs_estado'      => ['required', 'boolean'],
        ];
    }

    public function messages(): array
    {
        return [
            'pcs_cantidad.required' => 'Indicá la cantidad de cuotas.',
            'pcs_cantidad.min'      => 'El plan debe tener al menos 2 cuotas.',
            'pcs_cantidad.max'      => 'El plan puede tener como máximo 36 cuotas.',
            'pcs_cantidad.unique'   => 'Ya existe un plan con esa cantidad de cuotas.',
            'pcs_recargo_pct.required' => 'Indicá el recargo por financiación.',
            'pcs_recargo_pct.max'      => 'El recargo no puede superar el 200 %.',
            'pcs_monto_min.required'   => 'Indicá el monto mínimo (0 = sin mínimo).',
        ];
    }
}
