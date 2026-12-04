"""Estado temporal de una lista de resultados por usuario."""

from __future__ import annotations

import secrets
import time
from dataclasses import dataclass, field
from typing import Any

from bot.api.personas import Persona, SearchResponse

SEARCH_STATE_KEY = "busqueda"
SEARCH_TTL_SECONDS = 15 * 60


@dataclass(slots=True)
class SearchState:
    """Resultados y paginación de la búsqueda activa de un usuario."""

    token: str
    owner_id: int
    query: str
    page: int
    total: int
    last_page: int
    per_page: int
    pages: dict[int, tuple[Persona, ...]] = field(default_factory=dict)
    expires_at: float = field(
        default_factory=lambda: time.time() + SEARCH_TTL_SECONDS
    )

    @classmethod
    def from_result(
        cls,
        *,
        owner_id: int,
        query: str,
        result: SearchResponse,
    ) -> "SearchState":
        state = cls(
            token=secrets.token_urlsafe(6),
            owner_id=owner_id,
            query=query,
            page=result.current_page,
            total=result.total,
            last_page=result.last_page,
            per_page=result.per_page,
        )
        state.add_page(result)
        return state

    def add_page(self, result: SearchResponse) -> None:
        self.page = result.current_page
        self.total = result.total
        self.last_page = result.last_page
        self.per_page = result.per_page
        self.pages[result.current_page] = result.data

    def has_page(self, page: int) -> bool:
        return page in self.pages

    def response_for(self, page: int) -> SearchResponse:
        return SearchResponse(
            message="",
            total=self.total,
            data=self.pages.get(page, ()),
            current_page=page,
            last_page=self.last_page,
            per_page=self.per_page,
        )

    def is_expired(self, now: float | None = None) -> bool:
        current = time.time() if now is None else now
        return current >= self.expires_at


def store_search(context: Any, state: SearchState) -> None:
    """Guarda la búsqueda activa en los datos del usuario."""

    if context.user_data is not None:
        context.user_data[SEARCH_STATE_KEY] = state


def resolve_search(
    context: Any,
    token: str,
    user_id: int,
) -> tuple[SearchState | None, str]:
    """Devuelve la búsqueda si el token, el dueño y la vigencia son válidos."""

    data = context.user_data or {}
    state = data.get(SEARCH_STATE_KEY)

    if not isinstance(state, SearchState) or state.token != token:
        return None, "missing"

    if state.owner_id != user_id:
        return None, "forbidden"

    if state.is_expired():
        data.pop(SEARCH_STATE_KEY, None)
        return None, "expired"

    return state, "ok"
