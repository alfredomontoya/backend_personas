<?php

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Command;
use Laravel\Sanctum\PersonalAccessToken;

class RevokeTokenCommand extends Command
{
    protected $signature = 'app:revoke-token
        {email? : Correo del usuario}
        {--id= : ID exacto del token a revocar}
        {--all : Revoca todos los tokens del usuario indicado}';

    protected $description = 'Revoca uno o todos los tokens de un usuario';

    public function handle(): int
    {
        $id = $this->option('id');
        $email = $this->argument('email');

        if ($id !== null) {
            $token = PersonalAccessToken::query()->find($id);

            if (! $token) {
                $this->error('Token no encontrado.');

                return self::FAILURE;
            }

            if ($email !== null) {
                $user = User::query()->where('email', $email)->first();

                if (! $user || (int) $token->tokenable_id !== (int) $user->id) {
                    $this->error('El token no pertenece al usuario indicado.');

                    return self::FAILURE;
                }
            }

            $token->delete();
            $this->info('Token revocado.');

            return self::SUCCESS;
        }

        if ($email !== null && $this->option('all')) {
            $user = User::query()->where('email', $email)->first();

            if (! $user) {
                $this->error('Usuario no encontrado.');

                return self::FAILURE;
            }

            $deleted = $user->tokens()->delete();
            $this->info("Tokens revocados: {$deleted}");

            return self::SUCCESS;
        }

        $this->error('Indique --id= o use --all junto al correo del usuario.');

        return self::FAILURE;
    }
}
