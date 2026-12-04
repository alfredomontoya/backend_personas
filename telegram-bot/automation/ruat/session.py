"""Sesión compartida y serializada de la automatización RUAT."""

from __future__ import annotations

import asyncio

from automation.ruat.browser import RuatBrowser
from automation.ruat.client import RuatClient
from automation.ruat.config import RuatSettings
from automation.ruat.models import RuatVehicleResult


class RuatSessionManager:
    """Mantiene un único Firefox y serializa las consultas concurrentes."""

    def __init__(self, settings: RuatSettings) -> None:
        self._settings = settings
        self._browser = RuatBrowser(settings)
        self._client = RuatClient(settings)
        self._lock = asyncio.Lock()

    async def open_login(self) -> None:
        """Abre la pantalla de login para intervención manual del usuario."""

        async with self._lock:
            page = await self._browser.start()
            await self._client.open_login(page)

    async def is_authenticated(self) -> bool:
        """Indica si la sesión persistente sigue autenticada."""

        async with self._lock:
            page = await self._browser.start()
            return await self._client.is_authenticated(page)

    async def consultar(self, placa: str) -> RuatVehicleResult:
        """Ejecuta una consulta vehicular con exclusión mutua."""

        async with self._lock:
            page = await self._browser.start()
            return await self._client.consultar(page, placa)

    async def close(self) -> None:
        """Cierra Firefox y libera el driver de Playwright."""

        async with self._lock:
            await self._browser.stop()
