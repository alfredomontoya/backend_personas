<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $this->call([
            EdificioSeeder::class,
            UsuarioSeeder::class,
            PersonaSeeder::class,
            TelegramUsuarioSeeder::class,
            DemoPersonaSeeder::class,
        ]);
    }
}
