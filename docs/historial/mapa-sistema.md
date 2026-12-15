# Mapa del sistema: AlojamientoPlus, Hub Central

> Fuentes: los reportes de los lectores (docs-core, modulos-a, modulos-b, database, backend-infra, frontend-admin, frontend-portal, prototipo-backlog), contrastados con el repo.
> - **Verificado directamente:** 28 fichas `docs/modulos/M-*.md`; `database/schema.sql` con 203 `CREATE TABLE`; los 4 archivos de `src/views/*` miden 0 bytes; `backend/app` tiene solo 3 archivos; `git status`; no existe `api/`; `frontend/packages/api` está vacío; `frontend/apps/admin/dist` está ignorado por git.
> - Lo que no se pudo comprobar va marcado como "(sin verificar)".

---

## 1. Resumen ejecutivo

- **Qué es.** Plataforma interna (`hub`) que reúne los servicios tecnológicos de unos 400 clientes: hosting, VPS, cloud, dominios, correo, SSL, CDN, Moodle, WordPress y sistemas a medida.
  - Opera 4 marcas, 1 RUC emisor y monedas PEN y USD.
  - Incluye CRM, pedidos y aprovisionamiento, facturación SUNAT, cobranza, soporte con SLA, bóveda de credenciales, monitoreo, un portal del cliente por marca y un plugin de WordPress para las webs públicas.
- **Stack declarado.**
  - Backend: monolito modular en Laravel con PHP 8.3, PostgreSQL 16, Redis con Horizon y Sanctum.
  - Frontend: 2 SPA en React 18, TypeScript y Vite (`admin`, `portal`) y el paquete `@hub/ui`.
  - Contrato de API: OpenAPI 3.0.3 descrito en `docs/06-api.md`, pero **el archivo `api/openapi.yaml` no está en el repo**. No existe el directorio `api/`.
  - Despliegue: Docker en un VPS de Contabo, S3 y Elastic Email.
- **Estado global.** Es un proyecto dirigido por la especificación.
  - **Especificación muy completa:**
    - Docs 00 a 14, 28 fichas de módulo, 277 reglas de negocio y 31 máquinas de estado.
    - API documentada en `docs/06-api.md:14` con 733 rutas y 1090 operaciones. No se puede verificar contra un OpenAPI real.
    - 241 pantallas, esquema SQL de 203 tablas con 166 pruebas, 641 permisos, 192 ajustes, 78 KPI y un backlog de 446 ítems.
  - **Implementación casi nula.**
    - El backend es el esqueleto de Laravel 12, sin ningún módulo.
    - El admin y el portal son maquetas con datos ficticios, sin llamadas a la API.
    - El plugin de WordPress es una maqueta.
  - **Riesgos inmediatos:**
    - No se entregó el OpenAPI fuente.
    - El admin no arranca porque falta `recharts`.
    - Hay cambios sin commitear que relajan el tipado y corrompen la cabecera del backlog.

## 2. Arquitectura y despliegue

**Componentes** (`infra/docker-compose.yml`, red `hub_net`, 4 volúmenes):

| Servicio | Imagen | Puerto host | Rol | Estado real |
|---|---|---|---|---|
| `postgres` (hub_postgres) | postgres:16-alpine | `${DB_PORT:-5432}` | Base de datos; carga `database/schema.sql` en el initdb | Carga el esquema solo en el primer arranque |
| `redis` (hub_redis) | redis:7-alpine | `${REDIS_PORT:-6379}` | Colas y caché | Levantado pero sin uso (la app usa el driver `database`) |
| `app` (hub_app) | `infra/docker/php/Dockerfile` (php:8.3-fpm-alpine) | 9000 interno | PHP-FPM con Laravel | Esqueleto; no ejecuta `composer install` (depende del `vendor/` del host) |
| `web` (hub_web) | nginx:alpine | `${HTTP_PORT:-8080}` | Proxy hacia `app:9000` | No sirve las SPA aunque el comentario dice que sí |
| `worker` (hub_worker) | mismo Dockerfile | — | `php artisan horizon` | Sin `config/horizon.php` y con cola `database` |
| `scheduler` (hub_scheduler) | mismo Dockerfile | — | `schedule:run` en bucle cada 60 s | Sin tareas programadas |
| `wordpress_db` (hub_wp_db) | mariadb:10.11 | sin publicar | Base de datos de WordPress | Credenciales escritas en el compose (`wp_user`/`wp_password`/`wp_root_password`) |
| `wordpress` (hub_wordpress) | wordpress:php8.2-apache | `${WP_PORT:-8000}` | Monta `plugins/hub-connector` | El comentario de `infra/docker-compose.yml:111` dice "WordPress Multisite", pero el servicio no configura Multisite |
| SPA admin | Vite | 3000 (dev) | `frontend/apps/admin` | Maqueta |
| SPA portal | Vite | 3001 (dev) | `frontend/apps/portal` | Maqueta de alta fidelidad |

**Producción prevista** (`docs/00` §12):
- Un VPS de Contabo con `app`, `web`, `worker`, `scheduler`, Postgres y Redis.
- Archivos y respaldos en AWS S3. Correo por Elastic Email.
- Subdominios `mi.` y `admin.` de alojamientoplus.com, aún por definir (D-19).
- Entornos dev, staging y prod.
- Pipeline: análisis estático → pruebas → imágenes → staging con E2E → aprobación manual → prod.

```mermaid
flowchart LR
  subgraph Clientes
    V[Visitante web] --> WP[WordPress Multisite<br/>plugin Hub Connector :8000]
    C[Cliente] --> PRT[SPA portal :3001]
    S[Personal interno] --> ADM[SPA admin :3000]
  end
  WP -- "GET /api/v1/public/wp/* (wpSiteToken)<br/>[NO IMPLEMENTADO]" --> NG
  PRT -- "/api/v1/portal/* (Sanctum)<br/>[NO IMPLEMENTADO: datos mock]" --> NG
  ADM -- "/api/v1/admin/* (Sanctum)<br/>[NO IMPLEMENTADO: datos mock]" --> NG
  NG[nginx :8080] --> APP[app PHP-FPM :9000<br/>Laravel 12 esqueleto]
  APP --> PG[(PostgreSQL 16<br/>203 tablas)]
  APP --> RD[(Redis)]
  WK[worker Horizon] --> RD
  SCH[scheduler] --> APP
  APP -- "webhook HMAC /wp-json/hub-connector/v1/invalidate<br/>[NO IMPLEMENTADO]" --> WP
  EXT[Proveedores: WHM, Contabo, Namecheap,<br/>PayPal, pasarela, OSE, WhatsApp, Claude...] -- "/api/v1/webhooks/*" --> NG
  APP -- "Conectores (solo lectura por defecto)" --> EXT
  APP --> S3[(AWS S3)]
```

