/**
 * Dominios de clientes contra la API real (M-DOM): tiles de resumen, listado con filtros y cursor,
 * registro de dominios, renovación, renovación automática y detalle con contactos editables.
 * Se usa como página #dominios y embebido en la ficha del cliente (`customerId`).
 */
import { useEffect, useMemo, useState, type FormEvent } from 'react';
import { useTranslation } from 'react-i18next';
import i18n from '../../../i18n';
import { isProblem, type Domain, type DomainFilters, type DomainHolder, type DomainInput, type DomainStatus } from '@hub/api';
import { useApp } from '../../../app/context';
import { useViewState } from '../../../app/storage';
import { filterParam, parseFilterParam } from '../../../app/filterParam';
import { Icon } from '../../../components/Icon';
import { Modal } from '../../../components/Modal';
import { EmptyState, Note, PageHead, SearchBox, Select, StatLine, Tabs, Toolbar } from '../../../components/ui';
import { errorText, fieldErrors, isUuid, useCan, useLoad } from '../clientes/shared';
import { DomTable } from '../operacion/DomTable';
import { DomainDetail } from './DomainDetail';
import { DomainOperationsQueue } from './DomainOperationsQueue';
import { CustomerField, RegistrarField } from './DomainFields';
import { domainsApi, useRegistrarAccounts } from './shared';

// Textos propios de la vista, co-ubicados en su espacio de nombres.
const NS = 'domain-list';
i18n.addResourceBundle('es', NS, {
  crumbOps: 'Operación',
  title: 'Dominios',
  sub: 'Fecha real del registrador y fecha comercial comunicada al cliente.',
  register: 'Registrar dominio',
  summaryError: 'No se pudo cargar el resumen:',
  retry: 'Reintentar',
  statTotal: 'Dominios',
  statExpiring: 'Expiran en 30 días',
  statExpired: 'Vencidos (en gracia)',
  statCompany: 'Titular: empresa',
  statNoAutoRenew: 'Sin renovación automática',
  loading: 'Cargando…',
  onPage: '{{n}} en esta página',
  searchPh: 'Dominio…',
  searchLabel: 'Buscar dominios',
  registrar: 'Registrador',
  allRegistrars: 'Todos los registradores',
  holder: 'Titular',
  anyHolder: 'Cualquier titular',
  company: 'Empresa',
  customer: 'Cliente',
  status: 'Estado',
  anyStatus: 'Cualquier estado',
  active: 'Activo',
  expired: 'Vencido',
  loadError: 'No se pudo cargar el listado:',
  loadingDomains: 'Cargando dominios…',
  emptyFiltered: 'Sin dominios que coincidan',
  empty: 'Sin dominios',
  emptyFilteredText: 'Ningún dominio coincide con los filtros.',
  emptyEmbedded: 'Este cliente no tiene dominios registrados con nosotros.',
  emptyAll: 'Aún no hay dominios registrados.',
  clearFilters: 'Limpiar filtros',
  prev: 'Anterior',
  next: 'Siguiente',
  invalidName: 'Ingrese un dominio válido (ej. empresa.com.pe).',
  registered: 'Dominio registrado',
  checkFields: 'Revise los campos marcados.',
  dialogSub: 'Alta manual de un dominio de cliente.',
  fieldName: 'Dominio*',
  namePh: 'ejemplo.pe',
  fieldExpires: 'Vence (real)',
  fieldAutoRenew: 'Renovación automática',
  yes: 'Sí',
  no: 'No',
  cancel: 'Cancelar',
  registering: 'Registrando…',
  submit: 'Registrar',
  tabDomains: 'Dominios',
  tabOperations: 'Operaciones',
  sectionsLabel: 'Secciones de dominios',
}, true, true);
i18n.addResourceBundle('en', NS, {
  crumbOps: 'Operations',
  title: 'Domains',
  sub: 'Actual registrar date and the commercial date communicated to the customer.',
  register: 'Register domain',
  summaryError: 'The summary could not be loaded:',
  retry: 'Retry',
  statTotal: 'Domains',
  statExpiring: 'Expiring within 30 days',
  statExpired: 'Expired (in grace period)',
  statCompany: 'Holder: company',
  statNoAutoRenew: 'Without auto-renewal',
  loading: 'Loading…',
  onPage: '{{n}} on this page',
  searchPh: 'Domain…',
  searchLabel: 'Search domains',
  registrar: 'Registrar',
  allRegistrars: 'All registrars',
  holder: 'Holder',
  anyHolder: 'Any holder',
  company: 'Company',
  customer: 'Customer',
  status: 'Status',
  anyStatus: 'Any status',
  active: 'Active',
  expired: 'Expired',
  loadError: 'The list could not be loaded:',
  loadingDomains: 'Loading domains…',
  emptyFiltered: 'No matching domains',
  empty: 'No domains',
  emptyFilteredText: 'No domain matches the filters.',
  emptyEmbedded: 'This customer has no domains registered with us.',
  emptyAll: 'No domains registered yet.',
  clearFilters: 'Clear filters',
  prev: 'Previous',
  next: 'Next',
  invalidName: 'Enter a valid domain (e.g. company.com.pe).',
  registered: 'Domain registered',
  checkFields: 'Check the highlighted fields.',
  dialogSub: 'Manually add a customer domain.',
  fieldName: 'Domain*',
  namePh: 'example.pe',
  fieldExpires: 'Expires (actual)',
  fieldAutoRenew: 'Auto-renewal',
  yes: 'Yes',
  no: 'No',
  cancel: 'Cancel',
  registering: 'Registering…',
  submit: 'Register',
  tabDomains: 'Domains',
  tabOperations: 'Operations',
  sectionsLabel: 'Domain sections',
}, true, true);

