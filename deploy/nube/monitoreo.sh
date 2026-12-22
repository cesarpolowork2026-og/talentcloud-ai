#!/usr/bin/env bash
# Observabilidad: métricas basadas en registros, canal de correo, chequeo de disponibilidad, alertas y el panel
# (dashboard) «TalentCloud AI · producción». Idempotente: busca cada pieza por su nombre antes de crearla.
# Lo ejecuta el flujo «nube · infraestructura» (entrada «monitoreo»), después de crear el balanceador.
source "$(dirname "$0")/comun.sh"

API=https://monitoring.googleapis.com/v3/projects/$PROYECTO
TOKEN=$(gcloud auth print-access-token)
ocultar "$TOKEN"
rest() {  # método, ruta, [archivo JSON]
  local args=(-sf -X "$1" -H "Authorization: Bearer $TOKEN" -H "Content-Type: application/json")
  [ -n "${3:-}" ] && args+=(--data-binary "@$3")
  curl "${args[@]}" "$API/$2"
}
buscar() {  # colección, displayName → name (o vacío)
  rest GET "$1?pageSize=200" | python3 -c "
import json, sys
for x in json.load(sys.stdin).get(sys.argv[1], []):
    if x.get('displayName') == sys.argv[2]: print(x['name']); break" "$1" "$2"
}

paso "Métricas basadas en registros"
asegurar "talentcloud_cola_ia" "gc logging metrics describe talentcloud_cola_ia" -- \
  gc logging metrics create talentcloud_cola_ia --config-from-file="$NUBE_DIR/monitoreo/metrica-cola-ia.json"
asegurar "talentcloud_matching_basico" "gc logging metrics describe talentcloud_matching_basico" -- \
  gc logging metrics create talentcloud_matching_basico --config-from-file="$NUBE_DIR/monitoreo/metrica-matching-basico.json"

paso "Canal de notificación por correo"
CANAL=$(buscar notificationChannels "TalentCloud · alertas")
if [ -n "$CANAL" ]; then
  info "ya existe: canal $CANAL"
elif [ "$SECO" = "1" ]; then
  info "[seco] POST notificationChannels (correo $CORREO_ALERTAS)"; CANAL="<canal>"
else
  CUERPO=$(mktemp)
  printf '{"type":"email","displayName":"TalentCloud · alertas","labels":{"email_address":"%s"}}' "$CORREO_ALERTAS" > "$CUERPO"
  CANAL=$(rest POST notificationChannels "$CUERPO" | python3 -c "import json,sys;print(json.load(sys.stdin)['name'])")
  info "creado: $CANAL"
fi

paso "Chequeo de disponibilidad de /login (desde varias regiones, cada minuto)"
DOMINIO=$(echo "$DOMINIOS" | awk '{print $1}')
# Si el chequeo vigila otro dominio (p. ej. el de prueba antes del corte), se rehace con su alerta:
# Google no permite cambiar el host de un chequeo existente.
HOST_ACTUAL=$(gc monitoring uptime list-configs --filter="displayName='TalentCloud · inicio de sesión'" \
  --format='value(monitoredResource.labels.host)' 2>/dev/null || true)
if [ -n "$HOST_ACTUAL" ] && [ "$HOST_ACTUAL" != "$DOMINIO" ]; then
  info "el chequeo vigila $HOST_ACTUAL; se rehace para $DOMINIO"
  ALERTA_CAIDA=$(buscar alertPolicies "La web no responde")
  [ -n "$ALERTA_CAIDA" ] && cambiar rest DELETE "alertPolicies/${ALERTA_CAIDA##*/}" >/dev/null
  cambiar gc monitoring uptime delete "$(gc monitoring uptime list-configs \
    --filter="displayName='TalentCloud · inicio de sesión'" --format='value(name)' | sed 's#.*/##')"
fi
asegurar "chequeo de /login" "grep -qx 'TalentCloud · inicio de sesión' <<<\"\$(gc monitoring uptime list-configs --format='value(displayName)')\"" -- \
  gc monitoring uptime create "TalentCloud · inicio de sesión" --resource-type=uptime-url \
  --resource-labels="host=$DOMINIO,project_id=$PROYECTO" --protocol=https --port=443 --path=/login \
  --validate-ssl=true --period=1 --timeout=10 --matcher-content=TalentCloud --matcher-type=contains-string
UPTIME=$(gc monitoring uptime list-configs --filter="displayName='TalentCloud · inicio de sesión'" \
  --format='value(name)' 2>/dev/null | sed 's#.*/##' || true)

paso "Alertas (correo a $CORREO_ALERTAS)"
for archivo in "$NUBE_DIR"/monitoreo/alerta-*.json; do
  nombre=$(python3 -c "import json,sys;print(json.load(open(sys.argv[1],encoding='utf-8'))['displayName'])" "$archivo")
  if [ -n "$(buscar alertPolicies "$nombre")" ]; then
    info "ya existe: alerta «$nombre»"
  elif [ "$SECO" = "1" ]; then
    info "[seco] POST alertPolicies «$nombre»"
  else
    cuerpo=$(mktemp)
    sed -e "s#__CANAL__#$CANAL#" -e "s#__UPTIME__#$UPTIME#" "$archivo" > "$cuerpo"
    # Sin -f: si Google rechaza la alerta, su mensaje se muestra y el script se detiene (antes fallaba en silencio).
    respuesta=$(curl -s -o "$cuerpo.respuesta" -w '%{http_code}' -X POST -H "Authorization: Bearer $TOKEN" \
      -H "Content-Type: application/json" --data-binary "@$cuerpo" "$API/alertPolicies")
    if [ "$respuesta" = "200" ]; then
      info "creada: alerta «$nombre»"
    else
      cat "$cuerpo.respuesta" >&2
      error "no se pudo crear la alerta «$nombre» (HTTP $respuesta). Si su métrica de registros es nueva, Google tarda unos minutos en reconocerla: volver a ejecutar."
    fi
  fi
done

paso "Panel (dashboard) «TalentCloud AI · producción»"
if grep -qx "TalentCloud AI · producción" <<<"$(gc monitoring dashboards list --format='value(displayName)' 2>/dev/null || true)"; then
  info "ya existe: panel (para cambiarlo, bórralo en la consola y vuelve a ejecutar)"
else
  cambiar gc monitoring dashboards create --config-from-file="$NUBE_DIR/monitoreo/panel.json"
fi
info "Consola: https://console.cloud.google.com/monitoring/dashboards?project=$PROYECTO"
