<?php

namespace App\Http\Requests\Persona;

use App\Enums\TipoPersona;
use App\Models\Persona;
use App\Support\Normalizer;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdatePersonaRequest extends FormRequest
{
    public function authorize(): bool
    {
        $persona = $this->route('persona');

        return $persona instanceof Persona
            && ($this->user()?->can('update', $persona) ?? false);
    }

    protected function prepareForValidation(): void
    {
        $datos = [];

        if ($this->has('ci')) {
            $datos['ci'] = Normalizer::ci((string) $this->input('ci'));
        }

        if ($this->has('ci_complemento')) {
            $datos['ci_complemento'] = trim((string) ($this->input('ci_complemento') ?? ''));
        }

        if ($datos !== []) {
            $this->merge($datos);
        }
    }

    public function rules(): array
    {
        /** @var Persona|null $persona */
        $persona = $this->route('persona');
        $esPut = $this->isMethod('PUT');
        $requerido = $esPut ? 'required' : 'sometimes';

        $complemento = $this->has('ci_complemento')
            ? (string) $this->input('ci_complemento')
            : (string) ($persona?->ci_complemento ?? '');

        return [
            'ci' => [
                $requerido,
                'string',
                'max:30',
                'regex:/^\d{1,20}$/',
                Rule::unique('personas', 'ci')
                    ->where(fn ($query) => $query->where('ci_complemento', $complemento))
                    ->ignore($persona?->getKey()),
            ],
            'ci_complemento' => ['sometimes', 'nullable', 'string', 'max:10', 'regex:/^[A-Za-z0-9\-]*$/'],
            'nombre' => [$requerido, 'string', 'min:2', 'max:180'],
            'fecha_nacimiento' => ['sometimes', 'nullable', 'date', 'after:1900-01-01', 'before_or_equal:today'],
            'edificio_id' => ['sometimes', 'nullable', 'integer', 'exists:edificios,id'],
            'tipo' => [$requerido, Rule::enum(TipoPersona::class)],
            'puesto' => ['sometimes', 'nullable', 'string', 'max:180'],
            'activo' => ['sometimes', 'boolean'],
        ];
    }

    public function messages(): array
    {
        return [
            'ci.regex' => 'El CI debe contener solo dígitos.',
            'ci.unique' => 'Ya existe una persona con ese CI y complemento.',
            'tipo.enum' => 'El tipo debe ser ITEM o CONTRATO.',
            'edificio_id.exists' => 'El edificio indicado no existe.',
        ];
    }
}
