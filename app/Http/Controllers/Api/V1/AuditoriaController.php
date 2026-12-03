<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Auditoria\IndexAuditoriaRequest;
use App\Http\Resources\AuditoriaPersonaResource;
use App\Http\Responses\ApiResponse;
use App\Services\AuditoriaService;
use Illuminate\Http\JsonResponse;

class AuditoriaController extends Controller
{
    public function __construct(private readonly AuditoriaService $auditoria) {}

    public function index(IndexAuditoriaRequest $request): JsonResponse
    {
        $resultado = $this->auditoria->listar($request->validated());

        return ApiResponse::paginated($resultado, AuditoriaPersonaResource::class, 'Auditoría obtenida correctamente.');
    }
}
