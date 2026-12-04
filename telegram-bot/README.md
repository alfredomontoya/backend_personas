# Bot de Telegram — Consulta de Personas

Aplicación Python independiente que consulta el directorio de personas de la API
Laravel mediante long polling de Telegram y `httpx.AsyncClient`.

> El enunciado original menciona `telegram-boot/`; el directorio confirmado para
> este proyecto es **`telegram-bot/`**. El bot vive aquí y solo requirió ampliar
> `PersonaBusquedaResource`; no se añadieron rutas, permisos ni endpoints.

## 1. Requisitos

- Windows con PowerShell (los comandos de esta guía son para PowerShell).
- Python 3.12 o superior.
- Laravel 13 con la API en `http://127.0.0.1:8000`.
- MySQL 8 en ejecución (lo usa Laravel).
- Un bot creado con **@BotFather**.
- Un token Sanctum exclusivo del bot con la ability `telegram:search`.
- El ID de Telegram del usuario autorizado registrado en la tabla
  `telegram_usuarios_autorizados` con `activo = true`.

## 2. Instalación de Python

Comprueba la versión instalada:

```powershell
python --version
```

Debe ser `3.12` o superior. Si Windows no reconoce `python`, instala Python desde
<https://www.python.org/downloads/windows/> y marca la opción **Add python.exe to
PATH** durante la instalación.

## 3. Creación del entorno virtual

```powershell
cd E:\progra\backend_personas\telegram-bot
python -m venv venv
.\venv\Scripts\Activate.ps1
```

Si PowerShell bloquea la activación:

```powershell
Set-ExecutionPolicy -Scope Process -ExecutionPolicy Bypass
.\venv\Scripts\Activate.ps1
```

El entorno `venv/` está ignorado por Git y no debe versionarse.

## 4. Instalación de dependencias

```powershell
python -m pip install --upgrade pip
pip install -r requirements.txt
```

Dependencias de producción:

- `python-telegram-bot`
- `httpx`
- `python-dotenv`

Para desarrollo y pruebas:

```powershell
pip install -r requirements-dev.txt
```

## 5. Configuración de `.env`

Copia la plantilla y edítala:

```powershell
Copy-Item .env.example .env
notepad .env
```

Variables:

| Variable | Obligatoria | Descripción |
| --- | --- | --- |
| `TELEGRAM_BOT_TOKEN` | Sí | Token entregado por BotFather |
| `LARAVEL_API_URL` | No | URL base de la API, por defecto `http://127.0.0.1:8000/api/v1` |
| `LARAVEL_API_TOKEN` | Sí | Token Sanctum exclusivo del bot |
| `TELEGRAM_ADMIN_IDS` | No | IDs de administradores separados por comas; reservado, no autoriza búsquedas por sí solo |
| `TELEGRAM_SIGNATURE_ENABLED` | No | Activa la firma HMAC (`false` por defecto) |
| `TELEGRAM_WEBHOOK_SECRET` | Si HMAC | Secreto compartido con Laravel |
| `API_TIMEOUT` | No | Timeout HTTP en segundos (`15` por defecto) |
| `LOG_LEVEL` | No | `DEBUG`, `INFO`, `WARNING`, `ERROR` o `CRITICAL` |

El archivo `.env` está ignorado por Git. Nunca subas tokens reales al
repositorio ni los escribas en el código.

## 6. Token de Telegram con BotFather

1. Abre Telegram y busca `@BotFather`.
2. Envía `/newbot`.
3. Elige un nombre y un usuario para el bot.
4. Copia el token que devuelve BotFather en `TELEGRAM_BOT_TOKEN`.

El token tiene la forma `123456789:ABCdef...`. No lo compartas.

## 7. Token Laravel mediante Artisan

Desde la raíz del proyecto Laravel:

```powershell
cd E:\progra\backend_personas
php artisan app:issue-token bot-telegram@local "app-http-bot" --ability=telegram:search
```

Copia el token que se imprime **una sola vez** en `LARAVEL_API_TOKEN`. No uses el
token de un administrador ni el token que aparece en `app.http`.

El comando requiere que exista el usuario `bot-telegram@local` con rol `service`
(el seeder `UsuarioSeeder` lo crea). Los tokens de servicio tienen una vigencia
de 365 días; cuando expiren, genera uno nuevo con el mismo comando.

Comprueba que Laravel responde:

```powershell
Invoke-RestMethod http://127.0.0.1:8000/api/v1/health
```

## 8. Autorizar usuarios de Telegram en Laravel

