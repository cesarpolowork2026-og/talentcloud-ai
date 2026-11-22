from collections.abc import Iterator

import pytest
from fastapi.testclient import TestClient

from talentcloud_documentos.extractor_docx import MAX_BYTES_DESCOMPRIMIDOS, MAX_ENTRADAS
from talentcloud_documentos.main import crear_app
from tests.conftest import (
    API_KEY,
    cliente_con,
    configuracion,
    docx_de_prueba,
    pdf_cifrado,
    pdf_de_prueba,
    subir,
    zip_con,
)

PNG = b"\x89PNG\r\n\x1a\n" + b"\x00" * 200


def _error(respuesta: object, estado: int, codigo: str) -> None:
    assert respuesta.status_code == estado  # type: ignore[attr-defined]
    cuerpo = respuesta.json()  # type: ignore[attr-defined]
    assert cuerpo["codigo"] == codigo
    assert cuerpo["detail"]


# — 401 —


@pytest.mark.parametrize("cabeceras", [{}, {"X-Api-Key": "otra"}])
def test_sin_clave_o_con_otra_responde_401(cabeceras: dict[str, str]) -> None:
    with TestClient(crear_app(configuracion())) as cliente:
        respuesta = cliente.post(
            "/documentos/extraer", files={"archivo": ("cv.pdf", pdf_de_prueba("x"))}, headers=cabeceras
        )

    assert respuesta.status_code == 401
    assert respuesta.json() == {"detail": "Clave de API no válida."}


def test_en_produccion_no_arranca_sin_clave() -> None:
    with pytest.raises(RuntimeError, match="DOCUMENTOS_API_KEY"):
        crear_app(configuracion(entorno="production", api_key=None))


def test_en_produccion_no_publica_la_documentacion() -> None:
    with cliente_con(entorno="production") as cliente:
        assert cliente.get("/docs").status_code == 404
        assert cliente.get("/openapi.json").status_code == 404


# — 413 —


def test_un_archivo_de_6_mb_responde_413(cliente: TestClient) -> None:
    _error(subir(cliente, b"%PDF-1.4\n" + b"0" * (6 * 1024 * 1024)), 413, "demasiado_grande")


def test_respeta_el_maximo_configurado() -> None:
    with cliente_con(max_kb=1) as cliente:
        _error(subir(cliente, b"%PDF-1.4\n" + b"0" * 2048), 413, "demasiado_grande")


def test_rechaza_por_content_length_sin_leer_el_cuerpo(cliente: TestClient) -> None:
    respuesta = cliente.post(
        "/documentos/extraer",
        content=b"--x--",
        headers={"Content-Type": "multipart/form-data; boundary=x", "Content-Length": str(100 * 1024 * 1024)},
    )

    _error(respuesta, 413, "demasiado_grande")


def test_rechaza_mientras_lee_si_no_declara_el_tamano() -> None:
    def trozos() -> Iterator[bytes]:
        yield b'--x\r\nContent-Disposition: form-data; name="archivo"; filename="cv.pdf"\r\n\r\n'
        # Más que el máximo (1 KB) más el margen del multipart (64 KB).
        for _ in range(80):
            yield b"0" * 1024

    with cliente_con(max_kb=1) as cliente:
        respuesta = cliente.post(
            "/documentos/extraer", content=trozos(), headers={"Content-Type": "multipart/form-data; boundary=x"}
        )

    assert "content-length" not in {k.lower() for k in respuesta.request.headers}
    _error(respuesta, 413, "demasiado_grande")


# — 415 —


def test_una_imagen_responde_415_aunque_se_llame_pdf(cliente: TestClient) -> None:
    _error(subir(cliente, PNG, "cv.pdf", "application/pdf"), 415, "formato_no_admitido")


def test_un_zip_que_no_es_word_responde_415(cliente: TestClient) -> None:
    hoja = zip_con({"xl/workbook.xml": b"<workbook/>", "[Content_Types].xml": b"<Types/>"})

    _error(subir(cliente, hoja, "cv.docx"), 415, "formato_no_admitido")


