/**
 * P-BIL · Cupones / promociones (billing.coupon.*): listado con filtros, alta,
 * edición con control de versión, activar/desactivar y eliminar. El canje
 * (uses_count) ocurre en el checkout, no aquí. Solo los públicos se muestran en
 * el bloque «promoción» del widget embebible.
 */
import { useEffect, useMemo, useState } from 'react';
import { isProblem, type Coupon, type CouponInput, type Currency, type DiscountType, DISCOUNT_TYPE_LABELS, type Product } from '@hub/api';
import { useApp } from '../../../app/context';
import { DataTable, type Column } from '../../../components/DataTable';
import { Sheet } from '../../../components/Modal';
import { Chip, EmptyState, Note, SearchBox, Select, Skeleton, Spinner, Switch, Toolbar } from '../../../components/ui';
import { errorText, moneyMinor, useCan, useLoad, useLookups } from '../clientes/shared';
import { hub } from '../../../auth/client';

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
const scopeText = (c: Coupon) => [c.brand_name, c.product_name].filter(Boolean).join(' · ') || 'Global';
const vigencia = (c: Coupon) => (c.valid_from && c.valid_until ? `${c.valid_from} → ${c.valid_until}` : c.valid_from ? `Desde ${c.valid_from}` : c.valid_until ? `Hasta ${c.valid_until}` : 'Sin límite');

export function CouponsPanel() {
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
      toast(c.is_active ? 'Cupón desactivado' : 'Cupón activado', c.code);
      res.reload();
    } catch (e) { toast('No se pudo actualizar', errorText(e), 'err'); res.reload(); }
    finally { setBusyId(null); }
  };
  const remove = async (c: Coupon) => {
    if (!can('billing.coupon.delete')) return;
    setBusyId(c.id);
    try {
      await hub.billing.deleteCoupon(c.id);
      toast('Cupón eliminado', c.code);
      res.reload();
    } catch (e) {
      toast('No se pudo eliminar', isProblem(e) && e.status === 409 ? 'El cupón ya se usó; desactívelo en lugar de eliminarlo.' : errorText(e), 'err');
    } finally { setBusyId(null); }
  };

  const columns: Column<Coupon>[] = [
    { key: 'code', header: 'Código', className: 'mono nw', render: (c) => <button type="button" className="rowlink" style={{ background: 'none', border: 0, padding: 0, cursor: 'pointer' }} onClick={() => setEditor({ id: c.id })}>{c.code}</button> },
    { key: 'desc', header: 'Descripción', minWidth: 180, render: (c) => c.description || <span className="sub">—</span> },
    { key: 'disc', header: 'Descuento', className: 'nw', render: (c) => <><b>{discountText(c)}</b> <span className="sub">{DISCOUNT_TYPE_LABELS[c.discount_type]}</span></> },
    { key: 'scope', header: 'Alcance', render: (c) => scopeText(c) },
    { key: 'vig', header: 'Vigencia', className: 'nw', render: (c) => <span className="sub">{vigencia(c)}</span> },
    { key: 'uses', header: 'Usos', align: 'r', className: 'nw', render: (c) => `${c.uses_count}${c.max_uses == null ? '' : ` / ${c.max_uses}`}` },
    { key: 'pub', header: 'Público', render: (c) => (c.is_public ? <Chip kind="info">Sí</Chip> : <Chip>No</Chip>) },
    { key: 'st', header: 'Estado', render: (c) => <Chip kind={c.is_active ? 'ok' : ''}>{c.is_active ? 'Activo' : 'Inactivo'}</Chip> },
    {
      key: 'act', header: '', align: 'r', className: 'nw',
      render: (c) => (
        <span style={{ display: 'inline-flex', gap: 6 }}>
          {can('billing.coupon.update') ? <button type="button" className="btn sm" onClick={() => setEditor({ id: c.id })}>Editar</button> : null}
          {can('billing.coupon.update') ? <button type="button" className="btn sm" disabled={busyId === c.id} onClick={() => void toggle(c)}>{c.is_active ? 'Desactivar' : 'Activar'}</button> : null}
          {can('billing.coupon.delete') ? <button type="button" className="btn sm" disabled={busyId === c.id} onClick={() => void remove(c)}>Eliminar</button> : null}
        </span>
      ),
    },
  ];

  return <>
    <Toolbar count={res.loading ? <Spinner size="sm" /> : `${rows.length}${meta?.next_cursor ? '+' : ''} cupones`}>
      <SearchBox value={q} onChange={(v) => { setQ(v); setCursor(null); }} placeholder="Código o descripción…" label="Buscar cupones" />
      <Select value={active} onChange={(v) => { setActive(v); setCursor(null); }} label="Estado" options={[['', 'Activos e inactivos'], ['true', 'Activos'], ['false', 'Inactivos']]} />
      <Select value={pub} onChange={(v) => { setPub(v); setCursor(null); }} label="Visibilidad" options={[['', 'Todos'], ['true', 'Públicos'], ['false', 'Privados']]} />
      {can('billing.coupon.create') ? <button type="button" className="btn primary" onClick={() => setEditor({})}>＋ Nuevo cupón</button> : null}
    </Toolbar>
    <section className="card" aria-busy={res.loading}>
      {res.error ? <div className="card-b"><Note kind="warn" role="alert">No se pudieron cargar los cupones: {errorText(res.error)} <button type="button" className="btn sm" onClick={res.reload}>Reintentar</button></Note></div>
        : res.loading ? <Skeleton variant="table" rows={6} />
          : rows.length ? <><DataTable columns={columns} rows={rows} rowKey={(c) => c.id} caption="Cupones" />
            <div className="card-b" style={{ display: 'flex', justifyContent: 'flex-end', gap: 8 }}>
              <button type="button" className="btn sm" disabled={res.loading || !meta?.prev_cursor} onClick={() => setCursor(meta?.prev_cursor ?? null)}>Anterior</button>
              <button type="button" className="btn sm" disabled={res.loading || !meta?.next_cursor} onClick={() => setCursor(meta?.next_cursor ?? null)}>Siguiente</button>
            </div></>
            : <EmptyState title="Sin cupones" text={q || active || pub ? 'Ajuste la búsqueda o los filtros.' : 'Cree el primer cupón o promoción.'} />}
    </section>
    {editor ? <CouponEditor id={editor.id} onClose={() => setEditor(null)} onChanged={res.reload} /> : null}
  </>;
}

