import { newIdempotencyKey, toQuery, type HttpClient } from './http';

/** Tienda y autoservicio del área del cliente: /api/v1/portal/store, /services/{id}/options y /domain-transfers. */
type Cur = 'PEN' | 'USD';

export interface StorePlan {
  plan_id: string; product_id: string; product: string; name: string; description: string | null; category: string; cycle: string; featured: boolean;
  disk_mb: number | null; needs_domain: boolean;
  /** Totales con IGV: lo que se paga hoy y lo que costará renovar. */
  first_total_minor: number; renew_total_minor: number;
}
export interface PortalStore {
  enabled: boolean; currency: Cur; plans: StorePlan[]; domains_enabled: boolean; transfers_enabled: boolean;
  holder: { is_company: boolean; name: string; email: string | null; phone: string | null; address: string | null; country: string };
}
export interface StoreAddon { addon_product_id: string; name: string; is_required: boolean; price: { currency: Cur; amount_minor: number; tax_included: boolean } }
export interface CouponPreview { currency: Cur; original_minor: number; discount_minor: number; amount_minor: number; code: string }
export interface StoreDomainQuote { domain: string; status: 'available' | 'registered' | 'reserved' | 'premium' | 'unknown'; purchasable: boolean; currency: Cur; subtotal_minor: number; tax_minor: number; amount_minor: number; renew_amount_minor: number | null }
export interface StoreTransferQuote { domain: string; transferable: boolean; problem: string | null; currency: Cur; subtotal_minor: number | null; tax_minor: number | null; amount_minor: number | null; renew_amount_minor: number | null }
export interface DomainTransfer { id: string; domain: string; state: 'in_progress' | 'in_transfer' | 'needs_attention' | 'completed'; requested_at: string | null }

export type ServiceRequestStatus = 'requested' | 'pending_payment' | 'scheduled' | 'applying' | 'needs_attention' | 'completed' | 'rejected' | 'cancelled';
export interface ServiceRequest {
  id: string; service_id: string; type: 'plan_change' | 'cancellation'; status: ServiceRequestStatus; direction: 'upgrade' | 'downgrade' | null;
  from_plan: { id: string; name: string } | null; to_plan: { id: string; name: string } | null; currency: Cur | null; difference_minor: number | null; new_price_minor: number | null;
  effective_on: string | null; reason: string | null; resolution_note: string | null; created_at: string; completed_at: string | null;
  /** Solo en el portal. */
  can_cancel?: boolean;
  /** Solo en el panel. */
  last_error?: string | null; invoice_id?: string | null; service?: { id: string; code: string; label: string; status: string } | null; customer?: { id: string; name: string } | null;
}
export interface PlanOption {
  plan_id: string; name: string; description: string | null; cycle: string; currency: Cur; disk_mb: number | null; direction: 'upgrade' | 'downgrade'; new_price_minor: number; current_price_minor: number;
  days_left: number; days_total: number; credit_minor: number; charge_minor: number; difference_minor: number; tax_minor: number; total_minor: number; effective_on: string; blocked_reason: string | null;
}
export interface ServiceOptions {
  plan_change: { available: boolean; reason: string | null; invoice_id: string | null; plans: PlanOption[] };
  renewal: { available: boolean; reason: string | null; invoice_id: string | null; period_start?: string; period_end?: string; currency?: Cur; subtotal_minor?: number; tax_minor?: number; total_minor?: number };
  cancellation: { available: boolean; reason: string | null; due_date: string | null };
  requests: ServiceRequest[];
}
export interface DomainHolderInput { domain: string; holder_name?: string; email: string; phone: string; address: string; city: string; state: string; postal_code: string; country: string; accept_terms: boolean }
interface Envelope<T> { data: T }
type Pay = { redirect_url: string | null };
const enc = encodeURIComponent;

export function createPortalStoreApi(http: HttpClient) {
  const base = '/api/v1/portal/store';
  const get = <T>(url: string) => http.get<Envelope<T>>(url).then((r) => r.data);
  const post = <T>(url: string, body: unknown, idempotencyKey = newIdempotencyKey()) => http.post<Envelope<T>>(url, body, { idempotencyKey }).then((r) => r.data);
  const service = (id: string) => `/api/v1/portal/services/${enc(id)}`;
  return {
    get: () => get<PortalStore>(base),
    addons: (planId: string) => get<StoreAddon[]>(`${base}/addons${toQuery({ plan_id: planId })}`),
    coupon: (planId: string, code: string) => http.post<Envelope<CouponPreview>>(`${base}/coupon`, { plan_id: planId, coupon_code: code }).then((r) => r.data),
    buyPlan: (input: { plan_id: string; domain?: string; coupon_code?: string; addons?: string[]; accept_terms: boolean }, key?: string) => post<Pay>(`${base}/plan`, input, key),
    domainQuote: (domain: string) => get<StoreDomainQuote>(`${base}/domain${toQuery({ domain })}`),
    buyDomain: (input: DomainHolderInput, key?: string) => post<Pay>(`${base}/domain`, input, key),
    transferQuote: (domain: string) => get<StoreTransferQuote>(`${base}/transfer${toQuery({ domain })}`),
    buyTransfer: (input: { domain: string; auth_code: string; accept_terms: boolean }, key?: string) => post<Pay>(`${base}/transfer`, input, key),
    transfers: () => get<DomainTransfer[]>('/api/v1/portal/domain-transfers'),
    sendAuthCode: (id: string, code: string) => post<DomainTransfer[]>(`/api/v1/portal/domain-transfers/${enc(id)}/auth-code`, { auth_code: code }),
    serviceOptions: (id: string) => get<ServiceOptions>(`${service(id)}/options`),
    changePlan: (id: string, planId: string, expectedTotalMinor: number) => post<Pay & { request: ServiceRequest }>(`${service(id)}/plan-change`, { plan_id: planId, expected_total_minor: expectedTotalMinor }),
    renew: (id: string, expectedTotalMinor: number) => post<Pay>(`${service(id)}/renewal`, { expected_total_minor: expectedTotalMinor }),
    cancelService: (id: string, when: 'end_of_period' | 'immediate', reason: string) => post<ServiceRequest>(`${service(id)}/cancellation`, { when, reason }),
    withdraw: (id: string, requestId: string) => post<ServiceRequest>(`${service(id)}/requests/${enc(requestId)}/withdraw`, {}),
  };
}
