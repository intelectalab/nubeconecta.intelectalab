import { useEffect, useState } from 'react';
import { isProblem, type SettingDetail, type SettingValue } from '@hub/api';
import { Icon } from '@hub/ui';
import { useApp } from '../../app/context';
import type { ViewProps } from '../../app/routes';
import { hub } from '../../auth/client';
import { mix } from '../../data/format';
import { Note, PageHead, Skeleton } from '../../components/ui';
import { errorText, useCan } from './clientes/shared';

const KEY = 'portal.login_branding';
const ICONS = ['shield', 'card', 'restore', 'globe', 'server', 'lock', 'clock', 'cloud', 'key', 'wallet', 'receipt', 'refresh', 'chart', 'check', 'mail', 'database', 'building', 'users', 'user', 'home', 'bell', 'archive', 'file', 'funnel', 'search', 'sliders', 'browser', 'contract', 'activity'] as const;
// Nombres claros en español para el selector de ícono (el cliente no ve claves técnicas).
const ICON_LABELS: Record<typeof ICONS[number], string> = {
  shield: 'Seguridad', card: 'Pago', restore: 'Restaurar', globe: 'Web', server: 'Servidor', lock: 'Candado',
  clock: 'Reloj', cloud: 'Nube', key: 'Llave', wallet: 'Billetera', receipt: 'Recibo', refresh: 'Actualizar',
  chart: 'Gráfico', check: 'Visto', mail: 'Correo', database: 'Datos', building: 'Empresa', users: 'Equipo',
  user: 'Usuario', home: 'Inicio', bell: 'Avisos', archive: 'Archivo', file: 'Documento', funnel: 'Filtro',
  search: 'Búsqueda', sliders: 'Ajustes', browser: 'Navegador', contract: 'Contrato', activity: 'Actividad',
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
  { name: 'Azul noche', base: '#17326b', accent: '#c9d8ff' },
  { name: 'Verde bosque', base: '#10452f', accent: '#bfe9cf' },
  { name: 'Morado real', base: '#3a2063', accent: '#e0ccff' },
  { name: 'Teal profundo', base: '#0e4650', accent: '#bdeef0' },
  { name: 'Vino', base: '#5c1230', accent: '#f2c7d6' },
  { name: 'Grafito', base: '#1f2a44', accent: '#cfd8ec' },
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
  return <details className="icon-picker">
    <summary><span className="ip-cur"><Icon name={value} /></span>{ICON_LABELS[value]}<Icon name="cr" className="ip-chev" /></summary>
    <div className="ip-grid">{ICONS.map((icon) => <button key={icon} type="button" className={`ip-opt${icon === value ? ' on' : ''}`} disabled={disabled} title={ICON_LABELS[icon]} onClick={(e) => { onChange(icon); const d = e.currentTarget.closest('details'); if (d) (d as HTMLDetailsElement).open = false; }}><Icon name={icon} /><span>{ICON_LABELS[icon]}</span></button>)}</div>
  </details>;
}

/** Contador de caracteres; avisa (color) al acercarse al límite. */
function CharCount({ value, max }: { value: string; max: number }) {
  return <small className={`char-count${value.length > max * 0.9 ? ' near' : ''}`}>{value.length}/{max}</small>;
}

