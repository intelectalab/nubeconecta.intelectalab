/**
 * Paneles laterales de edición del catálogo (prototipo l.2064-2112 y l.2339-2355):
 * paquete de hosting, plan VPS, combo y producto genérico.
 */
import { useRef, useState, type ReactNode } from 'react';
import { useTranslation } from 'react-i18next';
import i18n from '../../../i18n';
import { useApp } from '../../../app/context';
import { Icon } from '../../../components/Icon';
import { Sheet } from '../../../components/Modal';
import { BR, BRANDS, BUNDLES, catCfg, CYC, fD, HPLANS, mgPct, moneyRaw, NF2, NODES, norm, TC, TLDS, VPLANS } from '../../../data';
import type { BrandFilter, BrandId, HostingPlan } from '../../../data';
import { catName, G, GENPROD, type GenProduct } from './catalogData';
import { RichText, type RteHandle } from './RichText';
import { MgChip, num, type AskPrice } from './shared';

// Textos propios de la vista, co-ubicados en su espacio de nombres.
const NS = 'comercial-cat-sheets';
i18n.addResourceBundle('es', NS, {
  save: 'Guardar',
  cancel: 'Cancelar',
  errName: 'Ingrese el nombre.',
  errDupName: 'Ya existe un paquete con ese nombre en la marca.',
  errPositive: 'Debe ser mayor que 0.',
  errMinSite: 'Mínimo 1 sitio.',
  errWhm: 'Use 3+ caracteres: a-z, 0-9 y _.',
  errPrice: 'Precio requerido.',
  errAnnual: 'El anual no puede superar 12 × mensual.',
  pkgUpdated: 'Paquete actualizado',
  pkgCreated: 'Paquete creado',
  newPriceFrom: ' · nuevo precio desde {{date}}',
  discarded: 'Cambios descartados',
  pkgUnchanged: 'No se modificó el paquete.',
  editPkg: 'Editar paquete de hosting',
  newPkg: 'Nuevo paquete de hosting',
  pkgSubNew: 'Complete los datos del plan',
  activeClients: '{{n}} clientes activos',
  brand: 'Marca',
  commercialName: 'Nombre comercial *',
  phName: 'Ej. Pyme',
  resources: 'Recursos',
  diskReq: 'Espacio (GB) *',
  bandwidth: 'Ancho de banda (GB)',
  unlimitedHint: '0 = ilimitado',
  mailAccounts: 'Cuentas de correo',
  databases: 'Bases de datos',
  sitesReq: 'Sitios *',
  whmPkg: 'Paquete WHM *',
  whmHint: 'minúsculas, números y _',
  node: 'Nodo preferido',
  prices: 'Precios',
  monthlyPen: 'Mensual S/ *',
  annualPen: 'Anual S/ *',
  monthlyUsd: 'Mensual US$ *',
  annualUsd: 'Anual US$ *',
  onlineSale: 'Venta en línea',
  featuredWeb: 'Destacado en la web',
  active: 'Activo',
  errRequired: 'Requerido.',
  errCost: 'Ingrese el costo (0 si es propio sin costo).',
  vpsUpdated: 'Plan VPS actualizado',
  vpsCreated: 'Plan VPS creado',
  vpsMargin: '{{name}} · margen {{m}} %',
  effectiveFrom: ' · vigente desde {{date}}',
  editVps: 'Editar plan VPS',
  newVps: 'Nuevo plan VPS',
  nameReq: 'Nombre *',
  ramReq: 'RAM (GB) *',
  diskVpsReq: 'Disco (GB) *',
  transfer: 'Transferencia (TB)',
  os: 'Sistema operativo',
  managedByUs: 'Administrado por nuestro equipo',
  sourceCost: 'Origen y costo',
  sourceProvider: 'Proveedor de origen',
  srcOwn: 'Propio',
  sourcePlan: 'Plan de origen',
  monthlyCost: 'Costo mensual (US$) *',
  marginMonthly: 'Margen (mensual)',
  profit: 'utilidad {{profit}}/mes · venta {{sale}}',
  cyclePrices: 'Precios por ciclo (S/)',
  monthlyReq: 'Mensual *',
  quarterly: 'Trimestral',
  semiannual: 'Semestral',
  annual: 'Anual',
  discounts: 'Descuento efectivo vs. mensual: trimestral {{t}} % · semestral {{s}} % · anual {{a}} %',
  optHosting: 'Hosting {{name}} (anual)',
  optAnnual: '{{name}} (anual)',
  optDomain: 'Dominio {{tld}}',
  optSsl: 'SSL incluido',
  optGws: 'Google Workspace × 3 (anual)',
  optM365: 'Microsoft 365 × 5 (anual)',
  optCdn: 'CDN Bunny.net (anual)',
  optMailing: 'Mailing 10k',
  optWoo: 'WooCommerce instalado',
  errMin2: 'Elija al menos 2 productos.',
  errBundlePrice: 'El combo no puede costar más que la suma de sus productos.',
  bundleUpdated: 'Combo actualizado',
  bundleCreated: 'Combo creado',
  since: ' · desde {{date}}',
  editBundle: 'Editar combo',
  newBundle: 'Nuevo combo',
  bundlePrice: 'Precio del combo (S/ anual) *',
  includes: 'Incluye',
  included: 'incluido',
  sumProducts: 'Suma de productos:',
  sumBundle: '· precio combo',
  sumDiscount: '· descuento',
  productUpdated: 'Producto actualizado',
  productCreated: 'Producto creado',
  editProduct: 'Editar producto',
  newProduct: 'Nuevo producto',
  shortDesc: 'Descripción corta',
  longDescWeb: 'Descripción detallada (se muestra en la web)',
  longDesc: 'Descripción detallada',
  pricePenReq: 'Precio (S/) *',
  cycle: 'Ciclo',
  costUsd: 'Costo (US$)',
  optional: 'opcional',
  provider: 'Proveedor',
  margin: 'Margen',
  equivCost: 'costo equivalente {{cost}}',
  noDirectCost: 'Sin costo directo (servicio propio)',
  sale: 'Venta',
  saleOnlineCart: 'En línea (carrito)',
  saleQuote: 'Solo cotización',
  'cy_Único': 'Único',
  cy_Mensual: 'Mensual',
  cy_Anual: 'Anual',
  'cy_Por hora': 'Por hora',
  'cy_Por consumo': 'Por consumo',
}, true, true);
i18n.addResourceBundle('en', NS, {
  save: 'Save',
  cancel: 'Cancel',
  errName: 'Enter the name.',
  errDupName: 'A package with that name already exists for this brand.',
  errPositive: 'Must be greater than 0.',
  errMinSite: 'At least 1 site.',
  errWhm: 'Use 3+ characters: a-z, 0-9 and _.',
  errPrice: 'Price is required.',
  errAnnual: 'The annual price cannot exceed 12 × monthly.',
  pkgUpdated: 'Package updated',
  pkgCreated: 'Package created',
  newPriceFrom: ' · new price from {{date}}',
  discarded: 'Changes discarded',
  pkgUnchanged: 'The package was not modified.',
  editPkg: 'Edit hosting package',
  newPkg: 'New hosting package',
  pkgSubNew: 'Fill in the plan details',
  activeClients: '{{n}} active customers',
  brand: 'Brand',
  commercialName: 'Commercial name *',
  phName: 'E.g. Business',
  resources: 'Resources',
  diskReq: 'Storage (GB) *',
  bandwidth: 'Bandwidth (GB)',
  unlimitedHint: '0 = unlimited',
  mailAccounts: 'Email accounts',
  databases: 'Databases',
  sitesReq: 'Sites *',
  whmPkg: 'WHM package *',
  whmHint: 'lowercase letters, numbers and _',
  node: 'Preferred node',
  prices: 'Prices',
  monthlyPen: 'Monthly S/ *',
  annualPen: 'Annual S/ *',
  monthlyUsd: 'Monthly US$ *',
  annualUsd: 'Annual US$ *',
  onlineSale: 'Online sales',
  featuredWeb: 'Featured on the website',
  active: 'Active',
  errRequired: 'Required.',
  errCost: 'Enter the cost (0 if in-house at no cost).',
  vpsUpdated: 'VPS plan updated',
  vpsCreated: 'VPS plan created',
  vpsMargin: '{{name}} · margin {{m}} %',
  effectiveFrom: ' · effective from {{date}}',
  editVps: 'Edit VPS plan',
  newVps: 'New VPS plan',
  nameReq: 'Name *',
  ramReq: 'RAM (GB) *',
  diskVpsReq: 'Disk (GB) *',
  transfer: 'Transfer (TB)',
  os: 'Operating system',
  managedByUs: 'Managed by our team',
  sourceCost: 'Source and cost',
  sourceProvider: 'Source provider',
  srcOwn: 'In-house',
  sourcePlan: 'Source plan',
  monthlyCost: 'Monthly cost (US$) *',
  marginMonthly: 'Margin (monthly)',
  profit: 'profit {{profit}}/mo · price {{sale}}',
  cyclePrices: 'Prices per cycle (S/)',
  monthlyReq: 'Monthly *',
  quarterly: 'Quarterly',
  semiannual: 'Semiannual',
  annual: 'Annual',
  discounts: 'Effective discount vs. monthly: quarterly {{t}} % · semiannual {{s}} % · annual {{a}} %',
  optHosting: '{{name}} hosting (annual)',
  optAnnual: '{{name}} (annual)',
  optDomain: '{{tld}} domain',
  optSsl: 'SSL included',
  optGws: 'Google Workspace × 3 (annual)',
  optM365: 'Microsoft 365 × 5 (annual)',
  optCdn: 'Bunny.net CDN (annual)',
  optMailing: 'Mailing 10k',
  optWoo: 'WooCommerce installed',
  errMin2: 'Choose at least 2 products.',
  errBundlePrice: 'The bundle cannot cost more than the sum of its products.',
  bundleUpdated: 'Bundle updated',
  bundleCreated: 'Bundle created',
  since: ' · from {{date}}',
  editBundle: 'Edit bundle',
  newBundle: 'New bundle',
  bundlePrice: 'Bundle price (S/ per year) *',
  includes: 'Includes',
  included: 'included',
  sumProducts: 'Sum of products:',
  sumBundle: '· bundle price',
  sumDiscount: '· discount',
  productUpdated: 'Product updated',
  productCreated: 'Product created',
  editProduct: 'Edit product',
  newProduct: 'New product',
  shortDesc: 'Short description',
  longDescWeb: 'Detailed description (shown on the website)',
  longDesc: 'Detailed description',
  pricePenReq: 'Price (S/) *',
  cycle: 'Cycle',
  costUsd: 'Cost (US$)',
  optional: 'optional',
  provider: 'Provider',
  margin: 'Margin',
  equivCost: 'equivalent cost {{cost}}',
  noDirectCost: 'No direct cost (in-house service)',
  sale: 'Sales',
  saleOnlineCart: 'Online (cart)',
  saleQuote: 'Quote only',
  'cy_Único': 'One-time',
  cy_Mensual: 'Monthly',
  cy_Anual: 'Annual',
  'cy_Por hora': 'Hourly',
  'cy_Por consumo': 'Usage-based',
}, true, true);

