<?php

namespace App\Http\Requests\Auth;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;

class LoginRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        if ($this->has('email')) {
            $this->merge(['email' => Str::lower(trim((string) $this->input('email')))]);
        }
    }

    public function rules(): array
    {
        return [
            'email' => ['required', 'string', 'email', 'max:180'],
            'password' => ['required', 'string', 'max:255'],
            'device_name' => ['required', 'string', 'max:100'],
            'abilities' => ['sometimes', 'array', 'max:10'],
            'abilities.*' => ['string', 'distinct', 'in:'.implode(',', self::abilitiesDisponibles())],
        ];
    }

    public function messages(): array
    {
        return [
            'email.required' => 'El correo es obligatorio.',
            'email.email' => 'El correo no tiene un formato válido.',
            'password.required' => 'La contraseña es obligatoria.',
            'device_name.required' => 'El nombre del dispositivo es obligatorio.',
        ];
    }

    /** @return list<string> */
    private static function abilitiesDisponibles(): array
    {
        return [
            'personas:read',
            'personas:write',
            'edificios:read',
            'edificios:write',
            'notificaciones:read',
            'auditoria:read',
            'import:run',
            'telegram:search',
        ];
    }
}
