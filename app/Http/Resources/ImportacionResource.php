<?php

namespace App\Http\Resources;

use App\Enums\EstadoImportacion;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class ImportacionResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'archivo_nombre' => $this->archivo_nombre,
            'archivo_hash' => $this->archivo_hash,
            'estado' => $this->estado instanceof EstadoImportacion ? $this->estado->value : $this->estado,
            'total_filas' => $this->total_filas,
            'insertadas' => $this->insertadas,
            'actualizadas' => $this->actualizadas,
            'con_error' => $this->con_error,
            'duracion_ms' => $this->duracion_ms,
            'mensaje_error' => $this->mensaje_error,
            'resumen' => $this->resumen,
            'usuario' => $this->whenLoaded('user', fn () => $this->user === null ? null : [
                'id' => $this->user->id,
                'name' => $this->user->name,
                'email' => $this->user->email,
            ]),
            'errores' => ImportacionErrorResource::collection($this->whenLoaded('errores')),
            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }
}
