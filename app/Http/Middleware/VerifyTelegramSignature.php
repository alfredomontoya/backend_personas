<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

final class VerifyTelegramSignature
{
    public function handle(Request $request, Closure $next): Response
    {
        if (! config('telegram.signature_enabled')) {
            return $next($request);
        }

        $secret = (string) config('telegram.secret');

        if ($secret === '') {
            throw new AuthenticationException('La firma de Telegram está habilitada pero no hay secreto configurado.');
        }

        $timestamp = (string) $request->header('X-Telegram-Timestamp');
        $signature = (string) $request->header('X-Telegram-Signature');

        if ($timestamp === '' || ! ctype_digit($timestamp) || $signature === '') {
            throw new AuthenticationException('Firma de Telegram ausente o inválida.');
        }

        $tolerance = (int) config('telegram.signature_tolerance', 300);

        if (abs(now()->timestamp - (int) $timestamp) > $tolerance) {
            throw new AuthenticationException('La firma de Telegram expiró.');
        }

        $expected = hash_hmac('sha256', $timestamp.'.'.$request->getContent(), $secret);

        if (! hash_equals($expected, $signature)) {
            throw new AuthenticationException('Firma de Telegram inválida.');
        }

        return $next($request);
    }
}
