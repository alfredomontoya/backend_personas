<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Laravel\Sanctum\PersonalAccessToken;

class TelegramConsulta extends Model
{
    public $timestamps = false;

    protected $fillable = [
        'telegram_user_id',
        'personal_access_token_id',
        'termino',
        'resultados',
        'ip',
    ];

    protected $casts = [
        'telegram_user_id' => 'integer',
        'resultados' => 'integer',
        'created_at' => 'datetime',
    ];

    public function token(): BelongsTo
    {
        return $this->belongsTo(PersonalAccessToken::class);
    }
}
