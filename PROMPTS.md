# PROMPTS.md — Secuencia sugerida para construir con Claude Code

Cada bloque sigue las dependencias de `docs/00-requerimientos.md` §13. Los bloques B a H pueden avanzar en paralelo, en ramas distintas, cuando A esté cerrado. El ingeniero a cargo decide el reparto y el ritmo. Usa los comandos de `.claude/commands/` (`/nuevo-modulo`, `/implementar-historia`, `/nuevo-conector`, `/revisar-cambios`, `/verificar-kit`).

## 0. Arranque de sesión (siempre)

> Lee CLAUDE.md y docs/01-contrato-de-nombres.md. Resume en 5 líneas las reglas no negociables y dime qué módulo vamos a trabajar hoy según la rama actual. No escribas código todavía.

## Bloque A — Cimientos

1. > Crea el monorepo según CLAUDE.md (backend Laravel, frontend con apps admin y portal y paquetes ui y api), Docker Compose con app, web, worker, scheduler, PostgreSQL y Redis, y un pipeline que ejecute análisis estático, pruebas y `make verify`. Sin lógica de negocio.
2. > Implementa `app/Shared`: value object Money (PEN/USD, unidad menor, reparto sin pérdida), middleware de Idempotency-Key, auditoría encadenada por hash usando las funciones de `database/schema.sql`, scope global por `organization_id`, y servicio de ajustes con herencia (docs/09). Pruebas primero.
3. > /nuevo-modulo IDN — luego implementa inicio de sesión con MFA (aplicación TOTP o código por correo de un solo uso), dispositivos de confianza, bloqueo por intentos, política de seguridad administrable (`security.*`), roles del sistema y roles personalizados con matriz de permisos, sembrados desde `database/seeds/roles.json` y `permissions.json`, y la prueba que recorre cada endpoint contra cada rol.
4. > /nuevo-modulo CFG — centro de configuración: ajustes con herencia, auditoría y reversión, simulador de calendario de avisos, feriados y horario de atención. Siembra `settings.json`.
5. > /nuevo-modulo BRD — 4 marcas, entidad emisora única, cuentas bancarias y series; tema por marca solo para el portal, el panel y los correos.
6. > /nuevo-modulo AUT — plantillas por marca e idioma, motor de reglas por evento, registro de avisos sin duplicados, importaciones y exportaciones en cola. Luego la épica "Editor de textos enriquecido" de docs/00 §27: el componente `RichTextEditor` (formato, tablas, imágenes propias, variables y vista previa), el saneado único en el backend con `editor.html.*` y su batería de pruebas XSS (docs/10, sección 15), el historial `rich_text_versions` y las plantillas por categoría. Todo módulo que redacte textos (CTR, WCN, HLP, CAT, LRC) usa este componente; no se crea otro editor.
7. > En frontend, construye los componentes base de docs/00 §9 (DataTable, EntityForm, DetailLayout, ConfirmDialog, GlobalSearch, StatusBadge, MoneyCell, DateCell, estados vacío/error/carga) con modo claro y oscuro y textos es/en.
8. > Configura respaldos cifrados diarios a AWS S3 con credencial solo de escritura (docs/10) y documenta la prueba de restauración.
9. > /nuevo-modulo TEN — organización operadora e inquilinas (`organizations.kind`, trigger `tenant_accounts_guard`), política de seguridad de filas por `app.organization_id` con su prueba de aislamiento entre dos inquilinos, y funciones habilitadas por plan (403 `feature_not_in_plan`). Épica "SaaS: organizaciones inquilinas y aislamiento". El resto de TEN va en los bloques C, D y E.

## Bloque B — Núcleo comercial

> Ejecuta /nuevo-modulo una vez por módulo: CUS, CAT, PRV, SRV y VLT, en ese orden. Después, para cada historia del backlog con etiqueta `bloque-B`: /implementar-historia <número>.

Atención especial: en VLT, cifrado AES-256-GCM con clave fuera del repositorio y de la base, revelación con MFA y bitácora, sin exportación de valores. En CAT, incluye la administración de paquetes de docs/00 §25 (épica "Catálogo de hosting, VPS y dominios"): fichas por marca, fichas técnicas de hosting, VPS y servidores dedicados (con ubicación, procesador y tipo de disco de docs/00 §27), extensiones de dominio con margen mínimo y cambios de precio con aviso. Luego las épicas de docs/00 §26 "Catálogo completo por categorías" (categorías fijas con su tipo de shortcode) y "Servicios personalizados" en SRV (tipos de servicio con campos propios y valores tipados).

