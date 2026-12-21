/**
 * Migración desde otros sistemas (AUT §28, P-AUT-13 lista y P-AUT-14 detalle).
 * Máquina de estados 35: analyze (draft/mapped/failed), dry-run (mapped),
 * run (dry_run_ready), cancel (draft/mapped/dry_run_ready/failed).
 */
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

const api = hub.automation.externalMigrations;
const entries = <K extends string>(o: Record<K, string>) => Object.entries(o) as [K, string][];
const SYSTEMS = entries<ExternalMigrationSystem>(EXTERNAL_MIGRATION_SYSTEM_LABELS);
const KINDS = entries<ExternalMigrationSourceKind>(EXTERNAL_MIGRATION_KIND_LABELS);
const ENTITIES = entries<ExternalMigrationEntity>(EXTERNAL_MIGRATION_ENTITY_LABELS);
const STATUSES = entries<ExternalMigrationStatus>(EXTERNAL_MIGRATION_STATUS_LABELS);
const ITEM_STATUSES = entries<ExternalMigrationItemStatus>(EXTERNAL_MIGRATION_ITEM_STATUS_LABELS);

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
    if (!entities.length) { toast('Elija al menos una entidad', '', 'err'); return; }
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
      toast('Migración creada', EXTERNAL_MIGRATION_SYSTEM_LABELS[created.source_system]);
      setCreating(false); setFile(null); list.reload(); navigate('migraciones', created.id);
    } catch (err) { toast(validation(err) ? 'Revise los campos' : 'No se pudo crear la migración', errorText(err), 'err'); }
    finally { setBusy(false); }
  };

  return <>
    <PageHead crumbs={[['Configuración', 'ajustes'], ['Migración desde otros sistemas', 'migraciones']]} title="Migración desde otros sistemas" sub="Traiga clientes, servicios, dominios y facturas (como historial) desde su sistema anterior."
      actions={can('automation.external_migration.create') ? <button className="btn primary" type="button" onClick={() => setCreating((v) => !v)}><Icon name="plus" size="sm" /> Nueva migración</button> : null} />
    {creating ? <form className="card card-b" onSubmit={create} style={{ display: 'grid', gap: 14, marginBottom: 16 }}>
      <h2 className="sec">Origen de los datos</h2>
      <div className="grid g-3">
        <label className="field">Sistema de origen<select className="select" name="source_system" defaultValue="whmcs">{SYSTEMS.map(([v, l]) => <option key={v} value={v}>{l}</option>)}</select></label>
        <label className="field">Forma de entrega<select className="select" value={kind} onChange={(e) => setKind(e.target.value as ExternalMigrationSourceKind)}>{KINDS.map(([v, l]) => <option key={v} value={v}>{l}</option>)}</select></label>
        <label className="field">Versión del sistema (opcional)<input className="input" name="source_version" maxLength={40} /></label>
      </div>
      {kind === 'api'
        ? <label className="field">Credenciales de la API (id del secreto en la Bóveda)<input className="input" name="credentials_secret_id" placeholder="Identificador del secreto" /></label>
        : <label className="field">{kind === 'database_dump' ? 'Volcado SQL' : 'Paquete CSV (.zip)'}<input className="input" type="file" onChange={(e) => setFile(e.target.files?.[0] ?? null)} /></label>}
      <fieldset style={{ border: 0, padding: 0, margin: 0 }}><legend className="sub">Qué se migra</legend>
        <div style={{ display: 'flex', gap: 14, flexWrap: 'wrap' }}>{ENTITIES.map(([v, l]) => <label key={v} className="check"><input type="checkbox" checked={entities.includes(v)} onChange={() => toggle(v)} /> {l}</label>)}</div>
      </fieldset>
      <div><button className="btn primary" disabled={busy}>{busy ? 'Creando…' : 'Crear migración'}</button>{' '}<button className="btn" type="button" onClick={() => setCreating(false)}>Cancelar</button></div>
    </form> : null}
    <section className="card" aria-busy={list.loading}>
      <div className="toolbar"><Select value={status} onChange={(v) => setStatus(v as ExternalMigrationStatus | '')} label="Estado" options={[['', 'Todos los estados'], ...STATUSES]} /><span className="count">{rows.length} {rows.length === 1 ? 'migración' : 'migraciones'}</span></div>
      {list.error ? <div className="card-b"><Note kind="warn" role="alert">No se pudieron cargar las migraciones: {errorText(list.error)} <button className="btn sm" type="button" onClick={list.reload}>Reintentar</button></Note></div>
        : list.loading ? <Skeleton variant="table" rows={5} />
          : rows.length ? <div className="tw"><table className="t"><thead><tr><th>Origen</th><th>Entrega</th><th>Estado</th><th>Registros detectados</th><th>Creada</th><th /></tr></thead><tbody>{rows.map((m) => <tr key={m.id}>
            <td><button type="button" className="rowlink" onClick={() => navigate('migraciones', m.id)}>{EXTERNAL_MIGRATION_SYSTEM_LABELS[m.source_system] ?? m.source_system}</button>{m.source_version ? <div className="sub">v{m.source_version}</div> : null}</td>
            <td>{EXTERNAL_MIGRATION_KIND_LABELS[m.source_kind] ?? m.source_kind}</td>
            <td><Chip kind={statusKind(m.status)}>{EXTERNAL_MIGRATION_STATUS_LABELS[m.status] ?? m.status}</Chip></td>
            <td className="sub">{countsText(m.counts)}</td><td className="nw">{fDate(m.created_at)}</td>
            <td><button className="btn sm" type="button" onClick={() => navigate('migraciones', m.id)}>Ver</button></td>
          </tr>)}</tbody></table></div>
            : <EmptyState title="Sin migraciones" text={status ? 'No hay migraciones con este estado.' : 'Todavía no ha iniciado ninguna migración desde otro sistema.'} />}
    </section>
  </>;
}

