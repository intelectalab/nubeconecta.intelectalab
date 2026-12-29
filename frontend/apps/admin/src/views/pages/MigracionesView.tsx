/**
 * Migración desde otros sistemas (AUT §28, P-AUT-13 lista y P-AUT-14 detalle).
 * Máquina de estados 35: analyze (draft/mapped/failed), dry-run (mapped),
 * run (dry_run_ready), cancel (draft/mapped/dry_run_ready/failed).
 */
import { useTranslation } from 'react-i18next';
import i18n from '../../i18n';
import { useState, type FormEvent } from 'react';
import {
  isProblem, EXTERNAL_MIGRATION_ENTITY_LABELS, EXTERNAL_MIGRATION_ITEM_STATUS_LABELS, EXTERNAL_MIGRATION_KIND_LABELS,
  EXTERNAL_MIGRATION_STATUS_LABELS, EXTERNAL_MIGRATION_SYSTEM_LABELS,
  type ExternalMigration, type ExternalMigrationEntity, type ExternalMigrationItemStatus, type ExternalMigrationSourceKind,
  type ExternalMigrationStatus, type ExternalMigrationSystem,
} from '@hub/api';
import { hub } from '../../auth/client';
import { useApp } from '../../app/context';
import type { ViewProps } from '../../app/routes';
import { Icon } from '../../components/Icon';
import { Chip, EmptyState, Note, PageHead, Select, Skeleton } from '../../components/ui';
import { errorText, fDate, fDateTime, useCan, useLoad } from './clientes/shared';

