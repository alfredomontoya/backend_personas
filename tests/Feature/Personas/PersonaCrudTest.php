<?php

namespace Tests\Feature\Personas;

use App\Enums\Rol;
use App\Models\Edificio;
use App\Models\Persona;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PersonaCrudTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private string $token;

    private Edificio $edificio;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = User::factory()->create(['role' => Rol::Admin, 'activo' => true]);
        $this->token = $this->admin->createToken('phpunit', Rol::Admin->abilities())->plainTextToken;
        $this->edificio = Edificio::factory()->create(['nombre' => 'EDIFICIO CENTRAL']);
    }

    private function payload(array $extra = []): array
    {
        return array_merge([
            'ci' => '1234567',
            'ci_complemento' => '',
            'nombre' => 'José Álvarez Méndez',
            'fecha_nacimiento' => '1990-01-15',
            'edificio_id' => $this->edificio->id,
            'tipo' => 'ITEM',
            'puesto' => 'ANALISTA',
            'activo' => true,
        ], $extra);
    }

    public function test_lista_personas_paginadas_y_filtra_por_nombre_sin_tildes(): void
    {
        Persona::factory()->create(['nombre' => 'José Álvarez Méndez', 'ci' => '1111111']);
        Persona::factory()->create(['nombre' => 'María Núñez Espinoza', 'ci' => '2222222']);

        $response = $this->withToken($this->token)
            ->getJson('/api/v1/personas?nombre=jose&per_page=10');

        $response->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.nombre', 'José Álvarez Méndez');
    }

    public function test_filtra_por_tipo_activo_y_edificio(): void
    {
        Persona::factory()->create(['tipo' => 'ITEM', 'activo' => true, 'edificio_id' => $this->edificio->id, 'ci' => '1111111']);
        Persona::factory()->create(['tipo' => 'CONTRATO', 'activo' => false, 'edificio_id' => $this->edificio->id, 'ci' => '2222222']);

        $this->withToken($this->token)
            ->getJson('/api/v1/personas?tipo=CONTRATO&activo=false&edificio_id='.$this->edificio->id)
            ->assertOk()
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.tipo', 'CONTRATO');
    }

    public function test_crea_una_persona_y_genera_auditoria_y_notificacion(): void
    {
        $response = $this->withToken($this->token)
            ->postJson('/api/v1/personas', $this->payload());

        $response->assertCreated()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.ci', '1234567')
            ->assertJsonPath('data.nombre', 'José Álvarez Méndez')
            ->assertJsonPath('data.edificio.nombre', 'EDIFICIO CENTRAL');

        $persona = Persona::query()->where('ci', '1234567')->firstOrFail();

        $this->assertSame('jose alvarez mendez', $persona->nombre_normalizado);
        $this->assertDatabaseHas('auditoria_personas', [
            'persona_id' => $persona->id,
            'user_id' => $this->admin->id,
            'accion' => 'creado',
        ]);
        $this->assertDatabaseHas('notificaciones', [
            'persona_id' => $persona->id,
            'tipo' => 'registro',
            'leida' => false,
        ]);
        $this->assertDatabaseCount('auditoria_personas', 1);
        $this->assertDatabaseCount('notificaciones', 1);
    }

    public function test_no_permite_ci_duplicado(): void
    {
        Persona::factory()->create(['ci' => '1234567', 'ci_complemento' => '']);

        $this->withToken($this->token)
            ->postJson('/api/v1/personas', $this->payload())
            ->assertStatus(422)
            ->assertJsonValidationErrors(['ci']);

        $this->assertDatabaseCount('auditoria_personas', 0);
        $this->assertDatabaseCount('notificaciones', 0);
    }

    public function test_permite_mismo_ci_con_complemento_distinto(): void
    {
        Persona::factory()->create(['ci' => '1234567', 'ci_complemento' => '']);

        $this->withToken($this->token)
            ->postJson('/api/v1/personas', $this->payload(['ci_complemento' => '1A']))
            ->assertCreated()
            ->assertJsonPath('data.ci_complemento', '1A');
    }

    public function test_rechaza_ci_con_letras_y_tipo_invalido(): void
    {
        $this->withToken($this->token)
            ->postJson('/api/v1/personas', $this->payload(['ci' => 'ABC123', 'tipo' => 'OTRO']))
            ->assertStatus(422)
            ->assertJsonValidationErrors(['ci', 'tipo']);
    }

    public function test_muestra_una_persona_con_su_edificio(): void
    {
        $persona = Persona::factory()->create(['edificio_id' => $this->edificio->id, 'ci' => '7654321']);

        $this->withToken($this->token)
            ->getJson('/api/v1/personas/'.$persona->id)
            ->assertOk()
            ->assertJsonPath('data.id', $persona->id)
            ->assertJsonPath('data.edificio.nombre', 'EDIFICIO CENTRAL');
    }

    public function test_devuelve_404_si_la_persona_no_existe(): void
    {
        $this->withToken($this->token)
            ->getJson('/api/v1/personas/999999')
            ->assertStatus(404)
            ->assertJsonPath('success', false);
    }

    public function test_actualiza_parcialmente_y_registra_diff(): void
    {
        $persona = Persona::factory()->create([
            'ci' => '5555555',
            'puesto' => 'TECNICO',
            'edificio_id' => $this->edificio->id,
        ]);

        $this->withToken($this->token)
            ->patchJson('/api/v1/personas/'.$persona->id, ['puesto' => 'COORDINADOR'])
            ->assertOk()
            ->assertJsonPath('data.puesto', 'COORDINADOR');

        $auditoria = $persona->auditorias()->firstOrFail();

        $this->assertSame('actualizado', $auditoria->accion->value);
        $this->assertSame('TECNICO', $auditoria->valores_anteriores['puesto']);
        $this->assertSame('COORDINADOR', $auditoria->valores_nuevos['puesto']);
        $this->assertDatabaseHas('notificaciones', ['persona_id' => $persona->id, 'tipo' => 'edicion']);
    }

    public function test_actualizacion_completa_put_reemplaza_campos_opcionales(): void
    {
        $persona = Persona::factory()->create([
            'ci' => '6666666',
            'puesto' => 'AUDITOR',
            'fecha_nacimiento' => '1985-03-03',
            'edificio_id' => $this->edificio->id,
        ]);

        $this->withToken($this->token)
            ->putJson('/api/v1/personas/'.$persona->id, [
                'ci' => '6666666',
                'nombre' => 'NOMBRE ACTUALIZADO',
                'tipo' => 'CONTRATO',
            ])
            ->assertOk()
            ->assertJsonPath('data.puesto', null)
            ->assertJsonPath('data.fecha_nacimiento', null)
            ->assertJsonPath('data.tipo', 'CONTRATO');

        $persona->refresh();
        $this->assertNull($persona->puesto);
        $this->assertNull($persona->fecha_nacimiento);
    }

    public function test_elimina_logicamente_y_no_borra_auditoria(): void
    {
        $persona = Persona::factory()->create(['ci' => '7777777', 'edificio_id' => $this->edificio->id]);

        $this->withToken($this->token)
            ->deleteJson('/api/v1/personas/'.$persona->id)
            ->assertNoContent();

        $this->assertSoftDeleted('personas', ['id' => $persona->id]);
        $this->assertDatabaseHas('personas', ['id' => $persona->id, 'activo' => false]);
        $this->assertDatabaseHas('auditoria_personas', ['persona_id' => $persona->id, 'accion' => 'eliminado']);
        $this->assertDatabaseHas('notificaciones', ['persona_id' => $persona->id, 'tipo' => 'eliminacion']);
    }

    public function test_rechaza_per_page_mayor_a_100(): void
    {
        $this->withToken($this->token)
            ->getJson('/api/v1/personas?per_page=500')
            ->assertStatus(422)
            ->assertJsonValidationErrors(['per_page']);
    }
}
