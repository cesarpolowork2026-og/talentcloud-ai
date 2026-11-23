"""La especificación OpenAPI publicada (docs/api y la página /api/docs de Laravel) es la que genera el servicio."""

import importlib.util
from pathlib import Path
from types import ModuleType
from typing import Any

import pytest

GUION = Path(__file__).parents[1] / "scripts" / "exportar_openapi.py"


@pytest.fixture(scope="module")
def exportador() -> ModuleType:
    especificacion = importlib.util.spec_from_file_location("exportar_openapi", GUION)
    assert especificacion is not None
    assert especificacion.loader is not None
    modulo = importlib.util.module_from_spec(especificacion)
    especificacion.loader.exec_module(modulo)
    return modulo


def test_los_archivos_publicados_estan_al_dia(exportador: ModuleType) -> None:
    assert exportador.main(["--comprobar"]) == 0, "Ejecuta: uv run python scripts/exportar_openapi.py"


def test_cada_ruta_documenta_sus_errores_y_un_ejemplo(exportador: ModuleType) -> None:
    spec: dict[str, Any] = exportador.especificacion()

    for ruta, metodos in spec["paths"].items():
        for metodo, operacion in metodos.items():
            assert operacion.get("summary"), f"{metodo} {ruta} sin summary"
            assert operacion.get("description"), f"{metodo} {ruta} sin description"
            respuesta = operacion["responses"]["200"]["content"]["application/json"]
            assert "example" in respuesta, f"{metodo} {ruta} sin ejemplo de respuesta"
            if ruta != "/health":
                assert "401" in operacion["responses"], f"{metodo} {ruta} no documenta el 401"
                assert operacion.get("security"), f"{metodo} {ruta} no declara la clave"
