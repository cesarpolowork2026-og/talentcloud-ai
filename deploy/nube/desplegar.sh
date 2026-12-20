#!/usr/bin/env bash
# Despliegue de una versión (las imágenes ya están en Artifact Registry con la etiqueta VERSION = commit).
# Lo ejecuta el flujo «nube · despliegue» (cuenta tc-despliegue); cada parte se puede correr por separado:
#   VERSION=<commit> ./desplegar.sh microservicios | migraciones | web | workers | verificar
#   SECO=1 …   -> renderiza los YAML y muestra los comandos sin cambiar nada
# LAMBDA_URL (opcional): URL de la función de documentos en AWS. Sin ella, documentos usa solo Cloud Run.
source "$(dirname "$0")/comun.sh"

: "${VERSION:?Falta VERSION (etiqueta de las imágenes)}"
SALIDA="${SALIDA:-$(mktemp -d)}"
export VERSION PROYECTO REGION REGISTRO RED SUBRED SQL_BASE SQL_USUARIO_APP BUCKET APP_URL WEB_MAX_INSTANCIAS
export CUENTA_WEB CUENTA_WORKERS CUENTA_MIGRACIONES CUENTA_ANALISIS CUENTA_MATCHING CUENTA_DOCUMENTOS

url_de() { gc run services describe "$1" --region="$REGION" --format='value(status.url)' 2>/dev/null || true; }

# Valores que solo se conocen en la nube: IP privada de la base, IP del balanceador y URL de los servicios.
resolver_entorno() {
  DB_HOST=$(gc sql instances describe "$SQL_INSTANCIA" --format='value(ipAddresses[0].ipAddress)' 2>/dev/null || true)
  IP_BALANCEADOR=$(gc compute addresses describe talentcloud-balanceador --global --format='value(address)' 2>/dev/null || true)
  URL_ANALISIS=$(url_de analisis)
  URL_MATCHING=$(url_de matching)
  local documentos_gcp
  documentos_gcp=$(url_de documentos)
  if [ -n "${LAMBDA_URL:-}" ]; then
    URL_DOCUMENTOS="${LAMBDA_URL%/}"          # principal: AWS Lambda
    URL_DOCUMENTOS_RESPALDO="$documentos_gcp" # respaldo: Cloud Run
  else
    URL_DOCUMENTOS="$documentos_gcp"
    URL_DOCUMENTOS_RESPALDO=""
    # Sin Lambda, la clave principal de documentos es la de Cloud Run.
    export SECRETOS_EXTRA="DOCUMENTOS_API_KEY=clave-documentos-gcp${SECRETOS_EXTRA:+;$SECRETOS_EXTRA}"
  fi
  for v in DB_HOST IP_BALANCEADOR URL_ANALISIS URL_MATCHING URL_DOCUMENTOS; do
    [ -n "${!v}" ] || { [ "$SECO" = "1" ] && printf -v "$v" '%s' "<$v>"; } || error "No pude obtener $v"
  done
  export DB_HOST IP_BALANCEADOR URL_ANALISIS URL_MATCHING URL_DOCUMENTOS URL_DOCUMENTOS_RESPALDO
}

renderizar() { python3 "$NUBE_DIR/renderizar.py" "$NUBE_DIR/plantillas/$1" "$SALIDA/$1"; info "renderizado: $1"; }

reemplazar_servicio() {  # plantilla
  renderizar "$1.yaml"
  cambiar gc run services replace "$SALIDA/$1.yaml" --region="$REGION"
}

invocador() {  # servicio, cuenta
  cambiar gc run services add-iam-policy-binding "$1" --region="$REGION" \
    --member="serviceAccount:$2" --role=roles/run.invoker --format=none
}

microservicios() {
  paso "Análisis y documentos (Cloud Run, entrada interna)"
  reemplazar_servicio analisis
  reemplazar_servicio documentos
  URL_ANALISIS=$(url_de analisis); [ -n "$URL_ANALISIS" ] || URL_ANALISIS="<URL_ANALISIS>"
  export URL_ANALISIS
  paso "Matching (llama al análisis por la red privada)"
  reemplazar_servicio matching

  paso "Quién puede invocar cada microservicio (IAM run.invoker; además piden su X-Api-Key)"
  for cuenta in "$CUENTA_WEB" "$CUENTA_WORKERS" "$CUENTA_MIGRACIONES"; do
    invocador analisis "$cuenta"; invocador matching "$cuenta"; invocador documentos "$cuenta"
  done
  invocador analisis "$CUENTA_MATCHING"
}

migraciones() {
  resolver_entorno
  paso "Job de migraciones (usuario dueño del esquema)"
  ENTORNO_EXTRA="DB_USERNAME=$SQL_USUARIO_MIGRACIONES;LOG_LEVEL=debug" \
  SECRETOS_EXTRA="DB_PASSWORD=db-migraciones;DB_PASSWORD_APP=db-app;DEMO_PASSWORD=demo-password${SECRETOS_EXTRA:+;$SECRETOS_EXTRA}" \
    renderizar migraciones.yaml
  cambiar gc run jobs replace "$SALIDA/migraciones.yaml" --region="$REGION"
  paso "Migrar la base"
  cambiar gc run jobs execute migraciones --region="$REGION" --wait
  paso "Usuario de la aplicación (solo datos; idempotente)"
  cambiar gc run jobs execute migraciones --region="$REGION" --wait \
    --args=php,artisan,talentcloud:preparar-usuario-app
}

