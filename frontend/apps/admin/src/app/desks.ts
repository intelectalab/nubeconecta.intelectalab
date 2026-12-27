/**
 * Escritorios del panel: qué ve primero cada rol. Solo presentación. Una herramienta aparece
 * únicamente si la persona ya tiene permiso (`allowed`), y ninguna se elimina: las que no están
 * fijadas siguen en «Todas las herramientas».
 *
 * i18n: los textos visibles se guardan como CLAVES `desks:...` (resueltas por el prefijo de
 * namespace con cualquier `t`); cada consumidor las traduce en el punto de render. Las claves
 * de cola (`k`), rutas (`r`) y permisos (`perm`) son datos y no se traducen.
 */
import type { WorkQueue, Workspace } from '@hub/api';
import i18n from '../i18n';
import { filterParam } from './filterParam';
import { ROUTE_IDS, ROUTE_META, type RouteId } from './routeMeta';
import { NEW } from './useCreateIntent';

i18n.addResourceBundle('es', 'desks', {
  toolHelp: {
    kpi: 'Metas y resultados del negocio', clientes: 'Ficha con servicios, pagos y tickets', dominios: 'Vencimientos, renovación y DNS', whois: 'Saber si un dominio está libre o quién lo administra',
    pedidos: 'Compras y su activación', servicios: 'Hosting y planes contratados', 'solicitudes-servicio': 'Cancelaciones y cambios de plan que piden', tareas: 'Trabajo asignado y fechas', plataforma: 'Empresas que usan la plataforma',
    crm: 'Interesados y próximos pasos', solicitudes: 'Mensajes de los formularios web', cotizaciones: 'Crear, enviar y dar seguimiento', proyectos: 'Propuestas por fases',
    'biblioteca-condiciones': 'Textos para propuestas', contratos: 'Firmas, vigencia y renovación', catalogo: 'Planes y precios',
    cobranza: 'Quién debe y qué cobrar hoy', facturas: 'Emitir, consultar y descargar', conciliacion: 'Depósitos y liquidaciones', reportes: 'Costos, margen y rentabilidad',
    tickets: 'Consultas y problemas de clientes', macros: 'Respuestas preparadas', reclamos: 'Reclamos y su plazo legal', privacidad: 'Pedidos sobre datos personales', ayuda: 'Artículos para clientes', blog: 'Publicaciones de la web',
    infra: 'Servidores y recursos', monitoreo: 'Estado de webs y servidores', alertas: 'Fallas que requieren atención', proveedores: 'Empresas y cuentas', 'servicios-externos': 'Conexiones con otros sistemas',
    cloud: 'Cuentas y gasto en la nube', correo: 'Buzones y certificados', boveda: 'Accesos guardados con permiso', respaldos: 'Copias y restauraciones',
    wp: 'Conexión con sus páginas web', 'mi-sitio': 'Plantilla y contenido de su web', 'mi-suscripcion': 'Plan y consumo', 'mi-soporte': 'Ayuda de NubeConecta', 'mi-dominios': 'Direcciones de su panel y portal',
    identidad: 'RUC, series y cuentas', migraciones: 'Traer datos de WHMCS u otros', 'ventas-en-linea': 'Qué pueden comprar y hacer sus clientes por su cuenta', ajustes: 'Plazos y avisos', apariencia: 'Logo y colores', 'acceso-portal': 'Ingreso de clientes', plantillas: 'Textos de los avisos',
    seguridad: 'Claves y verificación', roles: 'Quién entra y qué puede hacer', 'tokens-api': 'Claves para integraciones', webhooks: 'Avisos a otros sistemas', actividad: 'Quién hizo qué',
  },
  todo: {
    einvoices_rejected: { one: 'comprobante rechazado', many: 'comprobantes rechazados', s: 'Hay que corregirlo y reenviarlo a SUNAT', cta: 'Corregir' },
    tickets_overdue: { one: 'ticket fuera de plazo', many: 'tickets fuera de plazo', s: 'El cliente espera más de lo prometido', cta: 'Atender' },
    complaints_due_3d: { one: 'reclamo por vencer', many: 'reclamos por vencer', s: 'Quedan 3 días o menos para responder', cta: 'Responder' },
    service_requests_pending: { one: 'solicitud de un cliente', many: 'solicitudes de clientes', s: 'Pide cancelar o cambiar de plan', cta: 'Atender' },
    web_submissions_new: { one: 'solicitud web nueva', many: 'solicitudes web nuevas', s: 'Escribieron desde su página', cta: 'Responder' },
    payments_to_validate: { one: 'pago por validar', many: 'pagos por validar', s: 'El cliente ya avisó que pagó', cta: 'Validar' },
    alerts_open: { one: 'alerta abierta', many: 'alertas abiertas', s: 'Una web o un servidor necesita revisión', cta: 'Revisar' },
    leads_followup_due: { one: 'seguimiento para hoy', many: 'seguimientos para hoy', s: 'Interesados que esperan su contacto', cta: 'Dar seguimiento' },
    quotes_expiring_7d: { one: 'cotización por vencer', many: 'cotizaciones por vencer', s: 'Vencen en 7 días o menos', cta: 'Ver' },
    tickets_unassigned: { one: 'ticket sin responsable', many: 'tickets sin responsable', s: 'Nadie lo está atendiendo', cta: 'Asignar' },
    domains_expiring_7d: { one: 'dominio por vencer', many: 'dominios por vencer', s: 'En 7 días, sin renovación automática', cta: 'Renovar' },
    invoices_overdue: { one: 'comprobante vencido', many: 'comprobantes vencidos', s: 'Tienen saldo sin pagar', cta: 'Cobrar' },
    einvoices_pending: { one: 'comprobante sin respuesta de SUNAT', many: 'comprobantes sin respuesta de SUNAT', s: 'Tiene un plazo corto de envío', cta: 'Ver' },
    contracts_to_approve: { one: 'contrato por aprobar', many: 'contratos por aprobar', s: 'Esperan su decisión', cta: 'Revisar' },
    contracts_unsigned: { one: 'contrato sin firmar', many: 'contratos sin firmar', s: 'Ya se envió al cliente', cta: 'Ver' },
    contracts_ending_60d: { one: 'contrato por terminar', many: 'contratos por terminar', s: 'Terminan en 60 días o menos', cta: 'Ver' },
    privacy_requests_open: { one: 'pedido de datos personales', many: 'pedidos de datos personales', s: 'Tienen un plazo legal de respuesta', cta: 'Atender' },
    tasks_due: { one: 'tarea suya para hoy', many: 'tareas suyas para hoy', s: 'Vencen hoy o ya vencieron', cta: 'Ver' },
  },
  action: {
    lead: { t: 'Registrar interesado', s: 'Nombre, WhatsApp y qué busca' },
    quote: { t: 'Crear cotización', s: 'Elegir plan y enviar' },
    order: { t: 'Vender un plan', s: 'Crear el pedido' },
    whois: { t: 'Consultar un dominio', s: 'Ver si está libre' },
    client: { t: 'Nuevo cliente', s: 'Empresa o persona' },
    ticket: { t: 'Nuevo ticket', s: 'Registrar una consulta' },
    next: { t: 'Atender tickets', s: 'Los más urgentes primero' },
    health: { t: 'Ver estado de servicios', s: 'Webs y servidores' },
    restore: { t: 'Restaurar una copia', s: 'Elegir fecha y pedir aprobación' },
    validate: { t: 'Validar pagos', s: 'Revisar vouchers' },
    collect: { t: 'Cobrar lo vencido', s: 'Quién debe y cuánto' },
    invoice: { t: 'Emitir comprobante', s: 'Factura o boleta' },
    settle: { t: 'Conciliar pagos', s: 'Liquidaciones de la pasarela' },
    contract: { t: 'Preparar contrato', s: 'Desde cero o con sus textos' },
    claim: { t: 'Responder reclamos', s: 'Con vista previa' },
    privacy: { t: 'Atender datos personales', s: 'Acceso, cambio o eliminación' },
    kpis: { t: 'Ver cómo va el negocio', s: 'Ventas, cobros y clientes' },
    setup: { t: 'Configurar cobranza', s: 'Plazos y avisos' },
    platform: { t: 'Empresas de la plataforma', s: 'Cuentas y suscripciones' },
    tasks: { t: 'Ver mis tareas', s: 'Lo que tiene asignado' },
    docs: { t: 'Descargar comprobantes', s: 'Facturas, boletas y notas' },
  },
  desk: {
    admin: { name: 'Dirección', goal: 'Lo que necesita su decisión hoy.' },
    sales: { name: 'Ventas', goal: 'Responda rápido y cierre más ventas.' },
    finance: { name: 'Finanzas', goal: 'Cobre a tiempo y emita sin errores.' },
    support: { name: 'Soporte', goal: 'Resuelva dentro del plazo.' },
    documentation: { name: 'Documentación', goal: 'Contratos en regla y reclamos a tiempo.' },
    external_accountant: { name: 'Contabilidad', goal: 'Todo listo para cerrar el mes.' },
    temp_technician: { name: 'Técnico', goal: 'Termine lo que tiene asignado.' },
    general: { name: 'Mi trabajo', goal: 'Lo que tiene pendiente hoy.' },
  },
  num: {
    customers_active: 'Clientes activos', tickets_open: 'Tickets abiertos', quotes_open: 'Cotizaciones abiertas',
    leads_open: 'Interesados en curso', quotes_accepted_month: 'Aceptadas este mes', invoices_issued_month: 'Emitidos este mes',
    einvoices_accepted_month: 'Aceptados por SUNAT', tickets_mine: 'Asignados a usted', complaints_open: 'Reclamos abiertos',
    contracts_unsigned: 'Contratos sin firmar',
  },
}, true, true);
i18n.addResourceBundle('en', 'desks', {
  toolHelp: {
    kpi: 'Business goals and results', clientes: 'Profile with services, payments and tickets', dominios: 'Expirations, renewal and DNS', whois: 'See if a domain is available or who manages it',
    pedidos: 'Purchases and their activation', servicios: 'Hosting and contracted plans', 'solicitudes-servicio': 'Cancellations and plan changes customers request', tareas: 'Assigned work and due dates', plataforma: 'Companies using the platform',
    crm: 'Leads and next steps', solicitudes: 'Messages from web forms', cotizaciones: 'Create, send and follow up', proyectos: 'Phased proposals',
    'biblioteca-condiciones': 'Text snippets for proposals', contratos: 'Signatures, term and renewal', catalogo: 'Plans and pricing',
    cobranza: 'Who owes and what to collect today', facturas: 'Issue, view and download', conciliacion: 'Deposits and settlements', reportes: 'Costs, margin and profitability',
    tickets: 'Customer questions and issues', macros: 'Prepared replies', reclamos: 'Complaints and their legal deadline', privacidad: 'Personal data requests', ayuda: 'Articles for customers', blog: 'Website posts',
    infra: 'Servers and resources', monitoreo: 'Status of sites and servers', alertas: 'Failures needing attention', proveedores: 'Companies and accounts', 'servicios-externos': 'Connections with other systems',
    cloud: 'Cloud accounts and spend', correo: 'Mailboxes and certificates', boveda: 'Stored credentials with permission', respaldos: 'Backups and restores',
    wp: 'Connection with their websites', 'mi-sitio': 'Template and content of their site', 'mi-suscripcion': 'Plan and usage', 'mi-soporte': 'NubeConecta support', 'mi-dominios': 'Addresses of their panel and portal',
    identidad: 'RUC, series and accounts', migraciones: 'Import data from WHMCS or others', 'ventas-en-linea': 'What customers can buy and do on their own', ajustes: 'Deadlines and notices', apariencia: 'Logo and colors', 'acceso-portal': 'Customer sign-in', plantillas: 'Notice texts',
    seguridad: 'Passwords and verification', roles: 'Who signs in and what they can do', 'tokens-api': 'Keys for integrations', webhooks: 'Notifications to other systems', actividad: 'Who did what',
  },
  todo: {
    einvoices_rejected: { one: 'rejected invoice', many: 'rejected invoices', s: 'Fix it and resend to SUNAT', cta: 'Fix' },
    tickets_overdue: { one: 'overdue ticket', many: 'overdue tickets', s: 'The customer has waited longer than promised', cta: 'Handle' },
    complaints_due_3d: { one: 'complaint nearing deadline', many: 'complaints nearing deadline', s: '3 days or less left to reply', cta: 'Reply' },
    service_requests_pending: { one: 'customer request', many: 'customer requests', s: 'Asks to cancel or change plan', cta: 'Handle' },
    web_submissions_new: { one: 'new web request', many: 'new web requests', s: 'Someone wrote from your site', cta: 'Reply' },
    payments_to_validate: { one: 'payment to validate', many: 'payments to validate', s: 'The customer reported they paid', cta: 'Validate' },
    alerts_open: { one: 'open alert', many: 'open alerts', s: 'A site or server needs review', cta: 'Review' },
    leads_followup_due: { one: 'follow-up for today', many: 'follow-ups for today', s: 'Leads waiting to hear from you', cta: 'Follow up' },
    quotes_expiring_7d: { one: 'quote expiring soon', many: 'quotes expiring soon', s: 'Expire in 7 days or less', cta: 'View' },
    tickets_unassigned: { one: 'unassigned ticket', many: 'unassigned tickets', s: 'No one is handling it', cta: 'Assign' },
    domains_expiring_7d: { one: 'domain expiring soon', many: 'domains expiring soon', s: 'In 7 days, without auto-renewal', cta: 'Renew' },
    invoices_overdue: { one: 'overdue invoice', many: 'overdue invoices', s: 'They have an unpaid balance', cta: 'Collect' },
    einvoices_pending: { one: 'invoice awaiting SUNAT', many: 'invoices awaiting SUNAT', s: 'There is a short window to send it', cta: 'View' },
    contracts_to_approve: { one: 'contract to approve', many: 'contracts to approve', s: 'Awaiting your decision', cta: 'Review' },
    contracts_unsigned: { one: 'unsigned contract', many: 'unsigned contracts', s: 'Already sent to the customer', cta: 'View' },
    contracts_ending_60d: { one: 'contract ending soon', many: 'contracts ending soon', s: 'End in 60 days or less', cta: 'View' },
    privacy_requests_open: { one: 'personal data request', many: 'personal data requests', s: 'They have a legal response deadline', cta: 'Handle' },
    tasks_due: { one: 'task of yours for today', many: 'tasks of yours for today', s: 'Due today or overdue', cta: 'View' },
  },
  action: {
    lead: { t: 'Register lead', s: 'Name, WhatsApp and what they need' },
    quote: { t: 'Create quote', s: 'Pick a plan and send' },
    order: { t: 'Sell a plan', s: 'Create the order' },
    whois: { t: 'Check a domain', s: 'See if it is available' },
    client: { t: 'New customer', s: 'Company or individual' },
    ticket: { t: 'New ticket', s: 'Log a request' },
    next: { t: 'Handle tickets', s: 'Most urgent first' },
    health: { t: 'View service status', s: 'Sites and servers' },
    restore: { t: 'Restore a backup', s: 'Pick a date and request approval' },
    validate: { t: 'Validate payments', s: 'Review vouchers' },
    collect: { t: 'Collect overdue', s: 'Who owes and how much' },
    invoice: { t: 'Issue invoice', s: 'Invoice or receipt' },
    settle: { t: 'Reconcile payments', s: 'Gateway settlements' },
    contract: { t: 'Prepare contract', s: 'From scratch or with your snippets' },
    claim: { t: 'Reply to complaints', s: 'With preview' },
    privacy: { t: 'Handle personal data', s: 'Access, change or deletion' },
    kpis: { t: 'See how the business is doing', s: 'Sales, collections and customers' },
    setup: { t: 'Configure collections', s: 'Deadlines and notices' },
    platform: { t: 'Platform companies', s: 'Accounts and subscriptions' },
    tasks: { t: 'View my tasks', s: 'What is assigned to you' },
    docs: { t: 'Download invoices', s: 'Invoices, receipts and notes' },
  },
  desk: {
    admin: { name: 'Management', goal: 'What needs your decision today.' },
    sales: { name: 'Sales', goal: 'Respond fast and close more sales.' },
    finance: { name: 'Finance', goal: 'Collect on time and bill without errors.' },
    support: { name: 'Support', goal: 'Resolve within the deadline.' },
    documentation: { name: 'Documentation', goal: 'Contracts in order and complaints on time.' },
    external_accountant: { name: 'Accounting', goal: 'Everything ready to close the month.' },
    temp_technician: { name: 'Technician', goal: 'Finish what is assigned to you.' },
    general: { name: 'My work', goal: 'What you have pending today.' },
  },
  num: {
    customers_active: 'Active customers', tickets_open: 'Open tickets', quotes_open: 'Open quotes',
    leads_open: 'Leads in progress', quotes_accepted_month: 'Accepted this month', invoices_issued_month: 'Issued this month',
    einvoices_accepted_month: 'Accepted by SUNAT', tickets_mine: 'Assigned to you', complaints_open: 'Open complaints',
    contracts_unsigned: 'Unsigned contracts',
  },
}, true, true);

