# Plan de respaldo y recuperación — NubeConecta

> **Para quién:** quien mantiene el sistema en producción.
> **Qué cubre:** qué se respalda, dónde, cada cuánto, y el procedimiento exacto para restaurar tras una caída grave.
> **Regla única e innegociable:** un respaldo cuya restauración no se ha probado **no cuenta como respaldo**.

---

## 1. Qué se respalda

El script [`infra/scripts/backup-production.sh`](../infra/scripts/backup-production.sh) genera un archivo **único, fechado y con checksums** que contiene:

| Contenido | Origen | Cómo |
| --- | --- | --- |
| Base de datos del sistema | PostgreSQL (`hub`) | `pg_dump -Fc` (formato custom, comprimido) → `hub-postgres.dump` |
| Base de datos de la web | MariaDB de WordPress | `mariadb-dump --single-transaction --routines --events` → `wordpress-mariadb.sql` |
| Archivos subidos a la web | `wp-content/uploads` | `tar.gz` → `wordpress-uploads.tar.gz` |
| Manifiesto | — | fecha UTC + nombres de BD + `sha256sum` de los tres archivos → `MANIFEST` |

El resultado es `backups/hub-backup-AAAAMMDDTHHMMSSZ.tar.gz` (permisos `600`).

> **Nota sobre los archivos del módulo Files y las exportaciones GDPR:** si `FILESYSTEM_DISK`/`FILES_DISK` apuntan a **S3** (recomendado para producción), esos archivos ya viven fuera del VPS y los respalda/retiene el propio S3 (versioning del bucket). Si están en disco `local`, hay que incluirlos aparte en la copia off-site. Los **secretos** (`infra/secrets/*.txt`, en especial `hub_vault_key.txt`) **no** los incluye este script: respáldalos por separado y en un lugar seguro — sin la clave de la bóveda, los secretos cifrados de la BD son irrecuperables.

---

## 2. Dónde se guarda (y el talón de Aquiles)

- Por defecto, el archivo queda **solo en el VPS** (`infra/backups/`). Eso **no** sobrevive a una falla del servidor.
- Para que haya copia **fuera del host (off-site)**, el script cifra y sube el archivo si defines estas variables en `infra/.env.production`:

```bash
BACKUP_GPG_PASSPHRASE=<frase-secreta>     # cifra el archivo con AES-256 antes de subir (recomendado)
BACKUP_S3_URI=s3://tu-bucket/hub          # requiere el cliente `aws` instalado + credenciales
# o, en su lugar, un comando propio (rclone, scp a otro host, etc.):
# BACKUP_UPLOAD_CMD=rclone copy --quiet {} remoto:hub
```

Sin alguna de esas variables el respaldo se crea igual, pero **el script avisa que quedó solo en el VPS**. Revisa ese aviso: es la diferencia entre tener respaldo y creer que lo tienes.

---

## 3. Cada cuánto (programación)

Respaldo **diario** por cron de `root` en el VPS (plantilla en [`infra/scripts/backup-cron.example`](../infra/scripts/backup-cron.example)):

```cron
17 3 * * * cd /var/www/nubeconecta/infra && set -a && . ./.env.production && set +a && ./scripts/backup-production.sh >> /var/log/hub-backup.log 2>&1
```

- Corre todos los días a las **03:17**.
- Carga las variables de `.env.production` (incluidas las de off-site).
- Deja la salida en `/var/log/hub-backup.log`.

**Retención:** `BACKUP_RETENTION_DAYS` (por defecto **30 días**). El script borra automáticamente los archivos locales más antiguos que ese umbral. Define una retención equivalente o mayor en el destino off-site (ciclo de vida del bucket S3).

> Antes de cada despliegue conviene correr el script a mano una vez: `./scripts/backup-production.sh` (ver [manual de despliegue](despliegue-produccion.md)).

---

## 4. Verificar que un respaldo sirve

1. Descarga el archivo y, si está cifrado, descífralo:
   ```bash
   gpg --batch --yes --passphrase "$BACKUP_GPG_PASSPHRASE" -o hub-backup.tar.gz -d hub-backup-....tar.gz.gpg
   ```
