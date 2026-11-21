import logging
import math
from collections.abc import Callable
from typing import Any

import pytest
from fastapi.testclient import TestClient

from talentcloud_ai.api.dependencias import hoy
from talentcloud_ai.contrato.comun import MAX_TEXTO_CV
from talentcloud_ai.contrato.embeddings import MAX_TEXTOS_POR_LOTE
from talentcloud_ai.embeddings.determinista import EmbedderDeterminista
from talentcloud_ai.main import crear_app
from tests.conftest import configuracion


def test_informa_su_estado_sin_clave() -> None:
    with TestClient(crear_app(configuracion())) as cliente:
        respuesta = cliente.get("/health")

    assert respuesta.status_code == 200
    assert respuesta.json()["estado"] == "ok"
    assert respuesta.json()["modelo_embeddings"] == "determinista-hashing"
    assert respuesta.json()["dimensiones_embeddings"] == 384


def test_exige_la_clave_de_api_en_los_endpoints_protegidos(cliente: TestClient) -> None:
    cv = {"id": 1, "texto": "Java"}
    cuerpos: dict[str, dict[str, object]] = {
        "/cv/analizar": {"version": 1, "cv": cv, "catalogo": []},
        "/cv/evidencias": {"version": 1, "cv": cv, "requisitos": [{"id": 1, "competencia": "Java"}]},
        "/requisitos/embeddings": {"version": 1, "textos": [{"id": 1, "texto": "Java"}]},
        "/embeddings": {"version": 1, "textos": ["Java"]},
    }
    for ruta, cuerpo in cuerpos.items():
        sin_clave = cliente.post(ruta, json=cuerpo, headers={"X-Api-Key": ""})
        clave_erronea = cliente.post(ruta, json=cuerpo, headers={"X-Api-Key": "otra"})

        assert sin_clave.status_code == 401, ruta
        assert clave_erronea.status_code == 401, ruta
        assert clave_erronea.json() == {"detail": "Clave de API no válida."}


def test_ya_no_evalua_el_matching(cliente: TestClient) -> None:
    # El matching es otro microservicio (talentcloud-matching).
    assert cliente.post("/matching/evaluar", json={}).status_code == 404


def test_rechaza_una_version_de_contrato_desconocida(cliente: TestClient) -> None:
    respuesta = cliente.post("/embeddings", json={"version": 2, "textos": ["Java"]})
    assert respuesta.status_code == 422


def test_rechaza_cuerpos_fuera_de_limites(cliente: TestClient) -> None:
    enorme = {"version": 1, "cv": {"id": 1, "texto": "x" * (MAX_TEXTO_CV + 1)}, "catalogo": []}
    assert cliente.post("/cv/analizar", json=enorme).status_code == 422


def test_analiza_un_cv(cliente: TestClient, cv: Callable[[str], str]) -> None:
    catalogo = [{"id": 7, "nombre": "Java", "sinonimos": []}, {"id": 8, "nombre": "Kubernetes", "sinonimos": ["k8s"]}]
    respuesta = cliente.post(
        "/cv/analizar", json={"version": 1, "cv": {"id": 3, "texto": cv("elena")}, "catalogo": catalogo}
    )

    assert respuesta.status_code == 200
    datos = respuesta.json()
    assert {c["competencia_id"]: c["dudosa"] for c in datos["competencias"]} == {7: False, 8: True}
    assert datos["cargos"][0]["organizacion"] == "Fintech Andina"
    assert all(f["seccion"] != "encabezado" for f in datos["fragmentos"])
    assert datos["modelo_embeddings"] == "determinista-hashing"
    assert all(len(f["embedding"]) == 384 for f in datos["fragmentos"])


def test_genera_embeddings_normalizados(cliente: TestClient) -> None:
    textos = [{"id": 1, "texto": "Java con Spring Boot"}, {"id": 2, "texto": "Kubernetes en producción"}]
    respuesta = cliente.post("/requisitos/embeddings", json={"version": 1, "textos": textos})

    assert respuesta.status_code == 200
    datos = respuesta.json()
    assert datos["dimensiones"] == 384
    assert [e["id"] for e in datos["embeddings"]] == [1, 2]
    for embedding in datos["embeddings"]:
        assert len(embedding["vector"]) == 384
        assert math.isclose(math.sqrt(sum(v * v for v in embedding["vector"])), 1.0)


def test_el_embedder_determinista_es_estable_y_distingue_textos() -> None:
    embedder = EmbedderDeterminista(16)
    a, b, c = embedder.codificar(["Java y Docker", "java y docker", "Figma"])

    assert a == b
    assert a != c
    assert embedder.codificar([""]) == [[0.0] * 16]


def test_oculta_la_documentacion_en_produccion() -> None:
    with TestClient(crear_app(configuracion(entorno="production", api_key="clave-de-prueba"))) as cliente:
        assert cliente.get("/docs").status_code == 404
        assert cliente.get("/openapi.json").status_code == 404


def test_no_filtra_detalles_de_errores_inesperados(
    cliente: TestClient, ejemplo: Callable[[str], dict[str, object]]
) -> None:
    def fallar() -> None:
        raise RuntimeError("detalle interno")

    cliente.app.dependency_overrides[hoy] = fallar  # type: ignore[attr-defined]
    respuesta = TestClient(cliente.app, raise_server_exceptions=False, headers={"X-Api-Key": "clave-de-prueba"}).post(
        "/cv/analizar", json=ejemplo("analisis_cv_input")
    )

    assert respuesta.status_code == 500
    assert respuesta.json() == {"detail": "Error interno del servicio."}


