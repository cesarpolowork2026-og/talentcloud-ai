# Imágenes en Artifact Registry (Google Cloud)

Las cinco imágenes del sistema se publican en dos registros: `ghcr.io` (las usa el servidor) y **Artifact Registry** de Google Cloud (las usan Cloud Run y el laboratorio de Kubernetes).

| Dato | Valor |
| --- | --- |
| Proyecto | `moonlit-cistern-510915-s2` |
| Repositorio | `us-east4-docker.pkg.dev/moonlit-cistern-510915-s2/talentcloud` |
| Imágenes | `app`, `web`, `documentos`, `analisis`, `matching` |
| Etiquetas | la versión (`2.0.0`), el commit (`sha`) y `latest` |

## Cómo se publica

**Desde GitHub Actions** (flujo `despliegue`, botón *Run workflow*): construye las cinco imágenes y las sube a los dos registros. Para entrar a Google Cloud **no usa ninguna clave guardada**:

1. GitHub entrega a esa ejecución un token OIDC firmado que dice de qué repositorio viene (`permissions: id-token: write`).
2. `google-github-actions/auth` se lo presenta al proveedor `github` del grupo de identidades `github` (Workload Identity Federation).
3. El proveedor solo acepta tokens cuyo repositorio sea `cesarpolowork2026-og/talentcloud-ai` y los cambia por una credencial **temporal** (una hora) de la cuenta de servicio `publicador-imagenes`.
4. Esa cuenta tiene un solo permiso: `roles/artifactregistry.writer` **sobre el repositorio `talentcloud`**, no sobre el proyecto.

Así no hay ningún archivo de clave que se pueda filtrar, y un fork u otro repositorio no puede publicar aunque copie el flujo.

**Desde un equipo** (respaldo, por ejemplo si Actions no está disponible):

```bash
# bash (en PowerShell 5.1 la tubería altera el token: usar --password "$(gcloud auth print-access-token)")
gcloud auth print-access-token | docker login -u oauth2accesstoken --password-stdin us-east4-docker.pkg.dev
R=us-east4-docker.pkg.dev/moonlit-cistern-510915-s2/talentcloud
docker compose -f deploy/docker-compose.local.yml build app web documentos analisis matching
for n in app web documentos analisis matching; do
  docker tag talentcloud-local/$n:latest $R/$n:2.0.0
  docker push $R/$n:2.0.0
done
```

## Comprobar

```bash
gcloud artifacts docker images list us-east4-docker.pkg.dev/moonlit-cistern-510915-s2/talentcloud --include-tags
docker pull us-east4-docker.pkg.dev/moonlit-cistern-510915-s2/talentcloud/documentos:2.0.0
```

El repositorio es privado: para el `docker pull` hace falta una cuenta con `roles/artifactregistry.reader` (las cuentas de Cloud Run y del clúster lo reciben en WP-09 y WP-10).

## Cómo se creó (una sola vez)

```bash
P=moonlit-cistern-510915-s2; N=867427326897; REPO=cesarpolowork2026-og/talentcloud-ai

gcloud artifacts repositories create talentcloud --repository-format=docker --location=us-east4
gcloud iam service-accounts create publicador-imagenes
gcloud artifacts repositories add-iam-policy-binding talentcloud --location=us-east4 \
  --member="serviceAccount:publicador-imagenes@$P.iam.gserviceaccount.com" --role=roles/artifactregistry.writer

gcloud services enable sts.googleapis.com
gcloud iam workload-identity-pools create github --location=global
gcloud iam workload-identity-pools providers create-oidc github --location=global --workload-identity-pool=github \
  --issuer-uri=https://token.actions.githubusercontent.com \
  --attribute-mapping="google.subject=assertion.sub,attribute.repository=assertion.repository" \
  --attribute-condition="assertion.repository=='$REPO'"
gcloud iam service-accounts add-iam-policy-binding publicador-imagenes@$P.iam.gserviceaccount.com \
  --role=roles/iam.workloadIdentityUser \
  --member="principalSet://iam.googleapis.com/projects/$N/locations/global/workloadIdentityPools/github/attribute.repository/$REPO"
```

Si el repositorio de GitHub cambia de nombre o de dueño, hay que actualizar la condición del proveedor y el miembro de `workloadIdentityUser`.

**Costo:** el almacenamiento cuesta unos USD 0,10 por GB al mes, con 0,5 GB gratis. Las cinco imágenes de la versión 2.0.0 ocupan **1,1 GB** comprimidas (medido el 29-11-2026; 869 MB son de `analisis`, que incluye PyTorch y el modelo), unos USD 0,06 al mes. La federación de identidades y la cuenta de servicio no tienen costo. Para no acumular versiones, se pueden borrar las etiquetas por `sha` antiguas con `gcloud artifacts docker images delete`.
