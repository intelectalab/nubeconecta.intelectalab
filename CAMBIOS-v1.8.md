# Cambios de la versión 1.8

Alcance nuevo: soporte de NubeConecta al proveedor; respuesta automática al recibir un ticket; asignación por departamento y aviso inmediato de ticket crítico; fecha única de facturación anual y renovación interna de dominios. El personal de cada proveedor (inquilino) abre, sigue y responde tickets a NubeConecta desde su propio panel, sin otra cuenta ni otro inicio de sesión. Hasta la v1.7 el kit no definía cómo un proveedor pedía ayuda al operador, aunque los planes ya incluían la función `priority_support`.

## Diseño

- Los tickets viven en la mesa de ayuda (HLP) de la organización operadora, a nombre del cliente con que se factura al proveedor (`tenant_accounts.operator_customer_id`), y llevan la cuenta del proveedor en `tickets.tenant_account_id`. El equipo de NubeConecta los atiende en su bandeja de siempre, con SLA, asignación, escalamiento y notas internas.
- El proveedor no necesita un usuario en el portal del operador: lo hace desde su panel por `/admin/tenancy/my-support-tickets`, igual que "Mi suscripción" lee su `tenant_accounts`.
- Solo ve sus tickets y sus mensajes públicos. Facturación va al departamento `billing` y lo demás a `support`. Los planes con `priority_support` usan `tenancy.support.priority_sla_targets`.
- El soporte sigue disponible con la cuenta suspendida, que es cuando más se necesita. Con la cuenta cancelada solo se responden los tickets abiertos.
- SLA del soporte prioritario, dentro del horario de atención (no agrega atención fuera de horario):

| Prioridad | Primera respuesta | Solución |
| --- | --- | --- |
| Crítica | 30 minutos | 2 horas |
| Alta | 2 horas | 4 horas |
| Media | 4 horas | 1 día hábil |
| Baja | 8 horas | 3 días hábiles |

- Respuesta automática al recibir un ticket (HLP, para todos los tickets, no solo los de proveedores): confirma número, asunto, prioridad y plazo de la primera respuesta, y avisa si llegó fuera de horario. Se activa por marca y por canal de origen; el texto es la plantilla `ticket.received`. No cuenta como primera respuesta y nunca se envía a tickets del personal, de monitoreo ni a correos automáticos. Cada proveedor la configura también para sus propios clientes.

- Asignación por departamento (HLP): cada persona tiene en su ficha los departamentos que atiende (`users.helpdesk_departments`); el ticket entra al departamento de su tipo (`helpdesk.assignment.department_by_type`) y se asigna solo a quien tenga menos tickets abiertos, por turnos o a nadie (`helpdesk.assignment.mode`). Nunca quita un ticket a quien ya lo tiene. Concreta la historia 88, que ya pedía "asignación por reglas" sin definir cómo.
- Aviso inmediato de ticket crítico (HLP): al entrar un ticket crítico o subir a crítico, aviso por correo y dentro del panel al responsable, al departamento y a destinatarios adicionales (`helpdesk.critical_alert.*`).
- Fecha única de facturación (BIL): tercer modo por cliente, además de por servicio y agrupada. Todos sus servicios anuales se cobran juntos en un día y mes. Alinear muestra antes el tramo prorrateado de cada servicio y emite una sola factura de ajuste (o ninguna, si el operador lo regala). Los servicios nuevos se prorratean hasta la fecha única. Caso típico: cliente que trae hosting y dominio de otro proveedor con fechas distintas y quiere pagar una vez al año.
- Renovación interna de dominios (DOM): un dominio cuya fecha comercial ya cubre la fecha real del registrador se renueva solo en su fecha real, sin factura al cliente y con el costo registrado. Antes, RN-DOM-012 exigía una factura de renovación pagada, y con fecha única ese dominio nunca la habría tenido.
- Identidad NubeConecta: el repositorio deja de usar el nombre anterior de la plataforma y adopta el logo y la paleta de NubeConecta (sección siguiente).

## Identidad NubeConecta

