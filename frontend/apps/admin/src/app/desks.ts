/**
 * Escritorios del panel: qué ve primero cada rol. Solo presentación. Una herramienta aparece
 * únicamente si la persona ya tiene permiso (`allowed`), y ninguna se elimina: las que no están
 * fijadas siguen en «Todas las herramientas».
 */
import type { WorkQueue, Workspace } from '@hub/api';
import { filterParam } from './filterParam';
import { ROUTE_IDS, ROUTE_META, type RouteId } from './routeMeta';
import { NEW } from './useCreateIntent';

/** Para qué sirve cada herramienta, en palabras de quien la usa. */
export const TOOL_HELP: Partial<Record<RouteId, string>> = {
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
};

type QueueKey = keyof WorkQueue;

export interface DeskAction { t: string; s: string; ic: string; r: RouteId; p?: string; /** permiso de la acción */ perm?: string }
export interface DeskTodo { k: QueueKey; one: string; many: string; s: string; cta: string; r: RouteId; p?: string; hot?: boolean }
export interface DeskNumber { k: QueueKey; l: string; r: RouteId; p?: string }
export interface Desk { id: string; name: string; goal: string; actions: DeskAction[]; todo: QueueKey[]; numbers: DeskNumber[] }

/** Todos los pendientes posibles. El servidor solo envía los que la persona puede resolver. */
export const TODO: DeskTodo[] = [
  { k: 'einvoices_rejected', one: 'comprobante rechazado', many: 'comprobantes rechazados', s: 'Hay que corregirlo y reenviarlo a SUNAT', cta: 'Corregir', r: 'facturas', p: filterParam({ fiscal: 'rejected' }), hot: true },
  { k: 'tickets_overdue', one: 'ticket fuera de plazo', many: 'tickets fuera de plazo', s: 'El cliente espera más de lo prometido', cta: 'Atender', r: 'tickets', p: filterParam({ sla: 'breached' }), hot: true },
  { k: 'complaints_due_3d', one: 'reclamo por vencer', many: 'reclamos por vencer', s: 'Quedan 3 días o menos para responder', cta: 'Responder', r: 'reclamos', hot: true },
  { k: 'service_requests_pending', one: 'solicitud de un cliente', many: 'solicitudes de clientes', s: 'Pide cancelar o cambiar de plan', cta: 'Atender', r: 'solicitudes-servicio', hot: true },
  { k: 'web_submissions_new', one: 'solicitud web nueva', many: 'solicitudes web nuevas', s: 'Escribieron desde su página', cta: 'Responder', r: 'solicitudes', p: filterParam({ st: 'received' }), hot: true },
  { k: 'payments_to_validate', one: 'pago por validar', many: 'pagos por validar', s: 'El cliente ya avisó que pagó', cta: 'Validar', r: 'cobranza', p: 'vouchers', hot: true },
  { k: 'alerts_open', one: 'alerta abierta', many: 'alertas abiertas', s: 'Una web o un servidor necesita revisión', cta: 'Revisar', r: 'alertas', hot: true },
  { k: 'leads_followup_due', one: 'seguimiento para hoy', many: 'seguimientos para hoy', s: 'Interesados que esperan su contacto', cta: 'Dar seguimiento', r: 'crm', p: filterParam({ st: 'open' }) },
  { k: 'quotes_expiring_7d', one: 'cotización por vencer', many: 'cotizaciones por vencer', s: 'Vencen en 7 días o menos', cta: 'Ver', r: 'cotizaciones', p: filterParam({ status: 'sent' }) },
  { k: 'tickets_unassigned', one: 'ticket sin responsable', many: 'tickets sin responsable', s: 'Nadie lo está atendiendo', cta: 'Asignar', r: 'tickets', p: filterParam({ unassigned: '1' }) },
  { k: 'domains_expiring_7d', one: 'dominio por vencer', many: 'dominios por vencer', s: 'En 7 días, sin renovación automática', cta: 'Renovar', r: 'dominios', p: filterParam({ d30: '1' }) },
  { k: 'invoices_overdue', one: 'comprobante vencido', many: 'comprobantes vencidos', s: 'Tienen saldo sin pagar', cta: 'Cobrar', r: 'cobranza', p: 'antiguedad' },
  { k: 'einvoices_pending', one: 'comprobante sin respuesta de SUNAT', many: 'comprobantes sin respuesta de SUNAT', s: 'Tiene un plazo corto de envío', cta: 'Ver', r: 'facturas', p: filterParam({ fiscal: 'pending' }) },
  { k: 'contracts_to_approve', one: 'contrato por aprobar', many: 'contratos por aprobar', s: 'Esperan su decisión', cta: 'Revisar', r: 'contratos', p: filterParam({ status: 'in_review' }) },
  { k: 'contracts_unsigned', one: 'contrato sin firmar', many: 'contratos sin firmar', s: 'Ya se envió al cliente', cta: 'Ver', r: 'contratos', p: filterParam({ status: 'sent' }) },
  { k: 'contracts_ending_60d', one: 'contrato por terminar', many: 'contratos por terminar', s: 'Terminan en 60 días o menos', cta: 'Ver', r: 'contratos', p: filterParam({ status: 'signed_active' }) },
  { k: 'privacy_requests_open', one: 'pedido de datos personales', many: 'pedidos de datos personales', s: 'Tienen un plazo legal de respuesta', cta: 'Atender', r: 'privacidad' },
  { k: 'tasks_due', one: 'tarea suya para hoy', many: 'tareas suyas para hoy', s: 'Vencen hoy o ya vencieron', cta: 'Ver', r: 'tareas' },
];

