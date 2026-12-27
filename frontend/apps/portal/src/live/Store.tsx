/**
 * Contratar desde el área del cliente: planes, dominios nuevos y dominios que hoy están en otra empresa.
 * Precios, disponibilidad y totales vienen del servidor; se paga en Mercado Pago y se vuelve aquí.
 */
import { useEffect, useRef, useState, type FormEvent, type ReactNode } from 'react';
import { Trans, useTranslation } from 'react-i18next';
import { Icon } from '@hub/ui';
import { isProblem, newIdempotencyKey, type CouponPreview, type DomainTransfer, type PortalStore, type StoreDomainQuote, type StorePlan, type StoreTransferQuote } from '@hub/api';
import { hub } from '../auth/client';
import { Alert, Card, CardBody, Chip, Empty, Field, FormGrid, Kv, Loading, PageHead, Seg, type Tone } from '../components/ui';
import { cycleLabel, errorText, Failed, fDate, money, useLoad } from './shared';

type Tab = 'planes' | 'dominio' | 'traslado';

export function StorePage({ canTransfer, go }: { canTransfer: boolean; go: (r: 'soporte' | 'servicios') => void }) {
  const { t } = useTranslation();
  const res = useLoad(() => hub.portalStore.get(), []);
  const [tab, setTab] = useState<Tab>('planes');
  const s = res.data;
  const tabs = s ? [{ id: 'planes' as const, label: t('live.store.tabPlans') }, ...(s.domains_enabled ? [{ id: 'dominio' as const, label: t('live.store.tabNewDomain') }] : []), ...(s.transfers_enabled && canTransfer ? [{ id: 'traslado' as const, label: t('live.store.tabTransfer') }] : [])] : [];
  return (
    <div style={{ display: 'grid', gap: 20 }}>
      <PageHead title={t('live.store.title')} lead={t('live.store.lead')} />
      {res.error ? <Failed error={res.error} onRetry={res.reload} /> : null}
      {res.loading && !s ? <Loading /> : null}
      {s && !s.enabled ? (
        <Card title={t('live.store.onlinePurchase')} icon="info"><Empty icon="msg"><b>{t('live.store.disabledTitle')}</b>{t('live.store.disabledText')}<div style={{ marginTop: 12 }}><button type="button" className="btn primary" onClick={() => go('soporte')}>{t('live.store.writeSupport')}</button></div></Empty></Card>
      ) : null}
      {s?.enabled ? (
        <>
          {tabs.length > 1 ? <div><Seg value={tab} options={tabs} onChange={setTab} label={t('live.store.whatToGet')} /></div> : null}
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
      if (!r.redirect_url) throw new Error('missing redirect_url');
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
function LEGAL() {
  const { t } = useTranslation();
  return <Trans t={t} i18nKey="live.store.legal" components={{ b: <b /> }} />;
}

function Terms({ value, onChange, children }: { value: boolean; onChange: (v: boolean) => void; children: ReactNode }) {
  return (
    <label style={{ display: 'flex', gap: 8, alignItems: 'flex-start', fontSize: 14 }}>
      <input type="checkbox" checked={value} onChange={(e) => onChange(e.target.checked)} style={{ marginTop: 3 }} />
      <span>{children}</span>
    </label>
  );
}

function PayButton({ busy, disabled, total }: { busy: boolean; disabled?: boolean; total: string }) {
  const { t } = useTranslation();
  return <div><button type="submit" className="btn primary" disabled={busy || disabled}><Icon name="card" className="sm" /> {busy ? t('live.store.goingToMercadoPago') : t('live.store.pay', { total })}</button></div>;
}

/* ---------- Planes ---------- */
function Plans({ store }: { store: PortalStore }) {
  const { t } = useTranslation();
  const [picked, setPicked] = useState<StorePlan | null>(null);
  if (picked) return <BuyPlan plan={picked} store={store} back={() => setPicked(null)} />;
  if (!store.plans.length) return <Card title={t('live.store.tabPlans')} icon="server"><Empty icon="server"><b>{t('live.store.noPlansTitle')}</b>{t('live.store.noPlansText')}</Empty></Card>;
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
                    <b className="num" style={{ fontSize: 20 }}>{money(p.first_total_minor, store.currency)}</b> <small className="sub">{t('live.store.withTax')}</small>
                    {p.renew_total_minor !== p.first_total_minor ? <small className="sub" style={{ display: 'block' }}>{t('live.store.thenPrice', { amount: money(p.renew_total_minor, store.currency) })}</small> : null}
                  </div>
                  <button type="button" className="btn primary" onClick={() => setPicked(p)}>{t('live.store.choose')}</button>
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
  const { t } = useTranslation();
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
      setCouponMsg(isProblem(e) && e.errors ? t('live.store.invalidCoupon') : errorText(e));
    }
  };
  const submit = (e: FormEvent) => {
    e.preventDefault();
    void buy.run((key) => hub.portalStore.buyPlan({ plan_id: plan.plan_id, domain: domain.trim().toLowerCase() || undefined, addons: chosen, coupon_code: coupon?.code, accept_terms: terms }, key));
  };
  return (
    <Card title={plan.product} icon="server" actions={<button type="button" className="btn sm ghost" onClick={back}>{t('live.store.chooseAnotherPlan')}</button>}>
      <form className="card-b" onSubmit={submit} style={{ display: 'grid', gap: 16, maxWidth: 620 }}>
        {buy.msg ? <Alert tone="danger" role="alert" title={buy.msg} /> : null}
        {plan.needs_domain ? (
          <Field label={t('live.store.domainToUse')} error={buy.errs.domain}>
            <input className="input" value={domain} onChange={(e) => setDomain(e.target.value)} placeholder={t('live.store.domainPlaceholder')} autoCapitalize="none" spellCheck={false} required />
          </Field>
        ) : null}
        {list.length ? (
          <fieldset style={{ border: 0, padding: 0, margin: 0, display: 'grid', gap: 8 }}>
            <legend style={{ fontWeight: 600, marginBottom: 6 }}>{t('live.store.addons')}</legend>
            {list.map((a) => (
              <label key={a.addon_product_id} style={{ display: 'flex', gap: 8, fontSize: 14 }}>
                <input type="checkbox" checked={a.is_required || chosen.includes(a.addon_product_id)} disabled={a.is_required} onChange={(e) => setChosen((c) => (e.target.checked ? [...c, a.addon_product_id] : c.filter((x) => x !== a.addon_product_id)))} />
                <span>{a.name} · {money(a.price.amount_minor, a.price.currency)}{a.is_required ? ` ${t('live.store.alwaysIncluded')}` : ''}</span>
              </label>
            ))}
          </fieldset>
        ) : null}
        <Field label={t('live.store.couponField')} error={couponMsg ?? undefined}>
          <span style={{ display: 'flex', gap: 8 }}>
            <input className="input" value={code} onChange={(e) => { setCode(e.target.value); setCoupon(null); setCouponMsg(null); }} />
            <button type="button" className="btn" disabled={!code.trim()} onClick={() => void apply()}>{t('live.store.apply')}</button>
          </span>
        </Field>
        <Kv rows={[
          [t('live.store.plan'), `${plan.product} · ${cycleLabel(plan.cycle)}`],
          coupon ? [t('live.store.coupon'), <span>{t('live.store.couponApplied', { code: coupon.code })}</span>] : null,
          [t('live.store.totalTodayWithTax'), <b className="num">{money(total, store.currency)}</b>],
          [t('live.store.onRenewal'), <span className="num">{money(plan.renew_total_minor + extra, store.currency)}</span>],
        ]} />
        <Terms value={terms} onChange={setTerms}><LEGAL /></Terms>
        <PayButton busy={buy.busy} disabled={!terms || addons.loading} total={money(total, store.currency)} />
      </form>
    </Card>
  );
}

/* ---------- Dominio nuevo ---------- */
const TAKEN: Record<Exclude<StoreDomainQuote['status'], 'available'>, string> = {
  registered: 'live.store.takenRegistered', reserved: 'live.store.takenReserved',
  premium: 'live.store.takenPremium', unknown: 'live.store.takenUnknown',
};

function SearchBox<T>({ label, action, search, onResult }: { label: string; action: string; search: (domain: string) => Promise<T>; onResult: (r: T | null) => void }) {
  const { t } = useTranslation();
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
          <input className="input" value={q} onChange={(e) => { setQ(e.target.value); onResult(null); }} placeholder={t('live.store.domainPlaceholder')} autoCapitalize="none" spellCheck={false} required />
          <button type="submit" className="btn primary" disabled={busy}>{busy ? t('live.store.searching') : action}</button>
        </span>
      </Field>
    </form>
  );
}

function NewDomain({ store }: { store: PortalStore }) {
  const { t } = useTranslation();
  const [quote, setQuote] = useState<StoreDomainQuote | null>(null);
  return (
    <Card title={t('live.store.registerTitle')} icon="globe">
      <CardBody style={{ padding: '16px 18px', display: 'grid', gap: 16 }}>
        <SearchBox label={t('live.store.whichDomain')} action={t('live.store.search')} search={hub.portalStore.domainQuote} onResult={setQuote} />
        {quote && !quote.purchasable ? <Alert tone="warn" title={quote.domain} text={quote.status === 'available' ? t('live.store.freeNotPurchasable') : t(TAKEN[quote.status])} /> : null}
        {quote?.purchasable ? <HolderForm key={quote.domain} quote={quote} store={store} /> : null}
      </CardBody>
    </Card>
  );
}

function HolderForm({ quote, store }: { quote: StoreDomainQuote; store: PortalStore }) {
  const { t } = useTranslation();
  const h = store.holder;
  const [f, setF] = useState({ holder_name: h.is_company ? '' : h.name, email: h.email ?? '', phone: h.phone ?? '+51 ', address: h.address ?? '', city: '', state: '', postal_code: '', country: h.country || 'PE' });
  const [terms, setTerms] = useState(false);
  const buy = usePurchase();
  const input = (k: keyof typeof f, label: string, props: { type?: string; maxLength?: number; placeholder?: string } = {}) => (
    <Field label={`${label} *`} error={buy.errs[k]}><input className="input" value={f[k]} onChange={(e) => setF((x) => ({ ...x, [k]: e.target.value }))} required {...props} /></Field>
  );
  return (
    <form onSubmit={(e) => { e.preventDefault(); void buy.run((key) => hub.portalStore.buyDomain({ ...f, domain: quote.domain, accept_terms: terms }, key)); }} style={{ display: 'grid', gap: 14 }}>
      <Alert tone="ok" title={t('live.store.isFree', { domain: quote.domain })} text={`${t('live.store.firstYear', { amount: money(quote.amount_minor, quote.currency) })}${quote.renew_amount_minor ? ` ${t('live.store.thenYearly', { amount: money(quote.renew_amount_minor, quote.currency) })}` : ''}`} />
      <div><b>{t('live.store.holderQuestion')}</b><small className="sub" style={{ display: 'block' }}>{h.is_company ? t('live.store.holderCompany', { name: h.name }) : t('live.store.holderPerson')}</small></div>
      <FormGrid>
        {input('holder_name', h.is_company ? t('live.store.responsiblePerson') : t('live.store.fullName'))}
        {input('email', t('live.store.email'), { type: 'email' })}
        {input('phone', t('live.store.phoneWithCode'), { placeholder: '+51 999888777' })}
        {input('address', t('live.store.address'))}
        {input('city', t('live.store.city'))}
        {input('state', t('live.store.state'))}
        {input('postal_code', t('live.store.postalCode'))}
        {input('country', t('live.store.country'), { maxLength: 2 })}
      </FormGrid>
      {buy.msg ? <Alert tone="danger" role="alert" title={buy.msg} /> : null}
      <Terms value={terms} onChange={setTerms}><LEGAL /> {t('live.store.noRefundDomain')}</Terms>
      <PayButton busy={buy.busy} disabled={!terms} total={money(quote.amount_minor, quote.currency)} />
    </form>
  );
}

/* ---------- Traer un dominio ---------- */
function Transfer({ store }: { store: PortalStore }) {
  const { t } = useTranslation();
  const [quote, setQuote] = useState<StoreTransferQuote | null>(null);
  const [code, setCode] = useState('');
  const [terms, setTerms] = useState(false);
  const buy = usePurchase();
  return (
    <Card title={t('live.store.transferTitle')} icon="globe">
      <CardBody style={{ padding: '16px 18px', display: 'grid', gap: 16 }}>
        <ol style={{ margin: 0, paddingLeft: 20, display: 'grid', gap: 4, fontSize: 14 }}>
          <li><Trans t={t} i18nKey="live.store.step1" components={{ b: <b /> }} /></li>
          <li><Trans t={t} i18nKey="live.store.step2" components={{ b: <b /> }} /></li>
          <li>{t('live.store.step3')}</li>
        </ol>
        <SearchBox label={t('live.store.whichTransfer')} action={t('live.store.check')} search={hub.portalStore.transferQuote} onResult={setQuote} />
        {quote && !quote.transferable ? <Alert tone="warn" title={quote.domain} text={quote.problem ?? t('live.store.notTransferable')} /> : null}
        {quote?.transferable && quote.amount_minor !== null ? (
          <form onSubmit={(e) => { e.preventDefault(); void buy.run((key) => hub.portalStore.buyTransfer({ domain: quote.domain, auth_code: code.trim(), accept_terms: terms }, key)); }} style={{ display: 'grid', gap: 14, maxWidth: 520 }}>
            <Alert tone="ok" title={t('live.store.canTransfer', { domain: quote.domain })} text={`${t('live.store.transferPrice', { amount: money(quote.amount_minor, store.currency) })}${quote.renew_amount_minor ? ` ${t('live.store.thenYearly', { amount: money(quote.renew_amount_minor, store.currency) })}` : ''}`} />
            <Field label={t('live.store.authCode')} error={buy.errs.auth_code}>
              <input className="input mono" value={code} onChange={(e) => setCode(e.target.value)} autoComplete="off" autoCapitalize="none" spellCheck={false} minLength={4} maxLength={100} required />
            </Field>
            <small className="sub">{t('live.store.authCodeHint')}</small>
            {buy.msg ? <Alert tone="danger" role="alert" title={buy.msg} /> : null}
            <Terms value={terms} onChange={setTerms}><LEGAL /></Terms>
            <PayButton busy={buy.busy} disabled={!terms || code.trim().length < 4} total={money(quote.amount_minor, store.currency)} />
          </form>
        ) : null}
      </CardBody>
    </Card>
  );
}

const TRANSFER: Record<DomainTransfer['state'], [string, Tone, string]> = {
  in_progress: ['live.store.stateInProgress', 'info', 'live.store.textInProgress'], in_transfer: ['live.store.stateInTransfer', 'info', 'live.store.textInTransfer'],
  needs_attention: ['live.store.stateNeedsAttention', 'warn', 'live.store.textNeedsAttention'], completed: ['live.store.stateCompleted', 'ok', 'live.store.textCompleted'],
};

/** Traslados que aún no terminan; si no hay, no ocupa espacio. */
export function TransfersCard({ canManage }: { canManage: boolean }) {
  const { t } = useTranslation();
  const res = useLoad(() => hub.portalStore.transfers(), []);
  const [rows, setRows] = useState<DomainTransfer[]>([]);
  const [code, setCode] = useState<Record<string, string>>({});
  const [msg, setMsg] = useState<string | null>(null);
  const [busy, setBusy] = useState(false);
  useEffect(() => { if (res.data) setRows(res.data); }, [res.data]);
  const open = rows.filter((x) => x.state !== 'completed');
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
    <Card title={t('live.store.transfersTitle')} icon="clock">
      <div className="card-b" style={{ display: 'grid', gap: 16 }}>
        {msg ? <Alert tone="danger" role="alert" title={msg} /> : null}
        {open.map((d) => (
          <div key={d.id} style={{ display: 'grid', gap: 8 }}>
            <div><b>{d.domain}</b> <Chip tone={TRANSFER[d.state][1]}>{t(TRANSFER[d.state][0])}</Chip> <small className="sub">{t('live.store.requestedOn', { date: fDate(d.requested_at) })}</small></div>
            <span style={{ fontSize: 14 }}>{t(TRANSFER[d.state][2])}</span>
            {d.state === 'needs_attention' && canManage ? (
              <span style={{ display: 'flex', gap: 8, maxWidth: 440 }}>
                <input className="input mono" aria-label={t('live.store.newCodeFor', { domain: d.domain })} placeholder={t('live.store.newCode')} autoComplete="off" value={code[d.id] ?? ''} onChange={(e) => setCode((c) => ({ ...c, [d.id]: e.target.value }))} />
                <button type="button" className="btn" disabled={busy || (code[d.id] ?? '').trim().length < 4} onClick={() => void send(d.id)}>{busy ? t('live.store.sending') : t('live.store.send')}</button>
              </span>
            ) : null}
          </div>
        ))}
      </div>
    </Card>
  );
}
