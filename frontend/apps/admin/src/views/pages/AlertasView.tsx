/**
 * Vista «alertas» (#alertas) — Alertas técnicas/operativas (módulo Monitoring).
 * Lista las alertas abiertas/reconocidas/resueltas, permite reconocer y resolver con motivo.
 * Las alertas las generan procesos del sistema (p. ej. capacidad de nodos); aquí no se crean a mano.
 */
import { useMemo, useState, type FormEvent } from 'react';
import { isProblem, type Alert, type AlertSeverity, type AlertStatus, type AlertType, type CursorPage } from '@hub/api';
import { useApp } from '../../app/context';
import type { ViewProps } from '../../app/routes';
import { DataTable, type Column } from '../../components/DataTable';
import { Modal } from '../../components/Modal';
import { Chip, EmptyState, Note, PageHead, SearchBox, Select, Skeleton, Toolbar, type ChipKind } from '../../components/ui';
import { errorText, fDateTime, useCan, useLoad, type Loadable } from './clientes/shared';
import { hub } from '../../auth/client';

const alertsApi = hub.monitoring;

const SEVERITY_LABEL: Record<AlertSeverity, string> = { critical: 'Crítica', high: 'Alta', medium: 'Media', low: 'Baja' };
const SEVERITY_CHIP: Record<AlertSeverity, ChipKind> = { critical: 'danger', high: 'warn', medium: 'info', low: '' };
const STATUS_LABEL: Record<AlertStatus, string> = { open: 'Abierta', acknowledged: 'Reconocida', resolved: 'Resuelta' };
const STATUS_CHIP: Record<AlertStatus, ChipKind> = { open: 'danger', acknowledged: 'warn', resolved: 'ok' };
const TYPE_LABEL: Partial<Record<AlertType, string>> = {
  capacity: 'Capacidad', sync_failure: 'Fallo de sincronización', connector_error: 'Error de conector',
  credential_error: 'Error de credenciales', not_found: 'No encontrado', orphan: 'Huérfano', ssl_expiring: 'SSL por vencer',
  dns_change: 'Cambio de DNS', budget: 'Presupuesto', license_overuse: 'Exceso de licencia', plan_limit: 'Límite de plan',
  sla: 'SLA', security: 'Seguridad', reveal_limit: 'Límite de revelado', margin: 'Margen', chargeback: 'Contracargo', other: 'Otra',
};
const typeLabel = (t: AlertType) => TYPE_LABEL[t] ?? t;
const PER = 25;

