/**
 * P-BIL · Cupones / promociones (billing.coupon.*): listado con filtros, alta,
 * edición con control de versión, activar/desactivar y eliminar. El canje
 * (uses_count) ocurre en el checkout, no aquí. Solo los públicos se muestran en
 * el bloque «promoción» del widget embebible.
 */
import { useEffect, useMemo, useState } from 'react';
import { useTranslation } from 'react-i18next';
import i18n from '../../../i18n';
import { isProblem, type Coupon, type CouponInput, type Currency, type DiscountType, DISCOUNT_TYPE_LABELS, type Product } from '@hub/api';
import { useApp } from '../../../app/context';
import { DataTable, type Column } from '../../../components/DataTable';
import { Sheet } from '../../../components/Modal';
import { Chip, EmptyState, Note, SearchBox, Select, Skeleton, Spinner, Switch, Toolbar } from '../../../components/ui';
import { errorText, moneyMinor, useCan, useLoad, useLookups } from '../clientes/shared';
import { hub } from '../../../auth/client';

const NS = 'catalog-coupons';
i18n.addResourceBundle('es', NS, {
  global: 'Global',
  from: 'Desde {{date}}',
  until: 'Hasta {{date}}',
  noLimit: 'Sin límite',
  deactivated: 'Cupón desactivado',
  activated: 'Cupón activado',
  updateFailed: 'No se pudo actualizar',
  deleted: 'Cupón eliminado',
  deleteFailed: 'No se pudo eliminar',
  alreadyUsed: 'El cupón ya se usó; desactívelo en lugar de eliminarlo.',
  code: 'Código',
  description: 'Descripción',
  discount: 'Descuento',
  scope: 'Alcance',
  validity: 'Vigencia',
  uses: 'Usos',
  public: 'Público',
  yes: 'Sí',
  no: 'No',
  status: 'Estado',
  active: 'Activo',
  inactive: 'Inactivo',
  edit: 'Editar',
  deactivate: 'Desactivar',
  activate: 'Activar',
  delete: 'Eliminar',
  couponCount: '{{n}} cupones',
  searchPh: 'Código o descripción…',
  searchLabel: 'Buscar cupones',
  activeAndInactive: 'Activos e inactivos',
  activeM: 'Activos',
  inactiveM: 'Inactivos',
  visibility: 'Visibilidad',
  all: 'Todos',
  publicM: 'Públicos',
  privateM: 'Privados',
  newCouponBtn: '＋ Nuevo cupón',
  loadError: 'No se pudieron cargar los cupones: {{error}}',
  retry: 'Reintentar',
  coupons: 'Cupones',
  prev: 'Anterior',
  next: 'Siguiente',
  empty: 'Sin cupones',
  adjustFilters: 'Ajuste la búsqueda o los filtros.',
  createFirst: 'Cree el primer cupón o promoción.',
  saved: 'Cupón guardado',
  created: 'Cupón creado',
  saveFailed: 'No se pudo guardar',
  conflict: 'Cambió en otra sesión. Se recargaron los datos.',
  checkFields: 'Revise los campos. {{error}}',
  newCoupon: 'Nuevo cupón',
  subUses: '{{type}} · {{n}} usos',
  couponOrPromo: 'Cupón o promoción',
  loadingCoupon: 'Cargando cupón',
  codeHint: 'Letras, números y . _ - ; se guarda en MAYÚSCULAS',
  discountType: 'Tipo de descuento',
  percentage: 'Porcentaje',
  fixedAmount: 'Monto fijo',
  percentLabel: 'Porcentaje (%)',
  percentHint: 'Mayor que 0 y hasta 100',
  amount: 'Monto',
  amountHint: 'En unidades (p. ej. 10.00)',
  currency: 'Moneda',
  soles: 'Soles (S/)',
  dollars: 'Dólares (US$)',
  brandOptional: 'Marca (opcional)',
  allBrands: 'Todas las marcas',
  productOptional: 'Producto (opcional)',
  allProducts: 'Todos los productos',
  validFrom: 'Válido desde',
  validUntil: 'Válido hasta',
  maxUses: 'Usos máximos (opcional)',
  maxUsesHint: 'Vacío: sin límite',
  couponActive: 'Cupón activo',
  publicWeb: 'Público en la web',
  showWidget: 'Mostrar en el widget',
  saving: 'Guardando…',
  save: 'Guardar',
});
i18n.addResourceBundle('en', NS, {
  global: 'Global',
  from: 'From {{date}}',
  until: 'Until {{date}}',
  noLimit: 'No limit',
  deactivated: 'Coupon deactivated',
  activated: 'Coupon activated',
  updateFailed: 'Could not update',
  deleted: 'Coupon deleted',
  deleteFailed: 'Could not delete',
  alreadyUsed: 'The coupon has already been used; deactivate it instead of deleting it.',
  code: 'Code',
  description: 'Description',
  discount: 'Discount',
  scope: 'Scope',
  validity: 'Validity',
  uses: 'Uses',
  public: 'Public',
  yes: 'Yes',
  no: 'No',
  status: 'Status',
  active: 'Active',
  inactive: 'Inactive',
  edit: 'Edit',
  deactivate: 'Deactivate',
  activate: 'Activate',
  delete: 'Delete',
  couponCount: '{{n}} coupons',
  searchPh: 'Code or description…',
  searchLabel: 'Search coupons',
  activeAndInactive: 'Active and inactive',
  activeM: 'Active',
  inactiveM: 'Inactive',
  visibility: 'Visibility',
  all: 'All',
  publicM: 'Public',
  privateM: 'Private',
  newCouponBtn: '＋ New coupon',
  loadError: 'Could not load the coupons: {{error}}',
  retry: 'Retry',
  coupons: 'Coupons',
  prev: 'Previous',
  next: 'Next',
  empty: 'No coupons',
  adjustFilters: 'Adjust the search or filters.',
  createFirst: 'Create the first coupon or promotion.',
  saved: 'Coupon saved',
  created: 'Coupon created',
  saveFailed: 'Could not save',
  conflict: 'It was changed in another session. The data was reloaded.',
  checkFields: 'Check the fields. {{error}}',
  newCoupon: 'New coupon',
  subUses: '{{type}} · {{n}} uses',
  couponOrPromo: 'Coupon or promotion',
  loadingCoupon: 'Loading coupon',
  codeHint: 'Letters, numbers and . _ - ; saved in UPPERCASE',
  discountType: 'Discount type',
  percentage: 'Percentage',
  fixedAmount: 'Fixed amount',
  percentLabel: 'Percentage (%)',
  percentHint: 'Greater than 0 and up to 100',
  amount: 'Amount',
  amountHint: 'In currency units (e.g. 10.00)',
  currency: 'Currency',
  soles: 'Soles (S/)',
  dollars: 'US dollars (US$)',
  brandOptional: 'Brand (optional)',
  allBrands: 'All brands',
  productOptional: 'Product (optional)',
  allProducts: 'All products',
  validFrom: 'Valid from',
  validUntil: 'Valid until',
  maxUses: 'Maximum uses (optional)',
  maxUsesHint: 'Empty: no limit',
  couponActive: 'Coupon active',
  publicWeb: 'Public on the website',
  showWidget: 'Show in the widget',
  saving: 'Saving…',
  save: 'Save',
});
const tr = (key: string, opts?: Record<string, unknown>): string => i18n.t(key, { ns: NS, ...opts });

