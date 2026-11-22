"""Modelos de la respuesta (contrato versión 1). Laravel los lee en HttpServicioDeDocumentos."""

from typing import Literal

from pydantic import BaseModel, Field

from talentcloud_documentos.errores import Codigo

Formato = Literal["pdf", "docx"]
FORMATOS: tuple[Formato, ...] = ("pdf", "docx")


class TextoExtraido(BaseModel):
    version: Literal[1] = 1
    formato: Formato
    # Sin normalizar: la normalización y el mínimo de caracteres siguen en Laravel (LectorDeCv), para que el
    # resultado sea el mismo si el texto viene de aquí o del lector local.
    texto: str
    caracteres: int = Field(ge=0)
    # Solo en PDF; null en DOCX (Word no guarda páginas).
    paginas: int | None = Field(default=None, ge=0)
    sha256: str = Field(pattern=r"^[0-9a-f]{64}$")


class Salud(BaseModel):
    estado: Literal["ok"]
    version: str
    formatos: list[Formato]
    max_kb: int


class ErrorDeDocumento(BaseModel):
    detail: str
    codigo: Codigo


class ErrorDeClave(BaseModel):
    detail: str
