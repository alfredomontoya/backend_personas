from __future__ import annotations

from pathlib import Path
from types import SimpleNamespace
from unittest.mock import AsyncMock

import pytest

from automation.ruat.exceptions import (
    RuatLoginRequired,
    RuatNoResults,
    RuatQueryError,
)
from automation.ruat.models import RuatVehicleResult
from bot.config import Settings
from bot.handlers.ruat import (
    DISABLED_TEXT,
    FORBIDDEN_TEXT,
    NOT_CONFIGURED_TEXT,
    USAGE_TEXT,
    ruat_command,
    ruat_estado,
    ruat_login,
    vehiculo,
)


def make_settings(
    *,
    enabled: bool = True,
    admin_ids: tuple[int, ...] = (1,),
) -> Settings:
    return Settings(
        telegram_bot_token="bot-token",
        laravel_api_url="http://127.0.0.1:8000/api/v1",
        laravel_api_token="api-token",
        telegram_admin_ids=(1,),
        signature_enabled=False,
        webhook_secret="",
        api_timeout=15.0,
        log_level="INFO",
        ruat_enabled=enabled,
        ruat_admin_ids=admin_ids,
        ruat_profile_dir=Path("storage") / "ruat-profile",
        ruat_headless=False,
        ruat_timeout_ms=20_000,
        ruat_login_url="https://ruat/login",
        ruat_menu_url="https://ruat/menu",
        ruat_query_url=None,
        ruat_query_link_text="CONSULTA VEHICULOS DIPROVE",
        ruat_result_heading="CONSULTA VEHICULOS DIPROVE",
        ruat_plate_selector='input[name="placa"]',
        ruat_submit_selector='button[type="submit"]',
    )


def make_update(user_id: int = 1) -> tuple[SimpleNamespace, SimpleNamespace]:
    message = SimpleNamespace(reply_text=AsyncMock())
    update = SimpleNamespace(
        effective_message=message,
        effective_user=SimpleNamespace(id=user_id),
        effective_chat=SimpleNamespace(send_action=AsyncMock()),
    )
    return update, message


def make_context(
    *,
    settings: Settings | None = None,
    manager: object | None = None,
    args: list[str] | None = None,
) -> SimpleNamespace:
    return SimpleNamespace(
        application=SimpleNamespace(
            bot_data={
                "settings": settings or make_settings(),
                "ruat": manager or SimpleNamespace(
                    open_login=AsyncMock(),
                    is_authenticated=AsyncMock(return_value=True),
                    consultar=AsyncMock(),
                ),
            }
        ),
        args=args or [],
    )


async def test_modulo_deshabilitado() -> None:
    update, message = make_update()
    context = make_context(settings=make_settings(enabled=False))

    await ruat_command(update, context)

    assert message.reply_text.await_args.args[0] == DISABLED_TEXT


async def test_sin_administradores_configurados() -> None:
    update, message = make_update()
    context = make_context(settings=make_settings(admin_ids=()))

    await ruat_command(update, context)

    assert message.reply_text.await_args.args[0] == NOT_CONFIGURED_TEXT


async def test_usuario_no_autorizado() -> None:
    update, message = make_update(user_id=99)
    context = make_context()

    await ruat_command(update, context)

    assert message.reply_text.await_args.args[0] == FORBIDDEN_TEXT


async def test_ayuda_para_administrador() -> None:
    update, message = make_update()
    context = make_context()

    await ruat_command(update, context)

    text = message.reply_text.await_args.args[0]
    assert "Consulta vehicular RUAT" in text
    assert "/ruat_login" in text


async def test_vehiculo_sin_argumentos() -> None:
    update, message = make_update()
    context = make_context()

    await vehiculo(update, context)

    assert message.reply_text.await_args.args[0] == USAGE_TEXT


async def test_vehiculo_placa_invalida() -> None:
    update, message = make_update()
    context = make_context(args=["<script>"])

    await vehiculo(update, context)

    assert "placa solo puede contener" in message.reply_text.await_args.args[0]


async def test_vehiculo_exitoso() -> None:
    manager = SimpleNamespace(
        consultar=AsyncMock(
            return_value=RuatVehicleResult(
                identificacion={"Placa": "1234ABC"},
                vehiculo={"Marca": "TOYOTA"},
            )
        )
    )
    update, message = make_update()
    context = make_context(manager=manager, args=["1234abc"])

    await vehiculo(update, context)

    manager.consultar.assert_awaited_once_with("1234ABC")
    assert message.reply_text.await_count == 2
    final_text = message.reply_text.await_args_list[-1].args[0]
    assert "CONSULTA VEHICULAR RUAT" in final_text
    assert "TOYOTA" in final_text


async def test_vehiculo_sin_resultados() -> None:
    manager = SimpleNamespace(consultar=AsyncMock(side_effect=RuatNoResults()))
    update, message = make_update()
    context = make_context(manager=manager, args=["1234ABC"])

    await vehiculo(update, context)

    final_text = message.reply_text.await_args_list[-1].args[0]
    assert "No se encontraron datos" in final_text


async def test_vehiculo_sin_sesion() -> None:
    manager = SimpleNamespace(consultar=AsyncMock(side_effect=RuatLoginRequired()))
    update, message = make_update()
    context = make_context(manager=manager, args=["1234ABC"])

    await vehiculo(update, context)

    final_text = message.reply_text.await_args_list[-1].args[0]
    assert "/ruat_login" in final_text


async def test_vehiculo_error_controlado() -> None:
    manager = SimpleNamespace(consultar=AsyncMock(side_effect=RuatQueryError()))
    update, message = make_update()
    context = make_context(manager=manager, args=["1234ABC"])

    await vehiculo(update, context)

    final_text = message.reply_text.await_args_list[-1].args[0]
    assert "formato inesperado" in final_text


async def test_vehiculo_error_inesperado() -> None:
    manager = SimpleNamespace(consultar=AsyncMock(side_effect=RuntimeError("boom")))
    update, message = make_update()
    context = make_context(manager=manager, args=["1234ABC"])

    await vehiculo(update, context)

    final_text = message.reply_text.await_args_list[-1].args[0]
    assert "error inesperado" in final_text


async def test_ruat_login_abre_navegador() -> None:
    manager = SimpleNamespace(open_login=AsyncMock())
    update, message = make_update()
    context = make_context(manager=manager)

    await ruat_login(update, context)

    manager.open_login.assert_awaited_once()
    final_text = message.reply_text.await_args_list[-1].args[0]
    assert "Firefox" in final_text
    assert "CAPTCHA" in final_text


async def test_ruat_estado_activo() -> None:
    manager = SimpleNamespace(is_authenticated=AsyncMock(return_value=True))
    update, message = make_update()
    context = make_context(manager=manager)

    await ruat_estado(update, context)

    manager.is_authenticated.assert_awaited_once()
    final_text = message.reply_text.await_args_list[-1].args[0]
    assert "Sesión activa" in final_text


@pytest.mark.parametrize("method_name", ["open_login", "is_authenticated", "consultar"])
async def test_manager_ausente_no_falla(method_name: str) -> None:
    update, _message = make_update()
    context = make_context()
    context.application.bot_data["ruat"] = None

    handler = {
        "open_login": ruat_login,
        "is_authenticated": ruat_estado,
        "consultar": vehiculo,
    }[method_name]

    await handler(update, context)
