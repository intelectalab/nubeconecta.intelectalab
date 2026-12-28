/**
 * P-CAT-02 · Formularios de producto y plan (con precios PEN/USD) contra la API real.
 *
 * - 422: errores RFC 9457 por campo bajo cada control.
 * - Idempotency-Key por alta, renovada tras cualquier 4xx.
 * - Un precio vigente no se edita: cambiar el importe registra una nueva vigencia
 *   (POST /plan-prices); el backend cierra la anterior en esa fecha.
 */
import { useEffect, useRef, useState, type FormEvent, type ReactNode } from 'react';
import { useTranslation } from 'react-i18next';
import i18n from '../../../i18n';
import { currentPrice, isProblem, newIdempotencyKey, PLAN_CYCLES, CYCLE_LABELS, type Currency, type EgressPolicy, type HostingSpecInput, type Plan, type PlanInput, type Product, type ProductCategory, type ProductInput, type StorageSpecInput, type VpsSpecInput } from '@hub/api';
import { useApp } from '../../../app/context';
import { Icon } from '../../../components/Icon';
import { Modal } from '../../../components/Modal';
import { EmptyState, Note, SearchBox, Spinner, Switch } from '../../../components/ui';
import { errorText, fieldErrors, useCan, useLoad, useLookups } from '../clientes/shared';
import { catalogApi } from './shared';
import { hub } from '../../../auth/client';

