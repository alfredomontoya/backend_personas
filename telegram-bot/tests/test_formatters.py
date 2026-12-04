from __future__ import annotations

import pytest

from bot.api.personas import Persona, SearchResponse
from bot.utils.formatters import (
    HELP_TEXT,
    TELEGRAM_MESSAGE_LIMIT,
    WELCOME_TEXT,
    QueryValidationError,
    format_id,
    format_no_results,
    format_persona_detail,
    format_rate_limit,
    format_results_list,
    normalize_query,
    split_message,
    validate_query,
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
        message="Coincidencias encontradas",
        total=len(data) if total is None else total,
        data=tuple(data),
        current_page=current_page,
        last_page=last_page,
        per_page=per_page,
    )


def test_normaliza_espacios() -> None:
    assert normalize_query("  jose   alvarez \n") == "jose alvarez"


def test_valida_consulta_correcta() -> None:
    assert validate_query("  47 25  ") == "47 25"


def test_rechaza_consulta_vacia() -> None:
    with pytest.raises(QueryValidationError, match="Escribe"):
        validate_query("   ")


def test_rechaza_consulta_corta() -> None:
    with pytest.raises(QueryValidationError, match="al menos 2"):
        validate_query("a")


def test_rechaza_consulta_larga() -> None:
    with pytest.raises(QueryValidationError, match="100"):
        validate_query("a" * 101)


def test_acepta_consulta_de_100_caracteres() -> None:
    assert len(validate_query("a" * 100)) == 100


def test_sin_resultados() -> None:
    text = format_results_list(response([], total=0), "jose")

    assert text == format_no_results()
    assert "No se encontraron personas con ese criterio de búsqueda." in text
    assert "CONSULTA DE PERSONAL" in text


def test_formatea_encabezado_y_pagina() -> None:
    text = format_results_list(
        response([persona()], total=12, current_page=2, last_page=3),
        "jose & ana",
    )

    assert "🏛️ CONSULTA DE PERSONAL" in text
    assert "Resultados para:" in text
    assert "jose &amp; ana" in text
    assert "<b>Página</b> 2 de 3 · 12 coincidencias" in text
    assert "Selecciona una persona para ver su ficha." in text


def test_una_sola_pagina_no_muestra_paginacion() -> None:
    text = format_results_list(response([persona()]), "jose")

    assert "Página</b>" not in text
    assert "1 coincidencia" in text


def test_formatea_ficha_completa() -> None:
    text = format_persona_detail(persona())

    assert "🏛️ FICHA DE PERSONA" in text
    assert "<blockquote>" in text
    assert "<b>Nombre</b>\nJOSÉ ÁLVAREZ" in text
    assert "<b>CI</b>\n<code>4725253-1A</code>" in text
    assert "<b>Fecha de nacimiento</b>\n15/03/1985" in text
    assert "<b>Tipo</b>\nITEM" in text
    assert "<b>Puesto</b>\nANALISTA" in text
    assert "<b>Edificio</b>\nEDIFICIO CENTRAL" in text
    assert "<b>Estado</b>\nActivo" in text
    assert "<b>Registrado</b>\n03/12/2026 23:02" in text
    assert "<b>Actualizado</b>\n04/12/2026 08:15" in text


def test_ficha_muestra_no_registrado_en_campos_nulos() -> None:
    text = format_persona_detail(
        persona(
            fecha_nacimiento=None,
            puesto=None,
            edificio=None,
            created_at=None,
            updated_at=None,
        )
    )

    assert text.count("No registrado") == 5


def test_ficha_muestra_estado_inactivo() -> None:
    text = format_persona_detail(persona(activo=False))

    assert "<b>Estado</b>\nInactivo" in text


def test_escapa_html_en_la_ficha() -> None:
    text = format_persona_detail(
        persona(
            nombre="<script>alert('x')</script>",
            puesto="A & B",
        )
    )

    assert "&lt;script&gt;alert('x')&lt;/script&gt;" in text
    assert "A &amp; B" in text
    assert "<script>" not in text


def test_fecha_invalida_se_muestra_tal_cual() -> None:
    text = format_persona_detail(
        persona(
            fecha_nacimiento="sin-fecha",
            created_at="fecha-invalida",
        )
    )

    assert "sin-fecha" in text
    assert "fecha-invalida" in text


def test_mensaje_de_limite() -> None:
    assert "7 segundo(s)" in format_rate_limit(7)
    assert "Demasiadas consultas" in format_rate_limit(None)


def test_split_message_corta_lineas_muy_largas() -> None:
    chunks = split_message("x" * 9000, limit=4096)

    assert len(chunks) == 3
    assert all(len(chunk) <= TELEGRAM_MESSAGE_LIMIT for chunk in chunks)


def test_textos_de_inicio_y_ayuda() -> None:
    assert "Bienvenido al sistema de consulta de personal." in WELCOME_TEXT
    assert "Número de CI" in WELCOME_TEXT
    assert "/start" in HELP_TEXT
    assert "/help" in HELP_TEXT
    assert "/id" in HELP_TEXT
    assert "ficha completa" in HELP_TEXT
    assert "cambiar de página" in HELP_TEXT


def test_formatea_id() -> None:
    text = format_id(123456789)

    assert "<code>123456789</code>" in text
