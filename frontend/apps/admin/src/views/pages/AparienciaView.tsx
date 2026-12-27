/** Apariencia de marcas: editor de versiones reales de BrandTheme. */
import { useEffect, useMemo, useState } from 'react';
import { useApp } from '../../app/context';
import type { ViewProps } from '../../app/routes';
import { Icon } from '../../components/Icon';
import { Chip, Note, PageHead, Skeleton } from '../../components/ui';
import { hub } from '../../auth/client';
import type { BrandThemeVersion, BrandThemeSurface, ContrastPair } from '@hub/api';
import { isProblem } from '@hub/api';
import { errorText, fDateTime, useCan, useLoad } from './clientes/shared';
import { MwBar, ScBox } from './web-config/shared';
import { bestFg, contrast, mix } from '../../data/format';
import { fontCss } from '../../data/web';
import { Trans, useTranslation } from 'react-i18next';
import i18n from '../../i18n';

// Textos propios de la vista, co-ubicados en su espacio de nombres.
const NS = 'apariencia-view';
i18n.addResourceBundle('es', NS, {
  surface_portal: 'Portal del cliente',
  surface_admin: 'Panel interno',
  surface_email: 'Correos',
  mode_light: 'Claro',
  mode_dark: 'Oscuro',
  help_primary: 'Botones y elementos activos',
  help_on_primary: 'Texto sobre el color primario',
  help_secondary: 'Apoyo y detalles',
  help_on_secondary: 'Texto sobre el secundario',
  help_accent: 'Resaltes y etiquetas',
  help_on_accent: 'Texto sobre el acento',
  help_background: 'Fondo de pantallas',
  help_text: 'Color del texto',
  help_text_muted: 'Texto secundario / notas',
  preset_blue: 'Azul profesional',
  preset_green: 'Verde confianza',
  preset_purple: 'Morado moderno',
  preset_red: 'Rojo energía',
  preset_teal: 'Turquesa fresco',
  preset_graphite: 'Grafito sobrio',
  pvNavHome: 'Inicio',
  pvNavServices: 'Servicios',
  pvNavInvoices: 'Facturas',
  pvNavSupport: 'Soporte',
  pvNavPanel: 'Panel',
  pvNavCustomers: 'Clientes',
  pvNavBilling: 'Facturación',
  pvNavSettings: 'Ajustes',
  pvSubject: 'Asunto: Tu factura vence pronto · {{brand}}',
  pvHello: 'Hola, Mariela',
  pvMailText: 'Tu factura <b>F001-00128</b> por <b>S/ 212.40</b> vence el 15/12.',
  pvPayNow: 'Pagar ahora',
  pvThanks: 'Gracias por confiar en {{brand}}.',
  pvNew: 'Nuevo',
  pvMyAccount: 'Mi cuenta',
  pvDaySummary: 'Resumen del día',
  pvAdminText: 'Tienes <b>3 tickets</b> por atender y <b>2 facturas</b> por vencer.',
  pvNewCustomer: 'Nuevo cliente',
  pvViewReports: 'Ver reportes',
  pvPortalText: 'Tu factura por <b>S/ 212.40</b> vence pronto.',
  pvViewDetail: 'Ver detalle',
  pvMonthRevenue: 'Ingresos del mes',
  pvActiveCustomers: 'Clientes activos',
  pvBalance: 'Saldo pendiente',
  pvActiveServices: 'Servicios activos',
  pvRecommended: 'Recomendado',
  pvMonthGoal: 'Meta del mes',
  pvPlanPro: 'Plan Pro',
  pvPerMonth: '/mes',
  pvOnline: 'En línea',
  pvSeeAll: 'Ver todo',
  pvAccentNote: '· apoyo y acento de tu marca',
  themeName: '{{brand}} · Tema',
  themeCreated: 'Tema creado',
  themeCreateFailed: 'No se pudo crear el tema',
  newDraftNote: 'Nuevo borrador',
  versionCreated: 'Nueva versión creada',
  versionCreateFailed: 'No se pudo crear la versión',
  draftSaved: 'Borrador guardado',
  draftSaveFailed: 'No se pudo guardar el borrador',
  contrastChecked: 'Contraste verificado',
  contrastMin: '{{ratio}}:1 mínimo',
  contrastFailed: 'No se pudo verificar el contraste',
  linkFailed: 'No se pudo generar el enlace',
  fixContrast: 'Ajusta el contraste',
  fixContrastText: '{{n}} combinación(es) de color no se leen bien. Prueba otro estilo o colores más contrastados y vuelve a aplicar.',
  applied: 'Apariencia aplicada',
  appliedText: '{{brand}}: ya se ve en el portal del cliente.',
  applyFailed: 'No se pudo aplicar la apariencia',
  revertTitle: 'Revertir versión',
  revertBody: 'Se creará y publicará una copia de la versión v{{n}}.',
  revert: 'Revertir',
  revertNote: 'Reversión a v{{n}}',
  reverted: 'Versión revertida y publicada',
  revertFailed: 'No se pudo revertir',
  crumbConfig: 'Configuración',
  title: 'Apariencia',
  sub: 'Colores y tipografía de marca (portal, panel y correos). El diseño de la pantalla de acceso de clientes se ajusta en «Acceso del portal».',
  newVersion: 'Nueva versión',
  noPerm: 'No tiene permiso para consultar temas de marca.',
  brandsFailed: 'No se pudieron cargar marcas: {{error}}',
  retry: 'Reintentar',
  brand: 'Marca',
  selectBrandOption: 'Seleccione una marca',
  surfacesLabel: 'Superficies donde se aplica',
  surfacesAria: 'Superficies del tema',
  published: 'Publicado',
  draft: 'Borrador',
  archived: 'Archivado',
  noBrandPerm: 'Falta el permiso brands.brand.view para cargar el selector.',
  themeFailed: 'No se pudo cargar el tema: {{error}}',
  selectBrand: 'Seleccione una marca.',
  noTheme: 'Esta marca aún no tiene tema.',
  createTheme: 'Crear tema',
  versions: 'Versiones:',
  noVersions: 'El tema todavía no tiene versiones.',
  createFirst: 'Crear primera versión',
  editorAria: 'Editor de apariencia',
  startTitle: 'Elige un punto de partida',
  startText: 'Toca un estilo y, si quieres, cámbiale el color. Ajustamos el contraste y el modo oscuro por ti.',
  style: 'Estilo',
  styleText: 'Un estilo listo, o ajusta tus colores abajo; el resto se calcula solo.',
  yourColors: 'Tus colores',
  primaryColor: 'Color principal',
  primaryHint: '· botones y enlaces',
  lowDarker: 'Contraste bajo; prueba un tono más oscuro.',
  accentColor: 'Color de acento',
  accentHint: '· resaltes y etiquetas',
  lowStronger: 'Contraste bajo; prueba un tono más intenso.',
  typography: 'Tipografía',
  advanced: 'Opciones avanzadas (ajustar cada color)',
  colorsLight: 'Colores · modo claro',
  colorsDark: 'Colores · modo oscuro',
  changeNote: 'Nota del cambio (opcional, queda en el historial)',
  logo: 'Logo',
  logoText: 'Mientras habilitamos la subida de imágenes, la vista previa usa el nombre de tu marca como logotipo.',
  logoLinked: 'Logo asociado:',
  noLogo: 'Aún sin imagen de logo.',
  favicon: 'Favicon',
  noFavicon: 'sin favicon asociado',
  unsaved: 'Cambios sin guardar',
  allSaved: 'Todo guardado',
  applyHint: '«Guardar y aplicar» publica los colores para que se vean en el portal.',
  checkContrast: 'Verificar contraste',
  preview: 'Vista previa',
  saveDraft: 'Guardar borrador',
  saveApply: 'Guardar y aplicar',
  wcag: 'Contraste WCAG',
  wcagSummary: 'Mínimo {{min}}:1 · menor {{lowest}}:1 · {{date}}',
  notChecked: 'Aún no verificado',
  badPairs: '{{n}} pares no alcanzan el umbral configurado.',
  allPass: 'Todos los pares evaluados cumplen el umbral configurado.',
  pairOver: '{{mode}}: {{fg}} sobre {{bg}}',
  linkValid: 'Enlace temporal válido hasta {{date}}.',
  previewLinkLabel: 'Enlace de previsualización',
  oldVersions: 'Versiones anteriores',
  noNote: 'Sin nota',
  previewText: 'Ejemplo con datos ficticios; refleja los colores que está editando, aunque aún no se hayan guardado.',
  previewSurface: 'Superficie de la vista previa',
  previewMode: 'Modo de la vista previa',
  activateSurface: 'Active al menos una superficie arriba para aplicar el tema.',
});
i18n.addResourceBundle('en', NS, {
  surface_portal: 'Customer portal',
  surface_admin: 'Internal panel',
  surface_email: 'Emails',
  mode_light: 'Light',
  mode_dark: 'Dark',
  help_primary: 'Buttons and active elements',
  help_on_primary: 'Text on the primary color',
  help_secondary: 'Support and details',
  help_on_secondary: 'Text on the secondary color',
  help_accent: 'Highlights and labels',
  help_on_accent: 'Text on the accent color',
  help_background: 'Screen background',
  help_text: 'Text color',
  help_text_muted: 'Secondary text / notes',
  preset_blue: 'Professional blue',
  preset_green: 'Trust green',
  preset_purple: 'Modern purple',
  preset_red: 'Energy red',
  preset_teal: 'Fresh turquoise',
  preset_graphite: 'Sober graphite',
  pvNavHome: 'Home',
  pvNavServices: 'Services',
  pvNavInvoices: 'Invoices',
  pvNavSupport: 'Support',
  pvNavPanel: 'Dashboard',
  pvNavCustomers: 'Customers',
  pvNavBilling: 'Billing',
  pvNavSettings: 'Settings',
  pvSubject: 'Subject: Your invoice is due soon · {{brand}}',
  pvHello: 'Hello, Mariela',
  pvMailText: 'Your invoice <b>F001-00128</b> for <b>S/ 212.40</b> is due on 15/12.',
  pvPayNow: 'Pay now',
  pvThanks: 'Thank you for trusting {{brand}}.',
  pvNew: 'New',
  pvMyAccount: 'My account',
  pvDaySummary: 'Today at a glance',
  pvAdminText: 'You have <b>3 tickets</b> to handle and <b>2 invoices</b> about to be due.',
  pvNewCustomer: 'New customer',
  pvViewReports: 'View reports',
  pvPortalText: 'Your invoice for <b>S/ 212.40</b> is due soon.',
  pvViewDetail: 'View details',
  pvMonthRevenue: 'Revenue this month',
  pvActiveCustomers: 'Active customers',
  pvBalance: 'Outstanding balance',
  pvActiveServices: 'Active services',
  pvRecommended: 'Recommended',
  pvMonthGoal: 'Monthly goal',
  pvPlanPro: 'Pro plan',
  pvPerMonth: '/mo',
  pvOnline: 'Online',
  pvSeeAll: 'See all',
  pvAccentNote: '· your brand support and accent',
  themeName: '{{brand}} · Theme',
  themeCreated: 'Theme created',
  themeCreateFailed: 'Could not create the theme',
  newDraftNote: 'New draft',
  versionCreated: 'New version created',
  versionCreateFailed: 'Could not create the version',
  draftSaved: 'Draft saved',
  draftSaveFailed: 'Could not save the draft',
  contrastChecked: 'Contrast checked',
  contrastMin: '{{ratio}}:1 minimum',
  contrastFailed: 'Could not check the contrast',
  linkFailed: 'Could not generate the link',
  fixContrast: 'Adjust the contrast',
  fixContrastText: '{{n}} color combination(s) are hard to read. Try another style or higher-contrast colors and apply again.',
  applied: 'Appearance applied',
  appliedText: '{{brand}}: it is now live on the customer portal.',
  applyFailed: 'Could not apply the appearance',
  revertTitle: 'Revert version',
  revertBody: 'A copy of version v{{n}} will be created and published.',
  revert: 'Revert',
  revertNote: 'Revert to v{{n}}',
  reverted: 'Version reverted and published',
  revertFailed: 'Could not revert',
  crumbConfig: 'Settings',
  title: 'Appearance',
  sub: 'Brand colors and typography (portal, panel and emails). The customer sign-in screen design is set in “Portal access”.',
  newVersion: 'New version',
  noPerm: 'You do not have permission to view brand themes.',
  brandsFailed: 'Brands could not be loaded: {{error}}',
  retry: 'Retry',
  brand: 'Brand',
  selectBrandOption: 'Select a brand',
  surfacesLabel: 'Surfaces where it applies',
  surfacesAria: 'Theme surfaces',
  published: 'Published',
  draft: 'Draft',
  archived: 'Archived',
  noBrandPerm: 'The brands.brand.view permission is required to load the selector.',
  themeFailed: 'The theme could not be loaded: {{error}}',
  selectBrand: 'Select a brand.',
  noTheme: 'This brand does not have a theme yet.',
  createTheme: 'Create theme',
  versions: 'Versions:',
  noVersions: 'The theme does not have versions yet.',
  createFirst: 'Create first version',
  editorAria: 'Appearance editor',
  startTitle: 'Choose a starting point',
  startText: 'Pick a style and, if you like, change its color. We adjust contrast and dark mode for you.',
  style: 'Style',
  styleText: 'A ready-made style, or adjust your colors below; the rest is calculated automatically.',
  yourColors: 'Your colors',
  primaryColor: 'Primary color',
  primaryHint: '· buttons and links',
  lowDarker: 'Low contrast; try a darker shade.',
  accentColor: 'Accent color',
  accentHint: '· highlights and labels',
  lowStronger: 'Low contrast; try a stronger shade.',
  typography: 'Typography',
  advanced: 'Advanced options (adjust each color)',
  colorsLight: 'Colors · light mode',
  colorsDark: 'Colors · dark mode',
  changeNote: 'Change note (optional, kept in history)',
  logo: 'Logo',
  logoText: 'Until image upload is enabled, the preview uses your brand name as the logo.',
  logoLinked: 'Linked logo:',
  noLogo: 'No logo image yet.',
  favicon: 'Favicon',
  noFavicon: 'no favicon linked',
  unsaved: 'Unsaved changes',
  allSaved: 'All saved',
  applyHint: '“Save and apply” publishes the colors so they appear on the portal.',
  checkContrast: 'Check contrast',
  preview: 'Preview',
  saveDraft: 'Save draft',
  saveApply: 'Save and apply',
  wcag: 'WCAG contrast',
  wcagSummary: 'Minimum {{min}}:1 · lowest {{lowest}}:1 · {{date}}',
  notChecked: 'Not checked yet',
  badPairs: '{{n}} pairs do not meet the configured threshold.',
  allPass: 'All evaluated pairs meet the configured threshold.',
  pairOver: '{{mode}}: {{fg}} on {{bg}}',
  linkValid: 'Temporary link valid until {{date}}.',
  previewLinkLabel: 'Preview link',
  oldVersions: 'Previous versions',
  noNote: 'No note',
  previewText: 'Example with fictitious data; it reflects the colors you are editing, even if not saved yet.',
  previewSurface: 'Preview surface',
  previewMode: 'Preview mode',
  activateSurface: 'Enable at least one surface above to apply the theme.',
});

