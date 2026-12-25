/**
 * Metadatos de rutas (equivalente a ROUTES y GROUPS del prototipo, l.1314-1344
 * y l.3516). Sin componentes para evitar dependencias circulares: el registro
 * con componentes está en ./routes.tsx.
 */
export type RouteId =
  | 'inicio' | 'herramientas' | 'whois' | 'kpi' | 'kpid' | 'clientes' | 'cliente' | 'dominios' | 'pedidos' | 'servicios' | 'solicitudes-servicio' | 'tareas'
  | 'crm' | 'solicitudes' | 'cotizaciones' | 'proyectos' | 'biblioteca-condiciones' | 'contratos' | 'catalogo'
  | 'cobranza' | 'facturas' | 'conciliacion' | 'reportes'
  | 'tickets' | 'macros' | 'reclamos' | 'privacidad' | 'ayuda' | 'blog'
  | 'infra' | 'monitoreo' | 'alertas' | 'proveedores' | 'servicios-externos' | 'cloud' | 'correo' | 'boveda' | 'respaldos'
  | 'wp' | 'mi-sitio'
  | 'plataforma' | 'tenant' | 'mi-suscripcion' | 'mi-soporte' | 'mi-dominios'
  | 'identidad' | 'migraciones' | 'ajustes' | 'ventas-en-linea' | 'apariencia' | 'acceso-portal' | 'plantillas' | 'seguridad' | 'roles' | 'tokens-api' | 'webhooks' | 'actividad';

export type GroupName = 'Operación' | 'Comercial' | 'Finanzas' | 'Soporte' | 'Infraestructura' | 'Web' | 'Plataforma' | 'Configuración';

export interface RouteMeta {
  /** Título (menú, documento y cabecera) */
  t: string;
  /** Grupo del menú */
  g: GroupName;
  /** id de icono del prototipo (ver components/Icon) */
  ic: string;
  /** Ruta padre (se marca activa en el menú) */
  parent?: RouteId;
  /** No aparece en el menú ni en la paleta */
  hidden?: boolean;
}

export const GROUPS: GroupName[] = ['Operación', 'Comercial', 'Finanzas', 'Soporte', 'Infraestructura', 'Web', 'Plataforma', 'Configuración'];

