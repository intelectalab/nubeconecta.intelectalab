# CLAUDE.md — Plataforma de gestión de hosting, cloud y dominios (`hub`)

Este archivo es para Claude Code. Léelo completo al inicio de cada sesión. Responde y documenta en **español**; escribe código, tablas, rutas y nombres de permisos en **inglés**.

## Qué se construye

Plataforma interna (preparada para SaaS) que centraliza clientes, servicios, proveedores, dominios, hosting, cloud, facturación electrónica peruana, cobranza, soporte, CRM básico, el **mapa de servicios** de cada cliente y, por docs/00 §25 y §26, la conexión con las webs de las marcas en WordPress Multisite mediante el plugin propio Hub Connector (shortcodes y bloques que leen catálogo, precios, formularios, contacto, documentos legales, Libro de Reclamaciones, asistente y estado; **el sistema no tiene CMS**), servicios personalizados, seguridad y roles administrables, la compra en línea de servicios simples, el asistente con IA, el Libro de Reclamaciones y los respaldos ampliados, y, por docs/00 §27, el panel de indicadores (KPI, `docs/14-indicadores.md`), el editor de textos enriquecido común, la vista pública y la respuesta con vista previa del Libro, y los shortcodes `[hub_whois]` y `[hub_servidores]`. Un solo RUC, 4 marcas, unos 400 clientes, monedas PEN y USD. Usuarios internos: administrador, ventas, finanzas, soporte (más documentación, contador externo y técnico temporal). Se entrega todo en una sola fase; el orden lo dan las dependencias (bloques A–I, `docs/00-requerimientos.md` §13).

Desde la v1.6 (docs/00 §28) el sistema también se vende como SaaS con el nombre **NubeConecta**: el módulo TEN (`app/Modules/Tenancy`, clave `tenancy`) opera a cada proveedor como inquilino en su propia organización (`organizations.kind`). Toda consulta filtra por `organization_id` y la base aplica además seguridad de filas (T-45): nunca escribas una consulta que cruce organizaciones fuera de TEN.

## Fuentes de verdad (en este orden)

1. `docs/01-contrato-de-nombres.md` — tablas, columnas relevantes, estados, permisos, eventos. **Nunca inventes un nombre que ya existe con otra forma.**
2. `database/schema.sql` — esquema PostgreSQL probado (216 tablas). Las migraciones de Laravel deben reproducirlo.
3. `api/openapi.yaml` — contrato de la API (OpenAPI 3.0.3). Cada operación del panel declara `x-permission`, `x-module` y, si corresponde, `x-table`.
4. `docs/modulos/M-<CÓDIGO>.md` — especificación del módulo que estás construyendo.
5. `docs/03` (estados), `docs/04` (reglas RN-*), `docs/05` (permisos y roles), `docs/09` + `database/seeds/settings.json` (ajustes), `docs/14` + `database/seeds/kpis.json` (indicadores y sus fórmulas).
6. `docs/00-requerimientos.md` — visión de negocio completa; las secciones 13 a 28 prevalecen sobre las anteriores, y la 26 sobre la 25 en lo que toca a las webs.
7. `docs/13-plugin-wordpress-hub-connector.md` — especificación del plugin de WordPress (entregable aparte, repositorio propio); `docs/15-widget-embebible.md` — widget para webs a medida.

Si dos fuentes se contradicen, **detente y pregunta**; no elijas en silencio. Registra la duda en `docs/11-decisiones-abiertas.md`.

## Stack

Laravel (versión estable vigente) sobre PHP 8.3+ · PostgreSQL 16+ · Redis + Horizon · Sanctum (cookies para las SPA, tokens para la API pública) · React + TypeScript + Vite + Tailwind (apps `admin` y `portal`, paquete `ui` compartido) · TanStack Query/Table · React Hook Form + Zod · i18next (es/en) · Pest, Vitest, Playwright · Docker · producción en VPS Contabo · correo por Elastic Email · archivos y respaldos en AWS S3.

## Estructura

```
backend/app/Modules/<Modulo>/{Contracts,Domain,Application,Infrastructure,Http,Policies,Database,Tests}
backend/app/Shared/            dinero, auditoría, idempotencia, ajustes, exportación
frontend/apps/admin  frontend/apps/portal  frontend/packages/ui  frontend/packages/api (cliente generado)
```

Un módulo usa a otro solo por su carpeta `Contracts/` o por eventos de dominio. Nunca importes modelos de otro módulo.

Los módulos de backend son los 26 de la tabla de `docs/01-contrato-de-nombres.md` (clave de permiso y código corto), incluidos `WebConnector` (`web_connector`, WCN, sitios WordPress, tokens, invalidación de caché, shortcodes, formularios, contacto y documentos legales), `Assistant` (`assistant`, AIA) y `Complaints` (`complaints`, LRC, Libro de Reclamaciones y solicitudes de datos personales); Dashboard (DSH) y Portal (PRT) no son módulos de backend (DSH solo escribe sus tablas `kpi_*` del panel de indicadores). El editor de textos enriquecido es uno solo, de AUT: ningún módulo crea otro ni guarda HTML sin su saneado.

