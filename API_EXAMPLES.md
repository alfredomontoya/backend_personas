# Ejemplos de uso — API Personas

Ejemplos con `curl` sobre un servidor local. Ajuste `API` y las credenciales.

```bash
export API="http://127.0.0.1:8000/api/v1"
export EMAIL="admin@local"
export PASSWORD="<password>"
```

> En PowerShell puede definir `$API = "http://127.0.0.1:8000/api/v1"` y usar `curl.exe` (el alias `curl` de PowerShell no acepta las mismas opciones).

Todos los ejemplos envían `Accept: application/json` para recibir errores en JSON.

---

## 1. Salud

```bash
curl -s "$API/health" -H "Accept: application/json"
```

```json
{"success":true,"message":"API disponible","data":{"status":"ok"}}
```

---

## 2. Autenticación

### 2.1 Obtener token

```bash
curl -s -X POST "$API/auth/token" \
  -H "Accept: application/json" \
  -H "Content-Type: application/json" \
  -d "{
    \"email\": \"$EMAIL\",
    \"password\": \"$PASSWORD\",
    \"device_name\": \"curl-demo\"
  }"
```

Guarde el token (requiere `jq`; si no lo tiene, copie `data.access_token`):

```bash
export TOKEN=$(curl -s -X POST "$API/auth/token" \
  -H "Accept: application/json" \
  -H "Content-Type: application/json" \
  -d "{\"email\":\"$EMAIL\",\"password\":\"$PASSWORD\",\"device_name\":\"curl-demo\"}" \
  | jq -r '.data.access_token')
```

### 2.2 Token con abilities limitadas

```bash
curl -s -X POST "$API/auth/token" \
  -H "Accept: application/json" \
  -H "Content-Type: application/json" \
  -d "{
    \"email\": \"$EMAIL\",
    \"password\": \"$PASSWORD\",
    \"device_name\": \"solo-lectura\",
    \"abilities\": [\"personas:read\"]
  }"
```

### 2.3 Usuario autenticado

```bash
curl -s "$API/auth/me" \
  -H "Authorization: Bearer $TOKEN" \
  -H "Accept: application/json"
```

### 2.4 Revocar token

```bash
curl -s -X POST "$API/auth/logout" \
  -H "Authorization: Bearer $TOKEN" \
  -H "Accept: application/json"
```

---

## 3. Personas

### 3.1 Listar con filtros y paginación

```bash
curl -s "$API/personas?nombre=alvarez&tipo=ITEM&activo=true&per_page=10&page=1&sort=nombre&direction=asc" \
  -H "Authorization: Bearer $TOKEN" \
  -H "Accept: application/json"
```

```json
{
  "success": true,
  "message": "Personas obtenidas correctamente.",
  "data": [
    {
      "id": 1,
      "ci": "4725253",
      "ci_complemento": "",
      "nombre": "JOSÉ ÁLVAREZ",
      "fecha_nacimiento": "1980-05-12",
      "tipo": "ITEM",
      "puesto": "ANALISTA",
      "activo": true,
      "edificio": { "id": 1, "nombre": "EDIFICIO CENTRAL", "descripcion": null, "activo": true },
      "created_at": "2026-12-03T12:00:00+00:00",
      "updated_at": "2026-12-03T12:00:00+00:00"
    }
  ],
  "meta": { "current_page": 1, "per_page": 10, "total": 1, "last_page": 1 }
}
```

### 3.2 Obtener una persona

```bash
curl -s "$API/personas/1" \
  -H "Authorization: Bearer $TOKEN" \
  -H "Accept: application/json"
```

### 3.3 Crear persona

```bash
curl -s -X POST "$API/personas" \
  -H "Authorization: Bearer $TOKEN" \
  -H "Accept: application/json" \
  -H "Content-Type: application/json" \
  -d '{
    "ci": "004725253",
    "ci_complemento": "1A",
    "nombre": "JOSÉ ÁLVAREZ MONTOYA",
    "fecha_nacimiento": "1980-05-12",
    "edificio_id": 1,
    "tipo": "ITEM",
    "puesto": "ANALISTA",
    "activo": true
  }'
```

Respuesta `201`:

```json
{
  "success": true,
  "message": "Persona registrada correctamente.",
  "data": { "id": 2, "ci": "004725253", "ci_complemento": "1A", "tipo": "ITEM", "activo": true }
}
```

### 3.4 Reemplazar persona (PUT)

`ci`, `nombre` y `tipo` son obligatorios. Si omite `fecha_nacimiento`, `edificio_id` o `puesto`, se guardan como `null`.

```bash
curl -s -X PUT "$API/personas/2" \
  -H "Authorization: Bearer $TOKEN" \
  -H "Accept: application/json" \
  -H "Content-Type: application/json" \
  -d '{
    "ci": "004725253",
    "ci_complemento": "1A",
    "nombre": "JOSÉ ÁLVAREZ M.",
    "tipo": "CONTRATO",
    "edificio_id": 2,
    "puesto": "SUPERVISOR"
  }'
```

