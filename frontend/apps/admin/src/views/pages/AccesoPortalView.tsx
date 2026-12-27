import { useTranslation } from 'react-i18next';
import i18n from '../../i18n';
import { useEffect, useState } from 'react';
import { isProblem, type SettingDetail, type SettingValue } from '@hub/api';
import { Icon } from '@hub/ui';
import { useApp } from '../../app/context';
import type { ViewProps } from '../../app/routes';
import { hub } from '../../auth/client';
import { mix } from '../../data/format';
import { Note, PageHead, Skeleton } from '../../components/ui';
import { errorText, useCan } from './clientes/shared';

// Textos propios de la vista, co-ubicados en su espacio de nombres.
const NS = 'acceso-portal-view';
i18n.addResourceBundle('es', NS, {
  iconShield: 'Seguridad',
  iconCard: 'Pago',
  iconRestore: 'Restaurar',
  iconGlobe: 'Web',
  iconServer: 'Servidor',
  iconLock: 'Candado',
  iconClock: 'Reloj',
  iconCloud: 'Nube',
  iconKey: 'Llave',
  iconWallet: 'Billetera',
  iconReceipt: 'Recibo',
  iconRefresh: 'Actualizar',
  iconChart: 'Gráfico',
  iconCheck: 'Visto',
  iconMail: 'Correo',
  iconDatabase: 'Datos',
  iconBuilding: 'Empresa',
  iconUsers: 'Equipo',
  iconUser: 'Usuario',
  iconHome: 'Inicio',
  iconBell: 'Avisos',
  iconArchive: 'Archivo',
  iconFile: 'Documento',
  iconFunnel: 'Filtro',
  iconSearch: 'Búsqueda',
  iconSliders: 'Ajustes',
  iconBrowser: 'Navegador',
  iconContract: 'Contrato',
  iconActivity: 'Actividad',
  presetNight: 'Azul noche',
  presetForest: 'Verde bosque',
  presetPurple: 'Morado real',
  presetTeal: 'Teal profundo',
  presetWine: 'Vino',
  presetGraphite: 'Grafito',
  needName: 'Escriba el nombre de la marca.',
  needTitle: 'Escriba el título principal.',
  needBullet: 'Agregue al menos un beneficio.',
  needBulletFields: 'Complete el título y el texto del beneficio {{n}}.',
  missingData: 'Faltan datos',
  badLogoUrl: 'URL de logo inválida',
  badLogoUrlText: 'Use una URL http o https.',
  badColor: 'Color inválido',
  badColorText: 'Use el formato hexadecimal #rrggbb.',
  saved: 'Acceso del portal guardado',
  savedText: 'El branding global se actualizó.',
  versionConflict: 'Conflicto de versión',
  versionConflictText: 'Se recargó la configuración; revise los cambios y vuelva a guardar.',
  saveFailed: 'No se pudo guardar',
  badFormat: 'Formato no válido',
  badFormatText: 'Use una imagen PNG, JPG o WebP.',
  tooBig: 'Imagen muy grande',
  tooBigText: 'El logo debe pesar menos de 10 MB.',
  logoUploaded: 'Logo subido',
  logoUploadedText: 'Recuerde pulsar «Guardar» para publicarlo en el login.',
  logoUploadFailed: 'No se pudo subir el logo',
  crumbSettings: 'Configuración',
  title: 'Acceso del portal',
  sub: 'Diseño de la pantalla de acceso (login) de clientes: marca, textos y colores. Los colores de marca del portal y el panel se ajustan en «Apariencia».',
  defaultsLoaded: 'Valores por defecto cargados',
  defaultsLoadedText: 'Revise la vista previa y pulse Guardar para publicarlos, o recargue para descartar.',
  restoreDefaults: 'Restaurar predeterminados',
  save: 'Guardar',
  needPermission: 'La edición requiere el permiso settings.setting.update.',
  loadError: 'No se pudo cargar la configuración:',
  retry: 'Reintentar',
  brand: 'Marca',
  brandHelp: 'Se muestra en la esquina superior del login. En el nombre, la segunda palabra (o la segunda parte, p. ej. «Nube|Conecta») se resalta con el color de acento.',
  brandName: 'Nombre de marca',
  logoOptional: 'Logo (opcional)',
  currentLogo: 'Logo actual',
  noImage: 'Aún sin imagen.',
  uploading: 'Subiendo…',
  changeImage: 'Cambiar imagen',
  uploadImage: 'Subir imagen',
  remove: 'Quitar',
  logoHelp: 'PNG, JPG o WebP, hasta 10 MB. Se sube al elegir el archivo; publícalo con «Guardar».',
  welcome: 'Mensaje de bienvenida',
  welcomeHelp: 'Texto principal que ve el cliente antes de iniciar sesión.',
  heroTitle: 'Título principal',
  heroSubtitle: 'Subtítulo',
  benefits: 'Beneficios',
  benefitsHelp: 'De 1 a 4 puntos destacados con ícono, título y descripción corta.',
  benefitN: 'Beneficio {{n}}',
  icon: 'Ícono',
  bulletTitle: 'Título',
  bulletText: 'Texto',
  addBenefit: 'Agregar beneficio',
  footer: 'Pie de página',
  footerHelp: 'Datos legales y de contacto al final del login.',
  footer1: 'Pie de página · línea 1',
  footer2: 'Pie de página · línea 2',
  colors: 'Colores del acceso',
  colorsHelp: 'Elige un fondo listo o un color base; generamos el degradado por ti.',
  baseColor: 'Color base del fondo',
  accentColor: 'Color de acento',
  accentHelp: 'Resalta la 2.ª parte del nombre de la marca y colorea el botón «Ingresar»; si es muy claro, el botón se ajusta solo para mantener la legibilidad.',
  manualGradient: 'Ajustar el degradado manualmente',
  bgFrom: 'Fondo inicial',
  bgMid: 'Fondo medio',
  bgTo: 'Fondo final',
  accent: 'Acento',
  defaultPh: 'Predeterminado',
  preview: 'Vista previa',
  previewHelp: 'Así se verá la pantalla de acceso de clientes; se actualiza mientras edita, pero solo se publica al pulsar Guardar.',
}, true, true);
i18n.addResourceBundle('en', NS, {
  iconShield: 'Security',
  iconCard: 'Payment',
  iconRestore: 'Restore',
  iconGlobe: 'Web',
  iconServer: 'Server',
  iconLock: 'Lock',
  iconClock: 'Clock',
  iconCloud: 'Cloud',
  iconKey: 'Key',
  iconWallet: 'Wallet',
  iconReceipt: 'Receipt',
  iconRefresh: 'Refresh',
  iconChart: 'Chart',
  iconCheck: 'Check',
  iconMail: 'Email',
  iconDatabase: 'Data',
  iconBuilding: 'Company',
  iconUsers: 'Team',
  iconUser: 'User',
  iconHome: 'Home',
  iconBell: 'Notices',
  iconArchive: 'Archive',
  iconFile: 'Document',
  iconFunnel: 'Filter',
  iconSearch: 'Search',
  iconSliders: 'Settings',
  iconBrowser: 'Browser',
  iconContract: 'Contract',
  iconActivity: 'Activity',
  presetNight: 'Night blue',
  presetForest: 'Forest green',
  presetPurple: 'Royal purple',
  presetTeal: 'Deep teal',
  presetWine: 'Wine',
  presetGraphite: 'Graphite',
  needName: 'Enter the brand name.',
  needTitle: 'Enter the main title.',
  needBullet: 'Add at least one benefit.',
  needBulletFields: 'Fill in the title and text of benefit {{n}}.',
  missingData: 'Missing information',
  badLogoUrl: 'Invalid logo URL',
  badLogoUrlText: 'Use an http or https URL.',
  badColor: 'Invalid color',
  badColorText: 'Use the #rrggbb hex format.',
  saved: 'Portal sign-in saved',
  savedText: 'The global branding was updated.',
  versionConflict: 'Version conflict',
  versionConflictText: 'The settings were reloaded; review your changes and save again.',
  saveFailed: 'Could not save',
  badFormat: 'Invalid format',
  badFormatText: 'Use a PNG, JPG or WebP image.',
  tooBig: 'Image too large',
  tooBigText: 'The logo must be under 10 MB.',
  logoUploaded: 'Logo uploaded',
  logoUploadedText: 'Remember to click "Save" to publish it on the sign-in page.',
  logoUploadFailed: 'Could not upload the logo',
  crumbSettings: 'Settings',
  title: 'Portal sign-in',
  sub: 'Design of the customer sign-in screen: brand, texts and colors. Portal and panel brand colors are set in "Appearance".',
  defaultsLoaded: 'Default values loaded',
  defaultsLoadedText: 'Check the preview and click Save to publish them, or reload to discard.',
  restoreDefaults: 'Restore defaults',
  save: 'Save',
  needPermission: 'Editing requires the settings.setting.update permission.',
  loadError: 'Could not load the settings:',
  retry: 'Retry',
  brand: 'Brand',
  brandHelp: 'Shown in the top corner of the sign-in page. In the name, the second word (or second part, e.g. "Nube|Conecta") is highlighted with the accent color.',
  brandName: 'Brand name',
  logoOptional: 'Logo (optional)',
  currentLogo: 'Current logo',
  noImage: 'No image yet.',
  uploading: 'Uploading…',
  changeImage: 'Change image',
  uploadImage: 'Upload image',
  remove: 'Remove',
  logoHelp: 'PNG, JPG or WebP, up to 10 MB. It uploads when you pick the file; publish it with "Save".',
  welcome: 'Welcome message',
  welcomeHelp: 'Main text the customer sees before signing in.',
  heroTitle: 'Main title',
  heroSubtitle: 'Subtitle',
  benefits: 'Benefits',
  benefitsHelp: '1 to 4 highlights with an icon, title and short description.',
  benefitN: 'Benefit {{n}}',
  icon: 'Icon',
  bulletTitle: 'Title',
  bulletText: 'Text',
  addBenefit: 'Add benefit',
  footer: 'Footer',
  footerHelp: 'Legal and contact details at the bottom of the sign-in page.',
  footer1: 'Footer · line 1',
  footer2: 'Footer · line 2',
  colors: 'Sign-in colors',
  colorsHelp: 'Pick a ready-made background or a base color; we generate the gradient for you.',
  baseColor: 'Background base color',
  accentColor: 'Accent color',
  accentHelp: 'Highlights the second part of the brand name and colors the "Sign in" button; if it is very light, the button adjusts itself to stay readable.',
  manualGradient: 'Adjust the gradient manually',
  bgFrom: 'Start background',
  bgMid: 'Middle background',
  bgTo: 'End background',
  accent: 'Accent',
  defaultPh: 'Default',
  preview: 'Preview',
  previewHelp: 'This is how the customer sign-in screen will look; it updates as you edit but is only published when you click Save.',
}, true, true);

