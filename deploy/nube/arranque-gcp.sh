#!/usr/bin/env bash
# Arranque de Google Cloud: se ejecuta UNA vez, en local, por alguien con permisos de propietario del proyecto.
# Deja lo que GitHub Actions no puede crearse a sí mismo:
#   1. Las dos cuentas que usa GitHub (sin claves): tc-infraestructura (cimientos y apagado, entorno con aprobación)
#      y tc-despliegue (cada despliegue, permisos acotados).
#   2. Workload Identity Federation: GitHub presenta un token OIDC de la ejecución y Google lo cambia por una
#      credencial temporal, solo si viene de este repositorio y del entorno correcto.
#   3. Los secretos con sus valores: se generan aquí y van directo a Secret Manager; nunca se imprimen, nunca se
#      guardan en archivos ni pasan por GitHub. La clave de Resend se lee del .env local.
#   SECO=1 ./arranque-gcp.sh   -> muestra lo que haría sin cambiar nada
source "$(dirname "$0")/comun.sh"

ENV_LOCAL="$NUBE_DIR/../../talentcloud/.env"

paso "APIs que necesita la federación de identidades y la administración del proyecto"
cambiar gc services enable iam.googleapis.com iamcredentials.googleapis.com sts.googleapis.com \
  cloudresourcemanager.googleapis.com serviceusage.googleapis.com secretmanager.googleapis.com

paso "Cuentas de GitHub Actions"
asegurar "tc-infraestructura" "gc iam service-accounts describe $CUENTA_INFRAESTRUCTURA" -- \
  gc iam service-accounts create tc-infraestructura --display-name="GitHub Actions · infraestructura (con aprobación)"
asegurar "tc-despliegue" "gc iam service-accounts describe $CUENTA_DESPLIEGUE" -- \
  gc iam service-accounts create tc-despliegue --display-name="GitHub Actions · despliegue"

# Una cuenta recién creada tarda unos segundos en poder recibir roles.
[ "$SECO" = "1" ] || sleep 20

# Infraestructura: crea y borra recursos (red, base, bucket, cuentas, balanceador, alertas). Es amplia a propósito,
# por eso solo la usa el entorno «infraestructura», que exige aprobación manual en GitHub.
for rol in roles/compute.admin roles/cloudsql.admin roles/storage.admin roles/artifactregistry.admin \
           roles/secretmanager.admin roles/iam.serviceAccountAdmin roles/iam.serviceAccountUser \
           roles/resourcemanager.projectIamAdmin roles/serviceusage.serviceUsageAdmin \
           roles/servicenetworking.networksAdmin roles/run.admin roles/monitoring.editor roles/logging.configWriter; do
  cambiar gc projects add-iam-policy-binding "$PROYECTO" --member="serviceAccount:$CUENTA_INFRAESTRUCTURA" \
    --role="$rol" --condition=None --format=none
done

# Despliegue: publica imágenes y actualiza servicios, el Job y los workers. No crea redes, bases ni permisos.
# (Actuar como las cuentas de cada pieza y escribir en el registro se le da en infraestructura.sh, cuando existen.)
for rol in roles/run.admin roles/compute.instanceAdmin.v1 roles/compute.networkUser roles/compute.viewer \
           roles/cloudsql.viewer; do
  cambiar gc projects add-iam-policy-binding "$PROYECTO" --member="serviceAccount:$CUENTA_DESPLIEGUE" \
    --role="$rol" --condition=None --format=none
done

paso "Workload Identity Federation (GitHub → Google, sin claves)"
asegurar "pool github" "gc iam workload-identity-pools describe github --location=global" -- \
  gc iam workload-identity-pools create github --location=global --display-name="GitHub Actions"
