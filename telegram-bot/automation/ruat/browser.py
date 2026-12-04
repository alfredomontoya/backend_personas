"""Ciclo de vida del navegador Firefox usado por la automatización RUAT."""

from __future__ import annotations

import logging

from playwright.async_api import BrowserContext, Page, Playwright, async_playwright

from automation.ruat.config import RuatSettings
from automation.ruat.exceptions import RuatError

logger = logging.getLogger(__name__)


class RuatBrowser:
    """Administra un contexto persistente de Firefox con el perfil RUAT."""

    def __init__(self, settings: RuatSettings) -> None:
        self._settings = settings
        self._playwright: Playwright | None = None
        self._context: BrowserContext | None = None
        self._page: Page | None = None

    @property
    def page(self) -> Page:
        if self._page is None:
            raise RuatError(
                "El navegador RUAT no está iniciado. Usa /ruat_login primero."
            )
        return self._page

    async def start(self) -> Page:
        """Abre Firefox si todavía no existe una sesión en memoria."""

        if self._page is not None:
            return self._page

        self._settings.profile_dir.mkdir(parents=True, exist_ok=True)
        playwright = await async_playwright().start()

        try:
            context = await playwright.firefox.launch_persistent_context(
                user_data_dir=str(self._settings.profile_dir),
                headless=self._settings.headless,
            )
        except Exception as exc:
            await playwright.stop()
            logger.error("No se pudo iniciar Firefox para RUAT (%s).", type(exc).__name__)
            raise RuatError(
                "No se pudo iniciar Firefox. Verifica que Playwright tenga "
                "instalado Firefox Nightly y que el perfil RUAT no esté en uso."
            ) from exc

        self._playwright = playwright
        self._context = context
        self._page = context.pages[0] if context.pages else await context.new_page()
        return self._page

    async def stop(self) -> None:
        """Cierra el contexto y el driver de Playwright sin propagar errores."""

        context, playwright = self._context, self._playwright
        self._page = None
        self._context = None
        self._playwright = None

        if context is not None:
            try:
                await context.close()
            except Exception as exc:  # pragma: no cover - cierre defensivo
                logger.debug("Error al cerrar el contexto RUAT (%s).", type(exc).__name__)

        if playwright is not None:
            try:
                await playwright.stop()
            except Exception as exc:  # pragma: no cover - cierre defensivo
                logger.debug("Error al detener Playwright (%s).", type(exc).__name__)
