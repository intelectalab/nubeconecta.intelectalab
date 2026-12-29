/**
 * P-CAT-01 · Catálogo contra la API real: productos por categoría, alta/edición de
 * producto y de plan con precios PEN/USD, activar/desactivar, complementos (addons),
 * paquetes (bundle), fichas técnicas de hosting y VPS (en el editor de producto/plan)
 * y precios de dominios por extensión (pestaña Dominios).
 *
 * Pendiente (no bloquea la venta): fichas de producto por marca y vista previa del
 * shortcode del catálogo (esta última va con el módulo WebConnector / «Tu web»).
 */
import { useEffect, useMemo, useState } from 'react';
import { useTranslation } from 'react-i18next';
import i18n from '../../../i18n';
import { currentPrice, cycleLabel, isProblem, type Plan, type Product } from '@hub/api';
import { useApp } from '../../../app/context';
import { useViewState } from '../../../app/storage';
import { filterParam, parseFilterParam } from '../../../app/filterParam';
import { DataTable, type Column } from '../../../components/DataTable';
import { Icon } from '../../../components/Icon';
import { Sheet } from '../../../components/Modal';
import { Chip, EmptyState, Kv, Note, PageHead, SearchBox, Select, Skeleton, Spinner, StatLine, Switch, Tabs, Toolbar } from '../../../components/ui';
import { errorText, moneyMinor, useCan, useLoad, useLookups } from '../clientes/shared';
import { PlanForm, ProductForm } from './CatalogForms';
import { ServiceTypesPanel } from './ServiceTypes';
import { DomainsPanel } from './Domains';
import { CouponsPanel } from './Coupons';
import { catalogApi } from './shared';

