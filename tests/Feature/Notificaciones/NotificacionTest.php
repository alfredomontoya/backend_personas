<?php

namespace Tests\Feature\Notificaciones;

use App\Enums\Rol;
use App\Models\Edificio;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class NotificacionTest extends TestCase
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
            'ci' => '7654321',
            'nombre' => 'LUIS GÓMEZ',
            'tipo' => 'CONTRATO',
            'edificio_id' => $this->edificio->id,
        ])->assertCreated();

        return $response->json('data.id');
    }

    public function test_genera_notificacion_de_registro_y_permite_filtrar(): void
    {
        $personaId = $this->crearPersona();

        $response = $this->withToken($this->token)
            ->getJson('/api/v1/notificaciones?tipo=registro&leida=false')
            ->assertOk()
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.tipo', 'registro')
            ->assertJsonPath('data.0.leida', false)
            ->assertJsonPath('data.0.persona.id', $personaId);

        $this->assertStringContainsString('LUIS GÓMEZ', $response->json('data.0.mensaje'));
    }

    public function test_marca_como_leida(): void
    {
        $this->crearPersona();
        $id = $this->withToken($this->token)->getJson('/api/v1/notificaciones')->json('data.0.id');

        $this->withToken($this->token)
            ->patchJson('/api/v1/notificaciones/'.$id.'/leida')
            ->assertOk()
            ->assertJsonPath('data.leida', true);

        $this->assertDatabaseHas('notificaciones', ['id' => $id, 'leida' => true]);

        $this->withToken($this->token)
            ->getJson('/api/v1/notificaciones?leida=true')
            ->assertOk()
            ->assertJsonPath('meta.total', 1);
    }

    public function test_devuelve_404_si_la_notificacion_no_existe(): void
    {
        $this->withToken($this->token)
            ->patchJson('/api/v1/notificaciones/999999/leida')
            ->assertStatus(404);
    }

    public function test_un_usuario_consulta_no_accede_a_notificaciones(): void
    {
        $user = User::factory()->create(['role' => Rol::Consulta, 'activo' => true]);
        $token = $user->createToken('phpunit', Rol::Consulta->abilities())->plainTextToken;

        $this->withToken($token)->getJson('/api/v1/notificaciones')->assertStatus(403);
    }
}
