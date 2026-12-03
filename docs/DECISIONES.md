# Decisiones técnicas

Registro de las decisiones relevantes y su justificación. Se actualiza al cerrar cada fase.

---

## 1. Identidad de personas: CI + complemento

**Decisión:** la clave natural es la pareja `(ci, ci_complemento)`, con `ci_complemento` `VARCHAR(10) NOT NULL DEFAULT ''`.

**Motivo:**

- En Bolivia el CI puede llevar un complemento (p. ej. `1A`, `2B`) y dos personas pueden compartir el número base.
- Un `ci` nullable o un `unique(ci)` simple impediría esos casos o generaría duplicados.
- Usar cadena vacía en lugar de `NULL` evita problemas de unicidad: en MySQL varios `NULL` no colisionan.

**Consecuencias:**

- El índice único `personas_ci_complemento_unique` cubre la pareja.
- La API expone `ci` como texto para conservar ceros a la izquierda.
- Las importaciones buscan por la pareja y restauran registros con soft delete.

---

## 2. Collation y normalización de nombres

**Decisión:** base de datos `utf8mb4` con `utf8mb4_0900_ai_ci`; además, una columna `nombre_normalizado` mantenida por `PersonaObserver`.

**Motivo:**

- `utf8mb4_0900_ai_ci` es insensible a mayúsculas y tildes, adecuada para nombres en español.
- La normalización explícita (mayúsculas, sin tildes, espacios colapsados) hace que la búsqueda sea predecible y indexable, sin depender solo del collation.

**Consecuencias:**

- La búsqueda del bot usa `nombre_normalizado` con `LIKE` por prefijo/token.
- El nombre original se conserva para visualización y auditoría.
- Los CI no se normalizan con collation: se comparan como texto numérico.

---

## 3. Estrategia de búsqueda del bot

**Decisión:** una sola consulta con `CASE` que prioriza:

1. CI exacto (con o sin complemento).
2. Nombre completo exacto.
3. Resto de coincidencias (CI parcial por prefijo o tokens de nombre).

**Motivo:**

- El bot necesita respuestas rápidas y ordenadas por relevancia.
- Evita múltiples consultas y N+1.
- Los tokens de nombre se combinan con **AND** (todos deben aparecer), lo que reduce falsos positivos.
- Se buscan solo personas `activo = true` y no eliminadas.

**Consecuencias:**

- `q` se normaliza (tildes, mayúsculas, espacios).
- `per_page` se limita a 10.
- La respuesta no incluye `fecha_nacimiento` ni datos internos.
- Cada consulta se registra en `telegram_consultas`; si el log falla, no se bloquea la respuesta.

**Búsqueda del panel:**

- `GET /personas/buscar?q=` reutiliza el mismo servicio y ranking, pero:
  - no exige cabeceras de Telegram ni firma HMAC;
  - no escribe en `telegram_consultas`;
  - permite `activo=false` para consultar personas dadas de baja lógica;
  - `per_page` llega a 100 (el bot se limita a 10);
  - devuelve `PersonaResource` con la paginación estándar del panel.

---

## 4. Autenticación por tokens con expiración por token

**Decisión:** Sanctum stateless (`guard => []`) y `expires_at` calculado en `TokenService` por rol.

**Motivo:**

- La API no usa sesiones ni cookies.
- La expiración global de Sanctum sobrescribe `expires_at` y no permite TTL diferenciado.
- El bot necesita un TTL largo; los usuarios administrativos, uno más corto.

**Consecuencias:**

- Cada token guarda abilities y expiración propias.
- El middleware `abilities` y las Policies validan permisos en dos capas.
- Al emitir, las abilities se intersectan con las del rol para evitar escalamiento.

---

## 5. Autorización en dos capas

**Decisión:** middleware `abilities:<ability>` + Policies (`PersonaPolicy`, `EdificioPolicy`) con `AuthorizesRequests`.

**Motivo:**

- El middleware corta temprano por ability.
- La Policy protege operaciones sobre recursos concretos y permite reglas futuras (propietario, estado, etc.).
- El mensaje de error es uniforme (`403`).

---

## 6. Borrado lógico y auditoría

**Decisión:** `DELETE` de persona aplica `activo = false` y soft delete; la auditoría no se borra.

**Motivo:**

- Conserva historial para auditoría y reclamos.
- Permite restaurar registros desde una importación.
- Evita pérdida de integridad referencial.

**Consecuencias:**

- Los listados excluyen eliminados por defecto.
- La importación usa `withTrashed()` y restaura si corresponde.
- La auditoría registra `desactivado`/`eliminado` con valores anteriores y nuevos.

