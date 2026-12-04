"""Automatización de consultas vehiculares en el RUAT."""

from automation.ruat.config import RuatSettings
from automation.ruat.exceptions import (
    RuatError,
    RuatLoginRequired,
    RuatNavigationError,
    RuatNoResults,
    RuatQueryError,
    RuatSessionExpired,
    RuatTimeoutError,
)
from automation.ruat.models import RuatVehicleResult
from automation.ruat.session import RuatSessionManager

__all__ = [
    "RuatError",
    "RuatLoginRequired",
    "RuatNavigationError",
    "RuatNoResults",
    "RuatQueryError",
    "RuatSessionExpired",
    "RuatSessionManager",
    "RuatSettings",
    "RuatTimeoutError",
    "RuatVehicleResult",
]
