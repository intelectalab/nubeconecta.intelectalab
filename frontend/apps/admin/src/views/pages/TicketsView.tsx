import { useCreateIntent } from '../../app/useCreateIntent';
import { useEffect, useMemo, useState } from 'react';
import { type Ticket, type TicketChannel, type TicketPriority, type TicketStatus, type TicketType } from '@hub/api';
import { useApp } from '../../app/context';
import { useSession } from '../../auth/session';
import { parseFilterParam } from '../../app/filterParam';
import type { ViewProps } from '../../app/routes';
import { hub } from '../../auth/client';
import { Icon } from '../../components/Icon';
import { Chip, EmptyState, Note, PageHead, Select, Skeleton } from '../../components/ui';
import { errorText, useCan, useLoad } from './clientes/shared';
import { supportApi } from './soporte/api';
import TicketDetail from './soporte/TicketDetail';
import NewTicketForm from './soporte/NewTicketForm';

const STATUS: [string, string][] = [['new', 'Nuevo'], ['open', 'Abierto'], ['in_progress', 'En progreso'], ['waiting_customer', 'Esperando cliente'], ['waiting_provider', 'Esperando proveedor'], ['escalated', 'Escalado'], ['resolved', 'Resuelto'], ['closed', 'Cerrado'], ['reopened', 'Reabierto']];
const PRIORITY: [string, string][] = [['critical', 'Crítica'], ['high', 'Alta'], ['medium', 'Media'], ['low', 'Baja']];
const TYPE_LABELS: [string, string][] = [['incident', 'Incidente'], ['request', 'Solicitud'], ['question', 'Consulta'], ['billing', 'Facturación'], ['complaint', 'Reclamo'], ['security', 'Seguridad']];
const CHANNEL_LABELS: Record<string, string> = { email: 'Correo', portal: 'Portal', whatsapp: 'WhatsApp', phone: 'Teléfono', internal: 'Interno', monitoring: 'Monitoreo', assistant: 'Asistente', web_form: 'Formulario web' };
const CHANNEL: TicketChannel[] = ['email', 'portal', 'whatsapp', 'phone', 'internal', 'monitoring', 'assistant', 'web_form'];
const label = (values: [string, string][], value: string) => values.find(([v]) => v === value)?.[1] ?? value;
const prioKind = (p: TicketPriority): string => (p === 'critical' ? 'danger' : p === 'high' ? 'high' : p === 'medium' ? 'info' : '');
const prioIcon = (p: TicketPriority): string => (p === 'critical' ? 'oct' : p === 'high' ? 'tri' : p === 'medium' ? 'dot' : 'dot');

/** Presets de la barra lateral (igual que el prototipo): filtro base + clave del conteo del resumen. */
type PresetFilter = { status?: TicketStatus; sla?: 'breached'; unassigned?: boolean; open?: boolean; mine?: boolean };
const PRESETS: [string, string, PresetFilter, keyof TicketCount][] = [
  ['abiertos', 'Abiertos', { open: true }, 'open'],
  ['mios', 'Mis tickets', { mine: true }, 'mine'],
  ['sin', 'Sin asignar', { unassigned: true }, 'unassigned'],
  ['sla', 'Fuera de SLA', { sla: 'breached' }, 'sla_breached'],
  ['espera', 'Esperando cliente', { status: 'waiting_customer' }, 'waiting_customer'],
  ['escalados', 'Escalados', { status: 'escalated' }, 'escalated'],
  ['resueltos', 'Resueltos', { status: 'resolved' }, 'resolved'],
  ['todos', 'Todos', {}, 'total'],
];
type TicketCount = { total?: number; open?: number; sla_breached?: number; unassigned?: number; escalated?: number; waiting_customer?: number; resolved?: number; mine?: number };

/** Deduce el preset a partir de un token de filtro (f~…) de un tile o de Inicio. */
function presetFromParam(param?: string | null): string {
  const f = parseFilterParam(param);
  if (!f) return 'abiertos';
  if (f.unassigned === '1') return 'sin';
  if (f.sla === 'breached') return 'sla';
  if (f.status === 'waiting_customer') return 'espera';
  if (f.status === 'escalated') return 'escalados';
  if (f.status === 'resolved') return 'resueltos';
  return 'abiertos';
}

