"""Genera la colección y el entorno de Postman de TalentCloud AI (API pública y los tres microservicios).

    python docs/api/generar_coleccion_postman.py

Los cuerpos de las peticiones salen de los ejemplos del contrato (`talentcloud-ai/contrato/ejemplos` y
`talentcloud-matching/contrato/ejemplos`), los mismos que validan pytest y Laravel: si el contrato cambia, se vuelve a
generar. Cada petición lleva pruebas que comprueban el código de estado y algún campo de la respuesta.

Ejecutar las pruebas (con la aplicación y los tres servicios en marcha; ver docs/api/README.md):

    npx newman@6.2.3 run docs/api/TalentCloud.postman_collection.json \
        -e docs/api/TalentCloud.postman_environment.json --working-dir docs/api \
        --env-var clave_documentos=… --env-var clave_analisis=… --env-var clave_matching=…
"""

import json
from pathlib import Path
from typing import Any

API = Path(__file__).resolve().parent
REPOSITORIO = API.parents[1]
EJEMPLOS_ANALISIS = REPOSITORIO / "talentcloud-ai" / "contrato" / "ejemplos"
EJEMPLOS_MATCHING = REPOSITORIO / "talentcloud-matching" / "contrato" / "ejemplos"


def _json(carpeta: Path, nombre: str) -> dict[str, Any]:
    datos: dict[str, Any] = json.loads((carpeta / f"{nombre}.json").read_text(encoding="utf-8"))
    return datos


def _pruebas(*lineas: str) -> list[dict[str, Any]]:
    return [{"listen": "test", "script": {"type": "text/javascript", "exec": list(lineas)}}]


def _estado(codigo: int) -> str:
    return f"pm.test('Responde {codigo}', () => pm.response.to.have.status({codigo}));"


def _url(base: str, ruta: str, consulta: list[tuple[str, str]] | None = None) -> dict[str, Any]:
    url: dict[str, Any] = {
        "raw": "{{" + base + "}}" + ruta + ("?" + "&".join(f"{k}={v}" for k, v in consulta) if consulta else ""),
        "host": ["{{" + base + "}}"],
        "path": [p for p in ruta.split("/") if p],
    }
    if consulta:
        url["query"] = [{"key": k, "value": v} for k, v in consulta]
    return url


def _peticion(
    nombre: str,
    metodo: str,
    base: str,
    ruta: str,
    pruebas: list[str],
    *,
    consulta: list[tuple[str, str]] | None = None,
    cuerpo: dict[str, Any] | None = None,
    formulario: list[dict[str, Any]] | None = None,
    sin_clave: bool = False,
    descripcion: str = "",
) -> dict[str, Any]:
    peticion: dict[str, Any] = {"method": metodo, "header": [], "url": _url(base, ruta, consulta)}
    if descripcion:
        peticion["description"] = descripcion
    if cuerpo is not None:
        peticion["header"].append({"key": "Content-Type", "value": "application/json"})
        peticion["body"] = {
            "mode": "raw",
            "raw": json.dumps(cuerpo, ensure_ascii=False, indent=2),
            "options": {"raw": {"language": "json"}},
        }
    if formulario is not None:
        peticion["body"] = {"mode": "formdata", "formdata": formulario}
    if sin_clave:
        peticion["auth"] = {"type": "noauth"}
    return {"name": nombre, "event": _pruebas(*pruebas), "request": peticion}


def _clave(variable: str) -> dict[str, Any]:
    return {
        "type": "apikey",
        "apikey": [
            {"key": "key", "value": "X-Api-Key", "type": "string"},
            {"key": "value", "value": "{{" + variable + "}}", "type": "string"},
            {"key": "in", "value": "header", "type": "string"},
        ],
    }


