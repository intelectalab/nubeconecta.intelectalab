import { useTranslation } from 'react-i18next';
import i18n from '../../i18n';
import { useMemo, useState, type FormEvent, type KeyboardEvent } from 'react';
import { CLAUSE_KIND_LABELS, isProblem, type ClauseKind, type ProposalClause, type ProposalClauseFilters } from '@hub/api';
import { useApp } from '../../app/context';
import { DataTable, type Column } from '../../components/DataTable';
import { Icon } from '../../components/Icon';
import { Modal } from '../../components/Modal';
import { Chip, EmptyState, Note, PageHead, SearchBox, Select, Skeleton, Toolbar } from '../../components/ui';
import { errorText, useCan, useLoad } from './clientes/shared';
import { hub } from '../../auth/client';

// Textos propios de la vista, co-ubicados en su espacio de nombres.
const NS = 'biblioteca-condiciones-view';
i18n.addResourceBundle('es', NS, {
  deleted: 'Condición eliminada',
  deleteFailed: 'No se pudo eliminar',
  type: 'Tipo',
  condition: 'Condición',
  tags: 'Etiquetas',
  order: 'Orden',
  status: 'Estado',
  active: 'Activa',
  inactive: 'Inactiva',
  edit: 'Editar',
  delete: 'Eliminar',
  sales: 'Comercial',
  title: 'Biblioteca de condiciones',
  sub: 'Frases reutilizables para las propuestas de proyecto: qué incluye, qué no, supuestos y condiciones.',
  newCondition: 'Nueva condición',
  loading: 'Cargando…',
  onPage: '{{n}} en esta página',
  search: 'Buscar condiciones',
  searchPh: 'Buscar texto o título…',
  allTypes: 'Todos los tipos',
  activeAndInactive: 'Activas e inactivas',
  onlyActive: 'Solo activas',
  onlyInactive: 'Solo inactivas',
  notInPlan: 'Su plan no incluye proyectos a medida.',
  loadError: 'No se pudo cargar:',
  retry: 'Reintentar',
  empty: 'Sin condiciones',
  emptyText: 'Aún no hay condiciones que coincidan. Cree una para reutilizarla en sus propuestas.',
  prev: 'Anterior',
  next: 'Siguiente',
  deleteTitle: 'Eliminar condición',
  cancel: 'Cancelar',
  deleting: 'Eliminando…',
  deleteAsk: '¿Eliminar esta condición de la biblioteca?',
  keepCopy: 'Las propuestas que ya la usan conservan su copia: no cambian.',
  textRequired: 'Escriba el texto de la condición.',
  updated: 'Condición actualizada',
  created: 'Condición creada',
  reopen: '{{error}} Cierre y vuelva a abrir la condición.',
  checkFields: 'Revise los campos. {{error}}',
  editCondition: 'Editar condición',
  copied: 'Se copia a cada propuesta que la use.',
  titleOptional: 'Título (opcional)',
  text: 'Texto de la condición',
  tagPh: 'Escriba y pulse Enter',
  add: 'Agregar',
  removeTag: 'Quitar etiqueta {{tag}}',
  activeHelp: 'Activa (disponible al armar propuestas)',
  saving: 'Guardando…',
  saveChanges: 'Guardar cambios',
  create: 'Crear condición',
}, true, true);
i18n.addResourceBundle('en', NS, {
  deleted: 'Condition deleted',
  deleteFailed: 'Could not delete',
  type: 'Type',
  condition: 'Condition',
  tags: 'Tags',
  order: 'Order',
  status: 'Status',
  active: 'Active',
  inactive: 'Inactive',
  edit: 'Edit',
  delete: 'Delete',
  sales: 'Sales',
  title: 'Conditions library',
  sub: 'Reusable phrases for project proposals: what is included, what is not, assumptions and conditions.',
  newCondition: 'New condition',
  loading: 'Loading…',
  onPage: '{{n}} on this page',
  search: 'Search conditions',
  searchPh: 'Search text or title…',
  allTypes: 'All types',
  activeAndInactive: 'Active and inactive',
  onlyActive: 'Active only',
  onlyInactive: 'Inactive only',
  notInPlan: 'Your plan does not include custom projects.',
  loadError: 'Could not load:',
  retry: 'Retry',
  empty: 'No conditions',
  emptyText: 'No matching conditions yet. Create one to reuse it in your proposals.',
  prev: 'Previous',
  next: 'Next',
  deleteTitle: 'Delete condition',
  cancel: 'Cancel',
  deleting: 'Deleting…',
  deleteAsk: 'Delete this condition from the library?',
  keepCopy: 'Proposals that already use it keep their own copy: they do not change.',
  textRequired: 'Enter the condition text.',
  updated: 'Condition updated',
  created: 'Condition created',
  reopen: '{{error}} Close and reopen the condition.',
  checkFields: 'Check the fields. {{error}}',
  editCondition: 'Edit condition',
  copied: 'It is copied into each proposal that uses it.',
  titleOptional: 'Title (optional)',
  text: 'Condition text',
  tagPh: 'Type and press Enter',
  add: 'Add',
  removeTag: 'Remove tag {{tag}}',
  activeHelp: 'Active (available when building proposals)',
  saving: 'Saving…',
  saveChanges: 'Save changes',
  create: 'Create condition',
}, true, true);

