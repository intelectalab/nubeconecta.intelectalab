import { newIdempotencyKey, toQuery, type HttpClient } from './http';
import type { CursorPage, ListParams } from './customers';

export type MonitorType =
  | 'http' | 'keyword' | 'ping' | 'port' | 'dns' | 'ssl' | 'heartbeat' | 'mail_reputation' | 'external';
export type MonitorStatus = 'up' | 'down' | 'degraded' | 'paused' | 'unknown';
export type IncidentKind = 'availability' | 'performance' | 'security' | 'data' | 'other';
export type IncidentSeverity = 'critical' | 'high' | 'medium' | 'low';
export type IncidentStatus = 'open' | 'monitoring' | 'resolved';

export type AlertType = 'capacity' | 'sync_failure' | 'connector_error' | 'credential_error' | 'not_found' | 'orphan' | 'ssl_expiring' | 'dns_change' | 'budget' | 'license_overuse' | 'plan_limit' | 'sla' | 'security' | 'reveal_limit' | 'margin' | 'chargeback' | 'other';
export type AlertSeverity = 'critical' | 'high' | 'medium' | 'low';
export type AlertStatus = 'open' | 'acknowledged' | 'resolved';

export interface Alert {
  id: string;
  type: AlertType;
  severity: AlertSeverity;
  source_type: string | null;
  source_id: string | null;
  customer_id: string | null;
  title: string;
  detail: Record<string, unknown>;
  dedupe_key: string;
  status: AlertStatus;
  acknowledged_by: string | null;
  acknowledged_at: string | null;
  resolved_at: string | null;
  task_id: string | null;
  version: number;
  created_at: string;
  updated_at: string;
  acknowledged_by_name?: string | null;
  customer?: { id: string; name: string } | null;
}

export interface AlertFilters { type?: AlertType | ''; severity?: AlertSeverity | ''; status?: AlertStatus | ''; customer_id?: string }

export interface Monitor {
  id: string;
  name: string;
  type: MonitorType;
  target: string;
  interval_seconds: number;
  external_reference: string | null;
  resource_id: string | null;
  project_component_id: string | null;
  service_id: string | null;
  status: MonitorStatus;
  last_checked_at: string | null;
  is_active: boolean;
  authorized_by: string | null;
  version: number;
  created_at: string;
  updated_at: string;
  service?: { id: string; label: string } | null;
  resource?: { id: string; name: string | null } | null;
  authorized_by_user?: { id: string; name: string } | null;
}

export interface Incident {
  id: string;
  number: string;
  title: string;
  kind: IncidentKind;
  severity: IncidentSeverity;
  status: IncidentStatus;
  started_at: string;
  resolved_at: string | null;
  is_public: boolean;
  public_summary: string | null;
  root_cause: string | null;
  problem_id: string | null;
  owner_id: string | null;
  notes_internal: string | null;
  version: number;
  created_at: string;
  updated_at: string;
  owner?: { id: string; name: string } | null;
}

export type MonitorInput = {
  name: string;
  type: MonitorType;
  target: string;
  interval_seconds: number;
  resource_id?: string | null;
  project_component_id?: string | null;
  service_id?: string | null;
  is_active?: boolean;
  authorized_by?: string | null;
};
export type MonitorUpdateInput = Partial<MonitorInput>;

export type IncidentInput = {
  title: string;
  severity: IncidentSeverity;
  started_at: string;
  kind?: IncidentKind;
  is_public?: boolean;
  public_summary?: string | null;
  root_cause?: string | null;
  owner_id?: string | null;
  notes_internal?: string | null;
};
export type IncidentUpdateInput = Partial<IncidentInput>;

export interface MonitorFilters {
  type?: MonitorType | '';
  status?: MonitorStatus | '';
  is_active?: boolean | '';
}
export interface IncidentFilters {
  status?: IncidentStatus | '';
  severity?: IncidentSeverity | '';
  kind?: IncidentKind | '';
  owner_id?: string;
}

