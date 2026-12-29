import { newIdempotencyKey, toQuery, type HttpClient } from './http';
import type { CursorPage, ListParams } from './customers';

export type ProviderType =
  | 'hosting' | 'server' | 'cloud' | 'registrar' | 'email' | 'ssl' | 'cdn'
  | 'bulk_email' | 'payment' | 'einvoice' | 'saas' | 'dns' | 'ai' | 'other';
export type ProviderOrigin = 'company' | 'customer';
export type ProviderStatus = 'active' | 'inactive';
export type ProviderAccountOwner = 'company' | 'customer';
export type ProviderAccountStatus = 'active' | 'suspended' | 'closed';

export interface Provider {
  id: string;
  code: string;
  name: string;
  type: ProviderType;
  origin: ProviderOrigin;
  portal_url: string | null;
  cost_currency: string;
  connector: string | null;
  status: ProviderStatus;
  notes_internal: string | null;
  sla_notes: string | null;
  customer_id: string | null;
  custom: Record<string, unknown>;
  version: number;
  created_at: string;
  updated_at: string;
  customer?: { id: string; code: string; name: string } | null;
  accounts?: ProviderAccount[];
}

export interface ProviderAccount {
  id: string;
  provider_id: string;
  label: string;
  external_account_id: string | null;
  owner: ProviderAccountOwner;
  customer_id: string | null;
  connector: string | null;
  connector_enabled: boolean;
  write_enabled: boolean;
  capabilities: Record<string, unknown>;
  renewal_date: string | null;
  cost_minor: number | null;
  cost_currency: string | null;
  billing_cycle: string | null;
  status: ProviderAccountStatus;
  last_synced_at: string | null;
  last_tested_at: string | null;
  version: number;
  created_at: string;
  updated_at: string;
  provider?: { id: string; code: string; name: string } | null;
}

export type ProviderInput = {
  code: string;
  name: string;
  type: ProviderType;
  origin?: ProviderOrigin;
  portal_url?: string | null;
  cost_currency?: string;
  connector?: string | null;
  status?: ProviderStatus;
  notes_internal?: string | null;
  sla_notes?: string | null;
  customer_id?: string | null;
  custom?: Record<string, unknown>;
};
export type ProviderUpdateInput = Partial<ProviderInput>;

export type ProviderAccountInput = {
  label: string;
  external_account_id?: string | null;
  owner?: ProviderAccountOwner;
  customer_id?: string | null;
  connector?: string | null;
  connector_enabled?: boolean;
  write_enabled?: boolean;
  renewal_date?: string | null;
  cost_minor?: number | null;
  cost_currency?: string | null;
  billing_cycle?: string | null;
  status?: ProviderAccountStatus;
  custom?: Record<string, unknown>;
};
export type ProviderAccountUpdateInput = Partial<ProviderAccountInput>;

export interface ProviderFilters {
  type?: ProviderType | '';
  status?: ProviderStatus | '';
  origin?: ProviderOrigin | '';
  customer_id?: string;
}

/** Conteos para la franja de resumen del listado de proveedores. */
export interface ProviderSummary { total: number; active: number; inactive: number; customer_origin: number; }

/** Cuenta de proveedor con los datos de su integración (las credenciales nunca se devuelven). */
export interface ProviderAccountIntegrationData {
  id: string;
  label: string;
  provider_id: string;
  connector: string | null;
  connector_enabled: boolean;
  write_enabled: boolean;
  capabilities: string[];
  last_test_result: Record<string, unknown> | null;
  last_tested_at: string | null;
  last_synced_at: string | null;
  status: ProviderAccountStatus;
  version: number;
  provider?: { id: string; code: string; name: string; type: ProviderType } | null;
}
export interface ProviderAccountIntegration {
  data: ProviderAccountIntegrationData;
  meta: { has_credentials: boolean; supported: Record<string, string[]> };
}
export interface ProviderIntegrationInput {
  connector?: string | null;
  connector_enabled?: boolean;
  write_enabled?: boolean;
  /** Solo escritura: nunca se devuelve. Enviar todos los campos del conector. */
  credentials?: Record<string, string>;
}
export interface ProviderConnectionTest { ok: boolean; capabilities?: string[]; count?: number | null; version?: string | null; error?: string | null }
/** Conexión guiada de Mercado Pago (historia 554). */
export interface CardGatewayStatus { connected: boolean; sandbox: boolean; account_id: string | null; last_tested_at: string | null }
export interface CardGatewayConnectResult { connected: boolean; sandbox: boolean; account_id: string; test: ProviderConnectionTest }
export interface EInvoiceStatus { connected: boolean; connector: string | null; account_id: string | null; last_tested_at: string | null }
export interface EInvoiceConnectResult { connected: boolean; connector: string; account_id: string; test: ProviderConnectionTest }
export interface ProviderSyncResult { ok: boolean; domains?: number; updated?: number; failed?: number; error?: string }

