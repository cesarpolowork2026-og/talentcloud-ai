#!/usr/bin/env bash
# Apagado del producto en Google Cloud (fin del periodo, 31-12). Lo ejecuta el flujo «nube · apagado», que exige
# escribir APAGAR y la aprobación del entorno «infraestructura».
#   1. Exporta la base a gs://<bucket>/respaldos/ (respaldo final).
#   2. Borra lo que cobra por hora: balanceador y Cloud Armor, Cloud Run, workers, Cloud SQL, Cloud NAT y la red.
#   3. Conserva el bucket (CV y el respaldo), los secretos y las imágenes: cuestan céntimos al mes.
#      BORRAR_TODO=1 también los borra (irreversible).
# La parte de AWS (Lambda y ECR) se borra con apagado-aws.sh, en local.
#   SECO=1 ./apagado.sh   -> muestra lo que haría sin borrar nada
source "$(dirname "$0")/comun.sh"

borrar() {  # descripción, consulta, -- comando
  local descripcion="$1" consulta="$2"; shift 3
  if eval "$consulta" >/dev/null 2>&1; then cambiar "$@"; else info "no existe: $descripcion"; fi
}

paso "Respaldo final de la base"
if existe gc sql instances describe "$SQL_INSTANCIA"; then
  CUENTA_SQL=$(gc sql instances describe "$SQL_INSTANCIA" --format='value(serviceAccountEmailAddress)')
  cambiar gc storage buckets add-iam-policy-binding "gs://$BUCKET" --member="serviceAccount:$CUENTA_SQL" \
    --role=roles/storage.objectCreator --format=none
  cambiar gc sql export sql "$SQL_INSTANCIA" "gs://$BUCKET/respaldos/final-$(date -u +%Y%m%d-%H%M).sql.gz" \
    --database="$SQL_BASE" --offload
fi

paso "Balanceador y Cloud Armor"
borrar "regla 80"  "gc compute forwarding-rules describe talentcloud-http --global"  -- gc compute forwarding-rules delete talentcloud-http --global
borrar "regla 443" "gc compute forwarding-rules describe talentcloud-https --global" -- gc compute forwarding-rules delete talentcloud-https --global
borrar "proxy http"  "gc compute target-http-proxies describe talentcloud-a-https --global" -- gc compute target-http-proxies delete talentcloud-a-https --global
borrar "proxy https" "gc compute target-https-proxies describe talentcloud-web --global"   -- gc compute target-https-proxies delete talentcloud-web --global
borrar "mapa de redirección" "gc compute url-maps describe talentcloud-a-https --global" -- gc compute url-maps delete talentcloud-a-https --global
borrar "mapa de URL" "gc compute url-maps describe talentcloud-web --global" -- gc compute url-maps delete talentcloud-web --global
borrar "backend" "gc compute backend-services describe talentcloud-web --global" -- gc compute backend-services delete talentcloud-web --global
for certificado in $(gc compute ssl-certificates list --filter="name~^talentcloud-" --format='value(name)' 2>/dev/null); do
  cambiar gc compute ssl-certificates delete "$certificado" --global
done
borrar "Cloud Armor" "gc compute security-policies describe talentcloud-web" -- gc compute security-policies delete talentcloud-web
borrar "NEG" "gc compute network-endpoint-groups describe talentcloud-web --region=$REGION" -- gc compute network-endpoint-groups delete talentcloud-web --region="$REGION"
borrar "IP del balanceador" "gc compute addresses describe talentcloud-balanceador --global" -- gc compute addresses delete talentcloud-balanceador --global

paso "Cloud Run"
for servicio in web matching analisis documentos; do
  borrar "servicio $servicio" "gc run services describe $servicio --region=$REGION" -- gc run services delete "$servicio" --region="$REGION"
done
borrar "Job de migraciones" "gc run jobs describe migraciones --region=$REGION" -- gc run jobs delete migraciones --region="$REGION"

paso "Workers"
borrar "grupo de workers" "gc compute instance-groups managed describe $WORKERS_MIG --zone=$ZONA" -- gc compute instance-groups managed delete "$WORKERS_MIG" --zone="$ZONA"
for plantilla in $(gc compute instance-templates list --filter="name~^talentcloud-workers-" --format='value(name)' 2>/dev/null); do
  cambiar gc compute instance-templates delete "$plantilla"
done

paso "Monitoreo (si no se borra, el chequeo de /login fallaría y llegarían alertas)"
for chequeo in $(gc monitoring uptime list-configs --format='value(name)' 2>/dev/null); do
  cambiar gc monitoring uptime delete "$chequeo"
done
TOKEN=$(gcloud auth print-access-token); ocultar "$TOKEN"
# (función aparte para que el comando mostrado no lleve el token)
borrar_politica() { curl -sf -X DELETE -H "Authorization: Bearer $TOKEN" "https://monitoring.googleapis.com/v3/$1" -o /dev/null; }
for politica in $(curl -sf -H "Authorization: Bearer $TOKEN" \
    "https://monitoring.googleapis.com/v3/projects/$PROYECTO/alertPolicies?pageSize=200" \
    | python3 -c "import json,sys;[print(p['name']) for p in json.load(sys.stdin).get('alertPolicies',[])]"); do
  cambiar borrar_politica "$politica"
done

paso "Cloud SQL (se quita la protección contra borrado)"
if existe gc sql instances describe "$SQL_INSTANCIA"; then
  cambiar gc sql instances patch "$SQL_INSTANCIA" --no-deletion-protection
  cambiar gc sql instances delete "$SQL_INSTANCIA"
fi

paso "Red"
borrar "Cloud NAT" "gc compute routers nats describe talentcloud --router=talentcloud --region=$REGION" -- gc compute routers nats delete talentcloud --router=talentcloud --region="$REGION"
borrar "router" "gc compute routers describe talentcloud --region=$REGION" -- gc compute routers delete talentcloud --region="$REGION"
borrar "firewall" "gc compute firewall-rules describe talentcloud-iap-ssh" -- gc compute firewall-rules delete talentcloud-iap-ssh
cambiar gc services vpc-peerings delete --service=servicenetworking.googleapis.com --network="$RED" || true
borrar "rango de servicios" "gc compute addresses describe $RANGO_SERVICIOS --global" -- gc compute addresses delete "$RANGO_SERVICIOS" --global
borrar "subred" "gc compute networks subnets describe $SUBRED --region=$REGION" -- gc compute networks subnets delete "$SUBRED" --region="$REGION"
borrar "red" "gc compute networks describe $RED" -- gc compute networks delete "$RED"

if [ "${BORRAR_TODO:-0}" = "1" ]; then
  paso "BORRAR_TODO: bucket (con los CV y el respaldo), imágenes y secretos"
  cambiar gc storage rm -r "gs://$BUCKET"
  borrar "Artifact Registry" "gc artifacts repositories describe talentcloud --location=$REGION" -- gc artifacts repositories delete talentcloud --location="$REGION"
  for secreto in app-key db-app db-migraciones mail-password clave-analisis clave-matching clave-documentos-gcp clave-documentos-aws; do
    borrar "secreto $secreto" "gc secrets describe $secreto" -- gc secrets delete "$secreto"
  done
fi

paso "Apagado terminado"
