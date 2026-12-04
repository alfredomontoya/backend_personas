"""Configuración de la automatización RUAT."""

from __future__ import annotations

from dataclasses import dataclass
from pathlib import Path

RUAT_BASE_URL = "https://policia.ruat.gob.bo/PoliciaWeb/Administracion"
DEFAULT_LOGIN_URL = f"{RUAT_BASE_URL}/Autentificacion/index.do"
DEFAULT_MENU_URL = f"{RUAT_BASE_URL}/menuPrincipal/armadoSubmenu.do"
DEFAULT_QUERY_LINK_TEXT = "CONSULTA VEHICULOS DIPROVE"
DEFAULT_RESULT_HEADING = "CONSULTA VEHICULOS DIPROVE"
DEFAULT_PLATE_SELECTOR = (
    'input[name="placa"], input[id="placa"], '
    'input[name="txtPlaca"], input[id="txtPlaca"], '
    'input[name="nroPlaca"], input[id="nroPlaca"]'
)
DEFAULT_SUBMIT_SELECTOR = (
    'button[type="submit"], input[type="submit"], '
    'button:has-text("Consultar"), button:has-text("Buscar"), '
    'input[value="Consultar"], input[value="Buscar"]'
)


@dataclass(frozen=True, slots=True)
class RuatSettings:
    """Parámetros de navegador y selectores del RUAT."""

    profile_dir: Path
    headless: bool = False
    timeout_ms: int = 20_000
    login_url: str = DEFAULT_LOGIN_URL
    menu_url: str = DEFAULT_MENU_URL
    query_url: str | None = None
    query_link_text: str = DEFAULT_QUERY_LINK_TEXT
    result_heading: str = DEFAULT_RESULT_HEADING
    plate_selector: str = DEFAULT_PLATE_SELECTOR
    submit_selector: str = DEFAULT_SUBMIT_SELECTOR

    def __post_init__(self) -> None:
        if self.timeout_ms < 1_000:
            raise ValueError("timeout_ms debe ser al menos 1000.")

        if not self.profile_dir:
            raise ValueError("profile_dir es obligatorio.")
