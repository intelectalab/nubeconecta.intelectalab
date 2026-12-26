import { newIdempotencyKey, toQuery, type HttpClient } from './http';
import type { CursorPage, ListParams } from './customers';

/** Sistemas de origen. `whm` y `custom_api` no figuran aún en el enum del OpenAPI (supuesto: se añadirán). */
export type ExternalMigrationSystem = 'whmcs' | 'blesta' | 'boxbilling' | 'hostbill' | 'clientexec' | 'whm' | 'custom_api' | 'csv';
export type ExternalMigrationSourceKind = 'database_dump' | 'api' | 'csv_bundle';
export type ExternalMigrationEntity = 'customers' | 'contacts' | 'products' | 'services' | 'domains' | 'invoices' | 'payments' | 'tickets';
export type ExternalMigrationStatus = 'draft' | 'analyzing' | 'mapped' | 'dry_run_ready' | 'importing' | 'completed' | 'failed' | 'cancelled';
export type ExternalMigrationItemStatus = 'pending' | 'imported' | 'skipped' | 'error';

export const EXTERNAL_MIGRATION_SYSTEM_LABELS: Record<ExternalMigrationSystem, string> = {
  whmcs: 'WHMCS', blesta: 'Blesta', boxbilling: 'BoxBilling', hostbill: 'HostBill', clientexec: 'Clientexec',
  whm: 'WHM / cPanel', custom_api: 'API de sistema propio', csv: 'Archivos CSV',
};
export const EXTERNAL_MIGRATION_KIND_LABELS: Record<ExternalMigrationSourceKind, string> = {
  database_dump: 'Volcado de base de datos', api: 'API del sistema de origen', csv_bundle: 'Paquete de archivos CSV',
};
export const EXTERNAL_MIGRATION_ENTITY_LABELS: Record<ExternalMigrationEntity, string> = {
  customers: 'Clientes', contacts: 'Contactos', products: 'Productos', services: 'Servicios', domains: 'Dominios',
  invoices: 'Facturas (historial)', payments: 'Pagos', tickets: 'Tickets',
};
export const EXTERNAL_MIGRATION_STATUS_LABELS: Record<ExternalMigrationStatus, string> = {
  draft: 'Borrador', analyzing: 'Analizando', mapped: 'Mapeada', dry_run_ready: 'Simulada', importing: 'Importando',
  completed: 'Completada', failed: 'Con error', cancelled: 'Cancelada',
};
export const EXTERNAL_MIGRATION_ITEM_STATUS_LABELS: Record<ExternalMigrationItemStatus, string> = {
  pending: 'Pendiente', imported: 'Importado', skipped: 'Omitido', error: 'Con error',
};

/** Eventos de negocio que un webhook saliente puede suscribir (WebhookEventCatalog del backend). */
export const WEBHOOK_EVENTS = [
  'order.created', 'order.approved', 'order.cancelled',
  'invoice.issued', 'invoice.voided', 'invoice.credited',
  'payment.validated', 'payment.refunded',
  'service.created', 'service.renewed',
  'domain.created', 'domain.renewed',
  'ticket.created', 'ticket.updated', 'ticket.assigned',
  'contract.created',
  'lead.created', 'lead.won', 'lead.lost',
  'customer.created', 'customer.updated',
  'complaint.created', 'complaint.responded',
] as const;
export type WebhookEvent = typeof WEBHOOK_EVENTS[number];
export const WEBHOOK_EVENT_LABELS: Record<WebhookEvent, string> = {
  'order.created': 'Pedido creado', 'order.approved': 'Pedido aprobado', 'order.cancelled': 'Pedido cancelado',
  'invoice.issued': 'Factura emitida', 'invoice.voided': 'Factura anulada', 'invoice.credited': 'Nota de crédito',
  'payment.validated': 'Pago validado', 'payment.refunded': 'Pago reembolsado',
  'service.created': 'Servicio creado', 'service.renewed': 'Servicio renovado',
  'domain.created': 'Dominio creado', 'domain.renewed': 'Dominio renovado',
  'ticket.created': 'Ticket creado', 'ticket.updated': 'Ticket actualizado', 'ticket.assigned': 'Ticket asignado',
  'contract.created': 'Contrato creado',
  'lead.created': 'Prospecto creado', 'lead.won': 'Prospecto ganado', 'lead.lost': 'Prospecto perdido',
  'customer.created': 'Cliente creado', 'customer.updated': 'Cliente actualizado',
  'complaint.created': 'Reclamo creado', 'complaint.responded': 'Reclamo respondido',
};

