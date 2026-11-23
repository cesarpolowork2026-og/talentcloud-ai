"""Exporta la especificación OpenAPI del microservicio de documentos, con ejemplos de cada respuesta.

    uv run python scripts/exportar_openapi.py               # escribe los archivos
    uv run python scripts/exportar_openapi.py --comprobar   # falla si los archivos no están al día (CI)

Escribe `docs/api/documentos.openapi.json` (raíz del repositorio) y su copia en `talentcloud/public/api/`, que es la
que sirve la página /api/docs de la aplicación.
"""

import json
import sys
from pathlib import Path
from typing import Any

from talentcloud_documentos import __version__
from talentcloud_documentos.config import Settings
from talentcloud_documentos.errores import ArchivoDemasiadoGrande, ArchivoIlegible, FormatoNoAdmitido
from talentcloud_documentos.extraccion import extraer_texto
from talentcloud_documentos.extractor_pdf import MENSAJE as MENSAJE_PDF_ILEGIBLE
from talentcloud_documentos.main import crear_app

SERVICIO = Path(__file__).resolve().parents[1]
REPOSITORIO = SERVICIO.parent
DESTINOS = [
    REPOSITORIO / "docs" / "api" / "documentos.openapi.json",
    REPOSITORIO / "talentcloud" / "public" / "api" / "documentos.openapi.json",
]
# El mismo PDF que usa la colección de Postman: el ejemplo de respuesta es su extracción real.
PDF_DE_EJEMPLO = REPOSITORIO / "docs" / "api" / "archivos" / "cv-ejemplo.pdf"

ERRORES: dict[str, dict[str, str]] = {
    "401": {"detail": "Clave de API no válida."},
    **{
        str(error.estado): {"detail": error.mensaje, "codigo": error.codigo}
        for error in (ArchivoDemasiadoGrande(), FormatoNoAdmitido(), ArchivoIlegible(MENSAJE_PDF_ILEGIBLE))
    },
}


def especificacion() -> dict[str, Any]:
    settings = Settings(entorno="local")
    app = crear_app(settings)
    spec = app.openapi()
    respuestas = spec["paths"]["/documentos/extraer"]["post"]["responses"]
    extraido = extraer_texto(PDF_DE_EJEMPLO.read_bytes())
    respuestas["200"]["content"]["application/json"]["example"] = extraido.model_dump()
    for codigo, ejemplo in ERRORES.items():
        respuestas[codigo]["content"]["application/json"]["example"] = ejemplo
    spec["paths"]["/health"]["get"]["responses"]["200"]["content"]["application/json"]["example"] = {
        "estado": "ok",
        "version": __version__,
        "formatos": ["pdf", "docx"],
        "max_kb": settings.max_kb,
    }
    return spec


SERVIDORES = [
    {"url": "http://localhost:8003", "description": "Desarrollo (uvicorn, composer dev)"},
    {"url": "http://documentos:8080", "description": "Red interna de Docker Compose (sin puerto publicado)"},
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
