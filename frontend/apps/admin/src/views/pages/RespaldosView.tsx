/**
 * Vista «respaldos» (#respaldos) — M-MON: políticas de respaldo por recurso/servicio,
 * corridas, herramientas del nodo (JetBackup/cPanel) que las leen y disparan por API
 * (o tarea asistida si no hay API) y la bandeja de solicitudes de restauración.
 */
import { useTranslation } from 'react-i18next';
import i18n from '../../i18n';
import { useEffect, useState, type FormEvent } from 'react';
import {
  type BackupCapability, type BackupFrequency, type BackupPolicy, type BackupPolicyInput, type BackupResponsibility,
  type BackupRun, type BackupRunStatus, type BackupTool, type BackupToolAccount, type BackupToolAccountInput, type BackupToolStatus,
  type HostingNode, type RestoreRequest, type RestoreRequestStatus, type RestoreTargetKind,
} from '@hub/api';
import { useApp } from '../../app/context';
import type { ViewProps } from '../../app/routes';
import { href } from '../../app/routeMeta';
import { DataTable, type Column } from '../../components/DataTable';
import { Icon } from '../../components/Icon';
import { Modal } from '../../components/Modal';
import { Chip, EmptyState, Note, PageHead, Select, Tabs, Toolbar, type TabDef } from '../../components/ui';
import { errorText, fDateTime, useCan, useLoad, useLookups } from './clientes/shared';
import { hub } from '../../auth/client';