type Errs = Record<string, string>;

/** Campo con etiqueta y error en línea. */
export function Fld({ label, full, hint, err, children }: { label: ReactNode; full?: boolean; hint?: string; err?: string; children: ReactNode }) {
  return (
    <label className={`field${full ? ' full' : ''}`}>
      {label}
      {children}
      {hint ? <small className="hint">{hint}</small> : null}
      <span className="err" role={err ? 'alert' : undefined}>
        {err || ''}
      </span>
    </label>
  );
}
function Chk({ v, on, label }: { v: boolean; on: (b: boolean) => void; label: string }) {
  return (
    <label className="check">
      <input type="checkbox" checked={v} onChange={(e) => on(e.target.checked)} />
      {label}
    </label>
  );
}
const SaveFoot = ({ onClose, onSave, label }: { onClose: () => void; onSave: () => void; label?: string }) => {
  const { t } = useTranslation(NS);
  return (
    <>
      <button type="button" className="btn" onClick={onClose}>
        {t('cancel')}
      </button>
      <button type="button" className="btn primary" onClick={onSave}>
        <Icon name="check" size="sm" />
        {label ?? t('save')}
      </button>
    </>
  );
};
/** Enfoca el primer campo con error. */
const focusErr = (box: HTMLElement | null) => window.setTimeout(() => box?.closest('.sheet')?.querySelector<HTMLElement>('[aria-invalid="true"]')?.focus(), 0);
const S = (n: number) => String(n);

