<?php

namespace App\Services;

use App\Models\Edificio;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;

final class EdificioService
{
    private const SORTABLE = ['nombre', 'activo', 'created_at', 'updated_at'];

    /**
     * @param  array<string, mixed>  $filtros
     */
    public function listar(array $filtros): LengthAwarePaginator
    {
        $query = Edificio::query()->withCount('personas');

        if (! empty($filtros['nombre'])) {
            $query->where('nombre', 'like', '%'.$filtros['nombre'].'%');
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
    public function crear(array $datos): Edificio
    {
        return Edificio::create($datos);
    }

    /**
     * @param  array<string, mixed>  $datos
     */
    public function actualizar(Edificio $edificio, array $datos): Edificio
    {
        $edificio->fill($datos)->save();

        return $edificio->refresh();
    }

    public function eliminar(Edificio $edificio): void
    {
        $edificio->delete();
    }
}
