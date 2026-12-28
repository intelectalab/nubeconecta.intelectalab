/**
 * Tablas del catálogo (catLegacy y genTable del prototipo l.2038-2063 y l.2320):
 * hosting/reseller, VPS + complementos, dominios por extensión, combos y
 * productos genéricos por categoría.
 */
import { useState, type KeyboardEvent } from 'react';
import { useTranslation } from 'react-i18next';
import i18n from '../../../i18n';
import { useApp } from '../../../app/context';
import { Icon } from '../../../components/Icon';
import { BrandTag, Chip, EmptyState, Switch } from '../../../components/ui';
import { ADDONS, BR, BUNDLES, catCfg, fD, HPLANS, mgPct, moneyRaw, NF2, TC, tldClients, tldMg, TLDS, VPLANS } from '../../../data';
import type { BrandFilter, HostingPlan, TldPrice } from '../../../data';
import { GENPROD, type GenProduct } from './catalogData';
import { MgChip, type AskPrice } from './shared';

// Textos propios de la vista, co-ubicados en su espacio de nombres.
const NS = 'comercial-cat-tables';
i18n.addResourceBundle('es', NS, {
  copySuffix: ' (copia)',
  noPackages: 'Sin paquetes',
  noPackagesText: 'No hay paquetes para la marca seleccionada.',
  dupTitle: 'Paquete duplicado',
  dupText: '{{name}} creado inactivo. Revíselo antes de publicarlo.',
  deactivateTitle: 'Desactivar paquete',
  deactivateHas: '«{{name}}» tiene',
  activeClients: '{{n}} clientes activos',
  deactivateRest: '. Seguirán con su plan, pero no se podrá contratar de nuevo.',
  deactivate: 'Desactivar',
  activate: 'Activar',
  pkgDeactivated: 'Paquete desactivado',
  pkgActivated: 'Paquete activado',
  pkgInactive: 'Paquete inactivo',
  pkgInactiveText: 'Active el paquete antes de venderlo en línea.',
  onlineOn: 'Venta en línea activada',
  onlineOff: 'Venta en línea desactivada',
  onlineOf: 'Venta en línea de {{name}}',
  colOrder: 'Orden',
  colPackage: 'Paquete',
  colResources: 'Recursos',
  colWhm: 'Paquete WHM · nodo',
  colMonthly: 'Mensual',
  colQuarterly: 'Trimestral',
  colAnnual: 'Anual',
  colClients: 'Clientes',
  colOnlineSale: 'Venta en línea',
  colActions: 'Acciones',
  moveUp: 'Subir {{name}}',
  moveDown: 'Bajar {{name}}',
  featured: 'Destacado',
  inactive: 'Inactivo',
  unlimitedBw: 'transf. ilimitada',
  mails: 'correos',
  dbs: 'BD',
  site: 'sitio',
  sites: 'sitios',
  edit: 'Editar',
  previewOf: 'Vista previa de {{name}}',
  previewWeb: 'Vista previa en la web',
  duplicateOf: 'Duplicar {{name}}',
  duplicate: 'Duplicar',
  deactivateOf: 'Desactivar {{name}}',
  activateOf: 'Activar {{name}}',
  colPlan: 'Plan',
  colOs: 'SO',
  colSource: 'Origen (proveedor · plan)',
  colCost: 'Costo',
  colMargin: 'Margen',
  colOnline: 'En línea',
  managed: 'Administrado',
  selfManaged: 'Autogestionado',
  nClients: '{{n}} clientes',
  addons: 'Complementos',
  addonsSub: 'precio mensual en S/ · costo en US$',
  colAddon: 'Complemento',
  colPricePen: 'Precio (S/)',
  priceOf: 'Precio de {{name}}',
  addonUpdated: 'Precio de complemento actualizado',
  perMonth: '/mes',
  tld_cR: 'Registro (US$)',
  tld_cRn: 'Renovación (US$)',
  tld_cT: 'Transferencia (US$)',
  tld_pPEN: 'Precio S/',
  tld_pUSD: 'Precio US$',
  invalidValue: 'Valor inválido',
  invalidNumber: 'Ingrese un número válido.',
  priceUpdated: 'Precio actualizado',
  costUpdated: 'Costo actualizado',
  tldMargin: '{{tld}} · margen {{m}} %',
  belowMin: ' (bajo el mínimo)',
  since: ' · desde {{date}}',
  domainsName: 'Dominios {{tld}}',
  minMargin: 'Margen mínimo',
  minMarginAria: 'Margen mínimo en porcentaje',
  belowCount: '{{n}} extensiones bajo el mínimo · margen calculado sobre la renovación',
  colExtension: 'Extensión',
  colRegistrar: 'Registrador',
  colDomains: 'Dominios',
  registrarOf: 'Registrador {{tld}}',
  registrarUpdated: 'Registrador actualizado',
  noBundles: 'Sin combos',
  noBundlesText: 'No hay paquetes combinados para esta marca.',
  perYear: '/año',
  onlineLabel: 'en línea',
  bundleOn: 'Combo activado',
  bundleOff: 'Combo desactivado',
  noProducts: 'Sin productos en esta categoría',
  noProductsText: 'Cree un servicio personalizado o agregue uno nuevo.',
  newService: 'Nuevo servicio',
  colProduct: 'Producto',
  colCycle: 'Ciclo',
  colPrice: 'Precio',
  colCostProvider: 'Costo · proveedor',
  colSale: 'Venta',
  custom: 'Personalizado',
  saleOnline: 'En línea',
  saleQuote: 'Solo cotización',
  shortcodeOf: 'Shortcode de {{name}}',
  'cy_Único': 'Único',
  cy_Mensual: 'Mensual',
  cy_Anual: 'Anual',
  'cy_Por hora': 'Por hora',
  'cy_Por consumo': 'Por consumo',
}, true, true);
i18n.addResourceBundle('en', NS, {
  copySuffix: ' (copy)',
  noPackages: 'No packages',
  noPackagesText: 'There are no packages for the selected brand.',
  dupTitle: 'Package duplicated',
  dupText: '{{name}} was created as inactive. Review it before publishing.',
  deactivateTitle: 'Deactivate package',
  deactivateHas: '“{{name}}” has',
  activeClients: '{{n}} active customers',
  deactivateRest: '. They will keep their plan, but it can no longer be purchased.',
  deactivate: 'Deactivate',
  activate: 'Activate',
  pkgDeactivated: 'Package deactivated',
  pkgActivated: 'Package activated',
  pkgInactive: 'Inactive package',
  pkgInactiveText: 'Activate the package before selling it online.',
  onlineOn: 'Online sales enabled',
  onlineOff: 'Online sales disabled',
  onlineOf: 'Online sales for {{name}}',
  colOrder: 'Order',
  colPackage: 'Package',
  colResources: 'Resources',
  colWhm: 'WHM package · node',
  colMonthly: 'Monthly',
  colQuarterly: 'Quarterly',
  colAnnual: 'Annual',
  colClients: 'Customers',
  colOnlineSale: 'Online sales',
  colActions: 'Actions',
  moveUp: 'Move {{name}} up',
  moveDown: 'Move {{name}} down',
  featured: 'Featured',
  inactive: 'Inactive',
  unlimitedBw: 'unlimited transfer',
  mails: 'mailboxes',
  dbs: 'DBs',
  site: 'site',
  sites: 'sites',
  edit: 'Edit',
  previewOf: 'Preview of {{name}}',
  previewWeb: 'Website preview',
  duplicateOf: 'Duplicate {{name}}',
  duplicate: 'Duplicate',
  deactivateOf: 'Deactivate {{name}}',
  activateOf: 'Activate {{name}}',
  colPlan: 'Plan',
  colOs: 'OS',
  colSource: 'Source (provider · plan)',
  colCost: 'Cost',
  colMargin: 'Margin',
  colOnline: 'Online',
  managed: 'Managed',
  selfManaged: 'Self-managed',
  nClients: '{{n}} customers',
  addons: 'Add-ons',
  addonsSub: 'monthly price in S/ · cost in US$',
  colAddon: 'Add-on',
  colPricePen: 'Price (S/)',
  priceOf: 'Price of {{name}}',
  addonUpdated: 'Add-on price updated',
  perMonth: '/mo',
  tld_cR: 'Registration (US$)',
  tld_cRn: 'Renewal (US$)',
  tld_cT: 'Transfer (US$)',
  tld_pPEN: 'Price S/',
  tld_pUSD: 'Price US$',
  invalidValue: 'Invalid value',
  invalidNumber: 'Enter a valid number.',
  priceUpdated: 'Price updated',
  costUpdated: 'Cost updated',
  tldMargin: '{{tld}} · margin {{m}} %',
  belowMin: ' (below minimum)',
  since: ' · from {{date}}',
  domainsName: '{{tld}} domains',
  minMargin: 'Minimum margin',
  minMarginAria: 'Minimum margin in percent',
  belowCount: '{{n}} extensions below minimum · margin calculated on renewal',
  colExtension: 'Extension',
  colRegistrar: 'Registrar',
  colDomains: 'Domains',
  registrarOf: 'Registrar for {{tld}}',
  registrarUpdated: 'Registrar updated',
  noBundles: 'No bundles',
  noBundlesText: 'There are no bundles for this brand.',
  perYear: '/year',
  onlineLabel: 'online',
  bundleOn: 'Bundle activated',
  bundleOff: 'Bundle deactivated',
  noProducts: 'No products in this category',
  noProductsText: 'Create a custom service or add a new one.',
  newService: 'New service',
  colProduct: 'Product',
  colCycle: 'Cycle',
  colPrice: 'Price',
  colCostProvider: 'Cost · provider',
  colSale: 'Sales',
  custom: 'Custom',
  saleOnline: 'Online',
  saleQuote: 'Quote only',
  shortcodeOf: 'Shortcode for {{name}}',
  'cy_Único': 'One-time',
  cy_Mensual: 'Monthly',
  cy_Anual: 'Annual',
  'cy_Por hora': 'Hourly',
  'cy_Por consumo': 'Usage-based',
}, true, true);

