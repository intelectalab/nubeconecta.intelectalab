/**
 * Vista «reportes» (#reportes) — Finanzas: costos por periodo, su reparto entre
 * servicios y la rentabilidad por servicio (ingreso recurrente, costo asignado y
 * margen). Conectada al backend (módulo Finance). El ingreso es la suma de las
 * suscripciones activas del mes normalizadas a su equivalente mensual; el margen
 * solo se calcula cuando ingreso y costo comparten moneda (sin tipo de cambio).
 */
import { useMemo, useState, type FormEvent } from 'react';
import {
  isProblem, type Cost, type CostAllocation, type CostAllocationInput, type CostInput, type CostKind, type ProfitabilityDimension, type ProfitabilityRow,
} from '@hub/api';
import { useApp } from '../../app/context';
import type { ViewProps } from '../../app/routes';
import { DataTable, type Column } from '../../components/DataTable';
import { Icon } from '../../components/Icon';
import { Modal } from '../../components/Modal';
import { EmptyState, Note, PageHead, SearchBox, Select, Skeleton, StatLine, Tabs, Toolbar, type TabDef } from '../../components/ui';
import { errorText, fDate, moneyMinor, useCan, useLoad } from './clientes/shared';
import { hub } from '../../auth/client';
import { useTranslation } from 'react-i18next';
import i18n from '../../i18n';

