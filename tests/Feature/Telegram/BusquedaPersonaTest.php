<?php

namespace Tests\Feature\Telegram;

use App\Enums\Rol;
use App\Models\Edificio;
use App\Models\Persona;
use App\Models\TelegramConsulta;
use App\Models\TelegramUsuarioAutorizado;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class BusquedaPersonaTest extends TestCase
{
    use RefreshDatabase;

    private const TELEGRAM_USER_ID = 100200300;

    private User $bot;

    private string $token;

    private Edificio $edificio;

    protected function setUp(): void
    {
        parent::setUp();

        $this->bot = User::factory()->create(['role' => Rol::Service, 'activo' => true]);
        $this->token = $this->bot->createToken('bot', ['telegram:search'])->plainTextToken;
        $this->edificio = Edificio::factory()->create(['nombre' => 'EDIFICIO CENTRAL']);

        TelegramUsuarioAutorizado::create([
            'telegram_user_id' => self::TELEGRAM_USER_ID,
            'nombre' => 'Bot de pruebas',
            'activo' => true,
        ]);
    }

    private function buscar(array $query = [], ?string $telegramUserId = null)
    {
        return $this->withToken($this->token)
            ->withHeader('X-Telegram-User-Id', $telegramUserId ?? (string) self::TELEGRAM_USER_ID)
            ->getJson('/api/v1/telegram/personas/buscar?'.http_build_query($query));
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
            ->assertJsonPath('total', 2)
            ->assertJsonPath('data.0.id', $exacta->id)
            ->assertJsonPath('data.1.id', $prefijo->id);
    }

    public function test_busca_por_ci_parcial(): void
    {
        $coincide = $this->persona(['ci' => '4725253', 'nombre' => 'ALFREDO MONTOYA']);
        $this->persona(['ci' => '9999999', 'nombre' => 'NO DEBE APARECER']);

        $this->buscar(['q' => '4725'])
            ->assertOk()
            ->assertJsonPath('total', 1)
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
            ->assertJsonPath('total', 1)
            ->assertJsonPath('data.0.id', $coincide->id);
    }

    public function test_busca_por_nombre_completo_sin_distinguir_mayusculas_ni_acentos(): void
    {
        $coincide = $this->persona(['ci' => '1111111', 'nombre' => 'JOSÉ ÁLVAREZ MÉNDEZ']);
        $this->persona(['ci' => '2222222', 'nombre' => 'MARÍA ÑUÑEZ ESPINOZA']);

        $this->buscar(['q' => 'jose alvarez mendez'])
            ->assertOk()
            ->assertJsonPath('total', 1)
            ->assertJsonPath('data.0.id', $coincide->id)
            ->assertJsonPath('data.0.nombre', 'JOSÉ ÁLVAREZ MÉNDEZ');
    }

    public function test_busca_por_parte_del_nombre(): void
    {
        $coincide = $this->persona(['ci' => '3333333', 'nombre' => 'ALFREDO MONTOYA CALDERON']);
        $this->persona(['ci' => '4444444', 'nombre' => 'CARLOS PÉREZ']);

        $this->buscar(['q' => 'montoya'])
            ->assertOk()
            ->assertJsonPath('total', 1)
            ->assertJsonPath('data.0.id', $coincide->id);
    }

    public function test_exige_todos_los_tokens_del_nombre(): void
    {
        $this->persona(['ci' => '5555555', 'nombre' => 'ALFREDO MONTOYA']);
        $this->persona(['ci' => '5555556', 'nombre' => 'LUIS ROJAS CALDERON']);
        $coincide = $this->persona(['ci' => '6666666', 'nombre' => 'ALFREDO ROJAS CALDERON']);

        $this->buscar(['q' => 'alfredo calderon'])
            ->assertOk()
            ->assertJsonPath('total', 1)
            ->assertJsonPath('data.0.id', $coincide->id);
    }

    public function test_solo_devuelve_personas_activas(): void
    {
        $activa = $this->persona(['ci' => '7777777', 'nombre' => 'ALFREDO MONTOYA']);
        $this->persona(['ci' => '8888888', 'nombre' => 'ALFREDO MONTOYA', 'activo' => false]);

        $this->buscar(['q' => 'montoya'])
            ->assertOk()
            ->assertJsonPath('total', 1)
            ->assertJsonPath('data.0.id', $activa->id);
    }

    public function test_expone_los_datos_completos_de_la_ficha(): void
    {
        $this->persona([
            'ci' => '1212121',
            'ci_complemento' => '1A',
            'nombre' => 'ALFREDO MONTOYA',
            'fecha_nacimiento' => '1985-03-15',
            'activo' => true,
        ]);

        $response = $this->buscar(['q' => 'montoya'])->assertOk();

        $response
            ->assertJsonPath('data.0.ci_complemento', '1A')
            ->assertJsonPath('data.0.fecha_nacimiento', '1985-03-15')
            ->assertJsonPath('data.0.activo', true)
            ->assertJsonStructure([
                'data' => [[
                    'created_at',
                    'updated_at',
                ]],
            ]);

        $this->assertNotNull($response->json('data.0.created_at'));
        $this->assertNotNull($response->json('data.0.updated_at'));
    }

    public function test_sin_resultados_devuelve_lista_vacia(): void
    {
        $this->buscar(['q' => 'inexistente'])
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('total', 0)
            ->assertJsonPath('message', 'No se encontraron coincidencias')
            ->assertJsonCount(0, 'data');
    }

    public function test_pagina_los_resultados_y_limita_per_page(): void
    {
        foreach (range(1, 5) as $indice) {
            $this->persona(['ci' => '900000'.$indice, 'nombre' => 'MARIA GOMEZ '.$indice]);
        }

        $this->buscar(['q' => 'gomez', 'per_page' => 2, 'page' => 2])
            ->assertOk()
            ->assertJsonPath('total', 5)
            ->assertJsonPath('pagination.current_page', 2)
            ->assertJsonPath('pagination.per_page', 2)
            ->assertJsonPath('pagination.last_page', 3)
            ->assertJsonCount(2, 'data');

        $this->buscar(['q' => 'gomez', 'per_page' => 11])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['per_page']);
    }

    public function test_registra_la_consulta_en_telegram_consultas(): void
    {
        $this->persona(['ci' => '1313131', 'nombre' => 'ALFREDO MONTOYA']);

        $this->buscar(['q' => 'montoya'])->assertOk();

        $this->assertDatabaseHas('telegram_consultas', [
            'telegram_user_id' => self::TELEGRAM_USER_ID,
            'termino' => 'montoya',
            'resultados' => 1,
        ]);

        $consulta = TelegramConsulta::query()->firstOrFail();

        $this->assertSame($this->bot->tokens()->first()->id, $consulta->personal_access_token_id);
    }

    public function test_requiere_el_termino_de_busqueda(): void
    {
        $this->buscar()->assertStatus(422)->assertJsonValidationErrors(['q']);
        $this->buscar(['q' => 'a'])->assertStatus(422)->assertJsonValidationErrors(['q']);
    }

    public function test_un_token_sin_ability_de_telegram_no_puede_buscar(): void
    {
        $admin = User::factory()->create(['role' => Rol::Admin, 'activo' => true]);
        $token = $admin->createToken('admin', Rol::Admin->abilities())->plainTextToken;

        $this->withToken($token)
            ->withHeader('X-Telegram-User-Id', (string) self::TELEGRAM_USER_ID)
            ->getJson('/api/v1/telegram/personas/buscar?q=montoya')
            ->assertStatus(403);
    }

    public function test_un_usuario_telegram_no_autorizado_recibe_403(): void
    {
        $this->buscar(['q' => 'montoya'], '999999999')->assertStatus(403);
    }

    public function test_el_rate_limit_del_bot_responde_429(): void
    {
        for ($intento = 0; $intento < 60; $intento++) {
            $this->buscar(['q' => 'sin coincidencias'])->assertOk();
        }

        $this->buscar(['q' => 'sin coincidencias'])->assertStatus(429);
    }
}
