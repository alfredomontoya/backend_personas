"""Validación y formato de mensajes de la consulta vehicular RUAT."""

from __future__ import annotations

import html
import re

from automation.ruat.models import RuatVehicleResult

RUAT_HEADER = "🚗 CONSULTA VEHICULAR RUAT"
SEPARATOR = "─" * 26
NO_RECORD = "No registrado"
PLATE_PATTERN = re.compile(r"^[A-Z0-9-]{3,12}$")

RUAT_HELP_TEXT = (
    "<b>Consulta vehicular RUAT</b>\n\n"
    "Este módulo consulta el sistema RUAT de la Policía Boliviana mediante "
    "un navegador Firefox controlado localmente.\n\n"
    "<b>Requisitos</b>\n"
    "• El módulo debe estar habilitado en el servidor.\n"
    "• Debes tener una sesión RUAT autenticada.\n"
    "• El CAPTCHA y las credenciales se ingresan manualmente en Firefox.\n\n"
    "<b>Comandos</b>\n"
    "/ruat_login — Abre Firefox para iniciar sesión\n"
    "/ruat_estado — Comprueba si la sesión sigue activa\n"
    "/vehiculo PLACA — Consulta los datos de un vehículo\n\n"
    "Ejemplo: <code>/vehiculo 1234ABC</code>"
)

RUAT_LOGIN_INSTRUCTIONS = (
    "Se abrió Firefox en la pantalla de autenticación del RUAT.\n\n"
    "Ingresa tu usuario, contraseña y resuelve el CAPTCHA manualmente. "
    "Cuando termines, usa /ruat_estado para comprobar la sesión o "
    "/vehiculo PLACA para consultar."
)


class RuatPlateValidationError(ValueError):
    """La placa escrita por el usuario no tiene un formato válido."""


def normalize_placa(text: str) -> str:
    """Normaliza y valida una placa antes de consultar el RUAT."""

    value = re.sub(r"\s+", "", (text or "")).upper()

    if value == "":
        raise RuatPlateValidationError("Escribe la placa del vehículo.")

    if not PLATE_PATTERN.fullmatch(value):
        raise RuatPlateValidationError(
            "La placa solo puede contener letras, números y guiones "
            "(entre 3 y 12 caracteres)."
        )

    return value


def format_vehiculo_result(result: RuatVehicleResult, placa: str) -> str:
    """Genera la ficha institucional de un vehículo consultado."""

    body: list[str] = [
        f"<b>Placa consultada</b>\n<code>{_escape(placa)}</code>"
    ]

    for title, data in result.sections():
        rows = "\n".join(
            f"<b>{_escape(label)}</b>\n{_escape(value or NO_RECORD)}"
            for label, value in data.items()
        )
        body.append(f"<b>{_escape(title)}</b>\n{rows}")

    if result.observaciones:
        body.append(
            f"<b>Observaciones</b>\n{_escape(result.observaciones)}"
        )

    body_text = "\n".join(body)

    return "\n".join(
        [
            f"<b>{RUAT_HEADER}</b>",
            SEPARATOR,
            f"<blockquote>{body_text}</blockquote>",
        ]
    )


def format_ruat_no_results(placa: str) -> str:
    return "\n".join(
        [
            f"<b>{RUAT_HEADER}</b>",
            SEPARATOR,
            f"No se encontraron datos para la placa "
            f"<code>{_escape(placa)}</code>.",
        ]
    )


def format_ruat_status(authenticated: bool) -> str:
    if authenticated:
        state = "✅ Sesión activa. Puedes consultar con /vehiculo PLACA."
    else:
        state = (
            "⚠️ No hay sesión activa. Usa /ruat_login para autenticarte "
            "manualmente."
        )

    return "\n".join(
        [
            f"<b>{RUAT_HEADER}</b>",
            SEPARATOR,
            state,
        ]
    )


def _escape(value: str) -> str:
    return html.escape(str(value), quote=False)
