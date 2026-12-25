/**
 * «Mi sitio» (#mi-sitio): la empresa elige una plantilla, escribe sus textos, ve cómo queda en computadora y en
 * celular, y publica. El público sigue viendo lo publicado hasta que vuelva a publicar. Los precios salen del catálogo.
 * Las imágenes se suben al elegirlas y se muestran al guardar el borrador.
 */
import { useState } from 'react';
import {
  type MySite,
  type MySiteContent,
  type MySiteField,
  type MySitePair,
  type MySiteTemplate,
  type MySiteValue,
  type SiteCodeBlock,
  type SiteCodeBlockInput,
  type SiteCodeBlockKind,
  type SiteCodeBlockPlacement,
} from '@hub/api';
import { useApp } from '../../app/context';
import type { ViewProps } from '../../app/routes';
import { Icon } from '../../components/Icon';
import { Chip, EmptyState, Note, PageHead, Skeleton, Switch } from '../../components/ui';
import { errorText, fDate, useLoad } from './clientes/shared';
import { useCan } from './configuracion/shared';
import { hub } from '../../auth/client';

const KIND_LABELS: Record<SiteCodeBlockKind, string> = { javascript: 'JavaScript', css: 'CSS (estilos)' };
const PLACEMENT_LABELS: Record<SiteCodeBlockPlacement, string> = {
  head: 'En el encabezado (<head>)',
  body_end: 'Al final de la página (antes de </body>)',
};

const mySite = hub.webConnector.mySite;

export default function MiSitioView(_props: ViewProps) {
  const res = useLoad(() => mySite.get(), []);
  const noSite = !!res.error && (res.error as { status?: number }).status === 404;

  return (
    <>
      <PageHead
        title="Mi sitio"
        sub="Elija un diseño, escriba sus textos y publique. Los planes y precios salen de su catálogo."
        actions={<><a className="btn sm" href="#ventas-en-linea">Ventas en línea</a><a className="btn sm" href="#apariencia">Colores</a></>}
      />
      {res.error
        ? noSite
          ? <TemplatePicker title="Elija cómo se verá su página" onChosen={res.reload} />
          : <div className="card"><div className="card-b"><Note kind="warn">No se pudo cargar: {errorText(res.error)} <button className="btn sm" onClick={res.reload}>Reintentar</button></Note></div></div>
        : res.loading || !res.data
          ? <div className="card"><div className="card-b"><Skeleton rows={6} /></div></div>
          : <Editor key={res.data.template_version_id} initial={res.data} onTemplate={res.reload} />}
    </>
  );
}

/** Construye el borrador editable combinando el contenido guardado con los valores por defecto del esquema. */
function initDraft(site: MySite): MySiteContent {
  const d: MySiteContent = {};
  for (const sec of site.schema) {
    d[sec.key] = {};
    for (const f of sec.campos) {
      const saved = site.content?.[sec.key]?.[f.key];
      d[sec.key][f.key] = saved !== undefined ? saved : f.default;
    }
  }
  return d;
}

/** Miniatura del diseño: dibuja su estilo y su portada, sin imágenes. */
function Mini({ design }: { design: MySiteTemplate['design'] }) {
  const dark = design.estilo === 'oscuro';
  const [bg, ink, soft, main] = dark ? ['#0f172a', '#e6ebf5', '#22304d', '#4c7dff'] : ['#ffffff', '#1c2536', '#e5ebf5', '#1d4fd7'];
  const r = { claro: 4, oscuro: 6, suave: 11, editorial: 0 }[design.estilo ?? 'claro'] ?? 4;
  const band = design.portada === 'franja';
  const mid = design.portada === 'centrada';
  const x = (w: number) => (mid ? 120 - w / 2 : 18);
  return (
    <svg viewBox="0 0 240 150" aria-hidden="true" style={{ width: '100%', display: 'block', background: bg }}>
      <rect x="18" y="10" width="44" height="7" rx="2" fill={ink} /><rect x="184" y="8" width="38" height="11" rx={r} fill={main} />
      <rect x={band ? 0 : mid ? 0 : 0} y="26" width="240" height="62" rx={design.estilo === 'suave' ? 14 : 0} fill={band ? main : design.estilo === 'suave' ? soft : 'transparent'} />
      <rect x={x(110)} y="38" width="110" height="9" rx="2" fill={band ? '#fff' : ink} /><rect x={x(80)} y="52" width="80" height="6" rx="2" fill={band ? '#fff' : ink} opacity=".45" />
      <rect x={x(42)} y="66" width="42" height="13" rx={r} fill={band ? '#f0a32c' : main} />
      {design.portada === 'dividida' ? [36, 53, 70].map((y) => <rect key={y} x="160" y={y} width="62" height="13" rx={r} fill={soft} />) : null}
      {[18, 89, 160].map((px, i) => <g key={px}><rect x={px} y="98" width="62" height="42" rx={r} fill={dark ? soft : bg} stroke={i === 1 ? main : soft} strokeWidth={i === 1 ? 2 : 1.5} /><rect x={px + 8} y="106" width="28" height="5" rx="2" fill={ink} /><rect x={px + 8} y="126" width="46" height="8" rx={r / 2} fill={i === 1 ? main : soft} /></g>)}
    </svg>
  );
}

