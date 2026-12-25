/**
 * Multitenancy Fase 1 — gestión de la plataforma SaaS por el operador.
 * /api/v1/admin/tenancy/{tenants,plans}. Requiere la organización operadora
 * (middleware `operator`) y los permisos `tenancy.*` (solo superadministrador).
 */
import { newIdempotencyKey, toQuery, type HttpClient } from './http';
import type { CursorPage, Currency, ListParams } from './customers';

export type SaasPlanStatus = 'active' | 'archived';

export interface SaasPlan {
  id: string;
  code: string;
  name: string;
  price_minor: number;
  currency: Currency;
  max_staff_users: number | null;
  max_customers: number | null;
  max_services: number | null;
  max_brands: number | null;
  features: string[];
  status: SaasPlanStatus;
  version: number;
}

export interface SaasPlanInput {
  code: string;
  name: string;
  price_minor: number;
  currency: Currency;
  max_staff_users?: number | null;
  max_customers?: number | null;
  max_services?: number | null;
  max_brands?: number | null;
  features?: string[];
  status?: SaasPlanStatus;
}

export type TenantStatus = 'active' | 'suspended';
export type SaasStatus = 'trial' | 'active' | 'suspended' | 'cancelled';

export interface PlanLimits {
  staff_users: number | null;
  customers: number | null;
  services: number | null;
  brands: number | null;
}
export interface PlanUsage {
  staff_users: number;
  customers: number;
  services: number;
}

export interface Tenant {
  id: string;
  name: string;
  slug: string;
  subdomain: string | null;
  country: string;
  status: TenantStatus;
  is_operator: boolean;
  saas_status: SaasStatus | null;
  saas_renewal_date: string | null;
  /** Días hasta la renovación (negativo = vencido); null si no tiene fecha. */
  renewal_in_days: number | null;
  plan: { id: string; code: string; name: string; limits: PlanLimits } | null;
  /** Topes del plan (null = ilimitado / sin plan). */
  limits: PlanLimits;
  /** Uso actual del inquilino (lista y detalle); null si no se calculó. */
  usage: PlanUsage | null;
  /** Funciones efectivas del inquilino (plan + complementos activos) — W3. */
  features: string[];
  version: number;
  created_at: string | null;
}

export interface TenantInput {
  name: string;
  slug: string;
  subdomain?: string | null;
  country?: string;
  saas_plan_id?: string | null;
  saas_renewal_date?: string | null;
  admin_name: string;
  admin_email: string;
  /** Sitio comercial del inquilino: ¿ya tiene web propia? y, opcional, qué plantilla elige. */
  has_commercial_site?: boolean;
  commercial_site_url?: string | null;
  site_template_id?: string | null;
}

/** Alta de inquilino: el inquilino creado + su primer admin y la contraseña temporal (se muestra UNA vez). */
export interface TenantCreated {
  tenant: Tenant;
  admin: { id: string; email: string };
  temporary_password: string;
  /** Marca inicial creada para el inquilino. */
  brand?: { id: string; name: string } | null;
  /** Instalación de la plantilla elegida (si eligió una), en cola para que el equipo la arme. */
  site_install?: { id: string; status: string } | null;
}

/* --- "Mi suscripción" del inquilino (Fase 2) --- */

export type TenantAccountStatus = 'trial' | 'active' | 'past_due' | 'suspended' | 'cancelled' | 'closed';
export type BillingCycle = 'monthly' | 'annual';

export interface MySubscriptionInvoice {
  id: string;
  number: string;
  status: string;
  issue_date: string | null;
  due_date: string | null;
  total_minor: number;
  balance_minor: number;
  currency: Currency;
  /** La factura admite pago (abierta y con saldo). */
  payable: boolean;
}

/** Consumo y topes efectivos (plan + complementos); null = sin límite. */
export interface TenantUsageLimits {
  staff_users: number | null;
  customers: number | null;
  services: number | null;
  brands: number | null;
}