// Textos propios de la vista, co-ubicados en su espacio de nombres.
const NS = 'reportes-view';
i18n.addResourceBundle('es', NS, {
  tabCosts: 'Costos',
  tabProfit: 'Rentabilidad',
  kind_provider_recurring: 'Proveedor (recurrente)',
  kind_provider_one_time: 'Proveedor (único)',
  kind_license: 'Licencia',
  kind_payment_fee: 'Comisión de pago',
  kind_other: 'Otro',
  title: 'Finanzas',
  sub: 'Costos por periodo, su reparto entre servicios y la rentabilidad.',
  sections: 'Secciones de finanzas',
  deleteCostTitle: 'Eliminar costo',
  deleteCostBody: '¿Eliminar este costo de {{amount}}?',
  delete: 'Eliminar',
  costDeleted: 'Costo eliminado',
  deleteFailed: 'No se pudo eliminar',
  period: 'Periodo',
  type: 'Tipo',
  description: 'Descripción',
  amount: 'Monto',
  allocation: 'Reparto',
  edit: 'Editar',
  loading: 'Cargando…',
  onPage: '{{n}} en esta página',
  searchCosts: 'Buscar costos',
  searchPh: 'Buscar descripción…',
  allTypes: 'Todos los tipos',
  newCost: 'Nuevo costo',
  loadFailed: 'No se pudo cargar: {{error}}',
  retry: 'Reintentar',
  noCosts: 'Sin costos',
  noCostsText: 'No hay costos que coincidan con los filtros.',
  costsCaption: 'Costos',
  previous: 'Anterior',
  next: 'Siguiente',
  costUpdated: 'Costo actualizado',
  costCreated: 'Costo creado',
  conflict: '{{error}} Recargue.',
  editCost: 'Editar costo',
  typeReq: 'Tipo*',
  periodReq: 'Periodo*',
  amountReq: 'Monto (céntimos)*',
  currencyReq: 'Moneda*',
  resourceOpt: 'Recurso (opcional)',
  noResource: '— Sin recurso —',
  cancel: 'Cancelar',
  save: 'Guardar',
  removeAllocTitle: 'Quitar asignación',
  removeAllocBody: '¿Quitar esta asignación?',
  remove: 'Quitar',
  allocDeleted: 'Asignación eliminada',
  failed: 'No se pudo',
  service: 'Servicio',
  allocTitle: 'Reparto del costo · {{amount}}',
  allocated: 'Asignado',
  available: 'Disponible',
  noAllocs: 'Sin asignaciones',
  noAllocsText: 'Este costo aún no se reparte entre servicios.',
  allocsCaption: 'Asignaciones',
  addAlloc: 'Agregar asignación',
  close: 'Cerrar',
  serviceReq: 'Servicio*',
  chooseService: '— Elegir servicio —',
  add: 'Agregar',
  customer: 'Cliente',
  revenueMonthly: 'Ingreso (mensual)',
  allocatedCost: 'Costo asignado',
  margin: 'Margen',
  marginPct: 'Margen %',
  customersCount: '{{n}} clientes',
  servicesCount: '{{n}} servicios',
  choosePeriod: 'Elija un periodo',
  groupBy: 'Agrupar por',
  byService: 'Por servicio',
  byCustomer: 'Por cliente',
  profitNote: 'Ingreso = suscripciones activas del mes normalizadas a su equivalente mensual. El margen solo se calcula cuando ingreso y costo están en la misma moneda (sin tipo de cambio). Por cliente, el costo se atribuye al cliente del servicio al que se asignó.',
  choosePeriodText: 'Seleccione un mes para ver el ingreso, costo y margen.',
  noData: 'Sin datos',
  noDataText: 'No hay ingreso ni costo asignado en este periodo.',
  monthRevenue: 'Ingreso del mes',
  profitByCustomer: 'Rentabilidad por cliente',
  profitByService: 'Rentabilidad por servicio',
});
i18n.addResourceBundle('en', NS, {
  tabCosts: 'Costs',
  tabProfit: 'Profitability',
  kind_provider_recurring: 'Provider (recurring)',
  kind_provider_one_time: 'Provider (one-time)',
  kind_license: 'License',
  kind_payment_fee: 'Payment fee',
  kind_other: 'Other',
  title: 'Finance',
  sub: 'Costs by period, their allocation across services, and profitability.',
  sections: 'Finance sections',
  deleteCostTitle: 'Delete cost',
  deleteCostBody: 'Delete this cost of {{amount}}?',
  delete: 'Delete',
  costDeleted: 'Cost deleted',
  deleteFailed: 'Could not delete',
  period: 'Period',
  type: 'Type',
  description: 'Description',
  amount: 'Amount',
  allocation: 'Allocation',
  edit: 'Edit',
  loading: 'Loading…',
  onPage: '{{n}} on this page',
  searchCosts: 'Search costs',
  searchPh: 'Search description…',
  allTypes: 'All types',
  newCost: 'New cost',
  loadFailed: 'Could not load: {{error}}',
  retry: 'Retry',
  noCosts: 'No costs',
  noCostsText: 'No costs match the filters.',
  costsCaption: 'Costs',
  previous: 'Previous',
  next: 'Next',
  costUpdated: 'Cost updated',
  costCreated: 'Cost created',
  conflict: '{{error}} Please reload.',
  editCost: 'Edit cost',
  typeReq: 'Type*',
  periodReq: 'Period*',
  amountReq: 'Amount (cents)*',
  currencyReq: 'Currency*',
  resourceOpt: 'Resource (optional)',
  noResource: '— No resource —',
  cancel: 'Cancel',
  save: 'Save',
  removeAllocTitle: 'Remove allocation',
  removeAllocBody: 'Remove this allocation?',
  remove: 'Remove',
  allocDeleted: 'Allocation removed',
  failed: 'Could not complete',
  service: 'Service',
  allocTitle: 'Cost allocation · {{amount}}',
  allocated: 'Allocated',
  available: 'Available',
  noAllocs: 'No allocations',
  noAllocsText: 'This cost has not been allocated to services yet.',
  allocsCaption: 'Allocations',
  addAlloc: 'Add allocation',
  close: 'Close',
  serviceReq: 'Service*',
  chooseService: '— Choose a service —',
  add: 'Add',
  customer: 'Customer',
  revenueMonthly: 'Revenue (monthly)',
  allocatedCost: 'Allocated cost',
  margin: 'Margin',
  marginPct: 'Margin %',
  customersCount: '{{n}} customers',
  servicesCount: '{{n}} services',
  choosePeriod: 'Choose a period',
  groupBy: 'Group by',
  byService: 'By service',
  byCustomer: 'By customer',
  profitNote: 'Revenue = active subscriptions for the month normalized to their monthly equivalent. Margin is only calculated when revenue and cost are in the same currency (no exchange rate). By customer, cost is attributed to the customer of the service it was allocated to.',
  choosePeriodText: 'Select a month to see revenue, cost and margin.',
  noData: 'No data',
  noDataText: 'There is no revenue or allocated cost in this period.',
  monthRevenue: 'Revenue for the month',
  profitByCustomer: 'Profitability by customer',
  profitByService: 'Profitability by service',
});

const financeApi = hub.finance;
type Tab = 'costos' | 'rentabilidad';
const TAB_IDS: Tab[] = ['costos', 'rentabilidad'];
const KINDS: CostKind[] = ['provider_recurring', 'provider_one_time', 'license', 'payment_fee', 'other'];
const PER = 25;
const money = (minor: number, cur: string) => moneyMinor(minor, cur);
const firstOfMonth = (ym: string) => (ym ? `${ym}-01` : '');