export interface CatHandlers {
  edit: (kind: 'hp' | 'vp' | 'bd' | 'gp', id: string, cat?: string) => void;
  preview: (id: string) => void;
  shortcode: (id: string) => void;
  wizard: (cat: string) => void;
  askPrice: AskPrice;
}

export const hostingRows = (brand: BrandFilter, cat: 'hosting' | 'reseller'): HostingPlan[] => HPLANS.filter((p) => (brand === 'all' || p.brand === brand) && (p.cat || 'hosting') === cat);
export const bundleRows = (brand: BrandFilter) => BUNDLES.filter((b) => brand === 'all' || b.brand === brand);

const onEnterBlur = (e: KeyboardEvent<HTMLInputElement>) => {
  if (e.key === 'Enter') e.currentTarget.blur();
};

/* =================== Hosting y reseller =================== */
export function HostingTable({ brand, cat, h }: { brand: BrandFilter; cat: 'hosting' | 'reseller'; h: CatHandlers }) {
  const { toast, refresh, dialogs } = useApp();
  const { t } = useTranslation(NS);
  const hp = hostingRows(brand, cat);
  if (!hp.length) return <EmptyState title={t('noPackages')} text={t('noPackagesText')} />;

  const move = (p: HostingPlan, d: number) => {
    const i = HPLANS.indexOf(p);
    let j = i + d;
    while (j >= 0 && j < HPLANS.length && (HPLANS[j].brand !== p.brand || (HPLANS[j].cat || 'hosting') !== (p.cat || 'hosting'))) j += d;
    if (j < 0 || j >= HPLANS.length) return;
    [HPLANS[i], HPLANS[j]] = [HPLANS[j], HPLANS[i]];
    refresh();
    window.setTimeout(() => {
      const b = document.querySelector<HTMLButtonElement>(`[data-mv="${p.id}:${d}"]`);
      (b && !b.disabled ? b : document.querySelector<HTMLButtonElement>(`[data-ed="${p.id}"]`))?.focus();
    }, 0);
  };
  const dup = (p: HostingPlan) => {
    const i = HPLANS.indexOf(p);
    const c: HostingPlan = { ...p, p: { PEN: { ...p.p.PEN }, USD: { ...p.p.USD } }, id: 'HP' + (100 + HPLANS.length), name: p.name + t('copySuffix'), whm: p.whm + '_copia', online: false, feat: false, active: false, clients: 0 };
    HPLANS.splice(i + 1, 0, c);
    toast(t('dupTitle'), t('dupText', { name: c.name }));
    refresh();
  };
  const active = (p: HostingPlan) => {
    if (p.active && p.clients > 0)
      dialogs.confirm({
        title: t('deactivateTitle'),
        body: (
          <p style={{ margin: 0 }}>
            {t('deactivateHas', { name: p.name })} <b>{t('activeClients', { n: p.clients })}</b>{t('deactivateRest')}
          </p>
        ),
        okLabel: t('deactivate'),
        danger: true,
        onOk: () => {
          p.active = false;
          p.online = false;
          toast(t('pkgDeactivated'), p.name, 'warn');
          refresh();
        },
      });
    else {
      p.active = !p.active;
      if (!p.active) p.online = false;
      toast(p.active ? t('pkgActivated') : t('pkgDeactivated'), p.name, p.active ? 'ok' : 'warn');
      refresh();
    }
  };
  const online = (p: HostingPlan) => {
    if (!p.active) {
      toast(t('pkgInactive'), t('pkgInactiveText'), 'warn');
      return;
    }
    p.online = !p.online;
    toast(p.online ? t('onlineOn') : t('onlineOff'), `${p.name} · ${BR[p.brand].n}`, 'info');
    refresh();
  };

  return (
    <div className="tw">
      <table className="t">
        <thead>
          <tr>
            <th>{t('colOrder')}</th>
            <th>{t('colPackage')}</th>
            <th>{t('colResources')}</th>
            <th>{t('colWhm')}</th>
            <th className="r">{t('colMonthly')}</th>
            <th className="r">{t('colAnnual')}</th>
            <th className="r">{t('colClients')}</th>
            <th>{t('colOnlineSale')}</th>
            <th className="r">{t('colActions')}</th>
          </tr>
        </thead>
        <tbody>
          {hp.map((p, k) => (
            <tr key={p.id} className={p.active ? '' : 'done'}>
              <td className="nw">
                <button type="button" className="btn sm icon" data-mv={`${p.id}:-1`} aria-label={t('moveUp', { name: p.name })} disabled={k === 0 || hp[k - 1].brand !== p.brand} onClick={() => move(p, -1)}>
                  <Icon name="cd" size="sm" style={{ transform: 'rotate(180deg)' }} />
                </button>{' '}
                <button type="button" className="btn sm icon" data-mv={`${p.id}:1`} aria-label={t('moveDown', { name: p.name })} disabled={k === hp.length - 1 || hp[k + 1].brand !== p.brand} onClick={() => move(p, 1)}>
                  <Icon name="cd" size="sm" />
                </button>
              </td>
              <td style={{ minWidth: 160 }}>
                <b>{p.name}</b>{' '}
                {p.feat ? (
                  <span className="chip warn" title={t('featured')}>
                    <Icon name="bolt" />
                    {t('featured')}
                  </span>
                ) : null}
                {p.active ? null : (
                  <>
                    {' '}
                    <Chip>{t('inactive')}</Chip>
                  </>
                )}
                <div className="sub">
                  <BrandTag brand={p.brand} />
                </div>
              </td>
              <td className="sub" style={{ minWidth: 170 }}>
                {p.disk} GB · {p.bw ? p.bw + ' GB' : t('unlimitedBw')}
                <br />
                {p.mails} {t('mails')} · {p.dbs} {t('dbs')} · {p.sites} {p.sites === 1 ? t('site') : t('sites')}
              </td>
              <td className="nw">
                <span className="mono">{p.whm}</span>
                <div className="sub mono">{p.node}</div>
              </td>
              <td className="r">
                {moneyRaw(p.p.PEN.m, 'PEN')}
                <div className="sub">{moneyRaw(p.p.USD.m, 'USD')}</div>
              </td>
              <td className="r">
                {moneyRaw(p.p.PEN.a, 'PEN')}
                <div className="sub">{moneyRaw(p.p.USD.a, 'USD')}</div>
              </td>
              <td className="r num">{p.clients}</td>
              <td>
                <Switch checked={p.online} onChange={() => online(p)} label={t('onlineOf', { name: p.name })} />
              </td>
              <td>
                <div className="acts">
                  <button type="button" className="btn sm" data-ed={p.id} onClick={() => h.edit('hp', p.id, cat)}>
                    <Icon name="edit" size="sm" />
                    {t('edit')}
                  </button>
                  <button type="button" className="btn sm icon" aria-label={t('previewOf', { name: p.name })} title={t('previewWeb')} onClick={() => h.preview(p.id)}>
                    <Icon name="eye" size="sm" />
                  </button>
                  <button type="button" className="btn sm icon" aria-label={t('duplicateOf', { name: p.name })} title={t('duplicate')} onClick={() => dup(p)}>
                    <Icon name="layers" size="sm" />
                  </button>
                  <button type="button" className="btn sm icon" aria-label={t(p.active ? 'deactivateOf' : 'activateOf', { name: p.name })} title={p.active ? t('deactivate') : t('activate')} onClick={() => active(p)}>
                    <Icon name={p.active ? 'pause' : 'check'} size="sm" />
                  </button>
                </div>
              </td>
            </tr>
          ))}
        </tbody>
      </table>
    </div>
  );
}

