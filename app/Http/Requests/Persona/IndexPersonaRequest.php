<?php

namespace App\Http\Requests\Persona;

use App\Enums\TipoPersona;
use App\Models\Persona;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class IndexPersonaRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('viewAny', Persona::class) ?? false;
    }

    protected function prepareForValidation(): void
    {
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
            'ci' => ['sometimes', 'string', 'max:30'],
            'nombre' => ['sometimes', 'string', 'max:180'],
            'edificio_id' => ['sometimes', 'integer', 'exists:edificios,id'],
            'tipo' => ['sometimes', Rule::enum(TipoPersona::class)],
            'activo' => ['sometimes', 'boolean'],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:100'],
            'page' => ['sometimes', 'integer', 'min:1'],
            'sort' => ['sometimes', Rule::in(['nombre', 'ci', 'fecha_nacimiento', 'tipo', 'activo', 'created_at', 'updated_at'])],
            'direction' => ['sometimes', Rule::in(['asc', 'desc'])],
        ];
    }
}
