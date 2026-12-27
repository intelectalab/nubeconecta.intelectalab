import { newIdempotencyKey, toQuery, type HttpClient } from './http';
import type { CursorPage } from './customers';

export type DomainStatus = 'active' | 'expired' | 'redemption' | 'pending_transfer' | 'transferred_out' | 'not_found';
export type DomainHolder = 'company' | 'customer';
export type DomainContactRole = 'registrant' | 'admin' | 'tech' | 'billing';
export const DOMAIN_CONTACT_ROLES: DomainContactRole[] = ['registrant', 'admin', 'tech', 'billing'];

export interface DomainContactAddress {
  line1?: string | null;
  line2?: string | null;
  city?: string | null;
  state?: string | null;
  postal_code?: string | null;
  country?: string | null;
}

export interface DomainContact {
  id: string;
  domain_id: string;
  role: DomainContactRole;
  name: string;
  company: string | null;
  email: string;
  phone: string | null;
  address: DomainContactAddress;
  synced_at: string | null;
  version: number;
  created_at: string;
  updated_at: string;
}

export interface Domain {
  id: string;
  name: string;
  tld: string;
  status: DomainStatus;
  sync_mode: string;
  holder: DomainHolder;
  provider_account_id: string | null;
  registrar: { id: string; name: string; account_label: string; /** true si se renueva por API en el registrador. */ api?: boolean } | null;
  customer_id: string | null;
  customer: { id: string; code: string; name: string } | null;
  service_id: string | null;
  service: { id: string; code: string; label: string; status: string } | null;
  registered_at: string | null;
  registry_expires_at: string | null;
  /** Vencimiento comercial (del servicio). */
  commercial_due_date: string | null;
  /** Días hasta el vencimiento real (negativo si ya pasó). */
  days_remaining: number | null;
  auto_renew: boolean;
  lock: boolean;
  dnssec: boolean;
  privacy: boolean;
  nameservers: string[];
  transfer_locked_until: string | null;
  last_synced_at: string | null;
  last_transfer_at: string | null;
  /** Solo en el detalle y únicamente si el usuario puede ver contactos. */
  contacts?: DomainContact[];
  version: number;
  created_at: string;
  updated_at: string;
}

export interface DomainSummary {
  total: number;
  expiring_30d: number;
  expired: number;
  holder_company: number;
  no_auto_renew: number;
}

export interface DomainFilters {
  search?: string;
  provider_account_id?: string;
  customer_id?: string;
  holder?: DomainHolder | '';
  status?: DomainStatus | '';
  expiring_30d?: boolean;
}

export interface DomainListParams {
  filter?: DomainFilters;
  sort?: string;
  cursor?: string | null;
  size?: number;
}

export interface DomainInput {
  name: string;
  holder: DomainHolder;
  tld?: string;
  provider_account_id?: string | null;
  customer_id?: string | null;
  service_id?: string | null;
  registered_at?: string | null;
  registry_expires_at?: string | null;
  transfer_locked_until?: string | null;
  auto_renew?: boolean;
  lock?: boolean;
  dnssec?: boolean;
  privacy?: boolean;
  nameservers?: string[];
  status?: DomainStatus;
}
export type DomainUpdateInput = Partial<DomainInput>;

export interface DomainContactInput {
  role: DomainContactRole;
  name: string;
  email: string;
  company?: string | null;
  phone?: string | null;
  address?: DomainContactAddress;
}
export type DomainContactUpdateInput = Partial<DomainContactInput>;

/** Dominio en el portal del cliente (solo lectura, sin datos de registrador/proveedor). */
export interface PortalDomain {
  id: string;
  name: string;
  tld: string;
  status: DomainStatus;
  registered_at: string | null;
  registry_expires_at: string | null;
  commercial_due_date: string | null;
  days_remaining: number | null;
  auto_renew: boolean;
  nameservers: string[];
  /** true si el cliente puede cambiar los DNS desde el portal. */
  can_manage_dns: boolean;
  /** DNS del hosting (opción "Usar los DNS de mi hosting"). */
  hosting_nameservers: string[];
  service: { id: string; code: string; label: string; status: string } | null;
}

export interface PortalNameserversInput { mode: 'hosting' | 'custom'; nameservers?: string[] }

/** Operaciones de dominio que el cliente puede pedir desde el portal (transfer_in lo registra soporte). */
export type PortalDomainOperationType = 'contact_change' | 'owner_change' | 'nameserver_change' | 'transfer_out' | 'renewal';
export type DomainOperationStatus = 'requested' | 'email_confirmed' | 'in_review' | 'sent' | 'completed' | 'rejected' | 'cancelled';

export interface PortalDomainOperation {
  id: string;
  domain_id: string;
  type: PortalDomainOperationType | 'transfer_in';
  status: DomainOperationStatus;
  confirmation_expires_at: string | null;
  email_confirmed_at: string | null;
  sent_at: string | null;
  completed_at: string | null;
  rejection_reason: string | null;
  created_at: string | null;
}

