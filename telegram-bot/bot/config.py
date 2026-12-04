"""Carga y validación de la configuración del bot."""

from __future__ import annotations

import math
import os
from dataclasses import dataclass
from pathlib import Path

from dotenv import load_dotenv

from automation.ruat.config import (
    DEFAULT_LOGIN_URL,
    DEFAULT_MENU_URL,
    DEFAULT_PLATE_SELECTOR,
    DEFAULT_QUERY_LINK_TEXT,
    DEFAULT_RESULT_HEADING,
    DEFAULT_SUBMIT_SELECTOR,
)

DEFAULT_ENV_FILE = Path(__file__).resolve().parent.parent / ".env"
DEFAULT_RUAT_PROFILE_DIR = DEFAULT_ENV_FILE.parent / "storage" / "ruat-profile"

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


def _parse_int(
    name: str,
    raw: str | None,
    default: int,
    *,
    minimum: int,
) -> int:
    if raw is None or raw.strip() == "":
        return default

    try:
        value = int(raw)
    except ValueError as exc:
        raise ConfigError(f"{name} debe ser un número entero.") from exc

    if value < minimum:
        raise ConfigError(f"{name} debe ser mayor o igual a {minimum}.")

    return value


def _parse_url(name: str, raw: str | None, default: str) -> str:
    value = (raw or "").strip() or default
    if not value.startswith(("http://", "https://")):
        raise ConfigError(f"{name} debe comenzar con http:// o https://.")
    return value


def _parse_optional_url(name: str, raw: str | None) -> str | None:
    value = (raw or "").strip()
    if value == "":
        return None
    if not value.startswith(("http://", "https://")):
        raise ConfigError(f"{name} debe comenzar con http:// o https://.")
    return value


def _parse_path(name: str, raw: str | None, default: Path) -> Path:
    value = (raw or "").strip()
    if value == "":
        return default

    path = Path(value).expanduser()
    if not path.is_absolute():
        path = DEFAULT_ENV_FILE.parent / path
    return path


def _parse_admin_ids(name: str, raw: str | None) -> tuple[int, ...]:
    if raw is None or raw.strip() == "":
        return ()

    ids: list[int] = []
    for fragment in raw.split(","):
        fragment = fragment.strip()
        if fragment == "":
            continue
        if not fragment.isdigit():
            raise ConfigError(
                f"{name} debe contener IDs numéricos separados por comas."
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
    ruat_enabled: bool
    ruat_admin_ids: tuple[int, ...]
    ruat_profile_dir: Path
    ruat_headless: bool
    ruat_timeout_ms: int
    ruat_login_url: str
    ruat_menu_url: str
    ruat_query_url: str | None
    ruat_query_link_text: str
    ruat_result_heading: str
    ruat_plate_selector: str
    ruat_submit_selector: str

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

        telegram_admin_ids = _parse_admin_ids(
            "TELEGRAM_ADMIN_IDS", os.getenv("TELEGRAM_ADMIN_IDS")
        )
        ruat_admin_ids = _parse_admin_ids(
            "RUAT_ADMIN_IDS", os.getenv("RUAT_ADMIN_IDS")
        )
        if not ruat_admin_ids:
            ruat_admin_ids = telegram_admin_ids

        return cls(
            telegram_bot_token=_required("TELEGRAM_BOT_TOKEN"),
            laravel_api_url=api_url,
            laravel_api_token=_required("LARAVEL_API_TOKEN"),
            telegram_admin_ids=telegram_admin_ids,
            signature_enabled=signature_enabled,
            webhook_secret=webhook_secret,
            api_timeout=_parse_float(
                "API_TIMEOUT",
                os.getenv("API_TIMEOUT"),
                default=15.0,
                minimum=0.1,
            ),
            log_level=_parse_log_level(os.getenv("LOG_LEVEL")),
            ruat_enabled=_parse_bool(
                "RUAT_ENABLED",
                os.getenv("RUAT_ENABLED"),
                default=False,
            ),
            ruat_admin_ids=ruat_admin_ids,
            ruat_profile_dir=_parse_path(
                "RUAT_PROFILE_DIR",
                os.getenv("RUAT_PROFILE_DIR"),
                DEFAULT_RUAT_PROFILE_DIR,
            ),
            ruat_headless=_parse_bool(
                "RUAT_HEADLESS",
                os.getenv("RUAT_HEADLESS"),
                default=False,
            ),
            ruat_timeout_ms=_parse_int(
                "RUAT_TIMEOUT_MS",
                os.getenv("RUAT_TIMEOUT_MS"),
                default=20_000,
                minimum=1_000,
            ),
            ruat_login_url=_parse_url(
                "RUAT_LOGIN_URL",
                os.getenv("RUAT_LOGIN_URL"),
                DEFAULT_LOGIN_URL,
            ),
            ruat_menu_url=_parse_url(
                "RUAT_MENU_URL",
                os.getenv("RUAT_MENU_URL"),
                DEFAULT_MENU_URL,
            ),
            ruat_query_url=_parse_optional_url(
                "RUAT_QUERY_URL",
                os.getenv("RUAT_QUERY_URL"),
            ),
            ruat_query_link_text=(
                os.getenv("RUAT_QUERY_LINK_TEXT") or DEFAULT_QUERY_LINK_TEXT
            ).strip(),
            ruat_result_heading=(
                os.getenv("RUAT_RESULT_HEADING") or DEFAULT_RESULT_HEADING
            ).strip(),
            ruat_plate_selector=(
                os.getenv("RUAT_PLATE_SELECTOR") or DEFAULT_PLATE_SELECTOR
            ).strip(),
            ruat_submit_selector=(
                os.getenv("RUAT_SUBMIT_SELECTOR") or DEFAULT_SUBMIT_SELECTOR
            ).strip(),
        )