function MigrationDetail({ id }: { id: string }) {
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
    catch (err) { toast(validation(err) ? 'Revise los campos' : 'No se pudo completar la acción', errorText(err), 'err'); if (isProblem(err) && (err.status === 409 || err.code === 'version_conflict')) detail.reload(); }
    finally { setBusy(false); }
  };
  const saveMapping = async () => {
    if (!m || mappingText === null) return;
    let parsed: Record<string, unknown>;
    try { const v: unknown = JSON.parse(mappingText); if (typeof v !== 'object' || v === null || Array.isArray(v)) throw new Error('no objeto'); parsed = v as Record<string, unknown>; }
    catch { toast('El mapeo no es un JSON válido', 'Debe ser un objeto, por ejemplo {"productos": {}}.', 'err'); return; }
    await act(() => api.update(m.id, m.version, { mapping: parsed }), 'Mapeo guardado');
    setMappingText(null);
  };
  const openReport = async () => {
    if (!m?.report_file_id) return;
    try { const f = await hub.files.get(m.report_file_id); if (f.url) window.open(f.url, '_blank', 'noopener'); else toast('El reporte no está disponible', '', 'err'); }
    catch (err) { toast('No se pudo abrir el reporte', errorText(err), 'err'); }
  };
  const cancel = async () => {
    if (!m || !reason.trim()) return;
    await act(() => api.cancel(m.id, reason.trim()), 'Migración cancelada');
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
    <div className="phead"><div><button className="btn sm ghost" type="button" onClick={() => navigate('migraciones')}><Icon name="cl" size="sm" /> Volver a migraciones</button>
      <h1>{m ? `Migración desde ${EXTERNAL_MIGRATION_SYSTEM_LABELS[m.source_system] ?? m.source_system}` : 'Detalle de migración'}</h1>
      {m ? <p>{EXTERNAL_MIGRATION_KIND_LABELS[m.source_kind] ?? m.source_kind} · creada {fDateTime(m.created_at)}</p> : null}</div></div>
    {detail.error ? <Note kind="warn" role="alert">No se pudo cargar la migración: {errorText(detail.error)} <button className="btn sm" type="button" onClick={detail.reload}>Reintentar</button></Note>
      : detail.loading || !m ? <Skeleton variant="table" rows={5} /> : <>
        <section className="card" style={{ marginBottom: 16 }}>
          <div className="card-h"><h2 className="sec">Estado y acciones</h2><Chip kind={statusKind(m.status)}>{EXTERNAL_MIGRATION_STATUS_LABELS[m.status] ?? m.status}</Chip></div>
          <div className="card-b" style={{ display: 'grid', gap: 12 }}>
            {m.status === 'analyzing' || m.status === 'importing' ? <Note>El proceso está en curso. <button className="btn sm" type="button" onClick={detail.reload}>Actualizar</button></Note> : null}
            {m.error_message ? <Note kind="warn" role="alert">{m.error_message}</Note> : null}
            <div style={{ display: 'flex', gap: 10, flexWrap: 'wrap', alignItems: 'center' }}>
              {canAnalyze ? <button className="btn" type="button" disabled={busy} onClick={() => void act(() => api.analyze(m.id), 'Análisis completado')}>Analizar origen</button> : null}
              {canDry ? <button className="btn" type="button" disabled={busy} onClick={() => void act(() => api.dryRun(m.id), 'Simulación lista')}>Simular importación</button> : null}
              {canRun ? <button className="btn primary" type="button" disabled={busy} onClick={() => { if (window.confirm('¿Ejecutar la migración? Se importarán los registros simulados.')) void act(() => api.run(m.id), 'Migración ejecutada'); }}>Ejecutar migración</button> : null}
              {canCancel ? <button className="btn danger" type="button" disabled={busy} onClick={() => setCancelling((v) => !v)}>Cancelar migración</button> : null}
              {m.report_file_id ? <button className="btn" type="button" onClick={() => void openReport()}><Icon name="file" size="sm" /> Descargar reporte</button> : null}
            </div>
            {cancelling ? <div style={{ display: 'flex', gap: 10, alignItems: 'end', flexWrap: 'wrap' }}><label className="field" style={{ flex: 1, minWidth: 240 }}>Motivo de la cancelación<input className="input" value={reason} onChange={(e) => setReason(e.target.value)} maxLength={500} /></label>
              <button className="btn danger" type="button" disabled={busy || !reason.trim()} onClick={() => void cancel()}>Confirmar cancelación</button></div> : null}
            <div className="sub">Inicio {fDateTime(m.started_at)} · fin {fDateTime(m.finished_at)}</div>
          </div>
        </section>
        <section className="card" style={{ marginBottom: 16 }}><div className="card-h"><h2 className="sec">Registros detectados</h2></div>
          <div className="card-b">{counts.length ? <div style={{ display: 'grid', gridTemplateColumns: 'repeat(auto-fit, minmax(150px, 1fr))', gap: 14 }}>{counts.map(([k, v]) => <div key={k}><small className="sub">{EXTERNAL_MIGRATION_ENTITY_LABELS[k as ExternalMigrationEntity] ?? k}</small><div style={{ fontSize: 22, fontWeight: 600 }}>{typeof v === 'number' ? v : JSON.stringify(v)}</div></div>)}</div>
            : <span className="sub">Aún no hay conteos. Ejecute «Analizar origen» para obtenerlos.</span>}
            <div className="sub" style={{ marginTop: 10 }}>Entidades elegidas: {m.entities.length ? m.entities.map((e) => EXTERNAL_MIGRATION_ENTITY_LABELS[e] ?? e).join(', ') : '—'}</div></div>
        </section>
        <section className="card" style={{ marginBottom: 16 }}><div className="card-h"><h2 className="sec">Mapeo de productos, estados y monedas</h2></div>
          <div className="card-b" style={{ display: 'grid', gap: 10 }}>
            {editableMapping ? <>
              <label className="field">Mapeo (JSON)<textarea className="textarea mono" rows={10} value={mappingText ?? JSON.stringify(m.mapping, null, 2)} onChange={(e) => setMappingText(e.target.value)} /></label>
              <div><button className="btn primary" type="button" disabled={busy || mappingText === null} onClick={() => void saveMapping()}>Guardar mapeo</button>{' '}{mappingText !== null ? <button className="btn" type="button" onClick={() => setMappingText(null)}>Descartar cambios</button> : null}</div>
              <span className="sub">Tras cambiar el mapeo vuelva a simular antes de ejecutar.</span>
            </> : <pre className="mono" style={{ whiteSpace: 'pre-wrap', margin: 0 }}>{JSON.stringify(m.mapping, null, 2)}</pre>}
          </div>
        </section>
        {can('automation.external_migration_item.view') ? <section className="card" aria-busy={items.loading}>
          <div className="card-h"><h2 className="sec">Registros procesados</h2></div>
          <div className="toolbar"><Select value={itemStatus} onChange={(v) => setItemStatus(v as ExternalMigrationItemStatus | '')} label="Estado del registro" options={[['', 'Todos los estados'], ...ITEM_STATUSES]} /><span className="count">{itemRows.length}{items.data?.meta.has_more ? '+' : ''} en esta página</span></div>
          {items.error ? <div className="card-b"><Note kind="warn" role="alert">No se pudieron cargar los registros: {errorText(items.error)} <button className="btn sm" type="button" onClick={items.reload}>Reintentar</button></Note></div>
            : items.loading ? <Skeleton variant="table" rows={5} />
              : itemRows.length ? <div className="tw"><table className="t"><thead><tr><th>Entidad</th><th>Id en el origen</th><th>Estado</th><th>Destino</th><th>Error</th></tr></thead><tbody>{itemRows.map((i) => <tr key={i.id}>
                <td>{EXTERNAL_MIGRATION_ENTITY_LABELS[i.entity] ?? i.entity}</td><td className="mono">{i.external_id}</td>
                <td><Chip kind={itemKind(i.status)}>{EXTERNAL_MIGRATION_ITEM_STATUS_LABELS[i.status] ?? i.status}</Chip></td>
                <td className="sub">{i.target_table ?? '—'}</td><td className="sub">{i.error_message ?? '—'}</td>
              </tr>)}</tbody></table></div> : <EmptyState title="Sin registros" text="Aún no hay registros procesados con este filtro." />}
        </section> : null}
      </>}
  </>;
}
