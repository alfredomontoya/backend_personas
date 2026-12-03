<?php

namespace App\Http\Resources;

use App\Enums\TipoPersona;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class PersonaBusquedaResource extends JsonResource
{
    /**
     * Contrato del bot: sin fecha de nacimiento ni datos internos.
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'ci' => $this->ci,
            'nombre' => $this->nombre,
            'edificio' => $this->whenLoaded(
                'edificio',
                fn () => $this->edificio?->nombre
            ),
            'tipo' => $this->tipo instanceof TipoPersona ? $this->tipo->value : $this->tipo,
            'puesto' => $this->puesto,
        ];
    }
}
