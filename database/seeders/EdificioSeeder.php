<?php

namespace Database\Seeders;

use App\Models\Edificio;
use Illuminate\Database\Seeder;

class EdificioSeeder extends Seeder
{
    public function run(): void
    {
        foreach (['EDIFICIO CENTRAL', 'EDIFICIO NORTE', 'EDIFICIO SUR'] as $nombre) {
            Edificio::firstOrCreate(['nombre' => $nombre], ['activo' => true]);
        }
    }
}
