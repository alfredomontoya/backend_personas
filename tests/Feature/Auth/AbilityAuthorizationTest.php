<?php

namespace Tests\Feature\Auth;

use App\Enums\Rol;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

class AbilityAuthorizationTest extends TestCase
{
    use RefreshDatabase;

    private function usuario(Rol $rol): User
    {
        return User::factory()->create(['role' => $rol, 'activo' => true]);
    }

    private function registrarRutaProtegida(string $ability): void
    {
        Route::middleware(['auth:sanctum', "abilities:{$ability}"])
            ->get("/api/v1/__test/{$ability}", fn () => response()->json(['ok' => true]));
    }

    public function test_sin_token_devuelve_401(): void
    {
        $this->registrarRutaProtegida('notificaciones:read');

        $this->getJson('/api/v1/__test/notificaciones:read')->assertStatus(401);
    }

    public function test_el_administrador_accede_a_notificaciones(): void
    {
        $this->registrarRutaProtegida('notificaciones:read');
        $token = $this->usuario(Rol::Admin)->createToken('test', ['notificaciones:read']);

        $this->withToken($token->plainTextToken)
            ->getJson('/api/v1/__test/notificaciones:read')
            ->assertOk()
            ->assertJsonPath('ok', true);
    }

    public function test_el_usuario_normal_no_accede_a_notificaciones(): void
    {
        $this->registrarRutaProtegida('notificaciones:read');
        $token = $this->usuario(Rol::Consulta)->createToken('test', ['personas:read']);

        $this->withToken($token->plainTextToken)
            ->getJson('/api/v1/__test/notificaciones:read')
            ->assertStatus(403)
            ->assertJsonPath('success', false);
    }

    public function test_el_usuario_normal_no_puede_escribir_personas(): void
    {
        $this->registrarRutaProtegida('personas:write');
        $token = $this->usuario(Rol::Consulta)->createToken('test', ['personas:read', 'edificios:read']);

        $this->withToken($token->plainTextToken)
            ->getJson('/api/v1/__test/personas:write')
            ->assertStatus(403);
    }

    public function test_un_token_sin_la_ability_exigida_por_la_ruta_recibe_403(): void
    {
        Route::middleware(['auth:sanctum', 'abilities:personas:write'])
            ->get('/api/v1/__test/escritura', fn () => response()->json(['ok' => true]));

        $token = $this->usuario(Rol::Consulta)->createToken('test', ['personas:read']);

        $this->withToken($token->plainTextToken)
            ->getJson('/api/v1/__test/escritura')
            ->assertStatus(403);
    }
}
