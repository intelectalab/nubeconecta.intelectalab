import { useMemo, useState, type FormEvent, type KeyboardEvent } from 'react';
import { CLAUSE_KIND_LABELS, isProblem, type ClauseKind, type ProposalClause, type ProposalClauseFilters } from '@hub/api';
import { useApp } from '../../app/context';
import { DataTable, type Column } from '../../components/DataTable';
import { Icon } from '../../components/Icon';
import { Modal } from '../../components/Modal';
import { Chip, EmptyState, Note, PageHead, SearchBox, Select, Skeleton, Toolbar } from '../../components/ui';
import { errorText, useCan, useLoad } from './clientes/shared';
import { hub } from '../../auth/client';

const PER = 25;
const KIND_CHIP: Record<ClauseKind, string> = { includes: 'ok', excludes: 'danger', assumption: 'info', clarification: 'neutral', condition: 'warn' };
const clip = (text: string, max = 140) => (text.length > max ? `${text.slice(0, max).trimEnd()}…` : text);

export default function BibliotecaCondicionesView() {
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
      toast('Condición eliminada', clip(removing.title ?? removing.body, 60));
      setRemoving(null); setRefresh((n) => n + 1);
    } catch (e) {
      toast('No se pudo eliminar', errorText(e), 'err');
    } finally { setBusy(false); }
  };

  const columns: Column<ProposalClause>[] = [
    { key: 'kind', header: 'Tipo', className: 'nw', render: (x) => <Chip kind={KIND_CHIP[x.kind]}>{CLAUSE_KIND_LABELS[x.kind]}</Chip> },
    { key: 'text', header: 'Condición', minWidth: 280, render: (x) => <>{x.title ? <b>{x.title}</b> : null}<div className={x.title ? 'sub' : undefined}>{clip(x.body)}</div></> },
    { key: 'tags', header: 'Etiquetas', render: (x) => x.tags.length ? <>{x.tags.map((t) => <Chip key={t} kind="outline" style={{ marginRight: 4 }}>{t}</Chip>)}</> : '—' },
    { key: 'order', header: 'Orden', align: 'r', render: (x) => x.sort_order },
    { key: 'active', header: 'Estado', render: (x) => <Chip kind={x.is_active ? 'ok' : 'neutral'}>{x.is_active ? 'Activa' : 'Inactiva'}</Chip> },
    ...(canUpdate || canDelete ? [{ key: 'actions', header: '', align: 'r' as const, className: 'nw', render: (x: ProposalClause) => <>
      {canUpdate ? <button type="button" className="btn sm" onClick={() => setEditing(x)}>Editar</button> : null}{' '}
      {canDelete ? <button type="button" className="btn sm danger" onClick={() => setRemoving(x)}>Eliminar</button> : null}</> }] : []),
  ];

  return <>
    <PageHead crumbs={[['Comercial', 'cotizaciones'], ['Biblioteca de condiciones']]} title="Biblioteca de condiciones"
      sub="Frases reutilizables para las propuestas de proyecto: qué incluye, qué no, supuestos y condiciones."
      actions={can('sales.proposal_clause.create') ? <button type="button" className="btn primary" onClick={() => setEditing('new')}><Icon name="plus" size="sm" />Nueva condición</button> : null} />
    <section className="card">
      <Toolbar count={res.loading ? 'Cargando…' : `${rows.length}${meta?.has_more ? '+' : ''} en esta página`}>
        <SearchBox label="Buscar condiciones" placeholder="Buscar texto o título…" value={q} onChange={(v) => { setQ(v); setCursor(null); }} />
        <Select value={kind} onChange={changeFilter(setKind)} label="Tipo" options={[['', 'Todos los tipos'], ...Object.entries(CLAUSE_KIND_LABELS)]} />
        <Select value={active} onChange={changeFilter(setActive)} label="Estado" options={[['', 'Activas e inactivas'], ['1', 'Solo activas'], ['0', 'Solo inactivas']]} />
      </Toolbar>
      {res.error ? <div className="card-b"><Note kind="warn" role="alert">{isProblem(res.error) && res.error.code === 'feature_not_in_plan' ? 'Su plan no incluye proyectos a medida.' : <>No se pudo cargar: {errorText(res.error)}</>} <button type="button" className="btn sm" onClick={res.reload}>Reintentar</button></Note></div>
        : res.loading && !res.data ? <Skeleton variant="table" rows={5} />
        : !rows.length ? <EmptyState title="Sin condiciones" text="Aún no hay condiciones que coincidan. Cree una para reutilizarla en sus propuestas." />
        : <><DataTable columns={columns} rows={rows} rowKey={(x) => x.id} caption="Biblioteca de condiciones" />
          <div className="card-b" style={{ display: 'flex', justifyContent: 'flex-end', gap: 8 }}>
            <button type="button" className="btn sm" disabled={res.loading || !meta?.prev_cursor} onClick={() => setCursor(meta?.prev_cursor ?? null)}>Anterior</button>
            <button type="button" className="btn sm" disabled={res.loading || !meta?.next_cursor} onClick={() => setCursor(meta?.next_cursor ?? null)}>Siguiente</button>
          </div></>}
    </section>
    {editing ? <ClauseForm clause={editing === 'new' ? undefined : editing} onClose={() => setEditing(null)} onSaved={() => { setEditing(null); setRefresh((n) => n + 1); }} /> : null}
    {removing ? <Modal open onClose={() => setRemoving(null)} title="Eliminar condición"
      footer={<><button type="button" className="btn" onClick={() => setRemoving(null)}>Cancelar</button><button type="button" className="btn danger" disabled={busy} onClick={() => void confirmRemove()}>{busy ? 'Eliminando…' : 'Eliminar'}</button></>}>
      <p>¿Eliminar esta condición de la biblioteca?</p>
      <p className="sub">{clip(removing.title ?? removing.body, 200)}</p>
      <Note>Las propuestas que ya la usan conservan su copia: no cambian.</Note>
    </Modal> : null}
  </>;
}