const PER = 50;

type Draft = {
  code: string; description: string; discount_type: DiscountType;
  percent: string; amount: string; currency: Currency;
  brand_id: string; product_id: string; valid_from: string; valid_until: string;
  max_uses: string; is_active: boolean; is_public: boolean;
};

const initial = (): Draft => ({
  code: '', description: '', discount_type: 'percent', percent: '', amount: '', currency: 'PEN',
  brand_id: '', product_id: '', valid_from: '', valid_until: '', max_uses: '', is_active: true, is_public: false,
});

const fromCoupon = (c: Coupon): Draft => ({
  code: c.code, description: c.description ?? '', discount_type: c.discount_type,
  percent: c.discount_percent == null ? '' : String(c.discount_percent),
  amount: c.discount_minor == null ? '' : (c.discount_minor / 100).toString(),
  currency: c.currency ?? 'PEN', brand_id: c.brand_id ?? '', product_id: c.product_id ?? '',
  valid_from: c.valid_from ?? '', valid_until: c.valid_until ?? '', max_uses: c.max_uses == null ? '' : String(c.max_uses),
  is_active: c.is_active, is_public: c.is_public,
});

const discountText = (c: Coupon) => (c.discount_type === 'percent' ? `${c.discount_percent}%` : c.discount_minor == null ? '—' : moneyMinor(c.discount_minor, c.currency ?? 'PEN'));
const scopeText = (c: Coupon) => [c.brand_name, c.product_name].filter(Boolean).join(' · ') || tr('global');
const vigencia = (c: Coupon) => (c.valid_from && c.valid_until ? `${c.valid_from} → ${c.valid_until}` : c.valid_from ? tr('from', { date: c.valid_from }) : c.valid_until ? tr('until', { date: c.valid_until }) : tr('noLimit'));

