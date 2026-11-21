"""Evidencia semántica: el fragmento del CV más parecido a cada requisito (similitud coseno de embeddings).

Los vectores de los fragmentos llegan del microservicio de análisis (el único que carga el modelo), y los de los
requisitos se le piden también. Aquí solo se compara: un CV tiene pocas decenas de fragmentos.
"""

from collections.abc import Callable, Sequence
from dataclasses import dataclass

from talentcloud_matching.contrato.comun import SeccionCv
from talentcloud_matching.contrato.evidencias import FragmentoConVector
from talentcloud_matching.contrato.matching import RequisitoInput


@dataclass(frozen=True)
class EvidenciaSemantica:
    texto: str
    seccion: SeccionCv
    similitud: float  # coseno en [-1, 1]; los vectores tienen norma 1
    # El fragmento es un interés o un nivel básico ("Kubernetes (interés en aprender)…"): no acredita experiencia.
    dudosa: bool = False


def texto_de_consulta(requisito: RequisitoInput) -> str:
    """Texto con el que se busca el requisito: «Kubernetes (k8s). Operación de clústeres en producción.»

    Sin los años mínimos: "al menos 3 años" acercaría el requisito a cualquier frase con años de
    experiencia, y los años ya los evalúa la coincidencia exacta. Laravel genera el embedding de los
    requisitos con el mismo texto (IndexarRequisitos::textoParaEmbedding).
    """
    texto = requisito.competencia
    if requisito.sinonimos:
        texto += " (" + ", ".join(requisito.sinonimos) + ")"
    if requisito.descripcion and requisito.descripcion.strip():
        texto += ". " + requisito.descripcion.strip().rstrip(".")
    return texto + "."


def vistas_de_consulta(requisito: RequisitoInput) -> list[str]:
    """El requisito completo, su nombre (con sinónimos) y su descripción, por separado.

    Un nombre escueto ("Mensajería asíncrona") y una descripción ("Integración mediante colas de mensajes")
    se parecen a frases distintas del CV; se toma la mejor de las vistas. Medido en evaluacion/: mejora la
    exactitud sin añadir falsos "Coincide".
    """
    nombre = requisito.competencia + (f" ({', '.join(requisito.sinonimos)})" if requisito.sinonimos else "")
    descripcion = requisito.descripcion.strip() if requisito.descripcion else ""
    return list(dict.fromkeys(v for v in (texto_de_consulta(requisito), nombre, descripcion) if v))


def _coseno(a: Sequence[float], b: Sequence[float]) -> float:
    return sum(x * y for x, y in zip(a, b, strict=True))


def mas_parecidos(
    requisitos: Sequence[RequisitoInput],
    fragmentos: Sequence[FragmentoConVector],
    codificar: Callable[[Sequence[str]], list[list[float]]],
) -> dict[int, EvidenciaSemantica]:
    """requisito_id → evidencia más parecida (vacío si el CV no tiene fragmentos o no hay requisitos)."""
    if not fragmentos or not requisitos:
        return {}

    vistas = [vistas_de_consulta(r) for r in requisitos]
    # Todas las vistas de todos los requisitos en un solo lote.
    vectores = iter(codificar([v for grupo in vistas for v in grupo]))

    resultado: dict[int, EvidenciaSemantica] = {}
    for requisito, grupo in zip(requisitos, vistas, strict=True):
        consultas = [next(vectores) for _ in grupo]
        similitud, fragmento = max(
            ((_coseno(consulta, f.vector), f) for consulta in consultas for f in fragmentos),
            key=lambda par: par[0],
        )
        resultado[requisito.id] = EvidenciaSemantica(
            fragmento.texto, fragmento.seccion, round(similitud, 4), fragmento.dudosa
        )
    return resultado