const mon = hub.monitoring;
const NS = 'respaldos-view';
i18n.addResourceBundle('es', NS, {
  tabPolicies: 'Políticas',
  tabRuns: 'Corridas',
  tabRestores: 'Restauraciones',
  tgWebsite: 'Sitio web',
  tgDatabase: 'Base de datos',
  tgMailbox: 'Buzón',
  tgFull: 'Cuenta completa',
  rsRequested: 'Solicitada',
  rsApproved: 'Aprobada',
  rsRejected: 'Rechazada',
  rsInProgress: 'En proceso',
  rsCompleted: 'Completada',
  rsFailed: 'Fallida',
  rsCancelled: 'Cancelada',
  fqHourly: 'Cada hora',
  fqDaily: 'Diaria',
  fqWeekly: 'Semanal',
  fqMonthly: 'Mensual',
  rpCompany: 'Empresa',
  rpProvider: 'Proveedor',
  rpCustomer: 'Cliente',
  rnRunning: 'En curso',
  rnSucceeded: 'Correcta',
  rnFailed: 'Fallida',
  rnPartial: 'Parcial',
  crumbInfra: 'Infraestructura',
  title: 'Respaldos',
  sub: 'Políticas de respaldo por recurso, corridas y la herramienta del nodo que las lee por API (o tarea asistida si no hay API).',
  tabsLabel: 'Secciones de respaldos',
  failed: 'No se pudo',
  confirmApprove: '¿Aprobar la restauración {{code}}?',
  restoreApproved: 'Restauración aprobada',
  rejectPrompt: 'Motivo del rechazo (lo verá el cliente):',
  restoreRejected: 'Restauración rechazada',
  confirmCancel: '¿Cancelar la restauración {{code}}?',
  restoreCancelled: 'Restauración cancelada',
  confirmStart: '¿Iniciar la restauración {{code}} en modo asistido? Se abrirá una tarea para el equipo.',
  restoreStarted: 'Restauración iniciada',
  failPrompt: 'Motivo del fallo (queda registrado):',
  markedFailed: 'Marcada como fallida',
  code: 'Código',
  customer: 'Cliente',
  service: 'Servicio',
  target: 'Objetivo',
  point: 'Punto',
  origin: 'Origen',
  viaPortal: 'Portal',
  viaSupport: 'Soporte',
  status: 'Estado',
  approve: 'Aprobar',
  reject: 'Rechazar',
  start: 'Iniciar',
  complete: 'Completar',
  markFail: 'Fallida',
  cancel: 'Cancelar',
  loading: 'Cargando…',
  onPage: '{{n}} en esta página',
  allF: 'Todas',
  refresh: 'Actualizar',
  loadError: 'No se pudo cargar:',
  retry: 'Reintentar',
  noRequests: 'Sin solicitudes',
  noRequestsText: 'Las solicitudes de restauración del portal y de soporte aparecerán aquí.',
  restoreCaption: 'Solicitudes de restauración',
  prev: 'Anterior',
  next: 'Siguiente',
  noEvidence: 'Falta la evidencia',
  noEvidenceText: 'Adjunta un archivo (captura, log o reporte) que acredite la restauración.',
  restoreDone: 'Restauración completada',
  completeFailed: 'No se pudo completar',
  completeTitle: 'Completar restauración',
  completeNote: 'Al completar se guarda la evidencia y la solicitud queda cerrada. Adjunta una captura, log o reporte (PDF/JPG/PNG/WEBP, máx. 10 MB).',
  evidence: 'Evidencia*',
  resultNotes: 'Notas del resultado',
  resultNotesPh: 'Qué se restauró y cualquier observación',
  confirmRemove: '¿Eliminar la política «{{name}}»?',
  policyRemoved: 'Política eliminada',
  policy: 'Política',
  frequency: 'Frecuencia',
  retention: 'Retención',
  days: '{{n}} días',
  responsible: 'Responsable',
  encryption: 'Cifrado',
  yes: 'Sí',
  no: 'No',
  active: 'Activa',
  inactive: 'Inactiva',
  edit: 'Editar',
  remove: 'Quitar',
  newPolicy: 'Nueva política',
  noPolicies: 'Sin políticas',
  noPoliciesText: 'Crea la primera política de respaldo para un recurso.',
  policiesCaption: 'Políticas de respaldo',
  noResource: 'Falta el recurso',
  noResourceText: 'Elige el recurso a respaldar.',
  policySaved: 'Política guardada',
  policyCreated: 'Política creada',
  saveFailed: 'No se pudo guardar',
  editPolicy: 'Editar política',
  newPolicyTitle: 'Nueva política de respaldo',
  resourcePrefix: 'Recurso:',
  change: 'Cambiar',
  resourceField: 'Recurso a respaldar*',
  resourcePh: 'Buscar recurso (nodo, servicio, servidor…)',
  searching: 'Buscando…',
  noResources: 'Sin recursos para «{{q}}».',
  choose: 'Elegir',
  defaultName: 'Respaldo {{name}}',
  name: 'Nombre*',
  retentionDays: 'Retención (días)*',
  backupOwner: 'Responsable del respaldo',
  rpo: 'RPO (min, opcional)',
  rto: 'RTO (min, opcional)',
  destination: 'Destino (opcional)',
  destinationPh: 'S3, servidor de respaldos…',
  assignee: 'Encargado (usuario)',
  none: '— Ninguno —',
  encryptedBackup: 'Respaldo cifrado',
  activePolicy: 'Política activa',
  save: 'Guardar',
  createPolicy: 'Crear política',
  startCol: 'Inicio',
  endCol: 'Fin',
  size: 'Tamaño',
  location: 'Ubicación',
  allPolicies: 'Todas las políticas',
  allM: 'Todos',
  logRun: 'Registrar corrida',
  noRuns: 'Sin corridas',
  noRunsText: 'Registra una corrida de respaldo o conéctala a la herramienta del nodo (fase posterior).',
  runsCaption: 'Corridas de respaldo',
  noEndTime: 'Falta la hora de fin',
  noEndTimeText: 'Una corrida terminada necesita hora de fin.',
  noDetail: 'Falta el detalle',
  noDetailText: 'Indica el detalle del fallo.',
  runLogged: 'Corrida registrada',
  logFailed: 'No se pudo registrar',
  logRunTitle: 'Registrar corrida de respaldo',
  policyReq: 'Política*',
  statusReq: 'Estado*',
  sizeMb: 'Tamaño (MB, opcional)',
  startReq: 'Inicio*',
  endReq: 'Fin*',
  endOpt: 'Fin (si terminó)',
  locationOpt: 'Ubicación (opcional)',
  locationPh: 'Ruta o id del punto de restauración',
  failureDetail: 'Detalle del fallo*',
  register: 'Registrar',
  // Herramientas y disparo bajo demanda.
  tabTools: 'Herramientas',
  toolOther: 'Otra',
  backupNow: 'Respaldar ahora',
  confirmBackupNow: '¿Lanzar un respaldo de «{{name}}» ahora?',
  backupStarted: 'Respaldo iniciado',
  backupAssisted: 'Tarea asistida creada',
  backupAssistedText: 'La herramienta del nodo no permite disparar por API; se abrió una tarea para el equipo.',
  node: 'Nodo',
  tool: 'Herramienta',
  api: 'API',
  apiOn: 'Habilitada',
  apiOff: 'Manual',
  capabilities: 'Capacidades',
  lastSync: 'Última sincronización',
  never: 'Nunca',
  capList: 'Listar',
  capTrigger: 'Disparar',
  capRestore: 'Restaurar',
  syncNow: 'Sincronizar',
  syncDone: 'Sincronización lista',
  syncDoneText: '{{created}} corridas nuevas de {{synced}} puntos vistos',
  newTool: 'Nueva herramienta',
  noTools: 'Sin herramientas',
  noToolsText: 'Enlaza un nodo con su herramienta de respaldos (JetBackup/cPanel) para leer los respaldos por API.',
  toolsCaption: 'Herramientas de respaldo por nodo',
  editTool: 'Editar herramienta',
  newToolTitle: 'Nueva herramienta de respaldos',
  nodeReq: 'Nodo*',
  chooseNode: '— Elige un nodo —',
  toolReq: 'Herramienta*',
  apiEnabled: 'API habilitada (lee y dispara respaldos automáticamente)',
  apiHint: 'Sin API, la lectura y la restauración se hacen como tarea asistida.',
  provider: 'Proveedor',
  chooseProvider: '— Elige un proveedor —',
  credential: 'Credencial (cuenta de proveedor)*',
  chooseCredential: '— Elige una credencial —',
  credentialHint: 'Habilitar la API exige una credencial guardada en la Bóveda.',
  notesOpt: 'Notas (opcional)',
  toolSaved: 'Herramienta guardada',
  toolCreated: 'Herramienta enlazada',
}, true, true);
i18n.addResourceBundle('en', NS, {
  tabPolicies: 'Policies',
  tabRuns: 'Runs',
  tabRestores: 'Restores',
  tgWebsite: 'Website',
  tgDatabase: 'Database',
  tgMailbox: 'Mailbox',
  tgFull: 'Full account',
  rsRequested: 'Requested',
  rsApproved: 'Approved',
  rsRejected: 'Rejected',
  rsInProgress: 'In progress',
  rsCompleted: 'Completed',
  rsFailed: 'Failed',
  rsCancelled: 'Cancelled',
  fqHourly: 'Hourly',
  fqDaily: 'Daily',
  fqWeekly: 'Weekly',
  fqMonthly: 'Monthly',
  rpCompany: 'Company',
  rpProvider: 'Provider',
  rpCustomer: 'Customer',
  rnRunning: 'Running',
  rnSucceeded: 'Succeeded',
  rnFailed: 'Failed',
  rnPartial: 'Partial',
  crumbInfra: 'Infrastructure',
  title: 'Backups',
  sub: 'Backup policies per resource, runs, and the node tool that reads them through its API (or an assisted task when there is none).',
  tabsLabel: 'Backup sections',
  failed: 'Something went wrong',
  confirmApprove: 'Approve restore {{code}}?',
  restoreApproved: 'Restore approved',
  rejectPrompt: 'Rejection reason (the customer will see it):',
  restoreRejected: 'Restore rejected',
  confirmCancel: 'Cancel restore {{code}}?',
  restoreCancelled: 'Restore cancelled',
  confirmStart: 'Start restore {{code}} in assisted mode? A task will be opened for the team.',
  restoreStarted: 'Restore started',
  failPrompt: 'Failure reason (it is recorded):',
  markedFailed: 'Marked as failed',
  code: 'Code',
  customer: 'Customer',
  service: 'Service',
  target: 'Target',
  point: 'Restore point',
  origin: 'Source',
  viaPortal: 'Portal',
  viaSupport: 'Support',
  status: 'Status',
  approve: 'Approve',
  reject: 'Reject',
  start: 'Start',
  complete: 'Complete',
  markFail: 'Failed',
  cancel: 'Cancel',
  loading: 'Loading…',
  onPage: '{{n}} on this page',
  allF: 'All',
  refresh: 'Refresh',
  loadError: 'Could not load:',
  retry: 'Retry',
  noRequests: 'No requests',
  noRequestsText: 'Restore requests from the portal and support will show up here.',
  restoreCaption: 'Restore requests',
  prev: 'Previous',
  next: 'Next',
  noEvidence: 'Evidence is missing',
  noEvidenceText: 'Attach a file (screenshot, log or report) that proves the restore.',
  restoreDone: 'Restore completed',
  completeFailed: 'Could not complete',
  completeTitle: 'Complete restore',
  completeNote: 'Completing saves the evidence and closes the request. Attach a screenshot, log or report (PDF/JPG/PNG/WEBP, max. 10 MB).',
  evidence: 'Evidence*',
  resultNotes: 'Result notes',
  resultNotesPh: 'What was restored and any remarks',
  confirmRemove: 'Delete the policy “{{name}}”?',
  policyRemoved: 'Policy deleted',
  policy: 'Policy',
  frequency: 'Frequency',
  retention: 'Retention',
  days: '{{n}} days',
  responsible: 'Responsible party',
  encryption: 'Encryption',
  yes: 'Yes',
  no: 'No',
  active: 'Active',
  inactive: 'Inactive',
  edit: 'Edit',
  remove: 'Remove',
  newPolicy: 'New policy',
  noPolicies: 'No policies',
  noPoliciesText: 'Create the first backup policy for a resource.',
  policiesCaption: 'Backup policies',
  noResource: 'Resource is missing',
  noResourceText: 'Choose the resource to back up.',
  policySaved: 'Policy saved',
  policyCreated: 'Policy created',
  saveFailed: 'Could not save',
  editPolicy: 'Edit policy',
  newPolicyTitle: 'New backup policy',
  resourcePrefix: 'Resource:',
  change: 'Change',
  resourceField: 'Resource to back up*',
  resourcePh: 'Search resource (node, service, server…)',
  searching: 'Searching…',
  noResources: 'No resources for “{{q}}”.',
  choose: 'Choose',
  defaultName: '{{name}} backup',
  name: 'Name*',
  retentionDays: 'Retention (days)*',
  backupOwner: 'Backup responsibility',
  rpo: 'RPO (min, optional)',
  rto: 'RTO (min, optional)',
  destination: 'Destination (optional)',
  destinationPh: 'S3, backup server…',
  assignee: 'Assignee (user)',
  none: '— None —',
  encryptedBackup: 'Encrypted backup',
  activePolicy: 'Active policy',
  save: 'Save',
  createPolicy: 'Create policy',
  startCol: 'Start',
  endCol: 'End',
  size: 'Size',
  location: 'Location',
  allPolicies: 'All policies',
  allM: 'All',
  logRun: 'Log run',
  noRuns: 'No runs',
  noRunsText: 'Log a backup run, or connect it to the node tool (later phase).',
  runsCaption: 'Backup runs',
  noEndTime: 'End time is missing',
  noEndTimeText: 'A finished run needs an end time.',
  noDetail: 'Details are missing',
  noDetailText: 'Describe the failure.',
  runLogged: 'Run logged',
  logFailed: 'Could not log',
  logRunTitle: 'Log backup run',
  policyReq: 'Policy*',
  statusReq: 'Status*',
  sizeMb: 'Size (MB, optional)',
  startReq: 'Start*',
  endReq: 'End*',
  endOpt: 'End (if finished)',
  locationOpt: 'Location (optional)',
  locationPh: 'Path or id of the restore point',
  failureDetail: 'Failure details*',
  register: 'Log',
  // Tools and on-demand trigger.
  tabTools: 'Tools',
  toolOther: 'Other',
  backupNow: 'Back up now',
  confirmBackupNow: 'Start a backup of “{{name}}” now?',
  backupStarted: 'Backup started',
  backupAssisted: 'Assisted task created',
  backupAssistedText: 'The node tool cannot trigger over its API; a task was opened for the team.',
  node: 'Node',
  tool: 'Tool',
  api: 'API',
  apiOn: 'Enabled',
  apiOff: 'Manual',
  capabilities: 'Capabilities',
  lastSync: 'Last sync',
  never: 'Never',
  capList: 'List',
  capTrigger: 'Trigger',
  capRestore: 'Restore',
  syncNow: 'Sync',
  syncDone: 'Sync complete',
  syncDoneText: '{{created}} new runs from {{synced}} points seen',
  newTool: 'New tool',
  noTools: 'No tools',
  noToolsText: 'Link a node to its backup tool (JetBackup/cPanel) to read backups through its API.',
  toolsCaption: 'Backup tools per node',
  editTool: 'Edit tool',
  newToolTitle: 'New backup tool',
  nodeReq: 'Node*',
  chooseNode: '— Choose a node —',
  toolReq: 'Tool*',
  apiEnabled: 'API enabled (reads and triggers backups automatically)',
  apiHint: 'Without the API, reads and restores are handled as an assisted task.',
  provider: 'Provider',
  chooseProvider: '— Choose a provider —',
  credential: 'Credential (provider account)*',
  chooseCredential: '— Choose a credential —',
  credentialHint: 'Enabling the API requires a credential stored in the Vault.',
  notesOpt: 'Notes (optional)',
  toolSaved: 'Tool saved',
  toolCreated: 'Tool linked',
}, true, true);
type Tab = 'politicas' | 'corridas' | 'herramientas' | 'restauraciones';
const TAB_KEYS: [Tab, string][] = [['politicas', 'tabPolicies'], ['corridas', 'tabRuns'], ['herramientas', 'tabTools'], ['restauraciones', 'tabRestores']];
const TOOL_LABEL: Record<BackupTool, string> = { jetbackup: 'JetBackup', cpanel_backup: 'cPanel', other: 'toolOther' };

