# Plan de ejecución — API REST de Personas (Laravel 13)

> Basado en `promt.md`. Este plan convierte los requisitos en etapas ejecutables, con criterios de aceptación verificables.
> **Eje central:** conexión segura y autenticación en dos planos: (a) acceso a la API con tokens Bearer + abilities + rate limiting, y (b) conexión a MySQL con usuario de mínimo privilegio y secretos fuera del código.

---

## 1. Diagnóstico del entorno (verificado, no asumido)

| Componente | Estado verificado |
|---|---|
| Directorio `D:\progra\backend-personas` | Solo contiene `promt.md`. **No hay proyecto Laravel ni repo Git.** |
| PHP | 8.3.28 CLI (ZTS), cumple `^8.3` que exige Laravel 13. |
| Extensiones PHP | `pdo_mysql`, `mbstring`, `openssl`, `tokenizer`, `xml`, `ctype`, `json`, `bcmath`, `fileinfo`, `gd`, `zip`, `intl` presentes. |
| Composer | 2.10.2. |
| Node / npm | 24.19.0 / npm disponible. |
| MySQL | 8.4.7 en `C:\wamp64\bin\mysql\mysql8.4.7\bin\mysql.exe`; puerto **3306 abierto**. `mysql` **no está en el PATH**. |
| Laravel 13 | Disponible (v13.45.0), requiere `php: ^8.3`. |

**Consecuencias para el plan:**
- Hay que crear el esqueleto Laravel dentro de un directorio no vacío: se genera en una carpeta temporal y se mueve, conservando `promt.md`.
- Inicializar Git desde el inicio (el prompt lo exige y hoy no existe).
- Usar la ruta absoluta de MySQL o agregarla al PATH para las verificaciones manuales.
- Crear la base de datos y un usuario dedicado (no usar `root`) antes de migrar.

---

## 2. Alcance y decisiones de arquitectura

### 2.1 Estructura general
- Laravel 13 + API REST versionada (`/api/v1`), sin vistas.
- MySQL 8.4 con `utf8mb4` / `utf8mb4_0900_ai_ci` (case- y accent-insensitive nativo).
- Autenticación: **Sanctum personal access tokens** (Bearer). Sesiones/cookies deshabilitadas para la API.
- Capas: `Controller → FormRequest → Service → Model/Repository → API Resource`. Sin lógica de negocio en controladores.
- Respuestas JSON homogéneas con `success`, `message`, `data`, `meta`/`pagination` y errores con `errors`.
- OpenAPI 3.1 + Swagger UI vía `dedoc/scramble` (genera desde rutas y Form Requests). *Fallback:* `darkaonline/l5-swagger` si Scramble no soporta Laravel 13 al momento de instalar.
- Excel: `maatwebsite/excel` si es compatible con Laravel 13; *fallback* `phpoffice/phpspreadsheet` + `league/csv` con un `ImportService` propio.
- Cola: `database` driver para importaciones pesadas (sin Redis obligatorio).

### 2.2 Arquitectura de autenticación (decisión clave)
No se usan tokens “mágicos” ni secretos en código. Se modelan **identidades de servicio** y **abilities**:

| Identidad | Rol | Uso | Abilities |
|---|---|---|---|
| `admin@local` | `admin` | Administrador: registra, edita, desactiva/elimina y consulta notificaciones de registro/edición | `personas:read`, `personas:write`, `edificios:read`, `edificios:write`, `import:run`, `auditoria:read`, `notificaciones:read` |
| `usuario@local` | `consulta` | Usuario normal: **solo búsquedas/lectura**, sin escritura ni notificaciones | `personas:read` |
| `bot-telegram@local` | `service` | Bot de Telegram: solo búsqueda especializada | `telegram:search` |

**Reglas de autorización explícitas (criterio de aceptación):**
- El **administrador** es el único que puede `POST/PUT/PATCH/DELETE` en personas y edificios, importar y leer notificaciones/auditoría.
- El **usuario normal** solo puede ejecutar búsquedas y lecturas (`GET /personas`, `GET /personas/buscar`, `GET /personas/{id}`, `GET /edificios`). Cualquier intento de escritura o de abrir notificaciones → `403`.
- El **bot** solo puede llamar `GET /telegram/personas/buscar`; cualquier otra ruta → `403`.
- La autorización se aplica por **ability del token**, no por ocultar rutas. Se prueba explícitamente en la suite (403 cruzados entre los tres roles).

- Cada token se emite con **abilities** y **expiración**. Sanctum guarda solo el hash; el texto plano se muestra una única vez.
- Se prohíbe a `bot-telegram` cualquier ruta de escritura, aunque conozca la URL: la autorización es por ability, no por ruta oculta.
- Los tokens de servicio se emiten con un comando artisan, nunca en seeders ni en `.env`.

---

## 3. Diseño de seguridad (núcleo del requerimiento)

### 3.1 Capas de seguridad de la conexión
1. **TLS/HTTPS**: `URL::forceScheme('https')` en producción, HSTS, cookies `Secure`/`HttpOnly`/`SameSite=Lax` (aunque la API no use cookies), `TrustProxies` configurado para el proxy real.
2. **Sanctum Bearer token**: `Authorization: Bearer <token>`; tokens hasheados en BD, expiración y revocación individual.
3. **Abilities por token**: middleware `auth:sanctum` + `abilities:...` (nativo de Sanctum) en cada grupo de rutas.
4. **Rate limiting** nombrado por canal (ver 3.4).
5. **Cabeceras de hardening** (middleware `SecurityHeaders`): `X-Content-Type-Options: nosniff`, `X-Frame-Options: DENY`, `Referrer-Policy: no-referrer`, `Content-Security-Policy: default-src 'none'`, `Cache-Control: no-store` en respuestas con datos personales.
6. **CORS cerrado**: solo orígenes explícitos en `config/cors.php`; sin `*` en producción.
7. **Errores sin filtración**: `APP_DEBUG=false` en producción; `Handler` devuelve JSON genérico, sin trazas ni SQL.
8. **Límite de payload y validación estricta**: Form Requests con `max`, `regex`, `exists`, `Enum`; sin `$request->all()` en `create/update`.

### 3.2 Doble autenticación para Telegram (recomendada)
El bot no se autentica solo con el token; se valida también la identidad del usuario final:
1. `Authorization: Bearer <token del bot>` → autentica el servicio.
2. `X-Telegram-User-Id: <id>` → identifica al usuario de Telegram.
3. Middleware `EnsureTelegramUserAllowed` compara el ID contra `telegram_usuarios_autorizados` (y/o allowlist en config). Si no está autorizado → `403`.
4. **Firma HMAC opcional por request** (defensa en profundidad): `X-Telegram-Signature: HMAC-SHA256(timestamp + "." + rawBody, TELEGRAM_WEBHOOK_SECRET)` + `X-Telegram-Timestamp` con ventana de ±300 s y protección anti-replay. Activable por config (`TELEGRAM_SIGNATURE_ENABLED`).
5. Todo se registra en `telegram_consultas` (token usado, usuario de Telegram, término, cantidad de resultados, IP, fecha).

### 3.3 Matriz endpoint ↔ autenticación ↔ ability

