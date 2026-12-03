<?php

namespace App\Http\Requests\Edificio;

use App\Models\Edificio;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreEdificioRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('create', Edificio::class) ?? false;
    }

    protected function prepareForValidation(): void
    {
        if ($this->has('nombre')) {
            $this->merge(['nombre' => mb_strtoupper(trim((string) $this->input('nombre')))]);
        }
    }

    public function rules(): array
    {
        return [
            'nombre' => ['required', 'string', 'min:2', 'max:150', Rule::unique('edificios', 'nombre')],
            'descripcion' => ['sometimes', 'nullable', 'string', 'max:255'],
            'activo' => ['sometimes', 'boolean'],
        ];
    }

    public function messages(): array
    {
        return [
            'nombre.required' => 'El nombre del edificio es obligatorio.',
            'nombre.unique' => 'Ya existe un edificio con ese nombre.',
        ];
    }
}
