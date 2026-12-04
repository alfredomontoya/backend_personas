from __future__ import annotations

from bot.api.personas import Persona, SearchResponse
from bot.keyboards.menus import (
    build_detail_callback,
    build_page_callback,
    persona_button_label,
    results_keyboard,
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


def test_boton_de_persona_incluye_nombre_y_ci() -> None:
    label = persona_button_label(persona(), 3)

    assert label == "3. JOSÉ ÁLVAREZ · CI 4725253-1A"


def test_boton_largo_se_trunca() -> None:
    label = persona_button_label(persona(nombre="N" * 100), 1)

    assert len(label) <= 60
    assert label.endswith("…")


def test_teclado_de_una_pagina_sin_navegacion() -> None:
    keyboard = results_keyboard("tok", response([persona()]), 1)

    assert keyboard is not None
    assert len(keyboard.inline_keyboard) == 1

    button = keyboard.inline_keyboard[0][0]
    assert button.text == "1. JOSÉ ÁLVAREZ · CI 4725253-1A"
    assert button.callback_data == build_detail_callback("tok", 1, 0)


def test_teclado_no_expone_datos_personales_en_callback() -> None:
    keyboard = results_keyboard("tok", response([persona()]), 1)

    assert keyboard is not None
    data = keyboard.inline_keyboard[0][0].callback_data

    assert data is not None
    assert len(data.encode()) <= 64
    assert "JOSÉ" not in data
    assert "4725253" not in data
    assert "ÁLVAREZ" not in data


def test_teclado_pagina_intermedia_muestra_ambos_botones() -> None:
    keyboard = results_keyboard(
        "tok",
        response([persona()], total=12, current_page=2, last_page=3),
        2,
    )

    assert keyboard is not None
    navigation = keyboard.inline_keyboard[-1]

    assert [button.callback_data for button in navigation] == [
        build_page_callback("tok", 1),
        build_page_callback("tok", 3),
    ]


def test_teclado_primera_pagina_solo_siguiente() -> None:
    keyboard = results_keyboard(
        "tok",
        response([persona()], total=12, current_page=1, last_page=3),
        1,
    )

    assert keyboard is not None
    navigation = keyboard.inline_keyboard[-1]

    assert len(navigation) == 1
    assert navigation[0].text == "Siguiente ›"
    assert navigation[0].callback_data == build_page_callback("tok", 2)


def test_teclado_ultima_pagina_solo_anterior() -> None:
    keyboard = results_keyboard(
        "tok",
        response([persona()], total=12, current_page=3, last_page=3),
        3,
    )

    assert keyboard is not None
    navigation = keyboard.inline_keyboard[-1]

    assert len(navigation) == 1
    assert navigation[0].text == "‹ Anterior"
    assert navigation[0].callback_data == build_page_callback("tok", 2)


def test_teclado_numeracion_global_en_segunda_pagina() -> None:
    keyboard = results_keyboard(
        "tok",
        response([persona()], total=12, current_page=2, last_page=3),
        2,
    )

    assert keyboard is not None
    assert keyboard.inline_keyboard[0][0].text.startswith("6. ")


def test_teclado_vacio_devuelve_none() -> None:
    assert results_keyboard("tok", response([], total=0), 1) is None