const PER = 25;
const NF = new Intl.NumberFormat('es-PE');

export default function DomainList({ param, customerId }: { param?: string | null; customerId?: string }) {
  const { t } = useTranslation(NS);
  const embedded = !!customerId;
  const can = useCan();
  const ns = embedded ? `dom.c.${customerId}` : 'dom.api';
  const [q, setQ] = useViewState(`${ns}.q`, '');
  const [reg, setReg] = useViewState(`${ns}.reg`, '');
  const [tit, setTit] = useViewState(`${ns}.tit`, '');
  const [d30, setD30] = useViewState(`${ns}.30`, false);
  const [st, setSt] = useViewState(`${ns}.st`, '');
  const [cursor, setCursor] = useState<string | null>(null);
  const [openId, setOpenId] = useState<string | null>(isUuid(param) ? param : null);
  const [creating, setCreating] = useState(false);
  const [tab, setTab] = useViewState<'dominios' | 'operaciones'>(`${ns}.tab`, 'dominios');
  const canOps = can('domains.operation.view');
  const registrars = useRegistrarAccounts();

  useEffect(() => {
    if (!param) return;
    const f = parseFilterParam(param);
    if (f) {
      // Token de filtro (f~clave=valor) desde un tile: reemplaza los filtros de la lista.
      setQ(f.q ?? '');
      setReg(f.reg ?? '');
      setTit(f.tit ?? '');
      setD30(f.d30 === '1');
      setSt(f.st ?? '');
    } else if (isUuid(param)) setOpenId(param);
    else setQ(param);
    setCursor(null);
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [param]);

  const filter = useMemo<DomainFilters>(() => ({ search: q.trim() || undefined, provider_account_id: reg || undefined, holder: tit as DomainHolder | '', status: st as DomainStatus | '', expiring_30d: d30 || undefined, customer_id: customerId }), [q, reg, tit, st, d30, customerId]);
  const res = useLoad(() => domainsApi.list({ filter, size: PER, cursor }), [filter, cursor]);
  const summary = useLoad(() => (embedded ? Promise.resolve(null) : domainsApi.summary()), [embedded]);
  const rows = res.data?.data ?? [];
  const meta = res.data?.meta;
  const filtered = !!(q || reg || tit || st || d30);

  const reloadAll = () => {
    res.reload();
    summary.reload();
  };
  const upd = <T,>(f: (v: T) => void) => (v: T) => {
    f(v);
    setCursor(null);
  };
  const clear = () => {
    setQ('');
    setReg('');
    setTit('');
    setD30(false);
    setSt('');
    setCursor(null);
  };
  const s = summary.data;
  const dash = (n: number | undefined) => (n === undefined ? '—' : NF.format(n));

  return (
    <>
      {embedded ? null : (
        <PageHead
          crumbs={[[t('crumbOps'), 'dominios'], [t('title')]]}
          title={t('title')}
          sub={t('sub')}
          actions={
            can('domains.domain.create') ? (
              <button type="button" className="btn primary" onClick={() => setCreating(true)}>
                <Icon name="plus" size="sm" />
                {t('register')}
              </button>
            ) : undefined
          }
        />
      )}
      {!embedded && canOps ? (
        <Tabs
          tabs={[{ id: 'dominios', label: t('tabDomains') }, { id: 'operaciones', label: t('tabOperations') }]}
          value={tab}
          onChange={setTab}
          label={t('sectionsLabel')}
          style={{ marginBottom: 14 }}
        />
      ) : null}
      {tab === 'operaciones' && !embedded ? (
        <DomainOperationsQueue onOpenDomain={(id) => { setTab('dominios'); setOpenId(id); }} />
      ) : (
      <>
      {embedded ? null : (
        <div className="card" style={{ marginBottom: 16 }}>
          {summary.error ? (
            <div className="card-b">
              <Note kind="warn" icon="tri" role="alert">
                {t('summaryError')} {errorText(summary.error)}{' '}
                <button type="button" className="btn sm" onClick={summary.reload}>{t('retry')}</button>
              </Note>
            </div>
          ) : (
            <StatLine
              items={[
                { label: t('statTotal'), value: dash(s?.total), to: 'dominios', param: filterParam({}) },
                { label: t('statExpiring'), value: dash(s?.expiring_30d), tone: 'high', to: 'dominios', param: filterParam({ d30: '1' }) },
                { label: t('statExpired'), value: dash(s?.expired), tone: 'danger', to: 'dominios', param: filterParam({ st: 'expired' }) },
                { label: t('statCompany'), value: dash(s?.holder_company), to: 'dominios', param: filterParam({ tit: 'company' }) },
                { label: t('statNoAutoRenew'), value: dash(s?.no_auto_renew) },
              ]}
            />
          )}
        </div>
      )}
      <section className="card">
        {embedded ? <div className="card-h"><h2 className="sec">{t('title')}</h2></div> : null}
        <Toolbar count={res.loading ? t('loading') : t('onPage', { n: `${rows.length}${meta?.has_more ? '+' : ''}` })}>
          <SearchBox value={q} onChange={upd(setQ)} placeholder={t('searchPh')} label={t('searchLabel')} />
          {embedded ? null : registrars.denied ? null : (
            <Select value={reg} onChange={upd(setReg)} label={t('registrar')} options={[['', t('allRegistrars')], ...registrars.options.map((o): [string, string] => [o.id, o.label])]} />
          )}
          <Select value={tit} onChange={upd(setTit)} label={t('holder')} options={[['', t('anyHolder')], ['company', t('company')], ['customer', t('customer')]]} />
          <Select value={st} onChange={upd(setSt)} label={t('status')} options={[['', t('anyStatus')], ['active', t('active')], ['expired', t('expired')]]} />
          <label className="check">
            <input type="checkbox" checked={d30} onChange={(e) => upd(setD30)(e.target.checked)} />
            {t('statExpiring')}
          </label>
          {embedded && can('domains.domain.create') ? (
            <button type="button" className="btn sm" onClick={() => setCreating(true)}>
              <Icon name="plus" size="sm" />
              {t('register')}
            </button>
          ) : null}
        </Toolbar>
        {res.error ? (
          <div className="card-b">
            <Note kind="warn" icon="tri" role="alert">
              {t('loadError')} {errorText(res.error)}{' '}
              <button type="button" className="btn sm" onClick={res.reload}>{t('retry')}</button>
            </Note>
          </div>
        ) : !res.data && res.loading ? (
          <div className="card-b">{t('loadingDomains')}</div>
        ) : !rows.length ? (
          <EmptyState
            title={filtered ? t('emptyFiltered') : t('empty')}
            text={filtered ? t('emptyFilteredText') : embedded ? t('emptyEmbedded') : t('emptyAll')}
            action={filtered ? <button type="button" className="btn sm" onClick={clear}>{t('clearFilters')}</button> : undefined}
          />
        ) : (
          <>
            <DomTable list={rows} compact={embedded} onOpen={(d) => setOpenId(d.id)} onChanged={reloadAll} onConflict={reloadAll} />
            <div className="card-b" style={{ display: 'flex', justifyContent: 'flex-end', gap: 8 }}>
              <button type="button" className="btn sm" disabled={res.loading || !meta?.prev_cursor} onClick={() => setCursor(meta?.prev_cursor ?? null)}>
                <Icon name="cl" size="sm" />
                {t('prev')}
              </button>
              <button type="button" className="btn sm" disabled={res.loading || !meta?.next_cursor} onClick={() => setCursor(meta?.next_cursor ?? null)}>
                {t('next')}
                <Icon name="cr" size="sm" />
              </button>
            </div>
          </>
        )}
      </section>
      </>
      )}
      {openId ? <DomainDetail id={openId} onClose={() => setOpenId(null)} onChanged={reloadAll} /> : null}
      {creating ? (
        <NewDomainDialog
          customerId={customerId}
          registrars={registrars}
          onClose={() => setCreating(false)}
          onCreated={(d) => {
            setCreating(false);
            setCursor(null);
            reloadAll();
            setOpenId(d.id);
          }}
        />
      ) : null}
    </>
  );
}

function NewDomainDialog({ customerId, registrars, onClose, onCreated }: { customerId?: string; registrars: ReturnType<typeof useRegistrarAccounts>; onClose: () => void; onCreated: (d: Domain) => void }) {
  const { t } = useTranslation(NS);
  const { toast } = useApp();
  const [name, setName] = useState('');
  const [customer, setCustomer] = useState(customerId ?? '');
  const [account, setAccount] = useState('');
  const [holder, setHolder] = useState<DomainHolder>('customer');
  const [expires, setExpires] = useState('');
  const [auto, setAuto] = useState('1');
  const [busy, setBusy] = useState(false);
  const [message, setMessage] = useState('');
  const [errs, setErrs] = useState<Record<string, string>>({});

  const submit = async (ev: FormEvent) => {
    ev.preventDefault();
    setMessage('');
    setErrs({});
    const n = name.trim().toLowerCase();
    if (!/^[a-z0-9-]+(\.[a-z0-9-]+)+$/.test(n)) {
      setMessage(t('invalidName'));
      return;
    }
    const input: DomainInput = {
      name: n,
      holder,
      customer_id: customer || null,
      provider_account_id: account || null,
      registry_expires_at: expires || null,
      auto_renew: auto === '1',
    };
    setBusy(true);
    try {
      const d = await domainsApi.create(input);
      toast(t('registered'), d.name);
      onCreated(d);
    } catch (e) {
      setErrs(fieldErrors(e));
      setMessage(isProblem(e) && e.status === 422 ? t('checkFields') : errorText(e));
    } finally {
      setBusy(false);
    }
  };
  const err = (k: string) => (errs[k] ? <span className="err" role="alert">{errs[k]}</span> : null);

  return (
    <Modal open wide onClose={onClose} title={t('register')} sub={t('dialogSub')} bare>
      <form className="modal-b" onSubmit={(e) => void submit(e)}>
        <div className="form-grid">
          <label className="field full">{t('fieldName')}<input className="input mono" required placeholder={t('namePh')} value={name} onChange={(e) => setName(e.target.value)} />{err('name')}</label>
          <CustomerField value={customer} disabled={!!customerId} onChange={setCustomer} error={err('customer_id')} />
          <RegistrarField value={account} onChange={setAccount} registrars={registrars} error={err('provider_account_id')} />
          <label className="field">{t('holder')}
            <select className="select" value={holder} onChange={(e) => setHolder(e.target.value as DomainHolder)}>
              <option value="customer">{t('customer')}</option>
              <option value="company">{t('company')}</option>
            </select>
            {err('holder')}
          </label>
          <label className="field">{t('fieldExpires')}<input className="input" type="date" value={expires} onChange={(e) => setExpires(e.target.value)} />{err('registry_expires_at')}</label>
          <label className="field">{t('fieldAutoRenew')}
            <select className="select" value={auto} onChange={(e) => setAuto(e.target.value)}>
              <option value="1">{t('yes')}</option>
              <option value="0">{t('no')}</option>
            </select>
          </label>
        </div>
        <div className="err" role="alert">{message}</div>
        <div className="modal-f">
          <button type="button" className="btn" onClick={onClose}>{t('cancel')}</button>
          <button type="submit" className="btn primary" disabled={busy}>{busy ? t('registering') : t('submit')}</button>
        </div>
      </form>
    </Modal>
  );
}