export default function AccesoPortalView(_props: ViewProps) {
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
    const problem = !clean.brand_name ? 'Escriba el nombre de la marca.'
      : !clean.hero_title ? 'Escriba el título principal.'
      : clean.bullets.length < 1 ? 'Agregue al menos un beneficio.'
      : emptyBullet >= 0 ? `Complete el título y el texto del beneficio ${emptyBullet + 1}.`
      : null;
    if (problem) { toast('Faltan datos', problem, 'err'); return; }
    if (clean.logo_url) { try { const parsed = new URL(clean.logo_url); if (!['http:', 'https:'].includes(parsed.protocol)) throw new Error(); } catch { toast('URL de logo inválida', 'Use una URL http o https.', 'err'); return; } }
    if (Object.values(clean.colors).some((color) => color !== null && !HEX.test(color))) { toast('Color inválido', 'Use el formato hexadecimal #rrggbb.', 'err'); return; }
    setBusy(true);
    try {
      const version = detail?.values?.find((row) => row.scope_type === 'global')?.version;
      await hub.settings.settings.put(KEY, { scope_type: 'global', value: clean as unknown as SettingValue, ...(version == null ? {} : { version }) });
      setValue(clean); toast('Acceso del portal guardado', 'El branding global se actualizó.'); await load();
    } catch (e) {
      if (isProblem(e) && e.status === 409) { toast('Conflicto de versión', 'Se recargó la configuración; revise los cambios y vuelva a guardar.', 'err'); await load(); }
      else toast('No se pudo guardar', errorText(e), 'err');
    } finally { setBusy(false); }
  };
  const uploadLogo = async (file: File | undefined) => {
    if (!file) return;
    if (!['image/png', 'image/jpeg', 'image/webp'].includes(file.type)) { toast('Formato no válido', 'Use una imagen PNG, JPG o WebP.', 'err'); return; }
    if (file.size > 10 * 1024 * 1024) { toast('Imagen muy grande', 'El logo debe pesar menos de 10 MB.', 'err'); return; }
    setUploading(true);
    try {
      const fd = new FormData();
      fd.append('file', file);
      const res = await hub.http.post<{ url: string }>('/admin/branding/logo', fd);
      setValue((old) => ({ ...old, logo_url: res.url }));
      toast('Logo subido', 'Recuerde pulsar «Guardar» para publicarlo en el login.');
    } catch (e) { toast('No se pudo subir el logo', errorText(e), 'err'); }
    finally { setUploading(false); }
  };
  const change = (key: keyof Branding, next: string) => setValue((old) => ({ ...old, [key]: next }));
  const curBase = value.colors.bg_from ?? COLOR_DEFAULTS.bg_from;
  const curAccent = value.colors.accent ?? COLOR_DEFAULTS.accent;
  const applyBase = (base: string) => setValue((old) => ({ ...old, colors: { ...old.colors, ...gradientFrom(base) } }));
  const applyPreset = (p: typeof LOGIN_PRESETS[number]) => setValue((old) => ({ ...old, colors: { ...gradientFrom(p.base), accent: p.accent } }));

  return <>
    <PageHead crumbs={[[ 'Configuración', 'ajustes' ], [ 'Acceso del portal', 'acceso-portal' ]]} title="Acceso del portal" sub="Diseño de la pantalla de acceso (login) de clientes: marca, textos y colores. Los colores de marca del portal y el panel se ajustan en «Apariencia»." actions={<><button className="btn" type="button" onClick={() => { setValue(DEFAULT); toast('Valores por defecto cargados', 'Revise la vista previa y pulse Guardar para publicarlos, o recargue para descartar.'); }} disabled={!canEdit || busy || loading}><Icon name="restore" />Restaurar predeterminados</button><button className="btn primary" type="button" onClick={() => void save()} disabled={!canEdit || busy || loading}><Icon name="check" />Guardar</button></>} />
    {!canEdit ? <Note kind="warn" icon="lock">La edición requiere el permiso settings.setting.update.</Note> : null}
    {loading ? <Skeleton rows={6} /> : error ? <Note kind="warn" role="alert">No se pudo cargar la configuración: {error} <button className="btn sm" type="button" onClick={() => void load()}>Reintentar</button></Note> : <div className="grid g-2">
      <section className="card"><div className="card-b"><div className="form-grid">
        <div className="field full"><b>Marca</b><p className="sub" style={{ margin: 0 }}>Se muestra en la esquina superior del login. En el nombre, la segunda palabra (o la segunda parte, p. ej. «Nube|Conecta») se resalta con el color de acento.</p></div>
        <label className="field">Nombre de marca<input className="input" maxLength={80} value={value.brand_name} disabled={!canEdit || busy} onChange={(e) => change('brand_name', e.target.value)} /></label>
        <div className="field">Logo (opcional)
          <div style={{ display: 'flex', alignItems: 'center', gap: 10, flexWrap: 'wrap', marginTop: 4 }}>
            {value.logo_url ? <img src={value.logo_url} alt="Logo actual" style={{ height: 36, maxWidth: 160, objectFit: 'contain', background: 'rgba(255,255,255,.06)', borderRadius: 6, padding: '2px 6px' }} /> : <span className="sub">Aún sin imagen.</span>}
            <label className="btn sm" style={{ cursor: canEdit && !busy && !uploading ? 'pointer' : 'default', margin: 0 }}>
              <Icon name="upload" />{uploading ? 'Subiendo…' : value.logo_url ? 'Cambiar imagen' : 'Subir imagen'}
              <input type="file" accept="image/png,image/jpeg,image/webp" hidden disabled={!canEdit || busy || uploading} onChange={(e) => { void uploadLogo(e.target.files?.[0]); e.currentTarget.value = ''; }} />
            </label>
            {value.logo_url ? <button type="button" className="btn sm" disabled={!canEdit || busy || uploading} onClick={() => setValue((old) => ({ ...old, logo_url: null }))}>Quitar</button> : null}
          </div>
          <small className="sub">PNG, JPG o WebP, hasta 10 MB. Se sube al elegir el archivo; publícalo con «Guardar».</small>
        </div>
        <div className="field full" style={{ marginTop: 8 }}><b>Mensaje de bienvenida</b><p className="sub" style={{ margin: 0 }}>Texto principal que ve el cliente antes de iniciar sesión.</p></div>
        <label className="field full">Título principal<input className="input" maxLength={180} value={value.hero_title} disabled={!canEdit || busy} onChange={(e) => change('hero_title', e.target.value)} /><CharCount value={value.hero_title} max={180} /></label>
        <label className="field full">Subtítulo<textarea className="input" rows={3} maxLength={600} value={value.hero_subtitle} disabled={!canEdit || busy} onChange={(e) => change('hero_subtitle', e.target.value)} /><CharCount value={value.hero_subtitle} max={600} /></label>
        <div className="field full" style={{ marginTop: 8 }}><b>Beneficios</b><p className="sub" style={{ margin: 0 }}>De 1 a 4 puntos destacados con ícono, título y descripción corta.</p>
          {value.bullets.map((bullet, index) => <div key={index} className="bullet-card">
            <div className="bc-head"><b>Beneficio {index + 1}</b><button className="btn sm" type="button" disabled={!canEdit || busy || value.bullets.length <= 1} onClick={() => setValue((old) => ({ ...old, bullets: old.bullets.filter((_, i) => i !== index) }))}>Quitar</button></div>
            <div className="bc-body">
              <label className="field">Ícono<IconPicker value={bullet.icon} disabled={!canEdit || busy} onChange={(icon) => updateBullet(index, { icon })} /></label>
              <div style={{ display: 'grid', gap: 10 }}>
                <label className="field">Título<input className="input" maxLength={80} value={bullet.title} disabled={!canEdit || busy} onChange={(e) => updateBullet(index, { title: e.target.value })} /><CharCount value={bullet.title} max={80} /></label>
                <label className="field">Texto<input className="input" maxLength={220} value={bullet.text} disabled={!canEdit || busy} onChange={(e) => updateBullet(index, { text: e.target.value })} /><CharCount value={bullet.text} max={220} /></label>
              </div>
            </div>
          </div>)}
          {value.bullets.length < 4 ? <button className="btn sm" type="button" disabled={!canEdit || busy} style={{ marginTop: 10 }} onClick={() => setValue((old) => ({ ...old, bullets: [...old.bullets, { icon: 'check', title: '', text: '' }] }))}><Icon name="plus" />Agregar beneficio</button> : null}</div>
        <div className="field full" style={{ marginTop: 8 }}><b>Pie de página</b><p className="sub" style={{ margin: 0 }}>Datos legales y de contacto al final del login.</p></div>
        <label className="field">Pie de página · línea 1<input className="input" maxLength={180} value={value.footer_line1} disabled={!canEdit || busy} onChange={(e) => change('footer_line1', e.target.value)} /><CharCount value={value.footer_line1} max={180} /></label>
        <label className="field">Pie de página · línea 2<input className="input" maxLength={180} value={value.footer_line2} disabled={!canEdit || busy} onChange={(e) => change('footer_line2', e.target.value)} /><CharCount value={value.footer_line2} max={180} /></label>
        <div className="field full" style={{ marginTop: 8 }}><b>Colores del acceso</b><p className="sub" style={{ margin: '2px 0 8px' }}>Elige un fondo listo o un color base; generamos el degradado por ti.</p>
          <div className="theme-presets">{LOGIN_PRESETS.map((p) => { const on = curBase.toLowerCase() === p.base.toLowerCase(); return <button key={p.name} type="button" className={`theme-preset${on ? ' on' : ''}`} disabled={!canEdit || busy} onClick={() => applyPreset(p)}><span className="tp-grad" style={{ background: `linear-gradient(135deg, ${p.base}, ${mix(p.base, '#000000', 0.6)})` }} />{p.name}</button>; })}</div>
        </div>
        <label className="field">Color base del fondo<div style={{ display: 'flex', gap: 8 }}><input type="color" aria-label="Color base del fondo" value={curBase} disabled={!canEdit || busy} onChange={(e) => applyBase(e.target.value)} /><input className="input mono" value={curBase} disabled={!canEdit || busy} onChange={(e) => { if (HEX.test(e.target.value)) applyBase(e.target.value); }} /></div></label>
        <label className="field">Color de acento<div style={{ display: 'flex', gap: 8 }}><input type="color" aria-label="Color de acento" value={curAccent} disabled={!canEdit || busy} onChange={(e) => setColor('accent', e.target.value)} /><input className="input mono" value={curAccent} disabled={!canEdit || busy} onChange={(e) => setColor('accent', e.target.value || '')} /></div><small className="sub">Resalta la 2.ª parte del nombre de la marca y colorea el botón «Ingresar»; si es muy claro, el botón se ajusta solo para mantener la legibilidad.</small></label>
        <details className="theme-adv"><summary>Ajustar el degradado manualmente</summary><div className="form-grid" style={{ marginTop: 10 }}>{([['bg_from', 'Fondo inicial'], ['bg_mid', 'Fondo medio'], ['bg_to', 'Fondo final'], ['accent', 'Acento']] as const).map(([key, label]) => <label className="field" key={key}>{label}<div style={{ display: 'flex', gap: 8 }}><input type="color" aria-label={label} value={value.colors[key] ?? COLOR_DEFAULTS[key]} disabled={!canEdit || busy} onChange={(e) => setColor(key, e.target.value)} /><input className="input" placeholder="Predeterminado" value={value.colors[key] ?? ''} maxLength={7} disabled={!canEdit || busy} onChange={(e) => setColor(key, e.target.value || '')} /></div></label>)}</div></details>
      </div></div></section>
      <section aria-label="Vista previa"><h2 className="sec" style={{ margin: '0 0 4px' }}>Vista previa</h2><p className="sub" style={{ margin: '0 0 12px' }}>Así se verá la pantalla de acceso de clientes; se actualiza mientras edita, pero solo se publica al pulsar Guardar.</p><LoginPreview value={value} /></section>
    </div>}
  </>;
}
