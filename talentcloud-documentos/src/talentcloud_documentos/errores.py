"""Motivos por los que se rechaza un documento. Cada uno sabe su código HTTP y su `codigo` del contrato.

Los mensajes son los mismos del lector local de Laravel (App/Services/Cvs/Extraccion).
"""

from typing import ClassVar, Literal

Codigo = Literal["demasiado_grande", "formato_no_admitido", "ilegible", "comprimido_sospechoso", "sin_archivo"]


class DocumentoRechazado(Exception):  # noqa: N818 - nombre del dominio
    estado: ClassVar[int]
    codigo: ClassVar[Codigo]

    def __init__(self, mensaje: str) -> None:
        super().__init__(mensaje)
        self.mensaje = mensaje


class ArchivoDemasiadoGrande(DocumentoRechazado):
    estado = 413
    codigo = "demasiado_grande"

    def __init__(self) -> None:
        super().__init__("El archivo supera el tamaño permitido.")


class FormatoNoAdmitido(DocumentoRechazado):
    estado = 415
    codigo = "formato_no_admitido"

    def __init__(self) -> None:
        super().__init__("Formato no admitido. Solo PDF o DOCX.")


class SinArchivo(DocumentoRechazado):
    estado = 422
    codigo = "sin_archivo"

    def __init__(self) -> None:
        super().__init__("Envía un solo archivo en el campo «archivo» (multipart/form-data).")


class ArchivoIlegible(DocumentoRechazado):
    """Dañado, cifrado o vacío."""

    estado = 422
    codigo = "ilegible"


class ComprimidoSospechoso(DocumentoRechazado):
    """Un DOCX que se descomprimiría a demasiado o que trae demasiadas entradas (posible bomba ZIP)."""

    estado = 422
    codigo = "comprimido_sospechoso"
