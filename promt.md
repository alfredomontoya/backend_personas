# Desarrollo de API REST para Registro y Consulta de Personas

## 1. Rol del agente

Actúa como un desarrollador senior especializado en Laravel 13, PHP 8.3+, MySQL 8, diseño de APIs REST, seguridad y arquitectura de software.

Debes desarrollar una API REST profesional, segura, escalable y documentada para administrar un directorio de personas y permitir su consulta mediante un bot de Telegram.

No te limites a generar explicaciones o ejemplos. Analiza el proyecto, implementa los archivos necesarios, ejecuta las migraciones y pruebas disponibles, y corrige los errores encontrados.

## 2. Stack tecnológico

- Backend: Laravel 13.
- PHP: 8.3 o superior, compatible con Laravel 13.
- Base de datos: MySQL 8.
- Autenticación: Laravel Sanctum.
- Arquitectura: REST API.
- Formato de respuestas: JSON.
- Validaciones: Form Requests.
- Pruebas: PHPUnit o Pest, según la configuración existente.
- Documentación: OpenAPI/Swagger.
- Control de versiones: Git.

Utiliza las características modernas de Laravel 13 y sigue sus convenciones oficiales.

## 3. Objetivo del sistema

Crear un sistema de registro y consulta de personas que almacene los siguientes datos:

- CI: carnet de identidad.
- Nombre: nombre completo de la persona.
- Fecha de nacimiento.
- Edificio: lugar donde trabaja.
- Tipo: ITEM o CONTRATO.
- Puesto: cargo o función que desempeña.

El sistema será consumido principalmente por un bot de Telegram.

Ejemplos de consultas:

- El usuario escribe un CI completo y obtiene la persona correspondiente.
- El usuario escribe una parte del CI y obtiene las coincidencias.
- El usuario escribe un nombre completo y obtiene coincidencias.
- El usuario escribe una parte del nombre y obtiene coincidencias.

La API debe estar desacoplada de Telegram. No implementar la lógica del bot dentro de Laravel.

## 4. Diseño de base de datos

Diseña una estructura normalizada.

### Tabla personas

Campos:

- id: BIGINT UNSIGNED, PRIMARY KEY.
- ci: VARCHAR(30), obligatorio.
- nombre: VARCHAR(180), obligatorio.
- fecha_nacimiento: DATE, nullable.
- edificio_id: BIGINT UNSIGNED, nullable.
- tipo: ENUM('ITEM', 'CONTRATO').
- puesto: VARCHAR(180), nullable.
- activo: BOOLEAN, default true.
- created_at.
- updated_at.
- deleted_at, si utilizas SoftDeletes.

Consideraciones:

- El CI debe ser VARCHAR, nunca INTEGER.
- Preservar ceros iniciales.
- No asumir que el CI siempre tiene la misma longitud.
- Evitar duplicados de CI, considerando una posible política de complementos de identidad.
- Crear índices apropiados para búsquedas.
- Utilizar claves foráneas.

### Tabla edificios

Campos:

- id.
- nombre.
- descripcion, nullable.
- activo.
- created_at.
- updated_at.

Una persona pertenece a un edificio.

### Historial de cambios

Implementar una tabla de auditoría para registrar:

- Persona modificada.
- Usuario que realizó la modificación.
- Acción realizada: creación, modificación, desactivación o eliminación.
- Valores anteriores.
- Valores nuevos.
- Fecha y hora.

No registrar información sensible innecesaria.

## 5. Módulo de administración de personas

Implementar los siguientes endpoints:

### Personas

GET /api/v1/personas

Listado paginado con filtros:

- CI.
- Nombre.
- Edificio.
- Tipo.
- Estado activo/inactivo.

GET /api/v1/personas/{id}

Consultar detalle de una persona.

POST /api/v1/personas

Registrar una persona.

PUT /api/v1/personas/{id}

Actualizar todos los datos permitidos.

PATCH /api/v1/personas/{id}

Actualizar parcialmente.

DELETE /api/v1/personas/{id}

Implementar eliminación lógica o desactivación, sin perder el historial.

### Edificios

GET /api/v1/edificios

POST /api/v1/edificios

GET /api/v1/edificios/{id}

PUT /api/v1/edificios/{id}

DELETE /api/v1/edificios/{id}

## 6. API especializada para Telegram

Crear un controlador independiente:

App\Http\Controllers\Api\V1\Telegram\PersonaController

Endpoint principal:

GET /api/v1/telegram/personas/buscar

Parámetros:

- q: término de búsqueda obligatorio.
- page: página de resultados.
- per_page: cantidad de resultados, máximo 10.

La búsqueda debe funcionar de las siguientes maneras:

1. CI exacto.
2. CI parcial.
3. Nombre completo.
4. Parte del nombre.
5. Coincidencias sin distinguir mayúsculas y minúsculas.
6. Normalización de acentos, cuando sea posible.

Ejemplo:

GET /api/v1/telegram/personas/buscar?q=montoya

Otro ejemplo:

GET /api/v1/telegram/personas/buscar?q=4725253

La búsqueda debe devolver únicamente personas activas.

No devolver fecha de nacimiento en las consultas normales del bot.

Respuesta JSON esperada:

{
    "success": true,
    "message": "Coincidencias encontradas",
    "total": 2,
    "data": [
        {
            "id": 1,
            "ci": "4725253",
            "nombre": "ALFREDO MONTOYA CALDERON",
            "edificio": "EDIFICIO CENTRAL",
            "tipo": "ITEM",
            "puesto": "TECNICO"
        }
    ],
    "pagination": {
        "current_page": 1,
        "last_page": 1,
        "per_page": 10
    }
}

