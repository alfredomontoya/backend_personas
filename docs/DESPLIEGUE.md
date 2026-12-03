# Checklist de despliegue — API Personas v1.0.0

Checklist para llevar la API a producción. Ejecute los pasos en orden y marque cada verificación.

## 1. Requisitos del servidor

- [ ] PHP 8.3+ con `pdo_mysql`, `mbstring`, `openssl`, `fileinfo`, `zip`, `intl`, `bcmath`, `gd`.
- [ ] Composer 2.x.
- [ ] MySQL 8.0+ con InnoDB.
- [ ] HTTPS con certificado válido.
- [ ] Worker de cola supervisado (supervisor/systemd) y cron para el scheduler.

## 2. Base de datos y usuarios

Cree las bases y usuarios con un administrador MySQL:

```sql
CREATE DATABASE backend_personas
  CHARACTER SET utf8mb4 COLLATE utf8mb4_0900_ai_ci;

CREATE USER 'personas_app'@'%' IDENTIFIED BY '<password-runtime>';
GRANT SELECT, INSERT, UPDATE, DELETE, REFERENCES
  ON backend_personas.* TO 'personas_app'@'%';

CREATE USER 'personas_migrator'@'%' IDENTIFIED BY '<password-ddl>';
GRANT ALL PRIVILEGES ON backend_personas.* TO 'personas_migrator'@'%';

FLUSH PRIVILEGES;
```

- [ ] `personas_app` solo tiene DML (sin `CREATE`, `ALTER`, `DROP`).
- [ ] `personas_migrator` se usa únicamente para migraciones; no se configura en el runtime web.
- [ ] La base usa `utf8mb4` y `utf8mb4_0900_ai_ci`.
- [ ] El motor por defecto es InnoDB (la aplicación lo fuerza en la conexión).

> No cree `backend_personas_test` en producción ni otorgue grants de pruebas.

## 3. Código y dependencias

```bash
git fetch --tags
git checkout v1.0.0
composer install --no-dev --optimize-autoloader --no-interaction
```

- [ ] `APP_ENV=production`.
- [ ] `APP_DEBUG=false`.
- [ ] `APP_KEY` generada (`php artisan key:generate --force`) y respaldada.
- [ ] `.env` con permisos restringidos; nunca versionado.

Variables mínimas a revisar en `.env`:

```dotenv
APP_ENV=production
APP_DEBUG=false
APP_URL=https://api.example.com

DB_CONNECTION=mysql
DB_HOST=127.0.0.1
DB_PORT=3306
DB_DATABASE=backend_personas
DB_USERNAME=personas_app
DB_PASSWORD=<password-runtime>
DB_CHARSET=utf8mb4
DB_COLLATION=utf8mb4_0900_ai_ci

QUEUE_CONNECTION=database
FILESYSTEM_DISK=local
CACHE_STORE=database
SESSION_DRIVER=database

CORS_ALLOWED_ORIGINS=https://panel.example.com

TELEGRAM_ALLOWED_USER_IDS=
TELEGRAM_SIGNATURE_ENABLED=true
TELEGRAM_WEBHOOK_SECRET=<secreto-largo-aleatorio>
TELEGRAM_SIGNATURE_TOLERANCE=300
TELEGRAM_QUERY_RETENTION_DAYS=90

API_DOCS_ENABLED=false
```

- [ ] `CORS_ALLOWED_ORIGINS` contiene solo los orígenes reales (sin `*`).
- [ ] `TELEGRAM_SIGNATURE_ENABLED=true` y el secreto es distinto por entorno.
- [ ] `API_DOCS_ENABLED=false` (o Basic Auth si se expone la documentación).
- [ ] `LOG_LEVEL=warning` o `error`; `APP_DEBUG=false`.

## 4. Migraciones y datos iniciales

```bash
php artisan migrate --database=migrator --force
```

- [ ] Migraciones aplicadas sin errores.
- [ ] Solo en el primer despliegue: `php artisan db:seed --force` con `ADMIN_INITIAL_PASSWORD` y `CONSULTA_INITIAL_PASSWORD` definidos.
- [ ] **No** ejecutar `DemoPersonaSeeder` en producción; ese seeder crea 500 personas ficticias y es solo para desarrollo.
- [ ] Contraseñas iniciales cambiadas o rotadas tras el primer acceso.
- [ ] Usuario del bot creado y token emitido:

