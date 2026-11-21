import json
from collections.abc import Callable, Iterator
from datetime import date
from pathlib import Path

import pytest
from fastapi.testclient import TestClient
from pydantic import SecretStr

from evaluacion.fuente_local import FuenteLocal
from talentcloud_ai.embeddings.determinista import EmbedderDeterminista
from talentcloud_matching.config import Settings
from talentcloud_matching.main import crear_app

RAIZ = Path(__file__).parents[1]
DATOS = Path(__file__).parent / "datos"
EJEMPLOS = RAIZ / "contrato" / "ejemplos"
# Ejemplos del contrato con el microservicio de análisis (los genera y valida su propio pytest).
EJEMPLOS_DE_ANALISIS = RAIZ.parent / "talentcloud-ai" / "contrato" / "ejemplos"
HOY = date(2026, 9, 23)
API_KEY = "clave-de-prueba"


def configuracion(**cambios: object) -> Settings:
    """Settings de test; api_key y analisis_api_key explícitas porque un .env local podría traerlas."""
    valores: dict[str, object] = {
        "entorno": "testing",
        "api_key": None,
        "analisis_url": "http://analisis.test",
        "analisis_api_key": SecretStr("clave-de-analisis"),
        "modelo_esperado": "determinista-hashing",
        **cambios,
    }
    return Settings.model_validate(valores)


def fuente_local() -> FuenteLocal:
    """El microservicio de análisis en el mismo proceso, con el embedder determinista."""
    return FuenteLocal(HOY, EmbedderDeterminista())


@pytest.fixture(scope="session")
def cv() -> Callable[[str], str]:
    """Texto de un CV de demostración."""

    def leer(nombre: str) -> str:
        return (DATOS / "cvs" / f"{nombre}.txt").read_text(encoding="utf-8")

    return leer


@pytest.fixture(scope="session")
def ejemplo() -> Callable[[str], dict[str, object]]:
    """Ejemplos de los contratos: los del matching (compartidos con Laravel) y los del análisis."""

    def leer(nombre: str) -> dict[str, object]:
        ruta = EJEMPLOS / f"{nombre}.json"
        if not ruta.exists():
            ruta = EJEMPLOS_DE_ANALISIS / f"{nombre}.json"
        datos: dict[str, object] = json.loads(ruta.read_text(encoding="utf-8"))
        return datos

    return leer


@pytest.fixture
def cliente() -> Iterator[TestClient]:
    app = crear_app(configuracion(api_key=SecretStr(API_KEY)), fuente_local())
    with TestClient(app, headers={"X-Api-Key": API_KEY}) as cliente:
        yield cliente
