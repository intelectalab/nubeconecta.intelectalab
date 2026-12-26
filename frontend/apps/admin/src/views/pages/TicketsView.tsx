import { useEffect, useMemo, useState } from 'react';
import { isProblem, type Ticket, type TicketChannel, type TicketPriority, type TicketStatus, type TicketType } from '@hub/api';
import { useApp } from '../../app/context';
import { parseFilterParam } from '../../app/filterParam';
import type { ViewProps } from '../../app/routes';
import { hub } from '../../auth/client';
import { Icon } from '../../components/Icon';
import { Chip, EmptyState, Note, PageHead, Select, Skeleton } from '../../components/ui';
import { errorText, useCan, useLoad } from './clientes/shared';
import { supportApi } from './soporte/api';
import TicketDetail from './soporte/TicketDetail';
import { CustomerSearch } from './clientes/CustomerSearch';

const STATUS: [string, string][] = [['new', 'Nuevo'], ['open', 'Abierto'], ['in_progress', 'En progreso'], ['waiting_customer', 'Esperando cliente'], ['waiting_provider', 'Esperando proveedor'], ['escalated', 'Escalado'], ['resolved', 'Resuelto'], ['closed', 'Cerrado'], ['reopened', 'Reabierto']];
const PRIORITY: [string, string][] = [['critical', 'Crítica'], ['high', 'Alta'], ['medium', 'Media'], ['low', 'Baja']];
const TYPE_LABELS: [string, string][] = [['incident', 'Incidente'], ['request', 'Solicitud'], ['question', 'Consulta'], ['billing', 'Facturación'], ['complaint', 'Reclamo'], ['security', 'Seguridad']];
const CHANNEL_LABELS: Record<string, string> = { email: 'Correo', portal: 'Portal', whatsapp: 'WhatsApp', phone: 'Teléfono', internal: 'Interno', monitoring: 'Monitoreo', assistant: 'Asistente', web_form: 'Formulario web' };
const CHANNEL: TicketChannel[] = ['email', 'portal', 'whatsapp', 'phone', 'internal', 'monitoring', 'assistant', 'web_form'];
const TYPES: TicketType[] = ['incident', 'request', 'question', 'billing', 'complaint', 'security'];
const DEPT_LABELS: Record<string, string> = { support: 'Soporte', billing: 'Facturación', sales: 'Ventas', documentation: 'Documentación', technical: 'Técnico' };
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

export default function TicketsView({ param }: ViewProps) {
  return param && !param.startsWith('f~') ? <TicketDetail id={param} /> : <TicketInbox param={param} />;
}

