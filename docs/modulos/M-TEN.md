# M-TEN · Tenancy (NubeConecta como SaaS comercial)

> Módulo de código `app/Modules/Tenancy` · clave de permiso `tenancy` · código `TEN`.
> Fuente: `docs/00-requerimientos.md` sección 28 ("NubeConecta como SaaS comercial") y sección 19 (preparado para SaaS con `organization_id`); contrato común de nombres. Lo consume la web comercial `nubeconecta.com` (repositorio aparte, `nubeconecta-web`).

## 1. Propósito y bloque

Convierte el sistema en un producto SaaS que GRUPO DE SOLUCIONES CREATIVAS (la organización operadora, `organizations.kind = operator`) vende a otros proveedores de hosting, dominios y cloud de Perú y Latinoamérica. Cada proveedor es un **inquilino**: una organización propia (`organizations.kind = tenant`) donde viven todos sus datos (marcas, clientes, servicios, facturas, tickets) con el aislamiento por `organization_id` que el sistema ya aplica, más una fila en `tenant_accounts` de la organización operadora con su plan, su estado y cómo se le factura.

El módulo cubre el ciclo completo: planes y complementos, registro desde la web comercial con verificación de correo, prueba gratuita, aprovisionamiento automático de la organización del inquilino, límites del plan y consumo diario, dominios del panel y del portal (subdominio de NubeConecta y dominios propios con verificación DNS y SSL), cobro mensual o anual al inquilino reutilizando SRV y BIL de la organización operadora, morosidad, suspensión, cancelación, exportación de datos y purga.

- **Bloque:** A. Cimientos (organización e inquilinos), con su consola del operador y la API pública en el bloque D.
- **Depende de:** IDN (organizaciones, usuarios, roles, MFA), CFG (ajustes), BRD (primera marca del inquilino), CUS, CAT, SRV y BIL de la organización operadora (cliente, producto, servicio, suscripción y facturas del inquilino), WCN (documentos legales y aceptación), MON (incidentes para el estado público), AUT (colas, avisos, exportaciones, migración desde otros sistemas), VLT.
- **Dependen de él:** todos los módulos leen el estado del inquilino (un inquilino `suspended` queda en solo lectura), DSH (indicadores del operador), la web comercial (`/public/saas/*`).

## 2. Alcance