---

## 7. Transacciones y servicios

**Decisión:** los controladores son delgados; la lógica vive en servicios. Las mutaciones de personas se ejecutan en transacción.

**Motivo:**

- Mantiene consistencia entre persona, auditoría y notificación.
- Facilita pruebas y reutilización (API, importación, comandos).

**Consecuencias:**

- Si falla la auditoría o la notificación, se revierte la mutación.
- Los jobs y servicios comparten reglas de normalización.

---

## 8. Importación XLSX/CSV

**Decisión:** usar `maatwebsite/excel ^4.0` para XLSX y lectura nativa para CSV; procesar en un Job de cola `database`, con upsert por `(ci, ci_complemento)` y errores por fila.

**Motivo:**

- `maatwebsite/excel` 3.x no es compatible con PHP 8.3/Laravel 13; la 4.x sí.
- El CSV requiere control de BOM, codificación Windows-1252 y delimitador `,`/`;`, que se resuelve mejor de forma nativa.
- Las cargas pueden ser pesadas: la cola evita timeouts HTTP.
- Aislar errores por fila permite importar el resto aunque algunas filas fallen.
- El upsert evita duplicados y permite actualizaciones masivas.

**Consecuencias:**

- Cada fila se guarda en su propia transacción.
- El archivo se guarda en disco privado con SHA-256 para bloquear reimportaciones idénticas.
- El Job es reintentable e idempotente; `failed()` marca la importación como `fallida`.
- Los errores se guardan en `importacion_errores` con snapshot de la fila.

---

## 9. Dos usuarios MySQL

**Decisión:** `personas_app` para runtime (DML) y `personas_migrator` para DDL/migraciones/tests.

**Motivo:**

- Mínimo privilegio: la aplicación no puede alterar el esquema.
- Los tests usan `RefreshDatabase` y necesitan DDL.
- Facilita auditoría de accesos y limita el impacto de una credencial comprometida.

**Consecuencias:**

- `php artisan migrate --database=migrator`.
- `phpunit.xml` apunta a `personas_migrator` y `backend_personas_test`.
- El runtime nunca usa `personas_migrator`.

---

## 10. InnoDB forzado

**Decisión:** `'engine' => 'InnoDB'` en las conexiones `mysql` y `migrator`.

**Motivo:**

- WAMP trae `default_storage_engine = MyISAM`, que no soporta transacciones ni claves foráneas y limita índices.
- El esquema depende de FK, transacciones y `softDeletes`.

**Consecuencias:**

- Todas las tablas se crean en InnoDB.
- Los tests y las importaciones pueden usar transacciones de forma segura.

---

## 11. Cola `database`

**Decisión:** `QUEUE_CONNECTION=database` con worker supervisado.

**Motivo:**

- No requiere infraestructura adicional (Redis, SQS) para el alcance actual.
- La tabla `jobs` ya forma parte del esquema y permite reintentos/backoff.

**Consecuencias:**

- Es obligatorio mantener `php artisan queue:work` activo.
- Para volúmenes mayores se puede migrar a Redis sin cambiar el código del Job.

---

## 12. Documentación OpenAPI estática

**Decisión:** contrato OpenAPI 3.1 en `docs/openapi.yaml` y Swagger UI servida en `/docs/api`.

**Motivo:**

- El contrato se versiona junto al código y es fácil de revisar en pull requests.
- No requiere generación en runtime ni anotaciones dispersas.
- Swagger UI se sirve con assets públicos y apunta al YAML.

**Consecuencias:**

- Hay que mantener el YAML sincronizado con las rutas.
- En producción está deshabilitado por defecto y puede protegerse con HTTP Basic.

---

## 13. Datos de demostración

**Decisión:** separar los datos fijos de los datos masivos de prueba.

- `PersonaSeeder` crea solo 3 personas fijas (CI con ceros y complemento).
- `DemoPersonaSeeder` crea 500 personas activas con CI `8000000`–`8000499`, nombres en español y rotación de edificios.
- `DemoPersonaSeeder` no está en `DatabaseSeeder`; se ejecuta a demanda con `--class`.

**Motivo:**

- `php artisan db:seed --force` se usa en el primer despliegue; no debe cargar 500 registros ficticios en producción.
- El seeder demo es idempotente: repetirlo no duplica registros.
- CI deterministas evitan colisiones con las 3 personas fijas y entre las 500.

**Consecuencias:**

- Para probar listados y búsquedas en desarrollo: `php artisan db:seed --class=DemoPersonaSeeder`.
- Los tests no ejecutan seeders; siguen creando sus propios registros con factories.
