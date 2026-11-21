"""Contratos versión 1 con Laravel y con el microservicio de matching: los ejemplos los validan ambos lados."""

from collections.abc import Callable

from fastapi.testclient import TestClient

CLAVES_ANALISIS_CV = {
    "version",
    "secciones",
    "competencias",
    "experiencia_total_anios",
    "cargos",
    "certificaciones",
    "fragmentos",
    "modelo_embeddings",
}


def test_el_analisis_de_cv_es_el_del_ejemplo(cliente: TestClient, ejemplo: Callable[[str], dict[str, object]]) -> None:
    respuesta = cliente.post("/cv/analizar", json=ejemplo("analisis_cv_input"))

    assert respuesta.status_code == 200
    assert set(respuesta.json()) == CLAVES_ANALISIS_CV
    assert respuesta.json() == ejemplo("analisis_cv")


def test_las_evidencias_son_las_del_ejemplo(cliente: TestClient, ejemplo: Callable[[str], dict[str, object]]) -> None:
    """Ejemplo compartido con talentcloud-matching (tests/test_contrato.py), que lo lee con su propio modelo."""
    respuesta = cliente.post("/cv/evidencias", json=ejemplo("evidencias_input"))

    assert respuesta.status_code == 200
    assert set(respuesta.json()) == {"version", "modelo", "dimensiones", "menciones", "fragmentos"}
    assert respuesta.json() == ejemplo("evidencias")