## Reglas no negociables

1. **Ningún valor de negocio en el código.** Días, porcentajes, montos, umbrales, horarios y textos de aviso se leen de `settings` con herencia global → marca → producto → cliente → contrato (`docs/09`). Si falta el ajuste, agrégalo a `settings.json` y regenera la tabla con `python3 database/seeds/settings_table.py render`.
2. **`organization_id` en toda tabla de negocio**, con filtro global (scope) y prueba que demuestre que no se filtran datos entre organizaciones.
3. **Dinero en enteros** (`*_minor`) con `currency` PEN o USD. Nunca `float`. Usa el value object `Money`.
4. **Permisos siempre en backend** con policies y el código exacto del OpenAPI (`x-permission`). El frontend solo oculta. Acciones sensibles (revelar secreto, ejecutar en servidor, reembolsos) exigen MFA reciente.
5. **El portal nunca recibe** costos, márgenes, notas internas, accesos ni el nombre del proveedor (salvo `services.show_provider` activo), ni datos de otra marca; la API del plugin (`/public/wp`) tampoco. El portal, el carrito y el panel no cargan píxeles ni scripts de terceros. Usa API Resources separados para portal y panel.
6. **Idempotencia** con `Idempotency-Key` en pagos, pedidos, aprovisionamiento, emisión de comprobantes y operaciones de dominio; webhooks deduplicados por id externo.
7. **Auditoría de toda escritura.** `audit_events`, `secret_access_logs`, `setting_changes`, `notification_deliveries`, `webhook_events`, `ai_messages`, `legal_acceptances`, `lead_stage_changes`, `complaint_deletions`, `rich_text_versions` y `complaint_responses` son solo de inserción (`whois_lookups` no se edita y solo la purga la retención); las hojas de `complaints` solo se borran si están marcadas como prueba (`is_test`), con registro en `complaint_deletions`.
8. **Estados solo por transiciones** de `docs/03`, cada una con permiso, validación, auditoría y evento de dominio. Nunca hagas `update(['status' => ...])` directo.
9. **Un comprobante emitido no se edita**: se corrige con nota de crédito o débito. La numeración se toma con `hub_take_document_number()` (bloqueo de serie).
10. **Secretos**: cifrado AES-256-GCM con clave fuera del repositorio y de la base; nunca en logs, respuestas de listado ni exportaciones. Revelar = permiso + concesión vigente + MFA + motivo, y queda en bitácora.
11. **Toda integración tiene alternativa manual.** Antes de llamar a un conector consulta `capabilities()`; si no soporta la operación, crea una tarea asistida. Conectores en solo lectura salvo habilitación explícita por cuenta.
12. **Nada de botones decorativos.** Si una acción no está construida, no aparece. Toda pantalla tiene estados de carga, vacío y error, y textos en es/en.
13. **No borres ni debilites funciones o pruebas existentes** para que algo nuevo pase.
14. **Datos de prueba ficticios.** Nunca credenciales ni clientes reales en desarrollo o staging.
15. **No estimes tiempos ni tamaño de equipo** en documentos o tickets (ni story points, sprints, horas ni responsables asignados en el backlog; `tools/verificar_backlog.py` lo rechaza); eso lo define el ingeniero a cargo.

## Cómo trabajar una historia

1. Lee la historia en `backlog/backlog.md`, el `M-<CÓDIGO>.md` del módulo y las reglas RN que cita.
2. Revisa en `schema.sql` y `openapi.yaml` las tablas y operaciones involucradas.
3. Escribe primero las pruebas que reflejan los criterios de aceptación y al menos un caso de rechazo (permiso, validación o estado).
4. Implementa: migración → modelo/enum → acción (un caso de uso por clase) → policy → request → controller/resource → evento → job si aplica → pantalla.
5. Ejecuta `make verify` (o los comandos de abajo) y la suite del módulo.
6. Si cambiaste un nombre, tabla, estado, permiso o ajuste, actualiza `docs/01`, `schema.sql`/migraciones, `openapi.yaml`, `permissions.json` y el `M-*.md`, y corre `tools/verificar_coherencia.py`.

## Verificaciones del kit

```bash
bash database/verificar_schema.sh                 # carga el esquema en PostgreSQL temporal y corre 193 pruebas
python3 tools/verificar_coherencia.py            # permisos, ajustes, tablas y estados coherentes entre archivos
python3 database/seeds/settings_table.py validate # settings.json vs. tabla de docs/09
python3 tools/verificar_kpis.py                  # kpis.json contra el esquema, los ajustes, las pantallas y docs/14
python3 tools/verificar_backlog.py               # backlog válido (BOM, CRLF, sin tiempos ni asignaciones); regenera backlog.md y backlog.json
python3 -m openapi_spec_validator api/openapi.yaml
```

