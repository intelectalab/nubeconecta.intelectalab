import { newIdempotencyKey, toQuery, type HttpClient } from './http';
import type { Currency, CursorPage, ListParams } from './customers';
import type { ServiceRequest } from './portalStore';

/** M-SRV (franja MVP): /api/v1/admin/services y /api/v1/portal/services. */
export type ServiceStatus = 'pending' | 'active' | 'suspended' | 'terminated' | 'cancelled' | 'handed_over';

export const SERVICE_STATUS_LABELS: Record<ServiceStatus, string> = {
  pending: 'Pendiente de aprovisionar',
  active: 'Activo',
  suspended: 'Suspendido',
  terminated: 'Dado de baja',
  cancelled: 'Cancelado',
  handed_over: 'Entregado',
};

export interface Subscription {
  id: string;
  status: 'active' | 'paused' | 'cancelled';
  cycle: string;
  quantity: string;
  price_minor: number;
  currency: Currency;
  starts_on: string;
  next_invoice_date: string;
}

export interface Service {
  id: string;
  code: string;
  label: string;
  status: ServiceStatus;
  customer_id: string;
  brand_id: string;
  product_id: string;
  plan_id: string | null;
  product: { id: string; code: string; name: string } | null;
  plan: { id: string; code: string; name: string; cycle: string } | null;
  cycle: string | null;
  /** Precio congelado en céntimos (suscripción o línea del pedido). */
  price: { unit_price_minor: number | null; quantity: string; currency: Currency | null };
  starts_on: string | null;
  commercial_due_date: string | null;
  auto_renew: boolean;
  /** Acceso del cliente al servicio (URL del panel + guía). Null si no se configuró. */
  access: { url?: string; label?: string; notes?: string } | null;
  /** VPS: datos de conexión no sensibles. La contraseña se revela aparte (portalRevealAccess). Null si no es un VPS. */
  vps: { status: string | null; ip: string | null; username: string; has_credential: boolean } | null;
  activated_at: string | null;
  suspended_at: string | null;
  cancelled_at: string | null;
  subscription: Subscription | null;
  history?: { from_status: ServiceStatus | null; to_status: ServiceStatus; reason?: string | null; trigger_source?: string; occurred_at: string }[];
  /** Solo en el portal: consumo público (último valor leído por API). Vacío si el operador lo apagó o no hay datos. */
  usage?: { metric: string; value: number; unit: string; measured_at: string | null }[];
  version: number;
  created_at: string;
  updated_at: string;
  /** Solo en el panel. */
  order_id?: string | null;
  customer?: { id: string; code: string; legal_name: string; trade_name: string | null } | null;
}

export interface ServiceFilters {
  status?: ServiceStatus | '';
  customer_id?: string;
  brand_id?: string;
  product_id?: string;
  due_from?: string;
  due_to?: string;
  /** Servicios creados al aprobar ese pedido (solo panel). */
  order_id?: string;
}

export type ServiceAction = 'activate' | 'suspend' | 'reactivate' | 'cancel';

/** Conteos para la franja de resumen del listado de servicios. */
export interface ServiceSummary {
  total: number;
  active: number;
  pending: number;
  suspended: number;
  due_30: number;
}

interface Envelope<T> {
  data: T;
}

const enc = encodeURIComponent;

export function createServicesApi(http: HttpClient) {
  const unwrap = <T>(r: Envelope<T>) => r.data;
  const list =
    (base: string) =>
    (params: ListParams & { filter?: ServiceFilters } = {}) =>
      http.get<CursorPage<Service>>(`${base}${toQuery({ q: params.q, sort: params.sort, page: { size: params.size, cursor: params.cursor ?? undefined }, filter: params.filter })}`);
  const admin = '/api/v1/admin/services';
  const portal = '/api/v1/portal/services';
  return {
    list: list(admin),
    summary: () => http.get<Envelope<ServiceSummary>>(`${admin}/summary`).then(unwrap),
    get: (id: string) => http.get<Envelope<Service>>(`${admin}/${enc(id)}`).then(unwrap),
    /** suspend, reactivate y cancel exigen motivo. */
    transition: (id: string, action: ServiceAction, reason?: string, version?: number, idempotencyKey = newIdempotencyKey()) =>
      http.post<Envelope<Service>>(`${admin}/${enc(id)}/${action}`, { reason, version }, { idempotencyKey }).then(unwrap),
    /** Define el acceso del cliente (URL del panel + guía). */
    setAccess: (id: string, input: { url?: string | null; label?: string | null; notes?: string | null }, version?: number) =>
      http.patch<Envelope<Service>>(`${admin}/${enc(id)}/access`, { ...input, version }).then(unwrap),
    /** Solicitudes de los clientes: cambios de plan y cancelaciones. */
    requests: (p: { group?: 'attention' | 'open' | 'closed'; type?: 'plan_change' | 'cancellation'; service_id?: string; cursor?: string | null; size?: number } = {}) =>
      http.get<CursorPage<ServiceRequest>>(`/api/v1/admin/service-requests${toQuery({ filter: { group: p.group, type: p.type, service_id: p.service_id }, sort: '-created_at', page: { size: p.size, cursor: p.cursor ?? undefined } })}`),
    decideRequest: (id: string, action: 'approve' | 'reject' | 'retry' | 'complete', note?: string, idempotencyKey = newIdempotencyKey()) =>
      http.post<Envelope<ServiceRequest>>(`/api/v1/admin/service-requests/${enc(id)}/${action}`, note === undefined ? {} : { note }, { idempotencyKey }).then(unwrap),
    portalList: list(portal),
    portalGet: (id: string) => http.get<Envelope<Service>>(`${portal}/${enc(id)}`).then(unwrap),
    /**
     * Revela la contraseña de acceso al VPS. Acción sensible con 2FA por correo:
     * sin `code` envía un código al correo del usuario (devuelve `{ code_required, sent }`);
     * con `code` válido devuelve la contraseña una vez (sin caché; deja bitácora). Solo el dueño.
     */
    portalRevealAccess: (id: string, code?: string) =>
      http.post<Envelope<{ code_required: true; sent: boolean } | { username: string; ip: string | null; password: string }>>(
        `${portal}/${enc(id)}/access/reveal`,
        code ? { code } : {},
      ).then(unwrap),
    /** Entrar a cPanel con un clic: devuelve una URL de sesión de un solo uso (404 si el servicio no es de hosting). */
    portalOpenCpanel: (id: string) =>
      http.post<Envelope<{ url: string }>>(`${portal}/${enc(id)}/cpanel-session`, {}).then(unwrap),
  };
}
