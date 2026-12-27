/** Instalación de plantillas de sitio por marca (M-WCN §15). */
import { useState, type FormEvent } from 'react';
import { isProblem, type CursorPage, type SiteTemplate, type SiteTemplateInstall, type SiteTemplateInstallStatus } from '@hub/api';
import { useApp } from '../../../app/context';
import { DataTable, type Column } from '../../../components/DataTable';
import { Icon } from '../../../components/Icon';
import { Modal } from '../../../components/Modal';
import { Chip, EmptyState, Note, Select, Skeleton, Toolbar } from '../../../components/ui';
import { hub } from '../../../auth/client';
import { errorText, useCan, useLoad } from '../clientes/shared';
import { useTranslation } from 'react-i18next';
import i18n from '../../../i18n';

const NS = 'wp-instalaciones';
i18n.addResourceBundle('es', NS, {
  st_queued: 'En cola',
  st_provisioning: 'Preparando',
  st_preview_ready: 'Vista previa lista',
  st_published: 'Publicado',
  st_failed: 'Con error',
  st_cancelled: 'Cancelado',
  next_provisioning: 'Iniciar preparación',
  next_preview_ready: 'Marcar vista previa lista',
  next_failed: 'Marcar con error',
  next_cancelled: 'Cancelar',
  updated: 'Instalación actualizada',
  updateError: 'No se pudo actualizar',
  previewUrl: 'Dirección de la vista previa',
  save: 'Guardar',
  whatFailed: 'Qué falló',
  confirmBody: 'La instalación de «{{template}}» para {{brand}} pasará a «{{status}}».',
  theTemplate: 'la plantilla',
  theBrand: 'la marca',
  confirm: 'Confirmar',
  brand: 'Marca',
  template: 'Plantilla',
  version: 'Versión {{version}}',
  status: 'Estado',
  attempts: 'Intentos',
  preview: 'Vista previa',
  openPreview: 'Abrir vista previa',
  publishSite: 'Publicar sitio',
  intro: 'Instale una plantilla publicada para una marca, revise la vista previa y publique el sitio.',
  noView: 'No tiene permiso para consultar las instalaciones.',
  loading: 'Cargando…',
  count: '{{n}} instalaciones',
  allBrands: 'Todas las marcas',
  allStatuses: 'Todos los estados',
  installForBrand: 'Instalar plantilla para una marca',
  loadError: 'No se pudieron cargar las instalaciones:',
  retry: 'Reintentar',
  emptyTitle: 'Sin instalaciones',
  emptyText: 'Instale una plantilla publicada para una marca.',
  caption: 'Instalaciones de plantillas',
  previous: 'Anterior',
  next: 'Siguiente',
  created: 'Instalación creada',
  queuedMsg: 'Quedó en cola.',
  publishedNote: 'El sitio quedó publicado y en línea.',
  address: 'Dirección:',
  sitePublished: 'Sitio publicado',
  done: 'Listo',
  brandReq: 'Marca*',
  templateReq: 'Plantilla*',
  select: 'Seleccione…',
  willInstall: 'Se instalará la versión publicada «{{version}}».',
  noPublished: 'Esta plantilla no tiene una versión publicada. Publique una versión primero.',
  cancel: 'Cancelar',
  creating: 'Creando…',
  install: 'Instalar',
  mustHttps: 'La dirección debe empezar con https://',
  siteName: 'Nombre del sitio',
  siteUrl: 'Dirección del sitio (https)*',
  urlPlaceholder: 'https://www.ejemplo.com',
  publishing: 'Publicando…',
});
i18n.addResourceBundle('en', NS, {
  st_queued: 'Queued',
  st_provisioning: 'Provisioning',
  st_preview_ready: 'Preview ready',
  st_published: 'Published',
  st_failed: 'Failed',
  st_cancelled: 'Cancelled',
  next_provisioning: 'Start provisioning',
  next_preview_ready: 'Mark preview ready',
  next_failed: 'Mark as failed',
  next_cancelled: 'Cancel',
  updated: 'Installation updated',
  updateError: 'Could not update',
  previewUrl: 'Preview URL',
  save: 'Save',
  whatFailed: 'What failed',
  confirmBody: 'The installation of “{{template}}” for {{brand}} will change to “{{status}}”.',
  theTemplate: 'the template',
  theBrand: 'the brand',
  confirm: 'Confirm',
  brand: 'Brand',
  template: 'Template',
  version: 'Version {{version}}',
  status: 'Status',
  attempts: 'Attempts',
  preview: 'Preview',
  openPreview: 'Open preview',
  publishSite: 'Publish site',
  intro: 'Install a published template for a brand, review the preview and publish the site.',
  noView: 'You do not have permission to view installations.',
  loading: 'Loading…',
  count: '{{n}} installations',
  allBrands: 'All brands',
  allStatuses: 'All statuses',
  installForBrand: 'Install template for a brand',
  loadError: 'Could not load the installations:',
  retry: 'Retry',
  emptyTitle: 'No installations',
  emptyText: 'Install a published template for a brand.',
  caption: 'Template installations',
  previous: 'Previous',
  next: 'Next',
  created: 'Installation created',
  queuedMsg: 'It has been queued.',
  publishedNote: 'The site is published and online.',
  address: 'Address:',
  sitePublished: 'Site published',
  done: 'Done',
  brandReq: 'Brand*',
  templateReq: 'Template*',
  select: 'Select…',
  willInstall: 'Published version “{{version}}” will be installed.',
  noPublished: 'This template has no published version. Publish a version first.',
  cancel: 'Cancel',
  creating: 'Creating…',
  install: 'Install',
  mustHttps: 'The address must start with https://',
  siteName: 'Site name',
  siteUrl: 'Site address (https)*',
  urlPlaceholder: 'https://www.example.com',
  publishing: 'Publishing…',
});

