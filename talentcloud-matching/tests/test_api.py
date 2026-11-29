import json
import logging
from collections.abc import Callable, Sequence

import httpx
import pytest
from fastapi.testclient import TestClient
from pydantic import SecretStr

from talentcloud_matching.contrato.comun import MAX_TEXTO_CV, CvInput
from talentcloud_matching.contrato.evidencias import Evidencias
from talentcloud_matching.contrato.matching import RequisitoInput
from talentcloud_matching.fuente import AnalisisNoDisponible
from talentcloud_matching.fuente_http import FuenteHttp
from talentcloud_matching.main import crear_app
from tests.conftest import API_KEY, configuracion, fuente_local


class FuenteCaida:
    """El microservicio de análisis no responde."""

    def evidencias(self, cv: CvInput, requisitos: Sequence[RequisitoInput]) -> Evidencias:
        raise AnalisisNoDisponible("sin respuesta")

    def vectores(self, textos: Sequence[str]) -> list[list[float]]:
        raise AnalisisNoDisponible("sin respuesta")

    def disponible(self) -> bool:
        return False


def cliente_con(fuente: object, **cambios: object) -> TestClient:
    app = crear_app(configuracion(api_key=SecretStr(API_KEY), **cambios), fuente)  # type: ignore[arg-type]
    return TestClient(app, headers={"X-Api-Key": API_KEY}, raise_server_exceptions=False)


# — Salud —


def test_informa_su_estado_sin_clave() -> None:
    with TestClient(crear_app(configuracion(), fuente_local())) as cliente:
        respuesta = cliente.get("/health")

    assert respuesta.status_code == 200
    assert respuesta.json() == {"estado": "ok", "version": "2.0.0", "analisis": "ok"}


def test_arranca_y_se_declara_degradado_sin_el_servicio_de_analisis() -> None:
    with cliente_con(FuenteCaida()) as cliente:
        respuesta = cliente.get("/health")

    assert respuesta.status_code == 200
    assert respuesta.json() == {"estado": "degradado", "version": "2.0.0", "analisis": "sin_respuesta"}


# — Evaluar —


def test_evalua_una_postulacion_como_el_servicio_unico(
    cliente: TestClient, ejemplo: Callable[[str], dict[str, object]]
) -> None:
    """Mismo resultado que el servicio único de la Unidad I (el ejemplo compartido con Laravel)."""
    respuesta = cliente.post("/matching/evaluar", json=ejemplo("match_input"))

    assert respuesta.status_code == 200
    assert respuesta.json() == ejemplo("match_result")


def test_exige_la_clave_de_api(cliente: TestClient, ejemplo: Callable[[str], dict[str, object]]) -> None:
    sin_clave = cliente.post("/matching/evaluar", json=ejemplo("match_input"), headers={"X-Api-Key": ""})
    clave_erronea = cliente.post("/matching/evaluar", json=ejemplo("match_input"), headers={"X-Api-Key": "otra"})

    assert sin_clave.status_code == 401
    assert clave_erronea.status_code == 401
    assert clave_erronea.json() == {"detail": "Clave de API no válida."}


def test_rechaza_cuerpos_fuera_de_contrato(cliente: TestClient, ejemplo: Callable[[str], dict[str, object]]) -> None:
    entrada = ejemplo("match_input")
    enorme = {**entrada, "cv": {"id": 1, "texto": "x" * (MAX_TEXTO_CV + 1)}}
    peso_invalido = {**entrada, "requisitos": [{"id": 1, "competencia": "Java", "tipo": "obligatorio", "peso": 9}]}

    assert cliente.post("/matching/evaluar", json={**entrada, "version": 2}).status_code == 422
    assert cliente.post("/matching/evaluar", json=enorme).status_code == 422
    assert cliente.post("/matching/evaluar", json=peso_invalido).status_code == 422


def test_responde_503_si_el_servicio_de_analisis_no_esta(ejemplo: Callable[[str], dict[str, object]]) -> None:
    with cliente_con(FuenteCaida()) as cliente:
        respuesta = cliente.post("/matching/evaluar", json=ejemplo("match_input"))

    assert respuesta.status_code == 503
    assert respuesta.json() == {"detail": "El servicio de análisis no está disponible."}


