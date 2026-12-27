import { useCreateIntent } from '../../app/useCreateIntent';
import { useEffect, useMemo, useState, type FormEvent } from 'react';
import { useTranslation } from 'react-i18next';
import i18n from '../../i18n';
import { isProblem, QUOTE_STATUS_LABELS, type Currency, type Lead, type Quote, type QuoteFilters, type QuoteInput, type QuoteItemInput, type QuoteStatus } from '@hub/api';
import { useApp } from '../../app/context';
import { toastEmail } from '../../app/emailOutcome';
import type { ViewProps } from '../../app/routes';
import { DataTable, type Column } from '../../components/DataTable';
import { Icon } from '../../components/Icon';
import { Modal } from '../../components/Modal';
import { Chip, EmptyState, Note, PageHead, SearchBox, Select, Skeleton, StatLine, Toolbar } from '../../components/ui';
import { filterParam, parseFilterParam } from '../../app/filterParam';
import { CustomerSearch } from './clientes/CustomerSearch';
import { downloadBlob, errorText, fDate, fDateTime, moneyMinor, useCan, useLoad, useLookups } from './clientes/shared';
import { quotesApi, QUOTE_CHIP } from './cotizaciones/shared';
import { hub } from '../../auth/client';

// Textos propios de la vista, co-ubicados en su espacio de nombres.
const NS = 'cotizaciones-view';
i18n.addResourceBundle('es', NS, {
  cycle_monthly: 'Mensual',
  cycle_quarterly: 'Trimestral',
  cycle_semiannual: 'Semestral',
  cycle_annual: 'Anual',
  cycle_biennial: 'Bienal',
  cycle_triennial: 'Trienal',
  quote: 'Cotización',
  quotes: 'Cotizaciones',
  party: 'Cliente / prospecto',
  brand: 'Marca',
  oneTime: 'Cargo único',
  recurring: 'Recurrente',
  version: 'Versión',
  validUntil: 'Válida hasta',
  status: 'Estado',
  crumb: 'Comercial',
  sub: 'Propuestas comerciales y sus versiones vigentes.',
  new: 'Nueva cotización',
  drafts: 'Borradores',
  sent: 'Enviadas',
  acceptedStat: 'Aceptadas',
  expired: 'Vencidas',
  loading: 'Cargando…',
  onPage: '{{n}} en esta página',
  searchLabel: 'Buscar cotizaciones',
  searchPh: 'Buscar número o cliente…',
  allStatuses: 'Todos los estados',
  currency: 'Moneda',
  allCurrencies: 'Todas las monedas',
  soles: 'Soles',
  dollars: 'Dólares',
  loadError: 'No se pudo cargar:',
  retry: 'Reintentar',
  empty: 'Sin cotizaciones',
  emptyText: 'No hay cotizaciones que coincidan con los filtros.',
  prev: 'Anterior',
  next: 'Siguiente',
  confirmDelete: '¿Eliminar el borrador {{number}}?',
  sentToast: 'Cotización enviada',
  markedSent: 'Cotización marcada como enviada',
  draftDeleted: 'Borrador eliminado',
  updated: 'Cotización actualizada',
  reloaded: 'Cotización recargada',
  checkFields: 'Revise los campos',
  updateFailed: 'No se pudo actualizar',
  pdfFailed: 'No se pudo descargar el PDF',
  back: 'Volver',
  noName: 'Sin nombre',
  detailSub: '{{party}} · {{brand}} · v{{version}} · válida hasta {{date}}',
  downloadPdf: 'Descargar PDF',
  editDraft: 'Editar borrador',
  send: 'Enviar',
  delete: 'Eliminar',
  accept: 'Aceptar',
  reject: 'Rechazar',
  expire: 'Vencer',
  noVersion: 'La API no devolvió la versión vigente.',
  versionN: 'Versión {{n}}',
  createdAt: 'Creada {{date}}',
  description: 'Descripción',
  type: 'Tipo',
  cycle: 'Ciclo',
  quantity: 'Cantidad',
  unitPrice: 'Precio unitario',
  discount: 'Descuento',
  total: 'Total',
  single: 'Único',
  oneTimeCharges: 'Cargos únicos',
  tax: 'IGV',
  totalWithTax: 'Total cargos únicos + IGV',
  data: 'Datos',
  statusLine: 'Estado:',
  currencyLine: 'Moneda: {{v}}',
  ownerLine: 'Responsable: {{v}}',
  createdLine: 'Creada: {{v}}',
  rejectionLine: 'Motivo de rechazo: {{v}}',
  rejectTitle: 'Rechazar cotización',
  cancel: 'Cancelar',
  confirmReject: 'Confirmar rechazo',
  reason: 'Motivo',
  checkLines: 'Revise los campos y complete cada línea.',
  newVersionSaved: 'Nueva versión guardada',
  created: 'Cotización creada',
  reloadRecord: 'Recargue la ficha.',
  checkFieldsDot: 'Revise los campos.',
  formSub: 'El precio lo define el equipo comercial.',
  select: 'Seleccione…',
  penOption: 'PEN · Soles',
  usdOption: 'USD · Dólares',
  partyType: 'Tipo de contacto',
  customer: 'Cliente',
  lead: 'Prospecto',
  changeNote: 'Nota del cambio',
  lines: 'Líneas',
  unitPriceCur: 'Precio unitario ({{currency}})',
  discountCur: 'Descuento ({{currency}})',
  removeLine: 'Quitar línea',
  addLine: 'Agregar línea',
  terms: 'Términos',
  saving: 'Guardando…',
  saveVersion: 'Guardar nueva versión',
  create: 'Crear cotización',
}, true, true);
i18n.addResourceBundle('en', NS, {
  cycle_monthly: 'Monthly',
  cycle_quarterly: 'Quarterly',
  cycle_semiannual: 'Semiannual',
  cycle_annual: 'Annual',
  cycle_biennial: 'Biennial',
  cycle_triennial: 'Triennial',
  quote: 'Quote',
  quotes: 'Quotes',
  party: 'Customer / lead',
  brand: 'Brand',
  oneTime: 'One-time charge',
  recurring: 'Recurring',
  version: 'Version',
  validUntil: 'Valid until',
  status: 'Status',
  crumb: 'Sales',
  sub: 'Sales proposals and their current versions.',
  new: 'New quote',
  drafts: 'Drafts',
  sent: 'Sent',
  acceptedStat: 'Accepted',
  expired: 'Expired',
  loading: 'Loading…',
  onPage: '{{n}} on this page',
  searchLabel: 'Search quotes',
  searchPh: 'Search number or customer…',
  allStatuses: 'All statuses',
  currency: 'Currency',
  allCurrencies: 'All currencies',
  soles: 'Soles',
  dollars: 'US dollars',
  loadError: 'Could not load:',
  retry: 'Retry',
  empty: 'No quotes',
  emptyText: 'No quotes match the filters.',
  prev: 'Previous',
  next: 'Next',
  confirmDelete: 'Delete draft {{number}}?',
  sentToast: 'Quote sent',
  markedSent: 'Quote marked as sent',
  draftDeleted: 'Draft deleted',
  updated: 'Quote updated',
  reloaded: 'Quote reloaded',
  checkFields: 'Check the fields',
  updateFailed: 'Could not update',
  pdfFailed: 'Could not download the PDF',
  back: 'Back',
  noName: 'Unnamed',
  detailSub: '{{party}} · {{brand}} · v{{version}} · valid until {{date}}',
  downloadPdf: 'Download PDF',
  editDraft: 'Edit draft',
  send: 'Send',
  delete: 'Delete',
  accept: 'Accept',
  reject: 'Reject',
  expire: 'Expire',
  noVersion: 'The API did not return the current version.',
  versionN: 'Version {{n}}',
  createdAt: 'Created {{date}}',
  description: 'Description',
  type: 'Type',
  cycle: 'Cycle',
  quantity: 'Quantity',
  unitPrice: 'Unit price',
  discount: 'Discount',
  total: 'Total',
  single: 'One-time',
  oneTimeCharges: 'One-time charges',
  tax: 'IGV (VAT)',
  totalWithTax: 'Total one-time charges + IGV',
  data: 'Details',
  statusLine: 'Status:',
  currencyLine: 'Currency: {{v}}',
  ownerLine: 'Owner: {{v}}',
  createdLine: 'Created: {{v}}',
  rejectionLine: 'Rejection reason: {{v}}',
  rejectTitle: 'Reject quote',
  cancel: 'Cancel',
  confirmReject: 'Confirm rejection',
  reason: 'Reason',
  checkLines: 'Check the fields and complete every line.',
  newVersionSaved: 'New version saved',
  created: 'Quote created',
  reloadRecord: 'Reload the record.',
  checkFieldsDot: 'Check the fields.',
  formSub: 'The sales team sets the price.',
  select: 'Select…',
  penOption: 'PEN · Soles',
  usdOption: 'USD · US dollars',
  partyType: 'Contact type',
  customer: 'Customer',
  lead: 'Lead',
  changeNote: 'Change note',
  lines: 'Lines',
  unitPriceCur: 'Unit price ({{currency}})',
  discountCur: 'Discount ({{currency}})',
  removeLine: 'Remove line',
  addLine: 'Add line',
  terms: 'Terms',
  saving: 'Saving…',
  saveVersion: 'Save new version',
  create: 'Create quote',
}, true, true);

