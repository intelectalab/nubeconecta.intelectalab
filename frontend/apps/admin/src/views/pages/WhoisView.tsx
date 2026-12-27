import { useTranslation } from 'react-i18next';
import i18n from '../../i18n';
import { useState } from 'react';
import type { WhoisResult, WhoisUsage } from '@hub/api';
import { href } from '../../app/routeMeta';
import { useApp } from '../../app/context';
import { NEW } from '../../app/useCreateIntent';
import type { ViewProps } from '../../app/routes';
import { DataTable, type Column } from '../../components/DataTable';
import { Icon } from '../../components/Icon';
import { Chip, EmptyState, Kv, Note, PageHead, SearchBox, Select, Toolbar } from '../../components/ui';
import { errorText, fDate, fDateTime, LIVE, moneyMinor, useCan, useLoad } from './clientes/shared';
import { domainsApi } from './dominios/shared';

// Textos propios de la vista, co-ubicados en su espacio de nombres.
const NS = 'whois-view';
i18n.addResourceBundle('es', NS, {
  stAvailable: 'Disponible',
  stRegistered: 'Ocupado',
  stReserved: 'Reservado',
  stUnknown: 'Sin respuesta',
  stUnsupported: 'Extensión no vendida',
  stRateLimited: 'Límite alcanzado',
  stCaptcha: 'Pidió verificación',
  kindAvailability: 'Disponibilidad',
  kindWhois: 'WHOIS',
  kindSuggestions: 'Sugerencias',
  operation: 'Operación',
  title: 'Buscar dominios',
  sub: 'Escriba un nombre para ver en qué extensiones está libre, o un dominio completo para ver quién lo administra y cuándo vence.',
  demo: 'La consulta funciona con el sistema conectado; en la demostración no hay datos.',
  nameOrDomain: 'Nombre o dominio',
  placeholder: 'miempresa o miempresa.com',
  checking: 'Consultando…',
  check: 'Consultar',
  noResults: 'Sin resultados',
  noResultsText: 'No hay extensiones activas en el catálogo. Escriba el dominio completo.',
  pricePerYear: '{{price}} + IGV por año',
  openInDomains: 'Abrir en Dominios',
  quote: 'Cotizar',
  alreadyOurs: 'Este dominio ya está en su sistema',
  noAnswer: 'El registro no respondió. No lo dé por libre: vuelva a consultar en unos minutos.',
  registrar: 'Registrador',
  registeredOn: 'Registrado',
  expires: 'Vence',
  nameservers: 'Servidores DNS',
  registryStatus: 'Estado en el registro',
  active: 'Activo',
  no: 'No',
  date: 'Fecha',
  domain: 'Dominio',
  query: 'Consulta',
  result: 'Resultado',
  visitor: 'Visitante',
  onlyVisitor: 'Ver solo sus consultas',
  origin: 'Origen',
  cached: 'Guardado',
  registry: 'Registro',
  usageTitle: 'Búsquedas hechas en sus webs',
  noPersonal: 'sin dirección IP ni datos personales',
  searchDomain: 'Buscar dominio consultado',
  allResults: 'Todos los resultados',
  removeVisitor: 'Quitar visitante {{id}}',
  retry: 'Reintentar',
  loading: 'Cargando…',
  noSearches: 'Sin búsquedas',
  noSearchesText: 'Aquí verá lo que sus visitantes buscan cuando ponga el buscador WHOIS en su web.',
  caption: 'Búsquedas de dominios',
  prev: 'Anterior',
  next: 'Siguiente',
}, true, true);
i18n.addResourceBundle('en', NS, {
  stAvailable: 'Available',
  stRegistered: 'Taken',
  stReserved: 'Reserved',
  stUnknown: 'No response',
  stUnsupported: 'Extension not sold',
  stRateLimited: 'Limit reached',
  stCaptcha: 'Verification requested',
  kindAvailability: 'Availability',
  kindWhois: 'WHOIS',
  kindSuggestions: 'Suggestions',
  operation: 'Operations',
  title: 'Find domains',
  sub: 'Enter a name to see which extensions are free, or a full domain to see who manages it and when it expires.',
  demo: 'Lookups work with the system connected; the demo has no data.',
  nameOrDomain: 'Name or domain',
  placeholder: 'mycompany or mycompany.com',
  checking: 'Checking…',
  check: 'Check',
  noResults: 'No results',
  noResultsText: 'There are no active extensions in the catalog. Enter the full domain.',
  pricePerYear: '{{price}} + IGV per year',
  openInDomains: 'Open in Domains',
  quote: 'Quote',
  alreadyOurs: 'This domain is already in your system',
  noAnswer: 'The registry did not respond. Do not assume it is free: check again in a few minutes.',
  registrar: 'Registrar',
  registeredOn: 'Registered',
  expires: 'Expires',
  nameservers: 'DNS servers',
  registryStatus: 'Registry status',
  active: 'Active',
  no: 'No',
  date: 'Date',
  domain: 'Domain',
  query: 'Query',
  result: 'Result',
  visitor: 'Visitor',
  onlyVisitor: 'Show only their lookups',
  origin: 'Source',
  cached: 'Cached',
  registry: 'Registry',
  usageTitle: 'Searches made on your websites',
  noPersonal: 'no IP address or personal data',
  searchDomain: 'Search looked-up domain',
  allResults: 'All results',
  removeVisitor: 'Remove visitor {{id}}',
  retry: 'Retry',
  loading: 'Loading…',
  noSearches: 'No searches',
  noSearchesText: 'Here you will see what your visitors search once you add the WHOIS search box to your website.',
  caption: 'Domain searches',
  prev: 'Previous',
  next: 'Next',
}, true, true);