const KEY = 'portal.login_branding';
const ICONS = ['shield', 'card', 'restore', 'globe', 'server', 'lock', 'clock', 'cloud', 'key', 'wallet', 'receipt', 'refresh', 'chart', 'check', 'mail', 'database', 'building', 'users', 'user', 'home', 'bell', 'archive', 'file', 'funnel', 'search', 'sliders', 'browser', 'contract', 'activity'] as const;
// Nombres claros para el selector de ícono (el cliente no ve claves técnicas).
const ICON_KEYS: Record<typeof ICONS[number], string> = {
  shield: 'iconShield', card: 'iconCard', restore: 'iconRestore', globe: 'iconGlobe', server: 'iconServer', lock: 'iconLock',
  clock: 'iconClock', cloud: 'iconCloud', key: 'iconKey', wallet: 'iconWallet', receipt: 'iconReceipt', refresh: 'iconRefresh',
  chart: 'iconChart', check: 'iconCheck', mail: 'iconMail', database: 'iconDatabase', building: 'iconBuilding', users: 'iconUsers',
  user: 'iconUser', home: 'iconHome', bell: 'iconBell', archive: 'iconArchive', file: 'iconFile', funnel: 'iconFunnel',
  search: 'iconSearch', sliders: 'iconSliders', browser: 'iconBrowser', contract: 'iconContract', activity: 'iconActivity',
};
type Branding = {
  brand_name: string; logo_url: string | null; hero_title: string; hero_subtitle: string;
  bullets: { icon: typeof ICONS[number]; title: string; text: string }[];
  footer_line1: string; footer_line2: string;
  colors: { bg_from: string | null; bg_mid: string | null; bg_to: string | null; accent: string | null };
};
const DEFAULT: Branding = {
  brand_name: 'NubeConecta', logo_url: null,
  hero_title: 'Tu infraestructura en la nube, dominios y finanzas bajo control',
  hero_subtitle: 'Portal seguro para clientes corporativos de NubeConecta. Supervisa tus servidores, renueva dominios, paga facturas con comprobantes SUNAT y contacta a la guardia técnica 24/7.',
  bullets: [
    { icon: 'shield', title: 'Verificación en dos pasos', text: 'Recomendado: compatible con Google y Microsoft Authenticator.' },
    { icon: 'card', title: 'Pasarela de Pagos Cifrada', text: 'Cancela en soles (PEN) o dólares (USD) con tarjeta, PayPal o transferencia BCP/BBVA.' },
    { icon: 'restore', title: 'Respaldos Diarios Automatizados', text: 'Historial de 14 a 30 días con restauración asistida sin recargo adicional.' },
  ],
  footer_line1: 'NubeConecta · GRUPO DE SOLUCIONES CREATIVAS · RUC 20607431117', footer_line2: 'Soporte NOC: guardia@nubeconecta.pe',
  colors: { bg_from: null, bg_mid: null, bg_to: null, accent: null },
};
const isBranding = (value: unknown): value is Branding => !!value && typeof value === 'object' && !Array.isArray(value);
const HEX = /^#[\da-f]{6}$/i;
const COLOR_DEFAULTS: Record<keyof Branding['colors'], string> = { bg_from: '#17326b', bg_mid: '#0c1833', bg_to: '#060b18', accent: '#c9d8ff' };
// Fondos listos para el login: el usuario elige uno (o un color base) y
// generamos el degradado (inicial → medio → final) oscureciendo el color base.
const LOGIN_PRESETS: { name: string; base: string; accent: string }[] = [
  { name: 'presetNight', base: '#17326b', accent: '#c9d8ff' },
  { name: 'presetForest', base: '#10452f', accent: '#bfe9cf' },
  { name: 'presetPurple', base: '#3a2063', accent: '#e0ccff' },
  { name: 'presetTeal', base: '#0e4650', accent: '#bdeef0' },
  { name: 'presetWine', base: '#5c1230', accent: '#f2c7d6' },
  { name: 'presetGraphite', base: '#1f2a44', accent: '#cfd8ec' },
];
const gradientFrom = (base: string): Pick<Branding['colors'], 'bg_from' | 'bg_mid' | 'bg_to'> => ({ bg_from: base, bg_mid: mix(base, '#000000', 0.5), bg_to: mix(base, '#000000', 0.75) });