| Endpoint | Auth | Ability | Rate limit |
|---|---|---|---|
| `POST /api/v1/auth/token` | Público (credenciales) | — | `login` 5/min por IP+email |
| `POST /api/v1/auth/logout` | Sanctum | — (revoca token actual) | `admin` |
| `GET /api/v1/auth/me` | Sanctum | — | `admin` |
| `GET /api/v1/personas`, `GET /api/v1/personas/buscar`, `GET /api/v1/personas/{id}` | Sanctum | `personas:read` (admin **y** usuario normal) | `admin` / `normal` |
| `POST/PUT/PATCH/DELETE /api/v1/personas*` | Sanctum | `personas:write` (**solo admin**) | `admin` |
| `GET /api/v1/edificios`, `GET /api/v1/edificios/{id}` | Sanctum | `edificios:read` (admin **y** usuario normal) | `admin` / `normal` |
| `POST/PUT/DELETE /api/v1/edificios*` | Sanctum | `edificios:write` (**solo admin**) | `admin` |
| `GET /api/v1/notificaciones`, `PATCH /api/v1/notificaciones/{id}/leida` | Sanctum | `notificaciones:read` (**solo admin**) | `admin` |
| `GET /api/v1/auditoria` | Sanctum | `auditoria:read` (**solo admin**) | `admin` |
| `POST /api/v1/importaciones` | Sanctum | `import:run` (**solo admin**) | `import` 5/min |
| `GET /api/v1/importaciones/{id}` | Sanctum | `import:run` (**solo admin**) | `admin` |
| `GET /api/v1/telegram/personas/buscar` | Sanctum + Telegram | `telegram:search` (**solo bot**) | `telegram` 60/min por usuario TG |
| `GET /api/v1/health` (opcional) | Público | — | `public` 30/min |

> **Usuario normal = solo búsquedas:** obtiene `personas:read` y `edificios:read`, pero no `personas:write`, ni `notificaciones:read`, ni `auditoria:read`, ni `import:run`. Sus tokens se emiten únicamente con esas dos abilities y el middleware `abilities:` las exige por ruta.

> Ninguna ruta de datos queda pública. La única pública es la emisión de token (con credenciales + rate limit) y, si se aprueba, health.

### 3.4 Rate limiting (named limiters en `AppServiceProvider`)
- `login`: 5 por minuto por `IP|email` → `429` con `Retry-After`.
- `telegram`: 60 por minuto por `telegram_user_id + token_id`; 300/hora como techo.
- `admin`: 120 por minuto por usuario.
- `import`: 5 por minuto por usuario.
- `public`: 30 por minuto por IP.
- Respuesta 429 en JSON (`success=false`, `message`, `retry_after`) y cabeceras `X-RateLimit-*`.

### 3.5 Ciclo de vida de tokens
- Comando `php artisan app:issue-token {user} --name= --abilities= --expires=` (idempotente, no imprime el token en logs).
- Expiración: bot 365 días (rotación programada); admin 30 días; viewer 30 días.
- `POST /auth/logout` revoca el token actual; comando `app:revoke-token` para emergencias.
- Auditoría de emisión/revocación en log de aplicación (sin token).
- `SANCTUM_TOKEN_EXPIRATION` configurable; job/command de limpieza de tokens expirados.

### 3.6 Conexión segura a MySQL
- **Usuario dedicado** `personas_app` con grants mínimos: `SELECT, INSERT, UPDATE, DELETE` sobre el esquema; sin `DROP`, `ALTER`, `GRANT`, `FILE`, `SUPER`. Migraciones con un usuario distinto o en ventana controlada.
- Contraseña fuerte generada y almacenada solo en `.env` (nunca en Git, seeders, docs ni código).
- `DB_HOST=127.0.0.1`, `DB_CHARSET=utf8mb4`, `DB_COLLATION=utf8mb4_0900_ai_ci`, `PDO::ATTR_EMULATE_PREPARES=false` (prepared statements reales).
- `local_infile=OFF`; `bind-address=127.0.0.1` en MySQL local.
- TLS opcional para MySQL si la BD deja de ser local: `MYSQL_ATTR_SSL_CA` + `DB_SSL=true` en `config/database.php`.
- `.env.example` completo sin secretos; `.gitignore` cubre `.env`, `*.key`, storage.

### 3.7 Auditoría y privacidad
- Tabla `auditoria_personas`: persona, usuario, acción (`creado|actualizado|desactivado|eliminado|restaurado`), `valores_anteriores` (JSON), `valores_nuevos` (JSON), IP, user agent, timestamp.
- Se excluyen del JSON campos sensibles innecesarios; la fecha de nacimiento solo se audita como “cambió/no cambió” si se decide minimizar.
- `telegram_consultas`: término, cantidad de resultados, usuario TG, token, IP, fecha; retención configurable (90 días) con comando de purga.
- La búsqueda de Telegram **nunca** devuelve `fecha_nacimiento` ni IDs internos innecesarios.

---

## 4. Modelo de datos

### 4.1 `edificios`
`id`, `nombre` (único, 150), `descripcion` (nullable), `activo` (bool, default true), timestamps, `deleted_at` (soft deletes).

### 4.2 `personas`
| Campo | Tipo | Regla |
|---|---|---|
| `id` | BIGINT UNSIGNED PK | |
| `ci` | VARCHAR(30) | Obligatorio, preserva ceros, `regex` configurable |
| `ci_complemento` | VARCHAR(10) NOT NULL DEFAULT '' | Política de complementos; índice único `(ci, ci_complemento)` |
| `nombre` | VARCHAR(180) | Obligatorio |
| `nombre_normalizado` | VARCHAR(180) | Minúsculas, sin tildes, espacios colapsados; índice |
| `fecha_nacimiento` | DATE | Nullable |
| `edificio_id` | BIGINT UNSIGNED | Nullable, FK `nullOnDelete` |
| `tipo` | ENUM('ITEM','CONTRATO') | Obligatorio |
| `puesto` | VARCHAR(180) | Nullable |
| `activo` | BOOLEAN | Default true |
| `created_at`, `updated_at`, `deleted_at` | | SoftDeletes |

Índices: `UNIQUE(ci, ci_complemento)`, `INDEX(activo)`, `INDEX(edificio_id)`, `INDEX(tipo)`, `INDEX(nombre_normalizado)`.

> `ci_complemento` se define `NOT NULL DEFAULT ''` en lugar de `NULL` porque MySQL permite duplicados en índices únicos cuando hay `NULL`.

### 4.3 `auditoria_personas`
`id`, `persona_id` (FK nullOnDelete), `user_id` (FK nullOnDelete), `accion` ENUM, `valores_anteriores` JSON null, `valores_nuevos` JSON null, `ip` VARCHAR(45), `user_agent` VARCHAR(255), `created_at`. Índices por `persona_id` y `created_at`.

### 4.4 `telegram_usuarios_autorizados`
`id`, `telegram_user_id` BIGINT UNIQUE, `nombre` VARCHAR(120) null, `activo` bool, timestamps.

### 4.5 `telegram_consultas`
`id`, `telegram_user_id` BIGINT null, `personal_access_token_id` FK nullOnDelete, `termino` VARCHAR(190), `resultados` INT, `ip` VARCHAR(45), `created_at`. Índices por fecha y usuario.

