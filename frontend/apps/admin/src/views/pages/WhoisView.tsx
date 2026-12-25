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

const STATUS: Record<string, [string, string]> = {
  available: ['Disponible', 'ok'], registered: ['Ocupado', 'warn'], reserved: ['Reservado', 'warn'], unknown: ['Sin respuesta', ''],
  unsupported: ['Extensión no vendida', ''], rate_limited: ['Límite alcanzado', 'err'], captcha_required: ['Pidió verificación', ''],
};
const KIND: Record<WhoisUsage['query_kind'], string> = { availability: 'Disponibilidad', whois: 'WHOIS', suggestions: 'Sugerencias' };

/** P-DOM-08 · Consulta WHOIS propia y uso del buscador de las webs. */
export default function WhoisView({ param }: ViewProps) {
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
      <PageHead crumbs={[['Operación', 'inicio'], ['WHOIS de dominios']]} title="WHOIS de dominios" sub="Escriba un nombre para ver en qué extensiones está libre, o un dominio completo para ver quién lo administra y cuándo vence." />
      {!LIVE ? <Note style={{ marginBottom: 12 }}>La consulta funciona con el sistema conectado; en la demostración no hay datos.</Note> : null}
      <form className="card card-b" style={{ display: 'flex', gap: 10, alignItems: 'end', flexWrap: 'wrap', paddingTop: 16 }} onSubmit={(e) => { e.preventDefault(); void search(); }}>
        <label className="field" style={{ flex: '1 1 280px' }}>
          Nombre o dominio
          <input className="input" value={q} onChange={(e) => setQ(e.target.value)} placeholder="miempresa o miempresa.com" autoComplete="off" spellCheck={false} />
        </label>
        <button type="submit" className="btn primary" disabled={busy || !q.trim() || !LIVE}>{busy ? 'Consultando…' : 'Consultar'}</button>
      </form>
      {msg ? <Note kind="warn" role="alert" style={{ marginTop: 12 }}>{msg}</Note> : null}
      {res ? <div className="stack" style={{ marginTop: 16 }} aria-live="polite">{res.length ? res.map((r) => <Result key={r.domain} r={r} />) : <EmptyState title="Sin resultados" text="No hay extensiones activas en el catálogo. Escriba el dominio completo." />}</div> : null}
      {canUsage && LIVE ? <Usage /> : null}
    </>
  );
}

function Result({ r }: { r: WhoisResult }) {
  const { allowed } = useApp();
  const can = useCan();
  const [label, kind] = STATUS[r.status];
  const w = r.whois;
  return (
    <section className="card">
      <div className="card-h">
        <h2 className="sec mono">{r.domain}</h2>
        <Chip kind={kind}>{label}</Chip>
        {r.price && r.status === 'available' ? <b>{moneyMinor(r.price.register_minor, r.price.currency)} + IGV por año</b> : null}
        <span style={{ marginLeft: 'auto', display: 'flex', gap: 8 }}>
          {r.managed ? <a className="btn sm" href={href('dominios', r.managed.id)}>Abrir en Dominios</a> : null}
          {r.status === 'available' && allowed('cotizaciones') && can('sales.quote.create') ? <a className="btn sm primary" href={href('cotizaciones', NEW)}>Cotizar</a> : null}
        </span>
      </div>
      {r.managed || w || r.status === 'unknown' ? (
        <div className="card-b">
          {r.managed ? <Note icon="check" style={{ marginBottom: w ? 10 : 0 }}>Este dominio ya está en su sistema{r.managed.customer ? <> · <a href={href('cliente', r.managed.customer.id)}>{r.managed.customer.name}</a></> : null}.</Note> : null}
          {r.status === 'unknown' ? <Note kind="warn" icon="tri">El registro no respondió. No lo dé por libre: vuelva a consultar en unos minutos.</Note> : null}
          {w ? (
            <Kv
              items={[
                ['Registrador', w.registrar ?? '—'],
                ['Registrado', fDate(w.created_at?.slice(0, 10))],
                ['Vence', fDate(w.expires_at?.slice(0, 10))],
                ['Servidores DNS', w.nameservers.length ? <span className="mono">{w.nameservers.join(', ')}</span> : '—'],
                ['Estado en el registro', w.status.join(', ') || '—'],
                ['DNSSEC', w.dnssec === null ? '—' : w.dnssec ? 'Activo' : 'No'],
              ]}
            />
          ) : null}
        </div>
      ) : null}
    </section>
  );
}