def _sin_clave(base: str, ruta: str, cuerpo: dict[str, Any] | None = None) -> dict[str, Any]:
    return _peticion(
        "Sin clave → 401",
        "POST",
        base,
        ruta,
        [_estado(401), "pm.test('Explica el motivo', () => pm.expect(pm.response.json().detail).to.be.a('string'));"],
        cuerpo=cuerpo,
        sin_clave=True,
        descripcion="Sin la cabecera X-Api-Key el servicio no procesa nada.",
    )


def aplicacion() -> dict[str, Any]:
    base = "url_aplicacion"
    return {
        "name": "Aplicación · API pública /api/v1",
        "description": "Pública y de solo lectura (sin clave). Límite: 60 peticiones por minuto y por IP.",
        "auth": {"type": "noauth"},
        "item": [
            _peticion(
                "Salud",
                "GET",
                base,
                "/salud",
                [
                    _estado(200),
                    "pm.test('La base de datos responde', () => {",
                    "    const cuerpo = pm.response.json();",
                    "    pm.expect(cuerpo.estado).to.eql('ok');",
                    "    pm.expect(cuerpo.base_de_datos).to.be.true;",
                    "});",
                ],
            ),
            _peticion(
                "Vacantes abiertas (2 por página)",
                "GET",
                base,
                "/vacantes",
                [
                    _estado(200),
                    "const cuerpo = pm.response.json();",
                    "pm.test('Página de 2 con metadatos', () => {",
                    "    pm.expect(cuerpo.data).to.be.an('array').that.is.not.empty;",
                    "    pm.expect(cuerpo.data.length).to.be.at.most(2);",
                    "    pm.expect(cuerpo.meta.per_page).to.eql(2);",
                    "});",
                    "pm.test('Solo campos públicos', () => {",
                    "    pm.expect(cuerpo.data[0]).to.have.all.keys('id', 'titulo', 'modalidad', 'ubicacion', 'jornada',",
                    "        'sueldo', 'publicada_en', 'empresa', 'requisitos', 'url');",
                    "});",
                    "pm.collectionVariables.set('vacante_id', cuerpo.data[0].id);",
                ],
                consulta=[("por_pagina", "2")],
            ),
            _peticion(
                "Detalle de una vacante",
                "GET",
                base,
                "/vacantes/{{vacante_id}}",
                [
                    _estado(200),
                    "pm.test('Es la vacante pedida, con su descripción', () => {",
                    "    const vacante = pm.response.json().data;",
                    "    pm.expect(vacante.id).to.eql(Number(pm.collectionVariables.get('vacante_id')));",
                    "    pm.expect(vacante).to.have.property('descripcion');",
                    "});",
                ],
            ),
            _peticion(
                "Vacante inexistente → 404",
                "GET",
                base,
                "/vacantes/999999999",
                [
                    _estado(404),
                    "pm.test('Mensaje en español', () => pm.expect(pm.response.json().mensaje).to.eql('Vacante no encontrada.'));",
                ],
            ),
            _peticion(
                "Modalidad inválida → 422",
                "GET",
                base,
                "/vacantes",
                [
                    _estado(422),
                    "pm.test('Señala el parámetro', () => pm.expect(pm.response.json().errors).to.have.property('modalidad'));",
                ],
                consulta=[("modalidad", "volando")],
            ),
            _peticion(
                "Escribir no está permitido → 405",
                "POST",
                base,
                "/vacantes",
                [_estado(405)],
                descripcion="La API es de solo lectura.",
            ),
            _peticion(
                "Límite de peticiones → 429",
                "GET",
                base,
                "/salud",
                [
                    "// Repite esta petición hasta superar el límite (60 por minuto y por IP).",
                    "const intentos = Number(pm.collectionVariables.get('intentos_limite') || 0) + 1;",
                    "pm.collectionVariables.set('intentos_limite', intentos);",
                    "if (pm.response.code === 429) {",
                    "    pm.test('Responde 429 al superar 60 por minuto, con Retry-After', () => {",
                    "        pm.expect(pm.response.headers.has('Retry-After')).to.be.true;",
                    "        pm.expect(intentos).to.be.at.most(61);",
                    "    });",
                    "    pm.collectionVariables.unset('intentos_limite');",
                    "} else if (intentos < 70) {",
                    "    postman.setNextRequest(pm.info.requestName);",
                    "} else {",
                    "    pm.test('Responde 429 al superar 60 por minuto, con Retry-After', () => {",
                    "        pm.expect.fail('No respondió 429 tras 70 peticiones');",
                    "    });",
                    "}",
                ],
                descripcion=(
                    "Hace hasta 70 peticiones seguidas: va al final porque agota el límite de esta IP durante un "
                    "minuto. Si se repite la colección antes, las peticiones de esta carpeta responderán 429."
                ),
            ),
        ],
    }