La autorización final la hace Laravel en el middleware `telegram.allowed`. El
usuario debe existir en `telegram_usuarios_autorizados` con `activo = true`.

El usuario puede obtener su ID con el comando `/id` del bot o con `@userinfobot`.

Con Tinker:

```powershell
cd E:\progra\backend_personas
php artisan tinker
```

```php
\App\Models\TelegramUsuarioAutorizado::updateOrCreate(
    ['telegram_user_id' => 123456789],
    ['nombre' => 'Nombre del usuario', 'activo' => true],
);
```

O directamente en MySQL:

```sql
INSERT INTO telegram_usuarios_autorizados
    (telegram_user_id, nombre, activo, created_at, updated_at)
VALUES
    (123456789, 'Nombre del usuario', 1, NOW(), NOW())
ON DUPLICATE KEY UPDATE activo = 1;
```

> Si `TELEGRAM_ALLOWED_USER_IDS` está configurada en Laravel, el ID debe estar
> **además** en esa lista. La allowlist no sustituye a la tabla.

## 9. Ejecutar el bot

Con Laravel y MySQL en ejecución:

```powershell
cd E:\progra\backend_personas\telegram-bot
.\venv\Scripts\Activate.ps1
python run.py
```

El bot usa **long polling**: no necesita URL pública, webhook, ngrok ni túneles.

Comandos disponibles:

| Comando | Descripción |
| --- | --- |
| `/start` | Bienvenida e instrucciones |
| `/help` | Ayuda de uso |
| `/id` | Muestra el ID de Telegram del remitente |
| Texto libre | Busca por CI, nombre o apellido |

### Flujo de resultados

1. La búsqueda devuelve una **lista resumida** con el nombre y el CI de cada
   persona, hasta 5 por página.
2. Cada persona es un botón; al pulsarlo se envía en un **mensaje nuevo** su
   ficha completa: CI con complemento, nombre, fecha de nacimiento, edificio,
   tipo, puesto, estado, fecha de registro y fecha de actualización.
3. Si hay varias páginas aparecen los botones `‹ Anterior` y `Siguiente ›`.
4. La lista y sus botones caducan a los **15 minutos**. Una búsqueda nueva
   invalida los botones de la búsqueda anterior.

También puedes iniciar el módulo directamente:

```powershell
python -m bot.main
```

## 10. Ejecutar pruebas

```powershell
cd E:\progra\backend_personas\telegram-bot
.\venv\Scripts\Activate.ps1
python -m pytest -q
```

Las pruebas usan `httpx.MockTransport`; no necesitan Laravel ni Telegram en
ejecución. Cubren configuración, validación de consultas, formateo de listas y
fichas, teclados inline, paginación, vencimiento de la lista, respuestas sin
coincidencias, `401`, `403`, `422`, `429`, `500`, timeout, error de conexión y
JSON inesperado.

## 11. Solución de errores frecuentes

| Síntoma | Causa probable | Solución |
| --- | --- | --- |
| `Configuración inválida: Falta ...` | `.env` incompleto | Completa `TELEGRAM_BOT_TOKEN` y `LARAVEL_API_TOKEN` |
| `InvalidToken` al iniciar | Token de BotFather incorrecto | Copia de nuevo el token desde BotFather |
| `Conflict: terminated by other getUpdates` | Hay otra instancia del bot | Cierra la otra instancia |
| `No estás autorizado` (403) | Usuario no registrado o inactivo | Agrégalo a `telegram_usuarios_autorizados` |
| `No estás autorizado` con allowlist | ID fuera de `TELEGRAM_ALLOWED_USER_IDS` | Añade el ID o vacía la variable |
| `El servicio no está autenticado` (401) | Token Sanctum vencido/revocado | Genera un token nuevo con Artisan |
| `No se pudo conectar` | Laravel no está ejecutándose | Inicia `php artisan serve` |
| Timeout | API lenta o URL incorrecta | Revisa `LARAVEL_API_URL` y `API_TIMEOUT` |
| `Demasiadas consultas` (429) | Límite 60/min o 300/h | Espera el tiempo indicado |
| Error de firma | `TELEGRAM_WEBHOOK_SECRET` distinto | Iguala el secreto y ejecuta `php artisan config:clear` |
| `La lista expiró` al pulsar un botón | Pasaron más de 15 minutos o se reinició el bot | Realiza la búsqueda nuevamente |
| Los botones no responden | `allowed_updates` sin `callback_query` | Usa la versión actual del bot y reinícialo |
| `ModuleNotFoundError: bot` | Ejecución desde otra carpeta | Ejecuta desde `telegram-bot/` con el venv activo |
| Acentos o HTML raros | Datos con `<`, `>` o `&` | El bot ya escapa HTML; revisa el dato en la API |

