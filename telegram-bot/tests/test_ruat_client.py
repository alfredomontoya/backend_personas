from __future__ import annotations

from pathlib import Path
from types import SimpleNamespace
from typing import Any
from unittest.mock import AsyncMock

import pytest

from automation.ruat.client import RuatClient
from automation.ruat.config import RuatSettings
from automation.ruat.exceptions import (
    RuatLoginRequired,
    RuatNavigationError,
    RuatNoResults,
    RuatQueryError,
    RuatSessionExpired,
)
from automation.ruat.extraction import inspect_page

MENU_HTML = "<html><body>Menú principal</body></html>"
FORM_HTML = """
<html><body>
  <h1>Consulta</h1>
  <form><input name="placa" /></form>
</body></html>
"""
RESULT_HTML = """
<html><body>
  <h1>CONSULTA VEHICULOS DIPROVE</h1>
  <h3>Identificación</h3>
  <table><tr><th>Placa</th><td>1234ABC</td></tr></table>
  <h3>Datos Vehículo</h3>
  <table><tr><th>Marca</th><td>TOYOTA</td></tr></table>
</body></html>
"""
NO_RESULTS_HTML = "<html><body><p>No se encontraron resultados.</p></body></html>"
LOGIN_HTML = """
<html><body>
  <form><input name="usuario" /><input type="password" name="clave" /></form>
</body></html>
"""


class FakeLocator:
    def __init__(
        self,
        *,
        count: int = 1,
        on_click: Any = None,
        on_fill: Any = None,
        on_press: Any = None,
    ) -> None:
        self._count = count
        self._on_click = on_click
        self._on_fill = on_fill
        self._on_press = on_press
        self.fill_value: str | None = None
        self.pressed: str | None = None
        self.clicked = False

    @property
    def first(self) -> "FakeLocator":
        return self

    def filter(self, **_kwargs: Any) -> "FakeLocator":
        return self

    async def count(self) -> int:
        return self._count

    async def click(self) -> None:
        self.clicked = True
        if self._on_click is not None:
            await self._on_click()

    async def fill(self, value: str) -> None:
        self.fill_value = value
        if self._on_fill is not None:
            await self._on_fill(value)

    async def press(self, key: str) -> None:
        self.pressed = key
        if self._on_press is not None:
            await self._on_press(key)

    async def wait_for(self, **_kwargs: Any) -> None:
        return None


class FakePage:
    def __init__(self, settings: RuatSettings) -> None:
        self.settings = settings
        self.url = ""
        self.html = MENU_HTML
        self.menu_redirect_url: str | None = None
        self.result_html = RESULT_HTML
        self.plate_count = 1
        self.submit_count = 1
        self.link_count = 1
        self.context = SimpleNamespace(pages=[self])
        self.brought_to_front = False

        self.link = FakeLocator(count=self.link_count, on_click=self._open_form)
        self.plate = FakeLocator(
            count=self.plate_count,
            on_fill=self._on_fill_plate,
        )
        self.submit = FakeLocator(
            count=self.submit_count,
            on_click=self._on_submit,
        )
        self.heading = FakeLocator()
        self._filled_plate: str | None = None

    async def goto(
        self,
        url: str,
        *,
        wait_until: str | None = None,
        timeout: int | None = None,
    ) -> None:
        self.url = url
        if "menu" in url:
            if self.menu_redirect_url:
                self.url = self.menu_redirect_url
                self.html = LOGIN_HTML
            else:
                self.html = MENU_HTML
        elif "form" in url or "consulta" in url:
            self.html = FORM_HTML
        elif "login" in url or "autentificacion" in url.casefold():
            self.html = LOGIN_HTML
        else:
            self.html = MENU_HTML

    async def content(self) -> str:
        return self.html

    def locator(self, selector: str) -> FakeLocator:
        if selector == "a":
            return self.link
        if selector == "h1":
            return self.heading
        if selector == self.settings.plate_selector:
            return self.plate
        if selector == self.settings.submit_selector:
            return self.submit
        return FakeLocator(count=0)

    def get_by_text(self, _text: str, **_kwargs: Any) -> FakeLocator:
        return self.link

    async def wait_for_load_state(
        self,
        state: str | None = None,
        *,
        timeout: int | None = None,
    ) -> None:
        return None

    async def bring_to_front(self) -> None:
        self.brought_to_front = True

    async def _open_form(self) -> None:
        self.url = "https://ruat/form"
        self.html = FORM_HTML

    async def _on_fill_plate(self, value: str) -> None:
        self._filled_plate = value

    async def _on_submit(self) -> None:
        self.html = self.result_html


def make_settings(tmp_path: Path) -> RuatSettings:
    return RuatSettings(
        profile_dir=tmp_path / "profile",
        login_url="https://ruat/login",
        menu_url="https://ruat/menu",
        query_url=None,
        plate_selector='input[name="placa"]',
        submit_selector='button[type="submit"]',
    )


