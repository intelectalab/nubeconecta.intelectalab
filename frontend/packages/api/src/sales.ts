import { newIdempotencyKey, toQuery, type EmailOutcome, type HttpClient } from './http';
import type { CursorPage, ListParams } from './customers';

/** M-SAL: CRM básico (/api/v1/admin/leads) y «Convertir en prospecto» de la bandeja de solicitudes web. */
export type LeadStatus = 'open' | 'won' | 'lost';
export type StageOutcome = 'open' | 'won' | 'lost';
export type LeadActivityType = 'call' | 'whatsapp' | 'email' | 'meeting' | 'note' | 'follow_up';
export type StageChangeSource = 'board_drag' | 'form' | 'created' | 'conversion' | 'automation' | 'api';

export const LEAD_STATUS_LABELS: Record<LeadStatus, string> = { open: 'Abierto', won: 'Ganado', lost: 'Perdido' };
export const LEAD_ACTIVITY_LABELS: Record<LeadActivityType, string> = {
  call: 'Llamada',
  whatsapp: 'WhatsApp',
  email: 'Correo',
  meeting: 'Reunión',
  note: 'Nota',
  follow_up: 'Seguimiento',
};

export interface PipelineStage {
  id: string;
  code: string;
  name: string;
  outcome: StageOutcome;
  sort_order: number;
  probability: number | null;
}

export interface Lead {
  id: string;
  code: string;
  name: string;
  company_name: string | null;
  email: string | null;
  phone: string | null;
  brand_id: string;
  brand_name: string | null;
  lead_channel_id: string;
  channel_code: string | null;
  channel_name: string | null;
  pipeline_stage_id: string;
  stage_name: string | null;
  stage_outcome: StageOutcome | null;
  status: LeadStatus;
  lost_reason: string | null;
  owner_id: string | null;
  owner_name: string | null;
  customer_id: string | null;
  customer_code: string | null;
  customer_name: string | null;
  estimated_amount_minor: number | null;
  currency: 'PEN' | 'USD' | null;
  /** page_url, form_code, UTM (source, medium, campaign…) y web_form_submission_id. */
  attribution: Record<string, string> | unknown[];
  marketing_consent: boolean;
  converted_at: string | null;
  last_activity_at: string | null;
  next_follow_up_at: string | null;
  version: number;
  created_at: string;
  updated_at: string;
}

export interface LeadActivity {
  id: string;
  lead_id: string;
  type: LeadActivityType;
  subject: string | null;
  notes: string | null;
  due_at: string | null;
  completed_at: string | null;
  assigned_to: string | null;
  version: number;
  created_at: string;
}

export interface LeadStageChange {
  id: string;
  source: StageChangeSource;
  note: string | null;
  created_at: string;
  from_stage: string | null;
  to_stage: string;
  changed_by_name: string | null;
}

export interface LeadDetail extends Lead {
  activities: LeadActivity[];
  stage_changes: LeadStageChange[];
  /** Solo en la respuesta de convertir. */
  customer_created?: boolean;
}

export interface LeadBoardColumn extends PipelineStage {
  leads: Lead[];
  /** Valor estimado de la columna por moneda, en unidades menores. */
  totals: Record<string, number>;
}

export interface LeadOptions {
  stages: PipelineStage[];
  channels: { id: string; code: string; name: string; kind: string }[];
  brands: { id: string; name: string }[];
  owners: { id: string; name: string }[];
}

/** Resumen del embudo para la franja de indicadores. */
export interface LeadSummary {
  open: number;
  won_month: number;
  /** Monto ganado del mes por moneda, en unidades menores. */
  won_month_amounts: Record<string, number>;
  /** Tasa de cierre (%): ganados / (ganados + perdidos). */
  close_rate: number;
  followups_today: number;
}

export interface LeadFilters {
  status?: string;
  stage_id?: string;
  owner_id?: string;
  channel_id?: string;
  brand_id?: string;
}

export interface LeadInput {
  name: string;
  company_name?: string | null;
  email?: string | null;
  phone?: string | null;
  brand_id: string;
  lead_channel_id?: string | null;
  owner_id?: string | null;
  estimated_amount_minor?: number | null;
  currency?: 'PEN' | 'USD' | null;
  next_follow_up_at?: string | null;
  marketing_consent?: boolean;
}

export interface ConvertLeadInput {
  version: number;
  customer_id?: string | null;
  type?: 'company' | 'individual';
  legal_name?: string;
  tax_id_type?: string | null;
  tax_id?: string | null;
}

