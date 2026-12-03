<?php

namespace App\Services;

use App\Models\Persona;
use App\Models\TelegramConsulta;
use App\Support\Normalizer;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Log;
use Throwable;

final class BusquedaPersonaService
{
    /**
     * Busca personas activas priorizando CI exacto, luego nombre completo y
     * finalmente el resto por nombre. Registra la consulta del bot.
     */
    public function buscar(
        string $termino,
        int $perPage,
        ?int $telegramUserId,
        ?int $tokenId,
        ?string $ip
    ): LengthAwarePaginator {
        $resultado = $this->consulta($termino, $perPage, true);

        $this->registrarConsulta($termino, $resultado->total(), $telegramUserId, $tokenId, $ip);

        return $resultado;
    }

    /**
     * Búsqueda combinada para el panel: CI o nombre, sin log de Telegram.
     */
    public function buscarCoincidencias(
        string $termino,
        int $perPage,
        bool $activo = true
    ): LengthAwarePaginator {
        return $this->consulta($termino, $perPage, $activo);
    }

    private function consulta(string $termino, int $perPage, bool $activo): LengthAwarePaginator
    {
        $texto = Normalizer::texto($termino);
        $ci = Normalizer::ci($termino);

        [$esCi, $ciBase, $complemento] = $this->analizarCi($ci);

        $query = Persona::query()
            ->where('activo', $activo)
            ->with('edificio:id,nombre');

        if ($esCi) {
            if ($complemento !== null) {
                $query->where('ci', $ciBase)
                    ->where('ci_complemento', $complemento);
            } else {
                $query->where('ci', 'like', $ciBase.'%');
            }
        } else {
            $tokens = array_values(array_filter(explode(' ', $texto)));

            $query->where(function ($subquery) use ($tokens): void {
                foreach ($tokens as $token) {
                    $subquery->where('nombre_normalizado', 'like', '%'.$token.'%');
                }
            });
        }

        [$caso, $bindings] = $this->ordenRelevancia($esCi, $ciBase, $complemento, $texto);

        return $query
            ->orderByRaw($caso, $bindings)
            ->orderBy('nombre')
            ->orderBy('id')
            ->paginate($perPage)
            ->withQueryString();
    }

    /**
     * @return array{0: string, 1: array<int, string>}
     */
    private function ordenRelevancia(bool $esCi, string $ciBase, ?string $complemento, string $texto): array
    {
        if ($esCi) {
            if ($complemento !== null) {
                return [
                    'CASE WHEN ci = ? AND ci_complemento = ? THEN 0 ELSE 1 END',
                    [$ciBase, $complemento],
                ];
            }

            return ['CASE WHEN ci = ? THEN 0 ELSE 1 END', [$ciBase]];
        }

        return ['CASE WHEN nombre_normalizado = ? THEN 0 ELSE 1 END', [$texto]];
    }

    /**
     * @return array{0: bool, 1: string, 2: string|null}
     */
    private function analizarCi(string $valor): array
    {
        if (preg_match('/^(\d{1,20})(?:[-\s]([A-Za-z0-9]{1,10}))?$/', $valor, $coincidencias) !== 1) {
            return [false, '', null];
        }

        return [true, $coincidencias[1], $coincidencias[2] ?? null];
    }

    private function registrarConsulta(
        string $termino,
        int $resultados,
        ?int $telegramUserId,
        ?int $tokenId,
        ?string $ip
    ): void {
        try {
            TelegramConsulta::create([
                'telegram_user_id' => $telegramUserId,
                'personal_access_token_id' => $tokenId,
                'termino' => mb_substr($termino, 0, 190),
                'resultados' => $resultados,
                'ip' => $ip,
            ]);
        } catch (Throwable $exception) {
            // El log de auditoría no debe impedir la respuesta al bot.
            Log::warning('No se pudo registrar la consulta de Telegram.', [
                'error' => $exception->getMessage(),
            ]);
        }
    }
}
