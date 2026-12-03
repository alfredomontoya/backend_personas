<?php

use App\Http\Controllers\Api\V1\AuthController;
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
    });
});