const fmtLeft = (min: number): string => {
  const m = Math.round(Math.abs(min));
  if (m >= 1440) return `${Math.floor(m / 1440)} d ${Math.floor((m % 1440) / 60)} h`;
  if (m >= 60) return `${Math.floor(m / 60)} h ${m % 60} min`;
  return `${m} min`;
};

/** Columna SLA de resolución (barra + texto), calculada con los datos reales del ticket. */
function TicketSla({ t }: { t: Ticket }) {
  if (t.status === 'resolved' || t.status === 'closed' || t.resolved_at) return <Chip kind="ok" icon="check">Cumplido</Chip>;
  if (!t.resolution_due_at) return <span className="muted">—</span>;
  const leftMin = (new Date(t.resolution_due_at).getTime() - Date.now()) / 60000;
  const breached = t.sla_breached || leftMin < 0;
  const soon = !breached && leftMin < 120;
  const cls = breached ? 'l4' : soon ? 'l3' : 'l1';
  const pct = breached ? 100 : Math.min(100, Math.max(6, 100 - (leftMin / (8 * 60)) * 100));
  const txt = breached ? `Fuera de SLA hace ${fmtLeft(leftMin)}` : `Quedan ${fmtLeft(leftMin)}`;
  return (
    <div className="sla">
      <div className="bar thin"><i className={cls} style={{ width: `${pct}%` }} /></div>
      <small style={{ color: breached ? 'var(--danger-text)' : soon ? 'var(--high-text)' : 'var(--muted)', fontWeight: breached || soon ? 700 : 500 }}>{txt}</small>
    </div>
  );
}

/** Vencimiento de la primera respuesta. */
function FirstResponse({ t }: { t: Ticket }) {
  if (t.first_responded_at) return <Chip kind="ok" icon="check">Respondido</Chip>;
  if (!t.first_response_due_at) return <span className="muted">—</span>;
  const left = (new Date(t.first_response_due_at).getTime() - Date.now()) / 60000;
  return <small style={{ color: left < 0 ? 'var(--danger-text)' : 'var(--muted)', fontWeight: left < 0 ? 700 : 500 }}>{left < 0 ? `Vencida hace ${fmtLeft(left)}` : `Quedan ${fmtLeft(left)}`}</small>;
}

export default function TicketsView({ param }: ViewProps) {
  return param && !param.startsWith('f~') ? <TicketDetail id={param} /> : <TicketInbox param={param} />;
}

