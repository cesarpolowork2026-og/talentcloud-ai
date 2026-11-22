"""Texto de un PDF con pypdf. Un PDF escaneado (solo imagen) devuelve poco texto: eso lo decide Laravel."""

import io
import logging

from pypdf import PasswordType, PdfReader

from talentcloud_documentos.errores import ArchivoIlegible

MENSAJE = "No se pudo leer el PDF. Verifica que no esté dañado ni protegido con contraseña."

# pypdf avisa de cada irregularidad menor del archivo: no aporta y llenaría el registro.
logging.getLogger("pypdf").setLevel(logging.ERROR)


def extraer_pdf(datos: bytes) -> tuple[str, int]:
    """Texto de todas las páginas (separadas por un salto de línea) y número de páginas."""
    try:
        lector = PdfReader(io.BytesIO(datos), strict=False)
        # Muchos PDF se cifran solo para restringir permisos, con la contraseña de apertura vacía: esos se leen.
        if lector.is_encrypted and lector.decrypt("") == PasswordType.NOT_DECRYPTED:
            raise ArchivoIlegible(MENSAJE)
        paginas = [pagina.extract_text() or "" for pagina in lector.pages]
    except ArchivoIlegible:
        raise
    except Exception as error:  # pypdf lanza muchos tipos distintos ante un archivo dañado
        raise ArchivoIlegible(MENSAJE) from error
    return "\n".join(paginas), len(paginas)
