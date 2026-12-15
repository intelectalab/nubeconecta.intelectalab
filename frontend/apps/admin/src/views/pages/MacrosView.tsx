/** Macros de respuesta: textos predefinidos que el equipo inserta al responder un ticket. */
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

const PAGE_SIZE = 25;

export default function MacrosView(_props: ViewProps) {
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
      title: 'Eliminar macro',
      body: <p style={{ margin: 0 }}>Se eliminará «{macro.title}». Esta acción no se puede deshacer.</p>,
      okLabel: 'Eliminar', danger: true,
      onOk: async () => {
        try { await hub.support.macros.remove(macro.id); toast('Macro eliminada', macro.title, 'warn'); changed(); }
        catch (e) { toast('No se pudo eliminar', errorText(e), 'err'); if (isProblem(e) && e.code === 'version_conflict') changed(); }
      },
    });
  }

  const columns: Column<Macro>[] = [
    { key: 'title', header: 'Título', className: 'strong', render: (m) => m.title },
    { key: 'category', header: 'Categoría', render: (m) => m.category ?? '—' },
    { key: 'active', header: 'Estado', render: (m) => <Chip kind={m.is_active ? 'ok' : 'neutral'}>{m.is_active ? 'Activa' : 'Inactiva'}</Chip> },
    { key: 'order', header: 'Orden', align: 'r', render: (m) => m.sort_order },
    { key: 'actions', header: '', align: 'r', render: (m) => <div style={{ display: 'flex', justifyContent: 'flex-end', gap: 6 }}>
      {can('helpdesk.macro.update') ? <button type="button" className="btn sm" onClick={() => setEditing(m)}>Editar</button> : null}
      {can('helpdesk.macro.delete') ? <button type="button" className="btn sm danger" onClick={() => remove(m)}>Eliminar</button> : null}
    </div> },
  ];

  return <>
    <PageHead crumbs={[['Soporte', 'tickets'], ['Macros de respuesta', 'macros']]} title="Macros de respuesta" sub="Respuestas listas para insertar al contestar un ticket." />
    <section className="card">
      {!canView ? <div className="card-b"><Note kind="warn">No tiene permiso para consultar las macros.</Note></div> : <>
        <Toolbar count={result.loading ? 'Cargando…' : `${rows.length}${meta?.has_more ? '+' : ''} macros`}>
          <Select label="Estado" value={active} onChange={(v) => { setActive(v); setCursor(null); }} options={[['', 'Todos los estados'], ['true', 'Activas'], ['false', 'Inactivas']]} />
          {can('helpdesk.macro.create') ? <button type="button" className="btn primary" onClick={() => setEditing('new')}><Icon name="plus" size="sm" /> Nueva macro</button> : null}
        </Toolbar>
        {result.error ? <div className="card-b"><Note kind="warn">No se pudieron cargar las macros: {errorText(result.error)} <button className="btn sm" onClick={result.reload}>Reintentar</button></Note></div>
          : result.loading && !result.data ? <Skeleton variant="table" rows={4} />
            : !rows.length ? <EmptyState title="Sin macros" text="Cree una macro para responder más rápido a las consultas frecuentes." />
              : <><DataTable columns={columns} rows={rows} rowKey={(m) => m.id} caption="Macros de respuesta" />
                {meta?.prev_cursor || meta?.next_cursor ? <div className="card-b" style={{ display: 'flex', justifyContent: 'flex-end', gap: 8 }}>
                  <button className="btn sm" disabled={result.loading || !meta.prev_cursor} onClick={() => setCursor(meta.prev_cursor)}>Anterior</button>
                  <button className="btn sm" disabled={result.loading || !meta.next_cursor} onClick={() => setCursor(meta.next_cursor)}>Siguiente</button>
                </div> : null}</>}
      </>}
    </section>
    {editing ? <MacroForm macro={editing === 'new' ? undefined : editing} onClose={() => setEditing(null)} onSaved={changed} /> : null}
  </>;
}

function MacroForm({ macro, onClose, onSaved }: { macro?: Macro; onClose: () => void; onSaved: () => void }) {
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
      toast(macro ? 'Macro actualizada' : 'Macro creada', input.title); onSaved(); onClose();
    } catch (err) {
      setMessage(errorText(err));
      if (isProblem(err) && err.code === 'version_conflict') { setMessage(`${errorText(err)} Se recargó el listado.`); onSaved(); }
    } finally { setBusy(false); }
  };
  return <Modal open wide bare onClose={onClose} title={macro ? `Editar ${macro.title}` : 'Nueva macro'}>
    <form className="modal-b" onSubmit={(e) => void submit(e)}><div className="form-grid">
      <label className="field full">Título*<input required className="input" maxLength={160} value={title} onChange={(e) => setTitle(e.target.value)} /></label>
      <label className="field">Categoría<input className="input" maxLength={80} value={category} onChange={(e) => setCategory(e.target.value)} /></label>
      <label className="field">Orden<input className="input" type="number" min="0" value={order} onChange={(e) => setOrder(e.target.value)} /></label>
      <label className="field full">Texto de la respuesta*<textarea required className="input" rows={10} value={body} onChange={(e) => setBody(e.target.value)} /></label>
      <label className="field" style={{ display: 'flex', alignItems: 'center', gap: 8 }}><input type="checkbox" checked={active} onChange={(e) => setActive(e.target.checked)} /> Activa</label>
    </div>
    {message ? <p className="err" role="alert">{message}</p> : null}
    <div className="modal-f"><button type="button" className="btn" onClick={onClose}>Cancelar</button><button className="btn primary" disabled={busy || !title.trim() || !body.trim()}>{busy ? 'Guardando…' : 'Guardar macro'}</button></div></form>
  </Modal>;
}