function TicketInbox({ param }: { param?: string | null }) {
  const { navigate } = useApp();
  const { user } = useSession();
  // En la operadora los clientes de los tickets son los proveedores que usan NubeConecta (P-HLP-01).
  const isOperator = user.organization?.kind === 'operator';
  const customerLabel = isOperator ? 'Proveedor' : 'Cliente';
  const can = useCan();
  const [preset, setPreset] = useState('abiertos');
  const [priority, setPriority] = useState<TicketPriority | ''>('');
  const [type, setType] = useState<TicketType | ''>('');
  const [channel, setChannel] = useState<TicketChannel | ''>('');
  const [q, setQ] = useState('');
  const [term, setTerm] = useState('');
  useEffect(() => { const t = setTimeout(() => setTerm(q.trim()), 300); return () => clearTimeout(t); }, [q]);
  const [view, setView] = useState<'list' | 'kanban'>('list');
  useEffect(() => { setPreset(presetFromParam(param)); const f = parseFilterParam(param); if (f && PRIORITY.some(([k]) => k === f.priority)) setPriority(f.priority as TicketPriority); }, [param]);

  const me = useLoad(() => hub.auth.me(), []);
  const meId = me.data?.id;
  const base = useMemo(() => PRESETS.find(([k]) => k === preset)?.[2] ?? {}, [preset]);
  const filter = useMemo(() => ({ status: base.status, sla: base.sla, unassigned: base.unassigned, open: base.open, assignee_id: base.mine ? meId : undefined, priority: priority || undefined, type: type || undefined, channel: channel || undefined }), [base, meId, priority, type, channel]);
  const list = useLoad(() => supportApi.tickets.list({ size: 50, q: term || undefined, filter }), [filter, term]);
  const summary = useLoad(() => supportApi.tickets.summary(), []);
  const s = (summary.data ?? {}) as TicketCount;
  const rows = (list.data?.data ?? []) as Ticket[];

  const [creating, setCreating] = useState(false);
  useCreateIntent('helpdesk.ticket.create', () => setCreating(true));

  return <>
    <PageHead crumbs={[["Soporte", 'tickets'], ['Tickets', 'tickets']]} title="Tickets" sub="Bandeja de soporte, ordenada por prioridad y SLA." actions={can('helpdesk.ticket.create') ? <button className="btn primary" type="button" onClick={() => setCreating((v) => !v)}><Icon name="plus" size="sm" /> Nuevo ticket</button> : null} />
    {creating ? <NewTicketForm customerLabel={customerLabel} onCancel={() => setCreating(false)} onCreated={(id) => { setCreating(false); navigate('tickets', id); }} /> : null}

    <div style={{ display: 'grid', gridTemplateColumns: 'minmax(180px, 220px) minmax(0, 1fr)', gap: 16, alignItems: 'start' }}>
      <nav className="card" aria-label="Filtros" style={{ padding: 8, display: 'grid', gap: 2 }}>
        <div className="sub" style={{ padding: '6px 10px', fontWeight: 700 }}>Filtros</div>
        {PRESETS.map(([k, t, , cKey]) => {
          const active = preset === k;
          const count = s[cKey];
          return <button key={k} type="button" onClick={() => setPreset(k)} aria-current={active ? 'true' : undefined}
            className={`rowlink${active ? ' active' : ''}`}
            style={{ display: 'flex', justifyContent: 'space-between', alignItems: 'center', gap: 8, padding: '8px 10px', borderRadius: 8, width: '100%', textAlign: 'left', background: active ? 'var(--surface-container-high, rgba(0,0,0,.05))' : 'transparent', fontWeight: active ? 700 : 500 }}>
            <span>{t}</span>{typeof count === 'number' ? <Chip kind={active ? 'info' : ''}>{count}</Chip> : null}
          </button>;
        })}
      </nav>

      <section className="card" aria-busy={list.loading}>
        <div className="card-b" style={{ display: 'flex', gap: 10, alignItems: 'center', flexWrap: 'wrap' }}>
          <div className="seg" role="tablist" aria-label="Vista" style={{ display: 'inline-flex', gap: 4 }}>
            <button type="button" role="tab" aria-selected={view === 'list'} className={`btn sm${view === 'list' ? ' primary' : ''}`} onClick={() => setView('list')}>Lista</button>
            <button type="button" role="tab" aria-selected={view === 'kanban'} className={`btn sm${view === 'kanban' ? ' primary' : ''}`} onClick={() => setView('kanban')}>Kanban</button>
          </div>
          <input className="input" placeholder={`Código, asunto o ${customerLabel.toLowerCase()}…`} aria-label="Buscar tickets" value={q} onChange={(e) => setQ(e.target.value)} style={{ flex: '1 1 220px', minWidth: 160 }} />
          <span style={{ flex: '0 1 190px' }}><Select value={priority} onChange={(v) => setPriority(v as TicketPriority | '')} label="Prioridad" options={[['', 'Todas las prioridades'], ...PRIORITY]} /></span>
          <span style={{ flex: '0 1 190px' }}><Select value={type} onChange={(v) => setType(v as TicketType | '')} label="Tipo" options={[['', 'Todos los tipos'], ...TYPE_LABELS]} /></span>
          <span style={{ flex: '0 1 190px' }}><Select value={channel} onChange={(v) => setChannel(v as TicketChannel | '')} label="Canal" options={[['', 'Todos los canales'], ...CHANNEL.map((c): [string, string] => [c, CHANNEL_LABELS[c]])]} /></span>
          <span className="sub" style={{ marginLeft: 'auto' }}>{rows.length}{list.data?.meta?.next_cursor ? '+' : ''} {rows.length === 1 ? 'ticket' : 'tickets'}</span>
        </div>

        {list.error ? <div className="card-b"><Note kind="warn" role="alert">No se pudieron cargar los tickets: {errorText(list.error)} <button className="btn sm" type="button" onClick={list.reload}>Reintentar</button></Note></div>
          : list.loading ? <Skeleton variant="table" rows={6} />
            : !rows.length ? <EmptyState title="Sin tickets" text="No hay tickets que coincidan con estos filtros." />
              : view === 'kanban' ? <TicketKanban rows={rows} onOpen={(id) => navigate('tickets', id)} />
                : <div className="tw"><table className="t">
                  <thead><tr><th>Ticket</th><th>{customerLabel}</th><th>Tipo</th><th>Prioridad</th><th>Estado</th><th>Primera respuesta</th><th>SLA de resolución</th><th>Agente</th></tr></thead>
                  <tbody>{rows.map((t) => <tr key={t.id}>
                    <td><button type="button" className="rowlink" onClick={() => navigate('tickets', t.id)}>{t.subject}</button><div className="sub mono">{t.number} · {CHANNEL_LABELS[t.channel] ?? t.channel}</div></td>
                    <td>{t.tenant_account?.provider_name ?? t.customer?.name ?? <span className="muted">—</span>}{t.tenant_account?.plan ? <div className="sub">Plan {t.tenant_account.plan}</div> : null}</td>
                    <td>{label(TYPE_LABELS, t.type)}{t.department ? <div className="sub">{t.department}</div> : null}</td>
                    <td><Chip kind={prioKind(t.priority)} icon={prioIcon(t.priority)}>{label(PRIORITY, t.priority)}</Chip></td>
                    <td><Chip>{label(STATUS, t.status)}</Chip></td>
                    <td><FirstResponse t={t} /></td>
                    <td><TicketSla t={t} /></td>
                    <td>{t.assignee?.name ?? <span className="muted">Sin asignar</span>}</td>
                  </tr>)}</tbody>
                </table></div>}
      </section>
    </div>
  </>;
}

