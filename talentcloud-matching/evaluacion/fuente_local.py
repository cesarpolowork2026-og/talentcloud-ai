"""FuenteDeEvidencia sin red, solo para pruebas y para medir (calibrar.py, evaluar.py).

Llama en el mismo proceso a los casos de uso del microservicio de análisis (talentcloud-ai/src), con el embedder
que se le pase: el determinista en las pruebas y el modelo real al calibrar. Así las pruebas del matching no
necesitan levantar el otro servicio y la calibración usa exactamente lo que devolvería POST /cv/evidencias.
**No forma parte de la imagen**: el código de producción (src/) no importa talentcloud_ai.
"""

from collections.abc import Sequence
from datetime import date

from talentcloud_ai import casos_de_uso
from talentcloud_ai.contrato.evidencias import EvidenciasInput
from talentcloud_ai.embeddings.base import Embedder
from talentcloud_matching.contrato.comun import CvInput
from talentcloud_matching.contrato.evidencias import Evidencias
from talentcloud_matching.contrato.matching import RequisitoInput


class FuenteLocal:
    def __init__(self, hoy: date, embedder: Embedder) -> None:
        self._hoy = hoy
        self._embedder = embedder

    def evidencias(self, cv: CvInput, requisitos: Sequence[RequisitoInput]) -> Evidencias:
        entrada = EvidenciasInput.model_validate(
            {
                "version": 1,
                "cv": cv.model_dump(),
                "requisitos": [
                    {"id": r.id, "competencia": r.competencia, "sinonimos": r.sinonimos} for r in requisitos
                ],
            }
        )
        resultado = casos_de_uso.evidencias_de_requisitos(entrada, self._embedder, self._hoy)
        return Evidencias.model_validate(resultado.model_dump())

    def vectores(self, textos: Sequence[str]) -> list[list[float]]:
        return self._embedder.codificar(list(textos))

    def disponible(self) -> bool:
        return True