def test_no_filtra_detalles_de_errores_inesperados(ejemplo: Callable[[str], dict[str, object]]) -> None:
    class FuenteRota(FuenteCaida):
        def evidencias(self, cv: CvInput, requisitos: Sequence[RequisitoInput]) -> Evidencias:
            raise RuntimeError("detalle interno")

    with cliente_con(FuenteRota()) as cliente:
        respuesta = cliente.post("/matching/evaluar", json=ejemplo("match_input"))

    assert respuesta.status_code == 500
    assert respuesta.json() == {"detail": "Error interno del servicio."}


# — Comunicación con el microservicio de análisis —


def test_reenvia_el_identificador_de_peticion_al_servicio_de_analisis(
    ejemplo: Callable[[str], dict[str, object]], caplog: pytest.LogCaptureFixture
) -> None:
    """Una sola traza: el mismo X-Request-Id llega a /cv/evidencias y vuelve en la respuesta."""
    recibidas: list[httpx.Request] = []

    def analisis(request: httpx.Request) -> httpx.Response:
        recibidas.append(request)
        cuerpo = json.loads(request.read())
        menciones = [
            {"requisito_id": r["id"], "anios": 5.0, "evidencia": "…", "seccion": "experiencia", "dudosa": False}
            for r in cuerpo["requisitos"]
        ]
        evidencias = {"version": 1, "modelo": "determinista-hashing", "dimensiones": 384}
        return httpx.Response(200, json={**evidencias, "menciones": menciones, "fragmentos": []})

    caplog.set_level(logging.INFO, logger="talentcloud_matching")
    fuente = FuenteHttp(configuracion(), transporte=httpx.MockTransport(analisis))
    with cliente_con(fuente) as cliente:
        respuesta = cliente.post(
            "/matching/evaluar", json=ejemplo("match_input"), headers={"X-Request-Id": "traza-de-prueba"}
        )

    assert respuesta.status_code == 200
    assert respuesta.headers["X-Request-Id"] == "traza-de-prueba"
    assert [r.url.path for r in recibidas] == ["/cv/evidencias"]  # todos mencionados: no pide vectores
    assert recibidas[0].headers["X-Request-Id"] == "traza-de-prueba"
    linea = next(r for r in caplog.records if "/matching/evaluar" in r.getMessage())
    assert linea.peticion == "traza-de-prueba"  # type: ignore[attr-defined]


def test_el_registro_no_contiene_datos_del_cv_ni_de_la_vacante(
    cliente: TestClient, ejemplo: Callable[[str], dict[str, object]], caplog: pytest.LogCaptureFixture
) -> None:
    caplog.set_level(logging.DEBUG)
    entrada = ejemplo("match_input")

    respuesta = cliente.post("/matching/evaluar", json=entrada)

    assert respuesta.status_code == 200
    assert any("/matching/evaluar" in r.getMessage() for r in caplog.records)
    registro = "\n".join(r.getMessage() for r in caplog.records)
    for privado in ("Elena", "Ruiz", "elena.ruiz@correo.com", "Desarrolladora backend con 5"):
        assert privado in entrada["cv"]["texto"]  # type: ignore[index]
        assert privado not in registro, privado
    assert "Buscamos una persona" not in registro


# — Configuración —


def test_oculta_la_documentacion_en_produccion() -> None:
    configuracion_de_produccion = configuracion(entorno="production", api_key=SecretStr("clave"))
    with TestClient(crear_app(configuracion_de_produccion, fuente_local())) as cliente:
        assert cliente.get("/docs").status_code == 404
        assert cliente.get("/openapi.json").status_code == 404


def test_publica_la_documentacion_fuera_de_produccion(cliente: TestClient) -> None:
    especificacion = cliente.get("/openapi.json").json()

    assert set(especificacion["paths"]) == {"/health", "/matching/evaluar"}
    assert "503" in especificacion["paths"]["/matching/evaluar"]["post"]["responses"]


def test_no_arranca_en_produccion_sin_claves() -> None:
    with pytest.raises(RuntimeError, match="MATCHING_API_KEY es obligatoria"):
        crear_app(configuracion(entorno="production", api_key=None), fuente_local())
    with pytest.raises(RuntimeError, match="MATCHING_ANALISIS_API_KEY es obligatoria"):
        crear_app(configuracion(entorno="production", api_key=SecretStr("x"), analisis_api_key=None), fuente_local())