**Incluye**
- Planes (`saas_plans`) con precio mensual, meses gratis en pago anual, límites de clientes activos, marcas y usuarios del personal, y funciones habilitadas (`features`): un solo plan destacado activo.
- Funciones concedidas a un proveedor concreto (RN-TEN-022): un complemento `saas_addons.kind = feature` activa una función que su plan no tiene, con precio o sin costo; así se habilita el módulo de proyectos a medida (`custom_projects`, docs/00 §30). Las funciones vigentes del proveedor son las del plan más las de sus complementos activos.
- Complementos (`saas_addons`): bloques de 100 clientes, marca adicional, usuario adicional, migración asistida.
- Registro desde la web comercial (`POST /public/saas/signups`) con token de servicio, `Idempotency-Key`, verificación de correo, subdominio validado, aceptación de términos y privacidad vigentes, UTM y HMAC de la IP; o carga manual por ventas.
- Aprobación automática (`tenancy.signup.auto_approve`) o manual del registro; aprovisionamiento con el job `ProvisionTenant`: organización `tenant`, primera marca con el nombre de la empresa, rol y usuario `admin` del inquilino (invitación por correo, MFA según la política), configuración inicial, subdominio `tenant_domains` y cuenta en `trial` por `tenancy.trial_days` días.
- Facturación al inquilino desde la organización operadora: cliente (`operator_customer_id`) y servicio con suscripción (`operator_service_id`) del producto `tenancy.billing.operator_product_code`; el plan y los complementos son las líneas; el ciclo es mensual o anual (anual = 12 meses menos `saas_plans.annual_free_months`); las facturas, el cobro con tarjeta y la cobranza son los de BIL.
- Consumo diario (`ComputeTenantUsage`) contra los límites del plan más complementos, con aviso al `tenancy.usage.warning_percent` y, si se supera, aviso y plazo de `tenancy.usage.over_limit_grace_days` días para subir de plan o sumar bloques; nunca se borran ni bloquean datos por exceso.
- Ciclo de vida con historial inalterable (`tenant_lifecycle_events`): prueba, activo, moroso, suspendido (panel en solo lectura, portal de sus clientes con aviso, sus cobros a clientes siguen), cancelado (exportación generada) y cerrado (purga tras `tenancy.offboarding.purge_after_days`).
- Dominios: subdominio `<subdominio>.` + `tenancy.platform_domain` para el panel y el portal, y hasta `tenancy.domains.max_custom_domains` dominios propios verificados por TXT y CNAME (`CheckTenantDomains`, cada `tenancy.domains.dns_check_minutes` minutos) con certificado ACME (docs/08, ficha 28).
- Autoservicio del inquilino (`/admin/tenancy/my-subscription`): ver plan, consumo, próxima factura; cambiar plan, ciclo y complementos; cancelar al final del periodo; exportar sus datos.
- Soporte de NubeConecta al proveedor (`/admin/tenancy/my-support-tickets`): el personal del inquilino abre, ve y responde tickets desde su propio panel, sin otro inicio de sesión. Los tickets viven en la mesa de ayuda (HLP) de la organización operadora, a nombre de `tenant_accounts.operator_customer_id` y con `tickets.tenant_account_id`; el SLA depende de la función `priority_support` del plan.
- Consola del operador: planes, complementos, registros, cuentas, dominios, consumo, eventos y acciones de ciclo de vida.
- API pública para la web comercial: planes públicos, verificación de subdominio, registro, verificación de correo, tipo de cambio vigente y estado de la plataforma.

**No incluye**
- El sitio web comercial (`nubeconecta-web`, con su propio paquete de traspaso).
- Bases de datos separadas por inquilino: el aislamiento es por `organization_id` en la misma base (decisión T-45 en `docs/11`).
- Facturar a los clientes del inquilino: eso lo hace el inquilino con su propia organización (BIL), con su propia entidad emisora y series.

## 3. Entidades