/** Para qué sirve cada herramienta (texto traducido, o undefined si no tiene). */
export const toolHelp = (r: RouteId): string | undefined => (i18n.exists(`desks:toolHelp.${r}`) ? i18n.t(`desks:toolHelp.${r}`) : undefined);

type QueueKey = keyof WorkQueue;

export interface DeskAction { t: string; s: string; ic: string; r: RouteId; p?: string; /** permiso de la acción */ perm?: string }
export interface DeskTodo { k: QueueKey; one: string; many: string; s: string; cta: string; r: RouteId; p?: string; hot?: boolean }
export interface DeskNumber { k: QueueKey; l: string; r: RouteId; p?: string }
export interface Desk { id: string; name: string; goal: string; actions: DeskAction[]; todo: QueueKey[]; numbers: DeskNumber[] }

/** Todos los pendientes posibles. El servidor solo envía los que la persona puede resolver. Los textos son claves `desks:todo.*`. */
export const TODO: DeskTodo[] = [
  { k: 'einvoices_rejected', one: 'desks:todo.einvoices_rejected.one', many: 'desks:todo.einvoices_rejected.many', s: 'desks:todo.einvoices_rejected.s', cta: 'desks:todo.einvoices_rejected.cta', r: 'facturas', p: filterParam({ fiscal: 'rejected' }), hot: true },
  { k: 'tickets_overdue', one: 'desks:todo.tickets_overdue.one', many: 'desks:todo.tickets_overdue.many', s: 'desks:todo.tickets_overdue.s', cta: 'desks:todo.tickets_overdue.cta', r: 'tickets', p: filterParam({ sla: 'breached' }), hot: true },
  { k: 'complaints_due_3d', one: 'desks:todo.complaints_due_3d.one', many: 'desks:todo.complaints_due_3d.many', s: 'desks:todo.complaints_due_3d.s', cta: 'desks:todo.complaints_due_3d.cta', r: 'reclamos', hot: true },
  { k: 'service_requests_pending', one: 'desks:todo.service_requests_pending.one', many: 'desks:todo.service_requests_pending.many', s: 'desks:todo.service_requests_pending.s', cta: 'desks:todo.service_requests_pending.cta', r: 'solicitudes-servicio', hot: true },
  { k: 'web_submissions_new', one: 'desks:todo.web_submissions_new.one', many: 'desks:todo.web_submissions_new.many', s: 'desks:todo.web_submissions_new.s', cta: 'desks:todo.web_submissions_new.cta', r: 'solicitudes', p: filterParam({ st: 'received' }), hot: true },
  { k: 'payments_to_validate', one: 'desks:todo.payments_to_validate.one', many: 'desks:todo.payments_to_validate.many', s: 'desks:todo.payments_to_validate.s', cta: 'desks:todo.payments_to_validate.cta', r: 'cobranza', p: 'vouchers', hot: true },
  { k: 'alerts_open', one: 'desks:todo.alerts_open.one', many: 'desks:todo.alerts_open.many', s: 'desks:todo.alerts_open.s', cta: 'desks:todo.alerts_open.cta', r: 'alertas', hot: true },
  { k: 'leads_followup_due', one: 'desks:todo.leads_followup_due.one', many: 'desks:todo.leads_followup_due.many', s: 'desks:todo.leads_followup_due.s', cta: 'desks:todo.leads_followup_due.cta', r: 'crm', p: filterParam({ st: 'open' }) },
  { k: 'quotes_expiring_7d', one: 'desks:todo.quotes_expiring_7d.one', many: 'desks:todo.quotes_expiring_7d.many', s: 'desks:todo.quotes_expiring_7d.s', cta: 'desks:todo.quotes_expiring_7d.cta', r: 'cotizaciones', p: filterParam({ status: 'sent' }) },
  { k: 'tickets_unassigned', one: 'desks:todo.tickets_unassigned.one', many: 'desks:todo.tickets_unassigned.many', s: 'desks:todo.tickets_unassigned.s', cta: 'desks:todo.tickets_unassigned.cta', r: 'tickets', p: filterParam({ unassigned: '1' }) },
  { k: 'domains_expiring_7d', one: 'desks:todo.domains_expiring_7d.one', many: 'desks:todo.domains_expiring_7d.many', s: 'desks:todo.domains_expiring_7d.s', cta: 'desks:todo.domains_expiring_7d.cta', r: 'dominios', p: filterParam({ d30: '1' }) },
  { k: 'invoices_overdue', one: 'desks:todo.invoices_overdue.one', many: 'desks:todo.invoices_overdue.many', s: 'desks:todo.invoices_overdue.s', cta: 'desks:todo.invoices_overdue.cta', r: 'cobranza', p: 'antiguedad' },
  { k: 'einvoices_pending', one: 'desks:todo.einvoices_pending.one', many: 'desks:todo.einvoices_pending.many', s: 'desks:todo.einvoices_pending.s', cta: 'desks:todo.einvoices_pending.cta', r: 'facturas', p: filterParam({ fiscal: 'pending' }) },
  { k: 'contracts_to_approve', one: 'desks:todo.contracts_to_approve.one', many: 'desks:todo.contracts_to_approve.many', s: 'desks:todo.contracts_to_approve.s', cta: 'desks:todo.contracts_to_approve.cta', r: 'contratos', p: filterParam({ status: 'in_review' }) },
  { k: 'contracts_unsigned', one: 'desks:todo.contracts_unsigned.one', many: 'desks:todo.contracts_unsigned.many', s: 'desks:todo.contracts_unsigned.s', cta: 'desks:todo.contracts_unsigned.cta', r: 'contratos', p: filterParam({ status: 'sent' }) },
  { k: 'contracts_ending_60d', one: 'desks:todo.contracts_ending_60d.one', many: 'desks:todo.contracts_ending_60d.many', s: 'desks:todo.contracts_ending_60d.s', cta: 'desks:todo.contracts_ending_60d.cta', r: 'contratos', p: filterParam({ status: 'signed_active' }) },
  { k: 'privacy_requests_open', one: 'desks:todo.privacy_requests_open.one', many: 'desks:todo.privacy_requests_open.many', s: 'desks:todo.privacy_requests_open.s', cta: 'desks:todo.privacy_requests_open.cta', r: 'privacidad' },
  { k: 'tasks_due', one: 'desks:todo.tasks_due.one', many: 'desks:todo.tasks_due.many', s: 'desks:todo.tasks_due.s', cta: 'desks:todo.tasks_due.cta', r: 'tareas' },
];

