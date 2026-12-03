<?php

namespace Tests\Feature\Importaciones;

use App\Enums\EstadoImportacion;
use App\Enums\Rol;
use App\Jobs\ProcesarImportacion;
use App\Models\Edificio;
use App\Models\Importacion;
use App\Models\Persona;
use App\Models\User;
use App\Services\ImportacionService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use RuntimeException;
use Tests\TestCase;

class ImportacionTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private string $token;

    private Edificio $edificio;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('local');
        Queue::fake();

        $this->admin = User::factory()->create(['role' => Rol::Admin, 'activo' => true]);
        $this->token = $this->admin->createToken('phpunit', Rol::Admin->abilities())->plainTextToken;
        $this->edificio = Edificio::factory()->create(['nombre' => 'EDIFICIO CENTRAL']);
    }

    private function csv(array $filas, ?array $encabezados = null): UploadedFile
    {
        $encabezados ??= ['ci', 'nombre', 'tipo', 'edificio', 'puesto', 'fecha_nacimiento'];

        $lineas = [implode(',', $encabezados)];

        foreach ($filas as $fila) {
            $lineas[] = implode(',', array_map(
                fn ($valor) => '"'.str_replace('"', '""', (string) $valor).'"',
                $fila,
            ));
        }

        return UploadedFile::fake()->createWithContent('personas.csv', implode("\n", $lineas));
    }

    private function subir(UploadedFile $archivo, ?string $token = null)
    {
        return $this->withToken($token ?? $this->token)
            ->withHeader('Accept', 'application/json')
            ->post('/api/v1/importaciones', ['archivo' => $archivo]);
    }

    private function crearYProcesar(UploadedFile $archivo): Importacion
    {
        $importacion = app(ImportacionService::class)->crear($archivo, $this->admin);

        app(ImportacionService::class)->procesar($importacion->fresh());

        return $importacion->fresh();
    }

    public function test_encola_una_importacion_valida(): void
    {
        $response = $this->subir($this->csv([
            ['1234567', 'ANA LOPEZ', 'ITEM', 'EDIFICIO CENTRAL', 'ANALISTA', '1990-01-02'],
        ]));

        $response->assertStatus(202)
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.estado', 'pendiente')
            ->assertJsonPath('data.archivo_nombre', 'personas.csv');

        $id = $response->json('data.id');

        Queue::assertPushed(ProcesarImportacion::class, fn (ProcesarImportacion $job) => $job->importacionId === $id);

        $this->assertDatabaseHas('importaciones', [
            'id' => $id,
            'user_id' => $this->admin->id,
            'estado' => EstadoImportacion::Pendiente->value,
        ]);

        Storage::disk('local')->assertExists(Importacion::findOrFail($id)->archivo_path);
    }

    public function test_procesa_csv_insertando_actualizando_y_conservando_ceros(): void
    {
        $existente = Persona::factory()->create([
            'ci' => '1111111',
            'ci_complemento' => '',
            'nombre' => 'NOMBRE VIEJO',
            'edificio_id' => null,
        ]);

        $importacion = $this->crearYProcesar($this->csv([
            ['1111111', 'NOMBRE ACTUALIZADO', 'ITEM', 'Edificio Central', 'ANALISTA', '1990-01-02'],
            ['0222222', 'NUEVA PERSONA', 'CONTRATO', 'EDIFICIO CENTRAL', 'TECNICO', '15/03/1985'],
        ]));

        $this->assertSame(EstadoImportacion::Completada, $importacion->estado);
        $this->assertSame(2, $importacion->total_filas);
        $this->assertSame(1, $importacion->insertadas);
        $this->assertSame(1, $importacion->actualizadas);
        $this->assertSame(0, $importacion->con_error);
        $this->assertNotNull($importacion->duracion_ms);
        $this->assertNotNull($importacion->resumen);

        $existente->refresh();
        $this->assertSame('NOMBRE ACTUALIZADO', $existente->nombre);
        $this->assertSame($this->edificio->id, $existente->edificio_id);

        $nueva = Persona::query()->where('ci', '0222222')->firstOrFail();
        $this->assertSame('NUEVA PERSONA', $nueva->nombre);
        $this->assertSame($this->edificio->id, $nueva->edificio_id);
        $this->assertSame('1985-03-15', $nueva->fecha_nacimiento?->format('Y-m-d'));
        $this->assertSame('CONTRATO', $nueva->tipo->value);
    }

    public function test_reprocesar_no_duplica_registros(): void
    {
        $archivo = $this->csv([
            ['3333333', 'PERSONA REPETIDA', 'ITEM', 'EDIFICIO CENTRAL', null, null],
        ]);

        $importacion = $this->crearYProcesar($archivo);

        $this->assertSame(1, Persona::query()->where('ci', '3333333')->count());

        // Simula un reintento del job sobre la misma importación.
        $importacion->update(['estado' => EstadoImportacion::Pendiente]);
        app(ImportacionService::class)->procesar($importacion->fresh());

        $this->assertSame(1, Persona::query()->where('ci', '3333333')->count());
        $this->assertSame(0, $importacion->fresh()->insertadas);
        $this->assertSame(1, $importacion->fresh()->actualizadas);
    }

    public function test_reporta_errores_por_fila_sin_abortar_las_validas(): void
    {
        $importacion = $this->crearYProcesar($this->csv([
            ['4444444', 'PERSONA VALIDA', 'ITEM', 'EDIFICIO CENTRAL', null, null],
            ['5555555', 'TIPO INVALIDO', 'OTRO', 'EDIFICIO CENTRAL', null, null],
            ['6666666', '', 'ITEM', 'EDIFICIO CENTRAL', null, null],
            ['ABC', 'CI INVALIDO', 'ITEM', 'EDIFICIO CENTRAL', null, null],
            ['7777777', 'EDIFICIO INVALIDO', 'ITEM', 'EDIFICIO FANTASMA', null, null],
            ['4444444', 'DUPLICADO EN ARCHIVO', 'ITEM', 'EDIFICIO CENTRAL', null, null],
        ]));

        $this->assertSame(EstadoImportacion::Completada, $importacion->estado);
        $this->assertSame(6, $importacion->total_filas);
        $this->assertSame(1, $importacion->insertadas);
        $this->assertSame(0, $importacion->actualizadas);
        $this->assertSame(5, $importacion->con_error);

        $this->assertDatabaseHas('personas', ['ci' => '4444444', 'nombre' => 'PERSONA VALIDA']);

        $filasConError = $importacion->errores()->pluck('fila')->unique()->sort()->values()->all();
        $this->assertSame([3, 4, 5, 6, 7], $filasConError);

        $this->assertDatabaseHas('importacion_errores', [
            'importacion_id' => $importacion->id,
            'fila' => 7,
            'columna' => 'ci',
        ]);
    }

    public function test_marca_fallida_si_faltan_columnas_obligatorias(): void
    {
        $importacion = $this->crearYProcesar($this->csv(
            [['8888888', 'SIN TIPO']],
            ['ci', 'nombre'],
        ));

        $this->assertSame(EstadoImportacion::Fallida, $importacion->estado);
        $this->assertStringContainsString('tipo', (string) $importacion->mensaje_error);
        $this->assertDatabaseHas('importacion_errores', [
            'importacion_id' => $importacion->id,
            'columna' => 'archivo',
        ]);
    }

    public function test_marca_fallida_si_el_archivo_no_existe(): void
    {
        $importacion = Importacion::create([
            'user_id' => $this->admin->id,
            'archivo_nombre' => 'perdido.csv',
            'archivo_hash' => str_repeat('a', 64),
            'archivo_path' => 'importaciones/perdido.csv',
            'estado' => EstadoImportacion::Pendiente,
        ]);

        app(ImportacionService::class)->procesar($importacion);

        $this->assertSame(EstadoImportacion::Fallida, $importacion->fresh()->estado);
        $this->assertStringContainsString('no existe', (string) $importacion->fresh()->mensaje_error);
    }

    public function test_bloquea_reimportar_el_mismo_archivo(): void
    {
        $contenido = "ci,nombre,tipo\n9999999,PERSONA UNICA,ITEM";

        $this->subir(UploadedFile::fake()->createWithContent('personas.csv', $contenido))->assertStatus(202);

        $this->subir(UploadedFile::fake()->createWithContent('personas.csv', $contenido))
            ->assertStatus(422)
            ->assertJsonValidationErrors(['archivo']);
    }

    public function test_valida_el_archivo_adjunto(): void
    {
        $this->subir(UploadedFile::fake()->create('personas.pdf', 10, 'application/pdf'))
            ->assertStatus(422)
            ->assertJsonValidationErrors(['archivo']);

        $this->subir(UploadedFile::fake()->create('personas.csv', 11000, 'text/csv'))
            ->assertStatus(422)
            ->assertJsonValidationErrors(['archivo']);

        $this->withToken($this->token)
            ->withHeader('Accept', 'application/json')
            ->post('/api/v1/importaciones')
            ->assertStatus(422)
            ->assertJsonValidationErrors(['archivo']);
    }

    public function test_importa_un_xlsx(): void
    {
        $spreadsheet = new Spreadsheet;
        $spreadsheet->getActiveSheet()->fromArray([
            ['ci', 'nombre', 'tipo', 'edificio'],
            ['0333333', 'PERSONA XLSX', 'ITEM', 'EDIFICIO CENTRAL'],
        ]);

        $ruta = storage_path('framework/testing/import-'.Str::uuid().'.xlsx');
        @mkdir(dirname($ruta), 0777, true);
        (new Xlsx($spreadsheet))->save($ruta);

        try {
            $archivo = new UploadedFile(
                $ruta,
                'personas.xlsx',
                'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
                null,
                true,
            );

            $importacion = $this->crearYProcesar($archivo);

            $this->assertSame(EstadoImportacion::Completada, $importacion->estado);
            $this->assertSame(1, $importacion->insertadas);
            $this->assertDatabaseHas('personas', ['ci' => '0333333', 'nombre' => 'PERSONA XLSX']);
        } finally {
            @unlink($ruta);
        }
    }

    public function test_consulta_el_estado_y_los_errores(): void
    {
        $importacion = $this->crearYProcesar($this->csv([
            ['1111111', 'VALIDA', 'ITEM', 'EDIFICIO CENTRAL', null, null],
            ['2222222', 'INVALIDA', 'OTRO', 'EDIFICIO CENTRAL', null, null],
        ]));

        $this->withToken($this->token)
            ->withHeader('Accept', 'application/json')
            ->getJson('/api/v1/importaciones')
            ->assertOk()
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.id', $importacion->id)
            ->assertJsonPath('data.0.estado', 'completada');

        $this->withToken($this->token)
            ->withHeader('Accept', 'application/json')
            ->getJson('/api/v1/importaciones/'.$importacion->id.'?errores_per_page=1')
            ->assertOk()
            ->assertJsonPath('data.id', $importacion->id)
            ->assertJsonPath('data.estado', 'completada')
            ->assertJsonPath('data.errores.0.fila', 3)
            ->assertJsonPath('meta.errores.total', 1)
            ->assertJsonCount(1, 'data.errores');

        $this->withToken($this->token)
            ->withHeader('Accept', 'application/json')
            ->getJson('/api/v1/importaciones/999999')
            ->assertStatus(404);
    }

    public function test_solo_el_administrador_puede_importar(): void
    {
        $consulta = User::factory()->create(['role' => Rol::Consulta, 'activo' => true]);
        $tokenConsulta = $consulta->createToken('consulta', Rol::Consulta->abilities())->plainTextToken;

        $this->subir($this->csv([['1234567', 'X', 'ITEM', null, null, null]]), $tokenConsulta)
            ->assertStatus(403);

        $bot = User::factory()->create(['role' => Rol::Service, 'activo' => true]);
        $tokenBot = $bot->createToken('bot', Rol::Service->abilities())->plainTextToken;

        $this->subir($this->csv([['1234567', 'X', 'ITEM', null, null, null]]), $tokenBot)
            ->assertStatus(403);
    }

    public function test_sin_token_no_puede_importar(): void
    {
        $this->flushHeaders();

        $this->withHeader('Accept', 'application/json')
            ->post('/api/v1/importaciones')
            ->assertStatus(401);
    }

    public function test_el_job_fallido_marca_la_importacion_como_fallida(): void
    {
        $importacion = Importacion::create([
            'user_id' => $this->admin->id,
            'archivo_nombre' => 'roto.csv',
            'archivo_hash' => str_repeat('b', 64),
            'estado' => EstadoImportacion::Procesando,
        ]);

        (new ProcesarImportacion($importacion->id))->failed(new RuntimeException('Fallo simulado'));

        $importacion->refresh();

        $this->assertSame(EstadoImportacion::Fallida, $importacion->estado);
        $this->assertSame('Fallo simulado', $importacion->mensaje_error);
    }
}
