/** Administración de plantillas de notificación mediante el módulo Notifications. */
import { useTranslation } from 'react-i18next';
import i18n from '../../i18n';
import { useState, type FormEvent } from 'react';
import { isProblem, type CursorPage, type NotificationCategory, type NotificationTemplate, type NotificationTemplateInput } from '@hub/api';
import { useApp } from '../../app/context';
import type { ViewProps } from '../../app/routes';
import { DataTable, type Column } from '../../components/DataTable';
import { Icon } from '../../components/Icon';
import { Modal } from '../../components/Modal';
import { Chip, EmptyState, Note, PageHead, SearchBox, Select, Skeleton, Toolbar } from '../../components/ui';
import { hub } from '../../auth/client';
import { errorText, fDateTime, useCan, useLoad } from './clientes/shared';

// Textos propios de la vista, co-ubicados en su espacio de nombres.
const NS = 'plantillas-view';
i18n.addResourceBundle('es', NS, {
  queued: 'En cola',
  sent: 'Enviado',
  delivered: 'Entregado',
  opened: 'Abierto',
  bounced: 'Rebotado',
  failed: 'Falló',
  complained: 'Marcado como spam',
  catNotice: 'Aviso',
  catCanned: 'Respuesta predefinida',
  catComplaint: 'Respuesta a reclamo',
  catForm: 'Confirmación de formulario',
  deleteTitle: 'Eliminar plantilla',
  deleteBody: 'Se eliminará «{{code}}». Esta acción no se puede deshacer.',
  delete: 'Eliminar',
  deleted: 'Plantilla eliminada',
  deleteFailed: 'No se pudo eliminar',
  code: 'Código',
  channel: 'Canal',
  category: 'Categoría',
  status: 'Estado',
  active: 'Activa',
  inactive: 'Inactiva',
  updatedAt: 'Actualizada',
  edit: 'Editar',
  settings: 'Configuración',
  title: 'Plantillas de correo',
  sub: 'Plantillas de correo para avisos y respuestas de soporte.',
  noViewPermission: 'No tiene permiso para consultar plantillas.',
  loading: 'Cargando…',
  count: '{{n}} plantillas',
  search: 'Buscar plantillas',
  searchPh: 'Buscar por código',
  allChannels: 'Todos los canales',
  email: 'Correo',
  allCategories: 'Todas las categorías',
  allStatuses: 'Todos los estados',
  actives: 'Activas',
  inactives: 'Inactivas',
  newTemplate: 'Nueva plantilla',
  loadError: 'No se pudieron cargar plantillas:',
  retry: 'Reintentar',
  empty: 'Sin plantillas',
  emptyText: 'Cree una plantilla para empezar a enviar notificaciones.',
  caption: 'Plantillas de notificación',
  prev: 'Anterior',
  next: 'Siguiente',
  updated: 'Plantilla actualizada',
  created: 'Plantilla creada',
  reloaded: '{{error}} Se recargó el listado.',
  editTitle: 'Editar {{code}}',
  newTitle: 'Nueva plantilla de correo',
  codeReq: 'Código*',
  format: 'Formato',
  plain: 'Texto plano',
  subject: 'Asunto',
  bodyReq: 'Cuerpo*',
  language: 'Idioma',
  htmlNote: 'Para plantillas HTML, el sistema rechaza contenido con <script>, <iframe>, <object>, <embed>, <style>, javascript: o atributos de evento como onload=.',
  cancel: 'Cancelar',
  saving: 'Guardando…',
  save: 'Guardar plantilla',
  testRequested: 'Prueba solicitada',
  test: 'Probar',
  testTitle: 'Enviar correo de prueba',
  sendTo: 'Enviar a*',
  sending: 'Enviando…',
  sendTest: 'Enviar prueba',
}, true, true);
i18n.addResourceBundle('en', NS, {
  queued: 'Queued',
  sent: 'Sent',
  delivered: 'Delivered',
  opened: 'Opened',
  bounced: 'Bounced',
  failed: 'Failed',
  complained: 'Marked as spam',
  catNotice: 'Notice',
  catCanned: 'Canned reply',
  catComplaint: 'Complaint response',
  catForm: 'Form confirmation',
  deleteTitle: 'Delete template',
  deleteBody: '"{{code}}" will be deleted. This action cannot be undone.',
  delete: 'Delete',
  deleted: 'Template deleted',
  deleteFailed: 'Could not delete',
  code: 'Code',
  channel: 'Channel',
  category: 'Category',
  status: 'Status',
  active: 'Active',
  inactive: 'Inactive',
  updatedAt: 'Updated',
  edit: 'Edit',
  settings: 'Settings',
  title: 'Email templates',
  sub: 'Email templates for notices and support replies.',
  noViewPermission: 'You do not have permission to view templates.',
  loading: 'Loading…',
  count: '{{n}} templates',
  search: 'Search templates',
  searchPh: 'Search by code',
  allChannels: 'All channels',
  email: 'Email',
  allCategories: 'All categories',
  allStatuses: 'All statuses',
  actives: 'Active',
  inactives: 'Inactive',
  newTemplate: 'New template',
  loadError: 'Could not load templates:',
  retry: 'Retry',
  empty: 'No templates',
  emptyText: 'Create a template to start sending notifications.',
  caption: 'Notification templates',
  prev: 'Previous',
  next: 'Next',
  updated: 'Template updated',
  created: 'Template created',
  reloaded: '{{error}} The list was reloaded.',
  editTitle: 'Edit {{code}}',
  newTitle: 'New email template',
  codeReq: 'Code*',
  format: 'Format',
  plain: 'Plain text',
  subject: 'Subject',
  bodyReq: 'Body*',
  language: 'Language',
  htmlNote: 'For HTML templates, the system rejects content with <script>, <iframe>, <object>, <embed>, <style>, javascript: or event attributes such as onload=.',
  cancel: 'Cancel',
  saving: 'Saving…',
  save: 'Save template',
  testRequested: 'Test requested',
  test: 'Test',
  testTitle: 'Send test email',
  sendTo: 'Send to*',
  sending: 'Sending…',
  sendTest: 'Send test',
}, true, true);
const tr = (key: string, opts?: Record<string, unknown>): string => String(i18n.t(key, { ns: NS, ...opts }));

