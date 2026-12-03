<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ImportacionError extends Model
{
    protected $table = 'importacion_errores';

    protected $fillable = [
        'importacion_id',
        'fila',
        'columna',
        'mensaje',
        'datos',
    ];

    protected $casts = [
        'fila' => 'integer',
        'datos' => 'array',
    ];

    public function importacion(): BelongsTo
    {
        return $this->belongsTo(Importacion::class);
    }
}
