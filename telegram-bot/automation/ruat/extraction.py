"""Extracción robusta de datos desde el HTML de resultados del RUAT."""

from __future__ import annotations

import unicodedata
from dataclasses import dataclass
from html.parser import HTMLParser

from automation.ruat.config import DEFAULT_RESULT_HEADING
from automation.ruat.models import RuatVehicleResult

_SECTION_ALIASES: tuple[tuple[str, str], ...] = (
    ("identificacion", "identificacion"),
    ("datos vehiculo", "vehiculo"),
    ("datos del vehiculo", "vehiculo"),
    ("propietario", "propietario"),
)

_NO_RESULT_PHRASES = (
    "no se encontraron",
    "no se encontro",
    "no se encontró",
    "sin resultados",
    "no hay resultados",
    "no existe el vehiculo",
    "no existe el vehículo",
    "no registra datos",
)


@dataclass(frozen=True, slots=True)
class PageInspection:
    """Resumen de lo que contiene una página del RUAT."""

    has_result_header: bool
    no_results: bool
    login_required: bool
    has_password_input: bool
    result: RuatVehicleResult | None


def normalize_text(value: str | None) -> str:
    """Colapsa espacios y elimina acentos para comparar textos."""

    if not value:
        return ""

    decomposed = unicodedata.normalize("NFKD", value)
    without_accents = "".join(
        char for char in decomposed if not unicodedata.combining(char)
    )
    return " ".join(without_accents.split()).casefold()


def clean_text(value: str | None) -> str:
    """Colapsa espacios sin cambiar mayúsculas ni acentos."""

    return " ".join((value or "").split())


def section_key_for(title: str) -> str | None:
    normalized = normalize_text(title)
    for alias, key in _SECTION_ALIASES:
        if alias in normalized:
            return key
    return None


def inspect_page(
    html: str,
    *,
    source_url: str | None = None,
    result_heading: str = DEFAULT_RESULT_HEADING,
) -> PageInspection:
    """Inspecciona el HTML y devuelve el resultado o el estado detectado."""

    parser = _RuatParser()
    parser.feed(html or "")
    parser.close()

    normalized_url = normalize_text(source_url)
    login_required = parser.has_password_input or any(
        fragment in normalized_url
        for fragment in ("autentificacion", "login", "signin")
    )

    all_text = normalize_text(" ".join(parser.all_text))
    no_results = any(
        normalize_text(phrase) in all_text for phrase in _NO_RESULT_PHRASES
    )

    heading = normalize_text(result_heading)
    has_result_header = heading in normalize_text(parser.h1_text)

    result: RuatVehicleResult | None = None
    if has_result_header:
        result = RuatVehicleResult(
            identificacion=_pairs_from_rows(
                parser.section_rows.get("identificacion", [])
            ),
            vehiculo=_pairs_from_rows(parser.section_rows.get("vehiculo", [])),
            propietario=_pairs_from_rows(
                parser.section_rows.get("propietario", [])
            ),
            observaciones=parser.observaciones,
            source_url=source_url,
        )

    return PageInspection(
        has_result_header=has_result_header,
        no_results=no_results,
        login_required=login_required,
        has_password_input=parser.has_password_input,
        result=result,
    )


def extract_result(
    html: str,
    *,
    source_url: str | None = None,
    result_heading: str = DEFAULT_RESULT_HEADING,
) -> RuatVehicleResult | None:
    """Atajo para obtener solo el resultado de una página."""

    return inspect_page(
        html,
        source_url=source_url,
        result_heading=result_heading,
    ).result