export interface MySubscription {
  status: TenantAccountStatus;
  billing_cycle: BillingCycle;
  trial_ends_at: string | null;
  /** Próxima fecha de cobro (renovación), si está programada. */
  next_billing_date: string | null;
  /** Ya tiene servicio/suscripción creado en la operadora. */
  subscribed: boolean;
  /** Consumo actual por recurso. */
  usage: TenantUsageLimits;
  /** Topes del plan por recurso (null = ilimitado). */
  limits: TenantUsageLimits;
  plan: { code: string; name: string; price_minor: number; currency: Currency; priority_support: boolean } | null;
  card_payment_available: boolean;
  /** Fecha programada de cancelación (fin del periodo pagado), si el inquilino la pidió. */
  cancel_at: string | null;
  /** Planes activos a los que el inquilino puede cambiarse. */
  available_plans: { id: string; code: string; name: string; price_minor: number; currency: Currency }[];
  invoices: MySubscriptionInvoice[];
}

interface Envelope<T> {
  data: T;
}
interface CreatedEnvelope {
  data: Tenant;
  meta: {
    admin: { id: string; email: string };
    temporary_password: string;
    brand?: { id: string; name: string } | null;
    site_install?: { id: string; status: string } | null;
  };
}

export type TenantTicketType = 'incident' | 'request' | 'question' | 'billing';
export type TenantTicketPriority = 'critical' | 'high' | 'medium' | 'low';

/** Un mensaje público del ticket del inquilino (nunca notas internas del operador). */
export interface TenantTicketMessage {
  id: string;
  author_type: string;
  author_name: string | null;
  channel: string;
  body: string;
  created_at: string;
}

/** Metadato de un adjunto visible del ticket (la URL temporal se pide aparte). */
export interface TenantTicketAttachment {
  id: string;
  original_name: string;
  mime_type: string;
  size_bytes: number;
  created_at: string;
  /** URL firmada temporal de descarga (solo al pedir el adjunto por su id). */
  temporary_url?: string | null;
}

/** Ticket del inquilino con NubeConecta (P-TEN-06). */
export interface TenantSupportTicket {
  id: string;
  number: string;
  type: TenantTicketType;
  status: string;
  priority: TenantTicketPriority;
  subject: string;
  first_response_due_at: string | null;
  resolution_due_at: string | null;
  resolved_at: string | null;
  closed_at: string | null;
  created_at: string;
  updated_at: string;
  messages?: TenantTicketMessage[];
  attachments?: TenantTicketAttachment[];
}

export interface TenantTicketInput {
  subject: string;
  type?: TenantTicketType;
  priority?: TenantTicketPriority;
  body?: string;
}

/* --- Dominios propios del inquilino (W6, RN-TEN-014) --- */

export type TenantDomainKind = 'platform_subdomain' | 'custom_portal' | 'custom_panel' | 'custom_site';
export type TenantDomainStatus = 'pending_dns' | 'verifying' | 'active' | 'failed' | 'removed';
export type TenantDomainSslStatus = 'pending' | 'issued' | 'failed';

/** Un registro DNS que el inquilino debe crear en su proveedor para verificar el dominio. */
export interface TenantDnsRecord {
  type: 'CNAME' | 'TXT';
  name: string;
  value: string;
}

export interface TenantDomain {
  id: string;
  hostname: string;
  kind: TenantDomainKind;
  status: TenantDomainStatus;
  ssl_status: TenantDomainSslStatus;
  verified_at: string | null;
  ssl_expires_at: string | null;
  failure_reason: string | null;
  last_checked_at: string | null;
  created_at: string | null;
  /** Registros a configurar (vacío en el subdominio de plataforma). */
  dns_records: TenantDnsRecord[];
}

export interface TenantDomainInput {
  hostname: string;
  kind: 'custom_portal' | 'custom_panel' | 'custom_site';
}

