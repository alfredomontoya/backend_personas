<?php

namespace App\Observers;

use App\Models\Persona;
use App\Support\Normalizer;

final class PersonaObserver
{
    public function saving(Persona $persona): void
    {
        $persona->ci = Normalizer::ci($persona->ci);
        $persona->ci_complemento = $persona->ci_complemento ?? '';
        $persona->nombre_normalizado = Normalizer::texto($persona->nombre);
    }
}