### 4.6 `importaciones` / `importacion_errores`
- `importaciones`: `id`, `user_id`, `archivo_nombre`, `archivo_hash` (SHA-256, evita reimportar), `total_filas`, `insertadas`, `actualizadas`, `con_error`, `estado` (`pendiente|procesando|completada|fallida`), `resumen` JSON, timestamps.
- `importacion_errores`: `id`, `importacion_id` FK cascade, `fila` INT, `columna` VARCHAR(80) null, `mensaje` VARCHAR(255), `datos` JSON null.

### 4.7 `notificaciones`
Registro de eventos de **registro y edición** de personas, consumible solo por el administrador.

`id`, `persona_id` (FK nullOnDelete), `user_id` (actor, FK nullOnDelete), `tipo` ENUM(`registro`,`edicion`,`desactivacion`,`eliminacion`), `titulo` VARCHAR(150), `mensaje` VARCHAR(500), `datos` JSON null (campos cambiados, sin datos sensibles innecesarios), `leida` BOOLEAN default false, `created_at`. Índices por `leida`, `tipo` y `created_at`.

### 4.8 `users`
Tabla estándar de Laravel + `role` ENUM(`admin`,`consulta`,`service`) + `activo`. Sin registro público. Seeders crean:
- `admin@local` / contraseña generada e impresa una sola vez (o tomada de `.env` local, nunca versionada).
- `usuario@local` / contraseña generada, rol `consulta`.
- `bot-telegram@local` / contraseña aleatoria inutilizable (solo tokens).

---

## 5. Fases de ejecución

Cada fase termina con un entregable verificable. No se avanza sin cumplir el criterio de aceptación.

### Fase 0 — Bootstrap del proyecto (≈ medio día)
**Tareas**
1. `git init` y `.gitignore` (`.env`, `vendor`, `node_modules`, `storage/*.key`, `*.log`).
2. Crear Laravel 13 en carpeta temporal y mover el contenido al proyecto conservando `promt.md`.
3. `php artisan install:api` (instala y publica Sanctum).
4. Configurar `.env` local y `.env.example` sin secretos.
5. Crear BD `backend_personas` (utf8mb4) y BD de test `backend_personas_test`; crear usuario `personas_app` con grants mínimos.
6. Instalar `dedoc/scramble` (o fallback) y `maatwebsite/excel` (o fallback).

**Criterio de aceptación:** `php artisan about` corre, `php artisan migrate` ejecuta migraciones base y `GET /api/v1/health` (si se aprueba) responde 200.

**Comandos de referencia (PowerShell)**
```powershell
composer create-project laravel/laravel:^13.0 backend-tmp --no-interaction
# mover contenido de backend-tmp a la raíz conservando promt.md, luego eliminar backend-tmp
git init
php artisan install:api
& "C:\wamp64\bin\mysql\mysql8.4.7\bin\mysql.exe" -u root -p -e "CREATE DATABASE backend_personas CHARACTER SET utf8mb4 COLLATE utf8mb4_0900_ai_ci; CREATE DATABASE backend_personas_test CHARACTER SET utf8mb4 COLLATE utf8mb4_0900_ai_ci;"
```

---

### Fase 1 — Diseño de datos y migraciones (≈ 1 día)
**Tareas**
1. Migraciones en orden: `edificios`, `personas`, `auditoria_personas`, `telegram_usuarios_autorizados`, `telegram_consultas`, `importaciones`, `importacion_errores`, `users.role`.
2. Modelos con `$fillable`, casts (`fecha_nacimiento → date`, `activo → bool`, JSON → array), SoftDeletes y relaciones.
3. `nombre_normalizado` mantenido por un `PersonaObserver` (`saving`) usando un helper `Normalizer::texto()` (minúsculas + `Str::ascii` + colapso de espacios).
4. Seeders: 3 edificios, ~30 personas con tildes/mayúsculas/ceros iniciales, **usuarios `admin` y `consulta`** (contraseñas generadas fuera del repo), usuario de servicio `bot-telegram` y 3 usuarios de Telegram autorizados.
5. Factory de personas para tests.

**Criterio de aceptación:** `migrate:fresh --seed` sin errores; `unique(ci, ci_complemento)` rechaza duplicados; un CI `"00123"` se conserva como texto.

---

### Fase 2 — Autenticación y seguridad (≈ 2 días) ← *núcleo del pedido*
**Tareas**
1. Sanctum: `HasApiTokens`, guard `sanctum`, `SANCTUM_TOKEN_EXPIRATION`, limpieza de tokens expirados.
2. `POST /api/v1/auth/token` (email + password + `device_name`) con Form Request, `Hash::check`, rate limiter `login`, respuesta con token + abilities + expiración; nunca revela si el email existe.
3. `POST /api/v1/auth/logout`, `GET /api/v1/auth/me`.
4. Comando `app:issue-token` y `app:revoke-token`.
5. Middleware: `EnsureTelegramUserAllowed`, `SecurityHeaders`, `ForceJsonResponse`; registrar alias y grupos en `bootstrap/app.php`.
6. Rate limiters nombrados (`login`, `telegram`, `admin`, `import`, `public`) con respuesta JSON 429.
7. CORS restringido, `TrustProxies`, `URL::forceScheme('https')` en producción, `APP_DEBUG=false`.
8. Config `config/telegram.php` (allowlist, HMAC, ventana de tiempo, retención de consultas) alimentada por `.env`.
9. Tests: 401 sin token, 401 token inválido/expirado, 403 ability insuficiente, 403 usuario Telegram no autorizado, 429 por rate limit, revocación en logout, HMAC inválido.

**Criterio de aceptación:** todas las rutas privadas devuelven `401/403` sin credenciales válidas; el token del bot **no** puede escribir; el rate limit responde `429` con `Retry-After`; ningún secreto aparece en `git grep`.

---

### Fase 3 — CRUD de edificios y personas (≈ 2 días)
**Tareas**
1. `EdificioController` + `EdificioService` + Form Requests (`Store/Update`) + `EdificioResource` + Policy.
2. `PersonaController` (index, show, store, update, patch, destroy) + `PersonaService` + Resources (`PersonaResource`, `PersonaCollection`) + Policy.
3. Filtros en `index`: `ci`, `nombre`, `edificio_id`, `tipo`, `activo`, `per_page` (1–100), `sort` permitido por whitelist.
4. `PUT` reemplaza campos permitidos con validación completa; `PATCH` valida solo enviados (`sometimes`).
5. `DELETE` = desactivación lógica + SoftDelete; nunca borra auditoría.
6. Registro automático en `auditoria_personas` desde el Service (creación, actualización con diff, desactivación, eliminación).
7. `GET /api/v1/auditoria` paginado, solo `auditoria:read` y sin datos sensibles innecesarios.
8. Notificaciones: `GET /api/v1/notificaciones` (filtros `leida`, `tipo`, rango de fechas) y `PATCH /api/v1/notificaciones/{id}/leida`, solo `notificaciones:read`. Se generan automáticamente en `registro` y `edicion` desde `PersonaService`/Observer.
9. Tests de validación de CI, duplicados, filtros, paginación, autorización y auditoría.

