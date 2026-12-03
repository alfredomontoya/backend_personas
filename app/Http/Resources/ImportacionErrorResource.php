<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class ImportacionErrorResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'fila' => $this->fila,
            'columna' => $this->columna,
            'mensaje' => $this->mensaje,
            'datos' => $this->datos,
        ];
    }
}
