/**
 * Web › Widget embebible (F3): arma el snippet de hub-embed.js para una web a medida.
 * Usa el sitio de kind «embed» y su token de scope «embed» (valor plano solo al crearlo).
 */
import { useState } from 'react';
import { useTranslation } from 'react-i18next';
import i18n from '../../../i18n';
import type { WpSite, WpSiteToken } from '@hub/api';
import { useApp } from '../../../app/context';
import { Icon } from '../../../components/Icon';
import { EmptyState, Note } from '../../../components/ui';
import { hub } from '../../../auth/client';
import { errorText, LIVE, useCan, useLoad } from '../clientes/shared';
import { copyText } from './shared';

const NS = 'wp-widget';
i18n.addResourceBundle('es', NS, {
  cycleDefault: 'Por defecto',
  cycleMonthly: 'Mensual',
  cycleQuarterly: 'Trimestral',
  cycleSemiannual: 'Semestral',
  cycleAnnual: 'Anual',
  cycleBiennial: 'Bienal',
  cycleTriennial: 'Trienal',
  blockPlans: 'Planes',
  blockPlan: 'Plan individual',
  blockCompare: 'Comparador de planes',
  blockDomainPrices: 'Precios de dominios',
  blockDomainSearch: 'Buscador de dominio',
  blockWhois: 'WHOIS: buscar y adquirir dominio',
  blockForm: 'Formulario',
  blockLegal: 'Documento legal',
  blockBuyButton: 'Botón contratar',
  blockServers: 'Servidores',
  blockBundle: 'Paquete',
  blockContact: 'Datos de contacto',
  blockCurrency: 'Selector de moneda',
  blockStatus: 'Estado de servicios',
  optType: 'Tipo',
  optCycle: 'Ciclo',
  optFeatured: 'Destacados',
  phIdsOrCodes: 'ids o códigos',
  optColumns: 'Columnas (1-4)',
  optPlanId: 'ID del plan',
  optTlds: 'Extensiones',
  optBuyPage: 'Página propia de compra o contacto (opcional)',
  phBuyPage: 'https://suweb.pe/contacto',
  optTitle: 'Título',
  phSearchTitle: 'Busca tu dominio',
  optFormCode: 'Código del formulario',
  optDocSlug: 'Slug o tipo del documento',
  optPlanCode: 'Código del plan',
  optButtonText: 'Texto del botón',
  phOrder: 'Contratar',
  optIds: 'IDs (opcional)',
  optBundleId: 'ID del paquete',
  keyCreated: 'Clave creada',
  keyCreateFailed: 'No se pudo crear la clave',
  noViewPermission: 'No tienes permiso para ver los sitios conectados.',
  needsLive: 'El generador del widget requiere la conexión real del sistema (sitios y claves). Aún no está disponible en este entorno.',
  loadingSites: 'Cargando sitios…',
  sitesError: 'No se pudieron cargar los sitios:',
  retry: 'Reintentar',
  emptyTitle: 'Sin sitios «Web a medida»',
  emptyText: 'Crea un sitio de tipo «Web a medida» (embed) en la pestaña «Sitios conectados» para generar su fragmento del widget.',
  site: 'Sitio (web a medida)',
  language: 'Idioma',
  initialCurrency: 'Moneda inicial',
  pen: 'PEN (soles)',
  usd: 'USD (dólares)',
  termsPage: 'Página de condiciones de su web',
  termsPh: 'https://suweb.pe/terminos-y-condiciones',
  termsHelp: 'Necesaria para vender en línea. Sin ella, los planes se muestran sin botón de compra. También debe activar «Permite contratar y pagar desde una web a medida» en Ajustes.',
  publishableKey: 'Clave publicable (token «embed»)',
  activeKeys: 'Claves activas: {{list}}. El valor completo solo se muestra al crearla.',
  noKeys: 'Este sitio aún no tiene claves publicables. Crea una para obtener el fragmento.',
  keyName: 'Nombre de la clave',
  createKey: 'Crear clave',
  newKey: 'Clave recién creada:',
  newKeyHint: 'Cópiala ahora; no se volverá a mostrar al recargar o cambiar de sitio.',
  pasteKeyAria: 'Pegar clave existente',
  pasteKeyPh: 'O pega aquí una clave ya guardada',
  block: 'Bloque',
  snippetTitle: 'Fragmento para pegar en tu web',
  copy: 'Copiar',
  snippetAria: 'Fragmento del widget',
  missingKeyStart: 'Falta la clave: el fragmento usa',
  missingKeyEnd: 'como marcador. Crea una clave arriba y se sustituirá sola.',
  ownButtonsStart: '¿Ya tiene sus propios botones? Agregue',
  planCodeSample: 'CÓDIGO-DEL-PLAN',
  ownButtonsEnd: 'a cada enlace: abrirá la compra sin salir de su web. Si la compra está apagada, el enlace funciona como siempre.',
  scriptNoteStart: 'El',
  scriptNoteMid: 'va una sola vez por página; puedes repetir los bloques',
  scriptNoteEnd: 'donde los necesites. La web debe estar en los orígenes permitidos del sitio.',
});
i18n.addResourceBundle('en', NS, {
  cycleDefault: 'Default',
  cycleMonthly: 'Monthly',
  cycleQuarterly: 'Quarterly',
  cycleSemiannual: 'Semiannual',
  cycleAnnual: 'Annual',
  cycleBiennial: 'Biennial',
  cycleTriennial: 'Triennial',
  blockPlans: 'Plans',
  blockPlan: 'Single plan',
  blockCompare: 'Plan comparison',
  blockDomainPrices: 'Domain pricing',
  blockDomainSearch: 'Domain search',
  blockWhois: 'WHOIS: search and get a domain',
  blockForm: 'Form',
  blockLegal: 'Legal document',
  blockBuyButton: 'Order button',
  blockServers: 'Servers',
  blockBundle: 'Bundle',
  blockContact: 'Contact details',
  blockCurrency: 'Currency selector',
  blockStatus: 'Service status',
  optType: 'Type',
  optCycle: 'Billing cycle',
  optFeatured: 'Featured',
  phIdsOrCodes: 'ids or codes',
  optColumns: 'Columns (1-4)',
  optPlanId: 'Plan ID',
  optTlds: 'Extensions',
  optBuyPage: 'Your own purchase or contact page (optional)',
  phBuyPage: 'https://yoursite.pe/contact',
  optTitle: 'Title',
  phSearchTitle: 'Find your domain',
  optFormCode: 'Form code',
  optDocSlug: 'Document slug or type',
  optPlanCode: 'Plan code',
  optButtonText: 'Button text',
  phOrder: 'Order now',
  optIds: 'IDs (optional)',
  optBundleId: 'Bundle ID',
  keyCreated: 'Key created',
  keyCreateFailed: 'Could not create the key',
  noViewPermission: 'You do not have permission to view connected sites.',
  needsLive: 'The widget generator requires the live system connection (sites and keys). It is not available in this environment yet.',
  loadingSites: 'Loading sites…',
  sitesError: 'Could not load the sites:',
  retry: 'Retry',
  emptyTitle: 'No “Custom website” sites',
  emptyText: 'Create a “Custom website” (embed) site in the “Connected sites” tab to generate its widget snippet.',
  site: 'Site (custom website)',
  language: 'Language',
  initialCurrency: 'Initial currency',
  pen: 'PEN (soles)',
  usd: 'USD (dollars)',
  termsPage: 'Your website\'s terms page',
  termsPh: 'https://yoursite.pe/terms-and-conditions',
  termsHelp: 'Required to sell online. Without it, plans are shown without a buy button. You must also turn on “Allow ordering and paying from a custom website” in Settings.',
  publishableKey: 'Publishable key (“embed” token)',
  activeKeys: 'Active keys: {{list}}. The full value is only shown when the key is created.',
  noKeys: 'This site has no publishable keys yet. Create one to get the snippet.',
  keyName: 'Key name',
  createKey: 'Create key',
  newKey: 'Newly created key:',
  newKeyHint: 'Copy it now; it will not be shown again after reloading or switching sites.',
  pasteKeyAria: 'Paste existing key',
  pasteKeyPh: 'Or paste a saved key here',
  block: 'Block',
  snippetTitle: 'Snippet to paste into your website',
  copy: 'Copy',
  snippetAria: 'Widget snippet',
  missingKeyStart: 'The key is missing: the snippet uses',
  missingKeyEnd: 'as a placeholder. Create a key above and it will be replaced automatically.',
  ownButtonsStart: 'Already have your own buttons? Add',
  planCodeSample: 'PLAN-CODE',
  ownButtonsEnd: 'to each link: it opens checkout without leaving your website. If online purchase is off, the link works as usual.',
  scriptNoteStart: 'The',
  scriptNoteMid: 'goes only once per page; you can repeat the',
  scriptNoteEnd: 'blocks wherever you need them. The website must be in the site\'s allowed origins.',
});

