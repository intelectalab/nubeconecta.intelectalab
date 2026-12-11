import { useState, type FormEvent } from 'react';
import { api, isProblem, type BlogPost, type BlogPostInput, type BlogStatus } from '@hub/api';
import { useApp } from '../../app/context';
import type { ViewProps } from '../../app/routes';
import { Icon } from '../../components/Icon';
import { Chip, EmptyState, Note, PageHead, SearchBox, Select, Skeleton, Toolbar } from '../../components/ui';
import { errorText, useCan, useLoad } from './clientes/shared';

const PAGE_SIZE = 50;
type PostDraft = { id?: string; title: string; slug: string; author_name: string; excerpt: string; body: string; cover_image_url: string; status: BlogStatus; meta_title: string; meta_description: string };
const slugify = (value: string) => value.normalize('NFD').replace(/[̀-ͯ]/g, '').toLowerCase().trim().replace(/[^a-z0-9]+/g, '-').replace(/^-|-$/g, '');
const STATUSES: [BlogStatus | '', string][] = [['', 'Todos los estados'], ['draft', 'Borrador'], ['published', 'Publicado']];
const statusLabel = (value: BlogStatus) => value === 'published' ? 'Publicado' : 'Borrador';
const fmtDate = (iso: string) => new Date(iso).toLocaleDateString('es-PE', { day: 'numeric', month: 'short', year: 'numeric' });

