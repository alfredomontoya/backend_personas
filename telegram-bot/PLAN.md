# Plan de implementación — Bot de Telegram para la API de Personas

> Documento de trabajo del bot Python. El contrato fue verificado contra el
> backend Laravel existente; no se inventaron campos, rutas ni variables.

## 1. Objetivo

Crear una aplicación Python independiente en `telegram-bot/` que permita a
usuarios autorizados de Telegram consultar el directorio de personas mediante
`GET /api/v1/telegram/personas/buscar`. El único cambio en Laravel fue ampliar el
contrato de `PersonaBusquedaResource`; no se tocaron rutas, auth ni permisos.

## 2. Análisis del backend (fuente de verdad)

### 2.1 Ruta y middleware

`GET /api/v1/telegram/personas/buscar` (`routes/api.php`):

1. `auth:sanctum` — token Bearer del bot.
2. `abilities:telegram:search` — solo tokens con esa ability.
3. `telegram.signature` — HMAC opcional (`VerifyTelegramSignature`).
4. `telegram.allowed` — valida `X-Telegram-User-Id` (`EnsureTelegramUserAllowed`).
5. `throttle:telegram` — 60/min y 300/h por `telegram_user_id + token_id`.

### 2.2 Parámetros

| Parámetro | Regla real |
| --- | --- |
| `q` | Obligatorio, string, 2–100 caracteres, espacios colapsados |
| `per_page` | Opcional, entero 1–10, default 10 |
| `page` | Opcional, entero ≥ 1 |

El bot envía `q` y `per_page=5`, tal como exige el enunciado.

### 2.3 Cabeceras

- `Authorization: Bearer <token Sanctum>`
- `X-Telegram-User-Id: <id numérico>` (obligatoria)
- `Accept: application/json`
- Si `TELEGRAM_SIGNATURE_ENABLED=true`:
  - `X-Telegram-Timestamp: <unix seconds>`
  - `X-Telegram-Signature: hex(HMAC-SHA256(secret, timestamp + "." + rawBody))`
  - En un GET sin cuerpo, el crudo es `timestamp + "."`.
  - Tolerancia: `TELEGRAM_SIGNATURE_TOLERANCE` (300 s por defecto).

### 2.4 Respuesta 200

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

- `edificio`, `puesto`, `fecha_nacimiento`, `created_at` y `updated_at` pueden
  ser `null`.
- `ci_complemento` llega como cadena vacía cuando no existe.
- Los campos ampliados se añadieron a `PersonaBusquedaResource`; el endpoint y
  sus permisos no cambiaron.

### 2.5 Errores

| Código | Cuerpo |
| --- | --- |
| `401` | `{success:false, message:"No autenticado.", errors:{auth:[...]}}` |
| `403` | `{success:false, message:"No tiene permiso...", errors:{authorization:[...]}}` |
| `422` | `{success:false, message:"Los datos enviados no son válidos.", errors:{...}}` |
| `429` | `{success:false, message:"Demasiadas solicitudes...", retry_after:N}` + `Retry-After` |

### 2.6 Auditoría

El backend registra cada consulta en `telegram_consultas`
(`telegram_user_id`, token, término, resultados, IP). El bot no registra nada
por su cuenta ni guarda datos personales.

### 2.7 Autorización de usuarios de Telegram

`EnsureTelegramUserAllowed` exige que el ID exista en
`telegram_usuarios_autorizados` con `activo=true`. Si
`TELEGRAM_ALLOWED_USER_IDS` no está vacía, además debe aparecer en esa lista.
El bot reenvía el ID real del remitente y deja la decisión final a Laravel.

## 3. Decisiones de implementación

| Punto | Decisión |
| --- | --- |
| Directorio | `telegram-bot/` (confirmado por el usuario) |
| Ejecución | Long polling; sin webhook, ngrok ni servicios externos |
| Estructura | `bot/` con `api/`, `handlers/`, `keyboards/` y `utils/` |
| Entrada | `run.py` y `python -m bot.main` |
| Resultados | Lista resumida con hasta 5 personas por página (`per_page=5`) |
| Paginación | Botones `‹ Anterior` / `Siguiente ›`; caché de páginas por búsqueda |
| Ficha | Mensaje nuevo al pulsar una persona, con todos los datos expuestos |
| Vencimiento | La lista y sus botones caducan a los 15 minutos |
| Backend | Solo se amplió `PersonaBusquedaResource`; sin rutas nuevas |
| HMAC | Soportado y activable por `.env`; desactivado por defecto |
| Autorización | Delegada siempre en Laravel |
| Comandos | `/start`, `/help`, `/id` + texto libre + botones inline |
| Logs | `logging` estándar; nunca se registran tokens, secretos ni datos personales |
| Pruebas | `pytest` + `httpx.MockTransport`, sin Laravel en ejecución |

## 4. Estructura de archivos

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

## 5. Fases

- [x] **Fase 0 — Análisis y documentación**: revisar rutas, middleware,
      controlador, requests, resource, configuración y pruebas del backend.
- [x] **Fase 1 — Scaffolding**: estructura de paquetes, dependencias,
      `.env.example`, `.env` local y `.gitignore`.
- [x] **Fase 2 — Configuración y logging**: validación de variables, defaults,
      booleanos, IDs de admin, timeout y niveles de log.
