# Manual para programadores — NubeConecta (repo `hub`)

> **Para quién es este manual:** desarrolladores que se incorporan al código o necesitan una referencia de arquitectura, convenciones y flujo de trabajo.
> **Qué cubre:** stack, estructura del repo, anatomía de un módulo, contratos compartidos, convenciones transversales, pruebas y despliegue, y dónde está cada cosa.
> **Fuente de verdad:** el código y los documentos técnicos de `docs/`; este manual los enlaza, no los reemplaza. Última actualización: 2026-12-11.

---

## Índice

1. [Qué es el sistema](#1-qué-es-el-sistema)
2. [Stack y servicios](#2-stack-y-servicios)
3. [Estructura del repositorio](#3-estructura-del-repositorio)
4. [Arranque en desarrollo](#4-arranque-en-desarrollo)
5. [Anatomía de un módulo backend](#5-anatomía-de-un-módulo-backend)
6. [Contratos transversales (app/Shared)](#6-contratos-transversales-appshared)
7. [Autenticación, permisos y multitenancy](#7-autenticación-permisos-y-multitenancy)
8. [Convenciones de API](#8-convenciones-de-api)
9. [Modelo de datos y estrategia de esquema](#9-modelo-de-datos-y-estrategia-de-esquema)
10. [Frontend (SPAs admin y portal)](#10-frontend-spas-admin-y-portal)
11. [Colas, correo e integraciones](#11-colas-correo-e-integraciones)
12. [Pruebas](#12-pruebas)
13. [Despliegue a producción](#13-despliegue-a-producción)
14. [Documentación técnica de referencia](#14-documentación-técnica-de-referencia)

---

## 1. Qué es el sistema

NubeConecta es un **SaaS de gestión** para una empresa de hosting/cloud (marca comercial *AlojamientoPlus*). Es un **monolito modular** Laravel con dos SPAs (panel interno y portal del cliente) y un plugin de WordPress que conecta las webs comerciales. El repositorio interno se llama `hub`.

- La operación se organiza por **módulos de negocio** (Clientes, Catálogo, Pedidos, Servicios, Facturación, Soporte, etc.).
- La UI usa **lenguaje llano orientado al cliente**, no jerga técnica (principio transversal de producto).
- El modelo contempla **multitenancy** (varias organizaciones), hoy con una organización operando.

---

## 2. Stack y servicios

| Pieza | Tecnología |
| --- | --- |
| Backend | PHP 8.3, **Laravel 12** |
| Base de datos | **PostgreSQL 16** (fuente de verdad del esquema: `database/schema.sql`) |
| Cache / colas | **Redis** + **Horizon** |
| Autenticación | **Sanctum** (cookie de sesión para las SPA; tokens bearer para API pública) |
| Frontend | **React** + **Vite** + TypeScript (monorepo en `frontend/`, Tailwind) |
| Web comercial | **Blade SSR** servido por `hub_app` (migrado desde WordPress) + plugin WP connector |
| Infra | **Docker** (compose por entorno); producción en VPS propio con Caddy (TLS) |
| Correo | SMTP (Elastic Email en prod); Mailpit en desarrollo |
| Pagos | **Mercado Pago** (Checkout Pro) |

---

## 3. Estructura del repositorio

```
hub/
├── backend/            Laravel 12
│   ├── app/
│   │   ├── Modules/<Modulo>/     un paquete por dominio de negocio
│   │   ├── Shared/              contratos y utilidades transversales
│   │   └── Providers/
│   ├── bootstrap/{app.php, providers.php}   alias de middleware y registro de providers
│   ├── config/hub.php          configuración propia del dominio
│   ├── database/
│   │   ├── schema.sql          esquema canónico (fuente de verdad)
│   │   ├── migrations/         migración base + cambios incrementales
│   │   └── seeders/            seeders (incluye demo y KB)
│   ├── database/seeds/*.json   permisos, roles, settings, kpis (datos semilla)
│   ├── resources/views/public/ landing Blade SSR
│   └── tests/Feature/<Modulo>/
├── frontend/
│   ├── apps/admin/     SPA del panel interno
│   ├── apps/portal/    SPA del portal del cliente
│   └── packages/api/   cliente de API tipado compartido (hub.*)
├── infra/              docker-compose por entorno, nginx, secrets
├── docs/               documentación técnica (00–14, modulos/, manuales/)
└── .claude/            notas de despliegue, planes y auditorías internas
```

Módulos backend actuales (`backend/app/Modules/`): Billing, Brands, Catalog, Cloud, Contracts, Customers, Domains, Files, Finance, Identity, Inventory, Mail, Monitoring, Notifications, Orders, Providers, Sales, Services, Settings, Support, Tenancy, Vault, WebConnector, Work.

---

## 4. Arranque en desarrollo

Con Docker (recomendado):

```bash
cp infra/.env.example infra/.env
cp backend/.env.example backend/.env
docker compose -f infra/docker-compose.yml up -d --build postgres redis app web worker
docker compose -f infra/docker-compose.yml exec app php artisan key:generate
docker compose -f infra/docker-compose.yml exec app php artisan migrate
curl http://localhost:8080/api/v1/health
```

Dentro de los contenedores, `DB_HOST=postgres` y `REDIS_HOST=redis` llegan por el compose y tienen prioridad sobre `backend/.env`. El correo de desarrollo cae en **Mailpit** (http://localhost:8025); nada sale a Internet.

Admin inicial: `php artisan hub:create-admin correo@dominio [--generate | --password-env=VAR]`.
Datos semilla (idempotente): `php artisan db:seed` (permisos desde `database/seeds/permissions.json`, roles desde `roles.json`).

Detalle completo en [backend/README.md](../../backend/README.md).

---

## 5. Anatomía de un módulo backend

Cada módulo vive en `app/Modules/<Modulo>/` con:

```
<Modulo>ServiceProvider.php     registra rutas y bindings
routes/api.php                  endpoints del módulo
Models/                         modelos Eloquent
Services/                       lógica de negocio
Http/{Controllers,Resources,Middleware}/
Console/                        comandos artisan
Database/Seeders/
```

El provider se agrega en `bootstrap/providers.php` y carga sus rutas en `boot()`:

```php
Route::middleware('api')->prefix('api/v1')->name('api.v1.')
    ->group(__DIR__.'/routes/api.php');
```

Reglas:

- **Un módulo no importa modelos de otro.** Lo compartido vive en `app/Shared` o se expone como un *puerto* (interfaz) que otro módulo implementa (p. ej. `App\Shared\Contracts\AccessControl`, implementado por Identity).
- La comunicación entre módulos es por **eventos de dominio** (`OrderApproved`, `PlanChanged`, `BrandThemeVersionPublished`, …) y por esos puertos.
- Referencia canónica de un módulo: `app/Modules/Identity`. Muchos módulos tienen su propio `README.md` con detalle y pendientes (Catalog, Orders, Services, Billing, …).

---

## 6. Contratos transversales (app/Shared)

| Contrato | Para qué |
| --- | --- |
| `BelongsToOrganization` (concern) | Filtro global por `organization_id` y relleno automático |
| `TracksVersionAndActor` (concern) | `created_by`/`updated_by` y `version`+1 en cada cambio |
| `CurrentOrganization` | Resuelve la organización activa (una hoy; `HUB_ORGANIZATION_ID` si hay varias) |
| `AuditLogger` | `record('invoice.issued', 'invoice', $id, $before, $after, …)` dentro de la transacción; cadena de hash; `config/hub.php → audit.redact` oculta claves sensibles; `php artisan hub:audit:verify` |
| `ProblemRenderer` / `ProblemException` | Errores RFC 9457 `application/problem+json` |
| `VersionGuard` | Control de concurrencia optimista en PATCH (`version` → 409 `version_conflict`) |
| `CursorPagination` | Listados con `sort`, `page[size]` (25, máx. 100), `page[cursor]` |
| `SettingsResolver` / `SettingsReader` / `SettingsWriter` | Ajustes jerárquicos: contrato → cliente → producto → marca → global |
| `OutboundUrlGuard` | Anti-SSRF: rechaza/fija hosts privados en webhooks salientes |
| `hub_next_code()` / `DocumentNumberAllocator` | Correlativos legibles y numeración de comprobantes sin huecos |

---

## 7. Autenticación, permisos y multitenancy

Alias de middleware (en `bootstrap/app.php`):

| Middleware | Efecto |
| --- | --- |
| `hub.auth` | `auth:sanctum` + sesión activa (no revocada en `user_sessions`); si no, 401 |
| `permission:<codigo>[,<codigo>]` | Exige **todos** los permisos de los roles vigentes. 403 `forbidden`; 403 `mfa_required` si el permiso es sensible (`permissions.is_sensitive`) y la MFA no es reciente |
| `mfa.recent` | MFA de la sesión con menos de `security.sensitive_action_mfa_max_age_minutes` |
| `user.type:<staff\|customer>` | Separa panel (`/admin`) y portal (`/portal`); un `customer` recibe 403 en `/admin` |
| `idempotency[:optional]` | Cabecera `Idempotency-Key` (ver docs/06 §6) |

- **Permisos** con forma `<modulo>.<entidad>.<accion>`, cargados desde `database/seeds/permissions.json`; la app solo los lee.
- **Roles**: `superadmin` (break-glass, `*`), `admin` (operativo acotado, protegido por `SystemAdminGuard`) y roles operativos. Ver [docs/05-permisos-y-roles.md](../05-permisos-y-roles.md).
- **Multitenancy**: id y correo de usuario son **globales**; `TenantUserProvider` resuelve al usuario sin el scope de organización y el middleware de tenant fija la organización tras `auth:sanctum`. El módulo **Tenancy** gestiona inquilinos y planes SaaS (solo el operador; `admin` denegado).

---

## 8. Convenciones de API

- Prefijo `/api/v1`; `routes/api.php` por módulo, registradas por el provider.
- `GET /api/v1/health` → 200 si app+BD+Redis ok, 503 si algo falla (sin excepción).
- **Errores** (RFC 9457): toda excepción en `api/*` sale como `application/problem+json` `{type,title,status,code,detail,errors?,request_id}`, con `X-Request-Id`. Negocio: `throw new ProblemException(409, 'invalid_transition', '…')` y helpers `::forbidden()`, `::versionConflict()`, `::validation([...])`. Títulos en `lang/{es,en}/problems.php` según `Accept-Language`.
- **Concurrencia**: PATCH lleva `version`; `VersionGuard::check(...)` → 409.
- **Listados**: `CursorPagination::respond($query, $request, ['created_at','name'], XResource::class)` → `{data, meta:{next_cursor,…}, links}`.
- **Idempotencia**: repetición → misma respuesta (`Idempotent-Replayed: true`); otro cuerpo → 422; en curso → 409.
- Contrato completo y códigos de problema: [docs/06-api.md](../06-api.md) y [docs/01-contrato-de-nombres.md](../01-contrato-de-nombres.md).

---

## 9. Modelo de datos y estrategia de esquema

- **`database/schema.sql` es la fuente de verdad** (206 tablas, con CHECK, índices parciales, triggers y `REVOKE`). Se aplica como *migración base* (`0000_..._load_canonical_schema`) **solo si la tabla `users` no existe**; si initdb ya cargó el esquema, no hace nada.
- **Regla para cambios**: cada cambio de esquema es una migración Laravel nueva **y** se refleja en `schema.sql`. `database/verificar_schema.sh` valida el archivo.
- Catálogo navegable de las tablas: [biblioteca-de-datos.md](biblioteca-de-datos.md). Modelo entidad-relación y detalle por módulo: [docs/02-modelo-de-datos.md](../02-modelo-de-datos.md). Máquinas de estado: [docs/03-maquinas-de-estado.md](../03-maquinas-de-estado.md).

---

## 10. Frontend (SPAs admin y portal)

- Monorepo en `frontend/` con dos apps (`apps/admin`, `apps/portal`) y paquetes compartidos (`packages/api` expone el cliente tipado `hub.*`).
- Construidas con **Vite**; la imagen `hub-nginx` las compila (multi-stage) y sirve `/srv/admin/` y `/srv/portal/`.
- Las SPAs usan **cookie de sesión** de Sanctum (dominios en `SANCTUM_STATEFUL_DOMAINS`).
- Aplican el **tema de marca** publicado (tokens `--brand*`) en panel y portal.
- **Patrón de UI**: las tarjetas/KPI/avisos deben ser clicables y llevar a su lista ya filtrada, no números planos.
- **Gotcha del selector de marca**: el selector del encabezado usa UUIDs de marca **reales** (`hub.brands.list`); resuelve nombres con `brandName()` del contexto, **no** con el mapa demo `BR` (keyed por ids demo), para no romper vistas al filtrar.

Pantallas y rutas: [docs/07-pantallas.md](../07-pantallas.md).

---

## 11. Colas, correo e integraciones

- **Horizon** (`config/horizon.php`): un supervisor por cola — `critical`, `webhooks`, `provisioning`, `billing`, `sync`, `notifications`, `monitoring`, `default`. El worker ejecuta `php artisan horizon`; panel en `/horizon`.
- **Correo del portal**: dar acceso o `POST .../portal-invitation` encola `PortalLinkMail` con `{HUB_PORTAL_URL}/#/activar?token=…` (72 h). Tokens solo como hash en `user_tokens`, de un solo uso. El correo sale por cola: Horizon debe estar en marcha.
- **WebConnector (plugin WP)**: sitios con token bearer de solo lectura; avisos de invalidación firmados (`X-Hub-Signature: t=…,v1=HMAC-SHA256`) con reintentos. Secretos cifrados AES-256-GCM (`HUB_VAULT_KEY`).
- **Facturación electrónica**: `EInvoiceConnector` **simulado** (`HUB_EINVOICE_DRIVER=fake`) hasta activar la integración real.
- Integraciones y conectores: [docs/08-integraciones.md](../08-integraciones.md).

---

## 12. Pruebas

> **Regla operativa:** los tests se corren **solo en desarrollo**, contra la BD `hub_test` (nunca `hub_app`/`hub`, nunca en producción). En producción solo build + up + verificación de solo lectura.

### Stack de pruebas

- **Pest** (sobre PHPUnit) para el backend: pruebas de característica por módulo en `tests/Feature/<Modulo>/`. Varias suites exigen **PostgreSQL** (en SQLite se omiten).
- **Vitest** para las pruebas unitarias del frontend (paquetes y componentes de `frontend/`).
- **Playwright** para las pruebas de extremo a extremo de las SPAs (`admin` y `portal`).

### Cómo correrlas en desarrollo

- Dentro del contenedor de la app, **siempre** con la BD de pruebas: `docker exec -e DB_DATABASE=hub_test hub_app php artisan test`.
- **Gotcha crítico:** `php artisan test` **sin** `DB_DATABASE=hub_test` corre contra la BD real `hub` y la **vacía** (`migrate:fresh`). Nunca lo lances sin ese override.
- Filtrar una suite o un caso concreto: añade `--filter "BackupSyncTest"` al comando anterior.
- Imagen sin dependencias de desarrollo: en un contenedor sin montajes, contra postgres/redis, `composer install && php artisan test` con `DB_CONNECTION=pgsql`.
- Frontend: `cd frontend && npm run build` debe pasar; las unitarias con **Vitest** y las de extremo a extremo con **Playwright**.

### Qué probar (flujo obligatorio)

Según CLAUDE.md, **se escriben primero las pruebas** que reflejan los criterios de aceptación de la historia, y como mínimo:

- **Un caso de rechazo** por historia: permiso denegado, validación o transición de estado inválida.
- **Permisos por rol:** la acción exige el `x-permission` exacto del OpenAPI; el backend lo aplica con policies, no solo el frontend.
- **Aislamiento por `organization_id`:** una prueba que demuestre que una organización no ve ni toca datos de otra (scope global + seguridad de filas T-45).
- Auditoría e idempotencia donde apliquen: toda escritura queda auditada; `Idempotency-Key` en pagos, pedidos, aprovisionamiento y emisión de comprobantes.

### Verificadores del kit (antes del PR)

No son pruebas unitarias, pero forman parte de la verificación antes de abrir un pull request. `make verify` (o `make -k verify` para ver todos los hallazgos) corre:

- `database/verificar_schema.sh` — carga el esquema en un PostgreSQL temporal y corre sus pruebas.
- `tools/verificar_coherencia.py` — permisos, ajustes, tablas y estados coherentes entre archivos.
- `database/seeds/settings_table.py validate` — `settings.json` vs. la tabla de `docs/09`.
- `tools/verificar_kpis.py` — `kpis.json` contra el esquema, los ajustes, las pantallas y `docs/14`.
- `tools/verificar_backlog.py` — backlog válido (sin tiempos ni asignaciones).
- `python3 -m openapi_spec_validator api/openapi.yaml` — contrato de la API válido.

> **Antes de abrir el PR:** `make verify`, `cd backend && ./vendor/bin/pest`, `cd frontend && npm run build`. Ninguna prueba previa puede quedar rota (CLAUDE.md, regla 13).

---

## 13. Despliegue a producción

- **VPS propio** con Docker y **Caddy** (TLS). `panel.nubeconecta.com` = sistema; `www.nubeconecta.com` = web comercial; apex → www.
- Repo del VPS con `origin` basado en **git-bundle** (desconectado de GitHub): se sube un `hub-full.bundle` y se construye allí.
- Compose por capas: `COMPOSE_FILE=docker-compose.yml:docker-compose.production.yml:docker-compose.vps.yml`, `COMPOSE_PROJECT_NAME=alojamientoplus`, tag `HUB_RELEASE` exportado explícito.
- La imagen web `hub-nginx` compila las SPAs; `hub-php` corre app y worker. `.env` es symlink a `.env.production`.
- Endurecimiento: usuario de BD restringido (`hub_app_login`, DML sin DDL), `SANCTUM_EXPIRATION`, `SystemAdminGuard`, anti-SSRF. Ver [backend/README.md §Endurecimiento](../../backend/README.md).
- Notas de cada despliegue y gotchas: `.claude/despliegue-*.md`.

---

## 14. Documentación técnica de referencia

| Documento | Contenido |
| --- | --- |
| [backend/README.md](../../backend/README.md) | Arranque, contratos de módulo, middleware, esquema, endurecimiento |
| [docs/00-requerimientos.md](../00-requerimientos.md) | Requisitos, stack, colas y reintentos |
| [docs/01-contrato-de-nombres.md](../01-contrato-de-nombres.md) | Nombres de módulos, tablas, estados, permisos, roles, eventos |
| [docs/02-modelo-de-datos.md](../02-modelo-de-datos.md) | ER del núcleo, tablas por módulo, reglas del esquema |
| [docs/03-maquinas-de-estado.md](../03-maquinas-de-estado.md) | Máquinas de estado |
| [docs/04-reglas-de-negocio.md](../04-reglas-de-negocio.md) | Reglas de negocio |
| [docs/05-permisos-y-roles.md](../05-permisos-y-roles.md) | Permisos y roles |
| [docs/06-api.md](../06-api.md) | Contrato de API |
| [docs/07-pantallas.md](../07-pantallas.md) | Pantallas y rutas |
| [docs/08-integraciones.md](../08-integraciones.md) | Integraciones |
| [docs/09-centro-de-configuracion.md](../09-centro-de-configuracion.md) | Centro de configuración |
| [docs/10-seguridad-y-privacidad.md](../10-seguridad-y-privacidad.md) | Seguridad y privacidad |
| [docs/12-glosario.md](../12-glosario.md) | Glosario |
| [docs/13-plugin-wordpress-hub-connector.md](../13-plugin-wordpress-hub-connector.md) | Plugin de WordPress |
| [docs/14-indicadores.md](../14-indicadores.md) | Indicadores (KPIs) |
| [docs/modulos/M-*.md](../modulos/) | Ficha por módulo |

Manuales funcionales (no técnicos): [manual-del-sistema.md](manual-del-sistema.md), [manual-de-administrador.md](manual-de-administrador.md), [manual-de-usuario.md](manual-de-usuario.md).
