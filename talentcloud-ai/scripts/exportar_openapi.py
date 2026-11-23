"""Exporta la especificación OpenAPI del microservicio de análisis, con ejemplos reales del contrato.

    uv run python scripts/exportar_openapi.py               # escribe los archivos
    uv run python scripts/exportar_openapi.py --comprobar   # falla si los archivos no están al día (CI)

Escribe `docs/api/analisis.openapi.json` (raíz del repositorio) y su copia en `talentcloud/public/api/`, que es la que
sirve la página /api/docs de la aplicación. Los ejemplos salen de `contrato/ejemplos/` (los mismos que validan pytest
y Laravel); los vectores se abrevian a 3 valores para que el archivo se pueda leer.
"""

import json
import sys
from pathlib import Path
from typing import Any

from talentcloud_ai import __version__
from talentcloud_ai.config import Settings
from talentcloud_ai.main import crear_app

SERVICIO = Path(__file__).resolve().parents[1]
REPOSITORIO = SERVICIO.parent
DESTINOS = [
    REPOSITORIO / "docs" / "api" / "analisis.openapi.json",
    REPOSITORIO / "talentcloud" / "public" / "api" / "analisis.openapi.json",
]
EJEMPLOS = SERVICIO / "contrato" / "ejemplos"
VALORES_POR_VECTOR = 3

_TEXTOS = ["5 años de experiencia con Java y Spring Boot", "Inglés intermedio"]
_VECTOR = [0.0132, -0.0481, 0.0275]

# Ruta → (ejemplo de petición, ejemplo de respuesta 200): nombre de archivo de contrato/ejemplos o valor en línea.
EJEMPLOS_POR_RUTA: dict[str, tuple[str | dict[str, Any], str | dict[str, Any]]] = {
    "/cv/analizar": ("analisis_cv_input", "analisis_cv"),
    "/cv/evidencias": ("evidencias_input", "evidencias"),
    "/requisitos/embeddings": (
        {"version": 1, "textos": [{"id": 1, "texto": "Java (obligatorio, 3 años)"}]},
        {
            "version": 1,
            "modelo": "paraphrase-multilingual-MiniLM-L12-v2",
            "dimensiones": 384,
            "embeddings": [{"id": 1, "vector": _VECTOR}],
        },
    ),
    "/embeddings": (
        {"version": 1, "textos": _TEXTOS},
        {
            "version": 1,
            "modelo": "paraphrase-multilingual-MiniLM-L12-v2",
            "dimensiones": 384,
            "vectores": [_VECTOR, _VECTOR],
        },
    ),
}
EJEMPLO_SALUD = {
    "estado": "ok",
    "version": __version__,
    "modelo_embeddings": "paraphrase-multilingual-MiniLM-L12-v2",
    "dimensiones_embeddings": 384,
}


def _abreviar(valor: Any) -> Any:
    if isinstance(valor, list) and len(valor) > VALORES_POR_VECTOR and all(isinstance(x, float) for x in valor):
        return valor[:VALORES_POR_VECTOR]
    if isinstance(valor, list):
        return [_abreviar(x) for x in valor]
    if isinstance(valor, dict):
        return {k: _abreviar(v) for k, v in valor.items()}
    return valor


def _ejemplo(origen: str | dict[str, Any]) -> Any:
    if isinstance(origen, str):
        origen = json.loads((EJEMPLOS / f"{origen}.json").read_text(encoding="utf-8"))
    return _abreviar(origen)


def especificacion() -> dict[str, Any]:
    app = crear_app(Settings(entorno="local", embeddings_backend="determinista"))
    spec = app.openapi()
    for ruta, (peticion, respuesta) in EJEMPLOS_POR_RUTA.items():
        operacion = spec["paths"][ruta]["post"]
        operacion["requestBody"]["content"]["application/json"]["example"] = _ejemplo(peticion)
        operacion["responses"]["200"]["content"]["application/json"]["example"] = _ejemplo(respuesta)
    spec["paths"]["/health"]["get"]["responses"]["200"]["content"]["application/json"]["example"] = EJEMPLO_SALUD
    return spec


SERVIDORES = [
    {"url": "http://localhost:8001", "description": "Desarrollo (uvicorn, composer dev)"},
    {"url": "http://analisis:8080", "description": "Red interna de Docker Compose (sin puerto publicado)"},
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