**Criterio de aceptación:** CRUD completo con `200/201/204/422/404`; cada mutación genera exactamente una fila de auditoría; `DELETE` no elimina físicamente.

---

### Fase 4 — Búsqueda especializada para Telegram (≈ 1.5 días)
**Tareas**
1. `Telegram\PersonaController@buscar` + `BusquedaPersonaService` + `BuscarPersonaRequest` (`q` obligatorio 2–100, `per_page` ≤ 10, `page` ≥ 1).
2. Estrategia por prioridad, en una sola consulta o mínimo de consultas:
   - **1.º** CI exacto (`ci + complemento` normalizados) → corta.
   - **2.º** CI parcial por prefijo (`LIKE 'q%'`, usa índice) y nombre completo/parcial con todos los tokens (`LIKE '%token%'` sobre `nombre_normalizado`).
   - Solo `activo = true` y `deleted_at IS NULL`; `with('edificio:id,nombre')` para evitar N+1.
3. Normalización de `q`: trim, colapso de espacios, `Str::ascii` + `lower` para nombres; se conservan ceros y guiones para CI.
4. Orden: CI exacto → coincidencia de nombre completa → resto por `nombre`; `paginate(per_page)`.
5. Respuesta exacta del prompt (`success`, `message`, `total`, `data`, `pagination`), sin `fecha_nacimiento` ni IDs sensibles.
6. Registro en `telegram_consultas` (sin bloquear la respuesta si falla el log).
7. Tests: CI completo, CI parcial, nombre completo, parte del nombre, mayúsculas/tildes, sin resultados, paginación, exclusión de inactivos, `per_page > 10` → 422, usuario TG no autorizado, rate limit.

**Criterio de aceptación:** los 4 modos de búsqueda funcionan con acentos y mayúsculas; una consulta no dispara más de 2–3 queries; la respuesta coincide con el contrato del prompt.

---

### Fase 5 — Importación XLSX/CSV (≈ 2 días)
**Tareas**
1. `POST /api/v1/importaciones` (multipart, máx. 10 MB; `mimes:xlsx,csv,txt`), `ImportacionService` + Job en cola `database`.
2. Validación por fila: columnas obligatorias (`ci`, `nombre`, `tipo`), CI válido, `tipo ∈ {ITEM, CONTRATO}`, edificio existente (por nombre o ID), duplicados intra-archivo y contra BD.
3. Upsert controlado por `(ci, complemento)`; cada error se guarda en `importacion_errores` sin abortar el resto.
4. Resumen final: total, insertadas, actualizadas, con error, duración, hash del archivo (bloquea reimportación idéntica).
5. `GET /api/v1/importaciones/{id}` para consultar estado y errores por fila.
6. Tests con fixtures XLSX y CSV: archivo válido, columnas faltantes, tipo inválido, edificio inexistente, duplicados, fila corrupta aislada.

**Criterio de aceptación:** un archivo con errores parciales importa las filas válidas y reporta las inválidas por fila; el job es reintentable y no duplica registros.

---

### Fase 6 — Documentación (≈ 1 día)
**Tareas**
1. `README.md`: instalación, requisitos, configuración MySQL, variables de entorno, migraciones/seeders, autenticación, endpoints, códigos HTTP, errores, integración Telegram.
2. `API_EXAMPLES.md` con `curl` para: obtener token, CRUD, búsqueda Telegram, importación y casos 401/403/422/429.
3. OpenAPI 3.1 + Swagger UI en `/docs/api` (o `/api/documentation`), protegido en producción o con `APP_ENV` controlado.
4. `SECURITY.md` breve: modelo de tokens, rotación, mínimo privilegio, HMAC de Telegram, retención de logs.
5. Documentar decisiones técnicas (complemento de CI, collation, estrategia de búsqueda).

**Criterio de aceptación:** un tercero puede levantar el proyecto solo con el README; Swagger refleja todas las rutas y esquemas de error.

---

### Fase 7 — Pruebas y calidad (≈ 1.5 días)
**Tareas**
1. Suite completa (ver §6) con base de datos de test separada.
2. `php artisan test --coverage` (o `--parallel`) y corrección de fallos.
3. Pint (`vendor/bin/pint --test`) y análisis estático opcional (Larastan).
4. Prueba de humo manual con `php artisan serve` + `curl` reales; registrar salidas reales.
5. Revisión de seguridad: `git grep` de secretos, `APP_DEBUG`, CORS, headers, permisos MySQL.

**Criterio de aceptación:** 100 % de tests en verde, sin secretos en el repo, sin queries N+1 en búsqueda/índice.

---

### Fase 8 — Cierre y entrega (≈ medio día)
**Tareas**
1. Informe final: funcionalidades, endpoints, matriz de permisos, resultados reales de pruebas, decisiones y pendientes.
2. Commit final con mensaje convencional y tag `v1.0.0`.
3. Checklist de despliegue (usuario MySQL, `APP_KEY`, `config:cache`, `route:cache`, `migrate --force`, queue worker, scheduler de purga).

**Criterio de aceptación:** `PLAN.md` actualizado con el estado real de cada fase e informe final adjunto.

---

## 6. Matriz de pruebas (mínimo exigido)

| # | Prueba | Tipo |
|---|---|---|
| 1 | Registro de persona válido / inválido | Feature |
| 2 | Actualización PUT/PATCH y validación parcial | Feature |
| 3 | CI con ceros iniciales y formato inválido | Feature |
| 4 | Duplicado exacto de CI + complemento | Feature |
| 5 | Búsqueda CI exacto / parcial | Feature |
| 6 | Búsqueda nombre completo / parcial | Feature |
| 7 | Mayúsculas y tildes | Feature |
| 8 | Paginación y `per_page` máximo | Feature |
| 9 | Filtro por edificio, tipo y activo | Feature |
| 10 | Exclusión de inactivos/eliminados | Feature |
| 11 | Token del bot válido / ausente / expirado | Feature |
| 12 | Bot intentando escribir → 403 | Feature |
| 13 | Usuario Telegram no autorizado → 403 | Feature |
| 14 | Rate limit → 429 + `Retry-After` | Feature |
| 15 | Firma HMAC inválida → 401 | Feature |
| 16 | Importación XLSX/CSV válida y con errores | Feature/Job |
| 17 | Auditoría generada en cada mutación | Feature |
| 18 | Logout revoca el token | Feature |
| 19 | Admin crea/edita/elimina y lee notificaciones | Feature |
| 20 | Usuario normal solo busca: escritura y notificaciones → 403 | Feature |
| 21 | Notificación generada en registro y en edición | Feature |

---

## 7. Estructura de archivos objetivo