export default function ReportesView({ param }: ViewProps) {
  const { t } = useTranslation(NS);
  const tabs: TabDef<Tab>[] = [{ id: 'costos', label: t('tabCosts') }, { id: 'rentabilidad', label: t('tabProfit') }];
  const initial = (TAB_IDS.some((id) => id === param) ? param : 'costos') as Tab;
  const [tab, setTab] = useState<Tab>(initial);
  return (
    <>
      <PageHead crumbs={[[t('title'), 'reportes'], [t('title')]]} title={t('title')} sub={t('sub')} />
      <section className="card">
        <Tabs<Tab> label={t('sections')} value={tab} onChange={setTab} tabs={tabs} />
        {tab === 'costos' ? <Costs /> : <Profitability />}
      </section>
    </>
  );
}

/* ===================== Costos ===================== */
function Costs() {
  const { t } = useTranslation(NS);
  const can = useCan();
  const { toast, dialogs } = useApp();
  const [kind, setKind] = useState('');
  const [period, setPeriod] = useState('');
  const [q, setQ] = useState('');
  const [cursor, setCursor] = useState<string | null>(null);
  const [reload, setReload] = useState(0);
  const [form, setForm] = useState<Cost | 'new' | null>(null);
  const [detail, setDetail] = useState<Cost | null>(null);
  const filter = useMemo(() => ({ kind: (kind || undefined) as CostKind | undefined, period_month: period ? firstOfMonth(period) : undefined }), [kind, period]);
  const res = useLoad(() => financeApi.listCosts({ filter, q: q || undefined, cursor, size: PER, sort: '-period_month' }), [filter, q, cursor, reload]);
  const refresh = () => setReload((x) => x + 1);
  const rows = res.data?.data ?? [];
  const meta = res.data?.meta;
  const del = (c: Cost) => dialogs.confirm({ title: t('deleteCostTitle'), body: <p>{t('deleteCostBody', { amount: money(c.amount_minor, c.cost_currency) })}</p>, okLabel: t('delete'), onOk: async () => { try { await financeApi.removeCost(c.id, c.version); toast(t('costDeleted')); refresh(); } catch (e) { toast(t('deleteFailed'), errorText(e), 'err'); } } });
  const cols: Column<Cost>[] = [
    { key: 'period', header: t('period'), className: 'nw', render: (c) => fDate(c.period_month) },
    { key: 'kind', header: t('type'), render: (c) => t(`kind_${c.kind}`, { defaultValue: c.kind }) },
    { key: 'desc', header: t('description'), className: 'strong', render: (c) => c.description || '—' },
    { key: 'amount', header: t('amount'), align: 'r', render: (c) => money(c.amount_minor, c.cost_currency) },
    { key: 'method', header: t('allocation'), render: (c) => c.allocation_method },
    { key: 'actions', header: '', align: 'r', render: (c) => <div style={{ display: 'flex', gap: 5, justifyContent: 'flex-end' }}><button className="btn sm" onClick={() => setDetail(c)}>{t('allocation')}</button>{can('finance.cost.update') ? <button className="btn sm" onClick={() => setForm(c)}>{t('edit')}</button> : null}{can('finance.cost.delete') ? <button className="btn sm danger" onClick={() => del(c)}>{t('delete')}</button> : null}</div> },
  ];
  return (
    <>
      <Toolbar count={res.loading ? t('loading') : t('onPage', { n: `${rows.length}${meta?.has_more ? '+' : ''}` })}>
        <SearchBox label={t('searchCosts')} placeholder={t('searchPh')} value={q} onChange={(v) => { setQ(v); setCursor(null); }} />
        <Select label={t('type')} value={kind} onChange={(v) => { setKind(v); setCursor(null); }} options={[['', t('allTypes')], ...KINDS.map((k) => [k, t(`kind_${k}`)] as [string, string])]} />
        <label className="sub" style={{ display: 'inline-flex', gap: 6, alignItems: 'center' }}>
          {t('period')}
          <input className="input" type="month" aria-label={t('period')} value={period} onChange={(e) => { setPeriod(e.target.value); setCursor(null); }} />
        </label>
        {can('finance.cost.create') ? <button className="btn primary" onClick={() => setForm('new')}><Icon name="plus" size="sm" /> {t('newCost')}</button> : null}
      </Toolbar>
      {res.error ? <div className="card-b"><Note kind="warn">{t('loadFailed', { error: errorText(res.error) })} <button className="btn sm" onClick={res.reload}>{t('retry')}</button></Note></div>
        : res.loading && !res.data ? <Skeleton variant="table" rows={5} />
          : !rows.length ? <EmptyState title={t('noCosts')} text={t('noCostsText')} />
            : <><DataTable columns={cols} rows={rows} rowKey={(c) => c.id} caption={t('costsCaption')} /><div className="card-b" style={{ display: 'flex', justifyContent: 'flex-end', gap: 8 }}><button className="btn sm" disabled={res.loading || !meta?.prev_cursor} onClick={() => setCursor(meta?.prev_cursor ?? null)}>{t('previous')}</button><button className="btn sm" disabled={res.loading || !meta?.next_cursor} onClick={() => setCursor(meta?.next_cursor ?? null)}>{t('next')}</button></div></>}
      {form ? <CostForm cost={form === 'new' ? undefined : form} onClose={() => setForm(null)} onSaved={() => { setForm(null); refresh(); }} /> : null}
      {detail ? <AllocationsModal cost={detail} onClose={() => setDetail(null)} /> : null}
    </>
  );
}

