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
import { useTranslation } from 'react-i18next';
import type { TFunction } from 'i18next';
import i18n from '../../../i18n';

const NS = 'wp-plantillas';
i18n.addResourceBundle('es', NS, {
  seg_smb_b2b: 'Pymes / B2B',
  seg_cloud_vps: 'Cloud / VPS',
  seg_entrepreneurs: 'Emprendedores',
  seg_education: 'Educación',
  seg_agency: 'Agencias',
  seg_enterprise: 'Empresas',
  st_draft: 'Borrador',
  st_published: 'Publicada',
  st_retired: 'Retirada',
  st_superseded: 'Reemplazada',
  colTemplate: 'Plantilla',
  colCode: 'Código',
  segment: 'Segmento',
  status: 'Estado',
  colVersions: 'Versiones',
  open: 'Abrir',
  intro: 'Biblioteca de plantillas de sitio web. Cada plantilla tiene versiones: se prepara un borrador, se publica y después se instala para una marca.',
  noView: 'No tiene permiso para consultar las plantillas de sitio.',
  loading: 'Cargando…',
  count: '{{n}} plantillas',
  allSegments: 'Todos los segmentos',
  allStatuses: 'Todos los estados',
  newTemplate: 'Nueva plantilla',
  loadError: 'No se pudieron cargar las plantillas:',
  retry: 'Reintentar',
  emptyTitle: 'Sin plantillas',
  emptyText: 'Cree una plantilla para empezar la biblioteca.',
  caption: 'Plantillas de sitio',
  previous: 'Anterior',
  next: 'Siguiente',
  created: 'Plantilla creada',
  nameReq: 'Nombre*',
  codeReq: 'Código*',
  codePlaceholder: 'pymes-clasica',
  segmentReq: 'Segmento*',
  description: 'Descripción',
  cancel: 'Cancelar',
  saving: 'Guardando…',
  createTemplate: 'Crear plantilla',
  publishedToast: 'Plantilla publicada',
  retiredToast: 'Plantilla retirada',
  statusError: 'No se pudo cambiar el estado',
  editTemplate: 'Editar plantilla',
  name: 'Nombre',
  sortOrder: 'Orden en la biblioteca',
  updated: 'Plantilla actualizada',
  saveError: 'No se pudo guardar',
  removeTitle: 'Eliminar plantilla',
  removeBody: 'Se eliminará «{{name}}» con todas sus versiones.',
  delete: 'Eliminar',
  removed: 'Plantilla eliminada',
  removeError: 'No se pudo eliminar',
  publishVersionTitle: 'Publicar versión',
  publishVersionBody: 'La versión «{{version}}» quedará como la vigente de «{{name}}». La versión publicada anterior pasará a «Reemplazada».',
  publish: 'Publicar',
  versionPublished: 'Versión publicada',
  publishError: 'No se pudo publicar',
  removeDraftTitle: 'Eliminar borrador',
  removeDraftBody: 'Se eliminará el borrador «{{version}}».',
  draftRemoved: 'Borrador eliminado',
  loadOneError: 'No se pudo cargar la plantilla:',
  back: 'Volver',
  colVersion: 'Versión',
  colPublished: 'Publicada',
  edit: 'Editar',
  backToList: '← Volver a plantillas',
  order: 'Orden',
  publishTemplate: 'Publicar plantilla',
  retire: 'Retirar',
  newDraft: 'Nuevo borrador',
  noViewVersions: 'No tiene permiso para consultar las versiones.',
  noVersions: 'Sin versiones',
  noVersionsText: 'Cree un borrador y publíquelo para poder instalarlo.',
  versionsCaption: 'Versiones de la plantilla',
  invalidContent: 'El contenido de la plantilla no es válido. Revise el formato.',
  draftUpdated: 'Borrador actualizado',
  draftCreated: 'Borrador creado',
  editDraft: 'Editar borrador {{version}}',
  versionName: 'Nombre de la versión*',
  changelog: 'Qué cambia',
  manifest: 'Contenido de la plantilla (opcional, formato JSON)',
  save: 'Guardar',
});
i18n.addResourceBundle('en', NS, {
  seg_smb_b2b: 'SMBs / B2B',
  seg_cloud_vps: 'Cloud / VPS',
  seg_entrepreneurs: 'Entrepreneurs',
  seg_education: 'Education',
  seg_agency: 'Agencies',
  seg_enterprise: 'Enterprise',
  st_draft: 'Draft',
  st_published: 'Published',
  st_retired: 'Retired',
  st_superseded: 'Superseded',
  colTemplate: 'Template',
  colCode: 'Code',
  segment: 'Segment',
  status: 'Status',
  colVersions: 'Versions',
  open: 'Open',
  intro: 'Website template library. Each template has versions: a draft is prepared, published and then installed for a brand.',
  noView: 'You do not have permission to view site templates.',
  loading: 'Loading…',
  count: '{{n}} templates',
  allSegments: 'All segments',
  allStatuses: 'All statuses',
  newTemplate: 'New template',
  loadError: 'Could not load the templates:',
  retry: 'Retry',
  emptyTitle: 'No templates',
  emptyText: 'Create a template to start the library.',
  caption: 'Site templates',
  previous: 'Previous',
  next: 'Next',
  created: 'Template created',
  nameReq: 'Name*',
  codeReq: 'Code*',
  codePlaceholder: 'smb-classic',
  segmentReq: 'Segment*',
  description: 'Description',
  cancel: 'Cancel',
  saving: 'Saving…',
  createTemplate: 'Create template',
  publishedToast: 'Template published',
  retiredToast: 'Template retired',
  statusError: 'Could not change the status',
  editTemplate: 'Edit template',
  name: 'Name',
  sortOrder: 'Order in the library',
  updated: 'Template updated',
  saveError: 'Could not save',
  removeTitle: 'Delete template',
  removeBody: '“{{name}}” and all its versions will be deleted.',
  delete: 'Delete',
  removed: 'Template deleted',
  removeError: 'Could not delete',
  publishVersionTitle: 'Publish version',
  publishVersionBody: 'Version “{{version}}” will become the current one of “{{name}}”. The previously published version will change to “Superseded”.',
  publish: 'Publish',
  versionPublished: 'Version published',
  publishError: 'Could not publish',
  removeDraftTitle: 'Delete draft',
  removeDraftBody: 'Draft “{{version}}” will be deleted.',
  draftRemoved: 'Draft deleted',
  loadOneError: 'Could not load the template:',
  back: 'Back',
  colVersion: 'Version',
  colPublished: 'Published',
  edit: 'Edit',
  backToList: '← Back to templates',
  order: 'Order',
  publishTemplate: 'Publish template',
  retire: 'Retire',
  newDraft: 'New draft',
  noViewVersions: 'You do not have permission to view versions.',
  noVersions: 'No versions',
  noVersionsText: 'Create a draft and publish it so it can be installed.',
  versionsCaption: 'Template versions',
  invalidContent: 'The template content is not valid. Check the format.',
  draftUpdated: 'Draft updated',
  draftCreated: 'Draft created',
  editDraft: 'Edit draft {{version}}',
  versionName: 'Version name*',
  changelog: 'What changes',
  manifest: 'Template content (optional, JSON format)',
  save: 'Save',
});

