<?php

namespace Tests\Feature\Personas;

use App\Enums\Rol;
use App\Models\Edificio;
use App\Models\Persona;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PersonaAuthorizationTest extends TestCase
{
    use RefreshDatabase;

    private function tokenPara(Rol $rol): string
    {
        $user = User::factory()->create(['role' => $rol, 'activo' => true]);

        return $user->createToken('phpunit', $rol->abilities())->plainTextToken;
    }

    public function test_consulta_puede_leer_personas(): void
    {
        Edificio::factory()->create();
        Persona::factory()->count(2)->create();

        $this->withToken($this->tokenPara(Rol::Consulta))
            ->getJson('/api/v1/personas')
            ->assertOk()
            ->assertJsonPath('success', true);
    }

    public function test_consulta_no_puede_escribir_personas(): void
    {
        Edificio::factory()->create();
        $persona = Persona::factory()->create();
        $token = $this->tokenPara(Rol::Consulta);

        $this->withToken($token)
            ->postJson('/api/v1/personas', ['ci' => '123', 'nombre' => 'X', 'tipo' => 'ITEM'])
            ->assertStatus(403);

        $this->withToken($token)
            ->patchJson('/api/v1/personas/'.$persona->id, ['puesto' => 'HACK'])
            ->assertStatus(403);

        $this->withToken($token)
            ->putJson('/api/v1/personas/'.$persona->id, ['ci' => '123', 'nombre' => 'X', 'tipo' => 'ITEM'])
            ->assertStatus(403);

        $this->withToken($token)
            ->deleteJson('/api/v1/personas/'.$persona->id)
            ->assertStatus(403);

        $this->assertDatabaseCount('auditoria_personas', 0);
    }

    public function test_consulta_no_accede_a_auditoria_ni_notificaciones(): void
    {
        $token = $this->tokenPara(Rol::Consulta);

        $this->withToken($token)->getJson('/api/v1/auditoria')->assertStatus(403);
        $this->withToken($token)->getJson('/api/v1/notificaciones')->assertStatus(403);
    }

    public function test_el_bot_de_telegram_no_accede_al_dominio_de_personas(): void
    {
        Edificio::factory()->create();
        Persona::factory()->create();

        $token = $this->tokenPara(Rol::Service);

        $this->withToken($token)->getJson('/api/v1/personas')->assertStatus(403);
        $this->withToken($token)->getJson('/api/v1/edificios')->assertStatus(403);
    }

    public function test_el_administrador_accede_a_auditoria_y_notificaciones(): void
    {
        $this->withToken($this->tokenPara(Rol::Admin))
            ->getJson('/api/v1/auditoria')
            ->assertOk()
            ->assertJsonPath('success', true);

        $this->withToken($this->tokenPara(Rol::Admin))
            ->getJson('/api/v1/notificaciones')
            ->assertOk()
            ->assertJsonPath('success', true);
    }

    public function test_un_token_reducido_de_admin_solo_lee_y_no_escribe(): void
    {
        Edificio::factory()->create();
        $persona = Persona::factory()->create();
        $user = User::factory()->create(['role' => Rol::Admin, 'activo' => true]);
        $token = $user->createToken('reducido', ['personas:read'])->plainTextToken;

        $this->withToken($token)
            ->getJson('/api/v1/personas/'.$persona->id)
            ->assertOk();

        $this->withToken($token)
            ->patchJson('/api/v1/personas/'.$persona->id, ['puesto' => 'X'])
            ->assertStatus(403);
    }

    public function test_sin_token_devuelve_401(): void
    {
        $this->getJson('/api/v1/personas')->assertStatus(401);
        $this->getJson('/api/v1/edificios')->assertStatus(401);
        $this->getJson('/api/v1/auditoria')->assertStatus(401);
        $this->getJson('/api/v1/notificaciones')->assertStatus(401);
    }
}