// [clave de traducción, color]
const STATUS: Record<string, [string, string]> = {
  available: ['stAvailable', 'ok'], registered: ['stRegistered', 'warn'], reserved: ['stReserved', 'warn'], unknown: ['stUnknown', ''],
  unsupported: ['stUnsupported', ''], rate_limited: ['stRateLimited', 'err'], captcha_required: ['stCaptcha', ''],
};
const KIND: Record<WhoisUsage['query_kind'], string> = { availability: 'kindAvailability', whois: 'kindWhois', suggestions: 'kindSuggestions' };

/** P-DOM-08 · Consulta WHOIS propia y uso del buscador de las webs. */
export default function WhoisView({ param }: ViewProps) {
  const { t } = useTranslation(NS);
  const can = useCan();
  const canUsage = can('domains.whois_lookup.view');
  const [q, setQ] = useState(param ?? '');
  const [busy, setBusy] = useState(false);
  const [msg, setMsg] = useState<string | null>(null);
  const [res, setRes] = useState<WhoisResult[] | null>(null);

  const search = async () => {
    const domain = q.trim().toLowerCase().replace(/^https?:\/\//, '').replace(/^www\./, '').replace(/\/.*$/, '');
    if (!domain) return;
    setBusy(true);
    setMsg(null);
    try {
      setRes(await domainsApi.whois(domain));
    } catch (e) {
      setRes(null);
      setMsg(errorText(e));
    } finally {
      setBusy(false);
    }
  };

  return (
    <>
      <PageHead crumbs={[[t('operation'), 'inicio'], [t('title')]]} title={t('title')} sub={t('sub')} />
      {!LIVE ? <Note style={{ marginBottom: 12 }}>{t('demo')}</Note> : null}
      <form className="card card-b" style={{ display: 'flex', gap: 10, alignItems: 'end', flexWrap: 'wrap', paddingTop: 16 }} onSubmit={(e) => { e.preventDefault(); void search(); }}>
        <label className="field" style={{ flex: '1 1 280px' }}>
          {t('nameOrDomain')}
          <input className="input" value={q} onChange={(e) => setQ(e.target.value)} placeholder={t('placeholder')} autoComplete="off" spellCheck={false} />
        </label>
        <button type="submit" className="btn primary" disabled={busy || !q.trim() || !LIVE}>{busy ? t('checking') : t('check')}</button>
      </form>
      {msg ? <Note kind="warn" role="alert" style={{ marginTop: 12 }}>{msg}</Note> : null}
      {res ? <div className="stack" style={{ marginTop: 16 }} aria-live="polite">{res.length ? res.map((r) => <Result key={r.domain} r={r} />) : <EmptyState title={t('noResults')} text={t('noResultsText')} />}</div> : null}
      {canUsage && LIVE ? <Usage /> : null}
    </>
  );
}

function Result({ r }: { r: WhoisResult }) {
  const { t } = useTranslation(NS);
  const { allowed } = useApp();
  const can = useCan();
  const [label, kind] = STATUS[r.status];
  const w = r.whois;
  return (
    <section className="card">
      <div className="card-h">
        <h2 className="sec mono">{r.domain}</h2>
        <Chip kind={kind}>{t(label)}</Chip>
        {r.price && r.status === 'available' ? <b>{t('pricePerYear', { price: moneyMinor(r.price.register_minor, r.price.currency) })}</b> : null}
        <span style={{ marginLeft: 'auto', display: 'flex', gap: 8 }}>
          {r.managed ? <a className="btn sm" href={href('dominios', r.managed.id)}>{t('openInDomains')}</a> : null}
          {r.status === 'available' && allowed('cotizaciones') && can('sales.quote.create') ? <a className="btn sm primary" href={href('cotizaciones', NEW)}>{t('quote')}</a> : null}
        </span>
      </div>
      {r.managed || w || r.status === 'unknown' ? (
        <div className="card-b">
          {r.managed ? <Note icon="check" style={{ marginBottom: w ? 10 : 0 }}>{t('alreadyOurs')}{r.managed.customer ? <> · <a href={href('cliente', r.managed.customer.id)}>{r.managed.customer.name}</a></> : null}.</Note> : null}
          {r.status === 'unknown' ? <Note kind="warn" icon="tri">{t('noAnswer')}</Note> : null}
          {w ? (
            <Kv
              items={[
                [t('registrar'), w.registrar ?? '—'],
                [t('registeredOn'), fDate(w.created_at?.slice(0, 10))],
                [t('expires'), fDate(w.expires_at?.slice(0, 10))],
                [t('nameservers'), w.nameservers.length ? <span className="mono">{w.nameservers.join(', ')}</span> : '—'],
                [t('registryStatus'), w.status.join(', ') || '—'],
                ['DNSSEC', w.dnssec === null ? '—' : w.dnssec ? t('active') : t('no')],
              ]}
            />
          ) : null}
        </div>
      ) : null}
    </section>
  );
}

function Usage() {
  const { t } = useTranslation(NS);
  const [q, setQ] = useState('');
  const [result, setResult] = useState('');
  const [visitor, setVisitor] = useState('');
  const [cursor, setCursor] = useState<string | null>(null);
  const res = useLoad(() => domainsApi.whoisUsage({ q: q.trim() || undefined, cursor, size: 25, filter: { result: result || undefined, visitor_hash: visitor || undefined } }), [q, result, visitor, cursor]);
  const meta = res.data?.meta;
  const cols: Column<WhoisUsage>[] = [
    { key: 'f', header: t('date'), className: 'nw', render: (r) => fDateTime(r.created_at) },
    { key: 'd', header: t('domain'), className: 'mono', render: (r) => r.domain_name },
    { key: 'k', header: t('query'), render: (r) => t(KIND[r.query_kind]) },
    { key: 'r', header: t('result'), render: (r) => <Chip kind={STATUS[r.result]?.[1] ?? ''}>{STATUS[r.result] ? t(STATUS[r.result][0]) : r.result}</Chip> },
    { key: 'v', header: t('visitor'), render: (r) => <button type="button" className="btn ghost sm mono" title={t('onlyVisitor')} onClick={() => { setVisitor(r.visitor_hash); setCursor(null); }}>{r.visitor_hash.slice(0, 8)}</button> },
    { key: 'o', header: t('origin'), render: (r) => (r.served_from_cache ? t('cached') : t('registry')) },
  ];
  return (
    <section className="card" style={{ marginTop: 22 }} aria-labelledby="hUso">
      <div className="card-h"><h2 className="sec" id="hUso">{t('usageTitle')}</h2><span className="sub">{t('noPersonal')}</span></div>
      <Toolbar>
        <SearchBox value={q} onChange={(v) => { setQ(v); setCursor(null); }} label={t('searchDomain')} placeholder={t('domain')} />
        <Select label={t('result')} value={result} onChange={(v) => { setResult(v); setCursor(null); }} options={[['', t('allResults')], ...Object.entries(STATUS).map(([k, v]) => [k, t(v[0])] as [string, string])]} />
        {visitor ? <button type="button" className="btn sm" onClick={() => { setVisitor(''); setCursor(null); }}>{t('removeVisitor', { id: visitor.slice(0, 8) })}</button> : null}
      </Toolbar>
      {res.error ? <Note kind="warn" role="alert" style={{ margin: 12 }}>{errorText(res.error)} <button type="button" className="btn sm" onClick={res.reload}>{t('retry')}</button></Note>
        : res.loading && !res.data ? <p className="sub" style={{ margin: 16 }}>{t('loading')}</p>
        : !res.data?.data.length ? <EmptyState title={t('noSearches')} text={t('noSearchesText')} />
        : <DataTable rows={res.data.data} rowKey={(r) => r.id} caption={t('caption')} columns={cols} />}
      {meta && (meta.next_cursor || meta.prev_cursor) ? (
        <div className="card-f">
          <button type="button" className="btn sm" disabled={!meta.prev_cursor} onClick={() => setCursor(meta.prev_cursor)}><Icon name="cl" size="sm" />{t('prev')}</button>
          <button type="button" className="btn sm" disabled={!meta.next_cursor} onClick={() => setCursor(meta.next_cursor)}>{t('next')}<Icon name="cr" size="sm" /></button>
        </div>
      ) : null}
    </section>
  );
}
