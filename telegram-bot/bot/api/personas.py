"""Cliente asíncrono contra el endpoint de búsqueda de personas de Laravel."""

from __future__ import annotations

import hashlib
import hmac
import time
from collections.abc import Callable, Mapping
from dataclasses import dataclass
from typing import Any

import httpx

PER_PAGE = 5
SEARCH_PATH = "/telegram/personas/buscar"

JSON = Mapping[str, Any]


class PersonasAPIError(Exception):
    """Error controlado al comunicarse con la API de personas."""

    public_message = (
        "Ocurrió un error al procesar la consulta. Intenta nuevamente."
    )

    def __init__(self, message: str | None = None) -> None:
        super().__init__(message or self.public_message)


class PersonasAuthenticationError(PersonasAPIError):
    """El token del servicio no es válido o expiró (HTTP 401)."""

    public_message = (
        "El servicio de consultas no está autenticado correctamente. "
        "Avisa al administrador."
    )


class PersonasAuthorizationError(PersonasAPIError):
    """El usuario de Telegram no está autorizado (HTTP 403)."""

    public_message = (
        "No estás autorizado para consultar el directorio. "
        "Solicita acceso al administrador."
    )


class PersonasValidationError(PersonasAPIError):
    """La consulta no pasó la validación del backend (HTTP 422)."""

    public_message = "La consulta no es válida. Verifica el dato ingresado."

    def __init__(self, message: str | None, errors: Mapping[str, list[str]] | None = None) -> None:
        super().__init__(message)
        self.errors: dict[str, list[str]] = {
            str(key): [str(item) for item in values]
            for key, values in (errors or {}).items()
        }

    @property
    def first_error(self) -> str | None:
        for messages in self.errors.values():
            for message in messages:
                if message.strip():
                    return message.strip()
        return None


class PersonasRateLimitError(PersonasAPIError):
    """Se superó el límite de consultas (HTTP 429)."""

    public_message = "Demasiadas consultas. Espera unos segundos e intenta de nuevo."

    def __init__(self, message: str | None, retry_after: float | None = None) -> None:
        super().__init__(message)
        self.retry_after = retry_after


class PersonasServerError(PersonasAPIError):
    """El backend respondió con un error 5xx."""

    public_message = (
        "El servicio de consultas presentó un error interno. Intenta más tarde."
    )


class PersonasTimeoutError(PersonasAPIError):
    """La petición superó el tiempo máximo configurado."""

    public_message = (
        "El servicio de consultas no respondió a tiempo. Intenta nuevamente."
    )


class APIConnectionError(PersonasAPIError):
    """No fue posible establecer conexión con el backend."""

    public_message = (
        "No se pudo conectar con el servicio de consultas. "
        "Verifica que Laravel esté ejecutándose."
    )


class PersonasUnexpectedResponseError(PersonasAPIError):
    """La API devolvió un JSON con una estructura no esperada."""

    public_message = (
        "El servicio devolvió una respuesta inesperada. Intenta más tarde."
    )


@dataclass(frozen=True, slots=True)
class Persona:
    """Datos de una persona tal como los expone el backend."""

    id: int
    ci: str
    nombre: str
    edificio: str | None
    tipo: str
    puesto: str | None
    ci_complemento: str = ""
    fecha_nacimiento: str | None = None
    activo: bool = True
    created_at: str | None = None
    updated_at: str | None = None

    @classmethod
    def from_payload(cls, payload: JSON) -> "Persona":
        if not isinstance(payload, Mapping):
            raise PersonasUnexpectedResponseError(
                "La API devolvió una persona con formato inválido."
            )

        return cls(
            id=_required_int(payload, "id"),
            ci=_required_str(payload, "ci"),
            nombre=_required_str(payload, "nombre"),
            edificio=_optional_str(payload.get("edificio")),
            tipo=_required_str(payload, "tipo"),
            puesto=_optional_str(payload.get("puesto")),
            ci_complemento=_optional_str(payload.get("ci_complemento")) or "",
            fecha_nacimiento=_optional_str(payload.get("fecha_nacimiento")),
            activo=_optional_bool(payload.get("activo"), default=True),
            created_at=_optional_str(payload.get("created_at")),
            updated_at=_optional_str(payload.get("updated_at")),
        )


