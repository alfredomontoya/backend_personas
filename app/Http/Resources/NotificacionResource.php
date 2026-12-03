<?php

namespace App\Http\Resources;

use App\Enums\TipoNotificacion;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class NotificacionResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'persona_id' => $this->persona_id,
            'tipo' => $this->tipo instanceof TipoNotificacion ? $this->tipo->value : $this->tipo,
            'titulo' => $this->titulo,
            'mensaje' => $this->mensaje,
            'datos' => $this->datos,
            'leida' => (bool) $this->leida,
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
