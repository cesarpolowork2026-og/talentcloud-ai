# shellcheck shell=bash
# Funciones comunes de los scripts de despliegue. Se carga con: source "$(dirname "$0")/comun.sh"
set -euo pipefail

NUBE_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
# shellcheck source=config.sh
source "$NUBE_DIR/config.sh"

# SECO=1 muestra los comandos que cambiarían algo sin ejecutarlos (las consultas sí se ejecutan).
SECO="${SECO:-0}"

paso()  { printf '\n\033[1;36m▶ %s\033[0m\n' "$*"; }
info()  { printf '  %s\n' "$*"; }
error() { printf '\033[1;31m✖ %s\033[0m\n' "$*" >&2; exit 1; }

# Ejecuta un comando que cambia algo (en seco, solo lo muestra).
cambiar() {
  if [ "$SECO" = "1" ]; then
    printf '  [seco] %s\n' "$*"
  else
    printf '  $ %s\n' "$*"
    "$@"
  fi
}

# ¿Existe el recurso? (el código de salida del comando de consulta lo dice)
existe() { "$@" >/dev/null 2>&1; }

# Crea si no existe; si existe, lo dice y sigue.
# Uso: asegurar "descripción" "comando de consulta" -- comando de creación…
asegurar() {
  local descripcion="$1" consulta="$2"
  shift 3
  if eval "$consulta" >/dev/null 2>&1; then
    info "ya existe: $descripcion"
  else
    cambiar "$@"
  fi
}

# Oculta un valor en los registros de GitHub Actions (el repositorio es público).
ocultar() { [ -n "${GITHUB_ACTIONS:-}" ] && echo "::add-mask::$1" || true; }

gc() { gcloud --project="$PROYECTO" --quiet "$@"; }
