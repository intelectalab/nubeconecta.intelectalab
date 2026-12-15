# Runbook de despliegue — rama `feat/multitenancy-fase1` (17 commits)

**Para:** quien ejecuta el despliegue por SSH en el VPS de producción (Contabo 109.199.110.100).
**Fecha de preparación:** 2026-11-25 · **Estado actual:** nada de estos 17 commits está en producción.
**Regla:** en producción solo `build` + `up` + migraciones/seeders idempotentes + **verificación de solo lectura**. Nunca correr pruebas en prod. Los servicios externos (SMTP, captcha, Mercado Pago, S3, DNS wildcard, KMS) quedan para el final y **no bloquean** este despliegue.

---

## 1. Qué entra en este despliegue

| Área | Necesita migración | Necesita reseed |
|---|---|---|
| Multitenancy Fase 1/2 (planes SaaS, suscripción por inquilino, correo único global, subdominio) | **Sí** (3 migraciones) | **Sí** (permisos `tenancy.*` + roles) |
| Libro de Reclamaciones público, Respaldos, Compromisos de pago, Renovaciones, Bóveda, portal Dominios/Contratos, Rentabilidad, widget | No | No |

Las 3 migraciones son **idempotentes** y solo PostgreSQL:
- `2026_11_23_000000_add_global_user_email_unique` — índice único global de correo.
- `2026_11_23_000001_create_saas_plans_and_tenant_columns` — tabla `saas_plans` + columnas `is_operator`/`saas_plan_id`/`saas_status`/`saas_renewal_date` en `organizations`, **y marca sola a la primera organización como operadora**.
- `2026_11_24_000000_add_organizations_subdomain` — columna `subdomain`.

El `scheduler` gana una tarea nueva: `tenancy:expire-subscriptions` diaria a las 02:00 (suspende inquilinos con suscripción vencida). Por eso hay que reconstruir ese contenedor.

El branding por subdominio (`ResolveTenantFromHost`) **queda desactivado** mientras `HUB_TENANT_BASE_DOMAIN` esté vacío → desplegar sin el DNS wildcard es seguro.

---

## 2. ⚠️ Pre-flight CRÍTICO — correos duplicados

El índice único global `users (lower(email))` **fallará la migración** si en prod existen dos usuarios (de cualquier organización) con el mismo correo. Hay que verificarlo **antes** de migrar. Debe decir `OK sin duplicados`:

```sh
docker exec hub_app php artisan tinker --execute="\$d=DB::table('users')->whereNull('deleted_at')->selectRaw('lower(email) e, count(*) c')->groupBy('e')->havingRaw('count(*)>1')->get(); echo \$d->isEmpty()?'OK sin duplicados':\$d->toJson();"
```

Si aparecen duplicados: resolverlos (renombrar/fusionar) con el dueño del dato antes de continuar. No forzar la migración.

---

## 3. Backup de la base de datos (obligatorio antes de migrar)

Desde `infra/` en el VPS (usa los secretos ya presentes en el servidor):

```sh
cd infra
DB_DATABASE=<db> DB_OWNER_USERNAME=<owner> WP_DB_NAME=<wpdb> ./scripts/backup-production.sh
```

Confirma que se creó `infra/backups/hub-backup-<STAMP>.tar.gz` y replícalo fuera del host.

---

## 4. Traer el código y elegir la etiqueta de release

En tu máquina (si aún no está subida):
```sh
git push origin feat/multitenancy-fase1
```

En el VPS, en el repo. Dos opciones según tu flujo habitual:
- **A (recomendada):** fusionar a `main` y desplegar `main`.
- **B:** desplegar la rama directamente (`git checkout feat/multitenancy-fase1`).

```sh
git fetch --all --tags
git checkout <main|feat/multitenancy-fase1>
git pull --ff-only
export HUB_RELEASE=2026.11.25-1   # etiqueta nueva de esta release
```

---

## 5. Construir y levantar (incluye el build de los SPA admin/portal)

Desde `infra/` (prod superpone ambos compose):