interface Envelope<T> { data: T }
const enc = encodeURIComponent;

export type BackupResponsibility = 'company' | 'provider' | 'customer';
export type BackupFrequency = 'hourly' | 'daily' | 'weekly' | 'monthly';
export type BackupRunStatus = 'running' | 'succeeded' | 'failed' | 'partial';

export interface BackupPolicy {
  id: string;
  resource_id: string;
  service_id: string | null;
  name: string;
  responsibility: BackupResponsibility;
  frequency: BackupFrequency;
  retention_days: number;
  rpo_minutes: number | null;
  rto_minutes: number | null;
  encrypted: boolean;
  destination: string | null;
  is_active: boolean;
  responsible_user_id: string | null;
  version: number;
  created_at?: string;
  resource?: { id: string; name: string; type: string } | null;
  service?: { id: string; label: string | null; code: string } | null;
}
export interface BackupPolicyInput {
  resource_id: string;
  service_id?: string | null;
  name: string;
  responsibility?: BackupResponsibility;
  frequency: BackupFrequency;
  retention_days: number;
  rpo_minutes?: number | null;
  rto_minutes?: number | null;
  encrypted?: boolean;
  destination?: string | null;
  is_active?: boolean;
  responsible_user_id?: string | null;
}
export interface BackupRun {
  id: string;
  backup_policy_id: string;
  policy?: { id: string; name: string } | null;
  status: BackupRunStatus;
  started_at: string | null;
  finished_at: string | null;
  size_bytes: number | null;
  location: string | null;
  error: string | null;
  external_id: string | null;
  version: number;
  created_at?: string;
}
export interface BackupRunInput {
  backup_policy_id: string;
  status: BackupRunStatus;
  started_at: string;
  finished_at?: string | null;
  size_bytes?: number | null;
  location?: string | null;
  error?: string | null;
}

export type BackupTool = 'jetbackup' | 'cpanel_backup' | 'other';
export type BackupToolStatus = 'active' | 'inactive';
export type BackupCapability = 'list' | 'trigger' | 'restore';
/** Cuenta de la herramienta de respaldos de un nodo (lectura/disparo por API). */
export interface BackupToolAccount {
  id: string;
  hosting_node_id: string;
  tool: BackupTool;
  provider_account_id: string | null;
  api_enabled: boolean;
  capabilities: BackupCapability[];
  status: BackupToolStatus;
  last_synced_at: string | null;
  notes: string | null;
  version: number;
  created_at?: string;
}
export interface BackupToolAccountInput {
  hosting_node_id: string;
  tool: BackupTool;
  provider_account_id?: string | null;
  api_enabled?: boolean;
  // capabilities es de solo lectura: lo fija el sistema al sincronizar con la herramienta.
  status?: BackupToolStatus;
  notes?: string | null;
}
export interface BackupSyncResult { account_id: string; synced: number; created: number }
/** Respuesta del disparo cuando no hay API y se abre una tarea asistida (HTTP 202). */
export interface BackupTriggerResult { mode: 'assisted'; task_id: string | null }

/** Política de respaldo vista por el cliente en el portal (sin datos internos de infraestructura). */
export interface PortalBackupPolicy {
  id: string;
  name: string;
  service: { id: string; label: string | null; code: string } | null;
  responsibility: BackupResponsibility;
  frequency: BackupFrequency;
  retention_days: number;
  encrypted: boolean;
  is_active: boolean;
  last_run: { status: BackupRunStatus; started_at: string | null; size_bytes: number | null } | null;
}
/** Corrida de respaldo (punto de restauración) vista por el cliente en el portal. */
export interface PortalBackupRun {
  id: string;
  policy: { id: string; name: string } | null;
  service: { id: string; label: string | null; code: string } | null;
  status: BackupRunStatus;
  started_at: string | null;
  finished_at: string | null;
  size_bytes: number | null;
}

