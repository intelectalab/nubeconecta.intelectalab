#!/bin/sh
# Asistente paso a paso para cargar las credenciales de los conectores de
# aprovisionamiento (WHM/cPanel, Contabo VPS) y los nameservers por defecto.
#
# Los VALORES los teclea la persona (entrada oculta para los secretos); nunca se
# muestran ni quedan en el historial. Solo se reporta la cantidad de bytes.
#
# Uso:
#   infra/scripts/set-integration-secrets.sh [ARCHIVO_ENV]
#     dev  (por defecto):  backend/.env
#     vps:                 infra/.env
#
# Namecheap NO se configura aquí: sus credenciales van en el panel
# (Servicios externos -> Bóveda), nunca en .env.
set -eu
umask 077

ENV_FILE=${1:-backend/.env}
if [ ! -e "$ENV_FILE" ]; then
  printf 'No existe %s. Crea el archivo primero o pasa la ruta correcta.\n' "$ENV_FILE" >&2
  exit 1
fi

# set_key CLAVE MODO  (MODO: plain = visible | secret = oculto)
# Enter vacío = dejar el valor actual sin tocar.
set_key() {
  key=$1
  mode=${2:-secret}
  if [ "$mode" = plain ]; then
    printf '%s = ' "$key"; IFS= read -r val
  else
    printf '%s (oculto, Enter=sin cambios) = ' "$key"; stty -echo 2>/dev/null || true; IFS= read -r val; stty echo 2>/dev/null || true; printf '\n'
  fi
  if [ -z "$val" ]; then
    printf '  -> %s: sin cambios\n' "$key"
    return
  fi
  # Quita la línea previa de esa clave y agrega la nueva (comillas simples: literal, sin interpolar $).
  grep -vE "^${key}=" "$ENV_FILE" > "$ENV_FILE.tmp" && mv "$ENV_FILE.tmp" "$ENV_FILE"
  printf "%s='%s'\n" "$key" "$val" >> "$ENV_FILE"
  printf '  -> %s: %s bytes\n' "$key" "$(printf '%s' "$val" | wc -c | tr -d ' ')"
}

set_literal() {  # set_literal CLAVE VALOR  (valor fijo, no secreto)
  grep -vE "^${1}=" "$ENV_FILE" > "$ENV_FILE.tmp" && mv "$ENV_FILE.tmp" "$ENV_FILE"
  printf '%s=%s\n' "$1" "$2" >> "$ENV_FILE"
  printf '  -> %s=%s\n' "$1" "$2"
}

printf 'Cargando credenciales en %s\n\n' "$ENV_FILE"

printf '== WHM / cPanel (hosting) ==\n'
set_key WHM_HOST     plain
set_key WHM_USERNAME plain
set_key WHM_API_TOKEN secret

printf '\n== Contabo (VPS) ==\n'
set_key CONTABO_CLIENT_ID     plain
set_key CONTABO_CLIENT_SECRET secret
set_key CONTABO_API_USER      plain
set_key CONTABO_API_PASSWORD  secret

printf '\n== Nameservers por defecto (DNS1/DNS2 del hosting) ==\n'
set_key REGISTRAR_DEFAULT_NS1 plain
set_key REGISTRAR_DEFAULT_NS2 plain

printf '\n== Activar drivers en vivo ==\n'
printf 'Activar HUB_HOSTING_PROVISIONER=whm y HUB_VPS_PROVISIONER=contabo? [s/N] '
IFS= read -r ans
case "$ans" in
  s|S|y|Y)
    set_literal HUB_HOSTING_PROVISIONER whm
    set_literal HUB_VPS_PROVISIONER contabo
    ;;
  *) printf '  -> drivers sin cambios (siguen en manual)\n' ;;
esac

printf '\nListo. Revisa que las pruebas de conexión salgan OK antes de aprovisionar.\n'
