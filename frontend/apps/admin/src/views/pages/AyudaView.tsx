import { useTranslation } from 'react-i18next';
import i18n from '../../i18n';
import { useState, type FormEvent } from 'react';
import { api, isProblem, type KbArticle, type KbArticleInput, type KbCategory, type KbCategoryInput, type KbStatus, type KbVisibility } from '@hub/api';
import { useApp } from '../../app/context';
import type { ViewProps } from '../../app/routes';
import { Icon } from '../../components/Icon';
import { Chip, EmptyState, Note, PageHead, SearchBox, Select, Skeleton, Toolbar } from '../../components/ui';
import { RichOut } from '../../components/RichText';
import { errorText, useLoad } from './clientes/shared';

// Textos propios de la vista, co-ubicados en su espacio de nombres.
const NS = 'ayuda-view';
i18n.addResourceBundle('es', NS, {
  locale: 'es-PE',
  allVisibility: 'Todas las visibilidades',
  public: 'Pública',
  internal: 'Interna',
  allStatuses: 'Todos los estados',
  draft: 'Borrador',
  published: 'Publicado',
  archived: 'Archivado',
  noCategory: 'Sin categoría',
  articleUpdated: 'Artículo actualizado',
  articleCreated: 'Artículo creado',
  versionConflict: 'Conflicto de versión',
  articleSaveFailed: 'No se pudo guardar el artículo',
  articleConfirm: '¿Eliminar el artículo «{{title}}»? Esta acción no se puede deshacer.',
  articleDeleted: 'Artículo eliminado',
  articleDeleteFailed: 'No se pudo eliminar el artículo',
  categoryUpdated: 'Categoría actualizada',
  categoryCreated: 'Categoría creada',
  categorySaveFailed: 'No se pudo guardar la categoría',
  categoryConfirm: '¿Eliminar la categoría «{{name}}»?',
  categoryDeleted: 'Categoría eliminada',
  categoryDeleteFailed: 'No se pudo eliminar la categoría',
  crumbSupport: 'Soporte',
  title: 'Centro de ayuda',
  sub: 'Escriba, ordene y consulte las guías que usa su equipo y sus clientes.',
  sections: 'Secciones del centro de ayuda',
  tabArticles: 'Artículos',
  tabCategories: 'Categorías',
  tabReader: 'Ver ayuda',
  articleCount: '{{n}} artículos',
  searchArticles: 'Buscar artículos',
  visibility: 'Visibilidad',
  status: 'Estado',
  newArticle: 'Nuevo artículo',
  editArticle: 'Editar artículo',
  fieldTitle: 'Título',
  slug: 'Slug',
  category: 'Categoría',
  brand: 'Marca',
  allBrands: 'Todas las marcas',
  body: 'Cuerpo',
  saving: 'Guardando…',
  save: 'Guardar',
  cancel: 'Cancelar',
  articlesLoadError: 'No se pudieron cargar los artículos:',
  retry: 'Reintentar',
  updated: 'Actualizado {{date}}',
  edit: 'Editar',
  delete: 'Borrar',
  noArticles: 'Sin artículos',
  noArticlesText: 'Cree un artículo o ajuste los filtros.',
  categoryCount: '{{n}} categorías',
  searchCategories: 'Buscar categorías',
  newCategory: 'Nueva categoría',
  editCategory: 'Editar categoría',
  name: 'Nombre',
  order: 'Orden',
  categoriesLoadError: 'No se pudieron cargar las categorías:',
  orderN: 'Orden {{n}}',
  noCategories: 'Sin categorías',
  noCategoriesText: 'Cree una categoría para organizar los artículos.',
  backToHelp: '← Volver al centro de ayuda',
  moreIn: 'Más en {{name}}',
  thisSection: 'esta sección',
  heroTitle: '¿En qué podemos ayudarle?',
  searchHelp: 'Buscar ayuda',
  searchHelpPh: 'Busque una guía, un tema o una palabra clave',
  filterCategory: 'Filtrar por categoría',
  all: 'Todas',
  noResults: 'Sin resultados',
  noResultsText: 'Pruebe con otras palabras o quite el filtro de categoría.',
  readGuide: 'Leer guía →',
  prev: 'Anterior',
  next: 'Siguiente',
}, true, true);
i18n.addResourceBundle('en', NS, {
  locale: 'en-US',
  allVisibility: 'All visibilities',
  public: 'Public',
  internal: 'Internal',
  allStatuses: 'All statuses',
  draft: 'Draft',
  published: 'Published',
  archived: 'Archived',
  noCategory: 'Uncategorized',
  articleUpdated: 'Article updated',
  articleCreated: 'Article created',
  versionConflict: 'Version conflict',
  articleSaveFailed: 'Could not save the article',
  articleConfirm: 'Delete the article "{{title}}"? This action cannot be undone.',
  articleDeleted: 'Article deleted',
  articleDeleteFailed: 'Could not delete the article',
  categoryUpdated: 'Category updated',
  categoryCreated: 'Category created',
  categorySaveFailed: 'Could not save the category',
  categoryConfirm: 'Delete the category "{{name}}"?',
  categoryDeleted: 'Category deleted',
  categoryDeleteFailed: 'Could not delete the category',
  crumbSupport: 'Support',
  title: 'Help center',
  sub: 'Write, organize and read the guides your team and customers use.',
  sections: 'Help center sections',
  tabArticles: 'Articles',
  tabCategories: 'Categories',
  tabReader: 'View help',
  articleCount: '{{n}} articles',
  searchArticles: 'Search articles',
  visibility: 'Visibility',
  status: 'Status',
  newArticle: 'New article',
  editArticle: 'Edit article',
  fieldTitle: 'Title',
  slug: 'Slug',
  category: 'Category',
  brand: 'Brand',
  allBrands: 'All brands',
  body: 'Body',
  saving: 'Saving…',
  save: 'Save',
  cancel: 'Cancel',
  articlesLoadError: 'Could not load the articles:',
  retry: 'Retry',
  updated: 'Updated {{date}}',
  edit: 'Edit',
  delete: 'Delete',
  noArticles: 'No articles',
  noArticlesText: 'Create an article or adjust the filters.',
  categoryCount: '{{n}} categories',
  searchCategories: 'Search categories',
  newCategory: 'New category',
  editCategory: 'Edit category',
  name: 'Name',
  order: 'Order',
  categoriesLoadError: 'Could not load the categories:',
  orderN: 'Order {{n}}',
  noCategories: 'No categories',
  noCategoriesText: 'Create a category to organize the articles.',
  backToHelp: '← Back to the help center',
  moreIn: 'More in {{name}}',
  thisSection: 'this section',
  heroTitle: 'How can we help you?',
  searchHelp: 'Search help',
  searchHelpPh: 'Search for a guide, topic or keyword',
  filterCategory: 'Filter by category',
  all: 'All',
  noResults: 'No results',
  noResultsText: 'Try different words or remove the category filter.',
  readGuide: 'Read guide →',
  prev: 'Previous',
  next: 'Next',
}, true, true);
const tr = (key: string, opts?: Record<string, unknown>): string => String(i18n.t(key, { ns: NS, ...opts }));