**Flujo de datos previsto.**
- Los controladores solo llaman a su propio módulo. Un módulo llama a otro únicamente por su `Contracts/`.
- Los efectos viajan como eventos de dominio que se emiten después del commit. Automation y la auditoría los escuchan.
- Colas: `critical`, `provisioning`, `billing`, `sync`, `notifications`, `monitoring`, `default` y `webhooks`.
- M-DSH usa además la cola `reports`, que no aparece en esa lista (ver §9).

## 3. Mapa de módulos

**Leyenda de estado:**
- **Especificado:** existen la ficha `docs/modulos/M-XXX.md`, las tablas en `schema.sql`, las operaciones en `docs/06-api.md` (el `api/openapi.yaml` que se cita no está en el repo) y las historias en el backlog.
- **Prototipo:** hay pantalla en `prototipo/*.html`.
- **Frontend mock:** hay vista en React con datos escritos en el código.
- **Backend:** ningún módulo tiene código en Laravel. No existe `backend/app/Modules`.

La columna "API (ops)" sale de la documentación; no está verificada contra un OpenAPI.

| Cód | Nombre (ruta / permiso) | Propósito | Tablas BD (nº, principales) | Pantalla admin (spec / real) | Pantalla portal (spec / real) | API (ops) | Estado |
|---|---|---|---|---|---|---|---|
| IDN | Identity (`identity`) | Auth Sanctum, MFA TOTP o por correo, roles y matriz de permisos, sesiones, auditoría con hash, archivos, idempotencia | 19: `users`, `roles`, `permissions`, `role_permissions`, `user_sessions`, `audit_events`, `idempotency_keys`, `code_sequences`, `files` | P-IDN-01..08 / prototipo `seguridad`, `roles`; `admin/LoginView.tsx` huérfana | P-PRT-01, 17 / `portal/LoginView.tsx` con 2 pasos y 2FA mock (ruta `acceso`); vista `seguridad` | 69 + 19 de auth | Especificado + Prototipo + Frontend mock (login) |
| CFG | Settings | Ajustes en 5 niveles, historial, simulador, horario y feriados | 4: `settings`, `setting_changes`, `holidays`, `business_hours` | P-CFG-01..06 / prototipo `ajustes`; `admin/SLAView`, `CobranzaView` (solo presentación) | — | 14 | Especificado + Prototipo + Frontend mock parcial |
| BRD | Brands | 4 marcas, 1 entidad emisora, cuentas bancarias, series, temas versionados | 6: `brands`, `legal_entities`, `bank_accounts`, `document_series`, `brand_themes`, `brand_theme_versions` | P-BRD-01..05 / prototipo `apariencia` y filtro `BRANDS` | — | 34 | Especificado + Prototipo |
| CUS | Customers | Cartera única, contactos, consentimientos, notas, fusión, ficha 360° | 4: `customers`, `contacts`, `communication_consents`, `customer_notes` | P-CUS-01..06 / prototipo `clientes`, `cliente` (8 pestañas) | P-PRT-13, 14 / portal `usuarios`, `perfil` ("Datos fiscales"), ambos estáticos | 29 | Especificado + Prototipo + Frontend mock |
| SAL | Sales | CRM en lista y Kanban, embudo, cotizaciones, WhatsApp, Meta Leads, mailing, referidos | 16: `leads`, `pipeline_stages`, `lead_stage_changes`, `quotes`, `quote_versions`, `whatsapp_*`, `mailing_*` | P-SAL-01..12 / prototipo `crm`, `cotizaciones`; `admin/CRMView` (Kanban en memoria) | — | 89 | Especificado + Prototipo + Frontend mock |
| CAT | Catalog | Productos, planes, precios PEN/USD, dominios por TLD, fichas, tipos personalizados | 13: `products`, `plans`, `plan_prices`, `domain_extensions`, `domain_tld_prices`, `service_types`, `hosting_package_specs`, `vps_plan_specs` | P-CAT-01..10 / prototipo `catalogo` (4 pestañas); `admin/CatalogView` (el alta no guarda) | — | 62 | Especificado + Prototipo + Frontend mock |
| PRV | Providers | Proveedores y cuentas, capacidades del conector, escritura habilitada | 3: `providers`, `provider_accounts`, `provider_contacts` | P-PRV-01..04 / prototipo `proveedores` | — | 19 | Especificado + Prototipo |
| SRV | Services | Servicio contratado (centro del modelo), suscripción, ciclo de vida, interruptores | 7: `services`, `subscriptions`, `service_resources`, `service_status_history`, `customer_action_flags`, `service_modalities`, `service_field_values` | P-SRV-01..06 / prototipo (pestaña de la ficha del cliente) | P-PRT-03, 04 / portal `servicios`, `servicio-detalle` | 36 | Especificado + Prototipo + Frontend mock |
| MAP | ServiceMap | Proyectos, componentes y dependencias del cliente; ficha de traspaso | 6: `client_projects`, `project_components`, `component_dependencies`, `component_metrics`, `project_procedures`, `handover_documents` | P-MAP-01..06 / prototipo (pestaña "Mapa de servicios") | P-PRT-03 / el portal agrupa servicios por `PROJ` | 27 | Especificado + Prototipo + Frontend mock parcial |
| INV | Inventory | Recursos, nodos y cuentas WHM, servidores, migración BanaHosting → VPS, CMDB | 9: `resources`, `hosting_nodes`, `hosting_accounts`, `servers`, `migration_batches`, `migration_items`, `resource_dependencies` | P-INV-01..10 / prototipo `infra`; `admin/NOCView` (alta de nodo en memoria) | Botón cPanel del portal (abre una URL fija) | 53 | Especificado + Prototipo + Frontend mock |
| CLD | Cloud | AWS, Azure, GCP y DigitalOcean en solo lectura; proyectos, recursos, presupuestos | 4: `cloud_accounts`, `cloud_projects`, `cloud_resources`, `cloud_budgets` | P-CLD-01..06 / prototipo `cloud` | — | 21 | Especificado + Prototipo |
| DOM | Domains | Más de 150 dominios con fecha real y fecha comercial, operaciones, `tld_rules`, WHOIS | 6: `domains`, `domain_operations`, `tld_rules`, `domain_regularizations`, `whois_lookups`, `domain_contacts` | P-DOM-01..08 / prototipo `dominios` | P-PRT-05, 06, 20 / portal `dominios` (acciones con `alert()`) | 34 | Especificado + Prototipo + Frontend mock |
| MAI | Mail | Correo cPanel, Google Workspace y M365, licencias, chequeos DNS, SSL | 4: `mail_services`, `mail_dns_checks`, `seat_licenses`, `ssl_certificates` | P-MAI-01..05 / prototipo `correo` | Servicio `mailcorp` en el portal | 21 | Especificado + Prototipo |
| SAA | Saas | Plataformas e instancias de Moodle y otras | 2: `saas_platforms`, `saas_instances` | P-SAA-01..05 / **sin prototipo** | — | 13 | Especificado |
| CTR | Contracts | Plantillas, cláusulas, contratos versionados, firmas, entregas de cuenta | 7: `contracts`, `contract_versions`, `contract_templates`, `contract_clauses`, `contract_signatures`, `account_handovers`, `contract_comments` | P-CTR-01..06 / prototipo `contratos` | P-PRT-12, 24 / portal `contratos` (maqueta) | 37 | Especificado + Prototipo + Frontend mock |
| ORD | Orders | Pedidos, aprovisionamiento, carrito y compra en línea | 6: `orders`, `order_items`, `provisioning_runs`, `carts`, `cart_items`, `checkout_sessions` | P-ORD-01..07 / prototipo `pedidos` | P-ORD-08..11 / no existen | 25 | Especificado + Prototipo |
| BIL | Billing | Facturas, boletas y notas; SUNAT vía OSE; pagos; cobranza; tarjeta; refacturación; conciliación | 20: `invoices`, `invoice_items`, `einvoice_submissions`, `payments`, `payment_allocations`, `payment_checkouts`, `payment_refunds`, `payment_disputes`, `dunning_*`, `provider_bills` | P-BIL-01..17 / prototipo `cobranza` (5 pestañas), `facturas`; `admin/CobranzaView` (línea de tiempo estática) | P-PRT-07..09, 22 / portal `facturas`, `pagar` (3 pasos, sin pasarela) | 97 | Especificado + Prototipo + Frontend mock |
| FIN | Finance | Costos, reparto al céntimo, rentabilidad, proyección de caja | 2: `costs`, `cost_allocations` | P-FIN-01..06 / prototipo `reportes` | — | 11 | Especificado + Prototipo |
| HLP | Helpdesk | Tickets, SLA en horario hábil, base de conocimientos, encuestas | 8: `tickets`, `ticket_messages`, `ticket_links`, `sla_policies`, `sla_targets`, `kb_articles` | P-HLP-01..07 / prototipo `tickets`; `admin/HelpDeskView`, `SLAView` | P-PRT-10, 11, 19 / portal `soporte`, `ticket-detalle` (no se pueden crear tickets) | 42 | Especificado + Prototipo + Frontend mock |
| WRK | Work | Tareas, aprobaciones, plantillas, horas, cambios, problemas | 7: `tasks`, `task_checklist_items`, `task_dependencies`, `time_entries`, `change_requests`, `problems`, `work_projects` | P-WRK-01..07 / prototipo `tareas` | — | 40 | Especificado + Prototipo |
| VLT | Vault | Secretos con AES-256-GCM, concesiones, bitácora, enlaces de un solo uso | 4: `secrets`, `secret_grants`, `secret_access_logs`, `one_time_links` | P-VLT-01..05 / prototipo `boveda` | P-PRT-21 / no existe | 16 | Especificado + Prototipo |
| MON | Monitoring | Monitores, incidentes, mantenimientos, respaldos, restauraciones, pruebas DR, alertas | 12: `monitors`, `incidents`, `incident_affected`, `backup_runs`, `restore_requests`, `alerts`, `dr_tests`, `backup_tool_accounts` | P-MON-01..13 / prototipo `monitoreo` | P-PRT-16, 23 y P-MON-09 / portal `respaldos` (maqueta) | 57 | Especificado + Prototipo + Frontend mock |
| AUT | Automation | Reglas, plantillas, notificaciones, webhooks, sync, importación y exportación, editor enriquecido | 13: `automation_rules`, `notification_templates`, `notification_deliveries`, `webhook_events`, `sync_runs`, `imports`, `exports`, `rich_text_versions` | P-AUT-01..12 / prototipo `plantillas` | P-PRT-15 / no existe | 50 | Especificado + Prototipo |
| WCN | WebConnector | Sitios WordPress, tokens, invalidación HMAC, API `/public/wp`, 17 shortcodes, formularios, documentos legales | 10: `wp_sites`, `wp_site_tokens`, `wp_cache_invalidations`, `web_forms`, `web_form_submissions`, `legal_documents`, `legal_document_versions`, `legal_acceptances` | P-WCN-01..10 / prototipo `wp` (5 pestañas) | P-WCN-11..13 / plugin `plugins/hub-connector` con 4 shortcodes mock | 59 | Especificado + Prototipo + plugin maqueta |
| LRC | Complaints | Libro de Reclamaciones por marca y Ley 29733 | 4: `complaints`, `complaint_responses`, `complaint_deletions`, `privacy_requests` | P-LRC-01..04, 07..09 / prototipo `reclamos` (`vReclamos3`) | P-LRC-05, 06, 10 / `[hub_libro_reclamaciones]` como texto estático | 25 | Especificado + Prototipo |
| AIA | Assistant | Asistente con la API de Claude en la web y el portal, 5 herramientas, topes de uso | 4: `ai_assistant_profiles`, `ai_conversations`, `ai_messages`, `ai_usage` | P-AIA-01..05 / **sin prototipo** | P-AIA-06, 07 / `portal/components/AssistantChat.tsx` (palabras clave, sin IA) | 14 | Especificado + Frontend mock |
| DSH | Dashboard (no es backend) | 3 tableros y 78 KPI en 8 grupos, con metas y snapshots | 3: `kpi_definitions`, `kpi_targets`, `kpi_snapshots`; lee unas 37 tablas | P-DSH-01..06 / prototipo `inicio`, `kpi` (52 KPI); `admin/DashboardView` (rota por `recharts`) | — | 23 | Especificado + Prototipo + Frontend mock (roto) |
| PRT | Portal (no es backend) | Portal del cliente por marca, permisos `portal.*` | 0 propias | — | P-PRT-01..24 / `prototipo/portal.html` + `frontend/apps/portal` (13 vistas y la ruta `acceso` con el login) | 73 | Especificado + Prototipo + Frontend mock (alta fidelidad) |