const PER = 25;
const CYCLES = ['monthly', 'quarterly', 'semiannual', 'annual', 'biennial', 'triennial'];
const formatInputMoney = (minor: number) => (minor / 100).toFixed(2);
const toMinor = (amount: string) => Math.round((Number(amount) || 0) * 100);

export default function CotizacionesView({ param }: ViewProps) {
  const f = parseFilterParam(param);
  // Un token f~ muestra la lista filtrada; un uuid abre el detalle.
  return param && !f ? <QuoteDetail id={param} onBack={() => { window.location.hash = '#cotizaciones'; }} /> : <QuoteList key={param ?? ''} initialStatus={f?.status ?? ''} />;
}

function QuoteList({ initialStatus = '' }: { initialStatus?: string }) {
  const can = useCan();
  const { t } = useTranslation(NS);
  const [status, setStatus] = useState(initialStatus);
  const [currency, setCurrency] = useState('');
  const [q, setQ] = useState('');
  const [cursor, setCursor] = useState<string | null>(null);
  const [creating, setCreating] = useState(false);
  useCreateIntent('sales.quote.create', () => setCreating(true));
  const [refresh, setRefresh] = useState(0);
  const filter = useMemo<QuoteFilters>(() => ({ status: status as QuoteStatus | '', currency: currency as Currency | '' }), [status, currency]);
  const res = useLoad(() => quotesApi.list({ filter, q: q || undefined, cursor, size: PER, sort: '-created_at' }), [filter, q, cursor, refresh]);
  const summary = useLoad(() => quotesApi.summary(), [refresh]);
  const s = summary.data;
  const rows = res.data?.data ?? [];
  const meta = res.data?.meta;
  const columns: Column<Quote>[] = [
    { key: 'number', header: t('quote'), className: 'nw', render: (x) => <a className="rowlink mono" href={`#cotizaciones/${x.id}`}>{x.number}</a> },
    { key: 'party', header: t('party'), minWidth: 190, render: (x) => x.customer ? <>{x.customer.name}<div className="sub mono">{x.customer.code}</div></> : x.lead?.name ?? '—' },
    { key: 'brand', header: t('brand'), render: (x) => x.brand?.name ?? '—' },
    { key: 'total', header: t('oneTime'), align: 'r', className: 'nw', render: (x) => x.current_version_data ? moneyMinor(x.current_version_data.one_time_total_minor, x.currency) : '—' },
    { key: 'recurring', header: t('recurring'), align: 'r', className: 'nw', render: (x) => x.current_version_data ? moneyMinor(x.current_version_data.recurring_total_minor, x.currency) : '—' },
    { key: 'version', header: t('version'), render: (x) => `v${x.current_version}` },
    { key: 'valid', header: t('validUntil'), className: 'nw', render: (x) => fDate(x.valid_until) },
    { key: 'status', header: t('status'), render: (x) => <Chip kind={QUOTE_CHIP[x.status]}>{QUOTE_STATUS_LABELS[x.status]}</Chip> },
  ];
  const changeFilter = (fn: (s: string) => void) => (value: string) => { fn(value); setCursor(null); };
  return <>
    <PageHead crumbs={[[ t('crumb'), 'cotizaciones' ], [t('quotes')]]} title={t('quotes')} sub={t('sub')}
      actions={can('sales.quote.create') ? <button type="button" className="btn primary" onClick={() => setCreating(true)}><Icon name="plus" size="sm" />{t('new')}</button> : null} />
    {s ? <StatLine items={[
      { label: t('quotes'), value: s.total, to: 'cotizaciones', param: filterParam({}) },
      { label: t('drafts'), value: s.draft, to: 'cotizaciones', param: filterParam({ status: 'draft' }) },
      { label: t('sent'), value: s.sent, tone: 'info', to: 'cotizaciones', param: filterParam({ status: 'sent' }) },
      { label: t('acceptedStat'), value: s.accepted, tone: 'ok', to: 'cotizaciones', param: filterParam({ status: 'accepted' }) },
      { label: t('expired'), value: s.expired, tone: 'warn', to: 'cotizaciones', param: filterParam({ status: 'expired' }) },
    ]} /> : null}
    <section className="card">
      <Toolbar count={res.loading ? t('loading') : t('onPage', { n: `${rows.length}${meta?.has_more ? '+' : ''}` })}><SearchBox label={t('searchLabel')} placeholder={t('searchPh')} value={q} onChange={(v) => { setQ(v); setCursor(null); }} />
        <Select value={status} onChange={changeFilter(setStatus)} label={t('status')} options={[['', t('allStatuses')], ...Object.entries(QUOTE_STATUS_LABELS)]} />
        <Select value={currency} onChange={changeFilter(setCurrency)} label={t('currency')} options={[[ '', t('allCurrencies') ], ['PEN', t('soles')], ['USD', t('dollars')]]} />
        
      </Toolbar>
      {res.error ? <div className="card-b"><Note kind="warn" role="alert">{t('loadError')} {errorText(res.error)} <button type="button" className="btn sm" onClick={res.reload}>{t('retry')}</button></Note></div>
        : res.loading && !res.data ? <Skeleton variant="table" rows={5} />
        : !rows.length ? <EmptyState title={t('empty')} text={t('emptyText')} />
        : <><DataTable columns={columns} rows={rows} rowKey={(x) => x.id} caption={t('quotes')} />
          <div className="card-b" style={{ display: 'flex', justifyContent: 'flex-end', gap: 8 }}>
            <button type="button" className="btn sm" disabled={res.loading || !meta?.prev_cursor} onClick={() => setCursor(meta?.prev_cursor ?? null)}>{t('prev')}</button>
            <button type="button" className="btn sm" disabled={res.loading || !meta?.next_cursor} onClick={() => setCursor(meta?.next_cursor ?? null)}>{t('next')}</button>
          </div></>}
    </section>
    {creating ? <QuoteForm onClose={() => setCreating(false)} onSaved={(quote) => { setCreating(false); setRefresh((n) => n + 1); window.location.hash = `#cotizaciones/${quote.id}`; }} /> : null}
  </>;
}

