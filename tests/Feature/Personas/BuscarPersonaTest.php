<?php

namespace Tests\Feature\Personas;

use App\Enums\Rol;
use App\Models\Edificio;
use App\Models\Persona;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class BuscarPersonaTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private string $adminToken;

    private string $consultaToken;

    private Edificio $edificio;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = User::factory()->create(['role' => Rol::Admin, 'activo' => true]);
        $this->adminToken = $this->admin->createToken('phpunit', Rol::Admin->abilities())->plainTextToken;

        $consulta = User::factory()->create(['role' => Rol::Consulta, 'activo' => true]);
        $this->consultaToken = $consulta->createToken('phpunit-consulta', Rol::Consulta->abilities())->plainTextToken;

        $this->edificio = Edificio::factory()->create(['nombre' => 'EDIFICIO CENTRAL']);
    }

    private function buscar(array $query, ?string $token = null)
    {
        return $this->withToken($token ?? $this->adminToken)
            ->getJson('/api/v1/personas/buscar?'.http_build_query($query));
    }

    private function persona(array $attributes = []): Persona
    {
        return Persona::factory()->create(array_merge([
            'edificio_id' => $this->edificio->id,
            'activo' => true,
        ], $attributes));
    }

    public function test_busca_por_ci_exacto_y_prioriza_la_coincidencia(): void
    {
        $exacta = $this->persona(['ci' => '4725253', 'nombre' => 'ALFREDO MONTOYA']);
        $prefijo = $this->persona(['ci' => '47252530', 'nombre' => 'OTRA PERSONA']);

        $this->buscar(['q' => '4725253'])
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('meta.total', 2)
            ->assertJsonPath('data.0.id', $exacta->id)
            ->assertJsonPath('data.1.id', $prefijo->id);
    }

    public function test_busca_por_ci_parcial(): void
    {
        $coincide = $this->persona(['ci' => '4725253', 'nombre' => 'ALFREDO MONTOYA']);
        $this->persona(['ci' => '9999999', 'nombre' => 'NO DEBE APARECER']);

        $this->buscar(['q' => '4725'])
            ->assertOk()
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.id', $coincide->id);
    }

    public function test_busca_por_ci_con_complemento(): void
    {
        $coincide = $this->persona([
            'ci' => '4725253',
            'ci_complemento' => '1A',
            'nombre' => 'ALFREDO MONTOYA',
        ]);
        $this->persona(['ci' => '4725253', 'ci_complemento' => '2B', 'nombre' => 'OTRA PERSONA']);

        $this->buscar(['q' => '4725253-1A'])
            ->assertOk()
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.id', $coincide->id);
    }

    public function test_busca_por_nombre_sin_distinguir_tildes_ni_mayusculas(): void
    {
        $coincide = $this->persona(['ci' => '1111111', 'nombre' => 'JOSÉ ÁLVAREZ MÉNDEZ']);
        $this->persona(['ci' => '2222222', 'nombre' => 'MARÍA ÑUÑEZ ESPINOZA']);

        $this->buscar(['q' => 'jose alvarez'])
            ->assertOk()
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.id', $coincide->id)
            ->assertJsonPath('data.0.nombre', 'JOSÉ ÁLVAREZ MÉNDEZ');
    }

    public function test_exige_todos_los_tokens_del_nombre(): void
    {
        $this->persona(['ci' => '5555555', 'nombre' => 'ALFREDO MONTOYA']);
        $this->persona(['ci' => '5555556', 'nombre' => 'LUIS ROJAS CALDERON']);
        $coincide = $this->persona(['ci' => '6666666', 'nombre' => 'ALFREDO ROJAS CALDERON']);

        $this->buscar(['q' => 'alfredo calderon'])
            ->assertOk()
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.id', $coincide->id);
    }

    public function test_sin_resultados_devuelve_lista_vacia(): void
    {
        $this->buscar(['q' => 'inexistente'])
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('message', 'No se encontraron coincidencias.')
            ->assertJsonPath('meta.total', 0)
            ->assertJsonCount(0, 'data');
    }

    public function test_solo_devuelve_activas_por_defecto_y_permite_inactivas(): void
    {
        $activa = $this->persona(['ci' => '7777777', 'nombre' => 'ALFREDO MONTOYA']);
        $inactiva = $this->persona(['ci' => '8888888', 'nombre' => 'ALFREDO MONTOYA', 'activo' => false]);

        $this->buscar(['q' => 'montoya'])
            ->assertOk()
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.id', $activa->id);

        $this->buscar(['q' => 'montoya', 'activo' => 'false'])
            ->assertOk()
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.id', $inactiva->id);
    }

    public function test_pagina_los_resultados(): void
    {
        foreach (range(1, 5) as $indice) {
            $this->persona(['ci' => '900000'.$indice, 'nombre' => 'MARIA GOMEZ '.$indice]);
        }

        $this->buscar(['q' => 'gomez', 'per_page' => 2, 'page' => 2])
            ->assertOk()
            ->assertJsonPath('meta.total', 5)
            ->assertJsonPath('meta.current_page', 2)
            ->assertJsonPath('meta.per_page', 2)
            ->assertJsonPath('meta.last_page', 3)
            ->assertJsonCount(2, 'data');
    }

    public function test_valida_el_termino_y_la_paginacion(): void
    {
        $this->buscar([])->assertStatus(422)->assertJsonValidationErrors(['q']);
        $this->buscar(['q' => 'a'])->assertStatus(422)->assertJsonValidationErrors(['q']);
        $this->buscar(['q' => 'montoya', 'per_page' => 101])->assertStatus(422)->assertJsonValidationErrors(['per_page']);
    }

    public function test_admin_y_consulta_pueden_buscar(): void
    {
        $this->persona(['ci' => '1313131', 'nombre' => 'ALFREDO MONTOYA']);

        $this->buscar(['q' => 'montoya'])->assertOk();
        $this->buscar(['q' => 'montoya'], $this->consultaToken)->assertOk();
    }

    public function test_un_token_sin_ability_de_personas_no_puede_buscar(): void
    {
        $bot = User::factory()->create(['role' => Rol::Service, 'activo' => true]);
        $token = $bot->createToken('bot', Rol::Service->abilities())->plainTextToken;

        $this->buscar(['q' => 'montoya'], $token)->assertStatus(403);
    }

    public function test_no_registra_consultas_de_telegram(): void
    {
        $this->persona(['ci' => '1414141', 'nombre' => 'ALFREDO MONTOYA']);

        $this->buscar(['q' => 'montoya'])->assertOk();

        $this->assertDatabaseCount('telegram_consultas', 0);
    }
}
