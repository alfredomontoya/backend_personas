<?php

namespace App\Enums;

enum AccionAuditoria: string
{
    case Creado = 'creado';
    case Actualizado = 'actualizado';
    case Desactivado = 'desactivado';
    case Eliminado = 'eliminado';
    case Restaurado = 'restaurado';
}
