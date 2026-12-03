<?php

namespace Tests\Feature\Calidad;

use App\Enums\Rol;
use App\Models\Edificio;
use App\Models\Persona;
use App\Models\User;
use App\Services\BusquedaPersonaService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class RendimientoConsultasTest extends TestCase
{
    use RefreshDatabase;

    public function test_el_listado_de_personas_no_genera_n_plus_one(): void
    {
        $edificios = Edificio::factory()->count(3)->create();

        foreach (range(1, 9) as $indice) {
            Persona::factory()->create([
                'ci' => '7000'.str_pad((string) $indice, 3, '0', STR_PAD_LEFT),
                'ci_complemento' => '',
                'edificio_id' => $edificios[$indice % 3]->id,
            ]);
        }

        $admin = User::factory()->create(['role' => Rol::Admin, 'activo' => true]);
        $token = $admin->createToken('calidad', Rol::Admin->abilities())->plainTextToken;

        DB::flushQueryLog();
        DB::enableQueryLog();

        $this->withToken($token)
            ->withHeader('Accept', 'application/json')
            ->getJson('/api/v1/personas?per_page=20')
            ->assertOk()
            ->assertJsonCount(9, 'data');

        $consultas = count(DB::getQueryLog());
        DB::disableQueryLog();

        // token + usuario + last_used_at + count + personas + edificios (eager load)
        $this->assertLessThanOrEqual(6, $consultas, "El listado ejecutó {$consultas} consultas; possible N+1. ".json_encode(array_column(DB::getQueryLog(), 'query')));
    }

    public function test_la_busqueda_telegram_usa_pocas_consultas(): void
    {
        Edificio::factory()->create(['nombre' => 'EDIFICIO CENTRAL']);

        Persona::factory()->count(5)->create([
            'nombre' => 'PERSONA DE PRUEBA',
            'edificio_id' => Edificio::query()->value('id'),
        ]);

        DB::flushQueryLog();
        DB::enableQueryLog();

        $resultado = app(BusquedaPersonaService::class)->buscar(
            'persona prueba',
            10,
            100200300,
            null,
            '127.0.0.1',
        );

        $consultas = count(DB::getQueryLog());
        DB::disableQueryLog();

        $this->assertSame(5, $resultado->total());
        // count + select con edificio + insert del log
        $this->assertLessThanOrEqual(4, $consultas, "La búsqueda ejecutó {$consultas} consultas; possible N+1.");
        $this->assertDatabaseCount('telegram_consultas', 1);
    }
}