function TemplatePicker({ title, site, onChosen, onClose }: { title: string; site?: MySite; onChosen: () => void; onClose?: () => void }) {
  const { toast } = useApp();
  const can = useCan();
  const res = useLoad(() => mySite.templates(), []);
  const [busy, setBusy] = useState('');
  const choose = async (t: MySiteTemplate) => {
    setBusy(t.version_id);
    try {
      await mySite.chooseTemplate(t.version_id, site?.version);
      toast('Diseño elegido', site ? 'Sus textos se conservan. Revise y publique cuando quiera.' : `Ahora complete los textos de «${t.name}».`);
      onChosen();
    } catch (e) { toast('No se pudo cambiar el diseño', errorText(e), 'err'); setBusy(''); }
  };
  return (
    <section className="card" style={{ marginTop: 12 }}>
      <div className="card-h"><h2 className="sec">{title}</h2>{onClose ? <button className="btn sm" onClick={onClose}>Cerrar</button> : null}</div>
      <div className="card-b">
        {res.error ? <Note kind="warn">{errorText(res.error)} <button className="btn sm" onClick={res.reload}>Reintentar</button></Note>
          : !res.data ? <Skeleton rows={4} />
          : res.data.length === 0 ? <EmptyState title="Aún no hay diseños" text="Escriba a soporte para que los activen en su cuenta." icon="globe" />
          : <div style={{ display: 'grid', gridTemplateColumns: 'repeat(auto-fill, minmax(230px, 1fr))', gap: 16 }}>{res.data.map((t) => {
            const current = site?.template_version_id === t.version_id;
            return (
              <article key={t.version_id} style={{ border: `${current ? 2 : 1}px solid ${current ? 'var(--brand)' : 'var(--border)'}`, borderRadius: 12, overflow: 'hidden', display: 'flex', flexDirection: 'column' }}>
                <Mini design={t.design} />
                <div style={{ padding: 14, display: 'grid', gap: 8, flex: 1, borderTop: '1px solid var(--border)' }}>
                  <strong>{t.name}</strong><small className="sub">{t.description}</small>
                  {can('web_connector.my_site.update') ? <button className="btn primary sm" style={{ marginTop: 'auto', justifySelf: 'start' }} disabled={busy !== '' || current} onClick={() => void choose(t)}>{current ? 'En uso' : busy === t.version_id ? 'Aplicando…' : 'Usar este diseño'}</button> : null}
                </div>
              </article>
            );
          })}</div>}
      </div>
    </section>
  );
}

const PAGES: [string, string][] = [['', 'Inicio'], ['planes', 'Planes'], ['dominios', 'Dominios'], ['nosotros', 'Nosotros'], ['contacto', 'Contacto']];