export type QuoteStatus = 'draft' | 'sent' | 'accepted' | 'rejected' | 'expired';
export const QUOTE_STATUS_LABELS: Record<QuoteStatus, string> = {
  draft: 'Borrador', sent: 'Enviada', accepted: 'Aceptada', rejected: 'Rechazada', expired: 'Vencida',
};
export type QuoteCycle = 'monthly' | 'quarterly' | 'semiannual' | 'annual' | 'biennial' | 'triennial';
export interface QuoteItem {
  id: string;
  product_id: string | null;
  plan_id: string | null;
  description: string;
  charge_type: 'one_time' | 'recurring';
  cycle: QuoteCycle | null;
  quantity: string;
  unit_price_minor: number;
  discount_minor: number;
  total_minor: number;
  currency: 'PEN' | 'USD';
  sort_order: number;
}
export interface QuoteVersion {
  id: string;
  version_number: number;
  locale: string;
  currency: 'PEN' | 'USD';
  valid_until: string | null;
  one_time_total_minor: number;
  recurring_total_minor: number;
  tax_minor: number;
  terms: string | null;
  change_note: string | null;
  pdf_file_id: string | null;
  created_at: string;
  items: QuoteItem[];
}
export interface Quote {
  id: string;
  number: string;
  brand_id: string;
  customer_id: string | null;
  lead_id: string | null;
  owner_id: string | null;
  status: QuoteStatus;
  current_version: number;
  currency: 'PEN' | 'USD';
  valid_until: string | null;
  sent_at: string | null;
  accepted_at: string | null;
  rejected_at: string | null;
  rejection_reason: string | null;
  version: number;
  created_at: string;
  updated_at: string;
  customer?: { id: string; code: string; name: string } | null;
  lead?: { id: string; name: string } | null;
  brand?: { id: string; name: string } | null;
  owner?: { id: string; name: string } | null;
  current_version_data?: QuoteVersion | null;
}
export interface QuoteItemInput {
  description: string;
  charge_type: 'one_time' | 'recurring';
  cycle?: QuoteCycle | null;
  quantity: number;
  unit_price_minor: number;
  discount_minor?: number;
  product_id?: string | null;
  plan_id?: string | null;
}
export interface QuoteInput {
  brand_id: string;
  customer_id?: string | null;
  lead_id?: string | null;
  owner_id?: string | null;
  currency: 'PEN' | 'USD';
  valid_until?: string | null;
  locale?: string;
  terms?: string | null;
  items: QuoteItemInput[];
}
export type QuoteUpdateInput = Partial<QuoteInput> & { change_note?: string | null };
export interface QuoteFilters {
  status?: QuoteStatus | '';
  customer_id?: string;
  brand_id?: string;
  currency?: 'PEN' | 'USD' | '';
}

/** Conteos para la franja de resumen del listado de cotizaciones. */
export interface QuoteSummary { total: number; draft: number; sent: number; accepted: number; expired: number; }

/** §30 Proyectos a medida: propuestas de proyecto (`quotes.kind = project`, RN-SAL-012). Requieren la función `custom_projects`. */
export type PhaseActivation = 'always' | 'on_trigger' | 'optional';
export const PHASE_ACTIVATION_LABELS: Record<PhaseActivation, string> = {
  always: 'Siempre', on_trigger: 'Al cumplirse una condición', optional: 'Opcional',
};
export type ClauseKind = 'includes' | 'excludes' | 'assumption' | 'clarification' | 'condition';
export const CLAUSE_KIND_LABELS: Record<ClauseKind, string> = {
  includes: 'Incluye', excludes: 'No incluye', assumption: 'Supuesto', clarification: 'Aclaración', condition: 'Condición',
};
export type ScenarioPeriod = 'monthly' | 'one_time';
export interface MoneyValue { amount_minor: number; currency: string }

