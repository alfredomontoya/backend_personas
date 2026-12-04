# Implementar Bot de Telegram integrado con Laravel API

Actúa como un desarrollador senior especializado en Python, Laravel 13, APIs REST, Telegram Bot API y seguridad de aplicaciones.

## 1. Contexto del proyecto

Estoy trabajando en un proyecto Laravel 13 que ya tiene una API REST funcional para administrar y consultar personas.

- Proyecto Laravel: `E:\progra\backend_personas`
- Directorio del bot Python: `E:\progra\backend_personas\telegram-boot`
- Servidor local Laravel: `http://127.0.0.1:8000`
- Prefijo API: `/api/v1`
- Endpoint de búsqueda para Telegram:

`GET /api/v1/telegram/personas/buscar?q={consulta}&per_page=5`

La autenticación se realiza mediante Laravel Sanctum utilizando un token Bearer exclusivo para el bot.

El token del bot se genera mediante el comando Artisan existente:

`php artisan app:issue-token bot-telegram@local "app-http-bot" --ability=telegram:search`

No generar tokens automáticamente ni almacenar credenciales reales en el código.

## 2. Primera tarea: analizar el backend existente

Antes de escribir código, inspecciona el proyecto Laravel y localiza:

- La ruta de búsqueda de Telegram en `routes/api.php`.
- `PersonaController` o el controlador correspondiente.
- Middleware `VerifyTelegramSignature`.
- Middleware `EnsureTelegramUserAllowed`.
- Configuración de usuarios de Telegram autorizados.
- Configuración de firma HMAC y sus variables de entorno.
- Formato real de respuesta JSON del endpoint.
- Middleware de rate limiting.
- Sistema de auditoría y registro de consultas.

No inventes nombres de campos, estructuras JSON, configuraciones ni variables de entorno.

Utiliza el código existente como fuente de verdad.

No modifiques el backend Laravel salvo que sea estrictamente necesario y me expliques previamente el motivo.

## 3. Arquitectura del bot

Crear una aplicación Python independiente dentro de:

`telegram-boot/`

Utilizar:

- Python 3.12 o superior.
- python-telegram-bot.
- httpx.
- python-dotenv.
- Logging estándar de Python.

Utilizar Long Polling para recibir mensajes de Telegram.

No utilizar n8n, Flask, FastAPI, ngrok ni servicios externos adicionales.

El bot debe comunicarse con Laravel mediante HTTP utilizando `httpx.AsyncClient`.

## 4. Estructura de directorios

Crear una estructura modular y mantenible:

telegram-boot/
│
├── bot/
│   ├── __init__.py
│   ├── main.py
│   ├── config.py
│   ├── api/
│   │   ├── __init__.py
│   │   └── personas.py
│   ├── handlers/
│   │   ├── __init__.py
│   │   ├── start.py
│   │   ├── search.py
│   │   └── help.py
│   ├── keyboards/
│   │   ├── __init__.py
│   │   └── menus.py
│   └── utils/
│       ├── __init__.py
│       └── formatters.py
│
├── tests/
│   ├── __init__.py
│   ├── test_config.py
│   ├── test_formatters.py
│   └── test_api.py
│
├── .env
├── .env.example
├── .gitignore
├── requirements.txt
├── README.md
└── run.py

El entorno virtual debe crearse como `telegram-boot/venv/`, pero no debe incluirse en Git.

## 5. Configuración de variables de entorno

Crear `.env.example`:

TELEGRAM_BOT_TOKEN=
LARAVEL_API_URL=http://127.0.0.1:8000/api/v1
LARAVEL_API_TOKEN=
TELEGRAM_ADMIN_IDS=
TELEGRAM_SIGNATURE_ENABLED=false
TELEGRAM_WEBHOOK_SECRET=
API_TIMEOUT=15
LOG_LEVEL=INFO

Crear `.env` como archivo local ignorado por Git.

Validar las variables obligatorias al iniciar.

No imprimir tokens ni secretos en logs.

Si la firma HMAC está habilitada, implementar el mecanismo exactamente como lo espera el middleware Laravel existente.

No enviar firmas ficticias ni asumir el formato de firma sin revisar el código del backend.

## 6. Funcionalidades del bot

### /start

Mostrar un mensaje de bienvenida:

"Bienvenido al sistema de consulta de personal.

Puedes buscar personas ingresando:
- Número de CI.
- Nombre.
- Apellido.
- Nombre y apellido.

Escribe el dato que deseas consultar."

### /help

Mostrar instrucciones de uso.

### Búsqueda de personas

Cuando el usuario envíe un texto:

1. Validar que la consulta tenga al menos 2 caracteres.
2. Obtener el ID numérico del usuario de Telegram.
3. Enviar una solicitud GET a Laravel.
4. Utilizar el token Bearer configurado.
5. Enviar la cabecera `X-Telegram-User-Id`.
6. Enviar `q` y `per_page=5`.
7. Interpretar la respuesta JSON real.
8. Mostrar las coincidencias encontradas.

Endpoint:

GET {LARAVEL_API_URL}/telegram/personas/buscar