function Editor({ initial, onTemplate }: { initial: MySite; onTemplate: () => void }) {
  const { toast } = useApp();
  const can = useCan();
  const editable = can('web_connector.my_site.update');
  const [site, setSite] = useState<MySite>(initial);
  const [draft, setDraft] = useState<MySiteContent>(() => initDraft(initial));
  const [dirty, setDirty] = useState(false);
  const [busy, setBusy] = useState(false);
  const [previewKey, setPreviewKey] = useState(0);
  const [page, setPage] = useState('');
  const [phone, setPhone] = useState(false);
  const [picking, setPicking] = useState(false);
  const multi = Object.keys(site.design ?? {}).length > 0;

  const setField = (sec: string, field: string, value: MySiteValue) => {
    setDirty(true);
    setDraft((d) => ({ ...d, [sec]: { ...d[sec], [field]: value } }));
  };

  const save = async (): Promise<MySite | null> => {
    setBusy(true);
    try {
      const updated = await mySite.saveContent(site.version, draft);
      setSite(updated);
      setDraft(initDraft(updated));
      setDirty(false);
      setPreviewKey((k) => k + 1); // recarga la vista previa para que refleje lo guardado
      return updated;
    } catch (e) {
      toast('No se pudo guardar', errorText(e), 'err');
      return null;
    } finally { setBusy(false); }
  };

  const publish = async () => {
    const latest = dirty || !site.content_published_at ? await save() : site;
    if (!latest) return;
    setBusy(true);
    try {
      setSite(await mySite.publish(latest.version));
      toast('Página publicada', 'Sus visitantes ya ven los cambios.');
    } catch (e) {
      toast('No se pudo publicar', errorText(e), 'err');
    } finally { setBusy(false); }
  };

  const upgrade = async () => {
    if (!site.upgrade_version_id) return;
    setBusy(true);
    try { await mySite.chooseTemplate(site.upgrade_version_id, site.version); toast('Plantilla actualizada', 'Revísela y publique cuando quiera.'); onTemplate(); }
    catch (e) { toast('No se pudo actualizar', errorText(e), 'err'); setBusy(false); }
  };

  const state = !site.is_published ? <Chip kind="info">Sin publicar</Chip> : dirty || site.has_unpublished_changes ? <Chip kind="warn">Cambios sin publicar</Chip> : <Chip kind="ok">Publicada</Chip>;
  return (
    <>
      <div className="card" style={{ marginTop: 12, position: 'sticky', top: 0, zIndex: 5 }}><div className="card-b" style={{ display: 'flex', alignItems: 'center', gap: '10px 14px', flexWrap: 'wrap' }}>
        <div style={{ marginRight: 'auto' }}><strong>{site.brand?.name ?? 'Su marca'}</strong> <span className="sub">· {site.template_name ?? 'Plantilla'}</span><div style={{ marginTop: 4 }}>{state}{site.content_published_at ? <small className="sub"> Última publicación: {fDate(site.content_published_at)}</small> : null}</div></div>
        {site.is_published ? <a className="btn" href={site.render_public_url} target="_blank" rel="noopener noreferrer">Ver página</a> : null}
        {editable ? <><button className="btn" onClick={() => setPicking((v) => !v)} disabled={busy}>Cambiar diseño</button>
          <button className="btn" onClick={() => void save().then((s) => { if (s) toast('Borrador guardado', 'Solo usted lo ve hasta publicar.'); })} disabled={busy || !dirty}>Guardar borrador</button>
          <button className="btn primary" onClick={() => void publish()} disabled={busy}>{busy ? 'Un momento…' : 'Publicar'}</button></> : null}
      </div></div>

      {picking ? <TemplatePicker title="Cambiar diseño" site={site} onChosen={onTemplate} onClose={() => setPicking(false)} /> : null}
      {site.upgrade_version_id ? <Note style={{ marginTop: 12 }}>Hay una versión nueva de su plantilla, con varias páginas y compra en línea. Sus textos se conservan. {editable ? <button className="btn sm" onClick={() => void upgrade()} disabled={busy}>Usar la versión nueva</button> : null}</Note> : null}

      <div style={{ display: 'grid', gridTemplateColumns: 'repeat(auto-fit, minmax(min(100%, 420px), 1fr))', gap: 16, marginTop: 12, alignItems: 'start' }}>
        <div style={{ display: 'grid', gap: 10 }}>
          {site.schema.map((sec, i) => (
            <details className="card" key={sec.key} open={i < 2}>
              <summary style={{ cursor: 'pointer', fontWeight: 700, padding: '14px 16px' }}>{sec.titulo}</summary>
              <div className="card-b" style={{ display: 'grid', gap: 14 }}>
                {sec.key === 'planes' ? <Note>Los planes y precios se editan en <a href="#catalogo">Catálogo de productos</a>. Aparecen los que tienen «Venta en línea».</Note> : null}
                {sec.campos.map((f) => <FieldEditor key={f.key} field={f} imageBase={site.image_base_url} value={draft[sec.key]?.[f.key]} disabled={!editable} onChange={(v) => setField(sec.key, f.key, v)} />)}
              </div>
            </details>
          ))}
          <CodeBlocksCard isPublished={site.is_published} />
        </div>

        <div className="card" style={{ position: 'sticky', top: 92 }}>
          <div className="card-h" style={{ flexWrap: 'wrap', gap: 8 }}>
            <h2 className="sec">Vista previa</h2>
            <div style={{ display: 'flex', gap: 8 }}>
              {multi ? <select className="select" aria-label="Página" value={page} onChange={(e) => setPage(e.target.value)}>{PAGES.map(([k, l]) => <option key={k} value={k}>{l}</option>)}</select> : null}
              <button className="btn sm" aria-pressed={phone} onClick={() => setPhone((v) => !v)}>{phone ? 'Ver en computadora' : 'Ver en celular'}</button>
            </div>
          </div>
          <div className="card-b" style={{ padding: 0, background: 'var(--surface-2)', display: 'flex', justifyContent: 'center' }}>
            <iframe key={`${previewKey}-${page}`} title="Vista previa de su página" src={site.render_preview_url + (page ? `&p=${page}` : '')} style={{ width: phone ? 390 : '100%', maxWidth: '100%', height: 640, border: 0, display: 'block', background: '#fff' }} />
          </div>
          {dirty ? <div className="card-b"><small className="sub">Guarde el borrador para ver sus últimos cambios aquí.</small></div> : null}
        </div>
      </div>
    </>
  );
}

