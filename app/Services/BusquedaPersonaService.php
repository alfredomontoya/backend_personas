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
     * finalmente el resto por nombre. Usa una sola consulta de datos.
     */
    public function buscar(
        string $termino,
        int $perPage,
        ?int $telegramUserId,
        ?int $tokenId,
        ?string $ip
    ): LengthAwarePaginator {
        $texto = Normalizer::texto($termino);
        $ci = Normalizer::ci($termino);

        [$esCi, $ciBase, $complemento] = $this->analizarCi($ci);

        $query = Persona::query()
            ->where('activo', true)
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

        $caso = 'CASE';
        $bindings = [];

        if ($esCi) {
            $caso .= ' WHEN ci = ?';
            $bindings[] = $ciBase;

            if ($complemento !== null) {
                $caso .= ' AND ci_complemento = ?';
                $bindings[] = $complemento;
            }

            $caso .= ' THEN 0';
        }

        if ($texto !== '') {
            $caso .= ' WHEN nombre_normalizado = ? THEN 1';
            $bindings[] = $texto;
        }

        $caso .= ' ELSE 2 END';

        $resultado = $query
            ->orderByRaw($caso, $bindings)
            ->orderBy('nombre')
            ->paginate($perPage)
            ->withQueryString();

        $this->registrarConsulta($termino, $resultado->total(), $telegramUserId, $tokenId, $ip);

        return $resultado;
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