const PAGE_SIZE = 25;
// Clave de traducción del estado del envío de prueba (enum de notification_deliveries).
const DELIVERY_STATUSES = ['queued', 'sent', 'delivered', 'opened', 'bounced', 'failed', 'complained'];
const deliveryLabel = (status: string) => (DELIVERY_STATUSES.includes(status) ? tr(status) : status);
const categoryOptions = (): [string, string][] => [
  ['notice', tr('catNotice')], ['canned_reply', tr('catCanned')], ['complaint_response', tr('catComplaint')], ['form_confirmation', tr('catForm')],
];
const categoryOf = (value: string) => categoryOptions().find(([v]) => v === value)?.[1] ?? value;

export default function PlantillasView(_props: ViewProps) {
  const { t } = useTranslation(NS);
  const can = useCan();
  const { toast, dialogs } = useApp();
  const [query, setQuery] = useState('');
  const [channel, setChannel] = useState('');
  const [category, setCategory] = useState('');
  const [active, setActive] = useState('');
  const [cursor, setCursor] = useState<string | null>(null);
  const [reload, setReload] = useState(0);
  const [editing, setEditing] = useState<NotificationTemplate | 'new' | null>(null);
  const params = {
    q: query.trim() || undefined, size: PAGE_SIZE, cursor: cursor ?? undefined,
    filter: { channel: channel as 'email' | '' , category: category as NotificationCategory | '', is_active: (active === '' ? '' : active === 'true') as boolean | '' },
  };
  const result = useLoad(() => can('automation.notification_template.view')
    ? hub.notifications.templates.list(params)
    : Promise.resolve<CursorPage<NotificationTemplate>>({ data: [], meta: { next_cursor: null, prev_cursor: null, has_more: false, page_size: PAGE_SIZE }, links: { next: null, prev: null } }),
  [can, query, channel, category, active, cursor, reload]);
  const rows = result.data?.data ?? [];
  const meta = result.data?.meta;
  const changed = () => setReload((n) => n + 1);

  async function remove(template: NotificationTemplate) {
    dialogs.confirm({
      title: t('deleteTitle'),
      body: <p style={{ margin: 0 }}>{t('deleteBody', { code: template.code })}</p>,
      okLabel: t('delete'), danger: true,
      onOk: async () => {
        try { await hub.notifications.templates.remove(template.id, template.version); toast(t('deleted'), template.code, 'warn'); changed(); }
        catch (e) { toast(t('deleteFailed'), errorText(e), 'err'); if (isProblem(e) && e.code === 'version_conflict') changed(); }
      },
    });
  }

  const columns: Column<NotificationTemplate>[] = [
    { key: 'code', header: t('code'), className: 'mono strong', sort: (x) => x.code, render: (x) => x.code },
    { key: 'channel', header: t('channel'), render: (x) => x.channel },
    { key: 'category', header: t('category'), render: (x) => categoryOf(x.category) },
    { key: 'active', header: t('status'), render: (x) => <Chip kind={x.is_active ? 'ok' : 'neutral'}>{x.is_active ? t('active') : t('inactive')}</Chip> },
    { key: 'updated', header: t('updatedAt'), className: 'nw', render: (x) => fDateTime(x.updated_at) },
    { key: 'actions', header: '', align: 'r', render: (x) => <div style={{ display: 'flex', justifyContent: 'flex-end', gap: 6 }}>
      {can('automation.notification_template.update') ? <><button type="button" className="btn sm" onClick={() => setEditing(x)}>{t('edit')}</button><TestButton template={x} /></> : null}
      {can('automation.notification_template.delete') ? <button type="button" className="btn sm danger" onClick={() => void remove(x)}>{t('delete')}</button> : null}
    </div> },
  ];

  return <>
    <PageHead crumbs={[[ t('settings'), 'ajustes' ], [ t('title'), 'plantillas' ]]} title={t('title')} sub={t('sub')} />
    <section className="card">
      {!can('automation.notification_template.view') ? <div className="card-b"><Note kind="warn">{t('noViewPermission')}</Note></div> : <>
        <Toolbar count={result.loading ? t('loading') : t('count', { n: `${rows.length}${meta?.has_more ? '+' : ''}` })}><SearchBox label={t('search')} placeholder={t('searchPh')} value={query} onChange={(v) => { setQuery(v); setCursor(null); }} />
          
          <Select label={t('channel')} value={channel} onChange={(v) => { setChannel(v); setCursor(null); }} options={ [['', t('allChannels')], ['email', t('email')]] } />
          <Select label={t('category')} value={category} onChange={(v) => { setCategory(v); setCursor(null); }} options={ [['', t('allCategories')], ...categoryOptions()] } />
          <Select label={t('status')} value={active} onChange={(v) => { setActive(v); setCursor(null); }} options={ [['', t('allStatuses')], ['true', t('actives')], ['false', t('inactives')]] } />
          {can('automation.notification_template.create') ? <button type="button" className="btn primary" onClick={() => setEditing('new')}><Icon name="plus" size="sm" /> {t('newTemplate')}</button> : null}
        </Toolbar>
        {result.error ? <div className="card-b"><Note kind="warn">{t('loadError')} {errorText(result.error)} <button className="btn sm" onClick={result.reload}>{t('retry')}</button></Note></div>
          : result.loading && !result.data ? <Skeleton variant="table" rows={4} />
            : !rows.length ? <EmptyState title={t('empty')} text={t('emptyText')} />
              : <><DataTable columns={columns} rows={rows} rowKey={(x) => x.id} caption={t('caption')} />
                {meta?.prev_cursor || meta?.next_cursor ? <div className="card-b" style={{ display: 'flex', justifyContent: 'flex-end', gap: 8 }}>
                  <button className="btn sm" disabled={result.loading || !meta.prev_cursor} onClick={() => setCursor(meta.prev_cursor)}>{t('prev')}</button>
                  <button className="btn sm" disabled={result.loading || !meta.next_cursor} onClick={() => setCursor(meta.next_cursor)}>{t('next')}</button>
                </div> : null}</>}
      </>}
    </section>
    {editing ? <TemplateForm template={editing === 'new' ? undefined : editing} onClose={() => setEditing(null)} onSaved={changed} /> : null}
  </>;
}

