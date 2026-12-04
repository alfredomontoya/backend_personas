"""Teclados de Telegram."""

from __future__ import annotations

from telegram import InlineKeyboardButton, InlineKeyboardMarkup, ReplyKeyboardMarkup

from bot.api.personas import Persona, SearchResponse
from bot.utils.formatters import format_full_ci

BUSCAR_BUTTON = "🔍 Buscar persona"
AYUDA_BUTTON = "❓ Ayuda"

DETAIL_CALLBACK = "d"
PAGE_CALLBACK = "l"
MAX_BUTTON_LABEL = 60


def main_menu() -> ReplyKeyboardMarkup:
    """Teclado principal con accesos rápidos."""

    return ReplyKeyboardMarkup(
        [[BUSCAR_BUTTON, AYUDA_BUTTON]],
        resize_keyboard=True,
    )


def build_detail_callback(token: str, page: int, offset: int) -> str:
    return f"{DETAIL_CALLBACK}:{token}:{page}:{offset}"


def build_page_callback(token: str, page: int) -> str:
    return f"{PAGE_CALLBACK}:{token}:{page}"


def persona_button_label(persona: Persona, index: int) -> str:
    label = f"{index}. {persona.nombre} · CI {format_full_ci(persona)}"
    if len(label) <= MAX_BUTTON_LABEL:
        return label
    return label[: MAX_BUTTON_LABEL - 1] + "…"


def results_keyboard(
    token: str,
    result: SearchResponse,
    page: int,
) -> InlineKeyboardMarkup | None:
    """Teclado con una persona por fila y la navegación de páginas."""

    if not result.data:
        return None

    start = (page - 1) * result.per_page + 1
    rows = [
        [
            InlineKeyboardButton(
                persona_button_label(persona, start + offset),
                callback_data=build_detail_callback(token, page, offset),
            )
        ]
        for offset, persona in enumerate(result.data)
    ]

    navigation: list[InlineKeyboardButton] = []
    if page > 1:
        navigation.append(
            InlineKeyboardButton(
                "‹ Anterior",
                callback_data=build_page_callback(token, page - 1),
            )
        )
    if page < result.last_page:
        navigation.append(
            InlineKeyboardButton(
                "Siguiente ›",
                callback_data=build_page_callback(token, page + 1),
            )
        )

    if navigation:
        rows.append(navigation)

    return InlineKeyboardMarkup(rows)
