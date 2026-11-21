from talentcloud_matching.calificacion import Razon, UmbralesSemanticos, calificar
from talentcloud_matching.contrato.comun import NivelCoincidencia, SeccionCv, TipoRequisito
from talentcloud_matching.contrato.matching import RequisitoInput
from talentcloud_matching.semantica import EvidenciaSemantica, vistas_de_consulta


def test_un_fragmento_dudoso_nunca_da_coincidencia_por_similitud() -> None:
    requisito = RequisitoInput(id=1, competencia="Computación en la nube", tipo=TipoRequisito.OBLIGATORIO, peso=3)
    interes = EvidenciaSemantica("Arquitectura en la nube (interés).", SeccionCv.INTERESES, 0.95, dudosa=True)

    calificacion = calificar(requisito, None, interes, UmbralesSemanticos(revisar=0.5, coincide=0.6))

    assert (calificacion.razon, calificacion.nivel) == (Razon.SIMILITUD_PARCIAL, NivelCoincidencia.REVISAR)


def test_compara_el_requisito_completo_su_nombre_y_su_descripcion() -> None:
    requisito = RequisitoInput(
        id=1,
        competencia="Mensajería asíncrona",
        sinonimos=["colas"],
        tipo=TipoRequisito.DESEABLE,
        peso=2,
        descripcion="Integración mediante colas de mensajes",
    )

    assert vistas_de_consulta(requisito) == [
        "Mensajería asíncrona (colas). Integración mediante colas de mensajes.",
        "Mensajería asíncrona (colas)",
        "Integración mediante colas de mensajes",
    ]
    sin_descripcion = requisito.model_copy(update={"descripcion": None, "sinonimos": []})
    assert vistas_de_consulta(sin_descripcion) == ["Mensajería asíncrona.", "Mensajería asíncrona"]