## Bloque C — Inventario y mapa de servicios

> Ejecuta /nuevo-modulo una vez por módulo: INV, CLD, DOM, MAI, SAA y MAP. En DOM incluye, de docs/00 §27, la consulta de disponibilidad, WHOIS y sugerencias para la web (`GET /public/wp/whois`) con límite por visitante, captcha, caché y `whois_lookups` sin IP (historias "Consulta WHOIS y disponibilidad contra registradores" y "Límite por visitante y captcha en consultas de dominio"); usa un registrador simulado mientras D-35 siga abierta. Implementa primero el mapa de servicios con registro manual (proyectos, componentes, dependencias, procedimientos, vista de soporte, vista del cliente sin proveedor por defecto, ficha de traspaso). Luego las historias `bloque-C`.

## Bloque D — Ventas

> Ejecuta /nuevo-modulo una vez por módulo: SAL, CTR y ORD. Orden: CRM básico y canales de captación (formularios de landing primero), cotizaciones con versiones, contratos editables con plantillas, cláusulas, aprobación y bloqueo al firmar, pedidos con aviso a finanzas, soporte y documentación.

> Después, el alcance de docs/00 §25 y §26 en este orden: /nuevo-modulo WCN (épicas "Conexión de sitios WordPress y shortcodes", "Constructor de formularios" y "Datos de contacto y documentos legales por marca": sitios conectados por marca con token de solo lectura revocable, webhooks firmados de invalidación de caché, generador de shortcodes, formularios con captcha, datos de contacto y documentos legales versionados con aceptación), la épica "Apariencia del portal, panel y correos" en BRD (los temas no tocan las webs), /nuevo-modulo LRC con la épica "Reclamos de prueba" (solo se borra una hoja marcada como prueba, con bitácora), la épica "Compra en línea" en ORD (que no se activa sin términos vigentes ni Libro habilitado, RN-ORD-015), la épica "CRM lista y Kanban" en SAL, la épica "Libro de Reclamaciones: vista pública y respuesta" en LRC (vista pública, hoja de reclamación con enlace propio, respuesta con plantilla, editor y vista previa obligatoria), la épica "Shortcodes de WHOIS y servidores" en WCN (API `GET /public/wp/servers` y entrada de los dos shortcodes en el generador) y, al final, /nuevo-modulo AIA con la épica "Asistente con IA" y su batería de pruebas de inyección (docs/10, sección 11). El sistema no tiene CMS: páginas, blog, SEO, menús, cookies y píxeles viven en WordPress. Mientras falten los conectores reales (plugin, Claude, captcha), usa conectores simulados y tareas asistidas.

> Luego, de docs/00 §28: épicas "SaaS: registro desde la web y aprovisionamiento" y "SaaS: API pública para la web comercial" (TEN), y "Plantillas de sitio WordPress" (WCN). Prueba la API pública con el cliente de la web comercial `nubeconecta-web` y su token `saas:signup`.

## Plugin WordPress Hub Connector

> Lee docs/13-plugin-wordpress-hub-connector.md, M-WCN y la API `/public/wp/*` de api/openapi.yaml. Construye el plugin en un repositorio aparte (PHP, sin dependencias de tiempo de ejecución fuera de WordPress) siguiendo las épicas "Plugin WordPress Hub Connector" y "Shortcodes de WHOIS y servidores" (los 17 shortcodes de docs/13, incluidos `[hub_whois]` con su ruta de reenvío y `[hub_servidores]` con su configurador): configuración por sitio de la red Multisite, autenticación con el token del sitio, caché en transients con respaldo de última copia válida, ruta firmada de invalidación, los shortcodes y sus bloques equivalentes con todos sus atributos, escape de toda salida, textos traducibles y pruebas con PHPUnit y PHPCS (WordPress Coding Standards). Usa un Hub simulado con las respuestas de ejemplo del OpenAPI hasta tener un entorno real (D-29, D-32, D-33).

