<?php

namespace App\Enums;

enum EstadoImportacion: string
{
    case Pendiente = 'pendiente';
    case Procesando = 'procesando';
    case Completada = 'completada';
    case Fallida = 'fallida';
}