const NS = 'catalog-forms';
i18n.addResourceBundle('es', NS, {
  perHour: 'Por hora',
  checkFields: 'Revise los campos marcados.',
  editProduct: 'Editar {{code}}',
  newProduct: 'Nuevo producto',
  version: 'Versión {{n}}',
  newProductSub: 'Después podrá añadir planes y precios.',
  name: 'Nombre',
  namePh: 'Ej. Hosting Pyme',
  code: 'Código',
  productCodePh: 'Se genera solo (ej. PRD-000001)',
  productCodeHint: 'Déjalo vacío y se genera un código corto automáticamente.',
  category: 'Categoría',
  brand: 'Marca',
  allBrands: 'Todas las marcas',
  billingType: 'Tipo de cobro',
  recurring: 'Recurrente',
  oneTime: 'Pago único',
  description: 'Descripción',
  sellableOnline: 'Venta en línea (si no, por cotización)',
  requiresContract: 'Requiere contrato',
  exportEligible: 'Elegible para exportación (sin IGV)',
  active: 'Activo',
  cancel: 'Cancelar',
  savingProduct: 'Guardando producto',
  saving: 'Guardando…',
  saveChanges: 'Guardar cambios',
  createProduct: 'Crear producto',
  invalidAmount: 'Importe inválido (use 0.00).',
  priceRequiredForSetup: 'Indique el precio si hay costo de instalación.',
  promoLower: 'La promo debe ser menor que el precio ordinario.',
  atLeastOnePrice: 'Indique al menos un precio.',
  planSavedPriceFailed: 'Plan guardado, pero el precio en {{currency}} no: {{error}}',
  perHourSuffix: ' por hora',
  editPlan: 'Editar plan {{code}}',
  newPlan: 'Nuevo plan',
  planName: 'Nombre del plan',
  planNamePh: 'Ej. Anual',
  planCodePh: 'Se genera solo (ej. PLN-000001)',
  planCodeHint: 'Déjalo vacío y se genera automáticamente.',
  billingCycle: 'Ciclo de cobro',
  hoursHint: 'En el pedido, la cantidad son las horas.',
  pricePen: 'Precio S/{{unit}}',
  priceHint: 'Precio ordinario / de renovación.',
  promoPen: 'Promo 1er periodo S/{{unit}}',
  promoPenHint: 'Opcional. Precio solo del primer periodo; luego renueva al precio de arriba.',
  setupPen: 'Instalación S/',
  priceUsd: 'Precio US${{unit}}',
  promoUsd: 'Promo 1er periodo US${{unit}}',
  promoUsdHint: 'Opcional. Precio solo del primer periodo.',
  setupUsd: 'Instalación US$',
  effectiveFrom: 'Vigencia del nuevo precio desde',
  effectiveFromHint: 'Solo aplica si cambia un importe; el precio anterior se cierra en esa fecha.',
  priceNote: 'Los pedidos ya creados conservan el precio con que se registraron. Un precio que ya entró en vigencia no se puede modificar el mismo día: use una fecha posterior.',
  close: 'Cerrar',
  savingPlan: 'Guardando plan',
  save: 'Guardar',
  createPlan: 'Crear plan',
  componentSaveError: 'No se pudo guardar el componente. Verifique que sea otro plan y que la cantidad sea mayor que cero.',
  invalidQuantity: 'Cantidad no válida',
  quantityGtZero: 'Ingrese una cantidad mayor que cero.',
  componentAdded: 'Componente agregado',
  componentAddFailed: 'No se pudo agregar el componente',
  componentUpdated: 'Componente actualizado',
  componentUpdateFailed: 'No se pudo actualizar el componente',
  componentRemoved: 'Componente quitado',
  componentRemoveFailed: 'No se pudo quitar el componente',
  bundleTitle: 'Componentes del paquete',
  componentsLoadError: 'No se pudieron cargar los componentes: {{error}}',
  retry: 'Reintentar',
  loadingComponents: 'Cargando componentes del paquete',
  quantity: 'Cantidad',
  quantityOf: 'Cantidad de {{name}}',
  remove: 'Quitar',
  noComponents: 'Sin componentes',
  noComponentsText: 'Agregue los planes que incluye este paquete y su cantidad.',
  searchPlanPh: 'Buscar plan…',
  searchPlanLabel: 'Buscar planes componente',
  componentPlan: 'Plan componente',
  selectPlan: 'Seleccione un plan',
  noPlansAvailable: 'Sin planes disponibles',
  loadingComponentPlans: 'Cargando planes componente',
  add: 'Agregar',
  missingWhm: 'Falta el paquete WHM',
  missingWhmText: 'Ingrese el nombre del paquete requerido.',
  hostingSaved: 'Ficha de hosting guardada',
  hostingSaveFailed: 'No se pudo guardar la ficha de hosting',
  checkSpecFields: 'Revise los campos de la ficha. {{error}}',
  hostingRemoved: 'Ficha de hosting quitada',
  hostingRemoveFailed: 'No se pudo quitar la ficha de hosting',
  hostingSpecTitle: 'Ficha técnica de hosting',
  loadingHosting: 'Cargando ficha de hosting',
  hostingLoadError: 'No se pudo cargar la ficha de hosting: {{error}}',
  whmPackage: 'Paquete WHM',
  diskMb: 'Disco (MB)',
  bandwidthMb: 'Transferencia (MB)',
  emailAccounts: 'Cuentas de correo',
  databases: 'Bases de datos',
  websites: 'Sitios web',
  preferredNode: 'Nodo preferido (opcional)',
  noNode: '— Sin nodo —',
  saveSpec: 'Guardar ficha',
  removeSpec: 'Quitar ficha',
  vpsIncomplete: 'Ficha de VPS incompleta',
  vpsIncompleteText: 'Indique vCPU, RAM, disco, Identificador del proveedor y referencia del plan válidos.',
  vpsSaved: 'Ficha de VPS guardada',
  vpsSaveFailed: 'No se pudo guardar la ficha de VPS',
  vpsRemoved: 'Ficha de VPS quitada',
  vpsRemoveFailed: 'No se pudo quitar la ficha de VPS',
  vpsSpecTitle: 'Ficha técnica de VPS',
  loadingVps: 'Cargando ficha de VPS',
  vpsLoadError: 'No se pudo cargar la ficha de VPS: {{error}}',
  diskGb: 'Disco (GB)',
  transferGb: 'Transferencia (GB)',
  location: 'Ubicación',
  cpuModel: 'Modelo de CPU',
  diskType: 'Tipo de disco',
  unspecified: 'Sin especificar',
  provider: 'Proveedor',
  chooseProvider: '— Elegir proveedor —',
  planRef: 'Referencia del plan',
  osOptions: 'Sistemas operativos',
  commaSeparated: 'Separados por comas',
  managed: 'Administrado',
  yes: 'Sí',
  storageSpecTitle: 'Ficha de plan de almacenamiento de objetos',
  loadingStorage: 'Cargando ficha de almacenamiento',
  storageLoadError: 'No se pudo cargar la ficha de almacenamiento: {{error}}',
  storageSaved: 'Ficha de almacenamiento guardada',
  storageSaveFailed: 'No se pudo guardar la ficha de almacenamiento',
  storageRemoved: 'Ficha de almacenamiento quitada',
  storageRemoveFailed: 'No se pudo quitar la ficha de almacenamiento',
  storageIncomplete: 'Ficha de almacenamiento incompleta',
  storageIncompleteText: 'Indique una cuota (GB) y un proveedor válidos.',
  quotaGb: 'Cuota (GB)',
  maxObjects: 'Máx. de objetos',
  egressPolicy: 'Política de salida de datos',
  egressIncludedGb: 'Egreso incluido (GB)',
  immutableDays: 'Días de inmutabilidad',
  minStorageDays: 'Días mínimos de permanencia',
  region: 'Región',
  egressMetered: 'Medida (se cobra el excedente)',
  egressFree: 'Gratis',
  egressFreeToPartners: 'Gratis para socios',
  egressFreeUpToStorage: 'Gratis hasta el tamaño almacenado',
});
i18n.addResourceBundle('en', NS, {
  perHour: 'Hourly',
  checkFields: 'Check the highlighted fields.',
  editProduct: 'Edit {{code}}',
  newProduct: 'New product',
  version: 'Version {{n}}',
  newProductSub: 'You can add plans and prices afterwards.',
  name: 'Name',
  namePh: 'E.g. Business Hosting',
  code: 'Code',
  productCodePh: 'Generated automatically (e.g. PRD-000001)',
  productCodeHint: 'Leave it empty and a short code is generated automatically.',
  category: 'Category',
  brand: 'Brand',
  allBrands: 'All brands',
  billingType: 'Billing type',
  recurring: 'Recurring',
  oneTime: 'One-time payment',
  description: 'Description',
  sellableOnline: 'Sold online (otherwise by quote)',
  requiresContract: 'Requires contract',
  exportEligible: 'Eligible for export (no IGV tax)',
  active: 'Active',
  cancel: 'Cancel',
  savingProduct: 'Saving product',
  saving: 'Saving…',
  saveChanges: 'Save changes',
  createProduct: 'Create product',
  invalidAmount: 'Invalid amount (use 0.00).',
  priceRequiredForSetup: 'Enter the price if there is a setup fee.',
  promoLower: 'The promo price must be lower than the regular price.',
  atLeastOnePrice: 'Enter at least one price.',
  planSavedPriceFailed: 'Plan saved, but the {{currency}} price was not: {{error}}',
  perHourSuffix: ' per hour',
  editPlan: 'Edit plan {{code}}',
  newPlan: 'New plan',
  planName: 'Plan name',
  planNamePh: 'E.g. Annual',
  planCodePh: 'Generated automatically (e.g. PLN-000001)',
  planCodeHint: 'Leave it empty and it is generated automatically.',
  billingCycle: 'Billing cycle',
  hoursHint: 'In the order, the quantity is the number of hours.',
  pricePen: 'Price S/{{unit}}',
  priceHint: 'Regular / renewal price.',
  promoPen: 'First-period promo S/{{unit}}',
  promoPenHint: 'Optional. Price for the first period only; it then renews at the price above.',
  setupPen: 'Setup fee S/',
  priceUsd: 'Price US${{unit}}',
  promoUsd: 'First-period promo US${{unit}}',
  promoUsdHint: 'Optional. Price for the first period only.',
  setupUsd: 'Setup fee US$',
  effectiveFrom: 'New price effective from',
  effectiveFromHint: 'Only applies if an amount changes; the previous price ends on that date.',
  priceNote: 'Existing orders keep the price they were recorded with. A price already in effect cannot be changed on the same day: use a later date.',
  close: 'Close',
  savingPlan: 'Saving plan',
  save: 'Save',
  createPlan: 'Create plan',
  componentSaveError: 'The component could not be saved. Make sure it is a different plan and the quantity is greater than zero.',
  invalidQuantity: 'Invalid quantity',
  quantityGtZero: 'Enter a quantity greater than zero.',
  componentAdded: 'Component added',
  componentAddFailed: 'The component could not be added',
  componentUpdated: 'Component updated',
  componentUpdateFailed: 'The component could not be updated',
  componentRemoved: 'Component removed',
  componentRemoveFailed: 'The component could not be removed',
  bundleTitle: 'Bundle components',
  componentsLoadError: 'Could not load the components: {{error}}',
  retry: 'Retry',
  loadingComponents: 'Loading bundle components',
  quantity: 'Quantity',
  quantityOf: 'Quantity of {{name}}',
  remove: 'Remove',
  noComponents: 'No components',
  noComponentsText: 'Add the plans this bundle includes and their quantity.',
  searchPlanPh: 'Search plan…',
  searchPlanLabel: 'Search component plans',
  componentPlan: 'Component plan',
  selectPlan: 'Select a plan',
  noPlansAvailable: 'No plans available',
  loadingComponentPlans: 'Loading component plans',
  add: 'Add',
  missingWhm: 'WHM package is missing',
  missingWhmText: 'Enter the required package name.',
  hostingSaved: 'Hosting spec saved',
  hostingSaveFailed: 'The hosting spec could not be saved',
  checkSpecFields: 'Check the spec fields. {{error}}',
  hostingRemoved: 'Hosting spec removed',
  hostingRemoveFailed: 'The hosting spec could not be removed',
  hostingSpecTitle: 'Hosting technical specs',
  loadingHosting: 'Loading hosting spec',
  hostingLoadError: 'Could not load the hosting spec: {{error}}',
  whmPackage: 'WHM package',
  diskMb: 'Disk (MB)',
  bandwidthMb: 'Bandwidth (MB)',
  emailAccounts: 'Email accounts',
  databases: 'Databases',
  websites: 'Websites',
  preferredNode: 'Preferred node (optional)',
  noNode: '— No node —',
  saveSpec: 'Save spec',
  removeSpec: 'Remove spec',
  vpsIncomplete: 'Incomplete VPS spec',
  vpsIncompleteText: 'Enter valid vCPU, RAM, disk, provider identifier and plan reference.',
  vpsSaved: 'VPS spec saved',
  vpsSaveFailed: 'The VPS spec could not be saved',
  vpsRemoved: 'VPS spec removed',
  vpsRemoveFailed: 'The VPS spec could not be removed',
  vpsSpecTitle: 'VPS technical specs',
  loadingVps: 'Loading VPS spec',
  vpsLoadError: 'Could not load the VPS spec: {{error}}',
  diskGb: 'Disk (GB)',
  transferGb: 'Bandwidth (GB)',
  location: 'Location',
  cpuModel: 'CPU model',
  diskType: 'Disk type',
  unspecified: 'Unspecified',
  provider: 'Provider',
  chooseProvider: '— Choose provider —',
  planRef: 'Plan reference',
  osOptions: 'Operating systems',
  commaSeparated: 'Comma-separated',
  managed: 'Managed',
  yes: 'Yes',
  storageSpecTitle: 'Object storage plan spec',
  loadingStorage: 'Loading storage spec',
  storageLoadError: 'Could not load the storage spec: {{error}}',
  storageSaved: 'Storage spec saved',
  storageSaveFailed: 'The storage spec could not be saved',
  storageRemoved: 'Storage spec removed',
  storageRemoveFailed: 'The storage spec could not be removed',
  storageIncomplete: 'Storage spec incomplete',
  storageIncompleteText: 'Enter a valid quota (GB) and provider.',
  quotaGb: 'Quota (GB)',
  maxObjects: 'Max objects',
  egressPolicy: 'Egress policy',
  egressIncludedGb: 'Included egress (GB)',
  immutableDays: 'Immutability days',
  minStorageDays: 'Minimum retention days',
  region: 'Region',
  egressMetered: 'Metered (bill overage)',
  egressFree: 'Free',
  egressFreeToPartners: 'Free to partners',
  egressFreeUpToStorage: 'Free up to stored size',
});