const NS = 'migraciones-view';
i18n.addResourceBundle('es', NS, {
  chooseEntity: 'Elija al menos una entidad',
  created: 'Migración creada',
  checkFields: 'Revise los campos',
  createFailed: 'No se pudo crear la migración',
  crumbConfig: 'Configuración',
  title: 'Migración desde otros sistemas',
  sub: 'Traiga clientes, servicios, dominios y facturas (como historial) desde su sistema anterior.',
  newMigration: 'Nueva migración',
  dataSource: 'Origen de los datos',
  sourceSystem: 'Sistema de origen',
  delivery: 'Forma de entrega',
  version: 'Versión del sistema (opcional)',
  credentials: 'Credenciales de la API (id del secreto en la Bóveda)',
  secretPh: 'Identificador del secreto',
  sqlDump: 'Volcado SQL',
  csvBundle: 'Paquete CSV (.zip)',
  whatMigrates: 'Qué se migra',
  creating: 'Creando…',
  create: 'Crear migración',
  cancel: 'Cancelar',
  status: 'Estado',
  allStatuses: 'Todos los estados',
  count_one: '{{count}} migración',
  count_other: '{{count}} migraciones',
  listError: 'No se pudieron cargar las migraciones:',
  retry: 'Reintentar',
  colSource: 'Origen',
  colDelivery: 'Entrega',
  colDetected: 'Registros detectados',
  colCreated: 'Creada',
  view: 'Ver',
  empty: 'Sin migraciones',
  emptyFiltered: 'No hay migraciones con este estado.',
  emptyText: 'Todavía no ha iniciado ninguna migración desde otro sistema.',
  actionFailed: 'No se pudo completar la acción',
  notObject: 'El mapeo no es un JSON válido',
  notObjectText: 'Debe ser un objeto, por ejemplo {"productos": {}}.',
  mappingSaved: 'Mapeo guardado',
  reportUnavailable: 'El reporte no está disponible',
  reportFailed: 'No se pudo abrir el reporte',
  cancelled: 'Migración cancelada',
  back: 'Volver a migraciones',
  from: 'Migración desde {{system}}',
  detailTitle: 'Detalle de migración',
  createdAt: 'creada {{date}}',
  detailError: 'No se pudo cargar la migración:',
  statusActions: 'Estado y acciones',
  inProgress: 'El proceso está en curso.',
  refresh: 'Actualizar',
  analysisDone: 'Análisis completado',
  analyze: 'Analizar origen',
  dryRunDone: 'Simulación lista',
  dryRun: 'Simular importación',
  confirmRun: '¿Ejecutar la migración? Se importarán los registros simulados.',
  runDone: 'Migración ejecutada',
  run: 'Ejecutar migración',
  cancelMigration: 'Cancelar migración',
  downloadReport: 'Descargar reporte',
  cancelReason: 'Motivo de la cancelación',
  confirmCancel: 'Confirmar cancelación',
  startEnd: 'Inicio {{start}} · fin {{end}}',
  detected: 'Registros detectados',
  noCounts: 'Aún no hay conteos. Ejecute «Analizar origen» para obtenerlos.',
  chosen: 'Entidades elegidas: {{list}}',
  mappingTitle: 'Mapeo de productos, estados y monedas',
  mappingLabel: 'Mapeo (JSON)',
  saveMapping: 'Guardar mapeo',
  discard: 'Descartar cambios',
  rerun: 'Tras cambiar el mapeo vuelva a simular antes de ejecutar.',
  processed: 'Registros procesados',
  recordStatus: 'Estado del registro',
  onPage: '{{n}} en esta página',
  itemsError: 'No se pudieron cargar los registros:',
  colEntity: 'Entidad',
  colExternalId: 'Id en el origen',
  colTarget: 'Destino',
  colError: 'Error',
  noItems: 'Sin registros',
  noItemsText: 'Aún no hay registros procesados con este filtro.',
});
i18n.addResourceBundle('en', NS, {
  chooseEntity: 'Choose at least one entity',
  created: 'Migration created',
  checkFields: 'Check the fields',
  createFailed: 'Could not create the migration',
  crumbConfig: 'Settings',
  title: 'Migration from other systems',
  sub: 'Bring customers, services, domains and invoices (as history) from your previous system.',
  newMigration: 'New migration',
  dataSource: 'Data source',
  sourceSystem: 'Source system',
  delivery: 'Delivery method',
  version: 'System version (optional)',
  credentials: 'API credentials (secret id in the Vault)',
  secretPh: 'Secret identifier',
  sqlDump: 'SQL dump',
  csvBundle: 'CSV bundle (.zip)',
  whatMigrates: 'What is migrated',
  creating: 'Creating…',
  create: 'Create migration',
  cancel: 'Cancel',
  status: 'Status',
  allStatuses: 'All statuses',
  count_one: '{{count}} migration',
  count_other: '{{count}} migrations',
  listError: 'Could not load the migrations:',
  retry: 'Retry',
  colSource: 'Source',
  colDelivery: 'Delivery',
  colDetected: 'Detected records',
  colCreated: 'Created',
  view: 'View',
  empty: 'No migrations',
  emptyFiltered: 'There are no migrations with this status.',
  emptyText: 'You have not started any migration from another system yet.',
  actionFailed: 'Could not complete the action',
  notObject: 'The mapping is not valid JSON',
  notObjectText: 'It must be an object, for example {"productos": {}}.',
  mappingSaved: 'Mapping saved',
  reportUnavailable: 'The report is not available',
  reportFailed: 'Could not open the report',
  cancelled: 'Migration cancelled',
  back: 'Back to migrations',
  from: 'Migration from {{system}}',
  detailTitle: 'Migration details',
  createdAt: 'created {{date}}',
  detailError: 'Could not load the migration:',
  statusActions: 'Status and actions',
  inProgress: 'The process is in progress.',
  refresh: 'Refresh',
  analysisDone: 'Analysis completed',
  analyze: 'Analyze source',
  dryRunDone: 'Dry run ready',
  dryRun: 'Simulate import',
  confirmRun: 'Run the migration? The simulated records will be imported.',
  runDone: 'Migration run',
  run: 'Run migration',
  cancelMigration: 'Cancel migration',
  downloadReport: 'Download report',
  cancelReason: 'Reason for cancellation',
  confirmCancel: 'Confirm cancellation',
  startEnd: 'Start {{start}} · end {{end}}',
  detected: 'Detected records',
  noCounts: 'There are no counts yet. Run “Analyze source” to get them.',
  chosen: 'Selected entities: {{list}}',
  mappingTitle: 'Mapping of products, statuses and currencies',
  mappingLabel: 'Mapping (JSON)',
  saveMapping: 'Save mapping',
  discard: 'Discard changes',
  rerun: 'After changing the mapping, simulate again before running.',
  processed: 'Processed records',
  recordStatus: 'Record status',
  onPage: '{{n}} on this page',
  itemsError: 'Could not load the records:',
  colEntity: 'Entity',
  colExternalId: 'Source id',
  colTarget: 'Target',
  colError: 'Error',
  noItems: 'No records',
  noItemsText: 'There are no processed records with this filter yet.',
});