const PER = 25;
const api = hub.webConnector.siteTemplates;
const SEGMENT_LABEL: Record<SiteTemplateSegment, string> = { smb_b2b: 'seg_smb_b2b', cloud_vps: 'seg_cloud_vps', entrepreneurs: 'seg_entrepreneurs', education: 'seg_education', agency: 'seg_agency', enterprise: 'seg_enterprise' };
const segmentOptions = (t: TFunction) => Object.entries(SEGMENT_LABEL).map(([v, key]) => [v, t(key)] as [string, string]);
const STATUS_CHIP = { draft: 'warn', published: 'ok', retired: 'neutral' } as const;
const VER_CHIP = { draft: 'warn', published: 'ok', superseded: 'neutral' } as const;

export default function WpPlantillas() {
  const can = useCan();
  const [openId, setOpenId] = useState<string | null>(null);
  if (openId) return <PlantillaDetalle id={openId} onBack={() => setOpenId(null)} />;
  return <PlantillaLista onOpen={setOpenId} can={can} />;
}

function PlantillaLista({ onOpen, can }: { onOpen: (id: string) => void; can: (p: string) => boolean }) {
  const { t } = useTranslation(NS);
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
    { key: 'name', header: t('colTemplate'), className: 'strong', render: (row) => <><span>{row.name}</span>{row.description ? <div className="sub">{row.description}</div> : null}</> },
    { key: 'code', header: t('colCode'), className: 'mono', render: (row) => row.code },
    { key: 'segment', header: t('segment'), render: (row) => SEGMENT_LABEL[row.segment] ? t(SEGMENT_LABEL[row.segment]) : row.segment },
    { key: 'status', header: t('status'), render: (row) => <Chip kind={STATUS_CHIP[row.status]}>{t(`st_${row.status}`)}</Chip> },
    { key: 'versions', header: t('colVersions'), align: 'r', render: (row) => row.versions_count ?? 0 },
    { key: 'actions', header: '', align: 'r', render: (row) => <button className="btn sm" onClick={() => onOpen(row.id)}>{t('open')}</button> },
  ];
  return <div className="card-b" style={{ paddingTop: 16, display: 'grid', gap: 16 }}>
    <Note>{t('intro')}</Note>
    {!allowed ? <Note kind="warn">{t('noView')}</Note> : null}
    <section className="card">
      <Toolbar count={res.loading ? t('loading') : t('count', { n: `${rows.length}${meta?.has_more ? '+' : ''}` })}>
        <Select label={t('segment')} value={segment} onChange={(v) => { setSegment(v); setCursor(null); }} options={[['', t('allSegments')], ...segmentOptions(t)]} />
        <Select label={t('status')} value={status} onChange={(v) => { setStatus(v); setCursor(null); }} options={[['', t('allStatuses')], ['draft', t('st_draft')], ['published', t('st_published')], ['retired', t('st_retired')]]} />
        {can('web_connector.site_template.create') ? <button className="btn primary" onClick={() => setCreating(true)}><Icon name="plus" size="sm" /> {t('newTemplate')}</button> : null}
      </Toolbar>
      {res.error ? <div className="card-b"><Note kind="warn" icon="tri">{t('loadError')} {errorText(res.error)} <button className="btn sm" onClick={res.reload}>{t('retry')}</button></Note></div>
        : res.loading && !res.data ? <Skeleton variant="table" rows={4} />
          : !rows.length ? <EmptyState title={t('emptyTitle')} text={t('emptyText')} />
            : <><DataTable columns={columns} rows={rows} rowKey={(t) => t.id} caption={t('caption')} />{meta?.prev_cursor || meta?.next_cursor ? <div className="card-b" style={{ display: 'flex', justifyContent: 'flex-end', gap: 8 }}><button className="btn sm" disabled={res.loading || !meta.prev_cursor} onClick={() => setCursor(meta.prev_cursor ?? null)}>{t('previous')}</button><button className="btn sm" disabled={res.loading || !meta.next_cursor} onClick={() => setCursor(meta.next_cursor ?? null)}>{t('next')}</button></div> : null}</>}
    </section>
    {creating ? <NuevaPlantilla onClose={() => setCreating(false)} onSaved={(saved) => { toast(t('created'), saved.name); setReload((n) => n + 1); onOpen(saved.id); }} /> : null}
  </div>;
}