## Definición de terminado

Migración y modelo · policy y permisos · validación backend y frontend · auditoría · pruebas (criterio + rechazo + permisos + aislamiento por organización) · pantalla con carga/vacío/error · textos es/en · operación en OpenAPI · datos de demostración en seeder · ajustes leídos de `settings` · ninguna prueba previa rota.

---

## Estado de este repositorio (añadido al sincronizar el kit v1.7)

Este repositorio **no es solo el kit**: ya tiene código. Antes de escribir nada, ten presente dónde está cada cosa.

### Lo que ya está construido

- **Backend:** 24 carpetas en `backend/app/Modules/` con unas 482 rutas registradas y 88 archivos de prueba. Están completos o muy avanzados: Identity, Settings, Brands, Customers, Sales (CRM con prospectos, etapas, actividades y cotizaciones), Catalog, Providers, Services, Inventory, Cloud, Domains, Mail, Contracts, Orders, Billing, Finance, Support, Work, Vault, Monitoring, WebConnector, Notifications, Files y Tenancy (parcial).
- **Frontend:** `apps/admin` con 101 pantallas y unas 30.000 líneas, conectado a la API. `apps/portal` está muy por detrás: 10 archivos y unas 6.200 líneas.
- **Widget embebible** (`docs/15`): implementado y probado en `backend/public/embed/v1/hub-embed.js`, con su pantalla de administración y sus pruebas. Incluye el bloque `whois`.
- **Plugin WordPress:** 13 shortcodes funcionan (incluidos `[hub_whois]` y `[hub_comprar_dominio]`); 7 siguen como marcadores en `PendingShortcode::TAGS`.

### Lo que no existe todavía

No hay módulo de backend para: mapa de servicios (MAP), plataformas SaaS gestionadas (SAA), asistente con IA (AIA), panel de indicadores (DSH) ni automatización (AUT, salvo la parte de notificaciones). El portal (PRT) vive repartido entre Identity y WebConnector.

Del alcance de la v1.7 no existe nada salvo el widget: ni el módulo TEN completo, ni la migración desde otros sistemas, ni las plantillas de sitio.

Tampoco existe el soporte de NubeConecta al proveedor (v1.8, `CAMBIOS-v1.8.md`): está en el contrato (RN-TEN-017 a RN-TEN-021, P-TEN-06, `/admin/tenancy/my-support-tickets`, columna `tickets.tenant_account_id`) y es la historia 517 del backlog. Depende de `tenant_accounts`, así que no se puede programar antes de resolver el conflicto de Tenancy de la sección siguiente. Al implementarlo, reutiliza el módulo Support (tickets, mensajes, SLA, avisos): no crees una mesa de ayuda paralela dentro de Tenancy.

La respuesta automática al recibir un ticket (RN-HLP-011 y RN-HLP-012, historia 518), la asignación por departamento (RN-HLP-013 y RN-HLP-014, historia 88) y el aviso de ticket crítico (RN-HLP-015, historia 519) tampoco existen todavía, pero no dependen de Tenancy: van en el módulo Support actual. Lo mismo la fecha única de facturación (RN-BIL-066 a RN-BIL-069, historia 520, módulo Billing) y la renovación interna de dominios (RN-DOM-018, historia 521, módulo Domains); ojo: la 521 cambia RN-DOM-012, que hoy exige factura pagada para renovar.

Proveedores de servidores, almacenamiento y arquitecturas mixtas (docs/00 §29, historias 522 a 528). La venta de VPS de hoy (`VpsGateway`, `ContaboConnector`, `VpsProvisioner`, `config/hub.php` y `CONTABO_*` en `.env`) es una primera versión atada a Contabo que contradice dos reglas del kit: las credenciales salen de la bóveda de la cuenta del proveedor, nunca de `.env`, y ningún proveedor es especial. La historia 522 la adapta al contrato `ServerProvisioner` de docs/08 sin romper lo que ya funciona: Contabo pasa a ser un conector más (`providers.connector = contabo`). Los demás conectores (523 a 525) y el almacenamiento de objetos (526) se construyen sobre ese contrato; no agregues `if ($provider === ...)` en ventas, facturación ni el portal. Orden de conectores decidido (D-40): Contabo, AWS y DigitalOcean; los demás solo cuando un cliente lo pida. Crear un servidor o un bucket es una compra real: en desarrollo y pruebas, solo conectores simulados o sandbox.