export default function AlertasView(_: ViewProps) {
  const can = useCan();
  const { toast } = useApp();
  const [severity, setSeverity] = useState('');
  const [status, setStatus] = useState('open');
  const [type, setType] = useState('');
  const [q, setQ] = useState('');
  const [cursor, setCursor] = useState<string | null>(null);
  const [reload, setReload] = useState(0);
  const [resolving, setResolving] = useState<Alert | null>(null);
  const refresh = () => setReload((x) => x + 1);
  const filter = useMemo(() => ({ severity: severity as AlertSeverity | '', status: status as AlertStatus | '', type: type as AlertType | '' }), [severity, status, type]);
  const res: Loadable<CursorPage<Alert>> = useLoad(() => alertsApi.listAlerts({ filter, q: q || undefined, cursor, size: PER, sort: '-created_at' }), [filter, q, cursor, reload]);
  const rows = res.data?.data ?? [];
  const meta = res.data?.meta;

  const acknowledge = async (a: Alert) => {
    try { await alertsApi.acknowledgeAlert(a.id, a.version); toast('Alerta reconocida', a.title); refresh(); }
    catch (e) { if (isProblem(e) && e.status === 409) { refresh(); toast('Alerta recargada', errorText(e), 'warn'); } else toast('No se pudo reconocer', errorText(e), 'err'); }
  };

  const cols: Column<Alert>[] = [
    { key: 'severity', header: 'Severidad', render: (a) => <Chip kind={SEVERITY_CHIP[a.severity]}>{SEVERITY_LABEL[a.severity]}</Chip> },
    { key: 'type', header: 'Tipo', render: (a) => typeLabel(a.type) },
    { key: 'title', header: 'Alerta', className: 'strong', render: (a) => a.title },
    { key: 'customer', header: 'Cliente', render: (a) => a.customer?.name ?? '—' },
    { key: 'created', header: 'Detectada', className: 'nw', render: (a) => fDateTime(a.created_at) },
    { key: 'status', header: 'Estado', render: (a) => <Chip kind={STATUS_CHIP[a.status]}>{STATUS_LABEL[a.status]}</Chip> },
    { key: 'actions', header: 'Acciones', align: 'r', render: (a) => (
      <div style={{ display: 'flex', gap: 6, justifyContent: 'flex-end' }}>
        {can('monitoring.alert.update') && a.status === 'open' ? <button className="btn sm" onClick={() => void acknowledge(a)}>Reconocer</button> : null}
        {can('monitoring.alert.update') && a.status !== 'resolved' ? <button className="btn sm" onClick={() => setResolving(a)}>Resolver</button> : null}
        {a.status === 'resolved' && a.resolved_at ? <span className="sub">{fDateTime(a.resolved_at)}</span> : null}
      </div>
    ) },
  ];

  return (
    <>
      <PageHead crumbs={[['Infraestructura', 'alertas'], ['Alertas']]} title="Alertas" sub="Avisos técnicos y operativos que generan los procesos del sistema (capacidad, SSL, presupuestos…)." />
      <section className="card">
        <Toolbar count={res.loading ? 'Cargando…' : `${rows.length}${meta?.has_more ? '+' : ''} en esta página`}>
          <SearchBox label="Buscar alertas" placeholder="Buscar por título…" value={q} onChange={(v) => { setQ(v); setCursor(null); }} />
          <Select label="Estado" value={status} onChange={(v) => { setStatus(v); setCursor(null); }} options={[['', 'Todos los estados'], ...(Object.keys(STATUS_LABEL) as AlertStatus[]).map((s) => [s, STATUS_LABEL[s]] as [string, string])]} />
          <Select label="Severidad" value={severity} onChange={(v) => { setSeverity(v); setCursor(null); }} options={[['', 'Todas las severidades'], ...(Object.keys(SEVERITY_LABEL) as AlertSeverity[]).map((s) => [s, SEVERITY_LABEL[s]] as [string, string])]} />
          <Select label="Tipo" value={type} onChange={(v) => { setType(v); setCursor(null); }} options={[['', 'Todos los tipos'], ...(Object.keys(TYPE_LABEL) as AlertType[]).map((t) => [t, typeLabel(t)] as [string, string])]} />
        </Toolbar>
        {res.error ? <div className="card-b"><Note kind="warn">No se pudo cargar: {errorText(res.error)} <button className="btn sm" onClick={res.reload}>Reintentar</button></Note></div>
          : res.loading && !res.data ? <Skeleton variant="table" rows={5} />
          : !rows.length ? <EmptyState title="Sin alertas" text="No hay alertas que coincidan con los filtros." />
          : <>
              <DataTable columns={cols} rows={rows} rowKey={(a) => a.id} caption="Alertas" />
              <div className="card-b" style={{ display: 'flex', justifyContent: 'flex-end', gap: 8 }}>
                <button className="btn sm" disabled={res.loading || !meta?.prev_cursor} onClick={() => setCursor(meta?.prev_cursor ?? null)}>Anterior</button>
                <button className="btn sm" disabled={res.loading || !meta?.next_cursor} onClick={() => setCursor(meta?.next_cursor ?? null)}>Siguiente</button>
              </div>
            </>}
      </section>
      {resolving ? <ResolveModal alert={resolving} onClose={() => setResolving(null)} onSaved={() => { setResolving(null); refresh(); }} /> : null}
    </>
  );
}

function ResolveModal({ alert, onClose, onSaved }: { alert: Alert; onClose: () => void; onSaved: () => void }) {
  const { toast } = useApp();
  const [reason, setReason] = useState('');
  const [msg, setMsg] = useState('');
  const [busy, setBusy] = useState(false);
  const submit = async (e: FormEvent) => {
    e.preventDefault();
    if (!reason.trim()) { setMsg('Indique el motivo de la resolución.'); return; }
    setBusy(true);
    try { await alertsApi.resolveAlert(alert.id, reason.trim(), alert.version); toast('Alerta resuelta', alert.title); onSaved(); }
    catch (err) { setMsg(isProblem(err) && err.status === 409 ? `${errorText(err)} Recargue la alerta.` : errorText(err)); }
    finally { setBusy(false); }
  };
  return (
    <Modal open bare onClose={onClose} title="Resolver alerta">
      <form className="modal-b" onSubmit={(e) => void submit(e)}>
        <p className="sub">{alert.title}</p>
        <label className="field full">Motivo de la resolución*<textarea required className="input" value={reason} onChange={(e) => setReason(e.target.value)} placeholder="Qué se hizo o por qué se cierra." /></label>
        <div className="err" role="alert">{msg}</div>
        <div className="modal-f"><button type="button" className="btn" onClick={onClose}>Cancelar</button><button className="btn primary" disabled={busy}>Resolver</button></div>
      </form>
    </Modal>
  );
}
