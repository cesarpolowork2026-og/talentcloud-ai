"""Contratos versión 1: con Laravel (matching) y con el microservicio de análisis (evidencias y vectores)."""

from collections.abc import Callable

from talentcloud_matching.contrato.comun import Motor
from talentcloud_matching.contrato.evidencias import Evidencias
from talentcloud_matching.contrato.matching import MatchInput, MatchResult

CLAVES_MATCH_INPUT = {"version", "postulacion_id", "vacante", "requisitos", "cv"}
CLAVES_REQUISITO_INPUT = {"id", "competencia", "sinonimos", "tipo", "peso", "anios_minimos", "descripcion"}
CLAVES_MATCH_RESULT = {"version", "score", "motor", "resumen", "requisitos"}
CLAVES_REQUISITO_MATCH = {"requisito_id", "competencia", "porcentaje", "nivel", "evidencia", "motivo"}


def test_el_ejemplo_de_entrada_es_lo_que_envia_laravel(ejemplo: Callable[[str], dict[str, object]]) -> None:
    datos = ejemplo("match_input")
    entrada = MatchInput.model_validate(datos)

    assert set(datos) == CLAVES_MATCH_INPUT
    assert set(entrada.model_dump()) == CLAVES_MATCH_INPUT
    assert set(entrada.requisitos[0].model_dump()) == CLAVES_REQUISITO_INPUT
    assert entrada.model_dump(mode="json") == datos


def test_la_salida_tiene_exactamente_las_claves_que_lee_laravel(ejemplo: Callable[[str], dict[str, object]]) -> None:
    resultado = MatchResult.model_validate(ejemplo("match_result"))
    serializado = resultado.model_dump(mode="json")

    assert set(serializado) == CLAVES_MATCH_RESULT
    assert set(serializado["requisitos"][0]) == CLAVES_REQUISITO_MATCH
    assert serializado == ejemplo("match_result")
    assert resultado.motor is Motor.HTTP


def test_la_entrada_tolera_campos_nuevos(ejemplo: Callable[[str], dict[str, object]]) -> None:
    entrada = MatchInput.model_validate({**ejemplo("match_input"), "campo_futuro": True})
    assert "campo_futuro" not in entrada.model_dump()


def test_lee_las_evidencias_que_devuelve_el_servicio_de_analisis(ejemplo: Callable[[str], dict[str, object]]) -> None:
    """El ejemplo lo genera y lo valida el pytest de talentcloud-ai (tests/test_contrato.py)."""
    evidencias = Evidencias.model_validate(ejemplo("evidencias"))

    assert {m.requisito_id for m in evidencias.menciones} == {5, 6, 7}
    assert next(m for m in evidencias.menciones if m.requisito_id == 7).dudosa
    assert evidencias.model_dump(mode="json") == ejemplo("evidencias")