export const ROUTE_META: Record<RouteId, RouteMeta> = {
  inicio: { t: 'Inicio', g: 'Operación', ic: 'home' },
  herramientas: { t: 'Todas las herramientas', g: 'Operación', ic: 'layers', hidden: true },
  kpi: { t: 'Panel de indicadores', g: 'Operación', ic: 'gauge' },
  kpid: { t: 'Detalle de indicador', g: 'Operación', ic: 'gauge', parent: 'kpi', hidden: true },
  clientes: { t: 'Clientes', g: 'Operación', ic: 'users' },
  cliente: { t: 'Ficha del cliente', g: 'Operación', ic: 'user', parent: 'clientes', hidden: true },
  dominios: { t: 'Dominios', g: 'Operación', ic: 'globe' },
  whois: { t: 'WHOIS de dominios', g: 'Operación', ic: 'search' },
  pedidos: { t: 'Pedidos', g: 'Operación', ic: 'box' },
  servicios: { t: 'Servicios', g: 'Operación', ic: 'layers' },
  'solicitudes-servicio': { t: 'Solicitudes de clientes', g: 'Operación', ic: 'inbox' },
  tareas: { t: 'Tareas', g: 'Operación', ic: 'tasks' },
  crm: { t: 'Embudo de ventas', g: 'Comercial', ic: 'funnel' },
  solicitudes: { t: 'Solicitudes web', g: 'Comercial', ic: 'inbox' },
  cotizaciones: { t: 'Cotizaciones', g: 'Comercial', ic: 'receipt' },
  proyectos: { t: 'Proyectos a medida', g: 'Comercial', ic: 'layers' },
  'biblioteca-condiciones': { t: 'Biblioteca de condiciones', g: 'Comercial', ic: 'contract' },
  contratos: { t: 'Contratos', g: 'Comercial', ic: 'contract' },
  catalogo: { t: 'Catálogo de productos', g: 'Comercial', ic: 'tag' },
  cobranza: { t: 'Bandeja de cobranza', g: 'Finanzas', ic: 'wallet' },
  facturas: { t: 'Facturas y pagos', g: 'Finanzas', ic: 'file' },
  conciliacion: { t: 'Conciliación de pagos', g: 'Finanzas', ic: 'check' },
  reportes: { t: 'Finanzas', g: 'Finanzas', ic: 'chart' },
  tickets: { t: 'Tickets', g: 'Soporte', ic: 'msg' },
  macros: { t: 'Macros de respuesta', g: 'Soporte', ic: 'msg' },
  reclamos: { t: 'Libro de Reclamaciones', g: 'Soporte', ic: 'book' },
  privacidad: { t: 'Datos personales (ARCO)', g: 'Soporte', ic: 'shield' },
  ayuda: { t: 'Centro de ayuda', g: 'Soporte', ic: 'info' },
  blog: { t: 'Blog', g: 'Soporte', ic: 'edit' },
  infra: { t: 'Inventario', g: 'Infraestructura', ic: 'server' },
  monitoreo: { t: 'Monitoreo', g: 'Infraestructura', ic: 'activity' },
  alertas: { t: 'Alertas', g: 'Infraestructura', ic: 'bell' },
  proveedores: { t: 'Proveedores', g: 'Infraestructura', ic: 'building' },
  'servicios-externos': { t: 'Servicios externos', g: 'Infraestructura', ic: 'link', parent: 'proveedores', hidden: true },
  cloud: { t: 'Nube', g: 'Infraestructura', ic: 'cloud' },
  correo: { t: 'Correo y SSL', g: 'Infraestructura', ic: 'mail' },
  boveda: { t: 'Bóveda', g: 'Infraestructura', ic: 'key' },
  respaldos: { t: 'Respaldos', g: 'Infraestructura', ic: 'restore' },
  wp: { t: 'Tu web', g: 'Web', ic: 'browser' },
  'mi-sitio': { t: 'Mi sitio', g: 'Web', ic: 'globe' },
  plataforma: { t: 'Cuentas de la plataforma', g: 'Operación', ic: 'building' },
  tenant: { t: 'Ficha de la cuenta', g: 'Operación', ic: 'building', parent: 'plataforma', hidden: true },
  'mi-suscripcion': { t: 'Mi suscripción', g: 'Plataforma', ic: 'wallet' },
  'mi-soporte': { t: 'Soporte NubeConecta', g: 'Plataforma', ic: 'msg' },
  'mi-dominios': { t: 'Mis dominios', g: 'Plataforma', ic: 'globe' },
  identidad: { t: 'Datos fiscales y de cobro', g: 'Configuración', ic: 'building' },
  migraciones: { t: 'Migración desde otros sistemas', g: 'Configuración', ic: 'file' },
  'ventas-en-linea': { t: 'Ventas en línea', g: 'Configuración', ic: 'tag' },
  ajustes: { t: 'Cobranza y tiempos de respuesta', g: 'Configuración', ic: 'sliders' },
  apariencia: { t: 'Apariencia', g: 'Configuración', ic: 'palette' },
  'acceso-portal': { t: 'Acceso del portal', g: 'Configuración', ic: 'lock' },
  plantillas: { t: 'Plantillas de correo', g: 'Configuración', ic: 'mail' },
  seguridad: { t: 'Seguridad', g: 'Configuración', ic: 'lock' },
  roles: { t: 'Usuarios y roles', g: 'Configuración', ic: 'users' },
  'tokens-api': { t: 'Tokens de API', g: 'Configuración', ic: 'key' },
  webhooks: { t: 'Webhooks salientes', g: 'Configuración', ic: 'activity' },
  actividad: { t: 'Actividad del sistema', g: 'Configuración', ic: 'activity' },
};

export const ROUTE_IDS = Object.keys(ROUTE_META) as RouteId[];
export const isRouteId = (r: string): r is RouteId => Object.prototype.hasOwnProperty.call(ROUTE_META, r);

/**
 * Permiso de vista (x-permission del backend) que exige cada ruta para salir en el
 * menú y en el buscador, y para poder navegar a ella. Es solo ocultamiento: el
 * backend aplica el permiso en cada acción (policy) y el aislamiento por
 * organización por debajo (CLAUDE.md regla 4). La ruta sin permiso propio (Inicio)
 * es común a todo el personal; las rutas del inquilino (Mi suscripción, etc.) exigen
 * su permiso Y además se filtran por tipo de organización (abajo). Los códigos salen de
 * database/seeds/permissions.json; el seeder los expande desde los comodines del
 * rol, así que la comprobación es por igualdad exacta contra /me.permissions.
 */
