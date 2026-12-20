<?php

namespace App\Http\Requests\Cliente;

use Illuminate\Foundation\Http\FormRequest;

class EliminarCuentaRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            // Frase escrita a mano: evita eliminar la cuenta por un clic accidental.
            'confirmacion' => ['required', 'string', 'in:ELIMINAR'],
            // Reautenticación: contraseña, o Google para cuentas creadas con Google.
            'password' => ['required_without:google_credential', 'nullable', 'string'],
            'google_credential' => ['required_without:password', 'nullable', 'string'],
        ];
    }

    public function messages(): array
    {
        return [
            'confirmacion.required' => 'Escribí ELIMINAR para confirmar.',
            'confirmacion.in' => 'Escribí ELIMINAR (en mayúsculas) para confirmar.',
            'password.required_without' => 'Ingresá tu contraseña para confirmar.',
            'google_credential.required_without' => 'Confirmá con tu contraseña o con Google.',
        ];
    }
}