export function createTenancyApi(http: HttpClient) {
  const enc = encodeURIComponent;
  const unwrap = <T>(r: Envelope<T>) => r.data;
  const tenants = '/api/v1/admin/tenancy/tenants';
  const plans = '/api/v1/admin/tenancy/plans';
  const mySub = '/api/v1/admin/my-subscription';
  const mySupport = '/api/v1/admin/tenancy/my-support-tickets';
  const myDomains = '/api/v1/admin/tenancy/tenant-domains';

  return {
    listTenants: (params: ListParams = {}) =>
      http.get<CursorPage<Tenant>>(`${tenants}${toQuery({ q: params.q, sort: params.sort, page: { size: params.size, cursor: params.cursor ?? undefined } })}`),
    getTenant: (id: string) => http.get<Envelope<Tenant>>(`${tenants}/${enc(id)}`).then(unwrap),
    createTenant: (input: TenantInput, idempotencyKey = newIdempotencyKey()): Promise<TenantCreated> =>
      http
        .post<CreatedEnvelope>(tenants, input, { idempotencyKey })
        .then((r) => ({ tenant: r.data, admin: r.meta.admin, temporary_password: r.meta.temporary_password, brand: r.meta.brand ?? null, site_install: r.meta.site_install ?? null })),
    suspendTenant: (id: string) => http.post<Envelope<Tenant>>(`${tenants}/${enc(id)}/suspend`, {}).then(unwrap),
    reactivateTenant: (id: string) => http.post<Envelope<Tenant>>(`${tenants}/${enc(id)}/reactivate`, {}).then(unwrap),
    changeTenantPlan: (id: string, planId: string) => http.patch<Envelope<Tenant>>(`${tenants}/${enc(id)}/plan`, { saas_plan_id: planId }).then(unwrap),
    renewTenant: (id: string, renewalDate: string) => http.post<Envelope<Tenant>>(`${tenants}/${enc(id)}/renew`, { saas_renewal_date: renewalDate }).then(unwrap),
    /** Conceder/retirar una función fuera del plan del inquilino (RN-TEN-022). */
    grantTenantFeature: (id: string, featureCode: string) => http.post<Envelope<Tenant>>(`${tenants}/${enc(id)}/features`, { feature_code: featureCode }).then(unwrap),
    /** "Entrar a ver" el inquilino (solo lectura, superadmin). */
    enterTenant: (id: string) => http.post<Envelope<{ organization_id: string; name: string; expires_at: number }>>(`${tenants}/${enc(id)}/impersonation`, {}).then(unwrap),
    /** Salir de la vista del inquilino. */
    exitTenant: () => http.delete<void>('/api/v1/admin/tenancy/impersonation'),
    revokeTenantFeature: (id: string, featureCode: string) => http.delete<Envelope<Tenant>>(`${tenants}/${enc(id)}/features/${enc(featureCode)}`).then(unwrap),

    listPlans: () => http.get<Envelope<SaasPlan[]>>(plans).then(unwrap),
    createPlan: (input: SaasPlanInput) => http.post<Envelope<SaasPlan>>(plans, input).then(unwrap),
    updatePlan: (id: string, input: SaasPlanInput) => http.patch<Envelope<SaasPlan>>(`${plans}/${enc(id)}`, input).then(unwrap),
    archivePlan: (id: string) => http.post<Envelope<SaasPlan>>(`${plans}/${enc(id)}/archive`, {}).then(unwrap),

    /** El operador fuerza el alta de la suscripción (cliente + servicio + factura) de un inquilino. */
    subscribeTenant: (id: string) => http.post<Envelope<{ subscribed: boolean; invoice_id: string | null; balance_minor: number | null }>>(`${tenants}/${enc(id)}/subscribe`, {}).then(unwrap),

    /** "Mi suscripción" del propio inquilino. */
    getMySubscription: () => http.get<Envelope<MySubscription>>(mySub).then(unwrap),
    subscribeMine: (idempotencyKey = newIdempotencyKey()) =>
      http.post<Envelope<{ subscribed: boolean; invoice_id: string | null; balance_minor: number | null }>>(`${mySub}/subscribe`, {}, { idempotencyKey }).then(unwrap),
    payMine: (idempotencyKey = newIdempotencyKey()) =>
      http.post<Envelope<{ invoice_id: string; redirect_url: string }>>(`${mySub}/pay`, {}, { idempotencyKey }).then(unwrap),
    /** Descarga (ZIP) de la exportación de datos del inquilino (RN-TEN-010). */
    downloadMyData: () => http.getBlob('/api/v1/admin/tenancy/my-subscription/data-export', 'application/zip, application/json'),
    /** Descarga el comprobante (PDF) de una factura de la propia suscripción. */
    downloadMyInvoice: (id: string) => http.getBlob(`${mySub}/invoices/${enc(id)}/document?format=pdf`, 'application/pdf, application/json'),
    /** El inquilino cambia su propio plan (aplica ya; el precio nuevo se cobra en la próxima renovación). */
    changeMyPlan: (saasPlanId: string) =>
      http.patch<Envelope<{ saas_plan_id: string }>>('/api/v1/admin/tenancy/my-subscription', { saas_plan_id: saasPlanId }).then(unwrap),
    /** Programa la cancelación de la suscripción al final del periodo pagado. */
    cancelMySubscription: (reason: string) =>
      http.post<Envelope<{ status: string; cancel_at: string }>>('/api/v1/admin/tenancy/my-subscription/cancel', { reason }).then(unwrap),

    /** Soporte de NubeConecta al propio inquilino (P-TEN-06). El backend resuelve la cuenta por la organización de la sesión. */
    listMyTickets: (params: ListParams = {}) =>
      http.get<CursorPage<TenantSupportTicket>>(`${mySupport}${toQuery({ sort: params.sort, page: { size: params.size, cursor: params.cursor ?? undefined } })}`),
    getMyTicket: (id: string) => http.get<Envelope<TenantSupportTicket>>(`${mySupport}/${enc(id)}`).then(unwrap),
    openMyTicket: (input: TenantTicketInput, idempotencyKey = newIdempotencyKey()) =>
      http.post<Envelope<TenantSupportTicket>>(mySupport, input, { idempotencyKey }).then(unwrap),
    replyMyTicket: (id: string, body: string, idempotencyKey = newIdempotencyKey()) =>
      http.post<Envelope<TenantTicketMessage>>(`${mySupport}/${enc(id)}/messages`, { body }, { idempotencyKey }).then(unwrap),
    /** Sube un adjunto al ticket (multipart). Devuelve su metadato. */
    uploadMyTicketAttachment: (id: string, file: File): Promise<TenantTicketAttachment> => {
      const form = new FormData();
      form.append('file', file);
      return http.post<Envelope<TenantTicketAttachment>>(`${mySupport}/${enc(id)}/attachments`, form).then(unwrap);
    },
    /** Trae un adjunto del ticket con su URL temporal de descarga. */
    getMyTicketAttachment: (id: string, fileId: string): Promise<TenantTicketAttachment> =>
      http.get<Envelope<TenantTicketAttachment>>(`${mySupport}/${enc(id)}/attachments/${enc(fileId)}`).then(unwrap),

    /** Dominios propios del inquilino (W6). El backend resuelve la cuenta por la organización de la sesión. */
    listMyDomains: () => http.get<Envelope<TenantDomain[]>>(myDomains).then(unwrap),
    addMyDomain: (input: TenantDomainInput, idempotencyKey = newIdempotencyKey()) =>
      http.post<Envelope<TenantDomain>>(myDomains, input, { idempotencyKey }).then(unwrap),
    verifyMyDomain: (id: string) => http.post<Envelope<TenantDomain>>(`${myDomains}/${enc(id)}/verify`, {}).then(unwrap),
    removeMyDomain: (id: string) => http.delete<void>(`${myDomains}/${enc(id)}`),
  };
}
