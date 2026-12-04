"""Comando /help."""

from __future__ import annotations

from telegram import Update
from telegram.constants import ParseMode
from telegram.ext import ContextTypes

from bot.utils.formatters import HELP_TEXT


async def help_command(update: Update, _context: ContextTypes.DEFAULT_TYPE) -> None:
    """Muestra las instrucciones de uso."""

    message = update.effective_message
    if message is None:
        return

    await message.reply_text(
        HELP_TEXT,
        parse_mode=ParseMode.HTML,
        disable_web_page_preview=True,
    )