Proyectos a medida (docs/00 §30, historias 529 a 533) es un módulo opcional: la función `custom_projects`, que el operador concede a cada proveedor por plan o por complemento (`saas_addons.kind = feature`, RN-TEN-022). Todo endpoint del módulo pasa por la misma verificación de funciones que el resto (`feature_not_in_plan`). La propuesta de proyecto es una cotización con `kind = project`: reutiliza versiones, PDF, envío y aceptación de Sales; no la conviertas en producto del catálogo ni la publiques en la web. Las fases se vuelven hitos de un proyecto de Work (`work_milestones`) y cada hito se factura con Billing al aceptarse con acta; no dupliques facturación dentro de Work.

Facturación electrónica: Nubefact y el SaaS propio (`docs/16`, RN-BIL-070 a 073). La compra directa en la web emite el comprobante solo al confirmarse el pago (RN-BIL-074 y 075): no llames a `issue()` antes, usa `draftForCheckout()`. WHOIS propio, compra y registro de dominios construidos (`docs/17`, historias 534 y 535); el carrito (346 y 347) sigue pendiente y debe reutilizar `DomainRegistrationService`. Autoservicio del cliente (docs/00 §31, historias 537 a 541): `service_requests` guarda cambios de plan y cancelaciones; nunca cambies el plan de un servicio fuera de `PlanChangeService` ni factures una renovación sin `renewalTerms()`. No se construye un importador de WHMCS; AlojamientoPlus se pasa a mano (D-49) y su web vende con el widget (D-50, docs/15 §4.1). Web de cada empresa (docs/00 §32, historias 543 a 545): «Mi sitio» la dibuja el sistema con `resources/views/sitio/paginas`; compra siempre por el widget, nunca con otro checkout. Escritorios por rol (P-IDN-15): al agregar una pantalla, añade su línea en `TOOL_HELP` de `frontend/apps/admin/src/app/desks.ts`; un acceso nunca sustituye al permiso.

### El conflicto que hay que resolver antes de tocar Tenancy

`backend/app/Modules/Tenancy` implementa una «Multitenancy Fase 1» con un diseño propio que **choca con el del kit**:

| Aspecto | Kit (manda) | Código actual |
| --- | --- | --- |
| Operador e inquilino | `organizations.kind` | `organizations.is_operator` |
| Cuenta del inquilino | Tabla `tenant_accounts` | Columnas `saas_*` en `organizations` |
| Estados | 6, incluidos `past_due` y `closed` | 4 |
| Complementos, consumo, dominios, registros | Tablas propias | No existen |
| Permisos | 27 `tenancy.*` por entidad | 5 |

No escribas código nuevo encima de la Fase 1 sin que esa decisión esté tomada. Si te piden avanzar en TEN, lee primero `docs/modulos/M-TEN.md` y pregunta cuál de los dos diseños manda.

### Qué sabe y qué no sabe `make verify`

`make verify` compara el kit consigo mismo: documentación, `schema.sql`, `openapi.yaml`, permisos, ajustes, indicadores y backlog. **No mira el código.** Que pase en verde no significa que el backend cumpla el contrato.

Hoy reporta 10 hallazgos, todos del paso `coherence`, reales y documentados en `SINCRONIZACION.md`. No los silencies tocando el verificador: resuélvelos uno por uno, o déjalos como están hasta que haya decisión.

`make verify` se detiene en el primer paso que falla, así que mientras `coherence` tenga hallazgos los pasos siguientes no corren. Usa `make -k verify` para ver el resultado de todos.

### Deriva conocida entre el contrato y el código

El `openapi.yaml` del kit tiene 801 rutas; el backend registra unas 482, y varias de las implementadas no figuran en el contrato. Además hay cinco rutas con nombre distinto entre documentación y código:

| Documentación | Implementado |
| --- | --- |
| `GET /public/domain-availability` | `GET /public/wp/domains/availability` |
| `GET /public/wp/service-status` | `GET /public/wp/status` |
| `GET /public/wp/promotions/{id}` | `GET /public/wp/catalog/promotions` |
| `GET /public/wp/complaint-form` | No existe |
| `GET /public/wp/legal-documents/{kind}` | `GET /public/wp/legal-documents/{slug}` |

Cuando toques una de esas rutas, alinéala con el contrato en el mismo cambio y corrige la documentación si el nombre bueno es el del código.

### Cómo trabajar aquí

1. Nunca en `main`. Rama por tarea: `git checkout -b feature/<tarea>`.
2. Antes de empezar: `make verify`. Si ya fallaba, no te atribuyas el fallo; si tu cambio añade uno nuevo, arréglalo.
3. Antes de abrir el pull request: `make verify`, `cd backend && ./vendor/bin/pest`, `cd frontend && npm run build`.
4. Si un cambio toca el contrato (`schema.sql`, `openapi.yaml`, permisos o ajustes), actualiza también la documentación que lo cita. El verificador lo comprueba.
