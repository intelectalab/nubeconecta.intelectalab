import { useCreateIntent } from '../../app/useCreateIntent';
import { useMemo, useState, type FormEvent } from 'react';
import { useTranslation } from 'react-i18next';
import i18n from '../../i18n';
import { isProblem, type Contract, type ContractFilters, type ContractInput, type ContractStatus, type ContractUpdateInput, type Currency } from '@hub/api';
import { useApp } from '../../app/context';
import { toastEmail } from '../../app/emailOutcome';
import type { ViewProps } from '../../app/routes';
import { DataTable, type Column } from '../../components/DataTable';
import { Icon } from '../../components/Icon';
import { Modal } from '../../components/Modal';
import { Chip, EmptyState, Note, PageHead, SearchBox, Select, Skeleton, StatLine, Toolbar } from '../../components/ui';
import { filterParam, parseFilterParam } from '../../app/filterParam';
import { CustomerSearch } from './clientes/CustomerSearch';
import { errorText, fDate, useCan, useLoad, useLookups } from './clientes/shared';
import { CONTRACT_CHIP, contractsApi } from './contratos/shared';

// Textos propios de la vista, co-ubicados en su espacio de nombres.
const NS = 'contratos-view';
i18n.addResourceBundle('es', NS, {
  st_draft: 'Borrador',
  st_in_review: 'En revisión',
  st_approved: 'Aprobado',
  st_sent: 'Enviado',
  st_signed_active: 'Vigente firmado',
  st_expired: 'Vencido',
  st_terminated: 'Terminado',
  contract: 'Contrato',
  contracts: 'Contratos',
  customer: 'Cliente',
  status: 'Estado',
  currency: 'Moneda',
  term: 'Vigencia',
  crumb: 'Comercial',
  sub: 'Contratos y versiones vigentes.',
  new: 'Nuevo contrato',
  active: 'Vigentes',
  sent: 'Enviados',
  inReview: 'En revisión',
  expired: 'Vencidos',
  loading: 'Cargando…',
  onPage: '{{n}} en esta página',
  searchLabel: 'Buscar contratos',
  searchPh: 'Buscar número o cliente…',
  allStatuses: 'Todos los estados',
  loadError: 'No se pudo cargar:',
  retry: 'Reintentar',
  empty: 'Sin contratos',
  emptyText: 'No hay contratos que coincidan con los filtros.',
  prev: 'Anterior',
  next: 'Siguiente',
  sentToast: 'Contrato enviado',
  markedSent: 'Contrato marcado como enviado',
  updated: 'Contrato actualizado',
  reloaded: 'Contrato recargado',
  checkFields: 'Revise los campos',
  updateFailed: 'No se pudo actualizar',
  back: 'Volver',
  brand: 'Marca',
  editDraft: 'Editar borrador',
  submitReview: 'Enviar a revisión',
  approve: 'Aprobar',
  send: 'Enviar',
  markSigned: 'Marcar firmado',
  markExpired: 'Marcar vencido',
  addAddendum: 'Agregar adenda',
  terminate: 'Terminar',
  versionN: 'Versión {{n}}',
  addendum: 'Adenda',
  original: 'Original',
  noVersion: 'La API no devolvió la versión vigente.',
  data: 'Datos del contrato',
  fee: 'Fee',
  minFee: 'Fee mínimo',
  hours: 'Horas incluidas',
  created: 'Creado',
  terminationReason: 'Motivo de término',
  terminateTitle: 'Terminar contrato',
  cancel: 'Cancelar',
  confirmTerminate: 'Confirmar término',
  saveAddendum: 'Guardar adenda',
  addendumBody: 'Nuevo cuerpo de la adenda',
  changeSummary: 'Resumen del cambio',
  required: 'Seleccione cliente y marca, y complete el cuerpo del contrato.',
  draftCreated: 'Borrador creado',
  reloadedRecord: 'Se recargó la ficha.',
  checkFieldsDot: 'Revise los campos.',
  editNumber: 'Editar {{number}}',
  formSub: 'El cuerpo se guarda directamente en el contrato.',
  select: 'Seleccione…',
  penOption: 'PEN · Soles',
  usdOption: 'USD · Dólares',
  start: 'Inicio',
  end: 'Fin',
  mgmtFee: 'Fee de gestión (%)',
  minFeeMinor: 'Fee mínimo (unidades menores)',
  body: 'Cuerpo del contrato',
  templatesSoon: 'Plantillas y cláusulas: próximamente.',
  saving: 'Guardando…',
  saveChanges: 'Guardar cambios',
  createDraft: 'Crear borrador',
}, true, true);
i18n.addResourceBundle('en', NS, {
  st_draft: 'Draft',
  st_in_review: 'In review',
  st_approved: 'Approved',
  st_sent: 'Sent',
  st_signed_active: 'Signed and active',
  st_expired: 'Expired',
  st_terminated: 'Terminated',
  contract: 'Contract',
  contracts: 'Contracts',
  customer: 'Customer',
  status: 'Status',
  currency: 'Currency',
  term: 'Term',
  crumb: 'Sales',
  sub: 'Contracts and current versions.',
  new: 'New contract',
  active: 'Active',
  sent: 'Sent',
  inReview: 'In review',
  expired: 'Expired',
  loading: 'Loading…',
  onPage: '{{n}} on this page',
  searchLabel: 'Search contracts',
  searchPh: 'Search number or customer…',
  allStatuses: 'All statuses',
  loadError: 'Could not load:',
  retry: 'Retry',
  empty: 'No contracts',
  emptyText: 'No contracts match the filters.',
  prev: 'Previous',
  next: 'Next',
  sentToast: 'Contract sent',
  markedSent: 'Contract marked as sent',
  updated: 'Contract updated',
  reloaded: 'Contract reloaded',
  checkFields: 'Check the fields',
  updateFailed: 'Could not update',
  back: 'Back',
  brand: 'Brand',
  editDraft: 'Edit draft',
  submitReview: 'Submit for review',
  approve: 'Approve',
  send: 'Send',
  markSigned: 'Mark as signed',
  markExpired: 'Mark as expired',
  addAddendum: 'Add addendum',
  terminate: 'Terminate',
  versionN: 'Version {{n}}',
  addendum: 'Addendum',
  original: 'Original',
  noVersion: 'The API did not return the current version.',
  data: 'Contract details',
  fee: 'Fee',
  minFee: 'Minimum fee',
  hours: 'Included hours',
  created: 'Created',
  terminationReason: 'Termination reason',
  terminateTitle: 'Terminate contract',
  cancel: 'Cancel',
  confirmTerminate: 'Confirm termination',
  saveAddendum: 'Save addendum',
  addendumBody: 'New addendum body',
  changeSummary: 'Change summary',
  required: 'Select a customer and brand, and fill in the contract body.',
  draftCreated: 'Draft created',
  reloadedRecord: 'The record was reloaded.',
  checkFieldsDot: 'Check the fields.',
  editNumber: 'Edit {{number}}',
  formSub: 'The body is saved directly in the contract.',
  select: 'Select…',
  penOption: 'PEN · Soles',
  usdOption: 'USD · US dollars',
  start: 'Start',
  end: 'End',
  mgmtFee: 'Management fee (%)',
  minFeeMinor: 'Minimum fee (minor units)',
  body: 'Contract body',
  templatesSoon: 'Templates and clauses: coming soon.',
  saving: 'Saving…',
  saveChanges: 'Save changes',
  createDraft: 'Create draft',
}, true, true);

