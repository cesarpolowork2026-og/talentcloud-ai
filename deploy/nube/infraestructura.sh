#!/usr/bin/env bash
# Cimientos del producto en Google Cloud. Idempotente: lo que ya existe no se toca ni se duplica.
# Lo ejecuta el flujo «nube · infraestructura» (cuenta tc-infraestructura, con aprobación manual).
#   SECO=1 ./infraestructura.sh   -> muestra lo que haría sin cambiar nada
#
# Orden: APIs → red (subred, NAT, firewall, acceso privado a servicios) → Cloud SQL → bucket → Artifact Registry →
# cuentas de servicio y permisos → IP del balanceador. Los secretos y sus valores los crea arranque-gcp.sh en local.
source "$(dirname "$0")/comun.sh"

RED_ID="projects/${PROYECTO}/global/networks/${RED}"

paso "APIs"
cambiar gc services enable \
  artifactregistry.googleapis.com cloudtrace.googleapis.com clouderrorreporting.googleapis.com \
  compute.googleapis.com iam.googleapis.com iap.googleapis.com logging.googleapis.com monitoring.googleapis.com \
  run.googleapis.com secretmanager.googleapis.com servicenetworking.googleapis.com sqladmin.googleapis.com \
  storage.googleapis.com

paso "Red privada"
asegurar "red $RED" "gc compute networks describe $RED" -- \
  gc compute networks create "$RED" --subnet-mode=custom
asegurar "subred $SUBRED" "gc compute networks subnets describe $SUBRED --region=$REGION" -- \
  gc compute networks subnets create "$SUBRED" --network="$RED" --region="$REGION" --range="$SUBRED_RANGO" \
  --enable-private-ip-google-access
asegurar "router" "gc compute routers describe talentcloud --region=$REGION" -- \
  gc compute routers create talentcloud --network="$RED" --region="$REGION"
asegurar "Cloud NAT" "gc compute routers nats describe talentcloud --router=talentcloud --region=$REGION" -- \
  gc compute routers nats create talentcloud --router=talentcloud --region="$REGION" \
  --auto-allocate-nat-external-ips --nat-all-subnet-ip-ranges --enable-logging --log-filter=ERRORS_ONLY
asegurar "firewall SSH por IAP" "gc compute firewall-rules describe talentcloud-iap-ssh" -- \
  gc compute firewall-rules create talentcloud-iap-ssh --network="$RED" --direction=INGRESS \
  --source-ranges=35.235.240.0/20 --target-tags=talentcloud-workers --allow=tcp:22
asegurar "rango para servicios gestionados" "gc compute addresses describe $RANGO_SERVICIOS --global" -- \
  gc compute addresses create "$RANGO_SERVICIOS" --global --purpose=VPC_PEERING --prefix-length=20 --network="$RED"
if grep -q servicenetworking <<<"$(gc services vpc-peerings list --network="$RED" --format='value(service)' 2>/dev/null || true)"; then
  info "ya existe: conexión privada con servicios gestionados"
else
  cambiar gc services vpc-peerings connect --service=servicenetworking.googleapis.com \
    --ranges="$RANGO_SERVICIOS" --network="$RED"
fi

paso "Cloud SQL (PostgreSQL 17, solo IP privada) — tarda 10–15 minutos la primera vez"
asegurar "instancia $SQL_INSTANCIA" "gc sql instances describe $SQL_INSTANCIA" -- \
  gc sql instances create "$SQL_INSTANCIA" \
  --database-version=POSTGRES_17 --edition=ENTERPRISE --tier="$SQL_TIPO" \
  --zone="$ZONA" --availability-type=ZONAL \
  --storage-type=SSD --storage-size=10 --storage-auto-increase --storage-auto-increase-limit=50 \
  --no-assign-ip --network="$RED_ID" --enable-google-private-path --ssl-mode=ENCRYPTED_ONLY \
  --backup-start-time=08:00 --enable-point-in-time-recovery --retained-transaction-log-days=7 \
  --retained-backups-count=7 \
  --maintenance-window-day=SUN --maintenance-window-hour=9 --maintenance-release-channel=production \
  --insights-config-query-insights-enabled \
  --database-flags=log_min_duration_statement=1000 \
  --deletion-protection   # (sql instances create no acepta --labels fuera de beta)