type Vals = Record<string, string>;
const nul = (s: string) => (s.trim() === '' ? null : s.trim());
const CURS: Currency[] = ['PEN', 'USD'];

/** "49.90" → 4990; '' → null; inválido → NaN. */
export function toMinor(s: string): number | null {
  const t = s.trim().replace(',', '.');
  if (t === '') return null;
  return /^\d+(\.\d{1,2})?$/.test(t) ? Math.round(Number(t) * 100) : NaN;
}
const fromMinor = (n: number | undefined) => (n === undefined ? '' : (n / 100).toFixed(2));

/** Helpers de campo con error por clave (mismo marcado que clientes/CustomerForm). */
function useFields(prefix: string, vals: Vals, setVals: (f: (p: Vals) => Vals) => void, errs: Record<string, string>) {
  const set = (k: string) => (x: string) => setVals((p) => ({ ...p, [k]: x }));
  const field = (k: string, label: string, control: ReactNode, opts: { full?: boolean; req?: boolean; hint?: string } = {}) => (
    <label className={`field${opts.full ? ' full' : ''}`} htmlFor={`${prefix}-${k}`}>
      {label}
      {opts.req ? ' *' : ''}
      {control}
      {opts.hint && !errs[k] ? <small className="hint">{opts.hint}</small> : null}
      {errs[k] ? (
        <span className="err" id={`${prefix}-${k}-err`}>
          {errs[k]}
        </span>
      ) : null}
    </label>
  );
  const input = (k: string, type = 'text', ph?: string) => (
    <input className="input" id={`${prefix}-${k}`} type={type} value={vals[k]} placeholder={ph} aria-invalid={!!errs[k]} aria-describedby={errs[k] ? `${prefix}-${k}-err` : undefined} onChange={(e) => set(k)(e.target.value)} />
  );
  const select = (k: string, options: [string, string][]) => (
    <select className="select" id={`${prefix}-${k}`} value={vals[k]} aria-invalid={!!errs[k]} onChange={(e) => set(k)(e.target.value)}>
      {options.map(([v, l]) => (
        <option key={v} value={v}>
          {l}
        </option>
      ))}
    </select>
  );
  const toggle = (k: string, label: string) => (
    <div className="field">
      {label}
      <Switch checked={vals[k] === '1'} onChange={(v) => set(k)(v ? '1' : '0')} label={label} />
    </div>
  );
  return { field, input, select, toggle };
}

/* ───────────────────────── Producto ───────────────────────── */

export interface ProductFormProps {
  product?: Product;
  categories: ProductCategory[];
  defaultCategoryId?: string;
  onClose: () => void;
  onSaved: (p: Product) => void;
}

export function ProductForm({ product, categories, defaultCategoryId, onClose, onSaved }: ProductFormProps) {
  const { t } = useTranslation(NS);
  const { brands } = useLookups();
  const [vals, setVals] = useState<Vals>(() =>
    product
      ? {
          code: product.code, name: product.name, category_id: product.category_id, brand_id: product.brand_id ?? '', description: product.description ?? '', billing_type: product.billing_type,
          requires_contract: product.requires_contract ? '1' : '0', export_eligible: product.export_eligible ? '1' : '0', sellable_online: product.sellable_online ? '1' : '0', is_active: product.is_active ? '1' : '0',
        }
      : { code: '', name: '', category_id: defaultCategoryId || categories[0]?.id || '', brand_id: '', description: '', billing_type: 'recurring', requires_contract: '0', export_eligible: '0', sellable_online: '1', is_active: '1' },
  );
  const [errs, setErrs] = useState<Record<string, string>>({});
  const [msg, setMsg] = useState<string | null>(null);
  const [busy, setBusy] = useState(false);
  const idem = useRef(newIdempotencyKey());
  const f = useFields('pf', vals, setVals, errs);

  const submit = async (ev: FormEvent) => {
    ev.preventDefault();
    setBusy(true);
    setErrs({});
    setMsg(null);
    const input: ProductInput = {
      code: vals.code.trim(), name: vals.name.trim(), category_id: vals.category_id, brand_id: nul(vals.brand_id), description: nul(vals.description), billing_type: vals.billing_type as ProductInput['billing_type'],
      requires_contract: vals.requires_contract === '1', export_eligible: vals.export_eligible === '1', sellable_online: vals.sellable_online === '1', is_active: vals.is_active === '1',
    };
    try {
      onSaved(product ? await catalogApi.products.update(product.id, product.version, input) : await catalogApi.products.create(input, idem.current));
    } catch (e) {
      setErrs(fieldErrors(e));
      if (isProblem(e) && e.status >= 400 && e.status < 500) idem.current = newIdempotencyKey();
      setMsg(isProblem(e) && e.status === 422 ? t('checkFields') : errorText(e));
    } finally {
      setBusy(false);
    }
  };

  return (
    <Modal open onClose={onClose} title={product ? t('editProduct', { code: product.code }) : t('newProduct')} sub={product ? t('version', { n: product.version }) : t('newProductSub')} wide bare>
      <form onSubmit={(e) => void submit(e)} noValidate style={{ display: 'contents' }}>
        <div className="modal-b">
          <div className="form-grid">
            {f.field('name', t('name'), f.input('name', 'text', t('namePh')), { full: true, req: true })}
            {f.field('code', t('code'), f.input('code', 'text', t('productCodePh')), { hint: t('productCodeHint') })}
            {f.field('category_id', t('category'), f.select('category_id', categories.map((c) => [c.id, c.name])), { req: true })}
            {f.field('brand_id', t('brand'), f.select('brand_id', [['', t('allBrands')], ...brands.map((b): [string, string] => [b.id, b.name])]))}
            {f.field('billing_type', t('billingType'), f.select('billing_type', [['recurring', t('recurring')], ['one_time', t('oneTime')]]), { req: true })}
            {f.field('description', t('description'), f.input('description'), { full: true })}
            {f.toggle('sellable_online', t('sellableOnline'))}
            {f.toggle('requires_contract', t('requiresContract'))}
            {f.toggle('export_eligible', t('exportEligible'))}
            {product ? f.toggle('is_active', t('active')) : null}
          </div>
          {product ? (
            <>
              <HostingSpecSection product={product} />
              <VpsSpecSection product={product} />
              <StorageSpecSection product={product} />
            </>
          ) : null}
          <div className="err" role="alert">
            {msg}
          </div>
        </div>
        <div className="modal-f">
          <button type="button" className="btn" onClick={onClose}>
            {t('cancel')}
          </button>
          <button className="btn primary" type="submit" disabled={busy}>
            {busy ? <><Spinner size="sm" label={t('savingProduct')} /> {t('saving')}</> : product ? t('saveChanges') : t('createProduct')}
          </button>
        </div>
      </form>
    </Modal>
  );
}