function CostForm({ cost, onClose, onSaved }: { cost?: Cost; onClose: () => void; onSaved: () => void }) {
  const { t } = useTranslation(NS);
  const { toast } = useApp();
  const [kind, setKind] = useState<CostKind>(cost?.kind ?? 'provider_recurring');
  const [period, setPeriod] = useState(cost?.period_month?.slice(0, 7) ?? '');
  const [amount, setAmount] = useState(cost ? String(cost.amount_minor) : '');
  const [currency, setCurrency] = useState(cost?.cost_currency ?? 'USD');
  const [description, setDescription] = useState(cost?.description ?? '');
  const [resourceId, setResourceId] = useState(cost?.resource_id ?? '');
  const resources = useLoad(() => hub.inventory.resources.list({ size: 200 }), []);
  const [msg, setMsg] = useState('');
  const [busy, setBusy] = useState(false);
  const submit = async (e: FormEvent) => {
    e.preventDefault(); setBusy(true);
    const input: CostInput = { kind, period_month: firstOfMonth(period), amount_minor: Number(amount), cost_currency: currency.trim().toUpperCase(), description: description.trim() || null, resource_id: resourceId.trim() || null };
    try { if (cost) await financeApi.updateCost(cost.id, cost.version, input); else await financeApi.createCost(input); toast(cost ? t('costUpdated') : t('costCreated')); onSaved(); }
    catch (err) { setMsg(isProblem(err) && err.status === 409 ? t('conflict', { error: errorText(err) }) : errorText(err)); } finally { setBusy(false); }
  };
  return (
    <Modal open wide bare onClose={onClose} title={cost ? t('editCost') : t('newCost')}>
      <form className="modal-b" onSubmit={(e) => void submit(e)}>
        <div className="form-grid">
          <label className="field">{t('typeReq')}<select className="select" value={kind} onChange={(e) => setKind(e.target.value as CostKind)}>{KINDS.map((k) => <option key={k} value={k}>{t(`kind_${k}`)}</option>)}</select></label>
          <label className="field">{t('periodReq')}<input required className="input" type="month" value={period} onChange={(e) => setPeriod(e.target.value)} /></label>
          <label className="field">{t('amountReq')}<input required className="input" type="number" min={0} value={amount} onChange={(e) => setAmount(e.target.value)} /></label>
          <label className="field">{t('currencyReq')}<input required className="input" maxLength={3} value={currency} onChange={(e) => setCurrency(e.target.value)} /></label>
          <label className="field full">{t('description')}<input className="input" value={description} onChange={(e) => setDescription(e.target.value)} /></label>
          <label className="field full">{t('resourceOpt')}<select className="select" value={resourceId} onChange={(e) => setResourceId(e.target.value)}><option value="">{t('noResource')}</option>{(resources.data?.data ?? []).map((r) => <option key={r.id} value={r.id}>{r.name}</option>)}</select></label>
        </div>
        <div className="err" role="alert">{msg}</div>
        <div className="modal-f"><button type="button" className="btn" onClick={onClose}>{t('cancel')}</button><button className="btn primary" disabled={busy}>{t('save')}</button></div>
      </form>
    </Modal>
  );
}

