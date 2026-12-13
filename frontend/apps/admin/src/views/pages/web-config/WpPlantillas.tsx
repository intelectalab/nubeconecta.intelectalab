/** Plantillas de sitio (M-WCN §15): biblioteca, detalle y versiones. */
import { useState, type FormEvent } from 'react';
import { isProblem, type CursorPage, type SiteTemplate, type SiteTemplateSegment, type SiteTemplateStatus, type SiteTemplateVersion } from '@hub/api';
import { useApp } from '../../../app/context';
import { DataTable, type Column } from '../../../components/DataTable';
import { Icon } from '../../../components/Icon';
import { Modal } from '../../../components/Modal';
import { Chip, EmptyState, Note, Select, Skeleton, Toolbar } from '../../../components/ui';
import { hub } from '../../../auth/client';
import { errorText, fDateTime, useCan, useLoad } from '../clientes/shared';

const PER = 25;
const api = hub.webConnector.siteTemplates;
const SEGMENT_LABEL: Record<SiteTemplateSegment, string> = { smb_b2b: 'Pymes / B2B', cloud_vps: 'Cloud / VPS', entrepreneurs: 'Emprendedores', education: 'Educación', agency: 'Agencias', enterprise: 'Empresas' };
const SEGMENT_OPTIONS = Object.entries(SEGMENT_LABEL) as [string, string][];
const STATUS_LABEL: Record<SiteTemplateStatus, string> = { draft: 'Borrador', published: 'Publicada', retired: 'Retirada' };
const STATUS_CHIP = { draft: 'warn', published: 'ok', retired: 'neutral' } as const;
const VER_LABEL = { draft: 'Borrador', published: 'Publicada', superseded: 'Reemplazada' } as const;
const VER_CHIP = { draft: 'warn', published: 'ok', superseded: 'neutral' } as const;

export default function WpPlantillas() {
  const can = useCan();
  const [openId, setOpenId] = useState<string | null>(null);
  if (openId) return <PlantillaDetalle id={openId} onBack={() => setOpenId(null)} />;
  return <PlantillaLista onOpen={setOpenId} can={can} />;
}

function PlantillaLista({ onOpen, can }: { onOpen: (id: string) => void; can: (p: string) => boolean }) {
  const { toast } = useApp();
  const [cursor, setCursor] = useState<string | null>(null);
  const [segment, setSegment] = useState('');
  const [status, setStatus] = useState('');
  const [reload, setReload] = useState(0);
  const [creating, setCreating] = useState(false);
  const allowed = can('web_connector.site_template.view');
  const empty: CursorPage<SiteTemplate> = { data: [], meta: { next_cursor: null, prev_cursor: null, has_more: false, page_size: PER }, links: { next: null, prev: null } };
  const res = useLoad(() => !allowed ? Promise.resolve(empty) : api.list({ filter: { segment: (segment || undefined) as SiteTemplateSegment | undefined, status: (status || undefined) as SiteTemplateStatus | undefined }, cursor, size: PER, sort: 'sort_order' }), [segment, status, cursor, reload, allowed]); // eslint-disable-line react-hooks/exhaustive-deps
  const rows = res.data?.data ?? [];
  const meta = res.data?.meta;
  const columns: Column<SiteTemplate>[] = [
    { key: 'name', header: 'Plantilla', className: 'strong', render: (t) => <><span>{t.name}</span>{t.description ? <div className="sub">{t.description}</div> : null}</> },
    { key: 'code', header: 'Código', className: 'mono', render: (t) => t.code },
    { key: 'segment', header: 'Segmento', render: (t) => SEGMENT_LABEL[t.segment] ?? t.segment },
    { key: 'status', header: 'Estado', render: (t) => <Chip kind={STATUS_CHIP[t.status]}>{STATUS_LABEL[t.status]}</Chip> },
    { key: 'versions', header: 'Versiones', align: 'r', render: (t) => t.versions_count ?? 0 },
    { key: 'actions', header: '', align: 'r', render: (t) => <button className="btn sm" onClick={() => onOpen(t.id)}>Abrir</button> },
  ];
  return <div className="card-b" style={{ paddingTop: 16, display: 'grid', gap: 16 }}>
    <Note>Biblioteca de plantillas de sitio web. Cada plantilla tiene versiones: se prepara un borrador, se publica y después se instala para una marca.</Note>
    {!allowed ? <Note kind="warn">No tiene permiso para consultar las plantillas de sitio.</Note> : null}
    <section className="card">
      <Toolbar count={res.loading ? 'Cargando…' : `${rows.length}${meta?.has_more ? '+' : ''} plantillas`}>
        <Select label="Segmento" value={segment} onChange={(v) => { setSegment(v); setCursor(null); }} options={[['', 'Todos los segmentos'], ...SEGMENT_OPTIONS]} />
        <Select label="Estado" value={status} onChange={(v) => { setStatus(v); setCursor(null); }} options={[['', 'Todos los estados'], ['draft', 'Borrador'], ['published', 'Publicada'], ['retired', 'Retirada']]} />
        {can('web_connector.site_template.create') ? <button className="btn primary" onClick={() => setCreating(true)}><Icon name="plus" size="sm" /> Nueva plantilla</button> : null}
      </Toolbar>
      {res.error ? <div className="card-b"><Note kind="warn" icon="tri">No se pudieron cargar las plantillas: {errorText(res.error)} <button className="btn sm" onClick={res.reload}>Reintentar</button></Note></div>
        : res.loading && !res.data ? <Skeleton variant="table" rows={4} />
          : !rows.length ? <EmptyState title="Sin plantillas" text="Cree una plantilla para empezar la biblioteca." />
            : <><DataTable columns={columns} rows={rows} rowKey={(t) => t.id} caption="Plantillas de sitio" />{meta?.prev_cursor || meta?.next_cursor ? <div className="card-b" style={{ display: 'flex', justifyContent: 'flex-end', gap: 8 }}><button className="btn sm" disabled={res.loading || !meta.prev_cursor} onClick={() => setCursor(meta.prev_cursor ?? null)}>Anterior</button><button className="btn sm" disabled={res.loading || !meta.next_cursor} onClick={() => setCursor(meta.next_cursor ?? null)}>Siguiente</button></div> : null}</>}
    </section>
    {creating ? <NuevaPlantilla onClose={() => setCreating(false)} onSaved={(t) => { toast('Plantilla creada', t.name); setReload((n) => n + 1); onOpen(t.id); }} /> : null}
  </div>;
}