export const ROUTE_PERM: Partial<Record<RouteId, string | string[]>> = {
  // Una lista significa «basta con uno»: Soporte consulta por dominios y Ventas por el catálogo.
  whois: ['domains.whois_lookup.view', 'catalog.domain_extension.view'],
  kpi: 'dashboard.kpi.view',
  clientes: 'customers.customer.view',
  cliente: 'customers.customer.view',
  kpid: 'dashboard.kpi.view',
  dominios: 'domains.domain.view',
  pedidos: 'orders.order.view',
  servicios: 'services.service.view',
  'solicitudes-servicio': 'services.service.view',
  tareas: 'work.task.view',
  crm: 'sales.lead.view',
  solicitudes: 'web_connector.form_submission.view',
  cotizaciones: 'sales.quote.view',
  proyectos: 'sales.quote.view',
  'biblioteca-condiciones': 'sales.proposal_clause.view',
  contratos: 'contracts.contract.view',
  catalogo: 'catalog.product.view',
  cobranza: 'billing.dunning_event.view',
  facturas: 'billing.invoice.view',
  conciliacion: 'billing.payment.view',
  reportes: 'finance.profitability.view',
  tickets: 'helpdesk.ticket.view',
  macros: 'helpdesk.macro.view',
  reclamos: 'complaints.complaint.view',
  privacidad: 'complaints.privacy_request.view',
  ayuda: 'helpdesk.kb_article.view',
  blog: 'blog.post.view',
  infra: 'inventory.resource.view',
  monitoreo: 'monitoring.monitor.view',
  alertas: 'monitoring.alert.view',
  proveedores: 'providers.provider.view',
  'servicios-externos': 'providers.provider_account.view',
  cloud: 'cloud.cloud_account.view',
  correo: 'mail.mail_service.view',
  boveda: 'vault.secret.view',
  respaldos: 'monitoring.backup_run.view',
  wp: 'web_connector.site.view',
  'mi-sitio': 'web_connector.my_site.view',
  plataforma: 'tenancy.tenant.view',
  tenant: 'tenancy.tenant.view',
  'mi-suscripcion': 'billing.invoice.view',
  'mi-soporte': 'tenancy.tenant_support_ticket.view',
  'mi-dominios': 'tenancy.tenant_domain.view',
  identidad: 'brands.legal_entity.view',
  migraciones: 'automation.external_migration.view',
  'ventas-en-linea': 'settings.setting.view',
  ajustes: 'settings.setting.view',
  apariencia: 'brands.theme.view',
  'acceso-portal': 'settings.setting.view',
  plantillas: 'automation.notification_template.view',
  seguridad: 'identity.security_policy.view',
  roles: 'identity.role.view',
  'tokens-api': 'identity.api_token.view',
  webhooks: 'automation.webhook_endpoint.view',
  actividad: 'identity.audit_event.view',
};

/**
 * Funciones del plan (W3 / RN-TEN-013) que exige una ruta. Un inquilino sin la
 * función no la ve (el operador tiene todas; el backend responde 403 igualmente).
 */
export const ROUTE_FEATURE: Partial<Record<RouteId, string>> = {
  boveda: 'vault',
  proyectos: 'custom_projects',
  wp: 'wordpress_connector',
  'mi-sitio': 'site_templates',
  'mi-dominios': 'custom_portal_domain',
  kpi: 'kpi_dashboard',
  'biblioteca-condiciones': 'custom_projects',
  'tokens-api': 'api_access',
  webhooks: 'outbound_webhooks',
};

/** Rutas exclusivas del operador (consola de inquilinos): no se muestran a un inquilino. */
export const OPERATOR_ONLY = new Set<RouteId>(['plataforma', 'tenant']);
/** Rutas exclusivas del inquilino (su web, su suscripción, su soporte a NubeConecta): no se muestran al operador. */
export const TENANT_ONLY = new Set<RouteId>(['mi-sitio', 'mi-suscripcion', 'mi-soporte', 'mi-dominios']);
/**
 * Módulos de venta e infraestructura de hosting que el operador NO usa: NubeConecta
 * vende solo la suscripción SaaS, no productos de hosting (docs/00 §28; el hosting
 * propio de cada marca es el negocio de su inquilino, no del operador). Se le ocultan
 * a la organización operadora; el inquilino sigue viéndolos (menú completo del prototipo).
 * El operador gestiona a sus inquilinos en "Cuentas de la plataforma" (su único módulo
 * de clientes) y conserva Facturas/Cobranza, Tickets, Monitoreo, Servicios externos,
 * Bóveda y Configuración para cobrarles y atenderlos. Sus planes vendibles viven en
 * "Cuentas de la plataforma" (saas_plans), no en el Catálogo de hosting.
 */