function ClauseForm({ clause, onClose, onSaved }: { clause?: ProposalClause; onClose: () => void; onSaved: () => void }) {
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
    const t = tagDraft.trim();
    if (t && !tags.includes(t)) setTags((prev) => [...prev, t]);
    setTagDraft('');
  };
  const onTagKey = (e: KeyboardEvent<HTMLInputElement>) => { if (e.key === 'Enter') { e.preventDefault(); addTag(); } };
  const submit = async (event: FormEvent) => {
    event.preventDefault(); setMessage('');
    if (!body.trim()) { setMessage('Escriba el texto de la condición.'); return; }
    const pending = tagDraft.trim();
    const finalTags = pending && !tags.includes(pending) ? [...tags, pending] : tags;
    const input = { kind, title: title.trim() || null, body: body.trim(), tags: finalTags, is_active: isActive };
    setBusy(true);
    try {
      if (clause) await hub.sales.proposalClauses.update(clause.id, clause.version, input);
      else await hub.sales.proposalClauses.create(input);
      toast(clause ? 'Condición actualizada' : 'Condición creada', CLAUSE_KIND_LABELS[kind]);
      onSaved();
    } catch (e) {
      if (isProblem(e) && e.status === 409) setMessage(`${errorText(e)} Cierre y vuelva a abrir la condición.`);
      else if (isProblem(e) && e.status === 422) setMessage(`Revise los campos. ${errorText(e)}`);
      else setMessage(errorText(e));
    } finally { setBusy(false); }
  };
  return <Modal open onClose={onClose} title={clause ? 'Editar condición' : 'Nueva condición'} sub="Se copia a cada propuesta que la use." bare>
    <form className="modal-b" onSubmit={(e) => void submit(e)}>
      <div className="grid g-2">
        <label className="field">Tipo<select className="select" value={kind} onChange={(e) => setKind(e.target.value as ClauseKind)}>{Object.entries(CLAUSE_KIND_LABELS).map(([v, l]) => <option key={v} value={v}>{l}</option>)}</select></label>
        <label className="field">Título (opcional)<input className="input" value={title} maxLength={200} onChange={(e) => setTitle(e.target.value)} /></label>
      </div>
      <label className="field full" style={{ marginTop: 12 }}>Texto de la condición<textarea className="input" rows={5} value={body} onChange={(e) => setBody(e.target.value)} /></label>
      <div className="field full" style={{ marginTop: 12 }}>
        <label htmlFor="clause-tag">Etiquetas</label>
        <div style={{ display: 'flex', gap: 8 }}>
          <input id="clause-tag" className="input" placeholder="Escriba y pulse Enter" value={tagDraft} onChange={(e) => setTagDraft(e.target.value)} onKeyDown={onTagKey} />
          <button type="button" className="btn sm" onClick={addTag}>Agregar</button>
        </div>
        {tags.length ? <div style={{ marginTop: 8 }}>{tags.map((t) => <Chip key={t} kind="outline" style={{ marginRight: 4 }}>{t} <button type="button" className="btn sm" aria-label={`Quitar etiqueta ${t}`} onClick={() => setTags((prev) => prev.filter((x) => x !== t))}>×</button></Chip>)}</div> : null}
      </div>
      <label className="field" style={{ marginTop: 12, flexDirection: 'row', gap: 8, alignItems: 'center' }}><input type="checkbox" checked={isActive} onChange={(e) => setIsActive(e.target.checked)} />Activa (disponible al armar propuestas)</label>
      <div className="err" role="alert">{message}</div>
      <div className="modal-f"><button type="button" className="btn" onClick={onClose}>Cancelar</button><button type="submit" className="btn primary" disabled={busy}>{busy ? 'Guardando…' : clause ? 'Guardar cambios' : 'Crear condición'}</button></div>
    </form>
  </Modal>;
}
