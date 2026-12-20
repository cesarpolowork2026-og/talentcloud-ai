#!/usr/bin/env bash
# Reposo del producto en Google Cloud: detiene lo que cobra por hora sin borrar datos ni configuración, y lo
# vuelve a encender. Lo ejecuta el flujo «nube · reposo» (aprobación del entorno «infraestructura»).
#   ./reposo.sh pausar     -> workers a 0 VM, web y análisis a 0 instancias mínimas, Cloud SQL detenido
#                             y las alertas desactivadas (si no, el chequeo de /login avisaría de una caída)
#   ./reposo.sh reanudar   -> lo contrario, en orden inverso (primero la base), y comprueba /login
#   SECO=1 ./reposo.sh …   -> muestra los comandos sin cambiar nada
# Se conservan: base y respaldos, bucket, secretos, imágenes, balanceador, Cloud Armor, IP y certificado
# (borrarlos y recrearlos tardaría y arriesgaría el certificado HTTPS).
# Mientras dure el reposo, la aplicación no responde y NUBE_ACTIVA debe seguir en false (un despliegue
# encontraría la base detenida).
source "$(dirname "$0")/comun.sh"

ACCION="${1:-}"
case "$ACCION" in pausar|reanudar) ;; *) error "uso: reposo.sh pausar|reanudar" ;; esac

# Servicios de Cloud Run con instancias mínimas (los demás ya bajan a 0 solos) y su mínimo normal.
SERVICIOS_CON_MINIMO="web analisis"
MINIMO_NORMAL=1

workers() {  # tamaño del grupo
  if existe gc compute instance-groups managed describe "$WORKERS_MIG" --zone="$ZONA"; then
    cambiar gc compute instance-groups managed resize "$WORKERS_MIG" --zone="$ZONA" --size="$1"
  else
    info "no existe: grupo de workers"
  fi
}

cloud_run() {  # instancias mínimas
  local servicio
  for servicio in $SERVICIOS_CON_MINIMO; do
    if existe gc run services describe "$servicio" --region="$REGION"; then
      cambiar gc run services update "$servicio" --region="$REGION" --min-instances="$1"
    else
      info "no existe: servicio $servicio"
    fi
  done
}

base() {  # ALWAYS | NEVER
  if existe gc sql instances describe "$SQL_INSTANCIA"; then
    cambiar gc sql instances patch "$SQL_INSTANCIA" --activation-policy="$1"
  else
    info "no existe: Cloud SQL $SQL_INSTANCIA"
  fi
}

alertas() {  # true | false
  local token politica
  token=$(gcloud auth print-access-token); ocultar "$token"
  # (función aparte para que el comando mostrado no lleve el token)
  activar_politica() {
    curl -sf -X PATCH -H "Authorization: Bearer $token" -H "Content-Type: application/json" \
      "https://monitoring.googleapis.com/v3/$1?updateMask=enabled" -d "{\"enabled\": $2}" -o /dev/null
  }
  for politica in $(curl -sf -H "Authorization: Bearer $token" \
      "https://monitoring.googleapis.com/v3/projects/$PROYECTO/alertPolicies?pageSize=200" \
      | python3 -c "import json,sys;[print(p['name']) for p in json.load(sys.stdin).get('alertPolicies',[])]"); do
    cambiar activar_politica "$politica" "$1"
  done
}

if [ "$ACCION" = "pausar" ]; then
  paso "Alertas desactivadas (la caída es a propósito)"; alertas false
  paso "Workers a 0 VM"; workers 0
  paso "Cloud Run sin instancias mínimas"; cloud_run 0
  paso "Cloud SQL detenido (conserva datos y respaldos; solo cobra el disco)"; base NEVER
  paso "En reposo. Para volver: flujo «nube · reposo» con «reanudar»"
else
  paso "Cloud SQL encendido"; base ALWAYS
  paso "Cloud Run con instancias mínimas"; cloud_run "$MINIMO_NORMAL"
  paso "Workers a 1 VM"; workers 1
  if [ "$SECO" != "1" ]; then
    paso "Comprobación de $APP_URL/login (hasta 5 min)"
    codigo=000
    for _ in $(seq 1 30); do
      codigo=$(curl -s -o /dev/null -w '%{http_code}' --max-time 20 "$APP_URL/login" || true)
      [ "$codigo" = "200" ] && break
      sleep 10
    done
    info "HTTP $codigo"
    echo "- Reanudado: $APP_URL/login respondió HTTP $codigo" >>"${GITHUB_STEP_SUMMARY:-/dev/null}"
  fi
  paso "Alertas activadas"; alertas true
  [ "$SECO" = "1" ] || [ "$codigo" = "200" ] || error "La aplicación no respondió 200 en /login tras reanudar (HTTP $codigo)"
fi