```
app/
  Console/Commands/{IssueToken,RevokeToken,PurgeTelegramLogs}.php
  Enums/{TipoPersona,AccionAuditoria,EstadoImportacion,Rol}.php
  Http/
    Controllers/Api/V1/{AuthController,PersonaController,EdificioController,AuditoriaController,ImportacionController,NotificacionController}.php
    Controllers/Api/V1/Telegram/PersonaController.php
    Middleware/{EnsureTelegramUserAllowed,SecurityHeaders,ForceJsonResponse}.php
    Requests/{Auth,Persona,Edificio,Importacion,Telegram}/*.php
    Resources/{PersonaResource,EdificioResource,ImportacionResource,UserResource}.php
  Jobs/ProcesarImportacion.php
  Models/{User,Persona,Edificio,AuditoriaPersona,TelegramUsuarioAutorizado,TelegramConsulta,Importacion,ImportacionError,Notificacion}.php
  Observers/PersonaObserver.php
  Policies/{PersonaPolicy,EdificioPolicy}.php
  Services/{PersonaService,EdificioService,BusquedaPersonaService,ImportacionService,AuditoriaService,TokenService}.php
  Support/Normalizer.php
config/{sanctum,telegram,importacion,cors}.php
database/migrations/…
database/seeders/…
routes/api.php
tests/Feature/…
docs/openapi.json
README.md
API_EXAMPLES.md
SECURITY.md
PLAN.md
```

---

## 8. Riesgos y mitigaciones

| Riesgo | Impacto | Mitigación |
|---|---|---|
| `maatwebsite/excel` sin soporte Laravel 13 | Medio | Fallback `phpspreadsheet` + `league/csv` con servicio propio. |
| `dedoc/scramble` sin soporte Laravel 13 | Bajo | Fallback `l5-swagger` con anotaciones OpenAPI. |
| Búsqueda `%nombre%` no usa índice | Medio | Columna `nombre_normalizado` indexada + filtro por tokens; si el volumen crece, índice FULLTEXT con parser `ngram`. |
| MySQL con `root` en desarrollo | Alto | Usuario `personas_app` de mínimo privilegio; migraciones con usuario distinto. |
| Tokens de larga duración filtrados | Alto | Expiración, abilities mínimas, revocación, rotación, HMAC en Telegram, rate limit. |
| Sin repo Git al inicio | Medio | `git init` en Fase 0 y commits por fase. |
| Importación bloquea request | Medio | Job en cola + estado consultable + reintentos. |
| Datos personales en logs | Alto | Minimización, retención de 90 días, purga programada, sin fecha de nacimiento en bot. |

---

## 9. Decisiones pendientes de confirmar (con recomendación)

1. **Emisión de tokens:** comando artisan (más seguro) vs. endpoint login email/password vs. ambos. **Recomendado: ambos** — login rate-limited para la app admin y comando para el bot.
2. **Complemento de CI:** agregar `ci_complemento` (recomendado) vs. un único campo `ci` con `unique`. 
3. **HMAC de Telegram:** activarlo (recomendado) o dejar solo Bearer + allowlist.
4. **Firma/uso de `X-Telegram-User-Id`:** confirmar que el bot puede enviarlo; si no, validar solo el token y registrar sin usuario.
5. **OpenAPI:** Scramble (recomendado, menos mantenimiento) vs. l5-swagger (anotaciones manuales).
6. **Credenciales MySQL locales:** definir usuario/contraseña; no se escribirán en el repo.

---

## 10. Orden de arranque sugerido

1. Confirmar §9 (o aceptar las recomendaciones).
2. Ejecutar Fase 0 (bootstrap + BD + usuario MySQL).
3. Fase 1 → Fase 2 (seguridad) → Fase 3 → Fase 4 → Fase 5 → Fase 6 → Fase 7 → Fase 8.

> Regla de trabajo: al terminar cada fase se ejecutan sus comandos reales, se reportan resultados reales y se actualiza este plan. No se declara una fase completa sin evidencia de ejecución.

---

## 11. Estado real de ejecución (actualizado al ejecutar Fases 0 y 1)

### Fase 0 — COMPLETADA
- Laravel **13.0.0 / framework v13.45.0** instalado; Sanctum **v4.5.0** mediante `php artisan install:api`.
- Repo Git inicializado (aún sin commit).
- `.env` y `.env.example` configurados para MySQL; secretos solo en `.env` (ignorado por Git).
- MySQL: `backend_personas` y `backend_personas_test` creados con `utf8mb4_0900_ai_ci`.
- Usuarios MySQL creados:
  - `personas_app` → `SELECT, INSERT, UPDATE, DELETE, REFERENCES` en `backend_personas` (runtime).
  - `personas_migrator` → `ALL PRIVILEGES` en `backend_personas` y `backend_personas_test` (DDL/migraciones/tests).
- **Decisión técnica detectada:** WAMP trae `default_storage_engine = MyISAM`, que no soporta FK/transacciones y limita índices a 1000 bytes. Se forzó `'engine' => 'InnoDB'` en las conexiones `mysql` y `migrator` y se recrearon las BD.
- `config/database.php`: conexión `migrator`, `PDO::ATTR_EMULATE_PREPARES => false` y soporte opcional de `MYSQL_ATTR_SSL_CA`.
- `config/sanctum.php`: `guard => []` (API stateless, solo Bearer). La expiración se aplicará **por token** en `TokenService` (la opción global `expiration` sobrescribe `expires_at` y no permite DXM diferenciada).
- `php artisan migrate --database=migrator --force`: 4 migraciones base OK.
- `phpunit.xml`: `DB_CONNECTION=migrator`, `DB_DATABASE=backend_personas_test`.
- `php artisan test`: **2 tests, 2 assertions, 0 fallos** (tests iniciales del esqueleto).
- `GET /api/v1/health`: verificado con servidor HTTP real → `200` y `{"success":true,"message":"API disponible","data":{"status":"ok"}}`.

### Fase 1 — COMPLETADA
- 8 migraciones nuevas aplicadas: `edificios`, `personas`, `auditoria_personas`, `notificaciones`, `telegram_usuarios_autorizados`, `telegram_consultas`, `importaciones`, `importacion_errores`. Todas InnoDB.
- `users` ampliado con `role ENUM(admin,consulta,service)` y `activo`.
- Modelos, relaciones, casts y `SoftDeletes` creados. `PersonaObserver` normaliza `nombre` (minúsculas, sin tildes, espacios colapsados) y preserva `ci`/`ci_complemento`.
- Enums: `Rol`, `TipoPersona`, `AccionAuditoria`, `TipoNotificacion`, `EstadoImportacion`.
- Seeders ejecutados con `migrate:fresh --database=migrator --seed`: **28 personas, 3 edificios, 3 usuarios, 3 usuarios Telegram autorizados**.
- Usuarios sembrados y abilities verificadas:
  - `admin@local` → 7 abilities (incluye `notificaciones:read` y escritura).
  - `usuario@local` → **solo** `personas:read`, `edificios:read`.
  - `bot-telegram@local` → **solo** `telegram:search`.
- Normalización verificada: `José ÁLVAREZ Méndez` → `jose alvarez mendez`; CI `0012345` conserva ceros y complemento `1A`.
- **Corrección aplicada:** el modelo `TelegramUsuarioAutorizado` necesita `$table = 'telegram_usuarios_autorizados'` (el nombre plural derivado automáticamente no coincidía).

