import { useEffect, useMemo, useState, type FormEvent } from 'react';
import {
  CLAUSE_KIND_LABELS, isProblem, MILESTONE_STATUS_LABELS, PHASE_ACTIVATION_LABELS, QUOTE_STATUS_LABELS,
  type ClauseKind, type Currency, type Lead, type PhaseActivation, type ProjectQuote, type ProjectQuoteFilters, type ProjectQuoteInput,
  type ProposalClause, type QuoteClauseInput, type QuotePhaseInput, type QuoteScenarioInput, type QuoteStatus, type ScenarioPeriod, type WorkMilestone,
} from '@hub/api';
import { useApp } from '../../app/context';
import { toastEmail } from '../../app/emailOutcome';
import type { ViewProps } from '../../app/routes';
import { DataTable, type Column } from '../../components/DataTable';
import { Icon } from '../../components/Icon';
import { Modal } from '../../components/Modal';
import { Chip, EmptyState, Note, PageHead, SearchBox, Select, Skeleton, StatLine, Toolbar } from '../../components/ui';
import { CustomerSearch } from './clientes/CustomerSearch';
import { downloadBlob, errorText, fDate, fDateTime, moneyMinor, useCan, useLoad, useLookups } from './clientes/shared';
import { QUOTE_CHIP } from './cotizaciones/shared';
import { hub } from '../../auth/client';

const PER = 25;
const projectsApi = hub.sales.projectQuotes;
const toMinor = (amount: string) => Math.round((Number(amount) || 0) * 100);
const fromMinor = (minor: number | null | undefined) => (minor == null ? '' : (minor / 100).toFixed(2));
const numOrNull = (v: string) => (v.trim() === '' ? null : Number(v));
const MILESTONE_CHIP: Record<WorkMilestone['status'], 'info' | 'warn' | 'ok' | 'danger' | ''> = { pending: '', active: 'info', delivered: 'warn', accepted: 'ok', skipped: 'danger' };
const KINDS = Object.keys(CLAUSE_KIND_LABELS) as ClauseKind[];
const ACTIVATIONS = Object.keys(PHASE_ACTIVATION_LABELS) as PhaseActivation[];

export default function ProyectosView({ param }: ViewProps) {
  return param ? <ProjectDetail id={param} onBack={() => { window.location.hash = '#proyectos'; }} /> : <ProjectList />;
}

function ProjectList() {
  const can = useCan();
  const [status, setStatus] = useState('');
  const [currency, setCurrency] = useState('');
  const [q, setQ] = useState('');
  const [cursor, setCursor] = useState<string | null>(null);
  const [creating, setCreating] = useState(false);
  const [refresh, setRefresh] = useState(0);
  const filter = useMemo<ProjectQuoteFilters>(() => ({ status: status as QuoteStatus | '', currency: currency as Currency | '' }), [status, currency]);
  const res = useLoad(() => projectsApi.list({ filter, q: q || undefined, cursor, size: PER, sort: '-created_at' }), [filter, q, cursor, refresh]);
  const rows = res.data?.data ?? [];
  const meta = res.data?.meta;
  const count = (s: QuoteStatus) => rows.filter((x) => x.status === s).length;
  const columns: Column<ProjectQuote>[] = [
    { key: 'number', header: 'Propuesta', className: 'nw', render: (x) => <a className="rowlink mono" href={`#proyectos/${x.id}`}>{x.number}</a> },
    { key: 'name', header: 'Proyecto', minWidth: 190, render: (x) => x.current_version_data?.project_name ?? '—' },
    { key: 'party', header: 'Cliente / prospecto', minWidth: 190, render: (x) => x.customer ? <>{x.customer.name}<div className="sub mono">{x.customer.code}</div></> : x.lead?.name ?? '—' },
    { key: 'brand', header: 'Marca', render: (x) => x.brand?.name ?? '—' },
    { key: 'total', header: 'Total', align: 'r', className: 'nw', render: (x) => x.current_version_data ? moneyMinor(x.current_version_data.total_minor, x.currency) : '—' },
    { key: 'version', header: 'Versión', render: (x) => `v${x.current_version}` },
    { key: 'status', header: 'Estado', render: (x) => <Chip kind={QUOTE_CHIP[x.status]}>{QUOTE_STATUS_LABELS[x.status]}</Chip> },
  ];
  const changeFilter = (fn: (s: string) => void) => (value: string) => { fn(value); setCursor(null); };
  return <>
    <PageHead crumbs={[['Comercial', 'proyectos'], ['Proyectos a medida']]} title="Proyectos a medida" sub="Propuestas por fases con su plano, escenarios y condiciones."
      actions={can('sales.quote.create') ? <button type="button" className="btn primary" onClick={() => setCreating(true)}><Icon name="plus" size="sm" />Nueva propuesta</button> : null} />
    {res.data ? <StatLine items={[
      { label: 'En esta página', value: rows.length },
      { label: 'Borradores', value: count('draft') },
      { label: 'Enviadas', value: count('sent'), tone: 'info' },
      { label: 'Aceptadas', value: count('accepted'), tone: 'ok' },
    ]} /> : null}
    <section className="card">
      <Toolbar count={res.loading ? 'Cargando…' : `${rows.length}${meta?.has_more ? '+' : ''} en esta página`}><SearchBox label="Buscar propuestas" placeholder="Buscar número o cliente…" value={q} onChange={(v) => { setQ(v); setCursor(null); }} />
        <Select value={status} onChange={changeFilter(setStatus)} label="Estado" options={[['', 'Todos los estados'], ...Object.entries(QUOTE_STATUS_LABELS)]} />
        <Select value={currency} onChange={changeFilter(setCurrency)} label="Moneda" options={[['', 'Todas las monedas'], ['PEN', 'Soles'], ['USD', 'Dólares']]} />
      </Toolbar>
      {res.error ? <div className="card-b"><Note kind="warn" role="alert">No se pudo cargar: {errorText(res.error)} <button type="button" className="btn sm" onClick={res.reload}>Reintentar</button></Note></div>
        : res.loading && !res.data ? <Skeleton variant="table" rows={5} />
        : !rows.length ? <EmptyState title="Sin propuestas de proyecto" text="No hay propuestas que coincidan con los filtros." />
        : <><DataTable columns={columns} rows={rows} rowKey={(x) => x.id} caption="Propuestas de proyecto" />
          <div className="card-b" style={{ display: 'flex', justifyContent: 'flex-end', gap: 8 }}>
            <button type="button" className="btn sm" disabled={res.loading || !meta?.prev_cursor} onClick={() => setCursor(meta?.prev_cursor ?? null)}>Anterior</button>
            <button type="button" className="btn sm" disabled={res.loading || !meta?.next_cursor} onClick={() => setCursor(meta?.next_cursor ?? null)}>Siguiente</button>
          </div></>}
    </section>
    {creating ? <ProjectForm onClose={() => setCreating(false)} onSaved={(p) => { setCreating(false); setRefresh((n) => n + 1); window.location.hash = `#proyectos/${p.id}`; }} /> : null}
  </>;
}