function TemplateForm({ template, onClose, onSaved }: { template?: NotificationTemplate; onClose: () => void; onSaved: () => void }) {
  const { t } = useTranslation(NS);
  const can = useCan();
  const { toast } = useApp();
  const [code, setCode] = useState(template?.code ?? '');
  const [category, setCategory] = useState<NotificationCategory>(template?.category ?? 'notice');
  const [subject, setSubject] = useState(template?.subject ?? '');
  const [body, setBody] = useState(template?.body ?? '');
  const [format, setFormat] = useState<'html' | 'plain'>(template?.content_format ?? 'html');
  const [locale, setLocale] = useState(template?.locale ?? 'es');
  const [active, setActive] = useState(template?.is_active ?? true);
  const [busy, setBusy] = useState(false);
  const [message, setMessage] = useState('');
  const submit = async (e: FormEvent) => {
    e.preventDefault(); setBusy(true); setMessage('');
    const input: NotificationTemplateInput = { code: code.trim(), channel: 'email', category, subject: subject.trim() || null, body, content_format: format, locale: locale.trim() || 'es', is_active: active };
    try {
      if (template) await hub.notifications.templates.update(template.id, template.version, input);
      else await hub.notifications.templates.create(input);
      toast(template ? t('updated') : t('created'), input.code); onSaved(); onClose();
    } catch (e) {
      setMessage(errorText(e));
      if (isProblem(e) && e.code === 'version_conflict') { setMessage(t('reloaded', { error: errorText(e) })); onSaved(); }
    } finally { setBusy(false); }
  };
  const maySave = can(template ? 'automation.notification_template.update' : 'automation.notification_template.create');
  return <Modal open wide bare onClose={onClose} title={template ? t('editTitle', { code: template.code }) : t('newTitle')}>
    <form className="modal-b" onSubmit={(e) => void submit(e)}><div className="form-grid">
      <label className="field">{t('codeReq')}<input required className="input" maxLength={160} value={code} onChange={(e) => setCode(e.target.value)} /></label>
      <label className="field">{t('channel')}<select className="select" value="email" disabled><option value="email">{t('email')}</option></select></label>
      <label className="field">{t('category')}<select className="select" value={category} onChange={(e) => setCategory(e.target.value as NotificationCategory)}>{categoryOptions().map(([v, label]) => <option key={v} value={v}>{label}</option>)}</select></label>
      <label className="field">{t('format')}<select className="select" value={format} onChange={(e) => setFormat(e.target.value as 'html' | 'plain')}><option value="html">HTML</option><option value="plain">{t('plain')}</option></select></label>
      <label className="field full">{t('subject')}<input className="input" maxLength={1000} value={subject} onChange={(e) => setSubject(e.target.value)} /></label>
      <label className="field full">{t('bodyReq')}<textarea required className="input" rows={12} value={body} onChange={(e) => setBody(e.target.value)} /></label>
      <label className="field">{t('language')}<input className="input" maxLength={12} value={locale} onChange={(e) => setLocale(e.target.value)} /></label>
      <label className="field" style={{ display: 'flex', alignItems: 'center', gap: 8 }}><input type="checkbox" checked={active} onChange={(e) => setActive(e.target.checked)} /> {t('active')}</label>
    </div>
    {format === 'html' ? <div style={{ marginTop: 12 }}><Note kind="warn">{t('htmlNote')}</Note></div> : null}
    {message ? <p className="err" role="alert">{message}</p> : null}
    <div className="modal-f"><button type="button" className="btn" onClick={onClose}>{t('cancel')}</button><button className="btn primary" disabled={busy || !maySave}>{busy ? t('saving') : t('save')}</button></div></form>
  </Modal>;
}