/* =================== VPS =================== */
export function VpsTable({ h }: { h: CatHandlers }) {
  const { t } = useTranslation(NS);
  const { toast, refresh } = useApp();
  const [ad, setAd] = useState<Record<number, string>>({});
  const min = catCfg.minMg;
  return (
    <>
      <div className="tw">
        <table className="t">
          <thead>
            <tr>
              <th>{t('colPlan')}</th>
              <th>{t('colResources')}</th>
              <th>{t('colOs')}</th>
              <th>{t('colSource')}</th>
              <th className="r">{t('colCost')}</th>
              <th className="r">{t('colMonthly')}</th>
              <th className="r">{t('colQuarterly')}</th>
              <th className="r">{t('colAnnual')}</th>
              <th>{t('colMargin')}</th>
              <th>{t('colOnline')}</th>
              <th className="r">{t('colActions')}</th>
            </tr>
          </thead>
          <tbody>
            {VPLANS.map((v) => (
              <tr key={v.id} className={v.active ? '' : 'done'}>
                <td>
                  <b>{v.name}</b>
                  <div className="sub">
                    {v.managed ? t('managed') : t('selfManaged')} · {t('nClients', { n: v.clients })}
                  </div>
                </td>
                <td className="sub nw">
                  {v.cpu} vCPU · {v.ram} GB RAM
                  <br />
                  {v.disk} GB · {v.tr} TB
                </td>
                <td className="sub" style={{ minWidth: 120 }}>
                  {v.os}
                </td>
                <td className="nw">
                  {v.src}
                  <div className="sub">{v.srcPlan}</div>
                </td>
                <td className="r">{moneyRaw(v.cost, 'USD')}</td>
                <td className="r">
                  {moneyRaw(v.p.m, 'PEN')}
                  <div className="sub">{moneyRaw(v.p.m / TC, 'USD')}</div>
                </td>
                <td className="r">{moneyRaw(v.p.t, 'PEN')}</td>
                <td className="r">{moneyRaw(v.p.a, 'PEN')}</td>
                <td>
                  <MgChip m={mgPct(v.p.m / TC, v.cost)} min={min} />
                </td>
                <td>
                  <Switch
                    checked={v.online}
                    label={t('onlineOf', { name: v.name })}
                    onChange={() => {
                      v.online = !v.online;
                      toast(v.online ? t('onlineOn') : t('onlineOff'), v.name, 'info');
                      refresh();
                    }}
                  />
                </td>
                <td className="r">
                  <button type="button" className="btn sm" onClick={() => h.edit('vp', v.id)}>
                    <Icon name="edit" size="sm" />
                    {t('edit')}
                  </button>
                </td>
              </tr>
            ))}
          </tbody>
        </table>
      </div>
      <div className="card-h" style={{ borderTop: '1px solid var(--border)' }}>
        <h2 className="sec">{t('addons')}</h2>
        <span className="sub">{t('addonsSub')}</span>
      </div>
      <div className="tw">
        <table className="t">
          <thead>
            <tr>
              <th>{t('colAddon')}</th>
              <th className="r">{t('colCost')}</th>
              <th className="r">{t('colPricePen')}</th>
              <th>{t('colMargin')}</th>
            </tr>
          </thead>
          <tbody>
            {ADDONS.map((a, k) => {
              const raw = ad[k] ?? String(a.p);
              const p = parseFloat(raw) || 0;
              return (
                <tr key={a.n}>
                  <td>
                    <b>{a.n}</b>
                  </td>
                  <td className="r">{moneyRaw(a.cost, 'USD')}</td>
                  <td className="r">
                    <input
                      className="input r"
                      style={{ width: 110, textAlign: 'right' }}
                      type="number"
                      min={0}
                      step="0.5"
                      value={raw}
                      aria-label={t('priceOf', { name: a.n })}
                      onChange={(e) => setAd({ ...ad, [k]: e.target.value })}
                      onKeyDown={onEnterBlur}
                      onBlur={() => {
                        if (ad[k] == null) return;
                        const nv = parseFloat(ad[k]) || 0;
                        setAd((x) => {
                          const n = { ...x };
                          delete n[k];
                          return n;
                        });
                        if (nv === a.p) return;
                        a.p = nv;
                        toast(t('addonUpdated'), `${a.n} · ${moneyRaw(nv, 'PEN')}${t('perMonth')}`, 'info');
                        refresh();
                      }}
                    />
                  </td>
                  <td>
                    <MgChip m={mgPct(p / TC, a.cost)} min={min} />
                  </td>
                </tr>
              );
            })}
          </tbody>
        </table>
      </div>
    </>
  );
}

