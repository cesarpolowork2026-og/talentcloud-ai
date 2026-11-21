"""Casos de uso del servicio: combinan la extracción (sin estado ni modelo) con el embedder cargado."""

from datetime import date

from talentcloud_ai.contrato.cv import AnalisisCv, AnalisisCvInput, CompetenciaCatalogo
from talentcloud_ai.contrato.embeddings import (
    Embedding,
    EmbeddingsInput,
    EmbeddingsResultado,
    LoteDeTextos,
    LoteDeVectores,
)
from talentcloud_ai.contrato.evidencias import Evidencias, EvidenciasInput, FragmentoConVector, Mencion
from talentcloud_ai.embeddings.base import Embedder
from talentcloud_ai.extraccion import fragmentos
from talentcloud_ai.extraccion.analizador import AnalizadorDeCv
from talentcloud_ai.extraccion.competencias import es_fragmento_dudoso
from talentcloud_ai.extraccion.secciones import segmentar


def analizar_cv(entrada: AnalisisCvInput, embedder: Embedder, hoy: date) -> AnalisisCv:
    """Datos estructurados del CV y un embedding por fragmento (en un solo lote)."""
    analisis = AnalizadorDeCv(entrada.catalogo, hoy).analizar(entrada.cv.texto)
    vectores = embedder.codificar([f.texto for f in analisis.fragmentos])

    return analisis.model_copy(
        update={
            "fragmentos": [
                f.model_copy(update={"embedding": v}) for f, v in zip(analisis.fragmentos, vectores, strict=True)
            ],
            "modelo_embeddings": embedder.modelo,
        }
    )


def generar_embeddings(entrada: EmbeddingsInput, embedder: Embedder) -> EmbeddingsResultado:
    vectores = embedder.codificar([t.texto for t in entrada.textos])
    return EmbeddingsResultado(
        modelo=embedder.modelo,
        dimensiones=embedder.dimensiones,
        embeddings=[Embedding(id=t.id, vector=v) for t, v in zip(entrada.textos, vectores, strict=True)],
    )


def codificar_lote(entrada: LoteDeTextos, embedder: Embedder) -> LoteDeVectores:
    """Vectores de textos sueltos, en el mismo orden (el matching los pide para los requisitos)."""
    return LoteDeVectores(
        modelo=embedder.modelo, dimensiones=embedder.dimensiones, vectores=embedder.codificar(entrada.textos)
    )


def evidencias_de_requisitos(entrada: EvidenciasInput, embedder: Embedder, hoy: date) -> Evidencias:
    """Menciones literales de cada requisito y, si alguno no se menciona, los fragmentos descriptivos con su vector."""
    bloques = segmentar(entrada.cv.texto)

    # Cada requisito se busca como una competencia de catálogo, con sus sinónimos.
    catalogo = [CompetenciaCatalogo(id=r.id, nombre=r.competencia, sinonimos=r.sinonimos) for r in entrada.requisitos]
    analizador = AnalizadorDeCv(catalogo, hoy)
    detectadas = analizador.consolidar(analizador.menciones_en(bloques))
    menciones = [
        Mencion(requisito_id=d.competencia_id, anios=d.anios, evidencia=d.evidencia, seccion=d.seccion, dudosa=d.dudosa)
        for d in detectadas
    ]

    # El modelo solo se usa si algún requisito no tiene mención literal.
    mencionados = {m.requisito_id for m in menciones}
    con_vector: list[FragmentoConVector] = []
    if any(r.id not in mencionados for r in entrada.requisitos):
        descriptivos = fragmentos.descriptivos(bloques, hoy)
        vectores = embedder.codificar([f.texto for f in descriptivos])
        con_vector = [
            FragmentoConVector(
                texto=f.texto, seccion=f.seccion, dudosa=es_fragmento_dudoso(f.texto, f.seccion), vector=v
            )
            for f, v in zip(descriptivos, vectores, strict=True)
        ]

    return Evidencias(
        modelo=embedder.modelo, dimensiones=embedder.dimensiones, menciones=menciones, fragmentos=con_vector
    )