const A = {
  lead: { t: 'desks:action.lead.t', s: 'desks:action.lead.s', ic: 'funnel', r: 'crm', p: NEW, perm: 'sales.lead.create' },
  quote: { t: 'desks:action.quote.t', s: 'desks:action.quote.s', ic: 'receipt', r: 'cotizaciones', p: NEW, perm: 'sales.quote.create' },
  order: { t: 'desks:action.order.t', s: 'desks:action.order.s', ic: 'box', r: 'pedidos', p: NEW, perm: 'orders.order.create' },
  whois: { t: 'desks:action.whois.t', s: 'desks:action.whois.s', ic: 'globe', r: 'whois' },
  client: { t: 'desks:action.client.t', s: 'desks:action.client.s', ic: 'users', r: 'clientes', p: NEW, perm: 'customers.customer.create' },
  ticket: { t: 'desks:action.ticket.t', s: 'desks:action.ticket.s', ic: 'msg', r: 'tickets', p: NEW, perm: 'helpdesk.ticket.create' },
  next: { t: 'desks:action.next.t', s: 'desks:action.next.s', ic: 'clock', r: 'tickets', perm: 'helpdesk.ticket.update' },
  health: { t: 'desks:action.health.t', s: 'desks:action.health.s', ic: 'activity', r: 'monitoreo' },
  restore: { t: 'desks:action.restore.t', s: 'desks:action.restore.s', ic: 'refresh', r: 'respaldos' },
  validate: { t: 'desks:action.validate.t', s: 'desks:action.validate.s', ic: 'check', r: 'cobranza', p: 'vouchers', perm: 'billing.payment.validate' },
  collect: { t: 'desks:action.collect.t', s: 'desks:action.collect.s', ic: 'wallet', r: 'cobranza', p: 'antiguedad' },
  invoice: { t: 'desks:action.invoice.t', s: 'desks:action.invoice.s', ic: 'file', r: 'facturas', p: NEW, perm: 'billing.invoice.create' },
  settle: { t: 'desks:action.settle.t', s: 'desks:action.settle.s', ic: 'migrate', r: 'conciliacion' },
  contract: { t: 'desks:action.contract.t', s: 'desks:action.contract.s', ic: 'contract', r: 'contratos', p: NEW, perm: 'contracts.contract.create' },
  claim: { t: 'desks:action.claim.t', s: 'desks:action.claim.s', ic: 'book', r: 'reclamos', perm: 'complaints.complaint.update' },
  privacy: { t: 'desks:action.privacy.t', s: 'desks:action.privacy.s', ic: 'shield', r: 'privacidad', perm: 'complaints.privacy_request.update' },
  kpis: { t: 'desks:action.kpis.t', s: 'desks:action.kpis.s', ic: 'gauge', r: 'kpi' },
  setup: { t: 'desks:action.setup.t', s: 'desks:action.setup.s', ic: 'sliders', r: 'ajustes' },
  platform: { t: 'desks:action.platform.t', s: 'desks:action.platform.s', ic: 'building', r: 'plataforma' },
  tasks: { t: 'desks:action.tasks.t', s: 'desks:action.tasks.s', ic: 'tasks', r: 'tareas' },
  docs: { t: 'desks:action.docs.t', s: 'desks:action.docs.s', ic: 'download', r: 'facturas' },
} satisfies Record<string, DeskAction>;