/* =================== Dominios =================== */
type TldF = 'cR' | 'cRn' | 'cT' | 'pPEN' | 'pUSD';
export function TldTable({ h }: { h: CatHandlers }) {
  const { t: tr } = useTranslation(NS);
  const { toast, refresh } = useApp();
  const [dr, setDr] = useState<Record<string, string>>({});
  const [minRaw, setMinRaw] = useState<string | null>(null);
  const min = catCfg.minMg;
  const key = (t: TldPrice, f: TldF) => `${t.tld}|${f}`;
  const val = (t: TldPrice, f: TldF) => dr[key(t, f)] ?? String(t[f]);
  const draftOf = (t: TldPrice): TldPrice => ({ ...t, cRn: parseFloat(val(t, 'cRn')) || 0, pPEN: parseFloat(val(t, 'pPEN')) || 0, pUSD: parseFloat(val(t, 'pUSD')) || 0 });
  const drop = (k: string) =>
    setDr((x) => {
      const n = { ...x };
      delete n[k];
      return n;
    });

  const commitField = (t: TldPrice, f: TldF) => {
    const k = key(t, f);
    if (dr[k] == null) return;
    const nv = parseFloat(dr[k]);
    if (!(nv >= 0)) {
      drop(k);
      toast(tr('invalidValue'), tr('invalidNumber'), 'err');
      return;
    }
    const old = t[f];
    if (nv === old) {
      drop(k);
      return;
    }
    const n = tldClients(t.tld);
    const commit = (d?: Date) => {
      t[f] = nv;
      drop(k);
      const m = tldMg(t);
      toast(f.startsWith('p') ? tr('priceUpdated') : tr('costUpdated'), `${tr('tldMargin', { tld: t.tld, m: NF2.format(m) })}${m < catCfg.minMg ? tr('belowMin') : ''}${d ? tr('since', { date: fD(d) }) : ''}`, m < catCfg.minMg ? 'warn' : 'ok');
      refresh();
    };
    if (f.startsWith('p') && n > 0) h.askPrice({ name: tr('domainsName', { tld: t.tld }), n, onOk: commit, onCancel: () => drop(k) });
    else commit();
  };
  const ni = (t: TldPrice, f: TldF) => (
    <input
      className="input"
      style={{ width: 88, textAlign: 'right' }}
      type="number"
      min={0}
      step="0.01"
      value={val(t, f)}
      aria-label={`${tr(`tld_${f}`)} ${t.tld}`}
      onChange={(e) => setDr({ ...dr, [key(t, f)]: e.target.value })}
      onKeyDown={onEnterBlur}
      onBlur={() => commitField(t, f)}
    />
  );

  return (
    <>
      <div className="toolbar">
        <label className="field" style={{ flexDirection: 'row', display: 'flex', alignItems: 'center', gap: 8 }}>
          {tr('minMargin')}{' '}
          <input
            className="input"
            style={{ width: 80 }}
            type="number"
            min={0}
            max={90}
            value={minRaw ?? String(min)}
            aria-label={tr('minMarginAria')}
            onChange={(e) => setMinRaw(e.target.value)}
            onKeyDown={onEnterBlur}
            onBlur={() => {
              if (minRaw == null) return;
              catCfg.minMg = Math.max(0, Math.min(90, +minRaw || 0));
              setMinRaw(null);
              refresh();
            }}
          />{' '}
          %
        </label>
        <span className="count">{tr('belowCount', { n: TLDS.filter((t) => tldMg(t) < min).length })}</span>
      </div>
      <div className="tw">
        <table className="t">
          <thead>
            <tr>
              <th>{tr('colExtension')}</th>
              <th>{tr('colRegistrar')}</th>
              <th className="r">{tr('tld_cR')}</th>
              <th className="r">{tr('tld_cRn')}</th>
              <th className="r">{tr('tld_cT')}</th>
              <th className="r">{tr('tld_pPEN')}</th>
              <th className="r">{tr('tld_pUSD')}</th>
              <th>{tr('colMargin')}</th>
              <th className="r">{tr('colDomains')}</th>
              <th>{tr('colOnline')}</th>
            </tr>
          </thead>
          <tbody>
            {TLDS.map((t) => (
              <tr key={t.tld}>
                <td className="mono strong">{t.tld}</td>
                <td>
                  <select
                    className="select"
                    aria-label={tr('registrarOf', { tld: t.tld })}
                    style={{ width: 140 }}
                    value={t.reg}
                    onChange={(e) => {
                      t.reg = e.target.value;
                      toast(tr('registrarUpdated'), `${t.tld} → ${t.reg}`, 'info');
                      refresh();
                    }}
                  >
                    {['PoloDomains', 'Namecheap', 'NameSilo'].map((x) => (
                      <option key={x}>{x}</option>
                    ))}
                  </select>
                </td>
                <td className="r">{ni(t, 'cR')}</td>
                <td className="r">{ni(t, 'cRn')}</td>
                <td className="r">{ni(t, 'cT')}</td>
                <td className="r">{ni(t, 'pPEN')}</td>
                <td className="r">{ni(t, 'pUSD')}</td>
                <td className="nw">
                  <MgChip m={tldMg(draftOf(t))} min={min} />
                </td>
                <td className="r num">{tldClients(t.tld)}</td>
                <td>
                  <Switch
                    checked={t.online}
                    label={tr('onlineOf', { name: t.tld })}
                    onChange={() => {
                      t.online = !t.online;
                      toast(t.online ? tr('onlineOn') : tr('onlineOff'), t.tld, 'info');
                      refresh();
                    }}
                  />
                </td>
              </tr>
            ))}
          </tbody>
        </table>
      </div>
    </>
  );
}

