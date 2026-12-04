"""Comando /start y /id."""

from __future__ import annotations

from telegram import Update
from telegram.constants import ParseMode
from telegram.ext import ContextTypes

from bot.keyboards.menus import main_menu
from bot.utils.formatters import WELCOME_TEXT, format_id


async def start(update: Update, _context: ContextTypes.DEFAULT_TYPE) -> None:
    """Muestra el mensaje de bienvenida y el menú principal."""

    message = update.effective_message
    if message is None:
        return

    await message.reply_text(WELCOME_TEXT, reply_markup=main_menu())


async def id_command(update: Update, _context: ContextTypes.DEFAULT_TYPE) -> None:
    """Muestra el ID de Telegram del remitente."""

    message = update.effective_message
    user = update.effective_user

    if message is None or user is None:
        return

    await message.reply_text(format_id(user.id), parse_mode=ParseMode.HTML)
