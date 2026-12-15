# Runbook de despliegue — M-TEN Fase 1 + Fase 2 (SaaS comercial)

**Rama de origen:** `feat/tenancy-f1-saas` · **HEAD a desplegar:** `a0bde4e`
**Baseline en prod:** `22b4713` (release `2026.12.11-1`, ya vivo, rama `feat/checkout-fixes-upsell`)
**Release nuevo:** `2026.12.11-2`
**Regla:** en prod solo `build` + `up` + migración/seeders idempotentes + **verificación de solo lectura**. **Nunca** pruebas en prod.
**VPS propio:** `root@77.216.199.240` (clave `~/.ssh/alojamientoplus_vps`), repo `/var/www/alojamientoplus`, proyecto docker `alojamientoplus`, app = `hub_app`, proxy = `hub_proxy` (Caddy).
**Delta:** 3 commits, 45 archivos (~3330 líneas), **1 migración**, **sin tocar el plugin WP**.

| Commit | Cambio |
|---|---|
| e7df67b | F1 — esquema SaaS (kind, 7 cols en saas_plans, 7 tablas, guard) + API pública web comercial + autoregistro + token de servicio |
| 1bc096a | F2 — cobro SaaS al inquilino (catálogo auto, TenantBillingService, listener InvoicePaid, "Mi suscripción" back+front) |
| a0bde4e | fix — `card_payment_available` se evalúa en contexto operadora |

---

## 0. Qué entra (impacto en datos)

- **1 migración:** `2026_12_11_000000_create_tenancy_saas_tables` — añade `organizations.kind` (CHECK operator|tenant, **backfill desde is_operator**), 7 columnas comerciales a `saas_plans`, 7 tablas nuevas (`saas_addons`, `tenant_accounts`, `tenant_addons`, `tenant_signups`, `tenant_domains`, `tenant_usage_snapshots`, `tenant_lifecycle_events`), función/trigger `hub_tenant_accounts_guard()` y GRANTs (tenant_lifecycle_events solo SELECT,INSERT). Solo PostgreSQL. Las 7 tablas NO existen en prod (F1-lite solo creó `saas_plans` + columnas de inquilino), así que no hay colisión.
- **Seeders idempotentes:** IdentitySeeder (marca `kind='operator'`), SettingsSeeder (ajustes nuevos `tenancy.signup.*`/`tenancy.billing.*`, conservador: no pisa lo configurado), TenancyBillingSeeder (catálogo `NUBE-SAAS` + planes de facturación por saas_plan×ciclo). SaasPlanSeeder **solo si** prod no tiene planes.
- **`scheduler`:** sin tareas nuevas en F1/F2 (la de `tenancy:expire-subscriptions` ya está desde F1-lite). Se recrea igual por el rebuild.
- **Externos que NO bloquean:** DNS/TLS wildcard de subdominios, token de la web comercial (`tenancy:create-web-token`), self-signup real desde la web. El provisioning crea el registro del subdominio de plataforma pero no necesita DNS para funcionar el panel.

---

## 1. Pre-flight (solo lectura, ANTES de tocar nada)

```sh
cd /var/www/alojamientoplus/infra
ln -sf .env.production .env
export COMPOSE_PROJECT_NAME=alojamientoplus
export COMPOSE_FILE=docker-compose.yml:docker-compose.production.yml:docker-compose.vps.yml

# (a) ¿Prod tiene planes SaaS? (decide si se corre SaasPlanSeeder)
docker exec hub_app php artisan tinker --execute="echo App\Modules\Tenancy\Models\SaasPlan::count();"
# (b) ¿Existe tasa de IGV vigente? (TenantBillingService la necesita para facturar) — debe imprimir >=1
docker exec hub_app php artisan tinker --execute="echo DB::table('tax_rates')->where('code','igv')->count();"
# (c) La org operadora existe y está marcada (debe imprimir 1)
docker exec hub_app php artisan tinker --execute="echo App\Modules\Identity\Models\Organization::where('is_operator',true)->count();"
```
- (a) = 0 → añadir `SaasPlanSeeder` al paso 5 (3 planes demo). Si ya hay planes del negocio, NO sembrar los demo.
- (b) = 0 → **parar**: el negocio debe tener IGV en `tax_rates` antes de que F2 pueda emitir facturas. (En dev faltaba; en el AlojamientoPlus real debería estar.)

## 2. Backup de la base (OBLIGATORIO — hay migración)

```sh
cd /var/www/alojamientoplus/infra
# el script no tiene bit de ejecución → correr con bash (gotcha del VPS)
DB_DATABASE=<db> DB_OWNER_USERNAME=<owner> WP_DB_NAME=<wpdb> bash scripts/backup-production.sh
```
Valores reales en `infra/.env.production` / `infra/secrets/`. Confirma `infra/backups/hub-backup-<STAMP>.tar.gz` y **replícalo fuera del host** (off-site no está configurado).

## 3. Traer el código (bundle incremental — el repo del VPS está desconectado de GitHub)

