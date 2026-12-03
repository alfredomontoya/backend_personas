<?php

namespace App\Http\Resources;

use App\Enums\AccionAuditoria;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class AuditoriaPersonaResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'persona_id' => $this->persona_id,
            'accion' => $this->accion instanceof AccionAuditoria ? $this->accion->value : $this->accion,
            'valores_anteriores' => $this->valores_anteriores,
            'valores_nuevos' => $this->valores_nuevos,
            'ip' => $this->ip,
            'user_agent' => $this->user_agent,
            'created_at' => $this->created_at?->toIso8601String(),
            'user' => $this->whenLoaded('user', fn () => $this->user ? [
                'id' => $this->user->id,
                'name' => $this->user->name,
                'email' => $this->user->email,
            ] : null),
            'persona' => $this->whenLoaded('persona', fn () => $this->persona ? [
                'id' => $this->persona->id,
                'ci' => $this->persona->ci,
                'ci_complemento' => (string) $this->persona->ci_complemento,
                'nombre' => $this->persona->nombre,
            ] : null),
        ];
    }
}