## 12. Ejecutar Laravel y Telegram simultáneamente

Abre dos terminales de PowerShell.

**Terminal 1 — Laravel:**

```powershell
cd E:\progra\backend_personas
php artisan serve
```

**Terminal 2 — Bot:**

```powershell
cd E:\progra\backend_personas\telegram-bot
.\venv\Scripts\Activate.ps1
python run.py
```

Asegúrate de que MySQL esté iniciado antes de levantar Laravel. No necesitas
`php artisan queue:work` para las búsquedas del bot.

## Contrato de la API

```http
GET {LARAVEL_API_URL}/telegram/personas/buscar?q={consulta}&per_page=5&page={pagina}
Authorization: Bearer {LARAVEL_API_TOKEN}
X-Telegram-User-Id: {id del remitente}
Accept: application/json
```

`per_page` es fijo en 5. `page` solo se envía a partir de la segunda página; si
se omite, Laravel devuelve la primera.

Respuesta real:

```json
{
  "success": true,
  "message": "Coincidencias encontradas",
  "total": 1,
  "data": [
    {
      "id": 1,
      "ci": "4725253",
      "ci_complemento": "1A",
      "nombre": "JOSÉ ÁLVAREZ",
      "fecha_nacimiento": "1985-03-15",
      "edificio": "EDIFICIO CENTRAL",
      "tipo": "ITEM",
      "puesto": "ANALISTA",
      "activo": true,
      "created_at": "2026-12-03T23:02:30-04:00",
      "updated_at": "2026-12-04T08:15:00-04:00"
    }
  ],
  "pagination": { "current_page": 1, "last_page": 1, "per_page": 5 }
}
```

La lista usa `nombre`, `ci` y `ci_complemento`. La ficha usa además
`fecha_nacimiento`, `edificio`, `tipo`, `puesto`, `activo`, `created_at` y
`updated_at`. Los campos ampliados se añadieron a `PersonaBusquedaResource`; no
se creó un endpoint de detalle.

## Firma HMAC opcional

Si en Laravel se activa:

```dotenv
TELEGRAM_SIGNATURE_ENABLED=true
TELEGRAM_WEBHOOK_SECRET=<secreto-compartido>
```

el bot debe usar exactamente los mismos valores en su `.env`. En cada GET envía:

- `X-Telegram-Timestamp`: timestamp Unix en segundos.
- `X-Telegram-Signature`: `hex(HMAC-SHA256(secreto, "{timestamp}."))`.

El cuerpo crudo de un GET es vacío, por eso el mensaje firmado termina en punto.
La tolerancia del backend es `TELEGRAM_SIGNATURE_TOLERANCE` (300 segundos por
defecto). Después de cambiar configuración en Laravel:

```powershell
php artisan config:clear
```

## Estructura del proyecto

```text
telegram-bot/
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
│   │   ├── details.py
│   │   └── help.py
│   ├── keyboards/
│   │   ├── __init__.py
│   │   └── menus.py
│   └── utils/
│       ├── __init__.py
│       ├── formatters.py
│       └── state.py
├── tests/
│   ├── __init__.py
│   ├── test_config.py
│   ├── test_formatters.py
│   ├── test_keyboards.py
│   ├── test_details.py
│   ├── test_search.py
│   └── test_api.py
├── .env
├── .env.example
├── .gitignore
├── PROMPT.md
├── PLAN.md
├── README.md
├── pytest.ini
├── requirements.txt
├── requirements-dev.txt
└── run.py
```

## Seguridad

- `.env` y `venv/` están ignorados por Git.
- El token de BotFather y el token Sanctum son secretos distintos.
- No se registran tokens, secretos, consultas ni nombres en los logs.
- El bot no guarda información personal en archivos locales.
- La lista activa vive solo en memoria (`context.user_data`) y caduca a los
  15 minutos; al reiniciar el bot desaparece.
- El `callback_data` de los botones contiene solo un token aleatorio, el número
  de página y el índice; nunca nombres, CI ni otros datos personales.
- La autorización definitiva siempre la realiza Laravel.
- No existen comandos administrativos expuestos por Telegram.
- Rota el token Sanctum periódicamente y revoca el que ya no se use.
- El token real que aparece en `app.http` del proyecto Laravel debe rotarse.