## Bloque E — Facturación, cobro y finanzas

> Ejecuta /nuevo-modulo una vez por módulo: BIL y FIN. Implementa en este orden, con pruebas de cada regla RN-BIL: facturas y numeración, notas de crédito y débito, refacturación con porcentaje antes de impuestos, exportación de servicios, detracción nacional, medios de pago con comisión como línea aparte, vouchers y validación por finanzas, pago con tarjeta mediante pasarela local (intentos, webhook firmado, reembolsos totales o parciales, contracargos y conciliación de liquidaciones, con un conector simulado hasta elegir la pasarela), compromisos de pago, secuencia de cobranza administrable, suspensión, terminación con respaldo y aprobación, recargo por mora en nota de débito, estado de cuenta y antigüedad de deuda, costos y rentabilidad. Luego el dashboard (M-DSH) y la épica "Panel de indicadores (KPI)" de docs/00 §27: siembra `kpi_definitions` desde `database/seeds/kpis.json`, implementa cada fórmula de docs/14 con una prueba que compare el indicador con el total de su listado de detalle, el job `ComputeKpiSnapshots`, las metas (`kpi_targets` y `dashboard.targets.*`), los permisos por grupo y la exportación. Si cambias una fórmula, actualiza `kpis.json`, ejecuta `python3 tools/verificar_kpis.py render` y `make verify`.

> De docs/00 §28: épicas "SaaS: planes, complementos y facturación al proveedor" y "SaaS: ciclo de vida, consumo y salida" (TEN), reutilizando cliente, servicio, suscripción y facturas de la organización operadora. En el bloque C, épica "SaaS: dominios del proveedor".

## Bloque F — Soporte

> Ejecuta /nuevo-modulo una vez por módulo: HLP, WRK y MON. Help desk con SLA administrable en horario hábil y feriados, tareas con Kanban, horas y aprobaciones, cambios y problemas, monitoreo e incidentes con clientes afectados, backups de clientes. Luego la épica "Respaldos y restauración ampliados" (solicitudes de restauración con aprobación y evidencia, herramienta de respaldos de los nodos, informe al cliente, plan de recuperación con pruebas) y la épica "Bandeja de soporte completa" (bandeja unificada, notas internas y vínculos).

## Bloque G — Portal del cliente

> Construye la app `portal` según M-PRT: servicios en modo consulta con consumo, pagos en línea (tarjeta con el formulario de la pasarela, PayPal) y voucher, tickets, contratos, contactos, acceso directo a cPanel e interruptores de acciones (construidas y apagadas), confirmación y pago de compras en línea, asistente, informe de respaldos y restauraciones y términos por aceptar (P-PRT-24); sin píxeles ni scripts de marketing. Verifica con una prueba que ninguna respuesta del portal incluye campos internos.

## Bloque H — Integraciones

> Para cada conector de docs/08, en el orden que defina el ingeniero: /nuevo-conector <nombre>. Ninguno se construye con capacidades marcadas NO VERIFICADO sin confirmación previa. La pasarela de tarjetas espera la decisión D-18 (`docs/11`); la herramienta de respaldos de cPanel, D-21; el captcha, D-24; el WordPress Multisite y sus plugins, D-29, D-32 y D-33 (fichas 28 a 36 de docs/08; el plugin se construye según docs/13); disponibilidad, WHOIS o RDAP y sugerencias de los registradores para `[hub_whois]`, D-35 (ficha 37).

## Bloque I — Migración y puesta en marcha

1. > Construye el asistente de importación por CSV (clientes, contactos, servicios, dominios con titular, cuentas de hosting, servidores, cuentas cloud, costos) con vista previa, validación fila por fila, reporte de errores y deduplicación.
2. > Prepara el informe de conciliación contra cada proveedor (dominios, cuentas, servicios) y la lista de ajustes con `requires_definition` que deben cargarse antes de producción (docs/11).
3. > Épica "Migración desde otros sistemas" (AUT, docs/00 §28): análisis, mapeo, simulación e importación reanudable desde WHMCS, Blesta, BoxBilling, HostBill, Clientexec y CSV; empieza por WHMCS 8 y CSV (docs/08, ficha 40).

## Revisión antes de cada merge

> /revisar-cambios — luego /verificar-kit.