function ImageField({ label, logo, value, base, disabled, onChange }: { label: string; logo: boolean; value: string; base: string; disabled?: boolean; onChange: (v: string) => void }) {
  const { toast } = useApp();
  const [busy, setBusy] = useState(false);
  const pick = async (file: File | undefined) => {
    if (!file) return;
    setBusy(true);
    try { onChange((await mySite.uploadImage(file, logo ? 'logo' : 'photo')).id); toast('Imagen subida', 'Guarde el borrador para verla en la página.'); }
    catch (e) { toast('No se pudo subir', errorText(e), 'err'); }
    finally { setBusy(false); }
  };
  return (
    <div className="field full">
      <strong>{label}</strong>
      {value ? <img src={base + value} alt="Imagen actual" style={{ maxWidth: '100%', maxHeight: logo ? 70 : 170, objectFit: 'contain', objectPosition: 'left', background: 'var(--surface-2)', border: '1px solid var(--border)', borderRadius: 8, padding: logo ? 8 : 0 }} /> : null}
      {disabled ? null : <div style={{ display: 'flex', gap: 8, flexWrap: 'wrap', alignItems: 'center' }}>
        <label className="btn sm" style={{ cursor: 'pointer' }}>{busy ? 'Subiendo…' : value ? 'Cambiar imagen' : 'Subir imagen'}<input type="file" className="sr-only" accept="image/jpeg,image/png,image/webp" disabled={busy} onChange={(e) => { void pick(e.target.files?.[0]); e.target.value = ''; }} /></label>
        {value ? <button type="button" className="btn sm" disabled={busy} onClick={() => onChange('')}>Quitar</button> : null}
        <span className="muted sm">JPG, PNG o WebP.</span>
      </div>}
    </div>
  );
}

function FieldEditor({ field, value, disabled, imageBase, onChange }: { field: MySiteField; imageBase: string; value: MySiteValue | undefined; disabled?: boolean; onChange: (v: MySiteValue) => void }) {
  if (field.type === 'si_no') return <div className="field full">{field.label}<Switch checked={value === true} label={field.label} disabled={disabled} onChange={onChange} /></div>;
  if (field.type === 'imagen') return <ImageField label={field.label} logo={field.key === 'logo'} value={typeof value === 'string' ? value : ''} base={imageBase} disabled={disabled} onChange={onChange} />;
  if (field.type === 'pares') {
    const rows = (Array.isArray(value) ? value : []) as MySitePair[];
    const set = (i: number, patch: Partial<MySitePair>) => onChange(rows.map((r, k) => (k === i ? { ...r, ...patch } : r)));
    return (
      <fieldset style={{ border: 0, padding: 0, margin: 0, display: 'grid', gap: 10 }}>
        <legend style={{ fontWeight: 600, marginBottom: 6 }}>{field.label}</legend>
        {rows.map((r, i) => (
          <div key={i} style={{ display: 'grid', gap: 6, border: '1px solid var(--border)', borderRadius: 10, padding: 10 }}>
            <div style={{ display: 'flex', gap: 8 }}><input className="input" style={{ flex: 1 }} aria-label={`${field.label}: título ${i + 1}`} placeholder="Título" maxLength={200} value={r.titulo} disabled={disabled} onChange={(e) => set(i, { titulo: e.target.value })} />
              {disabled ? null : <button type="button" className="btn sm" aria-label={`Quitar «${r.titulo || i + 1}»`} onClick={() => onChange(rows.filter((_, k) => k !== i))}><Icon name="trash" size="sm" /></button>}</div>
            <textarea className="input" rows={2} aria-label={`${field.label}: texto ${i + 1}`} placeholder="Texto" maxLength={2000} value={r.texto} disabled={disabled} onChange={(e) => set(i, { texto: e.target.value })} />
          </div>
        ))}
        {disabled || rows.length >= 20 ? null : <button type="button" className="btn sm" style={{ justifySelf: 'start' }} onClick={() => onChange([...rows, { titulo: '', texto: '' }])}><Icon name="plus" size="sm" /> Agregar</button>}
      </fieldset>
    );
  }
  if (field.type === 'lista') {
    const arr = (Array.isArray(value) ? value : []) as string[];
    return (
      <label className="field full">
        {field.label}
        <textarea className="input" rows={4} value={arr.join('\n')} placeholder="Uno por línea" disabled={disabled} onChange={(e) => onChange(e.target.value.split('\n'))} />
        <span className="muted sm">Un elemento por línea.</span>
      </label>
    );
  }
  const str = typeof value === 'string' ? value : '';
  if (field.type === 'textarea') return <label className="field full">{field.label}<textarea className="input" rows={3} maxLength={2000} value={str} disabled={disabled} onChange={(e) => onChange(e.target.value)} /></label>;
  return <label className="field full">{field.label}<input className="input" maxLength={200} value={str} disabled={disabled} onChange={(e) => onChange(e.target.value)} /></label>;
}

