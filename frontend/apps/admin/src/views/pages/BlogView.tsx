import { useTranslation } from 'react-i18next';
import i18n from '../../i18n';
import { useState, type FormEvent } from 'react';
import { api, isProblem, type BlogPost, type BlogPostInput, type BlogStatus } from '@hub/api';
import { useApp } from '../../app/context';
import type { ViewProps } from '../../app/routes';
import { Icon } from '../../components/Icon';
import { Chip, EmptyState, Note, PageHead, SearchBox, Select, Skeleton, Toolbar } from '../../components/ui';
import { errorText, useCan, useLoad } from './clientes/shared';

// Textos propios de la vista, co-ubicados en su espacio de nombres.
const NS = 'blog-view';
i18n.addResourceBundle('es', NS, {
  locale: 'es-PE',
  allStatuses: 'Todos los estados',
  draft: 'Borrador',
  published: 'Publicado',
  updated: 'Entrada actualizada',
  created: 'Entrada creada',
  saveFailed: 'No se pudo guardar la entrada',
  confirmDelete: '¿Eliminar la entrada «{{title}}»? Dejará de verse en el blog y no se puede deshacer.',
  deleted: 'Entrada eliminada',
  deleteFailed: 'No se pudo eliminar la entrada',
  tryAgain: 'Inténtelo de nuevo.',
  support: 'Soporte',
  blog: 'Blog',
  sub: 'Escriba las novedades y guías que se muestran en la web de NubeConecta.',
  count: '{{n}} entradas',
  search: 'Buscar entradas',
  status: 'Estado',
  newPost: 'Nueva entrada',
  editPost: 'Editar entrada',
  fieldTitle: 'Título',
  webAddress: 'Dirección en la web',
  author: 'Autor',
  draftHidden: 'Borrador (no se ve en la web)',
  excerpt: 'Resumen (se muestra en la tarjeta)',
  cover: 'Imagen de portada (dirección web)',
  content: 'Contenido',
  metaTitle: 'Título para buscadores (opcional)',
  metaDescription: 'Descripción para buscadores (opcional)',
  saving: 'Guardando…',
  save: 'Guardar',
  cancel: 'Cancelar',
  loadError: 'No se pudieron cargar las entradas:',
  retry: 'Reintentar',
  publication: 'Publicación',
  lastEdit: 'Última edición',
  edit: 'Editar',
  delete: 'Borrar',
  prev: 'Anterior',
  next: 'Siguiente',
  empty: 'Sin entradas',
  emptyText: 'Escriba la primera entrada del blog o ajuste los filtros.',
}, true, true);
i18n.addResourceBundle('en', NS, {
  locale: 'en-US',
  allStatuses: 'All statuses',
  draft: 'Draft',
  published: 'Published',
  updated: 'Post updated',
  created: 'Post created',
  saveFailed: 'Could not save the post',
  confirmDelete: 'Delete the post "{{title}}"? It will no longer appear on the blog and this cannot be undone.',
  deleted: 'Post deleted',
  deleteFailed: 'Could not delete the post',
  tryAgain: 'Please try again.',
  support: 'Support',
  blog: 'Blog',
  sub: 'Write the news and guides shown on the NubeConecta website.',
  count: '{{n}} posts',
  search: 'Search posts',
  status: 'Status',
  newPost: 'New post',
  editPost: 'Edit post',
  fieldTitle: 'Title',
  webAddress: 'Web address',
  author: 'Author',
  draftHidden: 'Draft (not visible on the website)',
  excerpt: 'Summary (shown on the card)',
  cover: 'Cover image (web address)',
  content: 'Content',
  metaTitle: 'Search engine title (optional)',
  metaDescription: 'Search engine description (optional)',
  saving: 'Saving…',
  save: 'Save',
  cancel: 'Cancel',
  loadError: 'Could not load the posts:',
  retry: 'Retry',
  publication: 'Published on',
  lastEdit: 'Last edited',
  edit: 'Edit',
  delete: 'Delete',
  prev: 'Previous',
  next: 'Next',
  empty: 'No posts',
  emptyText: 'Write the first blog post or adjust the filters.',
}, true, true);
const tr = (key: string, opts?: Record<string, unknown>): string => String(i18n.t(key, { ns: NS, ...opts }));

const PAGE_SIZE = 50;
type PostDraft = { id?: string; title: string; slug: string; author_name: string; excerpt: string; body: string; cover_image_url: string; status: BlogStatus; meta_title: string; meta_description: string };
const slugify = (value: string) => value.normalize('NFD').replace(/[̀-ͯ]/g, '').toLowerCase().trim().replace(/[^a-z0-9]+/g, '-').replace(/^-|-$/g, '');
const statusOptions = (): [BlogStatus | '', string][] => [['', tr('allStatuses')], ['draft', tr('draft')], ['published', tr('published')]];
const statusLabel = (value: BlogStatus) => value === 'published' ? tr('published') : tr('draft');
const fmtDate = (iso: string) => new Date(iso).toLocaleDateString(tr('locale'), { day: 'numeric', month: 'short', year: 'numeric' });

