<?php

use App\Http\Middleware\EnsureTelegramUserAllowed;
use App\Http\Middleware\ForceJsonResponse;
use App\Http\Middleware\SecurityHeaders;
use App\Http\Middleware\VerifyTelegramSignature;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Exceptions\ThrottleRequestsException;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Laravel\Sanctum\Http\Middleware\CheckAbilities;
use Laravel\Sanctum\Http\Middleware\CheckForAnyAbility;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\HttpKernel\Exception\MethodNotAllowedHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->api(prepend: [
            ForceJsonResponse::class,
            SecurityHeaders::class,
        ]);

        $middleware->alias([
            'abilities' => CheckAbilities::class,
            'ability' => CheckForAnyAbility::class,
            'telegram.allowed' => EnsureTelegramUserAllowed::class,
            'telegram.signature' => VerifyTelegramSignature::class,
        ]);

        $middleware->trustProxies(
            at: env('TRUSTED_PROXIES') ? explode(',', (string) env('TRUSTED_PROXIES')) : null,
            headers: Request::HEADER_X_FORWARDED_FOR
                | Request::HEADER_X_FORWARDED_HOST
                | Request::HEADER_X_FORWARDED_PORT
                | Request::HEADER_X_FORWARDED_PROTO,
        );
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $esApi = fn (Request $request): bool => $request->is('api/*') || $request->expectsJson();

        $exceptions->render(function (AuthenticationException $exception, Request $request) use ($esApi) {
            if (! $esApi($request)) {
                return null;
            }

            return response()->json([
                'success' => false,
                'message' => 'No autenticado.',
                'errors' => ['auth' => [$exception->getMessage() ?: 'Token ausente, inválido o expirado.']],
            ], 401);
        });

        $exceptions->render(function (AuthorizationException $exception, Request $request) use ($esApi) {
            if (! $esApi($request)) {
                return null;
            }

            return response()->json([
                'success' => false,
                'message' => 'No tiene permiso para realizar esta acción.',
                'errors' => ['authorization' => [$exception->getMessage() ?: 'Permiso insuficiente.']],
            ], 403);
        });

        // Laravel convierte AuthorizationException en AccessDeniedHttpException
        // antes de resolver los callbacks de render.
        $exceptions->render(function (AccessDeniedHttpException $exception, Request $request) use ($esApi) {
            if (! $esApi($request)) {
                return null;
            }

            return response()->json([
                'success' => false,
                'message' => 'No tiene permiso para realizar esta acción.',
                'errors' => ['authorization' => [$exception->getMessage() ?: 'Permiso insuficiente.']],
            ], 403);
        });

        $exceptions->render(function (ValidationException $exception, Request $request) use ($esApi) {
            if (! $esApi($request)) {
                return null;
            }

            return response()->json([
                'success' => false,
                'message' => 'Los datos enviados no son válidos.',
                'errors' => $exception->errors(),
            ], 422);
        });

        $exceptions->render(function (ThrottleRequestsException $exception, Request $request) use ($esApi) {
            if (! $esApi($request)) {
                return null;
            }

            $headers = $exception->getHeaders();

            return response()->json([
                'success' => false,
                'message' => 'Demasiadas solicitudes. Intente nuevamente más tarde.',
                'retry_after' => isset($headers['Retry-After']) ? (int) $headers['Retry-After'] : null,
            ], 429, $headers);
        });

        $exceptions->render(function (ModelNotFoundException $exception, Request $request) use ($esApi) {
            if (! $esApi($request)) {
                return null;
            }

            return response()->json([
                'success' => false,
                'message' => 'Recurso no encontrado.',
            ], 404);
        });

        $exceptions->render(function (NotFoundHttpException $exception, Request $request) use ($esApi) {
            if (! $esApi($request)) {
                return null;
            }

            return response()->json([
                'success' => false,
                'message' => 'Recurso no encontrado.',
            ], 404);
        });

        $exceptions->render(function (MethodNotAllowedHttpException $exception, Request $request) use ($esApi) {
            if (! $esApi($request)) {
                return null;
            }

            return response()->json([
                'success' => false,
                'message' => 'Método HTTP no permitido para esta ruta.',
            ], 405);
        });
    })->create();
