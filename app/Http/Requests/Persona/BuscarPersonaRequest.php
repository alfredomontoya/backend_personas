<?php

namespace App\Http\Requests\Persona;

use App\Models\Persona;
use Illuminate\Foundation\Http\FormRequest;

class BuscarPersonaRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('viewAny', Persona::class) ?? false;
    }

    protected function prepareForValidation(): void
    {
        if ($this->has('q')) {
            $termino = preg_replace('/\s+/u', ' ', trim((string) $this->input('q')));

            $this->merge(['q' => $termino]);
        }

        if ($this->has('activo') && is_string($this->input('activo'))) {
            $valor = mb_strtolower((string) $this->input('activo'));

            if (in_array($valor, ['true', '1'], true)) {
                $this->merge(['activo' => true]);
            } elseif (in_array($valor, ['false', '0'], true)) {
                $this->merge(['activo' => false]);
            }
        }
    }

    public function rules(): array
    {
        return [
            'q' => ['required', 'string', 'min:2', 'max:100'],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:100'],
            'page' => ['sometimes', 'integer', 'min:1'],
            'activo' => ['sometimes', 'boolean'],
        ];
    }

    public function messages(): array
    {
        return [
            'q.required' => 'El término de búsqueda es obligatorio.',
            'q.min' => 'El término de búsqueda debe tener al menos 2 caracteres.',
            'q.max' => 'El término de búsqueda no puede superar los 100 caracteres.',
        ];
    }
}