const api = hub.automation.externalMigrations;
const entries = <K extends string>(o: Record<K, string>) => Object.entries(o) as [K, string][];

/**
 * Texto del mapeo para editar: el objeto guardado si ya tiene contenido; si está vacío
 * (o llega como arreglo `[]`), un andamiaje con una clave por entidad elegida, para que el
 * usuario sepa qué completar y nunca vea un JSON inválido como `[}`.
 */
const mappingDraft = (m: ExternalMigration): string => {
  const mp = m.mapping as unknown;
  if (mp && typeof mp === 'object' && !Array.isArray(mp) && Object.keys(mp as object).length > 0) {
    return JSON.stringify(mp, null, 2);
  }
  const scaffold: Record<string, Record<string, never>> = {};
  for (const e of m.entities) scaffold[e] = {};
  return JSON.stringify(scaffold, null, 2);
};

const statusKind = (s: ExternalMigrationStatus) => s === 'completed' ? 'ok' : s === 'failed' ? 'err' : s === 'cancelled' ? 'neutral' : s === 'draft' ? 'info' : 'warn';
const itemKind = (s: ExternalMigrationItemStatus) => s === 'imported' ? 'ok' : s === 'error' ? 'err' : s === 'skipped' ? 'neutral' : 'info';
const countsText = (c: Record<string, unknown>) => {
  const parts = Object.entries(c).filter(([, v]) => typeof v === 'number').map(([k, v]) => `${EXTERNAL_MIGRATION_ENTITY_LABELS[k as ExternalMigrationEntity] ?? k}: ${v as number}`);
  return parts.length ? parts.join(' · ') : '—';
};
const validation = (e: unknown) => isProblem(e) && e.status === 422;

export default function MigracionesView({ param }: ViewProps) {
  return param ? <MigrationDetail id={param} /> : <MigrationList />;
}

