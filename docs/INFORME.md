# Informe final — API Personas v1.1.0

Fecha de cierre: 2026-12-03

## 1. Resumen ejecutivo

Se entregó una API REST en **Laravel 13.45.0 / PHP 8.3.28 / MySQL 8.4** para registrar, consultar, buscar e importar personas. La API es stateless, usa tokens Bearer de Sanctum con abilities, aplica autorización en dos capas (middleware + Policies), registra auditoría y notificaciones, y está preparada para ser consumida por un panel administrativo y por un bot de Telegram.

Estado verificado:

| Indicador | Resultado real |
| --- | --- |
| Suite de pruebas | **105 tests, 452 assertions, 0 fallos** |
| Suite en paralelo | **105 tests, 452 assertions, 0 fallos** |
| Pint | **passed** |
| OpenAPI 3.1 | **válido, 0 warnings** (`@redocly/cli lint`) |
| Smoke test HTTP | **23 verificaciones en verde** (ver sección 5) |
| Cobertura | No disponible: sin Xdebug/PCOV |

## 2. Alcance entregado

- Autenticación por token con expiración por token y abilities por rol.
- CRUD de personas con baja lógica, auditoría, notificaciones y validación estricta.
- CRUD de edificios con conteo de personas.
- Búsqueda para Telegram priorizando CI exacto, nombre completo y coincidencias parciales.
- Búsqueda combinada para el panel (`GET /personas/buscar`) por CI o nombre, con filtro de activos e inactivos y paginación propia.
- Importación masiva XLSX/CSV/TXT en cola, con errores por fila y bloqueo de reimportaciones idénticas.
- Consulta de auditoría y notificaciones.
- Documentación: README, ejemplos `curl`, OpenAPI 3.1, Swagger UI, guía de seguridad y decisiones técnicas.
- Comandos de operación: emisión/revocación de tokens y purga de logs de Telegram.

## 3. Endpoints

Todas las rutas están bajo `/api/v1`, salvo la documentación.

| Método | Ruta | Ability | Rate limit |
| --- | --- | --- | --- |
| `GET` | `/health` (también `/api/health`) | pública | `public` |
| `POST` | `/auth/token` | pública | `login` 5/min |
| `GET` | `/auth/me` | autenticado | `admin` / `normal` |
| `POST` | `/auth/logout` | autenticado | `admin` / `normal` |
| `GET` | `/personas` | `personas:read` | `normal` |
| `GET` | `/personas/buscar` | `personas:read` | `normal` |
| `POST` | `/personas` | `personas:write` | `normal` |
| `GET` | `/personas/{id}` | `personas:read` | `normal` |
| `PUT` | `/personas/{id}` | `personas:write` | `normal` |
| `PATCH` | `/personas/{id}` | `personas:write` | `normal` |
| `DELETE` | `/personas/{id}` | `personas:write` | `normal` |
| `GET` | `/edificios` | `edificios:read` | `normal` |
| `POST` | `/edificios` | `edificios:write` | `admin` |
| `GET` | `/edificios/{id}` | `edificios:read` | `normal` |
| `PUT` | `/edificios/{id}` | `edificios:write` | `admin` |
| `PATCH` | `/edificios/{id}` | `edificios:write` | `admin` |
| `DELETE` | `/edificios/{id}` | `edificios:write` | `admin` |
| `GET` | `/telegram/personas/buscar` | `telegram:search` | `telegram` 60/min + 300/h |
| `GET` | `/importaciones` | `import:run` | `import` 5/min |
| `POST` | `/importaciones` | `import:run` | `import` 5/min |
| `GET` | `/importaciones/{id}` | `import:run` | `import` 5/min |
| `GET` | `/auditoria` | `auditoria:read` | `admin` |
| `GET` | `/notificaciones` | `notificaciones:read` | `admin` |
| `PATCH` | `/notificaciones/{id}/leida` | `notificaciones:read` | `admin` |
| `GET` | `/docs/api` | según `API_DOCS_ENABLED` (+ Basic opcional) | — |
| `GET` | `/docs/openapi.yaml` | según `API_DOCS_ENABLED` (+ Basic opcional) | — |

