<?php

namespace App\Http\Controllers;

use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class DocumentationController extends Controller
{
    public function ui(Request $request): View
    {
        $this->autorizar($request);

        return view('docs.swagger');
    }

    public function spec(Request $request): Response
    {
        $this->autorizar($request);

        $ruta = base_path('docs/openapi.yaml');

        abort_unless(is_file($ruta), 404, 'El contrato OpenAPI no está disponible.');

        return response((string) file_get_contents($ruta), 200, [
            'Content-Type' => 'application/yaml; charset=UTF-8',
            'Cache-Control' => 'no-store',
        ]);
    }

    private function autorizar(Request $request): void
    {
        abort_unless((bool) config('api.docs.enabled'), 404);

        $usuario = config('api.docs.basic_auth.username');
        $clave = config('api.docs.basic_auth.password');

        // Sin credenciales configuradas, el acceso depende solo del flag enabled.
        if (! is_string($usuario) || $usuario === '' || ! is_string($clave) || $clave === '') {
            return;
        }

        $valido = hash_equals($usuario, (string) $request->getUser())
            && hash_equals($clave, (string) $request->getPassword());

        if (! $valido) {
            abort(401, 'Autenticación requerida.', [
                'WWW-Authenticate' => 'Basic realm="API Personas — Documentación", charset="UTF-8"',
            ]);
        }
    }
}
