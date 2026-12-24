/**
 * Contratar desde el área del cliente: planes, dominios nuevos y dominios que hoy están en otra empresa.
 * Precios, disponibilidad y totales vienen del servidor; se paga en Mercado Pago y se vuelve aquí.
 */
import { useEffect, useRef, useState, type FormEvent, type ReactNode } from 'react';
import { Icon } from '@hub/ui';
import { isProblem, newIdempotencyKey, type CouponPreview, type DomainTransfer, type PortalStore, type StoreDomainQuote, type StorePlan, type StoreTransferQuote } from '@hub/api';
import { hub } from '../auth/client';
import { Alert, Card, CardBody, Chip, Empty, Field, FormGrid, Kv, Loading, PageHead, Seg, type Tone } from '../components/ui';
import { cycleLabel, errorText, Failed, fDate, money, useLoad } from './shared';

type Tab = 'planes' | 'dominio' | 'traslado';

export function StorePage({ canTransfer, go }: { canTransfer: boolean; go: (r: 'soporte' | 'servicios') => void }) {
  const res = useLoad(() => hub.portalStore.get(), []);
  const [tab, setTab] = useState<Tab>('planes');
  const s = res.data;
  const tabs = s ? [{ id: 'planes' as const, label: 'Planes' }, ...(s.domains_enabled ? [{ id: 'dominio' as const, label: 'Dominio nuevo' }] : []), ...(s.transfers_enabled && canTransfer ? [{ id: 'traslado' as const, label: 'Traer mi dominio' }] : [])] : [];
  return (
    <div style={{ display: 'grid', gap: 20 }}>
      <PageHead title="Contratar" lead="Elija, pague en línea y siga todo desde su cuenta." />
      {res.error ? <Failed error={res.error} onRetry={res.reload} /> : null}
      {res.loading && !s ? <Loading /> : null}
      {s && !s.enabled ? (
        <Card title="Compra en línea" icon="info"><Empty icon="msg"><b>Por ahora no se puede comprar en línea</b>Escríbanos y le ayudamos a contratar.<div style={{ marginTop: 12 }}><button type="button" className="btn primary" onClick={() => go('soporte')}>Escribir a soporte</button></div></Empty></Card>
      ) : null}
      {s?.enabled ? (
        <>
          {tabs.length > 1 ? <div><Seg value={tab} options={tabs} onChange={setTab} label="Qué desea contratar" /></div> : null}
          {tab === 'planes' ? <Plans store={s} /> : tab === 'dominio' ? <NewDomain store={s} /> : <Transfer store={s} />}
        </>
      ) : null}
    </div>
  );
}

/** Envía la compra y lleva a Mercado Pago; muestra los errores de cada campo. */
function usePurchase() {
  const [busy, setBusy] = useState(false);
  const [msg, setMsg] = useState<string | null>(null);
  const [errs, setErrs] = useState<Record<string, string>>({});
  const key = useRef(newIdempotencyKey());
  const run = async (fn: (key: string) => Promise<{ redirect_url: string | null }>) => {
    setBusy(true);
    setMsg(null);
    setErrs({});
    try {
      const r = await fn(key.current);
      if (!r.redirect_url) throw new Error('sin enlace');
      window.location.assign(r.redirect_url);
    } catch (e) {
      key.current = newIdempotencyKey(); // corrigió datos: es otro intento
      const fields = isProblem(e) && e.errors ? Object.fromEntries(Object.entries(e.errors).map(([k, v]) => [k, Array.isArray(v) ? v[0] : String(v)])) : {};
      setErrs(fields);
      setMsg(Object.values(fields)[0] ?? errorText(e));
      setBusy(false);
    }
  };
  return { busy, msg, errs, run };
}

const gb = (mb: number) => (mb >= 1024 ? `${Number((mb / 1024).toFixed(1))} GB` : `${mb} MB`);
const LEGAL = <>Acepto las condiciones del servicio. Las puedo leer en <b>Contratos y acuerdos</b>.</>;

function Terms({ value, onChange, children }: { value: boolean; onChange: (v: boolean) => void; children: ReactNode }) {
  return (
    <label style={{ display: 'flex', gap: 8, alignItems: 'flex-start', fontSize: 14 }}>
      <input type="checkbox" checked={value} onChange={(e) => onChange(e.target.checked)} style={{ marginTop: 3 }} />
      <span>{children}</span>
    </label>
  );
}

