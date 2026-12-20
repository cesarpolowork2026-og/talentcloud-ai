"""Aplicación FastAPI. `uvicorn talentcloud_matching.main:app` o, en tests, `crear_app(settings, fuente)`."""

import logging
import time
from collections.abc import AsyncIterator, Awaitable, Callable
from contextlib import asynccontextmanager

from fastapi import FastAPI, Request, Response
from fastapi.responses import JSONResponse

from talentcloud_matching import __version__
from talentcloud_matching.api import peticion
from talentcloud_matching.api.rutas import protegido, publico
from talentcloud_matching.config import Settings, obtener_settings
from talentcloud_matching.fuente import AnalisisNoDisponible, FuenteDeEvidencia
from talentcloud_matching.fuente_http import FuenteHttp

logger = logging.getLogger("talentcloud_matching")


def crear_app(settings: Settings | None = None, fuente: FuenteDeEvidencia | None = None) -> FastAPI:
    settings = settings or obtener_settings()
    if settings.es_produccion and settings.api_key is None:
        raise RuntimeError("MATCHING_API_KEY es obligatoria en producción.")
    if settings.es_produccion and settings.analisis_api_key is None:
        raise RuntimeError("MATCHING_ANALISIS_API_KEY es obligatoria en producción.")
    peticion.instalar_en_registros()
    logging.basicConfig(
        level=settings.log_level, format="%(asctime)s %(levelname)s %(name)s [peticion=%(peticion)s] %(message)s"
    )

    @asynccontextmanager
    async def ciclo_de_vida(app: FastAPI) -> AsyncIterator[None]:
        # Arranca aunque el servicio de análisis esté caído: /health lo dirá ("degradado").
        app.state.settings = settings
        propia = FuenteHttp(settings) if fuente is None else None
        app.state.fuente = fuente or propia
        logger.info("Servicio listo (entorno=%s, análisis=%s)", settings.entorno, settings.analisis_url)
        yield
        if propia is not None:
            propia.cerrar()

    app = FastAPI(
        title="TalentCloud · microservicio de matching",
        summary="Califica cada requisito de una vacante frente a un CV, con evidencia y motivo. Sugiere; no decide.",
        description=(
            "Microservicio MS3 de TalentCloud AI. Sin estado ni base de datos: Laravel envía el CV y los requisitos y "
            "guarda el resultado. Para leer el CV llama al microservicio de análisis (MS2); si no responde, devuelve "
            "503 y Laravel usa el análisis básico. Las rutas protegidas exigen la cabecera `X-Api-Key`. Cada respuesta "
            "devuelve `X-Request-Id` (el recibido, o uno nuevo), que también se envía a MS2. Contrato versión 1."
        ),
        version=__version__,
        lifespan=ciclo_de_vida,
        docs_url=None if settings.es_produccion else "/docs",
        redoc_url=None,
        openapi_url=None if settings.es_produccion else "/openapi.json",
    )

    @app.middleware("http")
    async def registrar_peticion(request: Request, siguiente: Callable[[Request], Awaitable[Response]]) -> Response:
        # Solo metadatos: nunca se registra el cuerpo (contiene el texto del CV).
        token = peticion.fijar(peticion.desde_cabecera(request.headers.get(peticion.CABECERA)))
        token_traza = peticion.fijar_traza(
            peticion.traza_desde_cabeceras(
                request.headers.get("traceparent"), request.headers.get("X-Cloud-Trace-Context")
            )
        )
        inicio = time.perf_counter()
        try:
            respuesta = await siguiente(request)
            duracion = (time.perf_counter() - inicio) * 1000
            logger.info("%s %s -> %s (%.0f ms)", request.method, request.url.path, respuesta.status_code, duracion)
            respuesta.headers[peticion.CABECERA] = peticion.actual() or ""
            return respuesta
        finally:
            peticion.restablecer_traza(token_traza)
            peticion.restablecer(token)

    @app.exception_handler(AnalisisNoDisponible)
    async def analisis_no_disponible(request: Request, error: AnalisisNoDisponible) -> JSONResponse:
        logger.warning("Sin servicio de análisis: %s", error)
        return JSONResponse(status_code=503, content={"detail": "El servicio de análisis no está disponible."})

    @app.exception_handler(Exception)
    async def error_inesperado(request: Request, error: Exception) -> JSONResponse:
        logger.exception("Error no controlado en %s %s", request.method, request.url.path)
        return JSONResponse(status_code=500, content={"detail": "Error interno del servicio."})

    app.include_router(publico)
    app.include_router(protegido)
    return app


app = crear_app()
