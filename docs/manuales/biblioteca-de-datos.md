# Biblioteca de datos — NubeConecta

> **Para quién es este manual:** desarrolladores y analistas que necesitan localizar una tabla, entender para qué sirve y saber dónde está el detalle.
> **Qué es:** un catálogo navegable de las **206 tablas** del esquema, agrupadas por módulo, con una línea por tabla.
> **Fuentes autoritativas (este catálogo las resume, no las reemplaza):**
> - **Columnas, tipos, CHECK, índices y triggers** → [`database/schema.sql`](../../database/schema.sql) (fuente de verdad).
> - **ER del núcleo, relaciones y reglas por módulo** → [docs/02-modelo-de-datos.md](../02-modelo-de-datos.md).
> - **Nombres, estados canónicos, permisos y eventos** → [docs/01-contrato-de-nombres.md](../01-contrato-de-nombres.md).
>
> Última actualización: 2026-12-11. Las entradas *(agregada)* se incorporaron después del kit original.

---

## Convenciones del esquema

- Toda tabla de negocio tiene `organization_id` (raíz de la multitenancy) y se filtra por un *scope* global.
- Tablas de solo inserción (auditoría, bitácoras, historiales de estado): no se actualizan ni borran.
- Correlativos legibles por `hub_next_code()`; numeración de comprobantes por `hub_take_document_number()`.
- Campos personalizados en la columna `custom` (definidos en `custom_field_definitions`).
- Detalle de convenciones: [docs/02-modelo-de-datos.md §Convenciones](../02-modelo-de-datos.md).

---

## Índice por módulo