def documentos() -> dict[str, Any]:
    base, ruta = "url_documentos", "/documentos/extraer"
    return {
        "name": "MS1 · Documentos",
        "description": "Recibe un CV en PDF o DOCX (multipart, campo `archivo`) y devuelve su texto.",
        "auth": _clave("clave_documentos"),
        "item": [
            _peticion(
                "Salud",
                "GET",
                base,
                "/health",
                [
                    _estado(200),
                    "pm.test('Admite PDF y DOCX', () => pm.expect(pm.response.json().formatos).to.eql(['pdf', 'docx']));",
                ],
                sin_clave=True,
            ),
            _peticion(
                "Extraer el texto de un PDF",
                "POST",
                base,
                ruta,
                [
                    _estado(200),
                    "pm.test('Texto, formato y huella del archivo', () => {",
                    "    const cuerpo = pm.response.json();",
                    "    pm.expect(cuerpo.formato).to.eql('pdf');",
                    "    pm.expect(cuerpo.paginas).to.eql(1);",
                    "    pm.expect(cuerpo.texto).to.include('Rosa Quintana Paredes');",
                    "    pm.expect(cuerpo.caracteres).to.eql(cuerpo.texto.length);",
                    "    pm.expect(cuerpo.sha256).to.match(/^[0-9a-f]{64}$/);",
                    "});",
                ],
                formulario=[{"key": "archivo", "type": "file", "src": "archivos/cv-ejemplo.pdf"}],
            ),
            {
                **_sin_clave(base, ruta),
                "request": {
                    **_sin_clave(base, ruta)["request"],
                    "body": {
                        "mode": "formdata",
                        "formdata": [{"key": "archivo", "type": "file", "src": "archivos/cv-ejemplo.pdf"}],
                    },
                },
            },
            _peticion(
                "Formato no admitido → 415",
                "POST",
                base,
                ruta,
                [
                    _estado(415),
                    "pm.test('Código estable', () => pm.expect(pm.response.json().codigo).to.eql('formato_no_admitido'));",
                ],
                formulario=[{"key": "archivo", "type": "file", "src": "archivos/no-es-un-cv.txt"}],
                descripcion="El formato se decide por el contenido: un .txt se rechaza aunque se llame cv.pdf.",
            ),
            _peticion(
                "Sin archivo → 422",
                "POST",
                base,
                ruta,
                [
                    _estado(422),
                    "pm.test('Código estable', () => pm.expect(pm.response.json().codigo).to.eql('sin_archivo'));",
                ],
                formulario=[{"key": "otro_campo", "type": "text", "value": "sin archivo"}],
            ),
        ],
    }


