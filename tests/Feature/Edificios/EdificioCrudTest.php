<?php

namespace Tests\Feature\Edificios;

use App\Enums\Rol;
use App\Models\Edificio;
use App\Models\Persona;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class EdificioCrudTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private string $token;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = User::factory()->create(['role' => Rol::Admin, 'activo' => true]);
        $this->token = $this->admin->createToken('phpunit', Rol::Admin->abilities())->plainTextToken;
    }

    public function test_crea_un_edificio_normalizando_el_nombre(): void
    {
        $this->withToken($this->token)
            ->postJson('/api/v1/edificios', ['nombre' => 'Edificio Nuevo', 'descripcion' => 'Anexo'])
            ->assertCreated()
            ->assertJsonPath('data.nombre', 'EDIFICIO NUEVO');

        $this->assertDatabaseHas('edificios', ['nombre' => 'EDIFICIO NUEVO']);
    }

    public function test_no_permite_nombre_duplicado(): void
    {
        Edificio::factory()->create(['nombre' => 'EDIFICIO CENTRAL']);

        $this->withToken($this->token)
            ->postJson('/api/v1/edificios', ['nombre' => 'edificio central'])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['nombre']);
    }

    public function test_lista_edificios_con_conteo_de_personas(): void
    {
        $edificio = Edificio::factory()->create(['nombre' => 'EDIFICIO NORTE']);
        Persona::factory()->count(3)->create(['edificio_id' => $edificio->id]);

        $this->withToken($this->token)
            ->getJson('/api/v1/edificios?nombre=norte')
            ->assertOk()
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.nombre', 'EDIFICIO NORTE')
            ->assertJsonPath('data.0.personas_count', 3);
    }

    public function test_muestra_un_edificio(): void
    {
        $edificio = Edificio::factory()->create(['nombre' => 'EDIFICIO SUR']);

        $this->withToken($this->token)
            ->getJson('/api/v1/edificios/'.$edificio->id)
            ->assertOk()
            ->assertJsonPath('data.nombre', 'EDIFICIO SUR');
    }

    public function test_actualiza_y_elimina_logicamente(): void
    {
        $edificio = Edificio::factory()->create(['nombre' => 'EDIFICIO VIEJO']);

        $this->withToken($this->token)
            ->patchJson('/api/v1/edificios/'.$edificio->id, ['descripcion' => 'Actualizado'])
            ->assertOk()
            ->assertJsonPath('data.descripcion', 'Actualizado');

        $this->withToken($this->token)
            ->deleteJson('/api/v1/edificios/'.$edificio->id)
            ->assertNoContent();

        $this->assertSoftDeleted('edificios', ['id' => $edificio->id]);
    }

    public function test_devuelve_404_si_no_existe(): void
    {
        $this->withToken($this->token)
            ->getJson('/api/v1/edificios/999999')
            ->assertStatus(404);
    }

    public function test_un_usuario_consulta_solo_puede_leer(): void
    {
        $edificio = Edificio::factory()->create();
        $user = User::factory()->create(['role' => Rol::Consulta, 'activo' => true]);
        $token = $user->createToken('phpunit', Rol::Consulta->abilities())->plainTextToken;

        $this->withToken($token)->getJson('/api/v1/edificios')->assertOk();

        $this->withToken($token)
            ->postJson('/api/v1/edificios', ['nombre' => 'NUEVO'])
            ->assertStatus(403);

        $this->withToken($token)
            ->deleteJson('/api/v1/edificios/'.$edificio->id)
            ->assertStatus(403);
    }
}
