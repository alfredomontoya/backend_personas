from __future__ import annotations

import time
from types import SimpleNamespace
from unittest.mock import AsyncMock

from bot.api.personas import (
    Persona,
    PersonasAuthorizationError,
    PersonasRateLimitError,
    SearchResponse,
)
from bot.handlers.details import handle_result_callback, parse_callback
from bot.utils.state import (
    SEARCH_STATE_KEY,
    SearchState,
    resolve_search,
)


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
    total: int = 12,
    current_page: int = 1,
    last_page: int = 3,
    per_page: int = 5,
) -> SearchResponse:
    return SearchResponse(
        message="",
        total=total,
        data=tuple(data),
        current_page=current_page,
        last_page=last_page,
        per_page=per_page,
    )


def make_state(
    *,
    owner_id: int = 1,
    pages: dict[int, tuple[Persona, ...]] | None = None,
    last_page: int = 3,
) -> SearchState:
    return SearchState(
        token="tok",
        owner_id=owner_id,
        query="jose",
        page=1,
        total=12,
        last_page=last_page,
        per_page=5,
        pages=dict(pages or {1: (persona(),)}),
    )


def make_callback(data: str) -> tuple[SimpleNamespace, SimpleNamespace]:
    message = SimpleNamespace(
        reply_text=AsyncMock(),
        edit_text=AsyncMock(),
        edit_reply_markup=AsyncMock(),
    )
    callback = SimpleNamespace(
        data=data,
        message=message,
        answer=AsyncMock(),
        bot=SimpleNamespace(send_message=AsyncMock()),
    )
    return callback, message


def make_context(
    state: SearchState | None,
    *,
    api: object | None = None,
) -> SimpleNamespace:
    user_data: dict[str, object] = {}
    if state is not None:
        user_data[SEARCH_STATE_KEY] = state

    return SimpleNamespace(
        user_data=user_data,
        application=SimpleNamespace(bot_data={"api": api}),
    )


def make_update(callback: SimpleNamespace, user_id: int = 1) -> SimpleNamespace:
    return SimpleNamespace(
        callback_query=callback,
        effective_user=SimpleNamespace(id=user_id),
    )


def test_parse_callback_valido() -> None:
    assert parse_callback("d:tok:2:3") == ("d", "tok", 2, 3)
    assert parse_callback("l:tok:4") == ("l", "tok", 4, None)


def test_parse_callback_invalido() -> None:
    assert parse_callback("x:tok:1") is None
    assert parse_callback("d:tok:1") is None
    assert parse_callback("l:tok:1:2") is None
    assert parse_callback("d::1:0") is None
    assert parse_callback("d:tok:0:0") is None
    assert parse_callback("d:tok:1:-1") is None
    assert parse_callback("d:tok:uno:0") is None


def test_resolve_search_valida_token_dueno_y_vigencia() -> None:
    state = make_state()
    context = make_context(state)

    assert resolve_search(context, "otro", 1) == (None, "missing")
    assert resolve_search(context, "tok", 2) == (None, "forbidden")
    assert resolve_search(context, "tok", 1) == (state, "ok")

    state.expires_at = time.time() - 1
    assert resolve_search(context, "tok", 1) == (None, "expired")
    assert SEARCH_STATE_KEY not in context.user_data


async def test_detalle_envia_mensaje_nuevo_sin_consultar_api() -> None:
    callback, message = make_callback("d:tok:1:0")
    context = make_context(make_state())

    await handle_result_callback(make_update(callback), context)

    callback.answer.assert_awaited_once_with(text=None, show_alert=False)
    message.reply_text.assert_awaited_once()

    text = message.reply_text.await_args.args[0]
    assert "FICHA DE PERSONA" in text
    assert "JOSÉ ÁLVAREZ" in text
    assert "4725253-1A" in text


async def test_pagina_cacheada_edita_la_lista() -> None:
    callback, message = make_callback("l:tok:2")
    state = make_state(
        pages={
            1: (persona(),),
            2: (persona(id=2, nombre="MARÍA GÓMEZ", ci="1111111"),),
        }
    )
    context = make_context(state)

    await handle_result_callback(make_update(callback), context)

    message.edit_text.assert_awaited_once()
    text = message.edit_text.await_args.args[0]
    assert "Página</b> 2 de 3" in text


async def test_pagina_no_cacheada_consulta_la_api() -> None:
    callback, message = make_callback("l:tok:2")
    state = make_state()
    page_two = response(
        [persona(id=2, nombre="MARÍA GÓMEZ", ci="1111111")],
        current_page=2,
    )
    api = SimpleNamespace(buscar=AsyncMock(return_value=page_two))
    context = make_context(state, api=api)

    await handle_result_callback(make_update(callback), context)

    api.buscar.assert_awaited_once_with("jose", 1, page=2)
    assert state.has_page(2)
    message.edit_text.assert_awaited_once()


async def test_lista_expirada_avisa_y_quita_teclado() -> None:
    callback, message = make_callback("d:tok:1:0")
    state = make_state()
    state.expires_at = time.time() - 1
    context = make_context(state)

    await handle_result_callback(make_update(callback), context)

    callback.answer.assert_awaited_once()
    assert "expiró" in callback.answer.await_args.kwargs["text"]
    assert callback.answer.await_args.kwargs["show_alert"] is True
    message.edit_reply_markup.assert_awaited_once_with(reply_markup=None)
    message.reply_text.assert_not_awaited()


async def test_otro_usuario_no_puede_abrir_la_lista() -> None:
    callback, message = make_callback("d:tok:1:0")
    context = make_context(make_state(owner_id=1))

    await handle_result_callback(make_update(callback, user_id=2), context)

    callback.answer.assert_awaited_once()
    assert "no te pertenece" in callback.answer.await_args.kwargs["text"]
    message.reply_text.assert_not_awaited()
    message.edit_text.assert_not_awaited()


async def test_indice_de_persona_invalido() -> None:
    callback, message = make_callback("d:tok:1:9")
    context = make_context(make_state())

    await handle_result_callback(make_update(callback), context)

    assert "No se encontró la persona" in callback.answer.await_args.kwargs["text"]
    message.reply_text.assert_not_awaited()


async def test_pagina_fuera_de_rango() -> None:
    callback, message = make_callback("l:tok:9")
    api = SimpleNamespace(buscar=AsyncMock())
    context = make_context(make_state(), api=api)

    await handle_result_callback(make_update(callback), context)

    assert "Página no disponible" in callback.answer.await_args.kwargs["text"]
    api.buscar.assert_not_awaited()
    message.edit_text.assert_not_awaited()


async def test_error_403_al_paginar_quita_teclado() -> None:
    callback, message = make_callback("l:tok:2")
    api = SimpleNamespace(
        buscar=AsyncMock(side_effect=PersonasAuthorizationError("sin permiso"))
    )
    context = make_context(make_state(), api=api)

    await handle_result_callback(make_update(callback), context)

    message.edit_reply_markup.assert_awaited_once_with(reply_markup=None)
    message.reply_text.assert_awaited_once()
    text = message.reply_text.await_args.args[0]
    assert "No estás autorizado" in text
    assert SEARCH_STATE_KEY not in context.user_data


async def test_error_429_al_paginar_avisa_espera() -> None:
    callback, message = make_callback("l:tok:2")
    api = SimpleNamespace(
        buscar=AsyncMock(side_effect=PersonasRateLimitError("límite", 5))
    )
    context = make_context(make_state(), api=api)

    await handle_result_callback(make_update(callback), context)

    message.reply_text.assert_awaited_once()
    text = message.reply_text.await_args.args[0]
    assert "5 segundo(s)" in text