def analisis() -> dict[str, Any]:
    base = "url_analisis"
    entrada_cv = _json(EJEMPLOS_ANALISIS, "analisis_cv_input")
    return {
        "name": "MS2 · Análisis",
        "description": "Lee el CV y genera embeddings. Cuerpos tomados de talentcloud-ai/contrato/ejemplos.",
        "auth": _clave("clave_analisis"),
        "item": [
            _peticion(
                "Salud",
                "GET",
                base,
                "/health",
                [
                    _estado(200),
                    "pm.test('Modelo cargado, 384 dimensiones', () => {",
                    "    pm.expect(pm.response.json().estado).to.eql('ok');",
                    "    pm.expect(pm.response.json().dimensiones_embeddings).to.eql(384);",
                    "});",
                ],
                sin_clave=True,
            ),
            _peticion(
                "Analizar un CV",
                "POST",
                base,
                "/cv/analizar",
                [
                    _estado(200),
                    "pm.test('Competencias del catálogo, cada una con evidencia', () => {",
                    "    const cuerpo = pm.response.json();",
                    "    pm.expect(cuerpo.version).to.eql(1);",
                    "    pm.expect(cuerpo.competencias).to.be.an('array').that.is.not.empty;",
                    "    cuerpo.competencias.forEach(c => pm.expect(c.evidencia).to.be.a('string').and.not.empty);",
                    "    pm.expect(cuerpo.fragmentos[0].embedding).to.have.lengthOf(384);",
                    "});",
                ],
                cuerpo=entrada_cv,
            ),
            _peticion(
                "Evidencias de los requisitos",
                "POST",
                base,
                "/cv/evidencias",
                [
                    _estado(200),
                    "pm.test('Menciones con su sección', () => {",
                    "    const cuerpo = pm.response.json();",
                    "    pm.expect(cuerpo.menciones).to.be.an('array').that.is.not.empty;",
                    "    pm.expect(cuerpo.menciones[0]).to.have.property('seccion');",
                    "});",
                ],
                cuerpo=_json(EJEMPLOS_ANALISIS, "evidencias_input"),
            ),
            _peticion(
                "Embeddings de requisitos",
                "POST",
                base,
                "/requisitos/embeddings",
                [
                    _estado(200),
                    "pm.test('Un vector de 384 por requisito, con su id', () => {",
                    "    const cuerpo = pm.response.json();",
                    "    pm.expect(cuerpo.embeddings.map(e => e.id)).to.eql([1, 2]);",
                    "    pm.expect(cuerpo.embeddings[0].vector).to.have.lengthOf(cuerpo.dimensiones);",
                    "});",
                ],
                cuerpo={
                    "version": 1,
                    "textos": [
                        {"id": 1, "texto": "Java (obligatorio, 3 años)"},
                        {"id": 2, "texto": "Inglés intermedio (deseable)"},
                    ],
                },
            ),
            _peticion(
                "Embeddings de textos",
                "POST",
                base,
                "/embeddings",
                [
                    _estado(200),
                    "pm.test('Un vector por texto, en el mismo orden', () => {",
                    "    pm.expect(pm.response.json().vectores).to.have.lengthOf(2);",
                    "});",
                ],
                cuerpo={"version": 1, "textos": ["Desarrollo de APIs REST", "Trabajo en equipo"]},
            ),
            _sin_clave(base, "/cv/analizar", entrada_cv),
            _peticion(
                "Versión de contrato desconocida → 422",
                "POST",
                base,
                "/cv/analizar",
                [
                    _estado(422),
                    "pm.test('Señala el campo', () => pm.expect(JSON.stringify(pm.response.json().detail)).to.include('version'));",
                ],
                cuerpo={**entrada_cv, "version": 2},
            ),
        ],
    }


