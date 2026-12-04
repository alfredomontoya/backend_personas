from __future__ import annotations

import hashlib
import hmac
from collections.abc import Callable

import httpx
import pytest

from bot.api.personas import (
    APIConnectionError,
    PersonasAPI,
    PersonasAPIError,
    PersonasAuthenticationError,
    PersonasAuthorizationError,
    PersonasRateLimitError,
    PersonasServerError,
    PersonasTimeoutError,
    PersonasUnexpectedResponseError,
    PersonasValidationError,
)

BASE_URL = "http://testserver/api/v1"

EMPTY_PAYLOAD = {
    "success": True,
    "message": "No se encontraron coincidencias",
    "total": 0,
    "data": [],
    "pagination": {"current_page": 1, "last_page": 1, "per_page": 5},
}

ONE_PERSON_PAYLOAD = {
    "success": True,
    "message": "Coincidencias encontradas",
    "total": 1,
    "data": [
        {
            "id": 1,
            "ci": "4725253",
            "ci_complemento": "1A",
            "nombre": "JOSÉ ÁLVAREZ",
            "fecha_nacimiento": "1985-03-15",
            "edificio": "EDIFICIO CENTRAL",
            "tipo": "ITEM",
            "puesto": None,
            "activo": True,
            "created_at": "2026-12-03T23:02:30-04:00",
            "updated_at": "2026-12-04T08:15:00-04:00",
        }
    ],
    "pagination": {"current_page": 1, "last_page": 1, "per_page": 5},
}


def make_api(
    handler: Callable[[httpx.Request], httpx.Response],
    **kwargs: object,
) -> PersonasAPI:
    return PersonasAPI(
        base_url=BASE_URL,
        token="test-token",
        transport=httpx.MockTransport(handler),
        **kwargs,
    )


async def test_busqueda_exitosa_envia_cabeceras_y_parsea_respuesta() -> None:
    capturado: dict[str, object] = {}

    def handler(request: httpx.Request) -> httpx.Response:
        capturado["url"] = request.url
        capturado["headers"] = request.headers
        return httpx.Response(200, json=ONE_PERSON_PAYLOAD)

    api = make_api(handler)
    try:
        result = await api.buscar("jose alvarez", telegram_user_id=100200300)
    finally:
        await api.aclose()

    url = capturado["url"]
    headers = capturado["headers"]

    assert isinstance(url, httpx.URL)
    assert isinstance(headers, httpx.Headers)
    assert url.path == "/api/v1/telegram/personas/buscar"
    assert url.params["q"] == "jose alvarez"
    assert url.params["per_page"] == "5"
    assert "page" not in url.params
    assert headers["authorization"] == "Bearer test-token"
    assert headers["accept"] == "application/json"
    assert headers["x-telegram-user-id"] == "100200300"

    assert result.total == 1
    assert result.data[0].nombre == "JOSÉ ÁLVAREZ"
    assert result.data[0].edificio == "EDIFICIO CENTRAL"
    assert result.data[0].puesto is None
    assert result.data[0].ci_complemento == "1A"
    assert result.data[0].fecha_nacimiento == "1985-03-15"
    assert result.data[0].activo is True
    assert result.data[0].created_at == "2026-12-03T23:02:30-04:00"
    assert result.data[0].updated_at == "2026-12-04T08:15:00-04:00"


async def test_pagina_se_envia_solo_desde_la_segunda_pagina() -> None:
    capturado: dict[str, httpx.URL] = {}

    def handler(request: httpx.Request) -> httpx.Response:
        capturado["url"] = request.url
        return httpx.Response(200, json=EMPTY_PAYLOAD)

    api = make_api(handler)
    try:
        await api.buscar("jose", telegram_user_id=1, page=2)
    finally:
        await api.aclose()

    assert capturado["url"].params["page"] == "2"
    assert capturado["url"].params["per_page"] == "5"


async def test_firma_hmac_correcta() -> None:
    capturado: dict[str, str] = {}

    def handler(request: httpx.Request) -> httpx.Response:
        capturado["timestamp"] = request.headers["X-Telegram-Timestamp"]
        capturado["signature"] = request.headers["X-Telegram-Signature"]
        return httpx.Response(200, json=EMPTY_PAYLOAD)

    api = make_api(
        handler,
        signature_enabled=True,
        webhook_secret="secreto",
        clock=lambda: 1700000000,
    )
    try:
        await api.buscar("jose", telegram_user_id=1)
    finally:
        await api.aclose()

    expected = hmac.new(b"secreto", b"1700000000.", hashlib.sha256).hexdigest()

    assert capturado["timestamp"] == "1700000000"
    assert capturado["signature"] == expected


async def test_sin_firma_cuando_esta_deshabilitada() -> None:
    capturado: dict[str, httpx.Headers] = {}

    def handler(request: httpx.Request) -> httpx.Response:
        capturado["headers"] = request.headers
        return httpx.Response(200, json=EMPTY_PAYLOAD)

    api = make_api(handler)
    try:
        await api.buscar("jose", telegram_user_id=1)
    finally:
        await api.aclose()

    assert "X-Telegram-Signature" not in capturado["headers"]