/* =================== Hosting =================== */
export function HpSheet({ id, cat, brand, onClose, askPrice }: { id: string; cat: string; brand: BrandFilter; onClose: () => void; askPrice: AskPrice }) {
  const { toast, refresh } = useApp();
  const { t } = useTranslation(NS);
  const ref = useRef<HTMLDivElement>(null);
  const p: HostingPlan =
    HPLANS.find((x) => x.id === id) ||
    ({ id: '', brand: brand === 'all' ? 'nc' : brand, name: '', disk: 10, bw: 0, mails: 10, dbs: 2, sites: 1, whm: '', node: 'VPS-AP-03', p: { PEN: { m: 0, a: 0 }, USD: { m: 0, a: 0 } }, online: false, feat: false, active: true, clients: 0 } as HostingPlan);
  const [f, setF] = useState({
    brand: p.brand as string, name: p.name, disk: S(p.disk), bw: S(p.bw), mails: S(p.mails), dbs: S(p.dbs), sites: S(p.sites), whm: p.whm, node: p.node,
    pm: S(p.p.PEN.m), pa: S(p.p.PEN.a), um: S(p.p.USD.m), ua: S(p.p.USD.a), online: p.online, feat: p.feat, active: p.active,
  });
  const [e, setE] = useState<Errs>({});
  const set = (k: keyof typeof f) => (ev: { target: { value: string } }) => setF({ ...f, [k]: ev.target.value });
  const inp = (k: keyof typeof f, type = 'number', ph?: string, step?: string) => (
    <input className="input" type={type} step={step} min={type === 'number' ? 0 : undefined} placeholder={ph} value={String(f[k])} onChange={set(k)} aria-invalid={!!e[k]} />
  );

  const save = () => {
    const er: Errs = {};
    if (!f.name.trim()) er.name = t('errName');
    else if (HPLANS.some((x) => x !== p && x.brand === f.brand && norm(x.name) === norm(f.name))) er.name = t('errDupName');
    if (!(num(f.disk) > 0)) er.disk = t('errPositive');
    if (!(num(f.sites) >= 1)) er.sites = t('errMinSite');
    if (!/^[a-z0-9_]{3,}$/.test(f.whm.trim())) er.whm = t('errWhm');
    (['pm', 'pa', 'um', 'ua'] as const).forEach((k) => {
      if (!(num(f[k]) > 0)) er[k] = t('errPrice');
    });
    if (!er.pa && !er.pm && num(f.pa) > num(f.pm) * 12) er.pa = t('errAnnual');
    if (!er.ua && !er.um && num(f.ua) > num(f.um) * 12) er.ua = t('errAnnual');
    setE(er);
    if (Object.keys(er).length) return focusErr(ref.current);
    const np = {
      cat: p.cat || (cat === 'reseller' ? 'reseller' : 'hosting'), brand: f.brand as BrandId, name: f.name.trim(), disk: num(f.disk), bw: num(f.bw) || 0, mails: num(f.mails) || 0, dbs: num(f.dbs) || 0, sites: num(f.sites), whm: f.whm.trim(), node: f.node,
      p: { PEN: { m: num(f.pm), a: num(f.pa) }, USD: { m: num(f.um), a: num(f.ua) } }, online: f.online, feat: f.feat, active: f.active,
    } as const;
    const changed = !!p.id && JSON.stringify(p.p) !== JSON.stringify(np.p);
    const commit = (d?: Date) => {
      if (p.id) Object.assign(p, np);
      else HPLANS.push({ id: 'HP' + (HPLANS.length + 1 + Math.floor(Math.random() * 900)), clients: 0, ...np, p: np.p });
      toast(p.id ? t('pkgUpdated') : t('pkgCreated'), `${np.name} · ${BR[np.brand].n}${d ? t('newPriceFrom', { date: fD(d) }) : ''}`);
      refresh();
    };
    onClose();
    if (changed && p.clients > 0) askPrice({ name: `${p.name} (${BR[p.brand].n})`, n: p.clients, onOk: commit, onCancel: () => toast(t('discarded'), t('pkgUnchanged'), 'info') });
    else commit();
  };

  return (
    <Sheet open onClose={onClose} title={p.id ? t('editPkg') : t('newPkg')} sub={p.id ? `${p.name} · ${BR[p.brand].n} · ${t('activeClients', { n: p.clients })}` : t('pkgSubNew')} footer={<SaveFoot onClose={onClose} onSave={save} />}>
      <div className="form-grid" ref={ref}>
        <Fld label={t('brand')}>
          <select className="select" value={f.brand} onChange={set('brand')}>
            {BRANDS.map((b) => (
              <option key={b.id} value={b.id}>
                {b.n}
              </option>
            ))}
          </select>
        </Fld>
        <Fld label={t('commercialName')} err={e.name}>
          {inp('name', 'text', t('phName'))}
        </Fld>
        <h3 className="full fs">{t('resources')}</h3>
        <Fld label={t('diskReq')} err={e.disk}>
          {inp('disk')}
        </Fld>
        <Fld label={t('bandwidth')} hint={t('unlimitedHint')}>
          {inp('bw')}
        </Fld>
        <Fld label={t('mailAccounts')}>{inp('mails')}</Fld>
        <Fld label={t('databases')}>{inp('dbs')}</Fld>
        <Fld label={t('sitesReq')} err={e.sites}>
          {inp('sites')}
        </Fld>
        <Fld label={t('whmPkg')} hint={t('whmHint')} err={e.whm}>
          {inp('whm', 'text', 'ap_pyme')}
        </Fld>
        <Fld label={t('node')} full>
          <select className="select" value={f.node} onChange={set('node')}>
            {NODES.map((n) => (
              <option key={n.id} value={n.id}>
                {n.id} ({n.p} %)
              </option>
            ))}
          </select>
        </Fld>
        <h3 className="full fs">{t('prices')}</h3>
        <Fld label={t('monthlyPen')} err={e.pm}>
          {inp('pm', 'number', undefined, '0.1')}
        </Fld>
        <Fld label={t('annualPen')} err={e.pa}>
          {inp('pa', 'number', undefined, '0.1')}
        </Fld>
        <Fld label={t('monthlyUsd')} err={e.um}>
          {inp('um', 'number', undefined, '0.1')}
        </Fld>
        <Fld label={t('annualUsd')} err={e.ua}>
          {inp('ua', 'number', undefined, '0.1')}
        </Fld>
        <div className="full" style={{ display: 'flex', gap: 16, flexWrap: 'wrap' }}>
          <Chk v={f.online} on={(b) => setF({ ...f, online: b })} label={t('onlineSale')} />
          <Chk v={f.feat} on={(b) => setF({ ...f, feat: b })} label={t('featuredWeb')} />
          <Chk v={f.active} on={(b) => setF({ ...f, active: b })} label={t('active')} />
        </div>
      </div>
    </Sheet>
  );
}

