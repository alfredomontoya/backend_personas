"""Carga y validación de la configuración del bot."""

from __future__ import annotations

import math
import os
from dataclasses import dataclass
from pathlib import Path

from dotenv import load_dotenv

DEFAULT_ENV_FILE = Path(__file__).resolve().parent.parent / ".env"

LOG_LEVELS = {"DEBUG", "INFO", "WARNING", "ERROR", "CRITICAL"}


class ConfigError(RuntimeError):
    """La configuración del bot es inválida o está incompleta."""


def _required(name: str) -> str:
    value = (os.getenv(name) or "").strip()
    if value == "":
        raise ConfigError(f"Falta la variable obligatoria {name} en el archivo .env.")
    return value


def _parse_bool(name: str, raw: str | None, default: bool = False) -> bool:
    if raw is None or raw.strip() == "":
        return default

    value = raw.strip().lower()
    if value in {"1", "true", "yes", "si", "sí", "on"}:
        return True
    if value in {"0", "false", "no", "off"}:
        return False

    raise ConfigError(f"{name} debe ser un booleano (true/false).")


def _parse_float(
    name: str,
    raw: str | None,
    default: float,
    *,
    minimum: float,
) -> float:
    if raw is None or raw.strip() == "":
        return default

    try:
        value = float(raw)
    except ValueError as exc:
        raise ConfigError(f"{name} debe ser un número.") from exc

    if not math.isfinite(value) or value < minimum:
        raise ConfigError(f"{name} debe ser un número mayor o igual a {minimum}.")

    return value


def _parse_admin_ids(raw: str | None) -> tuple[int, ...]:
    if raw is None or raw.strip() == "":
        return ()

    ids: list[int] = []
    for fragment in raw.split(","):
        fragment = fragment.strip()
        if fragment == "":
            continue
        if not fragment.isdigit():
            raise ConfigError(
                "TELEGRAM_ADMIN_IDS debe contener IDs numéricos separados por comas."
            )
        ids.append(int(fragment))

    return tuple(ids)


def _parse_log_level(raw: str | None) -> str:
    level = (raw or "INFO").strip().upper()
    if level not in LOG_LEVELS:
        raise ConfigError(
            f"LOG_LEVEL inválido: {level}. "
            f"Use uno de: {', '.join(sorted(LOG_LEVELS))}."
        )
    return level


@dataclass(frozen=True, slots=True)
class Settings:
    """Configuración inmutable del bot."""

    telegram_bot_token: str
    laravel_api_url: str
    laravel_api_token: str
    telegram_admin_ids: tuple[int, ...]
    signature_enabled: bool
    webhook_secret: str
    api_timeout: float
    log_level: str

    @classmethod
    def load(cls, env_file: str | Path | None = None) -> "Settings":
        load_dotenv(dotenv_path=env_file or DEFAULT_ENV_FILE, override=False)

        api_url = (os.getenv("LARAVEL_API_URL") or "").strip().rstrip("/")
        if api_url == "":
            api_url = "http://127.0.0.1:8000/api/v1"

        if not api_url.startswith(("http://", "https://")):
            raise ConfigError(
                "LARAVEL_API_URL debe comenzar con http:// o https://."
            )

        signature_enabled = _parse_bool(
            "TELEGRAM_SIGNATURE_ENABLED",
            os.getenv("TELEGRAM_SIGNATURE_ENABLED"),
            default=False,
        )
        webhook_secret = (os.getenv("TELEGRAM_WEBHOOK_SECRET") or "").strip()

        if signature_enabled and webhook_secret == "":
            raise ConfigError(
                "TELEGRAM_SIGNATURE_ENABLED=true requiere TELEGRAM_WEBHOOK_SECRET."
            )

        return cls(
            telegram_bot_token=_required("TELEGRAM_BOT_TOKEN"),
            laravel_api_url=api_url,
            laravel_api_token=_required("LARAVEL_API_TOKEN"),
            telegram_admin_ids=_parse_admin_ids(os.getenv("TELEGRAM_ADMIN_IDS")),
            signature_enabled=signature_enabled,
            webhook_secret=webhook_secret,
            api_timeout=_parse_float(
                "API_TIMEOUT",
                os.getenv("API_TIMEOUT"),
                default=15.0,
                minimum=0.1,
            ),
            log_level=_parse_log_level(os.getenv("LOG_LEVEL")),
        )