def matching() -> dict[str, Any]:
    base = "url_matching"
    entrada = _json(EJEMPLOS_MATCHING, "match_input")
    return {
        "name": "MS3 · Matching",
        "description": "Califica cada requisito con evidencia y motivo; llama al de análisis. Cuerpo de contrato/ejemplos.",
        "auth": _clave("clave_matching"),
        "item": [
            _peticion(
                "Salud",
                "GET",
                base,
                "/health",
                [
                    _estado(200),
                    "pm.test('El de análisis también responde', () => {",
                    "    pm.expect(pm.response.json().estado).to.eql('ok');",
                    "    pm.expect(pm.response.json().analisis).to.eql('ok');",
                    "});",
                ],
                sin_clave=True,
            ),
            _peticion(
                "Evaluar una postulación",
                "POST",
                base,
                "/matching/evaluar",
                [
                    _estado(200),
                    "pm.test('Un resultado por requisito, con motivo', () => {",
                    "    const cuerpo = pm.response.json();",
                    f"    pm.expect(cuerpo.requisitos).to.have.lengthOf({len(entrada['requisitos'])});",
                    "    pm.expect(cuerpo.score).to.be.within(0, 100);",
                    "    pm.expect(cuerpo.motor).to.eql('http');",
                    "    cuerpo.requisitos.forEach(r => pm.expect(r.motivo).to.be.a('string').and.not.empty);",
                    "});",
                ],
                cuerpo=entrada,
            ),
            _sin_clave(base, "/matching/evaluar", entrada),
            _peticion(
                "Cuerpo fuera de contrato → 422",
                "POST",
                base,
                "/matching/evaluar",
                [
                    _estado(422),
                    "pm.test('Señala el campo', () => pm.expect(JSON.stringify(pm.response.json().detail)).to.include('postulacion_id'));",
                ],
                cuerpo={key: valor for key, valor in entrada.items() if key != "postulacion_id"},
            ),
        ],
    }


def coleccion() -> dict[str, Any]:
    return {
        "info": {
            "name": "TalentCloud AI · API",
            "description": (
                "API pública de la aplicación y los tres microservicios (documentos, análisis y matching). Cada "
                "petición comprueba el código de estado y algún campo de la respuesta. Las claves de los "
                "microservicios son variables del entorno, sin valor: se pasan al ejecutar. Generada con "
                "docs/api/generar_coleccion_postman.py."
            ),
            "schema": "https://schema.getpostman.com/json/collection/v2.1.0/collection.json",
        },
        "event": [
            {
                "listen": "prerequest",
                "script": {
                    "type": "text/javascript",
                    "exec": [
                        "// Un identificador por petición: aparece en los registros de la aplicación y de los servicios.",
                        "pm.request.headers.upsert({ key: 'X-Request-Id', value: 'postman-' + pm.variables.replaceIn('{{$guid}}') });",
                    ],
                },
            },
            {
                "listen": "test",
                "script": {
                    "type": "text/javascript",
                    "exec": [
                        "pm.test('Devuelve X-Request-Id', () => pm.expect(pm.response.headers.has('X-Request-Id')).to.be.true);",
                        "pm.test('Responde JSON', () => pm.expect(pm.response.headers.get('Content-Type')).to.include('json'));",
                    ],
                },
            },
        ],
        "variable": [{"key": "vacante_id", "value": ""}],
        "item": [documentos(), analisis(), matching(), aplicacion()],
    }


def entorno() -> dict[str, Any]:
    valores = [
        ("url_aplicacion", "http://localhost:8000/api/v1", "default"),
        ("url_documentos", "http://localhost:8003", "default"),
        ("url_analisis", "http://localhost:8001", "default"),
        ("url_matching", "http://localhost:8002", "default"),
        ("clave_documentos", "", "secret"),
        ("clave_analisis", "", "secret"),
        ("clave_matching", "", "secret"),
    ]
    return {
        "name": "TalentCloud AI · local",
        "values": [{"key": k, "value": v, "type": t, "enabled": True} for k, v, t in valores],
    }


def _escribir(nombre: str, datos: dict[str, Any]) -> None:
    (API / nombre).write_text(json.dumps(datos, ensure_ascii=False, indent=2) + "\n", encoding="utf-8", newline="\n")
    print(f"Escrito docs/api/{nombre}")


if __name__ == "__main__":
    _escribir("TalentCloud.postman_collection.json", coleccion())
    _escribir("TalentCloud.postman_environment.json", entorno())
