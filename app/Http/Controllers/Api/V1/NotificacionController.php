<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Notificacion\IndexNotificacionRequest;
use App\Http\Resources\NotificacionResource;
use App\Http\Responses\ApiResponse;
use App\Models\Notificacion;
use App\Services\NotificacionService;
use Illuminate\Http\JsonResponse;

class NotificacionController extends Controller
{
    public function __construct(private readonly NotificacionService $notificaciones) {}

    public function index(IndexNotificacionRequest $request): JsonResponse
    {
        $resultado = $this->notificaciones->listar($request->validated());

        return ApiResponse::paginated($resultado, NotificacionResource::class, 'Notificaciones obtenidas correctamente.');
    }

    public function marcarLeida(Notificacion $notificacion): JsonResponse
    {
        $notificacion = $this->notificaciones->marcarLeida($notificacion);

        $notificacion->load(['user:id,name,email', 'persona:id,ci,ci_complemento,nombre']);

        return ApiResponse::success(new NotificacionResource($notificacion), 'Notificación marcada como leída.');
    }
}
