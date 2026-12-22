# shellcheck shell=bash
# Configuración del despliegue en la nube (GCP + AWS). Sin secretos: solo nombres, tamaños y límites.
# La leen los scripts de deploy/nube y los flujos de GitHub Actions (.github/workflows/nube-*.yml).

# — Google Cloud —
PROYECTO=talentcloud-prod-2026
NUMERO_PROYECTO=669649358013
REGION=southamerica-west1            # Santiago de Chile: la región más cercana a Lima.
ZONA=southamerica-west1-a
REGISTRO="${REGION}-docker.pkg.dev/${PROYECTO}/talentcloud"

# Red privada
RED=talentcloud
SUBRED="talentcloud-${REGION}"
SUBRED_RANGO=10.10.0.0/20
RANGO_SERVICIOS=talentcloud-servicios-gestionados   # /20 para Cloud SQL con IP privada (Private Service Access)

# Base de datos
SQL_INSTANCIA=talentcloud-pg
SQL_TIPO=db-custom-1-3840            # 1 vCPU, 3,75 GB
SQL_BASE=talentcloud
SQL_USUARIO_MIGRACIONES=talentcloud_migraciones   # dueño del esquema (solo el Job de migraciones)
SQL_USUARIO_APP=talentcloud_app                   # solo datos (web y workers)

# Archivos (CV, fotos y subidas temporales)
BUCKET="${PROYECTO}-almacen"

# Dominios (uno por certificado). El primero es el principal: el que verifica el despliegue y vigila el monitoreo.
# www y nube (el dominio de prueba hasta el corte del 22-12-2026) redirigen al principal con un 301.
DOMINIOS="talentcloudia.online www.talentcloudia.online nube.talentcloudia.online"
APP_URL="https://talentcloudia.online"
CORREO_ALERTAS=talentcloudia@gmail.com

# Cuentas de servicio (una por pieza, sin claves JSON)
CUENTA_WEB="tc-web@${PROYECTO}.iam.gserviceaccount.com"
CUENTA_WORKERS="tc-workers@${PROYECTO}.iam.gserviceaccount.com"
CUENTA_MIGRACIONES="tc-migraciones@${PROYECTO}.iam.gserviceaccount.com"
CUENTA_ANALISIS="tc-analisis@${PROYECTO}.iam.gserviceaccount.com"
CUENTA_MATCHING="tc-matching@${PROYECTO}.iam.gserviceaccount.com"
CUENTA_DOCUMENTOS="tc-documentos@${PROYECTO}.iam.gserviceaccount.com"
# Las que usa GitHub Actions (por Workload Identity Federation)
CUENTA_INFRAESTRUCTURA="tc-infraestructura@${PROYECTO}.iam.gserviceaccount.com"
CUENTA_DESPLIEGUE="tc-despliegue@${PROYECTO}.iam.gserviceaccount.com"

# Repositorio de GitHub autorizado a desplegar (Workload Identity Federation: solo tokens de este repositorio y de
# sus entornos «infraestructura» y «produccion»).
REPOSITORIO_GITHUB=cesarpolowork2026-og/talentcloud-ai
# GitHub firma sus tokens con el «subject inmutable» del repositorio (dueño@id/repositorio@id): AWS compara ese texto
# (un repositorio borrado y recreado con el mismo nombre no tendría los mismos id).
REPOSITORIO_GITHUB_INMUTABLE=cesarpolowork2026-og@340639992/talentcloud-ai@1413350252
PROVEEDOR_WIF="projects/${NUMERO_PROYECTO}/locations/global/workloadIdentityPools/github/providers/github"

# Workers (colas y programador)
WORKERS_MIG=talentcloud-workers
WORKERS_TIPO=e2-small

# Cloud Armor (límites por IP en el balanceador). Una cuenta de facturación en prueba gratuita tiene cuota 0 de
# políticas de seguridad (SECURITY_POLICIES): se activa con 1 al pasar la cuenta a pago. Mientras tanto protegen los
# límites de la propia aplicación (inicio de sesión, contraseña, registros y Livewire).
CLOUD_ARMOR=0

# Límites de Cloud Run
WEB_MAX_INSTANCIAS=3

# — AWS (documentos en Lambda) —
AWS_REGION=us-east-2
AWS_ECR_REPO=talentcloud-documentos
AWS_LAMBDA=talentcloud-documentos
AWS_LAMBDA_ROL=talentcloud-documentos-lambda
AWS_ROL_GITHUB=talentcloud-github-despliegue