## 4. Matriz de permisos

| Rol | `personas:read` | `personas:write` | `edificios:read` | `edificios:write` | `import:run` | `auditoria:read` | `notificaciones:read` | `telegram:search` |
| --- | :-: | :-: | :-: | :-: | :-: | :-: | :-: | :-: |
| `admin` | ✅ | ✅ | ✅ | ✅ | ✅ | ✅ | ✅ | ❌ |
| `consulta` | ✅ | ❌ | ✅ | ❌ | ❌ | ❌ | ❌ | ❌ |
| `service` (bot) | ❌ | ❌ | ❌ | ❌ | ❌ | ❌ | ❌ | ✅ |

- Las abilities solicitadas al emitir un token se intersectan con las del rol. No hay escalamiento posible.
- La autorización se valida con `abilities:<ability>` y con `PersonaPolicy` / `EdificioPolicy`.
- El token del bot solo puede acceder a `GET /telegram/personas/buscar`.

## 5. Resultados de pruebas y verificación

### 5.1 Suite automatizada

```text
php artisan test
Tests: 105 passed (452 assertions)

php artisan test --parallel --processes=2
OK (105 tests, 452 assertions)

vendor/bin/pint --test
passed
```

Los tests cubren, entre otros: autenticación y abilities, escalamiento de privilegios, CRUD de personas/edificios, CI con ceros y complemento, duplicados, filtros/paginación, baja lógica, auditoría, notificaciones, búsqueda Telegram (prioridad, tildes, autorización, rate limit), búsqueda del panel (CI exacto/prefijo/complemento, tokens de nombre, activos/inactivos, paginación y permisos), importación XLSX/CSV (upsert, errores por fila, reimportación, Job fallido), documentación y N+1.

Pruebas de rendimiento (`tests/Feature/Calidad/RendimientoConsultasTest.php`):

- Listado de personas: `<= 6` consultas, incluyendo token, usuario, `last_used_at`, count y eager loading de edificios.
- Búsqueda Telegram: `<= 4` consultas, incluyendo count, select con edificio e insert del log.

### 5.2 Cobertura

`php artisan test --coverage` devuelve `Code coverage driver not available`. El entorno no tiene Xdebug ni PCOV. No se reporta un porcentaje inventado.

### 5.3 Smoke test HTTP real

Ejecutado con el servidor PHP integrado y `curl.exe` contra la BD de desarrollo:

| Verificación | Resultado |
| --- | --- |
| `GET /health` | `200` |
| `GET /personas` sin token | `401` |
| Token admin | `200`, 7 abilities |
| `GET /auth/me` | `200`, rol `admin` |
| Listados personas/edificios/auditoría/notificaciones | `200` |
| `POST /personas` | `201` |
| `PATCH /personas/{id}` | `200` (`CONTRATO`, `QA SENIOR`) |
| `DELETE /personas/{id}` | `204` y lectura posterior `404` |
| Token `consulta` | `200`, 2 abilities |
| Escritura con token `consulta` | `403` |
| Búsqueda Telegram con bot autorizado | `200` |
| Búsqueda con usuario no autorizado / token admin / sin cabecera | `403` |
| Importación CSV | `202` |
| Worker de cola | `completada`, 3 filas, 1 insertada, 2 con error |
| Reimportación idéntica | `422` |
| Cabeceras de seguridad | `nosniff`, `DENY`, `no-referrer`, CSP, `Permissions-Policy` |

### 5.4 Contrato OpenAPI

```text
npx @redocly/cli lint docs/openapi.yaml
Woohoo! Your API description is valid.
```

`/docs/api` devuelve `200` con Swagger UI apuntando al YAML; `/docs/openapi.yaml` devuelve `200` con `openapi: 3.1.0`; con `API_DOCS_ENABLED=false` ambas rutas devuelven `404`.

## 6. Seguridad

