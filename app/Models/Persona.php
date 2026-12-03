<?php

namespace App\Models;

use App\Enums\TipoPersona;
use Database\Factories\PersonaFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Persona extends Model
{
    /** @use HasFactory<PersonaFactory> */
    use HasFactory, SoftDeletes;

    protected $fillable = [
        'ci',
        'ci_complemento',
        'nombre',
        'nombre_normalizado',
        'fecha_nacimiento',
        'edificio_id',
        'tipo',
        'puesto',
        'activo',
    ];

    protected $casts = [
        'fecha_nacimiento' => 'date',
        'tipo' => TipoPersona::class,
        'activo' => 'boolean',
    ];

    public function edificio(): BelongsTo
    {
        return $this->belongsTo(Edificio::class);
    }

    public function auditorias(): HasMany
    {
        return $this->hasMany(AuditoriaPersona::class);
    }

    public function notificaciones(): HasMany
    {
        return $this->hasMany(Notificacion::class);
    }
}
