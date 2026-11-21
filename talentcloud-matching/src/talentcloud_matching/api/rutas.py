"""Endpoints del servicio. La lógica vive en evaluador.py, calificacion.py y explicabilidad/."""

from typing import Literal

from fastapi import APIRouter, Depends
from pydantic import BaseModel

from talentcloud_matching import __version__
from talentcloud_matching.api.dependencias import FuenteDep, verificar_api_key
from talentcloud_matching.contrato.matching import MatchInput, MatchResult
from talentcloud_matching.evaluador import EvaluadorDeMatching


class Salud(BaseModel):
    # "degradado": el servicio responde, pero no puede calificar porque el de análisis no contesta.
    estado: Literal["ok", "degradado"]
    version: str
    analisis: Literal["ok", "sin_respuesta"]


class Error(BaseModel):
    detail: str


publico = APIRouter()
protegido = APIRouter(dependencies=[Depends(verificar_api_key)])


@publico.get("/health", summary="Estado del servicio y del microservicio de análisis", tags=["salud"])
def salud(fuente: FuenteDep) -> Salud:
    analisis_ok = fuente.disponible()
    return Salud(
        estado="ok" if analisis_ok else "degradado",
        version=__version__,
        analisis="ok" if analisis_ok else "sin_respuesta",
    )


@protegido.post(
    "/matching/evaluar",
    summary="Evalúa una postulación requisito por requisito, con evidencia y motivo",
    tags=["matching"],
    responses={
        401: {"model": Error, "description": "Falta la clave o no es válida."},
        503: {"model": Error, "description": "El microservicio de análisis no está disponible."},
    },
)
def evaluar_matching(entrada: MatchInput, fuente: FuenteDep) -> MatchResult:
    return EvaluadorDeMatching(fuente).evaluar(entrada)
