from __future__ import annotations

import pytest

from automation.ruat.models import RuatVehicleResult
from bot.utils.ruat_formatters import (
    RUAT_HEADER,
    RuatPlateValidationError,
    format_ruat_no_results,
    format_ruat_status,
    format_vehiculo_result,
    normalize_placa,
)


def test_normaliza_placa() -> None:
    assert normalize_placa(" 1234 abc ") == "1234ABC"
    assert normalize_placa("abc-123") == "ABC-123"


@pytest.mark.parametrize("value", ["", "A", "ABC_123", "<script>"])
def test_rechaza_placas_invalidas(value: str) -> None:
    with pytest.raises(RuatPlateValidationError):
        normalize_placa(value)


def test_formatea_ficha_vehicular() -> None:
    result = RuatVehicleResult(
        identificacion={"Placa": "1234ABC", "Nro. Motor": "M-1"},
        vehiculo={"Marca": "TOYOTA"},
        propietario={"Nombre": "JUAN PÉREZ"},
        observaciones="Sin observaciones",
    )

    text = format_vehiculo_result(result, "1234ABC")

    assert RUAT_HEADER in text
    assert "<blockquote>" in text
    assert "<b>Placa</b>" in text
    assert "1234ABC" in text
    assert "JUAN PÉREZ" in text
    assert "Sin observaciones" in text


def test_escapa_html_en_la_ficha() -> None:
    result = RuatVehicleResult(
        identificacion={"Placa": "<script>alert(1)</script>"},
    )

    text = format_vehiculo_result(result, "ABC123")

    assert "<script>" not in text
    assert "&lt;script&gt;" in text


def test_formatea_sin_resultados() -> None:
    text = format_ruat_no_results("ABC123")

    assert "No se encontraron datos" in text
    assert "ABC123" in text


def test_formatea_estado() -> None:
    assert "Sesión activa" in format_ruat_status(True)
    assert "No hay sesión activa" in format_ruat_status(False)