| Tabla | Campos clave | Notas |
|---|---|---|
| `saas_plans` | code, name, audience, monthly_price_minor, currency (`PEN`/`USD`), annual_free_months, max_customers, max_brands, max_staff_users, features (`wordpress_connector`/`site_templates`/`ai_assistant`/`service_map`/`vault`/`api_access`/`outbound_webhooks`/`kpi_dashboard`/`priority_support`/`custom_portal_domain`/`custom_projects`), is_public, is_featured, sort_order, status (`draft`/`active`/`retired`) | Planes comerciales de NubeConecta: precio, meses gratis en pago anual, límites de clientes, marcas y usuarios, funciones habilitadas; uno solo destacado |
| `saas_addons` | code, name, kind (`extra_customers_block`/`extra_brand`/`extra_staff_user`/`assisted_migration`/`feature`/`other`), feature_code (con `feature`: función que concede), unit_size, price_minor, currency (`PEN`/`USD`), billing_period (`monthly`/`one_time`), max_quantity, plan_codes, status (`active`/`retired`) | Complementos del plan: bloques de clientes, marcas y usuarios adicionales, migración asistida y funciones concedidas a un proveedor concreto (por ejemplo `custom_projects`), con precio o sin costo |
| `tenant_accounts` | tenant_organization_id, legal_name, tax_id, country, contact_name, contact_email, contact_phone, subdomain, saas_plan_id, billing_cycle (`monthly`/`annual`), status (`trial`/`active`/`past_due`/`suspended`/`cancelled`/`closed`), trial_ends_at, activated_at, past_due_since, suspended_at, cancelled_at, closed_at, cancellation_reason, operator_customer_id, operator_service_id, data_export_file_id, data_purge_after | Proveedor que usa NubeConecta (inquilino): organización propia, subdominio, plan, ciclo, estado del ciclo de vida, cliente y servicio del operador con que se le factura, exportación y purga |
| `tenant_addons` | tenant_account_id, saas_addon_id, quantity, status (`active`/`ended`), starts_at, ends_at | Complementos contratados con cantidad y vigencia |
| `tenant_signups` | source (`website`/`sales`), contact_name, contact_email, contact_phone, company_name, customer_count_range (`lt_100`/`from_100_to_500`/`from_500_to_2000`/`gt_2000`), country, tax_id, subdomain, saas_plan_id, billing_cycle (`monthly`/`annual`), extra_customer_blocks, status (`received`/`email_pending`/`provisioning`/`provisioned`/`rejected`/`duplicate`), email_verified_at, tenant_account_id, rejection_reason, legal_document_version_ids, utm, ip_hash, idempotency_key | Registros de prueba desde la web comercial o cargados por ventas, con verificación de correo, aceptación legal, UTM y HMAC de la IP |
| `tenant_domains` | tenant_account_id, hostname, kind (`platform_subdomain`/`custom_portal`/`custom_panel`/`custom_site`), status (`pending_dns`/`verifying`/`active`/`failed`/`removed`), verification_token, dns_target, verified_at, last_checked_at, ssl_status (`pending`/`issued`/`failed`), ssl_expires_at, failure_reason | Subdominio de NubeConecta y dominios propios del inquilino verificados por DNS con certificado ACME |
| `tenant_usage_snapshots` | tenant_account_id, snapshot_date, active_customers, brands, staff_users, storage_mb, over_limit | Consumo diario frente a los límites del plan |
| `tenant_lifecycle_events` | tenant_account_id, from_status (`trial`/`active`/`past_due`/`suspended`/`cancelled`/`closed`), to_status (`trial`/`active`/`past_due`/`suspended`/`cancelled`/`closed`), reason, actor_type (`system`/`staff`/`tenant`) | Historial de solo inserción de los cambios de estado del inquilino |

`tenant_subscription` no es tabla: es la vista que arma TEN con `tenant_accounts`, `tenant_addons`, `tenant_usage_snapshots` y la suscripción del servicio del operador.

## 4. Casos de uso y flujos

1. **Registro desde la web** (público): la web comercial verifica el subdominio (`GET /public/saas/subdomain-availability`), envía el registro (`POST /public/saas/signups`) con el plan, ciclo y bloques elegidos y la contraseña del administrador (se guarda solo como hash del usuario). El registro queda `email_pending` y se envía el correo de verificación con token firmado; al verificar (`POST /public/saas/signups/verify-email`) pasa a `received` y, con aprobación automática, a `provisioning`.
2. **Aprovisionar** (sistema): `ProvisionTenant` crea la organización `tenant`, su marca, su administrador, el subdominio activo y la cuenta `trial`; crea en la organización operadora el cliente y el servicio del plan; el registro pasa a `provisioned` y la web recibe la URL del panel. Es idempotente: un reintento no crea otra organización.
3. **Aprobar o rechazar** (ventas): con aprobación manual, `POST /admin/tenancy/signups/{id}/approve` o `/reject` con motivo. Un correo o subdominio ya usado marca `duplicate`.
4. **Fin de la prueba** (sistema): `ExpireTenantTrials` avisa `tenancy.trial_reminder_days` días antes; al vencer, si hay medio de pago o factura pagada pasa a `active`; si no, a `past_due` con aviso.
5. **Morosidad** (sistema): `MarkPastDueTenants` pasa a `past_due` cuando la factura del plan vence sin pago; `SuspendPastDueTenants` suspende tras `tenancy.past_due_grace_days`; un pago validado reactiva (`activate`). Tras `tenancy.suspended_to_cancel_days` suspendido, pasa a `cancelled`.
6. **Cambio de plan** (inquilino): subir aplica al instante con prorrateo (BIL); bajar se programa al fin del periodo y se rechaza (422) si el consumo no cabe en el plan nuevo.
7. **Dominio propio** (inquilino): agrega `clientes.sumarca.pe`; el sistema muestra el TXT y el CNAME; `CheckTenantDomains` verifica, pide el certificado y lo activa; si falla tras `tenancy.domains.verification_max_hours`, `failed` con motivo.
8. **Cancelar y cerrar**: el inquilino cancela al final del periodo o el operador cancela con motivo; se genera la exportación (`tenant_accounts.data_export_file_id`, enlace de un solo uso por `tenancy.offboarding.export_retention_days` días); `CloseCancelledTenants` cierra y fija `data_purge_after`; `PurgeClosedTenants` borra los datos del inquilino después de esa fecha, salvo los que la ley obliga a conservar (comprobantes electrónicos y Libro de Reclamaciones, que se exportan y se conservan cifrados).
9. **Migrar desde otro sistema**: el operador o el inquilino usa la migración de AUT (`external_migrations`) para traer clientes, servicios, dominios, facturas y tickets desde WHMCS, Blesta, BoxBilling, HostBill, Clientexec o CSV.
10. **Pedir soporte a NubeConecta** (inquilino): en P-TEN-06 el personal del proveedor abre un ticket con asunto, tipo (incidente, solicitud, consulta o facturación), prioridad y descripción. El sistema lo crea en la organización operadora a nombre del cliente del proveedor, con el departamento según el tipo y el SLA según el plan, y avisa al equipo de soporte. El proveedor recibe por correo las respuestas públicas del operador y responde desde su panel. Funciona con la cuenta en prueba, activa, morosa o suspendida; cancelada, solo para responder tickets ya abiertos.