En el backlog aparecen además módulos que no son de negocio: Shared, Platform, Integrations, Operations y Migration.

## 4. Modelo de datos

- **Archivos.**
  - `database/schema.sql`: 5087 líneas, 342 KB, PostgreSQL 16+, 203 tablas en `public`.
  - `database/verificar_schema.sh`: 166 pruebas que se ejecutan como `hub_app`; 131 deben fallar y 35 deben pasar.
  - Semillas en `database/seeds/`.
- **Agrupación por módulo:** BIL 20, IDN 19, SAL 16, CAT 13, AUT 13, MON 12, WCN 10, INV 9, HLP 8, SRV 7, CTR 7, WRK 7, BRD 6, DOM 6, MAP 6, ORD 6, CFG 4, CUS 4, CLD 4, MAI 4, VLT 4, AIA 4, LRC 4, PRV 3, DSH 3, FIN 2, SAA 2.
- **Convenciones.**
  - Tipos y seguridad:
    - Sin ENUM; en su lugar, unos 318 `CHECK IN`.
    - No hay RLS.
    - Rol de aplicación `hub_app` (NOLOGIN).
  - Objetos de base de datos:
    - 236 `CREATE [UNIQUE] INDEX`.
    - 13 `CREATE TRIGGER` más 24 triggers dinámicos.
    - Unas 16 funciones `hub_*`.
    - 17 FK diferidas.
  - Columnas comunes:
    - `organization_id` en 201 de las 203 tablas.
    - `version` (bloqueo optimista) en 180.
    - `deleted_at` en 34.
    - `*_minor` con `currency` PEN/USD en 41.
    - `brand_id` en 40.
    - `custom jsonb` en 16.
