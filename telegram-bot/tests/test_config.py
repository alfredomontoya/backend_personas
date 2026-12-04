from __future__ import annotations

from pathlib import Path

import pytest

from bot.config import ConfigError, Settings

ENV_NAMES = [
    "TELEGRAM_BOT_TOKEN",
    "LARAVEL_API_URL",
    "LARAVEL_API_TOKEN",
    "TELEGRAM_ADMIN_IDS",
    "TELEGRAM_SIGNATURE_ENABLED",
    "TELEGRAM_WEBHOOK_SECRET",
    "API_TIMEOUT",
    "LOG_LEVEL",
    "RUAT_ENABLED",
    "RUAT_ADMIN_IDS",
    "RUAT_PROFILE_DIR",
    "RUAT_HEADLESS",
    "RUAT_TIMEOUT_MS",
    "RUAT_LOGIN_URL",
    "RUAT_MENU_URL",
    "RUAT_QUERY_URL",
    "RUAT_QUERY_LINK_TEXT",
    "RUAT_RESULT_HEADING",
    "RUAT_PLATE_SELECTOR",
    "RUAT_SUBMIT_SELECTOR",
]


def _env_file(tmp_path: Path) -> Path:
    return tmp_path / "missing.env"


def _clear_env(monkeypatch: pytest.MonkeyPatch) -> None:
    for name in ENV_NAMES:
        monkeypatch.delenv(name, raising=False)


def _minimal_env(monkeypatch: pytest.MonkeyPatch) -> None:
    monkeypatch.setenv("TELEGRAM_BOT_TOKEN", "bot-token")
    monkeypatch.setenv("LARAVEL_API_TOKEN", "api-token")


def test_carga_minima_con_defaults(
    monkeypatch: pytest.MonkeyPatch,
    tmp_path: Path,
) -> None:
    _clear_env(monkeypatch)
    _minimal_env(monkeypatch)

    settings = Settings.load(env_file=_env_file(tmp_path))

    assert settings.telegram_bot_token == "bot-token"
    assert settings.laravel_api_token == "api-token"
    assert settings.laravel_api_url == "http://127.0.0.1:8000/api/v1"
    assert settings.api_timeout == 15.0
    assert settings.telegram_admin_ids == ()
    assert settings.signature_enabled is False
    assert settings.webhook_secret == ""
    assert settings.log_level == "INFO"
    assert settings.ruat_enabled is False
    assert settings.ruat_admin_ids == ()
    assert settings.ruat_profile_dir.name == "ruat-profile"
    assert settings.ruat_headless is False
    assert settings.ruat_timeout_ms == 20_000
    assert settings.ruat_query_url is None


def test_falta_el_token_del_bot(
    monkeypatch: pytest.MonkeyPatch,
    tmp_path: Path,
) -> None:
    _clear_env(monkeypatch)
    monkeypatch.setenv("LARAVEL_API_TOKEN", "api-token")

    with pytest.raises(ConfigError, match="TELEGRAM_BOT_TOKEN"):
        Settings.load(env_file=_env_file(tmp_path))


def test_falta_el_token_de_laravel(
    monkeypatch: pytest.MonkeyPatch,
    tmp_path: Path,
) -> None:
    _clear_env(monkeypatch)
    monkeypatch.setenv("TELEGRAM_BOT_TOKEN", "bot-token")

    with pytest.raises(ConfigError, match="LARAVEL_API_TOKEN"):
        Settings.load(env_file=_env_file(tmp_path))


def test_url_sin_esquema(
    monkeypatch: pytest.MonkeyPatch,
    tmp_path: Path,
) -> None:
    _clear_env(monkeypatch)
    _minimal_env(monkeypatch)
    monkeypatch.setenv("LARAVEL_API_URL", "127.0.0.1:8000/api/v1")

    with pytest.raises(ConfigError, match="LARAVEL_API_URL"):
        Settings.load(env_file=_env_file(tmp_path))


