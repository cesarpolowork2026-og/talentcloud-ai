"""Endpoints del servicio: GET /health y POST /documentos/extraer."""

import logging
import secrets
import time
from typing import Annotated, Any

from fastapi import APIRouter, Depends, HTTPException, Request, Security, status
from fastapi.concurrency import run_in_threadpool
from fastapi.security import APIKeyHeader

from talentcloud_documentos import __version__
from talentcloud_documentos.config import Settings
from talentcloud_documentos.contrato import FORMATOS, ErrorDeClave, ErrorDeDocumento, Salud, TextoExtraido
from talentcloud_documentos.extraccion import extraer_texto
from talentcloud_documentos.recepcion import CAMPO, leer_archivo

logger = logging.getLogger("talentcloud_documentos")

_cabecera_api_key = APIKeyHeader(name="X-Api-Key", auto_error=False)


def obtener_settings_de_app(request: Request) -> Settings:
    settings: Settings = request.app.state.settings
    return settings


SettingsDep = Annotated[Settings, Depends(obtener_settings_de_app)]


def verificar_api_key(settings: SettingsDep, api_key: Annotated[str | None, Security(_cabecera_api_key)]) -> None:
    """Exige la cabecera X-Api-Key si el servicio tiene una clave configurada (comparación en tiempo constante).

    Se comprueba antes de leer el cuerpo: sin clave, el archivo ni se recibe.
    """
    esperada = settings.api_key.get_secret_value() if settings.api_key else None
    if esperada is None:
        return
    if api_key is None or not secrets.compare_digest(api_key.encode(), esperada.encode()):
        raise HTTPException(status.HTTP_401_UNAUTHORIZED, detail="Clave de API no válida.")


publico = APIRouter()
protegido = APIRouter(dependencies=[Depends(verificar_api_key)])

# El cuerpo se lee a mano (recepcion.py) para acotar su tamaño y no escribirlo en disco; esto lo documenta.
_CUERPO_MULTIPART: dict[str, Any] = {
    "requestBody": {
        "required": True,
        "content": {
            "multipart/form-data": {
                "schema": {
                    "type": "object",
                    "required": [CAMPO],
                    "properties": {CAMPO: {"type": "string", "format": "binary", "description": "CV en PDF o DOCX."}},
                }
            }
        },
    }
}


@publico.get(
    "/health",
    summary="Estado del servicio",
    description="Sin clave. Devuelve los formatos admitidos y el tamaño máximo en KB.",
    tags=["salud"],
)
def salud(settings: SettingsDep) -> Salud:
    return Salud(estado="ok", version=__version__, formatos=list(FORMATOS), max_kb=settings.max_kb)


@protegido.post(
    "/documentos/extraer",
    summary="Texto de un CV en PDF o DOCX (sin normalizar)",
    description=(
        "Cuerpo `multipart/form-data` con un único campo `archivo`. Devuelve el texto (Laravel lo normaliza), el "
        "formato detectado, las páginas (solo PDF; se leen como máximo 50) y el SHA-256 del archivo. La clave se "
        "comprueba antes de leer el cuerpo."
    ),
    tags=["documentos"],
    openapi_extra=_CUERPO_MULTIPART,
    responses={
        401: {"model": ErrorDeClave, "description": "Falta la cabecera X-Api-Key o no es válida."},
        413: {"model": ErrorDeDocumento, "description": "El archivo supera DOCUMENTOS_MAX_KB."},
        415: {"model": ErrorDeDocumento, "description": "No es PDF ni DOCX (se decide por el contenido)."},
        422: {"model": ErrorDeDocumento, "description": "Sin archivo; dañado, cifrado o vacío; posible bomba ZIP."},
    },
)
async def extraer(request: Request, settings: SettingsDep) -> TextoExtraido:
    datos = await leer_archivo(request, settings.max_bytes)
    inicio = time.perf_counter()
    # La extracción es CPU: fuera del bucle de eventos para que /health siga respondiendo.
    resultado = await run_in_threadpool(extraer_texto, datos)
    # Solo metadatos: nunca el nombre del archivo ni su texto.
    logger.info(
        "Extraído formato=%s bytes=%d caracteres=%d paginas=%s (%.0f ms)",
        resultado.formato,
        len(datos),
        resultado.caracteres,
        resultado.paginas if resultado.paginas is not None else "-",
        (time.perf_counter() - inicio) * 1000,
    )
    return resultado