export interface PortalDomainOperationInput {
  type: PortalDomainOperationType;
  contacts?: DomainContactInput[];
  nameservers?: string[];
  new_holder?: Record<string, unknown>;
  accept_impact_warning?: boolean;
}

/** Operación de dominio en el PANEL (contrato `DomainOperation`, sin token ni idempotency_key). */
export interface DomainOperation {
  id: string;
  organization_id: string;
  domain_id: string;
  type: PortalDomainOperationType | 'transfer_in';
  status: DomainOperationStatus;
  payload: Record<string, unknown> | null;
  requested_by_user_id: string | null;
  requested_by_contact_id: string | null;
  confirmation_expires_at: string | null;
  email_confirmed_at: string | null;
  reviewed_by: string | null;
  reviewed_at: string | null;
  sent_at: string | null;
  completed_at: string | null;
  rejection_reason: string | null;
  one_time_link_id: string | null;
  task_id: string | null;
  version: number;
  created_at: string | null;
  updated_at: string | null;
}

export interface DomainOperationFilters { status?: DomainOperationStatus | ''; type?: string; domain_id?: string }

export interface DomainImportResult { total: number; created: number; skipped: number; failed: number }

interface Envelope<T> { data: T }
const enc = encodeURIComponent;

export type DomainLookupStatus = 'available' | 'registered' | 'reserved' | 'unknown';
export interface WhoisData { registrar: string | null; created_at: string | null; updated_at: string | null; expires_at: string | null; status: string[]; nameservers: string[]; dnssec: boolean | null }
/** Consulta del panel (GET /admin/whois). `managed`: el dominio ya está en el sistema. */
export interface WhoisResult {
  domain: string; tld: string; status: DomainLookupStatus; whois: WhoisData | null; protocol: 'rdap' | 'whois' | null; source: 'registry' | 'cache'; response_ms: number; checked_at: string;
  price: { currency: 'PEN' | 'USD'; register_minor: number; renew_minor: number | null; transfer_minor: number | null } | null;
  managed: { id: string; customer: { id: string; name: string } | null } | null;
}
/** Uso del buscador de dominios de las webs (whois_lookups): sin IP ni datos del titular. */
export interface WhoisUsage { id: string; brand_id: string; wp_site_id: string | null; visitor_hash: string; query_kind: 'availability' | 'whois' | 'suggestions'; domain_name: string; tld: string; result: DomainLookupStatus | 'unsupported' | 'rate_limited' | 'captcha_required'; captcha_verified: boolean; served_from_cache: boolean; response_ms: number | null; created_at: string }