function Usage() {
  const [q, setQ] = useState('');
  const [result, setResult] = useState('');
  const [visitor, setVisitor] = useState('');
  const [cursor, setCursor] = useState<string | null>(null);
  const res = useLoad(() => domainsApi.whoisUsage({ q: q.trim() || undefined, cursor, size: 25, filter: { result: result || undefined, visitor_hash: visitor || undefined } }), [q, result, visitor, cursor]);
  const meta = res.data?.meta;
  const cols: Column<WhoisUsage>[] = [
    { key: 'f', header: 'Fecha', className: 'nw', render: (r) => fDateTime(r.created_at) },
    { key: 'd', header: 'Dominio', className: 'mono', render: (r) => r.domain_name },
    { key: 'k', header: 'Consulta', render: (r) => KIND[r.query_kind] },
    { key: 'r', header: 'Resultado', render: (r) => <Chip kind={STATUS[r.result]?.[1] ?? ''}>{STATUS[r.result]?.[0] ?? r.result}</Chip> },
    { key: 'v', header: 'Visitante', render: (r) => <button type="button" className="btn ghost sm mono" title="Ver solo sus consultas" onClick={() => { setVisitor(r.visitor_hash); setCursor(null); }}>{r.visitor_hash.slice(0, 8)}</button> },
    { key: 'o', header: 'Origen', render: (r) => (r.served_from_cache ? 'Guardado' : 'Registro') },
  ];
  return (
    <section className="card" style={{ marginTop: 22 }} aria-labelledby="hUso">
      <div className="card-h"><h2 className="sec" id="hUso">Búsquedas hechas en sus webs</h2><span className="sub">sin dirección IP ni datos personales</span></div>
      <Toolbar>
        <SearchBox value={q} onChange={(v) => { setQ(v); setCursor(null); }} label="Buscar dominio consultado" placeholder="Dominio" />
        <Select label="Resultado" value={result} onChange={(v) => { setResult(v); setCursor(null); }} options={[['', 'Todos los resultados'], ...Object.entries(STATUS).map(([k, v]) => [k, v[0]] as [string, string])]} />
        {visitor ? <button type="button" className="btn sm" onClick={() => { setVisitor(''); setCursor(null); }}>Quitar visitante {visitor.slice(0, 8)}</button> : null}
      </Toolbar>
      {res.error ? <Note kind="warn" role="alert" style={{ margin: 12 }}>{errorText(res.error)} <button type="button" className="btn sm" onClick={res.reload}>Reintentar</button></Note>
        : res.loading && !res.data ? <p className="sub" style={{ margin: 16 }}>Cargando…</p>
        : !res.data?.data.length ? <EmptyState title="Sin búsquedas" text="Aquí verá lo que sus visitantes buscan cuando ponga el buscador WHOIS en su web." />
        : <DataTable rows={res.data.data} rowKey={(r) => r.id} caption="Búsquedas de dominios" columns={cols} />}
      {meta && (meta.next_cursor || meta.prev_cursor) ? (
        <div className="card-f">
          <button type="button" className="btn sm" disabled={!meta.prev_cursor} onClick={() => setCursor(meta.prev_cursor)}><Icon name="cl" size="sm" />Anterior</button>
          <button type="button" className="btn sm" disabled={!meta.next_cursor} onClick={() => setCursor(meta.next_cursor)}>Siguiente<Icon name="cr" size="sm" /></button>
        </div>
      ) : null}
    </section>
  );
}