export default function BlogView(_props: ViewProps) {
  const { t } = useTranslation(NS);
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
      toast(draft.id ? t('updated') : t('created'), input.title);
      setDraft(null); changed();
    } catch (error) {
      toast(t('saveFailed'), errorText(error), 'err');
    } finally { setBusy(false); }
  };
  const remove = async (p: BlogPost) => {
    if (!window.confirm(t('confirmDelete', { title: p.title }))) return;
    setBusy(true);
    try { await api.blog.posts.remove(p.id); toast(t('deleted'), p.title, 'warn'); changed(); }
    catch (error) { toast(t('deleteFailed'), isProblem(error) ? errorText(error) : t('tryAgain'), 'err'); }
    finally { setBusy(false); }
  };

  return <>
    <PageHead crumbs={[[t('support'), 'tickets'], [t('blog'), 'blog']]} title={t('blog')} sub={t('sub')} />
    <Toolbar count={t('count', { n: `${rows.length}${list.data?.meta?.has_more ? '+' : ''}` })}>
      <SearchBox label={t('search')} placeholder={t('search')} value={query} onChange={(v) => { setQuery(v); setCursor(null); }} />
      <Select label={t('status')} value={status} onChange={(value) => { setStatus(value as BlogStatus | ''); setCursor(null); }} options={statusOptions()} />
      {canManage ? <button className="btn primary" type="button" onClick={beginNew}><Icon name="plus" size="sm" /> {t('newPost')}</button> : null}
    </Toolbar>
    {draft ? <form className="card card-b" onSubmit={(event) => void save(event)} style={{ display: 'grid', gap: 14, marginBottom: 16 }}>
      <h2 className="sec">{draft.id ? t('editPost') : t('newPost')}</h2>
      <div className="form-grid">
        <label className="field">{t('fieldTitle')}<input className="input" required maxLength={300} value={draft.title} onChange={(e) => setDraft({ ...draft, title: e.target.value, slug: !draft.slug || draft.slug === slugify(draft.title) ? slugify(e.target.value) : draft.slug })} /></label>
        <label className="field">{t('webAddress')}<input className="input" required maxLength={200} value={draft.slug} onChange={(e) => setDraft({ ...draft, slug: slugify(e.target.value) })} /></label>
        <label className="field">{t('author')}<input className="input" required maxLength={120} value={draft.author_name} onChange={(e) => setDraft({ ...draft, author_name: e.target.value })} /></label>
        <label className="field">{t('status')}<select className="select" value={draft.status} onChange={(e) => setDraft({ ...draft, status: e.target.value as BlogStatus })}><option value="draft">{t('draftHidden')}</option><option value="published">{t('published')}</option></select></label>
        <label className="field full">{t('excerpt')}<textarea className="input" rows={2} maxLength={500} value={draft.excerpt} onChange={(e) => setDraft({ ...draft, excerpt: e.target.value })} /></label>
        <label className="field full">{t('cover')}<input className="input" type="text" maxLength={500} placeholder="https://..." value={draft.cover_image_url} onChange={(e) => setDraft({ ...draft, cover_image_url: e.target.value })} /></label>
        <label className="field full">{t('content')}<textarea className="input" required rows={14} value={draft.body} onChange={(e) => setDraft({ ...draft, body: e.target.value })} /></label>
        <label className="field">{t('metaTitle')}<input className="input" maxLength={200} value={draft.meta_title} onChange={(e) => setDraft({ ...draft, meta_title: e.target.value })} /></label>
        <label className="field">{t('metaDescription')}<input className="input" maxLength={320} value={draft.meta_description} onChange={(e) => setDraft({ ...draft, meta_description: e.target.value })} /></label>
      </div>
      <div><button className="btn primary" disabled={busy}>{busy ? t('saving') : t('save')}</button>{' '}<button className="btn" type="button" disabled={busy} onClick={() => setDraft(null)}>{t('cancel')}</button></div>
    </form> : null}
    <section aria-busy={list.loading}>
      {list.error ? <Note kind="warn" role="alert">{t('loadError')} {errorText(list.error)} <button className="btn sm" type="button" onClick={list.reload}>{t('retry')}</button></Note>
        : list.loading && !list.data ? <Skeleton variant="table" rows={5} />
          : rows.length ? <>
            <div className="card"><div className="tw"><table className="t"><thead><tr><th>{t('fieldTitle')}</th><th>{t('status')}</th><th>{t('publication')}</th><th>{t('lastEdit')}</th><th /></tr></thead><tbody>
              {rows.map((p) => <tr key={p.id}>
                <td><strong>{p.title}</strong><div className="mono" style={{ fontSize: 11.5, opacity: .7 }}>/blog/{p.slug}</div></td>
                <td><Chip kind={p.status === 'published' ? 'ok' : 'warn'}>{statusLabel(p.status)}</Chip></td>
                <td>{p.published_at ? fmtDate(p.published_at) : '—'}</td>
                <td>{fmtDate(p.updated_at)}</td>
                <td style={{ textAlign: 'right', whiteSpace: 'nowrap' }}>{canManage ? <><button className="btn sm" type="button" onClick={() => edit(p)}>{t('edit')}</button>{' '}<button className="btn sm danger" type="button" disabled={busy} onClick={() => void remove(p)}>{t('delete')}</button></> : null}</td>
              </tr>)}
            </tbody></table></div></div>
            {meta.prev_cursor || meta.next_cursor ? <div className="card-b" style={{ display: 'flex', justifyContent: 'flex-end', gap: 8 }}>
              <button className="btn sm" type="button" disabled={list.loading || !meta.prev_cursor} onClick={() => setCursor(meta.prev_cursor)}>{t('prev')}</button>
              <button className="btn sm" type="button" disabled={list.loading || !meta.next_cursor} onClick={() => setCursor(meta.next_cursor)}>{t('next')}</button>
            </div> : null}
          </> : <EmptyState title={t('empty')} text={t('emptyText')} />}
    </section>
  </>;
}
