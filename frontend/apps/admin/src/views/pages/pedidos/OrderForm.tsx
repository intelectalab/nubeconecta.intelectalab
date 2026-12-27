/**
 * P-ORD-02 · Nuevo pedido para un cliente real con planes del catálogo.
 *
 * El precio se congela y los totales (IGV incluido) los calcula el backend al crear;
 * aquí solo se muestra un subtotal estimado sin IGV. Idempotency-Key obligatoria,
 * renovada tras cualquier 4xx. Errores 422 por línea (items.N.plan_id).
 */
import { useTranslation } from 'react-i18next';
import i18n from '../../../i18n';
import { useEffect, useMemo, useRef, useState, type FormEvent } from 'react';
import { currentPrice, cycleLabel, isProblem, newIdempotencyKey, type Currency, type Customer, type Order, type Plan, type Product } from '@hub/api';
import { Modal } from '../../../components/Modal';
import { Icon } from '../../../components/Icon';
import { Note } from '../../../components/ui';
import { CustomerSearch } from '../clientes/CustomerSearch';
import { errorText, fieldErrors, moneyMinor, useLoad } from '../clientes/shared';
import { catalogApi } from '../catalogo/shared';
import { ordersApi } from './shared';

// Textos propios de la vista, co-ubicados en su espacio de nombres.
const NS = 'order-form';
i18n.addResourceBundle('es', NS, {
  others: 'Otros',
  needCustomer: 'Elija un cliente.',
  needPlan: 'Agregue al menos un plan.',
  needQty: 'Indique una cantidad mayor que 0.',
  needDomain: 'Indique el dominio del hosting (ej. midominio.com).',
  checkFields: 'Revise los campos marcados.',
  reloadOrder: '{{error}} Recargue la ficha del pedido e inténtelo de nuevo.',
  editTitle: 'Editar pedido {{number}}',
  newTitle: 'Nuevo pedido',
  sub: 'El precio y los totales con IGV los calcula el sistema.',
  customer: 'Cliente *',
  currency: 'Moneda *',
  pen: 'Soles (S/)',
  usd: 'Dólares (US$)',
  lines: 'Líneas',
  catalogError: 'No se pudo cargar el catálogo:',
  noPlans: 'No hay planes activos para la marca de este cliente.',
  planN: 'Plan {{n}}',
  choosePlan: 'Elija un plan…',
  chooseCustomerFirst: 'Primero elija el cliente',
  noPrice: 'sin precio en {{currency}}',
  setupFee: '+ instalación {{amount}}',
  hours: 'Horas',
  quantity: 'Cantidad',
  removeLine: 'Quitar línea {{n}}',
  domain: 'Dominio *',
  domainPh: 'midominio.com',
  domainHint: 'El dominio con el que se creará la cuenta de hosting.',
  addLine: 'Agregar línea',
  calculating: 'Calculando…',
  subtotal: 'Subtotal:',
  tax: 'IGV ({{rate}}%):',
  total: 'Total:',
  estimated: 'Subtotal estimado:',
  previewFailed: 'No se pudo calcular el total; se validará al guardar.',
  notes: 'Notas',
  cancel: 'Cancelar',
  saving: 'Guardando…',
  creating: 'Creando…',
  saveChanges: 'Guardar cambios',
  create: 'Crear pedido',
}, true, true);
i18n.addResourceBundle('en', NS, {
  others: 'Other',
  needCustomer: 'Choose a customer.',
  needPlan: 'Add at least one plan.',
  needQty: 'Enter a quantity greater than 0.',
  needDomain: 'Enter the hosting domain (e.g. mydomain.com).',
  checkFields: 'Check the highlighted fields.',
  reloadOrder: '{{error}} Reload the order and try again.',
  editTitle: 'Edit order {{number}}',
  newTitle: 'New order',
  sub: 'The system calculates the price and totals including IGV.',
  customer: 'Customer *',
  currency: 'Currency *',
  pen: 'Soles (S/)',
  usd: 'US dollars (US$)',
  lines: 'Lines',
  catalogError: 'Could not load the catalog:',
  noPlans: 'There are no active plans for this customer\'s brand.',
  planN: 'Plan {{n}}',
  choosePlan: 'Choose a plan…',
  chooseCustomerFirst: 'Choose the customer first',
  noPrice: 'no price in {{currency}}',
  setupFee: '+ setup fee {{amount}}',
  hours: 'Hours',
  quantity: 'Quantity',
  removeLine: 'Remove line {{n}}',
  domain: 'Domain *',
  domainPh: 'mydomain.com',
  domainHint: 'The domain the hosting account will be created with.',
  addLine: 'Add line',
  calculating: 'Calculating…',
  subtotal: 'Subtotal:',
  tax: 'IGV ({{rate}}%):',
  total: 'Total:',
  estimated: 'Estimated subtotal:',
  previewFailed: 'Could not calculate the total; it will be validated on save.',
  notes: 'Notes',
  cancel: 'Cancel',
  saving: 'Saving…',
  creating: 'Creating…',
  saveChanges: 'Save changes',
  create: 'Create order',
}, true, true);

