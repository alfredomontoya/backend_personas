<?php

namespace App\Models;

use App\Enums\TipoNotificacion;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Notificacion extends Model
{
    protected $table = 'notificaciones';

    protected $fillable = [
        'persona_id',
        'user_id',
        'tipo',
        'titulo',
        'mensaje',
        'datos',
        'leida',
    ];

    protected $casts = [
        'tipo' => TipoNotificacion::class,
        'datos' => 'array',
        'leida' => 'boolean',
    ];

    public function persona(): BelongsTo
    {
        return $this->belongsTo(Persona::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