/* =================== VPS =================== */
export function VpSheet({ id, onClose, askPrice }: { id: string; onClose: () => void; askPrice: AskPrice }) {
  const { toast, refresh } = useApp();
  const { t } = useTranslation(NS);
  const ref = useRef<HTMLDivElement>(null);
  const v = VPLANS.find((x) => x.id === id) || { id: '', name: '', cpu: 2, ram: 4, disk: 80, tr: 4, os: 'Ubuntu 24.04', managed: false, src: 'Contabo', srcPlan: '', cost: 0, p: { m: 0, t: 0, s: 0, a: 0 }, online: false, active: true, clients: 0 };
  const [f, setF] = useState({ name: v.name, cpu: S(v.cpu), ram: S(v.ram), disk: S(v.disk), tr: S(v.tr), os: v.os, managed: v.managed, src: v.src, sp: v.srcPlan, cost: S(v.cost), m: S(v.p.m), t: S(v.p.t), s: S(v.p.s), a: S(v.p.a), online: v.online, active: v.active });
  const [e, setE] = useState<Errs>({});
  const set = (k: keyof typeof f) => (ev: { target: { value: string } }) => setF({ ...f, [k]: ev.target.value });
  const inp = (k: keyof typeof f, type = 'number', ph?: string, step?: string) => (
    <input className="input" type={type} step={step} min={type === 'number' ? 0 : undefined} placeholder={ph} value={String(f[k])} onChange={set(k)} aria-invalid={!!e[k]} />
  );
  const n0 = (s: string) => num(s) || 0;
  const m = n0(f.m);
  const c = n0(f.cost);
  const disc = (x: number, k: number) => (m && x ? Math.round((1 - x / (m * k)) * 100) : 0);

  const save = () => {
    const er: Errs = {};
    if (!f.name.trim()) er.name = t('errName');
    (['cpu', 'ram', 'disk', 'm'] as const).forEach((k) => {
      if (!(num(f[k]) > 0)) er[k] = t('errRequired');
    });
    if (!(num(f.cost) >= 0)) er.cost = t('errCost');
    setE(er);
    if (Object.keys(er).length) return focusErr(ref.current);
    const np = { name: f.name.trim(), cpu: num(f.cpu), ram: num(f.ram), disk: num(f.disk), tr: n0(f.tr), os: f.os, managed: f.managed, src: f.src, srcPlan: f.sp, cost: num(f.cost), p: { m: num(f.m), t: n0(f.t), s: n0(f.s), a: n0(f.a) }, online: f.online, active: f.active };
    const changed = !!v.id && JSON.stringify(v.p) !== JSON.stringify(np.p);
    const commit = (d?: Date) => {
      if (v.id) Object.assign(v, np);
      else VPLANS.push({ id: 'VP' + (VPLANS.length + 1), clients: 0, ...np });
      toast(v.id ? t('vpsUpdated') : t('vpsCreated'), `${t('vpsMargin', { name: np.name, m: NF2.format(mgPct(np.p.m / TC, np.cost)) })}${d ? t('effectiveFrom', { date: fD(d) }) : ''}`);
      refresh();
    };
    onClose();
    if (changed && v.clients > 0) askPrice({ name: v.name, n: v.clients, onOk: commit, onCancel: () => toast(t('discarded'), '', 'info') });
    else commit();
  };

  return (
    <Sheet open onClose={onClose} title={v.id ? t('editVps') : t('newVps')} sub={v.id ? `${v.name} · ${t('activeClients', { n: v.clients })}` : undefined} footer={<SaveFoot onClose={onClose} onSave={save} />}>
      <div className="form-grid" ref={ref}>
        <Fld label={t('nameReq')} full err={e.name}>
          {inp('name', 'text')}
        </Fld>
        <Fld label="vCPU *" err={e.cpu}>
          {inp('cpu')}
        </Fld>
        <Fld label={t('ramReq')} err={e.ram}>
          {inp('ram')}
        </Fld>
        <Fld label={t('diskVpsReq')} err={e.disk}>
          {inp('disk')}
        </Fld>
        <Fld label={t('transfer')}>{inp('tr')}</Fld>
        <Fld label={t('os')} full>
          {inp('os', 'text')}
        </Fld>
        <div className="full">
          <Chk v={f.managed} on={(b) => setF({ ...f, managed: b })} label={t('managedByUs')} />
        </div>
        <h3 className="full fs">{t('sourceCost')}</h3>
        <Fld label={t('sourceProvider')}>
          <select className="select" value={f.src} onChange={set('src')}>
            {['Contabo', 'DigitalOcean', 'Propio'].map((x) => (
              <option key={x} value={x}>{x === 'Propio' ? t('srcOwn') : x}</option>
            ))}
          </select>
        </Fld>
        <Fld label={t('sourcePlan')}>{inp('sp', 'text', 'Cloud VPS 20')}</Fld>
        <Fld label={t('monthlyCost')} err={e.cost}>
          {inp('cost', 'number', undefined, '0.01')}
        </Fld>
        <div className="field">
          {t('marginMonthly')}
          <div className="mg-live" aria-live="polite">
            <MgChip m={mgPct(m / TC, c)} min={catCfg.minMg} />{' '}
            <span className="sub num">
              {t('profit', { profit: moneyRaw(m / TC - c, 'USD'), sale: moneyRaw(m / TC, 'USD') })}
            </span>
          </div>
        </div>
        <h3 className="full fs">{t('cyclePrices')}</h3>
        <Fld label={t('monthlyReq')} err={e.m}>
          {inp('m', 'number', undefined, '1')}
        </Fld>
        <Fld label={t('quarterly')}>{inp('t', 'number', undefined, '1')}</Fld>
        <Fld label={t('semiannual')}>{inp('s', 'number', undefined, '1')}</Fld>
        <Fld label={t('annual')}>{inp('a', 'number', undefined, '1')}</Fld>
        <div className="full">
          <span className="sub" style={{ fontSize: 12, color: 'var(--muted)' }}>
            {t('discounts', { t: disc(n0(f.t), 3), s: disc(n0(f.s), 6), a: disc(n0(f.a), 12) })}
          </span>
        </div>
        <div className="full" style={{ display: 'flex', gap: 16, flexWrap: 'wrap' }}>
          <Chk v={f.online} on={(b) => setF({ ...f, online: b })} label={t('onlineSale')} />
          <Chk v={f.active} on={(b) => setF({ ...f, active: b })} label={t('active')} />
        </div>
      </div>
    </Sheet>
  );
}

