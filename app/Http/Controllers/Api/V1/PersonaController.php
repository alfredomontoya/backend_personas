<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Persona\BuscarPersonaRequest;
use App\Http\Requests\Persona\IndexPersonaRequest;
use App\Http\Requests\Persona\StorePersonaRequest;
use App\Http\Requests\Persona\UpdatePersonaRequest;
use App\Http\Resources\PersonaResource;
use App\Http\Responses\ApiResponse;
use App\Models\Persona;
use App\Services\BusquedaPersonaService;
use App\Services\PersonaService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

class PersonaController extends Controller
{
    public function __construct(private readonly PersonaService $personas) {}

    public function index(IndexPersonaRequest $request): JsonResponse
    {
        $resultado = $this->personas->listar($request->validated());

        return ApiResponse::paginated($resultado, PersonaResource::class, 'Personas obtenidas correctamente.');
    }

    public function buscar(BuscarPersonaRequest $request, BusquedaPersonaService $busqueda): JsonResponse
    {
        $datos = $request->validated();

        $resultado = $busqueda->buscarCoincidencias(
            (string) $datos['q'],
            (int) ($datos['per_page'] ?? 15),
            (bool) ($datos['activo'] ?? true),
        );

        $mensaje = $resultado->total() > 0
            ? 'Coincidencias encontradas.'
            : 'No se encontraron coincidencias.';

        return ApiResponse::paginated($resultado, PersonaResource::class, $mensaje);
    }

    public function show(Persona $persona): JsonResponse
    {
        $this->authorize('view', $persona);

        $persona->load('edificio:id,nombre');

        return ApiResponse::success(new PersonaResource($persona), 'Persona obtenida correctamente.');
    }

    public function store(StorePersonaRequest $request): JsonResponse
    {
        $persona = $this->personas->crear($request->validated(), $request->user(), $request);

        $persona->load('edificio:id,nombre');

        return ApiResponse::success(new PersonaResource($persona), 'Persona registrada correctamente.', 201);
    }

    public function update(UpdatePersonaRequest $request, Persona $persona): JsonResponse
    {
        $datos = $request->validated();

        if ($request->isMethod('PUT')) {
            $datos += ['fecha_nacimiento' => null, 'edificio_id' => null, 'puesto' => null];
        }

        $persona = $this->personas->actualizar($persona, $datos, $request->user(), $request);

        $persona->load('edificio:id,nombre');

        return ApiResponse::success(new PersonaResource($persona), 'Persona actualizada correctamente.');
    }

    public function destroy(Request $request, Persona $persona): Response
    {
        $this->authorize('delete', $persona);

        $this->personas->eliminar($persona, $request->user(), $request);

        return response()->noContent();
    }
}