## 5. Reglas de negocio clave

RN-TEN-001 a RN-TEN-021 (`docs/04`). Las tablas de TEN solo existen en la organización operadora; un inquilino nunca ve datos de otro ni del operador. Un inquilino `suspended` o `cancelled` no puede escribir (salvo pagar, exportar, ver su suscripción y pedir soporte a NubeConecta, RN-TEN-021). Los límites se miden cada día y su exceso nunca borra ni bloquea datos. La contraseña del registro nunca se guarda en claro ni en la web comercial. El registro es idempotente y exige correo verificado, subdominio libre y aceptación de las versiones vigentes de términos y privacidad. Solo un plan destacado activo. Bajar de plan exige que el consumo quepa. Todo cambio de estado queda en `tenant_lifecycle_events`.

## 6. Estados

- `tenant_accounts.status`: `trial`, `active`, `past_due`, `suspended`, `cancelled`, `closed` (máquina 32 de `docs/03`).
- `tenant_signups.status`: `received`, `email_pending`, `provisioning`, `provisioned`, `rejected`, `duplicate` (máquina 33 de `docs/03`).
- `tenant_domains.status`: `pending_dns`, `verifying`, `active`, `failed`, `removed` (máquina 34 de `docs/03`).
- `saas_plans.status`: `draft`, `active`, `retired`; un plan `retired` no se ofrece pero sus inquilinos lo conservan hasta cambiar.
- `tenant_addons.status`: `active`, `ended`.

## 7. Permisos

| Código | Rol por defecto |
|---|---|
| `tenancy.saas_plan.view` / `create` / `update` | admin (view también finance y sales) |
| `tenancy.saas_addon.view` / `create` / `update` | admin |
| `tenancy.tenant_account.view` | admin, sales, finance |
| `tenancy.tenant_account.create` / `update` | admin |
| `tenancy.tenant_account.suspend` / `terminate` / `export` | admin (exige MFA reciente) |
| `tenancy.tenant_addon.view` / `create` / `update` | admin |
| `tenancy.tenant_signup.view` / `update` / `approve` | admin, sales |
| `tenancy.tenant_domain.view` / `create` / `update` / `delete` | admin |
| `tenancy.tenant_usage_snapshot.view`, `tenancy.tenant_lifecycle_event.view` | admin, finance |
| `tenancy.tenant_subscription.view` / `update` / `export` | admin del inquilino |
| `tenancy.tenant_support_ticket.view` / `create` | admin del inquilino (puede darlos a otros roles de su organización) |

