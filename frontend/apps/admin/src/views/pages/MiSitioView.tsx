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
import { type MySite, type MySiteContent, type MySiteField } from '@hub/api';
import { useApp } from '../../app/context';
import type { ViewProps } from '../../app/routes';
import { Chip, EmptyState, Note, PageHead, Skeleton } from '../../components/ui';
import { errorText, fDate, useLoad } from './clientes/shared';
import { hub } from '../../auth/client';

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
          ? <div className="card"><div className="card-b"><EmptyState title="Aún no tienes un sitio" text="Tu empresa todavía no tiene una página comercial instalada. Cuando se te asigne una plantilla, podrás editarla aquí." icon="globe" /></div></div>
          : <div className="card"><div className="card-b"><Note kind="warn">No se pudo cargar: {errorText(res.error)} <button className="btn sm" onClick={res.reload}>Reintentar</button></Note></div></div>
        : res.loading || !res.data
          ? <div className="card"><div className="card-b"><Skeleton rows={6} /></div></div>
          : <Editor initial={res.data} />}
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