async def test_sin_resultados() -> None:
    def handler(_request: httpx.Request) -> httpx.Response:
        return httpx.Response(200, json=EMPTY_PAYLOAD)

    api = make_api(handler)
    try:
        result = await api.buscar("jose", telegram_user_id=1)
    finally:
        await api.aclose()

    assert result.total == 0
    assert result.data == ()


async def test_401_lanza_autenticacion() -> None:
    def handler(_request: httpx.Request) -> httpx.Response:
        return httpx.Response(
            401,
            json={"success": False, "message": "No autenticado."},
        )

    api = make_api(handler)
    try:
        with pytest.raises(PersonasAuthenticationError):
            await api.buscar("jose", telegram_user_id=1)
    finally:
        await api.aclose()


async def test_403_lanza_autorizacion() -> None:
    def handler(_request: httpx.Request) -> httpx.Response:
        return httpx.Response(
            403,
            json={"success": False, "message": "No autorizado."},
        )

    api = make_api(handler)
    try:
        with pytest.raises(PersonasAuthorizationError):
            await api.buscar("jose", telegram_user_id=1)
    finally:
        await api.aclose()


async def test_422_expone_errores_de_validacion() -> None:
    def handler(_request: httpx.Request) -> httpx.Response:
        return httpx.Response(
            422,
            json={
                "success": False,
                "message": "Los datos enviados no son válidos.",
                "errors": {"q": ["El término es obligatorio."]},
            },
        )

    api = make_api(handler)
    try:
        with pytest.raises(PersonasValidationError) as excinfo:
            await api.buscar("x", telegram_user_id=1)
    finally:
        await api.aclose()

    assert excinfo.value.errors["q"] == ["El término es obligatorio."]
    assert excinfo.value.first_error == "El término es obligatorio."


async def test_429_lee_retry_after_del_json() -> None:
    def handler(_request: httpx.Request) -> httpx.Response:
        return httpx.Response(
            429,
            json={
                "success": False,
                "message": "Demasiadas solicitudes.",
                "retry_after": 7,
            },
        )

    api = make_api(handler)
    try:
        with pytest.raises(PersonasRateLimitError) as excinfo:
            await api.buscar("jose", telegram_user_id=1)
    finally:
        await api.aclose()

    assert excinfo.value.retry_after == 7.0


async def test_429_lee_retry_after_de_la_cabecera() -> None:
    def handler(_request: httpx.Request) -> httpx.Response:
        return httpx.Response(429, headers={"Retry-After": "3"}, text="")

    api = make_api(handler)
    try:
        with pytest.raises(PersonasRateLimitError) as excinfo:
            await api.buscar("jose", telegram_user_id=1)
    finally:
        await api.aclose()

    assert excinfo.value.retry_after == 3.0


async def test_500_lanza_error_de_servidor() -> None:
    def handler(_request: httpx.Request) -> httpx.Response:
        return httpx.Response(500, json={"message": "Error interno."})

    api = make_api(handler)
    try:
        with pytest.raises(PersonasServerError):
            await api.buscar("jose", telegram_user_id=1)
    finally:
        await api.aclose()


async def test_json_invalido_lanza_respuesta_inesperada() -> None:
    def handler(_request: httpx.Request) -> httpx.Response:
        return httpx.Response(200, text="esto no es json")

    api = make_api(handler)
    try:
        with pytest.raises(PersonasUnexpectedResponseError):
            await api.buscar("jose", telegram_user_id=1)
    finally:
        await api.aclose()


async def test_estructura_inesperada_lanza_error() -> None:
    def handler(_request: httpx.Request) -> httpx.Response:
        return httpx.Response(
            200,
            json={
                "success": True,
                "total": 1,
                "data": [{"id": 1}],
                "pagination": {"current_page": 1, "last_page": 1, "per_page": 5},
            },
        )

    api = make_api(handler)
    try:
        with pytest.raises(PersonasUnexpectedResponseError):
            await api.buscar("jose", telegram_user_id=1)
    finally:
        await api.aclose()


async def test_success_false_en_200_lanza_error() -> None:
    def handler(_request: httpx.Request) -> httpx.Response:
        return httpx.Response(
            200,
            json={"success": False, "message": "Algo salió mal."},
        )

    api = make_api(handler)
    try:
        with pytest.raises(PersonasAPIError):
            await api.buscar("jose", telegram_user_id=1)
    finally:
        await api.aclose()


async def test_timeout_lanza_timeout() -> None:
    def handler(request: httpx.Request) -> httpx.Response:
        raise httpx.ReadTimeout("timeout", request=request)

    api = make_api(handler, timeout=0.01)
    try:
        with pytest.raises(PersonasTimeoutError):
            await api.buscar("jose", telegram_user_id=1)
    finally:
        await api.aclose()


async def test_error_de_conexion() -> None:
    def handler(request: httpx.Request) -> httpx.Response:
        raise httpx.ConnectError("sin conexión", request=request)

    api = make_api(handler)
    try:
        with pytest.raises(APIConnectionError):
            await api.buscar("jose", telegram_user_id=1)
    finally:
        await api.aclose()