async def test_is_authenticated_cuando_el_menu_carga(tmp_path: Path) -> None:
    settings = make_settings(tmp_path)
    page = FakePage(settings)
    client = RuatClient(settings)

    assert await client.is_authenticated(page) is True


async def test_is_authenticated_cuando_redirige_al_login(tmp_path: Path) -> None:
    settings = make_settings(tmp_path)
    page = FakePage(settings)
    page.menu_redirect_url = "https://ruat/autentificacion/index.do"
    client = RuatClient(settings)

    assert await client.is_authenticated(page) is False


async def test_open_login_navega_y_trae_al_frente(tmp_path: Path) -> None:
    settings = make_settings(tmp_path)
    page = FakePage(settings)
    client = RuatClient(settings)

    await client.open_login(page)

    assert page.url == "https://ruat/login"
    assert page.brought_to_front is True


async def test_consultar_sin_sesion_lanza_login_required(tmp_path: Path) -> None:
    settings = make_settings(tmp_path)
    page = FakePage(settings)
    page.menu_redirect_url = "https://ruat/login"
    client = RuatClient(settings)

    with pytest.raises(RuatLoginRequired):
        await client.consultar(page, "1234ABC")


async def test_consultar_extrae_resultado(tmp_path: Path) -> None:
    settings = make_settings(tmp_path)
    page = FakePage(settings)
    client = RuatClient(settings)

    result = await client.consultar(page, "1234ABC")

    assert page._filled_plate == "1234ABC"
    assert page.link.clicked is True
    assert page.submit.clicked is True
    assert result.identificacion == {"Placa": "1234ABC"}
    assert result.vehiculo == {"Marca": "TOYOTA"}


async def test_consultar_sin_resultados(tmp_path: Path) -> None:
    settings = make_settings(tmp_path)
    page = FakePage(settings)
    page.result_html = NO_RESULTS_HTML
    client = RuatClient(settings)

    with pytest.raises(RuatNoResults):
        await client.consultar(page, "1234ABC")


async def test_consultar_sin_campo_de_placa(tmp_path: Path) -> None:
    settings = make_settings(tmp_path)
    page = FakePage(settings)
    page.plate_count = 0
    # El locator se creó con count=1; reemplazamos el valor interno.
    page.plate._count = 0
    client = RuatClient(settings)

    with pytest.raises(RuatNavigationError):
        await client.consultar(page, "1234ABC")


async def test_consultar_sin_enlace_de_formulario(tmp_path: Path) -> None:
    settings = make_settings(tmp_path)
    page = FakePage(settings)
    page.link._count = 0
    client = RuatClient(settings)

    with pytest.raises(RuatNavigationError):
        await client.consultar(page, "1234ABC")


async def test_consultar_resultado_vacio_lanza_query_error(tmp_path: Path) -> None:
    settings = make_settings(tmp_path)
    page = FakePage(settings)
    page.result_html = (
        "<html><body><h1>CONSULTA VEHICULOS DIPROVE</h1></body></html>"
    )
    client = RuatClient(settings)

    with pytest.raises(RuatQueryError):
        await client.consultar(page, "1234ABC")


async def test_consultar_respuesta_desconocida(tmp_path: Path) -> None:
    settings = make_settings(tmp_path)
    page = FakePage(settings)
    page.result_html = "<html><body><p>Página intermedia</p></body></html>"
    client = RuatClient(settings)

    with pytest.raises(RuatQueryError):
        await client.consultar(page, "1234ABC")


async def test_consultar_detecta_sesion_vencida_al_enviar(tmp_path: Path) -> None:
    settings = make_settings(tmp_path)
    page = FakePage(settings)
    page.result_html = LOGIN_HTML
    client = RuatClient(settings)

    with pytest.raises(RuatSessionExpired):
        await client.consultar(page, "1234ABC")


async def test_consultar_usa_url_directa_si_esta_configurada(tmp_path: Path) -> None:
    base = make_settings(tmp_path)
    settings = RuatSettings(
        profile_dir=base.profile_dir,
        login_url=base.login_url,
        menu_url=base.menu_url,
        query_url="https://ruat/form",
        plate_selector=base.plate_selector,
        submit_selector=base.submit_selector,
    )
    page = FakePage(settings)
    client = RuatClient(settings)

    result = await client.consultar(page, "1234ABC")

    assert page.url == "https://ruat/form"
    assert result.identificacion == {"Placa": "1234ABC"}


def test_inspect_page_resultado_real() -> None:
    inspection = inspect_page(RESULT_HTML)

    assert inspection.result is not None
    assert inspection.result.identificacion == {"Placa": "1234ABC"}