const RTARGET: Record<RestoreTargetKind, string> = { website: 'tgWebsite', database: 'tgDatabase', mailbox: 'tgMailbox', full_account: 'tgFull' };
const RSTATUS: Record<RestoreRequestStatus, { key: string; kind: 'ok' | 'danger' | 'warn' | 'info' | '' }> = {
  requested: { key: 'rsRequested', kind: 'warn' }, approved: { key: 'rsApproved', kind: 'info' }, rejected: { key: 'rsRejected', kind: 'danger' },
  in_progress: { key: 'rsInProgress', kind: 'info' }, completed: { key: 'rsCompleted', kind: 'ok' }, failed: { key: 'rsFailed', kind: 'danger' }, cancelled: { key: 'rsCancelled', kind: '' },
};

const FREQ: Record<BackupFrequency, string> = { hourly: 'fqHourly', daily: 'fqDaily', weekly: 'fqWeekly', monthly: 'fqMonthly' };
const RESP: Record<BackupResponsibility, string> = { company: 'rpCompany', provider: 'rpProvider', customer: 'rpCustomer' };
const RUN: Record<BackupRunStatus, { key: string; kind: 'ok' | 'danger' | 'warn' | 'info' }> = {
  running: { key: 'rnRunning', kind: 'info' }, succeeded: { key: 'rnSucceeded', kind: 'ok' }, failed: { key: 'rnFailed', kind: 'danger' }, partial: { key: 'rnPartial', kind: 'warn' },
};
const fSize = (b: number | null) => (b == null ? '—' : b >= 1073741824 ? `${(b / 1073741824).toFixed(1)} GB` : `${Math.max(0.1, b / 1048576).toFixed(1)} MB`);

export default function RespaldosView({ param }: ViewProps) {
  const { t } = useTranslation(NS);
  const tabs: TabDef<Tab>[] = TAB_KEYS.map(([id, key]) => ({ id, label: t(key) }));
  const initial = (TAB_KEYS.some(([id]) => id === param) ? param : 'politicas') as Tab;
  const [tab, setTab] = useState<Tab>(initial);
  return (
    <>
      <PageHead crumbs={[[t('crumbInfra'), 'infra'], [t('title')]]} title={t('title')} sub={t('sub')} />
      <Tabs tabs={tabs} value={tab} onChange={setTab} label={t('tabsLabel')} style={{ marginBottom: 12 }} />
      {tab === 'politicas' ? <PoliciesTab /> : tab === 'corridas' ? <RunsTab /> : tab === 'herramientas' ? <ToolsTab /> : <RestoresTab />}
    </>
  );
}

/* ------------------------------ Restauraciones ------------------------------ */