### Credenciales de desarrollo (sin valores en el repositorio)
| Uso | Identificador | Contraseña |
|---|---|---|
| Administrador | `admin@local` | definida en `.env` (`ADMIN_INITIAL_PASSWORD`) |
| Usuario normal (solo búsquedas) | `usuario@local` | definida en `.env` (`CONSULTA_INITIAL_PASSWORD`) |
| Usuarios Telegram autorizados | IDs `100200300`, `100200301`, `100200302` | — |
| MySQL runtime | `personas_app` | ver `.env` (`DB_PASSWORD`) |
| MySQL migraciones | `personas_migrator` | ver `.env` (`MIGRATOR_DB_PASSWORD`) |

> Las contraseñas nunca se documentan ni se versionan. Si un valor estuvo expuesto en el historial de Git, debe rotarse.

### Fase 2 — COMPLETADA
- **Autenticación por token** (`POST /api/v1/auth/token`): valida email/password con `Hash::check`, usuario `activo`, y emite token Sanctum con las abilities del rol. Respuesta genérica `401` ante credenciales inválidas (no revela si el correo existe).
- **Endpoints de sesión**: `GET /api/v1/auth/me` y `POST /api/v1/auth/logout` (revoca solo el token actual). Verificado por HTTP real: `401` al reutilizar un token revocado.
- **Escalamiento de privilegios bloqueado**: el cliente puede pedir un subconjunto de abilities, pero se intersecta con las del rol; si el resultado queda vacío → `422` y no se crea token. Probado: `consulta` no puede pedir `personas:write`.
- **Middleware de abilities**: alias `abilities` y `ability` (Sanctum) + respuestas JSON `403` coherentes. Se corrigió que Laravel transforma `AuthorizationException` en `AccessDeniedHttpException` antes de los callbacks `render`.
- **Middleware de Telegram**: `telegram.allowed` exige ability `telegram:search`, cabecera `X-Telegram-User-Id` numérica y usuario en `telegram_usuarios_autorizados` (o allowlist opcional). `telegram.signature` valida HMAC-SHA256 `{timestamp}.{body}` con tolerancia configurable (defensa en profundidad).
- **Rate limiting** (`AppServiceProvider`):
  - `public` → 30/min por IP.
  - `login` → 5/min por email+IP (probado: `429` con `Retry-After`).
  - `telegram` → 60/min y 300/h por usuario+token.
  - `admin` / `normal` → 120/min por usuario.
  - `import` → 5/min por usuario.
- **Headers de seguridad** en toda la API: `X-Content-Type-Options`, `X-Frame-Options: DENY`, `Referrer-Policy`, CSP, `Permissions-Policy`, `Cache-Control: no-store`. Verificados por HTTP real.
- **CORS** con orígenes explícitos desde `.env` (`CORS_ALLOWED_ORIGINS`), sin comodín.
- **Errores JSON homogéneos**: `401`, `403`, `404`, `405`, `422`, `429` con formato `{success, message, errors|retry_after}`.
- **Comandos**:
  - `php artisan app:issue-token {email} {device_name} --ability=* --expires=` → probado real, abilities intersectadas con el rol.
  - `php artisan app:revoke-token {email} --id=|--all` → probado real (revoca y reporta token inexistente).
  - `php artisan app:purge-telegram-logs` → retención configurable; programado diariamente.
  - `sanctum:prune-expired` programado diariamente.
- **Configuración sin secretos en código**: vigencia de tokens movida a `config/tokens.php` (usa `.env`) para no depender de `env()` con configuración cacheada.
- **Pruebas**: `php artisan test` → **26 tests, 75 assertions, 0 fallos** (auth, abilities admin/consulta, Telegram autorizado/no autorizado, firma HMAC válida/inválida/expirada, rate limit).

### Fase 3 — COMPLETADA
- **CRUD de personas**: `GET/POST /api/v1/personas`, `GET/PUT/PATCH/DELETE /api/v1/personas/{persona}`.
  - `PUT` reemplaza campos opcionales (`fecha_nacimiento`, `edificio_id`, `puesto` a `null`); `PATCH` valida solo lo enviado.
  - `DELETE` marca `activo=false`, aplica `SoftDelete` y conserva la auditoría.
  - Paginación con `meta` (`current_page`, `per_page`, `total`, `last_page`); `per_page` limitado a 100.
  - Filtros: `ci` (prefijo), `nombre` (multi-token, sin tildes), `edificio_id`, `tipo`, `activo`; orden por whitelist.
- **CRUD de edificios**: `GET/POST /api/v1/edificios`, `GET/PUT/PATCH/DELETE /api/v1/edificios/{edificio}`; nombre normalizado a mayúsculas y único; listado con `personas_count`.
- **Validación** con Form Requests: CI numérico con ceros preservados, unicidad compuesta `(ci, ci_complemento)` (incluye eliminados lógicos), complemento alfanumérico, `tipo` ITEM/CONTRATO, fechas y edificio existente.
- **Autorización en profundidad**: middleware `abilities` + Policies (`PersonaPolicy`, `EdificioPolicy`) con `tokenCan`. Verificado: `consulta` y bot reciben `403`; un token reducido de admin solo lee.
- **Auditoría** (`GET /api/v1/auditoria`, solo `auditoria:read`): una fila por mutación con snapshot anterior/nuevo, diff, usuario, IP y user-agent; filtros por `persona_id`, `user_id`, `accion`, rango de fechas.
- **Notificaciones** (`GET /api/v1/notificaciones`, `PATCH /api/v1/notificaciones/{id}/leida`, solo `notificaciones:read`): se generan en registro, edición, desactivación y eliminación; filtros por `tipo`, `leida`, `persona_id` y fechas.
- **Transacciones**: cada mutación de persona + auditoría + notificación es atómica. Duplicados de CI concurrentes se traducen a `422` (`QueryException 23000`).
- **Correcciones detectadas y aplicadas**:
  - `Notificacion` e `Importacion` requieren `$table` explícita (`notificaciones`, `importaciones`); la pluralización automática generaba nombres incorrectos.
  - Bug en el ordenamiento: `in_array($filtros['sort'] ?? ...) ? $filtros['sort']` accedía a una clave inexistente. Corregido en los 4 servicios.
  - Los filtros booleanos de query (`activo=false`, `leida=false`) se normalizan antes de validar, porque la regla `boolean` no acepta los strings `"true"/"false"`.
- **Pruebas**: `php artisan test` → **59 tests, 198 assertions, 0 fallos**.
- **Verificación HTTP real** (servidor PHP, BD de desarrollo): creación `201`, actualización, auditoría con `creado`+`actualizado`, notificaciones `registro`+`edicion`, marcado como leída y `DELETE 204` con `404` posterior.

### Fase 4 — COMPLETADA
- **Endpoint del bot**: `GET /api/v1/telegram/personas/buscar` en `Api\V1\Telegram\PersonaController`, separado del CRUD administrativo.
- **Parámetros**: `q` obligatorio (2–100 caracteres, espacios colapsados), `per_page` 1–10 y `page` ≥ 1; `per_page > 10` → `422`.
- **Modos de búsqueda** implementados en `BusquedaPersonaService`:
  - CI exacto con o sin complemento (`4725253`, `4725253-1A`, `4725253 1A`).
  - CI parcial por prefijo (`LIKE 'q%'`, apoyado por índice).
  - Nombre completo y parte del nombre sobre `nombre_normalizado`, exigiendo **todos** los tokens (AND), sin distinguir mayúsculas ni tildes.