type OptType = 'text' | 'num' | { sel: [string, string][] };
interface BlockOpt { attr: string; labelKey: string; type: OptType; ph?: string; phKey?: string }
interface BlockDef { labelKey: string; opts: BlockOpt[] }

const CYCLES: [string, string][] = [['', 'cycleDefault'], ['monthly', 'cycleMonthly'], ['quarterly', 'cycleQuarterly'], ['semiannual', 'cycleSemiannual'], ['annual', 'cycleAnnual'], ['biennial', 'cycleBiennial'], ['triennial', 'cycleTriennial']];

const BLOCKS: Record<string, BlockDef> = {
  planes: { labelKey: 'blockPlans', opts: [
    { attr: 'tipo', labelKey: 'optType', type: 'text', ph: 'hosting' }, { attr: 'ciclo', labelKey: 'optCycle', type: { sel: CYCLES } },
    { attr: 'destacados', labelKey: 'optFeatured', type: 'text', phKey: 'phIdsOrCodes' }, { attr: 'columnas', labelKey: 'optColumns', type: 'num' },
  ] },
  plan: { labelKey: 'blockPlan', opts: [{ attr: 'id', labelKey: 'optPlanId', type: 'text' }] },
  comparador: { labelKey: 'blockCompare', opts: [{ attr: 'tipo', labelKey: 'optType', type: 'text', ph: 'hosting' }, { attr: 'ciclo', labelKey: 'optCycle', type: { sel: CYCLES } }] },
  dominios: { labelKey: 'blockDomainPrices', opts: [{ attr: 'tlds', labelKey: 'optTlds', type: 'text', ph: '.pe,.com' }] },
  'buscar-dominio': { labelKey: 'blockDomainSearch', opts: [{ attr: 'tlds', labelKey: 'optTlds', type: 'text', ph: '.pe,.com' }] },
  whois: { labelKey: 'blockWhois', opts: [{ attr: 'tlds', labelKey: 'optTlds', type: 'text', ph: 'pe,com.pe,com' }, { attr: 'comprar', labelKey: 'optBuyPage', type: 'text', phKey: 'phBuyPage' }, { attr: 'titulo', labelKey: 'optTitle', type: 'text', phKey: 'phSearchTitle' }] },
  formulario: { labelKey: 'blockForm', opts: [{ attr: 'codigo', labelKey: 'optFormCode', type: 'text', ph: 'contacto' }] },
  'documento-legal': { labelKey: 'blockLegal', opts: [{ attr: 'slug', labelKey: 'optDocSlug', type: 'text', ph: 'terminos' }] },
  'boton-contratar': { labelKey: 'blockBuyButton', opts: [{ attr: 'plan', labelKey: 'optPlanCode', type: 'text' }, { attr: 'texto', labelKey: 'optButtonText', type: 'text', phKey: 'phOrder' }] },
  servidores: { labelKey: 'blockServers', opts: [
    { attr: 'tipo', labelKey: 'optType', type: 'text' }, { attr: 'ids', labelKey: 'optIds', type: 'text', ph: 'id1,id2' },
    { attr: 'ciclo', labelKey: 'optCycle', type: { sel: CYCLES } }, { attr: 'columnas', labelKey: 'optColumns', type: 'num' },
  ] },
  paquete: { labelKey: 'blockBundle', opts: [{ attr: 'id', labelKey: 'optBundleId', type: 'text' }, { attr: 'texto', labelKey: 'optButtonText', type: 'text', phKey: 'phOrder' }] },
  contacto: { labelKey: 'blockContact', opts: [] },
  moneda: { labelKey: 'blockCurrency', opts: [] },
  estado: { labelKey: 'blockStatus', opts: [] },
};