function MigrationList() {
  const { t } = useTranslation(NS);
  const SYSTEMS = entries<ExternalMigrationSystem>(EXTERNAL_MIGRATION_SYSTEM_LABELS);
  const KINDS = entries<ExternalMigrationSourceKind>(EXTERNAL_MIGRATION_KIND_LABELS);
  const ENTITIES = entries<ExternalMigrationEntity>(EXTERNAL_MIGRATION_ENTITY_LABELS);
  const STATUSES = entries<ExternalMigrationStatus>(EXTERNAL_MIGRATION_STATUS_LABELS);
  const { toast, navigate } = useApp();
  const can = useCan();
  const [status, setStatus] = useState<ExternalMigrationStatus | ''>('');
  const [creating, setCreating] = useState(false);
  const [busy, setBusy] = useState(false);
  const [kind, setKind] = useState<ExternalMigrationSourceKind>('database_dump');
  const [entities, setEntities] = useState<ExternalMigrationEntity[]>(['customers', 'contacts', 'services', 'domains', 'invoices']);
  const [file, setFile] = useState<File | null>(null);
  const list = useLoad(() => api.list({ size: 50, filter: { status } }), [status]);
  const rows = list.data?.data ?? [];

  const toggle = (e: ExternalMigrationEntity) => setEntities((cur) => cur.includes(e) ? cur.filter((x) => x !== e) : [...cur, e]);

  const create = async (ev: FormEvent<HTMLFormElement>) => {
    ev.preventDefault();
    const form = new FormData(ev.currentTarget);
    if (!entities.length) { toast(t('chooseEntity'), '', 'err'); return; }
    setBusy(true);
    try {
      let file_id: string | null = null;
      if (kind !== 'api' && file) file_id = (await hub.files.upload(file, { visibility: 'internal' })).id;
      const secret = String(form.get('credentials_secret_id') ?? '').trim();
      const created = await api.create({
        source_system: String(form.get('source_system')) as ExternalMigrationSystem, source_kind: kind,
        source_version: String(form.get('source_version') ?? '').trim() || null, file_id,
        credentials_secret_id: kind === 'api' && secret ? secret : null, entities,
      });
      toast(t('created'), EXTERNAL_MIGRATION_SYSTEM_LABELS[created.source_system]);
      setCreating(false); setFile(null); list.reload(); navigate('migraciones', created.id);
    } catch (err) { toast(validation(err) ? t('checkFields') : t('createFailed'), errorText(err), 'err'); }
    finally { setBusy(false); }
  };

  return <>
    <PageHead crumbs={[[t('crumbConfig'), 'ajustes'], [t('title'), 'migraciones']]} title={t('title')} sub={t('sub')}
      actions={can('automation.external_migration.create') ? <button className="btn primary" type="button" onClick={() => setCreating((v) => !v)}><Icon name="plus" size="sm" /> {t('newMigration')}</button> : null} />
    {creating ? <form className="card card-b" onSubmit={create} style={{ display: 'grid', gap: 14, marginBottom: 16 }}>
      <h2 className="sec">{t('dataSource')}</h2>
      <div className="grid g-3">
        <label className="field">{t('sourceSystem')}<select className="select" name="source_system" defaultValue="whmcs">{SYSTEMS.map(([v, l]) => <option key={v} value={v}>{l}</option>)}</select></label>
        <label className="field">{t('delivery')}<select className="select" value={kind} onChange={(e) => setKind(e.target.value as ExternalMigrationSourceKind)}>{KINDS.map(([v, l]) => <option key={v} value={v}>{l}</option>)}</select></label>
        <label className="field">{t('version')}<input className="input" name="source_version" maxLength={40} /></label>
      </div>
      {kind === 'api'
        ? <label className="field">{t('credentials')}<input className="input" name="credentials_secret_id" placeholder={t('secretPh')} /></label>
        : <label className="field">{kind === 'database_dump' ? t('sqlDump') : t('csvBundle')}<input className="input" type="file" onChange={(e) => setFile(e.target.files?.[0] ?? null)} /></label>}
      <fieldset style={{ border: 0, padding: 0, margin: 0 }}><legend className="sub">{t('whatMigrates')}</legend>
        <div style={{ display: 'flex', gap: 14, flexWrap: 'wrap' }}>{ENTITIES.map(([v, l]) => <label key={v} className="check"><input type="checkbox" checked={entities.includes(v)} onChange={() => toggle(v)} /> {l}</label>)}</div>
      </fieldset>
      <div><button className="btn primary" disabled={busy}>{busy ? t('creating') : t('create')}</button>{' '}<button className="btn" type="button" onClick={() => setCreating(false)}>{t('cancel')}</button></div>
    </form> : null}
    <section className="card" aria-busy={list.loading}>
      <div className="toolbar"><Select value={status} onChange={(v) => setStatus(v as ExternalMigrationStatus | '')} label={t('status')} options={[['', t('allStatuses')], ...STATUSES]} /><span className="count">{t('count', { count: rows.length })}</span></div>
      {list.error ? <div className="card-b"><Note kind="warn" role="alert">{t('listError')} {errorText(list.error)} <button className="btn sm" type="button" onClick={list.reload}>{t('retry')}</button></Note></div>
        : list.loading ? <Skeleton variant="table" rows={5} />
          : rows.length ? <div className="tw"><table className="t"><thead><tr><th>{t('colSource')}</th><th>{t('colDelivery')}</th><th>{t('status')}</th><th>{t('colDetected')}</th><th>{t('colCreated')}</th><th /></tr></thead><tbody>{rows.map((m) => <tr key={m.id}>
            <td><button type="button" className="rowlink" onClick={() => navigate('migraciones', m.id)}>{EXTERNAL_MIGRATION_SYSTEM_LABELS[m.source_system] ?? m.source_system}</button>{m.source_version ? <div className="sub">v{m.source_version}</div> : null}</td>
            <td>{EXTERNAL_MIGRATION_KIND_LABELS[m.source_kind] ?? m.source_kind}</td>
            <td><Chip kind={statusKind(m.status)}>{EXTERNAL_MIGRATION_STATUS_LABELS[m.status] ?? m.status}</Chip></td>
            <td className="sub">{countsText(m.counts)}</td><td className="nw">{fDate(m.created_at)}</td>
            <td><button className="btn sm" type="button" onClick={() => navigate('migraciones', m.id)}>{t('view')}</button></td>
          </tr>)}</tbody></table></div>
            : <EmptyState title={t('empty')} text={status ? t('emptyFiltered') : t('emptyText')} />}
    </section>
  </>;
}

