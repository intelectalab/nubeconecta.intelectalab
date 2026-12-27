/**
 * Vistas previas de la web pública: shortcodes (scPreview), formularios
 * (formPreview) y contacto (contactPreview). Prototipo l.2434-2468 y l.3256-3280.
 */
import type { ReactNode } from 'react';
import { useTranslation } from 'react-i18next';
import i18n from '../../../i18n';
import { useApp } from '../../../app/context';
import { useViewState } from '../../../app/storage';
import {
  ADDONS, BR, BUNDLES, CONTACT, FORMS, HPLANS, LEGAL, NF0, NF2, PROMOS, TC, TLDS, TODAY, VPLANS, WPS,
  diffD, fD, fromIso, moneyRaw, mwBtnCls, mwVars, norm, type BrandId, type WebForm,
} from '../../../data';
import { GENPROD } from '../comercial/catalogData';
import { MwBar, MwPlanCard } from './shared';
import { prodById, scValues, srvList, type Prod, type ScVals } from './wpData';

const NS = 'web-config-previews';
i18n.addResourceBundle('es', NS, {
  attachFile: 'Adjuntar archivo',
  notRobot: 'No soy un robot',
  send: 'Enviar',
  phones: 'Teléfonos',
  write: 'Escribir',
  email: 'Correo',
  addressHours: 'Dirección y horario',
  productNotFound: 'Producto no encontrado.',
  perMonth: '/mes',
  perYear: '/año',
  requestQuote: 'Solicitar cotización',
  order: 'Contratar',
  addedToCart: 'Agregado al carrito (vista previa)',
  cartDetail: '{{id}} · {{n}} complementos · {{os}}',
  minCpu: 'CPU mín.',
  minRam: 'RAM mín.',
  any: 'Cualquiera',
  location: 'Ubicación',
  allLocations: 'Todas',
  server: 'Servidor',
  disk: 'Disco',
  price: 'Precio',
  configure: 'Configurar',
  noServers: 'Ningún servidor cumple los filtros.',
  configureName: 'Configurar {{name}}',
  os: 'Sistema operativo',
  winLicense: 'Windows Server 2022 (+ licencia)',
  totalYearly: 'Total anual',
  totalMonthly: 'Total mensual',
  addToCart: 'Agregar al carrito',
  noProducts: 'No hay productos publicados en esta categoría para la marca.',
  space: 'Espacio',
  transfer: 'Transferencia',
  unlimited: 'Ilimitada',
  mails: 'Correos',
  noComparable: 'Elija una categoría con recursos comparables (hosting, reseller o VPS).',
  extension: 'Extensión',
  registration: 'Registro',
  renewal: 'Renovación',
  sampleDomain: 'tuempresa',
  legalMeta: 'Versión {{v}} · vigente desde {{date}}',
  olderVersions: 'ver versiones anteriores',
  legalSample: '1. Alcance… 2. Obligaciones… 3. Pagos…',
  complaintsBook: 'Libro de Reclamaciones',
  virtualSheet: 'Hoja virtual N.°',
  fullName: 'Nombre completo',
  idDoc: 'DNI / CE',
  claimType: 'Reclamo ○ Queja ○',
  detail: 'Detalle',
  sendSheet: 'Enviar hoja',
  howManySites: '¿Cuántos sitios web necesitas?',
  oneSite: '1 sitio',
  twoToFive: '2 a 5',
  moreThanFive: 'Más de 5',
  stHosting: 'Hosting compartido',
  stMail: 'Correo',
  stVps: 'VPS',
  stPanel: 'Panel y portal',
  stDns: 'DNS',
  operational: 'Operativo',
  degraded: 'Degradado',
  uptimeDays: '% en {{n}} días',
  countdown: '{{d}} días · 14 h · 32 min',
  viewOffer: 'Ver oferta',
  soles: 'S/ Soles',
  dollars: 'US$ Dólares',
});
i18n.addResourceBundle('en', NS, {
  attachFile: 'Attach file',
  notRobot: 'I\'m not a robot',
  send: 'Send',
  phones: 'Phones',
  write: 'Message us',
  email: 'Email',
  addressHours: 'Address and opening hours',
  productNotFound: 'Product not found.',
  perMonth: '/mo',
  perYear: '/yr',
  requestQuote: 'Request a quote',
  order: 'Order now',
  addedToCart: 'Added to cart (preview)',
  cartDetail: '{{id}} · {{n}} add-ons · {{os}}',
  minCpu: 'Min. CPU',
  minRam: 'Min. RAM',
  any: 'Any',
  location: 'Location',
  allLocations: 'All',
  server: 'Server',
  disk: 'Disk',
  price: 'Price',
  configure: 'Configure',
  noServers: 'No servers match the filters.',
  configureName: 'Configure {{name}}',
  os: 'Operating system',
  winLicense: 'Windows Server 2022 (+ license)',
  totalYearly: 'Yearly total',
  totalMonthly: 'Monthly total',
  addToCart: 'Add to cart',
  noProducts: 'There are no published products in this category for the brand.',
  space: 'Storage',
  transfer: 'Bandwidth',
  unlimited: 'Unlimited',
  mails: 'Email accounts',
  noComparable: 'Choose a category with comparable resources (hosting, reseller or VPS).',
  extension: 'Extension',
  registration: 'Registration',
  renewal: 'Renewal',
  sampleDomain: 'yourcompany',
  legalMeta: 'Version {{v}} · effective from {{date}}',
  olderVersions: 'see previous versions',
  legalSample: '1. Scope… 2. Obligations… 3. Payments…',
  complaintsBook: 'Complaints Book',
  virtualSheet: 'Online form No.',
  fullName: 'Full name',
  idDoc: 'National ID / Foreign ID',
  claimType: 'Claim ○ Complaint ○',
  detail: 'Details',
  sendSheet: 'Submit form',
  howManySites: 'How many websites do you need?',
  oneSite: '1 site',
  twoToFive: '2 to 5',
  moreThanFive: 'More than 5',
  stHosting: 'Shared hosting',
  stMail: 'Email',
  stVps: 'VPS',
  stPanel: 'Panel and portal',
  stDns: 'DNS',
  operational: 'Operational',
  degraded: 'Degraded',
  uptimeDays: '% over {{n}} days',
  countdown: '{{d}} days · 14 h · 32 min',
  viewOffer: 'View offer',
  soles: 'S/ Soles (PEN)',
  dollars: 'US$ Dollars',
});