def test_no_arranca_en_produccion_sin_clave_de_api() -> None:
    with pytest.raises(RuntimeError, match="TALENTCLOUD_AI_API_KEY es obligatoria"):
        # api_key=None explícito: el .env local podría traer una clave.
        crear_app(configuracion(entorno="production", api_key=None))


def test_informa_la_version_del_servicio() -> None:
    with TestClient(crear_app(configuracion())) as cliente:
        assert cliente.get("/health").json()["version"] == "2.0.0"


# — Identificador de petición —


def test_devuelve_el_identificador_de_peticion_recibido(cliente: TestClient) -> None:
    respuesta = cliente.get("/health", headers={"X-Request-Id": "prueba-123"})
    assert respuesta.headers["X-Request-Id"] == "prueba-123"


def test_genera_un_identificador_si_no_llega_o_no_es_valido(cliente: TestClient) -> None:
    sin_cabecera = cliente.get("/health")
    invalido = cliente.get("/health", headers={"X-Request-Id": "con espacios"})

    for respuesta in (sin_cabecera, invalido):
        assert len(respuesta.headers["X-Request-Id"]) == 36  # UUID 4
    assert sin_cabecera.headers["X-Request-Id"] != invalido.headers["X-Request-Id"]


def test_registra_cada_peticion_con_su_identificador_y_sin_el_cuerpo(
    cliente: TestClient, cv: Callable[[str], str], caplog: pytest.LogCaptureFixture
) -> None:
    caplog.set_level(logging.INFO, logger="talentcloud_ai")
    texto = cv("elena")
    cliente.post(
        "/cv/evidencias",
        json={"version": 1, "cv": {"id": 1, "texto": texto}, "requisitos": [{"id": 1, "competencia": "Java"}]},
        headers={"X-Request-Id": "traza-1"},
    )

    linea = next(r for r in caplog.records if "/cv/evidencias" in r.getMessage())
    assert linea.peticion == "traza-1"  # type: ignore[attr-defined]
    assert "-> 200" in linea.getMessage()
    assert all(texto[:40] not in r.getMessage() for r in caplog.records)


# — POST /embeddings (lo usa el microservicio de matching) —


def test_codifica_un_lote_de_textos_en_el_mismo_orden(cliente: TestClient) -> None:
    textos = ["Java con Spring Boot", "Kubernetes en producción", "Java con Spring Boot"]
    respuesta = cliente.post("/embeddings", json={"version": 1, "textos": textos})

    assert respuesta.status_code == 200
    datos = respuesta.json()
    assert (datos["version"], datos["modelo"], datos["dimensiones"]) == (1, "determinista-hashing", 384)
    assert len(datos["vectores"]) == 3
    assert datos["vectores"][0] == datos["vectores"][2] != datos["vectores"][1]
    assert all(math.isclose(math.sqrt(sum(v * v for v in vector)), 1.0) for vector in datos["vectores"])


@pytest.mark.parametrize(
    "textos",
    [[], [""], ["x" * 8_001], ["Java"] * (MAX_TEXTOS_POR_LOTE + 1)],
    ids=["lista vacía", "texto vacío", "texto demasiado largo", "demasiados textos"],
)
def test_rechaza_lotes_fuera_de_limites(cliente: TestClient, textos: list[str]) -> None:
    assert cliente.post("/embeddings", json={"version": 1, "textos": textos}).status_code == 422


# — POST /cv/evidencias (lo usa el microservicio de matching) —


def evidencias(cliente: TestClient, texto: str, *requisitos: dict[str, object]) -> dict[str, Any]:
    respuesta = cliente.post(
        "/cv/evidencias", json={"version": 1, "cv": {"id": 1, "texto": texto}, "requisitos": list(requisitos)}
    )
    assert respuesta.status_code == 200, respuesta.text
    datos: dict[str, Any] = respuesta.json()
    return datos


def test_devuelve_las_menciones_con_anios_y_evidencia(cliente: TestClient, cv: Callable[[str], str]) -> None:
    datos = evidencias(
        cliente,
        cv("elena"),
        {"id": 1, "competencia": "Java"},
        {"id": 2, "competencia": "Kubernetes", "sinonimos": ["k8s"]},
    )

    menciones = {m["requisito_id"]: m for m in datos["menciones"]}
    assert menciones[1]["anios"] == 5.0
    assert "Java" in menciones[1]["evidencia"]
    assert (menciones[1]["dudosa"], menciones[2]["dudosa"]) == (False, True)
    # Todos los requisitos se mencionan: no se usa el modelo ni se envían fragmentos.
    assert datos["fragmentos"] == []


def test_sin_mencion_devuelve_fragmentos_descriptivos_con_vector(cliente: TestClient, cv: Callable[[str], str]) -> None:
    datos = evidencias(cliente, cv("elena"), {"id": 1, "competencia": "Orquestación de contenedores"})
    fragmentos = datos["fragmentos"]

    assert datos["menciones"] == []
    assert fragmentos
    assert all(len(f["vector"]) == 384 for f in fragmentos)
    assert all(f["seccion"] not in {"encabezado", "datos_personales", "educacion"} for f in fragmentos)
    assert "Elena" not in " ".join(f["texto"] for f in fragmentos)


def test_rechaza_evidencias_sin_requisitos(cliente: TestClient) -> None:
    cuerpo = {"version": 1, "cv": {"id": 1, "texto": "Java"}, "requisitos": []}
    assert cliente.post("/cv/evidencias", json=cuerpo).status_code == 422
