# TalentCloud · microservicio de matching

Evalúa una postulación **requisito por requisito**: porcentaje, nivel («coincide», «revisar» o «no encontrado»),
el fragmento del CV que lo respalda y un motivo en lenguaje llano, más un puntaje ponderado y un resumen.
**Sugiere y explica; la decisión es del reclutador.**

No carga el modelo de IA ni lee el CV por su cuenta: se lo pide al **microservicio de análisis**
(`talentcloud-ai`), que es el único que carga el modelo. Aquí solo se califica y se explica.

```
Laravel ──POST /matching/evaluar──▶ matching ──POST /cv/evidencias──▶ análisis (modelo de IA)
                                             ──POST /embeddings─────▶
```

Sin base de datos ni estado: Laravel envía la vacante, sus requisitos y el texto del CV, y guarda la respuesta.

## Uso

Requiere Python 3.11 y [uv](https://docs.astral.sh/uv/). Para evaluar de verdad necesita el servicio de análisis
en marcha (por defecto en `http://127.0.0.1:8001`).

```bash
uv sync                                                                          # entorno según uv.lock
uv run uvicorn talentcloud_matching.main:app --app-dir src --port 8002           # http://127.0.0.1:8002/docs
uv run pytest                                                                    # pruebas (añadir --cov)
uv run ruff check . && uv run ruff format --check . && uv run mypy               # lo mismo que el CI
```

Las pruebas **no** necesitan el otro servicio: `evaluacion/fuente_local.py` ejecuta en el mismo proceso el código
de `../talentcloud-ai/src` con el embedder determinista. Por eso el repositorio debe tener las dos carpetas. Ese
código solo se usa en pruebas y mediciones: `src/` no importa `talentcloud_ai` y la imagen no lo incluye.

Configuración por variables de entorno con el prefijo `MATCHING_` (ver `.env.example`):

| Variable | Para qué |
| --- | --- |
| `MATCHING_ENTORNO` | `local`, `testing` o `production` (en producción exige las dos claves y apaga `/docs`). |
| `MATCHING_API_KEY` | Clave que debe enviar Laravel en `X-Api-Key`. |
| `MATCHING_ANALISIS_URL` | Dirección del servicio de análisis. |
| `MATCHING_ANALISIS_API_KEY` | Clave con la que se llama al servicio de análisis. |
| `MATCHING_ANALISIS_TIMEOUT` | Segundos de espera (20). |
| `MATCHING_AUTENTICACION_IAM` | En Cloud Run, envía al servicio de análisis un token de identidad de la cuenta de servicio (IAM `run.invoker`), solo a `https://*.run.app`. |
| `MATCHING_MODELO_ESPERADO` | Modelo para el que están calibrados los umbrales. |

## Endpoints

| Método | Ruta | Respuesta |
| --- | --- | --- |
| GET | `/health` | `{"estado": "ok" \| "degradado", "version": "2.0.0", "analisis": "ok" \| "sin_respuesta"}`. Sin clave. Consulta al servicio de análisis con 1 s como máximo (Laravel espera 2 s a este); el servicio arranca aunque ese no responda. |
| POST | `/matching/evaluar` | `MatchInput` → `MatchResult` (contrato versión 1, el mismo de la Unidad I). |

Errores: `401` sin clave o con una incorrecta; `422` con un cuerpo fuera de contrato; `503
{"detail": "El servicio de análisis no está disponible."}` si ese servicio no responde (tras un reintento ante
conexión o 5xx), rechaza la petición, responde fuera de contrato o usa otro modelo; `500` ante un error no previsto,
sin detalles. Laravel trata el 503 como fallo transitorio y usa su análisis básico.

**Trazabilidad:** la cabecera `X-Request-Id` se acepta (o se genera), se reenvía al servicio de análisis, se
devuelve en la respuesta y aparece en cada línea del registro (`[peticion=…]`). Con ella se sigue una misma
evaluación en los registros de Laravel, de este servicio y del de análisis.

## Cómo califica

Por requisito, `calificacion.py` decide con este orden de confianza:

1. **Coincidencia exacta** (la competencia o un sinónimo aparece en el CV): años acreditados frente a los pedidos,
   evidencia laboral frente a una lista de habilidades, y menciones dudosas («interés en aprender») a «Revisar».
2. **Similitud semántica** si el CV no la nombra: el fragmento más parecido de los que describen lo que la persona
   hizo, comparando el requisito completo, su nombre y su descripción. Nunca supera a una coincidencia exacta y un
   fragmento dudoso nunca da «Coincide».
3. **Sin evidencia**: 0 %; si es obligatorio, se dice en el motivo y en el resumen.

**Qué es IA y qué son reglas.** El modelo (`paraphrase-multilingual-MiniLM-L12-v2`, en el servicio de análisis)
convierte textos en vectores para comparar por significado. La detección por nombre o sinónimo, la lectura de años y
los porcentajes son reglas calibradas con el conjunto de evaluación.

## Evaluación y calibración

`evaluacion/conjunto.json` tiene 145 casos (29 requisitos × 5 CV de demostración). Los umbrales de similitud
(`src/talentcloud_matching/umbrales.py`) salen de `evaluacion/calibrar.py`, y una prueba exige que coincidan con el
informe `evaluacion/calibracion.json`. Los scripts usan el modelo real, así que se ejecutan con el entorno del
servicio de análisis:

```bash
# desde talentcloud-matching/ (en Windows, PYTHONPATH separado con «;»)
PYTHONPATH="src:.:../talentcloud-ai/src" uv run --project ../talentcloud-ai --extra ml python evaluacion/calibrar.py
php artisan talentcloud:evaluar-motor-basico    # desde talentcloud/ → evaluacion/predicciones_motor_basico.json
PYTHONPATH="src:.:../talentcloud-ai/src" uv run --project ../talentcloud-ai --extra ml python evaluacion/evaluar.py
```

## Contrato

Versión 1, la misma que usaba el servicio único: Laravel no cambió. `contrato/ejemplos/match_input.json` y
`match_result.json` los validan `tests/test_contrato.py` y `talentcloud/tests/Unit/Matching/ContratoTest.php`. Lo que
devuelve el servicio de análisis se valida con su ejemplo `talentcloud-ai/contrato/ejemplos/evidencias.json`.

## Imagen

```bash
docker build -t talentcloud/matching:2.0.0 .
```

Dos etapas, dependencias bloqueadas con `uv sync --frozen`, usuario sin privilegios (uid 10001), `PORT=8080`,
`HEALTHCHECK` a `/health` y `MATCHING_ENTORNO=production`.

## Estructura

```
src/talentcloud_matching/
  api/               rutas, dependencias (clave de API) e identificador de petición
  contrato/          matching (con Laravel) y evidencias/vectores (con el servicio de análisis)
  fuente.py          puerto FuenteDeEvidencia y AnalisisNoDisponible
  fuente_http.py     adaptador HTTP hacia el servicio de análisis (clave, traza, reintento, modelo esperado)
  evaluador.py       diagnóstico y resultado de cada requisito
  calificacion.py    porcentaje y razón; umbrales.py, valores calibrados
  semantica.py       fragmento más parecido a cada requisito (coseno)
  explicabilidad/    motivos y resumen en lenguaje llano
  calibracion.py, metricas.py, conjunto_de_evaluacion.py   medición (las usan evaluacion/ y las pruebas)
evaluacion/          conjunto, scripts, informes y fuente_local.py (solo pruebas y medición)
```

## Especificación OpenAPI

`uv run python scripts/exportar_openapi.py` escribe `docs/api/matching.openapi.json` (raíz del repositorio) y su copia en `talentcloud/public/api/`, que se muestra en `/api/docs`, con ejemplos reales del contrato. `tests/test_openapi.py` falla si alguno de los dos archivos no está al día o si una ruta no documenta su `summary`, su `description`, el 401 o un ejemplo. Contrato escrito y manejo de errores: `talentcloud/docs/API.md`.