La API pública para la web comercial no usa permisos: `/public/saas/subdomain-availability` y `/public/saas/signups` exigen el token de servicio de la web (esquema `bearerToken`, habilidad `saas:signup`); `/public/saas/plans`, `/public/saas/signups/verify-email`, `/public/exchange-rates/latest` y `/public/platform-status` son abiertas con límite por IP.

## 8. Pantallas

### P-TEN-01 · Proveedores (inquilinos)
- **Propósito:** ver todos los proveedores que usan NubeConecta y su estado.
- **Rol principal:** admin
- **Columnas:** empresa, subdominio, plan, ciclo, estado, fin de la prueba, clientes activos contra el límite, próxima factura, deuda.
- **Filtros:** estado, plan, prueba por vencer, sobre el límite, morosos.
- **Acciones:** Abrir → `tenancy.tenant_account.view`; Suspender → `tenancy.tenant_account.suspend`; Cancelar → `tenancy.tenant_account.update`.
- **Vacío / error:** "Aún no hay proveedores: los registros de la web aparecen en Registros".

### P-TEN-02 · Detalle del proveedor
- **Propósito:** operar la cuenta de un proveedor.
- **Rol principal:** admin
- **Campos:** datos de la empresa, plan y complementos, consumo de 30 días, dominios con su estado DNS y SSL, facturas del servicio del operador, eventos del ciclo de vida, migraciones.
- **Acciones:** Cambiar plan → `tenancy.tenant_account.update`; Activar, Suspender, Cancelar, Cerrar → acciones del ciclo de vida; Exportar datos → `tenancy.tenant_account.export`.

### P-TEN-03 · Registros desde la web
- **Propósito:** revisar los registros de prueba.
- **Rol principal:** sales
- **Columnas:** fecha, empresa, contacto, país, clientes declarados, plan, subdominio, estado, origen UTM.
- **Acciones:** Aprobar → `tenancy.tenant_signup.approve`; Rechazar → `tenancy.tenant_signup.update`.

### P-TEN-04 · Planes y complementos
- **Propósito:** definir lo que se vende y sus límites.
- **Rol principal:** admin
- **Campos:** código, nombre, para quién, precio, meses gratis anuales, límites, funciones, público, destacado, estado; complementos con tipo, unidad, precio y planes.
- **Acciones:** Crear y editar → `tenancy.saas_plan.create` / `update`, `tenancy.saas_addon.create` / `update`.

### P-TEN-05 · Mi suscripción (panel del inquilino)
- **Propósito:** que el proveedor vea y cambie su plan sin escribir a ventas.
- **Rol principal:** admin del inquilino
- **Campos:** plan, ciclo, estado, días de prueba, consumo contra límites con barras, complementos, próxima factura, medio de pago, dominios.
- **Acciones:** Cambiar plan o ciclo, Sumar bloques, Cancelar al final del periodo → `tenancy.tenant_subscription.update`; Exportar mis datos → `tenancy.tenant_subscription.export`.
- **Vacío / error:** aviso fijo en todo el panel cuando la cuenta está en prueba, morosa o suspendida, con botón "Pagar ahora".

### P-TEN-06 · Soporte de NubeConecta (panel del inquilino)
- **Propósito:** que el proveedor pida ayuda a NubeConecta sin salir de su panel ni tener otra cuenta.
- **Rol principal:** admin del inquilino
- **Columnas:** número, asunto, tipo, prioridad, estado, vence primera respuesta, vence solución, última actualización.
- **Campos del ticket nuevo:** asunto, tipo (incidente, solicitud, consulta o facturación), prioridad, descripción y adjuntos. Un aviso recuerda que los cambios de plan se hacen en "Mi suscripción".
- **Detalle:** conversación en orden con los mensajes públicos; nunca las notas internas del operador. El primer mensaje es la respuesta automática de NubeConecta si el operador la tiene activa (RN-HLP-011). Si el plan tiene soporte prioritario, se indica junto a los vencimientos.
- **Acciones:** Abrir ticket y Responder → `tenancy.tenant_support_ticket.create`; Ver → `tenancy.tenant_support_ticket.view`.
- **Vacío / error:** "Todavía no abriste tickets con NubeConecta"; con la cuenta cancelada se oculta "Abrir ticket" y crear responde 423.