const s = (v: unknown): string => (v == null ? '' : String(v));

/* ---------- Formulario ---------- */
export function FormPreview({ f, brand = 'nc' }: { f: WebForm; brand?: BrandId }) {
  const { t } = useTranslation(NS);
  const B = mwBtnCls(brand);
  return (
    <>
      <h3 className="mw-h">{f.n}</h3>
      <div className="mw-form">
        {f.fields.map((x, k) =>
          x.t === 'Casillas' ? (
            <div className="mw-cats" key={k}>
              {(x.opts || '')
                .split(',')
                .filter(Boolean)
                .map((o) => (
                  <span key={o}>☐ {o.trim()}</span>
                ))}
            </div>
          ) : (
            <span key={k} className={`mw-in${/mensaje|descrip/.test(x.l.toLowerCase()) ? ' tall' : ''}`}>
              {x.l}
              {x.req ? ' *' : ''}
              {x.t === 'Lista' ? ' ▾' : x.t === 'Archivo' ? ` · ${t('attachFile')}` : ''}
            </span>
          ),
        )}
        {f.consent ? <small className="mw-mut">☐ {f.consentTxt}</small> : null}
        {f.captcha ? <span className="mw-captcha">☐ {t('notRobot')}</span> : null}
        <span className={B}>{t('send')}</span>
      </div>
    </>
  );
}