export function createDomainsApi(http: HttpClient) {
  const base = '/api/v1/admin/domains';
  const opsBase = '/api/v1/admin/domain-operations';
  const unwrap = <T>(r: Envelope<T>) => r.data;
  return {
    list: (p: DomainListParams = {}) =>
      http.get<CursorPage<Domain>>(`${base}${toQuery({ ...p.filter, sort: p.sort, page: { size: p.size, cursor: p.cursor ?? undefined }, expiring_30d: p.filter?.expiring_30d ? '1' : undefined })}`),
    whois: (domain: string) => http.get<Envelope<WhoisResult[]>>(`/api/v1/admin/whois${toQuery({ domain })}`).then(unwrap),
    whoisUsage: (p: { q?: string; cursor?: string | null; size?: number; filter?: { result?: string; visitor_hash?: string } } = {}) =>
      http.get<CursorPage<WhoisUsage>>(`/api/v1/admin/whois-lookups${toQuery({ q: p.q, filter: p.filter, page: { size: p.size, cursor: p.cursor ?? undefined } })}`),
    summary: () => http.get<Envelope<DomainSummary>>(`${base}/summary`).then(unwrap),
    get: (id: string) => http.get<Envelope<Domain>>(`${base}/${enc(id)}`).then(unwrap),
    create: (input: DomainInput, idempotencyKey = newIdempotencyKey()) => http.post<Envelope<Domain>>(base, input, { idempotencyKey }).then(unwrap),
    /** PATCH con control de versión: 409 `version_conflict` si `version` quedó vieja. */
    update: (id: string, version: number, input: DomainUpdateInput) => http.patch<Envelope<Domain>>(`${base}/${enc(id)}`, { ...input, version }).then(unwrap),
    remove: (id: string) => http.delete<void>(`${base}/${enc(id)}`),
    renew: (id: string, years: number, version: number, idempotencyKey = newIdempotencyKey()) => http.post<Envelope<Domain> & { meta: { mode: 'registrar' | 'manual' } }>(`${base}/${enc(id)}/renew`, { years, version }, { idempotencyKey }).then((r) => ({ domain: r.data, mode: r.meta.mode })),
    contacts: (id: string) => http.get<Envelope<DomainContact[]>>(`${base}/${enc(id)}/contacts`).then(unwrap),
    createContact: (id: string, input: DomainContactInput) => http.post<Envelope<DomainContact>>(`${base}/${enc(id)}/contacts`, input).then(unwrap),
    updateContact: (id: string, contactId: string, version: number, input: DomainContactUpdateInput) =>
      http.patch<Envelope<DomainContact>>(`${base}/${enc(id)}/contacts/${enc(contactId)}`, { ...input, version }).then(unwrap),
    removeContact: (id: string, contactId: string) => http.delete<void>(`${base}/${enc(id)}/contacts/${enc(contactId)}`),

    /** Importa los dominios de una cuenta de registrador que aún no están en el sistema (quedan sin cliente). */
    importFromRegistrar: (accountId: string, idempotencyKey = newIdempotencyKey()) =>
      http.post<Envelope<DomainImportResult>>(`/api/v1/admin/provider-accounts/${enc(accountId)}/import-domains`, {}, { idempotencyKey }).then(unwrap),

    /** Portal del cliente: sus propios dominios (solo lectura). */
    portalList: (p: { size?: number; cursor?: string | null; sort?: string } = {}) =>
      http.get<CursorPage<PortalDomain>>(`/api/v1/portal/domains${toQuery({ sort: p.sort, page: { size: p.size, cursor: p.cursor ?? undefined } })}`),
    portalSetNameservers: (id: string, input: PortalNameserversInput, idempotencyKey = newIdempotencyKey()) =>
      http.post<Envelope<{ nameservers: string[] }>>(`/api/v1/portal/domains/${enc(id)}/nameservers`, input, { idempotencyKey }).then(unwrap),
    portalGet: (id: string) => http.get<Envelope<PortalDomain>>(`/api/v1/portal/domains/${enc(id)}`).then(unwrap),

    /** Operaciones de dominio del cliente (PRT). */
    portalOperations: (p: { size?: number; cursor?: string | null; sort?: string } = {}) =>
      http.get<CursorPage<PortalDomainOperation>>(`/api/v1/portal/domain-operations${toQuery({ sort: p.sort, page: { size: p.size, cursor: p.cursor ?? undefined } })}`),
    portalRequestOperation: (domainId: string, input: PortalDomainOperationInput, idempotencyKey = newIdempotencyKey()) =>
      http.post<Envelope<PortalDomainOperation>>(`/api/v1/portal/domains/${enc(domainId)}/operations`, input, { idempotencyKey }).then(unwrap),
    portalCancelOperation: (id: string) =>
      http.post<Envelope<PortalDomainOperation>>(`/api/v1/portal/domain-operations/${enc(id)}/cancel`, {}).then(unwrap),

    /** Panel (DOM): cola de operaciones de dominio y acciones de soporte. */
    operations: (p: { filter?: DomainOperationFilters; size?: number; cursor?: string | null; sort?: string } = {}) =>
      http.get<CursorPage<DomainOperation>>(`${opsBase}${toQuery({ ...p.filter, sort: p.sort, page: { size: p.size, cursor: p.cursor ?? undefined } })}`),
    operation: (id: string) => http.get<Envelope<DomainOperation>>(`${opsBase}/${enc(id)}`).then(unwrap),
    requestOperation: (domainId: string, input: PortalDomainOperationInput, idempotencyKey = newIdempotencyKey()) =>
      http.post<Envelope<DomainOperation>>(`${base}/${enc(domainId)}/operations`, input, { idempotencyKey }).then(unwrap),
    approveOperation: (id: string, version: number, idempotencyKey = newIdempotencyKey()) =>
      http.post<Envelope<DomainOperation>>(`${opsBase}/${enc(id)}/approve`, { version }, { idempotencyKey }).then(unwrap),
    completeOperation: (id: string, version: number, idempotencyKey = newIdempotencyKey()) =>
      http.post<Envelope<DomainOperation>>(`${opsBase}/${enc(id)}/complete`, { version }, { idempotencyKey }).then(unwrap),
    rejectOperation: (id: string, reason: string, version: number) =>
      http.post<Envelope<DomainOperation>>(`${opsBase}/${enc(id)}/reject`, { reason, version }).then(unwrap),
    cancelOperation: (id: string, version: number) =>
      http.post<Envelope<DomainOperation>>(`${opsBase}/${enc(id)}/cancel`, { version }).then(unwrap),

    /** Confirmación pública por token (sin sesión; RN-DOM-002). */
    confirmOperation: (token: string, decision: 'confirm' | 'deny') =>
      http.post<Envelope<{ ok: boolean; message: string }>>(`/api/v1/public/domain-operations/confirm`, { token, decision }).then(unwrap),
  };
}