function MigrationDetail({ id }: { id: string }) {
  const { t } = useTranslation(NS);
  const ITEM_STATUSES = entries<ExternalMigrationItemStatus>(EXTERNAL_MIGRATION_ITEM_STATUS_LABELS);
  const { navigate, toast } = useApp();
  const can = useCan();
  const detail = useLoad(() => api.get(id), [id]);
  const [itemStatus, setItemStatus] = useState<ExternalMigrationItemStatus | ''>('');
  const items = useLoad(() => can('automation.external_migration_item.view') ? api.items({ size: 50, filter: { external_migration_id: id, status: itemStatus } }) : Promise.resolve(null), [id, itemStatus]);
  const [busy, setBusy] = useState(false);
  const [mappingText, setMappingText] = useState<string | null>(null);
  const [reason, setReason] = useState('');
  const [cancelling, setCancelling] = useState(false);
  const m = detail.data;
  const canUpdate = can('automation.external_migration.update');
  const canExecute = can('automation.external_migration.execute');

  const act = async (fn: () => Promise<ExternalMigration>, ok: string) => {
    setBusy(true);
    try { detail.setData(await fn()); toast(ok); items.reload(); }
    catch (err) { toast(validation(err) ? t('checkFields') : t('actionFailed'), errorText(err), 'err'); if (isProblem(err) && (err.status === 409 || err.code === 'version_conflict')) detail.reload(); }
    finally { setBusy(false); }
  };
  const saveMapping = async () => {
    if (!m || mappingText === null) return;
    let parsed: Record<string, unknown>;
    try { const v: unknown = JSON.parse(mappingText); if (typeof v !== 'object' || v === null || Array.isArray(v)) throw new Error('no objeto'); parsed = v as Record<string, unknown>; }
    catch { toast(t('notObject'), t('notObjectText'), 'err'); return; }
    await act(() => api.update(m.id, m.version, { mapping: parsed }), t('mappingSaved'));
    setMappingText(null);
  };
  const openReport = async () => {
    if (!m?.report_file_id) return;
    try { const f = await hub.files.get(m.report_file_id); if (f.url) window.open(f.url, '_blank', 'noopener'); else toast(t('reportUnavailable'), '', 'err'); }
    catch (err) { toast(t('reportFailed'), errorText(err), 'err'); }
  };
  const cancel = async () => {
    if (!m || !reason.trim()) return;
    await act(() => api.cancel(m.id, reason.trim()), t('cancelled'));
    setCancelling(false); setReason('');
  };

  const s = m?.status;
  const canAnalyze = canUpdate && (s === 'draft' || s === 'mapped' || s === 'failed');
  const canDry = canUpdate && s === 'mapped';
  const canRun = canExecute && s === 'dry_run_ready';
  const canCancel = canUpdate && (s === 'draft' || s === 'mapped' || s === 'dry_run_ready' || s === 'failed');
  const editableMapping = canUpdate && (s === 'draft' || s === 'mapped' || s === 'dry_run_ready' || s === 'failed');
  const counts = m ? Object.entries(m.counts) : [];
  const itemRows = items.data?.data ?? [];

  return <>
    <div className="phead"><div><button className="btn sm ghost" type="button" onClick={() => navigate('migraciones')}><Icon name="cl" size="sm" /> {t('back')}</button>
      <h1>{m ? t('from', { system: EXTERNAL_MIGRATION_SYSTEM_LABELS[m.source_system] ?? m.source_system }) : t('detailTitle')}</h1>
      {m ? <p>{EXTERNAL_MIGRATION_KIND_LABELS[m.source_kind] ?? m.source_kind} · {t('createdAt', { date: fDateTime(m.created_at) })}</p> : null}</div></div>
    {detail.error ? <Note kind="warn" role="alert">{t('detailError')} {errorText(detail.error)} <button className="btn sm" type="button" onClick={detail.reload}>{t('retry')}</button></Note>
      : detail.loading || !m ? <Skeleton variant="table" rows={5} /> : <>
        <section className="card" style={{ marginBottom: 16 }}>
          <div className="card-h"><h2 className="sec">{t('statusActions')}</h2><Chip kind={statusKind(m.status)}>{EXTERNAL_MIGRATION_STATUS_LABELS[m.status] ?? m.status}</Chip></div>
          <div className="card-b" style={{ display: 'grid', gap: 12 }}>
            {m.status === 'analyzing' || m.status === 'importing' ? <Note>{t('inProgress')} <button className="btn sm" type="button" onClick={detail.reload}>{t('refresh')}</button></Note> : null}
            {m.error_message ? <Note kind="warn" role="alert">{m.error_message}</Note> : null}
            <div style={{ display: 'flex', gap: 10, flexWrap: 'wrap', alignItems: 'center' }}>
              {canAnalyze ? <button className="btn" type="button" disabled={busy} onClick={() => void act(() => api.analyze(m.id), t('analysisDone'))}>{t('analyze')}</button> : null}
              {canDry ? <button className="btn" type="button" disabled={busy} onClick={() => void act(() => api.dryRun(m.id), t('dryRunDone'))}>{t('dryRun')}</button> : null}
              {canRun ? <button className="btn primary" type="button" disabled={busy} onClick={() => { if (window.confirm(t('confirmRun'))) void act(() => api.run(m.id), t('runDone')); }}>{t('run')}</button> : null}
              {canCancel ? <button className="btn danger" type="button" disabled={busy} onClick={() => setCancelling((v) => !v)}>{t('cancelMigration')}</button> : null}
              {m.report_file_id ? <button className="btn" type="button" onClick={() => void openReport()}><Icon name="file" size="sm" /> {t('downloadReport')}</button> : null}
            </div>
            {cancelling ? <div style={{ display: 'flex', gap: 10, alignItems: 'end', flexWrap: 'wrap' }}><label className="field" style={{ flex: 1, minWidth: 240 }}>{t('cancelReason')}<input className="input" value={reason} onChange={(e) => setReason(e.target.value)} maxLength={500} /></label>
              <button className="btn danger" type="button" disabled={busy || !reason.trim()} onClick={() => void cancel()}>{t('confirmCancel')}</button></div> : null}
            <div className="sub">{t('startEnd', { start: fDateTime(m.started_at), end: fDateTime(m.finished_at) })}</div>
          </div>
        </section>
        <section className="card" style={{ marginBottom: 16 }}><div className="card-h"><h2 className="sec">{t('detected')}</h2></div>
          <div className="card-b">{counts.length ? <div style={{ display: 'grid', gridTemplateColumns: 'repeat(auto-fit, minmax(150px, 1fr))', gap: 14 }}>{counts.map(([k, v]) => <div key={k}><small className="sub">{EXTERNAL_MIGRATION_ENTITY_LABELS[k as ExternalMigrationEntity] ?? k}</small><div style={{ fontSize: 22, fontWeight: 600 }}>{typeof v === 'number' ? v : JSON.stringify(v)}</div></div>)}</div>
            : <span className="sub">{t('noCounts')}</span>}
            <div className="sub" style={{ marginTop: 10 }}>{t('chosen', { list: m.entities.length ? m.entities.map((e) => EXTERNAL_MIGRATION_ENTITY_LABELS[e] ?? e).join(', ') : '—' })}</div></div>
        </section>
        <section className="card" style={{ marginBottom: 16 }}><div className="card-h"><h2 className="sec">{t('mappingTitle')}</h2></div>
          <div className="card-b" style={{ display: 'grid', gap: 10 }}>
            {editableMapping ? <>
              <label className="field">{t('mappingLabel')}<textarea className="textarea mono" rows={10} value={mappingText ?? mappingDraft(m)} onChange={(e) => setMappingText(e.target.value)} /></label>
              <div><button className="btn primary" type="button" disabled={busy || mappingText === null} onClick={() => void saveMapping()}>{t('saveMapping')}</button>{' '}{mappingText !== null ? <button className="btn" type="button" onClick={() => setMappingText(null)}>{t('discard')}</button> : null}</div>
              <span className="sub">{t('rerun')}</span>
            </> : <pre className="mono" style={{ whiteSpace: 'pre-wrap', margin: 0 }}>{mappingDraft(m)}</pre>}
          </div>
        </section>
        {can('automation.external_migration_item.view') ? <section className="card" aria-busy={items.loading}>
          <div className="card-h"><h2 className="sec">{t('processed')}</h2></div>
          <div className="toolbar"><Select value={itemStatus} onChange={(v) => setItemStatus(v as ExternalMigrationItemStatus | '')} label={t('recordStatus')} options={[['', t('allStatuses')], ...ITEM_STATUSES]} /><span className="count">{t('onPage', { n: `${itemRows.length}${items.data?.meta.has_more ? '+' : ''}` })}</span></div>
          {items.error ? <div className="card-b"><Note kind="warn" role="alert">{t('itemsError')} {errorText(items.error)} <button className="btn sm" type="button" onClick={items.reload}>{t('retry')}</button></Note></div>
            : items.loading ? <Skeleton variant="table" rows={5} />
              : itemRows.length ? <div className="tw"><table className="t"><thead><tr><th>{t('colEntity')}</th><th>{t('colExternalId')}</th><th>{t('status')}</th><th>{t('colTarget')}</th><th>{t('colError')}</th></tr></thead><tbody>{itemRows.map((i) => <tr key={i.id}>
                <td>{EXTERNAL_MIGRATION_ENTITY_LABELS[i.entity] ?? i.entity}</td><td className="mono">{i.external_id}</td>
                <td><Chip kind={itemKind(i.status)}>{EXTERNAL_MIGRATION_ITEM_STATUS_LABELS[i.status] ?? i.status}</Chip></td>
                <td className="sub">{i.target_table ?? '—'}</td><td className="sub">{i.error_message ?? '—'}</td>
              </tr>)}</tbody></table></div> : <EmptyState title={t('noItems')} text={t('noItemsText')} />}
        </section> : null}
      </>}
  </>;
}