@dataclass(frozen=True, slots=True)
class SearchResponse:
    """Respuesta de búsqueda ya validada."""

    message: str
    total: int
    data: tuple[Persona, ...]
    current_page: int
    last_page: int
    per_page: int

    @classmethod
    def from_payload(cls, payload: JSON) -> "SearchResponse":
        if not isinstance(payload, Mapping):
            raise PersonasUnexpectedResponseError(
                "La API no devolvió un objeto JSON."
            )

        raw_data = payload.get("data", [])
        if not isinstance(raw_data, list):
            raise PersonasUnexpectedResponseError(
                "La API devolvió 'data' con un formato inválido."
            )

        pagination = payload.get("pagination")
        if not isinstance(pagination, Mapping):
            pagination = {}

        try:
            total = int(payload.get("total", 0))
            current_page = int(pagination.get("current_page", 1))
            last_page = int(pagination.get("last_page", 1))
            per_page = int(pagination.get("per_page", len(raw_data)))
        except (TypeError, ValueError) as exc:
            raise PersonasUnexpectedResponseError(
                "La API devolvió una paginación inválida."
            ) from exc

        return cls(
            message=str(payload.get("message") or ""),
            total=total,
            data=tuple(Persona.from_payload(item) for item in raw_data),
            current_page=current_page,
            last_page=last_page,
            per_page=per_page,
        )


class PersonasAPI:
    """Cliente reutilizable con autenticación Bearer y firma HMAC opcional."""

    def __init__(
        self,
        *,
        base_url: str,
        token: str,
        timeout: float = 15.0,
        signature_enabled: bool = False,
        webhook_secret: str = "",
        transport: httpx.AsyncBaseTransport | None = None,
        clock: Callable[[], float] = time.time,
    ) -> None:
        self._signature_enabled = signature_enabled
        self._webhook_secret = webhook_secret
        self._clock = clock
        self._search_url = f"{base_url.rstrip('/')}{SEARCH_PATH}"
        self._client = httpx.AsyncClient(
            timeout=httpx.Timeout(timeout),
            headers={
                "Authorization": f"Bearer {token}",
                "Accept": "application/json",
                "User-Agent": "personas-telegram-bot/1.0",
            },
            transport=transport,
        )

    async def buscar(
        self,
        query: str,
        telegram_user_id: int,
        page: int = 1,
    ) -> SearchResponse:
        """Consulta personas activas y traduce los errores HTTP a excepciones."""

        headers = {"X-Telegram-User-Id": str(telegram_user_id)}
        headers.update(self._signature_headers())

        params = {"q": query, "per_page": str(PER_PAGE)}
        if page > 1:
            params["page"] = str(page)

        try:
            response = await self._client.get(
                self._search_url,
                params=params,
                headers=headers,
            )
        except httpx.TimeoutException as exc:
            raise PersonasTimeoutError() from exc
        except httpx.RequestError as exc:
            raise APIConnectionError() from exc

        return self._parse_response(response)

    async def aclose(self) -> None:
        """Cierra el pool de conexiones HTTP."""

        await self._client.aclose()

    async def __aenter__(self) -> "PersonasAPI":
        return self

    async def __aexit__(self, *_exc_info: object) -> None:
        await self.aclose()

    def _signature_headers(self) -> dict[str, str]:
        if not self._signature_enabled:
            return {}

        if self._webhook_secret == "":
            raise PersonasAPIError(
                "La firma HMAC está habilitada pero falta el secreto."
            )

        timestamp = str(int(self._clock()))
        # El middleware de Laravel firma "{timestamp}.{cuerpo crudo}". Un GET
        # no envía cuerpo, por lo que el mensaje firmado es "{timestamp}.".
        message = f"{timestamp}."
        signature = hmac.new(
            self._webhook_secret.encode("utf-8"),
            message.encode("utf-8"),
            hashlib.sha256,
        ).hexdigest()

        return {
            "X-Telegram-Timestamp": timestamp,
            "X-Telegram-Signature": signature,
        }

    def _parse_response(self, response: httpx.Response) -> SearchResponse:
        status = response.status_code

        if status == 200:
            payload = self._json_payload(response)
            if payload.get("success") is False:
                raise PersonasAPIError(str(payload.get("message") or ""))
            return SearchResponse.from_payload(payload)

        payload = self._json_payload(response, allow_empty=True)
        message = str(payload.get("message") or "") or None

        if status == 401:
            raise PersonasAuthenticationError(message)

        if status == 403:
            raise PersonasAuthorizationError(message)

        if status == 422:
            raise PersonasValidationError(message, _normalize_errors(payload))

        if status == 429:
            raise PersonasRateLimitError(message, _retry_after(response, payload))

        if 500 <= status < 600:
            raise PersonasServerError(message)

        raise PersonasAPIError(message)

    @staticmethod
    def _json_payload(
        response: httpx.Response,
        *,
        allow_empty: bool = False,
    ) -> JSON:
        try:
            payload = response.json()
        except ValueError as exc:
            if allow_empty:
                return {}
            raise PersonasUnexpectedResponseError(
                "La API devolvió una respuesta que no es JSON."
            ) from exc

        if not isinstance(payload, Mapping):
            if allow_empty:
                return {}
            raise PersonasUnexpectedResponseError(
                "La API no devolvió un objeto JSON."
            )

        return payload