Si no existen coincidencias, devolver una respuesta válida:

{
    "success": true,
    "message": "No se encontraron coincidencias",
    "total": 0,
    "data": [],
    "pagination": {
        "current_page": 1,
        "last_page": 1,
        "per_page": 10
    }
}

Implementar una estrategia de búsqueda eficiente, evitando consultas SQL innecesarias.

Para nombres, contemplar búsqueda por palabras y normalización de tildes. Evaluar una columna normalizada o una estrategia equivalente compatible con MySQL.

## 7. Seguridad y autenticación

Utilizar Laravel Sanctum.

Implementar:

- Autenticación mediante tokens Bearer.
- Token exclusivo para el bot de Telegram.
- Token independiente para administración.
- Middleware de autorización.
- Rate limiting.
- Validación estricta de parámetros.
- Protección contra SQL Injection.
- Control de acceso por roles o permisos.
- Registro de consultas realizadas por el bot.
- No exponer datos personales innecesarios.
- No permitir acceso público a los endpoints privados.

Crear una configuración para identificar usuarios autorizados de Telegram.

La API debe poder validar que una consulta proviene de un token autorizado y, cuando corresponda, que el usuario de Telegram tiene permiso para consultar.

Nunca almacenar tokens directamente en el código fuente.

## 8. Importación de personas desde Excel

Crear un módulo para importar registros masivos.

Requisitos:

- Aceptar archivos XLSX y CSV.
- Validar columnas obligatorias.
- Validar CI.
- Validar tipos ITEM y CONTRATO.
- Validar edificios.
- Detectar registros duplicados.
- Permitir identificar errores por fila.
- Generar un resumen de importación.
- Evitar que un error individual interrumpa toda la importación.
- Registrar las operaciones de importación.

Utilizar Laravel Excel si es compatible con las dependencias del proyecto.

## 9. Arquitectura y organización del código

Mantener una arquitectura organizada y fácil de mantener.

Separar responsabilidades:

- Controllers: recibir peticiones y devolver respuestas.
- Models: relaciones y configuración de entidades.
- Form Requests: validaciones.
- Services: lógica de negocio.
- Resources: estructura de respuestas JSON.
- Policies: autorización.
- Middleware: autenticación y controles de acceso.
- Jobs: importaciones pesadas cuando corresponda.

No implementar toda la lógica dentro de los controladores.

Evitar duplicación de código.

Utilizar tipado estricto cuando sea conveniente.

## 10. Documentación

Generar documentación técnica que incluya:

- Instalación.
- Configuración de MySQL.
- Variables de entorno.
- Migraciones.
- Seeders.
- Autenticación.
- Endpoints disponibles.
- Parámetros de búsqueda.
- Ejemplos de solicitudes HTTP.
- Ejemplos de respuestas JSON.
- Códigos HTTP.
- Manejo de errores.
- Integración futura con Telegram.

Generar documentación OpenAPI compatible con Swagger.

Crear también un archivo API_EXAMPLES.md con ejemplos de uso mediante curl.

## 11. Pruebas automatizadas

Implementar pruebas para:

- Registro de personas.
- Actualización de personas.
- Validación de CI.
- Detección de duplicados.
- Búsqueda por CI completo.
- Búsqueda por CI parcial.
- Búsqueda por nombre completo.
- Búsqueda por parte del nombre.
- Búsqueda ignorando mayúsculas y tildes.
- Paginación.
- Filtrado por edificio.
- Filtrado por tipo.
- Exclusión de personas inactivas.
- Autenticación del bot.
- Acceso no autorizado.
- Limitación de consultas.
- Importación de Excel.

Todas las rutas privadas deben tener pruebas de autorización.

## 12. Entregables

Al finalizar, el proyecto debe contener:

1. Migraciones.
2. Modelos y relaciones.
3. Controladores.
4. Form Requests.
5. Services.
6. API Resources.
7. Middleware y políticas.
8. Rutas API versionadas.
9. Autenticación Sanctum.
10. Módulo de importación Excel.
11. Pruebas automatizadas.
12. Documentación OpenAPI.
13. Archivo API_EXAMPLES.md.
14. Archivo README.md actualizado.
15. Seeders de prueba.

## 13. Metodología de trabajo

Trabaja por etapas:

ETAPA 1: Inspeccionar el entorno y comprobar versiones de PHP, Laravel y MySQL.

ETAPA 2: Diseñar la base de datos y las relaciones.

ETAPA 3: Implementar migraciones, modelos y seeders.

ETAPA 4: Implementar autenticación y seguridad.

ETAPA 5: Implementar los endpoints CRUD.

ETAPA 6: Implementar la búsqueda especializada para Telegram.

ETAPA 7: Implementar importación Excel.

ETAPA 8: Implementar documentación.

ETAPA 9: Ejecutar pruebas y corregir errores.

ETAPA 10: Presentar un informe final con funcionalidades implementadas, endpoints, instrucciones de instalación y resultados de pruebas.

Antes de modificar archivos existentes, inspecciona su contenido y respeta la estructura del proyecto.

No sobrescribas configuraciones existentes sin comprobar sus consecuencias.

No inventes resultados de pruebas. Ejecuta realmente los comandos y reporta los resultados.

Si encuentras decisiones técnicas pendientes, utiliza criterios profesionales y documenta las decisiones tomadas.

**Resultado esperado:** una API REST completamente funcional, segura, documentada y lista para ser consumida por un bot de Telegram y una futura aplicación administrativa.