/* ---------- Contacto ---------- */
export function ContactPreview({ brand, show = 'todo' }: { brand: BrandId; show?: string }) {
  const { t } = useTranslation(NS);
  const c = CONTACT[brand];
  const m = show || 'todo';
  return (
    <div className="mw-contact">
      {m === 'todo' || m === 'telefonos' ? (
        <div>
          <small className="mw-mut">{t('phones')}</small>
          <b>{c.tel}</b>
          {c.tel2 ? <span>{c.tel2}</span> : null}
        </div>
      ) : null}
      {m === 'todo' || m === 'whatsapp' ? (
        <div>
          <small className="mw-mut">WhatsApp</small>
          <b>{c.wa}</b>
          <span className={`${mwBtnCls(brand)} sm`}>{t('write')}</span>
        </div>
      ) : null}
      {m === 'todo' ? (
        <div>
          <small className="mw-mut">{t('email')}</small>
          <b>{c.mail}</b>
          <span>{c.mail2}</span>
        </div>
      ) : null}
      {m === 'todo' || m === 'direccion' ? (
        <div>
          <small className="mw-mut">{t('addressHours')}</small>
          <b>{c.dir}</b>
          <span>{c.hor}</span>
        </div>
      ) : null}
    </div>
  );
}

/** Envoltorio .mw con las variables de la marca. */
export function MwFrame({ brand, bar, children }: { brand: BrandId; bar?: string; children: ReactNode }) {
  return (
    <div className="mw" style={mwVars(brand)}>
      {bar ? <MwBar>{bar}</MwBar> : null}
      <div className="mw-sec">{children}</div>
    </div>
  );
}

/* ---------- Shortcodes ---------- */
const fmtCur = (pen: number, usd: number, mon: string) => (mon === 'USD' ? moneyRaw(usd, 'USD') : moneyRaw(pen, 'PEN'));
const scMoney = (pen: number, mon: string) => (mon === 'USD' ? moneyRaw(pen / TC, 'USD') : moneyRaw(pen, 'PEN'));

function ProdCard({ pr, v, b }: { pr: Prod | null; v: ScVals; b: BrandId }) {
  const { t } = useTranslation(NS);
  if (!pr) return <p className="mw-mut">{t('productNotFound')}</p>;
  const an = v.ciclo === 'anual';
  if (pr.kind === 'hp') {
    const x = pr.x;
    return <MwPlanCard brand={b} p={{ ...x, p: { PEN: { m: an ? x.p.PEN.a : x.p.PEN.m, a: x.p.PEN.a } } }} per={an ? t('perYear') : t('perMonth')} />;
  }
  const name = pr.x.name;
  const price = pr.kind === 'vp' ? pr.x.p.m : pr.x.price;
  const sub = pr.kind === 'vp' ? `${pr.x.cpu} vCPU · ${pr.x.ram} GB RAM · ${pr.x.disk} GB` : pr.x.sub;
  const cot = pr.kind === 'gp' && pr.x.sale === 'cotizacion';
  return (
    <div className="mw-plan">
      <b className="mw-h">{name}</b>
      <div className="mw-price">
        <span>S/</span>
        {NF2.format(price)}
        <small>{pr.kind === 'gp' ? ' · ' + pr.x.cy.toLowerCase() : t('perMonth')}</small>
      </div>
      <small className="mw-mut">{sub}</small>
      <span className={mwBtnCls(b)}>{cot ? t('requestQuote') : t('order')}</span>
    </div>
  );
}

function listFor(t: string, b: BrandId): Prod[] {
  if (t === 'hosting' || t === 'reseller') return HPLANS.filter((p) => (p.cat || 'hosting') === t && p.active && p.online && p.brand === b).map((x) => ({ kind: 'hp' as const, x }));
  if (t === 'vps') return VPLANS.filter((x) => x.active && x.online).map((x) => ({ kind: 'vp' as const, x }));
  return GENPROD.filter((g) => g.cat === t && g.active).map((x) => ({ kind: 'gp' as const, x }));
}
function pickList(t: string, ids: string, b: BrandId): Prod[] {
  if (ids && ids.trim()) return ids.split(',').map((x) => prodById(x.trim())).filter((x): x is Prod => !!x);
  return listFor(t, b);
}