interface Line {
  key: number;
  plan_id: string;
  quantity: string;
  domain?: string;
}

/**
 * Trae TODOS los productos activos de la marca siguiendo el cursor, para que ningún
 * plan quede fuera del selector por el límite de página. Tope de seguridad de 20
 * páginas (2000 productos): más que eso pediría un buscador de planes, no un select.
 */
async function loadAllActiveProducts(brandId: string): Promise<Product[]> {
  const out: Product[] = [];
  let cursor: string | undefined;
  for (let page = 0; page < 20; page++) {
    const res = await catalogApi.products.list({ filter: { is_active: true, brand_id: brandId }, size: 100, cursor });
    out.push(...res.data);
    if (!res.meta.has_more || !res.meta.next_cursor) break;
    cursor = res.meta.next_cursor;
  }
  return out;
}

export function OrderForm({ onClose, onSaved, onConflict, initialCustomer, order }: { onClose: () => void; onSaved: (o: Order) => void; onConflict?: () => void; initialCustomer?: Customer; order?: Order }) {
  const { t } = useTranslation(NS);
  const [customer, setCustomer] = useState<Customer | null>(initialCustomer ?? null);
  const [currency, setCurrency] = useState<Currency>(order?.currency ?? initialCustomer?.currency ?? 'PEN');
  const [notes, setNotes] = useState(order?.notes ?? '');
  const [lines, setLines] = useState<Line[]>(() => order ? order.items.filter((i) => i.config?.kind !== 'setup_fee' && i.plan_id).map((i, n) => ({ key: n + 1, plan_id: i.plan_id!, quantity: String(i.quantity), domain: typeof i.config?.domain === 'string' ? i.config.domain : '' })) : [{ key: 1, plan_id: '', quantity: '1' }]);
  const [errs, setErrs] = useState<Record<string, string>>({});
  const [msg, setMsg] = useState<string | null>(null);
  const [busy, setBusy] = useState(false);
  const [preview, setPreview] = useState<Awaited<ReturnType<typeof ordersApi.preview>> | null>(null);
  const [previewLoading, setPreviewLoading] = useState(false);
  const [previewFailed, setPreviewFailed] = useState(false);
  const idem = useRef(newIdempotencyKey());
  const seq = useRef(2);
  const previewSeq = useRef(0);

  // Productos activos vendibles en la marca del cliente (incluye los de todas las marcas).
  const brandId = customer?.origin_brand_id ?? '';
  const prods = useLoad(() => (brandId ? loadAllActiveProducts(brandId) : Promise.resolve([] as Product[])), [brandId]);

  const plans = useMemo(() => {
    const out: { plan: Plan; product: Product }[] = [];
    for (const product of prods.data ?? []) for (const plan of product.plans ?? []) if (plan.is_active) out.push({ plan, product });
    return out;
  }, [prods.data]);
  const byId = (id: string) => plans.find((x) => x.plan.id === id);
  // Agrupa los planes por sector (categoría del producto) para que el selector no
  // sea una lista plana inentendible. Sectores en orden alfabético.
  const plansBySector = useMemo(() => {
    const map = new Map<string, { plan: Plan; product: Product }[]>();
    for (const x of plans) {
      const sector = x.product.category?.name ?? t('others');
      const bucket = map.get(sector) ?? [];
      bucket.push(x);
      map.set(sector, bucket);
    }
    return [...map.entries()].sort((a, b) => a[0].localeCompare(b[0], 'es'));
  }, [plans, t]);

  const estimate = lines.reduce((a, l) => {
    const x = byId(l.plan_id);
    const p = x ? currentPrice(x.plan, currency) : undefined;
    const q = Number(l.quantity.replace(',', '.'));
    return p && q > 0 ? a + Math.round(p.price_minor * q) + p.setup_fee_minor : a;
  }, 0);

  const validLines = lines.filter((l) => l.plan_id && Number(l.quantity.replace(',', '.')) > 0);
  const previewItems = validLines.map((l) => ({ plan_id: l.plan_id, quantity: Number(l.quantity.replace(',', '.')) }));
  const previewKey = JSON.stringify({ customer: customer?.id, currency, items: previewItems });
  useEffect(() => {
    const requestId = ++previewSeq.current;
    if (!customer || !previewItems.length) {
      setPreview(null);
      setPreviewLoading(false);
      setPreviewFailed(false);
      return;
    }
    setPreview(null);
    setPreviewLoading(true);
    setPreviewFailed(false);
    const timer = window.setTimeout(() => {
      void ordersApi.preview({ customer_id: customer.id, currency, items: previewItems }).then((result) => {
        if (previewSeq.current === requestId) { setPreview(result); setPreviewFailed(false); }
      }).catch(() => {
        if (previewSeq.current === requestId) { setPreview(null); setPreviewFailed(true); }
      }).finally(() => {
        if (previewSeq.current === requestId) setPreviewLoading(false);
      });
    }, 400);
    return () => { window.clearTimeout(timer); };
    // previewKey captures the normalized request payload.
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [previewKey]);

  const setLine = (key: number, patch: Partial<Line>) => setLines((ls) => ls.map((l) => (l.key === key ? { ...l, ...patch } : l)));

  const submit = async (ev: FormEvent) => {
    ev.preventDefault();
    if (!customer) {
      setErrs({ customer_id: t('needCustomer') });
      return;
    }
    const items = lines.filter((l) => l.plan_id);
    if (!items.length) {
      setErrs({ 'items.0.plan_id': t('needPlan') });
      return;
    }
    const badQty = items.filter((l) => !(Number(l.quantity.replace(',', '.')) > 0));
    if (badQty.length) {
      setErrs(Object.fromEntries(badQty.map((l) => [`line.${l.key}.quantity`, t('needQty')])));
      return;
    }
    const needsDomain = (l: Line) => byId(l.plan_id)?.product.requires_domain === true;
    const noDomain = items.filter((l) => needsDomain(l) && !(l.domain ?? '').trim());
    if (noDomain.length) {
      setErrs(Object.fromEntries(noDomain.map((l) => [`line.${l.key}.domain`, t('needDomain')])));
      return;
    }
    setBusy(true);
    setErrs({});
    setMsg(null);
    try {
      const input = {
        customer_id: customer.id, currency, notes: notes.trim() || null,
        items: items.map((l) => ({ plan_id: l.plan_id, quantity: Number(l.quantity.replace(',', '.')), ...(needsDomain(l) ? { config: { domain: (l.domain ?? '').trim().toLowerCase() } } : {}) })),
      };
      const o = order ? await ordersApi.update(order.id, order.version, input) : await ordersApi.create(input, idem.current);
      onSaved(o);
    } catch (e) {
      if (!order && isProblem(e) && e.status >= 400 && e.status < 500) idem.current = newIdempotencyKey();
      // Los índices del backend son sobre las líneas enviadas (sin las vacías).
      const fe = fieldErrors(e);
      const out: Record<string, string> = {};
      for (const [k, v] of Object.entries(fe)) {
        const m = /^items\.(\d+)\.(.+)$/.exec(k);
        out[m ? `line.${items[Number(m[1])]?.key}.${m[2]}` : k] = v;
      }
      setErrs(out);
      if (order && isProblem(e) && e.status === 409) onConflict?.();
      setMsg(isProblem(e) && e.status === 422 ? t('checkFields') : isProblem(e) && e.status === 409 ? t('reloadOrder', { error: errorText(e) }) : errorText(e));
    } finally {
      setBusy(false);
    }
  };

  const err = (k: string) => (errs[k] ? <span className="err">{errs[k]}</span> : null);

  return (
    <Modal open onClose={onClose} title={order ? t('editTitle', { number: order.number }) : t('newTitle')} sub={t('sub')} wide bare>
      <form onSubmit={(e) => void submit(e)} noValidate style={{ display: 'contents' }}>
        <div className="modal-b">
          <div className="form-grid">
            <CustomerSearch
              label={t('customer')}
              value={customer?.id ?? order?.customer_id ?? ''}
              activeOnly
              disabled={!!order}
              onChange={() => undefined}
              onSelect={(c) => {
                if (c && c.id === customer?.id) return;
                setCustomer(c);
                if (c && !order) setCurrency(c.currency);
                if (!c) setLines([{ key: seq.current++, plan_id: '', quantity: '1' }]);
              }}
              error={err('customer_id')}
            />
            <label className="field" htmlFor="of-cur">
              {t('currency')}
              <select className="select" id="of-cur" value={currency} onChange={(e) => setCurrency(e.target.value as Currency)}>
                <option value="PEN">{t('pen')}</option>
                <option value="USD">{t('usd')}</option>
              </select>
              {err('currency')}
            </label>
          </div>

          <h3 style={{ margin: '16px 0 8px' }}>{t('lines')}</h3>
          {customer && prods.error ? (
            <Note kind="warn" icon="tri">
              {t('catalogError')} {errorText(prods.error)}
            </Note>
          ) : null}
          {customer && !prods.loading && !plans.length ? <Note icon="info">{t('noPlans')}</Note> : null}
          <div style={{ display: 'grid', gap: 8 }}>
            {lines.map((l, i) => {
              const x = byId(l.plan_id);
              const price = x ? currentPrice(x.plan, currency) : undefined;
              const hourly = x?.plan.limits?.billing_unit === 'hour';
              return (
                <div key={l.key} style={{ display: 'grid', gridTemplateColumns: 'minmax(0,1fr) 110px auto', gap: 8, alignItems: 'start' }}>
                  <label className="field" htmlFor={`of-pl-${l.key}`}>
                    {t('planN', { n: i + 1 })}
                    <select className="select" id={`of-pl-${l.key}`} value={l.plan_id} disabled={!customer} aria-invalid={!!errs[`line.${l.key}.plan_id`]} onChange={(e) => setLine(l.key, { plan_id: e.target.value })}>
                      <option value="">{customer ? t('choosePlan') : t('chooseCustomerFirst')}</option>
                      {plansBySector.map(([sector, items]) => (
                        <optgroup key={sector} label={sector}>
                          {items.map(({ plan, product }) => {
                            const p = currentPrice(plan, currency);
                            return (
                              <option key={plan.id} value={plan.id} disabled={!p}>
                                {product.name} · {plan.name} ({cycleLabel(plan)}) — {p ? moneyMinor(p.price_minor, currency) : t('noPrice', { currency })}
                              </option>
                            );
                          })}
                        </optgroup>
                      ))}
                    </select>
                    {price?.setup_fee_minor ? <small className="hint">{t('setupFee', { amount: moneyMinor(price.setup_fee_minor, currency) })}</small> : null}
                    {err(`line.${l.key}.plan_id`)}
                  </label>
                  <label className="field" htmlFor={`of-q-${l.key}`}>
                    {hourly ? t('hours') : t('quantity')}
                    <input className="input" id={`of-q-${l.key}`} inputMode="decimal" value={l.quantity} aria-invalid={!!errs[`line.${l.key}.quantity`]} onChange={(e) => setLine(l.key, { quantity: e.target.value })} />
                    {err(`line.${l.key}.quantity`)}
                  </label>
                  <button type="button" className="btn sm" style={{ marginTop: 22 }} aria-label={t('removeLine', { n: i + 1 })} disabled={lines.length === 1} onClick={() => setLines((ls) => ls.filter((y) => y.key !== l.key))}>
                    <Icon name="x" size="sm" />
                  </button>
                  {x?.product.requires_domain ? (
                    <label className="field" htmlFor={`of-dom-${l.key}`} style={{ gridColumn: '1 / -1' }}>
                      {t('domain')}
                      <input className="input" id={`of-dom-${l.key}`} placeholder={t('domainPh')} autoComplete="off" value={l.domain ?? ''} aria-invalid={!!errs[`line.${l.key}.domain`]} onChange={(e) => setLine(l.key, { domain: e.target.value })} />
                      <small className="hint">{t('domainHint')}</small>
                      {err(`line.${l.key}.domain`)}
                    </label>
                  ) : null}
                </div>
              );
            })}
          </div>
          {err('items')}
          <div style={{ display: 'flex', justifyContent: 'space-between', alignItems: 'center', marginTop: 10 }}>
            <button type="button" className="btn sm" disabled={!customer} onClick={() => setLines((ls) => [...ls, { key: seq.current++, plan_id: '', quantity: '1' }])}>
              <Icon name="plus" size="sm" />
              {t('addLine')}
            </button>
            <span className="sub" aria-live="polite">
              {previewLoading ? <span>{t('calculating')} </span> : null}
              {preview ? <>{t('subtotal')} <b>{moneyMinor(preview.subtotal_minor, currency)}</b> · {t('tax', { rate: Number(preview.tax_rate_percent) })} <b>{moneyMinor(preview.tax_minor, currency)}</b> · {t('total')} <b>{moneyMinor(preview.total_minor, currency)}</b></> : <>{t('estimated')} <b>{moneyMinor(estimate, currency)}</b></>}
            </span>
          </div>
          {previewFailed ? <small className="hint">{t('previewFailed')}</small> : null}
          <label className="field full" htmlFor="of-notes" style={{ marginTop: 12 }}>
            {t('notes')}
            <textarea className="input" id="of-notes" rows={2} value={notes} onChange={(e) => setNotes(e.target.value)} />
          </label>
          <div className="err" role="alert">
            {msg}
          </div>
        </div>
        <div className="modal-f">
          <button type="button" className="btn" onClick={onClose}>
            {t('cancel')}
          </button>
          <button className="btn primary" type="submit" disabled={busy || !customer}>
            {busy ? (order ? t('saving') : t('creating')) : (order ? t('saveChanges') : t('create'))}
          </button>
        </div>
      </form>
    </Modal>
  );
}
