<?php

namespace App\Services;

use App\Enums\EstadoImportacion;
use App\Enums\TipoPersona;
use App\Imports\PersonasImport;
use App\Jobs\ProcesarImportacion;
use App\Models\Edificio;
use App\Models\Importacion;
use App\Models\ImportacionError;
use App\Models\Persona;
use App\Models\User;
use App\Support\Normalizer;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Maatwebsite\Excel\Facades\Excel;
use PhpOffice\PhpSpreadsheet\Shared\Date as ExcelDate;
use Throwable;

final class ImportacionService
{
    private const COLUMNAS_OBLIGATORIAS = ['ci', 'nombre', 'tipo'];

    private const ALIAS_COLUMNAS = [
        'ci' => ['ci', 'carnet', 'carnet_identidad', 'cedula', 'documento', 'documento_identidad'],
        'ci_complemento' => ['ci_complemento', 'complemento', 'complemento_ci', 'extension', 'extencion'],
        'nombre' => ['nombre', 'nombres', 'nombre_completo'],
        'tipo' => ['tipo', 'tipo_persona'],
        'edificio_id' => ['edificio_id', 'id_edificio'],
        'edificio' => ['edificio', 'edificio_nombre', 'nombre_edificio'],
        'puesto' => ['puesto', 'cargo'],
        'fecha_nacimiento' => ['fecha_nacimiento', 'fecha_de_nacimiento', 'fecha_nac', 'nacimiento'],
        'activo' => ['activo', 'estado'],
    ];

    /**
     * @param  array<string, mixed>  $filtros
     */
    public function listar(array $filtros): LengthAwarePaginator
    {
        $query = Importacion::query()->with('user:id,name,email');

        if (! empty($filtros['estado'])) {
            $query->where('estado', $filtros['estado']);
        }

        return $query->orderByDesc('id')
            ->paginate((int) ($filtros['per_page'] ?? 15))
            ->withQueryString();
    }

    public function crear(UploadedFile $archivo, User $actor): Importacion
    {
        $hash = (string) hash_file('sha256', (string) $archivo->getRealPath());

        $duplicada = Importacion::query()
            ->where('user_id', $actor->id)
            ->where('archivo_hash', $hash)
            ->whereIn('estado', [
                EstadoImportacion::Pendiente->value,
                EstadoImportacion::Procesando->value,
                EstadoImportacion::Completada->value,
            ])
            ->exists();

        if ($duplicada) {
            throw ValidationException::withMessages([
                'archivo' => 'Este archivo ya fue importado. Modifíquelo o consulte la importación existente.',
            ]);
        }

        $extension = strtolower($archivo->getClientOriginalExtension()) ?: 'csv';
        $ruta = 'importaciones/'.Str::uuid()->toString().'.'.$extension;

        Storage::disk('local')->put($ruta, (string) file_get_contents((string) $archivo->getRealPath()));

        try {
            $importacion = Importacion::create([
                'user_id' => $actor->id,
                'archivo_nombre' => mb_substr($archivo->getClientOriginalName(), 0, 255),
                'archivo_hash' => $hash,
                'archivo_path' => $ruta,
                'estado' => EstadoImportacion::Pendiente,
            ]);
        } catch (Throwable $exception) {
            Storage::disk('local')->delete($ruta);

            throw $exception;
        }

        ProcesarImportacion::dispatch($importacion->id);

        return $importacion;
    }