/* =================== Combos =================== */
export function Combos({ brand, h }: { brand: BrandFilter; h: CatHandlers }) {
  const { toast, refresh } = useApp();
  const { t } = useTranslation(NS);
  const bd = bundleRows(brand);
  if (!bd.length) return <EmptyState title={t('noBundles')} text={t('noBundlesText')} />;
  return (
    <div className="card-b" style={{ paddingTop: 16 }}>
      <div className="grid g-3">
        {bd.map((b) => {
          const d = Math.round((1 - b.price / b.list) * 100);
          return (
            <article key={b.id} className={`card provcard${b.active ? '' : ' done'}`} style={b.active ? undefined : { opacity: 0.6 }}>
              <div className="h">
                <span className="ico">
                  <Icon name="box" size="sm" />
                </span>
                <b>{b.name}</b>
                <Chip kind="ok">-{d} %</Chip>
              </div>
              <BrandTag brand={b.brand} />
              <ul>
                {b.items.map((i) => (
                  <li key={i}>
                    <span>
                      <Icon name="check" size="sm" /> {i}
                    </span>
                    <span />
                  </li>
                ))}
              </ul>
              <div style={{ display: 'flex', justifyContent: 'space-between', alignItems: 'baseline', gap: 8, flexWrap: 'wrap' }}>
                <span>
                  <s className="sub" style={{ color: 'var(--muted)' }}>
                    {moneyRaw(b.list, 'PEN')}
                  </s>{' '}
                  <b style={{ fontFamily: 'var(--f-head)', fontSize: 18 }} className="num">
                    {moneyRaw(b.price, 'PEN')}
                  </b>{' '}
                  <small style={{ color: 'var(--muted)' }}>{t('perYear')}</small>
                </span>
                <span className="sub" style={{ color: 'var(--muted)', fontSize: 12 }}>
                  {t('nClients', { n: b.clients })}
                </span>
              </div>
              <div style={{ display: 'flex', gap: 8, flexWrap: 'wrap', alignItems: 'center' }}>
                <Switch
                  checked={b.online}
                  label={t('onlineOf', { name: b.name })}
                  onChange={() => {
                    b.online = !b.online;
                    toast(b.online ? t('onlineOn') : t('onlineOff'), b.name, 'info');
                    refresh();
                  }}
                />
                <span className="sub" style={{ fontSize: 12, color: 'var(--muted)' }}>
                  {t('onlineLabel')}
                </span>
                <span style={{ flex: 1 }} />
                <button type="button" className="btn sm" onClick={() => h.edit('bd', b.id)}>
                  <Icon name="edit" size="sm" />
                  {t('edit')}
                </button>
                <button
                  type="button"
                  className="btn sm"
                  onClick={() => {
                    b.active = !b.active;
                    if (!b.active) b.online = false;
                    toast(b.active ? t('bundleOn') : t('bundleOff'), b.name, b.active ? 'ok' : 'warn');
                    refresh();
                  }}
                >
                  {b.active ? t('deactivate') : t('activate')}
                </button>
              </div>
            </article>
          );
        })}
      </div>
    </div>
  );
}