- **Orden**: CI exacto → nombre completo exacto → resto por `nombre`.
- **Alcance**: solo `activo = true` y no eliminados; `edificio` precargado (`with('edificio:id,nombre')`) para evitar N+1.
- **Contrato de respuesta**: `success`, `message`, `total`, `data` y `pagination` (`current_page`, `last_page`, `per_page`). `data` expone solo `id`, `ci`, `nombre`, `edificio`, `tipo` y `puesto`; **sin `fecha_nacimiento`**.
- **Log del bot**: cada consulta se inserta en `telegram_consultas` (`telegram_user_id`, token, término, resultados, IP). Si el log falla, se registra un warning y no se bloquea la respuesta.
- **Seguridad**: exige token de servicio con `telegram:search`, usuario de Telegram autorizado (`X-Telegram-User-Id`) y rate limit propio; token admin/consulta y usuario no autorizado reciben `403`.
- **Pruebas**: `php artisan test` → **74 tests, 310 assertions, 0 fallos** (15 nuevas de búsqueda: CI exacto/parcial/complemento, nombre completo/parcial, AND de tokens, acentos, inactivos, contrato sin fecha, sin resultados, paginación, log, validación, autorización y rate limit `429`).
- **Verificación HTTP real** (BD de desarrollo, token de servicio real):
  - `q=4725253` → 1 resultado, campos `id, ci, nombre, edificio, tipo, puesto`.
  - `q=jose alvarez` → coincidencias por nombre sin tildes.
  - `q=montoya&per_page=1&page=1` → paginación correcta (`1/3`).
  - `per_page=11` → `422`; sin `X-Telegram-User-Id` → `403`.
  - `telegram_consultas` registró `4725253`, `jose alvarez` y `montoya` con usuario `100200300` y token asociado.

### Fase 5 — COMPLETADA
- **Librería**: `maatwebsite/excel ^4.0` (compatible con Laravel 13); se usa para leer XLSX. El CSV se lee de forma nativa para controlar BOM, codificación Windows-1252, delimitador `,`/`;` y comillas.
- **Endpoints** (solo `import:run`, rate limit `import` de 5/min):
  - `POST /api/v1/importaciones` → multipart `archivo` (XLSX/CSV/TXT, máximo 10 MB). Responde `202` con la importación en estado `pendiente` y encola el Job.
  - `GET /api/v1/importaciones` → listado paginado, filtro `estado`, usuario que la ejecutó.
  - `GET /api/v1/importaciones/{id}` → estado, contadores, resumen, error global y errores por fila paginados (`errores_per_page` 1–100).
- **Job** `ProcesarImportacion` en cola `database`: 3 intentos, backoff `10s`/`60s`, timeout 300 s. Si falla definitivamente, `failed()` marca la importación como `fallida` con el mensaje.
- **Procesamiento por fila**:
  - Columnas obligatorias `ci`, `nombre`, `tipo`; alias aceptados (`carnet`, `nombre_completo`, `complemento`, `cargo`, etc.).
  - CI numérico con ceros conservados; complemento normalizado a mayúsculas; `tipo` ITEM/CONTRATO; fechas `Y-m-d`, `d/m/Y`, `d-m-Y`, `Y/m/d` o serial de Excel; edificio por ID o por nombre sin distinguir mayúsculas/tildes; `activo` con valores `1/0`, `true/false`, `si/no`, `activo/inactivo`.
  - Duplicados dentro del archivo se reportan por fila; los CI existentes en BD se **actualizan** (upsert) y los eliminados lógicamente se restauran, sin duplicar.
  - Cada fila se guarda en su propia transacción; un error de validación no detiene las demás.
  - Errores en `importacion_errores` con `fila`, `columna`, `mensaje` y snapshot de datos.
  - Resumen final: total, insertadas, actualizadas, con error, duración, columnas detectadas y filas vacías.
- **Reimportación**: el SHA-256 del archivo se registra; el mismo usuario no puede reimportar un archivo idéntico mientras esté pendiente, procesando o completado (`422`). Un archivo fallido sí puede reintentarse.
- **Migración**: `archivo_path`, `duracion_ms`, `mensaje_error` añadidos a `importaciones`; path privado en `storage/app/private/importaciones`, nunca expuesto en la API.
- **Correcciones detectadas**:
  - `ImportacionError` requiere `$table = 'importacion_errores'` (la pluralización generaba `importacion_errors`).
  - El test de reprocesamiento evidenció que un reintento cuenta como `actualizada` (no `insertada`): es el comportamiento correcto del upsert y se ajustó la expectativa.
- **Pruebas**: `php artisan test` → **87 tests, 379 assertions, 0 fallos** (13 nuevas: cola, CSV insert/update con ceros, idempotencia, errores parciales por fila, columnas faltantes, archivo inexistente, reimportación, validación de archivo, XLSX real, consulta de estado/errores, autorización, job fallido).
- **Verificación HTTP real** (servidor PHP + `queue:work --once`, BD de desarrollo):
  - `POST` multipart → `202`, estado `pendiente`, hash de 64 caracteres.
  - Worker procesó el Job: `completada`, 4 filas, 2 insertadas, 2 con error, 31 ms.
  - Errores reportados en filas 4 y 5, columnas `tipo` y `edificio`; las filas válidas quedaron en BD (`9901001`, `9901002`).
  - `GET /api/v1/importaciones` y `GET /api/v1/importaciones/1` devolvieron estado y errores.
  - Reintento del mismo archivo → `422`.

### Fase 6 — COMPLETADA
- **README.md**: requisitos, instalación, creación de bases y usuarios MySQL (`personas_app`/`personas_migrator`), variables de entorno, seeders, ejecución de API y worker, autenticación, roles/abilities, tabla de endpoints, filtros/paginación, CI y complemento, búsqueda Telegram, importación, códigos HTTP/errores, documentación, pruebas y operación.
- **API_EXAMPLES.md**: ejemplos `curl` para health, token (incluidas abilities limitadas), me/logout, CRUD de personas y edificios, búsqueda Telegram (con y sin HMAC), importación, auditoría, notificaciones y casos `401`, `403`, `404`, `405`, `422` y `429`.
- **OpenAPI/Swagger**:
  - `docs/openapi.yaml` en **OpenAPI 3.1** con las 24 rutas, esquemas de request/response, seguridad Bearer, roles, rate limits y errores.
  - Swagger UI en `GET /docs/api`; contrato en `GET /docs/openapi.yaml`.
  - `DocumentationController` aplica `API_DOCS_ENABLED` (habilitado por defecto fuera de producción) y HTTP Basic opcional con `API_DOCS_USERNAME`/`API_DOCS_PASSWORD`.
  - **Validación real**: `npx @redocly/cli lint docs/openapi.yaml` → contrato válido, **0 warnings**.
  - **Verificación HTTP real**: `/docs/api` → `200` y contiene `SwaggerUIBundle` apuntando al YAML; `/docs/openapi.yaml` → `200` con `openapi: 3.1.0`; con `API_DOCS_ENABLED=false` ambas rutas → `404`.
