<?php

namespace App\Http\Requests\Importacion;

use Illuminate\Foundation\Http\FormRequest;

class StoreImportacionRequest extends FormRequest
{
    public function authorize(): bool
    {
        return (bool) $this->user()?->tokenCan('import:run');
    }

    public function rules(): array
    {
        return [
            'archivo' => ['required', 'file', 'max:10240', 'mimes:xlsx,csv,txt', 'extensions:xlsx,csv,txt'],
        ];
    }

    public function messages(): array
    {
        return [
            'archivo.required' => 'Debe adjuntar un archivo XLSX o CSV.',
            'archivo.file' => 'El archivo adjunto no es válido.',
            'archivo.max' => 'El archivo no puede superar los 10 MB.',
            'archivo.mimes' => 'El archivo debe ser XLSX, CSV o TXT.',
        ];
    }
}
