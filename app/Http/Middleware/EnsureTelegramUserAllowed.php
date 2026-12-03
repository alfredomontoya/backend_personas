<?php

namespace App\Http\Middleware;

use App\Models\TelegramUsuarioAutorizado;
use Closure;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

final class EnsureTelegramUserAllowed
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if (! $user || ! $user->tokenCan('telegram:search')) {
            throw new AuthorizationException('Token sin permiso para consultas de Telegram.');
        }

        $header = (string) config('telegram.user_id_header', 'X-Telegram-User-Id');
        $telegramId = $request->header($header);

        if ($telegramId === null || $telegramId === '' || ! ctype_digit((string) $telegramId)) {
            throw new AuthorizationException("Falta la cabecera {$header} con un ID de Telegram válido.");
        }

        $telegramId = (int) $telegramId;
        $allowedInConfig = config('telegram.allowed_user_ids', []);

        if ($allowedInConfig !== [] && ! in_array($telegramId, $allowedInConfig, true)) {
            throw new AuthorizationException('Usuario de Telegram no autorizado.');
        }

        $autorizado = TelegramUsuarioAutorizado::query()
            ->where('telegram_user_id', $telegramId)
            ->where('activo', true)
            ->exists();

        if (! $autorizado) {
            throw new AuthorizationException('Usuario de Telegram no autorizado.');
        }

        // Disponible para logging de consultas en el servicio de búsqueda.
        $request->attributes->set('telegram_user_id', $telegramId);

        return $next($request);
    }
}
