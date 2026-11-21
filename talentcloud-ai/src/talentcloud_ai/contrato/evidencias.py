"""Contrato de POST /cv/evidencias (versión 1), que usa el microservicio de matching.

Busca en un CV los requisitos de una vacante y devuelve lo que el matching necesita para calificar, sin decidir
nada: las menciones literales de cada requisito (con años, evidencia y si son dudosas) y, si algún requisito no
se menciona, los fragmentos que describen lo que la persona hizo, con su vector, para compararlos por significado.
"""

from typing import Annotated, Literal

from pydantic import Field

from talentcloud_ai.contrato.comun import MAX_NOMBRE, CvInput, Entrada, Id, Nombre, Salida, SeccionCv

VERSION: Literal[1] = 1


class RequisitoABuscar(Entrada):
    id: Id
    competencia: Nombre
    sinonimos: Annotated[list[Annotated[str, Field(max_length=MAX_NOMBRE)]], Field(max_length=50, default_factory=list)]


class EvidenciasInput(Entrada):
    version: Literal[1]
    cv: CvInput
    requisitos: Annotated[list[RequisitoABuscar], Field(min_length=1, max_length=100)]


class Mencion(Salida):
    """El CV nombra el requisito (o un sinónimo)."""

    requisito_id: int
    anios: float | None
    evidencia: str
    seccion: SeccionCv
    # Solo como interés o nivel básico ("Kubernetes (interés en aprender)").
    dudosa: bool


class FragmentoConVector(Salida):
    """Fragmento que describe lo que la persona hizo (sin puestos, formación ni datos personales)."""

    texto: str
    seccion: SeccionCv
    dudosa: bool
    vector: list[float]


class Evidencias(Salida):
    version: Literal[1] = VERSION
    modelo: str
    dimensiones: int
    menciones: list[Mencion]
    # Vacío si todos los requisitos se mencionan literalmente: entonces no se usa el modelo.
    fragmentos: list[FragmentoConVector]