function NuevaPlantilla({ onClose, onSaved }: { onClose: () => void; onSaved: (t: SiteTemplate) => void }) {
  const { t } = useTranslation(NS);
  const [code, setCode] = useState(''); const [name, setName] = useState(''); const [segment, setSegment] = useState<SiteTemplateSegment>('smb_b2b'); const [description, setDescription] = useState('');
  const [message, setMessage] = useState(''); const [busy, setBusy] = useState(false);
  const submit = async (e: FormEvent) => {
    e.preventDefault(); setBusy(true); setMessage('');
    try { const created = await api.create({ code: code.trim(), name: name.trim(), segment, description: description.trim() || null }); onSaved(created); onClose(); }
    catch (err) { setMessage(errorText(err)); } finally { setBusy(false); }
  };
  return <Modal open wide bare onClose={onClose} title={t('newTemplate')}>
    <form className="modal-b" onSubmit={(e) => void submit(e)}><div className="form-grid">
      <label className="field">{t('nameReq')}<input required className="input" maxLength={200} value={name} onChange={(e) => setName(e.target.value)} /></label>
      <label className="field">{t('codeReq')}<input required className="input mono" maxLength={80} value={code} onChange={(e) => setCode(e.target.value)} placeholder={t('codePlaceholder')} /></label>
      <label className="field full">{t('segmentReq')}<select required className="select" value={segment} onChange={(e) => setSegment(e.target.value as SiteTemplateSegment)}>{segmentOptions(t).map(([v, l]) => <option key={v} value={v}>{l}</option>)}</select></label>
      <label className="field full">{t('description')}<textarea className="input" rows={3} value={description} onChange={(e) => setDescription(e.target.value)} /></label>
    </div><div className="err" role="alert">{message}</div><div className="modal-f"><button type="button" className="btn" onClick={onClose}>{t('cancel')}</button><button className="btn primary" disabled={busy}>{busy ? t('saving') : t('createTemplate')}</button></div></form>
  </Modal>;
}

