# API Personas

API REST en **Laravel 13** para registrar, consultar, buscar e importar personas. Está pensada para ser consumida por aplicaciones administrativas y por un bot de Telegram, con autenticación por token, autorización por abilities, auditoría y carga masiva desde XLSX/CSV.

- Documentación interactiva: `GET /docs/api` (Swagger UI).
- Contrato OpenAPI 3.1: `GET /docs/openapi.yaml`.
- Ejemplos con `curl`: [API_EXAMPLES.md](API_EXAMPLES.md).
- Colección HTTP para VS Code REST Client: [app.http](app.http).
- Modelo de seguridad: [SECURITY.md](SECURITY.md).
- Decisiones técnicas: [docs/DECISIONES.md](docs/DECISIONES.md).
- Informe final: [docs/INFORME.md](docs/INFORME.md).
- Checklist de despliegue: [docs/DESPLIEGUE.md](docs/DESPLIEGUE.md).

---

## 1. Requisitos

| Componente | Versión mínima |
| --- | --- |
| PHP | 8.3 (extensiones `pdo_mysql`, `mbstring`, `openssl`, `fileinfo`, `zip`) |
| Composer | 2.x |
| MySQL | 8.0+ (probado en 8.4) |
| Laravel | 13.x |
| Cola | driver `database` (incluido) |

No se requiere Node.js para ejecutar la API: el proyecto no compila assets.

---

## 2. Instalación

```bash
git clone <repositorio> backend-personas
cd backend-personas
composer install
cp .env.example .env
php artisan key:generate
```

Edite `.env` con los datos de conexión y ejecute las migraciones con el usuario DDL:

```bash
php artisan migrate --database=migrator --force
php artisan db:seed
```

> En Windows puede usar `copy .env.example .env` en lugar de `cp`.

### 2.1 Base de datos y usuarios MySQL

Se recomienda separar el usuario de ejecución del usuario de migraciones:

```sql
CREATE DATABASE backend_personas
  CHARACTER SET utf8mb4 COLLATE utf8mb4_0900_ai_ci;
CREATE DATABASE backend_personas_test
  CHARACTER SET utf8mb4 COLLATE utf8mb4_0900_ai_ci;

CREATE USER 'personas_app'@'localhost' IDENTIFIED BY '<password>';
GRANT SELECT, INSERT, UPDATE, DELETE, REFERENCES
  ON backend_personas.* TO 'personas_app'@'localhost';

CREATE USER 'personas_migrator'@'localhost' IDENTIFIED BY '<password>';
GRANT ALL PRIVILEGES ON backend_personas.* TO 'personas_migrator'@'localhost';
GRANT ALL PRIVILEGES ON backend_personas_test.* TO 'personas_migrator'@'localhost';
-- Solo si usará pruebas en paralelo (crea backend_personas_test_test_1, _test_2, ...)
GRANT ALL PRIVILEGES ON `backend\_personas\_test%`.* TO 'personas_migrator'@'localhost';

FLUSH PRIVILEGES;
```

`personas_app` se usa en tiempo de ejecución (`DB_USERNAME`). `personas_migrator` solo para DDL y pruebas (`MIGRATOR_DB_USERNAME` y `phpunit.xml`).

### 2.2 Variables de entorno

Las variables relevantes están documentadas en `.env.example`. Las principales:

