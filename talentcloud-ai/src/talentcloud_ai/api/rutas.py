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


class Error(BaseModel):
    detail: str


# Toda ruta protegida puede responder 401; el 422 (cuerpo fuera de contrato) lo documenta FastAPI.
_ERRORES: dict[int | str, dict[str, object]] = {
    401: {"model": Error, "description": "Falta la cabecera X-Api-Key o no es válida."},
}


publico = APIRouter()
protegido = APIRouter(dependencies=[Depends(verificar_api_key)])


@publico.get(
    "/health",
    summary="Estado del servicio y modelo cargado",
    description="Sin clave. Responde cuando el modelo ya está en memoria; lo usan Docker, Cloud Run y Laravel.",
    tags=["salud"],
)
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
    description=(
        "Recibe el texto del CV (ya extraído) y el catálogo de competencias. Devuelve lo que encontró, cada dato con "
        "el fragmento del CV que lo respalda, y los fragmentos con su embedding (sin encabezado ni datos personales). "
        "Laravel guarda la respuesta; el servicio no guarda nada."
    ),
    tags=["cv"],
    responses=_ERRORES,
)
def analizar_cv(entrada: AnalisisCvInput, embedder: EmbedderDep, hoy: HoyDep) -> AnalisisCv:
    return casos_de_uso.analizar_cv(entrada, embedder, hoy)


@protegido.post(
    "/cv/evidencias",
    summary="Busca en un CV los requisitos de una vacante (menciones y fragmentos con vector)",
    description=(
        "La usa el microservicio de matching: por cada requisito, si el CV lo nombra (y con cuántos años) y los "
        "fragmentos descriptivos del CV con su vector, para la similitud semántica."
    ),
    tags=["cv"],
    responses=_ERRORES,
)
def evidencias(entrada: EvidenciasInput, embedder: EmbedderDep, hoy: HoyDep) -> Evidencias:
    return casos_de_uso.evidencias_de_requisitos(entrada, embedder, hoy)


@protegido.post(
    "/requisitos/embeddings",
    summary="Genera los embeddings de los requisitos de una vacante",
    description="Un vector por requisito, con el mismo id. Laravel los guarda en pgvector.",
    tags=["embeddings"],
    responses=_ERRORES,
)
def embeddings_de_requisitos(entrada: EmbeddingsInput, embedder: EmbedderDep) -> EmbeddingsResultado:
    return casos_de_uso.generar_embeddings(entrada, embedder)


@protegido.post(
    "/embeddings",
    summary="Vectores de una lista de textos, en el mismo orden",
    description="La usa el microservicio de matching para las vistas de consulta de cada requisito.",
    tags=["embeddings"],
    responses=_ERRORES,
)
def embeddings(entrada: LoteDeTextos, embedder: EmbedderDep) -> LoteDeVectores:
    return casos_de_uso.codificar_lote(entrada, embedder)
