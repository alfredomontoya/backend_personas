<?php

namespace App\Http\Controllers\Api\V1\Telegram;

use App\Http\Controllers\Controller;
use App\Http\Requests\Telegram\BuscarPersonaRequest;
use App\Http\Resources\PersonaBusquedaResource;
use App\Services\BusquedaPersonaService;
use Illuminate\Http\JsonResponse;

class PersonaController extends Controller
{
    public function buscar(BuscarPersonaRequest $request, BusquedaPersonaService $busqueda): JsonResponse
    {
        $datos = $request->validated();

        $resultado = $busqueda->buscar(
            (string) $datos['q'],
            (int) ($datos['per_page'] ?? 10),
            $request->attributes->get('telegram_user_id'),
            $request->user()?->currentAccessToken()?->getKey(),
            $request->ip(),
        );

        $total = $resultado->total();

        return response()->json([
            'success' => true,
            'message' => $total > 0 ? 'Coincidencias encontradas' : 'No se encontraron coincidencias',
            'total' => $total,
            'data' => PersonaBusquedaResource::collection($resultado->items()),
            'pagination' => [
                'current_page' => $resultado->currentPage(),
                'last_page' => $resultado->lastPage(),
                'per_page' => $resultado->perPage(),
            ],
        ]);
    }
}