| Variable | Descripción | Ejemplo |
| --- | --- | --- |
| `APP_ENV` / `APP_DEBUG` | Entorno y depuración. En producción `APP_DEBUG=false`. | `local` / `false` |
| `APP_URL` | URL base de la API. | `https://api.example.com` |
| `DB_*` | Conexión MySQL de ejecución. | `personas_app` |
| `MIGRATOR_DB_USERNAME/PASSWORD` | Usuario DDL para migraciones y tests. | `personas_migrator` |
| `SANCTUM_TOKEN_EXPIRATION` | Minutos de vida del token administrativo. | `43200` |
| `TELEGRAM_BOT_TOKEN_EXPIRATION` | Minutos de vida del token del bot. | `525600` |
| `QUEUE_CONNECTION` | Cola de importaciones. | `database` |
| `FILESYSTEM_DISK` | Disco privado para archivos importados. | `local` |
| `CORS_ALLOWED_ORIGINS` | Orígenes permitidos, separados por coma. | `https://panel.example.com` |
| `TELEGRAM_ALLOWED_USER_IDS` | Allowlist opcional del bot. Vacío = usar tabla. | `100200300` |
| `TELEGRAM_SIGNATURE_ENABLED` | Activa HMAC obligatorio del bot. | `true` |
| `TELEGRAM_WEBHOOK_SECRET` | Secreto HMAC (solo en `.env`). | cadena aleatoria |
| `TELEGRAM_QUERY_RETENTION_DAYS` | Retención del log de consultas. | `90` |
| `API_DOCS_ENABLED` | Habilita Swagger UI. | `true` |
| `API_DOCS_USERNAME/PASSWORD` | HTTP Basic opcional para la documentación. | — |
| `ADMIN_INITIAL_PASSWORD` | Contraseña inicial del admin para el seeder. | — |
| `CONSULTA_INITIAL_PASSWORD` | Contraseña inicial del usuario de consulta. | — |

Nunca versione `.env` ni incluya secretos en el código.

### 2.3 Seeders

`php artisan db:seed` crea:

- Edificios `EDIFICIO CENTRAL`, `EDIFICIO NORTE` y `EDIFICIO SUR`.
- 3 personas de ejemplo (incluye CI con ceros y complementos).
- Usuarios `admin@local` (`admin`), `usuario@local` (`consulta`) y `bot-telegram@local` (`service`).
- Usuarios Telegram autorizados de ejemplo (`100200300`, `100200301`, `100200302`).

Para poblar la base con datos de prueba (500 personas activas con CI `8000000`–`8000499`), ejecute el seeder demo:

```bash
php artisan db:seed --class=DemoPersonaSeeder
```

Es idempotente y **no** está incluido en `DatabaseSeeder`, por lo que no se ejecuta en producción.

Los seeders de usuarios exigen `ADMIN_INITIAL_PASSWORD` y `CONSULTA_INITIAL_PASSWORD` en `.env`.

---

## 3. Ejecución

```bash
# API
php artisan serve

# Worker de importaciones (en otra terminal)
php artisan queue:work --tries=3
```

En producción use un supervisor (systemd, Supervisor, etc.) para mantener `queue:work` activo y programe `php artisan schedule:run` cada minuto si usa tareas programadas (purga de logs de Telegram).

---

## 4. Autenticación

La API es **stateless** y usa tokens Bearer de Laravel Sanctum.

### 4.1 Obtener token

```bash
curl -X POST http://127.0.0.1:8000/api/v1/auth/token \
  -H "Accept: application/json" \
  -H "Content-Type: application/json" \
  -d '{"email":"admin@local","password":"<password>","device_name":"panel-web"}'
```

Respuesta:

```json
{
  "success": true,
  "message": "Token emitido correctamente.",
  "data": {
    "token_type": "Bearer",
    "access_token": "12|token-plano",
    "abilities": ["personas:read", "personas:write", "..."],
    "expires_at": "2027-01-02T12:00:00+00:00",
    "user": { "id": 1, "name": "Administrador", "email": "admin@local", "role": "admin", "activo": true }
  }
}
```

Envíe el token en cada solicitud:

```bash
-H "Authorization: Bearer 12|token-plano"
```

### 4.2 Roles y abilities

| Rol | Abilities |
| --- | --- |
| `admin` | `personas:read`, `personas:write`, `edificios:read`, `edificios:write`, `import:run`, `auditoria:read`, `notificaciones:read` |
| `consulta` | `personas:read`, `edificios:read` |
| `service` | `telegram:search` |

Al emitir un token se puede pedir un subconjunto de abilities del rol (`abilities`). La API intersecta con las permitidas y rechaza con `422` si el resultado queda vacío: nunca se puede escalar privilegio.

### 4.3 Revocar token

```bash
curl -X POST http://127.0.0.1:8000/api/v1/auth/logout \
  -H "Authorization: Bearer <token>" \
  -H "Accept: application/json"
```

---

## 5. Endpoints

Todas las rutas están bajo `/api/v1` y requieren `Authorization: Bearer <token>` salvo `health` y `auth/token`.