- [x] **Fase 3 — Cliente API**: `httpx.AsyncClient` reutilizable, Bearer,
      `X-Telegram-User-Id`, HMAC, parseo y errores tipados.
- [x] **Fase 4 — Formateo**: HTML seguro, campos nulos, sin resultados, aviso de
      más coincidencias y corte a 4096 caracteres.
- [x] **Fase 5 — Handlers**: `/start`, `/help`, `/id`, menú y búsqueda por texto.
- [x] **Fase 6 — Pruebas**: configuración, validación, formateo, cliente y
      errores `401/403/422/429/500`, timeout y JSON inesperado.
- [x] **Fase 7 — Verificación real**: Laravel activo, tokens reales y usuario
      autorizado. Búsquedas funcionando desde Telegram.
- [x] **Fase 8 — Lista paginada y ficha**: ampliación de
      `PersonaBusquedaResource`, lista resumida, botones por persona,
      paginación con caché, ficha en mensaje nuevo y vencimiento a los
      15 minutos.

## 6. Comportamiento del bot

- `/start` muestra el mensaje de bienvenida y un teclado con accesos rápidos.
- `/help` muestra las instrucciones de uso.
- `/id` muestra el ID de Telegram del remitente para que el administrador lo
  autorice en Laravel.
- Cualquier texto libre se valida localmente (2–100 caracteres) y se envía a la
  API.
- Se muestra “escribiendo…” mientras se consulta.
- La respuesta es una lista institucional con encabezado
  `🏛️ CONSULTA DE PERSONAL`, separador, consulta, página y total.
- Cada persona aparece como un botón con nombre y CI; al pulsarlo se envía en un
  mensaje nuevo la ficha `🏛️ FICHA DE PERSONA` dentro de un `<blockquote>`.
- La ficha muestra CI con complemento, nombre, fecha de nacimiento, tipo,
  puesto, edificio, estado, fecha de registro y de actualización.
- Fechas en `dd/mm/yyyy` y `dd/mm/yyyy HH:mm`; los nulos muestran
  “No registrado”.
- Los botones `‹ Anterior` / `Siguiente ›` cambian de página editando la lista;
  las páginas visitadas se cachean en memoria.
- La lista caduca a los 15 minutos y una búsqueda nueva invalida los botones
  anteriores.
- Si no hay coincidencias: “No se encontraron personas con ese criterio de
  búsqueda.”
- Los mensajes largos se dividen respetando el límite de 4096 caracteres.

## 7. Manejo de errores

| Situación | Respuesta al usuario |
| --- | --- |
| `401` | El servicio no está autenticado; avisar al administrador |
| `403` | Usuario no autorizado; solicitar acceso |
| `422` | Consulta inválida; mostrar el primer error del backend |
| `429` | Indicar los segundos de espera (`retry_after`) |
| `5xx` | Error interno del servicio; intentar más tarde |
| Timeout | La API no respondió a tiempo |
| Error de conexión | Verificar que Laravel esté ejecutándose |
| JSON inesperado | Respuesta inesperada del servicio |

Nunca se muestran credenciales, rutas internas, trazas ni excepciones técnicas.

## 8. Seguridad

- `.env` y `venv/` ignorados por Git; `.env.example` sin secretos.
- El token de BotFather y el token Sanctum son secretos distintos.
- No se registran tokens, secretos, consultas ni nombres en los logs.
- No se almacena información personal en archivos locales.
- La autorización definitiva vive en Laravel, no en el bot.
- No se exponen comandos administrativos por Telegram.
- Se recomienda rotar el token expuesto actualmente en `app.http`.

## 9. Pruebas implementadas

- **Configuración**: defaults, variables obligatorias, URL, IDs de admin,
  booleanos, firma HMAC, timeout y nivel de log.
- **Formateo**: normalización, límites 2–100, lista institucional, ficha
  completa, `ci_complemento`, fechas, nulos, escape HTML, sin resultados,
  paginación y división de mensajes.
- **Teclados**: etiqueta nombre + CI, truncado, numeración global, navegación
  primera/intermedia/última página y `callback_data` sin datos personales.
- **Búsqueda**: lista con teclado, búsqueda sin resultados que invalida la lista
  anterior y `403` que descarta los datos en caché.
- **Callbacks**: detalle sin consultar la API, página cacheada, página nueva con
  consulta a la API, lista vencida, usuario distinto, índice inválido, página
  fuera de rango, `403` y `429`.
- **API**: URL, `q`, `per_page=5`, `page`, `Authorization`,
  `X-Telegram-User-Id`, firma HMAC exacta, `401`, `403`, `422`, `429` (JSON y
  cabecera), `500`, JSON inválido, estructura inesperada, timeout y error de
  conexión.

## 10. Pendientes y observaciones

1. La verificación real contra Laravel requiere completar `.env` con tokens
   reales y autorizar un usuario de Telegram. Ya validado con el usuario
   `8597175112`.
2. El enunciado menciona `telegram-boot/`, pero el directorio confirmado es
   `telegram-bot/`.
3. El token real pegado en `app.http` debe revocarse/rotarse.
4. El estado de la lista se guarda solo en memoria y se pierde al reiniciar el
   bot; en ese caso el usuario debe repetir la búsqueda.
5. La allowlist `TELEGRAM_ALLOWED_USER_IDS` no sustituye a la tabla: el ID debe
   existir en `telegram_usuarios_autorizados`.