/** Modal de reparto: muestra las asignaciones del costo y permite agregar/eliminar. */
function AllocationsModal({ cost, onClose }: { cost: Cost; onClose: () => void }) {
  const { t } = useTranslation(NS);
  const can = useCan();
  const { toast, dialogs } = useApp();
  const [reload, setReload] = useState(0);
  const [adding, setAdding] = useState(false);
  const res = useLoad(() => financeApi.getCost(cost.id), [cost.id, reload]);
  const refresh = () => setReload((x) => x + 1);
  const allocations = res.data?.allocations ?? [];
  const allocated = allocations.reduce((a, x) => a + x.amount_minor, 0);
  const remaining = cost.amount_minor - allocated;
  const del = (al: CostAllocation) => dialogs.confirm({ title: t('removeAllocTitle'), body: <p>{t('removeAllocBody')}</p>, okLabel: t('remove'), onOk: async () => { try { await financeApi.removeAllocation(al.id, al.version); toast(t('allocDeleted')); refresh(); } catch (e) { toast(t('failed'), errorText(e), 'err'); } } });
  const cols: Column<CostAllocation>[] = [
    { key: 'service', header: t('service'), className: 'strong', render: (a) => a.service?.name ?? a.service_id },
    { key: 'amount', header: t('amount'), align: 'r', render: (a) => money(a.amount_minor, a.cost_currency) },
    { key: 'pct', header: '%', align: 'r', render: (a) => (a.share_percent != null ? `${Number(a.share_percent)}%` : '—') },
    { key: 'actions', header: '', align: 'r', render: (a) => (can('finance.cost.delete') ? <button className="btn sm danger" onClick={() => del(a)}>{t('remove')}</button> : null) },
  ];
  return (
    <Modal open wide bare onClose={onClose} title={t('allocTitle', { amount: money(cost.amount_minor, cost.cost_currency) })}>
      <div className="modal-b">
        <StatLine style={{ marginBottom: 12 }} items={[{ label: t('allocated'), value: money(allocated, cost.cost_currency) }, { label: t('available'), value: money(remaining, cost.cost_currency) }]} />
        {res.loading && !res.data ? <Skeleton variant="table" rows={3} />
          : !allocations.length ? <EmptyState title={t('noAllocs')} text={t('noAllocsText')} />
            : <DataTable columns={cols} rows={allocations} rowKey={(a) => a.id} caption={t('allocsCaption')} />}
        {can('finance.cost_allocation.create') && !adding ? <div style={{ marginTop: 12 }}><button className="btn" onClick={() => setAdding(true)}><Icon name="plus" size="sm" /> {t('addAlloc')}</button></div> : null}
        {adding ? <AllocationForm cost={cost} remaining={remaining} onClose={() => setAdding(false)} onSaved={() => { setAdding(false); refresh(); }} /> : null}
      </div>
      <div className="modal-f"><button type="button" className="btn primary" onClick={onClose}>{t('close')}</button></div>
    </Modal>
  );
}

function AllocationForm({ cost, remaining, onClose, onSaved }: { cost: Cost; remaining: number; onClose: () => void; onSaved: () => void }) {
  const { t } = useTranslation(NS);
  const [serviceId, setServiceId] = useState('');
  const services = useLoad(() => hub.services.list({ size: 200 }), []);
  const [amount, setAmount] = useState(remaining > 0 ? String(remaining) : '');
  const [msg, setMsg] = useState('');
  const [busy, setBusy] = useState(false);
  const submit = async (e: FormEvent) => {
    e.preventDefault(); setBusy(true);
    const input: CostAllocationInput = { cost_id: cost.id, service_id: serviceId.trim(), amount_minor: Number(amount), cost_currency: cost.cost_currency };
    try { await financeApi.createAllocation(input); onSaved(); }
    catch (err) { setMsg(errorText(err)); } finally { setBusy(false); }
  };
  return (
    <form className="form-grid" onSubmit={(e) => void submit(e)} style={{ marginTop: 12, borderTop: '1px solid var(--line)', paddingTop: 12 }}>
      <label className="field full">{t('serviceReq')}<select required className="select" value={serviceId} onChange={(e) => setServiceId(e.target.value)}><option value="">{t('chooseService')}</option>{(services.data?.data ?? []).map((s) => <option key={s.id} value={s.id}>{s.label} ({s.code})</option>)}</select></label>
      <label className="field">{t('amountReq')}<input required className="input" type="number" min={0} value={amount} onChange={(e) => setAmount(e.target.value)} /></label>
      <div className="err" role="alert" style={{ gridColumn: '1 / -1' }}>{msg}</div>
      <div style={{ gridColumn: '1 / -1', display: 'flex', gap: 8, justifyContent: 'flex-end' }}><button type="button" className="btn" onClick={onClose}>{t('cancel')}</button><button className="btn primary" disabled={busy}>{t('add')}</button></div>
    </form>
  );
}

