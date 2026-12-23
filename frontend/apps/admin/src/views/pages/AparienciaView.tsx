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

type Tokens = Record<string, unknown>;
const SURFACES: { id: BrandThemeSurface; label: string }[] = [
  { id: 'portal', label: 'Portal del cliente' }, { id: 'admin', label: 'Panel interno' }, { id: 'email', label: 'Correos' },
];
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
const MODES: { id: Mode; label: string }[] = [{ id: 'light', label: 'Claro' }, { id: 'dark', label: 'Oscuro' }];
const COLOR_HELP: Record<string, string> = { primary: 'Botones y elementos activos', on_primary: 'Texto sobre el color primario', secondary: 'Apoyo y detalles', on_secondary: 'Texto sobre el secundario', accent: 'Resaltes y etiquetas', on_accent: 'Texto sobre el acento', background: 'Fondo de pantallas', text: 'Color del texto', text_muted: 'Texto secundario / notas' };
// Tipografías permitidas (brands.theme.allowed_fonts) para que guarde sin error.
const FONTS = ['Inter', 'Roboto', 'Open Sans', 'Montserrat', 'Source Sans 3'];
// Estilos listos: el usuario elige uno y ya; todos pasan el contraste WCAG.
const PRESETS: { name: string; primary: string; accent: string }[] = [
  { name: 'NubeConecta', primary: '#0056b2', accent: '#377f01' },
  { name: 'Azul profesional', primary: '#0a3fc4', accent: '#ef9c24' },
  { name: 'Verde confianza', primary: '#0f7a4f', accent: '#f0a92e' },
  { name: 'Morado moderno', primary: '#6b2fb3', accent: '#f25f9c' },
  { name: 'Rojo energía', primary: '#c62434', accent: '#2563eb' },
  { name: 'Turquesa fresco', primary: '#0d7490', accent: '#f59e0b' },
  { name: 'Grafito sobrio', primary: '#1f2a44', accent: '#e0683a' },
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
const NAV: Record<'portal' | 'admin', string[]> = { portal: ['Inicio', 'Servicios', 'Facturas', 'Soporte'], admin: ['Panel', 'Clientes', 'Facturación', 'Ajustes'] };
const full = (c: string, fallback: string) => {
  if (/^#[\da-f]{6}$/i.test(c)) return c;
  if (/^#[\da-f]{3}$/i.test(c)) return `#${c.slice(1).split('').map((x) => x + x).join('')}`;
  return fallback;
};

function Preview({ brand, tokens, surface, mode, logoUrl }: { brand: string; tokens: Tokens; surface: BrandThemeSurface; mode: Mode; logoUrl?: string }) {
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
      <MwBar>{`Asunto: Tu factura vence pronto · ${brand}`}</MwBar>
      <div className="mw-sec">
        <div className="mw-mailhead">{logo}</div>
        <h3 className="mw-h">Hola, Mariela</h3>
        <p style={{ margin: '0 0 10px' }}>Tu factura <b>F001-00128</b> por <b>S/ 212.40</b> vence el 15/12.</p>
        <span className="mw-b">Pagar ahora</span>
        <p className="mw-mut" style={{ margin: '12px 0 0' }}>Gracias por confiar en {brand}.</p>
      </div>
    </div>;
  }

  const isAdmin = surface === 'admin';
  const nav = NAV[isAdmin ? 'admin' : 'portal'];
  return <div className="mw" style={style}>
    <MwBar>{`${brand} · ${isAdmin ? 'Panel interno' : 'Portal del cliente'}`}</MwBar>
    <div className="mw-nav">{logo}<nav>{nav.map((n, i) => <span key={n} className={i === 0 ? 'on' : undefined}>{n}</span>)}<span className="mw-b sm">{isAdmin ? 'Nuevo' : 'Mi cuenta'}</span></nav></div>
    <div className="mw-hero">{isAdmin
      ? <><h2 className="mw-h">Resumen del día</h2><p>Tienes <b>3 tickets</b> por atender y <b>2 facturas</b> por vencer.</p><span className="mw-b">Nuevo cliente</span> <span className="mw-b o">Ver reportes</span></>
      : <><h2 className="mw-h">Hola, Mariela</h2><p>Tu factura por <b>S/ 212.40</b> vence pronto.</p><span className="mw-b">Pagar ahora</span> <span className="mw-b o">Ver detalle</span></>}
    </div>
    <div className="mw-sec">
      <div className="mp-cards">{isAdmin
        ? <><div><small className="mw-mut">Ingresos del mes</small><b>S/ 24,310</b></div><div><small className="mw-mut">Clientes activos</small><b>128</b></div></>
        : <><div><small className="mw-mut">Saldo pendiente</small><b>S/ 1,647.28</b></div><div><small className="mw-mut">Servicios activos</small><b>7</b></div></>}
        <div className="mw-plan hl"><span className="mw-tag">Recomendado</span><small className="mw-mut">{isAdmin ? 'Meta del mes' : 'Plan Pro'}</small><b className="mw-price"><span>S/</span>99<small>/mes</small></b></div>
      </div>
      <p className="mw-chiprow"><span className="mw-chip">En línea</span><a className="mw-link">Ver todo</a><span className="mw-mut">· apoyo y acento de tu marca</span></p>
    </div>
  </div>;
}

export default function AparienciaView({ param }: ViewProps) {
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
    try { await hub.brands.themes.create({ brand_id: selectedBrand.id, name: `${selectedBrand.name} · Tema` }); toast('Tema creado', selectedBrand.name); themeResult.reload(); }
    catch (e) { handleError(e, 'No se pudo crear el tema'); }
    finally { setBusy(false); }
  }
  async function newVersion() {
    if (!theme) return;
    setBusy(true);
    try { const created = await hub.brands.themes.createVersion(theme.id, { change_note: 'Nuevo borrador' }); setVersionId(created.id); themeResult.reload(); toast('Nueva versión creada', `v${created.version_number}`); }
    catch (e) { handleError(e, 'No se pudo crear la versión'); }
    finally { setBusy(false); }
  }
  async function save() {
    if (!version) return;
    setBusy(true);
    try { const updated = await hub.brands.versions.update(version.id, { version: version.version, tokens, surfaces, change_note: changeNote || null }); versionResult.setData(updated); themeResult.reload(); toast('Borrador guardado', `${selectedBrand?.name} · v${updated.version_number}`); }
    catch (e) { handleError(e, 'No se pudo guardar el borrador'); }
    finally { setBusy(false); }
  }
  async function checkContrast() {
    if (!version) return;
    setBusy(true);
    try { const saved = await hub.brands.versions.update(version.id, { version: version.version, tokens, surfaces, change_note: changeNote || null }); const checked = await hub.brands.versions.checkContrast(saved.id); versionResult.setData(checked); setReport(checked.contrast_report); themeResult.reload(); toast('Contraste verificado', `${checked.contrast_lowest_ratio ?? '—'}:1 mínimo`); }
    catch (e) { handleError(e, 'No se pudo verificar el contraste'); }
    finally { setBusy(false); }
  }
  async function makePreviewLink() {
    if (!version) return;
    setBusy(true);
    try { const saved = await hub.brands.versions.update(version.id, { version: version.version, tokens, surfaces, change_note: changeNote || null }); const link = await hub.brands.versions.previewLink(saved.id); setPreviewUrl(link.url); versionResult.setData({ ...saved, preview_expires_at: link.expires_at }); }
    catch (e) { handleError(e, 'No se pudo generar el enlace'); }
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
        toast('Ajusta el contraste', `${fails.length} combinación(es) de color no se leen bien. Prueba otro estilo o colores más contrastados y vuelve a aplicar.`, 'warn');
        return;
      }
      await hub.brands.versions.publish(checked.id);
      toast('Apariencia aplicada', `${selectedBrand?.name}: ya se ve en el portal del cliente.`);
      setVersionId('');
      reload();
    } catch (e) { handleError(e, 'No se pudo aplicar la apariencia'); }
    finally { setBusy(false); }
  }
  function revert(v: BrandThemeVersion) {
    dialogs.confirm({ title: 'Revertir versión', body: <p>Se creará y publicará una copia de la versión v{v.version_number}.</p>, okLabel: 'Revertir', onOk: async () => {
      setBusy(true); try { const restored = await hub.brands.versions.revert(v.id, `Reversión a v${v.version_number}`); setVersionId(restored.id); toast('Versión revertida y publicada', `v${restored.version_number}`); reload(); } catch (e) { handleError(e, 'No se pudo revertir'); } finally { setBusy(false); }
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
    <PageHead crumbs={[["Configuración", 'ajustes'], ['Apariencia', 'apariencia']]} title="Apariencia" sub="Colores y tipografía de marca (portal, panel y correos). El diseño de la pantalla de acceso de clientes se ajusta en «Acceso del portal»." actions={
      can('brands.theme.create') && theme ? <button className="btn" disabled={busy} onClick={() => void newVersion()}><Icon name="plus" size="sm" /> Nueva versión</button> : undefined
    } />
    {!canView ? <Note kind="warn">No tiene permiso para consultar temas de marca.</Note> : <>
      {brandsResult.error ? <Note kind="warn">No se pudieron cargar marcas: {errorText(brandsResult.error)} <button className="btn sm" onClick={brandsResult.reload}>Reintentar</button></Note> : null}
      <div className="card" style={{ marginBottom: 16 }}><div className="toolbar"><label className="field" style={{ minWidth: 240 }}>Marca<select className="select" value={brandId} onChange={(e) => { setBrandId(e.target.value); setVersionId(''); }}><option value="">Seleccione una marca</option>{brands.map((b) => <option key={b.id} value={b.id}>{b.name} ({b.code})</option>)}</select></label>
        <div className="field">Superficies donde se aplica<div className="seg" role="group" aria-label="Superficies del tema">{SURFACES.map((s) => <button key={s.id} type="button" disabled={version?.status !== 'draft' || !can('brands.theme.update')} aria-pressed={surfaces.includes(s.id)} onClick={() => setSurfaces((old) => old.includes(s.id) ? old.filter((x) => x !== s.id) : [...old, s.id])}>{s.label}</button>)}</div></div>
        {version ? <Chip kind={version.status === 'published' ? 'ok' : version.status === 'draft' ? 'warn' : 'neutral'}>{version.status === 'published' ? 'Publicado' : version.status === 'draft' ? 'Borrador' : 'Archivado'} · v{version.version_number}</Chip> : null}
      </div></div>
      {!can('brands.brand.view') ? <Note kind="warn">Falta el permiso brands.brand.view para cargar el selector.</Note> : null}
      {themeResult.loading ? <Skeleton variant="detail" rows={4} /> : themeResult.error ? <Note kind="warn">No se pudo cargar el tema: {errorText(themeResult.error)} <button className="btn sm" onClick={themeResult.reload}>Reintentar</button></Note>
        : !selectedBrand ? <Note>Seleccione una marca.</Note> : !theme ? <section className="card card-b"><Note>Esta marca aún no tiene tema.</Note>{can('brands.theme.create') ? <button className="btn primary" disabled={busy} onClick={() => void createTheme()}>Crear tema</button> : null}</section>
          : <>
            {versions.length ? <div className="card card-b" style={{ display: 'flex', gap: 8, flexWrap: 'wrap', marginBottom: 16 }}><b>Versiones:</b>{versions.map((v) => <button key={v.id} className={`btn sm ${v.id === versionId ? 'primary' : ''}`} onClick={() => setVersionId(v.id)}>v{v.version_number} · {v.status}</button>)}</div> : null}
            {!versions.length && !version ? <section className="card card-b"><Note>El tema todavía no tiene versiones.</Note>{can('brands.theme.create') ? <button className="btn primary" disabled={busy} onClick={() => void newVersion()}>Crear primera versión</button> : null}</section> : null}
            {version ? <div className="grid g-2"><section className="card" aria-label="Editor de apariencia"><div className="card-b" style={{ paddingTop: 16 }}>
              <div className="form-grid">
                {!hasColors ? <div className="field full">
                  <b>Elige un punto de partida</b>
                  <p className="sub" style={{ margin: '2px 0 10px' }}>Toca un estilo y, si quieres, cámbiale el color. Ajustamos el contraste y el modo oscuro por ti.</p>
                  <div className="theme-presets">{PRESETS.map((p) => <button key={p.name} type="button" className="theme-preset" disabled={!editable} onClick={() => applySimple(p.primary, p.accent, curFont)}><span className="tp-sw"><i style={{ background: p.primary }} /><i style={{ background: p.accent }} /></span>{p.name}</button>)}</div>
                </div> : <>
                  <div className="field full">
                    <b>Estilo</b>
                    <p className="sub" style={{ margin: '2px 0 8px' }}>Un estilo listo, o ajusta tus colores abajo; el resto se calcula solo.</p>
                    <div className="theme-presets">{PRESETS.map((p) => { const on = curPrimary.toLowerCase() === p.primary.toLowerCase() && curAccent.toLowerCase() === p.accent.toLowerCase(); return <button key={p.name} type="button" className={`theme-preset${on ? ' on' : ''}`} disabled={!editable} onClick={() => applySimple(p.primary, p.accent, curFont)}><span className="tp-sw"><i style={{ background: p.primary }} /><i style={{ background: p.accent }} /></span>{p.name}</button>; })}</div>
                  </div>
                  <div className="field full"><b>Tus colores</b><div className="form-grid" style={{ marginTop: 6 }}>
                    <label className="field"><span>Color principal <small className="sub">· botones y enlaces</small></span><div className="colorf"><input type="color" value={curPrimary} disabled={!editable} onChange={(e) => applySimple(e.target.value, curAccent, curFont)} aria-label="Color principal" /><input className="input mono" value={curPrimary} disabled={!editable} onChange={(e) => applySimple(full(e.target.value, curPrimary), curAccent, curFont)} /></div>{!okContrast(bestFg(curPrimary), curPrimary) ? <small className="sub" style={{ color: '#a01919' }}>Contraste bajo; prueba un tono más oscuro.</small> : null}</label>
                    <label className="field"><span>Color de acento <small className="sub">· resaltes y etiquetas</small></span><div className="colorf"><input type="color" value={curAccent} disabled={!editable} onChange={(e) => applySimple(curPrimary, e.target.value, curFont)} aria-label="Color de acento" /><input className="input mono" value={curAccent} disabled={!editable} onChange={(e) => applySimple(curPrimary, full(e.target.value, curAccent), curFont)} /></div>{!okContrast(bestFg(curAccent), curAccent) ? <small className="sub" style={{ color: '#a01919' }}>Contraste bajo; prueba un tono más intenso.</small> : null}</label>
                  </div></div>
                  <label className="field full"><span>Tipografía</span><select className="select" value={curFont} disabled={!editable} onChange={(e) => applySimple(curPrimary, curAccent, e.target.value)}>{FONTS.map((f) => <option key={f} value={f}>{f}</option>)}</select></label>
                  <details className="theme-adv"><summary>Opciones avanzadas (ajustar cada color)</summary><div className="form-grid" style={{ marginTop: 10 }}>{(['light', 'dark'] as const).map((m) => { const group = colorFields.filter((f) => f.path[1] === m); return group.length ? <div className="field full" key={m}><b>Colores · modo {m === 'light' ? 'claro' : 'oscuro'}</b><div className="form-grid">{group.map(({ path, value }) => <label className="field" key={path.join('.')}><span>{title(path[path.length - 1])}{COLOR_HELP[path[path.length - 1]] ? <small className="sub"> · {COLOR_HELP[path[path.length - 1]]}</small> : null}</span><div className="colorf"><input type="color" value={full(value, '#000000')} disabled={!editable} onChange={(e) => setTokens(pathSet(tokens, path, e.target.value))} aria-label={path.join(' ')} /><input className="input mono" value={value} disabled={!editable} onChange={(e) => setTokens(pathSet(tokens, path, e.target.value))} /></div></label>)}</div></div> : null; })}</div></details>
                </>}
                <label className="field full">Nota del cambio (opcional, queda en el historial)<textarea className="input" rows={2} maxLength={2000} value={changeNote} disabled={version.status !== 'draft' || !can('brands.theme.update')} onChange={(e) => setChangeNote(e.target.value)} /></label>
                <div className="field full"><b>Logo</b><p className="sub">Mientras habilitamos la subida de imágenes, la vista previa usa el nombre de tu marca como logotipo. {version.logo_file_id ? <>Logo asociado: <code>{version.logo_file_id}</code></> : 'Aún sin imagen de logo.'}</p><div style={{ marginTop: 8 }}><b>Favicon</b> <span className="sub">{version.favicon_file_id ? <code>{version.favicon_file_id}</code> : 'sin favicon asociado'}</span></div></div>
              </div></div>
              {editable ? <div className="card-b" style={{ display: 'flex', gap: 10, alignItems: 'center', flexWrap: 'wrap', borderTop: '1px solid var(--border)' }}>
                {dirty ? <Chip kind="warn">Cambios sin guardar</Chip> : <span className="sub"><Icon name="check" size="sm" /> Todo guardado</span>}
                <span className="sub" style={{ marginLeft: 8 }}>«Guardar y aplicar» publica los colores para que se vean en el portal.</span>
                <div style={{ marginLeft: 'auto', display: 'flex', gap: 8, alignItems: 'center' }}>
                  <button className="btn sm ghost" disabled={busy} onClick={() => void checkContrast()}>Verificar contraste</button>
                  <button className="btn sm ghost" disabled={busy} onClick={() => void makePreviewLink()}>Vista previa</button>
                  <button className="btn" disabled={busy} onClick={() => void save()}>Guardar borrador</button>
                  {can('brands.theme.approve') ? <button className="btn primary" disabled={busy} onClick={() => void saveAndPublish()}><Icon name="upload" size="sm" /> Guardar y aplicar</button> : null}
                </div>
              </div> : null}
              <div className="card-h"><h2 className="sec">Contraste WCAG</h2>{version.contrast_lowest_ratio != null ? <span className="sub">Mínimo {version.contrast_min_ratio}:1 · menor {version.contrast_lowest_ratio}:1 · {fDateTime(version.contrast_checked_at)}</span> : <span className="sub">Aún no verificado</span>}</div>
              <div className="card-b">{report ? badPairs.length ? <Note kind="warn">{badPairs.length} pares no alcanzan el umbral configurado.</Note> : <Note>Todos los pares evaluados cumplen el umbral configurado.</Note> : null}<ul className="checks">{(report ?? []).map((p, i) => <li key={`${p.mode}-${p.foreground}-${i}`} className={p.passes ? 'ok' : 'no'}><Icon name={p.passes ? 'check' : 'tri'} size="sm" /><span>{p.mode}: {p.foreground} sobre {p.background}<small>{p.ratio}:1 · {p.foreground_color} / {p.background_color}</small></span></li>)}</ul>
                {previewUrl ? <div style={{ marginTop: 12 }}><Note>Enlace temporal válido hasta {fDateTime(version.preview_expires_at)}.</Note><ScBox code={previewUrl} label="Enlace de previsualización" /></div> : null}
              </div><div className="card-h"><h2 className="sec">Versiones anteriores</h2></div><ul className="rows">{versions.map((v) => <li key={v.id}><span className="swatch" style={{ background: ((v.tokens.colors as Record<string, Record<string, string>> | undefined)?.light?.primary) ?? '#999' }} /><div className="grow"><b>v{v.version_number} · {v.status}</b><small>{fDateTime(v.created_at)} · {v.change_note || 'Sin nota'}</small></div>{can('brands.theme.approve') && v.status === 'archived' ? <button className="btn sm" disabled={busy} onClick={() => revert(v)}>Revertir</button> : null}</li>)}</ul>
            </section><section className="stack" aria-label="Vista previa"><div><h3 className="fs">Vista previa</h3><p className="sub" style={{ margin: '0 0 8px' }}>Ejemplo con datos ficticios; refleja los colores que está editando, aunque aún no se hayan guardado.</p>
              <div className="toolbar" style={{ marginBottom: 8 }}>{activeSurfaces.length > 1 ? <div className="seg" role="group" aria-label="Superficie de la vista previa">{activeSurfaces.map((x) => <button key={x} type="button" aria-pressed={shownSurface === x} onClick={() => setPvSurface(x)}>{SURFACES.find((o) => o.id === x)?.label}</button>)}</div> : <Chip kind="neutral">{SURFACES.find((o) => o.id === shownSurface)?.label}</Chip>}
                <div className="seg" role="group" aria-label="Modo de la vista previa">{MODES.map((m) => <button key={m.id} type="button" aria-pressed={pvMode === m.id} onClick={() => setPvMode(m.id)}>{m.label}</button>)}</div></div>
              {!surfaces.length ? <p className="sub">Active al menos una superficie arriba para aplicar el tema.</p> : null}
              <Preview brand={selectedBrand.name} tokens={tokens} surface={shownSurface} mode={pvMode} /></div></section></div> : null}
          </>}
    </>}
  </>;
}