| Pieza | Cambio |
| --- | --- |
| Nombre | Todo el repositorio usa NubeConecta: documentación, semillas, backlog, plugin, infraestructura, código, pruebas y prototipos. Los dominios pasan a `nubeconecta.com` (sistema central en `mi.` y `admin.`), `nubeconecta.pe`, `nubeconecta.net` y `nubeconecta.test`; el código de marca de los comandos de demostración pasa a `nubeconecta`. La URL de clonado del README apunta a este repositorio |
| Paleta | Azul `#0056B2` y verde `#439B01` del logo, con sus escalas (la de `2-landing/assets/tokens.css`), en `frontend/packages/ui/src/theme/tokens.css`, `admin.css`, `panel.css`, `portal.css`, el plugin (`assets/site.css`, `site/site.json`) y los prototipos. Modo oscuro con el mismo tono. Los colores de estado (aviso, error) no cambian |
| Tipografía | Familia Red Hat en todo: Display para títulos, Text para el texto y Mono solo para datos técnicos (DNS, códigos, RUC), en la web comercial, los prototipos, `tokens.css`, los `index.html` de las apps y el plugin. Reglas de composición en español: mayúscula solo al inicio y en nombres propios, sin etiquetas en mayúsculas espaciadas (las de navegación, tablas y menús pasan a minúscula de oración a 12,5 px), meses en minúscula, espacio que no se corta entre cifra y unidad y cifras tabulares en precios y tablas. Detalle en `2-landing/DESIGN.md`, sección Typography. Las fuentes que cada proveedor elige para su propio sitio (`brands.theme.allowed_fonts`) no cambian |
| Landing | Reproductor del video de demostración: en pantalla ancha ya no se encima sobre la tarjeta de capítulos. Textos de la web corregidos: títulos y botones en minúscula de oración y términos en inglés traducidos («Zero Downtime» → «Sin caídas», «Pricing Tables» → «Tablas de precios», etc.) |
| Logo | Logotipo e isotipo en imagen (`frontend/apps/*/src/assets/brand/`, `plugins/hub-connector/assets/brand/`) en lugar del dibujo anterior de nube con rayo. La versión para fondos oscuros (`*-claro.png`: pie de la web, bloques navy, barra azul del panel y del portal, pantalla de acceso) lleva la nube y «Nube» en blanco y la hoja, «Conecta» y la curva en verde claro `#8FD14F` (`--nc-verde-logo-oscuro`), que da 7,8:1 sobre navy y 3,8:1 sobre la barra azul; el verde de marca daba 4,1:1 y 2,0:1. `LogoMark` acepta `variant` (`claro` sobre la barra azul, `color` sobre blanco) y `full`. El plugin agrega `{{asset:nombre}}` a sus plantillas. Favicon en `frontend/apps/*/public/favicon.png` |
| Valores por defecto | Tema de marca (`PublicBrandThemeController`) y apariencia (`AparienciaView`, con el estilo listo «NubeConecta»): primario `#0056B2`, secundario `#052A51`, acento `#377F01`. Correos y contrato con el azul de marca |
| Datos de ejemplo | El identificador interno de la marca principal pasa de `ap` a `nc` en el panel y el portal (prototipos y app React), incluidas las claves de almacenamiento local |
| Prototipo funcional | `prototipo/index.html` abre la landing (`prototipo/web/`, copia de `2-landing` con enlaces al panel), y desde ahí se llega al panel del proveedor y al portal del cliente. `prototipo/recorrido.html` es el mapa de todas las pantallas, incluida la 404 de una web de marca. Registrarse o iniciar sesión en la web lleva al panel con un aviso de bienvenida; el panel abre el portal y el portal vuelve al panel |

No se pudo compilar el frontend en este entorno (sin dependencias instaladas): los archivos TSX cambiados pasan el análisis de sintaxis de TypeScript. Corran `npm run build` antes de fusionar.

## Piezas