export interface QuotePhaseItem {
  id: string;
  component: string;
  activities: string;
  /** Horas con 2 decimales, como texto. */
  hours: string | null;
  sort_order: number;
}
export interface QuotePhase {
  id: string;
  code: string | null;
  name: string;
  summary: string | null;
  min_weeks: number | null;
  max_weeks: number | null;
  hours: string | null;
  amount_minor: number;
  currency: 'PEN' | 'USD';
  activation: PhaseActivation;
  trigger_description: string | null;
  sort_order: number;
  items: QuotePhaseItem[];
}
export interface QuoteScenario {
  id: string;
  name: string;
  mechanism: string | null;
  service_amount: MoneyValue;
  provider_estimate_min: MoneyValue | null;
  provider_estimate_max: MoneyValue | null;
  provider_period: ScenarioPeriod | null;
  note: string | null;
  is_recommended: boolean;
  sort_order: number;
}
/** Condición copiada a la propuesta; `proposal_clause_id` es solo el rastro de su origen en la biblioteca. */
export interface QuoteClause {
  id: string;
  kind: ClauseKind;
  body: string;
  sort_order: number;
  proposal_clause_id: string | null;
}
export interface ProjectQuoteVersion {
  id: string;
  version_number: number;
  locale: string;
  currency: 'PEN' | 'USD';
  valid_until: string | null;
  one_time_total_minor: number;
  recurring_total_minor: number;
  tax_minor: number;
  terms: string | null;
  change_note: string | null;
  pdf_file_id: string | null;
  diagram_file_id: string | null;
  created_at: string;
  project_name: string | null;
  service_label: string | null;
  modality: string | null;
  issued_on: string | null;
  revised_on: string | null;
  phases: QuotePhase[];
  clauses: QuoteClause[];
  scenarios: QuoteScenario[];
  support_days_per_phase: number | null;
  golive_support_months: number | null;
  total_minor: number;
  /** Suma de las fases que no son `always` (por condición u opcionales). */
  conditional_subtotal_minor: number;
  committed_subtotal_minor: number;
}
/** Las propuestas de proyecto no llevan `items` del catálogo: el alcance va en `phases`. */
export interface ProjectQuote extends Omit<Quote, 'current_version_data'> {
  accepted_scenario_id: string | null;
  current_version_data?: ProjectQuoteVersion | null;
  /** Solo en el detalle (get): id del proyecto de Work para listar sus hitos; null si aún no se aceptó. */
  work_project_id?: string | null;
  /** `diagram_missing`: se puede enviar sin plano, pero se advierte (RN-SAL-013). */
  warnings?: string[];
}
export interface QuotePhaseItemInput {
  component: string;
  activities: string;
  hours?: number | null;
}
export interface QuotePhaseInput {
  name: string;
  summary?: string | null;
  min_weeks?: number | null;
  max_weeks?: number | null;
  hours?: number | null;
  amount_minor: number;
  activation: PhaseActivation;
  /** Obligatorio si `activation = on_trigger`. */
  trigger_description?: string | null;
  items?: QuotePhaseItemInput[];
}
export interface QuoteScenarioInput {
  name: string;
  mechanism?: string | null;
  service_amount: { amount_minor: number; currency?: 'PEN' | 'USD' };
  /** Mínimo y máximo en la misma moneda (código ISO de 3 letras). */
  provider_estimate_min?: MoneyValue | null;
  provider_estimate_max?: MoneyValue | null;
  provider_period?: ScenarioPeriod | null;
  note?: string | null;
  is_recommended?: boolean;
  sort_order?: number;
}
export interface QuoteClauseInput {
  kind: ClauseKind;
  body: string;
  sort_order?: number;
  proposal_clause_id?: string | null;
}
export interface ProjectQuoteInput {
  brand_id: string;
  customer_id?: string | null;
  lead_id?: string | null;
  owner_id?: string | null;
  currency: 'PEN' | 'USD';
  valid_until?: string | null;
  locale?: string;
  terms?: string | null;
  project_name?: string | null;
  service_label?: string | null;
  modality?: string | null;
  issued_on?: string | null;
  revised_on?: string | null;
  phases: QuotePhaseInput[];
  clauses?: QuoteClauseInput[];
  scenarios?: QuoteScenarioInput[];
  support_days_per_phase?: number | null;
  golive_support_months?: number | null;
}
export type ProjectQuoteUpdateInput = Partial<ProjectQuoteInput> & { change_note?: string | null };
export type ProjectQuoteFilters = QuoteFilters;
export interface QuoteDiagramInput {
  source: 'architecture' | 'upload';
  /** Obligatorio si `source = upload`. */
  file_id?: string | null;
}

/** Biblioteca de condiciones de propuestas (RN-SAL-015). */
export interface ProposalClause {
  id: string;
  organization_id: string;
  kind: ClauseKind;
  title: string | null;
  body: string;
  tags: string[];
  is_active: boolean;
  sort_order: number;
  version: number;
  created_at: string;
  updated_at: string;
  created_by: string | null;
  updated_by: string | null;
}
export interface ProposalClauseInput {
  kind: ClauseKind;
  title?: string | null;
  body: string;
  tags?: string[];
  is_active?: boolean;
}
export interface ProposalClauseFilters {
  kind?: ClauseKind | '';
  is_active?: boolean;
}