function ProjectDetail({ id, onBack }: { id: string; onBack: () => void }) {
  const { toast } = useApp();
  const can = useCan();
  const [reload, setReload] = useState(0);
  const [editing, setEditing] = useState(false);
  const [accepting, setAccepting] = useState(false);
  const [scenarioId, setScenarioId] = useState('');
  const [busy, setBusy] = useState(false);
  const res = useLoad(() => projectsApi.get(id), [id, reload]);
  const quote = res.data;
  const version = quote?.current_version_data;
  const act = async (action: 'send' | 'accept' | 'remove') => {
    if (!quote) return;
    if (action === 'remove' && !window.confirm(`¿Eliminar el borrador ${quote.number}?`)) return;
    setBusy(true);
    try {
      if (action === 'send') toastEmail(toast, await projectsApi.send(id, quote.version), 'Propuesta enviada', 'Propuesta marcada como enviada');
      else if (action === 'accept') await projectsApi.accept(id, quote.version, scenarioId || null);
      else await projectsApi.remove(id, quote.version);
      if (action === 'remove') { toast('Borrador eliminado', quote.number); onBack(); }
      else { if (action === 'accept') toast('Propuesta aceptada', quote.number); setAccepting(false); setReload((n) => n + 1); }
    } catch (e) {
      if (isProblem(e) && e.status === 409) { setReload((n) => n + 1); toast('Propuesta recargada', errorText(e), 'warn'); }
      else toast(isProblem(e) && e.status === 422 ? 'Revise los campos' : 'No se pudo actualizar', errorText(e), 'err');
    } finally { setBusy(false); }
  };
  const downloadPdf = async () => {
    if (!quote) return;
    try { downloadBlob(await projectsApi.documentPdf(id), `${quote.number}.pdf`); }
    catch (e) { toast('No se pudo descargar el PDF', errorText(e), 'err'); }
  };
  const openDiagram = async (fileId: string) => {
    try { const f = await hub.files.get(fileId); if (f.url) window.open(f.url, '_blank', 'noopener'); else toast('El plano no está disponible', '', 'err'); }
    catch (e) { toast('No se pudo abrir el plano', errorText(e), 'err'); }
  };
  if (res.error) return <><PageHead title="Propuesta de proyecto" /><Note kind="warn" role="alert">No se pudo cargar: {errorText(res.error)} <button className="btn sm" onClick={res.reload}>Reintentar</button> <button className="btn sm" onClick={onBack}>Volver</button></Note></>;
  if (res.loading || !quote) return <><PageHead title="Propuesta de proyecto" /><Skeleton variant="detail" rows={5} /></>;
  const party = quote.customer?.name ?? quote.lead?.name ?? 'Sin nombre';
  const cur = quote.currency;
  const canEdit = can('sales.quote.update');
  const clauseGroups = KINDS.map((k) => [k, (version?.clauses ?? []).filter((c) => c.kind === k)] as const).filter(([, list]) => list.length);
  // Id del proyecto de Work creado al aceptar (lo resuelve el backend en el detalle); habilita el panel de hitos.
  const workProjectId = quote.work_project_id ?? null;
  return <>
    <PageHead crumbs={[['Comercial', 'proyectos'], ['Proyectos a medida', 'proyectos'], [quote.number]]} title={version?.project_name ?? quote.number} sub={`${quote.number} · ${party} · ${quote.brand?.name ?? ''} · v${quote.current_version} · válida hasta ${fDate(quote.valid_until)}`}
      actions={<><Chip kind={QUOTE_CHIP[quote.status]}>{QUOTE_STATUS_LABELS[quote.status]}</Chip>
        {can('sales.quote.view') ? <button className="btn" onClick={() => void downloadPdf()}>Descargar PDF</button> : null}
        {quote.status === 'draft' && canEdit ? <button className="btn" onClick={() => setEditing(true)}>Editar borrador</button> : null}
        {quote.status === 'draft' && canEdit ? <button className="btn primary" disabled={busy} onClick={() => void act('send')}>Enviar</button> : null}
        {quote.status === 'draft' && can('sales.quote.delete') ? <button className="btn danger" disabled={busy} onClick={() => void act('remove')}>Eliminar</button> : null}
        {quote.status === 'sent' && canEdit ? <button className="btn success" disabled={busy} onClick={() => (version?.scenarios.length ? setAccepting(true) : void act('accept'))}>Aceptar</button> : null}</>} />
    {quote.warnings?.includes('diagram_missing') ? <Note kind="warn">Esta propuesta no tiene plano. Se puede enviar así, pero conviene adjuntarlo.</Note> : null}
    {!version ? <Note kind="warn">La API no devolvió la versión vigente.</Note> : <>
      <div className="grid g-2">
        <section className="card"><div className="card-h"><h2 className="sec">Fases</h2><span className="sub">Versión {version.version_number} · creada {fDateTime(version.created_at)}</span></div>
          {version.change_note ? <div className="card-b"><Note>{version.change_note}</Note></div> : null}
          {!version.phases.length ? <EmptyState title="Sin fases" text="Esta versión no tiene fases." /> : <div className="tw"><table className="t"><thead><tr><th>Fase</th><th>Se activa</th><th className="r">Semanas</th><th className="r">Horas</th><th className="r">Monto</th></tr></thead><tbody>
            {version.phases.map((p) => <tr key={p.id}>
              <td><b>{p.name}</b>{p.summary ? <div className="sub">{p.summary}</div> : null}{p.items.length ? <ul className="sub" style={{ margin: '4px 0 0 16px' }}>{p.items.map((i) => <li key={i.id}>{i.component}: {i.activities}{i.hours ? ` (${i.hours} h)` : ''}</li>)}</ul> : null}</td>
              <td>{p.activation === 'always' ? PHASE_ACTIVATION_LABELS.always : <Chip kind="warn">{PHASE_ACTIVATION_LABELS[p.activation]}</Chip>}{p.trigger_description ? <div className="sub">{p.trigger_description}</div> : null}</td>
              <td className="r nw">{p.min_weeks != null || p.max_weeks != null ? `${p.min_weeks ?? '?'}–${p.max_weeks ?? '?'}` : '—'}</td>
              <td className="r">{p.hours ?? '—'}</td>
              <td className="r nw strong">{moneyMinor(p.amount_minor, cur)}</td></tr>)}
          </tbody></table></div>}
          <div className="card-b" style={{ marginLeft: 'auto', maxWidth: 380 }}><div className="kv">
            <dt>Comprometido</dt><dd>{moneyMinor(version.committed_subtotal_minor, cur)}</dd>
            <dt>Condicionado u opcional</dt><dd>{moneyMinor(version.conditional_subtotal_minor, cur)}</dd>
            <dt>IGV</dt><dd>{moneyMinor(version.tax_minor, cur)}</dd>
            <dt><b>Total del proyecto</b></dt><dd><b>{moneyMinor(version.total_minor, cur)}</b></dd></div></div>
        </section>
        <aside className="card"><div className="card-h"><h2 className="sec">Datos</h2></div><div className="card-b">
          <p>Estado: <Chip kind={QUOTE_CHIP[quote.status]}>{QUOTE_STATUS_LABELS[quote.status]}</Chip></p>
          <p>Moneda: {quote.currency}</p>
          {version.service_label ? <p>Servicio: {version.service_label}</p> : null}
          {version.modality ? <p>Modalidad: {version.modality}</p> : null}
          <p>Responsable: {quote.owner?.name ?? '—'}</p>
          <p>Creada: {fDateTime(quote.created_at)}</p>
          <p>Soporte: {version.support_days_per_phase != null ? `${version.support_days_per_phase} días tras cada fase` : '—'}{version.golive_support_months != null ? ` · ${version.golive_support_months} meses tras la salida a producción` : ''}</p>
          <p>Plano: {version.diagram_file_id ? <button type="button" className="btn sm" onClick={() => void openDiagram(version.diagram_file_id!)}>Ver plano</button> : 'Sin plano'}</p>
          {quote.rejection_reason ? <p>Motivo de rechazo: {quote.rejection_reason}</p> : null}
        </div></aside>
      </div>
      <section className="card"><div className="card-h"><h2 className="sec">Escenarios</h2><span className="sub">Lo factura el proveedor; no suma al total.</span></div>
        {!version.scenarios.length ? <EmptyState title="Sin escenarios" text="Esta propuesta no plantea escenarios." /> : <div className="tw"><table className="t"><thead><tr><th>Escenario</th><th className="r">Nuestro servicio</th><th className="r">Estimado del proveedor</th><th>Nota</th></tr></thead><tbody>
          {version.scenarios.map((s) => <tr key={s.id}>
            <td><b>{s.name}</b>{s.is_recommended ? <> <Chip kind="ok">Recomendado</Chip></> : null}{quote.accepted_scenario_id === s.id ? <> <Chip kind="info">Elegido</Chip></> : null}{s.mechanism ? <div className="sub">{s.mechanism}</div> : null}</td>
            <td className="r nw">{moneyMinor(s.service_amount.amount_minor, s.service_amount.currency)}</td>
            <td className="r nw">{s.provider_estimate_min && s.provider_estimate_max ? `${moneyMinor(s.provider_estimate_min.amount_minor, s.provider_estimate_min.currency)} – ${moneyMinor(s.provider_estimate_max.amount_minor, s.provider_estimate_max.currency)}${s.provider_period === 'monthly' ? ' al mes' : s.provider_period === 'one_time' ? ' pago único' : ''}` : '—'}</td>
            <td>{s.note ?? '—'}</td></tr>)}
        </tbody></table></div>}
      </section>
      <section className="card"><div className="card-h"><h2 className="sec">Condiciones</h2></div>
        {!clauseGroups.length ? <EmptyState title="Sin condiciones" text="Esta propuesta no tiene condiciones." /> : <div className="card-b">
          {clauseGroups.map(([k, list]) => <div key={k} style={{ marginBottom: 12 }}><h3 className="sec">{CLAUSE_KIND_LABELS[k]}</h3><ul style={{ margin: '4px 0 0 16px' }}>{list.map((c) => <li key={c.id}>{c.body}</li>)}</ul></div>)}
        </div>}
      </section>
      {quote.status === 'accepted' ? <Milestones projectId={workProjectId} currency={cur} /> : null}
    </>}
    {accepting && version ? <Modal open onClose={() => setAccepting(false)} title="Aceptar propuesta" sub="Elija el escenario que acepta el cliente." footer={<><button className="btn" onClick={() => setAccepting(false)}>Cancelar</button><button className="btn success" disabled={busy || !scenarioId} onClick={() => void act('accept')}>Confirmar aceptación</button></>}>
      <label className="field full">Escenario<select className="select" value={scenarioId} onChange={(e) => setScenarioId(e.target.value)}><option value="">Seleccione…</option>{version.scenarios.map((s) => <option key={s.id} value={s.id}>{s.name}{s.is_recommended ? ' (recomendado)' : ''}</option>)}</select></label>
    </Modal> : null}
    {editing ? <ProjectForm quote={quote} onClose={() => setEditing(false)} onSaved={() => { setEditing(false); setReload((n) => n + 1); }} /> : null}
  </>;
}