function QuoteDetail({ id, onBack }: { id: string; onBack: () => void }) {
  const { toast } = useApp();
  const can = useCan();
  const { t } = useTranslation(NS);
  const [reload, setReload] = useState(0);
  const [editing, setEditing] = useState(false);
  const [busy, setBusy] = useState(false);
  const [reason, setReason] = useState('');
  const [rejecting, setRejecting] = useState(false);
  const res = useLoad(() => quotesApi.get(id), [id, reload]);
  const quote = res.data;
  const version = quote?.current_version_data;
  const doAction = async (action: 'send' | 'accept' | 'reject' | 'expire' | 'remove') => {
    if (!quote) return;
    if (action === 'reject' && !reason.trim()) return;
    if (action === 'remove' && !window.confirm(t('confirmDelete', { number: quote.number }))) return;
    setBusy(true);
    try {
      if (action === 'send') toastEmail(toast, await quotesApi.send(id, quote.version), t('sentToast'), t('markedSent'));
      else if (action === 'accept') await quotesApi.accept(id, quote.version);
      else if (action === 'reject') await quotesApi.reject(id, quote.version, reason.trim());
      else if (action === 'expire') await quotesApi.expire(id, quote.version);
      else await quotesApi.remove(id, quote.version);
      if (action === 'remove') { toast(t('draftDeleted'), quote.number); onBack(); }
      else { if (action !== 'send') toast(t('updated'), quote.number); setRejecting(false); setReason(''); setReload((n) => n + 1); }
    } catch (e) {
      if (isProblem(e) && e.status === 409) { setReload((n) => n + 1); toast(t('reloaded'), errorText(e), 'warn'); }
      else toast(isProblem(e) && e.status === 422 ? t('checkFields') : t('updateFailed'), errorText(e), 'err');
    } finally { setBusy(false); }
  };
  const downloadPdf = async () => {
    if (!quote) return;
    try { downloadBlob(await quotesApi.documentPdf(id), `${quote.number}.pdf`); }
    catch (e) { toast(t('pdfFailed'), errorText(e), 'err'); }
  };
  if (res.error) return <><PageHead title={t('quote')} /><Note kind="warn" role="alert">{t('loadError')} {errorText(res.error)} <button className="btn sm" onClick={res.reload}>{t('retry')}</button> <button className="btn sm" onClick={onBack}>{t('back')}</button></Note></>;
  if (res.loading || !quote) return <><PageHead title={t('quote')} /><Skeleton variant="detail" rows={5} /></>;
  const party = quote.customer?.name ?? quote.lead?.name ?? t('noName');
  return <>
    <PageHead crumbs={[[ t('crumb'), 'cotizaciones' ], [t('quotes'), 'cotizaciones'], [quote.number]]} title={quote.number} sub={t('detailSub', { party, brand: quote.brand?.name ?? '', version: quote.current_version, date: fDate(quote.valid_until) })}
      actions={<><Chip kind={QUOTE_CHIP[quote.status]}>{QUOTE_STATUS_LABELS[quote.status]}</Chip>
        {can('sales.quote.view') ? <button className="btn" onClick={() => void downloadPdf()}>{t('downloadPdf')}</button> : null}
        {quote.status === 'draft' && can('sales.quote.update') ? <button className="btn" onClick={() => setEditing(true)}>{t('editDraft')}</button> : null}
        {quote.status === 'draft' && can('sales.quote.update') ? <button className="btn primary" disabled={busy} onClick={() => void doAction('send')}>{t('send')}</button> : null}
        {quote.status === 'draft' && can('sales.quote.delete') ? <button className="btn danger" disabled={busy} onClick={() => void doAction('remove')}>{t('delete')}</button> : null}
        {quote.status === 'sent' && can('sales.quote.update') ? <><button className="btn success" disabled={busy} onClick={() => void doAction('accept')}>{t('accept')}</button><button className="btn" disabled={busy} onClick={() => setRejecting(true)}>{t('reject')}</button><button className="btn" disabled={busy} onClick={() => void doAction('expire')}>{t('expire')}</button></> : null}</>} />
    {!version ? <Note kind="warn">{t('noVersion')}</Note> : <div className="grid g-2">
      <section className="card"><div className="card-h"><h2 className="sec">{t('versionN', { n: version.version_number })}</h2><span className="sub">{t('createdAt', { date: fDateTime(version.created_at) })}</span></div>
        {version.change_note ? <div className="card-b"><Note>{version.change_note}</Note></div> : null}
        <div className="tw"><table className="t"><thead><tr><th>{t('description')}</th><th>{t('type')}</th><th>{t('cycle')}</th><th className="r">{t('quantity')}</th><th className="r">{t('unitPrice')}</th><th className="r">{t('discount')}</th><th className="r">{t('total')}</th></tr></thead><tbody>
          {version.items.map((item) => <tr key={item.id}><td>{item.description}</td><td>{item.charge_type === 'one_time' ? t('single') : t('recurring')}</td><td>{item.cycle ? t(`cycle_${item.cycle}`) : '—'}</td><td className="r">{item.quantity}</td><td className="r nw">{moneyMinor(item.unit_price_minor, item.currency)}</td><td className="r nw">{moneyMinor(item.discount_minor, item.currency)}</td><td className="r nw strong">{moneyMinor(item.total_minor, item.currency)}</td></tr>)}
        </tbody></table></div>
        <div className="card-b" style={{ marginLeft: 'auto', maxWidth: 360 }}><div className="kv"><dt>{t('oneTimeCharges')}</dt><dd>{moneyMinor(version.one_time_total_minor, version.currency)}</dd><dt>{t('recurring')}</dt><dd>{moneyMinor(version.recurring_total_minor, version.currency)}</dd><dt>{t('tax')}</dt><dd>{moneyMinor(version.tax_minor, version.currency)}</dd><dt><b>{t('totalWithTax')}</b></dt><dd><b>{moneyMinor(version.one_time_total_minor + version.tax_minor, version.currency)}</b></dd></div></div>
      </section><aside className="card"><div className="card-h"><h2 className="sec">{t('data')}</h2></div><div className="card-b"><p>{t('statusLine')} <Chip kind={QUOTE_CHIP[quote.status]}>{QUOTE_STATUS_LABELS[quote.status]}</Chip></p><p>{t('currencyLine', { v: quote.currency })}</p><p>{t('ownerLine', { v: quote.owner?.name ?? '—' })}</p><p>{t('createdLine', { v: fDateTime(quote.created_at) })}</p>{quote.rejection_reason ? <p>{t('rejectionLine', { v: quote.rejection_reason })}</p> : null}</div></aside>
    </div>}
    {rejecting ? <Modal open onClose={() => setRejecting(false)} title={t('rejectTitle')} footer={<><button className="btn" onClick={() => setRejecting(false)}>{t('cancel')}</button><button className="btn danger" disabled={busy || !reason.trim()} onClick={() => void doAction('reject')}>{t('confirmReject')}</button></>}><label className="field full">{t('reason')}<textarea className="input" rows={3} value={reason} onChange={(e) => setReason(e.target.value)} /></label></Modal> : null}
    {editing ? <QuoteForm quote={quote} onClose={() => setEditing(false)} onSaved={() => { setEditing(false); setReload((n) => n + 1); }} /> : null}
  </>;
}

