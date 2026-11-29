# MS1 · documentos en Cloud Run

El microservicio de documentos (`talentcloud-documentos/`) corre también en **Cloud Run**, el servicio de contenedores sin servidor de Google Cloud.

| Dato | Valor |
| --- | --- |
| Dirección | https://talentcloud-documentos-867427326897.us-east4.run.app |
| Región | `us-east4` (la misma que Artifact Registry) |
| Imagen | `us-east4-docker.pkg.dev/moonlit-cistern-510915-s2/talentcloud/documentos:2.0.0` |
| Recursos | 1 vCPU, 512 MiB, 10 peticiones a la vez por instancia, 60 s como máximo por petición |
| Escala | de **0** a 2 instancias |
| Cuenta de servicio | `talentcloud-documentos` (sin roles en el proyecto; solo lee su secreto) |
| Clave | Secret Manager `documentos-api-key`, entregada como `DOCUMENTOS_API_KEY` |

## Por qué este componente

Convierte los CV en texto: recibe trabajo a ráfagas (cuando alguien sube un CV), no guarda estado ni escribe en disco, y no carga ningún modelo. Por eso encaja con Cloud Run: arranca en segundos, **escala a cero** cuando nadie sube archivos (no cobra mientras está apagado) y crea otra instancia si llegan muchos a la vez. El servicio de análisis, en cambio, carga un modelo de casi 1 GB en memoria y arrancaría en frío en cada ráfaga; se queda en el servidor.

## Seguridad

- `--allow-unauthenticated` es deliberado: la aplicación corre en el servidor de OVH, que no tiene identidad de Google, así que el control de acceso lo hace la clave `X-Api-Key` (comparada en tiempo constante). Sin clave o con una clave falsa responde 401.
- Con `DOCUMENTOS_ENTORNO=production` el servicio no arranca sin clave y apaga `/docs` y `/openapi.json` (404).
- La clave no está en la imagen, en el repositorio ni en la línea de comandos: Cloud Run la lee de Secret Manager al arrancar, y solo la cuenta `talentcloud-documentos` puede leerla.
- Los registros llevan solo metadatos (formato, bytes, caracteres, páginas, tiempos) y el `X-Request-Id`, nunca el texto ni el nombre del archivo. Se ven en *Cloud Run → talentcloud-documentos → Registros* o con:
  ```bash
  gcloud logging read 'resource.type=cloud_run_revision AND resource.labels.service_name=talentcloud-documentos' --limit=20 --format='value(timestamp,textPayload)'
  ```

## Cómo se creó

```bash
P=moonlit-cistern-510915-s2
gcloud services enable run.googleapis.com secretmanager.googleapis.com

# Secreto con una clave aleatoria (no queda en pantalla ni en el historial)
openssl rand -base64 32 | tr -d '=\n' | gcloud secrets create documentos-api-key --replication-policy=automatic --data-file=-

# Cuenta de servicio propia, sin roles de proyecto: solo puede leer su secreto
gcloud iam service-accounts create talentcloud-documentos
gcloud secrets add-iam-policy-binding documentos-api-key \
  --member="serviceAccount:talentcloud-documentos@$P.iam.gserviceaccount.com" --role=roles/secretmanager.secretAccessor

gcloud run deploy talentcloud-documentos \
  --image=us-east4-docker.pkg.dev/$P/talentcloud/documentos:2.0.0 \
  --region=us-east4 --memory=512Mi --cpu=1 --concurrency=10 --timeout=60 \
  --min-instances=0 --max-instances=2 \
  --service-account=talentcloud-documentos@$P.iam.gserviceaccount.com \
  --set-env-vars=DOCUMENTOS_ENTORNO=production \
  --set-secrets=DOCUMENTOS_API_KEY=documentos-api-key:latest \
  --allow-unauthenticated
```

El primer despliegue del proyecto falló con «internal error» al crear la revisión (la imagen sí se importó); repetir el mismo comando funcionó.

## Comprobar

```bash
U=https://talentcloud-documentos-867427326897.us-east4.run.app
curl -s $U/health                                                   # {"estado":"ok","version":"2.0.0",...}
curl -s -o /dev/null -w "%{http_code}\n" -X POST --data "" $U/documentos/extraer   # 401
K=$(gcloud secrets versions access latest --secret=documentos-api-key)
curl -s -H "X-Api-Key: $K" -F "archivo=@docs/api/archivos/cv-ejemplo.pdf" $U/documentos/extraer   # 200 con el texto
```

Un `POST` sin cuerpo lo corta el frente de Google con **411** antes de llegar al servicio: por eso el 401 se prueba con `--data ""` (o con un archivo y sin clave).

Medido el 29-11-2026 desde Lima: 401 sin clave o con clave falsa, 415 con un `.txt`, 404 en `/docs`, 200 con el PDF de ejemplo (354 caracteres, 10 ms dentro del servicio). Desde Laravel (`HttpServicioDeDocumentos`) la primera llamada tras escalar a cero tardó unos 4 s y las siguientes entre 0,5 y 0,6 s, casi todo red; el tiempo máximo de Laravel es 30 s (`DOCUMENTOS_TIMEOUT`).

## Usarlo desde la aplicación

En el `.env` del servidor:

```bash
DOCUMENTOS_HABILITADO=true
DOCUMENTOS_URL=https://talentcloud-documentos-867427326897.us-east4.run.app
DOCUMENTOS_API_KEY=<valor de: gcloud secrets versions access latest --secret=documentos-api-key>
```

y `docker compose -f docker-compose.prod.yml up -d app queue` para que lo lean. El contenedor `documentos` local puede seguir encendido como alternativa.

**Volver al contenedor local:** `DOCUMENTOS_URL=http://documentos:8080` y la clave de `DOCUMENTOS_API_KEY` que use ese contenedor. Si Cloud Run no respondiera, la aplicación ya lee el CV con su lector local (mismo texto) y lo anota como `WARNING` con el `X-Request-Id`.

## Actualizar

Nueva imagen publicada en Artifact Registry (ver `ARTIFACT_REGISTRY.md`), luego:

```bash
gcloud run deploy talentcloud-documentos --region=us-east4 \
  --image=us-east4-docker.pkg.dev/moonlit-cistern-510915-s2/talentcloud/documentos:<version>
```

Cloud Run crea una revisión nueva y le pasa el tráfico cuando responde. Para volver a la anterior: `gcloud run revisions list --service=talentcloud-documentos --region=us-east4` y `gcloud run services update-traffic talentcloud-documentos --region=us-east4 --to-revisions=<revision>=100`.

Cambiar la clave: `gcloud secrets versions add documentos-api-key --data-file=-`, volver a desplegar (lee `latest` al arrancar) y actualizar el `.env` del servidor.

## Costo

Con `--min-instances=0` solo cobra mientras atiende peticiones. La capa gratuita mensual de Cloud Run (180 000 vCPU-segundo, 360 000 GiB-segundo y 2 millones de peticiones) cubre de sobra el uso de una demostración: cada CV tarda menos de un segundo. Secret Manager: 6 versiones activas y 10 000 accesos al mes gratis. `--max-instances=2` pone un techo al gasto aunque alguien enviara muchas peticiones.

Para apagarlo del todo: `gcloud run services delete talentcloud-documentos --region=us-east4`.
