# Manual de instalación y despliegue en producción — NubeConecta

> **Para quién:** quien mantiene el sistema en el servidor.
> **Qué cubre:** instalación inicial en un VPS, el procedimiento de cada nueva versión (release) y las tareas programadas.
> **Entorno de referencia:** VPS Linux con Docker, Caddy para TLS, una base PostgreSQL y una MariaDB (WordPress), todo con `infra/docker-compose.yml` + `infra/docker-compose.production.yml`.
> Para levantar en tu máquina (desarrollo), ver el [README](../README.md).

---

## 0. Reglas de oro

1. **Nunca despliegues desde `main` sin probar.** El flujo es: rama por tarea → `make verify` → pruebas → *build* → despliegue.
2. **En producción no se corren pruebas.** Se despliega el *bundle* ya probado en desarrollo y solo se verifica en **lectura**.
3. **Las migraciones y el *seeding* se ejecutan como dueño de la BD (`hub_owner`), no como el usuario de runtime** (`hub_app_login`, que tiene permisos limitados). Si olvidas esto, la migración falla por permisos.
4. **Los secretos se generan en el servidor**, en `infra/secrets/*.txt`, y **nunca** se suben al repositorio.
5. **Cada tabla nueva necesita su `GRANT` al usuario de aplicación.** Si una tabla recién migrada no es accesible en runtime, revisa los permisos.

---

## 1. Requisitos del servidor

- Linux con **Docker** y **Docker Compose v2**.
- Dominios apuntando al VPS (registro A):
  - el **dominio del sistema** (`HUB_DOMAIN`): panel, portal y API;
  - la **web comercial** (`WP_DOMAIN`, normalmente `www.…`);
  - opcional, `*.nubeconecta.com` (comodín) para los **subdominios por inquilino**.