/** Estado del servicio visto por el cliente: solo datos públicos. */
export type PlatformStatus = 'operational' | 'degraded' | 'major_outage';
export interface PortalStatusItem {
  title: string;
  severity: IncidentSeverity;
  status: Exclude<IncidentStatus, 'resolved'>;
  summary: string | null;
  started_at: string | null;
}
export interface PortalStatus {
  status: PlatformStatus;
  active: PortalStatusItem[];
  scheduled: PortalStatusItem[];
}

export type RestoreTargetKind = 'website' | 'database' | 'mailbox' | 'full_account';
export type RestoreRequestStatus = 'requested' | 'approved' | 'rejected' | 'in_progress' | 'completed' | 'failed' | 'cancelled';
export interface RestoreRequest {
  id: string;
  code: string;
  customer_id: string;
  service_id: string;
  hosting_account_id: string | null;
  target_kind: RestoreTargetKind;
  target_name: string;
  restore_point_at: string | null;
  requested_via: 'portal' | 'support';
  requested_by: string;
  overwrite_confirmed: boolean;
  status: RestoreRequestStatus;
  ticket_id: string;
  approved_at: string | null;
  rejection_reason: string | null;
  execution_mode: 'api' | 'assisted' | null;
  started_at: string | null;
  completed_at: string | null;
  result_notes: string | null;
  service?: { id: string; label: string | null; code: string } | null;
  ticket?: { id: string; number: string; status: string } | null;
  customer?: { id: string; legal_name: string; trade_name: string | null } | null;
  version: number;
  created_at?: string;
}
export interface RestoreRequestInput {
  service_id: string;
  hosting_account_id?: string | null;
  target_kind: RestoreTargetKind;
  target_name: string;
  restore_point_at: string;
  overwrite_confirmed: boolean;
}

