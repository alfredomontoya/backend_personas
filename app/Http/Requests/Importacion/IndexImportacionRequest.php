<?php

namespace App\Http\Requests\Importacion;

use App\Enums\EstadoImportacion;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class IndexImportacionRequest extends FormRequest
{
    public function authorize(): bool
    {
        return (bool) $this->user()?->tokenCan('import:run');
    }

    public function rules(): array
    {
        return [
            'estado' => ['sometimes', 'nullable', Rule::enum(EstadoImportacion::class)],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:100'],
            'page' => ['sometimes', 'integer', 'min:1'],
        ];
    }
}