type Tokens = Record<string, unknown>;
const SURFACES: BrandThemeSurface[] = ['portal', 'admin', 'email'];
function pathSet(obj: Tokens, path: string[], value: string): Tokens {
  const out = structuredClone(obj);
  let target: Tokens = out;
  path.slice(0, -1).forEach((part) => { if (!target[part] || typeof target[part] !== 'object') target[part] = {}; target = target[part] as Tokens; });
  target[path[path.length - 1]] = value;
  return out;
}
function leaves(node: unknown, path: string[] = []): { path: string[]; value: string }[] {
  if (!node || typeof node !== 'object' || Array.isArray(node)) return [];
  return Object.entries(node as Tokens).flatMap(([key, value]) => typeof value === 'string' ? [{ path: [...path, key], value }] : leaves(value, [...path, key]));
}
const hexValue = (s: string) => /^#(?:[\da-f]{3}|[\da-f]{6})$/i.test(s);
const title = (s: string) => s.split('_').map((x) => x[0]?.toUpperCase() + x.slice(1)).join(' ');

type Mode = 'light' | 'dark';
const MODES: Mode[] = ['light', 'dark'];
const COLOR_HELP_KEYS = ['primary', 'on_primary', 'secondary', 'on_secondary', 'accent', 'on_accent', 'background', 'text', 'text_muted'];
// Tipografías permitidas (brands.theme.allowed_fonts) para que guarde sin error.
const FONTS = ['Inter', 'Roboto', 'Open Sans', 'Montserrat', 'Source Sans 3'];
// Estilos listos: el usuario elige uno y ya; todos pasan el contraste WCAG.
/** `key` es la clave i18n del nombre; `name` queda para la marca propia, que no se traduce. */
const PRESETS: { name?: string; key?: string; primary: string; accent: string }[] = [
  { name: 'NubeConecta', primary: '#0056b2', accent: '#377f01' },
  { key: 'preset_blue', primary: '#0a3fc4', accent: '#ef9c24' },
  { key: 'preset_green', primary: '#0f7a4f', accent: '#f0a92e' },
  { key: 'preset_purple', primary: '#6b2fb3', accent: '#f25f9c' },
  { key: 'preset_red', primary: '#c62434', accent: '#2563eb' },
  { key: 'preset_teal', primary: '#0d7490', accent: '#f59e0b' },
  { key: 'preset_graphite', primary: '#1f2a44', accent: '#e0683a' },
];
const okContrast = (fg: string, bg: string) => contrast(fg, bg) >= 4.5;
// A partir de un par de colores de marca deriva la paleta completa (claro + oscuro,
// tonos de apoyo, texto y contraste de los botones) para que el usuario solo elija
// lo esencial y el resto quede bien y legible automáticamente.
function derive(primary: string, accent: string, font: string): Tokens {
  const make = (bg: string) => {
    // El tono de apoyo se oscurece (claro) o aclara (oscuro) para no caer en la
    // banda media donde ningún texto alcanza 4.5:1; los demás pares también cumplen.
    const secondary = bg === '#ffffff' ? mix(primary, '#000000', 0.26) : mix(primary, '#ffffff', 0.34);
    return {
      primary, on_primary: bestFg(primary),
      secondary, on_secondary: bestFg(secondary),
      accent, on_accent: bestFg(accent),
      background: bg, text: bestFg(bg), text_muted: mix(bestFg(bg), bg, 0.35),
    };
  };
  return { colors: { light: make('#ffffff'), dark: make('#0f172a') }, typography: { font_family: font } };
}
const NAV: Record<'portal' | 'admin', string[]> = { portal: ['pvNavHome', 'pvNavServices', 'pvNavInvoices', 'pvNavSupport'], admin: ['pvNavPanel', 'pvNavCustomers', 'pvNavBilling', 'pvNavSettings'] };
const full = (c: string, fallback: string) => {
  if (/^#[\da-f]{6}$/i.test(c)) return c;
  if (/^#[\da-f]{3}$/i.test(c)) return `#${c.slice(1).split('').map((x) => x + x).join('')}`;
  return fallback;
};

function Preview({ brand, tokens, surface, mode, logoUrl }: { brand: string; tokens: Tokens; surface: BrandThemeSurface; mode: Mode; logoUrl?: string }) {
  const { t } = useTranslation(NS);
  const palette = (tokens.colors as Record<string, Record<string, string>> | undefined)?.[mode] ?? {};
  const dark = mode === 'dark';
  const primary = full(palette.primary ?? '', '#0056b2');
  const secondary = full(palette.secondary ?? '', dark ? '#88b1dd' : '#052a51');
  const accent = full(palette.accent ?? '', '#377f01');
  const background = full(palette.background ?? '', dark ? '#0f172a' : '#ffffff');
  const foreground = full(palette.text ?? '', bestFg(background));
  const fonts = leaves(tokens).filter((x) => /(^|_)font(_family)?$/i.test(x.path[x.path.length - 1] ?? ''));
  const font = fonts[0]?.value ? fontCss(fonts[0].value) : undefined;
  const style = { '--mw-p': primary, '--mw-pfg': bestFg(primary), '--mw-s': secondary, '--mw-sfg': bestFg(secondary), '--mw-a': accent, '--mw-afg': bestFg(accent), '--mw-bg': background, '--mw-fg': foreground, '--mw-soft': mix(background, primary, 0.08), '--mw-line': mix(background, foreground, 0.14), '--mw-mut': mix(foreground, background, 0.38), '--mw-r': '10px', ...(font ? { '--mw-fh': font, '--mw-fb': font } : {}) } as React.CSSProperties;
  const logo = logoUrl ? <img className="mw-logo-img" src={logoUrl} alt={brand} /> : <b className="mw-logo">{brand}</b>;

  if (surface === 'email') {
    return <div className="mw" style={style}>
      <MwBar>{t('pvSubject', { brand })}</MwBar>
      <div className="mw-sec">
        <div className="mw-mailhead">{logo}</div>
        <h3 className="mw-h">{t('pvHello')}</h3>
        <p style={{ margin: '0 0 10px' }}><Trans t={t} i18nKey="pvMailText" components={{ b: <b /> }} /></p>
        <span className="mw-b">{t('pvPayNow')}</span>
        <p className="mw-mut" style={{ margin: '12px 0 0' }}>{t('pvThanks', { brand })}</p>
      </div>
    </div>;
  }

  const isAdmin = surface === 'admin';
  const nav = NAV[isAdmin ? 'admin' : 'portal'];
  return <div className="mw" style={style}>
    <MwBar>{`${brand} · ${isAdmin ? t('surface_admin') : t('surface_portal')}`}</MwBar>
    <div className="mw-nav">{logo}<nav>{nav.map((n, i) => <span key={n} className={i === 0 ? 'on' : undefined}>{t(n)}</span>)}<span className="mw-b sm">{isAdmin ? t('pvNew') : t('pvMyAccount')}</span></nav></div>
    <div className="mw-hero">{isAdmin
      ? <><h2 className="mw-h">{t('pvDaySummary')}</h2><p><Trans t={t} i18nKey="pvAdminText" components={{ b: <b /> }} /></p><span className="mw-b">{t('pvNewCustomer')}</span> <span className="mw-b o">{t('pvViewReports')}</span></>
      : <><h2 className="mw-h">{t('pvHello')}</h2><p><Trans t={t} i18nKey="pvPortalText" components={{ b: <b /> }} /></p><span className="mw-b">{t('pvPayNow')}</span> <span className="mw-b o">{t('pvViewDetail')}</span></>}
    </div>
    <div className="mw-sec">
      <div className="mp-cards">{isAdmin
        ? <><div><small className="mw-mut">{t('pvMonthRevenue')}</small><b>S/ 24,310</b></div><div><small className="mw-mut">{t('pvActiveCustomers')}</small><b>128</b></div></>
        : <><div><small className="mw-mut">{t('pvBalance')}</small><b>S/ 1,647.28</b></div><div><small className="mw-mut">{t('pvActiveServices')}</small><b>7</b></div></>}
        <div className="mw-plan hl"><span className="mw-tag">{t('pvRecommended')}</span><small className="mw-mut">{isAdmin ? t('pvMonthGoal') : t('pvPlanPro')}</small><b className="mw-price"><span>S/</span>99<small>{t('pvPerMonth')}</small></b></div>
      </div>
      <p className="mw-chiprow"><span className="mw-chip">{t('pvOnline')}</span><a className="mw-link">{t('pvSeeAll')}</a><span className="mw-mut">{t('pvAccentNote')}</span></p>
    </div>
  </div>;
}

export default function AparienciaView({ param }: ViewProps) {
  const { t } = useTranslation(NS);
  const can = useCan();
  const { brand: appBrand, toast, refresh, dialogs } = useApp();
  const canView = can('brands.theme.view');
  const brandsResult = useLoad(() => canView && can('brands.brand.view') ? hub.brands.list({ size: 100, sort: 'code' }).then((r) => r.data) : Promise.resolve([]), [canView, can('brands.brand.view')]);
  const brands = brandsResult.data ?? [];
  const [brandId, setBrandId] = useState('');
  const selectedBrand = brands.find((b) => b.id === brandId);
  useEffect(() => {
    if (!brands.length) return;
    const requested = param || appBrand;
    const found = brands.find((b) => b.id === requested || b.code === requested) ?? brands[0];
    setBrandId(found.id);
  }, [param, appBrand, brands]);

  const themeResult = useLoad(async () => {
    if (!canView || !brandId) return null;
    const page = await hub.brands.themes.list({ size: 100, filter: { brand_id: brandId }, sort: '-created_at' });
    const theme = page.data[0];
    return theme ? hub.brands.themes.get(theme.id) : null;
  }, [brandId, canView]);
  const theme = themeResult.data;
  const versions = theme?.versions ?? [];
  const initialVersion = versions.find((v) => v.status === 'draft') ?? versions.find((v) => v.id === theme?.published_version_id) ?? versions[0] ?? null;
  const [versionId, setVersionId] = useState('');
  useEffect(() => { setVersionId(initialVersion?.id ?? ''); }, [initialVersion?.id, theme?.id]);
  const versionResult = useLoad(() => versionId ? hub.brands.versions.get(versionId) : Promise.resolve(null), [versionId]);
  const version = versionResult.data;
  const [tokens, setTokens] = useState<Tokens>({});
  const [surfaces, setSurfaces] = useState<BrandThemeSurface[]>([]);
  const [changeNote, setChangeNote] = useState('');
  const [busy, setBusy] = useState(false);
  const [report, setReport] = useState<ContrastPair[] | null>(null);
  const [previewUrl, setPreviewUrl] = useState('');
  const [pvMode, setPvMode] = useState<Mode>('light');
  const [pvSurface, setPvSurface] = useState<BrandThemeSurface>('portal');
  useEffect(() => { if (version) { setTokens(version.tokens ?? {}); setSurfaces(version.surfaces ?? []); setChangeNote(version.change_note ?? ''); setReport(version.contrast_report ?? null); setPreviewUrl(''); } }, [version?.id, version?.updated_at]);
  const activeSurfaces = surfaces.length ? surfaces : (['portal'] as BrandThemeSurface[]);
  const shownSurface = activeSurfaces.includes(pvSurface) ? pvSurface : activeSurfaces[0];
  const fields = useMemo(() => leaves(tokens), [tokens]);
  const colorFields = fields.filter(({ path, value }) => path[0] === 'colors' && hexValue(value));
  const fontFields = fields.filter(({ path, value }) => /(^|_)font(_family)?$/i.test(path[path.length - 1] ?? '') && !hexValue(value));
  const reload = () => { themeResult.reload(); versionResult.reload(); refresh(); };
  const handleError = (e: unknown, action: string) => { toast(action, errorText(e), 'err'); if (isProblem(e) && e.code === 'version_conflict') reload(); };

  async function createTheme() {
    if (!selectedBrand) return;
    setBusy(true);
    try { await hub.brands.themes.create({ brand_id: selectedBrand.id, name: t('themeName', { brand: selectedBrand.name }) }); toast(t('themeCreated'), selectedBrand.name); themeResult.reload(); }
    catch (e) { handleError(e, t('themeCreateFailed')); }
    finally { setBusy(false); }
  }
  async function newVersion() {
    if (!theme) return;
    setBusy(true);
    try { const created = await hub.brands.themes.createVersion(theme.id, { change_note: t('newDraftNote') }); setVersionId(created.id); themeResult.reload(); toast(t('versionCreated'), `v${created.version_number}`); }
    catch (e) { handleError(e, t('versionCreateFailed')); }
    finally { setBusy(false); }
  }
  async function save() {
    if (!version) return;
    setBusy(true);
    try { const updated = await hub.brands.versions.update(version.id, { version: version.version, tokens, surfaces, change_note: changeNote || null }); versionResult.setData(updated); themeResult.reload(); toast(t('draftSaved'), `${selectedBrand?.name} · v${updated.version_number}`); }
    catch (e) { handleError(e, t('draftSaveFailed')); }
    finally { setBusy(false); }
  }
  async function checkContrast() {
    if (!version) return;
    setBusy(true);
    try { const saved = await hub.brands.versions.update(version.id, { version: version.version, tokens, surfaces, change_note: changeNote || null }); const checked = await hub.brands.versions.checkContrast(saved.id); versionResult.setData(checked); setReport(checked.contrast_report); themeResult.reload(); toast(t('contrastChecked'), t('contrastMin', { ratio: checked.contrast_lowest_ratio ?? '—' })); }
    catch (e) { handleError(e, t('contrastFailed')); }
    finally { setBusy(false); }
  }
  async function makePreviewLink() {
    if (!version) return;
    setBusy(true);
    try { const saved = await hub.brands.versions.update(version.id, { version: version.version, tokens, surfaces, change_note: changeNote || null }); const link = await hub.brands.versions.previewLink(saved.id); setPreviewUrl(link.url); versionResult.setData({ ...saved, preview_expires_at: link.expires_at }); }
    catch (e) { handleError(e, t('linkFailed')); }
    finally { setBusy(false); }
  }
  /** Flujo amigable de un clic: guarda, verifica el contraste y publica para que se vea en el portal. */
  async function saveAndPublish() {
    if (!version) return;
    setBusy(true);
    try {
      const saved = await hub.brands.versions.update(version.id, { version: version.version, tokens, surfaces, change_note: changeNote || null });
      const checked = await hub.brands.versions.checkContrast(saved.id);
      versionResult.setData(checked);
      setReport(checked.contrast_report);
      const fails = (checked.contrast_report ?? []).filter((p) => !p.passes);
      if (fails.length) {
        toast(t('fixContrast'), t('fixContrastText', { n: fails.length }), 'warn');
        return;
      }
      await hub.brands.versions.publish(checked.id);
      toast(t('applied'), t('appliedText', { brand: selectedBrand?.name }));
      setVersionId('');
      reload();
    } catch (e) { handleError(e, t('applyFailed')); }
    finally { setBusy(false); }
  }
  function revert(v: BrandThemeVersion) {
    dialogs.confirm({ title: t('revertTitle'), body: <p>{t('revertBody', { n: v.version_number })}</p>, okLabel: t('revert'), onOk: async () => {
      setBusy(true); try { const restored = await hub.brands.versions.revert(v.id, t('revertNote', { n: v.version_number })); setVersionId(restored.id); toast(t('reverted'), `v${restored.version_number}`); reload(); } catch (e) { handleError(e, t('revertFailed')); } finally { setBusy(false); }
    } });
  }
  const badPairs = report?.filter((p) => !p.passes) ?? [];
  // Edición sencilla: el usuario elige un estilo o un par de colores y derivamos el resto.
  const hasColors = colorFields.length > 0;
  const lc = (tokens.colors as Record<string, Record<string, string>> | undefined)?.light ?? {};
  const curPrimary = full(lc.primary ?? '', '#0056b2');
  const curAccent = full(lc.accent ?? '', '#377f01');
  const curFont = fontFields[0]?.value ?? 'Inter';
  const editable = version?.status === 'draft' && can('brands.theme.update');
  const applySimple = (p: string, a: string, f: string) => setTokens(derive(p, a, f));
  const dirty = !!version && JSON.stringify(tokens) !== JSON.stringify(version.tokens ?? {});

  return <>
    <PageHead crumbs={[[t('crumbConfig'), 'ajustes'], [t('title'), 'apariencia']]} title={t('title')} sub={t('sub')} actions={
      can('brands.theme.create') && theme ? <button className="btn" disabled={busy} onClick={() => void newVersion()}><Icon name="plus" size="sm" /> {t('newVersion')}</button> : undefined
    } />
    {!canView ? <Note kind="warn">{t('noPerm')}</Note> : <>
      {brandsResult.error ? <Note kind="warn">{t('brandsFailed', { error: errorText(brandsResult.error) })} <button className="btn sm" onClick={brandsResult.reload}>{t('retry')}</button></Note> : null}
      <div className="card" style={{ marginBottom: 16 }}><div className="toolbar"><label className="field" style={{ minWidth: 240 }}>{t('brand')}<select className="select" value={brandId} onChange={(e) => { setBrandId(e.target.value); setVersionId(''); }}><option value="">{t('selectBrandOption')}</option>{brands.map((b) => <option key={b.id} value={b.id}>{b.name} ({b.code})</option>)}</select></label>
        <div className="field">{t('surfacesLabel')}<div className="seg" role="group" aria-label={t('surfacesAria')}>{SURFACES.map((s) => <button key={s} type="button" disabled={version?.status !== 'draft' || !can('brands.theme.update')} aria-pressed={surfaces.includes(s)} onClick={() => setSurfaces((old) => old.includes(s) ? old.filter((x) => x !== s) : [...old, s])}>{t(`surface_${s}`)}</button>)}</div></div>
        {version ? <Chip kind={version.status === 'published' ? 'ok' : version.status === 'draft' ? 'warn' : 'neutral'}>{version.status === 'published' ? t('published') : version.status === 'draft' ? t('draft') : t('archived')} · v{version.version_number}</Chip> : null}
      </div></div>
      {!can('brands.brand.view') ? <Note kind="warn">{t('noBrandPerm')}</Note> : null}
      {themeResult.loading ? <Skeleton variant="detail" rows={4} /> : themeResult.error ? <Note kind="warn">{t('themeFailed', { error: errorText(themeResult.error) })} <button className="btn sm" onClick={themeResult.reload}>{t('retry')}</button></Note>
        : !selectedBrand ? <Note>{t('selectBrand')}</Note> : !theme ? <section className="card card-b"><Note>{t('noTheme')}</Note>{can('brands.theme.create') ? <button className="btn primary" disabled={busy} onClick={() => void createTheme()}>{t('createTheme')}</button> : null}</section>
          : <>
            {versions.length ? <div className="card card-b" style={{ display: 'flex', gap: 8, flexWrap: 'wrap', marginBottom: 16 }}><b>{t('versions')}</b>{versions.map((v) => <button key={v.id} className={`btn sm ${v.id === versionId ? 'primary' : ''}`} onClick={() => setVersionId(v.id)}>v{v.version_number} · {v.status}</button>)}</div> : null}
            {!versions.length && !version ? <section className="card card-b"><Note>{t('noVersions')}</Note>{can('brands.theme.create') ? <button className="btn primary" disabled={busy} onClick={() => void newVersion()}>{t('createFirst')}</button> : null}</section> : null}
            {version ? <div className="grid g-2"><section className="card" aria-label={t('editorAria')}><div className="card-b" style={{ paddingTop: 16 }}>
              <div className="form-grid">
                {!hasColors ? <div className="field full">
                  <b>{t('startTitle')}</b>
                  <p className="sub" style={{ margin: '2px 0 10px' }}>{t('startText')}</p>
                  <div className="theme-presets">{PRESETS.map((p) => <button key={p.primary} type="button" className="theme-preset" disabled={!editable} onClick={() => applySimple(p.primary, p.accent, curFont)}><span className="tp-sw"><i style={{ background: p.primary }} /><i style={{ background: p.accent }} /></span>{p.key ? t(p.key) : p.name}</button>)}</div>
                </div> : <>
                  <div className="field full">
                    <b>{t('style')}</b>
                    <p className="sub" style={{ margin: '2px 0 8px' }}>{t('styleText')}</p>
                    <div className="theme-presets">{PRESETS.map((p) => { const on = curPrimary.toLowerCase() === p.primary.toLowerCase() && curAccent.toLowerCase() === p.accent.toLowerCase(); return <button key={p.primary} type="button" className={`theme-preset${on ? ' on' : ''}`} disabled={!editable} onClick={() => applySimple(p.primary, p.accent, curFont)}><span className="tp-sw"><i style={{ background: p.primary }} /><i style={{ background: p.accent }} /></span>{p.key ? t(p.key) : p.name}</button>; })}</div>
                  </div>
                  <div className="field full"><b>{t('yourColors')}</b><div className="form-grid" style={{ marginTop: 6 }}>
                    <label className="field"><span>{t('primaryColor')} <small className="sub">{t('primaryHint')}</small></span><div className="colorf"><input type="color" value={curPrimary} disabled={!editable} onChange={(e) => applySimple(e.target.value, curAccent, curFont)} aria-label={t('primaryColor')} /><input className="input mono" value={curPrimary} disabled={!editable} onChange={(e) => applySimple(full(e.target.value, curPrimary), curAccent, curFont)} /></div>{!okContrast(bestFg(curPrimary), curPrimary) ? <small className="sub" style={{ color: '#a01919' }}>{t('lowDarker')}</small> : null}</label>
                    <label className="field"><span>{t('accentColor')} <small className="sub">{t('accentHint')}</small></span><div className="colorf"><input type="color" value={curAccent} disabled={!editable} onChange={(e) => applySimple(curPrimary, e.target.value, curFont)} aria-label={t('accentColor')} /><input className="input mono" value={curAccent} disabled={!editable} onChange={(e) => applySimple(curPrimary, full(e.target.value, curAccent), curFont)} /></div>{!okContrast(bestFg(curAccent), curAccent) ? <small className="sub" style={{ color: '#a01919' }}>{t('lowStronger')}</small> : null}</label>
                  </div></div>
                  <label className="field full"><span>{t('typography')}</span><select className="select" value={curFont} disabled={!editable} onChange={(e) => applySimple(curPrimary, curAccent, e.target.value)}>{FONTS.map((f) => <option key={f} value={f}>{f}</option>)}</select></label>
                  <details className="theme-adv"><summary>{t('advanced')}</summary><div className="form-grid" style={{ marginTop: 10 }}>{(['light', 'dark'] as const).map((m) => { const group = colorFields.filter((f) => f.path[1] === m); return group.length ? <div className="field full" key={m}><b>{m === 'light' ? t('colorsLight') : t('colorsDark')}</b><div className="form-grid">{group.map(({ path, value }) => <label className="field" key={path.join('.')}><span>{title(path[path.length - 1])}{COLOR_HELP_KEYS.includes(path[path.length - 1]) ? <small className="sub"> · {t(`help_${path[path.length - 1]}`)}</small> : null}</span><div className="colorf"><input type="color" value={full(value, '#000000')} disabled={!editable} onChange={(e) => setTokens(pathSet(tokens, path, e.target.value))} aria-label={path.join(' ')} /><input className="input mono" value={value} disabled={!editable} onChange={(e) => setTokens(pathSet(tokens, path, e.target.value))} /></div></label>)}</div></div> : null; })}</div></details>
                </>}
                <label className="field full">{t('changeNote')}<textarea className="input" rows={2} maxLength={2000} value={changeNote} disabled={version.status !== 'draft' || !can('brands.theme.update')} onChange={(e) => setChangeNote(e.target.value)} /></label>
                <div className="field full"><b>{t('logo')}</b><p className="sub">{t('logoText')} {version.logo_file_id ? <>{t('logoLinked')} <code>{version.logo_file_id}</code></> : t('noLogo')}</p><div style={{ marginTop: 8 }}><b>{t('favicon')}</b> <span className="sub">{version.favicon_file_id ? <code>{version.favicon_file_id}</code> : t('noFavicon')}</span></div></div>
              </div></div>
              {editable ? <div className="card-b" style={{ display: 'flex', gap: 10, alignItems: 'center', flexWrap: 'wrap', borderTop: '1px solid var(--border)' }}>
                {dirty ? <Chip kind="warn">{t('unsaved')}</Chip> : <span className="sub"><Icon name="check" size="sm" /> {t('allSaved')}</span>}
                <span className="sub" style={{ marginLeft: 8 }}>{t('applyHint')}</span>
                <div style={{ marginLeft: 'auto', display: 'flex', gap: 8, alignItems: 'center' }}>
                  <button className="btn sm ghost" disabled={busy} onClick={() => void checkContrast()}>{t('checkContrast')}</button>
                  <button className="btn sm ghost" disabled={busy} onClick={() => void makePreviewLink()}>{t('preview')}</button>
                  <button className="btn" disabled={busy} onClick={() => void save()}>{t('saveDraft')}</button>
                  {can('brands.theme.approve') ? <button className="btn primary" disabled={busy} onClick={() => void saveAndPublish()}><Icon name="upload" size="sm" /> {t('saveApply')}</button> : null}
                </div>
              </div> : null}
              <div className="card-h"><h2 className="sec">{t('wcag')}</h2>{version.contrast_lowest_ratio != null ? <span className="sub">{t('wcagSummary', { min: version.contrast_min_ratio, lowest: version.contrast_lowest_ratio, date: fDateTime(version.contrast_checked_at) })}</span> : <span className="sub">{t('notChecked')}</span>}</div>
              <div className="card-b">{report ? badPairs.length ? <Note kind="warn">{t('badPairs', { n: badPairs.length })}</Note> : <Note>{t('allPass')}</Note> : null}<ul className="checks">{(report ?? []).map((p, i) => <li key={`${p.mode}-${p.foreground}-${i}`} className={p.passes ? 'ok' : 'no'}><Icon name={p.passes ? 'check' : 'tri'} size="sm" /><span>{t('pairOver', { mode: p.mode, fg: p.foreground, bg: p.background })}<small>{p.ratio}:1 · {p.foreground_color} / {p.background_color}</small></span></li>)}</ul>
                {previewUrl ? <div style={{ marginTop: 12 }}><Note>{t('linkValid', { date: fDateTime(version.preview_expires_at) })}</Note><ScBox code={previewUrl} label={t('previewLinkLabel')} /></div> : null}
              </div><div className="card-h"><h2 className="sec">{t('oldVersions')}</h2></div><ul className="rows">{versions.map((v) => <li key={v.id}><span className="swatch" style={{ background: ((v.tokens.colors as Record<string, Record<string, string>> | undefined)?.light?.primary) ?? '#999' }} /><div className="grow"><b>v{v.version_number} · {v.status}</b><small>{fDateTime(v.created_at)} · {v.change_note || t('noNote')}</small></div>{can('brands.theme.approve') && v.status === 'archived' ? <button className="btn sm" disabled={busy} onClick={() => revert(v)}>{t('revert')}</button> : null}</li>)}</ul>
            </section><section className="stack" aria-label={t('preview')}><div><h3 className="fs">{t('preview')}</h3><p className="sub" style={{ margin: '0 0 8px' }}>{t('previewText')}</p>
              <div className="toolbar" style={{ marginBottom: 8 }}>{activeSurfaces.length > 1 ? <div className="seg" role="group" aria-label={t('previewSurface')}>{activeSurfaces.map((x) => <button key={x} type="button" aria-pressed={shownSurface === x} onClick={() => setPvSurface(x)}>{t(`surface_${x}`)}</button>)}</div> : <Chip kind="neutral">{t(`surface_${shownSurface}`)}</Chip>}
                <div className="seg" role="group" aria-label={t('previewMode')}>{MODES.map((m) => <button key={m} type="button" aria-pressed={pvMode === m} onClick={() => setPvMode(m)}>{t(`mode_${m}`)}</button>)}</div></div>
              {!surfaces.length ? <p className="sub">{t('activateSurface')}</p> : null}
              <Preview brand={selectedBrand.name} tokens={tokens} surface={shownSurface} mode={pvMode} /></div></section></div> : null}
          </>}
    </>}
  </>;
}