const A = {
  lead: { t: 'Registrar interesado', s: 'Nombre, WhatsApp y qué busca', ic: 'funnel', r: 'crm', p: NEW, perm: 'sales.lead.create' },
  quote: { t: 'Crear cotización', s: 'Elegir plan y enviar', ic: 'receipt', r: 'cotizaciones', p: NEW, perm: 'sales.quote.create' },
  order: { t: 'Vender un plan', s: 'Crear el pedido', ic: 'box', r: 'pedidos', p: NEW, perm: 'orders.order.create' },
  whois: { t: 'Consultar un dominio', s: 'Ver si está libre', ic: 'globe', r: 'whois' },
  client: { t: 'Nuevo cliente', s: 'Empresa o persona', ic: 'users', r: 'clientes', p: NEW, perm: 'customers.customer.create' },
  ticket: { t: 'Nuevo ticket', s: 'Registrar una consulta', ic: 'msg', r: 'tickets', p: NEW, perm: 'helpdesk.ticket.create' },
  next: { t: 'Atender tickets', s: 'Los más urgentes primero', ic: 'clock', r: 'tickets', perm: 'helpdesk.ticket.update' },
  health: { t: 'Ver estado de servicios', s: 'Webs y servidores', ic: 'activity', r: 'monitoreo' },
  restore: { t: 'Restaurar una copia', s: 'Elegir fecha y pedir aprobación', ic: 'refresh', r: 'respaldos' },
  validate: { t: 'Validar pagos', s: 'Revisar vouchers', ic: 'check', r: 'cobranza', p: 'vouchers', perm: 'billing.payment.validate' },
  collect: { t: 'Cobrar lo vencido', s: 'Quién debe y cuánto', ic: 'wallet', r: 'cobranza', p: 'antiguedad' },
  invoice: { t: 'Emitir comprobante', s: 'Factura o boleta', ic: 'file', r: 'facturas', p: NEW, perm: 'billing.invoice.create' },
  settle: { t: 'Conciliar pagos', s: 'Liquidaciones de la pasarela', ic: 'migrate', r: 'conciliacion' },
  contract: { t: 'Preparar contrato', s: 'Desde cero o con sus textos', ic: 'contract', r: 'contratos', p: NEW, perm: 'contracts.contract.create' },
  claim: { t: 'Responder reclamos', s: 'Con vista previa', ic: 'book', r: 'reclamos', perm: 'complaints.complaint.update' },
  privacy: { t: 'Atender datos personales', s: 'Acceso, cambio o eliminación', ic: 'shield', r: 'privacidad', perm: 'complaints.privacy_request.update' },
  kpis: { t: 'Ver cómo va el negocio', s: 'Ventas, cobros y clientes', ic: 'gauge', r: 'kpi' },
  setup: { t: 'Configurar cobranza', s: 'Plazos y avisos', ic: 'sliders', r: 'ajustes' },
  platform: { t: 'Empresas de la plataforma', s: 'Cuentas y suscripciones', ic: 'building', r: 'plataforma' },
  tasks: { t: 'Ver mis tareas', s: 'Lo que tiene asignado', ic: 'tasks', r: 'tareas' },
  docs: { t: 'Descargar comprobantes', s: 'Facturas, boletas y notas', ic: 'download', r: 'facturas' },
} satisfies Record<string, DeskAction>;