| Pieza | Cambio |
| --- | --- |
| Requerimientos | `docs/00` §28: subsección "Soporte de NubeConecta al proveedor"; la solo lectura de una cuenta suspendida exceptúa pedir soporte. `docs/00` §23: subsección "Respuesta automática al recibir un ticket" |
| Esquema | Columna `tickets.tenant_account_id` (FK diferida a `tenant_accounts`) con `CHECK` que exige cliente e índice parcial; columna `users.helpdesk_departments`; valor `unified_date` en `customers.invoice_consolidation` y columnas `customers.billing_anchor_month` y `customers.billing_anchor_day` con `CHECK` |
| API | `/admin/tenancy/my-support-tickets` (listar y abrir), `/{id}` (ver) y `/{id}/messages` (responder): 3 rutas y 4 operaciones; `/admin/customers/{id}/billing-alignment` y su `/preview` (`alignCustomerBillingDate`, `previewCustomerBillingAlignment`, esquemas `BillingAlignment`, `BillingAlignmentInput` y `BillingAlignmentResource`); `Customer` y `CustomerInput` con la fecha única (787 rutas y 1162 operaciones en total); esquemas `TenantSupportTicket`, `TenantSupportTicketInput`, `TenantSupportTicketCollection` y `TenantSupportTicketResource`; `Ticket.tenant_account_id`; `User.helpdesk_departments` y `UserInput.helpdesk_departments` |
| Permisos | `tenancy.tenant_support_ticket.view` y `tenancy.tenant_support_ticket.create` (694 en total), del admin del inquilino |
| Reglas | RN-TEN-017 a RN-TEN-021, RN-HLP-011 a RN-HLP-015, RN-BIL-066 a RN-BIL-069 y RN-DOM-018; RN-DOM-012 admite la renovación sin factura (313 en total); RN-TEN-009 remite a la excepción de soporte; RN-TEN-019 usa la asignación general |
| Ajustes | `tenancy.support.priority_sla_targets` con los tiempos de arriba, `helpdesk.auto_reply.enabled`, `helpdesk.auto_reply.channels`, `helpdesk.assignment.mode`, `helpdesk.assignment.department_by_type`, `helpdesk.critical_alert.enabled`, `helpdesk.critical_alert.extra_recipients`, `helpdesk.critical_alert.channels`, `billing.unified_date.cycles`, `billing.unified_date.charge_alignment`, `billing.unified_date.min_prorated_days` y `domains.covered_renewal_days_before`; `billing.invoice_consolidation` admite `unified_date` (236 en total) |
| Pantallas | P-TEN-06 "Soporte de NubeConecta" (252 en total); P-HLP-01 muestra proveedor y plan y filtra por proveedor en la organización operadora; la respuesta automática se configura en el centro de configuración y su texto en las plantillas de AUT; P-IDN-03 edita los departamentos de soporte de cada usuario; P-CUS-02 elige el modo de facturación y P-CUS-03 alinea a la fecha única |
| Backlog | Historia 517 "Soporte de NubeConecta desde el panel del proveedor" en la épica 485 ; historia 518 "Respuesta automática al recibir un ticket" en la épica 434; historia 519 "Aviso inmediato de ticket crítico" en la épica 270; criterios concretos en la historia 88 "Asignación automática y escalamiento"; historia 520 "Fecha única de facturación anual por cliente" en la épica 55 (la 63 remite a ella); historia 521 "Renovación interna de dominios cubiertos por la fecha comercial" en la épica 48 (76 épicas y 421 historias), también en `backlog/HUB_Jira_Importacion_v1.7.csv` |
| Pruebas del esquema | 5 pruebas nuevas (224 en total) |
| Correcciones | Los totales de `docs/06` (rutas y operaciones por prefijo y total general) estaban en 733 y 1090 desde antes de la v1.6; ahora coinciden con el `openapi.yaml` |

## Dependencias

Las historias 518 (respuesta automática), 519 (aviso de crítico), 88 (asignación), 520 (fecha única) y 521 (renovación interna) no dependen de Tenancy: se pueden programar ya sobre los módulos Support, Billing y Domains que existen. La historia 517 necesita `tenant_accounts`, que hoy no existe en el código (el repositorio usa la Fase 1 de Tenancy). Se programa después de resolver ese conflicto y de las épicas 471 y 479.

Los cambios de la v1.7 siguen en `CAMBIOS-v1.7.md`.