- Tokens Sanctum stateless con `expires_at` por token.
- TTL diferenciado: 30 días para admin/consulta y 365 días para el bot (configurable).
- Rotación de tokens documentada; `logout` revoca solo el token actual.
- Contraseñas con bcrypt (`BCRYPT_ROUNDS=12`).
- `.env` ignorado por Git; `.env.example` sin valores.
- Se detectaron contraseñas de desarrollo en `PLAN.md` durante la revisión de la Fase 7. Fueron eliminadas del documento y **rotadas**; los nuevos valores viven solo en `.env`.
- Dos usuarios MySQL: `personas_app` (DML) y `personas_migrator` (DDL/tests). Verificado que `personas_app` no puede ejecutar `CREATE TABLE`.
- InnoDB forzado en las conexiones.
- Rate limiting por IP, correo, usuario y usuario Telegram + token.
- Firma HMAC opcional para el bot (`TELEGRAM_SIGNATURE_ENABLED`).
- CORS con orígenes explícitos y `supports_credentials=false`.
- Cabeceras de seguridad en toda la API.
- Documentación deshabilitada por defecto en producción y protegible con HTTP Basic.

## 7. Decisiones técnicas

Documentadas en [DECISIONES.md](DECISIONES.md). Las principales:

1. Clave natural `(ci, ci_complemento)` con complemento `NOT NULL DEFAULT ''`.
2. Collation `utf8mb4_0900_ai_ci` + `nombre_normalizado` mantenido por observer.
3. Búsqueda del bot en una sola consulta con prioridad CI exacto → nombre completo → resto, tokens AND.
4. Expiración de token por token en lugar de expiración global de Sanctum.
5. Autorización en dos capas: middleware de abilities + Policies.
6. Baja lógica con conservación de auditoría.
7. Mutaciones de personas en transacción; lógica en servicios.
8. Importación con `maatwebsite/excel` 4.x para XLSX y lectura nativa para CSV; Job en cola `database`; upsert y errores por fila.
9. Separación de usuarios MySQL por privilegio.
10. InnoDB forzado por el entorno WAMP.
11. OpenAPI estático versionado en `docs/openapi.yaml`.
12. Búsqueda del panel reutiliza el ranking del bot pero sin log de Telegram, con `per_page` hasta 100 y filtro `activo`.
13. Datos fijos y datos de demostración separados: `DemoPersonaSeeder` (500 registros) no forma parte de `DatabaseSeeder`.

## 8. Limitaciones y pendientes

- **Cobertura de código:** no se puede medir sin instalar Xdebug o PCOV. Es una limitación del entorno, no de la suite.
- **Firma HMAC del bot:** deshabilitada por defecto (`TELEGRAM_SIGNATURE_ENABLED=false`); se recomienda activarla en producción.
- **Historial de Git:** las contraseñas de desarrollo rotadas siguen existiendo en commits anteriores. Si el repositorio se comparte o publica, se debe reescribir el historial o considerar esas credenciales definitivamente comprometidas (ya fueron rotadas en la BD local).
- **Cola `database`:** suficiente para el volumen actual; para volúmenes altos se puede migrar a Redis sin cambiar el Job.
- **Escalado horizontal:** la cola y la caché usan la BD; validar límites de conexiones antes de escalar.
- **Datos de smoke test:** la BD de desarrollo conserva registros de las pruebas manuales; no afectan a los tests porque estos usan `backend_personas_test`.

## 9. Entregables

| Archivo | Contenido |
| --- | --- |
| `README.md` | Instalación, operación, endpoints, roles, importación, pruebas. |
| `API_EXAMPLES.md` | Ejemplos `curl` de todos los flujos y errores. |
| `SECURITY.md` | Modelo de seguridad y tareas operativas. |
| `docs/DECISIONES.md` | Decisiones técnicas y su justificación. |
| `docs/openapi.yaml` | Contrato OpenAPI 3.1. |
| `docs/DESPLIEGUE.md` | Checklist de despliegue a producción. |
| `PLAN.md` | Estado real por fase y evidencias. |

## 10. Cierre

- Rama: `master`.
- Tag base: `v1.0.0`; esta entrega corresponde a `v1.1.0`.
- Suite final: **105 tests, 452 assertions, 0 fallos**.
