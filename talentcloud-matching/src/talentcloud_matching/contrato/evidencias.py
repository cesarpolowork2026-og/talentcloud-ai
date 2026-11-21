"""Lo que este servicio recibe del microservicio de análisis (talentcloud-ai, versión 1 de cada contrato).

`POST /cv/evidencias`: las menciones literales de cada requisito en el CV y, si alguno no se menciona, los
fragmentos descriptivos del CV con su vector. `POST /embeddings`: vectores de textos sueltos. Se leen con modelos
tolerantes (ignoran campos nuevos); el ejemplo compartido en talentcloud-ai/contrato/ejemplos los valida.
"""

from typing import Literal

from talentcloud_matching.contrato.comun import Entrada, SeccionCv


class Mencion(Entrada):
    """El CV nombra el requisito (o un sinónimo)."""

    requisito_id: int
    anios: float | None
    evidencia: str
    seccion: SeccionCv
    # Solo como interés o nivel básico ("Kubernetes (interés en aprender)").
    dudosa: bool


class FragmentoConVector(Entrada):
    texto: str
    seccion: SeccionCv
    dudosa: bool
    vector: list[float]


class Evidencias(Entrada):
    version: Literal[1]
    modelo: str
    dimensiones: int
    menciones: list[Mencion]
    fragmentos: list[FragmentoConVector]


class LoteDeVectores(Entrada):
    version: Literal[1]
    modelo: str
    dimensiones: int
    vectores: list[list[float]]