function Milestones({ projectId, currency }: { projectId: string | null; currency: Currency }) {
  const { toast } = useApp();
  const can = useCan();
  const [reload, setReload] = useState(0);
  const [busy, setBusy] = useState(false);
  const [dialog, setDialog] = useState<{ kind: 'activate' | 'skip' | 'accept'; m: WorkMilestone } | null>(null);
  const [reason, setReason] = useState('');
  const [acta, setActa] = useState<File | null>(null);
  const res = useLoad(() => (projectId ? hub.work.milestones.list(projectId, { sort: 'sort_order' }) : Promise.resolve(null)), [projectId, reload]);
  const canUpdate = can('work.work_milestone.update');
  const canAccept = can('work.work_milestone.accept');
  const close = () => { setDialog(null); setReason(''); setActa(null); };
  const run = async (fn: () => Promise<unknown>, okMsg: string) => {
    setBusy(true);
    try { await fn(); toast(okMsg, ''); close(); setReload((n) => n + 1); }
    catch (e) { toast(isProblem(e) && e.status === 422 ? 'Revise los campos' : 'No se pudo actualizar el hito', errorText(e), 'err'); if (isProblem(e) && e.status === 409) setReload((n) => n + 1); }
    finally { setBusy(false); }
  };
  const submitDialog = () => {
    if (!dialog) return;
    const { kind, m } = dialog;
    if (kind === 'activate') return run(() => hub.work.milestones.activate(m.id, { reason: reason.trim() || null, version: m.version }), 'Hito activado');
    if (kind === 'skip') return run(() => hub.work.milestones.skip(m.id, { reason: reason.trim(), version: m.version }), 'Hito descartado');
    if (!acta) return;
    return run(async () => { const f = await hub.files.upload(acta, { visibility: 'internal' }); await hub.work.milestones.accept(m.id, { acceptance_file_id: f.id, version: m.version }); }, 'Hito aceptado');
  };
  const needsReason = dialog?.kind === 'skip' || (dialog?.kind === 'activate' && dialog.m.activation !== 'always');
  return <section className="card"><div className="card-h"><h2 className="sec">Hitos del proyecto</h2><span className="sub">Cada hito se factura al aceptarse con su acta.</span></div>
    {!projectId ? <EmptyState title="Hitos no disponibles" text="La propuesta fue aceptada, pero todavía no se puede mostrar el proyecto creado." />
      : res.error ? <div className="card-b"><Note kind="warn" role="alert">No se pudieron cargar los hitos: {errorText(res.error)} <button className="btn sm" onClick={res.reload}>Reintentar</button></Note></div>
      : res.loading && !res.data ? <Skeleton variant="table" rows={3} />
      : !res.data?.data.length ? <EmptyState title="Sin hitos" text="El proyecto aún no tiene hitos." />
      : <div className="tw"><table className="t"><thead><tr><th>Hito</th><th>Se activa</th><th>Estado</th><th className="r">Monto</th><th>Facturación</th><th /></tr></thead><tbody>
        {res.data.data.map((m) => <tr key={m.id}>
          <td><b>{m.name}</b>{m.skipped_reason ? <div className="sub">Descartado: {m.skipped_reason}</div> : null}{m.activation_reason ? <div className="sub">Motivo: {m.activation_reason}</div> : null}</td>
          <td>{PHASE_ACTIVATION_LABELS[m.activation]}</td>
          <td><Chip kind={MILESTONE_CHIP[m.status]}>{MILESTONE_STATUS_LABELS[m.status]}</Chip></td>
          <td className="r nw">{m.amount ? moneyMinor(m.amount.amount_minor, m.amount.currency ?? currency) : '—'}</td>
          <td>{m.invoice_id ? <Chip kind="ok">Facturado</Chip> : m.status === 'accepted' ? <Chip kind="warn">Por facturar</Chip> : <span className="sub">Se factura al aceptar</span>}{m.support_until ? <div className="sub">Soporte hasta {fDate(m.support_until)}</div> : null}</td>
          <td className="r nw">{canUpdate || canAccept ? <>
            {m.status === 'pending' && canUpdate ? <button className="btn sm" disabled={busy} onClick={() => setDialog({ kind: 'activate', m })}>Activar</button> : null}
            {m.status === 'active' && canUpdate ? <button className="btn sm" disabled={busy} onClick={() => void run(() => hub.work.milestones.deliver(m.id, { version: m.version }), 'Hito entregado')}>Entregar</button> : null}
            {m.status === 'delivered' && canAccept ? <button className="btn sm success" disabled={busy} onClick={() => setDialog({ kind: 'accept', m })}>Aceptar con acta</button> : null}
            {(m.status === 'pending' || m.status === 'active') && canUpdate ? <button className="btn sm" disabled={busy} onClick={() => setDialog({ kind: 'skip', m })}>Descartar</button> : null}</> : null}</td></tr>)}
      </tbody></table></div>}
    {dialog ? <Modal open onClose={close} title={dialog.kind === 'activate' ? 'Activar hito' : dialog.kind === 'skip' ? 'Descartar hito' : 'Aceptar hito con acta'} sub={dialog.m.name}
      footer={<><button className="btn" onClick={close}>Cancelar</button><button className="btn primary" disabled={busy || (dialog.kind === 'skip' && !reason.trim()) || (dialog.kind === 'activate' && needsReason && !reason.trim()) || (dialog.kind === 'accept' && !acta)} onClick={() => void submitDialog()}>{busy ? 'Guardando…' : 'Confirmar'}</button></>}>
      {needsReason ? <label className="field full">{dialog.kind === 'skip' ? 'Motivo del descarte' : 'Motivo de la activación'}<textarea className="input" rows={3} value={reason} onChange={(e) => setReason(e.target.value)} /></label> : null}
      {dialog.kind === 'accept' ? <label className="field full">Acta firmada por el cliente<input className="input" type="file" onChange={(e) => setActa(e.target.files?.[0] ?? null)} /></label> : null}
    </Modal> : null}
  </section>;
}

