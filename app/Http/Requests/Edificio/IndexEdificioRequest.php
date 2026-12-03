<?php

namespace App\Http\Requests\Edificio;

use App\Models\Edificio;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class IndexEdificioRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('viewAny', Edificio::class) ?? false;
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
            'nombre' => ['sometimes', 'string', 'max:150'],
            'activo' => ['sometimes', 'boolean'],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:100'],
            'page' => ['sometimes', 'integer', 'min:1'],
            'sort' => ['sometimes', Rule::in(['nombre', 'activo', 'created_at', 'updated_at'])],
            'direction' => ['sometimes', Rule::in(['asc', 'desc'])],
        ];
    }
}
