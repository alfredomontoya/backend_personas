"""Búsqueda de personas por texto libre."""

from __future__ import annotations

import logging

from telegram import Update
from telegram.constants import ChatAction, ParseMode
from telegram.error import TelegramError
from telegram.ext import ContextTypes

from bot.api.personas import (
    APIConnectionError,
    PersonasAPI,
    PersonasAPIError,
    PersonasAuthenticationError,
    PersonasAuthorizationError,
    PersonasRateLimitError,
    PersonasServerError,
    PersonasTimeoutError,
    PersonasUnexpectedResponseError,
    PersonasValidationError,
)
from bot.handlers.help import help_command
from bot.keyboards.menus import AYUDA_BUTTON, BUSCAR_BUTTON, results_keyboard
from bot.utils.formatters import (
    QueryValidationError,
    format_no_results,
    format_rate_limit,
    format_results_list,
    validate_query,
)
from bot.utils.state import SEARCH_STATE_KEY, SearchState, store_search

logger = logging.getLogger(__name__)


async def search(update: Update, context: ContextTypes.DEFAULT_TYPE) -> None:
    """Procesa el texto del usuario y consulta la API de Laravel."""

    message = update.effective_message
    user = update.effective_user
    chat = update.effective_chat

    if message is None or user is None or chat is None or not message.text:
        return

    text = message.text.strip()

    if text == AYUDA_BUTTON:
        await help_command(update, context)
        return

    if text == BUSCAR_BUTTON:
        await message.reply_text(
            "Escribe el CI o el nombre de la persona que deseas consultar."
        )
        return

    try:
        query = validate_query(text)
    except QueryValidationError as exc:
        await message.reply_text(str(exc))
        return

    try:
        await chat.send_action(ChatAction.TYPING)
    except TelegramError:
        logger.debug("No se pudo enviar la acción de escritura.")

    api: PersonasAPI = context.application.bot_data["api"]

    try:
        result = await api.buscar(query, user.id)
    except PersonasAuthenticationError:
        logger.warning("La API rechazó el token del bot (HTTP 401).")
        await _reply_error(update, PersonasAuthenticationError.public_message)
        return
    except PersonasAuthorizationError:
        logger.warning("La API rechazó al usuario de Telegram (HTTP 403).")
        if context.user_data is not None:
            context.user_data.pop(SEARCH_STATE_KEY, None)
        await _reply_error(update, PersonasAuthorizationError.public_message)
        return
    except PersonasValidationError as exc:
        logger.warning("La API rechazó la consulta (HTTP 422).")
        await _reply_error(
            update,
            exc.first_error or PersonasValidationError.public_message,
        )
        return
    except PersonasRateLimitError as exc:
        logger.warning("Se alcanzó el límite de consultas (HTTP 429).")
        await _reply_error(update, format_rate_limit(exc.retry_after))
        return
    except PersonasServerError:
        logger.warning("La API respondió con un error interno (HTTP 5xx).")
        await _reply_error(update, PersonasServerError.public_message)
        return
    except PersonasTimeoutError:
        logger.warning("La API no respondió dentro del tiempo configurado.")
        await _reply_error(update, PersonasTimeoutError.public_message)
        return
    except APIConnectionError:
        logger.warning("No se pudo conectar con la API de Laravel.")
        await _reply_error(update, APIConnectionError.public_message)
        return
    except PersonasUnexpectedResponseError:
        logger.warning("La API devolvió una respuesta inesperada.")
        await _reply_error(update, PersonasUnexpectedResponseError.public_message)
        return
    except PersonasAPIError:
        logger.warning("Error controlado al consultar la API.")
        await _reply_error(update, PersonasAPIError.public_message)
        return
    except Exception as exc:  # pragma: no cover - protección final
        logger.error(
            "Error no controlado al procesar una búsqueda (%s).",
            type(exc).__name__,
        )
        await _reply_error(
            update,
            "Ocurrió un error inesperado. Intenta nuevamente.",
        )
        return

    logger.info("Consulta completada con %s resultado(s).", len(result.data))

    try:
        if result.total == 0 or not result.data:
            if context.user_data is not None:
                context.user_data.pop(SEARCH_STATE_KEY, None)
            await message.reply_text(
                format_no_results(),
                parse_mode=ParseMode.HTML,
                disable_web_page_preview=True,
            )
            return

        state = SearchState.from_result(
            owner_id=user.id,
            query=query,
            result=result,
        )
        store_search(context, state)

        await message.reply_text(
            format_results_list(result, query),
            parse_mode=ParseMode.HTML,
            reply_markup=results_keyboard(
                state.token,
                result,
                result.current_page,
            ),
            disable_web_page_preview=True,
        )
    except TelegramError:
        logger.warning("No se pudo enviar un mensaje de resultados.")


async def _reply_error(update: Update, text: str) -> None:
    """Envía un error al usuario sin incluir datos técnicos."""

    message = update.effective_message
    if message is None:
        return

    try:
        await message.reply_text(text)
    except TelegramError:
        logger.warning("No se pudo enviar un mensaje de error.")