const attrEsc = (v: string): string => v.replace(/&/g, '&amp;').replace(/"/g, '&quot;').replace(/</g, '&lt;').replace(/>/g, '&gt;');

const emptyPage = <T,>(): { data: T[] } => ({ data: [] });

export default function WpWidget() {
  const { t } = useTranslation(NS);
  const can = useCan();
  const { toast } = useApp();
  const canView = can('web_connector.site.view');
  const [siteId, setSiteId] = useState('');
  const [reload, setReload] = useState(0);
  const [lang, setLang] = useState<'es' | 'en'>('es');
  const [cur, setCur] = useState<'PEN' | 'USD'>('PEN');
  const [block, setBlock] = useState('planes');
  const [vals, setVals] = useState<Record<string, string>>({});
  const [name, setName] = useState('');
  const [busy, setBusy] = useState(false);
  const [plain, setPlain] = useState<{ siteId: string; key: string } | null>(null);
  const [manual, setManual] = useState('');
  const [terms, setTerms] = useState('');

  const sites = useLoad(() => (canView && LIVE ? hub.webConnector.sites.list({ size: 100, sort: 'name' }) : Promise.resolve(emptyPage<WpSite>())), [canView]);
  const embedSites = (sites.data?.data ?? []).filter((s) => s.kind === 'embed');
  const site = embedSites.find((s) => s.id === siteId) ?? embedSites[0];
  const sid = site?.id ?? '';
  const tokens = useLoad(() => (sid && LIVE ? hub.webConnector.tokens.list(sid, { size: 50, sort: '-created_at' }) : Promise.resolve(emptyPage<WpSiteToken>())), [sid, reload]);
  const embedTokens = (tokens.data?.data ?? []).filter((k) => k.scope === 'embed' && !k.revoked_at);

  async function create() {
    if (!sid || !name.trim()) return;
    setBusy(true);
    try {
      const created = await hub.webConnector.tokens.create(sid, { name: name.trim(), scope: 'embed' });
      setName('');
      setReload((x) => x + 1);
      if (created.token) setPlain({ siteId: sid, key: created.token });
      toast(t('keyCreated'), created.name, 'ok');
    } catch (e) {
      toast(t('keyCreateFailed'), errorText(e), 'err');
    } finally {
      setBusy(false);
    }
  }

  const def = BLOCKS[block];
  const key = (plain && plain.siteId === sid ? plain.key : '') || manual.trim();
  const origin = typeof window !== 'undefined' ? window.location.origin : '';
  const divAttrs = def.opts
    .map((o) => {
      const v = (vals[block + '.' + o.attr] ?? '').trim();
      return v ? ` data-${o.attr}="${attrEsc(v)}"` : '';
    })
    .join('');
  const snippet =
    `<script src="${attrEsc(origin)}/embed/v1/hub-embed.js" data-hub-key="${attrEsc(key || 'TU_TOKEN')}" data-idioma="${lang}" data-moneda="${cur}"${terms.trim() ? ` data-condiciones="${attrEsc(terms.trim())}"` : ''} defer></script>\n` +
    `<div data-hub-block="${block}"${divAttrs}></div>`;

  if (!canView) return <div className="card-b"><Note kind="warn" icon="info">{t('noViewPermission')}</Note></div>;
  if (!LIVE) return <div className="card-b"><Note kind="warn" icon="info">{t('needsLive')}</Note></div>;
  if (sites.loading && !sites.data) return <div className="card-b"><p className="sub">{t('loadingSites')}</p></div>;
  if (sites.error) return <div className="card-b"><Note kind="warn">{t('sitesError')} {errorText(sites.error)} <button className="btn sm" onClick={sites.reload}>{t('retry')}</button></Note></div>;
  if (!embedSites.length) {
    return <div className="card-b"><EmptyState title={t('emptyTitle')} text={t('emptyText')} /></div>;
  }

  return (
    <div className="card-b" style={{ paddingTop: 16 }}>
      <div className="grid g-2">
        <div className="stack">
          <div className="form-grid">
            <label className="field full" htmlFor="wwSite">
              {t('site')}
              <select id="wwSite" className="select" value={sid} onChange={(e) => { setSiteId(e.target.value); setPlain(null); }}>
                {embedSites.map((s) => <option key={s.id} value={s.id}>{s.name} — {s.base_url}</option>)}
              </select>
            </label>
            <label className="field" htmlFor="wwLang">
              {t('language')}
              <select id="wwLang" className="select" value={lang} onChange={(e) => setLang(e.target.value === 'en' ? 'en' : 'es')}>
                <option value="es">Español</option>
                <option value="en">English</option>
              </select>
            </label>
            <label className="field" htmlFor="wwCur">
              {t('initialCurrency')}
              <select id="wwCur" className="select" value={cur} onChange={(e) => setCur(e.target.value === 'USD' ? 'USD' : 'PEN')}>
                <option value="PEN">{t('pen')}</option>
                <option value="USD">{t('usd')}</option>
              </select>
            </label>
            <label className="field full" htmlFor="wwTerms">
              {t('termsPage')}
              <input id="wwTerms" className="input" type="url" placeholder={t('termsPh')} value={terms} onChange={(e) => setTerms(e.target.value)} />
              <small className="sub">{t('termsHelp')}</small>
            </label>
          </div>

          <div className="field">
            <span>{t('publishableKey')}</span>
            {embedTokens.length ? (
              <p className="sub" style={{ margin: '4px 0' }}>{t('activeKeys', { list: embedTokens.map((k) => `${k.name} (…${k.token_last_four})`).join(', ') })}</p>
            ) : (
              <Note kind="warn" icon="info">{t('noKeys')}</Note>
            )}
            {can('web_connector.site_token.create') ? (
              <div style={{ display: 'flex', gap: 8, flexWrap: 'wrap', marginTop: 6 }}>
                <input className="input" aria-label={t('keyName')} placeholder={t('keyName')} value={name} onChange={(e) => setName(e.target.value)} />
                <button type="button" className="btn primary" disabled={busy || !name.trim()} onClick={() => void create()}><Icon name="plus" size="sm" /> {t('createKey')}</button>
              </div>
            ) : null}
            {plain && plain.siteId === sid ? <Note kind="warn" icon="tri">{t('newKey')} <code>{plain.key}</code>. {t('newKeyHint')}</Note> : (
              <input className="input mono" style={{ marginTop: 6 }} aria-label={t('pasteKeyAria')} placeholder={t('pasteKeyPh')} value={manual} onChange={(e) => setManual(e.target.value)} />
            )}
          </div>

          <div className="form-grid">
            <label className="field full" htmlFor="wwBlock">
              {t('block')}
              <select id="wwBlock" className="select" value={block} onChange={(e) => setBlock(e.target.value)}>
                {Object.entries(BLOCKS).map(([k, b]) => <option key={k} value={k}>{t(b.labelKey)} ({k})</option>)}
              </select>
            </label>
            {def.opts.map((o) => {
              const id = `wwo_${block}_${o.attr}`;
              const vk = block + '.' + o.attr;
              const v = vals[vk] ?? '';
              const set = (x: string) => setVals({ ...vals, [vk]: x });
              return typeof o.type === 'object' ? (
                <label className="field" htmlFor={id} key={vk}>
                  {t(o.labelKey)}
                  <select id={id} className="select" value={v} onChange={(e) => set(e.target.value)}>
                    {o.type.sel.map(([ov, ol]) => <option key={ov} value={ov}>{t(ol)}</option>)}
                  </select>
                </label>
              ) : (
                <label className="field" htmlFor={id} key={vk}>
                  {t(o.labelKey)}
                  <input id={id} className="input" type={o.type === 'num' ? 'number' : 'text'} min={o.type === 'num' ? 1 : undefined} max={o.type === 'num' ? 4 : undefined} placeholder={o.phKey ? t(o.phKey) : o.ph} value={v} onChange={(e) => set(e.target.value)} />
                </label>
              );
            })}
          </div>
        </div>

        <div className="stack">
          <div style={{ display: 'flex', justifyContent: 'space-between', alignItems: 'center', gap: 8 }}>
            <h3 className="fs" style={{ margin: 0 }}>{t('snippetTitle')}</h3>
            <button type="button" className="btn sm" onClick={() => copyText(snippet, toast)}><Icon name="layers" size="sm" /> {t('copy')}</button>
          </div>
          <pre className="mono" style={{ margin: 0, padding: 12, overflowX: 'auto', whiteSpace: 'pre-wrap', wordBreak: 'break-all', border: '1px solid var(--line)', borderRadius: 8, fontSize: 12.5 }} aria-label={t('snippetAria')}>{snippet}</pre>
          {!key ? <Note kind="warn" icon="info">{t('missingKeyStart')} <code>TU_TOKEN</code> {t('missingKeyEnd')}</Note> : null}
          <p style={{ margin: 0, fontSize: 12.5, color: 'var(--muted)' }}>{t('ownButtonsStart')} <code>data-hub-comprar="{t('planCodeSample')}"</code> {t('ownButtonsEnd')}</p>
          <p style={{ margin: 0, fontSize: 12.5, color: 'var(--muted)' }}>{t('scriptNoteStart')} <code>&lt;script&gt;</code> {t('scriptNoteMid')} <code>&lt;div data-hub-block&gt;</code> {t('scriptNoteEnd')}</p>
        </div>
      </div>
    </div>
  );
}
