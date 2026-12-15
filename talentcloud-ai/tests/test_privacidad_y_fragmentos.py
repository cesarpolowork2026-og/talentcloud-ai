from datetime import date

import pytest

from talentcloud_ai.contrato.comun import SeccionCv
from talentcloud_ai.extraccion import fragmentos
from talentcloud_ai.extraccion.competencias import es_fragmento_dudoso
from talentcloud_ai.extraccion.privacidad import es_dato_personal
from talentcloud_ai.extraccion.secciones import segmentar

HOY = date(2026, 9, 23)


@pytest.mark.parametrize(
    "linea",
    [
        "ana.torres@correo.com",
        "Teléfono: +51 987 654 321",
        "987654321",
        "linkedin.com/in/ana-torres",
        "Fecha de nacimiento: 12/03/1994",
        "Nacida en Arequipa, Perú.",
        "Estado civil: soltera",
        "Género: femenino",
        "DNI: 45678912",
        "32 años de edad",
    ],
)
def test_reconoce_datos_personales(linea: str) -> None:
    assert es_dato_personal(linea)


@pytest.mark.parametrize(
    "linea",
    [
        "Backend Developer — Retail Digital (2015-2021)",
        "Genero reportes semanales con SQL.",
        "Trabajé bajo la dirección de la gerencia de TI.",
        "Desarrolladora backend con 5 años de experiencia con Java.",
        "Orquesté más de 40 microservicios con Kubernetes.",
    ],
)
def test_no_confunde_la_experiencia_con_datos_personales(linea: str) -> None:
    assert not es_dato_personal(linea)


def test_un_cv_sin_encabezados_no_queda_entero_como_encabezado() -> None:
    texto = (
        "Ana Torres\nana@correo.com\n"
        "Ingeniera de datos con cuatro años construyendo pipelines en Python para el área comercial.\n"
        "Pipelines con Airflow."
    )
    bloques = segmentar(texto)

    assert [b.nombre for b in bloques] == [SeccionCv.ENCABEZADO, SeccionCv.OTROS]
    assert bloques[0].lineas == ["Ana Torres", "ana@correo.com"]
    assert [f.texto for f in fragmentos.construir(bloques)] == [
        "Ingeniera de datos con cuatro años construyendo pipelines en Python para el área comercial.",
        "Pipelines con Airflow.",
    ]


def test_parte_en_oraciones_y_clausulas() -> None:
    bloques = segmentar(
        "Experiencia\nOrquesté 40 microservicios con Kubernetes y Helm; imágenes con Docker. Luego, CI/CD."
    )

    assert [f.texto for f in fragmentos.construir(bloques)] == [
        "Orquesté 40 microservicios con Kubernetes y Helm",
        "imágenes con Docker.",
        "Luego, CI/CD.",
    ]


def test_excluye_datos_personales_de_cualquier_seccion() -> None:
    bloques = segmentar("Perfil\nBackend con Java.\nContacto: +51 987 654 321\nNacida en Lima.")

    assert [f.texto for f in fragmentos.construir(bloques)] == ["Backend con Java."]


def test_la_evidencia_semantica_describe_lo_que_la_persona_hizo() -> None:
    bloques = segmentar(
        "Experiencia\nBackend Engineer — Nube Logística (2021 – actualidad)\nAPIs con Spring Boot.\n\n"
        "Formación\nIngeniería de Sistemas — Universidad Nacional."
    )

    assert [f.texto for f in fragmentos.descriptivos(bloques, HOY)] == ["APIs con Spring Boot."]
    # Para guardar en Laravel se conservan todos.
    assert len(fragmentos.construir(bloques)) == 3


def test_un_rotulo_suelto_no_es_evidencia_semantica() -> None:
    # "Disponibilidad" quedó dentro de Habilidades y "coincidía" con Contabilidad por similitud (auditoría 14-12-2026).
    bloques = segmentar("Habilidades\nJava, MySQL, SQL, Git, Scrum\nDisponibilidad\nInmediata.")

    assert [f.texto for f in fragmentos.descriptivos(bloques, HOY)] == ["Java, MySQL, SQL, Git, Scrum"]
    assert len(fragmentos.construir(bloques)) == 3


@pytest.mark.parametrize(
    ("texto", "seccion", "dudoso"),
    [
        ("Kubernetes (interés en aprender) y arquitectura en la nube.", SeccionCv.HABILIDADES, True),
        ("Nociones de Java.", SeccionCv.HABILIDADES, True),
        ("Fotografía y montaña.", SeccionCv.INTERESES, True),
        ("Orquesté 40 microservicios con Kubernetes.", SeccionCv.EXPERIENCIA, False),
    ],
)
def test_reconoce_fragmentos_dudosos(texto: str, seccion: SeccionCv, dudoso: bool) -> None:
    assert es_fragmento_dudoso(texto, seccion) is dudoso
