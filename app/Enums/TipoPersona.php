<?php

namespace App\Enums;

enum TipoPersona: string
{
    case Item = 'ITEM';
    case Contrato = 'CONTRATO';

    /** @return list<string> */
    public static function valores(): array
    {
        return array_column(self::cases(), 'value');
    }
}
