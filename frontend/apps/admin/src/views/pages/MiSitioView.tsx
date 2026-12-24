/**
 * Vista «mi-sitio» (#mi-sitio) — Fase 2 del sitio comercial del inquilino. El propio
 * revendedor ve y edita el contenido de su sitio (el que se le instaló en el alta),
 * con vista previa en vivo, y lo publica. El backend resuelve la instalación por la
 * organización de la sesión (sin fuga entre inquilinos); si la organización no tiene un
 * sitio instalado, la API responde 404 y la vista lo explica.
 *
 * Las imágenes de secciones y el logo como imagen llegan cuando haya almacenamiento (S3);
 * por ahora se editan textos y listas, y el logo se muestra como el nombre de la marca.
 */
import { useState } from 'react';
import {
  type MySite,
  type MySiteContent,
  type MySiteField,
  type MySiteTemplateOption,
  type SiteCodeBlock,
  type SiteCodeBlockInput,
  type SiteCodeBlockKind,
  type SiteCodeBlockPlacement,
  type SiteTemplateSegment,
} from '@hub/api';
import { useApp } from '../../app/context';
import type { ViewProps } from '../../app/routes';
import { Chip, EmptyState, Note, PageHead, Skeleton } from '../../components/ui';
import { errorText, fDate, useLoad } from './clientes/shared';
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
        sub="Edita el contenido de tu página comercial y publícala. Para los colores y el logo, usa Apariencia."
        actions={<a className="btn sm" href="#apariencia">Apariencia</a>}
      />
      {res.error
        ? noSite
          ? <SiteCreator onCreated={res.reload} />
          : <div className="card"><div className="card-b"><Note kind="warn">No se pudo cargar: {errorText(res.error)} <button className="btn sm" onClick={res.reload}>Reintentar</button></Note></div></div>
        : res.loading || !res.data
          ? <div className="card"><div className="card-b"><Skeleton rows={6} /></div></div>
          : <Editor initial={res.data} />}
    </>
  );
}

const SEGMENT_LABELS: Record<SiteTemplateSegment, string> = {
  smb_b2b: 'Empresas y B2B',
  cloud_vps: 'Nube y VPS',
  entrepreneurs: 'Emprendedores',
  education: 'Educación',
  agency: 'Agencias',
  enterprise: 'Corporativo',
};

/**
 * Creación de sitio en autoservicio para quien aún no tiene uno: elige un diseño publicado
 * y se crea su página (editable y publicable después). Pensado para público general, sin
 * conocimientos técnicos. Al crearlo, recarga la vista para mostrar el editor.
 */