/* ───────────────────────── Plan + precios ───────────────────────── */

const HOUR = 'hour';
const cycleOpts = (): [string, string][] => [...PLAN_CYCLES.map((c): [string, string] => [c, CYCLE_LABELS[c]]), [HOUR, i18n.t('perHour', { ns: NS })]];

export interface PlanFormProps {
  product: Product;
  plan?: Plan;
  onClose: () => void;
  onSaved: () => void;
}

export function PlanForm({ product, plan: initialPlan, onClose, onSaved }: PlanFormProps) {
  const { t } = useTranslation(NS);
  const today = new Date().toISOString().slice(0, 10);
  const cur = (p: Plan | undefined, c: Currency) => (p ? currentPrice(p, c) : undefined);
  const [plan, setPlan] = useState<Plan | undefined>(initialPlan);
  const [vals, setVals] = useState<Vals>(() => ({
    code: initialPlan?.code ?? '',
    name: initialPlan?.name ?? '',
    cycle: initialPlan ? (initialPlan.cycle === 'one_time' && initialPlan.limits?.billing_unit === HOUR ? HOUR : initialPlan.cycle) : product.billing_type === 'one_time' ? 'one_time' : 'monthly',
    is_active: initialPlan?.is_active === false ? '0' : '1',
    price_PEN: fromMinor(cur(initialPlan, 'PEN')?.price_minor),
    promo_PEN: fromMinor(cur(initialPlan, 'PEN')?.promo_price_minor ?? undefined),
    setup_PEN: fromMinor(cur(initialPlan, 'PEN')?.setup_fee_minor),
    price_USD: fromMinor(cur(initialPlan, 'USD')?.price_minor),
    promo_USD: fromMinor(cur(initialPlan, 'USD')?.promo_price_minor ?? undefined),
    setup_USD: fromMinor(cur(initialPlan, 'USD')?.setup_fee_minor),
    effective_from: today,
  }));
  const [errs, setErrs] = useState<Record<string, string>>({});
  const [msg, setMsg] = useState<string | null>(null);
  const [busy, setBusy] = useState(false);
  const idem = useRef<Record<string, string>>({ plan: newIdempotencyKey(), PEN: newIdempotencyKey(), USD: newIdempotencyKey() });
  const f = useFields('plf', vals, setVals, errs);

  const submit = async (ev: FormEvent) => {
    ev.preventDefault();
    setErrs({});
    setMsg(null);
    // Validación local de importes (el backend vuelve a validar).
    const local: Record<string, string> = {};
    for (const c of CURS) {
      for (const k of [`price_${c}`, `promo_${c}`, `setup_${c}`]) if (Number.isNaN(toMinor(vals[k]))) local[k] = t('invalidAmount');
      if (toMinor(vals[`price_${c}`]) === null && toMinor(vals[`setup_${c}`])) local[`price_${c}`] = t('priceRequiredForSetup');
      const promo = toMinor(vals[`promo_${c}`]);
      const base = toMinor(vals[`price_${c}`]);
      if (promo !== null && base !== null && promo >= base) local[`promo_${c}`] = t('promoLower');
    }
    if (!plan && CURS.every((c) => toMinor(vals[`price_${c}`]) === null)) local.price_PEN = t('atLeastOnePrice');
    if (Object.keys(local).length) {
      setErrs(local);
      return;
    }
    setBusy(true);
    let step = 'plan';
    try {
      const hourly = vals.cycle === HOUR;
      const base: PlanInput = { code: vals.code.trim(), name: vals.name.trim(), cycle: (hourly ? 'one_time' : vals.cycle) as PlanInput['cycle'], is_active: vals.is_active === '1' };
      const limits = { ...(plan?.limits ?? {}) };
      if (hourly) limits.billing_unit = HOUR;
      else delete limits.billing_unit;
      let saved = plan;
      if (!saved) {
        saved = await catalogApi.plans.create({ ...base, product_id: product.id, limits }, idem.current.plan);
        setPlan(saved);
      } else {
        const changed = base.code !== saved.code || base.name !== saved.name || base.cycle !== saved.cycle || base.is_active !== saved.is_active || JSON.stringify(limits) !== JSON.stringify(saved.limits ?? {});
        if (changed) {
          saved = await catalogApi.plans.update(saved.id, saved.version, { ...base, limits });
          setPlan(saved);
        }
      }
      for (const c of CURS) {
        step = c;
        const price = toMinor(vals[`price_${c}`]);
        const setup = toMinor(vals[`setup_${c}`]) ?? 0;
        const promo = toMinor(vals[`promo_${c}`]);
        const now = cur(saved, c);
        if (price === null || (now && now.price_minor === price && now.setup_fee_minor === setup && (now.promo_price_minor ?? null) === promo)) continue;
        await catalogApi.prices.create({ plan_id: saved.id, currency: c, price_minor: price, promo_price_minor: promo, setup_fee_minor: setup, effective_from: vals.effective_from || today }, idem.current[c]);
        idem.current[c] = newIdempotencyKey();
      }
      onSaved();
    } catch (e) {
      if (isProblem(e) && e.status >= 400 && e.status < 500) idem.current[step] = newIdempotencyKey();
      const fe = fieldErrors(e);
      if (step !== 'plan') {
        // Errores de un precio: se muestran bajo el importe de esa moneda.
        const out: Record<string, string> = {};
        for (const [k, v] of Object.entries(fe)) out[k === 'price_minor' ? `price_${step}` : k === 'promo_price_minor' ? `promo_${step}` : k === 'setup_fee_minor' ? `setup_${step}` : k] = v;
        setErrs(out);
        setMsg(t('planSavedPriceFailed', { currency: step, error: errorText(e) }));
      } else {
        setErrs(fe);
        setMsg(isProblem(e) && e.status === 422 ? t('checkFields') : errorText(e));
      }
    } finally {
      setBusy(false);
    }
  };

  const unit = vals.cycle === HOUR ? t('perHourSuffix') : '';
  return (
    <Modal open onClose={onClose} title={plan ? t('editPlan', { code: plan.code }) : t('newPlan')} sub={product.name} wide bare>
      <form onSubmit={(e) => void submit(e)} noValidate style={{ display: 'contents' }}>
        <div className="modal-b">
          <div className="form-grid">
            {f.field('name', t('planName'), f.input('name', 'text', t('planNamePh')), { req: true })}
            {f.field('code', t('code'), f.input('code', 'text', t('planCodePh')), { hint: t('planCodeHint') })}
            {f.field('cycle', t('billingCycle'), f.select('cycle', cycleOpts()), { req: true, hint: vals.cycle === HOUR ? t('hoursHint') : undefined })}
            {f.toggle('is_active', t('active'))}
            {f.field('price_PEN', t('pricePen', { unit }), f.input('price_PEN', 'text', '0.00'), { hint: t('priceHint') })}
            {f.field('promo_PEN', t('promoPen', { unit }), f.input('promo_PEN', 'text', '0.00'), { hint: t('promoPenHint') })}
            {f.field('setup_PEN', t('setupPen'), f.input('setup_PEN', 'text', '0.00'))}
            {f.field('price_USD', t('priceUsd', { unit }), f.input('price_USD', 'text', '0.00'), { hint: t('priceHint') })}
            {f.field('promo_USD', t('promoUsd', { unit }), f.input('promo_USD', 'text', '0.00'), { hint: t('promoUsdHint') })}
            {f.field('setup_USD', t('setupUsd'), f.input('setup_USD', 'text', '0.00'))}
            {f.field('effective_from', t('effectiveFrom'), f.input('effective_from', 'date'), { hint: t('effectiveFromHint') })}
          </div>
          {plan ? (
            <>
              <Note icon="info" style={{ marginTop: 10 }}>
                {t('priceNote')}
              </Note>
              <BundleItemsSection plan={plan} />
            </>
          ) : null}
          <div className="err" role="alert">
            {msg}
          </div>
        </div>
        <div className="modal-f">
          <button type="button" className="btn" onClick={onClose}>
            {plan && !initialPlan ? t('close') : t('cancel')}
          </button>
          <button className="btn primary" type="submit" disabled={busy}>
            {busy ? <><Spinner size="sm" label={t('savingPlan')} /> {t('saving')}</> : plan ? t('save') : t('createPlan')}
          </button>
        </div>
      </form>
    </Modal>
  );
}