export type OutboundDeliveryStatus = 'pending' | 'succeeded' | 'failed';

export interface WebhookEndpoint {
  id: string;
  direction: 'outbound' | 'inbound';
  url: string | null;
  customer_id: string | null;
  events: WebhookEvent[];
  is_active: boolean;
  description: string | null;
  has_secret: boolean;
  deliveries: { succeeded: number; failed: number; pending: number; next_retry_at: string | null };
  version: number;
  created_at: string | null;
  updated_at: string | null;
  /** Solo en la respuesta de creación y de rotación; no se vuelve a mostrar. */
  plain_secret?: string;
}
export interface WebhookEndpointInput {
  url: string;
  events: WebhookEvent[];
  customer_id?: string | null;
  description?: string | null;
  is_active?: boolean;
}
export interface OutboundWebhookDelivery {
  id: string;
  webhook_endpoint_id: string;
  event_id: string;
  event_type: string;
  attempt: number;
  status: OutboundDeliveryStatus;
  response_status: number | null;
  response_excerpt: string | null;
  next_retry_at: string | null;
  delivered_at: string | null;
  payload?: Record<string, unknown>;
  created_at: string | null;
}

export interface ExternalMigration {
  id: string;
  organization_id?: string;
  tenant_account_id: string | null;
  source_system: ExternalMigrationSystem;
  source_kind: ExternalMigrationSourceKind;
  source_version: string | null;
  file_id: string | null;
  credentials_secret_id: string | null;
  entities: ExternalMigrationEntity[];
  mapping: Record<string, unknown>;
  counts: Record<string, unknown>;
  status: ExternalMigrationStatus;
  report_file_id: string | null;
  error_message: string | null;
  started_at: string | null;
  finished_at: string | null;
  version: number;
  created_at: string;
  updated_at: string;
}

export type ExternalMigrationInput = {
  source_system: ExternalMigrationSystem;
  source_kind: ExternalMigrationSourceKind;
  source_version?: string | null;
  file_id?: string | null;
  credentials_secret_id?: string | null;
  entities?: ExternalMigrationEntity[];
  mapping?: Record<string, unknown>;
  tenant_account_id?: string | null;
};

export interface ExternalMigrationItem {
  id: string;
  external_migration_id: string;
  entity: ExternalMigrationEntity;
  external_id: string;
  target_table: string | null;
  target_id: string | null;
  status: ExternalMigrationItemStatus;
  error_message: string | null;
  payload_sha256: string | null;
}

export type ExportStatus = 'queued' | 'running' | 'completed' | 'failed' | 'expired';
export type ExportFormat = 'csv' | 'xlsx' | 'pdf';
/** Trabajo de exportación asíncrona (AUT, tabla `exports`). */
export interface ExportJob {
  id: string;
  report: string;
  filters: Record<string, unknown>;
  format: ExportFormat;
  status: ExportStatus;
  file_id: string | null;
  expires_at: string | null;
  error: string | null;
  /** Enlace firmado y temporal; solo en el detalle de una exportación terminada y vigente. */
  temporary_url?: string;
  created_at: string | null;
  updated_at: string | null;
}
export interface ExportFilters { status?: ExportStatus | ''; report?: string }

export interface ExternalMigrationFilters { status?: ExternalMigrationStatus | '' }
export interface ExternalMigrationItemFilters { external_migration_id?: string; status?: ExternalMigrationItemStatus | ''; entity?: ExternalMigrationEntity | '' }

interface Envelope<T> { data: T }
const enc = encodeURIComponent;

