"""Caso de uso: de los bytes del archivo a TextoExtraido. Todo en memoria; nada se escribe en disco."""

import hashlib

from talentcloud_documentos.contrato import TextoExtraido
from talentcloud_documentos.deteccion import detectar
from talentcloud_documentos.errores import ArchivoIlegible
from talentcloud_documentos.extractor_docx import extraer_docx
from talentcloud_documentos.extractor_pdf import extraer_pdf


def extraer_texto(datos: bytes) -> TextoExtraido:
    if not datos:
        raise ArchivoIlegible("El archivo está vacío.")
    formato = detectar(datos)
    paginas: int | None = None
    if formato == "pdf":
        texto, paginas = extraer_pdf(datos)
    else:
        texto = extraer_docx(datos)
    return TextoExtraido(
        formato=formato,
        texto=texto,
        caracteres=len(texto),
        paginas=paginas,
        sha256=hashlib.sha256(datos).hexdigest(),
    )
