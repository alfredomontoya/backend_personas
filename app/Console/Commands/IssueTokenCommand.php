<?php

namespace App\Console\Commands;

use App\Models\User;
use App\Services\TokenService;
use Illuminate\Console\Command;
use Throwable;

class IssueTokenCommand extends Command
{
    protected $signature = 'app:issue-token
        {email : Correo del usuario}
        {device_name=cli : Nombre del dispositivo o integración}
        {--ability=* : Abilities solicitadas (se intersectan con las del rol)}
        {--expires= : Vigencia en minutos}';

    protected $description = 'Emite un token Sanctum para un usuario, respetando las abilities de su rol';

    public function handle(TokenService $tokens): int
    {
        $user = User::query()->where('email', $this->argument('email'))->first();

        if (! $user) {
            $this->error('Usuario no encontrado.');

            return self::FAILURE;
        }

        try {
            $result = $tokens->issue(
                $user,
                (string) $this->argument('device_name'),
                array_values((array) $this->option('ability')),
                $this->option('expires') !== null ? (int) $this->option('expires') : null,
            );
        } catch (Throwable $exception) {
            $this->error($exception->getMessage());

            return self::FAILURE;
        }

        $this->newLine();
        $this->warn('Guarde este token ahora. No se mostrará de nuevo y no debe registrarse en logs:');
        $this->line($result['token']);
        $this->newLine();
        $this->line('Usuario: '.$user->email.' ('.$user->role->value.')');
        $this->line('Abilities: '.implode(', ', $result['abilities']));
        $this->line('Expira: '.$result['expires_at']);

        return self::SUCCESS;
    }
}