function PlantillaDetalle({ id, onBack }: { id: string; onBack: () => void }) {
  const { t } = useTranslation(NS);
  const can = useCan(); const { toast, dialogs } = useApp();
  const [reload, setReload] = useState(0);
  const [editVer, setEditVer] = useState<SiteTemplateVersion | 'new' | null>(null);
  const res = useLoad(() => api.get(id), [id, reload]);
  const item = res.data;
  const changed = () => setReload((n) => n + 1);
  const fail = (title: string, e: unknown) => { toast(title, errorText(e), 'err'); if (isProblem(e) && e.code === 'version_conflict') changed(); };
  const canEdit = can('web_connector.site_template.update');
  const canVer = can('web_connector.site_template_version.create');
  const canApprove = can('web_connector.site_template_version.approve');

  async function setStatus(tpl: SiteTemplate, status: 'published' | 'retired') {
    try { await api.update(tpl.id, tpl.version, { status }); toast(status === 'published' ? t('publishedToast') : t('retiredToast'), tpl.name); changed(); } catch (e) { fail(t('statusError'), e); }
  }
  function edit(tpl: SiteTemplate) {
    dialogs.form({ title: t('editTemplate'), sub: tpl.code, fields: [
      { id: 'name', label: t('name'), req: true, value: tpl.name },
      { id: 'segment', label: t('segment'), type: 'select', options: segmentOptions(t), value: tpl.segment, req: true },
      { id: 'sort_order', label: t('sortOrder'), type: 'number', min: 0, value: tpl.sort_order },
      { id: 'description', label: t('description'), type: 'textarea', full: true, value: tpl.description ?? '' },
    ], onSubmit: (v) => {
      void (async () => { try { await api.update(tpl.id, tpl.version, { name: v.name.trim(), segment: v.segment as SiteTemplateSegment, sort_order: Number(v.sort_order) || 0, description: v.description.trim() || null }); toast(t('updated'), v.name); changed(); } catch (e) { fail(t('saveError'), e); } })();
    } });
  }
  function removeTemplate(tpl: SiteTemplate) {
    dialogs.confirm({ title: t('removeTitle'), body: <p>{t('removeBody', { name: tpl.name })}</p>, okLabel: t('delete'), danger: true, onOk: async () => { try { await api.remove(tpl.id); toast(t('removed'), tpl.name, 'warn'); onBack(); } catch (e) { toast(t('removeError'), errorText(e), 'err'); } } });
  }
  function publishVersion(tpl: SiteTemplate, v: SiteTemplateVersion) {
    dialogs.confirm({ title: t('publishVersionTitle'), body: <p>{t('publishVersionBody', { version: v.version_label, name: tpl.name })}</p>, okLabel: t('publish'), onOk: async () => { try { await api.publishVersion(tpl.id, v.id, v.version); toast(t('versionPublished'), v.version_label); changed(); } catch (e) { fail(t('publishError'), e); } } });
  }
  function removeVersion(tpl: SiteTemplate, v: SiteTemplateVersion) {
    dialogs.confirm({ title: t('removeDraftTitle'), body: <p>{t('removeDraftBody', { version: v.version_label })}</p>, okLabel: t('delete'), danger: true, onOk: async () => { try { await api.removeVersion(tpl.id, v.id); toast(t('draftRemoved'), v.version_label, 'warn'); changed(); } catch (e) { fail(t('removeError'), e); } } });
  }

  if (res.error) return <div className="card-b"><Note kind="warn" icon="tri">{t('loadOneError')} {errorText(res.error)} <button className="btn sm" onClick={res.reload}>{t('retry')}</button> <button className="btn sm" onClick={onBack}>{t('back')}</button></Note></div>;
  if (!item) return <Skeleton variant="table" rows={4} />;
  const versions = item.versions ?? [];
  const cols: Column<SiteTemplateVersion>[] = [
    { key: 'label', header: t('colVersion'), className: 'strong', render: (v) => <><span>{v.version_label}</span>{v.changelog ? <div className="sub">{v.changelog}</div> : null}</> },
    { key: 'status', header: t('status'), render: (v) => <Chip kind={VER_CHIP[v.status]}>{t(`st_${v.status}`)}</Chip> },
    { key: 'published', header: t('colPublished'), className: 'nw', render: (v) => fDateTime(v.published_at) },
    { key: 'actions', header: '', align: 'r', render: (v) => <div style={{ display: 'flex', gap: 5, justifyContent: 'flex-end', flexWrap: 'wrap' }}>
      {v.status === 'draft' && canVer ? <><button className="btn sm" onClick={() => setEditVer(v)}>{t('edit')}</button><button className="btn sm danger" onClick={() => removeVersion(item, v)}>{t('delete')}</button></> : null}
      {v.status === 'draft' && canApprove ? <button className="btn sm primary" onClick={() => publishVersion(item, v)}>{t('publish')}</button> : null}
    </div> },
  ];
  return <div className="card-b" style={{ paddingTop: 16, display: 'grid', gap: 16 }}>
    <div><button className="btn sm" onClick={onBack}>{t('backToList')}</button></div>
    <section className="card"><div className="card-b" style={{ display: 'grid', gap: 10 }}>
      <div style={{ display: 'flex', gap: 10, alignItems: 'center', flexWrap: 'wrap' }}><h3 className="fs" style={{ margin: 0 }}>{item.name}</h3><Chip kind={STATUS_CHIP[item.status]}>{t(`st_${item.status}`)}</Chip><span className="sub mono">{item.code}</span></div>
      <div className="sub">{t('segment')}: {SEGMENT_LABEL[item.segment] ? t(SEGMENT_LABEL[item.segment]) : item.segment} · {t('order')}: {item.sort_order}</div>
      {item.description ? <p style={{ margin: 0 }}>{item.description}</p> : null}
      {canEdit ? <div style={{ display: 'flex', gap: 6, flexWrap: 'wrap' }}>
        <button className="btn sm" onClick={() => edit(item)}>{t('edit')}</button>
        {item.status !== 'published' ? <button className="btn sm" onClick={() => void setStatus(item, 'published')}>{t('publishTemplate')}</button> : null}
        {item.status !== 'retired' ? <button className="btn sm" onClick={() => void setStatus(item, 'retired')}>{t('retire')}</button> : null}
        {can('web_connector.site_template.update') ? <button className="btn sm danger" onClick={() => removeTemplate(item)}>{t('delete')}</button> : null}
      </div> : null}
    </div></section>
    <section className="card">
      <Toolbar count={`${t('colVersions')} · ${versions.length}`}>{canVer ? <button className="btn primary" onClick={() => setEditVer('new')}><Icon name="plus" size="sm" /> {t('newDraft')}</button> : null}</Toolbar>
      {!can('web_connector.site_template_version.view') ? <div className="card-b"><Note kind="warn">{t('noViewVersions')}</Note></div>
        : !versions.length ? <EmptyState title={t('noVersions')} text={t('noVersionsText')} /> : <DataTable columns={cols} rows={versions} rowKey={(v) => v.id} caption={t('versionsCaption')} />}
    </section>
    {editVer ? <VersionForm tpl={item} ver={editVer === 'new' ? undefined : editVer} onClose={() => setEditVer(null)} onSaved={changed} /> : null}
  </div>;
}