/* =================== Productos genéricos =================== */
export function GenTable({ cat, h }: { cat: string; h: CatHandlers }) {
  const { toast, refresh } = useApp();
  const { t } = useTranslation(NS);
  const rows = GENPROD.filter((g) => g.cat === cat);
  if (!rows.length)
    return (
      <EmptyState
        title={t('noProducts')}
        text={t('noProductsText')}
        action={
          <button type="button" className="btn sm" onClick={() => h.wizard(cat)}>
            <Icon name="plus" size="sm" />
            {t('newService')}
          </button>
        }
      />
    );
  const online = (g: GenProduct) => {
    g.online = !g.online;
    toast(g.online ? t('onlineOn') : t('onlineOff'), g.name, 'info');
    refresh();
  };
  return (
    <div className="tw">
      <table className="t">
        <thead>
          <tr>
            <th>{t('colProduct')}</th>
            <th>{t('colCycle')}</th>
            <th className="r">{t('colPrice')}</th>
            <th>{t('colCostProvider')}</th>
            <th>{t('colMargin')}</th>
            <th>{t('colSale')}</th>
            <th className="r">{t('colClients')}</th>
            <th>{t('colOnline')}</th>
            <th className="r">{t('colActions')}</th>
          </tr>
        </thead>
        <tbody>
          {rows.map((g) => {
            const costPEN = g.cost * TC;
            const m = g.cost ? mgPct(g.price, costPEN) : null;
            return (
              <tr key={g.id} className={g.active ? '' : 'done'}>
                <td style={{ minWidth: 220 }}>
                  <b>{g.name}</b>
                  {g.custom ? (
                    <>
                      {' '}
                      <Chip kind="info">{t('custom')}</Chip>
                    </>
                  ) : null}
                  <div className="sub">{g.sub}</div>
                </td>
                <td className="nw">{t(`cy_${g.cy}`, { defaultValue: g.cy })}</td>
                <td className="r">{moneyRaw(g.price, g.cur)}</td>
                <td className="nw">
                  {g.cost ? moneyRaw(g.cost, 'USD') : '—'}
                  <div className="sub">{g.prov || '—'}</div>
                </td>
                <td>{m == null ? <span className="sub">—</span> : <MgChip m={m} min={catCfg.minMg} />}</td>
                <td>
                  <Chip kind={g.sale === 'online' ? 'ok' : 'outline'}>{g.sale === 'online' ? t('saleOnline') : t('saleQuote')}</Chip>
                </td>
                <td className="r num">{g.clients}</td>
                <td>{g.sale === 'online' ? <Switch checked={g.online} onChange={() => online(g)} label={t('onlineOf', { name: g.name })} /> : <span className="sub">—</span>}</td>
                <td>
                  <div className="acts">
                    <button type="button" className="btn sm" onClick={() => h.edit('gp', g.id, cat)}>
                      <Icon name="edit" size="sm" />
                      {t('edit')}
                    </button>
                    <button type="button" className="btn sm icon" aria-label={t('shortcodeOf', { name: g.name })} title="Shortcode" onClick={() => h.shortcode(g.id)}>
                      <Icon name="code" size="sm" />
                    </button>
                  </div>
                </td>
              </tr>
            );
          })}
        </tbody>
      </table>
    </div>
  );
}
