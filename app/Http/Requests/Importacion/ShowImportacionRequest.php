<?php

namespace App\Http\Requests\Importacion;

use Illuminate\Foundation\Http\FormRequest;

class ShowImportacionRequest extends FormRequest
{
    public function authorize(): bool
    {
        return (bool) $this->user()?->tokenCan('import:run');
    }

    public function rules(): array
    {
        return [
            'errores_per_page' => ['sometimes', 'integer', 'min:1', 'max:100'],
            'errores_page' => ['sometimes', 'integer', 'min:1'],
        ];
    }
}
