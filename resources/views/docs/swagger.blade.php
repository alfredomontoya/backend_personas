<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <title>API Personas — Documentación</title>
    <link rel="stylesheet" href="https://unpkg.com/swagger-ui-dist@5.17.14/swagger-ui.css">
    <style>
        html { box-sizing: border-box; overflow-y: scroll; }
        *, *::before, *::after { box-sizing: inherit; }
        body { margin: 0; background: #fafafa; }
        .swagger-ui .topbar { display: none; }
        .docs-aviso {
            font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, sans-serif;
            font-size: 13px;
            padding: 8px 16px;
            background: #fff8e1;
            border-bottom: 1px solid #ffe082;
            color: #5d4037;
        }
    </style>
</head>
<body>
<div class="docs-aviso">
    Documentación interactiva. Los ejemplos usan datos ficticios; no introduzca credenciales reales en equipos compartidos.
</div>
<div id="swagger-ui"></div>

<script src="https://unpkg.com/swagger-ui-dist@5.17.14/swagger-ui-bundle.js" crossorigin></script>
<script>
    window.addEventListener('load', function () {
        window.ui = SwaggerUIBundle({
            url: '{{ route('docs.openapi') }}',
            dom_id: '#swagger-ui',
            deepLinking: true,
            displayRequestDuration: true,
            persistAuthorization: true,
            tryItOutEnabled: true,
            filter: true,
            tagsSorter: 'alpha',
            operationsSorter: 'alpha',
            requestInterceptor: function (request) {
                request.headers['Accept'] = 'application/json';
                return request;
            },
        });
    });
</script>
</body>
</html>