asegurar "proveedor github" "gc iam workload-identity-pools providers describe github --workload-identity-pool=github --location=global" -- \
  gc iam workload-identity-pools providers create-oidc github --location=global --workload-identity-pool=github \
  --display-name="GitHub (talentcloud-ai)" --issuer-uri=https://token.actions.githubusercontent.com \
  --attribute-mapping="google.subject=assertion.sub,attribute.repository=assertion.repository,attribute.environment=assertion.environment,attribute.ref=assertion.ref" \
  --attribute-condition="assertion.repository=='${REPOSITORIO_GITHUB}'"

POOL="principalSet://iam.googleapis.com/projects/${NUMERO_PROYECTO}/locations/global/workloadIdentityPools/github"
cambiar gc iam service-accounts add-iam-policy-binding "$CUENTA_INFRAESTRUCTURA" \
  --role=roles/iam.workloadIdentityUser --member="${POOL}/attribute.environment/infraestructura" --format=none
cambiar gc iam service-accounts add-iam-policy-binding "$CUENTA_DESPLIEGUE" \
  --role=roles/iam.workloadIdentityUser --member="${POOL}/attribute.environment/produccion" --format=none

paso "Secretos (valores generados aquí; no se muestran)"
aleatorio() { local v; v=$(openssl rand -base64 48 | tr -d '\r\n/+='); printf '%s' "${v:0:48}"; }
leer_env() { grep -E "^$1=" "$ENV_LOCAL" | head -1 | cut -d= -f2- | sed -E 's/^"(.*)"$/\1/'; }

crear_secreto() {  # nombre, descripción, valor (por la entrada estándar)
  local nombre="$1" descripcion="$2"
  if gc secrets describe "$nombre" >/dev/null 2>&1; then
    info "ya existe: secreto $nombre (no se cambia su valor)"
    cat >/dev/null
    return
  fi
  if [ "$SECO" = "1" ]; then
    info "[seco] gcloud secrets create $nombre --data-file=-   # $descripcion"
    cat >/dev/null
    return
  fi
  info "\$ gcloud secrets create $nombre --data-file=-   # $descripcion"
  gc secrets create "$nombre" --replication-policy=user-managed --locations="$REGION" \
    --labels=servicio=secretos,componente=plataforma --data-file=- --format=none
}

printf 'base64:%s' "$(openssl rand -base64 32)" | crear_secreto app-key "APP_KEY de Laravel (propia de la nube)"
aleatorio | crear_secreto db-app "Contraseña de talentcloud_app (solo datos)"
aleatorio | crear_secreto db-migraciones "Contraseña de talentcloud_migraciones (dueño del esquema)"
aleatorio | crear_secreto clave-analisis "X-Api-Key del servicio de análisis"
aleatorio | crear_secreto clave-matching "X-Api-Key del servicio de matching"
aleatorio | crear_secreto clave-documentos-gcp "X-Api-Key de documentos en Cloud Run"
aleatorio | crear_secreto clave-documentos-aws "X-Api-Key de documentos en AWS Lambda"
# Contraseña de las cuentas de la demo en la nube (el README publica «password», que solo vale en local):
# letras y números, fácil de dictar en la sustentación. Se consulta con
#   gcloud secrets versions access latest --secret=demo-password --project=talentcloud-prod-2026
printf 'Nube%s26' "$(openssl rand -hex 6)" | crear_secreto demo-password "Contraseña de las cuentas de la demo"
RESEND=$(leer_env MAIL_PASSWORD)
[ -n "$RESEND" ] || error "No encontré MAIL_PASSWORD en talentcloud/.env"
printf '%s' "$RESEND" | crear_secreto mail-password "Clave SMTP de Resend"
unset RESEND

paso "Listo. Valores para GitHub (variables del repositorio, no son secretos):"
info "GCP_PROVEEDOR_WIF=$PROVEEDOR_WIF"
info "GCP_CUENTA_INFRAESTRUCTURA=$CUENTA_INFRAESTRUCTURA"
info "GCP_CUENTA_DESPLIEGUE=$CUENTA_DESPLIEGUE"
