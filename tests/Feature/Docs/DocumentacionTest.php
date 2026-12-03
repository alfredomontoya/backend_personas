<?php

namespace Tests\Feature\Docs;

use Tests\TestCase;

class DocumentacionTest extends TestCase
{
    public function test_swagger_ui_esta_disponible_cuando_se_habilita(): void
    {
        config(['api.docs.enabled' => true]);

        $this->get('/docs/api')
            ->assertOk()
            ->assertSee('SwaggerUIBundle', false)
            ->assertSee(route('docs.openapi'), false);
    }

    public function test_el_contrato_openapi_se_sirve_y_contiene_rutas_clave(): void
    {
        config(['api.docs.enabled' => true]);

        $response = $this->get('/docs/openapi.yaml')
            ->assertOk()
            ->assertHeader('Content-Type', 'application/yaml; charset=UTF-8');

        $contenido = (string) $response->getContent();

        $this->assertStringContainsString('openapi: 3.1.0', $contenido);
        $this->assertStringContainsString('/personas/buscar', $contenido);
        $this->assertStringContainsString('/telegram/personas/buscar', $contenido);
        $this->assertStringContainsString('/importaciones/{importacion}', $contenido);
        $this->assertStringContainsString('bearerAuth', $contenido);
    }

    public function test_la_documentacion_se_deshabilita_por_configuracion(): void
    {
        config(['api.docs.enabled' => false]);

        $this->get('/docs/api')->assertNotFound();
        $this->get('/docs/openapi.yaml')->assertNotFound();
    }

    public function test_exige_http_basic_cuando_hay_credenciales_configuradas(): void
    {
        config([
            'api.docs.enabled' => true,
            'api.docs.basic_auth.username' => 'docs',
            'api.docs.basic_auth.password' => 'secreto-docs',
        ]);

        $this->get('/docs/api')->assertStatus(401);
        $this->get('/docs/openapi.yaml')->assertStatus(401);

        $this->withHeaders([
            'Authorization' => 'Basic '.base64_encode('docs:secreto-docs'),
        ])->get('/docs/api')->assertOk();
    }
}
