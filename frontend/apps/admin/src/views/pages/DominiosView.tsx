/**
 * Vista «dominios» (#dominios/<búsqueda>) — dominios de clientes (vDominios del prototipo l.1808).
 */
import { useEffect, useMemo } from 'react';
import { useTranslation } from 'react-i18next';
import i18n from '../../i18n';
import { ClientDatalist } from '../../app/actions';
import { useApp } from '../../app/context';
import { useViewState } from '../../app/storage';
import { filterParam, parseFilterParam } from '../../app/filterParam';
import type { ViewProps } from '../../app/routes';
import { Icon } from '../../components/Icon';
import { EmptyState, PageHead, Pager, SearchBox, Select, StatLine, Toolbar } from '../../components/ui';
import { addD, CBY, diffD, domains, fD, fDom, findClient, NF0, norm, TODAY } from '../../data';
import type { Domain } from '../../data';
import { MockDomTable as DomTable } from './operacion/DomTable';
import { LIVE } from './clientes/shared';
import DomainList from './dominios/DomainList';

const NS = 'dominios-view';
i18n.addResourceBundle('es', NS, {
  sub: 'Fecha real del registrador y fecha comercial comunicada al cliente (15 días antes).',
  register: 'Registrar dominio',
  domain: 'Dominio',
  domainPh: 'ejemplo.pe',
  customer: 'Cliente',
  customerPh: 'Escriba para buscar…',
  registrar: 'Registrador',
  holder: 'Titular',
  holderCustomer: 'Cliente',
  holderCompany: 'Empresa',
  years: 'Años',
  autoRenew: 'Renovación automática',
  yes: 'Sí',
  no: 'No',
  submit: 'Registrar',
  errDomain: 'Ingrese un dominio válido (ej. empresa.com.pe).',
  errExists: 'Ese dominio ya está registrado.',
  errCustomer: 'Seleccione un cliente existente.',
  toastTitle: 'Dominio registrado',
  toastText: '{{domain}} · vence {{date}}',
  statDomains: 'Dominios',
  statExpiring: 'Expiran en 30 días',
  statExpired: 'Vencidos (en gracia)',
  statCompany: 'Titular: empresa',
  statNoAuto: 'Sin renovación automática',
  count_one: '{{n}} dominio',
  count_other: '{{n}} dominios',
  searchPh: 'Dominio o cliente…',
  searchLabel: 'Buscar dominios',
  allRegistrars: 'Todos los registradores',
  anyHolder: 'Cualquier titular',
  emptyTitle: 'Sin dominios',
  emptyText: 'Ningún dominio coincide con los filtros.',
  clear: 'Limpiar filtros',
}, true, true);
i18n.addResourceBundle('en', NS, {
  sub: 'Actual registrar date and commercial date communicated to the customer (15 days earlier).',
  register: 'Register domain',
  domain: 'Domain',
  domainPh: 'example.pe',
  customer: 'Customer',
  customerPh: 'Type to search…',
  registrar: 'Registrar',
  holder: 'Registrant',
  holderCustomer: 'Customer',
  holderCompany: 'Company',
  years: 'Years',
  autoRenew: 'Auto-renewal',
  yes: 'Yes',
  no: 'No',
  submit: 'Register',
  errDomain: 'Enter a valid domain (e.g. company.com.pe).',
  errExists: 'That domain is already registered.',
  errCustomer: 'Select an existing customer.',
  toastTitle: 'Domain registered',
  toastText: '{{domain}} · expires {{date}}',
  statDomains: 'Domains',
  statExpiring: 'Expiring in 30 days',
  statExpired: 'Expired (in grace period)',
  statCompany: 'Registrant: company',
  statNoAuto: 'No auto-renewal',
  count_one: '{{n}} domain',
  count_other: '{{n}} domains',
  searchPh: 'Domain or customer…',
  searchLabel: 'Search domains',
  allRegistrars: 'All registrars',
  anyHolder: 'Any registrant',
  emptyTitle: 'No domains',
  emptyText: 'No domains match the filters.',
  clear: 'Clear filters',
}, true, true);

const PER = 25;
const REGS = ['Namecheap', 'NameSilo', 'PoloDomains'];

export default function DominiosView(props: ViewProps) {
  return LIVE ? <DomainList param={props.param} /> : <DominiosDemoView {...props} />;
}