| Método | Ruta | Ability | Descripción |
| --- | --- | --- | --- |
| `GET` | `/health` | pública | Estado del servicio (también `/api/health`). |
| `POST` | `/auth/token` | pública | Emite token. Rate limit 5/min por correo + IP. |
| `GET` | `/auth/me` | autenticado | Usuario y abilities efectivas. |
| `POST` | `/auth/logout` | autenticado | Revoca el token actual. |
| `GET` | `/personas` | `personas:read` | Lista paginada con filtros. |
| `GET` | `/personas/buscar` | `personas:read` | Búsqueda por CI o nombre con coincidencias. |
| `POST` | `/personas` | `personas:write` | Registra persona. |
| `GET` | `/personas/{id}` | `personas:read` | Detalle. |
| `PUT` | `/personas/{id}` | `personas:write` | Reemplazo completo. |
| `PATCH` | `/personas/{id}` | `personas:write` | Actualización parcial. |
| `DELETE` | `/personas/{id}` | `personas:write` | Baja lógica (`activo=false` + soft delete). |
| `GET` | `/edificios` | `edificios:read` | Lista con `personas_count`. |
| `POST` | `/edificios` | `edificios:write` | Crea edificio. |
| `GET` | `/edificios/{id}` | `edificios:read` | Detalle. |
| `PUT/PATCH` | `/edificios/{id}` | `edificios:write` | Actualiza edificio. |
| `DELETE` | `/edificios/{id}` | `edificios:write` | Baja lógica. |
| `GET` | `/telegram/personas/buscar` | `telegram:search` | Búsqueda para el bot. |
| `GET` | `/importaciones` | `import:run` | Lista importaciones. |
| `POST` | `/importaciones` | `import:run` | Sube XLSX/CSV y encola el procesamiento. |
| `GET` | `/importaciones/{id}` | `import:run` | Estado, resumen y errores por fila. |
| `GET` | `/auditoria` | `auditoria:read` | Historial de cambios. |
| `GET` | `/notificaciones` | `notificaciones:read` | Lista notificaciones. |
| `PATCH` | `/notificaciones/{id}/leida` | `notificaciones:read` | Marca como leída. |

### 5.1 Filtros y paginación

Listados (`personas`, `edificios`, `importaciones`, `auditoria`, `notificaciones`):

- `page` ≥ 1, `per_page` entre 1 y 100.
- `sort` y `direction` según la lista.
- Respuesta con `data[]` y `meta` (`current_page`, `per_page`, `total`, `last_page`).

`personas` admite `ci`, `nombre`, `edificio_id`, `tipo` (`ITEM`/`CONTRATO`) y `activo`. `edificios` admite `nombre` y `activo`. `auditoria` y `notificaciones` admiten fechas `desde`/`hasta`.

`personas/buscar` admite `q` (obligatorio, 2–100 caracteres), `activo` (default `true`), `page` y `per_page` (1–100, default 15).

### 5.2 CI y complemento

- `ci` solo admite dígitos (`^\d{1,20}$`) y conserva ceros a la izquierda.
- `ci_complemento` es opcional, máximo 10 caracteres (`A-Z`, `a-z`, `0-9`, `-`) y se normaliza a mayúsculas.
- La unicidad es por la pareja `(ci, ci_complemento)`: `1234567` y `1234567-1A` pueden coexistir.

### 5.3 Búsqueda por CI o nombre

`GET /personas/buscar?q=<término>` unifica la búsqueda del panel:

- Si `q` parece un CI (`123`, `123-1A`, `123 1A`), prioriza el CI exacto y luego los que empiezan con ese valor.
- Si parece un nombre, exige que todos los tokens aparezcan en `nombre_normalizado` (sin tildes ni mayúsculas) y prioriza el nombre completo exacto.
- `activo=true` por defecto; `activo=false` devuelve solo las personas dadas de baja lógica.
- Respuesta paginada estándar con `PersonaResource`.
- Requiere `personas:read`; el token del bot (`telegram:search`) no tiene acceso.

```bash
curl "http://127.0.0.1:8000/api/v1/personas/buscar?q=jose%20alvarez&per_page=15" \
  -H "Authorization: Bearer <token>" \
  -H "Accept: application/json"
```

---

## 6. Búsqueda para Telegram

