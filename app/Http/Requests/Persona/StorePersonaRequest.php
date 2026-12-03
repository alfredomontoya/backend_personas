<?php

namespace App\Http\Requests\Persona;

use App\Enums\TipoPersona;
use App\Models\Persona;
use App\Support\Normalizer;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StorePersonaRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('create', Persona::class) ?? false;
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'ci' => Normalizer::ci((string) $this->input('ci', '')),
            'ci_complemento' => trim((string) ($this->input('ci_complemento') ?? '')),
        ]);
    }

    public function rules(): array
    {
        $complemento = (string) $this->input('ci_complemento', '');

        return [
            'ci' => [
                'required',
                'string',
                'max:30',
                'regex:/^\d{1,20}$/',
                Rule::unique('personas', 'ci')
                    ->where(fn ($query) => $query->where('ci_complemento', $complemento)),
            ],
            'ci_complemento' => ['sometimes', 'nullable', 'string', 'max:10', 'regex:/^[A-Za-z0-9\-]*$/'],
            'nombre' => ['required', 'string', 'min:2', 'max:180'],
            'fecha_nacimiento' => ['nullable', 'date', 'after:1900-01-01', 'before_or_equal:today'],
            'edificio_id' => ['nullable', 'integer', 'exists:edificios,id'],
            'tipo' => ['required', Rule::enum(TipoPersona::class)],
            'puesto' => ['nullable', 'string', 'max:180'],
            'activo' => ['sometimes', 'boolean'],
        ];
    }

    public function messages(): array
    {
        return [
            'ci.required' => 'El CI es obligatorio.',
            'ci.regex' => 'El CI debe contener solo dígitos.',
            'ci.unique' => 'Ya existe una persona con ese CI y complemento.',
            'ci_complemento.regex' => 'El complemento del CI solo admite letras, números y guiones.',
            'nombre.required' => 'El nombre es obligatorio.',
            'tipo.required' => 'El tipo de persona es obligatorio.',
            'tipo.enum' => 'El tipo debe ser ITEM o CONTRATO.',
            'edificio_id.exists' => 'El edificio indicado no existe.',
        ];
    }
}
