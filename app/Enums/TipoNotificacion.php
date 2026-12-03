<?php

namespace App\Enums;

enum TipoNotificacion: string
{
    case Registro = 'registro';
    case Edicion = 'edicion';
    case Desactivacion = 'desactivacion';
    case Eliminacion = 'eliminacion';
}
