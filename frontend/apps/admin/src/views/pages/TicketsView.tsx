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
import { useTranslation } from 'react-i18next';
import i18n from '../../i18n';

// Textos propios de la vista, co-ubicados en su espacio de nombres.
const NS = 'tickets-view';
i18n.addResourceBundle('es', NS, {
  status_new: 'Nuevo',
  status_open: 'Abierto',
  status_in_progress: 'En progreso',
  status_waiting_customer: 'Esperando cliente',
  status_waiting_provider: 'Esperando proveedor',
  status_escalated: 'Escalado',
  status_resolved: 'Resuelto',
  status_closed: 'Cerrado',
  status_reopened: 'Reabierto',
  priority_critical: 'Crítica',
  priority_high: 'Alta',
  priority_medium: 'Media',
  priority_low: 'Baja',
  type_incident: 'Incidente',
  type_request: 'Solicitud',
  type_question: 'Consulta',
  type_billing: 'Facturación',
  type_complaint: 'Reclamo',
  type_security: 'Seguridad',
  channel_email: 'Correo',
  channel_portal: 'Portal',
  channel_whatsapp: 'WhatsApp',
  channel_phone: 'Teléfono',
  channel_internal: 'Interno',
  channel_monitoring: 'Monitoreo',
  channel_assistant: 'Asistente',
  channel_web_form: 'Formulario web',
  dept_support: 'Soporte',
  dept_billing: 'Facturación',
  dept_sales: 'Ventas',
  dept_documentation: 'Documentación',
  dept_technical: 'Técnico',
  preset_abiertos: 'Abiertos',
  preset_mios: 'Mis tickets',
  preset_sin: 'Sin asignar',
  preset_sla: 'Fuera de SLA',
  preset_espera: 'Esperando cliente',
  preset_escalados: 'Escalados',
  preset_resueltos: 'Resueltos',
  preset_todos: 'Todos',
  slaMet: 'Cumplido',
  slaBreached: 'Fuera de SLA hace {{time}}',
  slaLeft: 'Quedan {{time}}',
  createdToast: 'Ticket creado',
  checkFields: 'Revise los campos',
  createFailed: 'No se pudo crear el ticket',
  exportDone: 'Exportación lista',
  exportDoneText: 'Se abrió la descarga del CSV.',
  exportFailed: 'No se pudo exportar',
  exportFailedText: 'La exportación falló.',
  exportRunning: 'Exportación en proceso',
  exportRunningText: 'Está tardando más de lo normal; vuelve a intentarlo en un momento.',
  exportForbidden: 'No tienes permiso para exportar tickets.',
  crumbSupport: 'Soporte',
  title: 'Tickets',
  sub: 'Bandeja de soporte, ordenada por prioridad y SLA.',
  newTicket: 'Nuevo ticket',
  subject: 'Asunto',
  type: 'Tipo',
  channel: 'Canal',
  priority: 'Prioridad',
  customerOptional: 'Cliente (opcional)',
  assignTo: 'Asignar a',
  autoAssign: 'Sin asignar (automático por departamento)',
  description: 'Descripción',
  descriptionPh: 'Detalle del caso. Se guarda como nota interna inicial del ticket.',
  creating: 'Creando…',
  create: 'Crear ticket',
  cancel: 'Cancelar',
  filters: 'Filtros',
  view: 'Vista',
  list: 'Lista',
  kanban: 'Kanban',
  searchPh: 'Código, asunto o cliente…',
  allPriorities: 'Todas las prioridades',
  brand: 'Marca',
  allBrands: 'Todas las marcas',
  department: 'Departamento',
  allDepartments: 'Todos los departamentos',
  exportTitle: 'Exporta la bandeja con los filtros actuales',
  exporting: 'Exportando…',
  exportCsv: 'Exportar CSV',
  ticketCount: '{{n}} tickets',
  loadFailed: 'No se pudieron cargar los tickets: {{error}}',
  retry: 'Reintentar',
  emptyTitle: 'Sin tickets',
  emptyText: 'No hay tickets que coincidan con estos filtros.',
  colTicket: 'Ticket',
  colCustomer: 'Cliente',
  colStatus: 'Estado',
  colSla: 'SLA de resolución',
  colAgent: 'Agente',
  unassigned: 'Sin asignar',
});
i18n.addResourceBundle('en', NS, {
  status_new: 'New',
  status_open: 'Open',
  status_in_progress: 'In progress',
  status_waiting_customer: 'Waiting on customer',
  status_waiting_provider: 'Waiting on provider',
  status_escalated: 'Escalated',
  status_resolved: 'Resolved',
  status_closed: 'Closed',
  status_reopened: 'Reopened',
  priority_critical: 'Critical',
  priority_high: 'High',
  priority_medium: 'Medium',
  priority_low: 'Low',
  type_incident: 'Incident',
  type_request: 'Request',
  type_question: 'Question',
  type_billing: 'Billing',
  type_complaint: 'Complaint',
  type_security: 'Security',
  channel_email: 'Email',
  channel_portal: 'Portal',
  channel_whatsapp: 'WhatsApp',
  channel_phone: 'Phone',
  channel_internal: 'Internal',
  channel_monitoring: 'Monitoring',
  channel_assistant: 'Assistant',
  channel_web_form: 'Web form',
  dept_support: 'Support',
  dept_billing: 'Billing',
  dept_sales: 'Sales',
  dept_documentation: 'Documentation',
  dept_technical: 'Technical',
  preset_abiertos: 'Open',
  preset_mios: 'My tickets',
  preset_sin: 'Unassigned',
  preset_sla: 'SLA breached',
  preset_espera: 'Waiting on customer',
  preset_escalados: 'Escalated',
  preset_resueltos: 'Resolved',
  preset_todos: 'All',
  slaMet: 'Met',
  slaBreached: 'SLA breached {{time}} ago',
  slaLeft: '{{time}} left',
  createdToast: 'Ticket created',
  checkFields: 'Check the fields',
  createFailed: 'Could not create the ticket',
  exportDone: 'Export ready',
  exportDoneText: 'The CSV download has opened.',
  exportFailed: 'Could not export',
  exportFailedText: 'The export failed.',
  exportRunning: 'Export in progress',
  exportRunningText: 'It is taking longer than usual; try again in a moment.',
  exportForbidden: 'You do not have permission to export tickets.',
  crumbSupport: 'Support',
  title: 'Tickets',
  sub: 'Support inbox, sorted by priority and SLA.',
  newTicket: 'New ticket',
  subject: 'Subject',
  type: 'Type',
  channel: 'Channel',
  priority: 'Priority',
  customerOptional: 'Customer (optional)',
  assignTo: 'Assign to',
  autoAssign: 'Unassigned (automatic by department)',
  description: 'Description',
  descriptionPh: 'Case details. Saved as the first internal note of the ticket.',
  creating: 'Creating…',
  create: 'Create ticket',
  cancel: 'Cancel',
  filters: 'Filters',
  view: 'View',
  list: 'List',
  kanban: 'Kanban',
  searchPh: 'Code, subject or customer…',
  allPriorities: 'All priorities',
  brand: 'Brand',
  allBrands: 'All brands',
  department: 'Department',
  allDepartments: 'All departments',
  exportTitle: 'Exports the inbox with the current filters',
  exporting: 'Exporting…',
  exportCsv: 'Export CSV',
  ticketCount: '{{n}} tickets',
  loadFailed: 'Tickets could not be loaded: {{error}}',
  retry: 'Retry',
  emptyTitle: 'No tickets',
  emptyText: 'No tickets match these filters.',
  colTicket: 'Ticket',
  colCustomer: 'Customer',
  colStatus: 'Status',
  colSla: 'Resolution SLA',
  colAgent: 'Agent',
  unassigned: 'Unassigned',
});

