"""Adaptador de FuenteDeEvidencia que llama al microservicio de análisis por HTTP.

Envía su clave (X-Api-Key), el identificador de la petición (X-Request-Id), la traza (`traceparent`) y, en Cloud
Run, un token de identidad de la cuenta de servicio (`identidad.py`). Espera como máximo
`analisis_timeout` segundos y reintenta una vez ante un fallo de conexión o un error 5xx. Cualquier otro
problema (4xx, respuesta fuera de contrato, otro modelo) es AnalisisNoDisponible: Laravel recibe un 503 y
usa su análisis básico.
"""

import logging
import uuid
from collections.abc import Sequence
from typing import Any, TypeVar

import httpx
from pydantic import ValidationError

from talentcloud_matching.api import peticion
from talentcloud_matching.config import Settings
from talentcloud_matching.contrato.comun import CvInput
from talentcloud_matching.contrato.evidencias import Evidencias, LoteDeVectores
from talentcloud_matching.contrato.matching import RequisitoInput
from talentcloud_matching.fuente import AnalisisNoDisponible
from talentcloud_matching.identidad import TokenDeIdentidad, audiencia

logger = logging.getLogger("talentcloud_matching.analisis")

INTENTOS = 2
# Menos que los 2 s con que Laravel consulta este /health: así puede responder «degradado» a tiempo.
TIEMPO_DE_SALUD = 1.0

Respuesta = TypeVar("Respuesta", Evidencias, LoteDeVectores)


class FuenteHttp:
    def __init__(
        self,
        settings: Settings,
        transporte: httpx.BaseTransport | None = None,
        identidad: TokenDeIdentidad | None = None,
    ) -> None:
        self._audiencia = audiencia(settings.analisis_url) if settings.autenticacion_iam else None
        self._identidad = identidad or TokenDeIdentidad() if self._audiencia is not None else None
        cabeceras = {"Accept": "application/json"}
        if settings.analisis_api_key is not None:
            cabeceras["X-Api-Key"] = settings.analisis_api_key.get_secret_value()
        self._modelo_esperado = settings.modelo_esperado
        self._cliente = httpx.Client(
            base_url=settings.analisis_url.rstrip("/"),
            headers=cabeceras,
            timeout=settings.analisis_timeout,
            transport=transporte,
        )

    def cerrar(self) -> None:
        self._cliente.close()
        if self._identidad is not None:
            self._identidad.cerrar()

    def _cabeceras(self) -> dict[str, str]:
        cabeceras = {peticion.CABECERA: peticion.actual() or str(uuid.uuid4())}
        traceparent = peticion.traceparent_saliente()
        if traceparent is not None:
            cabeceras["traceparent"] = traceparent
        if self._identidad is not None and self._audiencia is not None:
            token = self._identidad.para(self._audiencia)
            if token is not None:
                cabeceras["Authorization"] = f"Bearer {token}"
        return cabeceras

    def evidencias(self, cv: CvInput, requisitos: Sequence[RequisitoInput]) -> Evidencias:
        cuerpo = {
            "version": 1,
            "cv": cv.model_dump(mode="json"),
            "requisitos": [{"id": r.id, "competencia": r.competencia, "sinonimos": r.sinonimos} for r in requisitos],
        }
        evidencias = self._leer(Evidencias, self._post("/cv/evidencias", cuerpo), "/cv/evidencias")
        self._verificar_modelo(evidencias.modelo)
        return evidencias

    def vectores(self, textos: Sequence[str]) -> list[list[float]]:
        lote = self._leer(
            LoteDeVectores, self._post("/embeddings", {"version": 1, "textos": list(textos)}), "/embeddings"
        )
        self._verificar_modelo(lote.modelo)
        if len(lote.vectores) != len(textos):
            logger.error("/embeddings devolvió %d vectores para %d textos", len(lote.vectores), len(textos))
            raise AnalisisNoDisponible("Respuesta incompleta del servicio de análisis.")
        return lote.vectores

    def disponible(self) -> bool:
        try:
            return self._cliente.get("/health", timeout=TIEMPO_DE_SALUD, headers=self._cabeceras()).status_code == 200
        except httpx.HTTPError:
            return False

    def _post(self, ruta: str, cuerpo: dict[str, Any]) -> Any:
        cabeceras = self._cabeceras()
        for intento in range(1, INTENTOS + 1):
            try:
                respuesta = self._cliente.post(ruta, json=cuerpo, headers=cabeceras)
            except httpx.HTTPError as error:
                logger.warning("%s sin respuesta (intento %d de %d): %s", ruta, intento, INTENTOS, type(error).__name__)
                continue
            if respuesta.status_code >= 500:
                logger.warning("%s respondió %d (intento %d de %d)", ruta, respuesta.status_code, intento, INTENTOS)
                continue
            if respuesta.status_code != 200:
                # Clave incorrecta o cuerpo rechazado: reintentar no lo arregla.
                logger.error("%s respondió %d", ruta, respuesta.status_code)
                raise AnalisisNoDisponible(f"El servicio de análisis respondió {respuesta.status_code}.")
            try:
                return respuesta.json()
            except ValueError as error:
                logger.error("%s no devolvió JSON", ruta)
                raise AnalisisNoDisponible("Respuesta no válida del servicio de análisis.") from error
        raise AnalisisNoDisponible("El servicio de análisis no está disponible.")

    @staticmethod
    def _leer(modelo: type[Respuesta], datos: Any, ruta: str) -> Respuesta:
        try:
            return modelo.model_validate(datos)
        except ValidationError as error:
            logger.error("%s respondió fuera de contrato: %s", ruta, error.errors(include_input=False))
            raise AnalisisNoDisponible("Respuesta fuera de contrato del servicio de análisis.") from error

    def _verificar_modelo(self, modelo: str) -> None:
        if modelo != self._modelo_esperado:
            # Los umbrales están calibrados para un modelo: con otro, los porcentajes no significarían lo mismo.
            logger.error("El servicio de análisis usa el modelo %s; se esperaba %s", modelo, self._modelo_esperado)
            raise AnalisisNoDisponible("El servicio de análisis usa otro modelo.")