def _required_int(payload: JSON, key: str) -> int:
    value = payload.get(key)
    if isinstance(value, bool) or value is None:
        raise PersonasUnexpectedResponseError(
            f"La API devolvió '{key}' inválido."
        )

    try:
        return int(value)
    except (TypeError, ValueError) as exc:
        raise PersonasUnexpectedResponseError(
            f"La API devolvió '{key}' inválido."
        ) from exc


def _required_str(payload: JSON, key: str) -> str:
    value = payload.get(key)
    if value is None or isinstance(value, (dict, list, bool)):
        raise PersonasUnexpectedResponseError(
            f"La API devolvió '{key}' inválido."
        )
    return str(value)


def _optional_str(value: Any) -> str | None:
    if value is None:
        return None
    if isinstance(value, (dict, list, bool)):
        raise PersonasUnexpectedResponseError(
            "La API devolvió un campo de texto inválido."
        )
    return str(value)


def _optional_bool(value: Any, *, default: bool) -> bool:
    if value is None:
        return default
    if isinstance(value, bool):
        return value
    if isinstance(value, int) and value in (0, 1):
        return bool(value)
    raise PersonasUnexpectedResponseError(
        "La API devolvió un campo booleano inválido."
    )


def _normalize_errors(payload: JSON) -> dict[str, list[str]]:
    raw_errors = payload.get("errors")
    if not isinstance(raw_errors, Mapping):
        return {}

    normalized: dict[str, list[str]] = {}
    for key, value in raw_errors.items():
        if isinstance(value, (list, tuple)):
            normalized[str(key)] = [str(item) for item in value]
        elif value is not None:
            normalized[str(key)] = [str(value)]

    return normalized


def _retry_after(response: httpx.Response, payload: JSON) -> float | None:
    raw: Any = payload.get("retry_after")
    if raw is None:
        raw = response.headers.get("Retry-After")

    if raw is None:
        return None

    try:
        return max(0.0, float(raw))
    except (TypeError, ValueError):
        return None
