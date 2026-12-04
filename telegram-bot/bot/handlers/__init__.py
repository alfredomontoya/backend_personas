"""Handlers de comandos y búsquedas."""

from bot.handlers.details import handle_result_callback
from bot.handlers.help import help_command
from bot.handlers.ruat import (
    ruat_command,
    ruat_estado,
    ruat_login,
    vehiculo,
)
from bot.handlers.search import search
from bot.handlers.start import id_command, start

__all__ = [
    "handle_result_callback",
    "help_command",
    "id_command",
    "ruat_command",
    "ruat_estado",
    "ruat_login",
    "search",
    "start",
    "vehiculo",
]
