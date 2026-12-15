# Despliegue — release `2026.12.11-1` (hotfix frontend, solo `web`)

**Qué:** fix del crash de Inicio del panel al seleccionar una marca real (NubeConecta). El selector usa UUIDs reales, pero las vistas resolvían el nombre con el mapa demo `BR` → `BR[uuid]` undefined → TypeError → "Esta sección tuvo un error". Fix: `brandName()` en el contexto (ver memoria `brand-selector-real-vs-demo`).

**Commit:** `22b4713` = `2787d1a` (prod) + cherry-pick de `ab92929`. Rama de deploy `deploy/fix-marca-prod`. Base: **línea de prod** `feat/checkout-fixes-upsell`, NO `main` (main divergió).

**Alcance:** 6 archivos frontend (admin SPA). **Sin** migración, seed, cambio de backend ni de BD → no se hizo backup (el runbook lo pide solo para cambios con impacto en datos).

## Pasos ejecutados
1. Local: `git bundle create hub-fix-marca.bundle deploy/fix-marca-prod ^2787d1a` → scp a `/tmp` del VPS.
2. VPS `/var/www/alojamientoplus`: `git fetch /tmp/hub-fix-marca.bundle deploy/fix-marca-prod` + `git merge --ff-only FETCH_HEAD` → HEAD `22b4713` (rama `feat/checkout-fixes-upsell` avanzada).
3. `cd infra` · `ln -sf .env.production .env` · `export COMPOSE_PROJECT_NAME=alojamientoplus` · `export COMPOSE_FILE=docker-compose.yml:docker-compose.production.yml:docker-compose.vps.yml` · `export HUB_RELEASE=2026.12.11-1`
4. `docker compose build web` → imagen `hub-nginx:2026.12.11-1` (compila el SPA en la etapa frontend-build).
5. `docker compose up -d --no-deps web` → recrea solo `hub_web`.

## Verificación (solo lectura)
- `hub_web` healthy en `hub-nginx:2026.12.11-1`; `https://panel.nubeconecta.com/admin/` → 200; asset `index-Dqa6gDSq.js` → 200.
- `hub_app`/`hub_worker` intactos en `hub-php:2026.12.10-2` (backend sin cambios).
- **Pendiente del usuario:** login en el panel + elegir marca **NubeConecta** y confirmar que **Inicio** carga sin error (no pude probarlo por falta de login).

## Estado de tags (ojo para el próximo deploy)
`hub_web`=2026.12.11-1; `hub_app`/`hub_worker`/`wordpress`/`redis`=2026.12.10-2 (mezcla intencional por ser hotfix frontend). `.env.production` conserva su `HUB_RELEASE` previo; los deploys exportan el tag explícitamente. Un deploy completo futuro debe reconstruir todas las imágenes con un tag único.

## Rollback
```sh
cd /var/www/alojamientoplus/infra
export COMPOSE_PROJECT_NAME=alojamientoplus
export COMPOSE_FILE=docker-compose.yml:docker-compose.production.yml:docker-compose.vps.yml
export HUB_RELEASE=2026.12.10-2
docker compose up -d --no-deps web     # imagen 2026.12.10-2 sigue presente
# (código) git reset --hard 2787d1a
```