function RestoresTab() {
  const { t } = useTranslation(NS);
  const { toast } = useApp();
  const can = useCan();
  const canApprove = can('monitoring.restore_request.approve');
  const canUpdate = can('monitoring.restore_request.update');
  const [status, setStatus] = useState('');
  const [cursor, setCursor] = useState<string | null>(null);
  const [busy, setBusy] = useState(false);
  const [completeFor, setCompleteFor] = useState<RestoreRequest | null>(null);
  const res = useLoad(() => mon.listRestoreRequests({ size: 25, cursor, filter: { status: status || undefined } }), [status, cursor]);
  const rows = res.data?.data ?? [];
  const meta = res.data?.meta;

  const act = async (fn: () => Promise<unknown>, ok: string, tone: 'ok' | 'warn' = 'ok') => {
    setBusy(true);
    try { await fn(); toast(ok, '', tone); res.reload(); } catch (e) { toast(t('failed'), errorText(e), 'err'); } finally { setBusy(false); }
  };
  const approve = (r: RestoreRequest) => { if (window.confirm(t('confirmApprove', { code: r.code }))) void act(() => mon.approveRestoreRequest(r.id, r.version), t('restoreApproved')); };
  const reject = (r: RestoreRequest) => { const reason = window.prompt(t('rejectPrompt')); if (reason && reason.trim()) void act(() => mon.rejectRestoreRequest(r.id, r.version, reason.trim()), t('restoreRejected')); };
  const cancel = (r: RestoreRequest) => { if (window.confirm(t('confirmCancel', { code: r.code }))) void act(() => mon.cancelRestoreRequest(r.id, r.version), t('restoreCancelled')); };
  const start = (r: RestoreRequest) => { if (window.confirm(t('confirmStart', { code: r.code }))) void act(() => mon.startRestoreRequest(r.id, r.version, 'assisted'), t('restoreStarted')); };
  const fail = (r: RestoreRequest) => { const n = window.prompt(t('failPrompt')); if (n && n.trim()) void act(() => mon.failRestoreRequest(r.id, r.version, n.trim()), t('markedFailed'), 'warn'); };

  const cols: Column<RestoreRequest>[] = [
    { key: 'code', header: t('code'), className: 'nw', render: (r) => <><b className="mono">{r.code}</b>{r.ticket ? <div className="sub mono">{r.ticket.number}</div> : null}</> },
    { key: 'c', header: t('customer'), minWidth: 150, render: (r) => (r.customer ? <a className="rowlink" href={href('cliente', r.customer.id)}>{r.customer.trade_name || r.customer.legal_name}</a> : '—') },
    { key: 'svc', header: t('service'), render: (r) => r.service?.label ?? r.service?.code ?? '—' },
    { key: 't', header: t('target'), render: (r) => <>{t(RTARGET[r.target_kind])}<div className="sub">{r.target_name}</div></> },
    { key: 'pt', header: t('point'), className: 'nw', render: (r) => fDateTime(r.restore_point_at) },
    { key: 'v', header: t('origin'), render: (r) => (r.requested_via === 'portal' ? t('viaPortal') : t('viaSupport')) },
    { key: 's', header: t('status'), render: (r) => <><Chip kind={RSTATUS[r.status].kind}>{t(RSTATUS[r.status].key)}</Chip>{r.rejection_reason ? <div className="sub">{r.rejection_reason}</div> : null}</> },
    { key: 'x', header: '', align: 'r', render: (r) => (
      <span style={{ display: 'inline-flex', gap: 5, justifyContent: 'flex-end', flexWrap: 'wrap' }}>
        {r.status === 'requested' && canApprove ? <><button className="btn sm primary" disabled={busy} onClick={() => approve(r)}>{t('approve')}</button><button className="btn sm" disabled={busy} onClick={() => reject(r)}>{t('reject')}</button></> : null}
        {r.status === 'approved' && canUpdate ? <button className="btn sm primary" disabled={busy} onClick={() => start(r)}>{t('start')}</button> : null}
        {r.status === 'in_progress' && canUpdate ? <><button className="btn sm primary" disabled={busy} onClick={() => setCompleteFor(r)}>{t('complete')}</button><button className="btn sm danger" disabled={busy} onClick={() => fail(r)}>{t('markFail')}</button></> : null}
        {(r.status === 'requested' || r.status === 'approved') && canUpdate ? <button className="btn sm danger" disabled={busy} onClick={() => cancel(r)}>{t('cancel')}</button> : null}
      </span>
    ) },
  ];

  return (
    <div className="card">
      <Toolbar count={res.loading ? t('loading') : t('onPage', { n: `${rows.length}${meta?.has_more ? '+' : ''}` })}>
        <Select value={status} onChange={(v) => { setStatus(v); setCursor(null); }} label={t('status')} options={[['', t('allF')], ...(Object.keys(RSTATUS) as RestoreRequestStatus[]).map((s): [string, string] => [s, t(RSTATUS[s].key)])]} />
        <button className="btn sm" onClick={res.reload}><Icon name="refresh" size="sm" /> {t('refresh')}</button>
      </Toolbar>
      {res.error ? <div className="card-b"><Note kind="warn">{t('loadError')} {errorText(res.error)} <button className="btn sm" onClick={res.reload}>{t('retry')}</button></Note></div>
        : !res.loading && !rows.length ? <div className="card-b"><EmptyState title={t('noRequests')} text={t('noRequestsText')} icon="restore" /></div>
          : <>
              <DataTable columns={cols} rows={rows} rowKey={(r) => r.id} caption={t('restoreCaption')} />
              <div className="card-b" style={{ display: 'flex', justifyContent: 'flex-end', gap: 8 }}>
                <button className="btn sm" disabled={res.loading || !meta?.prev_cursor} onClick={() => setCursor(meta?.prev_cursor ?? null)}>{t('prev')}</button>
                <button className="btn sm" disabled={res.loading || !meta?.next_cursor} onClick={() => setCursor(meta?.next_cursor ?? null)}>{t('next')}</button>
              </div>
            </>}
      {completeFor ? <CompleteRestoreModal req={completeFor} onClose={() => setCompleteFor(null)} onSaved={() => { setCompleteFor(null); res.reload(); }} /> : null}
    </div>
  );
}

function CompleteRestoreModal({ req, onClose, onSaved }: { req: RestoreRequest; onClose: () => void; onSaved: () => void }) {
  const { t } = useTranslation(NS);
  const { toast } = useApp();
  const [file, setFile] = useState<File | null>(null);
  const [notes, setNotes] = useState('');
  const [busy, setBusy] = useState(false);

  async function submit(e: FormEvent) {
    e.preventDefault();
    if (!file) { toast(t('noEvidence'), t('noEvidenceText'), 'err'); return; }
    setBusy(true);
    try {
      await mon.completeRestoreRequest(req.id, req.version, file, notes.trim() || undefined);
      toast(t('restoreDone'), req.code);
      onSaved();
    } catch (err) {
      toast(t('completeFailed'), errorText(err), 'err');
    } finally {
      setBusy(false);
    }
  }

  return (
    <Modal open bare onClose={onClose} title={t('completeTitle')} sub={req.code}>
      <form className="modal-b" onSubmit={(e) => void submit(e)}>
        <Note icon="info">{t('completeNote')}</Note>
        <label className="field full">{t('evidence')}<input className="input" type="file" accept=".pdf,.jpg,.jpeg,.png,.webp" onChange={(e) => setFile(e.target.files?.[0] ?? null)} /></label>
        <label className="field full">{t('resultNotes')}<textarea className="input" rows={2} value={notes} onChange={(e) => setNotes(e.target.value)} placeholder={t('resultNotesPh')} /></label>
        <div className="modal-f"><button type="button" className="btn" onClick={onClose}>{t('cancel')}</button><button className="btn primary" disabled={busy}>{t('complete')}</button></div>
      </form>
    </Modal>
  );
}