    public function procesar(Importacion $importacion): void
    {
        if ($importacion->estado === EstadoImportacion::Completada) {
            return;
        }

        $importacion->update([
            'estado' => EstadoImportacion::Procesando,
            'total_filas' => 0,
            'insertadas' => 0,
            'actualizadas' => 0,
            'con_error' => 0,
            'duracion_ms' => null,
            'mensaje_error' => null,
            'resumen' => null,
        ]);

        $importacion->errores()->delete();

        $inicio = hrtime(true);

        try {
            [$filas, $columnas] = $this->leerArchivo($importacion);
        } catch (ValidationException $exception) {
            $this->marcarFallida($importacion, $this->mensajeValidacion($exception), $inicio);

            return;
        } catch (Throwable $exception) {
            Log::error('No se pudo leer el archivo de importación.', [
                'importacion_id' => $importacion->id,
                'error' => $exception->getMessage(),
            ]);

            $this->marcarFallida($importacion, 'No se pudo leer el archivo: '.$exception->getMessage(), $inicio);

            return;
        }

        $mapaEdificios = $this->mapaEdificios();
        $vistos = [];
        $total = 0;
        $insertadas = 0;
        $actualizadas = 0;
        $conError = 0;
        $vacias = 0;

        foreach (array_slice($filas, 1) as $indice => $filaCruda) {
            $numeroFila = $indice + 2;

            if ($this->filaVacia($filaCruda)) {
                $vacias++;

                continue;
            }

            $total++;

            try {
                $datos = $this->normalizarFila($filaCruda, $columnas);

                $this->validarFila($datos);

                $clave = $datos['ci'].'|'.$datos['ci_complemento'];

                if (isset($vistos[$clave])) {
                    throw ValidationException::withMessages([
                        'ci' => 'CI duplicado dentro del archivo (ya aparece en la fila '.$vistos[$clave].').',
                    ]);
                }

                $vistos[$clave] = $numeroFila;

                $datos['edificio_id'] = $this->resolverEdificio($datos, $mapaEdificios);

                $resultado = $this->guardarPersona($datos);

                $resultado ? $insertadas++ : $actualizadas++;
            } catch (ValidationException $exception) {
                $conError++;

                foreach ($exception->errors() as $columna => $mensajes) {
                    foreach ($mensajes as $mensaje) {
                        $this->registrarError($importacion, $numeroFila, (string) $columna, $mensaje, $filaCruda);
                    }
                }
            }
        }

        $duracion = (int) round((hrtime(true) - $inicio) / 1_000_000);

        $importacion->update([
            'estado' => EstadoImportacion::Completada,
            'total_filas' => $total,
            'insertadas' => $insertadas,
            'actualizadas' => $actualizadas,
            'con_error' => $conError,
            'duracion_ms' => $duracion,
            'resumen' => [
                'columnas_detectadas' => array_keys($columnas),
                'filas_vacias' => $vacias,
                'filas_con_error' => $conError,
                'errores_registrados' => $importacion->errores()->count(),
            ],
        ]);
    }

    /**
     * @return array{0: list<array<int, mixed>>, 1: array<string, int>}
     */
    private function leerArchivo(Importacion $importacion): array
    {
        $ruta = (string) $importacion->archivo_path;

        if ($ruta === '' || ! Storage::disk('local')->exists($ruta)) {
            throw ValidationException::withMessages([
                'archivo' => 'El archivo de la importación no existe o fue eliminado.',
            ]);
        }

        $rutaAbsoluta = Storage::disk('local')->path($ruta);
        $extension = strtolower(pathinfo($rutaAbsoluta, PATHINFO_EXTENSION));

        $filas = $extension === 'xlsx'
            ? $this->leerXlsx($rutaAbsoluta)
            : $this->leerCsv($rutaAbsoluta);

        if ($filas === []) {
            throw ValidationException::withMessages([
                'archivo' => 'El archivo está vacío o no contiene filas legibles.',
            ]);
        }

        [$columnas, $faltantes] = $this->mapearColumnas($filas[0]);

        if ($faltantes !== []) {
            throw ValidationException::withMessages([
                'columnas' => 'Faltan columnas obligatorias: '.implode(', ', $faltantes).'.',
            ]);
        }

        return [$filas, $columnas];
    }

    /**
     * @return list<array<int, mixed>>
     */
    private function leerXlsx(string $ruta): array
    {
        $hojas = Excel::toArray(new PersonasImport, $ruta);

        return array_values($hojas[0] ?? []);
    }

    /**
     * @return list<array<int, mixed>>
     */
    private function leerCsv(string $ruta): array
    {
        $contenido = (string) file_get_contents($ruta);

        if (! mb_check_encoding($contenido, 'UTF-8')) {
            $origen = mb_detect_encoding($contenido, ['Windows-1252', 'ISO-8859-1', 'UTF-8'], true) ?: 'Windows-1252';
            $contenido = mb_convert_encoding($contenido, 'UTF-8', $origen);
        }

        $contenido = preg_replace('/^\xEF\xBB\xBF/', '', $contenido) ?? $contenido;

        $primeraLinea = strtok($contenido, "\n") ?: '';
        $delimitador = substr_count($primeraLinea, ';') > substr_count($primeraLinea, ',') ? ';' : ',';

        $stream = fopen('php://temp', 'r+');

        if ($stream === false) {
            throw ValidationException::withMessages(['archivo' => 'No se pudo abrir el CSV.']);
        }

        fwrite($stream, $contenido);
        rewind($stream);

        $filas = [];

        while (($fila = fgetcsv($stream, 0, $delimitador, '"', '')) !== false) {
            if ($fila === [null]) {
                continue;
            }

            $filas[] = array_map(
                fn ($valor) => is_string($valor) ? trim($valor) : $valor,
                $fila,
            );
        }

        fclose($stream);

        return $filas;
    }

