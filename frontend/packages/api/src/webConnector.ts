import { newIdempotencyKey, toQuery, type HttpClient } from './http';
import type { CursorPage, ListParams } from './customers';
import { apiLabels } from './labels';

/** M-WCN: bandeja «Solicitudes web» (/api/v1/admin/web-connector/form-submissions). */
export type WebSubmissionStatus = 'received' | 'routed' | 'failed' | 'spam';

export const WEB_SUBMISSION_STATUS_LABELS = apiLabels<WebSubmissionStatus>('webSubmissionStatus', ['received', 'routed', 'failed', 'spam']);

export interface WebSubmissionPayload {
  name?: string;
  email?: string;
  phone?: string;
  company?: string;
  message?: string;
  source?: string;
  [k: string]: unknown;
}

export interface WebSubmission {
  id: string;
  web_form_id: string;
  form_code: string | null;
  form_name: string | null;
  brand_id: string;
  brand_name: string | null;
  wp_site_id: string | null;
  payload: WebSubmissionPayload;
  file_ids: string[];
  consent_given: boolean;
  consent_text: string | null;
  captcha_verified_at: string | null;
  page_url: string | null;
  /** UTM: source, medium, campaign, term, content. */
  attribution: Record<string, string> | unknown[];
  status: WebSubmissionStatus;
  lead_id: string | null;
  ticket_id: string | null;
  emailed_at: string | null;
  routed_at: string | null;
  last_error: string | null;
  version: number;
  created_at: string;
  updated_at: string;
}

export interface WebSubmissionFilters {
  /** Uno o varios estados separados por coma; vacío = todo menos spam. */
  status?: string;
  form_code?: string;
  brand_id?: string;
}

export type WebSubmissionSummary = Record<WebSubmissionStatus, number>;

export interface WebSubmissionChange {
  status: 'received' | 'spam' | 'routed';
  version: number;
  lead_id?: string | null;
  ticket_id?: string | null;
}

export type WpSiteStatus = 'pending' | 'active' | 'disabled';
/** `wordpress` = plugin Hub Connector; `embed` = web a medida con hub-embed.js (docs/15). */
export type WpSiteKind = 'wordpress' | 'embed';
export type WpTokenScope = 'read' | 'embed';
export interface WpSite {
  id: string; organization_id: string; brand_id: string; name: string; base_url: string; kind: WpSiteKind;
  network_site_id: number | null; webhook_url: string | null; allowed_origins: string[];
  thank_you_url: string | null; status: WpSiteStatus; webhook_secret_id?: string;
  plugin_version: string | null; wordpress_version: string | null; disabled_reason: string | null;
  has_webhook_secret: boolean; last_seen_at: string | null; last_invalidation_at: string | null;
  version: number; created_at: string; updated_at: string; created_by: string | null; updated_by: string | null;
}
export interface WpSiteInput {
  brand_id: string; name: string; base_url: string; kind?: WpSiteKind; network_site_id?: number | null;
  webhook_url?: string | null; allowed_origins?: string[]; thank_you_url?: string | null;
}
export interface WpSiteFilters { brand_id?: string; status?: WpSiteStatus; }
export interface WpSiteToken {
  id: string; organization_id: string; wp_site_id: string; name: string; scope: WpTokenScope;
  token_last_four: string; expires_at: string | null; last_used_at: string | null; revoked_at: string | null;
  revoked_by: string | null; revoke_reason: string | null; version: number; created_at: string; updated_at: string;
  created_by: string | null; updated_by: string | null; token?: string;
}
export interface WpSiteTokenInput { name: string; scope?: WpTokenScope; }
export interface WpCacheInvalidation {
  id: string; organization_id: string; wp_site_id: string; event_id: string;
  scope: string; keys: string[]; trigger_event: string | null; status: 'pending' | 'delivered' | 'failed';
  attempts: number; response_status: number | null; last_error: string | null;
  next_retry_at: string | null; delivered_at: string | null; requested_by: string | null;
  version: number; created_at: string; updated_at: string; created_by: string | null; updated_by: string | null;
}
export interface WpCacheInvalidationFilters { wp_site_id?: string; status?: 'pending' | 'delivered' | 'failed'; scope?: string; }
export type WpCacheInvalidationInput = { scope: string; keys?: string[] } & ({ wp_site_id: string; brand_id?: never } | { brand_id: string; wp_site_id?: never });
export interface WpWebhookSecret { webhook_secret: string; previous_secret_valid_until: string | null; }