```sh
cd infra
docker compose -f docker-compose.yml -f docker-compose.production.yml build
docker compose -f docker-compose.yml -f docker-compose.production.yml up -d
```

`up -d` recrea los contenedores cambiados, incluidos `worker` (Horizon) y `scheduler`.

---

## 6. Migraciones

Primero revisa qué está pendiente, luego aplica:

```sh
docker exec hub_app php artisan migrate:status
docker exec hub_app php artisan migrate --force
```

Deben aparecer como aplicadas las 3 migraciones de la sección 1. (`--force` aplica **todo** lo pendiente; por eso revisaste `migrate:status` antes.)

---

## 7. Reseed de permisos y roles del sistema (idempotente)

Aplica los permisos `tenancy.*` nuevos y deja los roles de sistema exactamente como define `roles.json` (superadmin sigue con `*`; admin denegado para Tenancy por diseño). No toca roles personalizados:

```sh
docker exec hub_app php artisan db:seed --class="App\\Modules\\Identity\\Database\\Seeders\\IdentitySeeder" --force
```

**Opcional** — 3 planes SaaS por defecto (Básico/Pro/Ilimitado) para la operadora (si prefieres crearlos a mano en el panel, omite este paso):

```sh
docker exec hub_app php artisan db:seed --class="Database\\Seeders\\SaasPlanSeeder" --force
```

---

## 8. Verificaciones de solo lectura (sin pruebas)

```sh
# La org operadora quedó marcada (debe imprimir 1)
docker exec hub_app php artisan tinker --execute="echo App\Modules\Identity\Models\Organization::where('is_operator',true)->count();"

# Permiso tenancy sembrado (debe imprimir >= 1)
docker exec hub_app php artisan tinker --execute="echo App\Modules\Identity\Models\Permission::where('code','like','tenancy.%')->count();"

# Horizon y scheduler arriba
docker compose -f docker-compose.yml -f docker-compose.production.yml ps worker scheduler
docker exec hub_app php artisan schedule:list | grep -i tenancy
```

En el navegador (solo mirar, no modificar):
- Entrar al panel con el superadmin → ver la sección **Plataforma** (inquilinos + planes) y el uso por inquilino.
- Que el login normal sigue funcionando (resolución por correo).
- Libro de Reclamaciones público: el endpoint `POST /api/v1/public/wp/complaints` responde con token del sitio (se probará de verdad al colocar el bloque en el sitio — externo).
- Secciones ya desplegadas no deben verse afectadas (Respaldos, Bóveda, Cobranza, CRM, Inicio).

(Opcional, rendimiento) cachear config/rutas: `docker exec hub_app php artisan optimize`. En rollback recuerda `optimize:clear`.

---

## 9. Rollback

1. Volver la etiqueta anterior y recrear:
   ```sh
   export HUB_RELEASE=<tag anterior>
   docker compose -f docker-compose.yml -f docker-compose.production.yml up -d
   ```
2. Las 3 migraciones tienen `down()` idempotente si hiciera falta revertir el esquema:
   ```sh
   docker exec hub_app php artisan migrate:rollback --step=3 --force
   ```
   (Ojo: revertir borra `saas_plans` y las columnas SaaS; solo si es imprescindible.)
3. Si algo quedó inconsistente, restaurar el backup de la sección 3.

---

## 10. Pendiente externo (después, no bloquea)

- **SMTP/Brevo** + plantilla `complaint.received` → correo de constancia del Libro y notificaciones reales.
- **Captcha** (Turnstile/reCAPTCHA) → activar el gancho `CaptchaVerifier` del formulario público.
- **Mercado Pago** → cobros reales.
- **S3** → subida real de imágenes del login (y posible almacén de respaldos).
- **DNS wildcard + certificado** + `HUB_TENANT_BASE_DOMAIN` → subdominios y branding por inquilino (Fase 2).
- **KMS** → clave de bóveda por organización.
- **Respaldos**: ejecución automática por la API del nodo (JetBackup/cPanel).
- Colocar el `<script>` del widget (bloque `libro-reclamaciones`) en el sitio comercial.
