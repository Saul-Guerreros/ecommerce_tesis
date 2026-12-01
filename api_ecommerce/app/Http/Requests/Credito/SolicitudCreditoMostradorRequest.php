<?php

namespace App\Http\Requests\Credito;

use App\Models\Credito\SolicitudCredito;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Solicitud de crédito de servicio técnico cargada en el local.
 *
 * Son los mismos datos que el wizard de la tienda pide en tres pasos
 * (personal, laboral y referencias), en un solo formulario, más el plan de
 * cuotas. Las reglas se toman de los tres FormRequest del wizard para que
 * las dos cargas validen exactamente lo mismo. Única diferencia: el correo
 * es opcional, porque el cliente de mostrador puede no tener.
 */
class SolicitudCreditoMostradorRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return array_merge(
            (new SolicitudPersonalRequest())->rules(),
            (new SolicitudLaboralRequest())->rules(),
            (new SolicitudReferenciasRequest())->rules(),
            [
                'scr_email' => ['nullable', 'email', 'max:100'],
                'cuotas'    => ['required', 'integer', 'min:2', 'max:36'],
            ],
        );
    }

    public function withValidator($validator): void
    {
        $validator->after(function ($v) {
            $esPropia = $this->input('scr_tipviv') === SolicitudCredito::VIVIENDA_PROPIA;

            // Mismo control que el Paso 1 del wizard (ck_scr_vivienda).
            if ($esPropia && $this->filled('scr_sertit') && ! $this->filled('scr_relsti')) {
                $v->errors()->add('scr_relsti', 'Indicá qué relación tiene el cliente con el titular del servicio.');
            }

            // Mismo control que el Paso 3: dos referencias con el mismo celular son una sola.
            $celulares = [];

            foreach ((array) $this->input('referencias', []) as $i => $r) {
                $celular = preg_replace('/\D/', '', (string) ($r['scf_celula'] ?? ''));

                if ($celular === '') {
                    continue;
                }

                if (in_array($celular, $celulares, true)) {
                    $v->errors()->add("referencias.{$i}.scf_celula", 'Las referencias deben tener celulares distintos.');
                }

                $celulares[] = $celular;
            }
        });
    }

    public function messages(): array
    {
        return array_merge(
            (new SolicitudPersonalRequest())->messages(),
            (new SolicitudLaboralRequest())->messages(),
            (new SolicitudReferenciasRequest())->messages(),
            ['cuotas.required' => 'Elegí un plan de cuotas.'],
        );
    }
}