### 3.5 Actualizar parcialmente (PATCH)

```bash
curl -s -X PATCH "$API/personas/2" \
  -H "Authorization: Bearer $TOKEN" \
  -H "Accept: application/json" \
  -H "Content-Type: application/json" \
  -d '{"puesto": "JEFE DE UNIDAD", "activo": true}'
```

### 3.6 Desactivar persona

```bash
curl -s -o /dev/null -w "%{http_code}\n" -X DELETE "$API/personas/2" \
  -H "Authorization: Bearer $TOKEN" \
  -H "Accept: application/json"
```

Respuesta: `204` sin cuerpo. La auditoría se conserva.

---

## 4. Edificios

### 4.1 Listar

```bash
curl -s "$API/edificios?activo=true&per_page=20" \
  -H "Authorization: Bearer $TOKEN" \
  -H "Accept: application/json"
```

### 4.2 Crear

```bash
curl -s -X POST "$API/edificios" \
  -H "Authorization: Bearer $TOKEN" \
  -H "Accept: application/json" \
  -H "Content-Type: application/json" \
  -d '{"nombre": "EDIFICIO ESTE", "descripcion": "Bloque administrativo", "activo": true}'
```

### 4.3 Actualizar

```bash
curl -s -X PATCH "$API/edificios/1" \
  -H "Authorization: Bearer $TOKEN" \
  -H "Accept: application/json" \
  -H "Content-Type: application/json" \
  -d '{"descripcion": "Planta baja y primer piso"}'
```

### 4.4 Eliminar

```bash
curl -s -o /dev/null -w "%{http_code}\n" -X DELETE "$API/edificios/4" \
  -H "Authorization: Bearer $TOKEN" \
  -H "Accept: application/json"
```

---

## 5. Búsqueda para Telegram

Requiere un token de un usuario con rol `service` (o un admin que haya solicitado `telegram:search`) y un usuario Telegram autorizado.

```bash
export BOT_TOKEN="<token-del-bot>"

curl -s "$API/telegram/personas/buscar?q=4725253&per_page=5" \
  -H "Authorization: Bearer $BOT_TOKEN" \
  -H "X-Telegram-User-Id: 100200300" \
  -H "Accept: application/json"
```

Búsqueda por nombre (sin distinguir tildes ni mayúsculas):

```bash
curl -s "$API/telegram/personas/buscar?q=jose%20alvarez" \
  -H "Authorization: Bearer $BOT_TOKEN" \
  -H "X-Telegram-User-Id: 100200300" \
  -H "Accept: application/json"
```

Con firma HMAC habilitada:

```bash
TS=$(date +%s)
BODY=""
SIG=$(printf "%s.%s" "$TS" "$BODY" | openssl dgst -sha256 -hmac "$TELEGRAM_WEBHOOK_SECRET" -hex | sed 's/^.* //')

curl -s "$API/telegram/personas/buscar?q=4725253" \
  -H "Authorization: Bearer $BOT_TOKEN" \
  -H "X-Telegram-User-Id: 100200300" \
  -H "X-Telegram-Timestamp: $TS" \
  -H "X-Telegram-Signature: $SIG" \
  -H "Accept: application/json"
```

---

## 6. Importaciones

### 6.1 Subir archivo

```bash
curl -s -X POST "$API/importaciones" \
  -H "Authorization: Bearer $TOKEN" \
  -H "Accept: application/json" \
  -F "archivo=@personas.xlsx"
```

Respuesta `202`:

```json
{
  "success": true,
  "message": "Importación recibida y en cola de procesamiento",
  "data": {
    "id": 1,
    "archivo_nombre": "personas.xlsx",
    "archivo_hash": "a3f...",
    "estado": "pendiente",
    "total_filas": null,
    "insertadas": null,
    "actualizadas": null,
    "con_error": null,
    "duracion_ms": null,
    "mensaje_error": null,
    "resumen": null
  }
}
```

Procese la cola:

```bash
php artisan queue:work --once --tries=3
```

### 6.2 Consultar estado y errores

```bash
curl -s "$API/importaciones/1?errores_per_page=20&errores_page=1" \
  -H "Authorization: Bearer $TOKEN" \
  -H "Accept: application/json"
```

```json
{
  "success": true,
  "message": "Detalle de la importación",
  "data": {
    "id": 1,
    "estado": "completada",
    "total_filas": 120,
    "insertadas": 100,
    "actualizadas": 15,
    "con_error": 5,
    "duracion_ms": 842,
    "resumen": { "columnas_detectadas": ["ci", "nombre", "tipo"], "filas_vacias": 0, "filas_con_error": 5, "errores_registrados": 5 },
    "errores": [
      { "id": 1, "fila": 3, "columna": "tipo", "mensaje": "El tipo debe ser ITEM o CONTRATO.", "datos": { "ci": "123", "nombre": "X", "tipo": "OTRO" } }
    ]
  },
  "meta": { "errores": { "current_page": 1, "per_page": 20, "total": 5, "last_page": 1 } }
}
```