const PER = 25;
const api = hub.webConnector.siteTemplateInstalls;
const LABEL: Record<SiteTemplateInstallStatus, string> = { queued: 'st_queued', provisioning: 'st_provisioning', preview_ready: 'st_preview_ready', published: 'st_published', failed: 'st_failed', cancelled: 'st_cancelled' };
const CHIP: Record<SiteTemplateInstallStatus, 'info' | 'warn' | 'ok' | 'danger' | 'neutral'> = { queued: 'neutral', provisioning: 'info', preview_ready: 'warn', published: 'ok', failed: 'danger', cancelled: 'neutral' };
type Next = 'provisioning' | 'preview_ready' | 'failed' | 'cancelled';
const NEXT: Partial<Record<SiteTemplateInstallStatus, Next[]>> = { queued: ['provisioning', 'cancelled'], provisioning: ['preview_ready', 'failed', 'cancelled'], preview_ready: ['provisioning', 'cancelled'] };
const NEXT_LABEL: Record<Next, string> = { provisioning: 'next_provisioning', preview_ready: 'next_preview_ready', failed: 'next_failed', cancelled: 'next_cancelled' };

export default function WpInstalaciones() {
  const { t } = useTranslation(NS);
  const can = useCan(); const { toast, dialogs, refresh } = useApp();
  const [cursor, setCursor] = useState<string | null>(null);
  const [brandId, setBrandId] = useState(''); const [status, setStatus] = useState('');
  const [reload, setReload] = useState(0); const [creating, setCreating] = useState(false);
  const [publishing, setPublishing] = useState<SiteTemplateInstall | null>(null);
  const allowed = can('web_connector.site_template_install.view');
  const brands = useLoad(() => hub.customers.brands(), []);
  const empty: CursorPage<SiteTemplateInstall> = { data: [], meta: { next_cursor: null, prev_cursor: null, has_more: false, page_size: PER }, links: { next: null, prev: null } };
  const res = useLoad(() => !allowed ? Promise.resolve(empty) : api.list({ filter: { brand_id: brandId || undefined, status: (status || undefined) as SiteTemplateInstallStatus | undefined }, cursor, size: PER, sort: '-created_at' }), [brandId, status, cursor, reload, allowed]); // eslint-disable-line react-hooks/exhaustive-deps
  const rows = res.data?.data ?? [];
  const meta = res.data?.meta;
  const changed = () => { setReload((n) => n + 1); refresh(); };
  const fail = (title: string, e: unknown) => { toast(title, errorText(e), 'err'); if (isProblem(e) && e.code === 'version_conflict') res.reload(); };

  function advance(i: SiteTemplateInstall, to: Next) {
    const run = async (v: Record<string, string> = {}) => {
      try { await api.update(i.id, i.version, { status: to, ...(v.preview_url ? { preview_url: v.preview_url.trim() } : {}), ...(v.error_message ? { error_message: v.error_message.trim() } : {}) }); toast(t('updated'), t(LABEL[to])); changed(); } catch (e) { fail(t('updateError'), e); }
    };
    if (to === 'preview_ready') dialogs.form({ title: t(NEXT_LABEL[to]), sub: i.template_name ?? undefined, fields: [{ id: 'preview_url', label: t('previewUrl'), type: 'url', req: true, full: true, ph: 'https://…' }], submit: t('save'), onSubmit: (v) => void run(v) });
    else if (to === 'failed') dialogs.form({ title: t(NEXT_LABEL[to]), sub: i.template_name ?? undefined, fields: [{ id: 'error_message', label: t('whatFailed'), type: 'textarea', req: true, full: true }], submit: t('save'), onSubmit: (v) => void run(v) });
    else dialogs.confirm({ title: t(NEXT_LABEL[to]), body: <p>{t('confirmBody', { template: i.template_name ?? t('theTemplate'), brand: i.brand_name ?? t('theBrand'), status: t(LABEL[to]) })}</p>, okLabel: t('confirm'), danger: to === 'cancelled', onOk: () => void run() });
  }

  const columns: Column<SiteTemplateInstall>[] = [
    { key: 'brand', header: t('brand'), className: 'strong', render: (i) => i.brand_name ?? '—' },
    { key: 'tpl', header: t('template'), render: (i) => <>{i.template_name ?? '—'}{i.version_label ? <div className="sub">{t('version', { version: i.version_label })}</div> : null}</> },
    { key: 'status', header: t('status'), render: (i) => <><Chip kind={CHIP[i.status]}>{t(LABEL[i.status])}</Chip>{i.error_message ? <div className="sub">{i.error_message}</div> : null}</> },
    { key: 'attempts', header: t('attempts'), align: 'r', render: (i) => i.attempts },
    { key: 'preview', header: t('preview'), render: (i) => i.preview_url ? <a href={i.preview_url} target="_blank" rel="noopener noreferrer">{t('openPreview')}</a> : '—' },
    { key: 'actions', header: '', align: 'r', render: (i) => <div style={{ display: 'flex', gap: 5, justifyContent: 'flex-end', flexWrap: 'wrap' }}>
      {can('web_connector.site_template_install.update') ? (NEXT[i.status] ?? []).map((n) => <button key={n} className={`btn sm${n === 'cancelled' ? ' danger' : ''}`} onClick={() => advance(i, n)}>{t(NEXT_LABEL[n])}</button>) : null}
      {can('web_connector.site_template_install.approve') && i.status === 'preview_ready' ? <button className="btn sm primary" onClick={() => setPublishing(i)}>{t('publishSite')}</button> : null}
    </div> },
  ];
  return <div className="card-b" style={{ paddingTop: 16, display: 'grid', gap: 16 }}>
    <Note>{t('intro')}</Note>
    {!allowed ? <Note kind="warn">{t('noView')}</Note> : null}
    <section className="card">
      <Toolbar count={res.loading ? t('loading') : t('count', { n: `${rows.length}${meta?.has_more ? '+' : ''}` })}>
        <Select label={t('brand')} value={brandId} onChange={(v) => { setBrandId(v); setCursor(null); }} options={[['', t('allBrands')], ...(brands.data ?? []).map((b) => [b.id, b.name] as [string, string])]} />
        <Select label={t('status')} value={status} onChange={(v) => { setStatus(v); setCursor(null); }} options={[['', t('allStatuses')], ...Object.entries(LABEL).map(([value, key]) => [value, t(key)] as [string, string])]} />
        {can('web_connector.site_template_install.create') ? <button className="btn primary" onClick={() => setCreating(true)}><Icon name="plus" size="sm" /> {t('installForBrand')}</button> : null}
      </Toolbar>
      {res.error ? <div className="card-b"><Note kind="warn" icon="tri">{t('loadError')} {errorText(res.error)} <button className="btn sm" onClick={res.reload}>{t('retry')}</button></Note></div>
        : res.loading && !res.data ? <Skeleton variant="table" rows={4} />
          : !rows.length ? <EmptyState title={t('emptyTitle')} text={t('emptyText')} />
            : <><DataTable columns={columns} rows={rows} rowKey={(i) => i.id} caption={t('caption')} />{meta?.prev_cursor || meta?.next_cursor ? <div className="card-b" style={{ display: 'flex', justifyContent: 'flex-end', gap: 8 }}><button className="btn sm" disabled={res.loading || !meta.prev_cursor} onClick={() => setCursor(meta.prev_cursor ?? null)}>{t('previous')}</button><button className="btn sm" disabled={res.loading || !meta.next_cursor} onClick={() => setCursor(meta.next_cursor ?? null)}>{t('next')}</button></div> : null}</>}
    </section>
    {creating ? <InstalarForm onClose={() => setCreating(false)} onSaved={() => { toast(t('created'), t('queuedMsg')); changed(); }} /> : null}
    {publishing ? <PublicarForm install={publishing} onClose={() => setPublishing(null)} onPublished={(url) => {
      changed();
      dialogs.open(<><Note icon="check">{t('publishedNote')}</Note><p className="sub">{t('address')} <a href={url} target="_blank" rel="noreferrer">{url}</a></p></>, { title: t('sitePublished'), sub: url, footer: <button className="btn primary" onClick={() => dialogs.close()}>{t('done')}</button> });
    }} /> : null}
  </div>;
}