function SiteCreator({ onCreated }: { onCreated: () => void }) {
  const { toast } = useApp();
  const res = useLoad(() => mySite.templates(), []);
  const templates: MySiteTemplateOption[] = res.data ?? [];
  const [busy, setBusy] = useState<string | null>(null);

  const create = async (versionId: string) => {
    setBusy(versionId);
    try {
      await mySite.create(versionId);
      toast('¡Tu página fue creada!', 'Ya puedes editar los textos y publicarla cuando quieras.');
      onCreated();
    } catch (e) {
      toast('No se pudo crear la página', errorText(e), 'err');
      setBusy(null);
    }
  };

  return (
    <div className="card" style={{ marginTop: 12 }}>
      <div className="card-b">
        <EmptyState
          title="Crea tu página web"
          text="Elige un diseño para empezar. Luego podrás cambiar los textos y publicarla cuando quieras; no necesitas conocimientos técnicos."
          icon="globe"
        />
        {res.loading ? (
          <Skeleton rows={3} />
        ) : res.error ? (
          <Note kind="warn">No se pudieron cargar los diseños: {errorText(res.error)} <button className="btn sm" onClick={res.reload}>Reintentar</button></Note>
        ) : templates.length === 0 ? (
          <Note>Todavía no hay diseños disponibles. Vuelve más tarde o escríbenos y te ayudamos a crear tu página.</Note>
        ) : (
          <div className="grid" style={{ gridTemplateColumns: 'repeat(auto-fill, minmax(240px, 1fr))', gap: 12, marginTop: 8 }}>
            {templates.map((t) => (
              <div className="card" key={t.version_id} style={{ display: 'flex', flexDirection: 'column' }}>
                <div className="card-b" style={{ flex: 1, display: 'grid', gap: 8 }}>
                  <div style={{ fontWeight: 700 }}>{t.name}</div>
                  {t.segment ? <div><Chip kind="info">{SEGMENT_LABELS[t.segment] ?? t.segment}</Chip></div> : null}
                  {t.description ? <p className="muted sm" style={{ margin: 0 }}>{t.description}</p> : null}
                </div>
                <div className="card-b" style={{ borderTop: '1px solid var(--border)' }}>
                  <button className="btn primary sm" disabled={busy !== null} onClick={() => create(t.version_id)}>
                    {busy === t.version_id ? 'Creando…' : 'Usar este diseño'}
                  </button>
                </div>
              </div>
            ))}
          </div>
        )}
      </div>
    </div>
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

function Editor({ initial }: { initial: MySite }) {
  const { toast } = useApp();
  const [site, setSite] = useState<MySite>(initial);
  const [draft, setDraft] = useState<MySiteContent>(() => initDraft(initial));
  const [busy, setBusy] = useState(false);
  const [previewKey, setPreviewKey] = useState(0);

  const setField = (sec: string, field: string, value: string | string[]) =>
    setDraft((d) => ({ ...d, [sec]: { ...d[sec], [field]: value } }));

  const save = async () => {
    setBusy(true);
    try {
      const updated = await mySite.saveContent(site.version, draft);
      setSite(updated);
      setPreviewKey((k) => k + 1); // recarga el iframe para que la vista previa refleje lo guardado
      toast('Cambios guardados', 'Tu vista previa ya muestra los cambios.');
    } catch (e) {
      toast('No se pudo guardar', errorText(e), 'err');
    } finally {
      setBusy(false);
    }
  };

  const publish = async () => {
    setBusy(true);
    try {
      const updated = await mySite.publish(site.version);
      setSite(updated);
      toast('Sitio publicado', 'Tu página ya está en línea con el último contenido.');
    } catch (e) {
      toast('No se pudo publicar', errorText(e), 'err');
    } finally {
      setBusy(false);
    }
  };

  return (
    <div className="grid" style={{ gridTemplateColumns: 'minmax(0, 1fr) minmax(0, 1fr)', gap: 16, marginTop: 12, alignItems: 'start' }}>
      {/* Columna izquierda: estado + formulario por secciones */}
      <div style={{ display: 'grid', gap: 12 }}>
        <div className="card"><div className="card-b" style={{ display: 'flex', alignItems: 'center', justifyContent: 'space-between', gap: 12, flexWrap: 'wrap' }}>
          <div>
            <div style={{ fontWeight: 700 }}>{site.template_name ?? 'Plantilla'}</div>
            <div className="muted sm">{site.brand?.name ?? 'Tu marca'}</div>
          </div>
          <div style={{ display: 'flex', alignItems: 'center', gap: 8 }}>
            {site.is_published
              ? <Chip kind="ok">Publicado</Chip>
              : <Chip kind="info">Borrador</Chip>}
            {site.is_published
              ? <a className="btn sm" href={site.render_public_url} target="_blank" rel="noopener noreferrer">Ver sitio</a>
              : null}
          </div>
        </div></div>

        {site.content_published_at
          ? <Note>Publicado por última vez el {fDate(site.content_published_at)}. Los cambios que guardes no se verán en el sitio público hasta que vuelvas a publicar.</Note>
          : null}

        {site.schema.map((sec) => (
          <div className="card" key={sec.key}>
            <div className="card-h">{sec.titulo}</div>
            <div className="card-b" style={{ display: 'grid', gap: 12 }}>
              {sec.campos.map((f) => (
                <FieldEditor key={f.key} field={f} value={draft[sec.key]?.[f.key]} onChange={(v) => setField(sec.key, f.key, v)} />
              ))}
            </div>
          </div>
        ))}

        <div style={{ display: 'flex', gap: 8, position: 'sticky', bottom: 0, background: 'var(--surface, #fff)', padding: '10px 0' }}>
          <button className="btn primary" onClick={save} disabled={busy}>Guardar cambios</button>
          <button className="btn" onClick={publish} disabled={busy}>Publicar</button>
        </div>

        <CodeBlocksCard isPublished={site.is_published} />
      </div>

      {/* Columna derecha: vista previa en vivo */}
      <div className="card" style={{ position: 'sticky', top: 12 }}>
        <div className="card-h">Vista previa</div>
        <div className="card-b" style={{ padding: 0 }}>
          <iframe
            key={previewKey}
            title="Vista previa de tu sitio"
            src={site.render_preview_url}
            style={{ width: '100%', height: 640, border: 0, display: 'block', background: '#fff' }}
          />
        </div>
      </div>
    </div>
  );
}

function FieldEditor({ field, value, onChange }: { field: MySiteField; value: string | string[] | undefined; onChange: (v: string | string[]) => void }) {
  if (field.type === 'lista') {
    const arr = Array.isArray(value) ? value : [];
    return (
      <label className="field full">
        {field.label}
        <textarea className="input" rows={4} value={arr.join('\n')} placeholder="Uno por línea" onChange={(e) => onChange(e.target.value.split('\n'))} />
        <span className="muted sm">Un elemento por línea.</span>
      </label>
    );
  }
  const str = typeof value === 'string' ? value : '';
  if (field.type === 'textarea') {
    return <label className="field full">{field.label}<textarea className="input" rows={3} value={str} onChange={(e) => onChange(e.target.value)} /></label>;
  }
  return <label className="field full">{field.label}<input className="input" value={str} onChange={(e) => onChange(e.target.value)} /></label>;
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
