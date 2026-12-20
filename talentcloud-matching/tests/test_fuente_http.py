"""Adaptador HTTP hacia el microservicio de análisis, con un transporte simulado (sin red)."""

from collections.abc import Callable
from typing import Any

import httpx
import pytest

from talentcloud_matching.api import peticion
from talentcloud_matching.contrato.comun import CvInput
from talentcloud_matching.contrato.matching import RequisitoInput
from talentcloud_matching.fuente import AnalisisNoDisponible
from talentcloud_matching.fuente_http import FuenteHttp
from talentcloud_matching.identidad import TokenDeIdentidad
from tests.conftest import configuracion

CV = CvInput(id=12, texto="Experiencia\nJava.")
REQUISITOS = [RequisitoInput.model_validate({"id": 5, "competencia": "Java", "tipo": "obligatorio", "peso": 3})]
EVIDENCIAS = {"version": 1, "modelo": "determinista-hashing", "dimensiones": 2, "menciones": [], "fragmentos": []}

Manejador = Callable[[httpx.Request], httpx.Response]


class Registro:
    """Transporte simulado que guarda cada petición recibida."""

    def __init__(self, *respuestas: httpx.Response | Exception) -> None:
        self.peticiones: list[httpx.Request] = []
        self._respuestas = list(respuestas)

    def __call__(self, request: httpx.Request) -> httpx.Response:
        self.peticiones.append(request)
        respuesta = self._respuestas.pop(0) if len(self._respuestas) > 1 else self._respuestas[0]
        if isinstance(respuesta, Exception):
            raise respuesta
        return respuesta


def fuente(registro: Manejador, **cambios: Any) -> FuenteHttp:
    return FuenteHttp(configuracion(**cambios), transporte=httpx.MockTransport(registro))


def test_pide_las_evidencias_con_su_clave_y_el_identificador_de_peticion() -> None:
    registro = Registro(httpx.Response(200, json=EVIDENCIAS))
    token = peticion.fijar("traza-7")
    try:
        evidencias = fuente(registro).evidencias(CV, REQUISITOS)
    finally:
        peticion.restablecer(token)

    enviada = registro.peticiones[0]
    assert evidencias.menciones == []
    assert enviada.url.path == "/cv/evidencias"
    assert enviada.headers["X-Api-Key"] == "clave-de-analisis"
    assert enviada.headers["X-Request-Id"] == "traza-7"
    assert enviada.read() == (
        b'{"version":1,"cv":{"id":12,"texto":"Experiencia\\nJava."},'
        b'"requisitos":[{"id":5,"competencia":"Java","sinonimos":[]}]}'
    )


def test_pide_los_vectores_en_el_mismo_orden() -> None:
    lote = {"version": 1, "modelo": "determinista-hashing", "dimensiones": 2, "vectores": [[1.0, 0.0], [0.0, 1.0]]}
    registro = Registro(httpx.Response(200, json=lote))

    assert fuente(registro).vectores(["a", "b"]) == [[1.0, 0.0], [0.0, 1.0]]
    assert registro.peticiones[0].url.path == "/embeddings"


def test_reintenta_una_vez_ante_un_error_del_servidor() -> None:
    registro = Registro(httpx.Response(502), httpx.Response(200, json=EVIDENCIAS))

    fuente(registro).evidencias(CV, REQUISITOS)

    assert len(registro.peticiones) == 2


@pytest.mark.parametrize(
    "respuestas",
    [
        (httpx.Response(500), httpx.Response(503)),
        (httpx.ConnectError("sin conexión"),),
        (httpx.ReadTimeout("tardó demasiado"),),
    ],
    ids=["dos errores 5xx", "sin conexión", "tiempo agotado"],
)
def test_sin_respuesta_tras_el_reintento_no_esta_disponible(respuestas: tuple[httpx.Response | Exception]) -> None:
    registro = Registro(*respuestas)

    with pytest.raises(AnalisisNoDisponible):
        fuente(registro).evidencias(CV, REQUISITOS)
    assert len(registro.peticiones) == 2


def test_no_reintenta_una_clave_rechazada() -> None:
    registro = Registro(httpx.Response(401, json={"detail": "Clave de API no válida."}))

    with pytest.raises(AnalisisNoDisponible, match="401"):
        fuente(registro).evidencias(CV, REQUISITOS)
    assert len(registro.peticiones) == 1