- Puertos 80 y 443 abiertos (Caddy gestiona el TLS con Let's Encrypt).

---

## 2. Instalación inicial (primera vez)

```bash
# 1) Traer el código
sudo mkdir -p /var/www/nubeconecta && cd /var/www/nubeconecta
git clone <repo> .
cd infra

# 2) Configurar el entorno de producción
cp .env.production.example .env.production
#   Edita .env.production: HUB_DOMAIN, WP_DOMAIN, SANCTUM_STATEFUL_DOMAINS,
#   ACME_EMAIL, datos de correo (MAIL_*), HUB_PORTAL_URL, HUB_RELEASE, retención de backups.

# 3) Crear los secretos (uno por archivo; permisos 600)
mkdir -p secrets && chmod 700 secrets
# Genera cada contraseña/clave y guárdala en su archivo:
openssl rand -base64 32 > secrets/db_owner_password.txt
openssl rand -base64 32 > secrets/db_app_password.txt
openssl rand -base64 32 > secrets/wp_db_password.txt
openssl rand -base64 32 > secrets/wp_db_root_password.txt
openssl rand -base64 32 > secrets/redis_password.txt
# Clave de app de Laravel (base64:...): se genera más abajo con artisan, o:
php -r "echo 'base64:'.base64_encode(random_bytes(32)).PHP_EOL;" > secrets/laravel_app_key.txt
# Clave de la BÓVEDA (AES-256-GCM, 32 bytes en base64). ¡Guárdala aparte! Sin ella no se descifran los secretos.
php -r "echo base64_encode(random_bytes(32)).PHP_EOL;" > secrets/hub_vault_key.txt
# Contraseña del correo saliente:
printf '%s' 'LA-CLAVE-SMTP' > secrets/mail_password.txt
chmod 600 secrets/*.txt
```

```bash
# 4) Construir y levantar
cd /var/www/nubeconecta/infra
export COMPOSE="docker compose -f docker-compose.yml -f docker-compose.production.yml --env-file .env.production"
$COMPOSE build
$COMPOSE up -d postgres redis
#   Espera a que postgres esté "healthy":
$COMPOSE ps

# 5) Migrar y sembrar como DUEÑO de la BD (hub_owner), no en runtime
$COMPOSE run --rm \
  -e DB_USERNAME=hub_owner \
  app php artisan migrate --force
$COMPOSE run --rm -e DB_USERNAME=hub_owner app php artisan db:seed --force
#   Crear/ajustar el usuario de runtime restringido y sus permisos:
$COMPOSE run --rm -e DB_USERNAME=hub_owner app php artisan hub:db:app-user

# 6) Levantar el resto
$COMPOSE up -d
$COMPOSE ps      # todo "running"/"healthy"
```

Caddy emitirá los certificados TLS automáticamente en el primer acceso a cada dominio.

---

## 3. Despliegue de una nueva versión (release)

Nomenclatura de releases: `AAAA.MM.DD-N` (p. ej. `2026.12.21-3`), que se fija en `HUB_RELEASE`.

```bash
cd /var/www/nubeconecta
git fetch origin
git checkout <rama-o-tag-probado>   # nunca un commit sin probar
git pull --ff-only

cd infra
export COMPOSE="docker compose -f docker-compose.yml -f docker-compose.production.yml --env-file .env.production"

# (opcional) respaldo previo — ver docs/respaldo-y-recuperacion.md
./scripts/backup-production.sh

# 1) Reconstruir imágenes con el código nuevo
$COMPOSE build

# 2) Migraciones nuevas, SIEMPRE como hub_owner
$COMPOSE run --rm -e DB_USERNAME=hub_owner app php artisan migrate --force
#    Si el cambio trae semillas de permisos/ajustes/catálogo nuevos:
$COMPOSE run --rm -e DB_USERNAME=hub_owner app php artisan db:seed --class=<SeederQueCambió> --force
#    Si hay tablas nuevas, asegúrate de los GRANT al usuario de app:
$COMPOSE run --rm -e DB_USERNAME=hub_owner app php artisan hub:db:app-user

# 3) Recrear los contenedores de aplicación con la imagen nueva
$COMPOSE up -d

# 4) Limpiar cachés de Laravel (según el cambio)
$COMPOSE exec app php artisan config:cache
$COMPOSE exec app php artisan route:cache
$COMPOSE exec app php artisan view:clear     # tras cambios en vistas Blade (landing/correos)
$COMPOSE exec app php artisan cache:clear
```

### Verificación posterior (solo lectura)
- `$COMPOSE ps` → todos los servicios arriba y *healthy*.
- Carga el panel y el portal en el navegador; inicia sesión.
- Revisa la cola de Horizon (que `worker` procese) y el `scheduler`.
- Mira los logs: `$COMPOSE logs --tail=100 app worker`. Con `LOG_CHANNEL=stderr` los errores 5xx quedan en el log del contenedor.
- **No** corras la suite de pruebas en producción.

### Reversión (rollback)
- Vuelve al tag/rama anterior (`git checkout <tag-anterior>`), `$COMPOSE build`, `$COMPOSE up -d`.
- **Cuidado con las migraciones:** si la versión nueva migró el esquema, revertir código no revierte datos. Para un cambio de esquema delicado, restaura desde el respaldo previo (ver [respaldo y recuperación](respaldo-y-recuperacion.md)) en vez de confiar en `migrate:rollback`.

---

## 4. Tareas programadas (cron) y colas

- **Horizon** (`worker`): procesa correo, aprovisionamiento, webhooks y jobs. Debe estar siempre arriba.
- **Scheduler** (`scheduler`): corre `schedule:run` cada minuto. De ahí salen, entre otros: cobranza/mora, plazos del Libro de Reclamaciones, renovación de dominios cubiertos, cómputo de consumo (`compute-usage`), ciclo de vida de inquilinos (`run-lifecycle`), sondeo de monitores y alertas de capacidad.
- **Respaldo diario**: cron de `root` en el VPS que ejecuta `infra/scripts/backup-production.sh` (ver [plan de respaldo](respaldo-y-recuperacion.md)).

---

## 5. Correo, pagos y conectores en producción
- **Correo:** configura `MAIL_*` en `.env.production` y la clave en `secrets/mail_password.txt`. Para correo entrante→ticket, apunta el MX del dominio de soporte y activa `HUB_INBOUND_MAIL_*`.
- **Mercado Pago:** se configura **por organización desde la bóveda** (no en `.env`). En producción, credenciales reales; `MP_SANDBOX=false` solo cuando corresponda.
- **Aprovisionamiento (WHM/Contabo/Namecheap):** credenciales **en la bóveda de la organización**. Recuerda: crear un servidor, hosting o dominio es una **compra real**; en pruebas usa siempre conectores simulados o sandbox.

---

## 6. Problemas típicos de despliegue
| Síntoma | Causa probable | Qué hacer |
| --- | --- | --- |
| La migración falla por permisos | se corrió como `hub_app_login` | reejecutar con `-e DB_USERNAME=hub_owner`. |
| 500 "Session store not set" al iniciar sesión | dominios Sanctum mal configurados | revisar `SANCTUM_STATEFUL_DOMAINS` (incluye los subdominios); no toques `SESSION_DOMAIN` sin necesidad. |
| Una tabla nueva da error de permisos en runtime | falta el `GRANT` al usuario de app | correr `hub:db:app-user`. |
| Cambios en Blade (landing/correos) no se ven | vistas cacheadas | `php artisan view:clear`. |
| TLS no se emite para un subdominio de inquilino | `/internal/tls-check` no lo reconoce | verificar que el inquilino/dominio esté activo; revisar logs de Caddy (`proxy`). |

---

## 7. Referencias
- Compose: `infra/docker-compose.yml` + `infra/docker-compose.production.yml`.
- Entorno: `infra/.env.production.example`, `backend/.env.example`.
- Proxy/TLS: `infra/Caddyfile`.
- Respaldo y restauración: [docs/respaldo-y-recuperacion.md](respaldo-y-recuperacion.md).
- Arquitectura: [docs/arquitectura.md](arquitectura.md).
