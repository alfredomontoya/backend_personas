"""Modelos de resultado de una consulta vehicular RUAT."""

from __future__ import annotations

from dataclasses import dataclass, field


@dataclass(frozen=True, slots=True)
class RuatVehicleResult:
    """Datos extraídos de la pantalla de resultados del RUAT."""

    identificacion: dict[str, str] = field(default_factory=dict)
    vehiculo: dict[str, str] = field(default_factory=dict)
    propietario: dict[str, str] = field(default_factory=dict)
    observaciones: str | None = None
    source_url: str | None = None

    def is_empty(self) -> bool:
        """Indica si no se recuperó ningún par etiqueta/valor."""

        return not (self.identificacion or self.vehiculo or self.propietario)

    def sections(self) -> tuple[tuple[str, dict[str, str]], ...]:
        """Devuelve las secciones con datos, en el orden de la ficha."""

        return tuple(
            (title, data)
            for title, data in (
                ("Identificación", self.identificacion),
                ("Datos del vehículo", self.vehiculo),
                ("Propietario", self.propietario),
            )
            if data
        )