function InstalarForm({ onClose, onSaved }: { onClose: () => void; onSaved: () => void }) {
  const { t } = useTranslation(NS);
  const brands = useLoad(() => hub.customers.brands(), []);
  const templates = useLoad(() => hub.webConnector.siteTemplates.list({ filter: { status: 'published' }, size: 100, sort: 'sort_order' }), []);
  const [brandId, setBrandId] = useState(''); const [tplId, setTplId] = useState(''); const [versionId, setVersionId] = useState('');
  const [tpl, setTpl] = useState<SiteTemplate | null>(null);
  const [message, setMessage] = useState(''); const [busy, setBusy] = useState(false);
  const pick = async (id: string) => {
    setTplId(id); setVersionId(''); setTpl(null); setMessage(''); if (!id) return;
    try { const found = await hub.webConnector.siteTemplates.get(id); setTpl(found); setVersionId(found.versions?.find((v) => v.status === 'published')?.id ?? ''); } catch (e) { setMessage(errorText(e)); }
  };
  const published = tpl?.versions?.find((v) => v.status === 'published');
  const submit = async (e: FormEvent) => {
    e.preventDefault(); setBusy(true); setMessage('');
    try { await api.create({ brand_id: brandId, site_template_version_id: versionId }); onSaved(); onClose(); } catch (err) { setMessage(errorText(err)); } finally { setBusy(false); }
  };
  return <Modal open wide bare onClose={onClose} title={t('installForBrand')}>
    <form className="modal-b" onSubmit={(e) => void submit(e)}><div className="form-grid">
      <label className="field full">{t('brandReq')}<select required className="select" value={brandId} onChange={(e) => setBrandId(e.target.value)}><option value="">{t('select')}</option>{(brands.data ?? []).map((b) => <option key={b.id} value={b.id}>{b.name}</option>)}</select></label>
      <label className="field full">{t('templateReq')}<select required className="select" value={tplId} onChange={(e) => void pick(e.target.value)}><option value="">{t('select')}</option>{(templates.data?.data ?? []).map((item) => <option key={item.id} value={item.id}>{item.name}</option>)}</select></label>
      {tplId && tpl ? <div className="field full">{published ? <Note icon="info">{t('willInstall', { version: published.version_label })}</Note> : <Note kind="warn" icon="tri">{t('noPublished')}</Note>}</div> : null}
    </div><div className="err" role="alert">{message}</div><div className="modal-f"><button type="button" className="btn" onClick={onClose}>{t('cancel')}</button><button className="btn primary" disabled={busy || !brandId || !versionId}>{busy ? t('creating') : t('install')}</button></div></form>
  </Modal>;
}