## 9. Eventos y jobs

- **Emite:** `TenantSignupReceived`, `TenantSignupEmailVerified`, `TenantSignupApproved`, `TenantSignupRejected`, `TenantProvisioned`, `TenantActivated`, `TenantMarkedPastDue`, `TenantSuspended`, `TenantCancelled`, `TenantClosed`, `TenantPlanChanged`, `TenantUsageOverLimit`, `TenantDomainActivated`, `TenantDomainFailed`.
- **Escucha:** `InvoicePaid` y `PaymentValidated` de BIL (reactivar o activar), `InvoiceOverdue` de BIL (moroso), incidentes de MON (estado público).
- **Jobs:** `ProvisionTenant` (cola `default`, idempotente), `ExpireTenantTrials` (diario), `MarkPastDueTenants` (diario), `SuspendPastDueTenants` (diario), `CloseCancelledTenants` (diario), `PurgeClosedTenants` (semanal), `ComputeTenantUsage` (diario), `CheckTenantDomains` (cada `tenancy.domains.dns_check_minutes` minutos).

## 10. Integraciones y conectores

- Web comercial `nubeconecta.com` (Next.js + Payload CMS): cliente de la API pública con token de servicio (docs/08, ficha 38).
- DNS público para verificar dominios propios (TXT y CNAME) y ACME para sus certificados (docs/08, fichas 28 y 39).
- Correo transaccional de Elastic Email para verificación, invitación y avisos (ficha 15).

## 11. Ajustes administrables

- Prueba y ciclo: `tenancy.trial_days`, `tenancy.trial_reminder_days`, `tenancy.past_due_grace_days`, `tenancy.suspended_to_cancel_days`.
- Registro: `tenancy.signup.auto_approve`, `tenancy.signup.email_token_hours`, `tenancy.signup.verify_url` (página de la web comercial del enlace de verificación), `tenancy.signup.reserved_subdomains`, `tenancy.signup.limit_per_ip_per_hour`, `tenancy.signup.block_disposable_emails`.
- Consumo: `tenancy.usage.warning_percent`, `tenancy.usage.over_limit_grace_days`.
- Dominios: `tenancy.platform_domain`, `tenancy.domains.dns_check_minutes`, `tenancy.domains.max_custom_domains`, `tenancy.domains.verification_max_hours`.
- Salida: `tenancy.offboarding.export_retention_days`, `tenancy.offboarding.purge_after_days`.
- Facturación: `tenancy.billing.operator_product_code` (por definir).
- API pública: `tenancy.public.cache_minutes`.
- Soporte al proveedor: `tenancy.support.priority_sla_targets` (crítica 30 min / 2 h, alta 2 h / 4 h, media 4 h / 1 día hábil, baja 8 h / 3 días hábiles, en horario de atención).

## 12. Historias del backlog

Épicas y historias de `backlog/backlog_jira.csv` (etiquetas `bloque-A Tenancy` a `bloque-E Tenancy`):

