# Runbook de despliegue — PR #1 `feat/checkout-fixes-upsell` (13 commits)

> ✅ **DESPLEGADO el 2026-12-09** como release `2026.12.09-1` (black-box 200 en panel/api/web). Las notas de abajo quedan corregidas con lo aprendido.
>
> ## CORRECCIÓN CRÍTICA — invocación real de ESTE VPS (no la del VPS viejo)
> - El repo del VPS está **desconectado de GitHub** (`origin` = bundle viejo en /tmp). Para traer código: crear un **bundle incremental** en local (`git bundle create hub-update.bundle feat/rama ^<commit-que-prod-ya-tiene>`), `scp` al VPS, `git fetch /tmp/hub-update.bundle rama:rama` + `git checkout rama`.
> - El stack usa **TRES** archivos de compose, no dos: `docker-compose.yml` + `docker-compose.production.yml` + **`docker-compose.vps.yml`** (este último pone `POSTGRES_PASSWORD: null` etc.; sin él, postgres queda *unhealthy* por `POSTGRES_PASSWORD` y `POSTGRES_PASSWORD_FILE` a la vez, y arranca mailpit indebido).
> - El proyecto compose se llama **`alojamientoplus`** (no el default `infra`). Fijar sesión así:
>   ```sh
>   cd /var/www/alojamientoplus/infra
>   ln -s .env.production .env            # compose solo auto-carga un archivo llamado .env
>   export COMPOSE_PROJECT_NAME=alojamientoplus
>   export COMPOSE_FILE=docker-compose.yml:docker-compose.production.yml:docker-compose.vps.yml
>   export HUB_RELEASE=<tag>
>   docker compose build && docker compose up -d --remove-orphans
>   ```
> - **Migraciones:** la app se conecta con rol de **privilegio mínimo** → no puede leer la tabla `migrations` (`permission denied`). En este VPS el esquema se cargó por dump lógico, así que **no se corre `artisan migrate`**. Los seeders que tocan tablas gestionadas por la app en runtime (p. ej. `notification_templates`) **sí** funcionan con `docker exec hub_app php artisan db:seed`.


**Para:** quien ejecuta por SSH en el VPS de producción (VPS propio, `panel.nubeconecta.com`; Caddy como servicio `proxy`).
**Preparado:** 2026-12-08. **Regla:** en prod solo `build` + `up` + reseed idempotente + **verificación de solo lectura**. **Nunca** correr pruebas en prod.

Comandos desde `infra/`. El contenedor de la app es `hub_app` (ajusta si tu `container_name` difiere).

---

## 0. Qué entra y qué necesita

| Cambio | ¿Migración? | ¿Reseed? | ¿Rebuild? |
|---|---|---|---|
| Avisos al cliente (billing/servicios/dominios) | No | **Sí** `NotificationsSeeder` | — |
| Prep S3 (paquete `league/flysystem-aws-s3-v3`) | No | No | **Sí** (composer en el build) |
| Scaffolding env Contabo/WHM/registradores | No | No | — |
| Fase 2 VPS, checkout, fix seguridad Bóveda | No | No | — |

- **Sin migraciones nuevas.** (Igual confirmamos con `migrate:status`.)
- Los drivers nuevos quedan en `manual` y los discos en `local` por defecto → **desplegar sin cargar credenciales es seguro**; no cambia comportamiento.

---

## 1. Backup de la base (obligatorio antes de nada)

```sh
cd infra
DB_DATABASE=<db> DB_OWNER_USERNAME=<owner> WP_DB_NAME=<wpdb> ./scripts/backup-production.sh
```
Confirma `infra/backups/hub-backup-<STAMP>.tar.gz` y **replícalo fuera del host**.

## 2. Traer el código

Opción recomendada: desplegar la rama directamente (el PR #1 sigue abierto; no hace falta fusionar para probar).
```sh
git fetch --all --tags
git checkout feat/checkout-fixes-upsell
git pull --ff-only
export HUB_RELEASE=2026.12.08-1   # etiqueta nueva de esta release
```

## 3. Construir y levantar (rebuild instala el paquete S3 y reconstruye los SPA)

```sh
docker compose -f docker-compose.yml -f docker-compose.production.yml build
docker compose -f docker-compose.yml -f docker-compose.production.yml up -d
```
`up -d` recrea los contenedores cambiados (incluidos `worker`/Horizon y `scheduler`).

## 4. Migraciones (confirmar que NO hay pendientes de esta rama)

```sh
docker exec hub_app php artisan migrate:status | tail -20
# Si aparece algo pendiente inesperado, páralo y consúltalo. Si no hay nada nuevo, continúa.
```
(No se esperan migraciones nuevas en este despliegue.)

## 5. Reseed de las plantillas de aviso (idempotente, upsert)

```sh
docker exec hub_app php artisan db:seed --class="Database\\Seeders\\NotificationsSeeder" --force
```

## 6. Verificación de solo lectura (sin pruebas)

```sh
# Plantillas de aviso nuevas presentes (debe ser >= 1 cada una)
docker exec hub_app php artisan tinker --execute="echo App\Modules\Notifications\Models\NotificationTemplate::whereIn('code',['billing.invoice_issued','billing.payment_received','service.activated','domain.expiry_notice'])->count();"

# Horizon y scheduler arriba
docker compose -f docker-compose.yml -f docker-compose.production.yml ps worker scheduler
docker exec hub_app php artisan schedule:list | grep -i domain
```
En el navegador (solo mirar):
- Portal del cliente con un servicio VPS → tarjeta de accesos + "revelar" funciona.
- Checkout / `/gracias` legible; login y secciones ya desplegadas intactas.

(Opcional, rendimiento) `docker exec hub_app php artisan optimize`. En rollback: `optimize:clear`.

## 7. Tareas de post-despliegue (CRÍTICAS, tuyas)

- **Mercado Pago**: revertir a credenciales de **producción** + webhook secret de producción (si quedaron en sandbox del demo).
- **Revocar** el token cPanel/WHM que quedó expuesto.
- Dejar en `manual` los drivers de VPS/hosting/registradores hasta tener prueba supervisada.

## 8. Rollback

```sh
export HUB_RELEASE=<tag anterior>
docker compose -f docker-compose.yml -f docker-compose.production.yml up -d
```
No hay migraciones que revertir. `NotificationsSeeder` es upsert: no borra nada al reaplicar la versión anterior. Si algo quedó inconsistente, restaurar el backup del paso 1.

---

## No entra en este despliegue (go-live posterior, necesita credenciales)
S3 real (`AWS_*` + `*_DISK=s3`), WHM en vivo, Contabo en vivo, conectores de registrador. Todo queda listo para "enchufar" sin tocar código.
