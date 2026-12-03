# Seguridad — API Personas

Este documento resume el modelo de seguridad y las tareas operativas mínimas.

## 1. Modelo de autenticación

- API **stateless** con tokens Bearer de Laravel Sanctum (`guard => []`).
- El token se emite en `POST /api/v1/auth/token` con correo, contraseña y `device_name`.
- Cada token guarda sus **abilities** y su fecha de expiración (`expires_at`).
- La expiración es **por token** (no global): permite TTL distinto para usuarios y para el bot.
- `POST /api/v1/auth/logout` revoca únicamente el token usado en la solicitud.
- Los usuarios inactivos no pueden autenticarse ni recibir tokens.

### TTL por defecto

| Rol | TTL | Variable |
| --- | --- | --- |
| `admin`, `consulta` | 30 días | `SANCTUM_TOKEN_EXPIRATION` |
| `service` (bot) | 365 días | `TELEGRAM_BOT_TOKEN_EXPIRATION` |

Ajuste ambos valores según su política. Para el bot se recomienda rotación periódica aunque el TTL sea largo.

## 2. Mínimo privilegio

| Rol | Abilities |
| --- | --- |
| `admin` | `personas:read`, `personas:write`, `edificios:read`, `edificios:write`, `import:run`, `auditoria:read`, `notificaciones:read` |
| `consulta` | `personas:read`, `edificios:read` |
| `service` | `telegram:search` |

- La autorización se aplica en **dos capas**: middleware `abilities:<ability>` y Policies (`PersonaPolicy`, `EdificioPolicy`).
- Al emitir un token, las abilities solicitadas se intersectan con las del rol. Nunca se pueden escalar privilegios.
- El token del bot **solo** puede llamar a `GET /api/v1/telegram/personas/buscar`.
- El endpoint de importación exige `import:run` y tiene rate limit propio.

## 3. Rotación de tokens

1. Emita un token nuevo con `POST /auth/token` (mismo usuario y `device_name` distinto).
2. Despliegue el nuevo token en el cliente.
3. Revogue el anterior con `POST /auth/logout` usando ese token.
4. Verifique en `personal_access_tokens` que el token revocado ya no exista.

Para el bot:

```bash
php artisan app:issue-token bot-telegram@local "bot-produccion" --ability=telegram:search
php artisan app:revoke-token <id-o-nombre>
```

Nunca reutilice el token del bot para tareas administrativas.

## 4. Contraseñas y secretos

- Contraseñas con hash bcrypt (`BCRYPT_ROUNDS=12` o superior).
- `.env` **no** se versiona. `.env.example` no contiene secretos.
- Los seeders de usuarios exigen `ADMIN_INITIAL_PASSWORD` y `CONSULTA_INITIAL_PASSWORD`; no hay contraseñas por defecto en el código.
- El usuario de servicio del bot tiene una contraseña aleatoria inutilizable.
- No incluya tokens, contraseñas ni el secreto HMAC en logs, capturas o issues.
- En producción use un gestor de secretos (Vault, SSM, variables del orquestador, etc.).

## 5. Telegram

El endpoint del bot exige:

1. `Authorization: Bearer <token>` con ability `telegram:search`.
2. Cabecera `X-Telegram-User-Id` con un ID numérico autorizado.
3. Autorización por tabla `telegram_usuarios_autorizados` o allowlist `TELEGRAM_ALLOWED_USER_IDS`.

Defensa en profundidad opcional:

- `TELEGRAM_SIGNATURE_ENABLED=true` exige `X-Telegram-Timestamp` y `X-Telegram-Signature`.
- La firma es `HMAC-SHA256(secret, "{timestamp}.{body}")`.
- `TELEGRAM_SIGNATURE_TOLERANCE` (por defecto 300 s) limita la reutilización.
- Use un `TELEGRAM_WEBHOOK_SECRET` largo y aleatorio, distinto por entorno.

La búsqueda solo devuelve personas activas y no expone `fecha_nacimiento` ni datos internos. Cada consulta se registra en `telegram_consultas` (usuario, token, término, resultados, IP).

## 6. Retención de datos

| Dato | Retención |
| --- | --- |
| `telegram_consultas` | `TELEGRAM_QUERY_RETENTION_DAYS` (90 por defecto), purgado por `app:purge-telegram-logs`. |
| Archivos de importación | Permanecen en `storage/app/private/importaciones`; elimínelos según su política. |
| Auditoría de personas | No se borra al desactivar personas. |
| Tokens revocados | Se eliminan de `personal_access_tokens` al hacer logout. |

Programe la purga:

```bash
php artisan schedule:run
```

## 7. Rate limiting

| Limiter | Límite | Clave |
| --- | --- | --- |
| `public` | 30/min | IP |
| `login` | 5/min | correo + IP |
| `normal` / `admin` | 120/min | usuario |
| `import` | 5/min | usuario |
| `telegram` | 60/min y 300/hora | usuario Telegram + token |

Los `429` incluyen `Retry-After`. No desactive los límites en producción; ajústelos si su volumen lo requiere.

## 8. Red y cabeceras

- Fuerce HTTPS en producción (`APP_ENV=production`); la aplicación aplica `URL::forceScheme('https')`.
- CORS restringido por `CORS_ALLOWED_ORIGINS`; no use `*` con credenciales.
- Se agregan cabeceras de seguridad (`X-Content-Type-Options`, `X-Frame-Options`, `Referrer-Policy`, etc.).
- Configure proxies de confianza solo si está detrás de un balanceador conocido (`TRUSTED_PROXIES`).
- `APP_DEBUG=false` en producción para no filtrar trazas ni secretos.

## 9. Base de datos

- `personas_app`: solo DML (`SELECT`, `INSERT`, `UPDATE`, `DELETE`, `REFERENCES`) sobre la base de ejecución.
- `personas_migrator`: DDL y tests; nunca se usa en runtime.
- Motor **InnoDB** forzado en las conexiones para garantizar transacciones y claves foráneas.
- Respaldos periódicos y restauración probada.

## 10. Documentación

- Swagger UI (`/docs/api`) y el contrato (`/docs/openapi.yaml`) están deshabilitados en producción por defecto (`API_DOCS_ENABLED=false`).
- Si se habilitan, proteja con HTTP Basic (`API_DOCS_USERNAME` / `API_DOCS_PASSWORD`) y restringa por red cuando sea posible.

## 11. Registro y monitoreo

- Registre intentos `401`/`403`, `429` y fallos de importación.
- No registre tokens completos ni contraseñas.
- Alerte sobre picos de `429`, errores `500` y jobs fallidos.
- Revise `importacion_errores` y `mensaje_error` de importaciones fallidas.

## 12. Reporte de vulnerabilidades

No abra un issue público con detalles explotables. Envíe el reporte al responsable del proyecto con:

- Versión/commit afectado.
- Pasos de reproducción.
- Impacto estimado.
- Mitigación sugerida.

Se confirmará la recepción y se coordinará la divulgación.