/* ------------------------------ Políticas ------------------------------ */

function PoliciesTab() {
  const { t } = useTranslation(NS);
  const { toast } = useApp();
  const can = useCan();
  const canEdit = can('monitoring.backup_policy.create') || can('monitoring.backup_policy.update');
  const canBackupNow = can('monitoring.backup_run.create');
  const [cursor, setCursor] = useState<string | null>(null);
  const [busy, setBusy] = useState(false);
  const res = useLoad(() => mon.listBackupPolicies({ size: 25, cursor, sort: 'name' }), [cursor]);
  const rows = res.data?.data ?? [];
  const meta = res.data?.meta;
  const [form, setForm] = useState<BackupPolicy | 'new' | null>(null);

  const remove = async (p: BackupPolicy) => {
    if (!window.confirm(t('confirmRemove', { name: p.name }))) return;
    try {
      await mon.removeBackupPolicy(p.id);
      toast(t('policyRemoved'));
      res.reload();
    } catch (e) {
      toast(t('failed'), errorText(e), 'err');
    }
  };

  const backupNow = async (p: BackupPolicy) => {
    if (!window.confirm(t('confirmBackupNow', { name: p.name }))) return;
    setBusy(true);
    try {
      const r = await mon.triggerBackupNow(p.id);
      if (r && 'mode' in r && r.mode === 'assisted') toast(t('backupAssisted'), t('backupAssistedText'), 'warn');
      else toast(t('backupStarted'), p.name);
    } catch (e) {
      toast(t('failed'), errorText(e), 'err');
    } finally {
      setBusy(false);
    }
  };

  const cols: Column<BackupPolicy>[] = [
    { key: 'name', header: t('policy'), render: (p) => <div><strong>{p.name}</strong><div className="muted sm">{p.resource?.name ?? '—'}{p.service?.label ? ` · ${p.service.label}` : ''}</div></div> },
    { key: 'freq', header: t('frequency'), render: (p) => t(FREQ[p.frequency]) },
    { key: 'ret', header: t('retention'), className: 'nw', render: (p) => t('days', { n: p.retention_days }) },
    { key: 'resp', header: t('responsible'), render: (p) => t(RESP[p.responsibility]) },
    { key: 'enc', header: t('encryption'), render: (p) => (p.encrypted ? <Chip kind="ok">{t('yes')}</Chip> : <Chip kind="warn">{t('no')}</Chip>) },
    { key: 'act', header: t('status'), render: (p) => <Chip kind={p.is_active ? 'ok' : ''}>{p.is_active ? t('active') : t('inactive')}</Chip> },
    { key: 'x', header: '', align: 'r', render: (p) => ((canEdit || canBackupNow) ? (
      <span style={{ display: 'inline-flex', gap: 5, justifyContent: 'flex-end' }}>
        {canBackupNow && p.is_active ? <button className="btn sm" disabled={busy} onClick={() => void backupNow(p)}>{t('backupNow')}</button> : null}
        {canEdit ? <button className="btn sm" onClick={() => setForm(p)}>{t('edit')}</button> : null}
        {can('monitoring.backup_policy.delete') ? <button className="btn sm danger" onClick={() => void remove(p)}>{t('remove')}</button> : null}
      </span>
    ) : null) },
  ];

  return (
    <div className="card">
      <Toolbar count={res.loading ? t('loading') : t('onPage', { n: `${rows.length}${meta?.has_more ? '+' : ''}` })}>
        {can('monitoring.backup_policy.create') ? <button className="btn primary" onClick={() => setForm('new')}><Icon name="plus" size="sm" /> {t('newPolicy')}</button> : null}
        <button className="btn sm" onClick={res.reload}><Icon name="refresh" size="sm" /> {t('refresh')}</button>
      </Toolbar>
      {res.error ? <div className="card-b"><Note kind="warn">{t('loadError')} {errorText(res.error)} <button className="btn sm" onClick={res.reload}>{t('retry')}</button></Note></div>
        : !res.loading && !rows.length ? <div className="card-b"><EmptyState title={t('noPolicies')} text={t('noPoliciesText')} icon="restore" /></div>
          : <>
              <DataTable columns={cols} rows={rows} rowKey={(p) => p.id} caption={t('policiesCaption')} />
              <div className="card-b" style={{ display: 'flex', justifyContent: 'flex-end', gap: 8 }}>
                <button className="btn sm" disabled={res.loading || !meta?.prev_cursor} onClick={() => setCursor(meta?.prev_cursor ?? null)}>{t('prev')}</button>
                <button className="btn sm" disabled={res.loading || !meta?.next_cursor} onClick={() => setCursor(meta?.next_cursor ?? null)}>{t('next')}</button>
              </div>
            </>}
      {form ? <PolicyModal policy={form === 'new' ? null : form} onClose={() => setForm(null)} onSaved={() => { setForm(null); res.reload(); }} /> : null}
    </div>
  );
}

