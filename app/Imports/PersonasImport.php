<?php

namespace App\Imports;

use Maatwebsite\Excel\Concerns\ToArray;

/**
 * Importador puente para obtener filas crudas de un XLSX.
 *
 * La lectura de encabezados y la validación por fila se hacen en
 * ImportacionService para mantener una única ruta de datos para XLSX y CSV.
 */
final class PersonasImport implements ToArray
{
    public function array(array $array): void
    {
        // Excel::toArray() devuelve las filas; no se requiere acumularlas aquí.
    }
}