web() {
  resolver_entorno
  paso "Web (Caddy + PHP-FPM; solo por el balanceador)"
  reemplazar_servicio web
  # Pública, pero su entrada solo acepta el balanceador (Cloud Armor y certificado).
  cambiar gc run services add-iam-policy-binding web --region="$REGION" --member=allUsers \
    --role=roles/run.invoker --format=none
}

workers() {
  resolver_entorno
  local plantilla="talentcloud-workers-${VERSION:0:12}"
  paso "Workers: plantilla $plantilla (Container-Optimized OS, sin IP pública)"
  renderizar workers-cloud-init.yaml
  asegurar "plantilla $plantilla" "gc compute instance-templates describe $plantilla" -- \
    gc compute instance-templates create "$plantilla" \
    --machine-type="$WORKERS_TIPO" --image-family=cos-stable --image-project=cos-cloud \
    --boot-disk-size=20GB --boot-disk-type=pd-balanced \
    --region="$REGION" --subnet="$SUBRED" --no-address \
    --service-account="$CUENTA_WORKERS" --scopes=cloud-platform --tags=talentcloud-workers \
    --shielded-secure-boot --shielded-vtpm --shielded-integrity-monitoring \
    --metadata=google-logging-enabled=true,google-monitoring-enabled=true,enable-oslogin=TRUE \
    --metadata-from-file=user-data="$SALIDA/workers-cloud-init.yaml" \
    --labels=servicio=workers,componente=aplicacion

  if existe gc compute instance-groups managed describe "$WORKERS_MIG" --zone="$ZONA"; then
    paso "Reemplazo gradual: primero la VM nueva, luego se borra la anterior"
    cambiar gc compute instance-groups managed rolling-action start-update "$WORKERS_MIG" --zone="$ZONA" \
      --version=template="$plantilla" --max-surge=1 --max-unavailable=0
  else
    paso "Grupo de workers (se recrean solos si una VM falla)"
    cambiar gc compute instance-groups managed create "$WORKERS_MIG" --zone="$ZONA" \
      --base-instance-name=talentcloud-worker --size=1 --template="$plantilla"
  fi

  paso "Plantillas antiguas (se conservan las 3 más recientes para poder volver atrás)"
  local viejas
  viejas=$(gc compute instance-templates list --filter="name~^talentcloud-workers-" --sort-by=~creationTimestamp \
    --format='value(name)' 2>/dev/null | tail -n +4 || true)
  for vieja in $viejas; do
    cambiar gc compute instance-templates delete "$vieja" || info "en uso, se conserva: $vieja"
  done
}

verificar() {
  local dominio ip codigo resumen="${GITHUB_STEP_SUMMARY:-/dev/null}"
  dominio=$(echo "$DOMINIOS" | awk '{print $1}')
  ip=$(gc compute addresses describe talentcloud-balanceador --global --format='value(address)')
  paso "Verificación por el balanceador ($dominio → $ip)"
  {
    echo "## Despliegue $VERSION"
    echo
    echo "| Comprobación | Resultado |"
    echo "|---|---|"
  } >> "$resumen"
  comprobar() {  # descripción, códigos aceptados (regex), curl…
    local descripcion="$1" esperado="$2"; shift 2
    codigo=$(curl -s -o /dev/null -w '%{http_code}' --max-time 20 "$@" || echo 000)
    if [[ "$codigo" =~ ^($esperado)$ ]]; then
      info "✔ $descripcion: $codigo"; echo "| $descripcion | ✔ $codigo |" >> "$resumen"
    else
      info "✖ $descripcion: $codigo (se esperaba $esperado)"; echo "| $descripcion | ✖ $codigo |" >> "$resumen"; FALLO=1
    fi
  }
  FALLO=0
  if ! existe gc compute forwarding-rules describe talentcloud-https --global; then
    info "El balanceador aún no existe (se crea con «nube · infraestructura», paso balanceador)."
    echo "| Balanceador | aún no creado |" >> "$resumen"
  else
    local certificado
    certificado=$(gc compute ssl-certificates describe "talentcloud-${dominio//./-}" --global \
      --format='value(managed.status)' 2>/dev/null || echo "?")
    echo "| Certificado de $dominio | $certificado |" >> "$resumen"
    comprobar "http redirige a https" "301|308" --resolve "$dominio:80:$ip" "http://$dominio/login"
    if [ "$certificado" = "ACTIVE" ]; then
      comprobar "Salud de Laravel /up (por el balanceador)" "200" --resolve "$dominio:443:$ip" "https://$dominio/up"
      comprobar "Página de inicio de sesión" "200" --resolve "$dominio:443:$ip" "https://$dominio/login"
    else
      info "Certificado en $certificado: Google lo activa cuando el DNS de $dominio apunta a $ip (15–60 min)."
    fi
  fi
  comprobar "La web NO acepta tráfico directo (solo el balanceador)" "403|404" "$(url_de web)/login"
  for s in analisis matching documentos; do
    comprobar "Microservicio $s cerrado desde internet" "403|404" "$(url_de "$s")/health"
  done
  if [ -n "${LAMBDA_URL:-}" ]; then
    comprobar "Lambda de documentos responde (/health)" "200" "${LAMBDA_URL%/}/health"
    comprobar "Lambda de documentos sin clave → rechazada" "401|403" -X POST "${LAMBDA_URL%/}/documentos/extraer"
  fi
  [ "$FALLO" = "0" ] || error "Alguna comprobación falló (ver arriba)"
}

case "${1:-}" in
  microservicios|migraciones|web|workers|verificar) "$1" ;;
  *) error "Uso: VERSION=<commit> $0 microservicios|migraciones|web|workers|verificar" ;;
esac