function PolicyModal({ policy, onClose, onSaved }: { policy: BackupPolicy | null; onClose: () => void; onSaved: () => void }) {
  const { t } = useTranslation(NS);
  const { toast } = useApp();
  const { staff } = useLookups();
  const [rq, setRq] = useState('');
  const [rqDeb, setRqDeb] = useState('');
  const [resourceId, setResourceId] = useState(policy?.resource_id ?? '');
  const [resourceName, setResourceName] = useState(policy?.resource?.name ?? '');
  const [name, setName] = useState(policy?.name ?? '');
  const [frequency, setFrequency] = useState<BackupFrequency>(policy?.frequency ?? 'daily');
  const [retention, setRetention] = useState(String(policy?.retention_days ?? 14));
  const [responsibility, setResponsibility] = useState<BackupResponsibility>(policy?.responsibility ?? 'company');
  const [rpo, setRpo] = useState(policy?.rpo_minutes != null ? String(policy.rpo_minutes) : '');
  const [rto, setRto] = useState(policy?.rto_minutes != null ? String(policy.rto_minutes) : '');
  const [encrypted, setEncrypted] = useState(policy?.encrypted ?? true);
  const [isActive, setIsActive] = useState(policy?.is_active ?? true);
  const [destination, setDestination] = useState(policy?.destination ?? '');
  const [owner, setOwner] = useState(policy?.responsible_user_id ?? '');
  const [busy, setBusy] = useState(false);

  useEffect(() => { const timer = setTimeout(() => setRqDeb(rq.trim()), 300); return () => clearTimeout(timer); }, [rq]);
  const search = useLoad(() => (rqDeb && !resourceId ? hub.inventory.resources.list({ q: rqDeb, size: 8 }).then((r) => r.data) : Promise.resolve([])), [rqDeb, resourceId]);

  async function submit(e: FormEvent) {
    e.preventDefault();
    if (!resourceId) { toast(t('noResource'), t('noResourceText'), 'err'); return; }
    const input: BackupPolicyInput = {
      resource_id: resourceId, name: name.trim(), frequency, retention_days: Math.max(1, Number(retention) || 1),
      responsibility, rpo_minutes: rpo.trim() ? Number(rpo) : null, rto_minutes: rto.trim() ? Number(rto) : null,
      encrypted, is_active: isActive, destination: destination.trim() || null, responsible_user_id: owner || null,
    };
    setBusy(true);
    try {
      if (policy) await mon.updateBackupPolicy(policy.id, policy.version, input);
      else await mon.createBackupPolicy(input);
      toast(policy ? t('policySaved') : t('policyCreated'));
      onSaved();
    } catch (err) {
      toast(t('saveFailed'), errorText(err), 'err');
    } finally {
      setBusy(false);
    }
  }

  return (
    <Modal open wide bare onClose={onClose} title={policy ? t('editPolicy') : t('newPolicyTitle')}>
      <form className="modal-b" onSubmit={(e) => void submit(e)}>
        {resourceId ? (
          <div className="field full" style={{ display: 'flex', alignItems: 'center', gap: 10, justifyContent: 'space-between' }}>
            <span>{t('resourcePrefix')} <b>{resourceName || resourceId}</b></span>
            {!policy ? <button type="button" className="btn sm" onClick={() => { setResourceId(''); setResourceName(''); }}>{t('change')}</button> : null}
          </div>
        ) : (
          <>
            <label className="field full">{t('resourceField')}<input className="input" value={rq} placeholder={t('resourcePh')} onChange={(e) => setRq(e.target.value)} /></label>
            {rqDeb ? (search.loading ? <p className="sub">{t('searching')}</p> : (search.data ?? []).length === 0 ? <p className="sub">{t('noResources', { q: rqDeb })}</p> : (
              <ul className="rows full">
                {(search.data ?? []).map((r) => (
                  <li key={r.id} style={{ display: 'flex', alignItems: 'center', gap: 8 }}>
                    <div className="grow"><b>{r.name}</b> <span className="sub">· {r.type}</span></div>
                    <button type="button" className="btn sm" onClick={() => { setResourceId(r.id); setResourceName(r.name); if (!name) setName(t('defaultName', { name: r.name })); }}>{t('choose')}</button>
                  </li>
                ))}
              </ul>
            )) : null}
          </>
        )}
        <label className="field">{t('name')}<input required className="input" value={name} onChange={(e) => setName(e.target.value)} /></label>
        <label className="field">{t('frequency')}<Select value={frequency} onChange={(v) => setFrequency(v as BackupFrequency)} label="" options={(Object.keys(FREQ) as BackupFrequency[]).map((f) => [f, t(FREQ[f])])} /></label>
        <label className="field">{t('retentionDays')}<input required className="input" type="number" min={1} value={retention} onChange={(e) => setRetention(e.target.value)} /></label>
        <label className="field">{t('backupOwner')}<Select value={responsibility} onChange={(v) => setResponsibility(v as BackupResponsibility)} label="" options={(Object.keys(RESP) as BackupResponsibility[]).map((r) => [r, t(RESP[r])])} /></label>
        <label className="field">{t('rpo')}<input className="input" type="number" min={1} value={rpo} onChange={(e) => setRpo(e.target.value)} /></label>
        <label className="field">{t('rto')}<input className="input" type="number" min={1} value={rto} onChange={(e) => setRto(e.target.value)} /></label>
        <label className="field full">{t('destination')}<input className="input" value={destination} placeholder={t('destinationPh')} onChange={(e) => setDestination(e.target.value)} /></label>
        <label className="field">{t('assignee')}<select className="input" value={owner} onChange={(e) => setOwner(e.target.value)}><option value="">{t('none')}</option>{staff.map((u) => <option key={u.id} value={u.id}>{u.name}</option>)}</select></label>
        <label className="field" style={{ flexDirection: 'row', alignItems: 'center', gap: 8 }}><input type="checkbox" checked={encrypted} onChange={(e) => setEncrypted(e.target.checked)} /> {t('encryptedBackup')}</label>
        <label className="field" style={{ flexDirection: 'row', alignItems: 'center', gap: 8 }}><input type="checkbox" checked={isActive} onChange={(e) => setIsActive(e.target.checked)} /> {t('activePolicy')}</label>
        <div className="modal-f"><button type="button" className="btn" onClick={onClose}>{t('cancel')}</button><button className="btn primary" disabled={busy}>{policy ? t('save') : t('createPolicy')}</button></div>
      </form>
    </Modal>
  );
}

/* ------------------------------ Corridas ------------------------------ */

function RunsTab() {
  const { t } = useTranslation(NS);
  const can = useCan();
  const [status, setStatus] = useState('');
  const [policyF, setPolicyF] = useState('');
  const [cursor, setCursor] = useState<string | null>(null);
  const policies = useLoad(() => mon.listBackupPolicies({ size: 100, sort: 'name' }), []);
  const res = useLoad(() => mon.listBackupRuns({ size: 25, cursor, filter: { status: status || undefined, backup_policy_id: policyF || undefined } }), [status, policyF, cursor]);
  const rows = res.data?.data ?? [];
  const meta = res.data?.meta;
  const [creating, setCreating] = useState(false);

  const cols: Column<BackupRun>[] = [
    { key: 's', header: t('startCol'), className: 'nw', render: (r) => fDateTime(r.started_at) },
    { key: 'p', header: t('policy'), render: (r) => r.policy?.name ?? '—' },
    { key: 'st', header: t('status'), render: (r) => <><Chip kind={RUN[r.status].kind}>{t(RUN[r.status].key)}</Chip>{r.error ? <div className="sub">{r.error}</div> : null}</> },
    { key: 'f', header: t('endCol'), className: 'nw', render: (r) => fDateTime(r.finished_at) },
    { key: 'sz', header: t('size'), align: 'r', className: 'nw', render: (r) => fSize(r.size_bytes) },
    { key: 'loc', header: t('location'), render: (r) => r.location ?? <span className="sub">—</span> },
  ];

  return (
    <div className="card">
      <Toolbar count={res.loading ? t('loading') : t('onPage', { n: `${rows.length}${meta?.has_more ? '+' : ''}` })}>
        <Select value={policyF} onChange={(v) => { setPolicyF(v); setCursor(null); }} label={t('policy')} options={[['', t('allPolicies')], ...(policies.data?.data ?? []).map((p): [string, string] => [p.id, p.name])]} />
        <Select value={status} onChange={(v) => { setStatus(v); setCursor(null); }} label={t('status')} options={[['', t('allM')], ['succeeded', t('rnSucceeded')], ['failed', t('rnFailed')], ['partial', t('rnPartial')], ['running', t('rnRunning')]]} />
        {can('monitoring.backup_run.create') ? <button className="btn primary" onClick={() => setCreating(true)} disabled={(policies.data?.data ?? []).length === 0}><Icon name="plus" size="sm" /> {t('logRun')}</button> : null}
        <button className="btn sm" onClick={res.reload}><Icon name="refresh" size="sm" /> {t('refresh')}</button>
      </Toolbar>
      {res.error ? <div className="card-b"><Note kind="warn">{t('loadError')} {errorText(res.error)} <button className="btn sm" onClick={res.reload}>{t('retry')}</button></Note></div>
        : !res.loading && !rows.length ? <div className="card-b"><EmptyState title={t('noRuns')} text={t('noRunsText')} icon="restore" /></div>
          : <>
              <DataTable columns={cols} rows={rows} rowKey={(r) => r.id} caption={t('runsCaption')} />
              <div className="card-b" style={{ display: 'flex', justifyContent: 'flex-end', gap: 8 }}>
                <button className="btn sm" disabled={res.loading || !meta?.prev_cursor} onClick={() => setCursor(meta?.prev_cursor ?? null)}>{t('prev')}</button>
                <button className="btn sm" disabled={res.loading || !meta?.next_cursor} onClick={() => setCursor(meta?.next_cursor ?? null)}>{t('next')}</button>
              </div>
            </>}
      {creating ? <RunModal policies={policies.data?.data ?? []} onClose={() => setCreating(false)} onSaved={() => { setCreating(false); res.reload(); }} /> : null}
    </div>
  );
}