interface SrvState {
  cpu: number;
  ram: number;
  loc: string;
  cfg: string | null;
  add: number[];
  os: string;
}
function Servers({ v, b }: { v: ScVals; b: BrandId }) {
  const { t } = useTranslation(NS);
  const { toast } = useApp();
  const [F, setF] = useViewState<SrvState>('wp.srv', { cpu: 0, ram: 0, loc: '', cfg: null, add: [], os: 'Ubuntu 24.04' });
  const all = srvList(s(v.tipo), s(v.ids));
  const locs = [...new Set(all.map((x) => x.loc))];
  const l = v.filtros ? all.filter((x) => x.cpu >= F.cpu && x.ram >= F.ram && (!F.loc || x.loc === F.loc)) : all;
  const an = v.ciclo === 'anual';
  const base = (x: { pm: number; pa?: number }) => (an ? x.pa || x.pm * 12 * 0.9 : x.pm);
  const addP = (p: number) => (an ? p * 12 : p);
  const cfg = v.configurador && F.cfg ? l.find((x) => x.id === F.cfg) : undefined;
  const mon = s(v.moneda);
  const cart = (id: string) => toast(t('addedToCart'), t('cartDetail', { id, n: F.add.length, os: F.os }));
  return (
    <>
      {v.filtros ? (
        <div className="srv-f">
          <label>
            {t('minCpu')}
            <select className="select" value={F.cpu} onChange={(e) => setF({ ...F, cpu: +e.target.value })}>
              {[0, 2, 4, 8].map((n) => (
                <option key={n} value={n}>
                  {n ? n + ' vCPU' : t('any')}
                </option>
              ))}
            </select>
          </label>
          <label>
            {t('minRam')}
            <select className="select" value={F.ram} onChange={(e) => setF({ ...F, ram: +e.target.value })}>
              {[0, 4, 8, 16, 32].map((n) => (
                <option key={n} value={n}>
                  {n ? n + ' GB' : t('any')}
                </option>
              ))}
            </select>
          </label>
          <label>
            {t('location')}
            <select className="select" value={F.loc} onChange={(e) => setF({ ...F, loc: e.target.value })}>
              <option value="">{t('allLocations')}</option>
              {locs.map((x) => (
                <option key={x}>{x}</option>
              ))}
            </select>
          </label>
        </div>
      ) : null}
      {l.length ? (
        <table className="mw-cmp srv-t">
          <thead>
            <tr>
              <th>{t('server')}</th>
              <th>CPU</th>
              <th>RAM</th>
              <th>{t('disk')}</th>
              <th>{t('location')}</th>
              <th>{t('price')}</th>
              <th />
            </tr>
          </thead>
          <tbody>
            {l.map((x) => (
              <tr key={x.id} className={cfg && cfg.id === x.id ? 'on' : undefined}>
                <td>
                  <b>{x.name}</b>
                </td>
                <td>{x.cpu} vCPU</td>
                <td>{x.ram} GB</td>
                <td>{x.dsk}</td>
                <td>{x.loc}</td>
                <td>
                  <b>{scMoney(base(x), mon)}</b>
                  {an ? t('perYear') : t('perMonth')}
                </td>
                <td>
                  {v.configurador ? (
                    <button type="button" className="mw-b o sm" aria-pressed={F.cfg === x.id} onClick={() => setF({ ...F, cfg: F.cfg === x.id ? null : x.id })}>
                      {t('configure')}
                    </button>
                  ) : (
                    <button type="button" className={`${mwBtnCls(b)} sm`} onClick={() => cart(x.id)}>
                      {t('order')}
                    </button>
                  )}
                </td>
              </tr>
            ))}
          </tbody>
        </table>
      ) : (
        <p className="mw-mut">{t('noServers')}</p>
      )}
      {cfg ? (
        <div className="srv-cfg">
          <h4 className="mw-h">{t('configureName', { name: cfg.name })}</h4>
          <label>
            {t('os')}
            <select className="select" value={F.os} onChange={(e) => setF({ ...F, os: e.target.value })}>
              {['Ubuntu 24.04', 'AlmaLinux 9', 'Debian 12', 'Windows Server 2022 (+ licencia)'].map((o) => (
                <option key={o} value={o}>{o.startsWith('Windows') ? t('winLicense') : o}</option>
              ))}
            </select>
          </label>
          <div className="srv-adds">
            {ADDONS.map((a, i) => (
              <label className="check" key={a.n}>
                <input type="checkbox" checked={F.add.includes(i)} onChange={(e) => setF({ ...F, add: e.target.checked ? [...F.add, i] : F.add.filter((y) => y !== i) })} />
                {a.n} <span className="mw-mut">+{scMoney(addP(a.p), mon)}</span>
              </label>
            ))}
          </div>
          <div className="srv-tot">
            <span>{an ? t('totalYearly') : t('totalMonthly')}</span>
            <b>{scMoney(base(cfg) + F.add.reduce((sum, i) => sum + addP(ADDONS[i].p), 0) + (F.os.startsWith('Windows') ? (an ? 210 * 12 : 210) : 0), mon)}</b>
          </div>
          <button type="button" className={mwBtnCls(b)} onClick={() => cart(cfg.id)}>
            {t('addToCart')}
          </button>
        </div>
      ) : null}
    </>
  );
}

