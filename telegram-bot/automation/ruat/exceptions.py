"""Errores controlados de la automatización RUAT."""

from __future__ import annotations


class RuatError(RuntimeError):
    """Error base de la automatización RUAT."""

    public_message = (
        "No se pudo completar la consulta vehicular. Intenta nuevamente."
    )


class RuatLoginRequired(RuatError):
    """No hay una sesión autenticada en el navegador."""

    public_message = (
        "No hay una sesión activa del RUAT. Usa /ruat_login, inicia sesión "
        "manualmente y resuelve el CAPTCHA en la ventana de Firefox."
    )


class RuatSessionExpired(RuatLoginRequired):
    """La sesión existente expiró o el RUAT redirigió al login."""

    public_message = (
        "La sesión del RUAT expiró. Usa /ruat_login para autenticarte "
        "nuevamente y resuelve el CAPTCHA de forma manual."
    )


class RuatNavigationError(RuatError):
    """No se encontró el formulario o un elemento esperado del RUAT."""

    public_message = (
        "No se pudo abrir el formulario de consulta vehicular del RUAT. "
        "Verifica la sesión o avisa al administrador."
    )


class RuatNoResults(RuatError):
    """El RUAT respondió sin coincidencias para la placa consultada."""

    public_message = "No se encontraron datos para la placa consultada."


class RuatQueryError(RuatError):
    """La consulta se envió pero la respuesta no se pudo interpretar."""

    public_message = (
        "El RUAT respondió con un formato inesperado. Intenta nuevamente "
        "o avisa al administrador."
    )


class RuatTimeoutError(RuatError):
    """La página del RUAT no respondió dentro del tiempo configurado."""

    public_message = (
        "El RUAT tardó demasiado en responder. Intenta nuevamente en unos "
        "minutos."
    )