    /**
     * @param  array<int, mixed>  $encabezados
     * @return array{0: array<string, int>, 1: list<string>}
     */
    private function mapearColumnas(array $encabezados): array
    {
        $mapa = [];

        foreach ($encabezados as $indice => $encabezado) {
            $clave = $this->normalizarEncabezado((string) $encabezado);
            $canonica = $this->columnaCanonica($clave);

            if ($canonica !== null && ! array_key_exists($canonica, $mapa)) {
                $mapa[$canonica] = (int) $indice;
            }
        }

        $faltantes = array_values(array_diff(self::COLUMNAS_OBLIGATORIAS, array_keys($mapa)));

        return [$mapa, $faltantes];
    }

    private function normalizarEncabezado(string $encabezado): string
    {
        $texto = Str::ascii(Str::lower(trim($encabezado)));

        return trim((string) preg_replace('/[^a-z0-9]+/', '_', $texto), '_');
    }

    private function columnaCanonica(string $clave): ?string
    {
        foreach (self::ALIAS_COLUMNAS as $canonica => $alias) {
            if (in_array($clave, $alias, true)) {
                return $canonica;
            }
        }

        return null;
    }

    /**
     * @param  array<int, mixed>  $fila
     * @param  array<string, int>  $columnas
     * @return array<string, mixed>
     */
    private function normalizarFila(array $fila, array $columnas): array
    {
        $datos = [];

        foreach ($columnas as $campo => $indice) {
            $datos[$campo] = $fila[$indice] ?? null;
        }

        $datos['ci'] = $this->normalizarCi($datos['ci'] ?? '');
        $datos['ci_complemento'] = mb_strtoupper(trim((string) ($datos['ci_complemento'] ?? '')));
        $datos['nombre'] = trim((string) preg_replace('/\s+/u', ' ', (string) ($datos['nombre'] ?? '')));
        $datos['tipo'] = mb_strtoupper(trim((string) ($datos['tipo'] ?? '')));
        $datos['puesto'] = trim((string) ($datos['puesto'] ?? '')) ?: null;
        $datos['fecha_nacimiento'] = $this->normalizarFecha($datos['fecha_nacimiento'] ?? null);
        $datos['activo'] = $this->normalizarBooleano($datos['activo'] ?? null);

        return $datos;
    }

    private function normalizarCi(mixed $valor): string
    {
        if (is_int($valor)) {
            return (string) $valor;
        }

        if (is_float($valor)) {
            return (string) (int) $valor;
        }

        $texto = trim((string) $valor);

        if (preg_match('/^\d+\.0+$/', $texto) === 1) {
            return (string) (int) $texto;
        }

        return $texto;
    }

    private function normalizarFecha(mixed $valor): ?string
    {
        if ($valor === null || $valor === '') {
            return null;
        }

        if (is_numeric($valor) && (float) $valor > 0) {
            try {
                return Carbon::instance(ExcelDate::excelToDateTimeObject((float) $valor))->format('Y-m-d');
            } catch (Throwable) {
                return (string) $valor;
            }
        }

        $texto = trim((string) $valor);

        foreach (['d/m/Y', 'd-m-Y', 'Y/m/d', 'Y-m-d'] as $formato) {
            try {
                $fecha = Carbon::createFromFormat($formato, $texto);
            } catch (Throwable) {
                continue;
            }

            if ($fecha->format($formato) === $texto) {
                return $fecha->format('Y-m-d');
            }
        }

        return $texto;
    }

    private function normalizarBooleano(mixed $valor): bool
    {
        if ($valor === null || $valor === '') {
            return true;
        }

        if (is_bool($valor)) {
            return $valor;
        }

        $texto = Normalizer::texto((string) $valor);

        return in_array($texto, ['0', 'false', 'no', 'inactivo', 'inactiva'], true) === false;
    }

