"""Cliente con clave y documentos de prueba generados en memoria (sin archivos binarios en el repositorio)."""

import io
import zipfile
from collections.abc import Iterator, Sequence
from typing import Any

import docx
import pytest
from fastapi.testclient import TestClient
from pydantic import SecretStr
from pypdf import PdfReader, PdfWriter

from talentcloud_documentos.config import Settings
from talentcloud_documentos.main import crear_app

API_KEY = "clave-de-prueba"


def configuracion(**cambios: Any) -> Settings:
    valores: dict[str, Any] = {"entorno": "testing", "api_key": SecretStr(API_KEY), **cambios}
    return Settings(_env_file=None, **valores)  # type: ignore[call-arg]


def cliente_con(**cambios: Any) -> TestClient:
    return TestClient(crear_app(configuracion(**cambios)), headers={"X-Api-Key": API_KEY})


@pytest.fixture
def cliente() -> Iterator[TestClient]:
    with cliente_con() as c:
        yield c


def _escapar(texto: bytes) -> bytes:
    return texto.replace(b"\\", b"\\\\").replace(b"(", b"\\(").replace(b")", b"\\)")


def pdf_de_prueba(*paginas: str) -> bytes:
    """PDF mínimo con texto seleccionable (Helvetica, WinAnsi: admite tildes y eñes), una página por argumento."""
    objetos: list[bytes] = [
        b"<< /Type /Catalog /Pages 2 0 R >>",
        b"<< /Type /Pages /Kids [%s] /Count %d >>"
        % (b" ".join(b"%d 0 R" % (4 + 2 * i) for i in range(len(paginas))), len(paginas)),
        b"<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica /Encoding /WinAnsiEncoding >>",
    ]
    for i, texto in enumerate(paginas):
        lineas = [b"(" + _escapar(linea.encode("cp1252")) + b") Tj T*" for linea in texto.split("\n")]
        flujo = b"\n".join([b"BT /F1 12 Tf 14 TL 72 720 Td", *lineas, b"ET"])
        objetos.append(
            b"<< /Type /Page /Parent 2 0 R /MediaBox [0 0 612 792] "
            b"/Resources << /Font << /F1 3 0 R >> >> /Contents %d 0 R >>" % (5 + 2 * i)
        )
        objetos.append(b"<< /Length %d >>\nstream\n" % len(flujo) + flujo + b"\nendstream")

    salida = bytearray(b"%PDF-1.4\n%\xe2\xe3\xcf\xd3\n")
    posiciones = []
    for numero, objeto in enumerate(objetos, start=1):
        posiciones.append(len(salida))
        salida += b"%d 0 obj\n" % numero + objeto + b"\nendobj\n"
    inicio_xref = len(salida)
    salida += b"xref\n0 %d\n0000000000 65535 f \n" % (len(objetos) + 1)
    for posicion in posiciones:
        salida += b"%010d 00000 n \n" % posicion
    salida += b"trailer\n<< /Size %d /Root 1 0 R >>\nstartxref\n%d\n%%%%EOF\n" % (len(objetos) + 1, inicio_xref)
    return bytes(salida)


def pdf_cifrado(contrasena_de_apertura: str) -> bytes:
    """Cifrado con RC4 (pypdf no necesita dependencias extra). Con contraseña vacía, solo restringe permisos."""
    escritor = PdfWriter(clone_from=PdfReader(io.BytesIO(pdf_de_prueba("Documento protegido de Marco Díaz"))))
    escritor.encrypt(user_password=contrasena_de_apertura, owner_password="propietario", algorithm="RC4-128")
    salida = io.BytesIO()
    escritor.write(salida)
    return salida.getvalue()


def docx_de_prueba(parrafos: Sequence[str], tabla: Sequence[Sequence[str]] = ()) -> bytes:
    documento = docx.Document()
    for parrafo in parrafos:
        documento.add_paragraph(parrafo)
    if tabla:
        destino = documento.add_table(rows=len(tabla), cols=len(tabla[0]))
        for fila, valores in zip(destino.rows, tabla, strict=True):
            for celda, valor in zip(fila.cells, valores, strict=True):
                celda.text = valor
        documento.add_paragraph("Después de la tabla")
    salida = io.BytesIO()
    documento.save(salida)
    return salida.getvalue()


def zip_con(entradas: dict[str, bytes]) -> bytes:
    salida = io.BytesIO()
    with zipfile.ZipFile(salida, "w", compression=zipfile.ZIP_DEFLATED) as comprimido:
        for nombre, contenido in entradas.items():
            comprimido.writestr(nombre, contenido)
    return salida.getvalue()


def subir(cliente: TestClient, datos: bytes, nombre: str = "cv.pdf", tipo: str = "application/pdf") -> Any:
    return cliente.post("/documentos/extraer", files={"archivo": (nombre, datos, tipo)})