const STATUS: TicketStatus[] = ['new', 'open', 'in_progress', 'waiting_customer', 'waiting_provider', 'escalated', 'resolved', 'closed', 'reopened'];
const PRIORITY: TicketPriority[] = ['critical', 'high', 'medium', 'low'];
const CHANNEL: TicketChannel[] = ['email', 'portal', 'whatsapp', 'phone', 'internal', 'monitoring', 'assistant', 'web_form'];
const TYPES: TicketType[] = ['incident', 'request', 'question', 'billing', 'complaint', 'security'];
const prioKind = (p: TicketPriority): string => (p === 'critical' ? 'danger' : p === 'high' ? 'high' : p === 'medium' ? 'info' : '');
const prioIcon = (p: TicketPriority): string => (p === 'critical' ? 'oct' : p === 'high' ? 'tri' : p === 'medium' ? 'dot' : 'dot');

/** Presets de la barra lateral (igual que el prototipo): filtro base + clave del conteo del resumen. */
type PresetFilter = { status?: TicketStatus; sla?: 'breached'; unassigned?: boolean; open?: boolean; mine?: boolean };
const PRESETS: [string, PresetFilter, keyof TicketCount][] = [
  ['abiertos', { open: true }, 'open'],
  ['mios', { mine: true }, 'mine'],
  ['sin', { unassigned: true }, 'unassigned'],
  ['sla', { sla: 'breached' }, 'sla_breached'],
  ['espera', { status: 'waiting_customer' }, 'waiting_customer'],
  ['escalados', { status: 'escalated' }, 'escalated'],
  ['resueltos', { status: 'resolved' }, 'resolved'],
  ['todos', {}, 'total'],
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
  const { t: tr } = useTranslation(NS);
  if (t.status === 'resolved' || t.status === 'closed' || t.resolved_at) return <Chip kind="ok" icon="check">{tr('slaMet')}</Chip>;
  if (!t.resolution_due_at) return <span className="muted">—</span>;
  const leftMin = (new Date(t.resolution_due_at).getTime() - Date.now()) / 60000;
  const breached = t.sla_breached || leftMin < 0;
  const soon = !breached && leftMin < 120;
  const cls = breached ? 'l4' : soon ? 'l3' : 'l1';
  const pct = breached ? 100 : Math.min(100, Math.max(6, 100 - (leftMin / (8 * 60)) * 100));
  const txt = breached ? tr('slaBreached', { time: fmtLeft(leftMin) }) : tr('slaLeft', { time: fmtLeft(leftMin) });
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
  const { t: tr } = useTranslation(NS);
  const { toast, navigate } = useApp();
  const can = useCan();
  const [preset, setPreset] = useState('abiertos');
  const [priority, setPriority] = useState<TicketPriority | ''>('');
  const [brandId, setBrandId] = useState('');
  const [department, setDepartment] = useState('');
  const [q, setQ] = useState('');
  const [view, setView] = useState<'list' | 'kanban'>('list');
  const [exporting, setExporting] = useState(false);
  useEffect(() => { setPreset(presetFromParam(param)); const f = parseFilterParam(param); if (f && PRIORITY.some((k) => k === f.priority)) setPriority(f.priority as TicketPriority); }, [param]);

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
  const base = useMemo(() => PRESETS.find(([k]) => k === preset)?.[1] ?? {}, [preset]);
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
      toast(tr('createdToast'), ticket.number);
      setCreating(false); setSubject(''); setBody(''); setPrio('medium'); setCustomerId(''); setAssigneeId('');
      list.reload(); summary.reload(); navigate('tickets', ticket.id);
    } catch (err) { toast(isProblem(err) && err.status === 422 ? tr('checkFields') : tr('createFailed'), errorText(err), 'err'); }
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
        toast(tr('exportDone'), tr('exportDoneText'));
      } else if (done.status === 'failed') {
        toast(tr('exportFailed'), done.error ?? tr('exportFailedText'), 'err');
      } else {
        toast(tr('exportRunning'), tr('exportRunningText'));
      }
    } catch (err) {
      toast(tr('exportFailed'), isProblem(err) && err.status === 403 ? tr('exportForbidden') : errorText(err), 'err');
    } finally {
      setExporting(false);
    }
  };

  return <>
    <PageHead crumbs={[[tr('crumbSupport'), 'tickets'], [tr('title'), 'tickets']]} title={tr('title')} sub={tr('sub')} actions={can('helpdesk.ticket.create') ? <button className="btn primary" type="button" onClick={() => setCreating((v) => !v)}><Icon name="plus" size="sm" /> {tr('newTicket')}</button> : null} />
    {creating ? <form className="card card-b" onSubmit={submit} style={{ display: 'grid', gap: 12, marginBottom: 16 }}>
      <label className="field">{tr('subject')}<input className="input" required maxLength={500} value={subject} onChange={(e) => setSubject(e.target.value)} /></label>
      <div style={{ display: 'flex', gap: 12, flexWrap: 'wrap' }}>
        <label className="field">{tr('type')}<select className="select" value={type} onChange={(e) => setType(e.target.value as TicketType)}>{TYPES.map((x) => <option key={x} value={x}>{tr(`type_${x}`)}</option>)}</select></label>
        <label className="field">{tr('channel')}<select className="select" value={channel} onChange={(e) => setChannel(e.target.value as TicketChannel)}>{CHANNEL.map((x) => <option key={x} value={x}>{tr(`channel_${x}`, { defaultValue: x })}</option>)}</select></label>
        <label className="field">{tr('priority')}<select className="select" value={prio} onChange={(e) => setPrio(e.target.value as TicketPriority)}>{PRIORITY.map((k) => <option key={k} value={k}>{tr(`priority_${k}`)}</option>)}</select></label>
      </div>
      <div style={{ display: 'flex', gap: 12, flexWrap: 'wrap', alignItems: 'start' }}>
        <div style={{ flex: '1 1 240px' }}><CustomerSearch label={tr('customerOptional')} value={customerId} activeOnly onChange={() => undefined} onSelect={(c) => setCustomerId(c?.id ?? '')} /></div>
        {staffList.length ? <label className="field" style={{ flex: '1 1 200px' }}>{tr('assignTo')}<select className="select" value={assigneeId} onChange={(e) => setAssigneeId(e.target.value)}><option value="">{tr('autoAssign')}</option>{staffList.map((u) => <option key={u.id} value={u.id}>{u.name}</option>)}</select></label> : null}
      </div>
      <label className="field">{tr('description')}<textarea className="input" rows={4} value={body} onChange={(e) => setBody(e.target.value)} placeholder={tr('descriptionPh')} /></label>
      <div><button className="btn primary" disabled={busy}>{busy ? tr('creating') : tr('create')}</button> <button className="btn" type="button" onClick={() => setCreating(false)}>{tr('cancel')}</button></div>
    </form> : null}

    <div style={{ display: 'grid', gridTemplateColumns: 'minmax(180px, 220px) minmax(0, 1fr)', gap: 16, alignItems: 'start' }}>
      <nav className="card" aria-label={tr('filters')} style={{ padding: 8, display: 'grid', gap: 2 }}>
        <div className="sub" style={{ padding: '6px 10px', fontWeight: 700 }}>{tr('filters')}</div>
        {PRESETS.map(([k, , cKey]) => {
          const active = preset === k;
          const count = s[cKey];
          return <button key={k} type="button" onClick={() => setPreset(k)} aria-current={active ? 'true' : undefined}
            className={`rowlink${active ? ' active' : ''}`}
            style={{ display: 'flex', justifyContent: 'space-between', alignItems: 'center', gap: 8, padding: '8px 10px', borderRadius: 8, width: '100%', textAlign: 'left', background: active ? 'var(--surface-container-high, rgba(0,0,0,.05))' : 'transparent', fontWeight: active ? 700 : 500 }}>
            <span>{tr(`preset_${k}`)}</span>{typeof count === 'number' ? <Chip kind={active ? 'info' : ''}>{count}</Chip> : null}
          </button>;
        })}
      </nav>

      <section className="card" aria-busy={list.loading}>
        <div className="card-b" style={{ display: 'flex', gap: 10, alignItems: 'center', flexWrap: 'wrap' }}>
          <div className="seg" role="tablist" aria-label={tr('view')} style={{ display: 'inline-flex', gap: 4 }}>
            <button type="button" role="tab" aria-selected={view === 'list'} className={`btn sm${view === 'list' ? ' primary' : ''}`} onClick={() => setView('list')}>{tr('list')}</button>
            <button type="button" role="tab" aria-selected={view === 'kanban'} className={`btn sm${view === 'kanban' ? ' primary' : ''}`} onClick={() => setView('kanban')}>{tr('kanban')}</button>
          </div>
          <input className="input" placeholder={tr('searchPh')} value={q} onChange={(e) => setQ(e.target.value)} style={{ flex: '1 1 220px', minWidth: 160 }} />
          <Select value={priority} onChange={(v) => setPriority(v as TicketPriority | '')} label={tr('priority')} options={[['', tr('allPriorities')], ...PRIORITY.map((k) => [k, tr(`priority_${k}`)] as [string, string])]} />
          {brandList.length > 1 ? <Select value={brandId} onChange={setBrandId} label={tr('brand')} options={[['', tr('allBrands')], ...brandList.map((b) => [b.id, b.name] as [string, string])]} /> : null}
          {deptList.length ? <Select value={department} onChange={setDepartment} label={tr('department')} options={[['', tr('allDepartments')], ...deptList.map((d) => [d, tr(`dept_${d}`, { defaultValue: d })] as [string, string])]} /> : null}
          <div style={{ marginLeft: 'auto', display: 'flex', gap: 10, alignItems: 'center' }}>
            {can('helpdesk.ticket.export') ? <button type="button" className="btn sm" disabled={exporting || list.loading || !allRows.length} onClick={exportCsv} title={tr('exportTitle')}><Icon name="download" size="sm" /> {exporting ? tr('exporting') : tr('exportCsv')}</button> : null}
            <span className="sub">{tr('ticketCount', { n: `${rows.length}${list.data?.meta?.next_cursor ? '+' : ''}` })}</span>
          </div>
        </div>

        {list.error ? <div className="card-b"><Note kind="warn" role="alert">{tr('loadFailed', { error: errorText(list.error) })} <button className="btn sm" type="button" onClick={list.reload}>{tr('retry')}</button></Note></div>
          : list.loading ? <Skeleton variant="table" rows={6} />
            : !rows.length ? <EmptyState title={tr('emptyTitle')} text={tr('emptyText')} />
              : view === 'kanban' ? <TicketKanban rows={rows} onOpen={(id) => navigate('tickets', id)} />
                : <div className="tw"><table className="t">
                  <thead><tr><th>{tr('colTicket')}</th><th>{tr('colCustomer')}</th><th>{tr('priority')}</th><th>{tr('colStatus')}</th><th>{tr('colSla')}</th><th>{tr('colAgent')}</th></tr></thead>
                  <tbody>{rows.map((t) => <tr key={t.id}>
                    <td><button type="button" className="rowlink" onClick={() => navigate('tickets', t.id)}>{t.subject}</button><div className="sub mono">{t.number} · {tr(`channel_${t.channel}`, { defaultValue: t.channel })}</div></td>
                    <td>{t.customer?.name ?? <span className="muted">—</span>}</td>
                    <td><Chip kind={prioKind(t.priority)} icon={prioIcon(t.priority)}>{tr(`priority_${t.priority}`, { defaultValue: t.priority })}</Chip></td>
                    <td><Chip>{tr(`status_${t.status}`, { defaultValue: t.status })}</Chip></td>
                    <td><TicketSla t={t} /></td>
                    <td>{t.assignee?.name ?? <span className="muted">{tr('unassigned')}</span>}</td>
                  </tr>)}</tbody>
                </table></div>}
      </section>
    </div>
  </>;
}