```bash
curl "http://127.0.0.1:8000/api/v1/telegram/personas/buscar?q=jose%20alvarez&per_page=5" \
  -H "Authorization: Bearer <token-del-bot>" \
  -H "X-Telegram-User-Id: 100200300" \
  -H "Accept: application/json"
```

- Requiere token con `telegram:search`.
- `X-Telegram-User-Id` debe ser un ID numérico autorizado en la tabla `telegram_usuarios_autorizados` o en `TELEGRAM_ALLOWED_USER_IDS`.
- Si `TELEGRAM_SIGNATURE_ENABLED=true`, agregue `X-Telegram-Timestamp` y `X-Telegram-Signature` (HMAC-SHA256 de `timestamp.cuerpo`).
- `q` admite CI completo, CI con complemento o nombre; mínimo 2 y máximo 100 caracteres.
- `per_page` entre 1 y 10 (por defecto 10).
- Solo devuelve personas activas y **no** expone `fecha_nacimiento`.
- Prioridad: CI exacto → nombre completo exacto → resto de coincidencias.

La respuesta usa un contrato propio:

```json
{
  "success": true,
  "message": "Coincidencias encontradas",
  "total": 1,
  "data": [
    { "id": 1, "ci": "4725253", "nombre": "JOSÉ ÁLVAREZ", "edificio": "EDIFICIO CENTRAL", "tipo": "ITEM", "puesto": "ANALISTA" }
  ],
  "pagination": { "current_page": 1, "last_page": 1, "per_page": 10 }
}
```

Cada consulta se registra en `telegram_consultas`. La purga se ejecuta con `php artisan app:purge-telegram-logs` según `TELEGRAM_QUERY_RETENTION_DAYS`.

---

## 7. Importación masiva

`POST /api/v1/importaciones` recibe `multipart/form-data` con el campo `archivo` (XLSX, CSV o TXT, máximo 10 MB). Responde `202` y encola `ProcesarImportacion`.

### 7.1 Columnas

Obligatorias: `ci`, `nombre`, `tipo`.

Opcionales: `ci_complemento`, `edificio` o `edificio_id`, `puesto`, `fecha_nacimiento`, `activo`.

Se aceptan alias de encabezado como `carnet`, `documento`, `nombre_completo`, `complemento`, `cargo`, `fecha_nac` o `estado`.

Formatos soportados:

- `tipo`: `ITEM` o `CONTRATO` (sin distinguir mayúsculas).
- `fecha_nacimiento`: `Y-m-d`, `d/m/Y`, `d-m-Y`, `Y/m/d` o fecha serial de Excel.
- `activo`: `1/0`, `true/false`, `si/no`, `activo/inactivo`.
- `edificio`: nombre sin distinguir mayúsculas ni tildes; `edificio_id` tiene prioridad.
- CSV: UTF-8 con o sin BOM, Windows-1252 y delimitador `,` o `;`.

### 7.2 Comportamiento

- Upsert por `(ci, ci_complemento)`: si existe, actualiza; si estaba eliminado lógicamente, lo restaura.
- Duplicados dentro del archivo se reportan por fila y no se procesan dos veces.
- Un error de validación en una fila **no** detiene las demás.
- Cada fila se guarda en su propia transacción.
- Errores en `importacion_errores` con `fila`, `columna`, `mensaje` y snapshot de datos.
- Reimportar el mismo archivo (mismo SHA-256) del mismo usuario devuelve `422` mientras esté pendiente, procesando o completado.

### 7.3 Consultar estado

```bash
curl "http://127.0.0.1:8000/api/v1/importaciones/1?errores_per_page=50" \
  -H "Authorization: Bearer <token-admin>" \
  -H "Accept: application/json"
```

Estados: `pendiente`, `procesando`, `completada`, `fallida`. El detalle incluye contadores, duración, resumen y errores paginados.

---

## 8. Códigos HTTP y errores

| Código | Significado |
| --- | --- |
| `200` | Consulta o actualización correcta. |
| `201` | Recurso creado. |
| `202` | Importación aceptada en cola. |
| `204` | Baja correcta, sin cuerpo. |
| `400` | Solicitud inválida no cubierta por validación. |
| `401` | Token ausente, inválido o expirado; credenciales incorrectas. |
| `403` | Token sin ability, usuario Telegram no autorizado o política denegada. |
| `404` | Recurso inexistente. |
| `405` | Método HTTP no permitido. |
| `422` | Error de validación o regla de negocio (p. ej. reimportación). |
| `429` | Rate limit excedido; incluye `Retry-After`. |
| `500` | Error interno; en producción no expone detalles. |