const EMPTY_BLOCK: SiteCodeBlockInput = { name: '', kind: 'javascript', placement: 'head', code: '', is_active: true };

/**
 * Bloques de código de terceros (analítica, píxel de remarketing, chat, verificación de
 * dominio o un CSS puntual). Se pegan tal cual y se inyectan SOLO en el sitio público
 * publicado del inquilino; nunca en el panel. Gestión propia (lista + alta/edición/baja),
 * independiente del contenido del sitio.
 */
function CodeBlocksCard({ isPublished }: { isPublished: boolean }) {
  const blocksApi = mySite.codeBlocks;
  const { toast } = useApp();
  const res = useLoad(() => blocksApi.list(), []);
  const [editing, setEditing] = useState<SiteCodeBlock | null | undefined>(undefined); // undefined=cerrado, null=nuevo
  const [form, setForm] = useState<SiteCodeBlockInput>(EMPTY_BLOCK);
  const [busy, setBusy] = useState(false);

  const openNew = () => { setForm(EMPTY_BLOCK); setEditing(null); };
  const openEdit = (b: SiteCodeBlock) => {
    setForm({ name: b.name, kind: b.kind, placement: b.placement, position: b.position, code: b.code, is_active: b.is_active });
    setEditing(b);
  };
  const close = () => setEditing(undefined);

  const submit = async () => {
    if (!form.name.trim() || !form.code.trim()) { toast('Faltan datos', 'Escribe un nombre y el código.', 'err'); return; }
    setBusy(true);
    try {
      if (editing) await blocksApi.update(editing.id, editing.version, form);
      else await blocksApi.create(form);
      toast('Bloque guardado', 'Vuelve a publicar tu sitio para que el cambio se vea en línea.');
      close();
      res.reload();
    } catch (e) {
      toast('No se pudo guardar', errorText(e), 'err');
    } finally { setBusy(false); }
  };

  const toggleActive = async (b: SiteCodeBlock) => {
    setBusy(true);
    try {
      await blocksApi.update(b.id, b.version, { name: b.name, kind: b.kind, placement: b.placement, position: b.position, code: b.code, is_active: !b.is_active });
      res.reload();
    } catch (e) {
      toast('No se pudo actualizar', errorText(e), 'err');
    } finally { setBusy(false); }
  };

  const remove = async (b: SiteCodeBlock) => {
    if (!window.confirm(`¿Eliminar el bloque «${b.name}»?`)) return;
    setBusy(true);
    try {
      await blocksApi.remove(b.id, b.version);
      toast('Bloque eliminado', 'Vuelve a publicar tu sitio para que el cambio se vea en línea.');
      res.reload();
    } catch (e) {
      toast('No se pudo eliminar', errorText(e), 'err');
    } finally { setBusy(false); }
  };

  return (
    <div className="card">
      <div className="card-h" style={{ display: 'flex', alignItems: 'center', justifyContent: 'space-between', gap: 8 }}>
        <span>Bloques de código</span>
        {editing === undefined ? <button className="btn sm" onClick={openNew}>Añadir bloque</button> : null}
      </div>
      <div className="card-b" style={{ display: 'grid', gap: 12 }}>
        <Note>Pega aquí código de terceros (analítica, píxel de remarketing, chat o un estilo CSS puntual). Se añade tal cual a tu sitio público{isPublished ? '' : ' cuando lo publiques'}, nunca al panel. Tú eres responsable del código que pegues.</Note>

        {editing !== undefined ? (
          <div style={{ display: 'grid', gap: 10, border: '1px solid var(--line, #e5e7eb)', borderRadius: 10, padding: 12 }}>
            <label className="field full">Nombre
              <input className="input" value={form.name} placeholder="Ej.: Google Analytics" onChange={(e) => setForm({ ...form, name: e.target.value })} />
            </label>
            <div style={{ display: 'grid', gridTemplateColumns: '1fr 1fr', gap: 10 }}>
              <label className="field">Tipo
                <select className="input" value={form.kind} onChange={(e) => setForm({ ...form, kind: e.target.value as SiteCodeBlockKind })}>
                  {(Object.keys(KIND_LABELS) as SiteCodeBlockKind[]).map((k) => <option key={k} value={k}>{KIND_LABELS[k]}</option>)}
                </select>
              </label>
              <label className="field">Ubicación
                <select className="input" value={form.placement} onChange={(e) => setForm({ ...form, placement: e.target.value as SiteCodeBlockPlacement })}>
                  {(Object.keys(PLACEMENT_LABELS) as SiteCodeBlockPlacement[]).map((p) => <option key={p} value={p}>{PLACEMENT_LABELS[p]}</option>)}
                </select>
              </label>
            </div>
            <label className="field full">Código
              <textarea className="input" rows={6} style={{ fontFamily: 'monospace' }} value={form.code} placeholder="<script>…</script> o el código tal como te lo dio el proveedor" onChange={(e) => setForm({ ...form, code: e.target.value })} />
              <span className="muted sm">Si no incluyes etiquetas, lo envolvemos según el tipo (&lt;script&gt; o &lt;style&gt;).</span>
            </label>
            <label style={{ display: 'flex', alignItems: 'center', gap: 8 }}>
              <input type="checkbox" checked={form.is_active ?? true} onChange={(e) => setForm({ ...form, is_active: e.target.checked })} />
              Activo (se inyecta en el sitio)
            </label>
            <div style={{ display: 'flex', gap: 8 }}>
              <button className="btn primary sm" onClick={submit} disabled={busy}>{editing ? 'Guardar' : 'Añadir'}</button>
              <button className="btn sm" onClick={close} disabled={busy}>Cancelar</button>
            </div>
          </div>
        ) : null}

        {res.loading ? <Skeleton rows={3} />
          : res.error ? <Note kind="warn">No se pudieron cargar: {errorText(res.error)} <button className="btn sm" onClick={res.reload}>Reintentar</button></Note>
          : (res.data?.length ?? 0) === 0
            ? (editing === undefined ? <EmptyState title="Sin bloques de código" text="Añade analítica, un píxel o un chat para tu sitio público." icon="code" /> : null)
            : (
              <div style={{ display: 'grid', gap: 8 }}>
                {res.data!.map((b) => (
                  <div key={b.id} style={{ display: 'flex', alignItems: 'center', justifyContent: 'space-between', gap: 8, border: '1px solid var(--line, #e5e7eb)', borderRadius: 8, padding: '8px 10px' }}>
                    <div style={{ minWidth: 0 }}>
                      <div style={{ fontWeight: 600, overflow: 'hidden', textOverflow: 'ellipsis', whiteSpace: 'nowrap' }}>{b.name}</div>
                      <div className="muted sm">{KIND_LABELS[b.kind]} · {b.placement === 'head' ? 'Encabezado' : 'Fin de página'}</div>
                    </div>
                    <div style={{ display: 'flex', alignItems: 'center', gap: 6, flexShrink: 0 }}>
                      {b.is_active ? <Chip kind="ok">Activo</Chip> : <Chip kind="neutral">Inactivo</Chip>}
                      <button className="btn sm" onClick={() => toggleActive(b)} disabled={busy}>{b.is_active ? 'Desactivar' : 'Activar'}</button>
                      <button className="btn sm" onClick={() => openEdit(b)} disabled={busy}>Editar</button>
                      <button className="btn sm danger" onClick={() => remove(b)} disabled={busy}>Eliminar</button>
                    </div>
                  </div>
                ))}
              </div>
            )}
      </div>
    </div>
  );
}