interface Envelope<T> {
  data: T;
}

const enc = encodeURIComponent;

export type WebFormStatus = 'draft' | 'active' | 'inactive';
export type WebFormDestination = 'lead' | 'ticket' | 'email';
export type WebFieldType = 'text' | 'textarea' | 'email' | 'phone' | 'select' | 'checkboxes' | 'file';
export type WebFieldMapsTo = 'name' | 'email' | 'phone' | 'company' | 'subject' | 'message';

export interface WebFormFieldDef {
  id?: string;
  key: string;
  label: Record<string, string>;
  help_text?: Record<string, string>;
  field_type: WebFieldType;
  is_required?: boolean;
  options?: { value: string; label: Record<string, string> }[];
  validation?: Record<string, unknown>;
  maps_to?: WebFieldMapsTo | null;
}

export interface WebForm {
  id: string;
  brand_id: string;
  code: string;
  name: string;
  status: WebFormStatus;
  destination: WebFormDestination;
  lead_channel_id: string | null;
  ticket_type: string | null;
  ticket_department: string | null;
  notify_email: string | null;
  owner_user_id: string | null;
  consent_required: boolean;
  consent_purpose: 'marketing' | 'privacy' | null;
  consent_text: Record<string, string>;
  captcha_required: boolean;
  success_message: Record<string, string>;
  redirect_url: string | null;
  fields_count?: number;
  fields?: WebFormFieldDef[];
  version: number;
}

export interface WebFormInput {
  brand_id: string;
  code: string;
  name: string;
  status?: WebFormStatus;
  destination: WebFormDestination;
  notify_email?: string | null;
  consent_required?: boolean;
  consent_purpose?: 'marketing' | 'privacy' | null;
  consent_text?: Record<string, string>;
  success_message?: Record<string, string>;
  redirect_url?: string | null;
  fields: WebFormFieldDef[];
}

export type LegalKind = 'terms' | 'privacy' | 'refunds' | 'sla' | 'acceptable_use' | 'legal_notice';
export type LegalVersionStatus = 'draft' | 'published' | 'superseded';

export interface LegalVersion {
  id: string;
  version_number: number;
  version_label: string;
  body: string;
  change_summary: string | null;
  legal_reviewed_by: string | null;
  legal_reviewed_at: string | null;
  effective_at: string | null;
  status: LegalVersionStatus;
  published_at: string | null;
  superseded_at: string | null;
  version: number;
}

export interface LegalDocument {
  id: string;
  brand_id: string;
  kind: LegalKind;
  product_category_id: string | null;
  locale: string;
  title: string;
  slug: string;
  published_version_id: string | null;
  published_label?: string | null;
  effective_at?: string | null;
  versions_count?: number;
  versions?: LegalVersion[];
  version: number;
}

export interface LegalDocumentInput {
  brand_id: string;
  kind: LegalKind;
  locale?: string;
  title: string;
  slug: string;
  version_label: string;
  body: string;
  change_summary?: string | null;
}

export interface LegalVersionInput {
  version_label: string;
  body: string;
  change_summary?: string | null;
}

/** Documento legal vigente de la marca del cliente, visto desde el portal. */
export interface PortalLegalDoc {
  slug: string;
  kind: string;
  title: string;
  version_id: string;
  version_label: string;
  effective_at: string | null;
  accepted: boolean;
}

