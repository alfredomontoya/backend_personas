<?php

namespace App\Models;

use Database\Factories\EdificioFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Edificio extends Model
{
    /** @use HasFactory<EdificioFactory> */
    use HasFactory, SoftDeletes;

    protected $fillable = ['nombre', 'descripcion', 'activo'];

    protected $casts = [
        'activo' => 'boolean',
    ];

    public function personas(): HasMany
    {
        return $this->hasMany(Persona::class);
    }
}