- **Tablas de solo inserción** (12, con trigger `hub_forbid_mutation` y REVOKE): `audit_events`, `secret_access_logs`, `setting_changes`, `notification_deliveries`, `notification_delivery_events`, `webhook_events`, `webhook_event_processings`, `ai_messages`, `legal_acceptances`, `lead_stage_changes`, `complaint_deletions`, `rich_text_versions`.
- **Entidades núcleo y cadena de negocio.**
  - Cadena comercial: `leads` → `quotes` → `contracts` → `orders` → `services`/`subscriptions` → `invoices`/`invoice_items` ← `payment_allocations` ← `payments`.
  - Lado técnico: `services` ↔ `service_resources` ↔ `resources`. De `resources` cuelgan `hosting_accounts`, `domains`, `servers` y `cloud_resources`.
  - `customers` se enlaza con `brands` por `origin_brand_id` y consigo misma por `merged_into_id`.
  - `invoices` se enlaza con `legal_entities` y `document_series`, y con otra factura por `references_invoice_id` (para las notas).
- **Funciones clave:**
  - `hub_audit_chain` y `hub_audit_verify`: cadena de hash de la auditoría.
  - `hub_next_code`: genera códigos como `CLI-000123`.
  - `hub_take_document_number`: bloquea la serie y toma el siguiente número.
  - Guardas para roles, reclamos, tokens de WordPress, WHOIS y metas de KPI.
- **Semillas.**

  | Archivo | Contenido |
  |---|---|
  | `roles.json` | 9 roles: admin `*`, sales, finance, support, documentation, external_accountant, temp_technician (alcance `assigned`), customer_admin `portal.*`, customer_user |
  | `permissions.json` | 641 permisos (staff 602, customer 29, portal 10). Declara `"generated_from": "api/openapi.yaml"`, un archivo que no está en el repo, así que no se puede regenerar |
  | `settings.json` | 192 claves; 65 con `requires_definition`; prioridad contract > customer > product > brand > global |
  | `kpis.json` | 78 KPI: COM 12, CRM 8, FIN 14, COB 10, OPE 11, SOP 8, REC 6, WEB 9 |
  | `settings_table.py` | Genera y valida la tabla de `docs/09` |

- **Conflicto con Laravel.** `backend/database/migrations/` trae las 3 migraciones de serie: `0001_01_01_000000_create_users_table`, `..._create_cache_table` y `..._create_jobs_table`. La primera crea `users` (más `password_reset_tokens` y `sessions`) y chocaría con `users` de `schema.sql` si se ejecutara `migrate` contra Postgres (sin verificar).

## 5. Frontends

**Monorepo `frontend/`**
- Workspaces: `apps/*` y `packages/*`.
- `frontend/packages/` contiene `api` (directorio **vacío**, 0 archivos, creado el 16-oct) y `ui`.
- Scripts: `dev:admin`, `dev:portal` y `build`. El script `lint` no hace nada porque ningún workspace define `lint`.
- No hay router, cliente HTTP ni React Query en ninguna app.
- La spec pedía TanStack Query y Table, RHF con Zod, i18next, `<Can>` y un cliente generado en `packages/api`. Hoy `packages/api` está vacío y no hay OpenAPI del que generar el cliente.

