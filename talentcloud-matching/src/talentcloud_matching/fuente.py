"""Puerto hacia quien lee el CV: el microservicio de análisis en producción (fuente_http.FuenteHttp)."""

from collections.abc import Sequence
from typing import Protocol

from talentcloud_matching.contrato.comun import CvInput
from talentcloud_matching.contrato.evidencias import Evidencias
from talentcloud_matching.contrato.matching import RequisitoInput


class AnalisisNoDisponible(Exception):  # noqa: N818 - nombre del dominio, como en Laravel
    """El microservicio de análisis no respondió o respondió fuera de contrato: no se puede calificar."""


class FuenteDeEvidencia(Protocol):
    def evidencias(self, cv: CvInput, requisitos: Sequence[RequisitoInput]) -> Evidencias:
        """Menciones de cada requisito en el CV y, si alguno no se menciona, fragmentos con su vector."""
        ...

    def vectores(self, textos: Sequence[str]) -> list[list[float]]:
        """Vectores (norma 1) de los textos, en el mismo orden, con el mismo modelo que los fragmentos."""
        ...

    def disponible(self) -> bool:
        """Si responde ahora (para /health)."""
        ...
