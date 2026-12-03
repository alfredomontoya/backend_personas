<?php

namespace App\Services;

use App\Enums\AccionAuditoria;
use App\Enums\TipoPersona;
use App\Models\Persona;
use App\Models\User;
use App\Support\Normalizer;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class PersonaService
{
    private const SORTABLE = [
        'nombre',
        'ci',
        'fecha_nacimiento',
        'tipo',
        'activo',
        'created_at',
        'updated_at',
    ];

    public function __construct(
        private readonly AuditoriaService $auditoria,
        private readonly NotificacionService $notificaciones,
    ) {}

    /**
     * @param  array<string, mixed>  $filtros
     */
    public function listar(array $filtros): LengthAwarePaginator
    {
        $query = Persona::query()->with('edificio:id,nombre');

        if (! empty($filtros['ci'])) {
            $query->where('ci', 'like', Normalizer::ci((string) $filtros['ci']).'%');
        }

        if (! empty($filtros['nombre'])) {
            $termino = Normalizer::texto((string) $filtros['nombre']);

            foreach (explode(' ', $termino) as $token) {
                if ($token !== '') {
                    $query->where('nombre_normalizado', 'like', '%'.$token.'%');
                }
            }
        }

        if (! empty($filtros['edificio_id'])) {
            $query->where('edificio_id', (int) $filtros['edificio_id']);
        }

        if (! empty($filtros['tipo'])) {
            $query->where('tipo', $filtros['tipo']);
        }

        if (array_key_exists('activo', $filtros) && $filtros['activo'] !== null && $filtros['activo'] !== '') {
            $query->where('activo', filter_var($filtros['activo'], FILTER_VALIDATE_BOOLEAN));
        }

        $sort = $filtros['sort'] ?? 'nombre';
        $sort = in_array($sort, self::SORTABLE, true) ? $sort : 'nombre';
        $direction = ($filtros['direction'] ?? 'asc') === 'desc' ? 'desc' : 'asc';

        $query->orderBy($sort, $direction);

        return $query->paginate((int) ($filtros['per_page'] ?? 15))->withQueryString();
    }

    /**
     * @param  array<string, mixed>  $datos
     */
    public function crear(array $datos, User $actor, Request $request): Persona
    {
        try {
            return DB::transaction(function () use ($datos, $actor, $request): Persona {
                $persona = Persona::create($datos);

                $this->auditoria->registrar(
                    $persona,
                    AccionAuditoria::Creado,
                    null,
                    $this->snapshot($persona),
                    $actor,
                    $request,
                );

                $this->notificaciones->registro($persona, $actor);

                return $persona;
            });
        } catch (QueryException $exception) {
            throw $this->traducirDuplicado($exception);
        }
    }

    /**
     * @param  array<string, mixed>  $datos
     */
    public function actualizar(Persona $persona, array $datos, User $actor, Request $request): Persona
    {
        try {
            return DB::transaction(function () use ($persona, $datos, $actor, $request): Persona {
                $anteriores = $this->snapshot($persona);

                $persona->fill($datos)->save();
                $persona->refresh();

                $nuevos = $this->snapshot($persona);

                if ($anteriores === $nuevos) {
                    return $persona;
                }

                $accion = $anteriores['activo'] === true && $nuevos['activo'] === false
                    ? AccionAuditoria::Desactivado
                    : AccionAuditoria::Actualizado;

                $this->auditoria->registrar($persona, $accion, $anteriores, $nuevos, $actor, $request);

                $cambios = $this->diff($anteriores, $nuevos);

                if ($accion === AccionAuditoria::Desactivado) {
                    $this->notificaciones->desactivacion($persona, $actor);
                } else {
                    $this->notificaciones->edicion($persona, $actor, ['cambios' => $cambios]);
                }

                return $persona;
            });
        } catch (QueryException $exception) {
            throw $this->traducirDuplicado($exception);
        }
    }

    public function eliminar(Persona $persona, User $actor, Request $request): void
    {
        DB::transaction(function () use ($persona, $actor, $request): void {
            $anteriores = $this->snapshot($persona);

            $persona->activo = false;
            $persona->save();
            $persona->delete();

            $this->auditoria->registrar(
                $persona,
                AccionAuditoria::Eliminado,
                $anteriores,
                $this->snapshot($persona),
                $actor,
                $request,
            );

            $this->notificaciones->eliminacion($persona, $actor);
        });
    }

    /**
     * @return array<string, mixed>
     */
    private function snapshot(Persona $persona): array
    {
        return [
            'ci' => $persona->ci,
            'ci_complemento' => (string) $persona->ci_complemento,
            'nombre' => $persona->nombre,
            'fecha_nacimiento' => $persona->fecha_nacimiento?->toDateString(),
            'edificio_id' => $persona->edificio_id,
            'tipo' => $persona->tipo instanceof TipoPersona ? $persona->tipo->value : $persona->tipo,
            'puesto' => $persona->puesto,
            'activo' => (bool) $persona->activo,
        ];
    }

    /**
     * @param  array<string, mixed>  $anteriores
     * @param  array<string, mixed>  $nuevos
     * @return array<string, array{anterior: mixed, nuevo: mixed}>
     */
    private function diff(array $anteriores, array $nuevos): array
    {
        $cambios = [];

        foreach ($nuevos as $campo => $valor) {
            if (($anteriores[$campo] ?? null) !== $valor) {
                $cambios[$campo] = [
                    'anterior' => $anteriores[$campo] ?? null,
                    'nuevo' => $valor,
                ];
            }
        }

        return $cambios;
    }

    private function traducirDuplicado(QueryException $exception): ValidationException
    {
        if ((string) $exception->getCode() === '23000') {
            return ValidationException::withMessages([
                'ci' => ['Ya existe una persona con ese CI y complemento.'],
            ]);
        }

        throw $exception;
    }
}
