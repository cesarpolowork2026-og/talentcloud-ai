#!/usr/bin/env bash
# Comprobaciones de seguridad de los microservicios (Unidad II, WP-11), sobre la pila de Docker Compose local.
#
#   docker compose -f deploy/docker-compose.local.yml up -d
#   bash pruebas/seguridad/verificar.sh            # termina con 0 si todo está bien
#
# 1. Cada servicio acepta su propia clave y responde 401 sin clave o con la clave de otro servicio.
# 2. Los microservicios no publican puertos en el equipo: solo se alcanzan desde la red interna de Docker.
# 3. Los contenedores de los microservicios no corren como root.
#
# Las claves por defecto son las de desarrollo de docker-compose.local.yml (conocidas y no secretas).
# Contra otra pila: CLAVE_DOCUMENTOS=... CLAVE_ANALISIS=... CLAVE_MATCHING=... RED=... bash pruebas/seguridad/verificar.sh
set -uo pipefail

COMPOSE=(docker compose -f "$(dirname "$0")/../../deploy/docker-compose.local.yml")
RED="${RED:-talentcloud-local_default}"
CURL_IMAGEN="curlimages/curl:8.11.1"
CLAVE_DOCUMENTOS="${CLAVE_DOCUMENTOS:-local-documentos-no-secreta}"
CLAVE_ANALISIS="${CLAVE_ANALISIS:-local-analisis-no-secreta}"
CLAVE_MATCHING="${CLAVE_MATCHING:-local-matching-no-secreta}"

fallos=0
ok() { printf '  ok     %s\n' "$1"; }
mal() { printf '  FALLO  %s\n' "$1"; fallos=$((fallos + 1)); }

# Código HTTP de una petición hecha desde dentro de la red de Docker (la única desde la que se alcanzan).
codigo() { # servicio ruta clave tipo
    local servicio=$1 ruta=$2 clave=$3 tipo=$4 cuerpo
    case $tipo in
        archivo) cuerpo=(-F "archivo=@/etc/hostname;type=application/pdf") ;;
        json) cuerpo=(-H "Content-Type: application/json" --data '{"version":1,"textos":["Java"]}') ;;
    esac
    MSYS_NO_PATHCONV=1 docker run --rm --network "$RED" "$CURL_IMAGEN" -s -m 20 -o /dev/null -w '%{http_code}' \
        -X POST -H "X-Api-Key: $clave" "${cuerpo[@]}" "http://$servicio:8080$ruta"
}

echo "1. Control de acceso con X-Api-Key (una clave por servicio)"
declare -A CLAVES=([documentos]="$CLAVE_DOCUMENTOS" [analisis]="$CLAVE_ANALISIS" [matching]="$CLAVE_MATCHING")
declare -A RUTAS=([documentos]=/documentos/extraer [analisis]=/embeddings [matching]=/matching/evaluar)
declare -A TIPOS=([documentos]=archivo [analisis]=json [matching]=json)
for servicio in documentos analisis matching; do
    for duena in documentos analisis matching ninguna; do
        clave="${CLAVES[$duena]:-}"
        c=$(codigo "$servicio" "${RUTAS[$servicio]}" "$clave" "${TIPOS[$servicio]}")
        if [[ $duena == "$servicio" ]]; then
            # Con su clave la petición pasa el control (puede ser 200 o un 4xx de validación, nunca 401).
            [[ $c != 401 && $c != 000 ]] && ok "$servicio con su clave: $c" || mal "$servicio con su clave: $c"
        else
            [[ $duena == ninguna ]] && como="sin clave" || como="con la clave de $duena"
            [[ $c == 401 ]] && ok "$servicio $como: 401" || mal "$servicio $como: $c"
        fi
    done
done

echo "2. Puertos publicados en el equipo"
for servicio in documentos analisis matching; do
    puertos=$(docker port "$("${COMPOSE[@]}" ps -q "$servicio")" 2>/dev/null)
    [[ -z $puertos ]] && ok "$servicio no publica puertos" || mal "$servicio publica $puertos"
done

echo "3. Usuario de los contenedores"
for servicio in documentos analisis matching; do
    uid=$("${COMPOSE[@]}" exec -T "$servicio" id -u 2>/dev/null | tr -d '\r')
    [[ -n $uid && $uid != 0 ]] && ok "$servicio corre con uid $uid" || mal "$servicio corre con uid '${uid:-?}'"
done

echo
if ((fallos == 0)); then echo "Todo correcto."; else echo "$fallos comprobaciones fallaron."; fi
exit $((fallos > 0))
