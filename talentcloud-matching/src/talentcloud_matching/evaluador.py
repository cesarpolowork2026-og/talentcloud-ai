"""Evaluación de una postulación, requisito por requisito, con evidencia y motivo.

Combina la coincidencia exacta (competencia o sinónimo, años acreditados, menciones dudosas) con la
similitud semántica del fragmento más parecido cuando el CV no nombra la competencia. Lo que dice el CV lo
lee el microservicio de análisis (FuenteDeEvidencia); aquí se califica y se explica. Sugiere: no decide ni
mueve la postulación.
"""

from collections.abc import Sequence
from dataclasses import dataclass

from talentcloud_matching.calificacion import CALIBRADOS, Calificacion, UmbralesSemanticos, calificar
from talentcloud_matching.contrato.evidencias import Mencion
from talentcloud_matching.contrato.matching import MatchInput, MatchResult, RequisitoInput, RequisitoMatch
from talentcloud_matching.explicabilidad.motivos import motivo
from talentcloud_matching.explicabilidad.resumen import resumir
from talentcloud_matching.fuente import FuenteDeEvidencia
from talentcloud_matching.semantica import EvidenciaSemantica, mas_parecidos


def puntaje_global(requisitos: Sequence[RequisitoInput], resultados: Sequence[RequisitoMatch]) -> float:
    """Promedio de los porcentajes ponderado por el peso de cada requisito."""
    peso_total = sum(r.peso for r in requisitos)
    if peso_total == 0:
        return 0.0
    suma = sum(r.peso * m.porcentaje for r, m in zip(requisitos, resultados, strict=True))
    return round(suma / peso_total, 2)


@dataclass(frozen=True)
class Diagnostico:
    """Todo lo que se sabe de un requisito: evidencia exacta, evidencia semántica y la calificación resultante."""

    requisito: RequisitoInput
    exacta: Mencion | None
    semantica: EvidenciaSemantica | None
    calificacion: Calificacion


class EvaluadorDeMatching:
    def __init__(self, fuente: FuenteDeEvidencia) -> None:
        self._fuente = fuente

    def evaluar(self, entrada: MatchInput) -> MatchResult:
        resultados = [
            RequisitoMatch(
                requisito_id=d.requisito.id,
                competencia=d.requisito.competencia,
                porcentaje=d.calificacion.porcentaje,
                nivel=d.calificacion.nivel,
                evidencia=d.calificacion.evidencia,
                motivo=motivo(d.calificacion, d.requisito, d.exacta),
            )
            for d in self.diagnosticar(entrada)
        ]

        return MatchResult(
            score=puntaje_global(entrada.requisitos, resultados),
            resumen=resumir(entrada.requisitos, resultados),
            requisitos=resultados,
        )

    def diagnosticar(
        self, entrada: MatchInput, umbrales_semanticos: UmbralesSemanticos = CALIBRADOS
    ) -> list[Diagnostico]:
        """Evidencia y calificación de cada requisito (la calibración prueba otros umbrales con esto)."""
        if not entrada.requisitos:
            return []

        evidencias = self._fuente.evidencias(entrada.cv, entrada.requisitos)
        exactas = {m.requisito_id: m for m in evidencias.menciones}
        # Los vectores de los requisitos solo se piden si alguno no tiene mención literal.
        sin_mencion = [r for r in entrada.requisitos if r.id not in exactas]
        semanticas = mas_parecidos(sin_mencion, evidencias.fragmentos, self._fuente.vectores)

        return [
            Diagnostico(
                requisito=r,
                exacta=exactas.get(r.id),
                semantica=semanticas.get(r.id),
                calificacion=calificar(r, exactas.get(r.id), semanticas.get(r.id), umbrales_semanticos),
            )
            for r in entrada.requisitos
        ]