export type SiteTemplateSegment = 'smb_b2b' | 'cloud_vps' | 'entrepreneurs' | 'education' | 'agency' | 'enterprise';
export type SiteTemplateStatus = 'draft' | 'published' | 'retired';
export type SiteTemplateVersionStatus = 'draft' | 'published' | 'superseded';
export type SiteTemplateInstallStatus = 'queued' | 'provisioning' | 'preview_ready' | 'published' | 'failed' | 'cancelled';

export interface SiteTemplateVersion {
  id: string;
  version_label: string;
  manifest: Record<string, unknown>;
  package_file_id: string | null;
  changelog: string | null;
  status: SiteTemplateVersionStatus;
  published_at: string | null;
  version: number;
}

export interface SiteTemplate {
  id: string;
  code: string;
  name: string;
  segment: SiteTemplateSegment;
  description: string | null;
  preview_file_id: string | null;
  status: SiteTemplateStatus;
  sort_order: number;
  versions_count?: number;
  versions?: SiteTemplateVersion[];
  version: number;
  created_at: string;
  updated_at: string;
}

export interface SiteTemplateInput { code: string; name: string; segment: SiteTemplateSegment; description?: string | null; sort_order?: number }
export interface SiteTemplateChange { name?: string; segment?: SiteTemplateSegment; description?: string | null; sort_order?: number; status?: 'published' | 'retired' }
export interface SiteTemplateVersionInput { version_label: string; manifest?: Record<string, unknown>; package_file_id?: string | null; changelog?: string | null }
export interface SiteTemplateFilters { segment?: SiteTemplateSegment; status?: SiteTemplateStatus }

export interface SiteTemplateInstall {
  id: string;
  brand_id: string;
  brand_name?: string | null;
  site_template_version_id: string;
  template_name?: string | null;
  version_label?: string | null;
  published_url: string | null;
  brand_theme_version_id: string | null;
  status: SiteTemplateInstallStatus;
  preview_url: string | null;
  steps: unknown[];
  attempts: number;
  error_message: string | null;
  started_at: string | null;
  finished_at: string | null;
  published_at: string | null;
  version: number;
  created_at: string;
  updated_at: string;
}

export interface SiteTemplateInstallFilters { brand_id?: string; status?: SiteTemplateInstallStatus }
export interface SiteTemplateInstallChange { status: 'provisioning' | 'preview_ready' | 'failed' | 'cancelled'; preview_url?: string | null; steps?: unknown[]; error_message?: string | null }
export interface SiteTemplatePublishResult { install: SiteTemplateInstall; published_url: string }

/* --- "Mi sitio": el inquilino edita y publica su sitio comercial (fase 2) --- */
export type MySiteFieldType = 'text' | 'textarea' | 'lista' | 'pares' | 'si_no' | 'imagen';
export interface MySiteField { key: string; label: string; type: MySiteFieldType; default: MySiteValue }
export interface MySiteSection { key: string; titulo: string; campos: MySiteField[] }
export interface MySitePair { titulo: string; texto: string }
export type MySiteValue = string | string[] | boolean | MySitePair[];
export type MySiteContent = Record<string, Record<string, MySiteValue>>;
export interface MySiteTemplate { code: string; name: string; segment: SiteTemplateSegment; description: string | null; version_id: string; version_label: string; design: { estilo?: string; portada?: string } }
/** Qué le falta a la empresa para cobrar en línea. `screen`: pantalla del panel donde se resuelve. */
export interface OnlineSalesReadiness { ready: boolean; items: { key: string; title: string; done: boolean; help: string; screen: string | null }[] }
/** Estado de publicación de la tienda (historia 558). */
export interface StorePublishStatus {
  published: boolean;
  can_publish: boolean;
  ready: boolean;
  store_url: string | null;
  site_published: boolean;
  has_publishable_key: boolean;
  missing: { key: string; title: string; screen: string | null }[];
  items: OnlineSalesReadiness['items'];
}
export interface MySite {
  id: string;
  status: SiteTemplateInstallStatus;
  brand: { id: string; name: string; domain: string | null } | null;
  template_name: string | null;
  template_code: string | null;
  template_version_id: string;
  /** Vacío en las plantillas antiguas, de una sola página. */
  design: { estilo?: string; portada?: string };
  upgrade_version_id: string | null;
  has_unpublished_changes: boolean;
  segment: SiteTemplateSegment | null;
  version_label: string | null;
  schema: MySiteSection[];
  image_base_url: string;
  content: MySiteContent;
  published_content: MySiteContent;
  is_published: boolean;
  content_published_at: string | null;
  /** Vista previa del borrador (URL firmada) y URL del sitio ya publicado. */
  render_preview_url: string;
  render_public_url: string;
  preview_url: string | null;
  published_url: string | null;
  version: number;
  updated_at: string | null;
}

