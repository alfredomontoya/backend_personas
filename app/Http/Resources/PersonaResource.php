<?php

namespace App\Http\Resources;

use App\Enums\TipoPersona;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class PersonaResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'ci' => $this->ci,
            'ci_complemento' => (string) $this->ci_complemento,
            'nombre' => $this->nombre,
            'fecha_nacimiento' => $this->fecha_nacimiento?->toDateString(),
            'tipo' => $this->tipo instanceof TipoPersona ? $this->tipo->value : $this->tipo,
            'puesto' => $this->puesto,
            'activo' => (bool) $this->activo,
            'edificio' => $this->whenLoaded(
                'edificio',
                fn () => $this->edificio ? new EdificioResource($this->edificio) : null
            ),
            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }
}