/** Divide el nombre para acentuar la 2.ª parte: por espacio, por mayúscula interna (NubeConecta) o, si no hay corte, todo el nombre. */
function splitBrand(name: string): [string, string] {
  const clean = name.trim();
  const words = clean.split(/\s+/);
  if (words.length > 1) return [words[0], ` ${words.slice(1).join(' ')}`];
  const camel = clean.search(/(?<=[a-záéíóúñ])[A-ZÁÉÍÓÚÑ]/);
  return camel > 0 ? [clean.slice(0, camel), clean.slice(camel)] : ['', clean];
}

function LoginPreview({ value }: { value: Branding }) {
  const [first, rest] = splitBrand(value.brand_name);
  const colors = value.colors;
  return <div style={{ background: `radial-gradient(ellipse at 20% 0%, ${colors.bg_from || '#17326b'} 0%, ${colors.bg_mid || '#0c1833'} 60%, ${colors.bg_to || '#060b18'} 100%)`, color: '#fff', padding: 28, borderRadius: 12, minHeight: 420, display: 'flex', flexDirection: 'column', justifyContent: 'space-between', gap: 24 }}>
    <div><div style={{ display: 'flex', alignItems: 'center', gap: 10, fontSize: 19, fontWeight: 800, marginBottom: 34 }}>{value.logo_url ? <img src={value.logo_url} alt={value.brand_name} style={{ height: 34, maxWidth: 150, objectFit: 'contain' }} /> : <span aria-hidden="true" style={{ fontSize: 32 }}>☁</span>}<span>{first ? <>{first}<span style={{ color: colors.accent || '#c9d8ff' }}>{rest}</span></> : value.brand_name}</span></div>
      <h2 style={{ fontSize: 25, lineHeight: 1.2, margin: '0 0 12px' }}>{value.hero_title}</h2><p style={{ color: '#9fb3d9', fontSize: 14, lineHeight: 1.55, margin: '0 0 20px' }}>{value.hero_subtitle}</p>
      <div style={{ display: 'grid', gap: 12 }}>{value.bullets.map((b, i) => <div key={i} style={{ display: 'flex', gap: 12, alignItems: 'flex-start' }}><span style={{ width: 34, height: 34, borderRadius: 9, display: 'grid', placeItems: 'center', background: 'rgba(255,255,255,.1)', flex: 'none' }}><Icon name={b.icon} /></span><div><b style={{ display: 'block', fontSize: 13 }}>{b.title}</b><small style={{ color: '#aabbd6' }}>{b.text}</small></div></div>)}</div>
    </div><div style={{ borderTop: '1px solid rgba(255,255,255,.15)', paddingTop: 12, color: '#9fb3d9', fontSize: 11, display: 'grid', gap: 4 }}><span>{value.footer_line1}</span><span>{value.footer_line2}</span></div>
  </div>;
}

