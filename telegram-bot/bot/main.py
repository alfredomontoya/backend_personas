"""Punto de entrada del bot: configuración, logging y long polling."""

from __future__ import annotations

import logging
import sys

from telegram.ext import (
    Application,
    ApplicationBuilder,
    CallbackQueryHandler,
    CommandHandler,
    MessageHandler,
    filters,
)

from bot.api.personas import PersonasAPI
from bot.config import ConfigError, Settings
from bot.handlers import (
    handle_result_callback,
    help_command,
    id_command,
    search,
    start,
)

logger = logging.getLogger(__name__)

LOG_FORMAT = "%(asctime)s | %(levelname)-8s | %(name)s | %(message)s"


def configure_logging(level: str) -> None:
    """Configura logging estándar a stdout sin exponer secretos."""

    logging.basicConfig(
        level=getattr(logging, level.upper(), logging.INFO),
        format=LOG_FORMAT,
        handlers=[logging.StreamHandler(sys.stdout)],
        force=True,
    )
    logging.getLogger("httpx").setLevel(logging.WARNING)
    logging.getLogger("httpcore").setLevel(logging.WARNING)
    # Evita que python-telegram-bot registre el contenido de los mensajes.
    logging.getLogger("telegram").setLevel(logging.WARNING)


async def _post_shutdown(application: Application) -> None:
    """Cierra el cliente HTTP reutilizable al detener el bot."""

    api = application.bot_data.get("api")
    if isinstance(api, PersonasAPI):
        await api.aclose()


def build_application(settings: Settings) -> Application:
    """Construye la aplicación de Telegram con sus handlers."""

    api = PersonasAPI(
        base_url=settings.laravel_api_url,
        token=settings.laravel_api_token,
        timeout=settings.api_timeout,
        signature_enabled=settings.signature_enabled,
        webhook_secret=settings.webhook_secret,
    )

    application = (
        ApplicationBuilder()
        .token(settings.telegram_bot_token)
        .post_shutdown(_post_shutdown)
        .build()
    )

    application.bot_data["settings"] = settings
    application.bot_data["api"] = api

    application.add_handler(CommandHandler("start", start))
    application.add_handler(CommandHandler("help", help_command))
    application.add_handler(CommandHandler("id", id_command))
    application.add_handler(
        CallbackQueryHandler(handle_result_callback, pattern=r"^[dl]:")
    )
    application.add_handler(
        MessageHandler(filters.TEXT & ~filters.COMMAND, search)
    )

    return application


def run() -> None:
    """Carga la configuración y ejecuta el bot con long polling."""

    try:
        settings = Settings.load()
    except ConfigError as exc:
        raise SystemExit(f"Configuración inválida: {exc}") from exc

    configure_logging(settings.log_level)
    logger.info(
        "Iniciando bot. API=%s timeout=%ss firma=%s",
        settings.laravel_api_url,
        settings.api_timeout,
        settings.signature_enabled,
    )

    application = build_application(settings)
    application.run_polling(allowed_updates=["message", "callback_query"])


if __name__ == "__main__":
    run()
