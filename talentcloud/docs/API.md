# API de TalentCloud AI

Este documento es el contrato de las cuatro API del sistema:

| API | Quién la usa | Autenticación | Especificación OpenAPI |
|---|---|---|---|
| API pública `/api/v1` (aplicación) | Cualquiera: portales, apps, agregadores | Ninguna | `docs/api/aplicacion.openapi.yaml` (escrita a mano) |
| MS1 · documentos | Solo la aplicación | `X-Api-Key` | `docs/api/documentos.openapi.json` |
| MS2 · análisis | La aplicación y MS3 | `X-Api-Key` | `docs/api/analisis.openapi.json` |
| MS3 · matching | Solo la aplicación | `X-Api-Key` | `docs/api/matching.openapi.json` |

- **Documentación interactiva:** `/api/docs` (en producción `https://talentcloudia.online/api/docs`) muestra las cuatro con Swagger UI; desde ahí se puede probar la API pública.
- **Colección de Postman** con pruebas de cada ruta y de sus errores: `docs/api/` (cómo ejecutarla, en `docs/api/README.md`).
- Las especificaciones de los microservicios se generan desde su código (`scripts/exportar_openapi.py` en cada uno) con ejemplos reales del contrato, y una prueba de cada servicio falla si el archivo publicado no está al día.

## API pública (v1)

API pública y **de solo lectura** con las vacantes abiertas, es decir, lo mismo que muestra la bolsa de empleos (`/empleos`). Sirve para que otras aplicaciones (un portal de empleo, una app móvil, un agregador) consulten las ofertas sin pasar por las pantallas.

- **URL base:** `https://talentcloudia.online/api/v1` (en local, `http://localhost:8000/api/v1`).
- **Formato:** JSON en UTF-8. Los errores también responden JSON.
- **Autenticación:** ninguna. Solo se expone información que ya es pública; no hay endpoints de escritura ni de datos de candidatos o de empresas.
- **Límite:** 60 peticiones por minuto y por IP. Al excederlo responde `429`.
- **Qué nunca devuelve:** borradores, vacantes cerradas, vacantes de empresas suspendidas, postulaciones, candidatos, CV ni datos internos.

### Endpoints

| Método | Ruta | Descripción |
|---|---|---|
| GET | `/salud` | Comprueba que la API y la base de datos responden. |
| GET | `/vacantes` | Lista paginada de vacantes abiertas, con filtros. |
| GET | `/vacantes/{id}` | Detalle de una vacante abierta (incluye la descripción). |

Cualquier otro método sobre estas rutas (`POST`, `PUT`, `DELETE`) responde `405`.

#### GET /salud

```bash
curl https://talentcloudia.online/api/v1/salud
```

```json
{ "estado": "ok", "base_de_datos": true, "version": "v1" }
```

Si no llega a la base de datos responde `503` con `{"estado": "degradado", "base_de_datos": false}`.

#### GET /vacantes

Parámetros de consulta (todos opcionales):

| Parámetro | Tipo | Descripción |
|---|---|---|
| `q` | texto, máx. 100 | Busca en título, ubicación y nombre de la empresa. No distingue mayúsculas ni tildes. |
| `modalidad` | `remoto`, `presencial` o `hibrido` | Filtra por modalidad. |
| `por_pagina` | entero 1–50 (12 por defecto) | Tamaño de página. |
| `page` | entero | Número de página. |

Ordenadas de la más reciente a la más antigua.

```bash
curl "https://talentcloudia.online/api/v1/vacantes?modalidad=remoto&q=desarrollador&por_pagina=2"
```

```json
{
  "data": [
    {
      "id": 12,
      "titulo": "Desarrollador Frontend",
      "modalidad": "remoto",
      "ubicacion": null,
      "jornada": "completa",
      "puestos": 1,
      "experiencia_minima": 2,
      "sueldo": {
        "minimo": 4500,
        "maximo": 6500,
        "moneda": "PEN",
        "periodo": "mes",
        "texto": "S/ 4 500 – 6 500 al mes"
      },
      "publicada_en": "2026-10-02T08:45:00-05:00",
      "empresa": { "nombre": "Brío Retail", "sector": "Retail", "sitio_web": null },
      "requisitos": [
        { "competencia": "React", "tipo": "obligatorio", "anios_minimos": 2 },
        { "competencia": "TypeScript", "tipo": "obligatorio", "anios_minimos": null },
        { "competencia": "JavaScript", "tipo": "obligatorio", "anios_minimos": null },
        { "competencia": "Figma", "tipo": "deseable", "anios_minimos": null },
        { "competencia": "Git", "tipo": "deseable", "anios_minimos": null }
      ],
      "url": "https://talentcloudia.online/empleos/12"
    }
  ],
  "links": { "first": "…?page=1", "last": "…?page=2", "prev": null, "next": "…?page=2" },
  "meta": { "current_page": 1, "per_page": 2, "total": 3, "last_page": 2 }
}
```