/** Selector visual de ícono: muestra el ícono elegido con su nombre en español y una cuadrícula para cambiarlo. */
function IconPicker({ value, disabled, onChange }: { value: typeof ICONS[number]; disabled: boolean; onChange: (icon: typeof ICONS[number]) => void }) {
  const { t } = useTranslation(NS);
  return <details className="icon-picker">
    <summary><span className="ip-cur"><Icon name={value} /></span>{t(ICON_KEYS[value])}<Icon name="cr" className="ip-chev" /></summary>
    <div className="ip-grid">{ICONS.map((icon) => <button key={icon} type="button" className={`ip-opt${icon === value ? ' on' : ''}`} disabled={disabled} title={t(ICON_KEYS[icon])} onClick={(e) => { onChange(icon); const d = e.currentTarget.closest('details'); if (d) (d as HTMLDetailsElement).open = false; }}><Icon name={icon} /><span>{t(ICON_KEYS[icon])}</span></button>)}</div>
  </details>;
}

/** Contador de caracteres; avisa (color) al acercarse al límite. */
function CharCount({ value, max }: { value: string; max: number }) {
  return <small className={`char-count${value.length > max * 0.9 ? ' near' : ''}`}>{value.length}/{max}</small>;
}

export default function AccesoPortalView(_props: ViewProps) {
  const { t } = useTranslation(NS);
  const can = useCan();
  const { toast } = useApp();
  const canView = can('settings.setting.view');
  const canEdit = can('settings.setting.update');
  const [loading, setLoading] = useState(true);
  const [busy, setBusy] = useState(false);
  const [uploading, setUploading] = useState(false);
  const [detail, setDetail] = useState<SettingDetail | null>(null);
  const [value, setValue] = useState<Branding>(DEFAULT);
  const [error, setError] = useState('');

  async function load() {
    if (!canView && !canEdit) { setLoading(false); return; }
    setLoading(true); setError('');
    try {
      const result = await hub.settings.settings.get(KEY);
      const override = result.values?.find((row) => row.scope_type === 'global');
      setDetail(result);
      const source = override?.value ?? result.default;
      setValue(isBranding(source) ? { ...DEFAULT, ...source, bullets: Array.isArray(source.bullets) ? source.bullets as Branding['bullets'] : DEFAULT.bullets, colors: { ...DEFAULT.colors, ...(source.colors as Branding['colors'] | undefined) } } : DEFAULT);
    } catch (e) { setError(errorText(e)); }
    finally { setLoading(false); }
  }
  useEffect(() => { void load(); }, [canView, canEdit]);
  const setColor = (key: keyof Branding['colors'], raw: string) => setValue((old) => ({ ...old, colors: { ...old.colors, [key]: raw ? raw : null } }));
  const updateBullet = (index: number, patch: Partial<Branding['bullets'][number]>) => setValue((old) => ({ ...old, bullets: old.bullets.map((item, i) => i === index ? { ...item, ...patch } : item) }));
  const save = async () => {
    const clean: Branding = { ...value, brand_name: value.brand_name.trim(), logo_url: value.logo_url?.trim() || null, hero_title: value.hero_title.trim(), hero_subtitle: value.hero_subtitle.trim(), footer_line1: value.footer_line1.trim(), footer_line2: value.footer_line2.trim(), bullets: value.bullets.map((b) => ({ ...b, title: b.title.trim(), text: b.text.trim() })) };
    const emptyBullet = clean.bullets.findIndex((b) => !b.title || !b.text);
    const problem = !clean.brand_name ? t('needName')
      : !clean.hero_title ? t('needTitle')
      : clean.bullets.length < 1 ? t('needBullet')
      : emptyBullet >= 0 ? t('needBulletFields', { n: emptyBullet + 1 })
      : null;
    if (problem) { toast(t('missingData'), problem, 'err'); return; }
    if (clean.logo_url) { try { const parsed = new URL(clean.logo_url); if (!['http:', 'https:'].includes(parsed.protocol)) throw new Error(); } catch { toast(t('badLogoUrl'), t('badLogoUrlText'), 'err'); return; } }
    if (Object.values(clean.colors).some((color) => color !== null && !HEX.test(color))) { toast(t('badColor'), t('badColorText'), 'err'); return; }
    setBusy(true);
    try {
      const version = detail?.values?.find((row) => row.scope_type === 'global')?.version;
      await hub.settings.settings.put(KEY, { scope_type: 'global', value: clean as unknown as SettingValue, ...(version == null ? {} : { version }) });
      setValue(clean); toast(t('saved'), t('savedText')); await load();
    } catch (e) {
      if (isProblem(e) && e.status === 409) { toast(t('versionConflict'), t('versionConflictText'), 'err'); await load(); }
      else toast(t('saveFailed'), errorText(e), 'err');
    } finally { setBusy(false); }
  };
  const uploadLogo = async (file: File | undefined) => {
    if (!file) return;
    if (!['image/png', 'image/jpeg', 'image/webp'].includes(file.type)) { toast(t('badFormat'), t('badFormatText'), 'err'); return; }
    if (file.size > 10 * 1024 * 1024) { toast(t('tooBig'), t('tooBigText'), 'err'); return; }
    setUploading(true);
    try {
      const fd = new FormData();
      fd.append('file', file);
      const res = await hub.http.post<{ url: string }>('/admin/branding/logo', fd);
      setValue((old) => ({ ...old, logo_url: res.url }));
      toast(t('logoUploaded'), t('logoUploadedText'));
    } catch (e) { toast(t('logoUploadFailed'), errorText(e), 'err'); }
    finally { setUploading(false); }
  };
  const change = (key: keyof Branding, next: string) => setValue((old) => ({ ...old, [key]: next }));
  const curBase = value.colors.bg_from ?? COLOR_DEFAULTS.bg_from;
  const curAccent = value.colors.accent ?? COLOR_DEFAULTS.accent;
  const applyBase = (base: string) => setValue((old) => ({ ...old, colors: { ...old.colors, ...gradientFrom(base) } }));
  const applyPreset = (p: typeof LOGIN_PRESETS[number]) => setValue((old) => ({ ...old, colors: { ...gradientFrom(p.base), accent: p.accent } }));

  return <>
    <PageHead crumbs={[[ t('crumbSettings'), 'ajustes' ], [ t('title'), 'acceso-portal' ]]} title={t('title')} sub={t('sub')} actions={<><button className="btn" type="button" onClick={() => { setValue(DEFAULT); toast(t('defaultsLoaded'), t('defaultsLoadedText')); }} disabled={!canEdit || busy || loading}><Icon name="restore" />{t('restoreDefaults')}</button><button className="btn primary" type="button" onClick={() => void save()} disabled={!canEdit || busy || loading}><Icon name="check" />{t('save')}</button></>} />
    {!canEdit ? <Note kind="warn" icon="lock">{t('needPermission')}</Note> : null}
    {loading ? <Skeleton rows={6} /> : error ? <Note kind="warn" role="alert">{t('loadError')} {error} <button className="btn sm" type="button" onClick={() => void load()}>{t('retry')}</button></Note> : <div className="grid g-2">
      <section className="card"><div className="card-b"><div className="form-grid">
        <div className="field full"><b>{t('brand')}</b><p className="sub" style={{ margin: 0 }}>{t('brandHelp')}</p></div>
        <label className="field">{t('brandName')}<input className="input" maxLength={80} value={value.brand_name} disabled={!canEdit || busy} onChange={(e) => change('brand_name', e.target.value)} /></label>
        <div className="field">{t('logoOptional')}
          <div style={{ display: 'flex', alignItems: 'center', gap: 10, flexWrap: 'wrap', marginTop: 4 }}>
            {value.logo_url ? <img src={value.logo_url} alt={t('currentLogo')} style={{ height: 36, maxWidth: 160, objectFit: 'contain', background: 'rgba(255,255,255,.06)', borderRadius: 6, padding: '2px 6px' }} /> : <span className="sub">{t('noImage')}</span>}
            <label className="btn sm" style={{ cursor: canEdit && !busy && !uploading ? 'pointer' : 'default', margin: 0 }}>
              <Icon name="upload" />{uploading ? t('uploading') : value.logo_url ? t('changeImage') : t('uploadImage')}
              <input type="file" accept="image/png,image/jpeg,image/webp" hidden disabled={!canEdit || busy || uploading} onChange={(e) => { void uploadLogo(e.target.files?.[0]); e.currentTarget.value = ''; }} />
            </label>
            {value.logo_url ? <button type="button" className="btn sm" disabled={!canEdit || busy || uploading} onClick={() => setValue((old) => ({ ...old, logo_url: null }))}>{t('remove')}</button> : null}
          </div>
          <small className="sub">{t('logoHelp')}</small>
        </div>
        <div className="field full" style={{ marginTop: 8 }}><b>{t('welcome')}</b><p className="sub" style={{ margin: 0 }}>{t('welcomeHelp')}</p></div>
        <label className="field full">{t('heroTitle')}<input className="input" maxLength={180} value={value.hero_title} disabled={!canEdit || busy} onChange={(e) => change('hero_title', e.target.value)} /><CharCount value={value.hero_title} max={180} /></label>
        <label className="field full">{t('heroSubtitle')}<textarea className="input" rows={3} maxLength={600} value={value.hero_subtitle} disabled={!canEdit || busy} onChange={(e) => change('hero_subtitle', e.target.value)} /><CharCount value={value.hero_subtitle} max={600} /></label>
        <div className="field full" style={{ marginTop: 8 }}><b>{t('benefits')}</b><p className="sub" style={{ margin: 0 }}>{t('benefitsHelp')}</p>
          {value.bullets.map((bullet, index) => <div key={index} className="bullet-card">
            <div className="bc-head"><b>{t('benefitN', { n: index + 1 })}</b><button className="btn sm" type="button" disabled={!canEdit || busy || value.bullets.length <= 1} onClick={() => setValue((old) => ({ ...old, bullets: old.bullets.filter((_, i) => i !== index) }))}>{t('remove')}</button></div>
            <div className="bc-body">
              <label className="field">{t('icon')}<IconPicker value={bullet.icon} disabled={!canEdit || busy} onChange={(icon) => updateBullet(index, { icon })} /></label>
              <div style={{ display: 'grid', gap: 10 }}>
                <label className="field">{t('bulletTitle')}<input className="input" maxLength={80} value={bullet.title} disabled={!canEdit || busy} onChange={(e) => updateBullet(index, { title: e.target.value })} /><CharCount value={bullet.title} max={80} /></label>
                <label className="field">{t('bulletText')}<input className="input" maxLength={220} value={bullet.text} disabled={!canEdit || busy} onChange={(e) => updateBullet(index, { text: e.target.value })} /><CharCount value={bullet.text} max={220} /></label>
              </div>
            </div>
          </div>)}
          {value.bullets.length < 4 ? <button className="btn sm" type="button" disabled={!canEdit || busy} style={{ marginTop: 10 }} onClick={() => setValue((old) => ({ ...old, bullets: [...old.bullets, { icon: 'check', title: '', text: '' }] }))}><Icon name="plus" />{t('addBenefit')}</button> : null}</div>
        <div className="field full" style={{ marginTop: 8 }}><b>{t('footer')}</b><p className="sub" style={{ margin: 0 }}>{t('footerHelp')}</p></div>
        <label className="field">{t('footer1')}<input className="input" maxLength={180} value={value.footer_line1} disabled={!canEdit || busy} onChange={(e) => change('footer_line1', e.target.value)} /><CharCount value={value.footer_line1} max={180} /></label>
        <label className="field">{t('footer2')}<input className="input" maxLength={180} value={value.footer_line2} disabled={!canEdit || busy} onChange={(e) => change('footer_line2', e.target.value)} /><CharCount value={value.footer_line2} max={180} /></label>
        <div className="field full" style={{ marginTop: 8 }}><b>{t('colors')}</b><p className="sub" style={{ margin: '2px 0 8px' }}>{t('colorsHelp')}</p>
          <div className="theme-presets">{LOGIN_PRESETS.map((p) => { const on = curBase.toLowerCase() === p.base.toLowerCase(); return <button key={p.name} type="button" className={`theme-preset${on ? ' on' : ''}`} disabled={!canEdit || busy} onClick={() => applyPreset(p)}><span className="tp-grad" style={{ background: `linear-gradient(135deg, ${p.base}, ${mix(p.base, '#000000', 0.6)})` }} />{t(p.name)}</button>; })}</div>
        </div>
        <label className="field">{t('baseColor')}<div style={{ display: 'flex', gap: 8 }}><input type="color" aria-label={t('baseColor')} value={curBase} disabled={!canEdit || busy} onChange={(e) => applyBase(e.target.value)} /><input className="input mono" value={curBase} disabled={!canEdit || busy} onChange={(e) => { if (HEX.test(e.target.value)) applyBase(e.target.value); }} /></div></label>
        <label className="field">{t('accentColor')}<div style={{ display: 'flex', gap: 8 }}><input type="color" aria-label={t('accentColor')} value={curAccent} disabled={!canEdit || busy} onChange={(e) => setColor('accent', e.target.value)} /><input className="input mono" value={curAccent} disabled={!canEdit || busy} onChange={(e) => setColor('accent', e.target.value || '')} /></div><small className="sub">{t('accentHelp')}</small></label>
        <details className="theme-adv"><summary>{t('manualGradient')}</summary><div className="form-grid" style={{ marginTop: 10 }}>{([['bg_from', t('bgFrom')], ['bg_mid', t('bgMid')], ['bg_to', t('bgTo')], ['accent', t('accent')]] as const).map(([key, label]) => <label className="field" key={key}>{label}<div style={{ display: 'flex', gap: 8 }}><input type="color" aria-label={label} value={value.colors[key] ?? COLOR_DEFAULTS[key]} disabled={!canEdit || busy} onChange={(e) => setColor(key, e.target.value)} /><input className="input" placeholder={t('defaultPh')} value={value.colors[key] ?? ''} maxLength={7} disabled={!canEdit || busy} onChange={(e) => setColor(key, e.target.value || '')} /></div></label>)}</div></details>
      </div></div></section>
      <section aria-label={t('preview')}><h2 className="sec" style={{ margin: '0 0 4px' }}>{t('preview')}</h2><p className="sub" style={{ margin: '0 0 12px' }}>{t('previewHelp')}</p><LoginPreview value={value} /></section>
    </div>}
  </>;
}