Formato estándar:

```json
{
  "success": false,
  "message": "Los datos enviados no son válidos.",
  "errors": {
    "ci": ["El CI es obligatorio."],
    "tipo": ["El tipo debe ser ITEM o CONTRATO."]
  }
}
```

Rate limit (`429`):

```json
{
  "success": false,
  "message": "Demasiadas solicitudes. Intente nuevamente más tarde.",
  "retry_after": 42
}
```

---

## 9. Documentación de la API

- Swagger UI: <http://127.0.0.1:8000/docs/api>
- OpenAPI YAML: <http://127.0.0.1:8000/docs/openapi.yaml>

Se habilitan por defecto fuera de producción. En producción configure:

```dotenv
APP_ENV=production
API_DOCS_ENABLED=false
```

Si necesita exponerlas, active `API_DOCS_ENABLED=true` y defina `API_DOCS_USERNAME` y `API_DOCS_PASSWORD` para exigir HTTP Basic.

### Colección `app.http`

El archivo [`app.http`](app.http) contiene todos los endpoints ordenados por flujo (salud, autenticación, personas, edificios, bot, importaciones, auditoría, notificaciones y errores) para usarlo con la extensión **REST Client** de VS Code:

1. `php artisan serve`
2. Ejecutar el bloque `Login admin` (guarda el token en `{{adminToken}}`).
3. Opcional: `php artisan db:seed --class=DemoPersonaSeeder` crea 500 personas para probar la búsqueda.
4. Ejecutar `Login admin` y luego los bloques `Buscar ...` de la sección 3.
5. Ejecutar `Crear persona` antes de las operaciones por ID.
6. Para el bot, emitir el token y pegarlo en `@botToken`:

```bash
php artisan app:issue-token bot-telegram@local "app-http-bot" --ability=telegram:search
```

Las contraseñas se leen de `.env` con `{{$dotenv ADMIN_INITIAL_PASSWORD}}` y `{{$dotenv CONSULTA_INITIAL_PASSWORD}}`; no se versionan valores reales. Los CSV de ejemplo para importar están en `docs/ejemplos/`.

---

## 10. Pruebas

```bash
php artisan test
php artisan test --filter=ImportacionTest
php artisan test --parallel --processes=2
vendor/bin/pint --test
```

Los tests usan `backend_personas_test` con el usuario `personas_migrator` (ver `phpunit.xml`) y `RefreshDatabase`.

- **Pruebas en paralelo:** requieren el grant sobre `backend_personas_test%` mostrado en la sección 2.1, porque ParaTest crea una base por proceso (`backend_personas_test_test_1`, etc.). Resultado verificado: `93 tests, 402 assertions`.
- **Cobertura:** `php artisan test --coverage` requiere Xdebug o PCOV instalados; si no están disponibles, Laravel responde `Code coverage driver not available`. La suite funcional no depende de la cobertura.

---

## 11. Estructura relevante

```text
app/
  Http/Controllers/Api/V1/    Controladores delgados
  Http/Requests/              Validación (Form Requests)
  Http/Resources/             Serialización JSON
  Http/Middleware/            Seguridad, Telegram, JSON
  Services/                   Lógica de negocio y transacciones
  Jobs/                       ProcesarImportacion
  Models/                     Eloquent
  Policies/                   Autorización por recurso
  Enums/                      Roles, tipos, estados
docs/
  openapi.yaml                Contrato OpenAPI 3.1
  DECISIONES.md               Decisiones técnicas
database/
  migrations/                 Esquema InnoDB
  seeders/                    Datos iniciales
routes/
  api.php                     Rutas /api/v1
  web.php                     Swagger UI
```

---

## 12. Operación

- Mantenga `APP_DEBUG=false` en producción y `APP_ENV=production`.
- Ejecute `php artisan config:cache route:cache` tras cada despliegue.
- Use HTTPS; la aplicación fuerza `https` en producción.
- Mantenga el worker de cola supervisado.
- Programe `php artisan schedule:run` cada minuto.
- Rote tokens y secretos según [SECURITY.md](SECURITY.md).
