<?php

namespace App\Enums;

enum Rol: string
{
    case Admin = 'admin';
    case Consulta = 'consulta';
    case Service = 'service';

    /**
     * Abilities mínimas que se otorgan a los tokens de este rol.
     *
     * @return list<string>
     */
    public function abilities(): array
    {
        return match ($this) {
            self::Admin => [
                'personas:read',
                'personas:write',
                'edificios:read',
                'edificios:write',
                'notificaciones:read',
                'auditoria:read',
                'import:run',
            ],
            self::Consulta => ['personas:read', 'edificios:read'],
            self::Service => ['telegram:search'],
        };
    }

    public function esAdmin(): bool
    {
        return $this === self::Admin;
    }
}
