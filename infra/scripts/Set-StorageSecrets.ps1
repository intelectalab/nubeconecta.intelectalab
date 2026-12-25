<#
  Asistente (PowerShell) para cargar las credenciales del bucket de objetos
  (S3 / S3-compatible como Backblaze B2) que usa el modulo Files: adjuntos de
  tickets, documentos, respaldos.

  El secreto se teclea OCULTO (Read-Host -AsSecureString); los valores quedan
  solo en el .env indicado (ignorado por git), nunca en pantalla ni en el chat.

  Uso (en PowerShell, desde la raiz del repo):
    dev:   powershell -ExecutionPolicy Bypass -File infra/scripts/Set-StorageSecrets.ps1 -EnvFile backend/.env
    vps:   (en el servidor se usa el .sh; este script es para Windows)

  Backblaze B2 (S3-compatible), datos de la consola de B2:
    AWS_ACCESS_KEY_ID     = keyID de la Application Key
    AWS_SECRET_ACCESS_KEY = applicationKey (el secreto; solo visible al crearla)
    AWS_DEFAULT_REGION    = tramo del endpoint, p. ej. us-west-004
    AWS_BUCKET            = nombre del bucket
    AWS_ENDPOINT          = https://s3.<region>.backblazeb2.com
#>
param([string]$EnvFile = "backend/.env")

$ErrorActionPreference = "Stop"
if (-not (Test-Path $EnvFile)) { Write-Error "No existe $EnvFile. Crea el archivo o pasa -EnvFile con la ruta correcta."; exit 1 }

# Lee el .env preservando el orden y las lineas que no tocamos.
$lines = @(Get-Content -LiteralPath $EnvFile)

function Set-EnvKey([string]$key, [string]$value) {
  $line = "$key=`"$value`""
  $found = $false
  for ($i = 0; $i -lt $script:lines.Count; $i++) {
    if ($script:lines[$i] -match "^\s*$([regex]::Escape($key))=") { $script:lines[$i] = $line; $found = $true; break }
  }
  if (-not $found) { $script:lines += $line }
}

function Read-Plain([string]$key) {
  $v = Read-Host "$key"
  return $v
}

function Read-Secret([string]$key) {
  $sec = Read-Host "$key (oculto, Enter=sin cambios)" -AsSecureString
  $bstr = [Runtime.InteropServices.Marshal]::SecureStringToBSTR($sec)
  try { return [Runtime.InteropServices.Marshal]::PtrToStringAuto($bstr) }
  finally { [Runtime.InteropServices.Marshal]::ZeroFreeBSTR($bstr) }
}

Write-Host "Cargando credenciales de almacenamiento en $EnvFile" -ForegroundColor Cyan
Write-Host "(Enter vacio = dejar el valor actual sin tocar)`n"

Write-Host "== Bucket de objetos (Backblaze B2 / S3-compatible) =="
$v = Read-Plain  "AWS_ACCESS_KEY_ID";      if ($v) { Set-EnvKey "AWS_ACCESS_KEY_ID" $v;     Write-Host "  -> AWS_ACCESS_KEY_ID: guardado" } else { Write-Host "  -> AWS_ACCESS_KEY_ID: sin cambios" }
$v = Read-Secret "AWS_SECRET_ACCESS_KEY";  if ($v) { Set-EnvKey "AWS_SECRET_ACCESS_KEY" $v; Write-Host "  -> AWS_SECRET_ACCESS_KEY: guardado ($($v.Length) chars)" } else { Write-Host "  -> AWS_SECRET_ACCESS_KEY: sin cambios" }
$v = Read-Plain  "AWS_DEFAULT_REGION";     if ($v) { Set-EnvKey "AWS_DEFAULT_REGION" $v;    Write-Host "  -> AWS_DEFAULT_REGION: $v" } else { Write-Host "  -> AWS_DEFAULT_REGION: sin cambios" }
$v = Read-Plain  "AWS_BUCKET";             if ($v) { Set-EnvKey "AWS_BUCKET" $v;            Write-Host "  -> AWS_BUCKET: $v" } else { Write-Host "  -> AWS_BUCKET: sin cambios" }
$v = Read-Plain  "AWS_ENDPOINT";           if ($v) { Set-EnvKey "AWS_ENDPOINT" $v;          Write-Host "  -> AWS_ENDPOINT: $v" } else { Write-Host "  -> AWS_ENDPOINT: sin cambios" }

Write-Host "`n== Opciones de compatibilidad =="
Set-EnvKey "AWS_USE_PATH_STYLE_ENDPOINT" "false"; Write-Host "  -> AWS_USE_PATH_STYLE_ENDPOINT=false"

Write-Host "`n== Activar el disco s3 para los archivos =="
$ans = Read-Host "Poner FILES_DISK=s3 (los adjuntos iran al bucket)? [s/N]"
if ($ans -match '^(s|S|y|Y)') { Set-EnvKey "FILES_DISK" "s3"; Write-Host "  -> FILES_DISK=s3" } else { Write-Host "  -> FILES_DISK sin cambios (sigue en local)" }

# Escribe el .env en UTF-8 SIN BOM (Laravel no tolera BOM en la primera linea).
$utf8NoBom = New-Object System.Text.UTF8Encoding($false)
[System.IO.File]::WriteAllLines((Resolve-Path $EnvFile), $lines, $utf8NoBom)

Write-Host "`nListo. Avisa a Claude para la prueba de conexion/subida en dev." -ForegroundColor Green