/* =================== Combos =================== */
export function BdSheet({ id, brand, onClose, askPrice }: { id: string; brand: BrandFilter; onClose: () => void; askPrice: AskPrice }) {
  const { toast, refresh } = useApp();
  const { t } = useTranslation(NS);
  const ref = useRef<HTMLDivElement>(null);
  const b = BUNDLES.find((x) => x.id === id) || { id: '', brand: (brand === 'all' ? 'nc' : brand) as BrandId, name: '', items: [] as string[], list: 0, price: 0, online: false, active: true, clients: 0 };
  const opts: [string, number][] = [
    ...HPLANS.filter((p) => p.active).map((p) => [`Hosting ${p.name} (anual)`, p.p.PEN.a] as [string, number]),
    ...VPLANS.map((v) => [`${v.name} (anual)`, v.p.a] as [string, number]),
    ...TLDS.map((t) => [`Dominio ${t.tld}`, t.pPEN] as [string, number]),
    ['SSL incluido', 0], ['Google Workspace × 3 (anual)', 972], ['Microsoft 365 × 5 (anual)', 1380], ['CDN Bunny.net (anual)', 300], ['Mailing 10k', 540], ['WooCommerce instalado', 150],
  ];
  const uniq = [...new Map(opts.map((o) => [o[0], o])).values()];
  /* La clave guardada en `items` no cambia; solo se traduce la etiqueta visible. */
  const optLabels = new Map<string, string>([
    ...HPLANS.map((p) => [`Hosting ${p.name} (anual)`, t('optHosting', { name: p.name })] as [string, string]),
    ...VPLANS.map((v) => [`${v.name} (anual)`, t('optAnnual', { name: v.name })] as [string, string]),
    ...TLDS.map((d) => [`Dominio ${d.tld}`, t('optDomain', { tld: d.tld })] as [string, string]),
    ['SSL incluido', t('optSsl')], ['Google Workspace × 3 (anual)', t('optGws')], ['Microsoft 365 × 5 (anual)', t('optM365')], ['CDN Bunny.net (anual)', t('optCdn')], ['Mailing 10k', t('optMailing')], ['WooCommerce instalado', t('optWoo')],
  ]);
  const [name, setName] = useState(b.name);
  const [br, setBr] = useState<string>(b.brand);
  const [price, setPrice] = useState(S(b.price));
  const [items, setItems] = useState<string[]>(() => b.items.slice());
  const [e, setE] = useState<Errs>({});
  const list = uniq.filter(([n]) => items.includes(n)).reduce((a, x) => a + x[1], 0);
  const pr = num(price) || 0;

  const save = () => {
    const its = uniq.filter(([n]) => items.includes(n)).map(([n]) => n);
    const p = num(price);
    const er: Errs = {};
    if (!name.trim()) er.name = t('errName');
    if (its.length < 2) er.items = t('errMin2');
    if (!(p > 0)) er.price = t('errPrice');
    else if (p > list && list > 0) er.price = t('errBundlePrice');
    setE(er);
    if (Object.keys(er).length) return focusErr(ref.current);
    const np = { name: name.trim(), brand: br as BrandId, items: its, list, price: p };
    const commit = (d?: Date) => {
      if (b.id) Object.assign(b, np);
      else BUNDLES.push({ id: 'BD' + (BUNDLES.length + 1), online: false, active: true, clients: 0, ...np });
      toast(b.id ? t('bundleUpdated') : t('bundleCreated'), np.name + (d ? t('since', { date: fD(d) }) : ''));
      refresh();
    };
    onClose();
    if (b.id && b.price !== p && b.clients > 0) askPrice({ name: b.name, n: b.clients, onOk: commit });
    else commit();
  };

  return (
    <Sheet open onClose={onClose} title={b.id ? t('editBundle') : t('newBundle')} sub={b.id ? t('activeClients', { n: b.clients }) : undefined} footer={<SaveFoot onClose={onClose} onSave={save} />}>
      <div className="form-grid" ref={ref}>
        <Fld label={t('nameReq')} full err={e.name}>
          <input className="input" value={name} onChange={(ev) => setName(ev.target.value)} aria-invalid={!!e.name} />
        </Fld>
        <Fld label={t('brand')}>
          <select className="select" value={br} onChange={(ev) => setBr(ev.target.value)}>
            {BRANDS.map((x) => (
              <option key={x.id} value={x.id}>
                {x.n}
              </option>
            ))}
          </select>
        </Fld>
        <Fld label={t('bundlePrice')} err={e.price}>
          <input className="input" type="number" min={0} step="1" value={price} onChange={(ev) => setPrice(ev.target.value)} aria-invalid={!!e.price} />
        </Fld>
        <fieldset className="full fset">
          <legend>{t('includes')}</legend>
          {uniq.map(([n, p]) => (
            <label className="check" key={n}>
              <input type="checkbox" checked={items.includes(n)} onChange={(ev) => setItems((s) => (ev.target.checked ? [...s, n] : s.filter((x) => x !== n)))} />
              {optLabels.get(n) ?? n}{' '}
              <span className="sub" style={{ color: 'var(--muted)' }}>
                {p ? moneyRaw(p, 'PEN') : t('included')}
              </span>
            </label>
          ))}
        </fieldset>
        <div className="full">
          <div className="note">
            <Icon name="info" size="sm" />
            <span>
              {t('sumProducts')} <b className="num">{moneyRaw(list, 'PEN')}</b> {t('sumBundle')} <b className="num">{moneyRaw(pr, 'PEN')}</b> {t('sumDiscount')} <b className="num">{list ? Math.round((1 - pr / list) * 100) : 0} %</b>
            </span>
          </div>
        </div>
        <span className="err full" role={e.items ? 'alert' : undefined}>
          {e.items || ''}
        </span>
      </div>
    </Sheet>
  );
}