- **SaaS: organizaciones inquilinas y aislamiento:** Organización operadora e inquilinas; Política de seguridad de filas por organización; Funciones habilitadas por plan.
- **SaaS: planes, complementos y facturación al proveedor:** Planes y complementos de NubeConecta; Facturación del plan al proveedor; Cambio de plan, ciclo y complementos; Proyectos a medida como función que el operador concede (529).
- **SaaS: registro desde la web y aprovisionamiento:** Verificación de subdominio para la web; Registro de prueba gratuita desde la web; Verificación del correo del registro; Aprovisionamiento automático del proveedor; Revisión de registros por ventas.
- **SaaS: ciclo de vida, consumo y salida:** Prueba gratuita y fin de prueba; Morosidad, suspensión y reactivación del proveedor; Consumo diario contra límites del plan; Cancelación, exportación y cierre del proveedor; Mi suscripción en el panel del proveedor; Consola de proveedores del operador; Soporte de NubeConecta desde el panel del proveedor.
- **SaaS: dominios del proveedor:** Subdominio de NubeConecta por proveedor; Dominio propio verificado por DNS.
- **SaaS: API pública para la web comercial:** Planes públicos para la web comercial; Tipo de cambio público; Estado público de la plataforma; Token de servicio de la web comercial.

## 13. Criterios de terminado y pruebas obligatorias

- Una consulta de cualquier módulo hecha por un usuario del inquilino A nunca devuelve filas del inquilino B ni del operador (prueba de aislamiento automática sobre todas las tablas con `organization_id`, con política de seguridad de filas activada en PostgreSQL además del filtro de la aplicación).
- `tenant_accounts` en una organización `tenant` o apuntando a una `operator` → rechazado por el trigger.
- El mismo registro con la misma `Idempotency-Key` no crea dos organizaciones; dos registros con el mismo subdominio: uno `duplicate`.
- Un registro sin correo verificado no se aprovisiona; la contraseña no aparece en la base fuera de `users.password_hash` (hash) ni en ningún log.
- Al vencer la prueba sin pago la cuenta pasa a `past_due`; tras el plazo, a `suspended`; un pago validado la reactiva; cada paso deja un `tenant_lifecycle_events`.
- Un inquilino suspendido recibe 423 en toda escritura, salvo pagar, exportar y ver su suscripción.
- Bajar a un plan cuyo límite de clientes es menor que el consumo → 422.
- Un dominio propio solo pasa a `active` con TXT y CNAME correctos y certificado emitido; dos inquilinos no pueden tener el mismo dominio vivo.
- El cierre no borra comprobantes electrónicos ni hojas del Libro de Reclamaciones sin exportarlas antes.
- Un ticket abierto desde el panel del proveedor se crea en la organización operadora con su `tenant_account_id` y el cliente del proveedor; el proveedor A pide un ticket del proveedor B → 404; las notas internas del operador nunca aparecen en `/admin/tenancy/my-support-tickets`.
- Cuenta suspendida: abrir y responder tickets → 201. Cuenta cancelada: abrir → 423, responder uno abierto → 201.
- Plan con `priority_support`: el SLA sale de `tenancy.support.priority_sla_targets`; un cambio de plan no recalcula los tickets abiertos.
- Con `helpdesk.auto_reply.enabled` activo en la operadora, el ticket del proveedor recibe la respuesta automática y aparece como primer mensaje en P-TEN-06.

## 14. Preguntas abiertas

- Política de seguridad de filas (RLS) en PostgreSQL además del filtro de la aplicación (T-45).
- Producto y entidad emisora del operador con que se factura a los inquilinos (`tenancy.billing.operator_product_code`, D-37).
- Plazos legales de conservación de datos de un inquilino cerrado (D-38).

## Anexo: nombres fuera del contrato

- Clave de permiso `tenancy` y código TEN (docs/00 §28); columna `organizations.kind`.
- Tablas `saas_plans`, `saas_addons`, `tenant_accounts`, `tenant_addons`, `tenant_signups`, `tenant_domains`, `tenant_usage_snapshots` y `tenant_lifecycle_events` (solo inserción).
- Columna `tickets.tenant_account_id` (soporte de NubeConecta al proveedor).
- Endpoints `/admin/tenancy/*` (incluido `/admin/tenancy/my-support-tickets`), `/public/saas/plans`, `/public/saas/subdomain-availability`, `/public/saas/signups`, `/public/saas/signups/verify-email`, `/public/exchange-rates/latest` y `/public/platform-status`; habilidad de token `saas:signup`.