const every = TODO.map((t) => t.k);

export const DESKS: Desk[] = [
  { id: 'admin', name: 'Dirección', goal: 'Lo que necesita su decisión hoy.', actions: [A.platform, A.kpis, A.client, A.collect, A.setup], todo: every, numbers: [{ k: 'customers_active', l: 'Clientes activos', r: 'clientes' }, { k: 'tickets_open', l: 'Tickets abiertos', r: 'tickets' }, { k: 'quotes_open', l: 'Cotizaciones abiertas', r: 'cotizaciones', p: filterParam({ status: 'sent' }) }] },
  { id: 'sales', name: 'Ventas', goal: 'Responda rápido y cierre más ventas.', actions: [A.lead, A.quote, A.order, A.whois], todo: ['web_submissions_new', 'leads_followup_due', 'quotes_expiring_7d'], numbers: [{ k: 'leads_open', l: 'Interesados en curso', r: 'crm', p: filterParam({ st: 'open' }) }, { k: 'quotes_open', l: 'Cotizaciones abiertas', r: 'cotizaciones', p: filterParam({ status: 'sent' }) }, { k: 'quotes_accepted_month', l: 'Aceptadas este mes', r: 'cotizaciones', p: filterParam({ status: 'accepted' }) }] },
  { id: 'finance', name: 'Finanzas', goal: 'Cobre a tiempo y emita sin errores.', actions: [A.validate, A.collect, A.invoice, A.settle], todo: ['einvoices_rejected', 'payments_to_validate', 'invoices_overdue', 'einvoices_pending'], numbers: [{ k: 'invoices_issued_month', l: 'Emitidos este mes', r: 'facturas' }, { k: 'einvoices_accepted_month', l: 'Aceptados por SUNAT', r: 'facturas', p: filterParam({ fiscal: 'accepted' }) }] },
  { id: 'support', name: 'Soporte', goal: 'Resuelva dentro del plazo.', actions: [A.next, A.ticket, A.whois, A.health, A.restore], todo: ['service_requests_pending', 'tickets_overdue', 'alerts_open', 'tickets_unassigned', 'domains_expiring_7d', 'tasks_due'], numbers: [{ k: 'tickets_open', l: 'Tickets abiertos', r: 'tickets' }, { k: 'tickets_mine', l: 'Asignados a usted', r: 'tickets' }] },
  { id: 'documentation', name: 'Documentación', goal: 'Contratos en regla y reclamos a tiempo.', actions: [A.contract, A.claim, A.privacy], todo: ['complaints_due_3d', 'privacy_requests_open', 'contracts_unsigned', 'contracts_ending_60d', 'tasks_due'], numbers: [{ k: 'complaints_open', l: 'Reclamos abiertos', r: 'reclamos' }, { k: 'contracts_unsigned', l: 'Contratos sin firmar', r: 'contratos', p: filterParam({ status: 'sent' }) }] },
  { id: 'external_accountant', name: 'Contabilidad', goal: 'Todo listo para cerrar el mes.', actions: [A.docs, A.settle], todo: ['einvoices_rejected', 'einvoices_pending'], numbers: [{ k: 'invoices_issued_month', l: 'Emitidos este mes', r: 'facturas' }, { k: 'einvoices_accepted_month', l: 'Aceptados por SUNAT', r: 'facturas', p: filterParam({ fiscal: 'accepted' }) }] },
  { id: 'temp_technician', name: 'Técnico', goal: 'Termine lo que tiene asignado.', actions: [A.tasks], todo: ['tasks_due', 'tickets_overdue'], numbers: [] },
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
  return mine.length ? mine : [{ id: 'general', name: 'Mi trabajo', goal: 'Lo que tiene pendiente hoy.', actions: [A.lead, A.quote, A.next, A.ticket, A.validate, A.tasks], todo: every, numbers: [] }];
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