/* =================== Producto genérico =================== */
export function GpSheet({ id, cat, onClose, askPrice }: { id: string; cat: string; onClose: () => void; askPrice: AskPrice }) {
  const { toast, refresh } = useApp();
  const { t } = useTranslation(NS);
  const ref = useRef<HTMLDivElement>(null);
  const ed = useRef<RteHandle>(null);
  const g: GenProduct | undefined = GENPROD.find((x) => x.id === id);
  const base: Pick<GenProduct, 'cat' | 'name' | 'sub' | 'price' | 'cy' | 'cost' | 'prov' | 'sale' | 'active' | 'descHtml'> = g || { cat, name: '', sub: '', price: 0, cy: 'Mensual', cost: 0, prov: '', sale: 'cotizacion', active: true };
  const [f, setF] = useState({ n: base.name, s: base.sub, p: g ? S(base.price) : '0', c: base.cy, cost: S(base.cost), prov: base.prov, sale: base.sale as string, act: base.active });
  const [e, setE] = useState<Errs>({});
  const set = (k: keyof typeof f) => (ev: { target: { value: string } }) => setF({ ...f, [k]: ev.target.value });
  const p = num(f.p) || 0;
  const costPEN = (num(f.cost) || 0) * TC;

  const save = () => {
    const pr = num(f.p);
    const er: Errs = {};
    if (!f.n.trim()) er.n = t('errName');
    if (!(pr > 0)) er.p = t('errPrice');
    setE(er);
    if (Object.keys(er).length) return focusErr(ref.current);
    const sale = f.sale as GenProduct['sale'];
    const np: Partial<GenProduct> = { descHtml: ed.current?.get() || base.descHtml || '', name: f.n.trim(), sub: f.s.trim(), price: pr, cy: f.c, cost: num(f.cost) || 0, prov: f.prov.trim(), sale, active: f.act, online: sale === 'online' && (g ? g.online : true) };
    const commit = (d?: Date) => {
      if (g) Object.assign(g, np);
      else GENPROD.push(Object.assign(G(cat, np.name || '', np.sub || '', pr, f.c, np.cost || 0, np.prov || '', sale, 0), np));
      toast(g ? t('productUpdated') : t('productCreated'), (np.name || '') + (d ? t('since', { date: fD(d) }) : ''));
      refresh();
    };
    onClose();
    if (g && g.price !== pr && g.clients > 0) askPrice({ name: g.name, n: g.clients, onOk: commit, onCancel: () => toast(t('discarded'), '', 'info') });
    else commit();
  };

  return (
    <Sheet open onClose={onClose} title={g ? t('editProduct') : t('newProduct')} sub={`${catName(base.cat)}${g ? ` · ${t('activeClients', { n: g.clients })}` : ''}`} footer={<SaveFoot onClose={onClose} onSave={save} />}>
      <div className="form-grid" ref={ref}>
        <Fld label={t('nameReq')} full err={e.n}>
          <input className="input" value={f.n} onChange={set('n')} aria-invalid={!!e.n} />
        </Fld>
        <Fld label={t('shortDesc')} full>
          <input className="input" value={f.s} onChange={set('s')} />
        </Fld>
        <div className="field full">
          {t('longDescWeb')}
          <RichText ref={ed} initial={base.descHtml || (base.sub ? `<p>${base.sub.replace(/</g, '&lt;')}</p>` : '')} label={t('longDesc')} min={120} mini />
        </div>
        <Fld label={t('pricePenReq')} err={e.p}>
          <input className="input" type="number" min={0} step="0.1" value={f.p} onChange={set('p')} aria-invalid={!!e.p} />
        </Fld>
        <Fld label={t('cycle')}>
          <select className="select" value={f.c} onChange={set('c')}>
            {CYC.map((x) => (
              <option key={x} value={x}>{t(`cy_${x}`, { defaultValue: x })}</option>
            ))}
          </select>
        </Fld>
        <Fld label={t('costUsd')} hint={t('optional')}>
          <input className="input" type="number" min={0} step="0.01" value={f.cost} onChange={set('cost')} />
        </Fld>
        <Fld label={t('provider')} hint={t('optional')}>
          <input className="input" value={f.prov} onChange={set('prov')} />
        </Fld>
        <div className="field full">
          {t('margin')}
          <div className="mg-live" aria-live="polite">
            {costPEN ? (
              <>
                <MgChip m={mgPct(p, costPEN)} min={catCfg.minMg} /> <span className="sub num">{t('equivCost', { cost: moneyRaw(costPEN, 'PEN') })}</span>
              </>
            ) : (
              <span className="sub">{t('noDirectCost')}</span>
            )}
          </div>
        </div>
        <Fld label={t('sale')}>
          <select className="select" value={f.sale} onChange={set('sale')}>
            <option value="online">{t('saleOnlineCart')}</option>
            <option value="cotizacion">{t('saleQuote')}</option>
          </select>
        </Fld>
        <div className="field">
          &nbsp;
          <Chk v={f.act} on={(b) => setF({ ...f, act: b })} label={t('active')} />
        </div>
      </div>
    </Sheet>
  );
}
