<?php

namespace App\Http\Requests\Auditoria;

use App\Enums\AccionAuditoria;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class IndexAuditoriaRequest extends FormRequest
{
    public function authorize(): bool
    {
        return (bool) $this->user()?->tokenCan('auditoria:read');
    }

    public function rules(): array
    {
        return [
            'persona_id' => ['sometimes', 'integer', 'exists:personas,id'],
            'user_id' => ['sometimes', 'integer', 'exists:users,id'],
            'accion' => ['sometimes', Rule::enum(AccionAuditoria::class)],
            'desde' => ['sometimes', 'date'],
            'hasta' => ['sometimes', 'date', 'after_or_equal:desde'],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:100'],
            'page' => ['sometimes', 'integer', 'min:1'],
            'sort' => ['sometimes', Rule::in(['created_at', 'accion'])],
            'direction' => ['sometimes', Rule::in(['asc', 'desc'])],
        ];
    }
}
