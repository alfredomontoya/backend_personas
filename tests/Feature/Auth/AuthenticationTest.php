<?php

namespace Tests\Feature\Auth;

use App\Enums\Rol;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\PersonalAccessToken;
use Tests\TestCase;

class AuthenticationTest extends TestCase
{
    use RefreshDatabase;

    private function usuario(Rol $rol = Rol::Admin, array $atributos = []): User
    {
        return User::factory()->create(array_merge([
            'role' => $rol,
            'activo' => true,
        ], $atributos));
    }

    private function payload(User $user, array $extra = []): array
    {
        return array_merge([
            'email' => $user->email,
            'password' => 'password',
            'device_name' => 'phpunit',
        ], $extra);
    }

    public function test_el_administrador_obtiene_un_token_con_sus_abilities(): void
    {
        $admin = $this->usuario(Rol::Admin);

        $response = $this->postJson('/api/v1/auth/token', $this->payload($admin));

        $response->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.token_type', 'Bearer')
            ->assertJsonPath('data.user.role', 'admin')
            ->assertJsonStructure([
                'data' => ['access_token', 'abilities', 'expires_at', 'user' => ['id', 'email', 'role']],
            ]);

        $abilities = $response->json('data.abilities');

        $this->assertContains('personas:write', $abilities);
        $this->assertContains('notificaciones:read', $abilities);
        $this->assertContains('auditoria:read', $abilities);

        $this->assertDatabaseCount('personal_access_tokens', 1);
        $this->assertSame($abilities, PersonalAccessToken::query()->firstOrFail()->abilities);
    }

    public function test_el_usuario_normal_solo_recibe_abilities_de_lectura(): void
    {
        $usuario = $this->usuario(Rol::Consulta);

        $response = $this->postJson('/api/v1/auth/token', $this->payload($usuario));

        $response->assertOk();
        $this->assertSame(['personas:read', 'edificios:read'], $response->json('data.abilities'));
        $this->assertNotContains('personas:write', $response->json('data.abilities'));
        $this->assertNotContains('notificaciones:read', $response->json('data.abilities'));
    }

    public function test_un_administrador_puede_solicitar_un_token_de_menor_privilegio(): void
    {
        $admin = $this->usuario(Rol::Admin);

        $response = $this->postJson('/api/v1/auth/token', $this->payload($admin, [
            'abilities' => ['personas:read'],
        ]));

        $response->assertOk();
        $this->assertSame(['personas:read'], $response->json('data.abilities'));
    }

    public function test_no_se_pueden_escalar_abilities_no_permitidas(): void
    {
        $usuario = $this->usuario(Rol::Consulta);

        $response = $this->postJson('/api/v1/auth/token', $this->payload($usuario, [
            'abilities' => ['personas:write'],
        ]));

        $response->assertStatus(422)
            ->assertJsonPath('success', false);
        $this->assertDatabaseCount('personal_access_tokens', 0);
    }

    public function test_credenciales_invalidas_devuelven_401_generico(): void
    {
        $admin = $this->usuario(Rol::Admin);

        $response = $this->postJson('/api/v1/auth/token', $this->payload($admin, [
            'password' => 'incorrecta',
        ]));

        $response->assertStatus(401)
            ->assertJsonPath('success', false)
            ->assertJsonPath('message', 'No autenticado.');

        $this->assertStringNotContainsStringIgnoringCase('incorrecta', (string) $response->getContent());
        $this->assertDatabaseCount('personal_access_tokens', 0);
    }

    public function test_un_usuario_inactivo_no_puede_autenticarse(): void
    {
        $admin = $this->usuario(Rol::Admin, ['activo' => false]);

        $this->postJson('/api/v1/auth/token', $this->payload($admin))
            ->assertStatus(401);

        $this->assertDatabaseCount('personal_access_tokens', 0);
    }

    public function test_la_emision_exige_los_campos_obligatorios(): void
    {
        $this->postJson('/api/v1/auth/token', [])
            ->assertStatus(422)
            ->assertJsonPath('success', false)
            ->assertJsonValidationErrors(['email', 'password', 'device_name']);
    }

    public function test_me_devuelve_el_usuario_y_las_abilities_del_token(): void
    {
        $admin = $this->usuario(Rol::Admin);
        $token = $admin->createToken('phpunit', ['personas:read']);

        $this->withToken($token->plainTextToken)
            ->getJson('/api/v1/auth/me')
            ->assertOk()
            ->assertJsonPath('data.email', $admin->email)
            ->assertJsonPath('data.role', 'admin')
            ->assertJsonPath('data.abilities', ['personas:read']);
    }

    public function test_me_sin_token_devuelve_401(): void
    {
        $this->getJson('/api/v1/auth/me')->assertStatus(401);
    }

    public function test_logout_revoca_el_token_actual(): void
    {
        $admin = $this->usuario(Rol::Admin);
        $token = $admin->createToken('phpunit', ['personas:read']);

        $this->withToken($token->plainTextToken)
            ->postJson('/api/v1/auth/logout')
            ->assertOk()
            ->assertJsonPath('success', true);

        $this->assertDatabaseCount('personal_access_tokens', 0);

        // Limpia el usuario cacheado por el guard entre requests de la prueba.
        $this->app['auth']->forgetGuards();

        $this->withToken($token->plainTextToken)
            ->getJson('/api/v1/auth/me')
            ->assertStatus(401);
    }

    public function test_el_rate_limit_de_login_responde_429(): void
    {
        $admin = $this->usuario(Rol::Admin);
        $payload = $this->payload($admin, ['password' => 'incorrecta']);

        for ($i = 0; $i < 5; $i++) {
            $this->postJson('/api/v1/auth/token', $payload)->assertStatus(401);
        }

        $response = $this->postJson('/api/v1/auth/token', $payload);

        $response->assertStatus(429)
            ->assertJsonPath('success', false)
            ->assertJsonStructure(['retry_after']);

        $this->assertNotNull($response->json('retry_after'));
    }
}