interface PhaseDraft { name: string; summary: string; min_weeks: string; max_weeks: string; hours: string; amount: string; activation: PhaseActivation; trigger_description: string; items: { component: string; activities: string; hours: string }[] }
interface ScenarioDraft { name: string; mechanism: string; amount: string; est_min: string; est_max: string; period: ScenarioPeriod | ''; note: string; is_recommended: boolean }
const emptyPhase = (): PhaseDraft => ({ name: '', summary: '', min_weeks: '', max_weeks: '', hours: '', amount: '', activation: 'always', trigger_description: '', items: [] });
const emptyScenario = (): ScenarioDraft => ({ name: '', mechanism: '', amount: '', est_min: '', est_max: '', period: '', note: '', is_recommended: false });

function ProjectForm({ quote, onClose, onSaved }: { quote?: ProjectQuote; onClose: () => void; onSaved: (q: ProjectQuote) => void }) {
  const { toast } = useApp();
  const { brands } = useLookups();
  const v = quote?.current_version_data;
  const [leads, setLeads] = useState<Lead[]>([]);
  const [library, setLibrary] = useState<ProposalClause[]>([]);
  const [brand, setBrand] = useState(quote?.brand_id ?? '');
  const [partyType, setPartyType] = useState(quote?.customer_id ? 'customer' : 'lead');
  const [party, setParty] = useState(quote?.customer_id ?? quote?.lead_id ?? '');
  const [currency, setCurrency] = useState<Currency>(quote?.currency ?? 'PEN');
  const [validUntil, setValidUntil] = useState(quote?.valid_until ?? '');
  const [projectName, setProjectName] = useState(v?.project_name ?? '');
  const [modality, setModality] = useState(v?.modality ?? '');
  const [serviceLabel, setServiceLabel] = useState(v?.service_label ?? '');
  const [supportDays, setSupportDays] = useState(v?.support_days_per_phase != null ? String(v.support_days_per_phase) : '');
  const [supportMonths, setSupportMonths] = useState(v?.golive_support_months != null ? String(v.golive_support_months) : '');
  const [changeNote, setChangeNote] = useState('');
  const [phases, setPhases] = useState<PhaseDraft[]>(v?.phases.map((p) => ({ name: p.name, summary: p.summary ?? '', min_weeks: p.min_weeks != null ? String(p.min_weeks) : '', max_weeks: p.max_weeks != null ? String(p.max_weeks) : '', hours: p.hours ?? '', amount: fromMinor(p.amount_minor), activation: p.activation, trigger_description: p.trigger_description ?? '', items: p.items.map((i) => ({ component: i.component, activities: i.activities, hours: i.hours ?? '' })) })) ?? [emptyPhase()]);
  const [scenarios, setScenarios] = useState<ScenarioDraft[]>(v?.scenarios.map((s) => ({ name: s.name, mechanism: s.mechanism ?? '', amount: fromMinor(s.service_amount.amount_minor), est_min: fromMinor(s.provider_estimate_min?.amount_minor), est_max: fromMinor(s.provider_estimate_max?.amount_minor), period: s.provider_period ?? '', note: s.note ?? '', is_recommended: s.is_recommended })) ?? []);
  const [clauses, setClauses] = useState<QuoteClauseInput[]>(v?.clauses.map((c) => ({ kind: c.kind, body: c.body, proposal_clause_id: c.proposal_clause_id })) ?? []);
  const [diagramMode, setDiagramMode] = useState<'keep' | 'architecture' | 'upload'>('keep');
  const [diagramFile, setDiagramFile] = useState<File | null>(null);
  const [pick, setPick] = useState('');
  const [busy, setBusy] = useState(false);
  const [message, setMessage] = useState('');
  useEffect(() => { hub.sales.leads.list({ size: 100, sort: '-created_at' }).then((page) => setLeads(page.data)).catch(() => undefined); }, []);
  useEffect(() => { hub.sales.proposalClauses.list({ size: 100, filter: { is_active: true } }).then((page) => setLibrary(page.data)).catch(() => undefined); }, []);
  const total = phases.reduce((sum, p) => sum + toMinor(p.amount), 0);
  const setPhase = (i: number, patch: Partial<PhaseDraft>) => setPhases((prev) => prev.map((p, k) => (k === i ? { ...p, ...patch } : p)));
  const setScenario = (i: number, patch: Partial<ScenarioDraft>) => setScenarios((prev) => prev.map((s, k) => (k === i ? { ...s, ...patch } : s)));
  const setClause = (i: number, patch: Partial<QuoteClauseInput>) => setClauses((prev) => prev.map((c, k) => (k === i ? { ...c, ...patch } : c)));

  const submit = async (event: FormEvent) => {
    event.preventDefault(); setMessage('');
    if (!brand || !party || !projectName.trim() || !phases.length || phases.some((p) => !p.name.trim() || (p.activation === 'on_trigger' && !p.trigger_description.trim()) || p.items.some((i) => !i.component.trim() || !i.activities.trim()))
      || scenarios.some((s) => !s.name.trim()) || clauses.some((c) => !c.body.trim())) { setMessage('Revise los campos: marca, cliente, nombre del proyecto y el nombre de cada fase, escenario y condición.'); return; }
    if (diagramMode === 'upload' && !diagramFile) { setMessage('Elija el archivo del plano.'); return; }
    const phasesIn: QuotePhaseInput[] = phases.map((p) => ({ name: p.name.trim(), summary: p.summary.trim() || null, min_weeks: numOrNull(p.min_weeks), max_weeks: numOrNull(p.max_weeks), hours: numOrNull(p.hours), amount_minor: toMinor(p.amount), activation: p.activation, trigger_description: p.activation === 'on_trigger' ? p.trigger_description.trim() : null, items: p.items.map((i) => ({ component: i.component.trim(), activities: i.activities.trim(), hours: numOrNull(i.hours) })) }));
    const scenariosIn: QuoteScenarioInput[] = scenarios.map((s, idx) => {
      const hasEst = s.est_min.trim() !== '' && s.est_max.trim() !== '';
      return { name: s.name.trim(), mechanism: s.mechanism.trim() || null, service_amount: { amount_minor: toMinor(s.amount), currency }, provider_estimate_min: hasEst ? { amount_minor: toMinor(s.est_min), currency } : null, provider_estimate_max: hasEst ? { amount_minor: toMinor(s.est_max), currency } : null, provider_period: hasEst && s.period ? s.period : null, note: s.note.trim() || null, is_recommended: s.is_recommended, sort_order: idx };
    });
    const input: ProjectQuoteInput = {
      brand_id: brand, currency, valid_until: validUntil || null, project_name: projectName.trim(), modality: modality.trim() || null, service_label: serviceLabel.trim() || null,
      ...(partyType === 'customer' ? { customer_id: party, lead_id: null } : { lead_id: party, customer_id: null }),
      phases: phasesIn, scenarios: scenariosIn, clauses: clauses.map((c, idx) => ({ ...c, body: c.body.trim(), sort_order: idx })),
      support_days_per_phase: numOrNull(supportDays), golive_support_months: numOrNull(supportMonths),
    };
    setBusy(true);
    try {
      const saved = quote ? await projectsApi.update(quote.id, quote.version, { ...input, change_note: changeNote || null }) : await projectsApi.create(input);
      if (diagramMode !== 'keep') {
        try {
          if (diagramMode === 'architecture') await projectsApi.setDiagram(saved.id, { source: 'architecture' });
          else { const f = await hub.files.upload(diagramFile!, { visibility: 'internal' }); await projectsApi.setDiagram(saved.id, { source: 'upload', file_id: f.id }); }
        } catch (e) { toast('La propuesta se guardó, pero no se pudo adjuntar el plano', errorText(e), 'warn'); }
      }
      toast(quote ? 'Nueva versión guardada' : 'Propuesta creada', saved.number);
      onSaved(saved);
    } catch (e) { if (isProblem(e) && e.status === 409) setMessage(`${errorText(e)} Recargue la ficha.`); else if (isProblem(e) && e.status === 422) setMessage(`Revise los campos. ${errorText(e)}`); else setMessage(errorText(e)); }
    finally { setBusy(false); }
  };

  return <Modal open wide onClose={onClose} title={quote ? 'Editar borrador' : 'Nueva propuesta de proyecto'} sub="El precio lo define el equipo comercial; el total sale de las fases." bare>
    <form className="modal-b" onSubmit={(e) => void submit(e)}>
      <div className="grid g-2">
        <label className="field">Marca<select className="select" value={brand} onChange={(e) => setBrand(e.target.value)}><option value="">Seleccione…</option>{brands.map((b) => <option key={b.id} value={b.id}>{b.name}</option>)}</select></label>
        <label className="field">Moneda<select className="select" value={currency} onChange={(e) => setCurrency(e.target.value as Currency)}><option value="PEN">PEN · Soles</option><option value="USD">USD · Dólares</option></select></label>
        <label className="field">Tipo de contacto<select className="select" value={partyType} onChange={(e) => { setPartyType(e.target.value); setParty(''); }}><option value="customer">Cliente</option><option value="lead">Prospecto</option></select></label>
        {partyType === 'customer' ? <CustomerSearch value={party} onChange={(id) => setParty(id ?? '')} /> : <label className="field">Prospecto<select className="select" value={party} onChange={(e) => setParty(e.target.value)}><option value="">Seleccione…</option>{leads.map((l) => <option key={l.id} value={l.id}>{l.name}</option>)}</select></label>}
        <label className="field">Nombre del proyecto<input className="input" value={projectName} onChange={(e) => setProjectName(e.target.value)} /></label>
        <label className="field">Modalidad<input className="input" value={modality} onChange={(e) => setModality(e.target.value)} placeholder="Por fases, a precio cerrado…" /></label>
        <label className="field">Tipo de servicio<input className="input" value={serviceLabel} onChange={(e) => setServiceLabel(e.target.value)} placeholder="Tienda en línea, sistema a medida…" /></label>
        <label className="field">Válida hasta<input className="input" type="date" value={validUntil?.slice(0, 10) ?? ''} onChange={(e) => setValidUntil(e.target.value || '')} /></label>
        <label className="field">Días de soporte tras cada fase<input className="input" type="number" min="0" value={supportDays} onChange={(e) => setSupportDays(e.target.value)} /></label>
        <label className="field">Meses de soporte tras la salida a producción<input className="input" type="number" min="0" value={supportMonths} onChange={(e) => setSupportMonths(e.target.value)} /></label>
        {quote ? <label className="field">Nota del cambio<input className="input" value={changeNote} onChange={(e) => setChangeNote(e.target.value)} /></label> : null}
      </div>

      <h3 className="sec" style={{ marginTop: 16 }}>Fases</h3>
      {phases.map((p, i) => <div className="grid g-2 card" style={{ padding: 12, marginBottom: 8 }} key={i}>
        <label className="field">Nombre de la fase<input className="input" value={p.name} onChange={(e) => setPhase(i, { name: e.target.value })} /></label>
        <label className="field">Resumen<input className="input" value={p.summary} onChange={(e) => setPhase(i, { summary: e.target.value })} /></label>
        <label className="field">Semanas (mínimo)<input className="input" type="number" min="0" value={p.min_weeks} onChange={(e) => setPhase(i, { min_weeks: e.target.value })} /></label>
        <label className="field">Semanas (máximo)<input className="input" type="number" min="0" value={p.max_weeks} onChange={(e) => setPhase(i, { max_weeks: e.target.value })} /></label>
        <label className="field">Horas<input className="input" type="number" min="0" step="0.01" value={p.hours} onChange={(e) => setPhase(i, { hours: e.target.value })} /></label>
        <label className="field">Monto ({currency})<input className="input" type="number" min="0" step="0.01" value={p.amount} onChange={(e) => setPhase(i, { amount: e.target.value })} /></label>
        <label className="field">Se activa<select className="select" value={p.activation} onChange={(e) => setPhase(i, { activation: e.target.value as PhaseActivation })}>{ACTIVATIONS.map((a) => <option key={a} value={a}>{PHASE_ACTIVATION_LABELS[a]}</option>)}</select></label>
        {p.activation === 'on_trigger' ? <label className="field">Qué debe ocurrir para activarla<input className="input" value={p.trigger_description} onChange={(e) => setPhase(i, { trigger_description: e.target.value })} /></label> : null}
        <div className="full" style={{ gridColumn: '1 / -1' }}>
          {p.items.map((it, k) => <div className="grid g-2" key={k} style={{ marginBottom: 6 }}>
            <label className="field">Componente<input className="input" value={it.component} onChange={(e) => setPhase(i, { items: p.items.map((x, y) => (y === k ? { ...x, component: e.target.value } : x)) })} /></label>
            <label className="field">Actividades<input className="input" value={it.activities} onChange={(e) => setPhase(i, { items: p.items.map((x, y) => (y === k ? { ...x, activities: e.target.value } : x)) })} /></label>
            <label className="field">Horas<input className="input" type="number" min="0" step="0.01" value={it.hours} onChange={(e) => setPhase(i, { items: p.items.map((x, y) => (y === k ? { ...x, hours: e.target.value } : x)) })} /></label>
            <button className="btn sm" type="button" onClick={() => setPhase(i, { items: p.items.filter((_, y) => y !== k) })}>Quitar componente</button>
          </div>)}
          <button className="btn sm" type="button" onClick={() => setPhase(i, { items: [...p.items, { component: '', activities: '', hours: '' }] })}><Icon name="plus" size="sm" />Agregar componente</button>{' '}
          <button className="btn sm" type="button" disabled={phases.length < 2} onClick={() => setPhases((prev) => prev.filter((_, k) => k !== i))}>Quitar fase</button>
        </div>
      </div>)}
      <button className="btn sm" type="button" onClick={() => setPhases((prev) => [...prev, emptyPhase()])}><Icon name="plus" size="sm" />Agregar fase</button>
      <p className="strong" style={{ marginTop: 8 }}>Total del proyecto: {moneyMinor(total, currency)} <span className="sub">(suma de las fases)</span></p>

      <h3 className="sec" style={{ marginTop: 16 }}>Escenarios</h3>
      <p className="sub">El estimado del proveedor lo factura el proveedor al cliente; no suma al total.</p>
      {scenarios.map((s, i) => <div className="grid g-2 card" style={{ padding: 12, marginBottom: 8 }} key={i}>
        <label className="field">Nombre<input className="input" value={s.name} onChange={(e) => setScenario(i, { name: e.target.value })} /></label>
        <label className="field">Criterio o mecanismo<input className="input" value={s.mechanism} onChange={(e) => setScenario(i, { mechanism: e.target.value })} /></label>
        <label className="field">Monto de nuestro servicio ({currency})<input className="input" type="number" min="0" step="0.01" value={s.amount} onChange={(e) => setScenario(i, { amount: e.target.value })} /></label>
        <label className="field">Estimado del proveedor, mínimo<input className="input" type="number" min="0" step="0.01" value={s.est_min} onChange={(e) => setScenario(i, { est_min: e.target.value })} /></label>
        <label className="field">Estimado del proveedor, máximo<input className="input" type="number" min="0" step="0.01" value={s.est_max} onChange={(e) => setScenario(i, { est_max: e.target.value })} /></label>
        <label className="field">Periodo del estimado<select className="select" value={s.period} onChange={(e) => setScenario(i, { period: e.target.value as ScenarioPeriod | '' })}><option value="">—</option><option value="monthly">Al mes</option><option value="one_time">Pago único</option></select></label>
        <label className="field">Nota<input className="input" value={s.note} onChange={(e) => setScenario(i, { note: e.target.value })} /></label>
        <label className="field"><span>Recomendado</span><input type="checkbox" checked={s.is_recommended} onChange={(e) => setScenarios((prev) => prev.map((x, k) => ({ ...x, is_recommended: k === i ? e.target.checked : e.target.checked ? false : x.is_recommended })))} /></label>
        <button className="btn sm" type="button" onClick={() => setScenarios((prev) => prev.filter((_, k) => k !== i))}>Quitar escenario</button>
      </div>)}
      <button className="btn sm" type="button" onClick={() => setScenarios((prev) => [...prev, emptyScenario()])}><Icon name="plus" size="sm" />Agregar escenario</button>

      <h3 className="sec" style={{ marginTop: 16 }}>Condiciones</h3>
      {clauses.map((c, i) => <div className="grid g-2 card" style={{ padding: 12, marginBottom: 8 }} key={i}>
        <label className="field">Tipo<select className="select" value={c.kind} onChange={(e) => setClause(i, { kind: e.target.value as ClauseKind })}>{KINDS.map((k) => <option key={k} value={k}>{CLAUSE_KIND_LABELS[k]}</option>)}</select></label>
        <label className="field">Texto<textarea className="input" rows={2} value={c.body} onChange={(e) => setClause(i, { body: e.target.value })} /></label>
        <button className="btn sm" type="button" onClick={() => setClauses((prev) => prev.filter((_, k) => k !== i))}>Quitar condición</button>
      </div>)}
      <div style={{ display: 'flex', gap: 8, flexWrap: 'wrap', alignItems: 'end' }}>
        <button className="btn sm" type="button" onClick={() => setClauses((prev) => [...prev, { kind: 'includes', body: '' }])}><Icon name="plus" size="sm" />Agregar condición</button>
        {library.length ? <><label className="field" style={{ margin: 0 }}>Insertar de la biblioteca<select className="select" value={pick} onChange={(e) => setPick(e.target.value)}><option value="">Seleccione…</option>{library.map((l) => <option key={l.id} value={l.id}>{CLAUSE_KIND_LABELS[l.kind]}: {l.title ?? l.body.slice(0, 50)}</option>)}</select></label>
          <button className="btn sm" type="button" disabled={!pick} onClick={() => { const l = library.find((x) => x.id === pick); if (l) setClauses((prev) => [...prev, { kind: l.kind, body: l.body, proposal_clause_id: l.id }]); setPick(''); }}>Insertar</button></> : null}
      </div>

      <h3 className="sec" style={{ marginTop: 16 }}>Plano</h3>
      <div className="grid g-2">
        <label className="field">Plano de la propuesta<select className="select" value={diagramMode} onChange={(e) => setDiagramMode(e.target.value as typeof diagramMode)}><option value="keep">{v?.diagram_file_id ? 'Conservar el plano actual' : 'Sin plano'}</option><option value="architecture">Generarlo desde la arquitectura del cliente</option><option value="upload">Subir un archivo</option></select></label>
        {diagramMode === 'upload' ? <label className="field">Archivo<input className="input" type="file" accept="image/*,application/pdf" onChange={(e) => setDiagramFile(e.target.files?.[0] ?? null)} /></label> : null}
      </div>

      <div className="err" role="alert">{message}</div>
      <div className="modal-f"><button type="button" className="btn" onClick={onClose}>Cancelar</button><button type="submit" className="btn primary" disabled={busy}>{busy ? 'Guardando…' : quote ? 'Guardar nueva versión' : 'Crear propuesta'}</button></div>
    </form>
  </Modal>;
}
