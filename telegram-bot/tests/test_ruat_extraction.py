from __future__ import annotations

from automation.ruat.extraction import (
    extract_result,
    inspect_page,
    normalize_text,
    section_key_for,
)

RESULT_HTML = """
<html>
  <body>
    <h1>CONSULTA VEHICULOS DIPROVE</h1>

    <h3>Identificación</h3>
    <table>
      <tr><th>Placa</th><td>1234ABC</td></tr>
      <tr><th>Nro. Motor</th><td>M-123</td></tr>
    </table>

    <h3>Datos del Vehículo</h3>
    <table>
      <tr><th>Marca</th><td>TOYOTA</td></tr>
      <tr><th>Modelo</th><td>COROLLA</td></tr>
    </table>

    <h3>Propietario</h3>
    <table>
      <tr><td>Nombre</td><td>JUAN PÉREZ</td></tr>
      <tr><td>CI</td><td>12345678</td></tr>
    </table>

    <span class="etiqueta">Sin observaciones</span>
  </body>
</html>
"""


def test_extrae_secciones_y_observaciones() -> None:
    inspection = inspect_page(RESULT_HTML, source_url="https://ruat/consulta")

    assert inspection.has_result_header is True
    assert inspection.login_required is False
    assert inspection.no_results is False

    result = inspection.result
    assert result is not None
    assert result.is_empty() is False
    assert result.identificacion == {
        "Placa": "1234ABC",
        "Nro. Motor": "M-123",
    }
    assert result.vehiculo == {"Marca": "TOYOTA", "Modelo": "COROLLA"}
    assert result.propietario == {"Nombre": "JUAN PÉREZ", "CI": "12345678"}
    assert result.observaciones == "Sin observaciones"
    assert result.source_url == "https://ruat/consulta"


def test_extrae_pares_de_celdas_td_sin_encabezado_th() -> None:
    html = """
    <h1>CONSULTA VEHÍCULOS DIPROVE</h1>
    <h3>Identificación</h3>
    <table>
      <tr><td>Placa</td><td>ABC123</td></tr>
    </table>
    """

    result = extract_result(html)

    assert result is not None
    assert result.identificacion == {"Placa": "ABC123"}


def test_detecta_pagina_sin_resultados() -> None:
    inspection = inspect_page(
        "<html><body><p>No se encontraron resultados para la placa.</p></body></html>"
    )

    assert inspection.has_result_header is False
    assert inspection.no_results is True
    assert inspection.login_required is False


def test_detecta_login_por_password() -> None:
    inspection = inspect_page(
        """
        <html><body>
          <form action="/Autentificacion/index.do">
            <input name="usuario" />
            <input name="clave" type="password" />
          </form>
        </body></html>
        """
    )

    assert inspection.login_required is True
    assert inspection.has_password_input is True
    assert inspection.result is None


def test_detecta_login_por_url() -> None:
    inspection = inspect_page(
        "<html><body>Autenticación</body></html>",
        source_url=(
            "https://policia.ruat.gob.bo/PoliciaWeb/Administracion/"
            "Autentificacion/index.do"
        ),
    )

    assert inspection.login_required is True


def test_ignora_contenido_de_scripts() -> None:
    inspection = inspect_page(
        """
        <html><body>
          <script>No se encontraron resultados</script>
          <h1>CONSULTA VEHICULOS DIPROVE</h1>
          <h3>Identificación</h3>
          <table><tr><th>Placa</th><td>1234ABC</td></tr></table>
        </body></html>
        """
    )

    assert inspection.no_results is False
    assert inspection.result is not None
    assert inspection.result.identificacion == {"Placa": "1234ABC"}


def test_normaliza_texto_y_secciones() -> None:
    assert normalize_text("  DATOS   Vehículo ") == "datos vehiculo"
    assert section_key_for("Identificación") == "identificacion"
    assert section_key_for("Datos del Vehículo") == "vehiculo"
    assert section_key_for("Propietario") == "propietario"
    assert section_key_for("Otra sección") is None
