# TalentCloud · microservicio de análisis

Microservicio FastAPI que **lee el CV**: secciones, competencias del catálogo (con años, evidencia y si la mención
es dudosa), puestos, experiencia total y certificaciones, y genera los **embeddings** con el modelo de IA. Es el
único de los tres microservicios de TalentCloud que carga el modelo.

```
Laravel ─────────────POST /cv/analizar, /requisitos/embeddings─────▶ análisis (modelo de IA)
matching (talentcloud-matching) ──POST /cv/evidencias, /embeddings──▶
```

La calificación de cada requisito y su explicación están en el microservicio de matching
(`../talentcloud-matching`), que pide aquí lo que dice el CV. Este servicio no califica ni decide.

Es *stateless*: recibe el texto (ya extraído del PDF/DOCX), el catálogo de competencias y los requisitos, y
devuelve el resultado. No tiene base de datos ni credenciales.

## Uso

Requiere Python 3.11 y [uv](https://docs.astral.sh/uv/).

```bash
uv sync --extra ml                                                   # entorno .venv según uv.lock, con el modelo
uv run --extra ml uvicorn talentcloud_ai.main:app --app-dir src --port 8001   # http://127.0.0.1:8001/docs
uv run pytest                                                        # tests (añadir --cov para cobertura)
uv run pytest -m modelo                                              # solo el test con el modelo real
uv run ruff check . && uv run ruff format --check . && uv run mypy   # estilo y tipos (lo mismo que el CI)
```

Configuración por variables de entorno con el prefijo `TALENTCLOUD_AI_` (ver `.env.example`). Si se define
`TALENTCLOUD_AI_API_KEY`, los endpoints protegidos exigen la cabecera `X-Api-Key`.

**Embeddings.** `paraphrase-multilingual-MiniLM-L12-v2` (español e inglés, 384 dimensiones, vectores de norma 1).
Va en el extra `ml` con PyTorch **solo para CPU** (índice `pytorch-cpu`), para que el CI y los tests no lo
descarguen y la imagen de Cloud Run sea pequeña. Se carga una vez al iniciar; si el modelo no produce 384
dimensiones (la columna `vector(384)` de Laravel) el servicio no arranca, y sin el extra tampoco (indica cómo
instalarlo). `TALENTCLOUD_AI_EMBEDDINGS_BACKEND=determinista` usa un embedder por hashing sin modelo (tests).
La primera ejecución descarga el modelo en la caché de Hugging Face (unos 470 MB).

> **Windows:** Python 3.11 lee los `.pth` con la página de códigos ANSI y la ruta del proyecto tiene tildes
> ("Décimo"), así que la instalación editable no se importa. Por eso `--app-dir src` en uvicorn y
> `pythonpath = ["src"]` en pytest; para scripts sueltos, `PYTHONPATH=src`. En Docker y en el CI no ocurre.

## Imagen Docker

```bash
docker build -t talentcloud/analisis:2.0.0 .                       # incluye el modelo (sin descargas al arrancar)
docker run -p 8001:8080 -e TALENTCLOUD_AI_API_KEY=… talentcloud/analisis:2.0.0
```

Multietapa con `uv sync --frozen` (dependencias en su propia capa), PyTorch CPU, modelo en `/modelos` con
`HF_HUB_OFFLINE=1`, usuario sin privilegios, `PORT` de Cloud Run (8080 por defecto), un proceso por instancia y
`/docs` desactivado (`TALENTCLOUD_AI_ENTORNO=production`). Unos 870 MB comprimida; arranca en ~13 s.

## Endpoints

| Método | Ruta | Qué hace |
| --- | --- | --- |
| GET | `/health` | Estado, versión (`2.0.0`) y modelo de embeddings cargado (sin clave). |
| POST | `/cv/analizar` | Secciones, competencias del catálogo (con años, evidencia y si la mención es dudosa), puestos, experiencia total, certificaciones y fragmentos con su embedding. |
| POST | `/requisitos/embeddings` | Vectores normalizados de los textos de los requisitos. |
| POST | `/cv/evidencias` | Para el matching: menciones de cada requisito en el CV (años, evidencia, sección, si es dudosa) y, si alguno no se menciona, los fragmentos que describen lo que la persona hizo, con su vector. |
| POST | `/embeddings` | Para el matching: vectores de hasta 1 000 textos (de 1 a 8 000 caracteres), en el mismo orden. |

Errores: `401 {"detail": "Clave de API no válida."}`, `422` con el campo que falla y `500
{"detail": "Error interno del servicio."}` (sin detalles). `/matching/evaluar` ya no existe aquí (404).

**Trazabilidad:** la cabecera `X-Request-Id` se acepta (o se genera), se devuelve en la respuesta y aparece en cada
línea del registro (`[peticion=…]`). El microservicio de matching reenvía la suya, así que una misma evaluación se
sigue en los dos registros.

### Cómo lee la experiencia

Los años de una competencia salen de los puestos donde se usó (o de "N años de experiencia con…" junto a ella).
Un puesto es una línea de la sección de experiencia con su periodo al principio o al final, en los formatos
habituales: "Cargo — Empresa (2020 – 2022)", "Cargo | Empresa ⇥ Mar. 2025 – Jul. 2025 (5 meses)" (fechas
alineadas a la derecha y duración), "Cargo — Empresa · ene. 2022 - actualidad · 4 años y 8 meses" (LinkedIn).
El mes final cuenta entero. Las líneas con viñeta son logros, no puestos ("• Superé la cuota en 2024"), salvo
que el CV escriba también sus puestos con viñetas.

## Matching y evaluación

Se movieron al microservicio de matching (`../talentcloud-matching`): calificación, umbrales calibrados, motivos,
conjunto de evaluación y scripts de calibración. Sus pruebas ejecutan el código de este servicio en el mismo proceso
(`talentcloud-matching/evaluacion/fuente_local.py`) y comprueban que el resultado es el mismo que el del servicio
único de la Unidad I.

## Contrato con Laravel

Versión 1, congelada. `contrato/ejemplos/*.json` son la referencia compartida: `analisis_cv*.json` los validan
`tests/test_contrato.py` y `talentcloud/tests/Feature/Ia/ServicioIaTest.php`; `evidencias*.json`, este servicio y
`talentcloud-matching/tests/test_contrato.py`. Cambiar un contrato exige subir la versión en ambos lados.

## Estructura

```
src/talentcloud_ai/
  api/             rutas FastAPI, dependencias (clave de API, fecha de referencia, embedder) e identificador de petición
  contrato/        modelos Pydantic de entrada y salida (versionados): cv, embeddings, evidencias
  extraccion/      texto, secciones, competencias, experiencia, certificaciones, fragmentos, analizador
  embeddings/      interfaz Embedder: sentence-transformers (extra ml) y "determinista" (sin modelo, tests)
  casos_de_uso.py  lo que llaman las rutas: análisis de CV, embeddings y evidencias de requisitos
tests/datos/       CV de demostración y copia del catálogo de competencias de Laravel
```

## Privacidad

- Nunca se registra el cuerpo de las peticiones (contiene el CV); solo método, ruta, estado y duración.
- Los fragmentos para embeddings excluyen el encabezado (nombre, contacto), los datos personales y las
  referencias, y cualquier línea con correo, teléfono, URL de perfil o rasgos personales (`extraccion/privacidad.py`):
  el matching no usa nombre, género, edad, foto ni lugar de nacimiento.
- La documentación interactiva (`/docs`) se desactiva con `TALENTCLOUD_AI_ENTORNO=production`.
- En producción el servicio no arranca sin `TALENTCLOUD_AI_API_KEY`: sin clave aceptaría peticiones de
  cualquiera que lo alcance (fuera de producción, sin clave no la exige).

## Especificación OpenAPI

`uv run python scripts/exportar_openapi.py` escribe `docs/api/analisis.openapi.json` (raíz del repositorio) y su copia en `talentcloud/public/api/`, que se muestra en `/api/docs`, con ejemplos reales del contrato. `tests/test_openapi.py` falla si alguno de los dos archivos no está al día o si una ruta no documenta su `summary`, su `description`, el 401 o un ejemplo. Contrato escrito y manejo de errores: `talentcloud/docs/API.md`.
