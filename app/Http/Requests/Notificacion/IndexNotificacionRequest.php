<?php

namespace App\Http\Requests\Notificacion;

use App\Enums\TipoNotificacion;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class IndexNotificacionRequest extends FormRequest
{
    public function authorize(): bool
    {
        return (bool) $this->user()?->tokenCan('notificaciones:read');
    }

    protected function prepareForValidation(): void
    {
        if ($this->has('leida') && is_string($this->input('leida'))) {
            $valor = mb_strtolower((string) $this->input('leida'));

            if (in_array($valor, ['true', '1'], true)) {
                $this->merge(['leida' => true]);
            } elseif (in_array($valor, ['false', '0'], true)) {
                $this->merge(['leida' => false]);
            }
        }
    }

    public function rules(): array
    {
        return [
            'persona_id' => ['sometimes', 'integer', 'exists:personas,id'],
            'tipo' => ['sometimes', Rule::enum(TipoNotificacion::class)],
            'leida' => ['sometimes', 'boolean'],
            'desde' => ['sometimes', 'date'],
            'hasta' => ['sometimes', 'date', 'after_or_equal:desde'],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:100'],
            'page' => ['sometimes', 'integer', 'min:1'],
            'sort' => ['sometimes', Rule::in(['created_at', 'leida', 'tipo'])],
            'direction' => ['sometimes', Rule::in(['asc', 'desc'])],
        ];
    }
}
