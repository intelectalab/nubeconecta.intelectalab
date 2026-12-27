/** Macros de respuesta: textos predefinidos que el equipo inserta al responder un ticket. */
import { useTranslation } from 'react-i18next';
import i18n from '../../i18n';
import { useState, type FormEvent } from 'react';
import { isProblem, type CursorPage, type Macro } from '@hub/api';
import { useApp } from '../../app/context';
import type { ViewProps } from '../../app/routes';
import { DataTable, type Column } from '../../components/DataTable';
import { Icon } from '../../components/Icon';
import { Modal } from '../../components/Modal';
import { Chip, EmptyState, Note, PageHead, Select, Skeleton, Toolbar } from '../../components/ui';
import { hub } from '../../auth/client';
import { errorText, useCan, useLoad } from './clientes/shared';

// Textos propios de la vista, co-ubicados en su espacio de nombres.
const NS = 'macros-view';
i18n.addResourceBundle('es', NS, {
  deleteTitle: 'Eliminar macro',
  deleteBody: 'Se eliminará «{{title}}». Esta acción no se puede deshacer.',
  delete: 'Eliminar',
  deleted: 'Macro eliminada',
  deleteFailed: 'No se pudo eliminar',
  colTitle: 'Título',
  category: 'Categoría',
  status: 'Estado',
  active: 'Activa',
  inactive: 'Inactiva',
  order: 'Orden',
  edit: 'Editar',
  support: 'Soporte',
  title: 'Macros de respuesta',
  sub: 'Respuestas listas para insertar al contestar un ticket.',
  noPermission: 'No tiene permiso para consultar las macros.',
  loading: 'Cargando…',
  count: '{{n}} macros',
  allStatuses: 'Todos los estados',
  actives: 'Activas',
  inactives: 'Inactivas',
  newMacro: 'Nueva macro',
  loadError: 'No se pudieron cargar las macros:',
  retry: 'Reintentar',
  empty: 'Sin macros',
  emptyText: 'Cree una macro para responder más rápido a las consultas frecuentes.',
  prev: 'Anterior',
  next: 'Siguiente',
  updated: 'Macro actualizada',
  created: 'Macro creada',
  reloaded: '{{error}} Se recargó el listado.',
  editTitle: 'Editar {{title}}',
  titleReq: 'Título*',
  replyText: 'Texto de la respuesta*',
  cancel: 'Cancelar',
  saving: 'Guardando…',
  save: 'Guardar macro',
}, true, true);
i18n.addResourceBundle('en', NS, {
  deleteTitle: 'Delete macro',
  deleteBody: '"{{title}}" will be deleted. This action cannot be undone.',
  delete: 'Delete',
  deleted: 'Macro deleted',
  deleteFailed: 'Could not delete',
  colTitle: 'Title',
  category: 'Category',
  status: 'Status',
  active: 'Active',
  inactive: 'Inactive',
  order: 'Order',
  edit: 'Edit',
  support: 'Support',
  title: 'Reply macros',
  sub: 'Ready-made replies to insert when answering a ticket.',
  noPermission: 'You do not have permission to view macros.',
  loading: 'Loading…',
  count: '{{n}} macros',
  allStatuses: 'All statuses',
  actives: 'Active',
  inactives: 'Inactive',
  newMacro: 'New macro',
  loadError: 'Could not load the macros:',
  retry: 'Retry',
  empty: 'No macros',
  emptyText: 'Create a macro to answer frequent questions faster.',
  prev: 'Previous',
  next: 'Next',
  updated: 'Macro updated',
  created: 'Macro created',
  reloaded: '{{error}} The list was reloaded.',
  editTitle: 'Edit {{title}}',
  titleReq: 'Title*',
  replyText: 'Reply text*',
  cancel: 'Cancel',
  saving: 'Saving…',
  save: 'Save macro',
}, true, true);

const PAGE_SIZE = 25;