/** Componentes de un plan paquete; solo se ofrece para planes ya persistidos. */
function BundleItemsSection({ plan }: { plan: Plan }) {
  const { t } = useTranslation(NS);
  const { toast } = useApp();
  const can = useCan();
  const [query, setQuery] = useState('');
  const [selection, setSelection] = useState('');
  const [busy, setBusy] = useState<string | null>(null);
  const [quantities, setQuantities] = useState<Record<string, string>>({});
  const items = useLoad(() => catalogApi.plans.bundleItems.list(plan.id), [plan.id]);
  const candidates = useLoad(
    () => (can('catalog.plan.update') ? catalogApi.plans.list({ q: query.trim(), size: 100 }).then((r) => r.data) : Promise.resolve([] as Plan[])),
    [query, can('catalog.plan.update')],
  );
  useEffect(() => {
    setQuantities(Object.fromEntries((items.data ?? []).map((item) => [item.id, String(item.quantity)])));
  }, [items.data]);

  const attachedIds = new Set((items.data ?? []).map((item) => item.item_plan_id));
  const options = (candidates.data ?? []).filter((candidate) => candidate.id !== plan.id && !attachedIds.has(candidate.id));
  const bundleError = (e: unknown) =>
    isProblem(e) && e.status === 422
      ? t('componentSaveError')
      : errorText(e);

  const attach = async () => {
    const quantity = Number(quantities.new ?? '1');
    if (!selection || !Number.isFinite(quantity) || quantity <= 0) {
      toast(t('invalidQuantity'), t('quantityGtZero'), 'err');
      return;
    }
    const selected = options.find((candidate) => candidate.id === selection);
    setBusy('new');
    try {
      await catalogApi.plans.bundleItems.attach(plan.id, { item_plan_id: selection, quantity });
      toast(t('componentAdded'), selected?.name ?? '');
      setSelection('');
      setQuery('');
      setQuantities((current) => ({ ...current, new: '1' }));
    } catch (e) {
      toast(t('componentAddFailed'), bundleError(e), 'err');
    } finally {
      setBusy(null);
      items.reload();
    }
  };
  const update = async (itemId: string, version: number) => {
    const raw = quantities[itemId] ?? '';
    const quantity = Number(raw);
    if (!Number.isFinite(quantity) || quantity <= 0) {
      toast(t('invalidQuantity'), t('quantityGtZero'), 'err');
      setQuantities((current) => ({ ...current, [itemId]: String(items.data?.find((item) => item.id === itemId)?.quantity ?? 1) }));
      return;
    }
    const current = items.data?.find((item) => item.id === itemId);
    if (current?.quantity === quantity) return;
    setBusy(itemId);
    try {
      await catalogApi.plans.bundleItems.update(plan.id, itemId, { quantity, version });
      toast(t('componentUpdated'), current?.item_plan?.name ?? '');
    } catch (e) {
      toast(t('componentUpdateFailed'), bundleError(e), 'err');
    } finally {
      setBusy(null);
      items.reload();
    }
  };
  const remove = async (itemId: string, name: string) => {
    setBusy(itemId);
    try {
      await catalogApi.plans.bundleItems.remove(plan.id, itemId);
      toast(t('componentRemoved'), name);
    } catch (e) {
      toast(t('componentRemoveFailed'), bundleError(e), 'err');
    } finally {
      setBusy(null);
      items.reload();
    }
  };

  return (
    <section style={{ marginTop: 20 }} aria-label={t('bundleTitle')}>
      <div style={{ display: 'flex', justifyContent: 'space-between', alignItems: 'center', margin: '0 0 8px' }}>
        <h3 style={{ margin: 0 }}>{t('bundleTitle')}</h3>
      </div>
      {items.error ? (
        <Note kind="warn" icon="tri" role="alert">
          {t('componentsLoadError', { error: errorText(items.error) })}{' '}
          <button type="button" className="btn sm" onClick={items.reload}>{t('retry')}</button>
        </Note>
      ) : items.loading ? (
        <Spinner centered label={t('loadingComponents')} />
      ) : items.data?.length ? (
        <div style={{ display: 'grid', gap: 8 }}>
          {items.data.map((item) => {
            const name = item.item_plan?.name ?? item.item_plan_id;
            return (
              <div key={item.id} style={{ display: 'flex', justifyContent: 'space-between', alignItems: 'center', gap: 12, border: '1px solid var(--line)', borderRadius: 8, padding: '9px 12px' }}>
                <div><b>{name}</b>{item.item_plan?.code ? <div className="sub mono">{item.item_plan.code}</div> : null}</div>
                <div style={{ display: 'inline-flex', alignItems: 'center', gap: 10 }}>
                  <label className="field" style={{ margin: 0 }}>
                    {t('quantity')}
                    <input className="input" type="number" min="0.000001" step="any" value={quantities[item.id] ?? String(item.quantity)} disabled={!can('catalog.plan.update') || busy === item.id} aria-label={t('quantityOf', { name })} onChange={(e) => setQuantities((current) => ({ ...current, [item.id]: e.target.value }))} onBlur={() => void update(item.id, item.version)} onKeyDown={(e) => { if (e.key === 'Enter') { e.preventDefault(); e.currentTarget.blur(); } }} />
                  </label>
                  {can('catalog.plan.update') ? <button type="button" className="btn sm" disabled={busy === item.id} onClick={() => void remove(item.id, name)}>{t('remove')}</button> : null}
                </div>
              </div>
            );
          })}
        </div>
      ) : <EmptyState title={t('noComponents')} text={t('noComponentsText')} icon="tag" />}
      {can('catalog.plan.update') ? (
        <div className="fields-row" style={{ display: 'grid', gridTemplateColumns: 'minmax(180px, 1fr) minmax(180px, 1fr) minmax(110px, .5fr) auto', alignItems: 'end', gap: 8, marginTop: 12 }}>
          <SearchBox value={query} onChange={(value) => { setQuery(value); setSelection(''); }} placeholder={t('searchPlanPh')} label={t('searchPlanLabel')} />
          <label className="field">
            {t('componentPlan')}
            <div className="loading-control">
              <select className="select" value={selection} disabled={candidates.loading || !options.length} aria-busy={candidates.loading} onChange={(e) => setSelection(e.target.value)}>
                <option value="">{options.length ? t('selectPlan') : t('noPlansAvailable')}</option>
                {options.map((candidate) => <option key={candidate.id} value={candidate.id}>{candidate.name} · {candidate.code}</option>)}
              </select>
              {candidates.loading ? <Spinner size="sm" label={t('loadingComponentPlans')} /> : null}
            </div>
          </label>
          <label className="field">
            {t('quantity')}
            <input className="input" type="number" min="0.000001" step="any" value={quantities.new ?? '1'} onChange={(e) => setQuantities((current) => ({ ...current, new: e.target.value }))} />
          </label>
          <button type="button" className="btn sm primary" disabled={!selection || busy !== null} onClick={() => void attach()}>
            <Icon name="plus" size="sm" /> {t('add')}
          </button>
        </div>
      ) : null}
    </section>
  );
}