```bash
php artisan app:issue-token bot-telegram@local "bot-produccion" --ability=telegram:search
```

- [ ] IDs de Telegram autorizados cargados en `telegram_usuarios_autorizados` (o en la allowlist).
- [ ] Guarde el token del bot en el gestor de secretos del servicio de Telegram; no lo pegue en tickets ni logs.

## 5. Cachés y optimización

```bash
php artisan optimize:clear
php artisan config:cache
php artisan route:cache
php artisan event:cache
php artisan view:cache
```

- [ ] `php artisan about` muestra `Environment: production`, `Debug Mode: DISABLED`.
- [ ] Tras cambiar variables de entorno, ejecute `php artisan config:cache` de nuevo.
- [ ] No ejecute `optimize:clear` en caliente salvo necesidad; vuelva a cachear después.

## 6. Cola y scheduler

Worker (ejemplo con Supervisor):

```ini
[program:personas-worker]
process_name=%(program_name)s_%(process_num)02d
command=php /var/www/backend-personas/artisan queue:work --sleep=1 --tries=3 --timeout=120
autostart=true
autorestart=true
user=www-data
numprocs=1
redirect_stderr=true
stdout_logfile=/var/log/personas-worker.log
stopwaitsecs=3600
```

- [ ] Worker activo y reiniciado tras cada despliegue (`php artisan queue:restart`).
- [ ] `failed_jobs` monitoreado.
- [ ] Cron cada minuto:

```cron
* * * * * cd /var/www/backend-personas && php artisan schedule:run >> /dev/null 2>&1
```

- [ ] Purga de logs de Telegram programada (`app:purge-telegram-logs`).

## 7. Servidor web

- [ ] Document root apunta a `public/`.
- [ ] `storage/` y `bootstrap/cache/` escribibles por el usuario web.
- [ ] HTTPS forzado (la aplicación aplica `URL::forceScheme('https')` en producción).
- [ ] `TRUSTED_PROXIES` configurado solo si hay un balanceador conocido.
- [ ] `APP_URL` coincide con el dominio público.
- [ ] Cabeceras verificadas:

```bash
curl -sI https://api.example.com/api/v1/health | grep -Ei 'x-content-type|x-frame|referrer|permissions|content-security'
```

## 8. Verificación posterior al despliegue

```bash
# Salud
curl -s https://api.example.com/api/v1/health -H "Accept: application/json"

# Token administrativo (usar un usuario real, no el de ejemplo)
curl -s -X POST https://api.example.com/api/v1/auth/token \
  -H "Accept: application/json" -H "Content-Type: application/json" \
  -d '{"email":"<admin>","password":"<password>","device_name":"verificacion"}'

# Listado autenticado
curl -s https://api.example.com/api/v1/personas?per_page=1 \
  -H "Authorization: Bearer <token>" -H "Accept: application/json"

# Documentación debe estar deshabilitada
curl -s -o /dev/null -w "%{http_code}\n" https://api.example.com/docs/api
# esperado: 404
```

- [ ] `health` responde `200`.
- [ ] El token se emite y `/auth/me` devuelve el rol correcto.
- [ ] Un token `consulta` recibe `403` al escribir.
- [ ] `/docs/api` responde `404` (o `401` si se habilitó con Basic Auth).
- [ ] La importación encola y el worker la procesa.
- [ ] Los logs no contienen tokens ni contraseñas.

## 9. Respaldos y monitoreo

- [ ] Respaldo completo de la base antes de migrar.
- [ ] Restauración probada en un entorno de staging.
- [ ] Alertas para `500`, `429` anómalos, jobs fallidos y errores de importación.
- [ ] Rotación de tokens y secretos según [SECURITY.md](../SECURITY.md).
- [ ] Retención de archivos de `storage/app/private/importaciones` definida.

## 10. Rollback

1. Detener el worker (`php artisan queue:restart` no basta para rollback; detenga el supervisor).
2. Volver al tag/commit anterior y ejecutar `composer install --no-dev --optimize-autoloader`.
3. Restaurar la base desde el respaldo si la migración es irreversible.
4. `php artisan optimize:clear && php artisan config:cache && php artisan route:cache`.
5. Reiniciar worker y PHP-FPM.
6. Verificar `health`, autenticación y un listado.
