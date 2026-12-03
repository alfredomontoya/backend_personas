<?php

namespace App\Http\Requests\Edificio;

use App\Models\Edificio;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateEdificioRequest extends FormRequest
{
    public function authorize(): bool
    {
        $edificio = $this->route('edificio');

        return $edificio instanceof Edificio
            && ($this->user()?->can('update', $edificio) ?? false);
    }

    protected function prepareForValidation(): void
    {
        if ($this->has('nombre')) {
            $this->merge(['nombre' => mb_strtoupper(trim((string) $this->input('nombre')))]);
        }
    }

    public function rules(): array
    {
        /** @var Edificio|null $edificio */
        $edificio = $this->route('edificio');
        $requerido = $this->isMethod('PUT') ? 'required' : 'sometimes';

        return [
            'nombre' => [
                $requerido,
                'string',
                'min:2',
                'max:150',
                Rule::unique('edificios', 'nombre')->ignore($edificio?->getKey()),
            ],
            'descripcion' => ['sometimes', 'nullable', 'string', 'max:255'],
            'activo' => ['sometimes', 'boolean'],
        ];
    }

    public function messages(): array
    {
        return [
            'nombre.unique' => 'Ya existe un edificio con ese nombre.',
        ];
    }
}