function TicketInbox({ param }: { param?: string | null }) {
  const { toast, navigate } = useApp();
  const can = useCan();
  const [preset, setPreset] = useState('abiertos');
  const [priority, setPriority] = useState<TicketPriority | ''>('');
  const [brandId, setBrandId] = useState('');
  const [department, setDepartment] = useState('');
  const [q, setQ] = useState('');
  const [view, setView] = useState<'list' | 'kanban'>('list');
  const [exporting, setExporting] = useState(false);
  useEffect(() => { setPreset(presetFromParam(param)); const f = parseFilterParam(param); if (f && PRIORITY.some(([k]) => k === f.priority)) setPriority(f.priority as TicketPriority); }, [param]);

  const me = useLoad(() => hub.auth.me(), []);
  const meId = me.data?.id;
  // Listas para los filtros de marca y departamento; si falta el permiso, quedan vacías y el filtro se oculta.
  const brands = useLoad(() => hub.customers.brands().catch(() => []), []);
  const brandList = brands.data ?? [];
  const departments = useLoad(() => hub.settings.settings.resolve('helpdesk.departments').then((v) => {
    // El endpoint resuelve a { key, value, ... }; aceptamos también un arreglo pelado por si cambia.
    const val = Array.isArray(v) ? v : (v && typeof v === 'object' && Array.isArray((v as { value?: unknown }).value) ? (v as { value: string[] }).value : []);
    return val as string[];
  }).catch(() => ['support', 'billing', 'sales']), []);
  const deptList = departments.data ?? [];
  const base = useMemo(() => PRESETS.find(([k]) => k === preset)?.[2] ?? {}, [preset]);
  const filter = useMemo(() => ({ status: base.status, sla: base.sla, unassigned: base.unassigned, open: base.open, assignee_id: base.mine ? meId : undefined, priority: priority || undefined, brand_id: brandId || undefined, department: department || undefined }), [base, meId, priority, brandId, department]);
  const list = useLoad(() => supportApi.tickets.list({ size: 50, filter }), [filter]);
  const summary = useLoad(() => supportApi.tickets.summary(), []);
  const s = (summary.data ?? {}) as TicketCount;
  const allRows = (list.data?.data ?? []) as Ticket[];
  const term = q.trim().toLowerCase();
  const rows = term ? allRows.filter((t) => `${t.subject} ${t.number} ${t.customer?.name ?? ''}`.toLowerCase().includes(term)) : allRows;

  const [creating, setCreating] = useState(false);
  const [subject, setSubject] = useState('');
  const [channel, setChannel] = useState<TicketChannel>('email');
  const [type, setType] = useState<TicketType>('question');
  const [prio, setPrio] = useState<TicketPriority>('medium');
  const [customerId, setCustomerId] = useState('');
  const [assigneeId, setAssigneeId] = useState('');
  const [body, setBody] = useState('');
  const [busy, setBusy] = useState(false);
  // Lista de agentes para «Asignar a»; si el usuario no tiene permiso para verla, queda vacía y el campo se oculta.
  const staff = useLoad(() => hub.customers.staff().catch(() => [] as { id: string; name: string; email: string }[]), []);
  const staffList = staff.data ?? [];
  const submit = async (e: React.FormEvent) => {
    e.preventDefault(); setBusy(true);
    try {
      const ticket = await supportApi.tickets.create({
        subject: subject.trim(), channel, type, priority: prio,
        customer_id: customerId || undefined, assignee_id: assigneeId || undefined,
      });
      const desc = body.trim();
      if (desc) {
        // La descripción inicial se guarda como nota interna (no notifica al cliente al crear).
        try { await supportApi.messages.add(ticket.id, { channel: 'internal', body: desc, is_internal: true }); }
        catch { /* el ticket ya se creó; la descripción puede añadirse desde el detalle */ }
      }
      toast('Ticket creado', ticket.number);
      setCreating(false); setSubject(''); setBody(''); setPrio('medium'); setCustomerId(''); setAssigneeId('');
      list.reload(); summary.reload(); navigate('tickets', ticket.id);
    } catch (err) { toast(isProblem(err) && err.status === 422 ? 'Revise los campos' : 'No se pudo crear el ticket', errorText(err), 'err'); }
    finally { setBusy(false); }
  };

  // Exporta la bandeja a CSV con los filtros activos (incluida la búsqueda). El trabajo es asíncrono:
  // encolamos, sondeamos hasta que termine y abrimos el enlace firmado de descarga.
  const exportCsv = async () => {
    setExporting(true);
    try {
      const job = await supportApi.tickets.exportCsv({ ...filter, q: term || undefined });
      let done = job;
      for (let i = 0; i < 20 && (done.status === 'queued' || done.status === 'running'); i++) {
        await new Promise((r) => setTimeout(r, 1500));
        done = await hub.automation.exportJobs.get(job.id);
      }
      if (done.status === 'completed' && done.temporary_url) {
        window.open(done.temporary_url, '_blank', 'noopener,noreferrer');
        toast('Exportación lista', 'Se abrió la descarga del CSV.');
      } else if (done.status === 'failed') {
        toast('No se pudo exportar', done.error ?? 'La exportación falló.', 'err');
      } else {
        toast('Exportación en proceso', 'Está tardando más de lo normal; vuelve a intentarlo en un momento.');
      }
    } catch (err) {
      toast('No se pudo exportar', isProblem(err) && err.status === 403 ? 'No tienes permiso para exportar tickets.' : errorText(err), 'err');
    } finally {
      setExporting(false);
    }
  };

  return <>
    <PageHead crumbs={[["Soporte", 'tickets'], ['Tickets', 'tickets']]} title="Tickets" sub="Bandeja de soporte, ordenada por prioridad y SLA." actions={can('helpdesk.ticket.create') ? <button className="btn primary" type="button" onClick={() => setCreating((v) => !v)}><Icon name="plus" size="sm" /> Nuevo ticket</button> : null} />
    {creating ? <form className="card card-b" onSubmit={submit} style={{ display: 'grid', gap: 12, marginBottom: 16 }}>
      <label className="field">Asunto<input className="input" required maxLength={500} value={subject} onChange={(e) => setSubject(e.target.value)} /></label>
      <div style={{ display: 'flex', gap: 12, flexWrap: 'wrap' }}>
        <label className="field">Tipo<select className="select" value={type} onChange={(e) => setType(e.target.value as TicketType)}>{TYPES.map((x) => <option key={x} value={x}>{label(TYPE_LABELS, x)}</option>)}</select></label>
        <label className="field">Canal<select className="select" value={channel} onChange={(e) => setChannel(e.target.value as TicketChannel)}>{CHANNEL.map((x) => <option key={x} value={x}>{CHANNEL_LABELS[x] ?? x}</option>)}</select></label>
        <label className="field">Prioridad<select className="select" value={prio} onChange={(e) => setPrio(e.target.value as TicketPriority)}>{PRIORITY.map(([k, v]) => <option key={k} value={k}>{v}</option>)}</select></label>
      </div>
      <div style={{ display: 'flex', gap: 12, flexWrap: 'wrap', alignItems: 'start' }}>
        <div style={{ flex: '1 1 240px' }}><CustomerSearch label="Cliente (opcional)" value={customerId} activeOnly onChange={() => undefined} onSelect={(c) => setCustomerId(c?.id ?? '')} /></div>
        {staffList.length ? <label className="field" style={{ flex: '1 1 200px' }}>Asignar a<select className="select" value={assigneeId} onChange={(e) => setAssigneeId(e.target.value)}><option value="">Sin asignar (automático por departamento)</option>{staffList.map((u) => <option key={u.id} value={u.id}>{u.name}</option>)}</select></label> : null}
      </div>
      <label className="field">Descripción<textarea className="input" rows={4} value={body} onChange={(e) => setBody(e.target.value)} placeholder="Detalle del caso. Se guarda como nota interna inicial del ticket." /></label>
      <div><button className="btn primary" disabled={busy}>{busy ? 'Creando…' : 'Crear ticket'}</button> <button className="btn" type="button" onClick={() => setCreating(false)}>Cancelar</button></div>
    </form> : null}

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
          <input className="input" placeholder="Código, asunto o cliente…" value={q} onChange={(e) => setQ(e.target.value)} style={{ flex: '1 1 220px', minWidth: 160 }} />
          <Select value={priority} onChange={(v) => setPriority(v as TicketPriority | '')} label="Prioridad" options={[['', 'Todas las prioridades'], ...PRIORITY]} />
          {brandList.length > 1 ? <Select value={brandId} onChange={setBrandId} label="Marca" options={[['', 'Todas las marcas'], ...brandList.map((b) => [b.id, b.name] as [string, string])]} /> : null}
          {deptList.length ? <Select value={department} onChange={setDepartment} label="Departamento" options={[['', 'Todos los departamentos'], ...deptList.map((d) => [d, DEPT_LABELS[d] ?? d] as [string, string])]} /> : null}
          <div style={{ marginLeft: 'auto', display: 'flex', gap: 10, alignItems: 'center' }}>
            {can('helpdesk.ticket.export') ? <button type="button" className="btn sm" disabled={exporting || list.loading || !allRows.length} onClick={exportCsv} title="Exporta la bandeja con los filtros actuales"><Icon name="download" size="sm" /> {exporting ? 'Exportando…' : 'Exportar CSV'}</button> : null}
            <span className="sub">{rows.length}{list.data?.meta?.next_cursor ? '+' : ''} tickets</span>
          </div>
        </div>

        {list.error ? <div className="card-b"><Note kind="warn" role="alert">No se pudieron cargar los tickets: {errorText(list.error)} <button className="btn sm" type="button" onClick={list.reload}>Reintentar</button></Note></div>
          : list.loading ? <Skeleton variant="table" rows={6} />
            : !rows.length ? <EmptyState title="Sin tickets" text="No hay tickets que coincidan con estos filtros." />
              : view === 'kanban' ? <TicketKanban rows={rows} onOpen={(id) => navigate('tickets', id)} />
                : <div className="tw"><table className="t">
                  <thead><tr><th>Ticket</th><th>Cliente</th><th>Prioridad</th><th>Estado</th><th>SLA de resolución</th><th>Agente</th></tr></thead>
                  <tbody>{rows.map((t) => <tr key={t.id}>
                    <td><button type="button" className="rowlink" onClick={() => navigate('tickets', t.id)}>{t.subject}</button><div className="sub mono">{t.number} · {CHANNEL_LABELS[t.channel] ?? t.channel}</div></td>
                    <td>{t.customer?.name ?? <span className="muted">—</span>}</td>
                    <td><Chip kind={prioKind(t.priority)} icon={prioIcon(t.priority)}>{label(PRIORITY, t.priority)}</Chip></td>
                    <td><Chip>{label(STATUS, t.status)}</Chip></td>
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
