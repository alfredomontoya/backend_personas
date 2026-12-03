<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Importacion\IndexImportacionRequest;
use App\Http\Requests\Importacion\ShowImportacionRequest;
use App\Http\Requests\Importacion\StoreImportacionRequest;
use App\Http\Resources\ImportacionResource;
use App\Http\Responses\ApiResponse;
use App\Models\Importacion;
use App\Services\ImportacionService;
use Illuminate\Http\JsonResponse;

class ImportacionController extends Controller
{
    public function __construct(private readonly ImportacionService $importaciones) {}

    public function index(IndexImportacionRequest $request): JsonResponse
    {
        $resultado = $this->importaciones->listar($request->validated());

        return ApiResponse::paginated($resultado, ImportacionResource::class, 'Importaciones encontradas');
    }

    public function store(StoreImportacionRequest $request): JsonResponse
    {
        $importacion = $this->importaciones->crear(
            $request->file('archivo'),
            $request->user(),
        );

        $importacion->load('user:id,name,email');

        return ApiResponse::success(
            new ImportacionResource($importacion),
            'Importación recibida y en cola de procesamiento',
            202,
        );
    }

    public function show(ShowImportacionRequest $request, Importacion $importacion): JsonResponse
    {
        $importacion->load('user:id,name,email');

        $errores = $importacion->errores()
            ->orderBy('fila')
            ->orderBy('id')
            ->paginate(
                (int) ($request->validated('errores_per_page') ?? 50),
                ['*'],
                'errores_page',
            );

        $importacion->setRelation('errores', $errores->getCollection());

        return ApiResponse::success(
            new ImportacionResource($importacion),
            'Detalle de la importación',
            200,
            [
                'meta' => [
                    'errores' => [
                        'current_page' => $errores->currentPage(),
                        'per_page' => $errores->perPage(),
                        'total' => $errores->total(),
                        'last_page' => $errores->lastPage(),
                    ],
                ],
            ],
        );
    }
}
