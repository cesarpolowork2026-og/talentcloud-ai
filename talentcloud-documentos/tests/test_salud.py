from fastapi.testclient import TestClient

from talentcloud_documentos.main import crear_app
from tests.conftest import cliente_con, configuracion


def test_informa_su_estado_sin_clave() -> None:
    with TestClient(crear_app(configuracion())) as cliente:
        respuesta = cliente.get("/health")

    assert respuesta.status_code == 200
    assert respuesta.json() == {"estado": "ok", "version": "2.0.0", "formatos": ["pdf", "docx"], "max_kb": 5120}


def test_informa_el_maximo_configurado() -> None:
    with cliente_con(max_kb=2048) as cliente:
        assert cliente.get("/health").json()["max_kb"] == 2048


def test_la_documentacion_describe_el_campo_archivo() -> None:
    with cliente_con() as cliente:
        esquema = cliente.get("/openapi.json").json()

    operacion = esquema["paths"]["/documentos/extraer"]["post"]
    campos = operacion["requestBody"]["content"]["multipart/form-data"]["schema"]
    assert campos["required"] == ["archivo"]
    assert {"401", "413", "415", "422"} <= set(operacion["responses"])