function PayButton({ busy, disabled, total }: { busy: boolean; disabled?: boolean; total: string }) {
  return <div><button type="submit" className="btn primary" disabled={busy || disabled}><Icon name="card" className="sm" /> {busy ? 'Llevándolo a Mercado Pago…' : `Pagar ${total}`}</button></div>;
}

/* ---------- Planes ---------- */
function Plans({ store }: { store: PortalStore }) {
  const [picked, setPicked] = useState<StorePlan | null>(null);
  if (picked) return <BuyPlan plan={picked} store={store} back={() => setPicked(null)} />;
  if (!store.plans.length) return <Card title="Planes" icon="server"><Empty icon="server"><b>No hay planes en venta</b>Escríbanos si necesita uno.</Empty></Card>;
  const groups = [...new Set(store.plans.map((p) => p.category))];
  return (
    <>
      {groups.map((g) => (
        <Card key={g} title={g} icon="server">
          <div className="card-b" style={{ display: 'grid', gridTemplateColumns: 'repeat(auto-fill,minmax(230px,1fr))', gap: 14 }}>
            {store.plans.filter((p) => p.category === g).map((p) => (
              <article key={p.plan_id} style={{ border: `1px solid ${p.featured ? 'var(--brand)' : 'var(--border)'}`, borderRadius: 10, padding: 16, display: 'grid', gap: 8, alignContent: 'space-between' }}>
                <div style={{ display: 'grid', gap: 6 }}>
                  <b style={{ fontSize: 15 }}>{p.product}</b>
                  <small className="sub">{cycleLabel(p.cycle)}{p.disk_mb ? ` · ${gb(p.disk_mb)}` : ''}</small>
                  {p.description ? <span style={{ fontSize: 13, color: 'var(--muted)' }}>{p.description}</span> : null}
                </div>
                <div style={{ display: 'grid', gap: 8 }}>
                  <div>
                    <b className="num" style={{ fontSize: 20 }}>{money(p.first_total_minor, store.currency)}</b> <small className="sub">con IGV</small>
                    {p.renew_total_minor !== p.first_total_minor ? <small className="sub" style={{ display: 'block' }}>Luego {money(p.renew_total_minor, store.currency)}</small> : null}
                  </div>
                  <button type="button" className="btn primary" onClick={() => setPicked(p)}>Elegir</button>
                </div>
              </article>
            ))}
          </div>
        </Card>
      ))}
    </>
  );
}