function QuoteForm({ quote, onClose, onSaved }: { quote?: Quote; onClose: () => void; onSaved: (q: Quote) => void }) {
  const { toast } = useApp();
  const { t } = useTranslation(NS);
  const { brands } = useLookups();
  const [leads, setLeads] = useState<Lead[]>([]);
  const [brand, setBrand] = useState(quote?.brand_id ?? '');
  const [partyType, setPartyType] = useState(quote?.customer_id ? 'customer' : 'lead');
  const [party, setParty] = useState(quote?.customer_id ?? quote?.lead_id ?? '');
  const [currency, setCurrency] = useState<Currency>(quote?.currency ?? 'PEN');
  const [validUntil, setValidUntil] = useState(quote?.valid_until ?? '');
  const [terms, setTerms] = useState(quote?.current_version_data?.terms ?? '');
  const [changeNote, setChangeNote] = useState('');
  const [busy, setBusy] = useState(false);
  const [message, setMessage] = useState('');
  const initialItems = quote?.current_version_data?.items;
  const [items, setItems] = useState<QuoteItemInput[]>(initialItems?.map((i) => ({ description: i.description, charge_type: i.charge_type, cycle: i.cycle, quantity: Number(i.quantity), unit_price_minor: i.unit_price_minor, discount_minor: i.discount_minor })) ?? [{ description: '', charge_type: 'one_time', quantity: 1, unit_price_minor: 0, discount_minor: 0 }]);
  useEffect(() => { hub.sales.leads.list({ size: 100, sort: '-created_at' }).then((page) => setLeads(page.data)).catch(() => undefined); }, []);
  const updateItem = (idx: number, patch: Partial<QuoteItemInput>) => setItems((prev) => prev.map((item, i) => i === idx ? { ...item, ...patch } : item));
  const submit = async (event: FormEvent) => {
    event.preventDefault(); setMessage('');
    if (!brand || !party || items.length === 0 || items.some((i) => !i.description.trim() || i.quantity <= 0 || i.unit_price_minor < 0 || (i.charge_type === 'recurring' && !i.cycle))) { setMessage(t('checkLines')); return; }
    const input: QuoteInput = { brand_id: brand, currency, valid_until: validUntil || null, terms: terms || null, ...(partyType === 'customer' ? { customer_id: party, lead_id: null } : { lead_id: party, customer_id: null }), items };
    setBusy(true);
    try { const saved = quote ? await quotesApi.update(quote.id, quote.version, { ...input, change_note: changeNote || null }) : await quotesApi.create(input); toast(quote ? t('newVersionSaved') : t('created'), saved.number); onSaved(saved); }
    catch (e) { if (isProblem(e) && e.status === 409) setMessage(`${errorText(e)} ${t('reloadRecord')}`); else if (isProblem(e) && e.status === 422) setMessage(t('checkFieldsDot')); else setMessage(errorText(e)); }
    finally { setBusy(false); }
  };
  return <Modal open wide onClose={onClose} title={quote ? t('editDraft') : t('new')} sub={t('formSub')} bare>
    <form className="modal-b" onSubmit={(e) => void submit(e)}><div className="grid g-2">
      <label className="field">{t('brand')}<select className="select" value={brand} onChange={(e) => setBrand(e.target.value)}><option value="">{t('select')}</option>{brands.map((b) => <option key={b.id} value={b.id}>{b.name}</option>)}</select></label>
      <label className="field">{t('currency')}<select className="select" value={currency} onChange={(e) => setCurrency(e.target.value as Currency)}><option value="PEN">{t('penOption')}</option><option value="USD">{t('usdOption')}</option></select></label>
      <label className="field">{t('partyType')}<select className="select" value={partyType} onChange={(e) => { setPartyType(e.target.value); setParty(''); }}><option value="customer">{t('customer')}</option><option value="lead">{t('lead')}</option></select></label>
      {partyType === 'customer' ? <CustomerSearch value={party} onChange={(id) => setParty(id ?? '')} /> : <label className="field">{t('lead')}<select className="select" value={party} onChange={(e) => setParty(e.target.value)}><option value="">{t('select')}</option>{leads.map((l) => <option key={l.id} value={l.id}>{l.name}</option>)}</select></label>}
      <label className="field">{t('validUntil')}<input className="input" type="date" value={validUntil?.slice(0, 10) ?? ''} onChange={(e) => setValidUntil(e.target.value || '')} /></label>
      {quote ? <label className="field">{t('changeNote')}<input className="input" value={changeNote} onChange={(e) => setChangeNote(e.target.value)} /></label> : null}
    </div>
    <h3 className="sec" style={{ marginTop: 16 }}>{t('lines')}</h3>
    {items.map((item, idx) => <div className="grid g-2 card" style={{ padding: 12, marginBottom: 8 }} key={idx}>
      <label className="field">{t('description')}<input className="input" value={item.description} onChange={(e) => updateItem(idx, { description: e.target.value })} /></label>
      <label className="field">{t('type')}<select className="select" value={item.charge_type} onChange={(e) => updateItem(idx, { charge_type: e.target.value as QuoteItemInput['charge_type'], cycle: e.target.value === 'recurring' ? 'monthly' : null })}><option value="one_time">{t('single')}</option><option value="recurring">{t('recurring')}</option></select></label>
      {item.charge_type === 'recurring' ? <label className="field">{t('cycle')}<select className="select" value={item.cycle ?? 'monthly'} onChange={(e) => updateItem(idx, { cycle: e.target.value as QuoteItemInput['cycle'] })}>{CYCLES.map((v) => <option key={v} value={v}>{t(`cycle_${v}`)}</option>)}</select></label> : null}
      <label className="field">{t('quantity')}<input className="input" type="number" min="0.01" step="0.01" value={item.quantity} onChange={(e) => updateItem(idx, { quantity: Number(e.target.value) })} /></label>
      <label className="field">{t('unitPriceCur', { currency })}<input className="input" type="number" min="0" step="0.01" value={formatInputMoney(item.unit_price_minor)} onChange={(e) => updateItem(idx, { unit_price_minor: toMinor(e.target.value) })} /></label>
      <label className="field">{t('discountCur', { currency })}<input className="input" type="number" min="0" step="0.01" value={formatInputMoney(item.discount_minor ?? 0)} onChange={(e) => updateItem(idx, { discount_minor: toMinor(e.target.value) })} /></label>
      <button className="btn sm" type="button" disabled={items.length < 2} onClick={() => setItems((prev) => prev.filter((_, i) => i !== idx))}>{t('removeLine')}</button>
    </div>)}
    <button className="btn sm" type="button" onClick={() => setItems((prev) => [...prev, { description: '', charge_type: 'one_time', quantity: 1, unit_price_minor: 0, discount_minor: 0 }])}><Icon name="plus" size="sm" />{t('addLine')}</button>
    <label className="field full" style={{ marginTop: 12 }}>{t('terms')}<textarea className="input" rows={2} value={terms} onChange={(e) => setTerms(e.target.value)} /></label>
    <div className="err" role="alert">{message}</div>
    <div className="modal-f"><button type="button" className="btn" onClick={onClose}>{t('cancel')}</button><button type="submit" className="btn primary" disabled={busy}>{busy ? t('saving') : quote ? t('saveVersion') : t('create')}</button></div>
    </form>
  </Modal>;
}