/** Ficha técnica de hosting; los atributos JSON extra se conservan en el servidor. */
function HostingSpecSection({ product }: { product: Product }) {
  const { t } = useTranslation(NS);
  const { toast } = useApp();
  const can = useCan();
  const editable = can('catalog.product.update');
  const spec = useLoad(() => catalogApi.products.hostingSpec.get(product.id), [product.id]);
  const nodes = useLoad(() => hub.inventory.hostingNodes.list({ size: 200 }), []);
  const [vals, setVals] = useState<Record<string, string>>({});
  const [busy, setBusy] = useState(false);
  useEffect(() => {
    const data = spec.data;
    setVals({
      whm_package: data?.whm_package ?? '',
      disk_mb: data?.disk_mb == null ? '' : String(data.disk_mb),
      bandwidth_mb: data?.bandwidth_mb == null ? '' : String(data.bandwidth_mb),
      email_accounts: data?.email_accounts == null ? '' : String(data.email_accounts),
      databases: data?.databases == null ? '' : String(data.databases),
      websites: data?.websites == null ? '' : String(data.websites),
      preferred_node_id: data?.preferred_node_id ?? '',
    });
  }, [spec.data]);
  const set = (key: string) => (value: string) => setVals((current) => ({ ...current, [key]: value }));
  const numberOrNull = (value: string) => value.trim() === '' ? null : Number(value);
  const save = async () => {
    const whmPackage = vals.whm_package?.trim() ?? '';
    if (!whmPackage) {
      toast(t('missingWhm'), t('missingWhmText'), 'err');
      return;
    }
    setBusy(true);
    try {
      const input: HostingSpecInput = {
        whm_package: whmPackage,
        disk_mb: numberOrNull(vals.disk_mb ?? ''),
        bandwidth_mb: numberOrNull(vals.bandwidth_mb ?? ''),
        email_accounts: numberOrNull(vals.email_accounts ?? ''),
        databases: numberOrNull(vals.databases ?? ''),
        websites: numberOrNull(vals.websites ?? ''),
        preferred_node_id: vals.preferred_node_id?.trim() || null,
        ...(spec.data ? { version: spec.data.version } : {}),
      };
      if (spec.data) Object.assign(input, { extra_resources: spec.data.extra_resources });
      await catalogApi.products.hostingSpec.upsert(product.id, input);
      toast(t('hostingSaved'), product.name);
      spec.reload();
    } catch (e) {
      if (isProblem(e) && (e.status === 409 || e.status === 422)) spec.reload();
      toast(t('hostingSaveFailed'), isProblem(e) && e.status === 422 ? t('checkSpecFields', { error: errorText(e) }) : errorText(e), 'err');
    } finally {
      setBusy(false);
    }
  };
  const remove = async () => {
    setBusy(true);
    try {
      await catalogApi.products.hostingSpec.remove(product.id);
      toast(t('hostingRemoved'), product.name);
      spec.reload();
    } catch (e) {
      toast(t('hostingRemoveFailed'), errorText(e), 'err');
    } finally {
      setBusy(false);
    }
  };
  const field = (key: string, label: string, type = 'text', hint?: string, required = false) => (
    <label className="field" key={key}>
      {label}{required ? ' *' : ''}
      <input className="input" type={type} step={type === 'number' ? 1 : undefined} value={vals[key] ?? ''} disabled={!editable || busy} onChange={(e) => set(key)(e.target.value)} onKeyDown={(e) => { if (e.key === 'Enter') e.preventDefault(); }} />
      {hint ? <small className="hint">{hint}</small> : null}
    </label>
  );
  return (
    <section aria-label={t('hostingSpecTitle')} style={{ marginTop: 20 }}>
      <h3>{t('hostingSpecTitle')}</h3>
      {spec.loading ? <Spinner centered label={t('loadingHosting')} /> : spec.error ? (
        <Note kind="warn" icon="tri" role="alert">
          {t('hostingLoadError', { error: errorText(spec.error) })}{' '}
          <button type="button" className="btn sm" onClick={spec.reload}>{t('retry')}</button>
        </Note>
      ) : (
        <>
          <div className="form-grid">
            {field('whm_package', t('whmPackage'), 'text', undefined, true)}
            {field('disk_mb', t('diskMb'), 'number')}
            {field('bandwidth_mb', t('bandwidthMb'), 'number')}
            {field('email_accounts', t('emailAccounts'), 'number')}
            {field('databases', t('databases'), 'number')}
            {field('websites', t('websites'), 'number')}
            <label className="field" key="preferred_node_id">{t('preferredNode')}<select className="input" value={String(vals.preferred_node_id ?? '')} disabled={!editable || busy} onChange={(e) => set('preferred_node_id')(e.target.value)}><option value="">{t('noNode')}</option>{(nodes.data?.data ?? []).map((n) => <option key={n.id} value={n.id}>{n.hostname}</option>)}</select></label>
          </div>
          <div style={{ display: 'flex', gap: 8, marginTop: 12 }}>
            <button type="button" className="btn primary" disabled={!editable || busy} onClick={() => void save()}>{t('saveSpec')}</button>
            {spec.data ? <button type="button" className="btn" disabled={!editable || busy} onClick={() => void remove()}>{t('removeSpec')}</button> : null}
          </div>
        </>
      )}
    </section>
  );
}