function BuyPlan({ plan, store, back }: { plan: StorePlan; store: PortalStore; back: () => void }) {
  const addons = useLoad(() => hub.portalStore.addons(plan.plan_id), [plan.plan_id]);
  const [chosen, setChosen] = useState<string[]>([]);
  const [domain, setDomain] = useState('');
  const [code, setCode] = useState('');
  const [coupon, setCoupon] = useState<CouponPreview | null>(null);
  const [couponMsg, setCouponMsg] = useState<string | null>(null);
  const [terms, setTerms] = useState(false);
  const buy = usePurchase();
  const list = addons.data ?? [];
  const extra = list.filter((a) => a.is_required || chosen.includes(a.addon_product_id)).reduce((n, a) => n + a.price.amount_minor, 0);
  const total = (coupon?.amount_minor ?? plan.first_total_minor) + extra;
  const apply = async () => {
    setCouponMsg(null);
    try {
      setCoupon(await hub.portalStore.coupon(plan.plan_id, code.trim()));
    } catch (e) {
      setCoupon(null);
      setCouponMsg(isProblem(e) && e.errors ? 'Ese cupón no es válido o ya venció.' : errorText(e));
    }
  };
  const submit = (e: FormEvent) => {
    e.preventDefault();
    void buy.run((key) => hub.portalStore.buyPlan({ plan_id: plan.plan_id, domain: domain.trim().toLowerCase() || undefined, addons: chosen, coupon_code: coupon?.code, accept_terms: terms }, key));
  };
  return (
    <Card title={plan.product} icon="server" actions={<button type="button" className="btn sm ghost" onClick={back}>← Elegir otro plan</button>}>
      <form className="card-b" onSubmit={submit} style={{ display: 'grid', gap: 16, maxWidth: 620 }}>
        {buy.msg ? <Alert tone="danger" role="alert" title={buy.msg} /> : null}
        {plan.needs_domain ? (
          <Field label="Dominio que usará *" error={buy.errs.domain}>
            <input className="input" value={domain} onChange={(e) => setDomain(e.target.value)} placeholder="miempresa.com" autoCapitalize="none" spellCheck={false} required />
          </Field>
        ) : null}
        {list.length ? (
          <fieldset style={{ border: 0, padding: 0, margin: 0, display: 'grid', gap: 8 }}>
            <legend style={{ fontWeight: 600, marginBottom: 6 }}>Complementos</legend>
            {list.map((a) => (
              <label key={a.addon_product_id} style={{ display: 'flex', gap: 8, fontSize: 14 }}>
                <input type="checkbox" checked={a.is_required || chosen.includes(a.addon_product_id)} disabled={a.is_required} onChange={(e) => setChosen((c) => (e.target.checked ? [...c, a.addon_product_id] : c.filter((x) => x !== a.addon_product_id)))} />
                <span>{a.name} · {money(a.price.amount_minor, a.price.currency)}{a.is_required ? ' (incluido siempre)' : ''}</span>
              </label>
            ))}
          </fieldset>
        ) : null}
        <Field label="Cupón (si tiene uno)" error={couponMsg ?? undefined}>
          <span style={{ display: 'flex', gap: 8 }}>
            <input className="input" value={code} onChange={(e) => { setCode(e.target.value); setCoupon(null); setCouponMsg(null); }} />
            <button type="button" className="btn" disabled={!code.trim()} onClick={() => void apply()}>Aplicar</button>
          </span>
        </Field>
        <Kv rows={[
          ['Plan', `${plan.product} · ${cycleLabel(plan.cycle)}`],
          coupon ? ['Cupón', <span>{coupon.code} aplicado</span>] : null,
          ['Total de hoy, con IGV', <b className="num">{money(total, store.currency)}</b>],
          ['Al renovar', <span className="num">{money(plan.renew_total_minor + extra, store.currency)}</span>],
        ]} />
        <Terms value={terms} onChange={setTerms}>{LEGAL}</Terms>
        <PayButton busy={buy.busy} disabled={!terms || addons.loading} total={money(total, store.currency)} />
      </form>
    </Card>
  );
}

/* ---------- Dominio nuevo ---------- */
const TAKEN: Record<Exclude<StoreDomainQuote['status'], 'available'>, string> = {
  registered: 'Ese dominio ya tiene dueño. Pruebe con otro nombre.', reserved: 'Ese nombre está reservado y no se puede registrar.',
  premium: 'Ese dominio tiene un precio especial. Escríbanos para cotizarlo.', unknown: 'No pudimos comprobarlo. Inténtelo en unos minutos.',
};

function SearchBox<T>({ label, action, search, onResult }: { label: string; action: string; search: (domain: string) => Promise<T>; onResult: (r: T | null) => void }) {
  const [q, setQ] = useState('');
  const [busy, setBusy] = useState(false);
  const [err, setErr] = useState<string | null>(null);
  const submit = async (e: FormEvent) => {
    e.preventDefault();
    setBusy(true);
    setErr(null);
    onResult(null);
    try {
      onResult(await search(q.trim().toLowerCase()));
    } catch (x) {
      const first = isProblem(x) && x.errors ? Object.values(x.errors)[0] : null;
      setErr(first ? (Array.isArray(first) ? first[0] : String(first)) : errorText(x));
    } finally {
      setBusy(false);
    }
  };
  return (
    <form onSubmit={submit} style={{ maxWidth: 520 }}>
      <Field label={label} error={err ?? undefined}>
        <span style={{ display: 'flex', gap: 8 }}>
          <input className="input" value={q} onChange={(e) => { setQ(e.target.value); onResult(null); }} placeholder="miempresa.com" autoCapitalize="none" spellCheck={false} required />
          <button type="submit" className="btn primary" disabled={busy}>{busy ? 'Buscando…' : action}</button>
        </span>
      </Field>
    </form>
  );
}