- **SECURITY.md**: modelo de tokens, TTL por rol, rotación, mínimo privilegio, contraseñas y secretos, HMAC de Telegram, retención de datos, rate limits, red/CORS/headers, separación de usuarios MySQL, protección de la documentación y monitoreo.
- **docs/DECISIONES.md**: CI + complemento, collation y normalización, estrategia de búsqueda, expiración por token, autorización en dos capas, borrado lógico/auditoría, transacciones, importación XLSX/CSV, dos usuarios MySQL, InnoDB forzado, cola `database` y OpenAPI estático.
- **Variables nuevas** en `.env.example`: `API_DOCS_ENABLED`, `API_DOCS_USERNAME`, `API_DOCS_PASSWORD`.
- **Pruebas**: `php artisan test` → **91 tests, 394 assertions, 0 fallos** (4 nuevas de documentación: UI, contrato, gating `404` y HTTP Basic). `vendor/bin/pint --test` → **passed**.

### Fase 7 — COMPLETADA
- **Suite completa**: `php artisan test` → **93 tests, 402 assertions, 0 fallos**. Incluye la suite de las fases 1–6 más 2 pruebas nuevas de rendimiento.
- **Ejecución en paralelo**: se añadió `brianium/paratest` como dependencia de desarrollo y se otorgó al usuario de pruebas el grant sobre `backend_personas_test%` (ParaTest crea `backend_personas_test_test_1`, `_test_2`, etc.). `php artisan test --parallel --processes=2` → **93 tests, 402 assertions, 0 fallos**.
- **Cobertura**: `php artisan test --coverage` → `Code coverage driver not available` (no hay Xdebug ni PCOV instalados). Queda documentado en `README.md`; no se inventa un porcentaje.
- **N+1**:
  - `tests/Feature/Calidad/RendimientoConsultasTest.php` verifica por conteo de consultas que el listado de personas usa eager loading (`<= 6` consultas incluyendo token, usuario, `last_used_at`, count y edificios) y que la búsqueda Telegram usa `<= 4` (count, select con edificio e insert del log).
  - Resultado real: **2 tests, 8 assertions, 0 fallos**.
- **Pint**: `vendor/bin/pint --test` → **passed** tras corregir `ApiResponse.php`, `bootstrap/app.php` y `BusquedaPersonaTest.php` (`fully_qualified_strict_types`, `ordered_imports`, operadores).
- **Smoke test HTTP real** (servidor PHP en `127.0.0.1:8099`, BD de desarrollo, `curl.exe`):
  - `GET /api/v1/health` → `200`; `GET /personas` sin token → `401`.
  - Token admin → `200` con 7 abilities; `/auth/me` → `200`; listados de personas, edificios, auditoría y notificaciones → `200`.
  - `POST /personas` → `201`; `PATCH` → `200` (`tipo=CONTRATO`, `puesto=QA SENIOR`); filtro por CI → `200`; `DELETE` → `204`; lectura posterior → `404`.
  - Token `consulta` → `200` con 2 abilities; `POST /personas` con ese token → `403`.
  - Búsqueda Telegram con token del bot y usuario autorizado → `200`; usuario no autorizado, token admin o cabecera ausente → `403`.
  - Importación CSV real → `202`; worker → `completada` (3 filas, 1 insertada, 2 con error, 2 errores registrados); reimportación idéntica → `422`.
  - Cabeceras verificadas: `X-Content-Type-Options: nosniff`, `X-Frame-Options: DENY`, `Referrer-Policy: no-referrer`, `Permissions-Policy`, CSP.
- **Revisión de seguridad**:
  - `git grep` de claves/patrones y de las contraseñas de desarrollo: se encontraron las contraseñas en `PLAN.md`; **se eliminaron del documento**.
  - Como esas contraseñas ya estaban en el historial de Git, **se rotaron** las de `admin@local` y `usuario@local`; los nuevos valores quedaron solo en `.env` (ignorado por Git) y se volvió a ejecutar el smoke test con ellos.
  - `.env` está ignorado; solo se versiona `.env.example` sin valores.
  - `personas_app` no puede ejecutar DDL: `CREATE TABLE` → acceso denegado (`1142`); sus grants son solo DML sobre `backend_personas`.
  - `APP_ENV=local` y `APP_DEBUG=true` en desarrollo; el checklist de producción exige `APP_DEBUG=false`.
  - CORS con orígenes explícitos y `supports_credentials=false`; headers de seguridad activos.

### Fase 8 — COMPLETADA
- **Informe final**: `docs/INFORME.md` con resumen ejecutivo, alcance, 24 rutas API, matriz de permisos, resultados reales de pruebas, seguridad, decisiones, limitaciones y entregables.
- **Checklist de despliegue**: `docs/DESPLIEGUE.md` con requisitos, creación de usuarios MySQL, variables de producción, migraciones, cachés, worker/scheduler, servidor web, verificación posterior, respaldos y rollback.
- **Documentación enlazada** desde `README.md` (informe y checklist).
- **Verificación final**: `php artisan test` → **93 tests, 402 assertions, 0 fallos**; `vendor/bin/pint --test` → **passed**; OpenAPI válido con `@redocly/cli`; smoke test HTTP real en verde.
- **Commit final** con mensaje convencional y tag **`v1.0.0`**.

### Fase 9 — COMPLETADA (v1.1.0)
- **Búsqueda del panel**: `GET /api/v1/personas/buscar?q=&per_page=&page=&activo=` con `personas:read`.
  - `BuscarPersonaRequest`: `q` obligatorio (2–100), `per_page` 1–100 (default 15), `page`, `activo` (default `true`), espacios colapsados y booleanos normalizados.
  - `BusquedaPersonaService::buscarCoincidencias()` reutiliza el ranking del bot (CI exacto → prefijoCI → nombre completo → resto) sin registrar en `telegram_consultas`.
  - Respuesta paginada estándar con `PersonaResource`; sin coincidencias devuelve `200` con `data` vacío.
- **Fábrica**: `PersonaFactory` genera nombres en español en MAYÚSCULAS con `firstName + lastName` (sin títulos/sufijos) y `edificio_id` lazy para evitar N+1.
- **Seeders**: `PersonaSeeder` conserva solo las 3 personas fijas; `DemoPersonaSeeder` crea 500 personas activas (CI `8000000`–`8000499`, rotación de edificios, idempotente y transaccional) y **no** está en `DatabaseSeeder`.
- **Documentación**: `app.http` (bloques 3.3–3.9 de búsqueda y nota del seeder demo), `README.md`, `API_EXAMPLES.md`, `docs/openapi.yaml` (`/personas/buscar`, `searchPersonas`, v1.1.0), `docs/DECISIONES.md`, `docs/DESPLIEGUE.md` y `docs/INFORME.md`.
- **Verificación real**:
  - `php artisan db:seed --class=DemoPersonaSeeder` dos veces → 500 registros; la segunda ejecución no duplica.
  - `php artisan test` → **105 tests, 452 assertions, 0 fallos**; en paralelo → **105 tests, 452 assertions, 0 fallos**.
  - `vendor/bin/pint --test` → **passed**.
  - `npx @redocly/cli lint docs/openapi.yaml` → **válido, 0 warnings**.

### Estado del plan
Todas las fases (0–9) están completadas. El estado real y las evidencias de ejecución quedaron registrados en este documento y en `docs/INFORME.md`.