Desde **local** (scp desde Windows: nombre pelado, no `C:\...`):
```sh
scp -i ~/.ssh/alojamientoplus_vps \
  hub-tenancy-f1f2.bundle \
  root@77.216.199.240:/tmp/hub-update.bundle
```
En el **VPS** (la rama viva es `feat/checkout-fixes-upsell` en `22b4713`; esto es un fast-forward de 3 commits):
```sh
cd /var/www/alojamientoplus
git bundle verify /tmp/hub-update.bundle            # requiere 22b4713, trae a0bde4e
git fetch /tmp/hub-update.bundle feat/tenancy-f1-saas
git merge --ff-only FETCH_HEAD
git log -1 --oneline                                 # => a0bde4e
```

## 4. Construir y levantar (fijar contexto compose ANTES — gotcha del VPS)

```sh
cd /var/www/alojamientoplus/infra
ln -sf .env.production .env
export COMPOSE_PROJECT_NAME=alojamientoplus
export COMPOSE_FILE=docker-compose.yml:docker-compose.production.yml:docker-compose.vps.yml
export HUB_RELEASE=2026.12.11-2
docker compose build
docker compose up -d --remove-orphans
```
Recrea `app`, `worker` (Horizon), `scheduler`, `web` (recompila los SPA, incluida la vista "Mi suscripción") y `wordpress-plugin-init` (re-vuelco del plugin por el tag nuevo; mismo plugin, inofensivo).

## 5. Migración + seeders

**Migración como `hub_owner`** (el rol de la app solo tiene DML — gotcha crítico de este VPS):
```sh
docker compose exec \
  -e DB_USERNAME=hub_owner -e DB_PASSWORD_FILE=/run/secrets/db_owner_password \
  app php artisan migrate --force
```
Debe aparecer `2026_12_11_000000_create_tenancy_saas_tables ... DONE`.

Seeders (como la app; idempotentes):
```sh
docker exec hub_app php artisan db:seed --class="App\\Modules\\Identity\\Database\\Seeders\\IdentitySeeder" --force
docker exec hub_app php artisan db:seed --class="App\\Modules\\Settings\\Database\\Seeders\\SettingsSeeder" --force
# Solo si el pre-flight (a) dio 0:
# docker exec hub_app php artisan db:seed --class="Database\\Seeders\\SaasPlanSeeder" --force
docker exec hub_app php artisan db:seed --class="Database\\Seeders\\TenancyBillingSeeder" --force
```

## 6. Verificación de solo lectura (sin pruebas)

```sh
# kind backfilleado: la operadora es 'operator' (debe imprimir 1)
docker exec hub_app php artisan tinker --execute="echo App\Modules\Identity\Models\Organization::where('kind','operator')->count();"
# Catálogo de facturación SaaS creado (producto + planes SAAS-*): producto debe existir
docker exec hub_app php artisan tinker --execute="echo DB::table('products')->where('code','NUBE-SAAS')->count().'/'.DB::table('plans')->where('code','like','SAAS-%')->count();"
# Guard de tenant_accounts presente
docker exec hub_app php artisan tinker --execute="echo DB::selectOne(\"select count(*) c from pg_proc where proname='hub_tenant_accounts_guard'\")->c;"
# Ruta pública de planes responde (200 con lista, aunque vacía)
curl -s -o /dev/null -w "%{http_code}\n" https://panel.nubeconecta.com/api/v1/public/saas/plans
# Horizon + scheduler arriba
docker compose ps worker scheduler
```
En el navegador (solo mirar, con el superadmin):
- Panel → **Plataforma → Cuentas de la plataforma**: carga (inquilinos + planes).
- Panel → **Plataforma → Mi suscripción**: como operador debe mostrar el estado vacío "esta organización no es un inquilino" (la operadora no tiene cuenta). El flujo real de "Mi suscripción" se ve con un inquilino.
- Secciones ya vivas sin cambios (Inicio, Cobranza, Facturas, Bóveda).

(Opcional) `docker exec hub_app php artisan optimize`. Rollback: `optimize:clear`.

## 7. Post-despliegue (externo, no bloquea)

- **Token de la web comercial** para el autoregistro: `docker exec hub_app php artisan tenancy:create-web-token` (emite el token `saas:signup`; guardarlo en el plugin/web cuando se construya el self-signup).
- **DNS/TLS wildcard** `*.nubeconecta.com` para los subdominios de inquilino (requisito de la visión SaaS; ver memoria externos-vision-saas).
- **Mercado Pago**: ya está en producción; el botón "Pagar con tarjeta" de "Mi suscripción" aparecerá solo con la pasarela viva (en dev salía oculto por no tener access_token).

## 8. Rollback

```sh
cd /var/www/alojamientoplus/infra
export COMPOSE_PROJECT_NAME=alojamientoplus
export COMPOSE_FILE=docker-compose.yml:docker-compose.production.yml:docker-compose.vps.yml
export HUB_RELEASE=2026.12.11-1
docker compose up -d                                  # imágenes 2026.12.11-1 siguen presentes
# (código) git reset --hard 22b4713
# (esquema, solo si imprescindible — borra las 7 tablas SaaS + columnas):
#   docker compose exec -e DB_USERNAME=hub_owner -e DB_PASSWORD_FILE=/run/secrets/db_owner_password app php artisan migrate:rollback --step=1 --force
```
Los seeders son upsert/insert-if-missing (no borran). Ante inconsistencia, restaurar el backup del paso 2.