const every = TODO.map((t) => t.k);

export const DESKS: Desk[] = [
  { id: 'admin', name: 'desks:desk.admin.name', goal: 'desks:desk.admin.goal', actions: [A.platform, A.kpis, A.client, A.collect, A.setup], todo: every, numbers: [{ k: 'customers_active', l: 'desks:num.customers_active', r: 'clientes' }, { k: 'tickets_open', l: 'desks:num.tickets_open', r: 'tickets' }, { k: 'quotes_open', l: 'desks:num.quotes_open', r: 'cotizaciones', p: filterParam({ status: 'sent' }) }] },
  { id: 'sales', name: 'desks:desk.sales.name', goal: 'desks:desk.sales.goal', actions: [A.lead, A.quote, A.order, A.whois], todo: ['web_submissions_new', 'leads_followup_due', 'quotes_expiring_7d'], numbers: [{ k: 'leads_open', l: 'desks:num.leads_open', r: 'crm', p: filterParam({ st: 'open' }) }, { k: 'quotes_open', l: 'desks:num.quotes_open', r: 'cotizaciones', p: filterParam({ status: 'sent' }) }, { k: 'quotes_accepted_month', l: 'desks:num.quotes_accepted_month', r: 'cotizaciones', p: filterParam({ status: 'accepted' }) }] },
  { id: 'finance', name: 'desks:desk.finance.name', goal: 'desks:desk.finance.goal', actions: [A.validate, A.collect, A.invoice, A.settle], todo: ['einvoices_rejected', 'payments_to_validate', 'invoices_overdue', 'einvoices_pending'], numbers: [{ k: 'invoices_issued_month', l: 'desks:num.invoices_issued_month', r: 'facturas' }, { k: 'einvoices_accepted_month', l: 'desks:num.einvoices_accepted_month', r: 'facturas', p: filterParam({ fiscal: 'accepted' }) }] },
  { id: 'support', name: 'desks:desk.support.name', goal: 'desks:desk.support.goal', actions: [A.next, A.ticket, A.whois, A.health, A.restore], todo: ['service_requests_pending', 'tickets_overdue', 'alerts_open', 'tickets_unassigned', 'domains_expiring_7d', 'tasks_due'], numbers: [{ k: 'tickets_open', l: 'desks:num.tickets_open', r: 'tickets' }, { k: 'tickets_mine', l: 'desks:num.tickets_mine', r: 'tickets' }] },
  { id: 'documentation', name: 'desks:desk.documentation.name', goal: 'desks:desk.documentation.goal', actions: [A.contract, A.claim, A.privacy], todo: ['complaints_due_3d', 'privacy_requests_open', 'contracts_unsigned', 'contracts_ending_60d', 'tasks_due'], numbers: [{ k: 'complaints_open', l: 'desks:num.complaints_open', r: 'reclamos' }, { k: 'contracts_unsigned', l: 'desks:num.contracts_unsigned', r: 'contratos', p: filterParam({ status: 'sent' }) }] },
  { id: 'external_accountant', name: 'desks:desk.external_accountant.name', goal: 'desks:desk.external_accountant.goal', actions: [A.docs, A.settle], todo: ['einvoices_rejected', 'einvoices_pending'], numbers: [{ k: 'invoices_issued_month', l: 'desks:num.invoices_issued_month', r: 'facturas' }, { k: 'einvoices_accepted_month', l: 'desks:num.einvoices_accepted_month', r: 'facturas', p: filterParam({ fiscal: 'accepted' }) }] },
  { id: 'temp_technician', name: 'desks:desk.temp_technician.name', goal: 'desks:desk.temp_technician.goal', actions: [A.tasks], todo: ['tasks_due', 'tickets_overdue'], numbers: [] },
];