/** Tablero Kanban por estado (igual que el toggle del prototipo). */
function TicketKanban({ rows, onOpen }: { rows: Ticket[]; onOpen: (id: string) => void }) {
  const cols = STATUS.filter(([k]) => rows.some((t) => t.status === k));
  const columns = (cols.length ? cols : STATUS.slice(0, 4));
  return <div className="card-b" style={{ display: 'grid', gridAutoFlow: 'column', gridAutoColumns: 'minmax(240px, 1fr)', gap: 12, overflowX: 'auto' }}>
    {columns.map(([k, title]) => {
      const items = rows.filter((t) => t.status === k);
      return <div key={k} style={{ background: 'var(--surface-container-low, rgba(0,0,0,.03))', borderRadius: 10, padding: 10 }}>
        <div style={{ display: 'flex', justifyContent: 'space-between', marginBottom: 8, fontWeight: 700 }}><span>{title}</span><span className="sub">{items.length}</span></div>
        <div style={{ display: 'grid', gap: 8 }}>{items.map((t) => <button key={t.id} type="button" onClick={() => onOpen(t.id)} className="card" style={{ textAlign: 'left', padding: 10, display: 'grid', gap: 4, cursor: 'pointer' }}>
          <strong>{t.subject}</strong>
          <span className="sub mono">{t.number} · {CHANNEL_LABELS[t.channel] ?? t.channel}</span>
          <span className="sub">{t.customer?.name ?? ''}</span>
          <span style={{ display: 'flex', gap: 6, alignItems: 'center' }}><Chip kind={prioKind(t.priority)} icon={prioIcon(t.priority)}>{label(PRIORITY, t.priority)}</Chip><span className="sub">{t.assignee?.name ?? 'Sin asignar'}</span></span>
        </button>)}</div>
      </div>;
    })}
  </div>;
}