/** Ficha de VPS; la lista de sistemas operativos se edita como texto separado por comas. */
function VpsSpecSection({ product }: { product: Product }) {
  const { t } = useTranslation(NS);
  const { toast } = useApp();
  const can = useCan();
  const editable = can('catalog.product.update');
  const spec = useLoad(() => catalogApi.products.vpsSpec.get(product.id), [product.id]);
  const vpsProviders = useLoad(() => hub.providers.list({ size: 200 }), []);
  const [vals, setVals] = useState<Record<string, string | boolean>>({});
  const [busy, setBusy] = useState(false);
  useEffect(() => {
    const data = spec.data;
    setVals({
      vcpu: data ? String(data.vcpu) : '', ram_mb: data ? String(data.ram_mb) : '', disk_gb: data ? String(data.disk_gb) : '',
      transfer_gb: data?.transfer_gb == null ? '' : String(data.transfer_gb), os_options: data?.os_options.join(', ') ?? '',
      is_managed: data?.is_managed ?? false, location: data?.location ?? '', cpu_model: data?.cpu_model ?? '',
      disk_type: data?.disk_type ?? '', provider_id: data?.provider_id ?? '', provider_plan_ref: data?.provider_plan_ref ?? '',
    });
  }, [spec.data]);
  const set = (key: string) => (value: string | boolean) => setVals((current) => ({ ...current, [key]: value }));
  const save = async () => {
    const vcpu = Number(vals.vcpu);
    const ramMb = Number(vals.ram_mb);
    const diskGb = Number(vals.disk_gb);
    const providerId = String(vals.provider_id ?? '').trim();
    const providerPlanRef = String(vals.provider_plan_ref ?? '').trim();
    if (!Number.isInteger(vcpu) || vcpu < 1 || !Number.isInteger(ramMb) || ramMb <= 0 || !Number.isInteger(diskGb) || diskGb <= 0 || !providerId || !providerPlanRef) {
      toast(t('vpsIncomplete'), t('vpsIncompleteText'), 'err');
      return;
    }
    setBusy(true);
    try {
      const diskType = String(vals.disk_type ?? '');
      const transfer = String(vals.transfer_gb ?? '').trim();
      const input: VpsSpecInput = {
        vcpu, ram_mb: ramMb, disk_gb: diskGb,
        transfer_gb: transfer === '' ? null : Number(transfer),
        os_options: String(vals.os_options ?? '').split(',').map((s) => s.trim()).filter(Boolean),
        is_managed: vals.is_managed === true,
        location: String(vals.location ?? '').trim() || null,
        cpu_model: String(vals.cpu_model ?? '').trim() || null,
        disk_type: diskType ? diskType as NonNullable<VpsSpecInput['disk_type']> : null,
        provider_id: providerId, provider_plan_ref: providerPlanRef,
        ...(spec.data ? { version: spec.data.version } : {}),
      };
      await catalogApi.products.vpsSpec.upsert(product.id, input);
      toast(t('vpsSaved'), product.name);
      spec.reload();
    } catch (e) {
      if (isProblem(e) && (e.status === 409 || e.status === 422)) spec.reload();
      toast(t('vpsSaveFailed'), isProblem(e) && e.status === 422 ? t('checkSpecFields', { error: errorText(e) }) : errorText(e), 'err');
    } finally {
      setBusy(false);
    }
  };
  const remove = async () => {
    setBusy(true);
    try {
      await catalogApi.products.vpsSpec.remove(product.id);
      toast(t('vpsRemoved'), product.name);
      spec.reload();
    } catch (e) {
      toast(t('vpsRemoveFailed'), errorText(e), 'err');
    } finally {
      setBusy(false);
    }
  };
  const field = (key: string, label: string, type = 'text', hint?: string, required = false) => (
    <label className="field" key={key}>
      {label}{required ? ' *' : ''}
      <input className="input" type={type} step={type === 'number' ? 1 : undefined} value={String(vals[key] ?? '')} disabled={!editable || busy} onChange={(e) => set(key)(e.target.value)} onKeyDown={(e) => { if (e.key === 'Enter') e.preventDefault(); }} />
      {hint ? <small className="hint">{hint}</small> : null}
    </label>
  );
  return (
    <section aria-label={t('vpsSpecTitle')} style={{ marginTop: 20 }}>
      <h3>{t('vpsSpecTitle')}</h3>
      {spec.loading ? <Spinner centered label={t('loadingVps')} /> : spec.error ? (
        <Note kind="warn" icon="tri" role="alert">
          {t('vpsLoadError', { error: errorText(spec.error) })}{' '}
          <button type="button" className="btn sm" onClick={spec.reload}>{t('retry')}</button>
        </Note>
      ) : (
        <>
          <div className="form-grid">
            {field('vcpu', 'vCPU', 'number', undefined, true)}
            {field('ram_mb', 'RAM (MB)', 'number', undefined, true)}
            {field('disk_gb', t('diskGb'), 'number', undefined, true)}
            {field('transfer_gb', t('transferGb'), 'number')}
            {field('location', t('location'))}
            {field('cpu_model', t('cpuModel'))}
            <label className="field">{t('diskType')}
              <select className="select" value={String(vals.disk_type ?? '')} disabled={!editable || busy} onChange={(e) => set('disk_type')(e.target.value)}>
                <option value="">{t('unspecified')}</option><option value="ssd">SSD</option><option value="nvme">NVMe</option><option value="hdd">HDD</option>
              </select>
            </label>
            <label className="field" key="provider_id">{t('provider')} *<select className="input" value={String(vals.provider_id ?? '')} disabled={!editable || busy} onChange={(e) => set('provider_id')(e.target.value)}><option value="">{t('chooseProvider')}</option>{(vpsProviders.data?.data ?? []).map((p) => <option key={p.id} value={p.id}>{p.name} ({p.code})</option>)}</select></label>
            {field('provider_plan_ref', t('planRef'), 'text', undefined, true)}
            {field('os_options', t('osOptions'), 'text', t('commaSeparated'))}
            <label className="field">{t('managed')}
              <span><input type="checkbox" checked={vals.is_managed === true} disabled={!editable || busy} onChange={(e) => set('is_managed')(e.target.checked)} /> {t('yes')}</span>
            </label>
          </div>
          <div style={{ display: 'flex', gap: 8, marginTop: 12 }}>
            <button type="button" className="btn primary" disabled={!editable || busy} onClick={() => void save()}>{t('saveSpec')}</button>
            {spec.data ? <button type="button" className="btn" disabled={!editable || busy} onClick={() => void remove()}>{t('removeSpec')}</button> : null}
          </div>
        </>
      )}
    </section>
  );
}