const NS = 'catalog-list';
i18n.addResourceBundle('es', NS, {
  noCurrentPrice: 'Sin precio vigente',
  products: 'Productos',
  serviceTypes: 'Tipos de servicio',
  domains: 'Dominios',
  promotions: 'Promociones',
  oneBrand: 'Una marca',
  allF: 'Todas',
  productDeactivated: 'Producto desactivado',
  productActivated: 'Producto activado',
  updateFailed: 'No se pudo actualizar',
  product: 'Producto',
  brand: 'Marca',
  sale: 'Venta',
  online: 'En línea',
  quote: 'Cotización',
  byQuote: 'Por cotización',
  plansPrices: 'Planes y precios vigentes',
  noPlans: 'Sin planes',
  status: 'Estado',
  active: 'Activo',
  inactive: 'Inactivo',
  plans: 'Planes',
  edit: 'Editar',
  deactivate: 'Desactivar',
  activate: 'Activar',
  commercial: 'Comercial',
  catalog: 'Catálogo',
  subDomains: 'Productos, tipos de servicio y dominios',
  subTypes: 'Productos y tipos de servicio',
  subPromos: 'Cupones y promociones del catálogo',
  catalogType: 'Tipo de catálogo',
  productCatalog: 'Catálogo de productos',
  productCatalogSub: 'Productos, planes y precios en soles y dólares',
  starterTitle: 'Catálogo de arranque',
  starterSub: 'Empieza con un conjunto de productos por rubro y ajusta los precios. Puedes cargar más de uno.',
  starterEmpty: 'Tu catálogo está vacío. Carga un rubro para tener qué vender en minutos.',
  starterImport: 'Cargar',
  starterItems: '{{cats}} categorías · {{prods}} productos',
  starterImporting: 'Cargando…',
  starterDone: 'Catálogo cargado',
  starterDoneMsg: '{{created}} productos nuevos, {{skipped}} ya existían. Ajusta los precios y actívalos.',
  starterFailed: 'No se pudo cargar el catálogo',
  starterError: 'No pudimos cargar los rubros.',
  newProduct: 'Nuevo producto',
  activeM: 'Activos',
  inactiveM: 'Inactivos',
  sellable: 'Vendibles online',
  categoriesError: 'No se pudieron cargar las categorías: {{error}}',
  categories: 'Categorías',
  productCount: '{{n}} productos',
  searchPh: 'Nombre o código…',
  searchProducts: 'Buscar productos',
  activeAndInactive: 'Activos e inactivos',
  catalogError: 'No se pudo cargar el catálogo: {{error}}',
  retry: 'Reintentar',
  noProducts: 'Sin productos',
  adjustFilters: 'Ajuste la búsqueda o los filtros.',
  emptyCategory: 'Esta categoría aún no tiene productos.',
  prev: 'Anterior',
  next: 'Siguiente',
  productUpdated: 'Producto actualizado',
  productCreated: 'Producto creado',
  planDeactivated: 'Plan desactivado',
  planActivated: 'Plan activado',
  planUpdateFailed: 'No se pudo actualizar el plan',
  addonSaveError: 'No se pudo guardar el complemento. Puede estar duplicado o tener datos no válidos; revise la selección e inténtelo de nuevo.',
  addonUpdated: 'Complemento actualizado',
  addonUpdateFailed: 'No se pudo actualizar el complemento',
  addonAdded: 'Complemento agregado',
  addonAddFailed: 'No se pudo agregar el complemento',
  addonRemoved: 'Complemento quitado',
  addonRemoveFailed: 'No se pudo quitar el complemento',
  loadingSheet: 'Cargando ficha del producto',
  billingType: 'Tipo de cobro',
  recurring: 'Recurrente',
  oneTime: 'Pago único',
  requiresContract: 'Requiere contrato',
  yes: 'Sí',
  no: 'No',
  exportNoTax: 'Exportación sin IGV',
  addons: 'Complementos',
  addonsError: 'No se pudieron cargar los complementos: {{error}}',
  loadingAddons: 'Cargando complementos',
  required: 'Requerido',
  addonRequired: 'Complemento requerido: {{name}}',
  remove: 'Quitar',
  noAddons: 'Sin complementos',
  noAddonsText: 'Agregue productos que puedan venderse junto con este producto.',
  searchActivePh: 'Buscar producto activo…',
  searchAddons: 'Buscar productos complemento',
  addonProduct: 'Producto complemento',
  selectProduct: 'Seleccione un producto',
  noProductsAvailable: 'Sin productos disponibles',
  loadingAddonProducts: 'Cargando productos complemento',
  add: 'Agregar',
  newPlan: 'Nuevo plan',
  productPlans: 'Planes del producto',
  plan: 'Plan',
  cycle: 'Ciclo',
  noPlansText: 'Cree un plan con su precio para poder venderlo en pedidos.',
  planUpdated: 'Plan actualizado',
  planCreated: 'Plan creado',
});
i18n.addResourceBundle('en', NS, {
  noCurrentPrice: 'No current price',
  products: 'Products',
  serviceTypes: 'Service types',
  domains: 'Domains',
  promotions: 'Promotions',
  oneBrand: 'One brand',
  allF: 'All',
  productDeactivated: 'Product deactivated',
  productActivated: 'Product activated',
  updateFailed: 'Could not update',
  product: 'Product',
  brand: 'Brand',
  sale: 'Sales channel',
  online: 'Online',
  quote: 'Quote',
  byQuote: 'By quote',
  plansPrices: 'Plans and current prices',
  noPlans: 'No plans',
  status: 'Status',
  active: 'Active',
  inactive: 'Inactive',
  plans: 'Plans',
  edit: 'Edit',
  deactivate: 'Deactivate',
  activate: 'Activate',
  commercial: 'Sales',
  catalog: 'Catalog',
  subDomains: 'Products, service types and domains',
  subTypes: 'Products and service types',
  subPromos: 'Catalog coupons and promotions',
  catalogType: 'Catalog type',
  productCatalog: 'Product catalog',
  productCatalogSub: 'Products, plans and prices in soles and US dollars',
  starterTitle: 'Starter catalog',
  starterSub: 'Start with a set of products by industry and adjust the prices. You can load more than one.',
  starterEmpty: 'Your catalog is empty. Load an industry set to have something to sell in minutes.',
  starterImport: 'Load',
  starterItems: '{{cats}} categories · {{prods}} products',
  starterImporting: 'Loading…',
  starterDone: 'Catalog loaded',
  starterDoneMsg: '{{created}} new products, {{skipped}} already existed. Adjust the prices and activate them.',
  starterFailed: 'Could not load the catalog',
  starterError: 'We could not load the industry sets.',
  newProduct: 'New product',
  activeM: 'Active',
  inactiveM: 'Inactive',
  sellable: 'Sellable online',
  categoriesError: 'Could not load the categories: {{error}}',
  categories: 'Categories',
  productCount: '{{n}} products',
  searchPh: 'Name or code…',
  searchProducts: 'Search products',
  activeAndInactive: 'Active and inactive',
  catalogError: 'Could not load the catalog: {{error}}',
  retry: 'Retry',
  noProducts: 'No products',
  adjustFilters: 'Adjust the search or filters.',
  emptyCategory: 'This category has no products yet.',
  prev: 'Previous',
  next: 'Next',
  productUpdated: 'Product updated',
  productCreated: 'Product created',
  planDeactivated: 'Plan deactivated',
  planActivated: 'Plan activated',
  planUpdateFailed: 'Could not update the plan',
  addonSaveError: 'The add-on could not be saved. It may be duplicated or contain invalid data; check the selection and try again.',
  addonUpdated: 'Add-on updated',
  addonUpdateFailed: 'Could not update the add-on',
  addonAdded: 'Add-on added',
  addonAddFailed: 'Could not add the add-on',
  addonRemoved: 'Add-on removed',
  addonRemoveFailed: 'Could not remove the add-on',
  loadingSheet: 'Loading product details',
  billingType: 'Billing type',
  recurring: 'Recurring',
  oneTime: 'One-time payment',
  requiresContract: 'Requires contract',
  yes: 'Yes',
  no: 'No',
  exportNoTax: 'Export without IGV tax',
  addons: 'Add-ons',
  addonsError: 'Could not load the add-ons: {{error}}',
  loadingAddons: 'Loading add-ons',
  required: 'Required',
  addonRequired: 'Required add-on: {{name}}',
  remove: 'Remove',
  noAddons: 'No add-ons',
  noAddonsText: 'Add products that can be sold together with this product.',
  searchActivePh: 'Search active product…',
  searchAddons: 'Search add-on products',
  addonProduct: 'Add-on product',
  selectProduct: 'Select a product',
  noProductsAvailable: 'No products available',
  loadingAddonProducts: 'Loading add-on products',
  add: 'Add',
  newPlan: 'New plan',
  productPlans: 'Product plans',
  plan: 'Plan',
  cycle: 'Cycle',
  noPlansText: 'Create a plan with its price so it can be sold in orders.',
  planUpdated: 'Plan updated',
  planCreated: 'Plan created',
});