(Respuesta real de la demostración; los valores cambian con los datos.)

#### GET /vacantes/{id}

Devuelve `{ "data": { … } }` con los mismos campos que el listado más `descripcion`.

```bash
curl https://talentcloudia.online/api/v1/vacantes/7
```

Si la vacante no existe **o no es pública** (borrador, cerrada, empresa suspendida) responde `404` con `{"mensaje": "Vacante no encontrada."}`; no se distingue un caso del otro.

### Campos de una vacante

| Campo | Tipo | Notas |
|---|---|---|
| `id` | entero | |
| `titulo` | texto | |
| `modalidad` | texto | `remoto`, `presencial`, `hibrido`. |
| `ubicacion` | texto o `null` | En remoto es una cobertura opcional; en presencial/híbrido siempre viene. |
| `jornada` | texto o `null` | `completa` o `parcial`; `null` = no indicada. |
| `puestos` | número | Cuántas personas se contratan con esta vacante (1 a 50). |
| `experiencia_minima` | número o null | Años de experiencia laboral que pide la vacante (1 a 30); null si no pide. |
| `sueldo.minimo` / `sueldo.maximo` | entero o `null` | Soles (`PEN`) al mes, sin descuentos. Ambos `null` = a convenir. |
| `sueldo.texto` | texto o `null` | Lectura humana del rango. |
| `publicada_en` | fecha ISO 8601 | |
| `empresa` | objeto | `nombre`, `sector`, `sitio_web`. |
| `requisitos` | lista | `competencia`, `tipo` (`obligatorio`/`deseable`), `anios_minimos` (o `null`). |
| `descripcion` | texto | Solo en el detalle. |
| `url` | texto | Página pública de la vacante, desde donde se postula. |

### Errores de la API pública

| Código | Cuándo | Cuerpo |
|---|---|---|
| 404 | Vacante no pública o ruta inexistente | `{"mensaje": "…"}` |
| 405 | Método no permitido (la API es de solo lectura) | `{"message": "…"}` |
| 422 | Parámetro inválido, p. ej. `modalidad=volando` o `por_pagina=500` | `{"message": "El valor seleccionado en modalidad no es válido.", "errors": {"modalidad": ["…"]}}` (en español) |
| 429 | Más de 60 peticiones por minuto | `{"message": "Too Many Attempts."}` con la cabecera `Retry-After` |
| 503 | `/salud` sin acceso a la base de datos | ver arriba |

### Decisiones de diseño

- **Versionada en la ruta (`/v1`)**: un cambio que rompa el contrato crea `/v2` sin afectar a quien use `/v1`.
- **Misma lectura que la web**: usa `VacanteRepository::publicadas()`, así que cualquier regla de qué es público (por ejemplo, que la empresa esté activa) se aplica a la vez en la web y en la API.
- **Lista blanca de campos** (`VacantePublicaResource`): lo que no está escrito allí no sale, por eso añadir una columna a la base no filtra datos por accidente.
- **Sin sesión ni cookies**: la API no usa el grupo `web`, así que no hay CSRF ni contexto de empresa; el aislamiento entre empresas no depende de ella.
- **Escritura y datos privados** (postular, ver mis postulaciones) quedan para una versión con autenticación por token; hoy se hacen solo desde la aplicación web.

### Pruebas

`tests/Feature/Api/VacantesApiTest.php` cubre: solo vacantes abiertas de empresas activas, lista blanca de campos, filtros, validación (422), detalle, 404 de vacantes no públicas, errores en JSON, límite de peticiones y solo lectura.

`tests/Feature/Api/DocumentacionDeLaApiTest.php` comprueba que `/api/docs` responde sin sesión, que los archivos servidos son los de `docs/api/` y que `aplicacion.openapi.yaml` documenta exactamente las rutas registradas en `routes/api.php`.

## Microservicios (internos)

Tres servicios FastAPI sin estado ni base de datos. No se publican a internet: la aplicación los llama por la red interna (en Docker, `http://documentos:8080`, `http://analisis:8080` y `http://matching:8080`; en desarrollo, los puertos 8003, 8001 y 8002).

