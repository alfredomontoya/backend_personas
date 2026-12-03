<?php

namespace Tests\Feature\Auditoria;

use App\Enums\Rol;
use App\Models\Edificio;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AuditoriaTest extends TestCase
{
    use RefreshDatabase;

    private string $token;

    private Edificio $edificio;

    protected function setUp(): void
    {
        parent::setUp();

        $admin = User::factory()->create(['role' => Rol::Admin, 'activo' => true]);
        $this->token = $admin->createToken('phpunit', Rol::Admin->abilities())->plainTextToken;
        $this->edificio = Edificio::factory()->create();
    }

    private function crearPersona(): int
    {
        $response = $this->withToken($this->token)->postJson('/api/v1/personas', [
            'ci' => '1234567',
            'nombre' => 'ANA LÓPEZ',
            'tipo' => 'ITEM',
            'edificio_id' => $this->edificio->id,
        ])->assertCreated();

        return $response->json('data.id');
    }

    public function test_registra_creacion_y_actualizacion(): void
    {
        $personaId = $this->crearPersona();

        $this->withToken($this->token)
            ->patchJson('/api/v1/personas/'.$personaId, ['puesto' => 'AUDITOR'])
            ->assertOk();

        $this->withToken($this->token)
            ->getJson('/api/v1/auditoria')
            ->assertOk()
            ->assertJsonPath('meta.total', 2)
            ->assertJsonPath('success', true);
    }

    public function test_filtra_por_persona_y_accion(): void
    {
        $personaId = $this->crearPersona();

        $this->withToken($this->token)
            ->patchJson('/api/v1/personas/'.$personaId, ['puesto' => 'AUDITOR'])
            ->assertOk();

        $this->withToken($this->token)
            ->getJson('/api/v1/auditoria?persona_id='.$personaId.'&accion=creado')
            ->assertOk()
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.accion', 'creado')
            ->assertJsonPath('data.0.persona.id', $personaId);
    }

    public function test_solo_el_administrador_accede_a_la_auditoria(): void
    {
        $user = User::factory()->create(['role' => Rol::Consulta, 'activo' => true]);
        $token = $user->createToken('phpunit', Rol::Consulta->abilities())->plainTextToken;

        $this->withToken($token)->getJson('/api/v1/auditoria')->assertStatus(403);
    }
}
