<?php

use Illuminate\Support\Facades\Route;

Route::get('/health', function () {
    return response()->json([
        'success' => true,
        'message' => 'API disponible',
        'data' => ['status' => 'ok'],
    ]);
})->middleware('throttle:public');