export function CouponsPanel() {
  const { t } = useTranslation(NS);
  const can = useCan();
  const { toast } = useApp();
  const [q, setQ] = useState('');
  const [qDeb, setQDeb] = useState('');
  const [active, setActive] = useState('');
  const [pub, setPub] = useState('');
  const [cursor, setCursor] = useState<string | null>(null);
  const [editor, setEditor] = useState<{ id?: string } | null>(null);
  const [busyId, setBusyId] = useState<string | null>(null);

  const filter = useMemo(
    () => ({ is_active: active === '' ? undefined : (active as 'true' | 'false'), is_public: pub === '' ? undefined : (pub as 'true' | 'false') }),
    [active, pub],
  );
  const res = useLoad(() => hub.billing.coupons({ q: qDeb, size: PER, cursor, filter }), [qDeb, filter, cursor]);
  const rows = res.data?.data ?? [];
  const meta = res.data?.meta;
  useEffect(() => { const t = setTimeout(() => { setCursor(null); setQDeb(q.trim()); }, 300); return () => clearTimeout(t); }, [q]);

  const toggle = async (c: Coupon) => {
    if (!can('billing.coupon.update')) return;
    setBusyId(c.id);
    try {
      await hub.billing.updateCoupon(c.id, { version: c.version, is_active: !c.is_active });
      toast(c.is_active ? t('deactivated') : t('activated'), c.code);
      res.reload();
    } catch (e) { toast(t('updateFailed'), errorText(e), 'err'); res.reload(); }
    finally { setBusyId(null); }
  };
  const remove = async (c: Coupon) => {
    if (!can('billing.coupon.delete')) return;
    setBusyId(c.id);
    try {
      await hub.billing.deleteCoupon(c.id);
      toast(t('deleted'), c.code);
      res.reload();
    } catch (e) {
      toast(t('deleteFailed'), isProblem(e) && e.status === 409 ? t('alreadyUsed') : errorText(e), 'err');
    } finally { setBusyId(null); }
  };

  const columns: Column<Coupon>[] = [
    { key: 'code', header: t('code'), className: 'mono nw', render: (c) => <button type="button" className="rowlink" style={{ background: 'none', border: 0, padding: 0, cursor: 'pointer' }} onClick={() => setEditor({ id: c.id })}>{c.code}</button> },
    { key: 'desc', header: t('description'), minWidth: 180, render: (c) => c.description || <span className="sub">—</span> },
    { key: 'disc', header: t('discount'), className: 'nw', render: (c) => <><b>{discountText(c)}</b> <span className="sub">{DISCOUNT_TYPE_LABELS[c.discount_type]}</span></> },
    { key: 'scope', header: t('scope'), render: (c) => scopeText(c) },
    { key: 'vig', header: t('validity'), className: 'nw', render: (c) => <span className="sub">{vigencia(c)}</span> },
    { key: 'uses', header: t('uses'), align: 'r', className: 'nw', render: (c) => `${c.uses_count}${c.max_uses == null ? '' : ` / ${c.max_uses}`}` },
    { key: 'pub', header: t('public'), render: (c) => (c.is_public ? <Chip kind="info">{t('yes')}</Chip> : <Chip>{t('no')}</Chip>) },
    { key: 'st', header: t('status'), render: (c) => <Chip kind={c.is_active ? 'ok' : ''}>{c.is_active ? t('active') : t('inactive')}</Chip> },
    {
      key: 'act', header: '', align: 'r', className: 'nw',
      render: (c) => (
        <span style={{ display: 'inline-flex', gap: 6 }}>
          {can('billing.coupon.update') ? <button type="button" className="btn sm" onClick={() => setEditor({ id: c.id })}>{t('edit')}</button> : null}
          {can('billing.coupon.update') ? <button type="button" className="btn sm" disabled={busyId === c.id} onClick={() => void toggle(c)}>{c.is_active ? t('deactivate') : t('activate')}</button> : null}
          {can('billing.coupon.delete') ? <button type="button" className="btn sm" disabled={busyId === c.id} onClick={() => void remove(c)}>{t('delete')}</button> : null}
        </span>
      ),
    },
  ];

  return <>
    <Toolbar count={res.loading ? <Spinner size="sm" /> : t('couponCount', { n: `${rows.length}${meta?.next_cursor ? '+' : ''}` })}>
      <SearchBox value={q} onChange={(v) => { setQ(v); setCursor(null); }} placeholder={t('searchPh')} label={t('searchLabel')} />
      <Select value={active} onChange={(v) => { setActive(v); setCursor(null); }} label={t('status')} options={[['', t('activeAndInactive')], ['true', t('activeM')], ['false', t('inactiveM')]]} />
      <Select value={pub} onChange={(v) => { setPub(v); setCursor(null); }} label={t('visibility')} options={[['', t('all')], ['true', t('publicM')], ['false', t('privateM')]]} />
      {can('billing.coupon.create') ? <button type="button" className="btn primary" onClick={() => setEditor({})}>{t('newCouponBtn')}</button> : null}
    </Toolbar>
    <section className="card" aria-busy={res.loading}>
      {res.error ? <div className="card-b"><Note kind="warn" role="alert">{t('loadError', { error: errorText(res.error) })} <button type="button" className="btn sm" onClick={res.reload}>{t('retry')}</button></Note></div>
        : res.loading ? <Skeleton variant="table" rows={6} />
          : rows.length ? <><DataTable columns={columns} rows={rows} rowKey={(c) => c.id} caption={t('coupons')} />
            <div className="card-b" style={{ display: 'flex', justifyContent: 'flex-end', gap: 8 }}>
              <button type="button" className="btn sm" disabled={res.loading || !meta?.prev_cursor} onClick={() => setCursor(meta?.prev_cursor ?? null)}>{t('prev')}</button>
              <button type="button" className="btn sm" disabled={res.loading || !meta?.next_cursor} onClick={() => setCursor(meta?.next_cursor ?? null)}>{t('next')}</button>
            </div></>
            : <EmptyState title={t('empty')} text={q || active || pub ? t('adjustFilters') : t('createFirst')} />}
    </section>
    {editor ? <CouponEditor id={editor.id} onClose={() => setEditor(null)} onChanged={res.reload} /> : null}
  </>;
}

