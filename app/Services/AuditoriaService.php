<?php

namespace App\Services;

use App\Enums\AccionAuditoria;
use App\Models\AuditoriaPersona;
use App\Models\Persona;
use App\Models\User;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Http\Request;

final class AuditoriaService
{
    /**
     * @param  array<string, mixed>  $filtros
     */
    public function listar(array $filtros): LengthAwarePaginator
    {
        $query = AuditoriaPersona::query()->with([
            'user:id,name,email',
            'persona:id,ci,ci_complemento,nombre',
        ]);

        if (! empty($filtros['persona_id'])) {
            $query->where('persona_id', (int) $filtros['persona_id']);
        }

        if (! empty($filtros['user_id'])) {
            $query->where('user_id', (int) $filtros['user_id']);
        }

        if (! empty($filtros['accion'])) {
            $query->where('accion', $filtros['accion']);
        }

        if (! empty($filtros['desde'])) {
            $query->whereDate('created_at', '>=', $filtros['desde']);
        }

        if (! empty($filtros['hasta'])) {
            $query->whereDate('created_at', '<=', $filtros['hasta']);
        }

        $sort = $filtros['sort'] ?? 'created_at';
        $sort = in_array($sort, ['created_at', 'accion'], true) ? $sort : 'created_at';
        $direction = ($filtros['direction'] ?? 'desc') === 'asc' ? 'asc' : 'desc';

        return $query->orderBy($sort, $direction)
            ->paginate((int) ($filtros['per_page'] ?? 20))
            ->withQueryString();
    }

    /**
     * @param  array<string, mixed>|null  $anteriores
     * @param  array<string, mixed>|null  $nuevos
     */
    public function registrar(
        Persona $persona,
        AccionAuditoria $accion,
        ?array $anteriores,
        ?array $nuevos,
        User $actor,
        Request $request
    ): AuditoriaPersona {
        return AuditoriaPersona::create([
            'persona_id' => $persona->getKey(),
            'user_id' => $actor->getKey(),
            'accion' => $accion,
            'valores_anteriores' => $anteriores,
            'valores_nuevos' => $nuevos,
            'ip' => $request->ip(),
            'user_agent' => mb_substr((string) $request->userAgent(), 0, 255),
        ]);
    }
}