const STATUSES: ContractStatus[] = ['draft', 'in_review', 'approved', 'sent', 'signed_active', 'expired', 'terminated'];
const PER = 25;

export default function ContratosView({ param }: ViewProps) {
  const f = parseFilterParam(param);
  // Un token f~ muestra la lista filtrada; un uuid abre el detalle.
  return param && !f ? <ContractDetail id={param} onBack={() => { window.location.hash = '#contratos'; }} /> : <ContractList key={param ?? ''} initialStatus={f?.status ?? ''} />;
}

function ContractList({ initialStatus = '' }: { initialStatus?: string }) {
  const can = useCan();
  const { t } = useTranslation(NS);
  const [status, setStatus] = useState(initialStatus);
  const [q, setQ] = useState('');
  const [cursor, setCursor] = useState<string | null>(null);
  const [creating, setCreating] = useState(false);
  useCreateIntent('contracts.contract.create', () => setCreating(true));
  const [reload, setReload] = useState(0);
  const filter = useMemo<ContractFilters>(() => ({ status: status as ContractStatus | '' }), [status]);
  const res = useLoad(() => contractsApi.list({ filter, q: q || undefined, cursor, size: PER, sort: '-created_at' }), [filter, q, cursor, reload]);
  const summary = useLoad(() => contractsApi.summary(), [reload]);
  const s = summary.data;
  const rows = res.data?.data ?? [];
  const meta = res.data?.meta;
  const cols: Column<Contract>[] = [
    { key: 'number', header: t('contract'), className: 'nw', render: (c) => <a className="rowlink mono" href={`#contratos/${c.id}`}>{c.number}</a> },
    { key: 'customer', header: t('customer'), minWidth: 180, render: (c) => c.customer ? <>{c.customer.name}<div className="sub mono">{c.customer.code}</div></> : '—' },
    { key: 'status', header: t('status'), render: (c) => <Chip kind={CONTRACT_CHIP[c.status]}>{t(`st_${c.status}`)}</Chip> },
    { key: 'currency', header: t('currency'), render: (c) => c.currency },
    { key: 'term', header: t('term'), className: 'nw', render: (c) => `${fDate(c.starts_on)} – ${fDate(c.ends_on)}` },
  ];
  const changeStatus = (v: string) => { setStatus(v); setCursor(null); };
  return <>
    <PageHead crumbs={[[ t('crumb'), 'contratos' ], [t('contracts')]]} title={t('contracts')} sub={t('sub')}
      actions={can('contracts.contract.create') ? <button type="button" className="btn primary" onClick={() => setCreating(true)}><Icon name="plus" size="sm" />{t('new')}</button> : null} />
    {s ? <StatLine items={[
      { label: t('contracts'), value: s.total, to: 'contratos', param: filterParam({}) },
      { label: t('active'), value: s.active, tone: 'ok', to: 'contratos', param: filterParam({ status: 'signed_active' }) },
      { label: t('sent'), value: s.sent, tone: 'info', to: 'contratos', param: filterParam({ status: 'sent' }) },
      { label: t('inReview'), value: s.in_review, tone: 'warn', to: 'contratos', param: filterParam({ status: 'in_review' }) },
      { label: t('expired'), value: s.expired, tone: 'danger', to: 'contratos', param: filterParam({ status: 'expired' }) },
    ]} /> : null}
    <section className="card">
      <Toolbar count={res.loading ? t('loading') : t('onPage', { n: `${rows.length}${meta?.has_more ? '+' : ''}` })}><SearchBox label={t('searchLabel')} placeholder={t('searchPh')} value={q} onChange={(v) => { setQ(v); setCursor(null); }} />
        <Select value={status} onChange={changeStatus} label={t('status')} options={[['', t('allStatuses')], ...STATUSES.map((v): [string, string] => [v, t(`st_${v}`)])]} />
        
      </Toolbar>
      {res.error ? <div className="card-b"><Note kind="warn" role="alert">{t('loadError')} {errorText(res.error)} <button type="button" className="btn sm" onClick={res.reload}>{t('retry')}</button></Note></div>
        : res.loading && !res.data ? <Skeleton variant="table" rows={5} />
        : !rows.length ? <EmptyState title={t('empty')} text={t('emptyText')} />
        : <><DataTable columns={cols} rows={rows} rowKey={(x) => x.id} caption={t('contracts')} />
          <div className="card-b" style={{ display: 'flex', justifyContent: 'flex-end', gap: 8 }}>
            <button type="button" className="btn sm" disabled={res.loading || !meta?.prev_cursor} onClick={() => setCursor(meta?.prev_cursor ?? null)}>{t('prev')}</button>
            <button type="button" className="btn sm" disabled={res.loading || !meta?.next_cursor} onClick={() => setCursor(meta?.next_cursor ?? null)}>{t('next')}</button>
          </div></>}
    </section>
    {creating ? <ContractForm onClose={() => setCreating(false)} onSaved={(c) => { setCreating(false); setReload((n) => n + 1); window.location.hash = `#contratos/${c.id}`; }} /> : null}
  </>;
}