class _RuatParser(HTMLParser):
    """Parser tolerante para las tablas de secciones del RUAT."""

    def __init__(self) -> None:
        super().__init__(convert_charrefs=True)
        self.all_text: list[str] = []
        self.section_rows: dict[str, list[list[tuple[str, str]]]] = {}
        self.h1_text = ""
        self.observaciones: str | None = None
        self.has_password_input = False

        self._skip_depth = 0
        self._h1_depth = 0
        self._h1_buffer: list[str] = []
        self._h3_depth = 0
        self._h3_buffer: list[str] = []
        self._pending_section: str | None = None
        self._table_depth = 0
        self._in_section_table = False
        self._section_key: str | None = None
        self._row: list[tuple[str, str]] | None = None
        self._cell_tag: str | None = None
        self._cell_buffer: list[str] = []
        self._obs_depth = 0
        self._obs_buffer: list[str] = []

    def handle_starttag(self, tag: str, attrs: list[tuple[str, str | None]]) -> None:
        tag = tag.casefold()

        if tag in {"script", "style", "noscript"}:
            self._skip_depth += 1
            return

        if self._skip_depth:
            return

        attributes = {name.casefold(): (value or "") for name, value in attrs}

        if tag == "input" and attributes.get("type", "").casefold() == "password":
            self.has_password_input = True

        if tag == "h1":
            self._h1_depth += 1
            if self._h1_depth == 1:
                self._h1_buffer = []
            return

        if tag == "h3":
            self._h3_depth += 1
            if self._h3_depth == 1:
                self._h3_buffer = []
            return

        if tag == "span" and "etiqueta" in attributes.get("class", "").casefold():
            self._obs_depth += 1
            if self._obs_depth == 1:
                self._obs_buffer = []
            return

        if tag == "table":
            if (
                self._table_depth == 0
                and self._pending_section is not None
                and not self._in_section_table
            ):
                self._section_key = self._pending_section
                self._pending_section = None
                self._in_section_table = True
                self.section_rows.setdefault(self._section_key, [])
            self._table_depth += 1
            return

        if self._in_section_table and self._table_depth == 1:
            if tag == "tr":
                self._row = []
                return

            if tag in {"th", "td"} and self._row is not None:
                self._cell_tag = tag
                self._cell_buffer = []

    def handle_endtag(self, tag: str) -> None:
        tag = tag.casefold()

        if tag in {"script", "style", "noscript"}:
            if self._skip_depth:
                self._skip_depth -= 1
            return

        if self._skip_depth:
            return

        if tag == "h1":
            if self._h1_depth:
                self._h1_depth -= 1
            if self._h1_depth == 0:
                self.h1_text = clean_text(" ".join(self._h1_buffer))
            return

        if tag == "h3":
            if self._h3_depth:
                self._h3_depth -= 1
            if self._h3_depth == 0:
                self._pending_section = section_key_for(
                    " ".join(self._h3_buffer)
                )
            return

        if tag == "span" and self._obs_depth:
            self._obs_depth -= 1
            if self._obs_depth == 0:
                text = clean_text(" ".join(self._obs_buffer))
                self.observaciones = text or None
            return

        if self._in_section_table and self._table_depth == 1:
            if tag in {"th", "td"} and self._cell_tag:
                if self._row is not None:
                    self._row.append(
                        (self._cell_tag, clean_text(" ".join(self._cell_buffer)))
                    )
                self._cell_tag = None
                self._cell_buffer = []
                return

            if tag == "tr" and self._row is not None:
                if self._row:
                    self.section_rows.setdefault(self._section_key or "", []).append(
                        self._row
                    )
                self._row = None
                return

        if tag == "table":
            if self._table_depth:
                self._table_depth -= 1
            if self._table_depth == 0 and self._in_section_table:
                self._in_section_table = False
                self._section_key = None
                self._row = None
                self._cell_tag = None
                self._cell_buffer = []

    def handle_data(self, data: str) -> None:
        if self._skip_depth:
            return

        self.all_text.append(data)

        if self._h1_depth:
            self._h1_buffer.append(data)
        if self._h3_depth:
            self._h3_buffer.append(data)
        if self._obs_depth:
            self._obs_buffer.append(data)
        if self._cell_tag:
            self._cell_buffer.append(data)


def _pairs_from_rows(
    rows: list[list[tuple[str, str]]],
) -> dict[str, str]:
    pairs: dict[str, str] = {}

    for row in rows:
        if len(row) < 2:
            continue

        found_header_pair = False
        for index in range(len(row) - 1):
            cell_tag, cell_text = row[index]
            next_tag, next_text = row[index + 1]
            if cell_tag == "th" and next_tag == "td":
                if cell_text:
                    pairs[cell_text] = next_text
                found_header_pair = True

        if not found_header_pair and len(row) == 2:
            first_tag, first_text = row[0]
            second_tag, second_text = row[1]
            if (
                first_tag == "td"
                and second_tag == "td"
                and first_text
                and second_text
            ):
                pairs[first_text] = second_text

    return pairs