**`apps/admin` (`@hub/admin`, puerto 3000): Frontend mock que no arranca.**
- `App.tsx` importa `lucide-react` y las 7 vistas.
- Navegación por `useState activeTab` con 7 pestañas, sin URL, sin login ni roles. Usuario fijo `admin@alojamientoplus.pe`.
- `lucide-react` y `animejs` sí están instalados. `recharts` no aparece en `frontend/apps/admin/package.json` ni en ningún `node_modules`.
- No existe `src/components`.

| Vista (`src/views`, 8 archivos) | Módulo | Estado |
|---|---|---|
| `DashboardView.tsx` | DSH | Maqueta con KPI fijos. Importa `recharts`, que no está instalado; como los imports son estáticos, se rompe toda la app |
| `NOCView.tsx` | INV | Prototipo: tabla de 3 nodos y alta en memoria |
| `CRMView.tsx` | SAL | Prototipo: Kanban de 3 columnas con arrastrar y soltar en memoria; no tiene Ganado ni Perdido |
| `CatalogView.tsx` | CAT | Maqueta parcial: tiene búsqueda; el alta no guarda; editar y borrar no hacen nada |
| `HelpDeskView.tsx` | HLP | Maqueta visual: el chat es el mismo para todos los tickets |
| `CobranzaView.tsx` | BIL/CFG | Línea de tiempo estática: −5, −1, 0, +3 (recargo 5 %), +5 (suspensión) |
| `SLAView.tsx` | HLP/CFG | Matriz estática: Crítica 15 min / 2 h, etc. |
| `LoginView.tsx` | IDN | Huérfana: no se importa y sus clases CSS no existen |

- Otros problemas del admin:
  - CSS:
    - `admin.css` tiene 1291 líneas, con tokens duplicados, mucho CSS del prototipo sin uso y 3 redefiniciones de `.sidebar` y `.nav-item`.
    - Los colores están escritos a mano, así que el modo oscuro no funciona.
  - Librerías: usa anime.js v4 con nombres de easing de la v3.
  - Accesibilidad: los modales no tienen ARIA, no se cierran con Escape y no atrapan el foco.
  - Componentes: no usa ninguno de los 4 componentes de `@hub/ui`.
  - Build: `apps/admin/dist/` existe solo en local. Lo ignora `.gitignore:5` (`/frontend/**/dist/`) y no está versionado.

**`apps/portal` (`@hub/portal`, puerto 3001): Frontend mock de alta fidelidad.**
- `src/App.tsx` es monolítico (1675 líneas).
  - La ruta se guarda con `useState` y admite 14 valores (`App.tsx:9`): 13 vistas más `acceso`.
  - `acceso` muestra `LoginView` (`App.tsx:83`). Se usa como "cerrar sesión" desde la tercera opción del menú de usuario (`App.tsx:152`) y desde el enlace "Pantalla de acceso (login)" (`App.tsx:205`).
- Barra lateral en 3 grupos:
  - **Mi cuenta:** Resumen, Mis servicios, Dominios, Respaldos.
  - **Pagos y soporte:** Facturas y pagos, Centro de soporte.
  - **Mi empresa:** Contratos, Usuarios, Seguridad y 2FA, Datos fiscales (`route='perfil'`).
- Datos de `src/data/portalData.ts` (239 líneas):
  - Cliente Andes Travel S.A.C.
  - 4 servicios, 3 dominios, 6 facturas `E001-*` y 2 tickets.
  - Tipo de cambio fijo en 3.75.
- Madurez por vista:
  - **Alta:** `resumen`, `servicios`, `facturas`.
  - **Media o media-alta:** `servicio-detalle`, `dominios`, `ticket-detalle`, `respaldos`, `soporte`.
  - **Baja:** `pagar` (3 pasos sin pasarela), `contratos`, `usuarios`, `seguridad`, `perfil`.
- `components/LoginView.tsx` (377 líneas): 2 pasos con un 2FA que acepta cualquier OTP de 6 dígitos; credenciales precargadas.
- `components/AssistantChat.tsx` (159 líneas): botón flotante que responde por palabras clave; no usa IA.
- Problemas:
  - Unas 20 acciones solo hacen `alert()`.
  - La insignia "Datos en vivo" es falsa: todo es mock.
  - Usa los iconos `upload` y `cal2`, que no existen en `@hub/ui`.
  - `portal.css` (802 líneas) es responsive pero arrastra CSS heredado sin uso.

**`packages/ui` (`@hub/ui`): madurez baja.**
- Contenido: 4 componentes con estilos inline (`Button`, `Card`, `Badge` e `Icon`, este con unos 45 SVG) y `theme/tokens.css`.
- No tiene compilación (`noEmit`), tests ni Storybook.
- Bug de tema: `[data-theme="dark"]` solo funciona si el sistema operativo ya está en modo oscuro.
- Uso real: el admin solo importa el CSS; el portal solo usa `Icon`.

**Prototipos HTML (`prototipo/`)**
- `panel.html` (3795 líneas):
  - 7 grupos y 28 rutas.
  - 4 marcas (`ap`, `sc`, `ha`, `ns`) y 4 roles simulados.
  - 52 KPI y unos 30 diálogos.
  - Conserva vistas viejas: `vTicketsOld`, `vCrmOld`, `vReclamos`, `vReclamos2`.
- `portal.html` (1843 líneas): 12 vistas y navegación móvil.
- `404-alojamientoplus.html` (265 líneas).
- Es la referencia visual más completa y cubre más que el admin en React.

## 6. Backend e integraciones

**Backend (`backend/`): esqueleto de Laravel 12.70 (commit `17759a5`).**
- `composer.json`:
  - Todavía se llama `"laravel/laravel"`.
  - Declara `laravel/framework ^12.0`, `laravel/horizon ^5.50`, `laravel/sanctum ^4.3` y `predis/predis ^3.7`.
