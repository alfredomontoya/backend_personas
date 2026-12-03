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
        'total_filas',
        'insertadas',
        'actualizadas',
        'con_error',
        'estado',
        'resumen',
    ];

    protected $casts = [
        'estado' => EstadoImportacion::class,
        'resumen' => 'array',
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