const PER = 25;
const KIND_CHIP: Record<ClauseKind, string> = { includes: 'ok', excludes: 'danger', assumption: 'info', clarification: 'neutral', condition: 'warn' };
const clip = (text: string, max = 140) => (text.length > max ? `${text.slice(0, max).trimEnd()}…` : text);

export default function BibliotecaCondicionesView() {
  const { t } = useTranslation(NS);
  const { toast } = useApp();
  const can = useCan();
  const [kind, setKind] = useState('');
  const [active, setActive] = useState('');
  const [q, setQ] = useState('');
  const [cursor, setCursor] = useState<string | null>(null);
  const [refresh, setRefresh] = useState(0);
  const [editing, setEditing] = useState<ProposalClause | 'new' | null>(null);
  const [removing, setRemoving] = useState<ProposalClause | null>(null);
  const [busy, setBusy] = useState(false);
  const filter = useMemo<ProposalClauseFilters>(() => ({ kind: kind as ClauseKind | '', is_active: active === '' ? undefined : active === '1' }), [kind, active]);
  const res = useLoad(() => hub.sales.proposalClauses.list({ filter, q: q || undefined, cursor, size: PER, sort: 'sort_order' }), [filter, q, cursor, refresh]);
  const rows = res.data?.data ?? [];
  const meta = res.data?.meta;
  const changeFilter = (fn: (s: string) => void) => (value: string) => { fn(value); setCursor(null); };
  const canUpdate = can('sales.proposal_clause.update');
  const canDelete = can('sales.proposal_clause.delete');

  const confirmRemove = async () => {
    if (!removing) return;
    setBusy(true);
    try {
      await hub.sales.proposalClauses.remove(removing.id);
      toast(t('deleted'), clip(removing.title ?? removing.body, 60));
      setRemoving(null); setRefresh((n) => n + 1);
    } catch (e) {
      toast(t('deleteFailed'), errorText(e), 'err');
    } finally { setBusy(false); }
  };

  const columns: Column<ProposalClause>[] = [
    { key: 'kind', header: t('type'), className: 'nw', render: (x) => <Chip kind={KIND_CHIP[x.kind]}>{CLAUSE_KIND_LABELS[x.kind]}</Chip> },
    { key: 'text', header: t('condition'), minWidth: 280, render: (x) => <>{x.title ? <b>{x.title}</b> : null}<div className={x.title ? 'sub' : undefined}>{clip(x.body)}</div></> },
    { key: 'tags', header: t('tags'), render: (x) => x.tags.length ? <>{x.tags.map((tag) => <Chip key={tag} kind="outline" style={{ marginRight: 4 }}>{tag}</Chip>)}</> : '—' },
    { key: 'order', header: t('order'), align: 'r', render: (x) => x.sort_order },
    { key: 'active', header: t('status'), render: (x) => <Chip kind={x.is_active ? 'ok' : 'neutral'}>{x.is_active ? t('active') : t('inactive')}</Chip> },
    ...(canUpdate || canDelete ? [{ key: 'actions', header: '', align: 'r' as const, className: 'nw', render: (x: ProposalClause) => <>
      {canUpdate ? <button type="button" className="btn sm" onClick={() => setEditing(x)}>{t('edit')}</button> : null}{' '}
      {canDelete ? <button type="button" className="btn sm danger" onClick={() => setRemoving(x)}>{t('delete')}</button> : null}</> }] : []),
  ];

  return <>
    <PageHead crumbs={[[t('sales'), 'cotizaciones'], [t('title')]]} title={t('title')}
      sub={t('sub')}
      actions={can('sales.proposal_clause.create') ? <button type="button" className="btn primary" onClick={() => setEditing('new')}><Icon name="plus" size="sm" />{t('newCondition')}</button> : null} />
    <section className="card">
      <Toolbar count={res.loading ? t('loading') : t('onPage', { n: `${rows.length}${meta?.has_more ? '+' : ''}` })}>
        <SearchBox label={t('search')} placeholder={t('searchPh')} value={q} onChange={(v) => { setQ(v); setCursor(null); }} />
        <Select value={kind} onChange={changeFilter(setKind)} label={t('type')} options={[['', t('allTypes')], ...Object.entries(CLAUSE_KIND_LABELS)]} />
        <Select value={active} onChange={changeFilter(setActive)} label={t('status')} options={[['', t('activeAndInactive')], ['1', t('onlyActive')], ['0', t('onlyInactive')]]} />
      </Toolbar>
      {res.error ? <div className="card-b"><Note kind="warn" role="alert">{isProblem(res.error) && res.error.code === 'feature_not_in_plan' ? t('notInPlan') : <>{t('loadError')} {errorText(res.error)}</>} <button type="button" className="btn sm" onClick={res.reload}>{t('retry')}</button></Note></div>
        : res.loading && !res.data ? <Skeleton variant="table" rows={5} />
        : !rows.length ? <EmptyState title={t('empty')} text={t('emptyText')} />
        : <><DataTable columns={columns} rows={rows} rowKey={(x) => x.id} caption={t('title')} />
          <div className="card-b" style={{ display: 'flex', justifyContent: 'flex-end', gap: 8 }}>
            <button type="button" className="btn sm" disabled={res.loading || !meta?.prev_cursor} onClick={() => setCursor(meta?.prev_cursor ?? null)}>{t('prev')}</button>
            <button type="button" className="btn sm" disabled={res.loading || !meta?.next_cursor} onClick={() => setCursor(meta?.next_cursor ?? null)}>{t('next')}</button>
          </div></>}
    </section>
    {editing ? <ClauseForm clause={editing === 'new' ? undefined : editing} onClose={() => setEditing(null)} onSaved={() => { setEditing(null); setRefresh((n) => n + 1); }} /> : null}
    {removing ? <Modal open onClose={() => setRemoving(null)} title={t('deleteTitle')}
      footer={<><button type="button" className="btn" onClick={() => setRemoving(null)}>{t('cancel')}</button><button type="button" className="btn danger" disabled={busy} onClick={() => void confirmRemove()}>{busy ? t('deleting') : t('delete')}</button></>}>
      <p>{t('deleteAsk')}</p>
      <p className="sub">{clip(removing.title ?? removing.body, 200)}</p>
      <Note>{t('keepCopy')}</Note>
    </Modal> : null}
  </>;
}