- `app/` tiene solo 3 archivos: `Http/Controllers/Controller.php`, `Models/User.php` y `Providers/AppServiceProvider.php`. No existen `app/Modules` ni `app/Shared`.
- Rutas: `routes/web.php` (`/` → welcome) y `routes/console.php` (inspire). No hay `routes/api.php`.
- Migraciones: solo las 3 de serie (ver §4).
- Horizon 5.50.1 y Sanctum 4.3.3 están instalados pero no publicados: no hay `config/horizon.php` ni `config/sanctum.php`.
- Configuración desalineada con Docker (`.env.example`):
  - `DB_CONNECTION=sqlite`, mientras Docker levanta Postgres.
  - `QUEUE_CONNECTION=database` y `CACHE_STORE=database`.
  - `REDIS_CLIENT=phpredis`, aunque se instaló `predis`.
  - Faltan `DB_HOST`, `DB_PORT`, `DB_DATABASE`, `DB_USERNAME`, `DB_PASSWORD`, `HTTP_PORT` y `WP_PORT`.
- Tests: solo los `ExampleTest`.

**Contrato de API**
- `docs/06-api.md` describe 733 rutas y 1090 operaciones bajo `/api/v1/{admin,portal,public/wp,webhooks,auth}`.
  - Cita como fuente `api/openapi.yaml`, que **no existe en el repo**: `git ls-files` no lo muestra y `git log --all -- api/` sale vacío.
  - La versión entregada fue la 3.0.3, aunque el kit pide 3.1 (`docs/06-api.md:141`).

**Conectores especificados (`docs/08`, 37 fichas): ninguno implementado.**
- Base `Connector` con las interfaces `Hosting`, `Registrar`, `Cloud`, `Server`, `Payment`, `EInvoice`, `Mail`, `Saas`, `Messaging`, `LeadSource`, `Signature`, `Monitoring`, `Storage`, `AiAssistant`, `BackupTool`, `WordpressPluginNotifier`, `CaptchaVerifier` y `Manual`.
- Estado de verificación de proveedores:
  - **Verificado:** Contabo.
  - **Verificado parcial:** Namecheap, NameSilo, Elastic Email.
  - **Sin verificar:** OSE (D-01), pasarela de tarjetas (D-18), Global66 (D-06), WHM de BanaHosting (D-07), PoloDomains, firma (D-11), monitoreo (D-12), JetBackup (D-21), captcha (D-24), modelo de Claude (D-22), WHOIS/RDAP (D-35).
- Webhooks entrantes: `/api/v1/webhooks/{paypal, card-gateway, whatsapp, meta-leads, elastic-email, einvoice}`. Están previstos además `/signature` y `/monitoring`.

**Plugin WordPress (`plugins/hub-connector/`): maqueta.**
- Archivos: `hub-connector.php` (v1.0.0, `Network: true`), `src/Plugin.php` (188 líneas) y `README.md`.
- Implementa 4 de los 17 shortcodes de la spec, todos sin conexión al hub:
  - `[hub_planes]`: 2 planes escritos en el HTML (S/ 35 y S/ 85).
  - `[hub_whois]`: formulario sin acción.
  - `[hub_libro_reclamaciones]`: texto estático.
  - `[hub_contacto]`: datos fijos.
- Los ajustes se guardan en `hub_connector_settings` (`hub_url`, `portal_url`, `api_token`), pero ninguno se usa: no hay llamadas `wp_remote_*`.
- El endpoint `POST /wp-json/hub-connector/v1/invalidate` tiene tres problemas:
  - Usa `permission_callback => '__return_true'` (`Plugin.php` l.60), así que es público.
  - No verifica la firma HMAC `X-Hub-Signature` que exige la spec.
  - Borra un transient que nadie escribe.

## 7. Flujos clave y máquinas de estado

Según la spec (`docs/03` y `docs/04`). **Nada de esto está implementado.**

1. **Venta → servicio.**
   - `LeadWon` crea el cliente y el pedido.
   - `orders`: `draft → approved → payment_validated → provisioning → testing → active`.
   - Si fallan 3 intentos en la cola `provisioning`, el pedido pasa a `manual_review → failed → cancelled`.
   - Un producto con `requires_contract` exige un contrato en `signed_active`; el evento `ContractSigned` libera los pedidos en espera.
   - `OrderActivated → ServiceActivated` crea la suscripción y el componente en MAP, y envía la bienvenida con `one_time_links`.
2. **Facturación.**
   - El borrador se genera en `next_invoice_date − 30 d`, uno solo por suscripción y periodo.
   - Orden de cálculo: prorrateo → descuentos → cupones → saldo a favor → % de administración → IGV o exportación.
   - `invoices.status`: `draft → issued → partially_paid | paid | overdue`, más `void`. Un contracargo reabre la factura.
   - `fiscal_status` (independiente): `not_applicable → pending → accepted | rejected → voided`, vía OSE.
   - La numeración usa `hub_take_document_number()`. Una factura emitida solo se corrige con nota de crédito o débito.
3. **Pago.**
   - El voucher pasa por `reported → validated | rejected`. Lo valida finanzas, nunca quien lo registró.
   - PayPal y tarjeta solo se validan por webhook firmado y con importe coincidente.
   - Estados posteriores: `refunded` o `charged_back`.
   - `InvoicePaid` reactiva o renueva el servicio y marca el compromiso de pago como `kept`.
4. **Cobranza → suspensión.**
   - Avisos en D-30, D-15, D-7, D-3 y D; suspensión en D+1 o el siguiente día hábil.
   - Herencia de reglas: contrato > cliente > producto > marca > general.
   - Un `payment_promises` en `open` posterga la suspensión; si pasa a `broken`, suspende automáticamente.
   - Los clientes exentos reciben avisos pero no se suspenden.
   - `services`: `active ↔ suspended → terminated` tras 10 días, con respaldo previo y aprobación del admin. La suscripción pasa a `paused`.
   - Los dominios nunca se suspenden y la baja definitiva nunca es automática.
5. **Tickets y SLA.**
   - Estados: `new → open → in_progress ↔ waiting_customer | waiting_provider → escalated → resolved → closed | reopened`.
   - Un ticket en `waiting_customer` se cierra solo a los 7 días.
   - `CheckSlaBreaches` corre cada 5 min en horario hábil, con feriados de Perú.
   - SLA inicial (primera respuesta / resolución): crítica 1 h / 4 h, alta 4 h / 1 d, media 8 h / 3 d, baja 1 d / 5 d.
