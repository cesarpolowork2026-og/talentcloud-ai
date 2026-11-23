# TalentCloud · microservicio de documentos

Recibe un CV en **PDF o DOCX** y devuelve su **texto**. Es el primer paso del análisis: Laravel le envía el archivo
que subió la persona y guarda el texto en `cvs.texto_extraido`; con ese texto trabajan después los microservicios de
análisis (`../talentcloud-ai`) y de matching (`../talentcloud-matching`).

```
Laravel (ExtraerTextoCv) ──POST /documentos/extraer (archivo)──▶ documentos ──▶ texto
```

**No guarda nada.** El archivo se procesa en memoria (nunca se escribe en disco), no hay base de datos y los
registros no contienen ni el nombre del archivo ni su texto. Si el servicio no responde, Laravel usa su lector local
y el CV se procesa igual.

## Uso

Requiere Python 3.11 y [uv](https://docs.astral.sh/uv/).

```bash
uv sync                                                                          # entorno según uv.lock
uv run uvicorn talentcloud_documentos.main:app --app-dir src --port 8003         # http://127.0.0.1:8003/docs
uv run pytest                                                                    # pruebas (añadir --cov)
uv run ruff check . && uv run ruff format --check . && uv run mypy               # lo mismo que el CI
```

```bash
curl -s -H "X-Api-Key: $CLAVE" -F "archivo=@cv.pdf" http://127.0.0.1:8003/documentos/extraer
```

Configuración por variables de entorno con el prefijo `DOCUMENTOS_` (ver `.env.example`):

| Variable | Para qué |
| --- | --- |
| `DOCUMENTOS_ENTORNO` | `local`, `testing` o `production` (en producción exige la clave y apaga `/docs`). |
| `DOCUMENTOS_API_KEY` | Clave que debe enviar Laravel en `X-Api-Key`. |
| `DOCUMENTOS_MAX_KB` | Tamaño máximo del archivo (5 120, el mismo que la subida de CV en Laravel). |
| `DOCUMENTOS_LOG_LEVEL` | Nivel de registro (`INFO`). |

## Endpoints

| Método | Ruta | Respuesta |
| --- | --- | --- |
| GET | `/health` | `{"estado": "ok", "version": "2.0.0", "formatos": ["pdf", "docx"], "max_kb": 5120}`. Sin clave. |
| POST | `/documentos/extraer` | `multipart/form-data` con un solo campo `archivo` → `TextoExtraido`. |

```json
{"version": 1, "formato": "pdf", "texto": "Marco Díaz\nDesarrollador backend…", "caracteres": 3412, "paginas": 2,
 "sha256": "9f2c…"}
```

`paginas` es `null` en un DOCX. El texto se devuelve **sin normalizar**: la normalización (espacios, saltos, caracteres
de control) y el mínimo de 40 caracteres siguen en Laravel (`LectorDeCv`), para que el resultado sea el mismo si el
texto viene de aquí o del lector local. Un PDF escaneado devuelve 200 con poco o ningún texto, y Laravel lo rechaza
con su mensaje de siempre.

Errores (cuerpo `{"detail": "…", "codigo": "…"}`; los mensajes son los del lector de Laravel):

| Código | `codigo` | Cuándo |
| --- | --- | --- |
| 401 | — | Falta la clave o no es válida (`{"detail": "Clave de API no válida."}`). Se comprueba antes de leer el archivo. |
| 413 | `demasiado_grande` | El archivo supera `DOCUMENTOS_MAX_KB`. Se rechaza por `Content-Length` antes de leerlo y, si no se declara, en cuanto se pasa. |
| 415 | `formato_no_admitido` | No es PDF ni DOCX. Se decide por el **contenido** (`%PDF-`, o un ZIP con `word/document.xml`); el nombre y el tipo declarado no cuentan. |
| 422 | `sin_archivo` | Falta el campo `archivo`, viene más de uno o el cuerpo no es `multipart/form-data`. |
| 422 | `ilegible` | Vacío, dañado o con contraseña de apertura. Un PDF cifrado solo para restringir permisos sí se lee. |
| 422 | `comprimido_sospechoso` | Un DOCX con más de 1 000 entradas o que se descomprimiría a más de 50 MB (bomba ZIP), los mismos topes que `ExtractorDocx` de Laravel. Se mira el índice del ZIP sin descomprimir nada. |
| 500 | — | Error no previsto, sin detalles (`{"detail": "Error interno del servicio."}`). |

**Trazabilidad:** la cabecera `X-Request-Id` se acepta (o se genera), se devuelve en la respuesta y aparece en cada
línea del registro (`[peticion=…]`). Lo único que se registra de un documento es el formato, los bytes, los
caracteres, las páginas y los milisegundos.

## Imagen

```bash
docker build -t talentcloud/documentos:2.0.0 .
docker run -p 8003:8080 -e DOCUMENTOS_API_KEY=… talentcloud/documentos:2.0.0
```

Dos etapas, dependencias bloqueadas con `uv sync --frozen`, usuario sin privilegios (uid 10001), `PORT=8080`,
`HEALTHCHECK` a `/health` y `DOCUMENTOS_ENTORNO=production`.

## Estructura

```
src/talentcloud_documentos/
  main.py            crear_app(settings): clave obligatoria en producción, X-Request-Id, errores
  rutas.py           GET /health, POST /documentos/extraer y la clave de API
  recepcion.py       lee el campo «archivo» con tope de tamaño y sin escribir en disco
  extraccion.py      bytes → TextoExtraido (formato, texto, páginas, sha256)
  deteccion.py       formato por el contenido
  extractor_pdf.py   pypdf
  extractor_docx.py  python-docx, después de revisar el índice del ZIP
  contrato.py        TextoExtraido, Salud, ErrorDeDocumento
  errores.py         motivos de rechazo con su código HTTP
  peticion.py        identificador de petición en los registros
tests/               documentos de prueba generados en memoria (conftest.py): no hay binarios en el repositorio
```

## Especificación OpenAPI

`uv run python scripts/exportar_openapi.py` escribe `docs/api/documentos.openapi.json` (raíz del repositorio) y su copia en `talentcloud/public/api/`, que se muestra en `/api/docs`, con ejemplos reales del contrato. `tests/test_openapi.py` falla si alguno de los dos archivos no está al día o si una ruta no documenta su `summary`, su `description`, el 401 o un ejemplo. Contrato escrito y manejo de errores: `talentcloud/docs/API.md`.