function PublicarForm({ install, onClose, onPublished }: { install: SiteTemplateInstall; onClose: () => void; onPublished: (url: string) => void }) {
  const { t } = useTranslation(NS);
  const [baseUrl, setBaseUrl] = useState('https://'); const [siteName, setSiteName] = useState(install.brand_name ?? '');
  const [message, setMessage] = useState(''); const [busy, setBusy] = useState(false);
  const submit = async (e: FormEvent) => {
    e.preventDefault(); setMessage('');
    if (!baseUrl.trim().startsWith('https://')) { setMessage(t('mustHttps')); return; }
    setBusy(true);
    try { const r = await api.publish(install.id, install.version, { base_url: baseUrl.trim(), site_name: siteName.trim() || undefined }); onClose(); onPublished(r.published_url); }
    catch (err) { setMessage(errorText(err)); } finally { setBusy(false); }
  };
  return <Modal open wide bare onClose={onClose} title={t('publishSite')} sub={`${install.template_name ?? ''} · ${install.brand_name ?? ''}`}>
    <form className="modal-b" onSubmit={(e) => void submit(e)}><div className="form-grid">
      <label className="field full">{t('siteName')}<input className="input" maxLength={200} value={siteName} onChange={(e) => setSiteName(e.target.value)} /></label>
      <label className="field full">{t('siteUrl')}<input required type="url" className="input" value={baseUrl} onChange={(e) => setBaseUrl(e.target.value)} placeholder={t('urlPlaceholder')} /></label>
    </div><div className="err" role="alert">{message}</div><div className="modal-f"><button type="button" className="btn" onClick={onClose}>{t('cancel')}</button><button className="btn primary" disabled={busy}>{busy ? t('publishing') : t('publishSite')}</button></div></form>
  </Modal>;
}