[Identity](#identity-idn) · [Settings](#settings-cfg) · [Brands](#brands-brd) · [Customers](#customers-cus) · [Sales/CRM](#salescrm-sal) · [Catalog](#catalog-cat) · [Providers](#providers-prv) · [Services](#services-srv) · [ServiceMap](#servicemap-map) · [Inventory](#inventory-inv) · [Cloud](#cloud-cld) · [Domains](#domains-dom) · [Mail](#mail-mai) · [Saas/Tenancy](#saastenancy-saa) · [Contracts](#contracts-ctr) · [Orders](#orders-ord) · [Billing](#billing-bil) · [Finance](#finance-fin) · [Helpdesk](#helpdesk-hlp) · [Work](#work-wrk) · [Vault](#vault-vlt) · [Monitoring](#monitoring-mon) · [Automation](#automation-aut) · [WebConnector](#webconnector-wcn) · [Complaints](#complaints-lrc) · [Assistant](#assistant-aia) · [Dashboard](#dashboard-dsh)

---

## Identity (IDN)

| Tabla | Para qué sirve |
| --- | --- |
| `organizations` | Empresa operadora dueña de los datos (raíz de `organization_id`) |
| `users` | Personal y usuarios del portal, con 2FA, intentos, bloqueo y zona horaria |
| `roles` | Roles del sistema (protegidos) y personalizados |
| `permissions` | Catálogo global `<modulo>.<entidad>.<accion>` |
| `role_permissions` | Matriz de permisos por rol |
| `user_roles` | Roles de cada usuario (con vencimiento para técnicos temporales) |
| `user_sessions` | Sesiones y dispositivos; cierre remoto; marca de MFA reciente |
| `mfa_recovery_codes` | Códigos de recuperación de 2FA (solo hash) |
| `email_login_codes` | Códigos de 2FA por correo (solo hash, un uso) |
| `trusted_devices` | Dispositivos de confianza que omiten el 2FA dentro del plazo |
| `password_histories` | Contraseñas anteriores (solo hash) para impedir reutilización |
| `audit_events` | Auditoría de solo inserción encadenada por hash |
| `idempotency_keys` | Hash de petición y respuesta guardada para `Idempotency-Key` |
| `files` | Archivos en S3 (PDF, XML, CDR, vouchers, contratos); polimórfica |
| `tags` / `taggables` | Etiquetas libres y su asignación polimórfica |
| `custom_field_definitions` | Definición de campos personalizados por entidad |
| `code_sequences` | Correlativos legibles por tipo de entidad |
| `personal_access_tokens` | Tokens bearer de la API pública (Sanctum) |

## Settings (CFG)

| Tabla | Para qué sirve |
| --- | --- |
| `settings` | Un valor por clave y nivel (global→marca→producto→cliente→contrato) |
| `setting_changes` | Historial de cambios de ajustes (revertible) |
| `holidays` | Feriados por país para SLA y cobranza |
| `business_hours` | Horario de atención por día de la semana |

## Brands (BRD)

| Tabla | Para qué sirve |
| --- | --- |
| `legal_entities` | Entidad emisora (RUC, inscripción como exportador) |
| `brands` | Marcas comerciales con portal, correos y caché del tema publicado |
| `bank_accounts` | Cuentas bancarias (incluida detracciones) |
| `document_series` | Series de comprobantes y siguiente número |
| `brand_themes` | Tema de una marca (portal, panel, correos) |
| `brand_theme_versions` | Versiones del tema con contraste, vista previa, publicación y reversión |

## Customers (CUS)

| Tabla | Para qué sirve |
| --- | --- |
| `customers` | Cliente único con tratamiento tributario y responsable |
| `contacts` | Contactos por rol; `user_id` da acceso al portal |
| `communication_consents` | Consentimientos comerciales, términos y bajas |
| `customer_notes` | Notas internas del cliente |

## Sales/CRM (SAL)

| Tabla | Para qué sirve |
| --- | --- |
| `lead_channels` | Canales de captación |
| `lead_forms` | Formularios insertables con clave pública y anti-spam |
| `pipeline_stages` | Etapas del embudo (abierto, ganado, perdido) |
| `leads` | Prospectos y oportunidades con canal y atribución UTM |
| `lead_stage_changes` | Historial de cambios de etapa |
| `lead_activities` | Seguimientos con fecha y recordatorio |
| `assignment_rules` | Asignación automática por marca o canal |
| `referral_links` | Enlaces de referido (afiliados) con comisión |
| `whatsapp_numbers` / `whatsapp_conversations` / `whatsapp_messages` | Bandeja de WhatsApp Business por marca |
| `mailing_lists` / `mailing_list_members` | Listas sincronizadas con Elastic Email |
| `quotes` / `quote_versions` / `quote_items` | Cotizaciones, sus versiones y líneas |

## Catalog (CAT)

| Tabla | Para qué sirve |
| --- | --- |
| `product_categories` | Árbol del catálogo (tipos fijos y personalizados) |
| `products` | Producto con cobro, aprovisionamiento y elegibilidad |
| `plans` | Ciclo, costo de referencia y límites |
| `plan_prices` | Precio por moneda y vigencia |
| `product_addons` | Complementos de un producto |
| `bundle_items` | Planes incluidos en un paquete |
| `domain_extensions` / `domain_tld_prices` | Ficha comercial y precios por extensión de dominio |
| `product_listings` | Ficha de un producto en una marca (web) |
| `hosting_package_specs` | Ficha técnica de un paquete de hosting |
| `vps_plan_specs` | Ficha técnica de un plan VPS |
| `service_types` / `service_type_fields` | Tipos de servicio personalizados y sus campos |

## Providers (PRV)

| Tabla | Para qué sirve |
| --- | --- |
| `providers` | Proveedor propio o del cliente, con/ sin conector |
| `provider_accounts` | Cuenta en el proveedor (conector, costo, renovación) |
| `provider_contacts` | Contactos del proveedor |

## Services (SRV)

| Tabla | Para qué sirve |
| --- | --- |
| `service_modalities` | Modalidades (titular, facturación, qué ve el cliente) |
| `services` | Servicio contratado: estado, fechas, renovación |
| `service_resources` | Enlace N:M entre lo que se cobra y lo que existe en el proveedor |
| `service_field_values` | Valores de los campos de un servicio personalizado |
| `subscriptions` | Ciclo, precio y próxima factura (una activa por servicio) |
| `service_status_history` | Cambios de estado con origen y aprobador |
| `customer_action_flags` | Interruptores de acciones del portal (general / por cliente) |

## ServiceMap (MAP)

| Tabla | Para qué sirve |
| --- | --- |
| `client_projects` | Proyecto del cliente |
| `project_components` | Cada pieza del proyecto (tipo, proveedor, servicio, ambiente) |
| `component_dependencies` | Dependencias entre componentes (cálculo de impacto) |
| `component_metrics` | Consumo leído por API o manual |
| `project_procedures` | Procedimientos por proyecto |
| `handover_documents` | Ficha de traspaso al cliente (instantánea + PDF) |

## Inventory (INV)

| Tabla | Para qué sirve |
| --- | --- |
| `resources` | Tabla base de todo activo técnico (CMDB) |
| `hosting_nodes` | Nodo reseller o VPS propio con WHM, capacidad y uso |
| `hosting_accounts` | Cuentas cPanel/Plesk |
| `servers` | Ficha técnica de VPS y dedicados |
| `server_software` | Software instalado y versión |
| `maintenances` | Bitácora de mantenimientos por recurso |
| `migration_batches` / `migration_items` | Lotes de migración entre nodos y sus cuentas |
| `resource_dependencies` | Grafo de dependencias de la CMDB |

## Cloud (CLD)

| Tabla | Para qué sirve |
| --- | --- |
| `cloud_accounts` | Cuenta AWS/Azure/GCP con titular y autorización |
| `cloud_projects` | Proyecto o grupo de recursos por ambiente |
| `cloud_resources` | Recursos descubiertos, etiquetas y costo mensual |
| `cloud_budgets` | Presupuesto mensual y gasto real por proyecto |

## Domains (DOM)

| Tabla | Para qué sirve |
| --- | --- |
| `domains` | Dominio con titular, vencimiento real y bloqueo de transferencia |
| `domain_contacts` | Contactos en el registrador por rol |
| `domain_operations` | Operaciones del cliente con confirmación por correo |
| `tld_rules` | Reglas por extensión (habilitan operaciones del cliente) |
| `domain_regularizations` | Paso de titularidad empresa → cliente |
| `whois_lookups` | Consultas de disponibilidad/WHOIS (sin IP ni datos del titular) |

## Mail (MAI)

| Tabla | Para qué sirve |
| --- | --- |
| `mail_services` | Correo por dominio (cPanel, Workspace, M365) |
| `mail_dns_checks` | Resultado diario de MX, SPF, DKIM, DMARC |
| `seat_licenses` | Licencias compradas, asignadas y facturadas |
| `ssl_certificates` | Certificados con cobertura, emisor y fechas |

## Saas/Tenancy (SAA)

| Tabla | Para qué sirve |
| --- | --- |
| `saas_platforms` | Plataforma compartida y reparto de costo |
| `saas_instances` | Instancia de cada cliente con plan, uso y límites |
| `saas_plans` | Planes SaaS de la multitenancy (módulo Tenancy) |

## Contracts (CTR)

| Tabla | Para qué sirve |
| --- | --- |
| `contract_templates` | Plantillas por tipo de servicio y marca |
| `contract_clauses` | Biblioteca de cláusulas reutilizables |
| `contracts` | Contrato con estado, vigencia y bolsa de horas |
| `contract_versions` | Original y adendas |
| `contract_comments` | Comentarios internos de redacción |
| `contract_signatures` | Firmas por parte y método |
| `account_handovers` | Entrega de cuenta al cliente (checklist + acta) |

## Orders (ORD)

| Tabla | Para qué sirve |
| --- | --- |
| `orders` | Pedido registrado por ventas (máquina de estados) |
| `order_items` | Líneas del pedido (generan servicios) |
| `provisioning_runs` | Un intento de aprovisionamiento por fila |
| `carts` / `cart_items` | Carrito de compra en línea y sus líneas |
| `checkout_sessions` | Compra confirmada (total congelado, términos, pago, pedido) |

## Billing (BIL)

| Tabla | Para qué sirve |
| --- | --- |
| `invoices` | Facturas, boletas y notas (estado comercial y fiscal) |
| `invoice_items` | Líneas de comprobante (servicio, refacturación, recargos) |
| `einvoice_submissions` | Envíos al OSE/PSE con XML, CDR y respuesta |
| `payment_methods` | Medios de pago con comisión y traslado al cliente |
| `payments` | Pagos y vouchers (tarjeta validada por webhook, contracargos) |
| `payment_allocations` | Aplicación de pagos a facturas |
| `payment_promises` | Compromisos de pago que postergan la suspensión |
| `credit_balances` | Movimientos de saldo a favor por moneda |
| `coupons` | Cupones y promociones |
| `tax_rates` | IGV y otras tasas con vigencia |
| `exchange_rates` | Tipo de cambio diario |
| `provider_bills` | Facturas de proveedor para refacturar |
| `dunning_sequences` / `dunning_stages` / `dunning_events` | Secuencias de cobranza y su ejecución |
| `bank_statement_lines` | Líneas del extracto bancario para conciliación |
| `payment_checkouts` | Intentos de pago con tarjeta desde el portal |
| `payment_refunds` | Reembolsos totales o parciales |
| `payment_disputes` | Contracargos con descargos y resultado |
| `payment_settlement_lines` | Líneas de liquidación de la pasarela |

## Finance (FIN)

| Tabla | Para qué sirve |
| --- | --- |
| `costs` | Costos por mes (proveedor, licencias, comisiones) |
| `cost_allocations` | Reparto de un costo entre servicios |

## Helpdesk (HLP)

| Tabla | Para qué sirve |
| --- | --- |
| `sla_policies` / `sla_targets` | Políticas de SLA y tiempos por prioridad |
| `tickets` | Tickets con SLA, pausa en espera y canal de origen |
| `ticket_messages` | Conversación con el cliente y notas internas |
| `ticket_links` | Enlace del ticket a servicio, dominio, incidente, etc. |
| `kb_categories` / `kb_articles` | Base de conocimientos (categorías y artículos) |
| `satisfaction_surveys` | Encuesta al cerrar el ticket |

## Work (WRK)

| Tabla | Para qué sirve |
| --- | --- |
| `work_projects` | Proyectos internos |
| `tasks` | Tareas con origen (ticket, alerta, renovación, conector…) |
| `task_checklist_items` | Pasos de la tarea |
| `task_dependencies` | Dependencias entre tareas |
| `time_entries` | Horas por técnico (facturables o no) |
| `change_requests` | Cambios con riesgo y aprobación |
| `problems` | Causa raíz común |

## Vault (VLT)

| Tabla | Para qué sirve |
| --- | --- |
| `secrets` | Accesos y llaves API cifrados (AES-256-GCM) |
| `secret_grants` | Concesiones por usuario o rol, con vencimiento |
| `secret_access_logs` | Bitácora de solo inserción de revelaciones y usos |
| `one_time_links` | Enlaces de un solo uso para entregar accesos |

## Monitoring (MON)

| Tabla | Para qué sirve |
| --- | --- |
| `monitors` / `monitor_results` | Chequeos (disponibilidad, DNS, SSL, reputación) y sus resultados |
| `incidents` / `incident_affected` | Incidentes y los elementos/clientes afectados |
| `maintenance_windows` | Mantenimientos programados visibles al cliente |
| `backup_policies` / `backup_runs` | Políticas y ejecuciones de respaldo |
| `restore_tests` / `restore_requests` | Pruebas y solicitudes de restauración |
| `backup_tool_accounts` | Herramienta de respaldos de cada nodo |
| `alerts` | Alertas operativas (una abierta por `dedupe_key`) |
| `dr_tests` | Pruebas del plan de recuperación del propio sistema |

## Automation (AUT)

| Tabla | Para qué sirve |
| --- | --- |
| `automation_rules` / `automation_runs` | Reglas (evento→acción) y sus ejecuciones |
| `notification_templates` | Plantillas por canal, marca, idioma y país |
| `notification_deliveries` / `notification_delivery_events` | Registro de avisos y sus estados de entrega |
| `webhook_endpoints` | Webhooks entrantes y salientes |
| `webhook_events` / `webhook_event_processings` | Eventos crudos entrantes y su procesamiento |
| `outbound_webhook_deliveries` | Envíos salientes con reintentos |
| `sync_runs` | Una fila por sincronización con conteos y errores |
| `imports` / `exports` | Importación CSV y exportaciones en cola |
| `rich_text_versions` | Historial de los textos del editor enriquecido |

## WebConnector (WCN)

| Tabla | Para qué sirve |
| --- | --- |
| `wp_sites` | Sitio WordPress conectado por marca |
| `wp_site_tokens` | Tokens de solo lectura del plugin (solo hash) |
| `wp_cache_invalidations` | Avisos firmados al plugin cuando cambia el contenido |
| `web_forms` / `web_form_fields` / `web_form_submissions` | Constructor de formularios y sus envíos |
| `brand_contact_points` | Datos de contacto de cada marca |
| `legal_documents` / `legal_document_versions` / `legal_acceptances` | Documentos legales por marca, sus versiones y aceptaciones |

## Complaints (LRC)

| Tabla | Para qué sirve |
| --- | --- |
| `complaints` | Hojas del Libro de Reclamaciones (correlativo por marca, plazo) |
| `complaint_responses` | Cartas de respuesta al consumidor |
| `complaint_deletions` | Constancia de hojas de prueba eliminadas |
| `privacy_requests` | Solicitudes ARCO sobre datos personales |

## Assistant (AIA)

| Tabla | Para qué sirve |
| --- | --- |
| `ai_assistant_profiles` | Asistente por marca y canal (web o portal) |
| `ai_conversations` | Conversación con su consumo y enlace a lead/cliente/ticket |
| `ai_messages` | Mensajes y llamadas a herramientas (solo inserción) |
| `ai_usage` | Consumo mensual por marca para el tope |

## Dashboard (DSH)

| Tabla | Para qué sirve |
| --- | --- |
| `kpi_definitions` | Catálogo de indicadores (fórmula, unidad, meta) |
| `kpi_targets` | Metas por indicador, marca y periodo |
| `kpi_snapshots` | Valores calculados por día/mes y dimensión |

---

*Para columnas exactas, restricciones y triggers de cualquier tabla, consulta [`database/schema.sql`](../../database/schema.sql); para sus relaciones, [docs/02-modelo-de-datos.md](../02-modelo-de-datos.md).*