const PAGE_SIZE = 50;
type Section = 'articles' | 'categories' | 'reader';
type ArticleDraft = { id?: string; version?: number; title: string; slug: string; body: string; kb_category_id: string; brand_id: string; visibility: KbVisibility; status: KbStatus };
type CategoryDraft = { id?: string; version?: number; name: string; slug: string; visibility: KbVisibility; sort_order: string };
const slugify = (value: string) => value.normalize('NFD').replace(/[\u0300-\u036f]/g, '').toLowerCase().trim().replace(/[^a-z0-9]+/g, '-').replace(/^-|-$/g, '');
const visibilityOptions = (): [KbVisibility | '', string][] => [['', tr('allVisibility')], ['public', tr('public')], ['internal', tr('internal')]];
const statusOptions = (): [KbStatus | '', string][] => [['', tr('allStatuses')], ['draft', tr('draft')], ['published', tr('published')], ['archived', tr('archived')]];
const visibilityLabel = (value: KbVisibility) => value === 'public' ? tr('public') : tr('internal');
const statusLabel = (value: KbStatus) => value === 'draft' ? tr('draft') : value === 'published' ? tr('published') : tr('archived');

export default function AyudaView(_props: ViewProps) {
  const { t } = useTranslation(NS);
  const { toast } = useApp();
  const [section, setSection] = useState<Section>('articles');
  const [query, setQuery] = useState('');
  const [visibility, setVisibility] = useState<KbVisibility | ''>('');
  const [status, setStatus] = useState<KbStatus | ''>('');
  const [cursor, setCursor] = useState<string | null>(null);
  const [categoryCursor, setCategoryCursor] = useState<string | null>(null);
  const [reload, setReload] = useState(0);
  const [articleDraft, setArticleDraft] = useState<ArticleDraft | null>(null);
  const [categoryDraft, setCategoryDraft] = useState<CategoryDraft | null>(null);
  const [selectedId, setSelectedId] = useState<string | null>(null);
  const [busy, setBusy] = useState(false);
  const changed = () => setReload((n) => n + 1);
  const articleList = useLoad(() => api.support.kb.articles.list({ q: query.trim() || undefined, filter: section === 'articles' ? { visibility, status } : {}, cursor: section === 'articles' ? cursor : null, size: PAGE_SIZE, sort: '-updated_at' }), [query, visibility, status, cursor, section, reload]);
  const categoryList = useLoad(() => api.support.kb.categories.list({ q: section === 'categories' ? query.trim() || undefined : undefined, cursor: categoryCursor, size: PAGE_SIZE, sort: 'sort_order' }), [section, query, categoryCursor, reload]);
  const brands = useLoad(() => api.brands.list({ size: PAGE_SIZE, sort: 'name', filter: { status: 'active' } }), []);
  const rows = articleList.data?.data ?? [];
  const categories = categoryList.data?.data ?? [];
  const [readerCat, setReaderCat] = useState('');
  const openArticle = rows.find((article) => article.id === selectedId) ?? null;
  const readerCategories = [...new Set(rows.map((article) => article.category?.name ?? t('noCategory')))];
  const readerRows = rows.filter((article) => !readerCat || (article.category?.name ?? t('noCategory')) === readerCat);
  const related = openArticle ? rows.filter((article) => article.id !== openArticle.id && (article.category?.name ?? '') === (openArticle.category?.name ?? '')).slice(0, 3) : [];

  const beginNewArticle = () => setArticleDraft({ title: '', slug: '', body: '', kb_category_id: '', brand_id: '', visibility: 'internal', status: 'draft' });
  const editArticle = (article: KbArticle) => setArticleDraft({ id: article.id, version: article.version, title: article.title, slug: article.slug, body: article.body, kb_category_id: article.kb_category_id ?? '', brand_id: article.brand_id ?? '', visibility: article.visibility, status: article.status });
  const saveArticle = async (event: FormEvent<HTMLFormElement>) => {
    event.preventDefault();
    if (!articleDraft) return;
    setBusy(true);
    const input: KbArticleInput = { title: articleDraft.title.trim(), slug: articleDraft.slug.trim(), body: articleDraft.body, kb_category_id: articleDraft.kb_category_id || null, brand_id: articleDraft.brand_id || null, visibility: articleDraft.visibility, status: articleDraft.status };
    try {
      if (articleDraft.id) await api.support.kb.articles.update(articleDraft.id, articleDraft.version ?? 0, input);
      else await api.support.kb.articles.create(input);
      toast(articleDraft.id ? t('articleUpdated') : t('articleCreated'), input.title);
      setArticleDraft(null); changed();
    } catch (error) {
      toast(isProblem(error) && error.status === 409 ? t('versionConflict') : t('articleSaveFailed'), errorText(error), 'err');
      if (isProblem(error) && (error.status === 409 || error.code === 'version_conflict')) {
        if (articleDraft.id) { try { const fresh = await api.support.kb.articles.get(articleDraft.id); editArticle(fresh); } catch { changed(); } }
        changed();
      }
    } finally { setBusy(false); }
  };
  const removeArticle = async (article: KbArticle) => {
    if (!window.confirm(t('articleConfirm', { title: article.title }))) return;
    setBusy(true);
    try { await api.support.kb.articles.remove(article.id, article.version); toast(t('articleDeleted'), article.title, 'warn'); changed(); }
    catch (error) { toast(t('articleDeleteFailed'), errorText(error), 'err'); if (isProblem(error) && (error.status === 409 || error.code === 'version_conflict')) { try { await api.support.kb.articles.get(article.id); } catch { /* el registro pudo haber sido eliminado */ } finally { changed(); } } }
    finally { setBusy(false); }
  };
  const editCategory = (category: KbCategory) => setCategoryDraft({ id: category.id, version: category.version, name: category.name, slug: category.slug, visibility: category.visibility, sort_order: String(category.sort_order) });
  const saveCategory = async (event: FormEvent<HTMLFormElement>) => {
    event.preventDefault();
    if (!categoryDraft) return;
    setBusy(true);
    const input: KbCategoryInput = { name: categoryDraft.name.trim(), slug: categoryDraft.slug.trim(), visibility: categoryDraft.visibility, sort_order: Number(categoryDraft.sort_order) };
    try {
      if (categoryDraft.id) await api.support.kb.categories.update(categoryDraft.id, categoryDraft.version ?? 0, input);
      else await api.support.kb.categories.create(input);
      toast(categoryDraft.id ? t('categoryUpdated') : t('categoryCreated'), input.name);
      setCategoryDraft(null); changed();
    } catch (error) {
      toast(isProblem(error) && error.status === 409 ? t('versionConflict') : t('categorySaveFailed'), errorText(error), 'err');
      if (isProblem(error) && (error.status === 409 || error.code === 'version_conflict')) {
        if (categoryDraft.id) { try { const fresh = await api.support.kb.categories.get(categoryDraft.id); editCategory(fresh); } catch { changed(); } }
        changed();
      }
    } finally { setBusy(false); }
  };
  const removeCategory = async (category: KbCategory) => {
    if (!window.confirm(t('categoryConfirm', { name: category.name }))) return;
    setBusy(true);
    try { await api.support.kb.categories.remove(category.id, category.version); toast(t('categoryDeleted'), category.name, 'warn'); changed(); }
    catch (error) { toast(t('categoryDeleteFailed'), errorText(error), 'err'); if (isProblem(error) && (error.status === 409 || error.code === 'version_conflict')) { try { await api.support.kb.categories.get(category.id); } catch { /* el registro pudo haber sido eliminado */ } finally { changed(); } } }
    finally { setBusy(false); }
  };

  return <>
    <style>{AYUDA_CSS}</style>
    <PageHead crumbs={[[ t('crumbSupport'), 'tickets' ], [ t('title'), 'ayuda' ]]} title={t('title')} sub={t('sub')} />
    <div className="seg" role="tablist" aria-label={t('sections')}>
      {([['articles', t('tabArticles')], ['categories', t('tabCategories')], ['reader', t('tabReader')]] as [Section, string][]).map(([id, label]) => <button key={id} type="button" role="tab" aria-selected={section === id} aria-pressed={section === id} onClick={() => { setSection(id); setQuery(''); setCursor(null); setCategoryCursor(null); }}>{label}</button>)}
    </div>

    {section === 'articles' ? <>
      <Toolbar count={t('articleCount', { n: `${rows.length}${articleList.data?.meta?.has_more ? '+' : ''}` })}><SearchBox label={t('searchArticles')} placeholder={t('searchArticles')} value={query} onChange={(v) => { setQuery(v); setCursor(null); }} />
        
        <Select label={t('visibility')} value={visibility} onChange={(value) => { setVisibility(value as KbVisibility | ''); setCursor(null); }} options={visibilityOptions()} />
        <Select label={t('status')} value={status} onChange={(value) => { setStatus(value as KbStatus | ''); setCursor(null); }} options={statusOptions()} />
        <button className="btn primary" type="button" onClick={beginNewArticle}><Icon name="plus" size="sm" /> {t('newArticle')}</button>
      </Toolbar>
      {articleDraft ? <form className="card card-b" onSubmit={(event) => void saveArticle(event)} style={{ display: 'grid', gap: 14, marginBottom: 16 }}>
        <h2 className="sec">{articleDraft.id ? t('editArticle') : t('newArticle')}</h2>
        <div className="form-grid">
          <label className="field">{t('fieldTitle')}<input className="input" required maxLength={255} value={articleDraft.title} onChange={(e) => setArticleDraft({ ...articleDraft, title: e.target.value, slug: !articleDraft.slug || articleDraft.slug === slugify(articleDraft.title) ? slugify(e.target.value) : articleDraft.slug })} /></label>
          <label className="field">{t('slug')}<input className="input" required maxLength={255} value={articleDraft.slug} onChange={(e) => setArticleDraft({ ...articleDraft, slug: slugify(e.target.value) })} /></label>
          <label className="field">{t('category')}<select className="select" value={articleDraft.kb_category_id} onChange={(e) => setArticleDraft({ ...articleDraft, kb_category_id: e.target.value })}><option value="">{t('noCategory')}</option>{categories.map((category) => <option key={category.id} value={category.id}>{category.name}</option>)}</select></label>
          <label className="field">{t('brand')}<select className="select" value={articleDraft.brand_id} onChange={(e) => setArticleDraft({ ...articleDraft, brand_id: e.target.value })}><option value="">{t('allBrands')}</option>{(brands.data?.data ?? []).map((brand) => <option key={brand.id} value={brand.id}>{brand.name}</option>)}</select></label>
          <label className="field">{t('visibility')}<select className="select" value={articleDraft.visibility} onChange={(e) => setArticleDraft({ ...articleDraft, visibility: e.target.value as KbVisibility })}><option value="public">{t('public')}</option><option value="internal">{t('internal')}</option></select></label>
          <label className="field">{t('status')}<select className="select" value={articleDraft.status} onChange={(e) => setArticleDraft({ ...articleDraft, status: e.target.value as KbStatus })}><option value="draft">{t('draft')}</option><option value="published">{t('published')}</option><option value="archived">{t('archived')}</option></select></label>
          <label className="field full">{t('body')}<textarea className="input" rows={12} value={articleDraft.body} onChange={(e) => setArticleDraft({ ...articleDraft, body: e.target.value })} /></label>
        </div>
        <div><button className="btn primary" disabled={busy}>{busy ? t('saving') : t('save')}</button>{' '}<button className="btn" type="button" disabled={busy} onClick={() => setArticleDraft(null)}>{t('cancel')}</button></div>
      </form> : null}
      <section aria-busy={articleList.loading}>
        {articleList.error ? <Note kind="warn" role="alert">{t('articlesLoadError')} {errorText(articleList.error)} <button className="btn sm" type="button" onClick={articleList.reload}>{t('retry')}</button></Note>
          : articleList.loading && !articleList.data ? <Skeleton variant="table" rows={5} />
            : rows.length ? <><ul className="ay-list">{rows.map((article) => <li key={article.id} className="ay-row">
              <div className="ay-row-main">
                <div className="ay-row-title">{article.title}</div>
                <div className="ay-row-meta"><span className="ay-cat">{article.category?.name ?? t('noCategory')}</span><span aria-hidden="true">·</span><span>{article.brand?.name ?? t('allBrands')}</span><span aria-hidden="true">·</span><span>{t('updated', { date: new Date(article.updated_at).toLocaleDateString(t('locale'), { day: 'numeric', month: 'short', year: 'numeric' }) })}</span></div>
                <div className="ay-row-slug mono">/{article.slug}</div>
              </div>
              <div className="ay-row-chips"><Chip>{visibilityLabel(article.visibility)}</Chip><Chip kind={article.status === 'published' ? 'ok' : article.status === 'draft' ? 'warn' : 'neutral'}>{statusLabel(article.status)}</Chip></div>
              <div className="ay-row-actions"><button className="btn sm" type="button" onClick={() => editArticle(article)}>{t('edit')}</button><button className="btn sm danger" type="button" disabled={busy} onClick={() => void removeArticle(article)}>{t('delete')}</button></div>
            </li>)}</ul><Pager meta={articleList.data?.meta ?? { prev_cursor: null, next_cursor: null }} loading={articleList.loading} cursor={cursor} setCursor={setCursor} /></> : <EmptyState title={t('noArticles')} text={t('noArticlesText')} />}
      </section>
    </> : null}

    {section === 'categories' ? <>
      <Toolbar count={t('categoryCount', { n: `${categories.length}${categoryList.data?.meta?.has_more ? '+' : ''}` })}><SearchBox label={t('searchCategories')} placeholder={t('searchCategories')} value={query} onChange={(v) => { setQuery(v); setCategoryCursor(null); }} />
        
        <button className="btn primary" type="button" onClick={() => setCategoryDraft({ name: '', slug: '', visibility: 'internal', sort_order: '0' })}><Icon name="plus" size="sm" /> {t('newCategory')}</button>
      </Toolbar>
      {categoryDraft ? <form className="card card-b" onSubmit={(event) => void saveCategory(event)} style={{ display: 'grid', gap: 14, marginBottom: 16 }}>
        <h2 className="sec">{categoryDraft.id ? t('editCategory') : t('newCategory')}</h2><div className="form-grid">
          <label className="field">{t('name')}<input className="input" required maxLength={255} value={categoryDraft.name} onChange={(e) => setCategoryDraft({ ...categoryDraft, name: e.target.value, slug: !categoryDraft.slug || categoryDraft.slug === slugify(categoryDraft.name) ? slugify(e.target.value) : categoryDraft.slug })} /></label>
          <label className="field">{t('slug')}<input className="input" required maxLength={255} value={categoryDraft.slug} onChange={(e) => setCategoryDraft({ ...categoryDraft, slug: slugify(e.target.value) })} /></label>
          <label className="field">{t('visibility')}<select className="select" value={categoryDraft.visibility} onChange={(e) => setCategoryDraft({ ...categoryDraft, visibility: e.target.value as KbVisibility })}><option value="public">{t('public')}</option><option value="internal">{t('internal')}</option></select></label>
          <label className="field">{t('order')}<input className="input" type="number" step="1" value={categoryDraft.sort_order} onChange={(e) => setCategoryDraft({ ...categoryDraft, sort_order: e.target.value })} /></label>
        </div><div><button className="btn primary" disabled={busy}>{busy ? t('saving') : t('save')}</button>{' '}<button className="btn" type="button" disabled={busy} onClick={() => setCategoryDraft(null)}>{t('cancel')}</button></div>
      </form> : null}
      <section aria-busy={categoryList.loading}>{categoryList.error ? <Note kind="warn" role="alert">{t('categoriesLoadError')} {errorText(categoryList.error)} <button className="btn sm" type="button" onClick={categoryList.reload}>{t('retry')}</button></Note>
        : categoryList.loading && !categoryList.data ? <Skeleton variant="table" rows={4} />
          : categories.length ? <><div className="ay-grid">{categories.map((category) => <article key={category.id} className="ay-card">
            <div className="ay-card-top"><span className="ay-badge" aria-hidden="true">{category.name.trim().charAt(0).toUpperCase() || '#'}</span><Chip>{visibilityLabel(category.visibility)}</Chip></div>
            <h3 className="ay-card-title">{category.name}</h3>
            <div className="ay-row-slug mono">/{category.slug}</div>
            <div className="ay-card-foot"><span className="ay-row-meta">{t('orderN', { n: category.sort_order })}</span><span className="ay-row-actions"><button className="btn sm" type="button" onClick={() => editCategory(category)}>{t('edit')}</button><button className="btn sm danger" type="button" disabled={busy} onClick={() => void removeCategory(category)}>{t('delete')}</button></span></div>
          </article>)}</div><Pager meta={categoryList.data?.meta ?? { prev_cursor: null, next_cursor: null }} loading={categoryList.loading} cursor={categoryCursor} setCursor={setCategoryCursor} /></> : <EmptyState title={t('noCategories')} text={t('noCategoriesText')} />}</section>
    </> : null}

    {section === 'reader' ? <div className="ay-reader" aria-busy={articleList.loading}>
      {openArticle ? <div className="ay-read">
        <button className="btn sm" type="button" onClick={() => setSelectedId(null)}>{t('backToHelp')}</button>
        <article className="ay-paper">
          <div className="ay-eyebrow">{openArticle.category?.name ?? t('noCategory')}</div>
          <h2 className="ay-title">{openArticle.title}</h2>
          <div className="ay-row-chips"><Chip>{visibilityLabel(openArticle.visibility)}</Chip>{openArticle.status !== 'published' ? <Chip kind={openArticle.status === 'draft' ? 'warn' : 'neutral'}>{statusLabel(openArticle.status)}</Chip> : null}<span className="ay-row-meta">{t('updated', { date: new Date(openArticle.updated_at).toLocaleDateString(t('locale'), { day: 'numeric', month: 'long', year: 'numeric' }) })}</span></div>
          <div className="ay-body"><RichOut html={openArticle.body} /></div>
        </article>
        {related.length ? <div><div className="ay-eyebrow">{t('moreIn', { name: openArticle.category?.name ?? t('thisSection') })}</div><div className="ay-grid">{related.map((article) => <ArticleCard key={article.id} article={article} onOpen={() => setSelectedId(article.id)} />)}</div></div> : null}
      </div> : <>
        <div className="ay-hero">
          <h2 className="ay-hero-title">{t('heroTitle')}</h2>
          <input className="input ay-search" aria-label={t('searchHelp')} placeholder={t('searchHelpPh')} value={query} onChange={(e) => setQuery(e.target.value)} />
          {readerCategories.length > 1 ? <div className="ay-pills" role="group" aria-label={t('filterCategory')}><button type="button" className="ay-pill" aria-pressed={!readerCat} onClick={() => setReaderCat('')}>{t('all')}</button>{readerCategories.map((name) => <button key={name} type="button" className="ay-pill" aria-pressed={readerCat === name} onClick={() => setReaderCat(name)}>{name}</button>)}</div> : null}
        </div>
        {articleList.error ? <Note kind="warn" role="alert">{t('articlesLoadError')} {errorText(articleList.error)} <button className="btn sm" type="button" onClick={articleList.reload}>{t('retry')}</button></Note>
          : articleList.loading && !articleList.data ? <Skeleton variant="table" rows={4} />
            : readerRows.length ? <div className="ay-grid">{readerRows.map((article) => <ArticleCard key={article.id} article={article} onOpen={() => setSelectedId(article.id)} />)}</div> : <EmptyState title={t('noResults')} text={t('noResultsText')} />}
      </>}
    </div> : null}
  </>;
}

