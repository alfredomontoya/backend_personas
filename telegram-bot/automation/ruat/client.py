"""Navegación y consulta vehicular dentro del sistema RUAT."""

from __future__ import annotations

import logging

from playwright.async_api import (
    Locator,
    Page,
    TimeoutError as PlaywrightTimeoutError,
)

from automation.ruat.config import RuatSettings
from automation.ruat.exceptions import (
    RuatLoginRequired,
    RuatNavigationError,
    RuatNoResults,
    RuatQueryError,
    RuatSessionExpired,
    RuatTimeoutError,
)
from automation.ruat.extraction import inspect_page
from automation.ruat.models import RuatVehicleResult

logger = logging.getLogger(__name__)


class RuatClient:
    """Realiza el flujo de consulta sobre una página ya autenticada."""

    def __init__(self, settings: RuatSettings) -> None:
        self._settings = settings

    async def open_login(self, page: Page) -> None:
        """Abre la pantalla de autenticación para que el usuario intervenga."""

        try:
            await page.goto(
                self._settings.login_url,
                wait_until="domcontentloaded",
                timeout=self._settings.timeout_ms,
            )
            await page.bring_to_front()
        except PlaywrightTimeoutError as exc:
            raise RuatTimeoutError(
                "La pantalla de login del RUAT no respondió a tiempo."
            ) from exc

    async def is_authenticated(self, page: Page) -> bool:
        """Comprueba si el menú principal sigue accesible sin login."""

        try:
            await page.goto(
                self._settings.menu_url,
                wait_until="domcontentloaded",
                timeout=self._settings.timeout_ms,
            )
        except PlaywrightTimeoutError:
            return False

        if self._is_login_url(page.url):
            return False

        try:
            html = await page.content()
        except Exception as exc:  # pragma: no cover - página cerrada
            logger.debug("No se pudo leer la página del menú RUAT (%s).", type(exc).__name__)
            return False

        inspection = inspect_page(
            html,
            source_url=page.url,
            result_heading=self._settings.result_heading,
        )
        return not inspection.login_required and not inspection.has_password_input

    async def consultar(self, page: Page, placa: str) -> RuatVehicleResult:
        """Consulta una placa y devuelve los datos extraídos del RUAT."""

        if not await self.is_authenticated(page):
            raise RuatLoginRequired()

        page = await self._open_query_form(page)

        if self._is_login_url(page.url):
            raise RuatSessionExpired()

        plate_input = page.locator(self._settings.plate_selector).first
        if await plate_input.count() == 0:
            raise RuatNavigationError(
                "No se encontró el campo de placa en el formulario del RUAT. "
                "El diseño del sitio pudo cambiar."
            )

        try:
            await plate_input.fill(placa)
        except Exception as exc:
            raise RuatQueryError(
                "No se pudo escribir la placa en el formulario del RUAT."
            ) from exc

        await self._submit(page, plate_input)
        await self._wait_for_response(page)

        html = await page.content()
        inspection = inspect_page(
            html,
            source_url=page.url,
            result_heading=self._settings.result_heading,
        )

        if inspection.login_required:
            raise RuatSessionExpired()

        if inspection.result is not None:
            if inspection.result.is_empty():
                raise RuatQueryError(
                    "El RUAT mostró la consulta pero no se pudieron leer sus datos."
                )
            return inspection.result

        if inspection.no_results:
            raise RuatNoResults()

        raise RuatQueryError(
            "No se pudo interpretar la respuesta del RUAT. "
            "Verifica que la sesión siga activa."
        )

    async def _open_query_form(self, page: Page) -> Page:
        if self._settings.query_url:
            await self._goto(page, self._settings.query_url)
            return page

        await self._goto(page, self._settings.menu_url)

        context = getattr(page, "context", None)
        pages_before = list(getattr(context, "pages", []) or [])

        link = page.locator("a").filter(
            has_text=self._settings.query_link_text
        ).first

        if await link.count() == 0:
            link = page.get_by_text(
                self._settings.query_link_text,
                exact=False,
            ).first

        if await link.count() == 0:
            raise RuatNavigationError(
                "No se encontró el enlace de consulta vehicular en el menú "
                "del RUAT. Configura RUAT_QUERY_URL o revisa el menú."
            )

        try:
            await link.click()
            await page.wait_for_load_state(
                "domcontentloaded",
                timeout=self._settings.timeout_ms,
            )
        except PlaywrightTimeoutError as exc:
            raise RuatTimeoutError(
                "El formulario de consulta del RUAT no respondió a tiempo."
            ) from exc

        if context is not None:
            pages_after = list(getattr(context, "pages", []) or [])
            new_pages = [candidate for candidate in pages_after if candidate not in pages_before]
            if new_pages:
                return new_pages[-1]

        return page

    async def _submit(self, page: Page, plate_input: Locator) -> None:
        submit = page.locator(self._settings.submit_selector).first
        try:
            if await submit.count() > 0:
                await submit.click()
            else:
                await plate_input.press("Enter")
            await page.wait_for_load_state(
                "domcontentloaded",
                timeout=self._settings.timeout_ms,
            )
        except PlaywrightTimeoutError as exc:
            raise RuatTimeoutError(
                "El RUAT no respondió al enviar la consulta."
            ) from exc

    async def _wait_for_response(self, page: Page) -> None:
        try:
            await page.locator("h1").filter(
                has_text=self._settings.result_heading
            ).first.wait_for(timeout=self._settings.timeout_ms)
        except PlaywrightTimeoutError:
            # Puede ser una página sin resultados o una sesión vencida;
            # el llamador inspecciona el HTML para decidir.
            return

    async def _goto(self, page: Page, url: str) -> None:
        try:
            await page.goto(
                url,
                wait_until="domcontentloaded",
                timeout=self._settings.timeout_ms,
            )
        except PlaywrightTimeoutError as exc:
            raise RuatTimeoutError(
                "La página del RUAT no respondió a tiempo."
            ) from exc

    @staticmethod
    def _is_login_url(url: str) -> bool:
        normalized = (url or "").casefold()
        return any(
            fragment in normalized
            for fragment in ("autentificacion", "login", "signin")
        )
