<?php

namespace App\Services;

use App\Enums\TipoNotificacion;
use App\Models\Notificacion;
use App\Models\Persona;
use App\Models\User;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;

final class NotificacionService
{
    /**
     * @param  array<string, mixed>  $filtros
     */
    public function listar(array $filtros): LengthAwarePaginator
    {
        $query = Notificacion::query()->with([
            'user:id,name,email',
            'persona:id,ci,ci_complemento,nombre',
        ]);

        if (! empty($filtros['persona_id'])) {
            $query->where('persona_id', (int) $filtros['persona_id']);
        }

        if (! empty($filtros['tipo'])) {
            $query->where('tipo', $filtros['tipo']);
        }

        if (array_key_exists('leida', $filtros) && $filtros['leida'] !== null && $filtros['leida'] !== '') {
            $query->where('leida', filter_var($filtros['leida'], FILTER_VALIDATE_BOOLEAN));
        }

        if (! empty($filtros['desde'])) {
            $query->whereDate('created_at', '>=', $filtros['desde']);
        }

        if (! empty($filtros['hasta'])) {
            $query->whereDate('created_at', '<=', $filtros['hasta']);
        }

        $sort = $filtros['sort'] ?? 'created_at';
        $sort = in_array($sort, ['created_at', 'leida', 'tipo'], true) ? $sort : 'created_at';
        $direction = ($filtros['direction'] ?? 'desc') === 'asc' ? 'asc' : 'desc';

        return $query->orderBy($sort, $direction)
            ->paginate((int) ($filtros['per_page'] ?? 20))
            ->withQueryString();
    }

    public function marcarLeida(Notificacion $notificacion): Notificacion
    {
        if (! $notificacion->leida) {
            $notificacion->leida = true;
            $notificacion->save();
        }

        return $notificacion->refresh();
    }

    /**
     * @param  array<string, mixed>  $datos
     */
    public function crear(
        Persona $persona,
        TipoNotificacion $tipo,
        string $titulo,
        string $mensaje,
        User $actor,
        array $datos = []
    ): Notificacion {
        return Notificacion::create([
            'persona_id' => $persona->getKey(),
            'user_id' => $actor->getKey(),
            'tipo' => $tipo,
            'titulo' => $titulo,
            'mensaje' => $mensaje,
            'datos' => $datos === [] ? null : $datos,
            'leida' => false,
        ]);
    }

    public function registro(Persona $persona, User $actor): Notificacion
    {
        return $this->crear(
            $persona,
            TipoNotificacion::Registro,
            'Nueva persona registrada',
            "Se registró a {$persona->nombre} (CI {$this->ci($persona)}).",
            $actor,
        );
    }

    /**
     * @param  array<string, mixed>  $datos
     */
    public function edicion(Persona $persona, User $actor, array $datos = []): Notificacion
    {
        return $this->crear(
            $persona,
            TipoNotificacion::Edicion,
            'Persona actualizada',
            "Se actualizó a {$persona->nombre} (CI {$this->ci($persona)}).",
            $actor,
            $datos,
        );
    }

    public function desactivacion(Persona $persona, User $actor): Notificacion
    {
        return $this->crear(
            $persona,
            TipoNotificacion::Desactivacion,
            'Persona desactivada',
            "Se desactivó a {$persona->nombre} (CI {$this->ci($persona)}).",
            $actor,
        );
    }

    public function eliminacion(Persona $persona, User $actor): Notificacion
    {
        return $this->crear(
            $persona,
            TipoNotificacion::Eliminacion,
            'Persona eliminada',
            "Se eliminó a {$persona->nombre} (CI {$this->ci($persona)}).",
            $actor,
        );
    }

    private function ci(Persona $persona): string
    {
        return $persona->ci.($persona->ci_complemento !== '' ? '-'.$persona->ci_complemento : '');
    }
}
