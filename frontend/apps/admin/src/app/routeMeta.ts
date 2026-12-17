/**
 * Metadatos de rutas (equivalente a ROUTES y GROUPS del prototipo, l.1314-1344
 * y l.3516). Sin componentes para evitar dependencias circulares: el registro
 * con componentes está en ./routes.tsx.
 */
export type RouteId =
  | 'inicio' | 'kpi' | 'kpid' | 'clientes' | 'cliente' | 'dominios' | 'pedidos' | 'servicios' | 'tareas'
  | 'crm' | 'solicitudes' | 'cotizaciones' | 'contratos' | 'catalogo'
  | 'cobranza' | 'facturas' | 'conciliacion' | 'reportes'
  | 'tickets' | 'macros' | 'reclamos' | 'privacidad' | 'ayuda' | 'blog'
  | 'infra' | 'monitoreo' | 'alertas' | 'proveedores' | 'servicios-externos' | 'cloud' | 'correo' | 'boveda' | 'respaldos'
  | 'wp' | 'mi-sitio'
  | 'plataforma' | 'mi-suscripcion' | 'mi-soporte'
  | 'ajustes' | 'apariencia' | 'acceso-portal' | 'plantillas' | 'seguridad' | 'roles' | 'actividad';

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
  kpi: { t: 'Panel de indicadores', g: 'Operación', ic: 'gauge' },
  kpid: { t: 'Detalle de indicador', g: 'Operación', ic: 'gauge', parent: 'kpi', hidden: true },
  clientes: { t: 'Clientes', g: 'Operación', ic: 'users' },
  cliente: { t: 'Ficha del cliente', g: 'Operación', ic: 'user', parent: 'clientes', hidden: true },
  dominios: { t: 'Dominios', g: 'Operación', ic: 'globe' },
  pedidos: { t: 'Pedidos', g: 'Operación', ic: 'box' },
  servicios: { t: 'Servicios', g: 'Operación', ic: 'layers' },
  tareas: { t: 'Tareas', g: 'Operación', ic: 'tasks' },
  crm: { t: 'Embudo de ventas', g: 'Comercial', ic: 'funnel' },
  solicitudes: { t: 'Solicitudes web', g: 'Comercial', ic: 'inbox' },
  cotizaciones: { t: 'Cotizaciones', g: 'Comercial', ic: 'receipt' },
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
  'servicios-externos': { t: 'Servicios externos', g: 'Infraestructura', ic: 'link' },
  cloud: { t: 'Nube', g: 'Infraestructura', ic: 'cloud' },
  correo: { t: 'Correo y SSL', g: 'Infraestructura', ic: 'mail' },
  boveda: { t: 'Bóveda', g: 'Infraestructura', ic: 'key' },
  respaldos: { t: 'Respaldos', g: 'Infraestructura', ic: 'restore' },
  wp: { t: 'Tu web', g: 'Web', ic: 'browser' },
  'mi-sitio': { t: 'Mi sitio', g: 'Web', ic: 'globe' },
  plataforma: { t: 'Cuentas de la plataforma', g: 'Plataforma', ic: 'building' },
  'mi-suscripcion': { t: 'Mi suscripción', g: 'Plataforma', ic: 'wallet' },
  'mi-soporte': { t: 'Soporte NubeConecta', g: 'Plataforma', ic: 'msg' },
  ajustes: { t: 'Cobranza y tiempos de respuesta', g: 'Configuración', ic: 'sliders' },
  apariencia: { t: 'Apariencia', g: 'Configuración', ic: 'palette' },
  'acceso-portal': { t: 'Acceso del portal', g: 'Configuración', ic: 'lock' },
  plantillas: { t: 'Plantillas de correo', g: 'Configuración', ic: 'mail' },
  seguridad: { t: 'Seguridad', g: 'Configuración', ic: 'lock' },
  roles: { t: 'Usuarios y roles', g: 'Configuración', ic: 'users' },
  actividad: { t: 'Actividad del sistema', g: 'Configuración', ic: 'activity' },
};

export const ROUTE_IDS = Object.keys(ROUTE_META) as RouteId[];
export const isRouteId = (r: string): r is RouteId => Object.prototype.hasOwnProperty.call(ROUTE_META, r);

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
