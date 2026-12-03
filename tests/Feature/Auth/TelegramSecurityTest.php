<?php

namespace Tests\Feature\Auth;

use App\Enums\Rol;
use App\Models\TelegramUsuarioAutorizado;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

class TelegramSecurityTest extends TestCase
{
    use RefreshDatabase;

    private function tokenBot(): string
    {
        $bot = User::factory()->create(['role' => Rol::Service, 'activo' => true]);

        return $bot->createToken('bot', ['telegram:search'])->plainTextToken;
    }

    private function registrarRutaTelegram(): void
    {
        Route::middleware(['auth:sanctum', 'telegram.allowed'])
            ->get('/api/v1/__test/telegram', fn () => response()->json([
                'ok' => true,
                'telegram_user_id' => request()->attributes->get('telegram_user_id'),
            ]));
    }

    public function test_un_usuario_telegram_autorizado_puede_consultar(): void
    {
        $this->registrarRutaTelegram();
        TelegramUsuarioAutorizado::create(['telegram_user_id' => 100200300, 'activo' => true]);

        $this->withToken($this->tokenBot())
            ->withHeader('X-Telegram-User-Id', '100200300')
            ->getJson('/api/v1/__test/telegram')
            ->assertOk()
            ->assertJsonPath('telegram_user_id', 100200300);
    }

    public function test_un_usuario_telegram_no_autorizado_recibe_403(): void
    {
        $this->registrarRutaTelegram();

        $this->withToken($this->tokenBot())
            ->withHeader('X-Telegram-User-Id', '999999999')
            ->getJson('/api/v1/__test/telegram')
            ->assertStatus(403);
    }

    public function test_falta_la_cabecera_de_usuario_telegram(): void
    {
        $this->registrarRutaTelegram();

        $this->withToken($this->tokenBot())
            ->getJson('/api/v1/__test/telegram')
            ->assertStatus(403);
    }

    public function test_un_token_sin_ability_de_telegram_no_puede_consultar(): void
    {
        $this->registrarRutaTelegram();
        TelegramUsuarioAutorizado::create(['telegram_user_id' => 100200300, 'activo' => true]);
        $usuario = User::factory()->create(['role' => Rol::Consulta, 'activo' => true]);
        $token = $usuario->createToken('test', ['personas:read']);

        $this->withToken($token->plainTextToken)
            ->withHeader('X-Telegram-User-Id', '100200300')
            ->getJson('/api/v1/__test/telegram')
            ->assertStatus(403);
    }

    public function test_la_allowlist_configurada_restringe_el_acceso(): void
    {
        config(['telegram.allowed_user_ids' => [100200300]]);
        $this->registrarRutaTelegram();
        TelegramUsuarioAutorizado::create(['telegram_user_id' => 100200301, 'activo' => true]);

        $this->withToken($this->tokenBot())
            ->withHeader('X-Telegram-User-Id', '100200301')
            ->getJson('/api/v1/__test/telegram')
            ->assertStatus(403);
    }

    private function registrarRutaFirmada(): void
    {
        Route::middleware(['telegram.signature'])
            ->post('/api/v1/__test/firma', fn () => response()->json(['ok' => true]));
    }

    public function test_una_firma_hmac_valida_es_aceptada(): void
    {
        config([
            'telegram.signature_enabled' => true,
            'telegram.secret' => 'secreto-de-prueba',
        ]);
        $this->registrarRutaFirmada();

        $timestamp = (string) now()->timestamp;
        $body = '{"demo":true}';
        $signature = hash_hmac('sha256', $timestamp.'.'.$body, 'secreto-de-prueba');

        $this->call('POST', '/api/v1/__test/firma', [], [], [], [
            'HTTP_ACCEPT' => 'application/json',
            'CONTENT_TYPE' => 'application/json',
            'HTTP_X_TELEGRAM_TIMESTAMP' => $timestamp,
            'HTTP_X_TELEGRAM_SIGNATURE' => $signature,
        ], $body)->assertOk();
    }

    public function test_una_firma_hmac_invalida_recibe_401(): void
    {
        config([
            'telegram.signature_enabled' => true,
            'telegram.secret' => 'secreto-de-prueba',
        ]);
        $this->registrarRutaFirmada();

        $timestamp = (string) now()->timestamp;

        $this->call('POST', '/api/v1/__test/firma', [], [], [], [
            'HTTP_ACCEPT' => 'application/json',
            'CONTENT_TYPE' => 'application/json',
            'HTTP_X_TELEGRAM_TIMESTAMP' => $timestamp,
            'HTTP_X_TELEGRAM_SIGNATURE' => 'firma-falsa',
        ], '{"demo":true}')->assertStatus(401);
    }

    public function test_una_firma_hmac_expirada_recibe_401(): void
    {
        config([
            'telegram.signature_enabled' => true,
            'telegram.secret' => 'secreto-de-prueba',
            'telegram.signature_tolerance' => 300,
        ]);
        $this->registrarRutaFirmada();

        $timestamp = (string) now()->subHour()->timestamp;
        $signature = hash_hmac('sha256', $timestamp.'.', 'secreto-de-prueba');

        $this->call('POST', '/api/v1/__test/firma', [], [], [], [
            'HTTP_ACCEPT' => 'application/json',
            'HTTP_X_TELEGRAM_TIMESTAMP' => $timestamp,
            'HTTP_X_TELEGRAM_SIGNATURE' => $signature,
        ], '')->assertStatus(401);
    }
}