export function createAutomationApi(http: HttpClient) {
  const base = '/api/v1/admin/automation/external-migrations';
  const unwrap = <T>(r: Envelope<T>) => r.data;
  const externalMigrations = {
    list: (params: ListParams & { filter?: ExternalMigrationFilters } = {}) =>
      http.get<CursorPage<ExternalMigration>>(`${base}${toQuery({ q: params.q, sort: params.sort, page: { size: params.size, cursor: params.cursor ?? undefined }, filter: params.filter })}`),
    get: (id: string) => http.get<Envelope<ExternalMigration>>(`${base}/${enc(id)}`).then(unwrap),
    create: (input: ExternalMigrationInput, idempotencyKey = newIdempotencyKey()) =>
      http.post<Envelope<ExternalMigration>>(base, input, { idempotencyKey }).then(unwrap),
    update: (id: string, version: number, patch: Partial<ExternalMigrationInput>) =>
      http.patch<Envelope<ExternalMigration>>(`${base}/${enc(id)}`, { ...patch, version }).then(unwrap),
    analyze: (id: string) => http.post<Envelope<ExternalMigration>>(`${base}/${enc(id)}/analyze`, {}).then(unwrap),
    dryRun: (id: string) => http.post<Envelope<ExternalMigration>>(`${base}/${enc(id)}/dry-run`, {}).then(unwrap),
    run: (id: string, idempotencyKey = newIdempotencyKey()) =>
      http.post<Envelope<ExternalMigration>>(`${base}/${enc(id)}/run`, {}, { idempotencyKey }).then(unwrap),
    cancel: (id: string, reason: string) => http.post<Envelope<ExternalMigration>>(`${base}/${enc(id)}/cancel`, { reason }).then(unwrap),
    items: (params: ListParams & { filter?: ExternalMigrationItemFilters } = {}) =>
      http.get<CursorPage<ExternalMigrationItem>>(`/api/v1/admin/automation/external-migration-items${toQuery({ sort: params.sort, page: { size: params.size, cursor: params.cursor ?? undefined }, filter: params.filter })}`),
  };

  const wbase = '/api/v1/admin/webhook-endpoints';
  const dbase = '/api/v1/admin/outbound-webhook-deliveries';
  const webhookEndpoints = {
    list: (params: { is_active?: boolean } = {}) =>
      http.get<CursorPage<WebhookEndpoint>>(`${wbase}${toQuery({ page: { size: 100 }, filter: params.is_active === undefined ? undefined : { is_active: params.is_active } })}`),
    get: (id: string) => http.get<Envelope<WebhookEndpoint>>(`${wbase}/${enc(id)}`).then(unwrap),
    create: (input: WebhookEndpointInput, idempotencyKey = newIdempotencyKey()) =>
      http.post<Envelope<WebhookEndpoint>>(wbase, input, { idempotencyKey }).then(unwrap),
    update: (id: string, version: number, patch: Partial<WebhookEndpointInput>) =>
      http.patch<Envelope<WebhookEndpoint>>(`${wbase}/${enc(id)}`, { ...patch, version }).then(unwrap),
    remove: (id: string) => http.delete<void>(`${wbase}/${enc(id)}`),
    rotateSecret: (id: string) => http.post<Envelope<WebhookEndpoint>>(`${wbase}/${enc(id)}/rotate-secret`, {}).then(unwrap),
    test: (id: string) => http.post<{ data: { queued: boolean; event_id: string } }>(`${wbase}/${enc(id)}/test`, {}),
  };
  const webhookDeliveries = {
    list: (params: ListParams & { filter?: { webhook_endpoint_id?: string; status?: OutboundDeliveryStatus } } = {}) =>
      http.get<CursorPage<OutboundWebhookDelivery>>(`${dbase}${toQuery({ sort: params.sort, page: { size: params.size, cursor: params.cursor ?? undefined }, filter: params.filter })}`),
    get: (id: string) => http.get<Envelope<OutboundWebhookDelivery>>(`${dbase}/${enc(id)}`).then(unwrap),
    retry: (id: string) => http.post<{ data: { queued: boolean; attempt: number } }>(`${dbase}/${enc(id)}/retry`, {}),
  };

  const exbase = '/api/v1/admin/exports';
  const exportJobs = {
    list: (params: ListParams & { filter?: ExportFilters } = {}) =>
      http.get<CursorPage<ExportJob>>(`${exbase}${toQuery({ sort: params.sort, page: { size: params.size, cursor: params.cursor ?? undefined }, filter: params.filter })}`),
    get: (id: string) => http.get<Envelope<ExportJob>>(`${exbase}/${enc(id)}`).then(unwrap),
  };

  return { externalMigrations, webhookEndpoints, webhookDeliveries, exportJobs };
}
