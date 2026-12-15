# Runbook de despliegue — release `2026.12.10-2` (delta de 7 commits)

**Rama:** `feat/checkout-fixes-upsell` · **Baseline en prod:** `59d6556` (release `2026.12.10-1`, ya vivo) · **HEAD a desplegar:** `2787d1a`
**Regla:** en prod solo `build` + `up` + reseed idempotente + **verificación de solo lectura**. **Nunca** pruebas en prod.
**VPS propio:** `root@77.216.199.240` (clave `~/.ssh/alojamientoplus_vps`), repo en `/var/www/alojamientoplus`, Caddy = servicio `proxy`, contenedor app = `hub_app`.

---

## 0. Qué entra (delta sobre lo ya desplegado)

| Commit | Cambio | Migración | Reseed | Rebuild | WP |
|---|---|---|---|---|---|
| 27b70a1 | Cupón descuenta el 1.º periodo en checkout | No | No | Sí (backend) | — |
| 5031b1a | Campo de cupón en el checkout de la web (plugin v1.4.0) | No | No | — | **plugin** |
| e533daf | Previsualización en vivo del cupón | No | No | Sí (backend) | **plugin** |
| 7032f60 | ARCO Ley 29733 — backend (Support) | No* | **Sí** | Sí | — |
| 19d06fd | ARCO — pestaña admin (SPA) | No | No | Sí (SPA) | — |
| 3a07d26 | ARCO — canal público en la web | No | No | Sí | **plugin** |
| 2787d1a | Editor de login más claro + botón legible | No | No | Sí (SPA) | — |

- **Sin migraciones nuevas.** La tabla `privacy_requests` ya existe en el esquema de prod; el correlativo `PRV` y el ticket se crean en runtime. (*) Igual se confirma con `migrate:status` — en este VPS el rol de la app no lee `migrations`, así que basta con que no haya cambios de esquema (no los hay).
- **Plugin v1.5.0**: se despliega **solo** al subir `HUB_RELEASE`. El contenedor `wordpress-plugin-init` compara `.hub-plugin-version` con `HUB_RELEASE` y, al diferir, re-vuelca el plugin horneado en la imagen (que `build` reconstruye desde `plugins/hub-connector/`). No hay copia manual de archivos.
- **Reseed**: `NotificationsSeeder` ahora incluye la plantilla de acuse ARCO `privacy_request.received` (upsert, idempotente).

---

## 1. Backup de la base (obligatorio)

```sh
cd /var/www/alojamientoplus/infra
DB_DATABASE=<db> DB_OWNER_USERNAME=<owner> WP_DB_NAME=<wpdb> ./scripts/backup-production.sh
```
Confirma `infra/backups/hub-backup-<STAMP>.tar.gz` y **replícalo fuera del host**.

## 2. Traer el código (bundle incremental — el repo del VPS está desconectado de GitHub)

Desde **local**, copiar el bundle ya creado:
```sh
scp -i ~/.ssh/alojamientoplus_vps \
  "<scratchpad>/hub-update-2026.12.10-2.bundle" \
  root@77.216.199.240:/tmp/hub-update.bundle
```
En el **VPS** (la rama ya está en checkout; esto es un fast-forward de 7 commits):
```sh
cd /var/www/alojamientoplus
git bundle verify /tmp/hub-update.bundle          # debe requerir 59d6556 y traer 2787d1a
git fetch /tmp/hub-update.bundle feat/checkout-fixes-upsell
git merge --ff-only FETCH_HEAD
git log -1 --oneline                               # => 2787d1a
```

## 3. Construir y levantar (fijar contexto compose ANTES — gotcha de este VPS)

```sh
cd /var/www/alojamientoplus/infra
ln -sf .env.production .env                        # compose solo auto-carga un archivo .env
export COMPOSE_PROJECT_NAME=alojamientoplus
export COMPOSE_FILE=docker-compose.yml:docker-compose.production.yml:docker-compose.vps.yml
export HUB_RELEASE=2026.12.10-2                     # <-- NUEVO tag: dispara el re-vuelco del plugin
docker compose build
docker compose up -d --remove-orphans
```
`up -d` recrea app, `worker`/Horizon, `scheduler`, y `wordpress-plugin-init` (actualiza el plugin a 1.5.0).

## 4. Confirmar que NO hay migraciones pendientes

```sh
docker exec hub_app php artisan migrate:status | tail -20 || echo "(rol sin acceso a migrations — esperado en este VPS)"
```
No se espera nada nuevo. **No** correr `artisan migrate`.

## 5. Reseed de plantillas de aviso (incluye el acuse ARCO)

```sh
docker exec hub_app php artisan db:seed --class="Database\\Seeders\\NotificationsSeeder" --force
```

## 6. Verificación de solo lectura

```sh
# Acuse ARCO presente (>=1)
docker exec hub_app php artisan tinker --execute="echo App\Modules\Notifications\Models\NotificationTemplate::where('code','privacy_request.received')->count();"
# Job diario de plazos ARCO registrado
docker exec hub_app php artisan schedule:list | grep -i -E "privacy|Privacy"
# Plugin actualizado en el volumen de WP
docker exec hub_wordpress cat /var/www/html/wp-content/plugins/hub-connector/.hub-plugin-version 2>/dev/null || true
docker compose ps worker scheduler wordpress
```
En el navegador (solo mirar):
- **Checkout de la web** (`www.nubeconecta.com`): aparece el campo de cupón; "Aplicar" muestra el descuento antes de pagar.
- **Panel → Soporte → Datos personales (ARCO)**: la pestaña carga; crear/verificar identidad/responder funciona.
- **Login del portal**: nombre "Nube|Conecta" resaltado; botón «Ingresar» legible (no apagado).

(Opcional) `docker exec hub_app php artisan optimize`. Rollback: `optimize:clear`.

## 7. Tareas manuales de post-despliegue

- **WordPress (contenido):** colocar el shortcode `[hub_datos_personales]` en una página (p. ej. *Política de Privacidad*) para habilitar el canal público ARCO. El campo de cupón del checkout ya sale solo.
- **Plazo legal ARCO:** `HUB_PRIVACY_ARCO_RESPONSE_DAYS` (def. 15 días hábiles) y `HUB_PRIVACY_ARCO_WARN_DAYS` (def. 3). Funcionan con el default; **confirmar con asesoría** el plazo exacto por tipo y, si cambia, ponerlo en `.env.production` y `up -d`.
- **Mercado Pago:** verificar que siguen las credenciales/webhook de **producción** (no sandbox del demo).
- **Revocar** el token cPanel/WHM expuesto (pendiente de rondas anteriores).

## 8. Rollback

```sh
cd /var/www/alojamientoplus/infra
export COMPOSE_PROJECT_NAME=alojamientoplus
export COMPOSE_FILE=docker-compose.yml:docker-compose.production.yml:docker-compose.vps.yml
export HUB_RELEASE=2026.12.10-1
docker compose up -d
# (si hace falta volver el código) git reset --hard 59d6556
```
No hay migraciones que revertir. `NotificationsSeeder` es upsert (no borra). Ante inconsistencia, restaurar el backup del paso 1.