function NewDomain({ store }: { store: PortalStore }) {
  const [quote, setQuote] = useState<StoreDomainQuote | null>(null);
  return (
    <Card title="Registrar un dominio nuevo" icon="globe">
      <CardBody style={{ padding: '16px 18px', display: 'grid', gap: 16 }}>
        <SearchBox label="¿Qué dominio quiere?" action="Buscar" search={hub.portalStore.domainQuote} onResult={setQuote} />
        {quote && !quote.purchasable ? <Alert tone="warn" title={quote.domain} text={quote.status === 'available' ? 'Está libre, pero no se puede comprar en línea ahora. Escríbanos.' : TAKEN[quote.status]} /> : null}
        {quote?.purchasable ? <HolderForm key={quote.domain} quote={quote} store={store} /> : null}
      </CardBody>
    </Card>
  );
}

function HolderForm({ quote, store }: { quote: StoreDomainQuote; store: PortalStore }) {
  const h = store.holder;
  const [f, setF] = useState({ holder_name: h.is_company ? '' : h.name, email: h.email ?? '', phone: h.phone ?? '+51 ', address: h.address ?? '', city: '', state: '', postal_code: '', country: h.country || 'PE' });
  const [terms, setTerms] = useState(false);
  const buy = usePurchase();
  const input = (k: keyof typeof f, label: string, props: { type?: string; maxLength?: number; placeholder?: string } = {}) => (
    <Field label={`${label} *`} error={buy.errs[k]}><input className="input" value={f[k]} onChange={(e) => setF((x) => ({ ...x, [k]: e.target.value }))} required {...props} /></Field>
  );
  return (
    <form onSubmit={(e) => { e.preventDefault(); void buy.run((key) => hub.portalStore.buyDomain({ ...f, domain: quote.domain, accept_terms: terms }, key)); }} style={{ display: 'grid', gap: 14 }}>
      <Alert tone="ok" title={`${quote.domain} está libre`} text={`${money(quote.amount_minor, quote.currency)} el primer año, con IGV.${quote.renew_amount_minor ? ` Después, ${money(quote.renew_amount_minor, quote.currency)} al año.` : ''}`} />
      <div><b>¿A nombre de quién queda?</b><small className="sub" style={{ display: 'block' }}>{h.is_company ? `La empresa titular será ${h.name}. Indique la persona responsable.` : 'Revise que sus datos sean correctos: el dominio será suyo.'}</small></div>
      <FormGrid>
        {input('holder_name', h.is_company ? 'Persona responsable' : 'Nombre completo')}
        {input('email', 'Correo', { type: 'email' })}
        {input('phone', 'Teléfono con código de país', { placeholder: '+51 999888777' })}
        {input('address', 'Dirección')}
        {input('city', 'Ciudad')}
        {input('state', 'Región o departamento')}
        {input('postal_code', 'Código postal')}
        {input('country', 'País (2 letras)', { maxLength: 2 })}
      </FormGrid>
      {buy.msg ? <Alert tone="danger" role="alert" title={buy.msg} /> : null}
      <Terms value={terms} onChange={setTerms}>{LEGAL} Un dominio registrado normalmente no se puede devolver.</Terms>
      <PayButton busy={buy.busy} disabled={!terms} total={money(quote.amount_minor, quote.currency)} />
    </form>
  );
}

