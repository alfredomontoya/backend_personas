<?php

namespace Database\Seeders;

use App\Enums\TipoPersona;
use App\Models\Edificio;
use App\Models\Persona;
use Illuminate\Database\Seeder;

class PersonaSeeder extends Seeder
{
    public function run(): void
    {
        $central = Edificio::where('nombre', 'EDIFICIO CENTRAL')->value('id');

        Persona::firstOrCreate(
            ['ci' => '4725253', 'ci_complemento' => ''],
            [
                'nombre' => 'ALFREDO MONTOYA CALDERON',
                'fecha_nacimiento' => '1980-05-12',
                'edificio_id' => $central,
                'tipo' => TipoPersona::Item,
                'puesto' => 'TECNICO',
                'activo' => true,
            ]
        );

        Persona::firstOrCreate(
            ['ci' => '0012345', 'ci_complemento' => '1A'],
            [
                'nombre' => 'JOSÉ ÁLVAREZ MÉNDEZ',
                'fecha_nacimiento' => '1990-11-02',
                'edificio_id' => $central,
                'tipo' => TipoPersona::Contrato,
                'puesto' => 'ANALISTA',
                'activo' => true,
            ]
        );

        Persona::firstOrCreate(
            ['ci' => '0099999', 'ci_complemento' => ''],
            [
                'nombre' => 'MARÍA ÑUÑEZ ESPINOZA',
                'edificio_id' => $central,
                'tipo' => TipoPersona::Item,
                'puesto' => 'AUDITOR',
                'activo' => false,
            ]
        );

        Persona::factory()->count(25)->create();
    }
}