/** Tablero Kanban por estado (igual que el toggle del prototipo). */
function TicketKanban({ rows, onOpen }: { rows: Ticket[]; onOpen: (id: string) => void }) {
  const { t: tr } = useTranslation(NS);
  const cols = STATUS.filter((k) => rows.some((t) => t.status === k));
  const columns = (cols.length ? cols : STATUS.slice(0, 4));
  return <div className="card-b" style={{ display: 'grid', gridAutoFlow: 'column', gridAutoColumns: 'minmax(240px, 1fr)', gap: 12, overflowX: 'auto' }}>
    {columns.map((k) => {
      const items = rows.filter((t) => t.status === k);
      return <div key={k} style={{ background: 'var(--surface-container-low, rgba(0,0,0,.03))', borderRadius: 10, padding: 10 }}>
        <div style={{ display: 'flex', justifyContent: 'space-between', marginBottom: 8, fontWeight: 700 }}><span>{tr(`status_${k}`)}</span><span className="sub">{items.length}</span></div>
        <div style={{ display: 'grid', gap: 8 }}>{items.map((t) => <button key={t.id} type="button" onClick={() => onOpen(t.id)} className="card" style={{ textAlign: 'left', padding: 10, display: 'grid', gap: 4, cursor: 'pointer' }}>
          <strong>{t.subject}</strong>
          <span className="sub mono">{t.number} · {tr(`channel_${t.channel}`, { defaultValue: t.channel })}</span>
          <span className="sub">{t.customer?.name ?? ''}</span>
          <span style={{ display: 'flex', gap: 6, alignItems: 'center' }}><Chip kind={prioKind(t.priority)} icon={prioIcon(t.priority)}>{tr(`priority_${t.priority}`, { defaultValue: t.priority })}</Chip><span className="sub">{t.assignee?.name ?? tr('unassigned')}</span></span>
        </button>)}</div>
      </div>;
    })}
  </div>;
}