const FALLBACK: RouteId[] = ['clientes', 'tickets', 'tareas', 'servicios', 'facturas', 'crm'];
const ALIAS: Record<string, string> = { superadmin: 'admin' };

/** Herramientas que la persona puede abrir (sin Inicio ni pantallas de detalle). */
export const toolsFor = (allowed: (r: RouteId) => boolean): RouteId[] => ROUTE_IDS.filter((r) => r !== 'inicio' && r !== 'herramientas' && !ROUTE_META[r].hidden && allowed(r));

/** Escritorios disponibles: los de sus roles; Dirección puede ver cualquiera. */
export function desksFor(roleCodes: string[], demo = false): Desk[] {
  const codes = roleCodes.map((c) => ALIAS[c] ?? c);
  if (demo || codes.includes('admin')) return DESKS;
  const mine = DESKS.filter((d) => codes.includes(d.id));
  // Rol personalizado: un escritorio neutro con lo que sí puede usar.
  return mine.length ? mine : [{ id: 'general', name: 'desks:desk.general.name', goal: 'desks:desk.general.goal', actions: [A.lead, A.quote, A.next, A.ticket, A.validate, A.tasks], todo: every, numbers: [] }];
}

/** Lo fijado por la persona; si no fijó nada, el punto de partida de su rol; siempre dentro de sus permisos. */
export function pinsFor(desk: Desk, ws: Workspace | null, allowed: (r: RouteId) => boolean): RouteId[] {
  const tools = new Set(toolsFor(allowed));
  const own = ws?.pins?.[desk.id];
  const list = own ?? ws?.defaults?.[desk.id] ?? FALLBACK;
  return list.filter((r): r is RouteId => tools.has(r as RouteId));
}

/** Contadores del menú, tomados de los mismos pendientes. */
export function countsFrom(q: WorkQueue | null): Partial<Record<RouteId, [number, boolean]>> {
  const out: Partial<Record<RouteId, [number, boolean]>> = {};
  for (const t of TODO) {
    const n = q?.[t.k] ?? 0;
    // El primer pendiente de cada pantalla manda: están en orden de urgencia y no se suman (se repetirían).
    if (n > 0 && !out[t.r]) out[t.r] = [n, !!t.hot];
  }
  return out;
}
