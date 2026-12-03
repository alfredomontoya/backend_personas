<?php

namespace App\Models;

use App\Enums\EstadoImportacion;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Importacion extends Model
{
    protected $table = 'importaciones';

    protected $fillable = [
        'user_id',
        'archivo_nombre',
        'archivo_hash',
        'archivo_path',
        'total_filas',
        'insertadas',
        'actualizadas',
        'con_error',
        'duracion_ms',
        'mensaje_error',
        'estado',
        'resumen',
    ];

    protected $casts = [
        'estado' => EstadoImportacion::class,
        'resumen' => 'array',
        'total_filas' => 'integer',
        'insertadas' => 'integer',
        'actualizadas' => 'integer',
        'con_error' => 'integer',
        'duracion_ms' => 'integer',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function errores(): HasMany
    {
        return $this->hasMany(ImportacionError::class);
    }
}
