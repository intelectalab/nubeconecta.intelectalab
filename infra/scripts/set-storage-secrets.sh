#!/bin/sh
# Asistente para cargar las credenciales del bucket de objetos (S3 / S3-compatible
# como Backblaze B2, Contabo, Wasabi) que usa el módulo Files (adjuntos de tickets,
# documentos, respaldos).
#
# Los VALORES los teclea la persona; el secreto va con entrada oculta y nunca se
# muestra ni queda en el historial. Solo se reporta la cantidad de bytes.
#
# Uso:
#   infra/scripts/set-storage-secrets.sh [ARCHIVO_ENV]
#     dev  (por defecto):  backend/.env
#     vps:                 infra/.env
#
# Backblaze B2 (S3-compatible): toma estos datos de la consola de B2.
#   - AWS_ACCESS_KEY_ID      = keyID de la Application Key
#   - AWS_SECRET_ACCESS_KEY  = applicationKey (el secreto; solo se ve al crearla)
#   - AWS_DEFAULT_REGION     = el tramo del endpoint, p. ej. us-west-004
#   - AWS_BUCKET             = nombre del bucket
#   - AWS_ENDPOINT           = https://s3.<region>.backblazeb2.com
# Para B2 se deja AWS_USE_PATH_STYLE_ENDPOINT=false (estilo virtual-host).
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
  grep -vE "^${key}=" "$ENV_FILE" > "$ENV_FILE.tmp" && mv "$ENV_FILE.tmp" "$ENV_FILE"
  printf "%s='%s'\n" "$key" "$val" >> "$ENV_FILE"
  printf '  -> %s: %s bytes\n' "$key" "$(printf '%s' "$val" | wc -c | tr -d ' ')"
}

set_literal() {  # set_literal CLAVE VALOR  (valor fijo, no secreto)
  grep -vE "^${1}=" "$ENV_FILE" > "$ENV_FILE.tmp" && mv "$ENV_FILE.tmp" "$ENV_FILE"
  printf '%s=%s\n' "$1" "$2" >> "$ENV_FILE"
  printf '  -> %s=%s\n' "$1" "$2"
}

printf 'Cargando credenciales de almacenamiento en %s\n\n' "$ENV_FILE"

printf '== Bucket de objetos (Backblaze B2 / S3-compatible) ==\n'
set_key AWS_ACCESS_KEY_ID     plain
set_key AWS_SECRET_ACCESS_KEY secret
set_key AWS_DEFAULT_REGION    plain
set_key AWS_BUCKET            plain
set_key AWS_ENDPOINT          plain

printf '\n== Opciones de compatibilidad ==\n'
set_literal AWS_USE_PATH_STYLE_ENDPOINT false

printf '\n== Activar el disco s3 para los archivos ==\n'
printf 'Poner FILES_DISK=s3 (los adjuntos irán al bucket)? [s/N] '
IFS= read -r ans
case "$ans" in
  s|S|y|Y) set_literal FILES_DISK s3 ;;
  *) printf '  -> FILES_DISK sin cambios (sigue en local)\n' ;;
esac

printf '\nListo. Haz la prueba de conexión/subida antes de dar por bueno el bucket.\n'
