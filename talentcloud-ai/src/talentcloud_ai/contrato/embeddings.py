"""Contrato de embeddings de requisitos (POST /requisitos/embeddings, versión 1)."""

from typing import Annotated, Literal

from pydantic import Field

from talentcloud_ai.contrato.comun import Entrada, Id, Salida

VERSION: Literal[1] = 1


class TextoParaEmbedding(Entrada):
    id: Id
    texto: Annotated[str, Field(min_length=1, max_length=2_000)]


class EmbeddingsInput(Entrada):
    version: Literal[1]
    textos: Annotated[list[TextoParaEmbedding], Field(min_length=1, max_length=500)]


class Embedding(Salida):
    id: int
    vector: list[float]


class EmbeddingsResultado(Salida):
    version: Literal[1] = VERSION
    modelo: str
    dimensiones: int
    embeddings: list[Embedding]


# — POST /embeddings (versión 1): vectores de textos sueltos, en el mismo orden. Lo usa el microservicio de matching. —

MAX_TEXTOS_POR_LOTE = 1_000
MAX_CARACTERES_POR_TEXTO = 8_000


class LoteDeTextos(Entrada):
    version: Literal[1]
    textos: Annotated[
        list[Annotated[str, Field(min_length=1, max_length=MAX_CARACTERES_POR_TEXTO)]],
        Field(min_length=1, max_length=MAX_TEXTOS_POR_LOTE),
    ]


class LoteDeVectores(Salida):
    version: Literal[1] = VERSION
    modelo: str
    dimensiones: int
    vectores: list[list[float]]