def test_url_quita_barra_final(
    monkeypatch: pytest.MonkeyPatch,
    tmp_path: Path,
) -> None:
    _clear_env(monkeypatch)
    _minimal_env(monkeypatch)
    monkeypatch.setenv("LARAVEL_API_URL", "http://127.0.0.1:8000/api/v1/")

    settings = Settings.load(env_file=_env_file(tmp_path))

    assert settings.laravel_api_url == "http://127.0.0.1:8000/api/v1"


def test_ids_de_admin(
    monkeypatch: pytest.MonkeyPatch,
    tmp_path: Path,
) -> None:
    _clear_env(monkeypatch)
    _minimal_env(monkeypatch)
    monkeypatch.setenv("TELEGRAM_ADMIN_IDS", "123, 456,789")

    settings = Settings.load(env_file=_env_file(tmp_path))

    assert settings.telegram_admin_ids == (123, 456, 789)


def test_id_de_admin_invalido(
    monkeypatch: pytest.MonkeyPatch,
    tmp_path: Path,
) -> None:
    _clear_env(monkeypatch)
    _minimal_env(monkeypatch)
    monkeypatch.setenv("TELEGRAM_ADMIN_IDS", "123,abc")

    with pytest.raises(ConfigError, match="TELEGRAM_ADMIN_IDS"):
        Settings.load(env_file=_env_file(tmp_path))


def test_firma_sin_secreto(
    monkeypatch: pytest.MonkeyPatch,
    tmp_path: Path,
) -> None:
    _clear_env(monkeypatch)
    _minimal_env(monkeypatch)
    monkeypatch.setenv("TELEGRAM_SIGNATURE_ENABLED", "true")

    with pytest.raises(ConfigError, match="TELEGRAM_WEBHOOK_SECRET"):
        Settings.load(env_file=_env_file(tmp_path))


def test_firma_con_secreto(
    monkeypatch: pytest.MonkeyPatch,
    tmp_path: Path,
) -> None:
    _clear_env(monkeypatch)
    _minimal_env(monkeypatch)
    monkeypatch.setenv("TELEGRAM_SIGNATURE_ENABLED", "true")
    monkeypatch.setenv("TELEGRAM_WEBHOOK_SECRET", "secreto")

    settings = Settings.load(env_file=_env_file(tmp_path))

    assert settings.signature_enabled is True
    assert settings.webhook_secret == "secreto"


def test_booleano_invalido(
    monkeypatch: pytest.MonkeyPatch,
    tmp_path: Path,
) -> None:
    _clear_env(monkeypatch)
    _minimal_env(monkeypatch)
    monkeypatch.setenv("TELEGRAM_SIGNATURE_ENABLED", "quizas")

    with pytest.raises(ConfigError, match="booleano"):
        Settings.load(env_file=_env_file(tmp_path))


def test_timeout_invalido(
    monkeypatch: pytest.MonkeyPatch,
    tmp_path: Path,
) -> None:
    _clear_env(monkeypatch)
    _minimal_env(monkeypatch)
    monkeypatch.setenv("API_TIMEOUT", "0")

    with pytest.raises(ConfigError, match="API_TIMEOUT"):
        Settings.load(env_file=_env_file(tmp_path))


def test_timeout_no_numerico(
    monkeypatch: pytest.MonkeyPatch,
    tmp_path: Path,
) -> None:
    _clear_env(monkeypatch)
    _minimal_env(monkeypatch)
    monkeypatch.setenv("API_TIMEOUT", "cinco")

    with pytest.raises(ConfigError, match="API_TIMEOUT"):
        Settings.load(env_file=_env_file(tmp_path))


def test_log_level_invalido(
    monkeypatch: pytest.MonkeyPatch,
    tmp_path: Path,
) -> None:
    _clear_env(monkeypatch)
    _minimal_env(monkeypatch)
    monkeypatch.setenv("LOG_LEVEL", "VERBOSE")

    with pytest.raises(ConfigError, match="LOG_LEVEL"):
        Settings.load(env_file=_env_file(tmp_path))


