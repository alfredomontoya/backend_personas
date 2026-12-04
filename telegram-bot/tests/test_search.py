from __future__ import annotations

from types import SimpleNamespace
from unittest.mock import AsyncMock

from bot.api.personas import (
    Persona,
    PersonasAuthorizationError,
    SearchResponse,
)
from bot.handlers.search import search
from bot.utils.state import SEARCH_STATE_KEY, SearchState


def persona(**overrides: object) -> Persona:
    data: dict[str, object] = {
        "id": 1,
        "ci": "4725253",
        "ci_complemento": "1A",
        "nombre": "JOSÉ ÁLVAREZ",
        "fecha_nacimiento": "1985-03-15",
        "edificio": "EDIFICIO CENTRAL",
        "tipo": "ITEM",
        "puesto": "ANALISTA",
        "activo": True,
        "created_at": "2026-12-03T23:02:30-04:00",
        "updated_at": "2026-12-04T08:15:00-04:00",
    }
    data.update(overrides)
    return Persona(**data)  # type: ignore[arg-type]


def response(
    data: list[Persona],
    *,
    total: int | None = None,
    current_page: int = 1,
    last_page: int = 1,
    per_page: int = 5,
) -> SearchResponse:
    return SearchResponse(
        message="",
        total=len(data) if total is None else total,
        data=tuple(data),
        current_page=current_page,
        last_page=last_page,
        per_page=per_page,
    )


def make_state() -> SearchState:
    return SearchState(
        token="viejo",
        owner_id=1,
        query="anterior",
        page=1,
        total=1,
        last_page=1,
        per_page=5,
        pages={1: (persona(),)},
    )


def make_context(api: object, state: SearchState | None = None) -> SimpleNamespace:
    user_data: dict[str, object] = {}
    if state is not None:
        user_data[SEARCH_STATE_KEY] = state

    return SimpleNamespace(
        user_data=user_data,
        application=SimpleNamespace(bot_data={"api": api}),
    )


def make_update(text: str = "jose") -> tuple[SimpleNamespace, SimpleNamespace]:
    message = SimpleNamespace(text=text, reply_text=AsyncMock())
    chat = SimpleNamespace(send_action=AsyncMock())
    update = SimpleNamespace(
        effective_message=message,
        effective_user=SimpleNamespace(id=1),
        effective_chat=chat,
    )
    return update, message


async def test_busqueda_exitosa_guarda_lista_y_teclado() -> None:
    api = SimpleNamespace(buscar=AsyncMock(return_value=response([persona()])))
    context = make_context(api)
    update, message = make_update()

    await search(update, context)

    api.buscar.assert_awaited_once_with("jose", 1)
    message.reply_text.assert_awaited_once()

    kwargs = message.reply_text.await_args.kwargs
    text = message.reply_text.await_args.args[0]
    assert "CONSULTA DE PERSONAL" in text
    assert kwargs["parse_mode"] == "HTML"

    keyboard = kwargs["reply_markup"]
    assert keyboard is not None
    callback_data = keyboard.inline_keyboard[0][0].callback_data
    assert callback_data is not None
    assert "JOSÉ" not in callback_data
    assert "4725253" not in callback_data

    state = context.user_data[SEARCH_STATE_KEY]
    assert isinstance(state, SearchState)
    assert state.token != "viejo"
    assert state.has_page(1)


async def test_busqueda_sin_resultados_invalida_lista_anterior() -> None:
    api = SimpleNamespace(
        buscar=AsyncMock(return_value=response([], total=0))
    )
    context = make_context(api, state=make_state())
    update, message = make_update()

    await search(update, context)

    assert SEARCH_STATE_KEY not in context.user_data
    text = message.reply_text.await_args.args[0]
    assert "No se encontraron personas" in text
    assert "reply_markup" not in message.reply_text.await_args.kwargs


async def test_403_invalida_lista_anterior_y_avisa() -> None:
    api = SimpleNamespace(
        buscar=AsyncMock(side_effect=PersonasAuthorizationError("sin permiso"))
    )
    context = make_context(api, state=make_state())
    update, message = make_update()

    await search(update, context)

    assert SEARCH_STATE_KEY not in context.user_data
    text = message.reply_text.await_args.args[0]
    assert "No estás autorizado" in text