export const OPERATOR_HIDDEN = new Set<RouteId>([
  'clientes', 'cliente',
  'dominios', 'whois', 'pedidos',
  // El operador vende la suscripción SaaS (sus planes viven en "Cuentas de la plataforma",
  // no en el Catálogo). Conserva el grupo Comercial (CRM, Solicitudes, Cotizaciones,
  // Contratos) para vender la suscripción; el resto del negocio de hosting —Servicios
  // aprovisionados y Catálogo de productos— se le oculta.
  'servicios', 'solicitudes-servicio', 'catalogo',
  // Proyectos a medida y su biblioteca de condiciones son para que el INQUILINO venda a sus
  // clientes (función custom_projects): el operador no las usa, se ocultan.
  'proyectos', 'biblioteca-condiciones',
  'infra', 'proveedores', 'cloud', 'correo', 'respaldos',
  // Libro de Reclamaciones: obligación B2C frente a consumidores; el operador vende SaaS B2B,
  // así que se le oculta. ARCO (Datos personales) NO se oculta: el operador también trata
  // datos personales de los contactos de sus inquilinos (Ley 29733) y debe poder atender
  // sus solicitudes de derechos.
  'reclamos',
  'wp', 'blog', 'ventas-en-linea',
  // El operador no tiene clientes de portal (eso es de cada inquilino): oculta el diseño del login del portal.
  'acceso-portal',
  // La migración desde otros sistemas trae clientes/servicios/dominios/facturas de hosting:
  // es para el inquilino que llega de otro panel, no para el operador SaaS.
  'migraciones',
]);

/**
 * ¿El usuario puede ver la ruta en el menú y navegar a ella? Función pura (sin
 * React) para poder probarla: oculta por el permiso de vista real (ROUTE_PERM
 * contra /me.permissions) y por el tipo de organización. En modo demo no filtra.
 * Es SOLO ocultamiento de interfaz; el backend aplica el permiso en cada acción.
 */
export function routeAllowed(
  r: RouteId,
  ctx: { permissions: readonly string[]; orgKind?: 'operator' | 'tenant' | null; demo?: boolean; features?: readonly string[] },
): boolean {
  if (ctx.demo) return true;
  if (OPERATOR_ONLY.has(r) && ctx.orgKind !== 'operator') return false;
  if (TENANT_ONLY.has(r) && ctx.orgKind !== 'tenant') return false;
  // El operador no vende hosting: se le ocultan los módulos de venta/infra de hosting.
  if (OPERATOR_HIDDEN.has(r) && ctx.orgKind === 'operator') return false;
  // Función del plan: el inquilino sin ella no ve la ruta (el operador tiene todas).
  const feat = ROUTE_FEATURE[r];
  if (feat && Array.isArray(ctx.features) && !ctx.features.includes(feat)) return false;
  const need = ROUTE_PERM[r];
  return !need || (Array.isArray(need) ? need.some((p) => ctx.permissions.includes(p)) : ctx.permissions.includes(need));
}

/** Construye el hash de una ruta: href('cliente','CL-1001') => '#cliente/CL-1001'. */
export const href = (route: RouteId, param?: string | null): string => '#' + route + (param ? '/' + encodeURIComponent(param) : '');

/**
 * Interpreta location.hash. Admite '#ruta', '#ruta/param' y el alias del
 * prototipo '#kpi/<id>' (=> kpid). Devuelve null si la ruta no existe.
 */
export function parseHash(hash: string): { route: RouteId; param: string | null } | null {
  const raw = (hash || '').replace(/^#\/?/, '');
  if (!raw) return { route: 'inicio', param: null };
  const i = raw.indexOf('/');
  let r = i < 0 ? raw : raw.slice(0, i);
  let p: string | null = i < 0 ? null : raw.slice(i + 1);
  if (p !== null) {
    try {
      p = decodeURIComponent(p);
    } catch {
      /* deja el valor tal cual */
    }
    if (!p) p = null;
  }
  if (r === 'kpi' && p) r = 'kpid';
  if (!isRouteId(r)) return null;
  return { route: r, param: p };
}
