<?php

namespace App\Jobs;

use App\Enums\EstadoImportacion;
use App\Models\Importacion;
use App\Services\ImportacionService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Str;
use Throwable;

class ProcesarImportacion implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public int $timeout = 300;

    /** @var list<int> */
    public array $backoff = [10, 60];

    public function __construct(public int $importacionId) {}

    public function handle(ImportacionService $importacionService): void
    {
        $importacion = Importacion::query()->find($this->importacionId);

        if ($importacion === null) {
            return;
        }

        $importacionService->procesar($importacion);
    }

    public function failed(?Throwable $exception): void
    {
        $importacion = Importacion::query()->find($this->importacionId);

        if ($importacion === null || $importacion->estado === EstadoImportacion::Completada) {
            return;
        }

        $importacion->update([
            'estado' => EstadoImportacion::Fallida,
            'mensaje_error' => Str::limit($exception?->getMessage() ?? 'La importación falló.', 250),
        ]);
    }
}