interface Envelope<T> { data: T }
const enc = encodeURIComponent;

export function createProvidersApi(http: HttpClient) {
  const base = '/api/v1/admin/providers';
  const unwrap = <T>(r: Envelope<T>) => r.data;
  return {
    list: (params: ListParams & { filter?: ProviderFilters } = {}) =>
      http.get<CursorPage<Provider>>(`${base}${toQuery({ q: params.q, sort: params.sort, page: { size: params.size, cursor: params.cursor ?? undefined }, filter: params.filter })}`),
    summary: () => http.get<Envelope<ProviderSummary>>(`${base}/summary`).then(unwrap),
    get: (id: string) => http.get<Envelope<Provider>>(`${base}/${enc(id)}`).then(unwrap),
    create: (input: ProviderInput, idempotencyKey = newIdempotencyKey()) => http.post<Envelope<Provider>>(base, input, { idempotencyKey }).then(unwrap),
    update: (id: string, version: number, input: ProviderUpdateInput) => http.patch<Envelope<Provider>>(`${base}/${enc(id)}`, { ...input, version }).then(unwrap),
    remove: (id: string, version: number) => http.delete<void>(`${base}/${enc(id)}`, { version }),
    // Cuentas del proveedor
    accounts: (providerId: string, params: ListParams = {}) =>
      http.get<CursorPage<ProviderAccount>>(`${base}/${enc(providerId)}/accounts${toQuery({ q: params.q, sort: params.sort, page: { size: params.size, cursor: params.cursor ?? undefined } })}`),
    getAccount: (id: string) => http.get<Envelope<ProviderAccount>>(`/api/v1/admin/provider-accounts/${enc(id)}`).then(unwrap),
    createAccount: (providerId: string, input: ProviderAccountInput, idempotencyKey = newIdempotencyKey()) =>
      http.post<Envelope<ProviderAccount>>(`${base}/${enc(providerId)}/accounts`, input, { idempotencyKey }).then(unwrap),
    updateAccount: (id: string, version: number, input: ProviderAccountUpdateInput) =>
      http.patch<Envelope<ProviderAccount>>(`/api/v1/admin/provider-accounts/${enc(id)}`, { ...input, version }).then(unwrap),
    removeAccount: (id: string, version: number) => http.delete<void>(`/api/v1/admin/provider-accounts/${enc(id)}`, { version }),
    // Integración con el servicio externo (registradores)
    getIntegration: (id: string) => http.get<ProviderAccountIntegration>(`/api/v1/admin/provider-accounts/${enc(id)}/integration`),
    putIntegration: (id: string, version: number, input: ProviderIntegrationInput) =>
      http.put<ProviderAccountIntegration>(`/api/v1/admin/provider-accounts/${enc(id)}/integration`, { ...input, version }),
    testConnection: (id: string) => http.post<Envelope<ProviderConnectionTest>>(`/api/v1/admin/provider-accounts/${enc(id)}/test-connection`, {}).then(unwrap),
    syncAccount: (id: string) => http.post<Envelope<ProviderSyncResult>>(`/api/v1/admin/provider-accounts/${enc(id)}/sync`, {}).then(unwrap),
    cardGateway: {
      status: () => http.get<Envelope<CardGatewayStatus>>('/api/v1/admin/providers/card-gateway').then(unwrap),
      connect: (accessToken: string, webhookSecret: string) =>
        http.post<Envelope<CardGatewayConnectResult>>('/api/v1/admin/providers/card-gateway/connect', { access_token: accessToken, webhook_secret: webhookSecret }, { idempotencyKey: newIdempotencyKey() }).then(unwrap),
    },
    // Conexión guiada de facturación electrónica (historia 556): Nubefact recomendado.
    eInvoice: {
      status: () => http.get<Envelope<EInvoiceStatus> & { meta: { connectors: string[]; fields: Record<string, string[]> } }>('/api/v1/admin/providers/einvoice'),
      connect: (connector: string, credentials: Record<string, string>) =>
        http.post<Envelope<EInvoiceConnectResult>>('/api/v1/admin/providers/einvoice/connect', { connector, credentials }, { idempotencyKey: newIdempotencyKey() }).then(unwrap),
    },
  };
}
