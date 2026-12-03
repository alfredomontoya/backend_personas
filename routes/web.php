<?php

use App\Http\Controllers\DocumentationController;
use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    return view('welcome');
});

// Documentación OpenAPI/Swagger. El controlador aplica el flag API_DOCS_ENABLED
// y, si están configuradas, credenciales HTTP Basic.
Route::get('/docs/api', [DocumentationController::class, 'ui'])->name('docs.ui');
Route::get('/docs/openapi.yaml', [DocumentationController::class, 'spec'])->name('docs.openapi');