function TestButton({ template }: { template: NotificationTemplate }) {
  const { t } = useTranslation(NS);
  const { toast } = useApp();
  const [open, setOpen] = useState(false);
  const [to, setTo] = useState('');
  const [busy, setBusy] = useState(false);
  const [message, setMessage] = useState('');
  async function submit(e: FormEvent) {
    e.preventDefault(); setBusy(true); setMessage('');
    try {
      const delivery = await hub.notifications.test({ template_code: template.code, to: to.trim() });
      toast(t('testRequested'), `${template.code} · ${deliveryLabel(delivery.status)}`); setOpen(false); setTo('');
    } catch (e) { setMessage(errorText(e)); }
    finally { setBusy(false); }
  }
  return <>
    <button type="button" className="btn sm" onClick={() => { setMessage(''); setOpen(true); }}><Icon name="send" size="sm" /> {t('test')}</button>
    <Modal open={open} onClose={() => setOpen(false)} title={t('testTitle')} sub={template.code} bare>
      <form className="modal-b" onSubmit={(e) => void submit(e)}>
        <label className="field">{t('sendTo')}<input required type="email" maxLength={320} className="input" value={to} onChange={(e) => setTo(e.target.value)} /></label>
        {message ? <p className="err" role="alert">{message}</p> : null}
        <div className="modal-f"><button type="button" className="btn" onClick={() => setOpen(false)}>{t('cancel')}</button><button className="btn primary" disabled={busy}>{busy ? t('sending') : t('sendTest')}</button></div>
      </form>
    </Modal>
  </>;
}
