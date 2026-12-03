<?php

namespace App\Http\Requests\Telegram;

use Illuminate\Foundation\Http\FormRequest;

class BuscarPersonaRequest extends FormRequest
{
    public function authorize(): bool
    {
        return (bool) $this->user()?->tokenCan('telegram:search');
    }

    protected function prepareForValidation(): void
    {
        if (! $this->has('q')) {
            return;
        }

        $termino = preg_replace('/\s+/u', ' ', trim((string) $this->input('q')));

        $this->merge(['q' => $termino]);
    }

    public function rules(): array
    {
        return [
            'q' => ['required', 'string', 'min:2', 'max:100'],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:10'],
            'page' => ['sometimes', 'integer', 'min:1'],
        ];
    }

    public function messages(): array
    {
        return [
            'q.required' => 'El término de búsqueda es obligatorio.',
            'q.min' => 'El término de búsqueda debe tener al menos 2 caracteres.',
            'q.max' => 'El término de búsqueda no puede superar los 100 caracteres.',
            'per_page.max' => 'El máximo de resultados por página es 10.',
        ];
    }
}