function RunModal({ policies, onClose, onSaved }: { policies: BackupPolicy[]; onClose: () => void; onSaved: () => void }) {
  const { t } = useTranslation(NS);
  const { toast } = useApp();
  const [policyId, setPolicyId] = useState(policies[0]?.id ?? '');
  const [status, setStatus] = useState<BackupRunStatus>('succeeded');
  const [startedAt, setStartedAt] = useState('');
  const [finishedAt, setFinishedAt] = useState('');
  const [sizeMb, setSizeMb] = useState('');
  const [location, setLocation] = useState('');
  const [error, setError] = useState('');
  const [busy, setBusy] = useState(false);
  const terminated = status !== 'running';

  async function submit(e: FormEvent) {
    e.preventDefault();
    if (!policyId || !startedAt) return;
    if (terminated && !finishedAt) { toast(t('noEndTime'), t('noEndTimeText'), 'err'); return; }
    if ((status === 'failed' || status === 'partial') && !error.trim()) { toast(t('noDetail'), t('noDetailText'), 'err'); return; }
    setBusy(true);
    try {
      await mon.createBackupRun({
        backup_policy_id: policyId, status,
        started_at: new Date(startedAt).toISOString(),
        finished_at: finishedAt ? new Date(finishedAt).toISOString() : null,
        size_bytes: sizeMb.trim() ? Math.round(Number(sizeMb) * 1048576) : null,
        location: location.trim() || null, error: error.trim() || null,
      });
      toast(t('runLogged'));
      onSaved();
    } catch (err) {
      toast(t('logFailed'), errorText(err), 'err');
    } finally {
      setBusy(false);
    }
  }

  return (
    <Modal open bare onClose={onClose} title={t('logRunTitle')}>
      <form className="modal-b" onSubmit={(e) => void submit(e)}>
        <label className="field full">{t('policyReq')}<select required className="input" value={policyId} onChange={(e) => setPolicyId(e.target.value)}>{policies.map((p) => <option key={p.id} value={p.id}>{p.name}</option>)}</select></label>
        <label className="field">{t('statusReq')}<Select value={status} onChange={(v) => setStatus(v as BackupRunStatus)} label="" options={(Object.keys(RUN) as BackupRunStatus[]).map((s) => [s, t(RUN[s].key)])} /></label>
        <label className="field">{t('sizeMb')}<input className="input" type="number" min={0} step="0.1" value={sizeMb} onChange={(e) => setSizeMb(e.target.value)} /></label>
        <label className="field">{t('startReq')}<input required type="datetime-local" className="input" value={startedAt} onChange={(e) => setStartedAt(e.target.value)} /></label>
        <label className="field">{terminated ? t('endReq') : t('endOpt')}<input type="datetime-local" className="input" value={finishedAt} onChange={(e) => setFinishedAt(e.target.value)} /></label>
        <label className="field full">{t('locationOpt')}<input className="input" value={location} placeholder={t('locationPh')} onChange={(e) => setLocation(e.target.value)} /></label>
        {status === 'failed' || status === 'partial' ? <label className="field full">{t('failureDetail')}<textarea className="input" rows={2} value={error} onChange={(e) => setError(e.target.value)} /></label> : null}
        <div className="modal-f"><button type="button" className="btn" onClick={onClose}>{t('cancel')}</button><button className="btn primary" disabled={busy}>{t('register')}</button></div>
      </form>
    </Modal>
  );
}

/* ------------------------------ Herramientas ------------------------------ */

const CAP_KEY: Record<BackupCapability, string> = { list: 'capList', trigger: 'capTrigger', restore: 'capRestore' };