function DominiosDemoView({ param }: ViewProps) {
  const { t } = useTranslation(NS);
  const { t: tc } = useTranslation();
  const { brand, dataVersion, dialogs, toast, refresh } = useApp();
  const [q, setQ] = useViewState('dom.q', '');
  const [reg, setReg] = useViewState('dom.reg', '');
  const [tit, setTit] = useViewState('dom.tit', '');
  const [d30, setD30] = useViewState('dom.30', false);
  const [page, setPage] = useViewState('dom.page', 0);

  useEffect(() => {
    if (!param) return;
    const f = parseFilterParam(param);
    if (f) {
      setQ(f.q ?? '');
      setReg(f.reg ?? '');
      setTit(f.tit === 'company' ? 'Empresa' : f.tit === 'customer' ? 'Cliente' : (f.tit ?? ''));
      setD30(f.d30 === '1');
    } else setQ(param);
    setPage(0);
  }, [param, setQ, setReg, setTit, setD30, setPage]);

  const all = useMemo(() => fDom(brand), [brand, dataVersion]);
  const rows = useMemo(() => {
    const n = norm(q);
    return all
      .filter((d) => (!n || d.d.includes(n) || norm(CBY[d.cid].name).includes(n)) && (!reg || d.reg === reg) && (!tit || d.tit === tit) && (!d30 || diffD(d.real, TODAY) <= 30))
      .sort((a, b) => a.real.getTime() - b.real.getTime());
  }, [all, q, reg, tit, d30, dataVersion]);
  const pages = Math.max(1, Math.ceil(rows.length / PER));
  const pg = Math.min(page, pages - 1);
  const e30 = all.filter((d) => {
    const n = diffD(d.real, TODAY);
    return n >= 0 && n <= 30;
  }).length;

  const upd =
    <T,>(f: (v: T) => void) =>
    (v: T) => {
      f(v);
      setPage(0);
    };
  const clear = () => {
    setQ('');
    setReg('');
    setTit('');
    setD30(false);
    setPage(0);
  };

  const newDomain = () =>
    dialogs.form({
      title: t('register'),
      fields: [
        { id: 'd', label: t('domain'), req: true, ph: t('domainPh') },
        { id: 'c', label: t('customer'), req: true, ph: t('customerPh'), list: 'dlClients' },
        { id: 'reg', label: t('registrar'), type: 'select', options: ['PoloDomains', 'Namecheap', 'NameSilo'], value: 'Namecheap' },
        { id: 'tit', label: t('holder'), type: 'select', options: [['Cliente', t('holderCustomer')], ['Empresa', t('holderCompany')]], value: 'Cliente' },
        { id: 'y', label: t('years'), type: 'select', options: ['1', '2', '3', '5'], value: '1' },
        { id: 'auto', label: t('autoRenew'), type: 'select', options: [['1', t('yes')], ['0', t('no')]], value: '1' },
      ],
      submit: t('submit'),
      validate: (v) =>
        !/^[a-z0-9-]+(\.[a-z]{2,}){1,2}$/i.test(v.d.trim())
          ? t('errDomain')
          : domains.some((x) => x.d === v.d.trim().toLowerCase())
            ? t('errExists')
            : !findClient(v.c)
              ? t('errCustomer')
              : null,
      onSubmit: (v) => {
        const c = findClient(v.c);
        if (!c) return;
        const real = addD(TODAY, 365 * +v.y);
        const d: Domain = { id: 'DM-' + (domains.length + 1), d: v.d.trim().toLowerCase(), cid: c.id, reg: v.reg, real, com: addD(real, -15), tit: v.tit as Domain['tit'], auto: v.auto === '1', ns: 'ns1/ns2.nubeconecta.pe' };
        domains.unshift(d);
        c.domains.unshift(d);
        setQ(d.d);
        setPage(0);
        toast(t('toastTitle'), t('toastText', { domain: d.d, date: fD(real) }));
        refresh();
      },
    });

  return (
    <>
      <ClientDatalist />
      <PageHead
        crumbs={[[tc('nav.groups.Operación'), 'dominios'], [tc('nav.routes.dominios')]]}
        title={tc('nav.routes.dominios')}
        sub={t('sub')}
        actions={
          <button type="button" className="btn primary" onClick={newDomain}>
            <Icon name="plus" size="sm" />
            {t('register')}
          </button>
        }
      />
      <div className="card" style={{ marginBottom: 16 }}>
        <StatLine
          items={[
            { label: t('statDomains'), value: NF0.format(all.length), to: 'dominios', param: filterParam({}) },
            { label: t('statExpiring'), value: e30, tone: 'high', to: 'dominios', param: filterParam({ d30: '1' }) },
            { label: t('statExpired'), value: all.filter((d) => diffD(d.real, TODAY) < 0).length, tone: 'danger' },
            { label: t('statCompany'), value: all.filter((d) => d.tit === 'Empresa').length, to: 'dominios', param: filterParam({ tit: 'company' }) },
            { label: t('statNoAuto'), value: all.filter((d) => !d.auto).length },
          ]}
        />
      </div>
      <section className="card">
        <Toolbar count={t('count', { count: rows.length, n: NF0.format(rows.length) })}>
          <SearchBox value={q} onChange={upd(setQ)} placeholder={t('searchPh')} label={t('searchLabel')} />
          <Select value={reg} onChange={upd(setReg)} label={t('registrar')} options={[['', t('allRegistrars')], ...REGS.map((r): [string, string] => [r, r])]} />
          <Select value={tit} onChange={upd(setTit)} label={t('holder')} options={[['', t('anyHolder')], ['Empresa', t('holderCompany')], ['Cliente', t('holderCustomer')]]} />
          <label className="check">
            <input type="checkbox" checked={d30} onChange={(e) => upd(setD30)(e.target.checked)} />
            {t('statExpiring')}
          </label>
        </Toolbar>
        {rows.length ? (
          <>
            <DomTable list={rows.slice(pg * PER, (pg + 1) * PER)} />
            <Pager page={pg} total={rows.length} per={PER} onPage={setPage} />
          </>
        ) : (
          <EmptyState
            title={t('emptyTitle')}
            text={t('emptyText')}
            action={
              <button type="button" className="btn sm" onClick={clear}>
                {t('clear')}
              </button>
            }
          />
        )}
      </section>
    </>
  );
}
