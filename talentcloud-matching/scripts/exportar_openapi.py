"""Exporta la especificación OpenAPI del microservicio de matching, con ejemplos reales del contrato.

    uv run python scripts/exportar_openapi.py               # escribe los archivos
    uv run python scripts/exportar_openapi.py --comprobar   # falla si los archivos no están al día (CI)

Escribe `docs/api/matching.openapi.json` (raíz del repositorio) y su copia en `talentcloud/public/api/`, que es la que
sirve la página /api/docs de la aplicación. Los ejemplos salen de `contrato/ejemplos/` (los mismos que validan pytest
y Laravel).
"""

import json
import sys
from pathlib import Path
from typing import Any

from talentcloud_matching import __version__
from talentcloud_matching.config import Settings
from talentcloud_matching.main import crear_app

SERVICIO = Path(__file__).resolve().parents[1]
REPOSITORIO = SERVICIO.parent
DESTINOS = [
    REPOSITORIO / "docs" / "api" / "matching.openapi.json",
    REPOSITORIO / "talentcloud" / "public" / "api" / "matching.openapi.json",
]
EJEMPLOS = SERVICIO / "contrato" / "ejemplos"


def _ejemplo(nombre: str) -> Any:
    return json.loads((EJEMPLOS / f"{nombre}.json").read_text(encoding="utf-8"))


def especificacion() -> dict[str, Any]:
    app = crear_app(Settings(entorno="local"))
    spec = app.openapi()
    operacion = spec["paths"]["/matching/evaluar"]["post"]
    operacion["requestBody"]["content"]["application/json"]["example"] = _ejemplo("match_input")
    respuestas = operacion["responses"]
    respuestas["200"]["content"]["application/json"]["example"] = _ejemplo("match_result")
    respuestas["401"]["content"]["application/json"]["example"] = {"detail": "Clave de API no válida."}
    respuestas["503"]["content"]["application/json"]["example"] = {
        "detail": "El servicio de análisis no está disponible."
    }
    spec["paths"]["/health"]["get"]["responses"]["200"]["content"]["application/json"]["example"] = {
        "estado": "ok",
        "version": __version__,
        "analisis": "ok",
    }
    return spec


SERVIDORES = [
    {"url": "http://localhost:8002", "description": "Desarrollo (uvicorn, composer dev)"},
    {"url": "http://matching:8080", "description": "Red interna de Docker Compose (sin puerto publicado)"},
]


def _completar(spec: dict[str, Any]) -> dict[str, Any]:
    """Servidores y seguridad explícita: /health es público (security vacío); el resto exige X-Api-Key."""
    spec["servers"] = SERVIDORES
    spec["paths"]["/health"]["get"]["security"] = []
    return spec


def como_texto(spec: dict[str, Any]) -> str:
    return json.dumps(spec, ensure_ascii=False, indent=2) + "\n"


def main(argumentos: list[str]) -> int:
    texto = como_texto(_completar(especificacion()))
    if "--comprobar" in argumentos:
        desactualizados = [d for d in DESTINOS if not d.exists() or d.read_text(encoding="utf-8") != texto]
        for destino in desactualizados:
            print(f"Desactualizado: {destino.relative_to(REPOSITORIO)} (ejecuta scripts/exportar_openapi.py)")
        return 1 if desactualizados else 0
    for destino in DESTINOS:
        destino.parent.mkdir(parents=True, exist_ok=True)
        destino.write_text(texto, encoding="utf-8", newline="\n")
        print(f"Escrito {destino.relative_to(REPOSITORIO)}")
    return 0


if __name__ == "__main__":
    sys.exit(main(sys.argv[1:]))