function StorageSpecSection({ product }: { product: Product }) {
  const { t } = useTranslation(NS);
  const { toast } = useApp();
  const can = useCan();
  const editable = can('catalog.product.update');
  const spec = useLoad(() => catalogApi.products.storageSpec.get(product.id), [product.id]);
  const storageProviders = useLoad(() => hub.providers.list({ size: 200 }), []);
  const [vals, setVals] = useState<Record<string, string>>({});
  const [busy, setBusy] = useState(false);
  useEffect(() => {
    const data = spec.data;
    setVals({
      quota_gb: data ? String(data.quota_gb) : '',
      max_objects: data?.max_objects == null ? '' : String(data.max_objects),
      egress_policy: data?.egress_policy ?? 'metered',
      egress_included_gb: data?.egress_included_gb == null ? '' : String(data.egress_included_gb),
      immutable_days: data?.immutable_days == null ? '' : String(data.immutable_days),
      min_storage_days: data?.min_storage_days == null ? '' : String(data.min_storage_days),
      region: data?.region ?? '', provider_id: data?.provider_id ?? '', provider_plan_ref: data?.provider_plan_ref ?? '',
    });
  }, [spec.data]);
  const set = (key: string) => (value: string) => setVals((current) => ({ ...current, [key]: value }));
  const numOrNull = (key: string) => {
    const raw = String(vals[key] ?? '').trim();
    return raw === '' ? null : Number(raw);
  };
  const save = async () => {
    const quotaGb = Number(vals.quota_gb);
    const providerId = String(vals.provider_id ?? '').trim();
    if (!Number.isInteger(quotaGb) || quotaGb < 1 || !providerId) {
      toast(t('storageIncomplete'), t('storageIncompleteText'), 'err');
      return;
    }
    setBusy(true);
    try {
      const input: StorageSpecInput = {
        quota_gb: quotaGb,
        max_objects: numOrNull('max_objects'),
        egress_policy: (String(vals.egress_policy ?? 'metered') || 'metered') as EgressPolicy,
        egress_included_gb: numOrNull('egress_included_gb'),
        immutable_days: numOrNull('immutable_days'),
        min_storage_days: numOrNull('min_storage_days'),
        region: String(vals.region ?? '').trim() || null,
        provider_id: providerId,
        provider_plan_ref: String(vals.provider_plan_ref ?? '').trim() || null,
        ...(spec.data ? { version: spec.data.version } : {}),
      };
      await catalogApi.products.storageSpec.upsert(product.id, input);
      toast(t('storageSaved'), product.name);
      spec.reload();
    } catch (e) {
      if (isProblem(e) && (e.status === 409 || e.status === 422)) spec.reload();
      toast(t('storageSaveFailed'), isProblem(e) && e.status === 422 ? t('checkSpecFields', { error: errorText(e) }) : errorText(e), 'err');
    } finally {
      setBusy(false);
    }
  };
  const remove = async () => {
    setBusy(true);
    try {
      await catalogApi.products.storageSpec.remove(product.id);
      toast(t('storageRemoved'), product.name);
      spec.reload();
    } catch (e) {
      toast(t('storageRemoveFailed'), errorText(e), 'err');
    } finally {
      setBusy(false);
    }
  };
  const field = (key: string, label: string, type = 'text', hint?: string, required = false) => (
    <label className="field" key={key}>
      {label}{required ? ' *' : ''}
      <input className="input" type={type} step={type === 'number' ? 1 : undefined} value={String(vals[key] ?? '')} disabled={!editable || busy} onChange={(e) => set(key)(e.target.value)} onKeyDown={(e) => { if (e.key === 'Enter') e.preventDefault(); }} />
      {hint ? <small className="hint">{hint}</small> : null}
    </label>
  );
  return (
    <section aria-label={t('storageSpecTitle')} style={{ marginTop: 20 }}>
      <h3>{t('storageSpecTitle')}</h3>
      {spec.loading ? <Spinner centered label={t('loadingStorage')} /> : spec.error ? (
        <Note kind="warn" icon="tri" role="alert">
          {t('storageLoadError', { error: errorText(spec.error) })}{' '}
          <button type="button" className="btn sm" onClick={spec.reload}>{t('retry')}</button>
        </Note>
      ) : (
        <>
          <div className="form-grid">
            {field('quota_gb', t('quotaGb'), 'number', undefined, true)}
            {field('max_objects', t('maxObjects'), 'number')}
            <label className="field">{t('egressPolicy')}
              <select className="select" value={String(vals.egress_policy ?? 'metered')} disabled={!editable || busy} onChange={(e) => set('egress_policy')(e.target.value)}>
                <option value="metered">{t('egressMetered')}</option>
                <option value="free">{t('egressFree')}</option>
                <option value="free_to_partners">{t('egressFreeToPartners')}</option>
                <option value="free_up_to_storage">{t('egressFreeUpToStorage')}</option>
              </select>
            </label>
            {field('egress_included_gb', t('egressIncludedGb'), 'number')}
            {field('immutable_days', t('immutableDays'), 'number')}
            {field('min_storage_days', t('minStorageDays'), 'number')}
            {field('region', t('region'))}
            <label className="field" key="provider_id">{t('provider')} *<select className="input" value={String(vals.provider_id ?? '')} disabled={!editable || busy} onChange={(e) => set('provider_id')(e.target.value)}><option value="">{t('chooseProvider')}</option>{(storageProviders.data?.data ?? []).map((p) => <option key={p.id} value={p.id}>{p.name} ({p.code})</option>)}</select></label>
            {field('provider_plan_ref', t('planRef'))}
          </div>
          <div style={{ display: 'flex', gap: 8, marginTop: 12 }}>
            <button type="button" className="btn primary" disabled={!editable || busy} onClick={() => void save()}>{t('saveSpec')}</button>
            {spec.data ? <button type="button" className="btn" disabled={!editable || busy} onClick={() => void remove()}>{t('removeSpec')}</button> : null}
          </div>
        </>
      )}
    </section>
  );
}