asegurar "base $SQL_BASE" "gc sql databases describe $SQL_BASE --instance=$SQL_INSTANCIA" -- \
  gc sql databases create "$SQL_BASE" --instance="$SQL_INSTANCIA"

# Usuario dueño del esquema: su contraseña sale de Secret Manager y no se imprime. El de la app (solo datos) lo
# crea el Job de migraciones con `talentcloud:preparar-usuario-app`.
if grep -qx "$SQL_USUARIO_MIGRACIONES" <<<"$(gc sql users list --instance="$SQL_INSTANCIA" --format='value(name)' 2>/dev/null || true)"; then
  info "ya existe: usuario $SQL_USUARIO_MIGRACIONES"
elif [ "$SECO" = "1" ]; then
  info "[seco] gcloud sql users create $SQL_USUARIO_MIGRACIONES --password=<secreto db-migraciones>"
else
  CLAVE=$(gc secrets versions access latest --secret=db-migraciones)
  ocultar "$CLAVE"
  info "\$ gcloud sql users create $SQL_USUARIO_MIGRACIONES --password=<secreto db-migraciones>"
  gc sql users create "$SQL_USUARIO_MIGRACIONES" --instance="$SQL_INSTANCIA" --password="$CLAVE"
  unset CLAVE
fi

paso "Bucket de archivos (privado, en Chile)"
asegurar "bucket $BUCKET" "gc storage buckets describe gs://$BUCKET" -- \
  gc storage buckets create "gs://$BUCKET" --location="$REGION" --default-storage-class=STANDARD \
  --uniform-bucket-level-access --public-access-prevention --soft-delete-duration=7d \
  --labels=servicio=archivos,componente=datos
# Las subidas temporales que nadie guardó se borran al día (la limpieza de Livewire está apagada en GCS).
cambiar gc storage buckets update "gs://$BUCKET" --lifecycle-file="$NUBE_DIR/politicas/bucket-ciclo-de-vida.json"

paso "Artifact Registry"
asegurar "repositorio talentcloud" "gc artifacts repositories describe talentcloud --location=$REGION" -- \
  gc artifacts repositories create talentcloud --repository-format=docker --location="$REGION" \
  --description="Imágenes de TalentCloud AI" --labels=servicio=imagenes,componente=plataforma
cambiar gc artifacts repositories set-cleanup-policies talentcloud --location="$REGION" \
  --policy="$NUBE_DIR/politicas/registro-limpieza.json"

paso "Cuentas de servicio (una por pieza, sin claves JSON)"
declare -A CUENTAS=(
  [tc-web]="TalentCloud · web (Cloud Run)"
  [tc-workers]="TalentCloud · workers y programador (Compute Engine)"
  [tc-migraciones]="TalentCloud · migraciones (Cloud Run Job)"
  [tc-analisis]="TalentCloud · servicio de análisis"
  [tc-matching]="TalentCloud · servicio de matching"
  [tc-documentos]="TalentCloud · servicio de documentos"
)
for cuenta in "${!CUENTAS[@]}"; do
  asegurar "cuenta $cuenta" "gc iam service-accounts describe $cuenta@$PROYECTO.iam.gserviceaccount.com" -- \
    gc iam service-accounts create "$cuenta" --display-name="${CUENTAS[$cuenta]}"
done

# Una cuenta recién creada tarda unos segundos en poder recibir permisos.
[ "$SECO" = "1" ] || sleep 20