function ClauseForm({ clause, onClose, onSaved }: { clause?: ProposalClause; onClose: () => void; onSaved: () => void }) {
  const { t } = useTranslation(NS);
  const { toast } = useApp();
  const [kind, setKind] = useState<ClauseKind>(clause?.kind ?? 'includes');
  const [title, setTitle] = useState(clause?.title ?? '');
  const [body, setBody] = useState(clause?.body ?? '');
  const [tags, setTags] = useState<string[]>(clause?.tags ?? []);
  const [tagDraft, setTagDraft] = useState('');
  const [isActive, setIsActive] = useState(clause?.is_active ?? true);
  const [busy, setBusy] = useState(false);
  const [message, setMessage] = useState('');
  const addTag = () => {
    const tag = tagDraft.trim();
    if (tag && !tags.includes(tag)) setTags((prev) => [...prev, tag]);
    setTagDraft('');
  };
  const onTagKey = (e: KeyboardEvent<HTMLInputElement>) => { if (e.key === 'Enter') { e.preventDefault(); addTag(); } };
  const submit = async (event: FormEvent) => {
    event.preventDefault(); setMessage('');
    if (!body.trim()) { setMessage(t('textRequired')); return; }
    const pending = tagDraft.trim();
    const finalTags = pending && !tags.includes(pending) ? [...tags, pending] : tags;
    const input = { kind, title: title.trim() || null, body: body.trim(), tags: finalTags, is_active: isActive };
    setBusy(true);
    try {
      if (clause) await hub.sales.proposalClauses.update(clause.id, clause.version, input);
      else await hub.sales.proposalClauses.create(input);
      toast(clause ? t('updated') : t('created'), CLAUSE_KIND_LABELS[kind]);
      onSaved();
    } catch (e) {
      if (isProblem(e) && e.status === 409) setMessage(t('reopen', { error: errorText(e) }));
      else if (isProblem(e) && e.status === 422) setMessage(t('checkFields', { error: errorText(e) }));
      else setMessage(errorText(e));
    } finally { setBusy(false); }
  };
  return <Modal open onClose={onClose} title={clause ? t('editCondition') : t('newCondition')} sub={t('copied')} bare>
    <form className="modal-b" onSubmit={(e) => void submit(e)}>
      <div className="grid g-2">
        <label className="field">{t('type')}<select className="select" value={kind} onChange={(e) => setKind(e.target.value as ClauseKind)}>{Object.entries(CLAUSE_KIND_LABELS).map(([v, l]) => <option key={v} value={v}>{l}</option>)}</select></label>
        <label className="field">{t('titleOptional')}<input className="input" value={title} maxLength={200} onChange={(e) => setTitle(e.target.value)} /></label>
      </div>
      <label className="field full" style={{ marginTop: 12 }}>{t('text')}<textarea className="input" rows={5} value={body} onChange={(e) => setBody(e.target.value)} /></label>
      <div className="field full" style={{ marginTop: 12 }}>
        <label htmlFor="clause-tag">{t('tags')}</label>
        <div style={{ display: 'flex', gap: 8 }}>
          <input id="clause-tag" className="input" placeholder={t('tagPh')} value={tagDraft} onChange={(e) => setTagDraft(e.target.value)} onKeyDown={onTagKey} />
          <button type="button" className="btn sm" onClick={addTag}>{t('add')}</button>
        </div>
        {tags.length ? <div style={{ marginTop: 8 }}>{tags.map((tag) => <Chip key={tag} kind="outline" style={{ marginRight: 4 }}>{tag} <button type="button" className="btn sm" aria-label={t('removeTag', { tag })} onClick={() => setTags((prev) => prev.filter((x) => x !== tag))}>×</button></Chip>)}</div> : null}
      </div>
      <label className="field" style={{ marginTop: 12, flexDirection: 'row', gap: 8, alignItems: 'center' }}><input type="checkbox" checked={isActive} onChange={(e) => setIsActive(e.target.checked)} />{t('activeHelp')}</label>
      <div className="err" role="alert">{message}</div>
      <div className="modal-f"><button type="button" className="btn" onClick={onClose}>{t('cancel')}</button><button type="submit" className="btn primary" disabled={busy}>{busy ? t('saving') : clause ? t('saveChanges') : t('create')}</button></div>
    </form>
  </Modal>;
}
