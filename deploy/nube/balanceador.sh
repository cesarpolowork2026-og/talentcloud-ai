#!/usr/bin/env bash
# Balanceador HTTPS global: IP fija, un certificado gestionado por dominio, Cloud Armor y redirección http → https.
# Se crea después del primer despliegue (apunta al servicio «web» de Cloud Run). Idempotente.
# Lo ejecuta el flujo «nube · infraestructura» (entrada «balanceador»).
source "$(dirname "$0")/comun.sh"

paso "Grupo de extremos sin servidor → Cloud Run «web»"
asegurar "NEG talentcloud-web" "gc compute network-endpoint-groups describe talentcloud-web --region=$REGION" -- \
  gc compute network-endpoint-groups create talentcloud-web --region="$REGION" \
  --network-endpoint-type=serverless --cloud-run-service=web

if [ "${CLOUD_ARMOR:-0}" = "1" ]; then
paso "Cloud Armor: límites por IP en lo que se puede abusar"
# Holgados a propósito: en una sala (la sustentación) muchas personas salen por la misma IP y Livewire consulta cada
# 15 s por pestaña. Complementan los límites de la propia aplicación (inicio de sesión, registros).
asegurar "política talentcloud-web" "gc compute security-policies describe talentcloud-web" -- \
  gc compute security-policies create talentcloud-web --type=CLOUD_ARMOR \
  --description="Límites por IP de TalentCloud"
regla() {  # prioridad, límite por minuto, expresión, descripción
  asegurar "regla $1" "gc compute security-policies rules describe $1 --security-policy=talentcloud-web" -- \
    gc compute security-policies rules create "$1" --security-policy=talentcloud-web \
    --action=throttle --rate-limit-threshold-count="$2" --rate-limit-threshold-interval-sec=60 \
    --conform-action=allow --exceed-action=deny-429 --enforce-on-key=IP \
    --expression="$3" --description="$4"
}
regla 1000 300 "request.path.startsWith('/login') || request.path.startsWith('/forgot-password') || request.path.startsWith('/reset-password')" \
  "Inicio de sesión y recuperación de contraseña"
regla 1100 1200 "request.path.startsWith('/livewire/')" "Acciones de Livewire"
regla 1200 60 "request.path.startsWith('/registro') || request.path.startsWith('/register')" "Registros de empresa y postulante"
else
  paso "Cloud Armor desactivado (CLOUD_ARMOR=0 en config.sh): quedan los límites de la aplicación"
fi

paso "Servicio de backend (con registro de cada petición)"
# Sin --protocol: con un NEG sin servidor (Cloud Run), gcloud fijaría un nombre de puerto que Google rechaza al
# agregar el NEG («Port name is not supported…»). Un backend vacío que quedó así de un intento anterior se recrea.
if [ -n "$(gc compute backend-services describe talentcloud-web --global --format='value(portName)' 2>/dev/null || true)" ] &&
   [ -z "$(gc compute backend-services describe talentcloud-web --global --format='value(backends[].group)' 2>/dev/null || true)" ]; then
  cambiar gc compute backend-services delete talentcloud-web --global
fi
asegurar "backend talentcloud-web" "gc compute backend-services describe talentcloud-web --global" -- \
  gc compute backend-services create talentcloud-web --global --load-balancing-scheme=EXTERNAL_MANAGED \
  --enable-logging --logging-sample-rate=1
# Cloud Armor se asocia con update (create no acepta --security-policy).
if [ "${CLOUD_ARMOR:-0}" = "1" ] && ! grep -q 'securityPolicies/talentcloud-web$' <<<"$(gc compute backend-services describe talentcloud-web --global --format='value(securityPolicy)' 2>/dev/null || true)"; then
  cambiar gc compute backend-services update talentcloud-web --global --security-policy=talentcloud-web
fi
if ! grep -q talentcloud-web <<<"$(gc compute backend-services describe talentcloud-web --global --format='value(backends[].group)' 2>/dev/null || true)"; then
  cambiar gc compute backend-services add-backend talentcloud-web --global \
    --network-endpoint-group=talentcloud-web --network-endpoint-group-region="$REGION"
fi
asegurar "mapa de URL" "gc compute url-maps describe talentcloud-web --global" -- \
  gc compute url-maps create talentcloud-web --default-service=talentcloud-web --global

paso "Certificados gestionados (uno por dominio)"
CERTIFICADOS=()
for dominio in $DOMINIOS; do
  nombre="talentcloud-${dominio//./-}"
  CERTIFICADOS+=("$nombre")
  asegurar "certificado $dominio" "gc compute ssl-certificates describe $nombre --global" -- \
    gc compute ssl-certificates create "$nombre" --domains="$dominio" --global
done
LISTA=$(IFS=,; echo "${CERTIFICADOS[*]}")

paso "HTTPS (443) y redirección de http (80)"
if existe gc compute target-https-proxies describe talentcloud-web --global; then
  cambiar gc compute target-https-proxies update talentcloud-web --global --ssl-certificates="$LISTA"
else
  cambiar gc compute target-https-proxies create talentcloud-web --global --url-map=talentcloud-web \
    --ssl-certificates="$LISTA"
fi
asegurar "regla 443" "gc compute forwarding-rules describe talentcloud-https --global" -- \
  gc compute forwarding-rules create talentcloud-https --global --load-balancing-scheme=EXTERNAL_MANAGED \
  --address=talentcloud-balanceador --target-https-proxy=talentcloud-web --ports=443
asegurar "mapa de redirección" "gc compute url-maps describe talentcloud-a-https --global" -- \
  gc compute url-maps import talentcloud-a-https --global --source="$NUBE_DIR/politicas/redireccion-https.yaml"
asegurar "proxy http" "gc compute target-http-proxies describe talentcloud-a-https --global" -- \
  gc compute target-http-proxies create talentcloud-a-https --global --url-map=talentcloud-a-https
asegurar "regla 80" "gc compute forwarding-rules describe talentcloud-http --global" -- \
  gc compute forwarding-rules create talentcloud-http --global --load-balancing-scheme=EXTERNAL_MANAGED \
  --address=talentcloud-balanceador --target-http-proxy=talentcloud-a-https --ports=80

paso "Redirección de los demás dominios al principal"
PRINCIPAL=$(echo "$DOMINIOS" | awk '{print $1}')
ALIAS=$(echo "$DOMINIOS" | awk '{$1=""; sub(/^ /,""); gsub(/ /,", "); print}')
if [ -n "$ALIAS" ]; then
  MAPA=$(mktemp)
  sed -e "s#__BACKEND__#projects/$PROYECTO/global/backendServices/talentcloud-web#" \
      -e "s#__PRINCIPAL__#$PRINCIPAL#" -e "s#__ALIAS__#$ALIAS#" "$NUBE_DIR/politicas/mapa-web.yaml" > "$MAPA"
  cambiar gc compute url-maps import talentcloud-web --global --source="$MAPA"
  info "$ALIAS → https://$PRINCIPAL"
fi

IP=$(gc compute addresses describe talentcloud-balanceador --global --format='value(address)' 2>/dev/null || echo '?')
paso "Listo. Registro DNS (DonDominio): A  <dominio>  →  $IP"
for dominio in $DOMINIOS; do
  info "$dominio: $(gc compute ssl-certificates describe "talentcloud-${dominio//./-}" --global --format='value(managed.status)' 2>/dev/null || echo '?')"
done
