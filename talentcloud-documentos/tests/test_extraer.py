import hashlib
import io
import logging

import docx
import pytest
from fastapi.testclient import TestClient

from talentcloud_documentos.extractor_pdf import MAX_PAGINAS
from tests.conftest import docx_de_prueba, pdf_cifrado, pdf_de_prueba, subir

TIPO_DOCX = "application/vnd.openxmlformats-officedocument.wordprocessingml.document"


def test_extrae_el_texto_de_un_pdf(cliente: TestClient) -> None:
    datos = pdf_de_prueba("Marco Díaz\nDesarrollador backend", "Experiencia: Spring Boot y PostgreSQL")

    respuesta = subir(cliente, datos)

    assert respuesta.status_code == 200
    cuerpo = respuesta.json()
    assert cuerpo["version"] == 1
    assert cuerpo["formato"] == "pdf"
    assert cuerpo["paginas"] == 2
    assert "Marco Díaz" in cuerpo["texto"]
    assert "Desarrollador backend" in cuerpo["texto"]
    assert "Spring Boot y PostgreSQL" in cuerpo["texto"]
    assert cuerpo["caracteres"] == len(cuerpo["texto"])
    assert cuerpo["sha256"] == hashlib.sha256(datos).hexdigest()


def test_extrae_el_texto_de_un_docx_con_tablas_en_orden(cliente: TestClient) -> None:
    datos = docx_de_prueba(
        ["Lucía Muñoz", "Analista de datos"],
        tabla=[["Herramienta", "Años"], ["Power BI", "3"]],
    )

    respuesta = subir(cliente, datos, "cv.docx", TIPO_DOCX)

    assert respuesta.status_code == 200
    cuerpo = respuesta.json()
    assert cuerpo["formato"] == "docx"
    assert cuerpo["paginas"] is None
    assert cuerpo["texto"] == "Lucía Muñoz\nAnalista de datos\nHerramienta | Años\nPower BI | 3\nDespués de la tabla"
    assert cuerpo["sha256"] == hashlib.sha256(datos).hexdigest()


def test_una_celda_combinada_aparece_una_sola_vez(cliente: TestClient) -> None:
    documento = docx.Document()
    tabla = documento.add_table(rows=1, cols=3)
    combinada = tabla.cell(0, 0).merge(tabla.cell(0, 1))
    combinada.text = "Formación"
    tabla.cell(0, 2).text = "UNMSM"
    salida = io.BytesIO()
    documento.save(salida)

    respuesta = subir(cliente, salida.getvalue(), "cv.docx", TIPO_DOCX)

    assert respuesta.json()["texto"] == "Formación | UNMSM"


def test_conserva_tildes_enies_y_simbolos(cliente: TestClient) -> None:
    texto = "Ñandú, pingüino, acción: C# (avanzado) — ¿qué más?"

    pdf = subir(cliente, pdf_de_prueba(texto.replace("—", "-"))).json()["texto"]
    word = subir(cliente, docx_de_prueba([texto]), "cv.docx", TIPO_DOCX).json()["texto"]

    assert "Ñandú, pingüino, acción: C# (avanzado) - ¿qué más?" in pdf
    assert word == texto


@pytest.mark.parametrize(("nombre", "tipo"), [("foto.png", "image/png"), ("sin_extension", "application/octet-stream")])
def test_el_formato_se_decide_por_el_contenido_no_por_el_nombre(cliente: TestClient, nombre: str, tipo: str) -> None:
    respuesta = subir(cliente, pdf_de_prueba("Contenido real de un PDF"), nombre, tipo)

    assert respuesta.status_code == 200
    assert respuesta.json()["formato"] == "pdf"


def test_lee_un_pdf_cifrado_solo_para_restringir_permisos(cliente: TestClient) -> None:
    respuesta = subir(cliente, pdf_cifrado(""))

    assert respuesta.status_code == 200
    assert "Documento protegido de Marco Díaz" in respuesta.json()["texto"]


def test_un_pdf_sin_texto_devuelve_texto_vacio_y_laravel_decide(cliente: TestClient) -> None:
    respuesta = subir(cliente, pdf_de_prueba(""))

    assert respuesta.status_code == 200
    assert respuesta.json()["texto"].strip() == ""
    assert respuesta.json()["caracteres"] == len(respuesta.json()["texto"])


def test_el_registro_no_contiene_el_nombre_del_archivo_ni_el_texto(
    cliente: TestClient, caplog: pytest.LogCaptureFixture
) -> None:
    caplog.set_level(logging.INFO)

    respuesta = subir(cliente, pdf_de_prueba("Marco Díaz Quispe"), "CV_Marco_Diaz_Quispe.pdf")

    assert respuesta.status_code == 200
    assert "formato=pdf" in caplog.text
    assert "Quispe" not in caplog.text
    assert "Marco" not in caplog.text


def test_devuelve_y_registra_el_identificador_de_peticion(
    cliente: TestClient, caplog: pytest.LogCaptureFixture
) -> None:
    caplog.set_level(logging.INFO)

    respuesta = cliente.post(
        "/documentos/extraer",
        files={"archivo": ("cv.pdf", pdf_de_prueba("Texto"), "application/pdf")},
        headers={"X-Request-Id": "laravel-123"},
    )

    assert respuesta.headers["X-Request-Id"] == "laravel-123"
    assert all(
        getattr(r, "peticion", None) == "laravel-123" for r in caplog.records if r.name == "talentcloud_documentos"
    )


def test_genera_un_identificador_si_el_recibido_no_es_valido(cliente: TestClient) -> None:
    respuesta = cliente.post(
        "/documentos/extraer",
        files={"archivo": ("cv.pdf", pdf_de_prueba("Texto"), "application/pdf")},
        headers={"X-Request-Id": "no valido; con espacios"},
    )

    identificador = respuesta.headers["X-Request-Id"]
    assert identificador != "no valido; con espacios"
    assert len(identificador) == 36


def test_lee_solo_las_primeras_paginas_de_un_pdf_muy_largo(cliente: TestClient) -> None:
    paginas = [f"Pagina {i}" for i in range(1, MAX_PAGINAS + 6)]

    cuerpo = subir(cliente, pdf_de_prueba(*paginas)).json()

    assert cuerpo["paginas"] == MAX_PAGINAS + 5
    assert f"Pagina {MAX_PAGINAS}\n" in cuerpo["texto"] + "\n"
    assert f"Pagina {MAX_PAGINAS + 1}" not in cuerpo["texto"]