const PER = 50;

type CatMode = 'productos' | 'tipos' | 'dominios' | 'promociones';

const priceText = (pl: Plan) =>
  (['PEN', 'USD'] as const)
    .map((c) => currentPrice(pl, c))
    .filter((p) => !!p)
    .map((p) => moneyMinor(p!.price_minor, p!.currency))
    .join(' · ') || i18n.t('noCurrentPrice', { ns: NS });

/**
 * Catálogo de arranque (historia 552): deja cargar un conjunto de productos por rubro al
 * catálogo de la organización con un clic. Idempotente en el backend. Reemplaza los
 * «planes de ejemplo» de «Mi sitio» por catálogo real cuando el inquilino lo carga.
 */
// Solo se muestra con el catálogo vacío (lo decide quien lo renderiza): es un arranque, no una recomendación permanente.
function StarterCatalogCard({ onImported }: { onImported: () => void }) {
  const { t } = useTranslation(NS);
  const { toast } = useApp();
  const lang: 'es' | 'en' = i18n.language?.startsWith('en') ? 'en' : 'es';
  const tpls = useLoad(() => catalogApi.starterTemplates.list(), []);
  const [busy, setBusy] = useState<string | null>(null);

  if (tpls.loading) return <section className="card" style={{ marginBottom: 14 }}><div className="card-b"><Skeleton variant="table" rows={2} /></div></section>;
  if (tpls.error) return <Note kind="warn" role="alert" style={{ marginBottom: 14 }}>{t('starterError')}</Note>;
  if (!tpls.data || tpls.data.length === 0) return null;

  const run = async (key: string) => {
    setBusy(key);
    try {
      const r = await catalogApi.starterTemplates.import(key);
      toast(t('starterDone'), t('starterDoneMsg', { created: r.created, skipped: r.skipped }));
      onImported();
    } catch (e) {
      toast(t('starterFailed'), errorText(e), 'err');
    } finally {
      setBusy(null);
    }
  };

  return (
    <section className="card" style={{ marginBottom: 14, borderLeft: '4px solid var(--brand)' }}>
      <div className="card-h"><span style={{ fontWeight: 700 }}><Icon name="bolt" size="sm" /> {t('starterTitle')}</span></div>
      <div className="card-b" style={{ display: 'grid', gap: 10 }}>
        <div className="muted sm">{t('starterEmpty')}</div>
        <div style={{ display: 'grid', gap: 10, gridTemplateColumns: 'repeat(auto-fit, minmax(min(100%, 260px), 1fr))' }}>
          {tpls.data.map((tpl) => (
            <div key={tpl.key} style={{ border: '1px solid var(--border, #e5e7eb)', borderRadius: 10, padding: 12, display: 'grid', gap: 6, alignContent: 'start' }}>
              <div style={{ fontWeight: 600 }}>{tpl.name[lang]}</div>
              <div className="muted sm" style={{ flex: 1 }}>{tpl.description[lang]}</div>
              <div className="muted sm">{t('starterItems', { cats: tpl.categories, prods: tpl.products })}</div>
              <div>
                <button type="button" className="btn sm primary" disabled={busy !== null} onClick={() => void run(tpl.key)}>
                  {busy === tpl.key ? <><Spinner size="sm" /> {t('starterImporting')}</> : <><Icon name="plus" size="sm" /> {t('starterImport')}</>}
                </button>
              </div>
            </div>
          ))}
        </div>
      </div>
    </section>
  );
}