/* ---------- Traer un dominio ---------- */
function Transfer({ store }: { store: PortalStore }) {
  const [quote, setQuote] = useState<StoreTransferQuote | null>(null);
  const [code, setCode] = useState('');
  const [terms, setTerms] = useState(false);
  const buy = usePurchase();
  return (
    <Card title="Traer un dominio que tengo en otra empresa" icon="globe">
      <CardBody style={{ padding: '16px 18px', display: 'grid', gap: 16 }}>
        <ol style={{ margin: 0, paddingLeft: 20, display: 'grid', gap: 4, fontSize: 14 }}>
          <li>En la empresa donde lo tiene hoy, <b>desbloquee</b> el dominio.</li>
          <li>Pida ahí el <b>código de autorización</b> (también le llaman código EPP).</li>
          <li>Escriba aquí el dominio y el código. Suele tardar entre 5 y 7 días.</li>
        </ol>
        <SearchBox label="¿Qué dominio quiere traer?" action="Comprobar" search={hub.portalStore.transferQuote} onResult={setQuote} />
        {quote && !quote.transferable ? <Alert tone="warn" title={quote.domain} text={quote.problem ?? 'Ese dominio no se puede trasladar.'} /> : null}
        {quote?.transferable && quote.amount_minor !== null ? (
          <form onSubmit={(e) => { e.preventDefault(); void buy.run((key) => hub.portalStore.buyTransfer({ domain: quote.domain, auth_code: code.trim(), accept_terms: terms }, key)); }} style={{ display: 'grid', gap: 14, maxWidth: 520 }}>
            <Alert tone="ok" title={`${quote.domain} se puede traer`} text={`${money(quote.amount_minor, store.currency)} con IGV. Incluye un año más, sumado al tiempo que ya tiene.${quote.renew_amount_minor ? ` Después, ${money(quote.renew_amount_minor, store.currency)} al año.` : ''}`} />
            <Field label="Código de autorización *" error={buy.errs.auth_code}>
              <input className="input mono" value={code} onChange={(e) => setCode(e.target.value)} autoComplete="off" autoCapitalize="none" spellCheck={false} minLength={4} maxLength={100} required />
            </Field>
            <small className="sub">Lo guardamos cifrado y lo borramos al terminar. Normalmente su web y su correo siguen funcionando. Si usa los servidores DNS de la otra empresa, escríbanos antes de pagar.</small>
            {buy.msg ? <Alert tone="danger" role="alert" title={buy.msg} /> : null}
            <Terms value={terms} onChange={setTerms}>{LEGAL}</Terms>
            <PayButton busy={buy.busy} disabled={!terms || code.trim().length < 4} total={money(quote.amount_minor, store.currency)} />
          </form>
        ) : null}
      </CardBody>
    </Card>
  );
}

const TRANSFER: Record<DomainTransfer['state'], [string, Tone, string]> = {
  in_progress: ['Preparando', 'info', 'Estamos pidiendo el traslado.'], in_transfer: ['En camino', 'info', 'La otra empresa debe liberarlo. Suele tardar entre 5 y 7 días.'],
  needs_attention: ['Lo estamos revisando', 'warn', 'Si le pidieron otro código, envíelo aquí. No tiene que pagar otra vez.'], completed: ['Listo', 'ok', 'El dominio ya está con nosotros.'],
};

/** Traslados que aún no terminan; si no hay, no ocupa espacio. */
export function TransfersCard({ canManage }: { canManage: boolean }) {
  const res = useLoad(() => hub.portalStore.transfers(), []);
  const [rows, setRows] = useState<DomainTransfer[]>([]);
  const [code, setCode] = useState<Record<string, string>>({});
  const [msg, setMsg] = useState<string | null>(null);
  const [busy, setBusy] = useState(false);
  useEffect(() => { if (res.data) setRows(res.data); }, [res.data]);
  const open = rows.filter((t) => t.state !== 'completed');
  if (res.error) return <Failed error={res.error} onRetry={res.reload} />;
  if (!open.length) return null;
  const send = async (id: string) => {
    setBusy(true);
    setMsg(null);
    try {
      setRows(await hub.portalStore.sendAuthCode(id, (code[id] ?? '').trim()));
      setCode((c) => ({ ...c, [id]: '' }));
    } catch (e) {
      setMsg(errorText(e));
    } finally {
      setBusy(false);
    }
  };
  return (
    <Card title="Dominios que está trayendo" icon="clock">
      <div className="card-b" style={{ display: 'grid', gap: 16 }}>
        {msg ? <Alert tone="danger" role="alert" title={msg} /> : null}
        {open.map((t) => (
          <div key={t.id} style={{ display: 'grid', gap: 8 }}>
            <div><b>{t.domain}</b> <Chip tone={TRANSFER[t.state][1]}>{TRANSFER[t.state][0]}</Chip> <small className="sub">Pedido el {fDate(t.requested_at)}</small></div>
            <span style={{ fontSize: 14 }}>{TRANSFER[t.state][2]}</span>
            {t.state === 'needs_attention' && canManage ? (
              <span style={{ display: 'flex', gap: 8, maxWidth: 440 }}>
                <input className="input mono" aria-label={`Código nuevo de ${t.domain}`} placeholder="Código nuevo" autoComplete="off" value={code[t.id] ?? ''} onChange={(e) => setCode((c) => ({ ...c, [t.id]: e.target.value }))} />
                <button type="button" className="btn" disabled={busy || (code[t.id] ?? '').trim().length < 4} onClick={() => void send(t.id)}>{busy ? 'Enviando…' : 'Enviar'}</button>
              </span>
            ) : null}
          </div>
        ))}
      </div>
    </Card>
  );
}
