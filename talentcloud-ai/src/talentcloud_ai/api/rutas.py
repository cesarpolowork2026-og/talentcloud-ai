"""Endpoints del servicio. La lógica vive en extraccion/ y embeddings/; aquí solo se orquesta."""

from fastapi import APIRouter, Depends
from pydantic import BaseModel

from talentcloud_ai import __version__, casos_de_uso
from talentcloud_ai.api.dependencias import EmbedderDep, HoyDep, verificar_api_key
from talentcloud_ai.contrato.cv import AnalisisCv, AnalisisCvInput
from talentcloud_ai.contrato.embeddings import EmbeddingsInput, EmbeddingsResultado, LoteDeTextos, LoteDeVectores
from talentcloud_ai.contrato.evidencias import Evidencias, EvidenciasInput


class Salud(BaseModel):
    estado: str
    version: str
    modelo_embeddings: str
    dimensiones_embeddings: int


publico = APIRouter()
protegido = APIRouter(dependencies=[Depends(verificar_api_key)])


@publico.get("/health", summary="Estado del servicio y modelo cargado", tags=["salud"])
def salud(embedder: EmbedderDep) -> Salud:
    return Salud(
        estado="ok",
        version=__version__,
        modelo_embeddings=embedder.modelo,
        dimensiones_embeddings=embedder.dimensiones,
    )


@protegido.post(
    "/cv/analizar",
    summary="Extrae secciones, competencias, experiencia y certificaciones de un CV",
    tags=["cv"],
)
def analizar_cv(entrada: AnalisisCvInput, embedder: EmbedderDep, hoy: HoyDep) -> AnalisisCv:
    return casos_de_uso.analizar_cv(entrada, embedder, hoy)


@protegido.post(
    "/cv/evidencias",
    summary="Busca en un CV los requisitos de una vacante (menciones y fragmentos con vector)",
    tags=["cv"],
)
def evidencias(entrada: EvidenciasInput, embedder: EmbedderDep, hoy: HoyDep) -> Evidencias:
    return casos_de_uso.evidencias_de_requisitos(entrada, embedder, hoy)


@protegido.post(
    "/requisitos/embeddings",
    summary="Genera los embeddings de los requisitos de una vacante",
    tags=["embeddings"],
)
def embeddings_de_requisitos(entrada: EmbeddingsInput, embedder: EmbedderDep) -> EmbeddingsResultado:
    return casos_de_uso.generar_embeddings(entrada, embedder)


@protegido.post("/embeddings", summary="Vectores de una lista de textos, en el mismo orden", tags=["embeddings"])
def embeddings(entrada: LoteDeTextos, embedder: EmbedderDep) -> LoteDeVectores:
    return casos_de_uso.codificar_lote(entrada, embedder)
