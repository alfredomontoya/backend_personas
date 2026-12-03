<?php

namespace App\Support;

use Illuminate\Support\Str;

final class Normalizer
{
    /**
     * Minúsculas, sin tildes y espacios colapsados para búsquedas.
     */
    public static function texto(?string $valor): string
    {
        if ($valor === null || trim($valor) === '') {
            return '';
        }

        return (string) preg_replace('/\s+/u', ' ', Str::lower(Str::ascii(trim($valor))));
    }

    /**
     * Conserva ceros iniciales, guiones y complementos del CI.
     */
    public static function ci(?string $valor): string
    {
        return trim((string) $valor);
    }
}