function CouponEditor({ id, onClose, onChanged }: { id?: string; onClose: () => void; onChanged: () => void }) {
  const { t } = useTranslation(NS);
  const { toast } = useApp();
  const can = useCan();
  const { brands } = useLookups();
  const detail = useLoad(() => (id ? hub.billing.coupon(id) : Promise.resolve(null)), [id]);
  const products = useLoad(() => hub.catalog.products.list({ size: 200, filter: { is_active: true } }).then((r) => r.data), []);
  const [input, setInput] = useState<Draft>(initial);
  const [entity, setEntity] = useState<Coupon | null>(null);
  const [busy, setBusy] = useState(false);
  const allowed = id ? can('billing.coupon.update') : can('billing.coupon.create');

  useEffect(() => { if (detail.data) { setEntity(detail.data); setInput(fromCoupon(detail.data)); } }, [detail.data]);
  const set = <K extends keyof Draft>(key: K, value: Draft[K]) => setInput((prev) => ({ ...prev, [key]: value }));

  const payload = (): CouponInput => ({
    code: input.code.trim(),
    description: input.description.trim() || null,
    discount_type: input.discount_type,
    discount_percent: input.discount_type === 'percent' ? Number(input.percent) : null,
    discount_minor: input.discount_type === 'fixed' ? Math.round(Number(input.amount) * 100) : null,
    currency: input.discount_type === 'fixed' ? input.currency : null,
    brand_id: input.brand_id || null,
    product_id: input.product_id || null,
    valid_from: input.valid_from || null,
    valid_until: input.valid_until || null,
    max_uses: input.max_uses.trim() === '' ? null : Number(input.max_uses),
    is_active: input.is_active,
    is_public: input.is_public,
  });

  const valid = input.code.trim() !== '' && (input.discount_type === 'percent' ? Number(input.percent) > 0 && Number(input.percent) <= 100 : Number(input.amount) > 0);

  const save = async () => {
    if (!allowed || !valid) return;
    setBusy(true);
    try {
      if (entity) {
        const saved = await hub.billing.updateCoupon(entity.id, { version: entity.version, ...payload() });
        setEntity(saved); setInput(fromCoupon(saved)); toast(t('saved'), saved.code); detail.reload(); onChanged();
      } else {
        const created = await hub.billing.createCoupon(payload());
        toast(t('created'), created.code); onChanged(); onClose();
      }
    } catch (e) {
      const conflict = isProblem(e) && e.status === 409;
      toast(t('saveFailed'), conflict ? t('conflict') : isProblem(e) && e.status === 422 ? t('checkFields', { error: errorText(e) }) : errorText(e), 'err');
      if (conflict) detail.reload();
    } finally { setBusy(false); }
  };

  return <Sheet open onClose={onClose} title={entity ? entity.code : t('newCoupon')} sub={entity ? t('subUses', { type: DISCOUNT_TYPE_LABELS[entity.discount_type], n: entity.uses_count }) : t('couponOrPromo')}>
    {id && detail.loading && !detail.data ? <Spinner centered label={t('loadingCoupon')} /> : detail.error ? <Note kind="warn" role="alert">{errorText(detail.error)} <button type="button" className="btn sm" onClick={detail.reload}>{t('retry')}</button></Note> : <div style={{ display: 'grid', gap: 12 }}>
      <FieldText label={t('code')} value={input.code} disabled={!allowed} hint={t('codeHint')} onChange={(v) => set('code', v)} />
      <FieldText label={t('description')} value={input.description} disabled={!allowed} multiline onChange={(v) => set('description', v)} />
      <div className="grid g-2">
        <label className="field">{t('discountType')}<Select value={input.discount_type} disabled={!allowed} options={[['percent', t('percentage')], ['fixed', t('fixedAmount')]]} onChange={(v) => set('discount_type', v as DiscountType)} /></label>
        {input.discount_type === 'percent'
          ? <FieldText label={t('percentLabel')} type="number" value={input.percent} disabled={!allowed} hint={t('percentHint')} onChange={(v) => set('percent', v)} />
          : <FieldText label={t('amount')} type="number" value={input.amount} disabled={!allowed} hint={t('amountHint')} onChange={(v) => set('amount', v)} />}
      </div>
      {input.discount_type === 'fixed' ? <label className="field">{t('currency')}<Select value={input.currency} disabled={!allowed} options={[['PEN', t('soles')], ['USD', t('dollars')]]} onChange={(v) => set('currency', v as Currency)} /></label> : null}
      <div className="grid g-2">
        <label className="field">{t('brandOptional')}<Select value={input.brand_id} disabled={!allowed} options={[['', t('allBrands')], ...brands.map((b) => [b.id, b.name] as [string, string])]} onChange={(v) => set('brand_id', v)} /></label>
        <label className="field">{t('productOptional')}<Select value={input.product_id} disabled={!allowed} options={[['', t('allProducts')], ...(products.data ?? []).map((p: Product) => [p.id, p.name] as [string, string])]} onChange={(v) => set('product_id', v)} /></label>
      </div>
      <div className="grid g-2">
        <FieldText label={t('validFrom')} type="date" value={input.valid_from} disabled={!allowed} onChange={(v) => set('valid_from', v)} />
        <FieldText label={t('validUntil')} type="date" value={input.valid_until} disabled={!allowed} onChange={(v) => set('valid_until', v)} />
      </div>
      <FieldText label={t('maxUses')} type="number" value={input.max_uses} disabled={!allowed} hint={t('maxUsesHint')} onChange={(v) => set('max_uses', v)} />
      <div style={{ display: 'flex', flexWrap: 'wrap', gap: 20 }}>
        <span style={{ display: 'inline-flex', gap: 10, alignItems: 'center' }}>{t('active')} <Switch checked={input.is_active} disabled={!allowed} label={t('couponActive')} onChange={(v) => set('is_active', v)} /></span>
        <span style={{ display: 'inline-flex', gap: 10, alignItems: 'center' }}>{t('publicWeb')} <Switch checked={input.is_public} disabled={!allowed} label={t('showWidget')} onChange={(v) => set('is_public', v)} /></span>
      </div>
      {allowed ? <button type="button" className="btn primary" disabled={busy || !valid} onClick={() => void save()}>{busy ? t('saving') : t('save')}</button> : null}
    </div>}
  </Sheet>;
}

function FieldText({ label, value, onChange, disabled, hint, multiline, type = 'text' }: { label: string; value: string; onChange: (v: string) => void; disabled?: boolean; hint?: string; multiline?: boolean; type?: string }) {
  return <label className="field">{label}{multiline ? <textarea className="input" value={value} disabled={disabled} onChange={(e) => onChange(e.target.value)} rows={2} /> : <input className="input" type={type} value={value} disabled={disabled} onChange={(e) => onChange(e.target.value)} />}{hint ? <small className="hint">{hint}</small> : null}</label>;
}