2. Descomprímelo y **verifica los checksums** contra el `MANIFEST`:
   ```bash
   tar -xzf hub-backup.tar.gz && cd .work-*
   sha256sum -c <(grep -E 'dump|sql|uploads' MANIFEST)   # debe decir "OK" en los tres
   ```
3. Al menos una vez al mes, haz una **restauración de prueba** completa (sección 5) en un entorno aparte.

---

## 5. Procedimiento de restauración

> Hazlo en un entorno de recuperación o de pruebas primero. Restaurar sobre producción **sobrescribe** datos.

```bash
# 0) Tener el archivo descomprimido (sección 4). Dentro están:
#    hub-postgres.dump · wordpress-mariadb.sql · wordpress-uploads.tar.gz · MANIFEST

cd /var/www/nubeconecta/infra
export COMPOSE="docker compose -f docker-compose.yml -f docker-compose.production.yml --env-file .env.production"

# 1) Levantar solo las bases de datos
$COMPOSE up -d postgres wordpress_db
```

**a) PostgreSQL (sistema).** Restaurar como dueño (`hub_owner`):
```bash
OWNER_PW=$(cat secrets/db_owner_password.txt)
# Copia el dump al contenedor y restáuralo (--clean recrea objetos):
docker cp hub-postgres.dump $($COMPOSE ps -q postgres):/tmp/hub.dump
$COMPOSE exec -e PGPASSWORD="$OWNER_PW" postgres \
  pg_restore --clean --if-exists --no-owner -U hub_owner -d hub /tmp/hub.dump
# Reasegurar los permisos del usuario de runtime tras restaurar:
$COMPOSE run --rm -e DB_USERNAME=hub_owner app php artisan hub:db:app-user
```

**b) MariaDB (WordPress).**
```bash
WP_ROOT_PW=$(cat secrets/wp_db_root_password.txt)
cat wordpress-mariadb.sql | $COMPOSE exec -T -e MYSQL_PWD="$WP_ROOT_PW" wordpress_db \
  mariadb -uroot wordpress
```

**c) Archivos subidos de WordPress.**
```bash
$COMPOSE up -d wordpress
cat wordpress-uploads.tar.gz | $COMPOSE exec -T wordpress \
  tar -C /var/www/html/wp-content -xzf -
```

**d) Secretos y clave de bóveda.** Restaura `infra/secrets/*.txt` desde su copia segura. En especial `hub_vault_key.txt`: debe ser **exactamente la misma** clave con la que se cifraron los secretos de la BD; si no coincide, los secretos no se podrán descifrar.

```bash
# 2) Levantar todo y verificar (solo lectura)
$COMPOSE up -d
$COMPOSE ps
```
Verifica: inicio de sesión en panel y portal, que los datos estén completos, que la web comercial cargue y que la bóveda revele un secreto de prueba (confirma que la clave es correcta).

---

## 6. Escenarios de recuperación

| Escenario | Qué hacer |
| --- | --- |
| Borrado accidental de datos recientes | restaurar la última copia diaria en un entorno aparte, extraer lo necesario y reponerlo; evitar sobrescribir toda la producción si el resto está bien. |
| Corrupción / pérdida de la BD | restauración completa (sección 5) sobre la BD afectada. |
| Pérdida total del VPS | aprovisionar servidor nuevo → instalación inicial ([despliegue](despliegue-produccion.md) §2) → restaurar desde la copia **off-site** → restaurar secretos y clave de bóveda. |
| Pérdida de la clave de bóveda | **no hay recuperación** de los secretos cifrados; habría que recapturar manualmente cada credencial de conector. Por eso se respalda aparte y por duplicado. |

---

## 7. Lista de verificación (checklist)
- [ ] El cron diario está instalado y `/var/log/hub-backup.log` muestra éxito reciente.
- [ ] El respaldo se sube **off-site** (el log **no** dice "quedó SOLO en el VPS").
- [ ] Los archivos off-site están **cifrados** (`BACKUP_GPG_PASSPHRASE`) y la frase está guardada en lugar seguro.
- [ ] La **clave de bóveda** y los demás secretos están respaldados **fuera** del flujo anterior.
- [ ] Si los archivos del módulo Files están en disco `local`, se incluyen en la copia off-site (o se migraron a S3).
- [ ] Se hizo una **restauración de prueba** en el último mes y funcionó.