    /**
     * @param  array<string, mixed>  $datos
     */
    private function validarFila(array $datos): void
    {
        $validator = validator($datos, [
            'ci' => ['required', 'string', 'max:30', 'regex:/^\d{1,20}$/'],
            'ci_complemento' => ['nullable', 'string', 'max:10', 'regex:/^[A-Za-z0-9\-]*$/'],
            'nombre' => ['required', 'string', 'min:2', 'max:180'],
            'fecha_nacimiento' => ['nullable', 'date', 'after:1900-01-01', 'before_or_equal:today'],
            'tipo' => ['required', Rule::enum(TipoPersona::class)],
            'puesto' => ['nullable', 'string', 'max:180'],
            'activo' => ['sometimes', 'boolean'],
        ], [
            'ci.required' => 'El CI es obligatorio.',
            'ci.regex' => 'El CI debe contener solo dígitos.',
            'nombre.required' => 'El nombre es obligatorio.',
            'nombre.min' => 'El nombre debe tener al menos 2 caracteres.',
            'tipo.required' => 'El tipo de persona es obligatorio.',
            'tipo.enum' => 'El tipo debe ser ITEM o CONTRATO.',
            'fecha_nacimiento.date' => 'La fecha de nacimiento no es válida.',
        ]);

        if ($validator->fails()) {
            throw new ValidationException($validator);
        }
    }

    /**
     * @param  array<string, mixed>  $datos
     * @param  array{por_id: array<int, int>, por_nombre: array<string, int>}  $mapa
     */
    private function resolverEdificio(array $datos, array $mapa): ?int
    {
        $id = $datos['edificio_id'] ?? null;
        $nombre = trim((string) ($datos['edificio'] ?? ''));

        if ($id !== null && $id !== '') {
            if (is_numeric($id) && isset($mapa['por_id'][(int) $id])) {
                return (int) $id;
            }

            // Si la columna "edificio_id" trae un nombre, se intenta resolver igualmente.
            if ($nombre === '') {
                $nombre = (string) $id;
            }
        }

        if ($nombre !== '') {
            $clave = Normalizer::texto($nombre);

            if (isset($mapa['por_nombre'][$clave])) {
                return $mapa['por_nombre'][$clave];
            }

            throw ValidationException::withMessages([
                'edificio' => "El edificio \"{$nombre}\" no existe.",
            ]);
        }

        return null;
    }

    /**
     * @return array{por_id: array<int, int>, por_nombre: array<string, int>}
     */
    private function mapaEdificios(): array
    {
        $porId = [];
        $porNombre = [];

        foreach (Edificio::query()->get(['id', 'nombre']) as $edificio) {
            $porId[$edificio->id] = $edificio->id;
            $porNombre[Normalizer::texto($edificio->nombre)] = $edificio->id;
        }

        return ['por_id' => $porId, 'por_nombre' => $porNombre];
    }

    /**
     * Devuelve true si insertó, false si actualizó.
     *
     * @param  array<string, mixed>  $datos
     */
    private function guardarPersona(array $datos): bool
    {
        return DB::transaction(function () use ($datos): bool {
            $persona = Persona::withTrashed()
                ->where('ci', $datos['ci'])
                ->where('ci_complemento', $datos['ci_complemento'])
                ->first();

            if ($persona === null) {
                Persona::create($datos);

                return true;
            }

            if ($persona->trashed()) {
                $persona->restore();
            }

            $persona->fill($datos)->save();

            return false;
        });
    }

    /**
     * @param  array<int, mixed>  $fila
     */
    private function filaVacia(array $fila): bool
    {
        foreach ($fila as $valor) {
            if ($valor !== null && trim((string) $valor) !== '') {
                return false;
            }
        }

        return true;
    }

    /**
     * @param  array<int, mixed>  $datos
     */
    private function registrarError(
        Importacion $importacion,
        int $fila,
        string $columna,
        string $mensaje,
        array $datos
    ): void {
        ImportacionError::create([
            'importacion_id' => $importacion->id,
            'fila' => $fila,
            'columna' => mb_substr($columna, 0, 80),
            'mensaje' => mb_substr($mensaje, 0, 255),
            'datos' => $datos,
        ]);
    }

    private function mensajeValidacion(ValidationException $exception): string
    {
        $mensajes = $exception->errors();

        foreach ($mensajes as $lista) {
            $primero = $lista[0] ?? null;

            if (is_string($primero) && $primero !== '') {
                return $primero;
            }
        }

        return 'El archivo de importación no es válido.';
    }

    private function marcarFallida(Importacion $importacion, string $mensaje, int $inicio): void
    {
        $duracion = (int) round((hrtime(true) - $inicio) / 1_000_000);

        $importacion->update([
            'estado' => EstadoImportacion::Fallida,
            'duracion_ms' => $duracion,
            'mensaje_error' => mb_substr($mensaje, 0, 255),
        ]);

        ImportacionError::create([
            'importacion_id' => $importacion->id,
            'fila' => 1,
            'columna' => 'archivo',
            'mensaje' => mb_substr($mensaje, 0, 255),
            'datos' => null,
        ]);
    }
}