function CouponEditor({ id, onClose, onChanged }: { id?: string; onClose: () => void; onChanged: () => void }) {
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
        setEntity(saved); setInput(fromCoupon(saved)); toast('Cupón guardado', saved.code); detail.reload(); onChanged();
      } else {
        const created = await hub.billing.createCoupon(payload());
        toast('Cupón creado', created.code); onChanged(); onClose();
      }
    } catch (e) {
      const conflict = isProblem(e) && e.status === 409;
      toast('No se pudo guardar', conflict ? 'Cambió en otra sesión. Se recargaron los datos.' : isProblem(e) && e.status === 422 ? `Revise los campos. ${errorText(e)}` : errorText(e), 'err');
      if (conflict) detail.reload();
    } finally { setBusy(false); }
  };

  return <Sheet open onClose={onClose} title={entity ? entity.code : 'Nuevo cupón'} sub={entity ? `${DISCOUNT_TYPE_LABELS[entity.discount_type]} · ${entity.uses_count} usos` : 'Cupón o promoción'}>
    {id && detail.loading && !detail.data ? <Spinner centered label="Cargando cupón" /> : detail.error ? <Note kind="warn" role="alert">{errorText(detail.error)} <button type="button" className="btn sm" onClick={detail.reload}>Reintentar</button></Note> : <div style={{ display: 'grid', gap: 12 }}>
      <FieldText label="Código" value={input.code} disabled={!allowed} hint="Letras, números y . _ - ; se guarda en MAYÚSCULAS" onChange={(v) => set('code', v)} />
      <FieldText label="Descripción" value={input.description} disabled={!allowed} multiline onChange={(v) => set('description', v)} />
      <div className="grid g-2">
        <label className="field">Tipo de descuento<Select value={input.discount_type} disabled={!allowed} options={[['percent', 'Porcentaje'], ['fixed', 'Monto fijo']]} onChange={(v) => set('discount_type', v as DiscountType)} /></label>
        {input.discount_type === 'percent'
          ? <FieldText label="Porcentaje (%)" type="number" value={input.percent} disabled={!allowed} hint="Mayor que 0 y hasta 100" onChange={(v) => set('percent', v)} />
          : <FieldText label="Monto" type="number" value={input.amount} disabled={!allowed} hint="En unidades (p. ej. 10.00)" onChange={(v) => set('amount', v)} />}
      </div>
      {input.discount_type === 'fixed' ? <label className="field">Moneda<Select value={input.currency} disabled={!allowed} options={[['PEN', 'Soles (S/)'], ['USD', 'Dólares (US$)']]} onChange={(v) => set('currency', v as Currency)} /></label> : null}
      <div className="grid g-2">
        <label className="field">Marca (opcional)<Select value={input.brand_id} disabled={!allowed} options={[['', 'Todas las marcas'], ...brands.map((b) => [b.id, b.name] as [string, string])]} onChange={(v) => set('brand_id', v)} /></label>
        <label className="field">Producto (opcional)<Select value={input.product_id} disabled={!allowed} options={[['', 'Todos los productos'], ...(products.data ?? []).map((p: Product) => [p.id, p.name] as [string, string])]} onChange={(v) => set('product_id', v)} /></label>
      </div>
      <div className="grid g-2">
        <FieldText label="Válido desde" type="date" value={input.valid_from} disabled={!allowed} onChange={(v) => set('valid_from', v)} />
        <FieldText label="Válido hasta" type="date" value={input.valid_until} disabled={!allowed} onChange={(v) => set('valid_until', v)} />
      </div>
      <FieldText label="Usos máximos (opcional)" type="number" value={input.max_uses} disabled={!allowed} hint="Vacío: sin límite" onChange={(v) => set('max_uses', v)} />
      <div style={{ display: 'flex', flexWrap: 'wrap', gap: 20 }}>
        <span style={{ display: 'inline-flex', gap: 10, alignItems: 'center' }}>Activo <Switch checked={input.is_active} disabled={!allowed} label="Cupón activo" onChange={(v) => set('is_active', v)} /></span>
        <span style={{ display: 'inline-flex', gap: 10, alignItems: 'center' }}>Público en la web <Switch checked={input.is_public} disabled={!allowed} label="Mostrar en el widget" onChange={(v) => set('is_public', v)} /></span>
      </div>
      {allowed ? <button type="button" className="btn primary" disabled={busy || !valid} onClick={() => void save()}>{busy ? 'Guardando…' : 'Guardar'}</button> : null}
    </div>}
  </Sheet>;
}

function FieldText({ label, value, onChange, disabled, hint, multiline, type = 'text' }: { label: string; value: string; onChange: (v: string) => void; disabled?: boolean; hint?: string; multiline?: boolean; type?: string }) {
  return <label className="field">{label}{multiline ? <textarea className="input" value={value} disabled={disabled} onChange={(e) => onChange(e.target.value)} rows={2} /> : <input className="input" type={type} value={value} disabled={disabled} onChange={(e) => onChange(e.target.value)} />}{hint ? <small className="hint">{hint}</small> : null}</label>;
}