function NuevaPlantilla({ onClose, onSaved }: { onClose: () => void; onSaved: (t: SiteTemplate) => void }) {
  const [code, setCode] = useState(''); const [name, setName] = useState(''); const [segment, setSegment] = useState<SiteTemplateSegment>('smb_b2b'); const [description, setDescription] = useState('');
  const [message, setMessage] = useState(''); const [busy, setBusy] = useState(false);
  const submit = async (e: FormEvent) => {
    e.preventDefault(); setBusy(true); setMessage('');
    try { const t = await api.create({ code: code.trim(), name: name.trim(), segment, description: description.trim() || null }); onSaved(t); onClose(); }
    catch (err) { setMessage(errorText(err)); } finally { setBusy(false); }
  };
  return <Modal open wide bare onClose={onClose} title="Nueva plantilla">
    <form className="modal-b" onSubmit={(e) => void submit(e)}><div className="form-grid">
      <label className="field">Nombre*<input required className="input" maxLength={200} value={name} onChange={(e) => setName(e.target.value)} /></label>
      <label className="field">Código*<input required className="input mono" maxLength={80} value={code} onChange={(e) => setCode(e.target.value)} placeholder="pymes-clasica" /></label>
      <label className="field full">Segmento*<select required className="select" value={segment} onChange={(e) => setSegment(e.target.value as SiteTemplateSegment)}>{SEGMENT_OPTIONS.map(([v, l]) => <option key={v} value={v}>{l}</option>)}</select></label>
      <label className="field full">Descripción<textarea className="input" rows={3} value={description} onChange={(e) => setDescription(e.target.value)} /></label>
    </div><div className="err" role="alert">{message}</div><div className="modal-f"><button type="button" className="btn" onClick={onClose}>Cancelar</button><button className="btn primary" disabled={busy}>{busy ? 'Guardando…' : 'Crear plantilla'}</button></div></form>
  </Modal>;
}