@pytest.mark.parametrize(
    "cuerpo",
    [
        {**EVIDENCIAS, "modelo": "otro-modelo"},
        {**EVIDENCIAS, "menciones": "no es una lista"},
        {**EVIDENCIAS, "version": 2},
    ],
    ids=["otro modelo", "fuera de contrato", "otra versión"],
)
def test_rechaza_respuestas_que_no_puede_usar(cuerpo: dict[str, object]) -> None:
    with pytest.raises(AnalisisNoDisponible):
        fuente(Registro(httpx.Response(200, json=cuerpo))).evidencias(CV, REQUISITOS)


def test_rechaza_un_lote_incompleto() -> None:
    lote = {"version": 1, "modelo": "determinista-hashing", "dimensiones": 2, "vectores": [[1.0, 0.0]]}

    with pytest.raises(AnalisisNoDisponible, match="incompleta"):
        fuente(Registro(httpx.Response(200, json=lote))).vectores(["a", "b"])


def test_rechaza_una_respuesta_que_no_es_json() -> None:
    with pytest.raises(AnalisisNoDisponible):
        fuente(Registro(httpx.Response(200, text="<html>"))).evidencias(CV, REQUISITOS)


def test_informa_si_el_servicio_de_analisis_responde() -> None:
    assert fuente(Registro(httpx.Response(200, json={"estado": "ok"}))).disponible()
    assert not fuente(Registro(httpx.Response(503))).disponible()
    assert not fuente(Registro(httpx.ConnectError("sin conexión"))).disponible()


TRAZA = "4bf92f3577b34da6a3ce929d0e0e4736"


def test_continua_la_traza_con_un_tramo_nuevo() -> None:
    registro = Registro(httpx.Response(200, json=EVIDENCIAS))
    token = peticion.fijar_traza(peticion.traza_desde_cabeceras(None, f"{TRAZA.upper()}/123;o=1"))
    try:
        fuente(registro).evidencias(CV, REQUISITOS)
    finally:
        peticion.restablecer_traza(token)

    assert registro.peticiones[0].headers["traceparent"].startswith(f"00-{TRAZA}-")


@pytest.mark.parametrize("valor", ["hola", f"00-{'0' * 32}-00f067aa0ba902b7-01", f"00-{TRAZA}-00f067aa0ba902b7-01; x"])
def test_ignora_una_traza_no_valida(valor: str) -> None:
    assert peticion.traza_desde_cabeceras(valor, None) is None


class Metadatos:
    def __init__(self) -> None:
        self.peticiones: list[httpx.Request] = []

    def __call__(self, request: httpx.Request) -> httpx.Response:
        self.peticiones.append(request)
        return httpx.Response(200, text="token-de-prueba")


def test_en_cloud_run_envia_el_token_de_identidad_y_lo_reutiliza() -> None:
    metadatos = Metadatos()
    registro = Registro(httpx.Response(200, json=EVIDENCIAS))
    adaptador = FuenteHttp(
        configuracion(analisis_url="https://analisis-abc-tl.a.run.app", autenticacion_iam=True),
        transporte=httpx.MockTransport(registro),
        identidad=TokenDeIdentidad(transporte=httpx.MockTransport(metadatos)),
    )

    adaptador.evidencias(CV, REQUISITOS)
    adaptador.evidencias(CV, REQUISITOS)

    assert registro.peticiones[0].headers["Authorization"] == "Bearer token-de-prueba"
    assert len(metadatos.peticiones) == 1
    assert metadatos.peticiones[0].headers["Metadata-Flavor"] == "Google"
    assert metadatos.peticiones[0].url.params["audience"] == "https://analisis-abc-tl.a.run.app"


@pytest.mark.parametrize(
    "url", ["http://analisis-abc-tl.a.run.app", "https://run.app.malicioso.com", "http://analisis.test"]
)
def test_nunca_envia_el_token_fuera_de_cloud_run(url: str) -> None:
    metadatos = Metadatos()
    registro = Registro(httpx.Response(200, json=EVIDENCIAS))
    FuenteHttp(
        configuracion(analisis_url=url, autenticacion_iam=True),
        transporte=httpx.MockTransport(registro),
        identidad=TokenDeIdentidad(transporte=httpx.MockTransport(metadatos)),
    ).evidencias(CV, REQUISITOS)

    assert "Authorization" not in registro.peticiones[0].headers
    assert metadatos.peticiones == []