export default function CatalogList({ param }: { param?: string | null }) {
  const { t } = useTranslation(NS);
  const { toast } = useApp();
  const can = useCan();
  const { brands } = useLookups();
  const [cat, setCat] = useViewState('cat.api.cat', '');
  const [q, setQ] = useViewState('cat.api.q', '');
  const [st, setSt] = useViewState('cat.api.st', '');
  const [sl, setSl] = useViewState('cat.api.sl', '');
  const [qDeb, setQDeb] = useState(q);
  const [cursor, setCursor] = useState<string | null>(null);
  const [form, setForm] = useState<{ product?: Product } | null>(null);
  const [openId, setOpenId] = useState<string | null>(null);
  const [busyId, setBusyId] = useState<string | null>(null);
  const [mode, setMode] = useViewState<CatMode>('cat.mode', 'productos');
  const modeTabs: { id: CatMode; label: string }[] = [
    { id: 'productos', label: t('products') },
    { id: 'tipos', label: t('serviceTypes') },
    { id: 'dominios', label: t('domains') },
    ...(can('billing.coupon.view') ? [{ id: 'promociones' as const, label: t('promotions') }] : []),
  ];

  const cats = useLoad(() => catalogApi.categories.list({ size: 100, sort: 'sort_order' }).then((r) => r.data), []);
  const categories = cats.data ?? [];

  // #catalogo/<código de categoría> preselecciona la pestaña; un token f~ aplica el filtro activo/inactivo.
  useEffect(() => {
    const f = parseFilterParam(param);
    if (f) { setMode('productos'); setSt(f.active ?? ''); setSl(f.sellable ?? ''); setCursor(null); return; }
    const m = param ? categories.find((c) => c.code === param || c.id === param) : undefined;
    if (m) setCat(m.id);
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [param, categories.length]);

  useEffect(() => {
    const t = setTimeout(() => {
      setCursor(null);
      setQDeb(q.trim());
    }, 300);
    return () => clearTimeout(t);
  }, [q]);

  const filter = useMemo(() => ({ category_id: cat || undefined, is_active: st === '' ? undefined : st === '1', sellable_online: sl === '' ? undefined : sl === '1' }), [cat, st, sl]);
  const res = useLoad(() => catalogApi.products.list({ q: qDeb, filter, cursor, size: PER }), [qDeb, filter, cursor]);
  const summary = useLoad(() => catalogApi.products.summary(), []);
  const sm = summary.data;
  const rows = res.data?.data ?? [];
  const meta = res.data?.meta;
  const brandName = (id: string | null) => (id ? (brands.find((b) => b.id === id)?.name ?? t('oneBrand')) : t('allF'));

  const toggle = async (p: Product) => {
    setBusyId(p.id);
    try {
      await catalogApi.products.update(p.id, p.version, { is_active: !p.is_active });
      toast(p.is_active ? t('productDeactivated') : t('productActivated'), p.name);
      res.reload();
    } catch (e) {
      toast(t('updateFailed'), errorText(e), 'err');
      res.reload();
    } finally {
      setBusyId(null);
    }
  };

  const canCreate = can('catalog.product.create');
  const canUpdate = can('catalog.product.update');

  const columns: Column<Product>[] = [
    {
      key: 'name',
      header: t('product'),
      minWidth: 220,
      render: (p) => (
        <>
          <button type="button" className="rowlink" style={{ background: 'none', border: 0, padding: 0, cursor: 'pointer' }} onClick={() => setOpenId(p.id)}>
            {p.name}
          </button>
          <div className="sub">
            <span className="mono">{p.code}</span> · {p.category?.name ?? '—'}
          </div>
        </>
      ),
    },
    { key: 'brand', header: t('brand'), className: 'nw', render: (p) => brandName(p.brand_id) },
    { key: 'sale', header: t('sale'), className: 'nw', render: (p) => (p.sellable_online ? <Chip kind="info">{t('online')}</Chip> : <Chip>{t('quote')}</Chip>) },
    {
      key: 'plans',
      header: t('plansPrices'),
      minWidth: 260,
      render: (p) =>
        p.plans?.length ? (
          <div style={{ display: 'grid', gap: 2 }}>
            {p.plans.map((pl) => (
              <div key={pl.id} className="sub" style={pl.is_active ? undefined : { textDecoration: 'line-through' }}>
                <b>{pl.name}</b> · {cycleLabel(pl)} · {priceText(pl)}
              </div>
            ))}
          </div>
        ) : (
          <span className="sub">{t('noPlans')}</span>
        ),
    },
    { key: 'st', header: t('status'), render: (p) => <Chip kind={p.is_active ? 'ok' : ''}>{p.is_active ? t('active') : t('inactive')}</Chip> },
    {
      key: 'act',
      header: '',
      align: 'r',
      className: 'nw',
      render: (p) => (
        <span style={{ display: 'inline-flex', gap: 6 }}>
          <button type="button" className="btn sm" onClick={() => setOpenId(p.id)}>
            {t('plans')}
          </button>
          {canUpdate ? (
            <>
              <button type="button" className="btn sm" onClick={() => setForm({ product: p })}>
                {t('edit')}
              </button>
              <button type="button" className="btn sm" disabled={busyId === p.id} onClick={() => void toggle(p)}>
                {p.is_active ? t('deactivate') : t('activate')}
              </button>
            </>
          ) : null}
        </span>
      ),
    },
  ];

  const tabs = [{ id: '', label: t('allF') }, ...categories.map((c) => ({ id: c.id, label: c.name }))];

  if (mode === 'dominios') {
    return <>
      <PageHead crumbs={[[ t('commercial'), 'catalogo' ], [t('catalog')]]} title={t('catalog')} sub={t('subDomains')} />
      <Tabs tabs={modeTabs} value={mode} onChange={setMode} label={t('catalogType')} style={{ marginBottom: 14 }} />
      <DomainsPanel />
    </>;
  }

  if (mode === 'tipos') {
    return <>
      <PageHead crumbs={[[ t('commercial'), 'catalogo' ], [t('catalog')]]} title={t('catalog')} sub={t('subTypes')} />
      <Tabs tabs={modeTabs} value={mode} onChange={setMode} label={t('catalogType')} style={{ marginBottom: 14 }} />
      <ServiceTypesPanel />
    </>;
  }

  if (mode === 'promociones') {
    return <>
      <PageHead crumbs={[[ t('commercial'), 'catalogo' ], [t('catalog')]]} title={t('catalog')} sub={t('subPromos')} />
      <Tabs tabs={modeTabs} value={mode} onChange={setMode} label={t('catalogType')} style={{ marginBottom: 14 }} />
      <CouponsPanel />
    </>;
  }

  return (
    <>
      <PageHead
        crumbs={[[t('commercial'), 'catalogo'], [t('productCatalog')]]}
        title={t('productCatalog')}
        sub={t('productCatalogSub')}
        actions={
          canCreate ? (
            <button type="button" className="btn primary" disabled={!categories.length} onClick={() => setForm({})}>
              <Icon name="plus" size="sm" />
              {t('newProduct')}
            </button>
          ) : null
        }
      />
      <Tabs tabs={modeTabs} value={mode} onChange={setMode} label={t('catalogType')} style={{ marginBottom: 14 }} />
      {sm ? (
        <StatLine
          items={[
            { label: t('products'), value: sm.total, to: 'catalogo', param: filterParam({}) },
            { label: t('activeM'), value: sm.active, tone: 'ok', to: 'catalogo', param: filterParam({ active: '1' }) },
            { label: t('inactiveM'), value: sm.inactive, to: 'catalogo', param: filterParam({ active: '0' }) },
            { label: t('sellable'), value: sm.sellable, tone: 'info', to: 'catalogo', param: filterParam({ sellable: '1' }) },
          ]}
        />
      ) : null}
      {canCreate && sm?.total === 0 ? <StarterCatalogCard onImported={() => { res.reload(); summary.reload(); cats.reload(); }} /> : null}
      {cats.error ? (
        <Note kind="warn" icon="tri" role="alert">
          {t('categoriesError', { error: errorText(cats.error) })}
        </Note>
      ) : null}
      <Tabs
        tabs={tabs}
        value={cat}
        onChange={(k) => {
          setCat(k);
          setCursor(null);
        }}
        label={t('categories')}
        style={{ marginBottom: 14 }}
      />
      <section className="card" aria-busy={res.loading}>
        <Toolbar count={res.loading ? <Spinner size="sm" /> : t('productCount', { n: `${rows.length}${meta?.has_more ? '+' : ''}` })}>
          <SearchBox
            value={q}
            onChange={(v) => {
              setQ(v);
              setCursor(null);
            }}
            placeholder={t('searchPh')}
            label={t('searchProducts')}
          />
          <Select
            value={st}
            onChange={(v) => {
              setSt(v);
              setCursor(null);
            }}
            label={t('status')}
            options={[['', t('activeAndInactive')], ['1', t('activeM')], ['0', t('inactiveM')]]}
          />
          <Select
            value={sl}
            onChange={(v) => {
              setSl(v);
              setCursor(null);
            }}
            label={t('sale')}
            options={[['', t('allF')], ['1', t('online')], ['0', t('byQuote')]]}
          />
        </Toolbar>
        {res.error ? (
          <div className="card-b">
            <Note kind="warn" icon="tri" role="alert">
              {t('catalogError', { error: errorText(res.error) })}{' '}
              <button type="button" className="btn sm" onClick={res.reload}>
                {t('retry')}
              </button>
            </Note>
          </div>
        ) : res.loading ? (
          <Skeleton variant="table" rows={6} />
        ) : !rows.length ? (
          <EmptyState title={t('noProducts')} text={q || st || sl ? t('adjustFilters') : t('emptyCategory')} />
        ) : (
          <>
            <DataTable columns={columns} rows={rows} rowKey={(p) => p.id} caption={t('products')} />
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
      {form ? (
        <ProductForm
          product={form.product}
          categories={categories}
          defaultCategoryId={cat}
          onClose={() => setForm(null)}
          onSaved={(p) => {
            setForm(null);
            toast(form.product ? t('productUpdated') : t('productCreated'), `${p.name} · ${p.code}`);
            res.reload();
            if (!form.product) setOpenId(p.id);
          }}
        />
      ) : null}
      {openId ? <ProductSheet id={openId} onClose={() => setOpenId(null)} onChanged={res.reload} /> : null}
    </>
  );
}

/** Panel lateral del producto: datos y planes con sus precios vigentes. */
function ProductSheet({ id, onClose, onChanged }: { id: string; onClose: () => void; onChanged: () => void }) {
  const { t } = useTranslation(NS);
  const { toast } = useApp();
  const can = useCan();
  const res = useLoad(() => catalogApi.products.get(id), [id]);
  const [planForm, setPlanForm] = useState<{ plan?: Plan } | null>(null);
  const [busy, setBusy] = useState<string | null>(null);
  const [addonQuery, setAddonQuery] = useState('');
  const [addonSelection, setAddonSelection] = useState('');
  const p = res.data;
  const addons = useLoad(() => catalogApi.products.addons.list(id), [id]);
  const addonProducts = useLoad(
    () => (can('catalog.product.update') ? catalogApi.products.list({ q: addonQuery.trim(), filter: { is_active: true }, size: 100 }).then((r) => r.data) : Promise.resolve([] as Product[])),
    [addonQuery, can('catalog.product.update')],
  );
  const attachedIds = new Set((addons.data ?? []).map((addon) => addon.addon_product_id));
  const addonOptions = (addonProducts.data ?? []).filter((candidate) => candidate.id !== id && !attachedIds.has(candidate.id));

  const togglePlan = async (pl: Plan) => {
    setBusy(pl.id);
    try {
      await catalogApi.plans.update(pl.id, pl.version, { is_active: !pl.is_active });
      toast(pl.is_active ? t('planDeactivated') : t('planActivated'), pl.name);
    } catch (e) {
      toast(t('planUpdateFailed'), errorText(e), 'err');
    } finally {
      setBusy(null);
      res.reload();
      onChanged();
    }
  };

  const canPlan = can('catalog.plan.update');
  const canAddon = can('catalog.product.update');
  const addonError = (e: unknown) =>
    isProblem(e) && e.status === 422
      ? t('addonSaveError')
      : errorText(e);
  const updateAddon = async (addonId: string, version: number, isRequired: boolean) => {
    setBusy(`addon:${addonId}`);
    try {
      await catalogApi.products.addons.update(id, addonId, { is_required: isRequired, version });
      toast(t('addonUpdated'), p?.name ?? '');
    } catch (e) {
      toast(t('addonUpdateFailed'), addonError(e), 'err');
    } finally {
      setBusy(null);
      addons.reload();
      onChanged();
    }
  };
  const attachAddon = async () => {
    if (!addonSelection) return;
    const selected = addonOptions.find((candidate) => candidate.id === addonSelection);
    setBusy('addon:new');
    try {
      await catalogApi.products.addons.attach(id, { addon_product_id: addonSelection, is_required: false });
      toast(t('addonAdded'), selected?.name ?? '');
      setAddonSelection('');
      setAddonQuery('');
    } catch (e) {
      toast(t('addonAddFailed'), addonError(e), 'err');
    } finally {
      setBusy(null);
      addons.reload();
      onChanged();
    }
  };
  const removeAddon = async (addonId: string, name: string) => {
    setBusy(`addon:${addonId}`);
    try {
      await catalogApi.products.addons.remove(id, addonId);
      toast(t('addonRemoved'), name);
    } catch (e) {
      toast(t('addonRemoveFailed'), addonError(e), 'err');
    } finally {
      setBusy(null);
      addons.reload();
      onChanged();
    }
  };
  return (
    <Sheet open onClose={onClose} title={p?.name ?? t('product')} sub={p ? `${p.code} · ${p.category?.name ?? ''}` : undefined}>
      {res.error ? (
        <Note kind="warn" icon="tri" role="alert">
          {errorText(res.error)}
        </Note>
      ) : !p ? (
        <Spinner centered label={t('loadingSheet')} />
      ) : (
        <>
          <Kv
            items={[
              [t('billingType'), p.billing_type === 'recurring' ? t('recurring') : t('oneTime')],
              [t('sale'), p.sellable_online ? t('online') : t('byQuote')],
              [t('requiresContract'), p.requires_contract ? t('yes') : t('no')],
              [t('exportNoTax'), p.export_eligible ? t('yes') : t('no')],
              [t('status'), p.is_active ? t('active') : t('inactive')],
            ]}
          />
          {p.description ? <p className="sub" style={{ marginTop: 8 }}>{p.description}</p> : null}
          <div style={{ display: 'flex', justifyContent: 'space-between', alignItems: 'center', margin: '20px 0 8px' }}>
            <h3 style={{ margin: 0 }}>{t('addons')}</h3>
          </div>
          {addons.error ? (
            <Note kind="warn" icon="tri" role="alert">
              {t('addonsError', { error: errorText(addons.error) })}{' '}
              <button type="button" className="btn sm" onClick={addons.reload}>{t('retry')}</button>
            </Note>
          ) : addons.loading ? (
            <Spinner centered label={t('loadingAddons')} />
          ) : addons.data?.length ? (
            <div style={{ display: 'grid', gap: 8 }}>
              {addons.data.map((addon) => {
                const name = addon.addon_product?.name ?? addon.addon_product_id;
                return (
                  <div key={addon.id} style={{ display: 'flex', justifyContent: 'space-between', alignItems: 'center', gap: 12, border: '1px solid var(--line)', borderRadius: 8, padding: '9px 12px' }}>
                    <div><b>{name}</b>{addon.addon_product?.code ? <div className="sub mono">{addon.addon_product.code}</div> : null}</div>
                    <div style={{ display: 'inline-flex', alignItems: 'center', gap: 10 }}>
                      <span className="sub">{t('required')}</span>
                      <Switch checked={addon.is_required} disabled={!canAddon || busy === `addon:${addon.id}`} label={t('addonRequired', { name })} onChange={(value) => void updateAddon(addon.id, addon.version, value)} />
                      {canAddon ? <button type="button" className="btn sm" disabled={busy === `addon:${addon.id}`} onClick={() => void removeAddon(addon.id, name)}>{t('remove')}</button> : null}
                    </div>
                  </div>
                );
              })}
            </div>
          ) : <EmptyState title={t('noAddons')} text={t('noAddonsText')} icon="tag" />}
          {canAddon ? (
            <div className="fields-row" style={{ display: 'grid', gridTemplateColumns: 'minmax(180px, 1fr) minmax(180px, 1fr) auto', alignItems: 'end', gap: 8, marginTop: 12 }}>
              <SearchBox value={addonQuery} onChange={(value) => { setAddonQuery(value); setAddonSelection(''); }} placeholder={t('searchActivePh')} label={t('searchAddons')} />
              <label className="field">
                {t('addonProduct')}
                <div className="loading-control">
                  <select className="select" value={addonSelection} disabled={addonProducts.loading || !addonOptions.length} aria-busy={addonProducts.loading} onChange={(e) => setAddonSelection(e.target.value)}>
                    <option value="">{addonOptions.length ? t('selectProduct') : t('noProductsAvailable')}</option>
                    {addonOptions.map((candidate) => <option key={candidate.id} value={candidate.id}>{candidate.name} · {candidate.code}</option>)}
                  </select>
                  {addonProducts.loading ? <Spinner size="sm" label={t('loadingAddonProducts')} /> : null}
                </div>
              </label>
              <button type="button" className="btn sm primary" disabled={!addonSelection || busy !== null} onClick={() => void attachAddon()}>
                <Icon name="plus" size="sm" /> {t('add')}
              </button>
            </div>
          ) : null}
          <div style={{ display: 'flex', justifyContent: 'space-between', alignItems: 'center', margin: '16px 0 8px' }}>
            <h3 style={{ margin: 0 }}>{t('plans')}</h3>
            {can('catalog.plan.create') ? (
              <button type="button" className="btn sm primary" onClick={() => setPlanForm({})}>
                <Icon name="plus" size="sm" />
                {t('newPlan')}
              </button>
            ) : null}
          </div>
          {p.plans?.length ? (
            <DataTable
              rows={p.plans}
              rowKey={(pl) => pl.id}
              caption={t('productPlans')}
              columns={[
                {
                  key: 'n',
                  header: t('plan'),
                  render: (pl) => (
                    <>
                      <b>{pl.name}</b>
                      <div className="sub mono">{pl.code}</div>
                    </>
                  ),
                },
                { key: 'c', header: t('cycle'), className: 'nw', render: (pl) => cycleLabel(pl) },
                { key: 'pen', header: 'S/', align: 'r', className: 'nw', render: (pl) => { const x = currentPrice(pl, 'PEN'); return x ? moneyMinor(x.price_minor, 'PEN') : '—'; } },
                { key: 'usd', header: 'US$', align: 'r', className: 'nw', render: (pl) => { const x = currentPrice(pl, 'USD'); return x ? moneyMinor(x.price_minor, 'USD') : '—'; } },
                { key: 's', header: t('status'), render: (pl) => <Chip kind={pl.is_active ? 'ok' : ''}>{pl.is_active ? t('active') : t('inactive')}</Chip> },
                {
                  key: 'a',
                  header: '',
                  align: 'r',
                  className: 'nw',
                  render: (pl) =>
                    canPlan ? (
                      <span style={{ display: 'inline-flex', gap: 6 }}>
                        <button type="button" className="btn sm" onClick={() => setPlanForm({ plan: pl })}>
                          {t('edit')}
                        </button>
                        <button type="button" className="btn sm" disabled={busy === pl.id} onClick={() => void togglePlan(pl)}>
                          {pl.is_active ? t('deactivate') : t('activate')}
                        </button>
                      </span>
                    ) : null,
                },
              ]}
            />
          ) : (
            <EmptyState title={t('noPlans')} text={t('noPlansText')} icon="tag" />
          )}
        </>
      )}
      {planForm && p ? (
        <PlanForm
          product={p}
          plan={planForm.plan}
          onClose={() => {
            setPlanForm(null);
            res.reload();
            onChanged();
          }}
          onSaved={() => {
            setPlanForm(null);
            toast(planForm.plan ? t('planUpdated') : t('planCreated'), p.name);
            res.reload();
            onChanged();
          }}
        />
      ) : null}
    </Sheet>
  );
}