export function ScPreview({ name, vals, brand }: { name: string; vals: ScVals; brand: BrandId }) {
  const { t } = useTranslation(NS);
  const v = scValues(name, vals);
  const b = brand;
  const B = mwBtnCls(b);
  let h: ReactNode = null;
  if (name === 'hub_servidores') h = <Servers v={v} b={b} />;
  else if (name === 'hub_planes') {
    const l = pickList(s(v.tipo), s(v.ids), b).filter((p) => v.destacados || !(p.kind === 'hp' && p.x.feat));
    h = l.length ? (
      <div className="mw-plans" style={{ gridTemplateColumns: `repeat(${Math.max(1, Math.min(4, +s(v.columnas) || 3))},minmax(0,1fr))` }}>
        {l.slice(0, 8).map((p) => (
          <ProdCard key={p.x.id} pr={p} v={v} b={b} />
        ))}
      </div>
    ) : (
      <p className="mw-mut">{t('noProducts')}</p>
    );
  } else if (name === 'hub_plan')
    h = (
      <div className="mw-plans" style={{ gridTemplateColumns: 'minmax(0,260px)' }}>
        <ProdCard pr={prodById(s(v.id))} v={v} b={b} />
      </div>
    );
  else if (name === 'hub_comparador') {
    const l = pickList(s(v.tipo), s(v.ids), b)
      .filter((p): p is Exclude<Prod, { kind: 'gp' }> => p.kind !== 'gp')
      .slice(0, 4);
    const rows: [string, (p: Exclude<Prod, { kind: 'gp' }>) => string][] = [
      [t('space'), (p) => p.x.disk + ' GB'],
      [t('transfer'), (p) => (p.kind === 'hp' ? (p.x.bw ? p.x.bw + ' GB' : t('unlimited')) : p.x.tr ? p.x.tr + ' TB' : t('unlimited'))],
      [t('mails'), (p) => (p.kind === 'hp' ? String(p.x.mails) : '—')],
      [t('price'), (p) => (p.kind === 'hp' ? fmtCur(p.x.p.PEN.m, p.x.p.USD.m, s(v.moneda)) : moneyRaw(p.x.p.m, 'PEN'))],
    ];
    h = l.length ? (
      <table className="mw-cmp">
        <thead>
          <tr>
            <th />
            {l.map((p) => (
              <th key={p.x.id}>{p.x.name}</th>
            ))}
          </tr>
        </thead>
        <tbody>
          {rows.map(([l2, f]) => (
            <tr key={l2}>
              <td>{l2}</td>
              {l.map((p) => (
                <td key={p.x.id}>{f(p)}</td>
              ))}
            </tr>
          ))}
        </tbody>
      </table>
    ) : (
      <p className="mw-mut">{t('noComparable')}</p>
    );
  } else if (name === 'hub_paquete') {
    const x = BUNDLES.find((y) => y.id === v.id) || BUNDLES[0];
    h = (
      <div className="mw-plan" style={{ maxWidth: 300 }}>
        <span className="mw-tag">-{Math.round((1 - x.price / x.list) * 100)} %</span>
        <b className="mw-h">{x.name}</b>
        <ul>
          {x.items.map((i) => (
            <li key={i}>{i}</li>
          ))}
        </ul>
        <div className="mw-price">
          <span>S/</span>
          {NF2.format(x.price)}
          <small>{t('perYear')}</small>
        </div>
        <s className="mw-mut">S/ {NF2.format(x.list)}</s>
        <span className={B}>{t('order')}</span>
      </div>
    );
  } else if (name === 'hub_dominios') {
    const ex = s(v.extensiones).split(',').map((x) => x.trim());
    const pr = (d: (typeof TLDS)[number]) => (v.moneda === 'USD' ? moneyRaw(d.pUSD, 'USD') : moneyRaw(d.pPEN, 'PEN'));
    h = (
      <table className="mw-cmp">
        <thead>
          <tr>
            <th>{t('extension')}</th>
            {v.mostrar !== 'renovacion' ? <th>{t('registration')}</th> : null}
            {v.mostrar !== 'registro' ? <th>{t('renewal')}</th> : null}
          </tr>
        </thead>
        <tbody>
          {TLDS.filter((d) => ex.includes(d.tld) && d.online).map((d) => (
            <tr key={d.tld}>
              <td>
                <b>{d.tld}</b>
              </td>
              {v.mostrar !== 'renovacion' ? <td>{pr(d)}</td> : null}
              {v.mostrar !== 'registro' ? <td>{pr(d)}</td> : null}
            </tr>
          ))}
        </tbody>
      </table>
    );
  } else if (name === 'hub_buscar_dominio')
    h = (
      <>
        <div className="mw-search">
          <span className="mw-in">{t('sampleDomain')}</span>
          <span className={B}>{s(v.boton)}</span>
        </div>
        <div className="mw-tlds">
          {s(v.extensiones)
            .split(',')
            .map((x) => {
              const d = TLDS.find((y) => y.tld === x.trim());
              return d ? (
                <span key={d.tld}>
                  {d.tld} <b>S/ {NF0.format(d.pPEN)}</b>
                </span>
              ) : null;
            })}
        </div>
      </>
    );
  else if (name === 'hub_boton_contratar')
    h = (
      <>
        <span className={v.estilo === 'contorno' ? 'mw-b o' : B}>{s(v.texto)}</span>{' '}
        <small className="mw-mut">
          → portal.nubeconecta.pe/carrito?producto={s(v.id)}&amp;ciclo={s(v.ciclo)}
          {b !== 'nc' ? '&marca=' + b : ''}
        </small>
      </>
    );
  else if (name === 'hub_formulario') h = <FormPreview f={FORMS.find((f) => f.id === v.id) || FORMS[0]} brand={b} />;
  else if (name === 'hub_contacto') h = <ContactPreview brand={s(v.marca) as BrandId} show={s(v.mostrar)} />;
  else if (name === 'hub_documento_legal') {
    const d = LEGAL[s(v.marca) as BrandId].find((x) => x.id === v.doc) || LEGAL[s(v.marca) as BrandId][0];
    h = (
      <>
        <h3 className="mw-h">{d.n}</h3>
        <small className="mw-mut">
          {t('legalMeta', { v: d.v, date: fD(d.vig) })}
          {v.version === 'todas' ? (
            <>
              {' · '}
              <a className="mw-link">{t('olderVersions')}</a>
            </>
          ) : null}
        </small>
        <p>{d.txt.split('\n')[0]}</p>
        <p className="mw-mut">{t('legalSample')}</p>
      </>
    );
  } else if (name === 'hub_libro_reclamaciones') {
    const m = s(v.marca) as BrandId;
    h = (
      <>
        <h3 className="mw-h">{t('complaintsBook')}</h3>
        <small className="mw-mut">
          {BR[m].n} · {t('virtualSheet')} {m.toUpperCase()}-2026-000xxx
        </small>
        <div className="mw-form">
          <span className="mw-in">{t('fullName')}</span>
          <span className="mw-in">{t('idDoc')}</span>
          <span className="mw-in">{t('claimType')}</span>
          <span className="mw-in tall">{t('detail')}</span>
          <span className={mwBtnCls(m)}>{t('sendSheet')}</span>
        </div>
      </>
    );
  } else if (name === 'hub_asistente')
    h = (
      <>
        <div className="mw-steps">
          {Array.from({ length: Math.max(2, Math.min(6, +s(v.pasos) || 3)) }, (_, i) => (
            <span key={i} className={i === 0 ? 'on' : undefined}>
              {i + 1}
            </span>
          ))}
        </div>
        <h3 className="mw-h">{t('howManySites')}</h3>
        <div className="mw-search">
          <span className="mw-b o">{t('oneSite')}</span>
          <span className="mw-b o">{t('twoToFive')}</span>
          <span className="mw-b o">{t('moreThanFive')}</span>
        </div>
      </>
    );
  else if (name === 'hub_estado_servicios')
    h = (
      <ul className="mw-status">
        {(
          [
            // El primer valor es el nombre interno que filtra por grupo; el tercero, la clave visible.
            ['Hosting compartido', 'ok', t('stHosting')],
            ['Correo', 'ok', t('stMail')],
            ['VPS', 'ok', t('stVps')],
            ['Panel y portal', 'ok', t('stPanel')],
            ['DNS', 'warn', t('stDns')],
          ] as [string, string, string][]
        )
          .filter((x) => v.grupo === 'todos' || norm(x[0]).includes(s(v.grupo)))
          .map(([s2, k, label]) => (
            <li key={s2}>
              <i className={k} />
              {label}
              <span className="mw-mut">
                {k === 'ok' ? t('operational') : t('degraded')} · {k === 'ok' ? '99.98' : '99.71'} {t('uptimeDays', { n: +s(v.historial) || 30 })}
              </span>
            </li>
          ))}
      </ul>
    );
  else if (name === 'hub_promocion') {
    const p = PROMOS.find((x) => x[0] === v.id) || PROMOS[0];
    const d = diffD(fromIso(p[2]), TODAY);
    h = (
      <div className="mw-promo">
        <b className="mw-h">{p[1]}</b>
        {v.cuenta_regresiva ? <span className="mw-cd">{t('countdown', { d })}</span> : null}
        <span className={B}>{t('viewOffer')}</span>
      </div>
    );
  } else
    h =
      v.estilo === 'botones' ? (
        <div className="mw-cur">
          <span className={v.predeterminada === 'PEN' ? 'on' : undefined}>S/</span>
          <span className={v.predeterminada === 'USD' ? 'on' : undefined}>US$</span>
        </div>
      ) : (
        <span className="mw-in" style={{ maxWidth: 140 }}>
          {v.predeterminada === 'PEN' ? t('soles') : t('dollars')} ▾
        </span>
      );
  const host = (WPS.find((x) => x.brand === b) || WPS[0]).host;
  return (
    <MwFrame brand={b} bar={`${host}/…`}>
      {h}
    </MwFrame>
  );
}
