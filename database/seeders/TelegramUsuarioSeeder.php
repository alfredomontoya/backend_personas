<?php

namespace Database\Seeders;

use App\Models\TelegramUsuarioAutorizado;
use Illuminate\Database\Seeder;

class TelegramUsuarioSeeder extends Seeder
{
    public function run(): void
    {
        foreach ([100200300 => 'Operador Telegram 1', 100200301 => 'Operador Telegram 2', 100200302 => 'Supervisor'] as $id => $nombre) {
            TelegramUsuarioAutorizado::firstOrCreate(
                ['telegram_user_id' => $id],
                ['nombre' => $nombre, 'activo' => true]
            );
        }
    }
}
