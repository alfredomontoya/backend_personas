"""Validación y formateo de mensajes para Telegram."""

from __future__ import annotations

import html
import re
from datetime import date, datetime

from bot.api.personas import Persona, PersonasRateLimitError, SearchResponse

TELEGRAM_MESSAGE_LIMIT = 4096
SEPARATOR = "─" * 26
LIST_HEADER = "🏛️ CONSULTA DE PERSONAL"
DETAIL_HEADER = "🏛️ FICHA DE PERSONA"
NO_RECORD = "No registrado"

WELCOME_TEXT = (
    "Bienvenido al sistema de consulta de personal.\n\n"
    "Puedes buscar personas ingresando:\n"
    "- Número de CI.\n"
    "- Nombre.\n"
    "- Apellido.\n"
    "- Nombre y apellido.\n\n"
    "Escribe el dato que deseas consultar."
)

HELP_TEXT = (
    "<b>Ayuda</b>\n\n"
    "Puedes buscar personas por:\n"
    "• Número de CI (por ejemplo, 12345678).\n"
    "• Nombre o apellido.\n"
    "• Nombre y apellido.\n\n"
    "Escribe el dato directamente en el chat. La consulta debe tener entre "
    "2 y 100 caracteres.\n\n"
    "<b>Comandos</b>\n"
    "/start — Mensaje de bienvenida\n"
    "/help — Esta ayuda\n"
    "/id — Muestra tu ID de Telegram\n\n"
    "Se muestran hasta 5 coincidencias por página. Toca una persona para ver "
    "su ficha completa; usa los botones para cambiar de página.\n\n"
    "<b>Consulta vehicular RUAT</b>\n"
    "/ruat — Ayuda del módulo vehicular\n"
    "/ruat_login — Abre Firefox para iniciar sesión manualmente\n"
    "/ruat_estado — Comprueba la sesión RUAT\n"
    "/vehiculo PLACA — Consulta un vehículo\n\n"
    "El módulo RUAT solo está disponible para administradores y requiere "
    "que el CAPTCHA se resuelva manualmente en Firefox."
)


class QueryValidationError(ValueError):
    """La consulta escrita por el usuario no cumple las reglas locales."""


def normalize_query(text: str) -> str:
    """Colapsa espacios y elimina espacios al inicio y al final."""

    return re.sub(r"\s+", " ", (text or "")).strip()


def validate_query(text: str) -> str:
    """Valida localmente la consulta antes de llamar a la API."""

    query = normalize_query(text)

    if query == "":
        raise QueryValidationError("Escribe el CI o el nombre que deseas consultar.")

    if len(query) < 2:
        raise QueryValidationError(
            "La consulta debe tener al menos 2 caracteres."
        )

    if len(query) > 100:
        raise QueryValidationError(
            "La consulta no puede superar los 100 caracteres."
        )

    return query


def format_no_results() -> str:
    return "\n".join(
        [
            f"<b>{LIST_HEADER}</b>",
            SEPARATOR,
            "No se encontraron personas con ese criterio de búsqueda.",
        ]
    )


def format_id(telegram_user_id: int) -> str:
    return (
        "Tu ID de Telegram es "
        f"<code>{telegram_user_id}</code>.\n"
        "Compártelo con el administrador si necesitas acceso."
    )


def format_full_ci(persona: Persona) -> str:
    """Devuelve el CI con su complemento cuando existe."""

    if persona.ci_complemento:
        return f"{persona.ci}-{persona.ci_complemento}"
    return persona.ci


def format_results_list(result: SearchResponse, query: str) -> str:
    """Genera el encabezado y el resumen de una página de resultados."""

    if result.total == 0 or not result.data:
        return format_no_results()

    if result.last_page > 1:
        summary = (
            f"<b>Página</b> {result.current_page} de {result.last_page} · "
            f"{result.total} {_plural(result.total)}"
        )
    else:
        summary = f"{result.total} {_plural(result.total)}"

    return "\n".join(
        [
            f"<b>{LIST_HEADER}</b>",
            SEPARATOR,
            f"<b>Resultados para:</b> <i>{_escape(query)}</i>",
            summary,
            "",
            "Selecciona una persona para ver su ficha.",
        ]
    )


def format_persona_detail(persona: Persona) -> str:
    """Genera la ficha institucional de una persona."""

    rows = [
        ("Nombre", _escape(persona.nombre)),
        ("CI", f"<code>{_escape(format_full_ci(persona))}</code>"),
        ("Fecha de nacimiento", _escape(_format_date(persona.fecha_nacimiento))),
        ("Tipo", _escape(persona.tipo)),
        ("Puesto", _escape(persona.puesto or NO_RECORD)),
        ("Edificio", _escape(persona.edificio or NO_RECORD)),
        ("Estado", "Activo" if persona.activo else "Inactivo"),
        ("Registrado", _escape(_format_datetime(persona.created_at))),
        ("Actualizado", _escape(_format_datetime(persona.updated_at))),
    ]

    body = "\n\n".join(f"<b>{label}</b>\n{value}" for label, value in rows)

    return "\n".join(
        [
            f"<b>{DETAIL_HEADER}</b>",
            SEPARATOR,
            f"<blockquote>{body}</blockquote>",
        ]
    )


def format_rate_limit(retry_after: float | None) -> str:
    """Mensaje de espera para HTTP 429."""

    if retry_after is None:
        return PersonasRateLimitError.public_message

    seconds = max(1, int(retry_after + 0.999))
    return (
        "Demasiadas consultas. "
        f"Espera {seconds} segundo(s) e intenta de nuevo."
    )


def split_message(
    text: str,
    limit: int = TELEGRAM_MESSAGE_LIMIT,
) -> list[str]:
    """Divide un mensaje respetando el límite de Telegram."""

    if len(text) <= limit:
        return [text]

    chunks: list[str] = []
    current = ""

    for line in text.splitlines(keepends=True):
        while len(line) > limit:
            if current:
                chunks.append(current.rstrip("\n"))
                current = ""
            chunks.append(line[:limit])
            line = line[limit:]

        if len(current) + len(line) > limit:
            chunks.append(current.rstrip("\n"))
            current = ""

        current += line

    if current:
        chunks.append(current.rstrip("\n"))

    return [chunk for chunk in chunks if chunk]


def _plural(total: int) -> str:
    return "coincidencia" if total == 1 else "coincidencias"


def _format_date(value: str | None) -> str:
    if not value:
        return NO_RECORD

    try:
        return date.fromisoformat(value).strftime("%d/%m/%Y")
    except ValueError:
        return value


def _format_datetime(value: str | None) -> str:
    if not value:
        return NO_RECORD

    try:
        parsed = datetime.fromisoformat(value.replace("Z", "+00:00"))
    except ValueError:
        return value

    return parsed.strftime("%d/%m/%Y %H:%M")


def _escape(value: str) -> str:
    return html.escape(value, quote=False)
