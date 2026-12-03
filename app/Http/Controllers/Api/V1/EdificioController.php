<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Edificio\IndexEdificioRequest;
use App\Http\Requests\Edificio\StoreEdificioRequest;
use App\Http\Requests\Edificio\UpdateEdificioRequest;
use App\Http\Resources\EdificioResource;
use App\Http\Responses\ApiResponse;
use App\Models\Edificio;
use App\Services\EdificioService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Response;

class EdificioController extends Controller
{
    public function __construct(private readonly EdificioService $edificios) {}

    public function index(IndexEdificioRequest $request): JsonResponse
    {
        $resultado = $this->edificios->listar($request->validated());

        return ApiResponse::paginated($resultado, EdificioResource::class, 'Edificios obtenidos correctamente.');
    }

    public function show(Edificio $edificio): JsonResponse
    {
        $this->authorize('view', $edificio);

        $edificio->loadCount('personas');

        return ApiResponse::success(new EdificioResource($edificio), 'Edificio obtenido correctamente.');
    }

    public function store(StoreEdificioRequest $request): JsonResponse
    {
        $edificio = $this->edificios->crear($request->validated());

        return ApiResponse::success(new EdificioResource($edificio), 'Edificio registrado correctamente.', 201);
    }

    public function update(UpdateEdificioRequest $request, Edificio $edificio): JsonResponse
    {
        $edificio = $this->edificios->actualizar($edificio, $request->validated());

        return ApiResponse::success(new EdificioResource($edificio), 'Edificio actualizado correctamente.');
    }

    public function destroy(Edificio $edificio): Response
    {
        $this->authorize('delete', $edificio);

        $this->edificios->eliminar($edificio);

        return response()->noContent();
    }
}