6. **Dominios.**
   - `domain_operations`: `requested → email_confirmed → (in_review →) sent → completed | rejected`.
   - `transfer_out` exige más de 60 días desde el registro y ninguna deuda.
   - El código de autorización se entrega por enlace de un solo uso.
7. **Migración BanaHosting → VPS propio.**
   - `migration_items`: `pending → copied → testing → dns_changed → verified → closed`, con `reverted` posible.
   - La baja en origen solo se hace desde `verified`.
8. **Compra en línea (flujo J).**
   - Recorrido: shortcodes → `carts` → `checkout_sessions` → `CompletePaidCheckout`.
   - `checkout_sessions`: `open | manual_review → awaiting_payment | awaiting_validation → paid → completed`.
   - Requisitos: captcha, correo verificado, `legal_acceptances` y Libro de Reclamaciones activo.
9. **Otras máquinas.**
   - `contracts`: `draft → in_review → approved → sent → signed_active ↔ expired → terminated`.
   - `complaints`: `received → in_progress → answered → closed`.
   - También tienen máquina de estados: `tasks`, `quotes`, `incidents`, `restore_requests`, `privacy_requests`, `ai_conversations`, `wp_sites`, `web_forms`, `brand_theme_versions`, `service_types` y `legal_document_versions`.
   - En total hay 31 diagramas, más los flujos E2E de Playwright de la A a la T.

## 8. Backlog (`backlog/backlog-jira.csv`)

- **Formato:**
  - UTF-16 LE con BOM, CRLF y entrecomillado roto por Excel.
  - Columnas: Issue Id, Type, Summary, Description, Parent, Labels (bloque), Labels (módulo), Priority.
  - No hay columnas de sprint ni de estado.
- **Volumen:**
  - 446 registros: 67 épicas y 379 historias.
  - Ids del 1 al 470; faltan 24 (306–314, 317, 323–335, 377).
  - Unas 919 líneas de criterios de aceptación.
- **Prioridad:**
  - Historias: Highest 106, High 176, Medium 90, Low 7.
  - Épicas: Highest 4 (E379, E391, E406, E419), High 63.
- **Por bloque:**
  - Historias: A 51, B 40, C 57, D 96, E 75, F 32, G 9, H 16, I 3.
  - Épicas: A 11, B 8, C 9, D 17, E 10, F 6, G 2, H 3, I 1.
- **Historias por módulo** (las de más volumen): Billing 45, WebConnector 33, Catalog 22, Sales 21, Inventory 17, Integrations 16, Helpdesk 15, Identity 14, Operations 14, Domains 13, Orders 13, Monitoring 12, Dashboard 11.
- **Defectos:**
  - 389 líneas `#¿NOMBRE?` en 267 historias: son criterios de aceptación que Excel convirtió en fórmulas y que se perdieron.
  - En el working tree, el texto `composer create-project laravel/laravel backend` quedó pegado a la primera celda: la cabecera empieza por `composer create-project laravel/laravel backendIssue Id`. Al parsear el CSV, `Issue Id` ya no se reconoce como cabecera (ver §9).
- **Sin pantalla en los prototipos:** Assistant (E355), Migration (E297) y Saas (E157).

## 9. Brechas y riesgos

**Bloqueante: no existe el contrato de API.**
- `api/openapi.yaml` no está en el repo. Lo citan `docs/06-api.md:3` y `database/seeds/permissions.json` (`generated_from`).
- Consecuencias:
  - No se pueden regenerar los 641 permisos.
  - No se puede generar el cliente TS en `frontend/packages/api`, que está vacío.
  - No hay un contrato verificable entre frontend y backend.
  - Las cifras de "1090 operaciones" y de ops por módulo solo existen en prosa.

**Especificación frente a implementación**
- El backend no implementa ninguno de los 26 módulos. No existen las operaciones de API, los jobs, los conectores, la auditoría encadenada, el MFA ni la integración con Sanctum.
- `frontend/packages/api` es un directorio vacío.
- De 241 pantallas especificadas hay unas 7 en el admin y 13 en el portal (más el login), todas mock.
- El plugin cubre 4 de 17 shortcodes y no tiene integración con el hub.

**Inconsistencias entre documentos y código**

| Tema | Spec | Implementación / otro documento |
|---|---|---|
| OpenAPI | Lo citan `docs/06` y `permissions.json` | El archivo no existe en el repo |
| SLA | Crítica 1 h / 4 h, alta 4 h / 1 d (M-HLP) | `SLAView`: 15 min / 2 h, 30 min / 6 h, 60 min / 24 h, 120 min / 48 h |
| Cobranza | Avisos D-30, D-15, D-7, D-3, D y suspensión en D+1 | `CobranzaView`: −5, −1, 0, +3 con recargo del 5 %, +5 suspensión |
| KPI | 78 (`kpis.json`) | `panel.html`: 52 |
| Contraseña | Argon2id y MFA del admin siempre activo | Login mock con `admin123` y un 2FA que acepta cualquier código |
| Webhook WordPress | HMAC con ventana de 5 min | Endpoint público sin autenticación |
| WordPress | Multisite (T-31); comentario en `infra/docker-compose.yml:111` | El servicio no configura Multisite |
| Número de módulos | `docs/00` §3: 23 | Hoy son 26 de backend + DSH + PRT |
| Versión de OpenAPI | `docs/00` pide 3.0.3 | `docs/06` §7 y T-03 citan 3.1; `docs/06-api.md:141` dice que se entregó 3.0.3 |
| Colas | Lista de 8 en `docs/00` | M-DSH usa la cola `reports`, que no está en la lista |
| Contratos (M-CTR) | `kind = addendum` en los flujos | La tabla de la ficha solo declara `contract` y `terms` (sin verificar contra `schema.sql`) |

Otras inconsistencias internas:
- M-CLD llama a la misma columna `authorization_revoked_at` en el texto y `access_revoked_at` en la tabla.
- M-BIL repite la fila del permiso `billing.payment.validate`.
- Portal:
  - La leyenda de umbrales dice 75 % y el código usa 60.
  - La insignia "Datos en vivo" se muestra sobre datos mock.
  - `AssistantChat` responde siempre "1 vencida + 3 pendientes", un texto fijo.

