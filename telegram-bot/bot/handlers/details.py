"""Manejo de los botones de la lista de resultados."""

from __future__ import annotations

import logging

from telegram import CallbackQuery, Update
from telegram.constants import ParseMode
from telegram.error import TelegramError
from telegram.ext import ContextTypes

from bot.api.personas import (
    PersonasAPIError,
    PersonasAuthorizationError,
    PersonasRateLimitError,
    PersonasValidationError,
    SearchResponse,
)
from bot.keyboards.menus import (
    DETAIL_CALLBACK,
    PAGE_CALLBACK,
    results_keyboard,
)
from bot.utils.formatters import (
    format_persona_detail,
    format_rate_limit,
    format_results_list,
)
from bot.utils.state import SEARCH_STATE_KEY, SearchState, resolve_search

logger = logging.getLogger(__name__)


def parse_callback(data: str) -> tuple[str, str, int, int | None] | None:
    """Convierte ``d:token:pagina:indice`` o ``l:token:pagina`` en datos."""

    parts = data.split(":")
    if len(parts) not in (3, 4):
        return None

    action, token = parts[0], parts[1]
    if action not in (DETAIL_CALLBACK, PAGE_CALLBACK) or not token:
        return None

    try:
        page = int(parts[2])
    except ValueError:
        return None

    if page < 1:
        return None

    if action == DETAIL_CALLBACK:
        if len(parts) != 4:
            return None
        try:
            offset = int(parts[3])
        except ValueError:
            return None
        if offset < 0:
            return None
        return action, token, page, offset

    if len(parts) != 3:
        return None

    return action, token, page, None


async def handle_result_callback(
    update: Update,
    context: ContextTypes.DEFAULT_TYPE,
) -> None:
    """Resuelve clics de personas y de navegación entre páginas."""

    callback = update.callback_query
    user = update.effective_user

    if callback is None or callback.data is None or user is None:
        return

    parsed = parse_callback(callback.data)
    if parsed is None:
        await _answer(callback, "Opción no válida.", alert=True)
        return

    action, token, page, offset = parsed
    state, reason = resolve_search(context, token, user.id)

    if state is None:
        await _handle_state_error(callback, reason)
        return

    if action == DETAIL_CALLBACK:
        await _show_detail(callback, state, page, offset, user.id)
        return

    await _change_page(callback, context, state, page, user.id)


async def _show_detail(
    callback: CallbackQuery,
    state: SearchState,
    page: int,
    offset: int | None,
    user_id: int,
) -> None:
    if offset is None or not state.has_page(page):
        await _answer(
            callback,
            "La lista expiró. Realiza la búsqueda nuevamente.",
            alert=True,
        )
        return

    personas = state.pages[page]
    if offset >= len(personas):
        await _answer(
            callback,
            "No se encontró la persona seleccionada. Realiza la búsqueda nuevamente.",
            alert=True,
        )
        return

    await _answer(callback)
    await _send(
        callback,
        user_id,
        format_persona_detail(personas[offset]),
        parse_mode=ParseMode.HTML,
    )


async def _change_page(
    callback: CallbackQuery,
    context: ContextTypes.DEFAULT_TYPE,
    state: SearchState,
    page: int,
    user_id: int,
) -> None:
    if page > state.last_page:
        await _answer(callback, "Página no disponible.", alert=True)
        return

    await _answer(callback)

    if state.has_page(page):
        result = state.response_for(page)
    else:
        api = context.application.bot_data["api"]
        try:
            result = await api.buscar(state.query, user_id, page=page)
        except PersonasAPIError as exc:
            if isinstance(exc, PersonasAuthorizationError):
                context.user_data.pop(SEARCH_STATE_KEY, None)
            await _handle_api_error(callback, user_id, exc)
            return
        except Exception as exc:  # pragma: no cover - protección final
            logger.error(
                "Error no controlado al cambiar de página (%s).",
                type(exc).__name__,
            )
            await _send(
                callback,
                user_id,
                "Ocurrió un error inesperado. Intenta nuevamente.",
            )
            return

        if result.total == 0 or not result.data:
            await _send(
                callback,
                user_id,
                "No hay resultados en esa página. Realiza una nueva búsqueda.",
            )
            return

        state.add_page(result)

    await _edit_list(callback, state, result, result.current_page)


async def _handle_api_error(
    callback: CallbackQuery,
    user_id: int,
    error: PersonasAPIError,
) -> None:
    if isinstance(error, PersonasRateLimitError):
        logger.warning("Se alcanzó el límite de consultas al paginar (HTTP 429).")
        message = format_rate_limit(error.retry_after)
    elif isinstance(error, PersonasValidationError):
        logger.warning("La API rechazó la consulta al paginar (HTTP 422).")
        message = error.first_error or error.public_message
    elif isinstance(error, PersonasAuthorizationError):
        logger.warning("La API rechazó al usuario al paginar (HTTP 403).")
        message = error.public_message
        await _remove_keyboard(callback)
    else:
        logger.warning("Error controlado al cambiar de página.")
        message = error.public_message

    await _send(callback, user_id, message)


async def _handle_state_error(callback: CallbackQuery, reason: str) -> None:
    if reason == "forbidden":
        await _answer(callback, "Esta lista no te pertenece.", alert=True)
        return

    await _answer(
        callback,
        "La lista expiró. Realiza la búsqueda nuevamente.",
        alert=True,
    )
    await _remove_keyboard(callback)


async def _edit_list(
    callback: CallbackQuery,
    state: SearchState,
    result: SearchResponse,
    page: int,
) -> None:
    message = callback.message
    if message is None:
        return

    try:
        await message.edit_text(
            format_results_list(result, state.query),
            parse_mode=ParseMode.HTML,
            reply_markup=results_keyboard(state.token, result, page),
            disable_web_page_preview=True,
        )
    except TelegramError:
        logger.warning("No se pudo actualizar la lista de resultados.")


async def _remove_keyboard(callback: CallbackQuery) -> None:
    message = callback.message
    if message is None:
        return

    try:
        await message.edit_reply_markup(reply_markup=None)
    except TelegramError:
        logger.debug("No se pudo quitar el teclado de la lista.")


async def _answer(
    callback: CallbackQuery,
    text: str | None = None,
    *,
    alert: bool = False,
) -> None:
    try:
        await callback.answer(text=text, show_alert=alert)
    except TelegramError:
        logger.debug("No se pudo responder al callback.")


async def _send(
    callback: CallbackQuery,
    user_id: int,
    text: str,
    *,
    parse_mode: str | None = None,
) -> None:
    try:
        if callback.message is not None:
            await callback.message.reply_text(
                text,
                parse_mode=parse_mode,
                disable_web_page_preview=True,
            )
        else:
            await callback.bot.send_message(
                chat_id=user_id,
                text=text,
                parse_mode=parse_mode,
                disable_web_page_preview=True,
            )
    except TelegramError:
        logger.warning("No se pudo enviar un mensaje desde un botón.")