function ContractDetail({ id, onBack }: { id: string; onBack: () => void }) {
  const { toast } = useApp();
  const can = useCan();
  const { t } = useTranslation(NS);
  const [reload, setReload] = useState(0);
  const [editing, setEditing] = useState(false);
  const [modal, setModal] = useState<'terminate' | 'addendum' | null>(null);
  const [reason, setReason] = useState('');
  const [changeSummary, setChangeSummary] = useState('');
  const [busy, setBusy] = useState(false);
  const res = useLoad(() => contractsApi.get(id), [id, reload]);
  const c = res.data;
  const ver = c?.current_version_data;
  const refresh = () => setReload((n) => n + 1);
  const act = async (action: 'submit' | 'approve' | 'send' | 'sign' | 'terminate' | 'expire' | 'addendum') => {
    if (!c) return;
    if (action === 'terminate' && !reason.trim()) return;
    if (action === 'addendum' && !reason.trim()) return;
    setBusy(true);
    try {
      if (action === 'submit') await contractsApi.submit(id, c.version);
      else if (action === 'approve') await contractsApi.approve(id, c.version);
      else if (action === 'send') toastEmail(toast, await contractsApi.send(id, c.version), t('sentToast'), t('markedSent'));
      else if (action === 'sign') await contractsApi.sign(id, c.version);
      else if (action === 'terminate') await contractsApi.terminate(id, c.version, reason.trim());
      else if (action === 'expire') await contractsApi.expire(id, c.version);
      else await contractsApi.addendum(id, c.version, { body: reason.trim(), change_summary: changeSummary.trim() || null });
      if (action !== 'send') toast(t('updated'), c.number);
      setModal(null); setReason(''); setChangeSummary(''); refresh();
    } catch (e) {
      if (isProblem(e) && e.status === 409) { refresh(); toast(t('reloaded'), errorText(e), 'warn'); }
      else toast(isProblem(e) && e.status === 422 ? t('checkFields') : t('updateFailed'), errorText(e), 'err');
    } finally { setBusy(false); }
  };
  if (res.error) return <><PageHead title={t('contract')} /><Note kind="warn" role="alert">{t('loadError')} {errorText(res.error)} <button className="btn sm" onClick={res.reload}>{t('retry')}</button> <button className="btn sm" onClick={onBack}>{t('back')}</button></Note></>;
  if (res.loading || !c) return <><PageHead title={t('contract')} /><Skeleton variant="detail" rows={5} /></>;
  const update = can('contracts.contract.update');
  return <>
    <PageHead crumbs={[[ t('crumb'), 'contratos' ], [t('contracts'), 'contratos'], [c.number]]} title={c.number} sub={`${c.customer?.name ?? t('customer')} · ${c.brand?.name ?? t('brand')} · v${c.current_version}`}
      actions={<><Chip kind={CONTRACT_CHIP[c.status]}>{t(`st_${c.status}`)}</Chip>
        {(c.status === 'draft' || c.status === 'in_review') && update ? <button className="btn" onClick={() => setEditing(true)}>{t('editDraft')}</button> : null}
        {c.status === 'draft' && update ? <button className="btn primary" disabled={busy} onClick={() => void act('submit')}>{t('submitReview')}</button> : null}
        {c.status === 'in_review' && can('contracts.contract.approve') ? <button className="btn success" disabled={busy} onClick={() => void act('approve')}>{t('approve')}</button> : null}
        {c.status === 'approved' && update ? <button className="btn primary" disabled={busy} onClick={() => void act('send')}>{t('send')}</button> : null}
        {c.status === 'sent' && update ? <button className="btn success" disabled={busy} onClick={() => void act('sign')}>{t('markSigned')}</button> : null}
        {c.status === 'sent' && update ? <button className="btn" disabled={busy} onClick={() => void act('expire')}>{t('markExpired')}</button> : null}
        {c.status === 'signed_active' && update ? <><button className="btn" onClick={() => setModal('addendum')}>{t('addAddendum')}</button><button className="btn danger" onClick={() => setModal('terminate')}>{t('terminate')}</button><button className="btn" disabled={busy} onClick={() => void act('expire')}>{t('markExpired')}</button></> : null}
      </>} />
    <div className="grid g-2">
      <section className="card"><div className="card-h"><h2 className="sec">{t('versionN', { n: ver?.version_number ?? c.current_version })}</h2><span className="sub">{ver?.kind === 'addendum' ? t('addendum') : t('original')} · {ver ? fDate(ver.created_at) : ''}</span></div>
        {ver?.change_summary ? <div className="card-b"><Note>{ver.change_summary}</Note></div> : null}
        {ver ? <pre style={{ whiteSpace: 'pre-wrap', overflowWrap: 'anywhere', padding: 16, margin: 0, font: 'inherit' }}>{ver.body}</pre> : <div className="card-b"><Note kind="warn">{t('noVersion')}</Note></div>}
      </section>
      <aside className="card"><div className="card-h"><h2 className="sec">{t('data')}</h2></div><div className="card-b"><dl className="kv">
        <dt>{t('customer')}</dt><dd>{c.customer?.name ?? '—'}</dd><dt>{t('brand')}</dt><dd>{c.brand?.name ?? '—'}</dd><dt>{t('status')}</dt><dd><Chip kind={CONTRACT_CHIP[c.status]}>{t(`st_${c.status}`)}</Chip></dd>
        <dt>{t('currency')}</dt><dd>{c.currency}</dd><dt>{t('term')}</dt><dd>{fDate(c.starts_on)} – {fDate(c.ends_on)}</dd>
        <dt>{t('fee')}</dt><dd>{c.management_fee_percent == null ? '—' : `${c.management_fee_percent}%`}</dd><dt>{t('minFee')}</dt><dd>{c.management_fee_min_minor == null ? '—' : `${c.management_fee_min_minor} ${c.currency} (minor)`}</dd><dt>{t('hours')}</dt><dd>{c.included_hours ?? '—'}</dd>
        <dt>{t('created')}</dt><dd>{fDate(c.created_at)}</dd>{c.termination_reason ? <><dt>{t('terminationReason')}</dt><dd>{c.termination_reason}</dd></> : null}
      </dl></div></aside>
    </div>
    {editing ? <ContractForm contract={c} onClose={() => setEditing(false)} onConflict={refresh} onSaved={() => { setEditing(false); refresh(); }} /> : null}
    {modal ? <Modal open onClose={() => { setModal(null); setReason(''); setChangeSummary(''); }} title={modal === 'terminate' ? t('terminateTitle') : t('addAddendum')} footer={<><button className="btn" onClick={() => setModal(null)}>{t('cancel')}</button><button className={`btn ${modal === 'terminate' ? 'danger' : 'primary'}`} disabled={busy || !reason.trim()} onClick={() => void act(modal)}>{modal === 'terminate' ? t('confirmTerminate') : t('saveAddendum')}</button></>}>
      <label className="field full">{modal === 'terminate' ? t('terminationReason') : t('addendumBody')}<textarea className="input" rows={modal === 'terminate' ? 4 : 14} value={reason} onChange={(e) => setReason(e.target.value)} /></label>
      {modal === 'addendum' ? <label className="field full" style={{ marginTop: 10 }}>{t('changeSummary')}<input className="input" value={changeSummary} onChange={(e) => setChangeSummary(e.target.value)} /></label> : null}
    </Modal> : null}
  </>;
}

