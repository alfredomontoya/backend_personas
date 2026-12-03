<?php

return [
    /*
    |--------------------------------------------------------------------------
    | Documentación de la API
    |--------------------------------------------------------------------------
    |
    | Swagger UI queda disponible en /docs/api y el contrato OpenAPI en
    | /docs/openapi.yaml. Por defecto se habilita fuera de producción.
    | En producción se debe activar explícitamente con API_DOCS_ENABLED=true
    | y, preferiblemente, proteger el acceso con las credenciales básicas.
    |
    */
    'docs' => [
        'enabled' => (bool) filter_var(
            env('API_DOCS_ENABLED', env('APP_ENV', 'production') !== 'production'),
            FILTER_VALIDATE_BOOL
        ),

        'basic_auth' => [
            'username' => env('API_DOCS_USERNAME'),
            'password' => env('API_DOCS_PASSWORD'),
        ],
    ],
];