interface Envelope<T> {
  data: T;
}

const enc = encodeURIComponent;

export function createSalesApi(http: HttpClient) {
  const base = '/api/v1/admin/leads';
  const quotesBase = '/api/v1/admin/quotes';
  const projectBase = '/api/v1/admin/project-quotes';
  const clausesBase = '/api/v1/admin/proposal-clauses';
  const unwrap = <T>(r: Envelope<T>) => r.data;
  return {
    leads: {
      list: (params: ListParams & { filter?: LeadFilters } = {}) =>
        http.get<CursorPage<Lead>>(`${base}${toQuery({ q: params.q, sort: params.sort, page: { size: params.size, cursor: params.cursor ?? undefined }, filter: params.filter })}`),
      board: (filter: { owner_id?: string; q?: string } = {}) => http.get<Envelope<LeadBoardColumn[]>>(`${base}/board${toQuery({ filter: { owner_id: filter.owner_id }, q: filter.q || undefined })}`).then(unwrap),
      options: () => http.get<Envelope<LeadOptions>>(`${base}/options`).then(unwrap),
      summary: () => http.get<Envelope<LeadSummary>>(`${base}/summary`).then(unwrap),
      get: (id: string) => http.get<Envelope<LeadDetail>>(`${base}/${enc(id)}`).then(unwrap),
      create: (input: LeadInput) => http.post<Envelope<LeadDetail>>(base, input).then(unwrap),
      update: (id: string, version: number, input: Partial<LeadInput> & { clear_amount?: boolean }) => http.patch<Envelope<LeadDetail>>(`${base}/${enc(id)}`, { version, ...input }).then(unwrap),
      move: (id: string, version: number, stageId: string, source: 'board_drag' | 'form' = 'form') => http.post<Envelope<LeadDetail>>(`${base}/${enc(id)}/move-stage`, { version, stage_id: stageId, source }).then(unwrap),
      lose: (id: string, version: number, reason: string, source: 'board_drag' | 'form' = 'form') => http.post<Envelope<LeadDetail>>(`${base}/${enc(id)}/lose`, { version, reason, source }).then(unwrap),
      convert: (id: string, input: ConvertLeadInput) => http.post<Envelope<LeadDetail>>(`${base}/${enc(id)}/convert`, input).then(unwrap),
      addActivity: (id: string, input: { type: LeadActivityType; subject?: string | null; notes?: string | null; due_at?: string | null }) =>
        http.post<Envelope<LeadDetail>>(`${base}/${enc(id)}/activities`, input).then(unwrap),
      completeActivity: (activityId: string, version: number, completed: boolean) =>
        http.patch<Envelope<LeadDetail>>(`/api/v1/admin/lead-activities/${enc(activityId)}`, { version, completed }).then(unwrap),
      /** «Convertir en prospecto» desde la bandeja de solicitudes web; idempotente. */
      fromSubmission: (submissionId: string) =>
        http.post<Envelope<{ lead_id: string; code: string; created: boolean }>>(`/api/v1/admin/web-connector/form-submissions/${enc(submissionId)}/lead`, {}).then(unwrap),
    },
    quotes: {
      list: (params: ListParams & { filter?: QuoteFilters } = {}) =>
        http.get<CursorPage<Quote>>(`${quotesBase}${toQuery({ q: params.q, sort: params.sort, page: { size: params.size, cursor: params.cursor ?? undefined }, filter: params.filter })}`),
      summary: () => http.get<Envelope<QuoteSummary>>(`${quotesBase}/summary`).then(unwrap),
      get: (id: string) => http.get<Envelope<Quote>>(`${quotesBase}/${enc(id)}`).then(unwrap),
      create: (input: QuoteInput, idempotencyKey = newIdempotencyKey()) => http.post<Envelope<Quote>>(quotesBase, input, { idempotencyKey }).then(unwrap),
      update: (id: string, version: number, input: QuoteUpdateInput) => http.patch<Envelope<Quote>>(`${quotesBase}/${enc(id)}`, { ...input, version }).then(unwrap),
      send: (id: string, version: number) => http.post<Envelope<Quote> & { meta: { email: EmailOutcome } }>(`${quotesBase}/${enc(id)}/send`, { version }).then((r) => r.meta.email),
      accept: (id: string, version: number) => http.post<Envelope<Quote>>(`${quotesBase}/${enc(id)}/accept`, { version }).then(unwrap),
      reject: (id: string, version: number, reason: string) => http.post<Envelope<Quote>>(`${quotesBase}/${enc(id)}/reject`, { version, reason }).then(unwrap),
      expire: (id: string, version: number) => http.post<Envelope<Quote>>(`${quotesBase}/${enc(id)}/expire`, { version }).then(unwrap),
      remove: (id: string, version: number) => http.delete<void>(`${quotesBase}/${enc(id)}`, { version }),
      /** Ruta de la representación imprimible (HTML) de la cotización. */
      documentPath: (id: string, download = false) => `${quotesBase}/${enc(id)}/document${download ? '?download=1' : ''}`,
      /** Cotización como PDF descargable, con la sesión actual. */
      documentPdf: (id: string) => http.getBlob(`${quotesBase}/${enc(id)}/document?format=pdf`),
    },
    /** §30: propuestas de proyecto a medida (`/admin/project-quotes`). Sin la función `custom_projects` las escrituras responden 403 `feature_not_in_plan`. */
    projectQuotes: {
      list: (params: ListParams & { filter?: ProjectQuoteFilters } = {}) =>
        http.get<CursorPage<ProjectQuote>>(`${projectBase}${toQuery({ q: params.q, sort: params.sort, page: { size: params.size, cursor: params.cursor ?? undefined }, filter: params.filter })}`),
      get: (id: string) => http.get<Envelope<ProjectQuote>>(`${projectBase}/${enc(id)}`).then(unwrap),
      create: (input: ProjectQuoteInput, idempotencyKey = newIdempotencyKey()) => http.post<Envelope<ProjectQuote>>(projectBase, input, { idempotencyKey }).then(unwrap),
      /** Crea una versión nueva del borrador; si no llegan `phases`, conserva las vigentes. */
      update: (id: string, version: number, input: ProjectQuoteUpdateInput) => http.patch<Envelope<ProjectQuote>>(`${projectBase}/${enc(id)}`, { ...input, version }).then(unwrap),
      send: (id: string, version: number) => http.post<Envelope<ProjectQuote> & { meta: { email: EmailOutcome } }>(`${projectBase}/${enc(id)}/send`, { version }).then((r) => r.meta.email),
      accept: (id: string, version: number, scenarioId?: string | null) =>
        http.post<Envelope<ProjectQuote>>(`${projectBase}/${enc(id)}/accept`, { version, ...(scenarioId ? { scenario_id: scenarioId } : {}) }).then(unwrap),
      /** Fija el plano de la versión vigente del borrador; devuelve el archivo. */
      setDiagram: (id: string, input: QuoteDiagramInput) => http.post<Envelope<Record<string, unknown>>>(`${projectBase}/${enc(id)}/diagram`, input).then(unwrap),
      remove: (id: string, version: number) => http.delete<void>(`${projectBase}/${enc(id)}`, { version }),
      documentPath: (id: string, download = false) => `${projectBase}/${enc(id)}/document${download ? '?download=1' : ''}`,
      documentPdf: (id: string) => http.getBlob(`${projectBase}/${enc(id)}/document?format=pdf`),
    },
    /** §30: biblioteca de condiciones de propuestas (`/admin/proposal-clauses`). */
    proposalClauses: {
      list: (params: ListParams & { filter?: ProposalClauseFilters } = {}) => {
        // Laravel `boolean` no acepta "true"/"false": se envía 1/0.
        const filter = params.filter ? { ...params.filter, is_active: params.filter.is_active === undefined ? undefined : params.filter.is_active ? 1 : 0 } : undefined;
        return http.get<CursorPage<ProposalClause>>(`${clausesBase}${toQuery({ q: params.q, sort: params.sort, page: { size: params.size, cursor: params.cursor ?? undefined }, filter })}`);
      },
      create: (input: ProposalClauseInput) => http.post<Envelope<ProposalClause>>(clausesBase, input).then(unwrap),
      /** `version` es opcional en el backend; si se envía y no coincide responde 409. */
      update: (id: string, version: number | undefined, input: Partial<ProposalClauseInput>) =>
        http.patch<Envelope<ProposalClause>>(`${clausesBase}/${enc(id)}`, version === undefined ? input : { ...input, version }).then(unwrap),
      remove: (id: string) => http.delete<void>(`${clausesBase}/${enc(id)}`),
    },
  };
}
