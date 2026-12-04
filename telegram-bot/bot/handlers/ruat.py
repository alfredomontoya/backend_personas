"""Comandos de Telegram para la consulta vehicular RUAT."""

from __future__ import annotations

import logging

from telegram import Update
from telegram.constants import ChatAction, ParseMode
from telegram.ext import ContextTypes

from automation.ruat.exceptions import (
    RuatError,
    RuatLoginRequired,
    RuatNoResults,
)
from bot.config import Settings
from bot.utils.formatters import split_message
from bot.utils.ruat_formatters import (
    RUAT_HELP_TEXT,
    RUAT_LOGIN_INSTRUCTIONS,
    RuatPlateValidationError,
    format_ruat_no_results,
    format_ruat_status,
    format_vehiculo_result,
    normalize_placa,
)

logger = logging.getLogger(__name__)

DISABLED_TEXT = (
    "El módulo de consulta vehicular RUAT está deshabilitado en este bot."
)
NOT_CONFIGURED_TEXT = (
    "No hay administradores RUAT configurados. Define TELEGRAM_ADMIN_IDS "
    "o RUAT_ADMIN_IDS en el archivo .env."
)
FORBIDDEN_TEXT = "No estás autorizado para usar el módulo de consulta RUAT."
USAGE_TEXT = (
    "Usa <code>/vehiculo PLACA</code> para consultar un vehículo.\n"
    "Ejemplo: <code>/vehiculo 1234ABC</code>"
)


def _settings(context: ContextTypes.DEFAULT_TYPE) -> Settings | None:
    value = context.application.bot_data.get("settings")
    return value if isinstance(value, Settings) else None


def _manager(context: ContextTypes.DEFAULT_TYPE) -> object | None:
    return context.application.bot_data.get("ruat")


def _authorized(
    settings: Settings,
    user_id: int,
) -> tuple[bool, str | None]:
    if not settings.ruat_enabled:
        return False, DISABLED_TEXT

    if not settings.ruat_admin_ids:
        return False, NOT_CONFIGURED_TEXT

    if user_id not in settings.ruat_admin_ids:
        return False, FORBIDDEN_TEXT

    return True, None


async def _reply(
    update: Update,
    text: str,
    *,
    parse_mode: str | None = ParseMode.HTML,
) -> None:
    message = update.effective_message
    if message is None:
        return

    for chunk in split_message(text):
        await message.reply_text(
            chunk,
            parse_mode=parse_mode,
            disable_web_page_preview=True,
        )


async def ruat_command(update: Update, context: ContextTypes.DEFAULT_TYPE) -> None:
    """Muestra la ayuda del módulo RUAT."""

    settings = _settings(context)
    user = update.effective_user
    if settings is None or user is None:
        return

    allowed, reason = _authorized(settings, user.id)
    if not allowed:
        await _reply(update, reason or FORBIDDEN_TEXT)
        return

    await _reply(update, RUAT_HELP_TEXT)


async def ruat_login(update: Update, context: ContextTypes.DEFAULT_TYPE) -> None:
    """Abre Firefox para que el usuario complete el login manual."""

    settings = _settings(context)
    user = update.effective_user
    manager = _manager(context)
    if settings is None or user is None or manager is None:
        return

    allowed, reason = _authorized(settings, user.id)
    if not allowed:
        await _reply(update, reason or FORBIDDEN_TEXT)
        return

    message = update.effective_message
    if message is not None:
        await message.reply_text(
            "Abriendo Firefox en la pantalla de login del RUAT…",
            disable_web_page_preview=True,
        )

    try:
        await manager.open_login()  # type: ignore[attr-defined]
    except RuatError as exc:
        logger.warning("No se pudo abrir el login RUAT (%s).", type(exc).__name__)
        await _reply(update, exc.public_message)
        return
    except Exception as exc:  # pragma: no cover - protección final
        logger.error("Error no controlado al abrir RUAT (%s).", type(exc).__name__)
        await _reply(update, "No se pudo abrir Firefox para el RUAT.")
        return

    await _reply(update, RUAT_LOGIN_INSTRUCTIONS)


async def ruat_estado(update: Update, context: ContextTypes.DEFAULT_TYPE) -> None:
    """Comprueba si la sesión persistente del RUAT sigue activa."""

    settings = _settings(context)
    user = update.effective_user
    manager = _manager(context)
    if settings is None or user is None or manager is None:
        return

    allowed, reason = _authorized(settings, user.id)
    if not allowed:
        await _reply(update, reason or FORBIDDEN_TEXT)
        return

    chat = update.effective_chat
    if chat is not None:
        await chat.send_action(ChatAction.TYPING)

    try:
        authenticated = await manager.is_authenticated()  # type: ignore[attr-defined]
    except RuatError as exc:
        logger.warning("No se pudo comprobar la sesión RUAT (%s).", type(exc).__name__)
        await _reply(update, exc.public_message)
        return
    except Exception as exc:  # pragma: no cover - protección final
        logger.error(
            "Error no controlado al comprobar RUAT (%s).", type(exc).__name__
        )
        await _reply(update, "No se pudo comprobar la sesión del RUAT.")
        return

    await _reply(update, format_ruat_status(authenticated))


async def vehiculo(update: Update, context: ContextTypes.DEFAULT_TYPE) -> None:
    """Consulta una placa vehicular en el RUAT."""

    settings = _settings(context)
    user = update.effective_user
    manager = _manager(context)
    if settings is None or user is None or manager is None:
        return

    allowed, reason = _authorized(settings, user.id)
    if not allowed:
        await _reply(update, reason or FORBIDDEN_TEXT)
        return

    args = getattr(context, "args", None) or []
    if len(args) != 1:
        await _reply(update, USAGE_TEXT)
        return

    try:
        placa = normalize_placa(str(args[0]))
    except RuatPlateValidationError as exc:
        await _reply(update, str(exc))
        return

    message = update.effective_message
    if message is not None:
        await message.reply_text(
            f"Consultando la placa <code>{placa}</code> en el RUAT…",
            parse_mode=ParseMode.HTML,
            disable_web_page_preview=True,
        )

    try:
        result = await manager.consultar(placa)  # type: ignore[attr-defined]
    except RuatNoResults:
        await _reply(update, format_ruat_no_results(placa))
        return
    except RuatLoginRequired as exc:
        logger.info("Consulta RUAT sin sesión activa.")
        await _reply(update, exc.public_message)
        return
    except RuatError as exc:
        logger.warning("Consulta RUAT fallida (%s).", type(exc).__name__)
        await _reply(update, exc.public_message)
        return
    except Exception as exc:  # pragma: no cover - protección final
        logger.error("Error no controlado en RUAT (%s).", type(exc).__name__)
        await _reply(
            update,
            "Ocurrió un error inesperado al consultar el RUAT. "
            "Intenta nuevamente.",
        )
        return

    await _reply(update, format_vehiculo_result(result, placa))
