"""El formato se decide por el contenido: el nombre del archivo y el tipo declarado no cuentan."""

import io
import zipfile

from talentcloud_documentos.contrato import Formato
from talentcloud_documentos.errores import ArchivoIlegible, FormatoNoAdmitido

# La especificación de PDF admite bytes previos a la cabecera, dentro del primer kilobyte.
_ZONA_DE_CABECERA_PDF = 1024
_FIRMA_ZIP = b"PK\x03\x04"
_PARTE_PRINCIPAL_DOCX = "word/document.xml"

MENSAJE_DOCX_ILEGIBLE = "No se pudo leer el documento de Word. Verifica que sea un .docx válido."


def detectar(datos: bytes) -> Formato:
    if b"%PDF-" in datos[:_ZONA_DE_CABECERA_PDF]:
        return "pdf"
    if datos.startswith(_FIRMA_ZIP):
        # Solo se lee el índice del ZIP: aquí no se descomprime nada.
        try:
            with zipfile.ZipFile(io.BytesIO(datos)) as comprimido:
                nombres = set(comprimido.namelist())
        except zipfile.BadZipFile as error:
            raise ArchivoIlegible(MENSAJE_DOCX_ILEGIBLE) from error
        if _PARTE_PRINCIPAL_DOCX in nombres:
            return "docx"
    # Imágenes, .doc antiguos, hojas de cálculo, otros ZIP…
    raise FormatoNoAdmitido