### 6.3 Listar importaciones

```bash
curl -s "$API/importaciones?estado=completada&per_page=10" \
  -H "Authorization: Bearer $TOKEN" \
  -H "Accept: application/json"
```

---

## 7. Auditoría

```bash
curl -s "$API/auditoria?accion=actualizado&desde=2026-01-01&hasta=2026-12-31&per_page=20" \
  -H "Authorization: Bearer $TOKEN" \
  -H "Accept: application/json"
```

---

## 8. Notificaciones

```bash
curl -s "$API/notificaciones?leida=false&tipo=edicion&per_page=20" \
  -H "Authorization: Bearer $TOKEN" \
  -H "Accept: application/json"
```

Marcar como leída:

```bash
curl -s -X PATCH "$API/notificaciones/1/leida" \
  -H "Authorization: Bearer $TOKEN" \
  -H "Accept: application/json"
```

---

## 9. Casos de error

### 9.1 `401` sin token

```bash
curl -s -o /dev/null -w "%{http_code}\n" "$API/personas" \
  -H "Accept: application/json"
```

```json
{"success":false,"message":"No autenticado.","errors":{"auth":["Token ausente, inválido o expirado."]}}
```

### 9.2 `401` credenciales inválidas

```bash
curl -s -X POST "$API/auth/token" \
  -H "Accept: application/json" \
  -H "Content-Type: application/json" \
  -d '{"email":"admin@local","password":"incorrecta","device_name":"curl"}'
```

### 9.3 `403` ability insuficiente

Con un token de rol `consulta`:

```bash
curl -s -X POST "$API/personas" \
  -H "Authorization: Bearer $TOKEN_CONSULTA" \
  -H "Accept: application/json" \
  -H "Content-Type: application/json" \
  -d '{"ci":"1234567","nombre":"X","tipo":"ITEM"}'
```

```json
{"success":false,"message":"No tiene permiso para realizar esta acción.","errors":{"authorization":["Permiso insuficiente."]}}
```

### 9.4 `403` usuario Telegram no autorizado

```bash
curl -s "$API/telegram/personas/buscar?q=4725253" \
  -H "Authorization: Bearer $BOT_TOKEN" \
  -H "X-Telegram-User-Id: 999999999" \
  -H "Accept: application/json"
```

### 9.5 `422` validación

```bash
curl -s -X POST "$API/personas" \
  -H "Authorization: Bearer $TOKEN" \
  -H "Accept: application/json" \
  -H "Content-Type: application/json" \
  -d '{"ci":"ABC","nombre":"X","tipo":"OTRO"}'
```

```json
{
  "success": false,
  "message": "Los datos enviados no son válidos.",
  "errors": {
    "ci": ["El CI debe contener solo dígitos."],
    "nombre": ["El nombre debe tener al menos 2 caracteres."],
    "tipo": ["El tipo debe ser ITEM o CONTRATO."]
  }
}
```

### 9.6 `422` reimportación idéntica

```json
{
  "success": false,
  "message": "Los datos enviados no son válidos.",
  "errors": { "archivo": ["Este archivo ya fue importado. Modifíquelo o consulte la importación existente."] }
}
```

### 9.7 `429` rate limit

```bash
for i in $(seq 1 6); do
  curl -s -o /dev/null -w "%{http_code}\n" -X POST "$API/auth/token" \
    -H "Accept: application/json" \
    -H "Content-Type: application/json" \
    -d '{"email":"admin@local","password":"incorrecta","device_name":"curl"}'
done
```

El sexto intento devuelve `429`:

```json
{"success":false,"message":"Demasiadas solicitudes. Intente nuevamente más tarde.","retry_after":58}
```

### 9.8 `404` recurso inexistente

```bash
curl -s "$API/personas/999999" \
  -H "Authorization: Bearer $TOKEN" \
  -H "Accept: application/json"
```

```json
{"success":false,"message":"Recurso no encontrado."}
```

### 9.9 `405` método no permitido

```bash
curl -s -X DELETE "$API/auth/me" \
  -H "Authorization: Bearer $TOKEN" \
  -H "Accept: application/json"
```

---

## 10. Documentación interactiva

```bash
curl -s "$API/../docs/openapi.yaml" -o openapi.yaml
```

O abra en el navegador:

- [http://127.0.0.1:8000/docs/api](http://127.0.0.1:8000/docs/api)
- [http://127.0.0.1:8000/docs/openapi.yaml](http://127.0.0.1:8000/docs/openapi.yaml)