export function createMonitoringApi(http: HttpClient) {
  const monitors = '/api/v1/admin/monitors';
  const incidents = '/api/v1/admin/incidents';
  const unwrap = <T>(r: Envelope<T>) => r.data;
  return {
    listMonitors: (params: ListParams & { filter?: MonitorFilters } = {}) =>
      http.get<CursorPage<Monitor>>(`${monitors}${toQuery({ q: params.q, sort: params.sort, page: { size: params.size, cursor: params.cursor ?? undefined }, filter: params.filter })}`),
    getMonitor: (id: string) => http.get<Envelope<Monitor>>(`${monitors}/${enc(id)}`).then(unwrap),
    createMonitor: (input: MonitorInput, idempotencyKey = newIdempotencyKey()) => http.post<Envelope<Monitor>>(monitors, input, { idempotencyKey }).then(unwrap),
    updateMonitor: (id: string, version: number, input: MonitorUpdateInput) => http.patch<Envelope<Monitor>>(`${monitors}/${enc(id)}`, { ...input, version }).then(unwrap),
    activateMonitor: (id: string, version: number) => http.post<Envelope<Monitor>>(`${monitors}/${enc(id)}/activate`, { version }).then(unwrap),
    pauseMonitor: (id: string, version: number) => http.post<Envelope<Monitor>>(`${monitors}/${enc(id)}/pause`, { version }).then(unwrap),
    removeMonitor: (id: string, version: number) => http.delete<void>(`${monitors}/${enc(id)}`, { version }),

    listIncidents: (params: ListParams & { filter?: IncidentFilters } = {}) =>
      http.get<CursorPage<Incident>>(`${incidents}${toQuery({ q: params.q, sort: params.sort, page: { size: params.size, cursor: params.cursor ?? undefined }, filter: params.filter })}`),
    getIncident: (id: string) => http.get<Envelope<Incident>>(`${incidents}/${enc(id)}`).then(unwrap),
    createIncident: (input: IncidentInput, idempotencyKey = newIdempotencyKey()) => http.post<Envelope<Incident>>(incidents, input, { idempotencyKey }).then(unwrap),
    updateIncident: (id: string, version: number, input: IncidentUpdateInput) => http.patch<Envelope<Incident>>(`${incidents}/${enc(id)}`, { ...input, version }).then(unwrap),
    changeIncidentStatus: (id: string, version: number, status: IncidentStatus) => http.post<Envelope<Incident>>(`${incidents}/${enc(id)}/status`, { status, version }).then(unwrap),
    removeIncident: (id: string, version: number) => http.delete<void>(`${incidents}/${enc(id)}`, { version }),

    listBackupPolicies: (params: ListParams & { filter?: { resource_id?: string; service_id?: string; is_active?: string; frequency?: string; responsibility?: string } } = {}) =>
      http.get<CursorPage<BackupPolicy>>(`/api/v1/admin/backup-policies${toQuery({ sort: params.sort, page: { size: params.size, cursor: params.cursor ?? undefined }, filter: params.filter })}`),
    createBackupPolicy: (input: BackupPolicyInput) => http.post<Envelope<BackupPolicy>>('/api/v1/admin/backup-policies', input).then(unwrap),
    updateBackupPolicy: (id: string, version: number, input: Partial<BackupPolicyInput>) => http.patch<Envelope<BackupPolicy>>(`/api/v1/admin/backup-policies/${enc(id)}`, { ...input, version }).then(unwrap),
    removeBackupPolicy: (id: string) => http.delete<void>(`/api/v1/admin/backup-policies/${enc(id)}`),
    listBackupRuns: (params: ListParams & { filter?: { backup_policy_id?: string; status?: string } } = {}) =>
      http.get<CursorPage<BackupRun>>(`/api/v1/admin/backup-runs${toQuery({ sort: params.sort, page: { size: params.size, cursor: params.cursor ?? undefined }, filter: params.filter })}`),
    createBackupRun: (input: BackupRunInput) => http.post<Envelope<BackupRun>>('/api/v1/admin/backup-runs', input).then(unwrap),
    // Dispara un respaldo de la política: devuelve la corrida (API del nodo) o la tarea asistida.
    triggerBackupNow: (policyId: string) => http.post<Envelope<BackupRun | BackupTriggerResult>>(`/api/v1/admin/backup-policies/${enc(policyId)}/backup-now`, {}).then(unwrap),

    // Cuentas de la herramienta de respaldos del nodo (modo automático).
    listBackupToolAccounts: (params: ListParams & { filter?: { hosting_node_id?: string; tool?: string; status?: string; api_enabled?: string } } = {}) =>
      http.get<CursorPage<BackupToolAccount>>(`/api/v1/admin/backup-tool-accounts${toQuery({ sort: params.sort, page: { size: params.size, cursor: params.cursor ?? undefined }, filter: params.filter })}`),
    createBackupToolAccount: (input: BackupToolAccountInput) => http.post<Envelope<BackupToolAccount>>('/api/v1/admin/backup-tool-accounts', input).then(unwrap),
    updateBackupToolAccount: (id: string, version: number, input: Partial<BackupToolAccountInput>) => http.patch<Envelope<BackupToolAccount>>(`/api/v1/admin/backup-tool-accounts/${enc(id)}`, { ...input, version }).then(unwrap),
    syncBackupToolAccount: (id: string) => http.post<Envelope<BackupSyncResult>>(`/api/v1/admin/backup-tool-accounts/${enc(id)}/sync`, {}).then(unwrap),

    listRestoreRequests: (params: ListParams & { filter?: { status?: string; customer_id?: string; service_id?: string } } = {}) =>
      http.get<CursorPage<RestoreRequest>>(`/api/v1/admin/restore-requests${toQuery({ sort: params.sort, page: { size: params.size, cursor: params.cursor ?? undefined }, filter: params.filter })}`),
    getRestoreRequest: (id: string) => http.get<Envelope<RestoreRequest>>(`/api/v1/admin/restore-requests/${enc(id)}`).then(unwrap),
    createRestoreRequest: (input: RestoreRequestInput) => http.post<Envelope<RestoreRequest>>('/api/v1/admin/restore-requests', input, { idempotencyKey: newIdempotencyKey() }).then(unwrap),
    approveRestoreRequest: (id: string, version: number) => http.post<Envelope<RestoreRequest>>(`/api/v1/admin/restore-requests/${enc(id)}/approve`, { version }).then(unwrap),
    rejectRestoreRequest: (id: string, version: number, reason: string) => http.post<Envelope<RestoreRequest>>(`/api/v1/admin/restore-requests/${enc(id)}/reject`, { version, reason }).then(unwrap),
    cancelRestoreRequest: (id: string, version: number) => http.post<Envelope<RestoreRequest>>(`/api/v1/admin/restore-requests/${enc(id)}/cancel`, { version }).then(unwrap),
    startRestoreRequest: (id: string, version: number, executionMode: 'assisted' | 'api' = 'assisted') => http.post<Envelope<RestoreRequest>>(`/api/v1/admin/restore-requests/${enc(id)}/start`, { version, execution_mode: executionMode }).then(unwrap),
    completeRestoreRequest: (id: string, version: number, file: File, resultNotes?: string) => {
      const fd = new FormData();
      fd.append('version', String(version));
      fd.append('file', file);
      if (resultNotes) fd.append('result_notes', resultNotes);
      return http.post<Envelope<RestoreRequest>>(`/api/v1/admin/restore-requests/${enc(id)}/complete`, fd).then(unwrap);
    },
    failRestoreRequest: (id: string, version: number, resultNotes: string) => http.post<Envelope<RestoreRequest>>(`/api/v1/admin/restore-requests/${enc(id)}/fail`, { version, result_notes: resultNotes }).then(unwrap),

    // Alertas técnicas/operativas (capacidad, SSL, presupuestos…).
    listAlerts: (params: ListParams & { filter?: AlertFilters } = {}) =>
      http.get<CursorPage<Alert>>(`/api/v1/admin/alerts${toQuery({ q: params.q, sort: params.sort, page: { size: params.size, cursor: params.cursor ?? undefined }, filter: params.filter })}`),
    getAlert: (id: string) => http.get<Envelope<Alert>>(`/api/v1/admin/alerts/${enc(id)}`).then(unwrap),
    acknowledgeAlert: (id: string, version?: number) => http.post<Envelope<Alert>>(`/api/v1/admin/alerts/${enc(id)}/acknowledge`, version === undefined ? {} : { version }).then(unwrap),
    resolveAlert: (id: string, reason: string, version?: number) => http.post<Envelope<Alert>>(`/api/v1/admin/alerts/${enc(id)}/resolve`, version === undefined ? { reason } : { reason, version }).then(unwrap),

    // Portal del cliente.
    portalStatus: () => http.get<Envelope<PortalStatus>>('/api/v1/portal/status').then(unwrap),
    portalListBackupPolicies: (params: ListParams = {}) =>
      http.get<CursorPage<PortalBackupPolicy>>(`/api/v1/portal/backup-policies${toQuery({ page: { size: params.size, cursor: params.cursor ?? undefined } })}`),
    portalListBackupRuns: (params: ListParams & { serviceId?: string } = {}) =>
      http.get<CursorPage<PortalBackupRun>>(`/api/v1/portal/backup-runs${toQuery({ service_id: params.serviceId || undefined, page: { size: params.size, cursor: params.cursor ?? undefined } })}`),
    portalListRestoreRequests: (params: ListParams = {}) =>
      http.get<CursorPage<RestoreRequest>>(`/api/v1/portal/restore-requests${toQuery({ page: { size: params.size, cursor: params.cursor ?? undefined } })}`),
    portalCreateRestoreRequest: (input: RestoreRequestInput) => http.post<Envelope<RestoreRequest>>('/api/v1/portal/restore-requests', input, { idempotencyKey: newIdempotencyKey() }).then(unwrap),
    portalCancelRestoreRequest: (id: string, version: number) => http.post<Envelope<RestoreRequest>>(`/api/v1/portal/restore-requests/${enc(id)}/cancel`, { version }).then(unwrap),
  };
}