export default function MacrosView(_props: ViewProps) {
  const { t } = useTranslation(NS);
  const can = useCan();
  const { toast, dialogs } = useApp();
  const [active, setActive] = useState('');
  const [cursor, setCursor] = useState<string | null>(null);
  const [reload, setReload] = useState(0);
  const [editing, setEditing] = useState<Macro | 'new' | null>(null);
  const canView = can('helpdesk.macro.view');
  const result = useLoad(() => canView
    ? hub.support.macros.list({ size: PAGE_SIZE, cursor, filter: { is_active: active === '' ? '' : active === 'true' } })
    : Promise.resolve<CursorPage<Macro>>({ data: [], meta: { next_cursor: null, prev_cursor: null, has_more: false, page_size: PAGE_SIZE }, links: { next: null, prev: null } }),
  [canView, active, cursor, reload]);
  const rows = result.data?.data ?? [];
  const meta = result.data?.meta;
  const changed = () => setReload((n) => n + 1);

  function remove(macro: Macro) {
    dialogs.confirm({
      title: t('deleteTitle'),
      body: <p style={{ margin: 0 }}>{t('deleteBody', { title: macro.title })}</p>,
      okLabel: t('delete'), danger: true,
      onOk: async () => {
        try { await hub.support.macros.remove(macro.id); toast(t('deleted'), macro.title, 'warn'); changed(); }
        catch (e) { toast(t('deleteFailed'), errorText(e), 'err'); if (isProblem(e) && e.code === 'version_conflict') changed(); }
      },
    });
  }

  const columns: Column<Macro>[] = [
    { key: 'title', header: t('colTitle'), className: 'strong', render: (m) => m.title },
    { key: 'category', header: t('category'), render: (m) => m.category ?? '—' },
    { key: 'active', header: t('status'), render: (m) => <Chip kind={m.is_active ? 'ok' : 'neutral'}>{m.is_active ? t('active') : t('inactive')}</Chip> },
    { key: 'order', header: t('order'), align: 'r', render: (m) => m.sort_order },
    { key: 'actions', header: '', align: 'r', render: (m) => <div style={{ display: 'flex', justifyContent: 'flex-end', gap: 6 }}>
      {can('helpdesk.macro.update') ? <button type="button" className="btn sm" onClick={() => setEditing(m)}>{t('edit')}</button> : null}
      {can('helpdesk.macro.delete') ? <button type="button" className="btn sm danger" onClick={() => remove(m)}>{t('delete')}</button> : null}
    </div> },
  ];

  return <>
    <PageHead crumbs={[[t('support'), 'tickets'], [t('title'), 'macros']]} title={t('title')} sub={t('sub')} />
    <section className="card">
      {!canView ? <div className="card-b"><Note kind="warn">{t('noPermission')}</Note></div> : <>
        <Toolbar count={result.loading ? t('loading') : t('count', { n: `${rows.length}${meta?.has_more ? '+' : ''}` })}>
          <Select label={t('status')} value={active} onChange={(v) => { setActive(v); setCursor(null); }} options={[['', t('allStatuses')], ['true', t('actives')], ['false', t('inactives')]]} />
          {can('helpdesk.macro.create') ? <button type="button" className="btn primary" onClick={() => setEditing('new')}><Icon name="plus" size="sm" /> {t('newMacro')}</button> : null}
        </Toolbar>
        {result.error ? <div className="card-b"><Note kind="warn">{t('loadError')} {errorText(result.error)} <button className="btn sm" onClick={result.reload}>{t('retry')}</button></Note></div>
          : result.loading && !result.data ? <Skeleton variant="table" rows={4} />
            : !rows.length ? <EmptyState title={t('empty')} text={t('emptyText')} />
              : <><DataTable columns={columns} rows={rows} rowKey={(m) => m.id} caption={t('title')} />
                {meta?.prev_cursor || meta?.next_cursor ? <div className="card-b" style={{ display: 'flex', justifyContent: 'flex-end', gap: 8 }}>
                  <button className="btn sm" disabled={result.loading || !meta.prev_cursor} onClick={() => setCursor(meta.prev_cursor)}>{t('prev')}</button>
                  <button className="btn sm" disabled={result.loading || !meta.next_cursor} onClick={() => setCursor(meta.next_cursor)}>{t('next')}</button>
                </div> : null}</>}
      </>}
    </section>
    {editing ? <MacroForm macro={editing === 'new' ? undefined : editing} onClose={() => setEditing(null)} onSaved={changed} /> : null}
  </>;
}

function MacroForm({ macro, onClose, onSaved }: { macro?: Macro; onClose: () => void; onSaved: () => void }) {
  const { t } = useTranslation(NS);
  const { toast } = useApp();
  const [title, setTitle] = useState(macro?.title ?? '');
  const [category, setCategory] = useState(macro?.category ?? '');
  const [body, setBody] = useState(macro?.body ?? '');
  const [active, setActive] = useState(macro?.is_active ?? true);
  const [order, setOrder] = useState(String(macro?.sort_order ?? 0));
  const [busy, setBusy] = useState(false);
  const [message, setMessage] = useState('');
  const submit = async (e: FormEvent) => {
    e.preventDefault(); setBusy(true); setMessage('');
    const input = { title: title.trim(), body, category: category.trim() || null, is_active: active, sort_order: Number(order) || 0 };
    try {
      if (macro) await hub.support.macros.update(macro.id, macro.version, input);
      else await hub.support.macros.create(input);
      toast(macro ? t('updated') : t('created'), input.title); onSaved(); onClose();
    } catch (err) {
      setMessage(errorText(err));
      if (isProblem(err) && err.code === 'version_conflict') { setMessage(t('reloaded', { error: errorText(err) })); onSaved(); }
    } finally { setBusy(false); }
  };
  return <Modal open wide bare onClose={onClose} title={macro ? t('editTitle', { title: macro.title }) : t('newMacro')}>
    <form className="modal-b" onSubmit={(e) => void submit(e)}><div className="form-grid">
      <label className="field full">{t('titleReq')}<input required className="input" maxLength={160} value={title} onChange={(e) => setTitle(e.target.value)} /></label>
      <label className="field">{t('category')}<input className="input" maxLength={80} value={category} onChange={(e) => setCategory(e.target.value)} /></label>
      <label className="field">{t('order')}<input className="input" type="number" min="0" value={order} onChange={(e) => setOrder(e.target.value)} /></label>
      <label className="field full">{t('replyText')}<textarea required className="input" rows={10} value={body} onChange={(e) => setBody(e.target.value)} /></label>
      <label className="field" style={{ display: 'flex', alignItems: 'center', gap: 8 }}><input type="checkbox" checked={active} onChange={(e) => setActive(e.target.checked)} /> {t('active')}</label>
    </div>
    {message ? <p className="err" role="alert">{message}</p> : null}
    <div className="modal-f"><button type="button" className="btn" onClick={onClose}>{t('cancel')}</button><button className="btn primary" disabled={busy || !title.trim() || !body.trim()}>{busy ? t('saving') : t('save')}</button></div></form>
  </Modal>;
}