Parámetros:

- q: texto introducido por el usuario.
- per_page: 5.

### Presentación de resultados

Mostrar solamente los datos que el backend devuelve y que estén autorizados para exposición en Telegram.

No mostrar fechas de nacimiento, domicilios, teléfonos ni información sensible, salvo que el backend y el diseño de permisos lo autoricen expresamente.

Formato sugerido:

RESULTADOS DE BÚSQUEDA

1. Nombre: NOMBRE DE LA PERSONA
   CI: XXXXXXX
   Tipo: ITEM
   Puesto: ANALISTA
   Edificio: EDIFICIO CENTRAL

Mostrar hasta cinco coincidencias.

Si no existen coincidencias:

"No se encontraron personas con ese criterio de búsqueda."

Si hay más resultados de los permitidos:

"Se encontraron más coincidencias. Refina tu búsqueda."

No inventar información.

## 7. Seguridad

Implementar:

- Autenticación mediante token Bearer.
- Validación del ID de Telegram mediante el backend.
- Manejo de respuestas HTTP 401, 403, 422, 429 y 500.
- Timeout para solicitudes HTTP.
- Validación de mensajes vacíos.
- Protección ante consultas excesivamente largas.
- No almacenar información personal en archivos locales.
- No registrar tokens ni datos personales en logs.
- No permitir ejecutar comandos administrativos desde Telegram.
- No aceptar solicitudes de usuarios no autorizados.

La autorización definitiva debe realizarla Laravel mediante sus middleware existentes. No sustituirla por una simple comprobación local de Python.

## 8. Manejo de errores

El bot debe responder apropiadamente:

- 401: error de autenticación del servicio.
- 403: usuario de Telegram no autorizado o permisos insuficientes.
- 422: consulta inválida.
- 429: demasiadas consultas; solicitar esperar.
- 500: error interno del backend.
- Timeout: API temporalmente no disponible.
- Error de conexión: verificar que Laravel esté ejecutándose.

No mostrar al usuario mensajes técnicos que contengan credenciales, rutas internas o excepciones.

## 9. Configuración HTTP asíncrona

Implementar un cliente HTTP reutilizable.

No crear una nueva conexión HTTP por cada petición sin necesidad.

Cerrar correctamente el cliente cuando se detenga el bot.

Utilizar funciones asíncronas compatibles con la versión instalada de python-telegram-bot.

## 10. Pruebas

Crear pruebas unitarias para:

- Carga de configuración.
- Validación de consultas.
- Formateo de resultados.
- Respuesta sin coincidencias.
- Error 401.
- Error 403.
- Error 429.
- Timeout.
- Respuesta JSON inesperada.

Las pruebas de API deben utilizar mocks. No depender de que Laravel esté ejecutándose para las pruebas unitarias.

## 11. Documentación

Crear README.md en español con:

1. Requisitos.
2. Instalación de Python.
3. Creación del entorno virtual.
4. Instalación de dependencias.
5. Configuración de `.env`.
6. Cómo obtener el token de Telegram con BotFather.
7. Cómo generar el token Laravel mediante Artisan.
8. Cómo autorizar usuarios de Telegram en Laravel.
9. Cómo ejecutar el bot.
10. Cómo ejecutar pruebas.
11. Solución de errores frecuentes.
12. Cómo ejecutar Laravel y Telegram simultáneamente.

Incluir comandos específicos para PowerShell de Windows.

## 12. Git

Revisar el `.gitignore` principal del proyecto Laravel.

Asegurar que no se suban:

- telegram-boot/.env
- telegram-boot/venv/
- __pycache__/
- *.pyc
- logs privados.

No sobrescribir ni eliminar reglas existentes del `.gitignore`.

Mantener `.env.example` versionado.

## 13. Restricciones de implementación

- No modificar funcionalidades existentes de Laravel.
- No cambiar nombres de rutas.
- No cambiar el sistema de autenticación.
- No desactivar middleware.
- No modificar permisos existentes sin justificación.
- No guardar tokens reales en el repositorio.
- No inventar estructuras de respuesta de la API.
- No crear código duplicado.
- Mantener separación entre API, handlers, configuración y presentación.
- Utilizar tipado de Python cuando sea apropiado.
- Implementar manejo correcto de excepciones.
- Mantener el código sencillo, legible y mantenible.

## 14. Forma de trabajo

Trabaja directamente sobre el directorio `telegram-boot`.

Primero analiza el backend y presenta un resumen de los contratos y mecanismos de seguridad encontrados.

Después implementa los archivos del bot.

No te limites a mostrar ejemplos de código: crea realmente los archivos dentro del proyecto.

Al terminar:

1. Indica todos los archivos creados.
2. Indica las dependencias instaladas o pendientes.
3. Indica las variables que debo completar en `.env`.
4. Proporciona los comandos PowerShell para ejecutar el bot.
5. Ejecuta las pruebas automatizadas posibles.
6. Identifica cualquier requisito pendiente del backend para permitir la conexión.

No afirmes que la integración funciona si no has podido comprobarla.