function PlantillaDetalle({ id, onBack }: { id: string; onBack: () => void }) {
  const can = useCan(); const { toast, dialogs } = useApp();
  const [reload, setReload] = useState(0);
  const [editVer, setEditVer] = useState<SiteTemplateVersion | 'new' | null>(null);
  const res = useLoad(() => api.get(id), [id, reload]);
  const t = res.data;
  const changed = () => setReload((n) => n + 1);
  const fail = (title: string, e: unknown) => { toast(title, errorText(e), 'err'); if (isProblem(e) && e.code === 'version_conflict') changed(); };
  const canEdit = can('web_connector.site_template.update');
  const canVer = can('web_connector.site_template_version.create');
  const canApprove = can('web_connector.site_template_version.approve');

  async function setStatus(tpl: SiteTemplate, status: 'published' | 'retired') {
    try { await api.update(tpl.id, tpl.version, { status }); toast(status === 'published' ? 'Plantilla publicada' : 'Plantilla retirada', tpl.name); changed(); } catch (e) { fail('No se pudo cambiar el estado', e); }
  }
  function edit(tpl: SiteTemplate) {
    dialogs.form({ title: 'Editar plantilla', sub: tpl.code, fields: [
      { id: 'name', label: 'Nombre', req: true, value: tpl.name },
      { id: 'segment', label: 'Segmento', type: 'select', options: SEGMENT_OPTIONS, value: tpl.segment, req: true },
      { id: 'sort_order', label: 'Orden en la biblioteca', type: 'number', min: 0, value: tpl.sort_order },
      { id: 'description', label: 'Descripción', type: 'textarea', full: true, value: tpl.description ?? '' },
    ], onSubmit: (v) => {
      void (async () => { try { await api.update(tpl.id, tpl.version, { name: v.name.trim(), segment: v.segment as SiteTemplateSegment, sort_order: Number(v.sort_order) || 0, description: v.description.trim() || null }); toast('Plantilla actualizada', v.name); changed(); } catch (e) { fail('No se pudo guardar', e); } })();
    } });
  }
  function removeTemplate(tpl: SiteTemplate) {
    dialogs.confirm({ title: 'Eliminar plantilla', body: <p>Se eliminará «{tpl.name}» con todas sus versiones.</p>, okLabel: 'Eliminar', danger: true, onOk: async () => { try { await api.remove(tpl.id); toast('Plantilla eliminada', tpl.name, 'warn'); onBack(); } catch (e) { toast('No se pudo eliminar', errorText(e), 'err'); } } });
  }
  function publishVersion(tpl: SiteTemplate, v: SiteTemplateVersion) {
    dialogs.confirm({ title: 'Publicar versión', body: <p>La versión «{v.version_label}» quedará como la vigente de «{tpl.name}». La versión publicada anterior pasará a «Reemplazada».</p>, okLabel: 'Publicar', onOk: async () => { try { await api.publishVersion(tpl.id, v.id, v.version); toast('Versión publicada', v.version_label); changed(); } catch (e) { fail('No se pudo publicar', e); } } });
  }
  function removeVersion(tpl: SiteTemplate, v: SiteTemplateVersion) {
    dialogs.confirm({ title: 'Eliminar borrador', body: <p>Se eliminará el borrador «{v.version_label}».</p>, okLabel: 'Eliminar', danger: true, onOk: async () => { try { await api.removeVersion(tpl.id, v.id); toast('Borrador eliminado', v.version_label, 'warn'); changed(); } catch (e) { fail('No se pudo eliminar', e); } } });
  }

  if (res.error) return <div className="card-b"><Note kind="warn" icon="tri">No se pudo cargar la plantilla: {errorText(res.error)} <button className="btn sm" onClick={res.reload}>Reintentar</button> <button className="btn sm" onClick={onBack}>Volver</button></Note></div>;
  if (!t) return <Skeleton variant="table" rows={4} />;
  const versions = t.versions ?? [];
  const cols: Column<SiteTemplateVersion>[] = [
    { key: 'label', header: 'Versión', className: 'strong', render: (v) => <><span>{v.version_label}</span>{v.changelog ? <div className="sub">{v.changelog}</div> : null}</> },
    { key: 'status', header: 'Estado', render: (v) => <Chip kind={VER_CHIP[v.status]}>{VER_LABEL[v.status]}</Chip> },
    { key: 'published', header: 'Publicada', className: 'nw', render: (v) => fDateTime(v.published_at) },
    { key: 'actions', header: '', align: 'r', render: (v) => <div style={{ display: 'flex', gap: 5, justifyContent: 'flex-end', flexWrap: 'wrap' }}>
      {v.status === 'draft' && canVer ? <><button className="btn sm" onClick={() => setEditVer(v)}>Editar</button><button className="btn sm danger" onClick={() => removeVersion(t, v)}>Eliminar</button></> : null}
      {v.status === 'draft' && canApprove ? <button className="btn sm primary" onClick={() => publishVersion(t, v)}>Publicar</button> : null}
    </div> },
  ];
  return <div className="card-b" style={{ paddingTop: 16, display: 'grid', gap: 16 }}>
    <div><button className="btn sm" onClick={onBack}>← Volver a plantillas</button></div>
    <section className="card"><div className="card-b" style={{ display: 'grid', gap: 10 }}>
      <div style={{ display: 'flex', gap: 10, alignItems: 'center', flexWrap: 'wrap' }}><h3 className="fs" style={{ margin: 0 }}>{t.name}</h3><Chip kind={STATUS_CHIP[t.status]}>{STATUS_LABEL[t.status]}</Chip><span className="sub mono">{t.code}</span></div>
      <div className="sub">Segmento: {SEGMENT_LABEL[t.segment] ?? t.segment} · Orden: {t.sort_order}</div>
      {t.description ? <p style={{ margin: 0 }}>{t.description}</p> : null}
      {canEdit ? <div style={{ display: 'flex', gap: 6, flexWrap: 'wrap' }}>
        <button className="btn sm" onClick={() => edit(t)}>Editar</button>
        {t.status !== 'published' ? <button className="btn sm" onClick={() => void setStatus(t, 'published')}>Publicar plantilla</button> : null}
        {t.status !== 'retired' ? <button className="btn sm" onClick={() => void setStatus(t, 'retired')}>Retirar</button> : null}
        {can('web_connector.site_template.update') ? <button className="btn sm danger" onClick={() => removeTemplate(t)}>Eliminar</button> : null}
      </div> : null}
    </div></section>
    <section className="card">
      <Toolbar count={`Versiones · ${versions.length}`}>{canVer ? <button className="btn primary" onClick={() => setEditVer('new')}><Icon name="plus" size="sm" /> Nuevo borrador</button> : null}</Toolbar>
      {!can('web_connector.site_template_version.view') ? <div className="card-b"><Note kind="warn">No tiene permiso para consultar las versiones.</Note></div>
        : !versions.length ? <EmptyState title="Sin versiones" text="Cree un borrador y publíquelo para poder instalarlo." /> : <DataTable columns={cols} rows={versions} rowKey={(v) => v.id} caption="Versiones de la plantilla" />}
    </section>
    {editVer ? <VersionForm tpl={t} ver={editVer === 'new' ? undefined : editVer} onClose={() => setEditVer(null)} onSaved={changed} /> : null}
  </div>;
}

