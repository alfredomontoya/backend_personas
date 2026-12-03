<?php

use App\Http\Controllers\Api\V1\AuditoriaController;
use App\Http\Controllers\Api\V1\AuthController;
use App\Http\Controllers\Api\V1\EdificioController;
use App\Http\Controllers\Api\V1\ImportacionController;
use App\Http\Controllers\Api\V1\NotificacionController;
use App\Http\Controllers\Api\V1\PersonaController;
use App\Http\Controllers\Api\V1\Telegram\PersonaController as TelegramPersonaController;
use Illuminate\Support\Facades\Route;

$health = fn () => response()->json([
    'success' => true,
    'message' => 'API disponible',
    'data' => ['status' => 'ok'],
]);

Route::get('/health', $health)->middleware('throttle:public');

Route::prefix('v1')->group(function () use ($health): void {
    Route::get('/health', $health)->middleware('throttle:public');

    // Emisión de token: única ruta pública con credenciales y rate limit estricto.
    Route::post('/auth/token', [AuthController::class, 'token'])->middleware('throttle:login');

    Route::middleware('auth:sanctum')->group(function (): void {
        Route::get('/auth/me', [AuthController::class, 'me'])->middleware('throttle:admin');
        Route::post('/auth/logout', [AuthController::class, 'logout'])->middleware('throttle:admin');

        // Personas: lectura (admin y consulta).
        Route::middleware(['abilities:personas:read', 'throttle:normal'])->group(function (): void {
            Route::get('/personas/buscar', [PersonaController::class, 'buscar']);
            Route::get('/personas', [PersonaController::class, 'index']);
            Route::get('/personas/{persona}', [PersonaController::class, 'show']);
        });

        // Personas: escritura (solo admin).
        Route::middleware(['abilities:personas:write', 'throttle:admin'])->group(function (): void {
            Route::post('/personas', [PersonaController::class, 'store']);
            Route::put('/personas/{persona}', [PersonaController::class, 'update']);
            Route::patch('/personas/{persona}', [PersonaController::class, 'update']);
            Route::delete('/personas/{persona}', [PersonaController::class, 'destroy']);
        });

        // Edificios: lectura (admin y consulta).
        Route::middleware(['abilities:edificios:read', 'throttle:normal'])->group(function (): void {
            Route::get('/edificios', [EdificioController::class, 'index']);
            Route::get('/edificios/{edificio}', [EdificioController::class, 'show']);
        });

        // Edificios: escritura (solo admin).
        Route::middleware(['abilities:edificios:write', 'throttle:admin'])->group(function (): void {
            Route::post('/edificios', [EdificioController::class, 'store']);
            Route::put('/edificios/{edificio}', [EdificioController::class, 'update']);
            Route::patch('/edificios/{edificio}', [EdificioController::class, 'update']);
            Route::delete('/edificios/{edificio}', [EdificioController::class, 'destroy']);
        });

        // Importaciones masivas: solo administradores con ability explícita.
        Route::middleware(['abilities:import:run', 'throttle:import'])->group(function (): void {
            Route::get('/importaciones', [ImportacionController::class, 'index']);
            Route::post('/importaciones', [ImportacionController::class, 'store']);
            Route::get('/importaciones/{importacion}', [ImportacionController::class, 'show']);
        });

        // Auditoría y notificaciones: solo administradores.
        Route::get('/auditoria', [AuditoriaController::class, 'index'])
            ->middleware(['abilities:auditoria:read', 'throttle:admin']);

        Route::middleware(['abilities:notificaciones:read', 'throttle:admin'])->group(function (): void {
            Route::get('/notificaciones', [NotificacionController::class, 'index']);
            Route::patch('/notificaciones/{notificacion}/leida', [NotificacionController::class, 'marcarLeida']);
        });

        // Búsqueda del bot: token de servicio, usuario Telegram autorizado y rate limit propio.
        Route::middleware([
            'auth:sanctum',
            'abilities:telegram:search',
            'telegram.signature',
            'telegram.allowed',
            'throttle:telegram',
        ])->get('/telegram/personas/buscar', [TelegramPersonaController::class, 'buscar']);
    });
});