const excerpt = (html: string) => html.replace(/<[^>]+>/g, ' ').replace(/&nbsp;/g, ' ').replace(/\s+/g, ' ').trim().slice(0, 150);

function ArticleCard({ article, onOpen }: { article: KbArticle; onOpen: () => void }) {
  const { t } = useTranslation(NS);
  const text = excerpt(article.body);
  return <button type="button" className="ay-card ay-card-btn" onClick={onOpen}>
    <div className="ay-card-top"><span className="ay-badge" aria-hidden="true">{(article.category?.name ?? '?').trim().charAt(0).toUpperCase()}</span><span className="ay-cat">{article.category?.name ?? t('noCategory')}</span></div>
    <h3 className="ay-card-title">{article.title}</h3>
    {text ? <p className="ay-excerpt">{text}{text.length >= 150 ? '…' : ''}</p> : null}
    <span className="ay-more">{t('readGuide')}</span>
  </button>;
}

const AYUDA_CSS = `
.ay-list{list-style:none;margin:0;padding:0;display:grid;gap:10px}
.ay-row{display:grid;grid-template-columns:minmax(0,1fr) auto auto;align-items:center;gap:16px;padding:14px 18px;background:var(--surface);border:1px solid var(--border);border-radius:12px;transition:border-color .15s,box-shadow .15s}
.ay-row:hover{border-color:var(--brand-line);box-shadow:0 2px 10px rgba(0,0,0,.06)}
.ay-row-title{font-weight:650;font-size:15px;color:var(--text);overflow-wrap:anywhere}
.ay-row-meta{display:flex;flex-wrap:wrap;align-items:center;gap:6px;font-size:12.5px;color:var(--muted);margin-top:3px}
.ay-row-slug{font-size:11.5px;color:var(--faint);margin-top:2px}
.ay-row-chips{display:flex;flex-wrap:wrap;align-items:center;gap:6px}
.ay-row-actions{display:flex;gap:6px}
.ay-cat{color:var(--brand-text);font-weight:600}
.ay-grid{display:grid;grid-template-columns:repeat(auto-fill,minmax(250px,1fr));gap:14px}
.ay-card{display:flex;flex-direction:column;gap:8px;padding:18px;background:var(--surface);border:1px solid var(--border);border-radius:14px;text-align:left;color:var(--text);font:inherit}
.ay-card-btn{cursor:pointer;transition:transform .15s,border-color .15s,box-shadow .15s}
.ay-card-btn:hover,.ay-card-btn:focus-visible{transform:translateY(-2px);border-color:var(--brand-line);box-shadow:0 6px 18px rgba(0,0,0,.08)}
.ay-card-top{display:flex;align-items:center;justify-content:space-between;gap:8px;font-size:12.5px}
.ay-card-title{margin:0;font-size:16px;line-height:1.3;font-weight:700;overflow-wrap:anywhere}
.ay-card-foot{display:flex;align-items:center;justify-content:space-between;gap:8px;margin-top:auto;padding-top:8px;border-top:1px dashed var(--border)}
.ay-badge{display:inline-grid;place-items:center;width:32px;height:32px;border-radius:10px;background:var(--brand-soft);color:var(--brand-text);font-weight:700}
.ay-excerpt{margin:0;color:var(--muted);font-size:13.5px;line-height:1.5}
.ay-more{margin-top:auto;color:var(--brand-text);font-weight:600;font-size:13px}
.ay-reader{display:grid;gap:20px}
.ay-hero{display:grid;gap:14px;justify-items:center;text-align:center;padding:34px 20px;border-radius:16px;background:linear-gradient(135deg,var(--brand-soft),var(--surface-2));border:1px solid var(--border)}
.ay-hero-title{margin:0;font-size:26px;line-height:1.2;color:var(--text)}
.ay-search{width:min(560px,100%);padding:12px 16px;font-size:15px;border-radius:999px}
.ay-pills{display:flex;flex-wrap:wrap;justify-content:center;gap:8px}
.ay-pill{border:1px solid var(--border);background:var(--surface);color:var(--text-2);border-radius:999px;padding:5px 14px;font:inherit;font-size:13px;cursor:pointer}
.ay-pill:hover{border-color:var(--brand-line)}
.ay-pill[aria-pressed="true"]{background:var(--brand);border-color:var(--brand);color:var(--brand-ink)}
.ay-read{display:grid;gap:22px;justify-items:start}
.ay-read>div{width:100%}
.ay-paper{width:min(760px,100%);margin-inline:auto;display:grid;gap:12px;padding:32px 36px;background:var(--surface);border:1px solid var(--border);border-radius:16px}
.ay-eyebrow{font-size:12px;letter-spacing:.08em;text-transform:uppercase;font-weight:700;color:var(--brand-text);margin-bottom:10px}
.ay-paper .ay-eyebrow{margin:0}
.ay-title{margin:0;font-size:28px;line-height:1.2;color:var(--text)}
.ay-body{margin-top:8px;padding-top:18px;border-top:1px solid var(--border);font-size:15.5px;line-height:1.7;color:var(--text-2)}
@media (max-width:720px){.ay-row{grid-template-columns:1fr}.ay-paper{padding:20px}.ay-hero-title{font-size:21px}}
`;

function Pager({ meta, loading, cursor, setCursor }: { meta: { prev_cursor: string | null; next_cursor: string | null }; loading: boolean; cursor: string | null; setCursor: (value: string | null) => void }) {
  const { t } = useTranslation(NS);
  if (!meta.prev_cursor && !meta.next_cursor) return null;
  return <div className="card-b" style={{ display: 'flex', justifyContent: 'flex-end', gap: 8 }}><button className="btn sm" type="button" disabled={loading || !meta.prev_cursor} onClick={() => setCursor(meta.prev_cursor)}>{t('prev')}</button><button className="btn sm" type="button" disabled={loading || !meta.next_cursor || cursor === meta.next_cursor} onClick={() => setCursor(meta.next_cursor)}>{t('next')}</button></div>;
}