function VersionForm({ tpl, ver, onClose, onSaved }: { tpl: SiteTemplate; ver?: SiteTemplateVersion; onClose: () => void; onSaved: () => void }) {
  const { toast } = useApp();
  const [label, setLabel] = useState(ver?.version_label ?? ''); const [changelog, setChangelog] = useState(ver?.changelog ?? '');
  const [manifest, setManifest] = useState(ver && Object.keys(ver.manifest ?? {}).length ? JSON.stringify(ver.manifest, null, 2) : '');
  const [message, setMessage] = useState(''); const [busy, setBusy] = useState(false);
  const submit = async (e: FormEvent) => {
    e.preventDefault(); setMessage('');
    let parsed: Record<string, unknown> | undefined;
    if (manifest.trim()) {
      try { const p: unknown = JSON.parse(manifest); if (!p || typeof p !== 'object' || Array.isArray(p)) throw new Error(); parsed = p as Record<string, unknown>; } catch { setMessage('El contenido de la plantilla no es válido. Revise el formato.'); return; }
    }
    setBusy(true);
    const input = { version_label: label.trim(), changelog: changelog.trim() || null, ...(parsed ? { manifest: parsed } : {}) };
    try { if (ver) await api.updateVersion(tpl.id, ver.id, ver.version, input); else await api.createVersion(tpl.id, input); toast(ver ? 'Borrador actualizado' : 'Borrador creado', label); onSaved(); onClose(); }
    catch (err) { setMessage(errorText(err)); if (isProblem(err) && err.code === 'version_conflict') onSaved(); } finally { setBusy(false); }
  };
  return <Modal open wide bare onClose={onClose} title={ver ? `Editar borrador ${ver.version_label}` : 'Nuevo borrador'}>
    <form className="modal-b" onSubmit={(e) => void submit(e)}><div className="form-grid">
      <label className="field full">Nombre de la versión*<input required className="input" maxLength={60} value={label} onChange={(e) => setLabel(e.target.value)} placeholder="1.0.0" /></label>
      <label className="field full">Qué cambia<textarea className="input" rows={3} value={changelog} onChange={(e) => setChangelog(e.target.value)} /></label>
      <label className="field full">Contenido de la plantilla (opcional, formato JSON)<textarea className="input mono" rows={8} value={manifest} onChange={(e) => setManifest(e.target.value)} /></label>
    </div><div className="err" role="alert">{message}</div><div className="modal-f"><button type="button" className="btn" onClick={onClose}>Cancelar</button><button className="btn primary" disabled={busy}>{busy ? 'Guardando…' : 'Guardar'}</button></div></form>
  </Modal>;
}
