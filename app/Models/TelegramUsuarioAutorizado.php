<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class TelegramUsuarioAutorizado extends Model
{
    protected $table = 'telegram_usuarios_autorizados';

    protected $fillable = ['telegram_user_id', 'nombre', 'activo'];

    protected $casts = [
        'telegram_user_id' => 'integer',
        'activo' => 'boolean',
    ];
}