function ContractForm({ contract, onClose, onSaved, onConflict }: { contract?: Contract; onClose: () => void; onSaved: (c: Contract) => void; onConflict?: () => void }) {
  const { toast } = useApp();
  const { t } = useTranslation(NS);
  const { brands } = useLookups();
  const [customer, setCustomer] = useState(contract?.customer_id ?? '');
  const [brand, setBrand] = useState(contract?.brand_id ?? '');
  const [currency, setCurrency] = useState<Currency>(contract?.currency ?? 'PEN');
  const [starts, setStarts] = useState(contract?.starts_on?.slice(0, 10) ?? '');
  const [ends, setEnds] = useState(contract?.ends_on?.slice(0, 10) ?? '');
  const [fee, setFee] = useState(contract?.management_fee_percent == null ? '' : String(contract.management_fee_percent));
  const [minFee, setMinFee] = useState(contract?.management_fee_min_minor == null ? '' : String(contract.management_fee_min_minor));
  const [hours, setHours] = useState(contract?.included_hours == null ? '' : String(contract.included_hours));
  const [body, setBody] = useState(contract?.current_version_data?.body ?? '');
  const [summary, setSummary] = useState('');
  const [message, setMessage] = useState('');
  const [busy, setBusy] = useState(false);
  const submit = async (ev: FormEvent) => {
    ev.preventDefault(); setMessage('');
    if (!customer || !brand || !body.trim()) { setMessage(t('required')); return; }
    setBusy(true);
    const core = { customer_id: customer, brand_id: brand, currency, starts_on: starts || null, ends_on: ends || null,
      management_fee_percent: fee === '' ? null : Number(fee), management_fee_min_minor: minFee === '' ? null : Number(minFee), included_hours: hours === '' ? null : Number(hours), body: body.trim() };
    try {
      const saved = contract ? await contractsApi.update(contract.id, contract.version, { ...core, change_summary: summary || null } satisfies ContractUpdateInput) : await contractsApi.create(core satisfies ContractInput);
      toast(contract ? t('updated') : t('draftCreated'), saved.number); onSaved(saved);
    } catch (e) {
      if (isProblem(e) && e.status === 409) { onConflict?.(); setMessage(`${errorText(e)} ${t('reloadedRecord')}`); }
      else setMessage(isProblem(e) && e.status === 422 ? t('checkFieldsDot') : errorText(e));
    } finally { setBusy(false); }
  };
  return <Modal open wide onClose={onClose} title={contract ? t('editNumber', { number: contract.number }) : t('new')} sub={t('formSub')} bare>
    <form className="modal-b" onSubmit={(e) => void submit(e)}><div className="form-grid">
      <CustomerSearch value={customer} onChange={(id) => setCustomer(id ?? '')} />
      <label className="field">{t('brand')}<select className="select" value={brand} onChange={(e) => setBrand(e.target.value)}><option value="">{t('select')}</option>{brands.map((x) => <option key={x.id} value={x.id}>{x.name}</option>)}</select></label>
      <label className="field">{t('currency')}<select className="select" value={currency} onChange={(e) => setCurrency(e.target.value as Currency)}><option value="PEN">{t('penOption')}</option><option value="USD">{t('usdOption')}</option></select></label>
      <label className="field">{t('start')}<input className="input" type="date" value={starts} onChange={(e) => setStarts(e.target.value)} /></label>
      <label className="field">{t('end')}<input className="input" type="date" value={ends} onChange={(e) => setEnds(e.target.value)} /></label>
      <label className="field">{t('mgmtFee')}<input className="input" type="number" min="0" step="0.01" value={fee} onChange={(e) => setFee(e.target.value)} /></label>
      <label className="field">{t('minFeeMinor')}<input className="input" type="number" min="0" step="1" value={minFee} onChange={(e) => setMinFee(e.target.value)} /></label>
      <label className="field">{t('hours')}<input className="input" type="number" min="0" step="0.01" value={hours} onChange={(e) => setHours(e.target.value)} /></label>
      {contract ? <label className="field">{t('changeSummary')}<input className="input" value={summary} onChange={(e) => setSummary(e.target.value)} /></label> : null}
      <label className="field full">{t('body')}<textarea className="input" rows={16} value={body} onChange={(e) => setBody(e.target.value)} /></label>
    </div>
    <div style={{ marginTop: 8 }}><Note>{t('templatesSoon')}</Note></div><div className="err" role="alert">{message}</div>
    <div className="modal-f"><button type="button" className="btn" onClick={onClose}>{t('cancel')}</button><button type="submit" className="btn primary" disabled={busy}>{busy ? t('saving') : contract ? t('saveChanges') : t('createDraft')}</button></div></form>
  </Modal>;
}