/* ===================== Rentabilidad ===================== */
function Profitability() {
  const { t } = useTranslation(NS);
  const now = new Date();
  const [period, setPeriod] = useState(`${now.getFullYear()}-${String(now.getMonth() + 1).padStart(2, '0')}`);
  const [dimension, setDimension] = useState<ProfitabilityDimension>('service');
  const res = useLoad(() => (period ? financeApi.profitability(firstOfMonth(period), dimension) : Promise.resolve({ data: [], totals: [] })), [period, dimension]);
  const rows = res.data?.data ?? [];
  const totals = res.data?.totals ?? [];
  const byCustomer = dimension === 'customer';
  const dimName = (r: ProfitabilityRow) => (byCustomer ? r.customer_name ?? r.customer_id : r.service_name ?? r.service_id) ?? '—';
  const rowKey = (r: ProfitabilityRow) => `${(byCustomer ? r.customer_id : r.service_id) ?? ''}${r.currency}`;
  const marginStyle = (v: number) => ({ color: v > 0 ? 'var(--ok-text, var(--ok))' : v < 0 ? 'var(--danger-text)' : 'var(--muted)', fontWeight: 700 });
  const cols: Column<ProfitabilityRow>[] = [
    { key: 'dim', header: byCustomer ? t('customer') : t('service'), className: 'strong', render: (r) => dimName(r) },
    { key: 'revenue', header: t('revenueMonthly'), align: 'r', className: 'num', render: (r) => money(r.revenue_minor, r.currency) },
    { key: 'cost', header: t('allocatedCost'), align: 'r', className: 'num', render: (r) => money(r.allocated_cost_minor, r.currency) },
    { key: 'margin', header: t('margin'), align: 'r', className: 'num', render: (r) => <span style={marginStyle(r.margin_minor)}>{money(r.margin_minor, r.currency)}</span> },
    { key: 'pct', header: t('marginPct'), align: 'r', className: 'num', render: (r) => (r.margin_pct === null ? <span className="sub">—</span> : <span style={marginStyle(r.margin_minor)}>{r.margin_pct} %</span>) },
  ];
  return (
    <>
      <Toolbar count={period ? (res.loading ? t('loading') : t(byCustomer ? 'customersCount' : 'servicesCount', { n: rows.length })) : t('choosePeriod')}>
        <Select
          label={t('groupBy')}
          value={dimension}
          onChange={(v) => setDimension(v as ProfitabilityDimension)}
          options={[['service', t('byService')], ['customer', t('byCustomer')]]}
        />
        <label className="sub" style={{ display: 'inline-flex', gap: 6, alignItems: 'center' }}>
          {t('period')}
          <input className="input" type="month" aria-label={t('period')} value={period} onChange={(e) => setPeriod(e.target.value)} />
        </label>
      </Toolbar>
      <div className="card-b"><Note icon="info">{t('profitNote')}</Note></div>
      {!period ? <EmptyState title={t('choosePeriod')} text={t('choosePeriodText')} />
        : res.error ? <div className="card-b"><Note kind="warn">{t('loadFailed', { error: errorText(res.error) })} <button className="btn sm" onClick={res.reload}>{t('retry')}</button></Note></div>
          : res.loading && !res.data ? <Skeleton variant="table" rows={4} />
            : !rows.length ? <EmptyState title={t('noData')} text={t('noDataText')} />
              : <>
                <StatLine items={totals.flatMap((tot) => {
                  const suf = totals.length > 1 ? ` · ${tot.currency}` : '';
                  return [
                    { label: `${t('monthRevenue')}${suf}`, value: money(tot.revenue_minor, tot.currency) },
                    { label: `${t('allocatedCost')}${suf}`, value: money(tot.allocated_cost_minor, tot.currency) },
                    { label: `${t('margin')}${suf}`, value: money(tot.margin_minor, tot.currency), tone: tot.margin_minor >= 0 ? '' : 'danger' },
                    { label: `${t('marginPct')}${suf}`, value: tot.margin_pct === null ? '—' : `${tot.margin_pct} %`, tone: tot.margin_minor >= 0 ? '' : 'danger' },
                  ];
                })} />
                <DataTable columns={cols} rows={rows} rowKey={rowKey} caption={byCustomer ? t('profitByCustomer') : t('profitByService')} />
              </>}
    </>
  );
}
