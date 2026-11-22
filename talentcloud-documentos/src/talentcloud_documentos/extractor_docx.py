"""Texto de un DOCX con python-docx: párrafos y tablas del cuerpo, en el orden del documento."""

import io
import zipfile

import docx
from docx.table import Table
from docx.text.paragraph import Paragraph

from talentcloud_documentos.deteccion import MENSAJE_DOCX_ILEGIBLE
from talentcloud_documentos.errores import ArchivoIlegible, ComprimidoSospechoso

# Los mismos topes que ExtractorDocx de Laravel. Un .docx es un ZIP: uno de 5 MB puede descomprimirse a gigabytes
# («bomba ZIP») y agotar la memoria. Un CV real queda muy por debajo.
MAX_BYTES_DESCOMPRIMIDOS = 50 * 1024 * 1024
MAX_ENTRADAS = 1000


def verificar_comprimido(datos: bytes) -> None:
    """Revisa el índice del ZIP antes de abrir el documento.

    Usa los tamaños declarados. No se pueden esquivar: zipfile no entrega más bytes de los declarados al
    descomprimir y falla con una entrada que mienta.
    """
    try:
        with zipfile.ZipFile(io.BytesIO(datos)) as comprimido:
            entradas = comprimido.infolist()
    except zipfile.BadZipFile as error:
        raise ArchivoIlegible(MENSAJE_DOCX_ILEGIBLE) from error
    if len(entradas) > MAX_ENTRADAS:
        raise ComprimidoSospechoso(
            "El documento de Word es demasiado complejo para leerlo. Guárdalo de nuevo como PDF o .docx simple."
        )
    if sum(entrada.file_size for entrada in entradas) > MAX_BYTES_DESCOMPRIMIDOS:
        raise ComprimidoSospechoso(
            "El documento de Word es demasiado grande para leerlo. Guárdalo de nuevo como PDF o .docx simple."
        )


def extraer_docx(datos: bytes) -> str:
    verificar_comprimido(datos)
    try:
        documento = docx.Document(io.BytesIO(datos))
        lineas = [
            bloque.text if isinstance(bloque, Paragraph) else _tabla(bloque)
            for bloque in documento.iter_inner_content()
        ]
    except Exception as error:  # python-docx y lxml lanzan varios tipos ante un archivo dañado
        raise ArchivoIlegible(MENSAJE_DOCX_ILEGIBLE) from error
    return "\n".join(lineas)


def _tabla(tabla: Table) -> str:
    """Una fila por línea y las celdas separadas por « | », como el lector de Laravel."""
    filas = []
    for fila in tabla.rows:
        celdas: list[str] = []
        vistas: set[int] = set()
        for celda in fila.cells:
            # python-docx repite una celda combinada por cada columna que abarca.
            if id(celda._tc) in vistas:
                continue
            vistas.add(id(celda._tc))
            celdas.append(" ".join(parrafo.text for parrafo in celda.paragraphs))
        filas.append(" | ".join(celdas))
    return "\n".join(filas)