def test_un_doc_antiguo_responde_415(cliente: TestClient) -> None:
    _error(subir(cliente, b"\xd0\xcf\x11\xe0\xa1\xb1\x1a\xe1" + b"\x00" * 100, "cv.doc"), 415, "formato_no_admitido")


# — 422 —


def test_sin_el_campo_archivo_responde_422(cliente: TestClient) -> None:
    respuesta = cliente.post("/documentos/extraer", files={"otro": ("cv.pdf", pdf_de_prueba("x"))})

    _error(respuesta, 422, "sin_archivo")


def test_un_campo_de_texto_en_vez_de_archivo_responde_422(cliente: TestClient) -> None:
    respuesta = cliente.post(
        "/documentos/extraer", data={"archivo": "texto"}, files={"otro": ("a.txt", b"a", "text/plain")}
    )

    _error(respuesta, 422, "sin_archivo")


def test_un_cuerpo_que_no_es_multipart_responde_422(cliente: TestClient) -> None:
    _error(cliente.post("/documentos/extraer", json={"archivo": "x"}), 422, "sin_archivo")


def test_mas_de_un_archivo_responde_422(cliente: TestClient) -> None:
    pdf = pdf_de_prueba("x")
    respuesta = cliente.post("/documentos/extraer", files=[("archivo", ("a.pdf", pdf)), ("archivo", ("b.pdf", pdf))])

    _error(respuesta, 422, "sin_archivo")


def test_un_archivo_vacio_responde_422(cliente: TestClient) -> None:
    _error(subir(cliente, b""), 422, "ilegible")


def test_un_pdf_danado_responde_422(cliente: TestClient) -> None:
    _error(subir(cliente, b"%PDF-1.7\nesto no es un PDF de verdad"), 422, "ilegible")


def test_un_pdf_con_contrasena_de_apertura_responde_422(cliente: TestClient) -> None:
    respuesta = subir(cliente, pdf_cifrado("secreta"))

    _error(respuesta, 422, "ilegible")
    assert "contraseña" in respuesta.json()["detail"]


def test_un_zip_danado_responde_422(cliente: TestClient) -> None:
    _error(subir(cliente, b"PK\x03\x04" + b"basura" * 50, "cv.docx"), 422, "ilegible")


def test_un_word_danado_responde_422(cliente: TestClient) -> None:
    roto = zip_con({"word/document.xml": b"<no es xml", "[Content_Types].xml": b"<Types/>"})

    _error(subir(cliente, roto, "cv.docx"), 422, "ilegible")


def test_una_bomba_zip_responde_422_sin_descomprimirla(cliente: TestClient) -> None:
    datos = docx_de_prueba(["Hola"])
    bomba = zip_con({"word/document.xml": b"<w/>", "relleno.bin": b"\x00" * (MAX_BYTES_DESCOMPRIMIDOS + 1)})

    assert len(bomba) < 1024 * 1024
    assert len(datos) > 0
    _error(subir(cliente, bomba, "cv.docx"), 422, "comprimido_sospechoso")


def test_mas_de_1000_entradas_responde_422(cliente: TestClient) -> None:
    entradas = {f"word/parte{i}.xml": b"<p/>" for i in range(MAX_ENTRADAS)}
    entradas["word/document.xml"] = b"<w/>"

    respuesta = subir(cliente, zip_con(entradas), "cv.docx")

    _error(respuesta, 422, "comprimido_sospechoso")
    assert "complejo" in respuesta.json()["detail"]


# — 500 —


def test_un_error_no_previsto_responde_500_sin_detalles(monkeypatch: pytest.MonkeyPatch) -> None:
    def fallar(datos: bytes) -> None:
        raise RuntimeError("detalle interno con texto del CV")

    monkeypatch.setattr("talentcloud_documentos.rutas.extraer_texto", fallar)
    with TestClient(
        crear_app(configuracion()), headers={"X-Api-Key": API_KEY}, raise_server_exceptions=False
    ) as cliente:
        respuesta = subir(cliente, pdf_de_prueba("x"))

    assert respuesta.status_code == 500
    assert respuesta.json() == {"detail": "Error interno del servicio."}