export type SiteCodeBlockKind = 'javascript' | 'css';
export type SiteCodeBlockPlacement = 'head' | 'body_end';
/** Bloque de código de terceros (analítica, píxel, chat, CSS) del sitio propio del inquilino. */
export interface SiteCodeBlock {
  id: string;
  name: string;
  kind: SiteCodeBlockKind;
  placement: SiteCodeBlockPlacement;
  position: number;
  code: string;
  is_active: boolean;
  version: number;
  created_at: string | null;
  updated_at: string | null;
}
export interface SiteCodeBlockInput {
  name: string;
  kind: SiteCodeBlockKind;
  placement: SiteCodeBlockPlacement;
  position?: number;
  code: string;
  is_active?: boolean;
}

export function createWebConnectorApi(http: HttpClient) {
  const base = '/api/v1/admin/web-connector/form-submissions';
  const sitesBase = '/api/v1/admin/web-connector/sites';
  const tplBase = '/api/v1/admin/web-connector/site-templates';
  const instBase = '/api/v1/admin/web-connector/site-template-installs';
  const mySiteBase = '/api/v1/admin/web-connector/my-site';
  const cacheBase = '/api/v1/admin/web-connector/cache-invalidations';
  const unwrap = <T>(r: Envelope<T>) => r.data;
  return {
    submissions: {
      list: (params: ListParams & { filter?: WebSubmissionFilters } = {}) =>
        http.get<CursorPage<WebSubmission>>(`${base}${toQuery({ q: params.q, sort: params.sort, page: { size: params.size, cursor: params.cursor ?? undefined }, filter: params.filter })}`),
      summary: () => http.get<Envelope<WebSubmissionSummary>>(`${base}/summary`).then(unwrap),
      get: (id: string) => http.get<Envelope<WebSubmission>>(`${base}/${enc(id)}`).then(unwrap),
      update: (id: string, change: WebSubmissionChange) => http.patch<Envelope<WebSubmission>>(`${base}/${enc(id)}`, change).then(unwrap),
    },
    sites: {
      list: (params: ListParams & { filter?: WpSiteFilters } = {}) => http.get<CursorPage<WpSite>>(`${sitesBase}${toQuery({ q: params.q, sort: params.sort, page: { size: params.size, cursor: params.cursor ?? undefined }, filter: params.filter })}`),
      create: (input: WpSiteInput) => http.post<Envelope<WpSite>>(sitesBase, input, { idempotencyKey: newIdempotencyKey() }).then(unwrap),
      get: (id: string) => http.get<Envelope<WpSite>>(`${sitesBase}/${enc(id)}`).then(unwrap),
      update: (id: string, version: number, input: Partial<WpSiteInput>) => http.patch<Envelope<WpSite>>(`${sitesBase}/${enc(id)}`, { ...input, version }).then(unwrap),
      remove: (id: string) => http.delete<void>(`${sitesBase}/${enc(id)}`),
      rotateSecret: (id: string) => http.post<Envelope<WpWebhookSecret>>(`${sitesBase}/${enc(id)}/webhook-secret`).then(unwrap),
      testWebhook: (id: string) => http.post<Envelope<WpCacheInvalidation>>(`${sitesBase}/${enc(id)}/test-webhook`).then(unwrap),
      activate: (id: string, version: number) => http.post<Envelope<WpSite>>(`${sitesBase}/${enc(id)}/activate`, { version }, { idempotencyKey: newIdempotencyKey() }).then(unwrap),
      disable: (id: string, version: number, reason: string) => http.post<Envelope<WpSite>>(`${sitesBase}/${enc(id)}/disable`, { version, reason }, { idempotencyKey: newIdempotencyKey() }).then(unwrap),
    },
    tokens: {
      list: (siteId: string, params: ListParams = {}) => http.get<CursorPage<WpSiteToken>>(`${sitesBase}/${enc(siteId)}/tokens${toQuery({ q: params.q, sort: params.sort, page: { size: params.size, cursor: params.cursor ?? undefined } })}`),
      create: (siteId: string, input: WpSiteTokenInput) => http.post<Envelope<WpSiteToken>>(`${sitesBase}/${enc(siteId)}/tokens`, input).then(unwrap),
      remove: (siteId: string, tokenId: string, reason: string) => http.delete<void>(`${sitesBase}/${enc(siteId)}/tokens/${enc(tokenId)}`, { reason }),
    },
    cacheInvalidations: {
      list: (params: ListParams & { filter?: WpCacheInvalidationFilters } = {}) => http.get<CursorPage<WpCacheInvalidation>>(`${cacheBase}${toQuery({ q: params.q, sort: params.sort, page: { size: params.size, cursor: params.cursor ?? undefined }, filter: params.filter })}`),
      create: (input: WpCacheInvalidationInput) => http.post<Envelope<WpCacheInvalidation[]>>(cacheBase, input, { idempotencyKey: newIdempotencyKey() }).then(unwrap),
      retry: (id: string) => http.post<Envelope<WpCacheInvalidation>>(`${cacheBase}/${enc(id)}/retry`, {}, { idempotencyKey: newIdempotencyKey() }).then(unwrap),
    },
    forms: {
      list: (brandId?: string) => http.get<CursorPage<WebForm>>(`/api/v1/admin/web-connector/forms${toQuery({ filter: brandId ? { brand_id: brandId } : undefined, page: { size: 100 } })}`),
      get: (id: string) => http.get<Envelope<WebForm>>(`/api/v1/admin/web-connector/forms/${enc(id)}`).then(unwrap),
      create: (input: WebFormInput) => http.post<Envelope<WebForm>>('/api/v1/admin/web-connector/forms', input, { idempotencyKey: newIdempotencyKey() }).then(unwrap),
      update: (id: string, version: number, input: Partial<WebFormInput>) => http.patch<Envelope<WebForm>>(`/api/v1/admin/web-connector/forms/${enc(id)}`, { ...input, version }).then(unwrap),
      remove: (id: string) => http.delete<void>(`/api/v1/admin/web-connector/forms/${enc(id)}`),
    },
    legalDocuments: {
      list: (brandId?: string) => http.get<CursorPage<LegalDocument>>(`/api/v1/admin/web-connector/legal-documents${toQuery({ filter: brandId ? { brand_id: brandId } : undefined, page: { size: 100 } })}`),
      get: (id: string) => http.get<Envelope<LegalDocument>>(`/api/v1/admin/web-connector/legal-documents/${enc(id)}`).then(unwrap),
      create: (input: LegalDocumentInput) => http.post<Envelope<LegalDocument>>('/api/v1/admin/web-connector/legal-documents', input, { idempotencyKey: newIdempotencyKey() }).then(unwrap),
      // Crear términos / privacidad / reembolsos desde plantilla editable (historia 557).
      fromTemplate: (brandId: string, kind: 'terms' | 'privacy' | 'refunds') => http.post<Envelope<LegalDocument> & { meta: { already_exists: boolean } }>('/api/v1/admin/web-connector/legal-documents/from-template', { brand_id: brandId, kind }, { idempotencyKey: newIdempotencyKey() }),
      update: (id: string, version: number, input: { title?: string; slug?: string }) => http.patch<Envelope<LegalDocument>>(`/api/v1/admin/web-connector/legal-documents/${enc(id)}`, { ...input, version }).then(unwrap),
      remove: (id: string) => http.delete<void>(`/api/v1/admin/web-connector/legal-documents/${enc(id)}`),
      createVersion: (id: string, input: LegalVersionInput) => http.post<Envelope<LegalDocument> & { meta: { version_id: string } }>(`/api/v1/admin/web-connector/legal-documents/${enc(id)}/versions`, input, { idempotencyKey: newIdempotencyKey() }),
      updateVersion: (id: string, vid: string, version: number, input: Partial<LegalVersionInput> & { legal_reviewed_by?: string | null }) => http.patch<Envelope<LegalDocument>>(`/api/v1/admin/web-connector/legal-documents/${enc(id)}/versions/${enc(vid)}`, { ...input, version }).then(unwrap),
      removeVersion: (id: string, vid: string) => http.delete<void>(`/api/v1/admin/web-connector/legal-documents/${enc(id)}/versions/${enc(vid)}`),
      publishVersion: (id: string, vid: string, version: number, input: { legal_reviewed_by: string; effective_at: string }) => http.post<Envelope<LegalDocument>>(`/api/v1/admin/web-connector/legal-documents/${enc(id)}/versions/${enc(vid)}/publish`, { ...input, version }, { idempotencyKey: newIdempotencyKey() }).then(unwrap),
    },
    siteTemplates: {
      list: (params: ListParams & { filter?: SiteTemplateFilters } = {}) => http.get<CursorPage<SiteTemplate>>(`${tplBase}${toQuery({ q: params.q, sort: params.sort, page: { size: params.size, cursor: params.cursor ?? undefined }, filter: params.filter })}`),
      get: (id: string) => http.get<Envelope<SiteTemplate>>(`${tplBase}/${enc(id)}`).then(unwrap),
      create: (input: SiteTemplateInput) => http.post<Envelope<SiteTemplate>>(tplBase, input, { idempotencyKey: newIdempotencyKey() }).then(unwrap),
      update: (id: string, version: number, input: SiteTemplateChange) => http.patch<Envelope<SiteTemplate>>(`${tplBase}/${enc(id)}`, { ...input, version }).then(unwrap),
      remove: (id: string) => http.delete<void>(`${tplBase}/${enc(id)}`),
      createVersion: (id: string, input: SiteTemplateVersionInput) => http.post<Envelope<SiteTemplate> & { meta: { version_id: string } }>(`${tplBase}/${enc(id)}/versions`, input, { idempotencyKey: newIdempotencyKey() }),
      updateVersion: (id: string, vid: string, version: number, input: Partial<SiteTemplateVersionInput>) => http.patch<Envelope<SiteTemplate>>(`${tplBase}/${enc(id)}/versions/${enc(vid)}`, { ...input, version }).then(unwrap),
      removeVersion: (id: string, vid: string) => http.delete<void>(`${tplBase}/${enc(id)}/versions/${enc(vid)}`),
      publishVersion: (id: string, vid: string, version: number) => http.post<Envelope<SiteTemplate>>(`${tplBase}/${enc(id)}/versions/${enc(vid)}/publish`, { version }, { idempotencyKey: newIdempotencyKey() }).then(unwrap),
    },
    siteTemplateInstalls: {
      list: (params: ListParams & { filter?: SiteTemplateInstallFilters } = {}) => http.get<CursorPage<SiteTemplateInstall>>(`${instBase}${toQuery({ q: params.q, sort: params.sort, page: { size: params.size, cursor: params.cursor ?? undefined }, filter: params.filter })}`),
      get: (id: string) => http.get<Envelope<SiteTemplateInstall>>(`${instBase}/${enc(id)}`).then(unwrap),
      create: (input: { brand_id: string; site_template_version_id: string }, idempotencyKey = newIdempotencyKey()) => http.post<Envelope<SiteTemplateInstall>>(instBase, { ...input, idempotency_key: idempotencyKey }, { idempotencyKey }).then(unwrap),
      update: (id: string, version: number, input: SiteTemplateInstallChange) => http.patch<Envelope<SiteTemplateInstall>>(`${instBase}/${enc(id)}`, { ...input, version }).then(unwrap),
      /** Publica el sitio de la marca y devuelve su URL (renderizado por NubeConecta, sin WordPress). */
      publish: (id: string, version: number, input: { base_url: string; site_name?: string }): Promise<SiteTemplatePublishResult> =>
        http.post<Envelope<SiteTemplateInstall> & { meta: { published_url: string } }>(`${instBase}/${enc(id)}/publish`, { ...input, version }, { idempotencyKey: newIdempotencyKey() })
          .then((r) => ({ install: r.data, published_url: r.meta.published_url })),
    },
    /** "Mi sitio": el propio inquilino ve, edita y publica su sitio comercial. */
    mySite: {
      get: () => http.get<Envelope<MySite>>(mySiteBase).then(unwrap),
      templates: () => http.get<Envelope<MySiteTemplate[]>>(`${mySiteBase}/templates`).then(unwrap),
      /** Logotipo o foto: devuelve el id que se guarda en el campo. */
      uploadImage: (file: File, use: 'logo' | 'photo') => { const f = new FormData(); f.append('file', file); f.append('use', use); return http.post<Envelope<{ id: string; url: string }>>(`${mySiteBase}/images`, f).then(unwrap); },
      /** Elige o cambia la plantilla del borrador; lo publicado no cambia. */
      chooseTemplate: (versionId: string, version?: number) => http.put<Envelope<MySite>>(`${mySiteBase}/template`, { site_template_version_id: versionId, version }).then(unwrap),
      saveContent: (version: number, content: MySiteContent) => http.put<Envelope<MySite>>(`${mySiteBase}/content`, { version, content }).then(unwrap),
      publish: (version: number) => http.post<Envelope<MySite>>(`${mySiteBase}/publish`, { version }, { idempotencyKey: newIdempotencyKey() }).then(unwrap),
      /** Bloques de código de terceros, inyectados solo en el sitio público publicado. */
      codeBlocks: {
        list: () => http.get<Envelope<SiteCodeBlock[]>>(`${mySiteBase}/code-blocks`).then(unwrap),
        create: (input: SiteCodeBlockInput) =>
          http.post<Envelope<SiteCodeBlock>>(`${mySiteBase}/code-blocks`, input, { idempotencyKey: newIdempotencyKey() }).then(unwrap),
        update: (id: string, version: number, input: SiteCodeBlockInput) =>
          http.patch<Envelope<SiteCodeBlock>>(`${mySiteBase}/code-blocks/${id}`, { version, ...input }).then(unwrap),
        remove: (id: string, version: number) => http.delete<void>(`${mySiteBase}/code-blocks/${id}`, { version }),
      },
    },
    salesReadiness: () => http.get<Envelope<OnlineSalesReadiness>>('/api/v1/admin/web-connector/online-sales/readiness').then(unwrap),
    // Publicar la tienda en un paso (historia 558).
    storePublish: {
      status: () => http.get<Envelope<StorePublishStatus>>('/api/v1/admin/web-connector/online-sales/store').then(unwrap),
      publish: () => http.post<Envelope<StorePublishStatus>>('/api/v1/admin/web-connector/online-sales/store/publish', {}, { idempotencyKey: newIdempotencyKey() }).then(unwrap),
      unpublish: () => http.post<Envelope<StorePublishStatus>>('/api/v1/admin/web-connector/online-sales/store/unpublish', {}, { idempotencyKey: newIdempotencyKey() }).then(unwrap),
    },
    /** Portal del cliente: documentos legales vigentes de su marca y su aceptación. */
    portalLegal: {
      list: () => http.get<Envelope<PortalLegalDoc[]>>('/api/v1/portal/legal-documents').then(unwrap),
      accept: (versionId: string) => http.post<Envelope<{ accepted: boolean }>>('/api/v1/portal/legal-acceptances', { version_id: versionId }).then(unwrap),
    },
  };
}