**Reglas comunes**

- **Autenticación:** cabecera `X-Api-Key` con la clave del servicio (`DOCUMENTOS_API_KEY`, `TALENTCLOUD_AI_API_KEY`, `MATCHING_API_KEY`), comparada en tiempo constante. En producción el servicio no arranca sin clave. `GET /health` no la pide.
- **Trazabilidad:** si la petición trae `X-Request-Id` válido el servicio lo usa; si no, crea uno. Lo devuelve en la respuesta y lo escribe en cada línea de su registro (`[peticion=…]`). La aplicación envía el de la petición o del trabajo en curso, así que una misma operación se sigue en los cuatro registros.
- **Versión del contrato:** cada cuerpo JSON lleva `"version": 1`. Las entradas toleran campos que no conocen; las salidas son estrictas. Un cambio incompatible sube la versión en los dos lados.
- **Privacidad:** los registros llevan solo metadatos (ruta, estado, tiempo, tamaños), nunca el texto del CV ni el nombre del archivo.
- **Documentación propia:** `/docs` y `/openapi.json` en desarrollo; desactivadas en producción (la publicada está en `/api/docs`).

### MS1 · documentos

| Método | Ruta | Descripción |
|---|---|---|
| GET | `/health` | `{"estado": "ok", "version": "2.0.0", "formatos": ["pdf", "docx"], "max_kb": 5120}` |
| POST | `/documentos/extraer` | `multipart/form-data` con un único campo `archivo` (PDF o DOCX, hasta 5 MB). Devuelve el texto sin normalizar. |

```bash
curl -H "X-Api-Key: $DOCUMENTOS_API_KEY" -F "archivo=@docs/api/archivos/cv-ejemplo.pdf" http://localhost:8003/documentos/extraer
```

```json
{ "version": 1, "formato": "pdf", "texto": "Rosa Quintana Paredes\nDesarrolladora backend\nPERFIL\n…", "caracteres": 354, "paginas": 1, "sha256": "aea6ef49…" }
```

- El formato se decide por el **contenido** (`%PDF-` o un ZIP con `word/document.xml`), no por el nombre ni el tipo declarado.
- `paginas` solo en PDF (`null` en DOCX); se lee el texto de las primeras 50 páginas.
- El archivo se lee en memoria con un tope y nunca se escribe en disco. Las tablas de Word se leen en orden, con las celdas separadas por ` | `.

### MS2 · análisis

| Método | Ruta | Entrada → salida |
|---|---|---|
| GET | `/health` | Estado, versión, modelo y dimensiones (384). Responde cuando el modelo está en memoria. |
| POST | `/cv/analizar` | `{version, cv: {id, texto}, catalogo: [{id, nombre, sinonimos}]}` → secciones, competencias (cada una con `evidencia`, `seccion`, `anios`, `dudosa`), experiencia total, cargos, certificaciones y fragmentos con su `embedding` |
| POST | `/cv/evidencias` | `{version, cv, requisitos}` → por requisito, si el CV lo menciona (con años y evidencia), y los fragmentos descriptivos con vector. La usa MS3. |
| POST | `/requisitos/embeddings` | `{version, textos: [{id, texto}]}` → un vector por requisito, con el mismo `id` (la aplicación los guarda en pgvector) |
| POST | `/embeddings` | `{version, textos: [texto]}` → `vectores` en el mismo orden. La usa MS3. |

```bash
curl -H "X-Api-Key: $TALENTCLOUD_AI_API_KEY" -H "Content-Type: application/json" \
     -d @talentcloud-ai/contrato/ejemplos/analisis_cv_input.json http://localhost:8001/cv/analizar
```

```json
{
  "version": 1,
  "competencias": [
    { "competencia_id": 1, "nombre": "Python", "anios": 4.0, "evidencia": "Ingeniera de datos con 4 años de experiencia con Python.", "seccion": "perfil", "dudosa": false }
  ],
  "experiencia_total_anios": 3.7,
  "modelo_embeddings": "paraphrase-multilingual-MiniLM-L12-v2"
}
```

(Abreviado: la respuesta trae también secciones, cargos, certificaciones y fragmentos.) Toda salida lleva el fragmento del CV que la respalda. Los fragmentos para embeddings excluyen el encabezado y los datos personales. Ejemplos completos de entrada y salida en `talentcloud-ai/contrato/ejemplos/`.

### MS3 · matching