**Código huérfano o duplicado**
- `src/views/{CobranzaView,CRMView,NOCView,SLAView}.tsx` en la raíz: 4 archivos de 0 bytes (commit `2f0783b`), fuera de cualquier workspace. Se pueden borrar.
- `frontend/apps/admin/src/views/LoginView.tsx`: no se importa y sus clases CSS no existen.
- `frontend/apps/admin/dist/`: artefacto local ignorado por `.gitignore:5`. No está en el repo.
- `panel.html` conserva `vTicketsOld`, `vCrmOld`, `vReclamos` y `vReclamos2`.
- CSS:
  - Tokens duplicados en `packages/ui/src/theme/tokens.css`, `admin.css` y `portal.css`.
  - CSS heredado sin uso en las dos apps.
  - `.noc-table`, `.progress-bar` y `.sidebar` están definidos varias veces.
- Iconos inexistentes: `upload` y `cal2`.

**Cambios sin commitear**
- `backlog/backlog-jira.csv`: la cabecera quedó como `composer create-project laravel/laravel backendIssue Id`, lo que rompe la importación en Jira. Conviene revertirlo.
- `frontend/apps/admin/tsconfig.json`: `strict`, `noUnusedLocals` y `noUnusedParameters` pasaron a `false` (diff de 3 líneas).
- `frontend/apps/admin/src/declarations.d.ts` (sin seguimiento):
  - Declara `lucide-react`, `recharts` y `animejs` como módulos.
  - Oculta que falta `recharts`.
  - Anula los tipos de `lucide-react` y `animejs`, que ya están instalados y traen los suyos.

**Secretos y seguridad**
- Contraseñas por defecto de Postgres y MariaDB escritas en `infra/docker-compose.yml`.
- Credenciales demo en el código: `admin123` (admin) y `admin123456` (portal).
- El endpoint `/invalidate` del plugin es público.
- `backend/.env` está ignorado por git, que es lo correcto. No se revisó si contiene secretos.
- Postgres y Redis se publican en puertos del host.

**Riesgos de proceso**
- Hay 65 ajustes con `requires_definition` y 36 decisiones de negocio abiertas (D-01 a D-36). Bloquean:
  - BIL: OSE y detracción.
  - ORD: pasarela y captcha.
  - AIA: modelo.
  - LRC: plazo.
- El esquema se carga por initdb y no por migraciones, así que no hay estrategia de versionado ni de evolución del esquema.

## 10. Próximos pasos recomendados (priorizados)

1. **Higiene inmediata.**
   - Recuperar o reconstruir `api/openapi.yaml` (a partir de `docs/06-api.md` y `permissions.json`) y versionarlo en `api/`.
   - Revertir la cabecera de `backlog/backlog-jira.csv`.
   - En `apps/admin`:
     - Instalar `recharts` o quitarlo de `DashboardView`.
     - Eliminar `declarations.d.ts`.
     - Restaurar `strict` en el `tsconfig`.
   - Borrar `src/views/*` de la raíz y la `LoginView` huérfana del admin.
   - Regenerar los criterios de aceptación perdidos (`#¿NOMBRE?`) desde la fuente original.
2. **Alinear la infraestructura.**
   - Configurar `.env` y `.env.example` de forma coherente: `pgsql`, `redis`, un solo cliente (`predis` o `phpredis`) y las variables `DB_*`, `HTTP_PORT` y `WP_PORT`.
   - Publicar `config/horizon.php` y Sanctum (`install:api`).
   - Ejecutar `composer install` en la imagen o en un entrypoint.
   - Decidir entre migraciones de Laravel y `schema.sql`. Por ejemplo, una migración base que cargue el esquema. En cualquier caso, eliminar las 3 migraciones de serie que chocan con `users`.
   - Sacar las credenciales del compose.
3. **Bloque A real en el backend.**
   - Crear `app/Shared`: dinero, auditoría, idempotencia y conectores.
   - Crear los módulos IDN (Sanctum, MFA, roles y permisos sembrados desde `seeds/`), CFG (`SettingsResolver`) y BRD.
   - Añadir CI que ejecute `database/verificar_schema.sh` y valide el OpenAPI.
4. **Contrato frontend-backend.**
   - Generar el cliente en `frontend/packages/api` desde `api/openapi.yaml` una vez restaurado.
   - Introducir en las dos SPA router con URL, TanStack Query y autenticación real.
   - Empezar conectando el login del portal (ruta `acceso`) a `/api/v1/auth`.
5. **Bloque B y luego E.**
   - Desarrollar CUS, CAT, PRV, SRV y VLT.
   - Después, BIL y FIN, en paralelo a las decisiones D-01, D-03, D-04 y D-18.
6. **Consolidar la UI.**
   - Mover tokens y componentes a `@hub/ui` (DataTable, EntityForm, ConfirmDialog, etc.) y quitar el CSS duplicado.
   - Corregir el bug de `data-theme` y los iconos rotos.
   - Usar `prototipo/panel.html` como referencia para las vistas que faltan en el admin.
   - Ajustar las vistas mock a la spec, sobre todo el SLA y la secuencia de cobranza.
7. **WCN y plugin.**
   - Implementar `/public/wp/*` con `wpSiteToken`.
   - Añadir la verificación HMAC en `/invalidate` y la caché con `stale_max_hours`.
   - Configurar Multisite en Docker.
   - Ampliar los shortcodes de 4 a 17.
8. **Cerrar decisiones abiertas.** Priorizar las que bloquean ingresos:
   - OSE (D-01) y pasarela (D-18).
   - Detracción y recargo (D-03, D-04).
   - Plazo del Libro de Reclamaciones (D-28) y captcha (D-24).
   - Los 65 ajustes con `requires_definition`.
9. **Corregir la documentación.**
   - Número de módulos en `docs/00` §3.
   - La cola `reports`.
   - `kind = addendum` en M-CTR.
   - La columna de M-CLD y la fila duplicada de M-BIL.
   - La nota de OpenAPI 3.0.3 frente a 3.1.
   - Las referencias a `api/openapi.yaml` mientras el archivo no exista.