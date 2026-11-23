# Documentación de las API

El contrato escrito (rutas, autenticación, ejemplos y manejo de errores) está en [`talentcloud/docs/API.md`](../../talentcloud/docs/API.md). Esta carpeta guarda las especificaciones OpenAPI y la colección de Postman.

| Archivo | Qué es | Cómo se actualiza |
| --- | --- | --- |
| `aplicacion.openapi.yaml` | API pública `/api/v1` de la aplicación | A mano. `DocumentacionDeLaApiTest` exige que documente exactamente las rutas de `talentcloud/routes/api.php`. |
| `documentos.openapi.json` | MS1 · documentos | `uv run python scripts/exportar_openapi.py` en `talentcloud-documentos/` |
| `analisis.openapi.json` | MS2 · análisis | Igual, en `talentcloud-ai/` |
| `matching.openapi.json` | MS3 · matching | Igual, en `talentcloud-matching/` |
| `TalentCloud.postman_collection.json`, `TalentCloud.postman_environment.json` | Colección (una carpeta por API) y entorno local | `python docs/api/generar_coleccion_postman.py` |
| `archivos/` | PDF de ejemplo (datos ficticios) y un `.txt` para probar el 415 | Fijos |

Las especificaciones se sirven en **`/api/docs`** (Swagger UI) desde `talentcloud/public/api/`, que es una copia de esta carpeta: los guiones de exportación escriben en las dos, y tras editar `aplicacion.openapi.yaml` hay que copiarlo (`cp docs/api/aplicacion.openapi.yaml talentcloud/public/api/`). Las pruebas de cada servicio (`tests/test_openapi.py`) y de Laravel fallan si alguna copia no está al día.

Los ejemplos de los microservicios salen de `contrato/ejemplos/` de cada uno, los mismos que validan pytest y Laravel; en análisis, los vectores se abrevian a 3 valores.

## Ejecutar la colección con newman

Con la aplicación (`composer dev`, puerto 8000) y los tres microservicios en marcha, cada uno con una clave:

```bash
cd talentcloud-documentos && DOCUMENTOS_API_KEY=clave-doc uv run uvicorn talentcloud_documentos.main:app --app-dir src --port 8003
cd talentcloud-ai && TALENTCLOUD_AI_API_KEY=clave-ana uv run uvicorn talentcloud_ai.main:app --app-dir src --port 8001
cd talentcloud-matching && MATCHING_API_KEY=clave-mat MATCHING_ANALISIS_API_KEY=clave-ana \
    uv run uvicorn talentcloud_matching.main:app --app-dir src --port 8002
```

Desde la raíz del repositorio:

```bash
npx newman@6.2.3 run docs/api/TalentCloud.postman_collection.json \
    -e docs/api/TalentCloud.postman_environment.json --working-dir docs/api \
    --env-var clave_documentos=clave-doc --env-var clave_analisis=clave-ana --env-var clave_matching=clave-mat
```

Resultado esperado: 0 fallos (78 peticiones y 201 comprobaciones, medidas el 23-11-2026). Cada petición comprueba su código de estado, algún campo de la respuesta y que se devuelva `X-Request-Id`; la colección envía uno propio (`postman-…`), que se puede buscar en los registros de los servicios.

- La última petición agota a propósito el límite de la API pública (60 por minuto y por IP) para comprobar el 429: antes de repetir la colección hay que esperar un minuto.
- Para otra máquina, se cambian las variables `url_*` del entorno (o con `--env-var url_aplicacion=…`). Las claves no se guardan en el entorno: se pasan al ejecutar.
- En Postman: *Import* de los dos archivos, elegir el entorno «TalentCloud AI · local», poner las claves y *Run collection*. Las peticiones con archivo buscan `archivos/…` en el directorio de trabajo de Postman (*Settings → General → Working directory*): apuntarlo a esta carpeta.