def test_ruat_admin_ids_usa_telegram_admin_ids_por_defecto(
    monkeypatch: pytest.MonkeyPatch,
    tmp_path: Path,
) -> None:
    _clear_env(monkeypatch)
    _minimal_env(monkeypatch)
    monkeypatch.setenv("TELEGRAM_ADMIN_IDS", "10,20")

    settings = Settings.load(env_file=_env_file(tmp_path))

    assert settings.ruat_admin_ids == (10, 20)


def test_ruat_admin_ids_propios_tienen_prioridad(
    monkeypatch: pytest.MonkeyPatch,
    tmp_path: Path,
) -> None:
    _clear_env(monkeypatch)
    _minimal_env(monkeypatch)
    monkeypatch.setenv("TELEGRAM_ADMIN_IDS", "10,20")
    monkeypatch.setenv("RUAT_ADMIN_IDS", "30")

    settings = Settings.load(env_file=_env_file(tmp_path))

    assert settings.ruat_admin_ids == (30,)


def test_ruat_variables_personalizadas(
    monkeypatch: pytest.MonkeyPatch,
    tmp_path: Path,
) -> None:
    _clear_env(monkeypatch)
    _minimal_env(monkeypatch)
    monkeypatch.setenv("RUAT_ENABLED", "true")
    monkeypatch.setenv("RUAT_HEADLESS", "true")
    monkeypatch.setenv("RUAT_TIMEOUT_MS", "45000")
    monkeypatch.setenv("RUAT_QUERY_URL", "https://ruat/consulta")
    monkeypatch.setenv("RUAT_PROFILE_DIR", "perfiles/ruat")

    settings = Settings.load(env_file=_env_file(tmp_path))

    assert settings.ruat_enabled is True
    assert settings.ruat_headless is True
    assert settings.ruat_timeout_ms == 45_000
    assert settings.ruat_query_url == "https://ruat/consulta"
    assert settings.ruat_profile_dir.is_absolute()
    assert settings.ruat_profile_dir.parts[-2:] == ("perfiles", "ruat")


def test_ruat_admin_ids_invalidos(
    monkeypatch: pytest.MonkeyPatch,
    tmp_path: Path,
) -> None:
    _clear_env(monkeypatch)
    _minimal_env(monkeypatch)
    monkeypatch.setenv("RUAT_ADMIN_IDS", "123,abc")

    with pytest.raises(ConfigError, match="RUAT_ADMIN_IDS"):
        Settings.load(env_file=_env_file(tmp_path))


def test_ruat_timeout_invalido(
    monkeypatch: pytest.MonkeyPatch,
    tmp_path: Path,
) -> None:
    _clear_env(monkeypatch)
    _minimal_env(monkeypatch)
    monkeypatch.setenv("RUAT_TIMEOUT_MS", "500")

    with pytest.raises(ConfigError, match="RUAT_TIMEOUT_MS"):
        Settings.load(env_file=_env_file(tmp_path))


def test_ruat_url_invalida(
    monkeypatch: pytest.MonkeyPatch,
    tmp_path: Path,
) -> None:
    _clear_env(monkeypatch)
    _minimal_env(monkeypatch)
    monkeypatch.setenv("RUAT_LOGIN_URL", "policia.ruat.gob.bo/login")

    with pytest.raises(ConfigError, match="RUAT_LOGIN_URL"):
        Settings.load(env_file=_env_file(tmp_path))


def test_ruat_query_url_vacia_es_none(
    monkeypatch: pytest.MonkeyPatch,
    tmp_path: Path,
) -> None:
    _clear_env(monkeypatch)
    _minimal_env(monkeypatch)
    monkeypatch.setenv("RUAT_QUERY_URL", "   ")

    settings = Settings.load(env_file=_env_file(tmp_path))

    assert settings.ruat_query_url is None
