"""Texto de un PDF con pypdf. Un PDF escaneado (solo imagen) devuelve poco texto: eso lo decide Laravel."""

import io
import logging

from pypdf import PasswordType, PdfReader

from talentcloud_documentos.errores import ArchivoIlegible

MENSAJE = "No se pudo leer el PDF. Verifica que no esté dañado ni protegido con contraseña."

# Un CV real tiene pocas páginas. Sin tope, un PDF de 5 MB con cientos de páginas comprimidas (pypdf admite hasta
# 75 MB descomprimidos por flujo) ocuparía el servicio mucho tiempo. Se lee el texto de las primeras.
MAX_PAGINAS = 50

# pypdf avisa de cada irregularidad menor del archivo: no aporta y llenaría el registro.
logging.getLogger("pypdf").setLevel(logging.ERROR)


def extraer_pdf(datos: bytes) -> tuple[str, int]:
    """Texto de las primeras MAX_PAGINAS páginas (separadas por un salto de línea) y número total de páginas."""
    try:
        lector = PdfReader(io.BytesIO(datos), strict=False)
        # Muchos PDF se cifran solo para restringir permisos, con la contraseña de apertura vacía: esos se leen.
        if lector.is_encrypted and lector.decrypt("") == PasswordType.NOT_DECRYPTED:
            raise ArchivoIlegible(MENSAJE)
        total = len(lector.pages)
        paginas = [lector.pages[i].extract_text() or "" for i in range(min(total, MAX_PAGINAS))]
    except ArchivoIlegible:
        raise
    except Exception as error:  # pypdf lanza muchos tipos distintos ante un archivo dañado
        raise ArchivoIlegible(MENSAJE) from error
    return "\n".join(paginas), total