function ToolsTab() {
  const { t } = useTranslation(NS);
  const { toast } = useApp();
  const can = useCan();
  const canEdit = can('monitoring.backup_tool_account.create') || can('monitoring.backup_tool_account.update');
  const canCreate = can('monitoring.backup_tool_account.create');
  const canSync = can('monitoring.backup_tool_account.update');
  const [cursor, setCursor] = useState<string | null>(null);
  const [busy, setBusy] = useState(false);
  const nodes = useLoad(() => hub.inventory.hostingNodes.list({ size: 100 }), []);
  const res = useLoad(() => mon.listBackupToolAccounts({ size: 25, cursor }), [cursor]);
  const rows = res.data?.data ?? [];
  const meta = res.data?.meta;
  const [form, setForm] = useState<BackupToolAccount | 'new' | null>(null);
  const nodeList = nodes.data?.data ?? [];
  const nodeName = (id: string) => nodeList.find((n) => n.id === id)?.hostname ?? id;
  const toolLabel = (tool: BackupTool) => (tool === 'other' ? t('toolOther') : TOOL_LABEL[tool]);

  const sync = async (a: BackupToolAccount) => {
    setBusy(true);
    try {
      const r = await mon.syncBackupToolAccount(a.id);
      toast(t('syncDone'), t('syncDoneText', { created: r.created, synced: r.synced }));
      res.reload();
    } catch (e) {
      toast(t('failed'), errorText(e), 'err');
    } finally {
      setBusy(false);
    }
  };

  const cols: Column<BackupToolAccount>[] = [
    { key: 'n', header: t('node'), render: (a) => <strong>{nodeName(a.hosting_node_id)}</strong> },
    { key: 't', header: t('tool'), render: (a) => toolLabel(a.tool) },
    { key: 'api', header: t('api'), render: (a) => <Chip kind={a.api_enabled ? 'ok' : ''}>{a.api_enabled ? t('apiOn') : t('apiOff')}</Chip> },
    { key: 'c', header: t('capabilities'), render: (a) => (a.capabilities.length ? a.capabilities.map((c) => t(CAP_KEY[c])).join(', ') : <span className="sub">—</span>) },
    { key: 'ls', header: t('lastSync'), className: 'nw', render: (a) => (a.last_synced_at ? fDateTime(a.last_synced_at) : <span className="sub">{t('never')}</span>) },
    { key: 's', header: t('status'), render: (a) => <Chip kind={a.status === 'active' ? 'ok' : ''}>{a.status === 'active' ? t('active') : t('inactive')}</Chip> },
    { key: 'x', header: '', align: 'r', render: (a) => (
      <span style={{ display: 'inline-flex', gap: 5, justifyContent: 'flex-end' }}>
        {canSync && a.api_enabled && a.status === 'active' ? <button className="btn sm" disabled={busy} onClick={() => void sync(a)}>{t('syncNow')}</button> : null}
        {canEdit ? <button className="btn sm" onClick={() => setForm(a)}>{t('edit')}</button> : null}
      </span>
    ) },
  ];

  return (
    <div className="card">
      <Toolbar count={res.loading ? t('loading') : t('onPage', { n: `${rows.length}${meta?.has_more ? '+' : ''}` })}>
        {canCreate ? <button className="btn primary" onClick={() => setForm('new')} disabled={nodeList.length === 0}><Icon name="plus" size="sm" /> {t('newTool')}</button> : null}
        <button className="btn sm" onClick={res.reload}><Icon name="refresh" size="sm" /> {t('refresh')}</button>
      </Toolbar>
      {res.error ? <div className="card-b"><Note kind="warn">{t('loadError')} {errorText(res.error)} <button className="btn sm" onClick={res.reload}>{t('retry')}</button></Note></div>
        : !res.loading && !rows.length ? <div className="card-b"><EmptyState title={t('noTools')} text={t('noToolsText')} icon="restore" /></div>
          : <>
              <DataTable columns={cols} rows={rows} rowKey={(a) => a.id} caption={t('toolsCaption')} />
              <div className="card-b" style={{ display: 'flex', justifyContent: 'flex-end', gap: 8 }}>
                <button className="btn sm" disabled={res.loading || !meta?.prev_cursor} onClick={() => setCursor(meta?.prev_cursor ?? null)}>{t('prev')}</button>
                <button className="btn sm" disabled={res.loading || !meta?.next_cursor} onClick={() => setCursor(meta?.next_cursor ?? null)}>{t('next')}</button>
              </div>
            </>}
      {form ? <ToolModal account={form === 'new' ? null : form} nodes={nodeList} onClose={() => setForm(null)} onSaved={() => { setForm(null); res.reload(); }} /> : null}
    </div>
  );
}

function ToolModal({ account, nodes, onClose, onSaved }: { account: BackupToolAccount | null; nodes: HostingNode[]; onClose: () => void; onSaved: () => void }) {
  const { t } = useTranslation(NS);
  const { toast } = useApp();
  const [hostingNodeId, setHostingNodeId] = useState(account?.hosting_node_id ?? '');
  const [tool, setTool] = useState<BackupTool>(account?.tool ?? 'cpanel_backup');
  const [apiEnabled, setApiEnabled] = useState(account?.api_enabled ?? false);
  const [status, setStatus] = useState<BackupToolStatus>(account?.status ?? 'active');
  const [notes, setNotes] = useState(account?.notes ?? '');
  const [providerId, setProviderId] = useState('');
  const [providerAccountId, setProviderAccountId] = useState(account?.provider_account_id ?? '');
  const [busy, setBusy] = useState(false);

  const providers = useLoad(() => hub.providers.list({ size: 100 }), []);
  const accounts = useLoad(() => (providerId ? hub.providers.accounts(providerId, { size: 100 }) : Promise.resolve(null)), [providerId]);

  async function submit(e: FormEvent) {
    e.preventDefault();
    if (!hostingNodeId) return;
    if (apiEnabled && !providerAccountId) { toast(t('credential'), t('credentialHint'), 'err'); return; }
    const input: BackupToolAccountInput = {
      hosting_node_id: hostingNodeId, tool, api_enabled: apiEnabled,
      provider_account_id: providerAccountId || null, status, notes: notes.trim() || null,
    };
    setBusy(true);
    try {
      if (account) await mon.updateBackupToolAccount(account.id, account.version, input);
      else await mon.createBackupToolAccount(input);
      toast(account ? t('toolSaved') : t('toolCreated'));
      onSaved();
    } catch (err) {
      toast(t('saveFailed'), errorText(err), 'err');
    } finally {
      setBusy(false);
    }
  }

  return (
    <Modal open bare onClose={onClose} title={account ? t('editTool') : t('newToolTitle')}>
      <form className="modal-b" onSubmit={(e) => void submit(e)}>
        <label className="field full">{t('nodeReq')}<select required className="input" value={hostingNodeId} onChange={(e) => setHostingNodeId(e.target.value)} disabled={!!account}><option value="">{t('chooseNode')}</option>{nodes.map((n) => <option key={n.id} value={n.id}>{n.hostname}</option>)}</select></label>
        <label className="field">{t('toolReq')}<Select value={tool} onChange={(v) => setTool(v as BackupTool)} label="" options={(Object.keys(TOOL_LABEL) as BackupTool[]).map((x) => [x, x === 'other' ? t('toolOther') : TOOL_LABEL[x]])} /></label>
        <label className="field">{t('status')}<Select value={status} onChange={(v) => setStatus(v as BackupToolStatus)} label="" options={[['active', t('active')], ['inactive', t('inactive')]]} /></label>
        <label className="field full" style={{ flexDirection: 'row', alignItems: 'center', gap: 8 }}><input type="checkbox" checked={apiEnabled} onChange={(e) => setApiEnabled(e.target.checked)} /> {t('apiEnabled')}</label>
        <div className="field full"><Note icon="info">{t('apiHint')}</Note></div>
        {apiEnabled ? (
          <>
            <label className="field">{t('provider')}<select className="input" value={providerId} onChange={(e) => { setProviderId(e.target.value); setProviderAccountId(''); }}><option value="">{t('chooseProvider')}</option>{(providers.data?.data ?? []).map((p) => <option key={p.id} value={p.id}>{p.name}</option>)}</select></label>
            <label className="field">{t('credential')}<select className="input" value={providerAccountId} onChange={(e) => setProviderAccountId(e.target.value)} disabled={!providerId}><option value="">{t('chooseCredential')}</option>{(accounts.data?.data ?? []).map((a) => <option key={a.id} value={a.id}>{a.label}</option>)}</select></label>
            <div className="field full"><Note icon="info">{t('credentialHint')}</Note></div>
          </>
        ) : null}
        <label className="field full">{t('notesOpt')}<textarea className="input" rows={2} value={notes} onChange={(e) => setNotes(e.target.value)} /></label>
        <div className="modal-f"><button type="button" className="btn" onClick={onClose}>{t('cancel')}</button><button className="btn primary" disabled={busy}>{account ? t('save') : t('newTool')}</button></div>
      </form>
    </Modal>
  );
}
