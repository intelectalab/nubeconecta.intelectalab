# Auditoría repo ↔ Kit v1.7 — 2026-12-11

Comparación dura entre el repo (`C:\dev\hub`) y el kit de desarrollo **v1.7** (`HUB_NubeConecta_Kit_v1.7.zip`, en Descargas/Hosting_SaaS). Dimensiones medidas: tablas (`schema.sql`), permisos (`seeds/permissions.json`), ajustes (`seeds/settings.json`), docs de módulos y presencia en código.

## Veredicto cuantificado

| Dimensión | Kit v1.7 | Repo | Faltan | Extra en repo |
|---|---|---|---|---|
| Tablas (schema.sql) | 216 | 206 | **12** | 2 (`user_notifications`, `user_tokens`) |
| Permisos | 683 | 655 | **42** | 14 |
| Ajustes | 221 | 198 | **26** | — |
| Docs de módulos | 24 | 23 | **1** (M-TEN.md) | — |

El gap NO está disperso: se concentra en **1 módulo grande nuevo (TEN) + 3 features add-on** de v1.6/v1.7. Todo el núcleo de gestión está presente.

## El gap por módulo (concreto)

### 1. TEN / Tenancy — "NubeConecta como SaaS comercial" ← EL GRANDE
Lo construido es una versión **ligera** (login por inquilino + consola de operador + CRUD de `saas_plans` + `TenantProvisioner`). Falta casi todo M-TEN:
- **Tablas (7):** `saas_addons`, `tenant_accounts`, `tenant_addons`, `tenant_signups`, `tenant_domains`, `tenant_usage_snapshots`, `tenant_lifecycle_events`. (`saas_plans` sí existe.)
- **Permisos (27):** saas_addon, tenant_account (suspend/terminate/export), tenant_signup/approve, tenant_domain, tenant_usage, tenant_lifecycle, tenant_subscription.
- **Ajustes (20):** `tenancy.trial_days`, `tenancy.signup.*`, `tenancy.usage.*`, `tenancy.domains.*`, `tenancy.offboarding.*`, `tenancy.billing.operator_product_code`, etc.
- **Código:** **cero** `/public/saas/*` (plans, subdomain-availability, signups, verify-email, platform-status, exchange-rates), sin self-signup, sin facturación al inquilino, sin consumo/morosidad/ciclo de vida, sin dominios propios, sin "Mi suscripción", sin token `saas:signup`.

### 2. WCN / WebConnector — plantillas de sitio (M-WCN §15)
- **Tablas (3):** `site_templates`, `site_template_versions`, `site_template_installs`.
- **Permisos (~7-10 de web_connector)** y **3 ajustes** asociados. No existe en código.
- Nota: el **widget embebible `hub-embed.js`** (docs/15, lo NUEVO de v1.7) SÍ está parcialmente construido (`migrations/..._wp_sites_embed_kind.php`, `public/embed/v1/hub-embed.js`); solo falta la parte admin (F3). Ese sí lo teníamos.

### 3. AUT / Automation — migración desde competidores (M-AUT §15)
- **Tablas (2):** `external_migrations`, `external_migration_items` (importar desde WHMCS/Blesta/BoxBilling/HostBill/Clientexec/CSV).
- **~5 permisos + 3 ajustes** de automation. No existe en código.

## Lo que está EXTRA o ADELANTADO en el repo (no es error)
- Tablas `user_notifications`, `user_tokens` + módulos de código `Files` y `Notifications`: features que agregamos (avisos al cliente, invitación/reset) no en el kit. Additivo.
- 14 permisos extra (helpdesk 5, tenancy 5, portal 2, customers 1, identity 1): refinamientos nuestros.
- Widget embebible backend+script (adelanto de v1.7).

## Conclusión
- **Núcleo de gestión (bloques A–I): completo y desplegado.** 23 módulos presentes; coincide con el kit.
- **El desfase real = la capa de comercialización SaaS (M-TEN)** + plantillas de sitio + migración desde competidores. Es ~1 módulo mayor y 2 menores, coherentes entre sí, y son material **nuevo del kit v1.6/v1.7** (la fase SaaS que el kit original dejó explícitamente "para después", §19).
- Por historias del backlog es un porcentaje chico del total; por impacto es la pieza que falta para **vender NubeConecta como SaaS** (self-signup, cobro al inquilino, aprovisionamiento).

## Confianza / límites
Auditoría por diffs de esquema/permisos/ajustes/código (alta precisión en "existe o no existe"). NO verifiqué fidelidad fina campo-por-campo de cada tabla ya existente, ni los 5 permisos de automation uno a uno. El delta de "faltan vs extra" cuadra aritméticamente en las 4 dimensiones.

## Siguiente paso sugerido
Priorizar M-TEN (backend SaaS público + signup) como fase previa/paralela a la web comercial; plantillas de sitio y migración desde competidores quedan como fases posteriores. Ligado a [[landing-blade-saas]] y [[multitenancy-plan]].