function VersionForm({ tpl, ver, onClose, onSaved }: { tpl: SiteTemplate; ver?: SiteTemplateVersion; onClose: () => void; onSaved: () => void }) {
  const { t } = useTranslation(NS);
  const { toast } = useApp();
  const [label, setLabel] = useState(ver?.version_label ?? ''); const [changelog, setChangelog] = useState(ver?.changelog ?? '');
  const [manifest, setManifest] = useState(ver && Object.keys(ver.manifest ?? {}).length ? JSON.stringify(ver.manifest, null, 2) : '');
  const [message, setMessage] = useState(''); const [busy, setBusy] = useState(false);
  const submit = async (e: FormEvent) => {
    e.preventDefault(); setMessage('');
    let parsed: Record<string, unknown> | undefined;
    if (manifest.trim()) {
      try { const p: unknown = JSON.parse(manifest); if (!p || typeof p !== 'object' || Array.isArray(p)) throw new Error(); parsed = p as Record<string, unknown>; } catch { setMessage(t('invalidContent')); return; }
    }
    setBusy(true);
    const input = { version_label: label.trim(), changelog: changelog.trim() || null, ...(parsed ? { manifest: parsed } : {}) };
    try { if (ver) await api.updateVersion(tpl.id, ver.id, ver.version, input); else await api.createVersion(tpl.id, input); toast(ver ? t('draftUpdated') : t('draftCreated'), label); onSaved(); onClose(); }
    catch (err) { setMessage(errorText(err)); if (isProblem(err) && err.code === 'version_conflict') onSaved(); } finally { setBusy(false); }
  };
  return <Modal open wide bare onClose={onClose} title={ver ? t('editDraft', { version: ver.version_label }) : t('newDraft')}>
    <form className="modal-b" onSubmit={(e) => void submit(e)}><div className="form-grid">
      <label className="field full">{t('versionName')}<input required className="input" maxLength={60} value={label} onChange={(e) => setLabel(e.target.value)} placeholder="1.0.0" /></label>
      <label className="field full">{t('changelog')}<textarea className="input" rows={3} value={changelog} onChange={(e) => setChangelog(e.target.value)} /></label>
      <label className="field full">{t('manifest')}<textarea className="input mono" rows={8} value={manifest} onChange={(e) => setManifest(e.target.value)} /></label>
    </div><div className="err" role="alert">{message}</div><div className="modal-f"><button type="button" className="btn" onClick={onClose}>{t('cancel')}</button><button className="btn primary" disabled={busy}>{busy ? t('saving') : t('save')}</button></div></form>
  </Modal>;
}
