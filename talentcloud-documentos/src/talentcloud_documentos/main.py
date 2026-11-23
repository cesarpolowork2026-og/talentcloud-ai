"""Aplicación FastAPI. `uvicorn talentcloud_documentos.main:app` o, en tests, `crear_app(settings)`."""

import logging
import time
from collections.abc import AsyncIterator, Awaitable, Callable
from contextlib import asynccontextmanager

from fastapi import FastAPI, Request, Response
from fastapi.responses import JSONResponse

from talentcloud_documentos import __version__, peticion
from talentcloud_documentos.config import Settings, obtener_settings
from talentcloud_documentos.errores import DocumentoRechazado
from talentcloud_documentos.rutas import protegido, publico

logger = logging.getLogger("talentcloud_documentos")


def crear_app(settings: Settings | None = None) -> FastAPI:
    settings = settings or obtener_settings()
    if settings.es_produccion and settings.api_key is None:
        raise RuntimeError("DOCUMENTOS_API_KEY es obligatoria en producción.")
    peticion.instalar_en_registros()
    logging.basicConfig(
        level=settings.log_level, format="%(asctime)s %(levelname)s %(name)s [peticion=%(peticion)s] %(message)s"
    )

    @asynccontextmanager
    async def ciclo_de_vida(app: FastAPI) -> AsyncIterator[None]:
        app.state.settings = settings
        logger.info("Servicio listo (entorno=%s, máximo=%d KB)", settings.entorno, settings.max_kb)
        yield

    app = FastAPI(
        title="TalentCloud · microservicio de documentos",
        summary="Recibe un CV en PDF o DOCX y devuelve su texto. No guarda nada.",
        description=(
            "Microservicio MS1 de TalentCloud AI. El formato se decide por el contenido, no por el nombre. El archivo "
            "se lee en memoria con un tope de tamaño y nunca se escribe en disco ni en los registros. Las rutas "
            "protegidas exigen la cabecera `X-Api-Key`. Cada respuesta devuelve `X-Request-Id` (el recibido, o uno "
            "nuevo). Los errores responden `{detail, codigo}` con un código estable que Laravel traduce a sus mensajes."
        ),
        version=__version__,
        lifespan=ciclo_de_vida,
        docs_url=None if settings.es_produccion else "/docs",
        redoc_url=None,
        openapi_url=None if settings.es_produccion else "/openapi.json",
    )

    @app.middleware("http")
    async def registrar_peticion(request: Request, siguiente: Callable[[Request], Awaitable[Response]]) -> Response:
        # Solo metadatos: nunca se registra el cuerpo (es el CV).
        token = peticion.fijar(peticion.desde_cabecera(request.headers.get(peticion.CABECERA)))
        inicio = time.perf_counter()
        try:
            respuesta = await siguiente(request)
            duracion = (time.perf_counter() - inicio) * 1000
            logger.info("%s %s -> %s (%.0f ms)", request.method, request.url.path, respuesta.status_code, duracion)
            respuesta.headers[peticion.CABECERA] = peticion.actual() or ""
            return respuesta
        finally:
            peticion.restablecer(token)

    @app.exception_handler(DocumentoRechazado)
    async def documento_rechazado(request: Request, error: DocumentoRechazado) -> JSONResponse:
        logger.info("Rechazado codigo=%s", error.codigo)
        return JSONResponse(status_code=error.estado, content={"detail": error.mensaje, "codigo": error.codigo})

    @app.exception_handler(Exception)
    async def error_inesperado(request: Request, error: Exception) -> JSONResponse:
        logger.exception("Error no controlado en %s %s", request.method, request.url.path)
        return JSONResponse(status_code=500, content={"detail": "Error interno del servicio."})

    app.include_router(publico)
    app.include_router(protegido)
    return app


app = crear_app()