| Método | Ruta | Descripción |
|---|---|---|
| GET | `/health` | `{"estado": "ok" o "degradado", "version": "2.0.0", "analisis": "ok" o "sin_respuesta"}`. `degradado` = responde, pero no puede calificar. |
| POST | `/matching/evaluar` | `{version, postulacion_id, vacante: {titulo, descripcion}, requisitos: [{id, competencia, sinonimos, tipo, peso, anios_minimos, descripcion}], cv: {id, texto}}` → `{version, score, motor, resumen, requisitos: [{requisito_id, competencia, porcentaje, nivel, evidencia, motivo}]}` |

```json
{
  "version": 1,
  "score": 78.0,
  "motor": "http",
  "resumen": "Coincide en 4 de 6 requisitos (Java, Spring Boot, PostgreSQL y Docker). Para revisar: Kubernetes. Sin evidencia: Certificación AWS.",
  "requisitos": [
    { "requisito_id": 1, "competencia": "Java", "porcentaje": 94, "nivel": "coincide",
      "evidencia": "Desarrolladora backend con 5 años de experiencia con Java en proyectos backend de producción.",
      "motivo": "Coincidencia exacta: el CV acredita 5 años con Java (se piden 3)." }
  ]
}
```

- Un resultado por requisito enviado; `nivel` es `coincide`, `revisar` o `no_encontrado`.
- La coincidencia exacta manda; la similitud semántica solo cubre requisitos que el CV no nombra y nunca da «coincide» con un fragmento dudoso.
- El puntaje ordena y explica: **la decisión es siempre del reclutador**.
- Para leer el CV llama a MS2 (`/cv/evidencias` y `/embeddings`) con su propia clave y el mismo `X-Request-Id`, con hasta 2 intentos. Ejemplos completos en `talentcloud-matching/contrato/ejemplos/`.

## Manejo de errores

Los microservicios responden siempre JSON con `detail` (y MS1, además, un `codigo` estable). Si un servicio falla, la aplicación sigue funcionando.

| Servicio | Código | Cuándo | Qué hace la aplicación |
|---|---|---|---|
| Todos | 401 | Falta `X-Api-Key` o no es válida | Error de configuración (ver abajo, por servicio) |
| Todos | 422 | Cuerpo fuera de contrato (validación de FastAPI: `detail` es la lista de campos) | Error de configuración (ver abajo, por servicio) |
| Todos | 500 | Error no controlado (`{"detail": "Error interno del servicio."}`, sin detalles internos) | Fallo transitorio |
| Todos | sin respuesta | Caído o fuera de tiempo (30 s; conexión, 5 s) | Fallo transitorio |
| MS1 | 413 `demasiado_grande` | Más de 5 MB | El CV queda en error: «El archivo supera el tamaño permitido.» |
| MS1 | 415 `formato_no_admitido` | No es PDF ni DOCX | El CV queda en error con el mensaje de formato |
| MS1 | 422 `ilegible` | Dañado, cifrado con contraseña o vacío | El CV queda en error con el mensaje del lector |
| MS1 | 422 `comprimido_sospechoso` | Word con más de 1 000 entradas o más de 50 MB descomprimido | El CV queda en error con el mensaje de Word |
| MS1 | 422 `sin_archivo` | Sin campo `archivo`, más de uno o no es multipart | Error de configuración |
| MS3 | 503 | MS2 no responde | Fallo transitorio |

Qué hace la aplicación según el servicio:

- **MS1 (documentos):** ante un error de configuración o un fallo transitorio, lee el CV con su lector local (mismo resultado) y lo anota como `WARNING`. Los cuatro rechazos del archivo (413, 415, 422 `ilegible` y `comprimido_sospechoso`) dejan el CV en error con los mensajes de la aplicación.
- **MS2 (análisis del CV y embeddings):** un fallo transitorio deja el trabajo en la cola, que lo reintenta más tarde. Un error de configuración (401, 422) no se reintenta: el trabajo falla y aparece en «Calidad de la IA». En los dos casos el CV sigue procesado y el matching puede hacerse con el análisis básico.
- **MS3 (matching):** cualquier fallo (transitorio como `WARNING`, de configuración como `ERROR`) da el análisis básico (`match_motor = fake`), que después rehace `php artisan talentcloud:recalcular-matching --solo-basicos`.

La aplicación **nunca muestra el texto que llega por la red**: traduce cada caso a sus propios mensajes. Cada fallo queda en el registro con su `X-Request-Id`.
