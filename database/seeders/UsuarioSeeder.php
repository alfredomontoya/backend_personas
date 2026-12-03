<?php

namespace Database\Seeders;

use App\Enums\Rol;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;

class UsuarioSeeder extends Seeder
{
    public function run(): void
    {
        $adminPassword = env('ADMIN_INITIAL_PASSWORD');
        $consultaPassword = env('CONSULTA_INITIAL_PASSWORD');

        if (! $adminPassword || ! $consultaPassword) {
            throw new \RuntimeException(
                'Defina ADMIN_INITIAL_PASSWORD y CONSULTA_INITIAL_PASSWORD en .env antes de sembrar usuarios.'
            );
        }

        // El administrador puede registrar, editar y consultar notificaciones.
        $this->crearUsuario('admin@local', 'Administrador', Rol::Admin, $adminPassword);

        // El usuario normal únicamente puede buscar/leer.
        $this->crearUsuario('usuario@local', 'Usuario consulta', Rol::Consulta, $consultaPassword);

        // Identidad de servicio para el bot: solo tokens, contraseña inutilizable.
        $this->crearUsuario('bot-telegram@local', 'Bot Telegram', Rol::Service, Str::password(48));
    }

    private function crearUsuario(string $email, string $name, Rol $rol, string $password): void
    {
        $usuario = User::firstOrNew(['email' => $email]);

        if (! $usuario->exists) {
            $usuario->password = $password; // El cast 'hashed' la almacena hasheada.
        }

        $usuario->fill([
            'name' => $name,
            'role' => $rol,
            'activo' => true,
        ])->save();
    }
}