export default function BlogView(_props: ViewProps) {
  const { toast } = useApp();
  const can = useCan();
  const canManage = can('blog.post.manage');
  const [query, setQuery] = useState('');
  const [status, setStatus] = useState<BlogStatus | ''>('');
  const [cursor, setCursor] = useState<string | null>(null);
  const [reload, setReload] = useState(0);
  const [draft, setDraft] = useState<PostDraft | null>(null);
  const [busy, setBusy] = useState(false);
  const changed = () => setReload((n) => n + 1);
  const list = useLoad(() => api.blog.posts.list({ q: query.trim() || undefined, filter: { status }, cursor, size: PAGE_SIZE, sort: '-updated_at' }), [query, status, cursor, reload]);
  const rows = list.data?.data ?? [];
  const meta = list.data?.meta ?? { prev_cursor: null, next_cursor: null };

  const beginNew = () => setDraft({ title: '', slug: '', author_name: '', excerpt: '', body: '', cover_image_url: '', status: 'draft', meta_title: '', meta_description: '' });
  const edit = (p: BlogPost) => setDraft({ id: p.id, title: p.title, slug: p.slug, author_name: p.author_name, excerpt: p.excerpt ?? '', body: p.body, cover_image_url: p.cover_image_url ?? '', status: p.status, meta_title: p.meta_title ?? '', meta_description: p.meta_description ?? '' });
  const save = async (event: FormEvent<HTMLFormElement>) => {
    event.preventDefault();
    if (!draft) return;
    setBusy(true);
    const input: BlogPostInput = {
      title: draft.title.trim(), slug: draft.slug.trim(), author_name: draft.author_name.trim(), body: draft.body,
      excerpt: draft.excerpt.trim() || null, cover_image_url: draft.cover_image_url.trim() || null, status: draft.status,
      meta_title: draft.meta_title.trim() || null, meta_description: draft.meta_description.trim() || null,
    };
    try {
      if (draft.id) await api.blog.posts.update(draft.id, input);
      else await api.blog.posts.create(input);
      toast(draft.id ? 'Entrada actualizada' : 'Entrada creada', input.title);
      setDraft(null); changed();
    } catch (error) {
      toast('No se pudo guardar la entrada', errorText(error), 'err');
    } finally { setBusy(false); }
  };
  const remove = async (p: BlogPost) => {
    if (!window.confirm(`¿Eliminar la entrada «${p.title}»? Dejará de verse en el blog y no se puede deshacer.`)) return;
    setBusy(true);
    try { await api.blog.posts.remove(p.id); toast('Entrada eliminada', p.title, 'warn'); changed(); }
    catch (error) { toast('No se pudo eliminar la entrada', isProblem(error) ? errorText(error) : 'Inténtelo de nuevo.', 'err'); }
    finally { setBusy(false); }
  };

  return <>
    <PageHead crumbs={[['Soporte', 'tickets'], ['Blog', 'blog']]} title="Blog" sub="Escriba las novedades y guías que se muestran en la web de NubeConecta." />
    <Toolbar count={`${rows.length}${list.data?.meta?.has_more ? '+' : ''} entradas`}>
      <SearchBox label="Buscar entradas" placeholder="Buscar entradas" value={query} onChange={(v) => { setQuery(v); setCursor(null); }} />
      <Select label="Estado" value={status} onChange={(value) => { setStatus(value as BlogStatus | ''); setCursor(null); }} options={STATUSES} />
      {canManage ? <button className="btn primary" type="button" onClick={beginNew}><Icon name="plus" size="sm" /> Nueva entrada</button> : null}
    </Toolbar>
    {draft ? <form className="card card-b" onSubmit={(event) => void save(event)} style={{ display: 'grid', gap: 14, marginBottom: 16 }}>
      <h2 className="sec">{draft.id ? 'Editar entrada' : 'Nueva entrada'}</h2>
      <div className="form-grid">
        <label className="field">Título<input className="input" required maxLength={300} value={draft.title} onChange={(e) => setDraft({ ...draft, title: e.target.value, slug: !draft.slug || draft.slug === slugify(draft.title) ? slugify(e.target.value) : draft.slug })} /></label>
        <label className="field">Dirección en la web<input className="input" required maxLength={200} value={draft.slug} onChange={(e) => setDraft({ ...draft, slug: slugify(e.target.value) })} /></label>
        <label className="field">Autor<input className="input" required maxLength={120} value={draft.author_name} onChange={(e) => setDraft({ ...draft, author_name: e.target.value })} /></label>
        <label className="field">Estado<select className="select" value={draft.status} onChange={(e) => setDraft({ ...draft, status: e.target.value as BlogStatus })}><option value="draft">Borrador (no se ve en la web)</option><option value="published">Publicado</option></select></label>
        <label className="field full">Resumen (se muestra en la tarjeta)<textarea className="input" rows={2} maxLength={500} value={draft.excerpt} onChange={(e) => setDraft({ ...draft, excerpt: e.target.value })} /></label>
        <label className="field full">Imagen de portada (dirección web)<input className="input" type="text" maxLength={500} placeholder="https://..." value={draft.cover_image_url} onChange={(e) => setDraft({ ...draft, cover_image_url: e.target.value })} /></label>
        <label className="field full">Contenido<textarea className="input" required rows={14} value={draft.body} onChange={(e) => setDraft({ ...draft, body: e.target.value })} /></label>
        <label className="field">Título para buscadores (opcional)<input className="input" maxLength={200} value={draft.meta_title} onChange={(e) => setDraft({ ...draft, meta_title: e.target.value })} /></label>
        <label className="field">Descripción para buscadores (opcional)<input className="input" maxLength={320} value={draft.meta_description} onChange={(e) => setDraft({ ...draft, meta_description: e.target.value })} /></label>
      </div>
      <div><button className="btn primary" disabled={busy}>{busy ? 'Guardando…' : 'Guardar'}</button>{' '}<button className="btn" type="button" disabled={busy} onClick={() => setDraft(null)}>Cancelar</button></div>
    </form> : null}
    <section aria-busy={list.loading}>
      {list.error ? <Note kind="warn" role="alert">No se pudieron cargar las entradas: {errorText(list.error)} <button className="btn sm" type="button" onClick={list.reload}>Reintentar</button></Note>
        : list.loading && !list.data ? <Skeleton variant="table" rows={5} />
          : rows.length ? <>
            <div className="card"><table className="tbl"><thead><tr><th>Título</th><th>Estado</th><th>Publicación</th><th>Última edición</th><th /></tr></thead><tbody>
              {rows.map((p) => <tr key={p.id}>
                <td><strong>{p.title}</strong><div className="mono" style={{ fontSize: 11.5, opacity: .7 }}>/blog/{p.slug}</div></td>
                <td><Chip kind={p.status === 'published' ? 'ok' : 'warn'}>{statusLabel(p.status)}</Chip></td>
                <td>{p.published_at ? fmtDate(p.published_at) : '—'}</td>
                <td>{fmtDate(p.updated_at)}</td>
                <td style={{ textAlign: 'right', whiteSpace: 'nowrap' }}>{canManage ? <><button className="btn sm" type="button" onClick={() => edit(p)}>Editar</button>{' '}<button className="btn sm danger" type="button" disabled={busy} onClick={() => void remove(p)}>Borrar</button></> : null}</td>
              </tr>)}
            </tbody></table></div>
            {meta.prev_cursor || meta.next_cursor ? <div className="card-b" style={{ display: 'flex', justifyContent: 'flex-end', gap: 8 }}>
              <button className="btn sm" type="button" disabled={list.loading || !meta.prev_cursor} onClick={() => setCursor(meta.prev_cursor)}>Anterior</button>
              <button className="btn sm" type="button" disabled={list.loading || !meta.next_cursor} onClick={() => setCursor(meta.next_cursor)}>Siguiente</button>
            </div> : null}
          </> : <EmptyState title="Sin entradas" text="Escriba la primera entrada del blog o ajuste los filtros." />}
    </section>
  </>;
}
