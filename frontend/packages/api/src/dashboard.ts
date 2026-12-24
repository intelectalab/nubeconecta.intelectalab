import { toQuery, type HttpClient } from './http';
import type { Currency } from './customers';

/** KPIs del panel de inicio (GET /api/v1/admin/dashboard). Cada clave llega solo
 * si el usuario tiene el permiso que la gobierna; por eso todas son opcionales. */
export interface DashboardMrr {
  currency: Currency;
  amount_minor: number;
}
export interface DashboardReceivable {
  currency: Currency;
  total_minor: number;
  overdue_minor: number;
}
export interface DashboardTickets {
  open: number;
  overdue_sla: number;
  unassigned: number;
}
export interface DashboardSummary {
  mrr?: DashboardMrr[];
  receivable?: DashboardReceivable[];
  services_due_30?: number;
  tickets?: DashboardTickets;
}

/** Un vencimiento próximo (GET /api/v1/admin/dashboard/renewals): servicio o dominio. */
export interface DashboardRenewal {
  kind: 'service' | 'domain';
  id: string;
  date: string;
  label: string;
  mono: boolean;
  customer: { id: string; name: string } | null;
  amount_minor: number | null;
  currency: Currency | null;
  auto_renew: boolean;
  days_until: number;
}

/** Contadores de "Atención hoy" (GET /api/v1/admin/attention); cada clave se omite sin el permiso. */
export interface Attention {
  payments_to_validate?: number;
  invoices_due_today?: number;
  domains_expiring_7d?: number;
  tickets_overdue_sla?: number;
  sales_followups_today?: number;
}

/** Resultado de la búsqueda global (GET /api/v1/admin/search); solo tipos que la persona puede ver. */
export interface SearchHit {
  type: 'customer' | 'domain' | 'service' | 'invoice' | 'ticket' | 'lead' | 'quote' | 'server';
  id: string;
  title: string;
  subtitle: string;
}

/** «Pendiente hoy» (GET /api/v1/auth/me/work-queue): cada clave llega solo si la persona puede resolverla. */
export type WorkQueue = Partial<Record<
  | 'web_submissions_new' | 'leads_followup_due' | 'quotes_expiring_7d' | 'payments_to_validate' | 'invoices_overdue' | 'einvoices_rejected' | 'einvoices_pending'
  | 'tickets_overdue' | 'tickets_unassigned' | 'tickets_mine' | 'alerts_open' | 'domains_expiring_7d' | 'tasks_due' | 'service_requests_pending' | 'complaints_open' | 'complaints_due_3d'
  | 'privacy_requests_open' | 'contracts_unsigned' | 'contracts_to_approve' | 'contracts_ending_60d' | 'customers_active' | 'leads_open' | 'quotes_open'
  | 'quotes_accepted_month' | 'tickets_open' | 'invoices_issued_month' | 'einvoices_accepted_month', number>>;

/** Escritorio de la persona: lo fijado (`pins`) y el punto de partida de cada rol (`defaults`). */
export interface Workspace {
  desk: string | null;
  pins: Record<string, string[]>;
  defaults: Record<string, string[]>;
}

interface Envelope<T> {
  data: T;
}

export function createDashboardApi(http: HttpClient) {
  return {
    /** `brandId` opcional acota mrr, services_due_30 y tickets (receivable es de toda la organización). */
    summary: (brandId?: string) =>
      http.get<Envelope<DashboardSummary>>(`/api/v1/admin/dashboard${toQuery({ brand_id: brandId || undefined })}`).then((r) => r.data),
    search: (q: string) => http.get<Envelope<SearchHit[]>>(`/api/v1/admin/search${toQuery({ q })}`).then((r) => r.data),
    workQueue: () => http.get<Envelope<WorkQueue>>('/api/v1/auth/me/work-queue').then((r) => r.data),
    workspace: () => http.get<Envelope<Workspace>>('/api/v1/auth/me/workspace').then((r) => r.data),
    /** `pins: null` vuelve al punto de partida del rol; sin `pins` solo recuerda el escritorio. */
    saveWorkspace: (input: { desk: string; pins?: string[] | null }) => http.put<Envelope<Workspace>>('/api/v1/auth/me/workspace', input).then((r) => r.data),
    attention: () => http.get<Envelope<Attention>>('/api/v1/admin/attention').then((r) => r.data),
    /** Vencimientos próximos (servicios + dominios) para el panel de inicio. `brandId` acota los servicios. */
    renewals: (brandId?: string) =>
      http.get<Envelope<DashboardRenewal[]>>(`/api/v1/admin/dashboard/renewals${toQuery({ brand_id: brandId || undefined })}`).then((r) => r.data),
    /** Valores REALES de un subconjunto de indicadores (GET /api/v1/admin/kpis), por id de KPI; cada clave se omite sin el permiso de su fuente. */
    kpis: () => http.get<Envelope<KpiValues>>('/api/v1/admin/kpis').then((r) => r.data),
    /** Metas de indicadores del periodo (tabla kpi_targets). */
    kpiTargets: {
      list: (periodStart: string) => http.get<Envelope<KpiTarget[]>>(`/api/v1/admin/kpi-targets${toQuery({ filter: { period_type: 'month', period_start: periodStart } })}`).then((r) => r.data),
      create: (input: KpiTargetValue & { kpi_code: string; period_type: 'month'; period_start: string }) => http.post<Envelope<KpiTarget>>('/api/v1/admin/kpi-targets', input).then((r) => r.data),
      update: (id: string, version: number, input: KpiTargetValue) => http.patch<Envelope<KpiTarget>>(`/api/v1/admin/kpi-targets/${encodeURIComponent(id)}`, { ...input, version }).then((r) => r.data),
      remove: (id: string) => http.delete<void>(`/api/v1/admin/kpi-targets/${encodeURIComponent(id)}`),
    },
    /** Serie mensual REAL (12 meses) de un KPI de flujo (GET /api/v1/admin/kpis/series); 404 `no_series` si es de stock o la moneda no es PEN. */
    kpiSeries: (id: string) => http.get<Envelope<KpiSeries>>(`/api/v1/admin/kpis/series${toQuery({ id })}`).then((r) => r.data),
  };
}

/** Valor de una meta: dinero en céntimos (`target`) o cantidad en la unidad del indicador (`target_value`). */
export type KpiTargetValue = { target: { amount_minor: number; currency: Currency } } | { target_value: number };
export interface KpiTarget {
  id: string; kpi_code: string; brand_id: string | null; period_type: string; period_start: string;
  target_value: number | null; target: { amount_minor: number; currency: Currency } | null; version: number;
}

/** Valores reales de KPIs indexados por el id del front (data/kpi.ts). */
export interface KpiValues {
  [id: string]: { value: number; as_of: string };
}

export interface KpiSeries {
  id: string;
  currency?: string;
  /** La serie es una estimación por fechas (no un dato histórico exacto): p. ej. MRR. */
  estimated?: boolean;
  points: { month: string; value: number }[];
}