paso "Permisos mínimos"
# Qué secretos lee cada cuenta.
declare -A SECRETOS_DE=(
  [$CUENTA_WEB]="app-key db-app mail-password clave-analisis clave-matching clave-documentos-gcp clave-documentos-aws stripe-clave stripe-webhook"
  [$CUENTA_WORKERS]="app-key db-app mail-password clave-analisis clave-matching clave-documentos-gcp clave-documentos-aws stripe-clave stripe-webhook"
  [$CUENTA_MIGRACIONES]="app-key db-migraciones db-app demo-password mail-password clave-analisis clave-matching clave-documentos-gcp clave-documentos-aws stripe-clave stripe-webhook"
  [$CUENTA_ANALISIS]="clave-analisis"
  [$CUENTA_MATCHING]="clave-matching clave-analisis"
  [$CUENTA_DOCUMENTOS]="clave-documentos-gcp"
)
for cuenta in "${!SECRETOS_DE[@]}"; do
  for secreto in ${SECRETOS_DE[$cuenta]}; do
    cambiar gc secrets add-iam-policy-binding "$secreto" --member="serviceAccount:$cuenta" \
      --role=roles/secretmanager.secretAccessor --format=none
  done
done
# Conectarse a Cloud SQL y leer/escribir SOLO en el bucket de archivos: web, workers y migraciones.
for cuenta in "$CUENTA_WEB" "$CUENTA_WORKERS" "$CUENTA_MIGRACIONES"; do
  cambiar gc projects add-iam-policy-binding "$PROYECTO" --member="serviceAccount:$cuenta" \
    --role=roles/cloudsql.client --condition=None --format=none
  cambiar gc storage buckets add-iam-policy-binding "gs://$BUCKET" --member="serviceAccount:$cuenta" \
    --role=roles/storage.objectUser --format=none
done
# Las VM de workers: descargar la imagen y enviar sus registros y métricas (Cloud Run lo hace por su cuenta).
cambiar gc artifacts repositories add-iam-policy-binding talentcloud --location="$REGION" \
  --member="serviceAccount:$CUENTA_WORKERS" --role=roles/artifactregistry.reader --format=none
for rol in roles/logging.logWriter roles/monitoring.metricWriter; do
  cambiar gc projects add-iam-policy-binding "$PROYECTO" --member="serviceAccount:$CUENTA_WORKERS" \
    --role="$rol" --condition=None --format=none
done
# La cuenta de despliegue usa (actúa como) las cuentas de cada pieza, y nada más.
for cuenta in "$CUENTA_WEB" "$CUENTA_WORKERS" "$CUENTA_MIGRACIONES" "$CUENTA_ANALISIS" "$CUENTA_MATCHING" "$CUENTA_DOCUMENTOS"; do
  cambiar gc iam service-accounts add-iam-policy-binding "$cuenta" --member="serviceAccount:$CUENTA_DESPLIEGUE" \
    --role=roles/iam.serviceAccountUser --format=none
done
cambiar gc artifacts repositories add-iam-policy-binding talentcloud --location="$REGION" \
  --member="serviceAccount:$CUENTA_DESPLIEGUE" --role=roles/artifactregistry.writer --format=none
# Lee la clave de Lambda para pasársela a AWS al desplegar.
cambiar gc secrets add-iam-policy-binding clave-documentos-aws --member="serviceAccount:$CUENTA_DESPLIEGUE" \
  --role=roles/secretmanager.secretAccessor --format=none

paso "IP global del balanceador (se reserva antes para el DNS y TRUSTED_PROXIES)"
asegurar "IP talentcloud-balanceador" "gc compute addresses describe talentcloud-balanceador --global" -- \
  gc compute addresses create talentcloud-balanceador --global --ip-version=IPV4
info "IP: $(gc compute addresses describe talentcloud-balanceador --global --format='value(address)' 2>/dev/null || echo '(aún no existe)')"

paso "Listo"
