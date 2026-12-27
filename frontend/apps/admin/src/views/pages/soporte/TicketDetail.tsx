import { useRef, useState, type ChangeEvent, type FormEvent } from 'react';
import { useTranslation } from 'react-i18next';
import i18n from '../../../i18n';
import { isProblem, type TicketMessageChannel, type TicketPriority, type TicketStatus } from '@hub/api';
import { hub } from '../../../auth/client';
import { useApp } from '../../../app/context';
import { toastEmail } from '../../../app/emailOutcome';
import { useSession } from '../../../auth/session';
import { href } from '../../../app/routeMeta';
import { Icon } from '../../../components/Icon';
import { Chip, type ChipKind, Note, Skeleton } from '../../../components/ui';
import { errorText, useCan, useLoad } from '../clientes/shared';
import { supportApi } from './api';

const NS = 'soporte-ticket-detail';
i18n.addResourceBundle('es', NS, {
  status_new: 'Nuevo',
  status_open: 'Abierto',
  status_in_progress: 'En progreso',
  status_waiting_customer: 'Esperando cliente',
  status_waiting_provider: 'Esperando proveedor',
  status_escalated: 'Escalado',
  status_resolved: 'Resuelto',
  status_closed: 'Cerrado',
  status_reopened: 'Reabierto',
  priority_critical: 'Crítica',
  priority_high: 'Alta',
  priority_medium: 'Media',
  priority_low: 'Baja',
  type_incident: 'Incidente',
  type_request: 'Solicitud',
  type_question: 'Consulta',
  type_billing: 'Facturación',
  type_complaint: 'Reclamo',
  type_security: 'Seguridad',
  channel_email: 'Correo',
  channel_portal: 'Portal',
  channel_whatsapp: 'WhatsApp',
  channel_phone: 'Teléfono',
  channel_internal: 'Interno',
  channel_monitoring: 'Monitoreo',
  channel_assistant: 'Asistente',
  channel_web_form: 'Formulario web',
  provider: 'Proveedor',
  customer: 'Cliente',
  serviceLinked: 'Servicio vinculado',
  linkFailed: 'No se pudo vincular',
  linkRemoved: 'Vínculo quitado',
  unlinkFailed: 'No se pudo quitar el vínculo',
  taskCreated: 'Tarea creada',
  taskFailed: 'No se pudo crear la tarea',
  updateFailed: 'No se pudo actualizar',
  statusUpdated: 'Estado actualizado',
  checkFields: 'Revise los campos',
  noteSaved: 'Nota interna guardada',
  replySent: 'Respuesta enviada',
  replySaved: 'Respuesta guardada en el ticket',
  sendFailed: 'No se pudo enviar el mensaje',
  fileUploaded: 'Adjunto subido',
  fileNotAllowed: 'Archivo no permitido',
  uploadFailed: 'No se pudo subir el adjunto',
  fileUnavailable: 'El adjunto no está disponible',
  openFailed: 'No se pudo abrir el adjunto',
  confirmDelete: '¿Eliminar este adjunto? Esta acción no se puede deshacer.',
  fileDeleted: 'Adjunto eliminado',
  deleteFailed: 'No se pudo eliminar el adjunto',
  back: 'Volver a la bandeja',
  detailTitle: 'Detalle del ticket',
  opened: 'abierto {{date}}',
  loadError: 'No se pudo cargar el ticket:',
  retry: 'Reintentar',
  threadLabel: 'Mensajes del ticket',
  supportTeam: 'Equipo de soporte',
  internalHidden: 'Nota interna · no visible para el cliente',
  agent: 'Agente',
  noMessages: 'Todavía no hay mensajes.',
  messageType: 'Tipo de mensaje',
  replyCustomer: 'Responder al cliente',
  internalNote: 'Nota interna',
  noteLabel: 'Nota visible solo para el equipo',
  replyLabel: 'Respuesta para el cliente',
  notePh: 'Nota interna…',
  replyPh: 'Escriba la respuesta para el cliente…',
  insertMacroLabel: 'Insertar macro',
  insertMacro: 'Insertar macro…',
  sending: 'Enviando…',
  saveNote: 'Guardar nota',
  sendReply: 'Enviar respuesta',
  status: 'Estado',
  priority: 'Prioridad',
  priorityUpdated: 'Prioridad actualizada',
  assignee: 'Agente asignado',
  assigned: 'Ticket asignado',
  unassignedTicket: 'Ticket sin asignar',
  unassigned: 'Sin asignar',
  assignedYou: 'Ticket asignado a usted',
  assignMe: 'Asignarme',
  contact: 'Contacto',
  noEmail: 'Sin correo registrado',
  tenant: 'Inquilino',
  openedBy: 'Abierto por',
  noneAssociated: 'Sin {{label}} asociado',
  classification: 'Clasificación',
  slaTitle: 'Tiempos de respuesta',
  breached: 'Incumplido',
  firstResponse: 'Primera respuesta',
  met: 'Cumplida',
  due: 'Vence {{date}}',
  resolution: 'Resolución',
  resolved: 'Resuelto',
  linksTitle: 'Servicios y tareas',
  creating: 'Creando…',
  createTask: 'Crear tarea',
  linksError: 'No se pudieron cargar los vínculos:',
  suspended: 'Suspendido',
  removeItem: 'Quitar {{name}}',
  noLinks: 'Sin servicios ni tareas vinculadas.',
  linkServiceLabel: 'Vincular servicio',
  linkService: 'Vincular un servicio…',
  attachments: 'Adjuntos',
  uploading: 'Subiendo…',
  attach: 'Adjuntar',
  infected: 'Infectado',
  notScanned: 'Sin escanear',
  deleteItem: 'Eliminar {{name}}',
  noFiles: 'Sin archivos. Imágenes (JPG, PNG, WEBP) y PDF, hasta 10 MB.',
}, true, true);
i18n.addResourceBundle('en', NS, {
  status_new: 'New',
  status_open: 'Open',
  status_in_progress: 'In progress',
  status_waiting_customer: 'Waiting for customer',
  status_waiting_provider: 'Waiting for provider',
  status_escalated: 'Escalated',
  status_resolved: 'Resolved',
  status_closed: 'Closed',
  status_reopened: 'Reopened',
  priority_critical: 'Critical',
  priority_high: 'High',
  priority_medium: 'Medium',
  priority_low: 'Low',
  type_incident: 'Incident',
  type_request: 'Request',
  type_question: 'Question',
  type_billing: 'Billing',
  type_complaint: 'Complaint',
  type_security: 'Security',
  channel_email: 'Email',
  channel_portal: 'Portal',
  channel_whatsapp: 'WhatsApp',
  channel_phone: 'Phone',
  channel_internal: 'Internal',
  channel_monitoring: 'Monitoring',
  channel_assistant: 'Assistant',
  channel_web_form: 'Web form',
  provider: 'Provider',
  customer: 'Customer',
  serviceLinked: 'Service linked',
  linkFailed: 'Could not link',
  linkRemoved: 'Link removed',
  unlinkFailed: 'Could not remove the link',
  taskCreated: 'Task created',
  taskFailed: 'Could not create the task',
  updateFailed: 'Could not update',
  statusUpdated: 'Status updated',
  checkFields: 'Check the fields',
  noteSaved: 'Internal note saved',
  replySent: 'Reply sent',
  replySaved: 'Reply saved on the ticket',
  sendFailed: 'Could not send the message',
  fileUploaded: 'Attachment uploaded',
  fileNotAllowed: 'File not allowed',
  uploadFailed: 'Could not upload the attachment',
  fileUnavailable: 'The attachment is not available',
  openFailed: 'Could not open the attachment',
  confirmDelete: 'Delete this attachment? This action cannot be undone.',
  fileDeleted: 'Attachment deleted',
  deleteFailed: 'Could not delete the attachment',
  back: 'Back to inbox',
  detailTitle: 'Ticket details',
  opened: 'opened {{date}}',
  loadError: 'The ticket could not be loaded:',
  retry: 'Retry',
  threadLabel: 'Ticket messages',
  supportTeam: 'Support team',
  internalHidden: 'Internal note · not visible to the customer',
  agent: 'Agent',
  noMessages: 'There are no messages yet.',
  messageType: 'Message type',
  replyCustomer: 'Reply to customer',
  internalNote: 'Internal note',
  noteLabel: 'Note visible only to the team',
  replyLabel: 'Reply to the customer',
  notePh: 'Internal note…',
  replyPh: 'Write your reply to the customer…',
  insertMacroLabel: 'Insert macro',
  insertMacro: 'Insert macro…',
  sending: 'Sending…',
  saveNote: 'Save note',
  sendReply: 'Send reply',
  status: 'Status',
  priority: 'Priority',
  priorityUpdated: 'Priority updated',
  assignee: 'Assigned agent',
  assigned: 'Ticket assigned',
  unassignedTicket: 'Ticket unassigned',
  unassigned: 'Unassigned',
  assignedYou: 'Ticket assigned to you',
  assignMe: 'Assign to me',
  contact: 'Contact',
  noEmail: 'No email on record',
  tenant: 'Tenant',
  openedBy: 'Opened by',
  noneAssociated: 'No {{label}} linked',
  classification: 'Classification',
  slaTitle: 'Response times',
  breached: 'Breached',
  firstResponse: 'First response',
  met: 'Met',
  due: 'Due {{date}}',
  resolution: 'Resolution',
  resolved: 'Resolved',
  linksTitle: 'Services and tasks',
  creating: 'Creating…',
  createTask: 'Create task',
  linksError: 'The links could not be loaded:',
  suspended: 'Suspended',
  removeItem: 'Remove {{name}}',
  noLinks: 'No linked services or tasks.',
  linkServiceLabel: 'Link service',
  linkService: 'Link a service…',
  attachments: 'Attachments',
  uploading: 'Uploading…',
  attach: 'Attach',
  infected: 'Infected',
  notScanned: 'Not scanned',
  deleteItem: 'Delete {{name}}',
  noFiles: 'No files. Images (JPG, PNG, WEBP) and PDF, up to 10 MB.',
}, true, true);

const NEXT: Record<TicketStatus, TicketStatus[]> = {
  new: ['open', 'in_progress'], open: ['in_progress', 'waiting_customer', 'waiting_provider', 'escalated', 'resolved'],
  in_progress: ['waiting_customer', 'waiting_provider', 'escalated', 'resolved'], waiting_customer: ['in_progress', 'resolved'],
  waiting_provider: ['in_progress', 'resolved'], escalated: ['in_progress', 'resolved'], resolved: ['closed', 'reopened'],
  closed: ['reopened'], reopened: ['open', 'in_progress'],
};
const PRIORITIES: TicketPriority[] = ['critical', 'high', 'medium', 'low'];
const prioKind = (p: TicketPriority): ChipKind => (p === 'critical' ? 'danger' : p === 'high' ? 'warn' : p === 'medium' ? 'info' : 'neutral');
const tr = (key: string, fallback: string): string => i18n.t(key, { ns: NS, defaultValue: fallback });
const statusLabel = (s: TicketStatus) => tr(`status_${s}`, s);
const fmt = (s: string) => new Date(s).toLocaleString();
const fmtDue = (s: string | null) => (s ? new Date(s).toLocaleString() : null);
const fileSize = (bytes: number) => (bytes < 1024 * 1024 ? `${Math.max(1, Math.round(bytes / 1024))} KB` : `${(bytes / 1024 / 1024).toFixed(1)} MB`);

export default function TicketDetail({ id }: { id: string }) {
  const { t } = useTranslation(NS);
  const { navigate, toast } = useApp();
  const can = useCan();
  const write = can('helpdesk.ticket.update');
  const detail = useLoad(() => supportApi.tickets.get(id), [id]);
  const [body, setBody] = useState('');
  const [internal, setInternal] = useState(false);
  const [busy, setBusy] = useState(false);
  const [uploading, setUploading] = useState(false);
  const fileInput = useRef<HTMLInputElement>(null);
  const canMacros = can('helpdesk.macro.view');
  const macros = useLoad(() => (canMacros ? supportApi.macros.list({ size: 100, filter: { is_active: true } }) : Promise.resolve(null)), [canMacros]);
  const macroList = macros.data?.data ?? [];
  const insertMacro = (macroId: string) => {
    const m = macroList.find((x) => x.id === macroId);
    if (m) setBody((b) => (b.trim() ? `${b.replace(/\s+$/, '')}\n\n${m.body}` : m.body));
  };
  const messageWrite = can('helpdesk.ticket_message.create');
  const fileWrite = can('identity.file.create');
  const fileDelete = can('identity.file.delete');

  const { user } = useSession();
  const customerLabel = user.organization?.kind === 'operator' ? t('provider') : t('customer');
  const canUsers = can('identity.user.view');
  const staff = useLoad(() => (write && canUsers ? hub.identity.users.list({ size: 100 }).then((r) => r.data.filter((u) => u.type === 'staff')) : Promise.resolve([])), [write, canUsers]);
  const canLinks = can('helpdesk.ticket_link.view');
  const links = useLoad(() => (canLinks ? supportApi.ticketLinks.list(id) : Promise.resolve([])), [id, canLinks]);
  const customerId = detail.data?.customer_id ?? '';
  const canLink = can('helpdesk.ticket_link.create') && can('services.service.view');
  const services = useLoad(() => (canLink && customerId ? hub.services.list({ size: 100, filter: { customer_id: customerId } }).then((r) => r.data) : Promise.resolve([])), [canLink, customerId]);
  const linkedIds = new Set((links.data ?? []).map((l) => l.linkable_id));
  const linkable = (services.data ?? []).filter((s) => !linkedIds.has(s.id));
  const linkService = async (serviceId: string) => {
    if (!serviceId) return;
    try { await supportApi.ticketLinks.add(id, { linkable_type: 'service', linkable_id: serviceId }); toast(t('serviceLinked')); links.reload(); }
    catch (e) { toast(t('linkFailed'), errorText(e), 'err'); }
  };
  const unlink = async (linkId: string) => {
    try { await supportApi.ticketLinks.remove(id, linkId); toast(t('linkRemoved'), '', 'warn'); links.reload(); }
    catch (e) { toast(t('unlinkFailed'), errorText(e), 'err'); links.reload(); }
  };
  const [tasking, setTasking] = useState(false);
  const makeTask = async () => {
    setTasking(true);
    try { const task = await supportApi.createTaskFromTicket(id); toast(t('taskCreated'), task.number); links.reload(); }
    catch (e) { toast(t('taskFailed'), errorText(e), 'err'); }
    finally { setTasking(false); }
  };
  const change = async (input: { priority: TicketPriority } | { assignee_id: string | null }, done: string) => {
    const tk = detail.data;
    if (!tk) return;
    try { await supportApi.tickets.update(tk.id, tk.version, input); toast(done); detail.reload(); }
    catch (e) { toast(t('updateFailed'), errorText(e), 'err'); detail.reload(); }
  };

  const changeStatus = async (status: TicketStatus) => {
    const tk = detail.data;
    if (!tk || status === tk.status) return;
    try { await supportApi.tickets.update(tk.id, tk.version, { status }); toast(t('statusUpdated'), statusLabel(status)); detail.reload(); }
    catch (e) { toast(isProblem(e) && e.status === 422 ? t('checkFields') : t('updateFailed'), errorText(e), 'err'); detail.reload(); }
  };
  const send = async (e: FormEvent) => {
    e.preventDefault(); const tk = detail.data; if (!tk || !body.trim()) return;
    setBusy(true);
    try {
      const channel: TicketMessageChannel = internal ? 'internal' : 'email';
      const { email } = await supportApi.messages.add(tk.id, { body: body.trim(), channel, is_internal: internal });
      setBody('');
      if (internal) toast(t('noteSaved')); else toastEmail(toast, email, t('replySent'), t('replySaved'));
      detail.reload();
    } catch (err) { toast(isProblem(err) && err.status === 422 ? t('checkFields') : t('sendFailed'), errorText(err), 'err'); if (isProblem(err) && err.status === 409) detail.reload(); }
    finally { setBusy(false); }
  };
  const upload = async (e: ChangeEvent<HTMLInputElement>) => {
    const file = e.target.files?.[0]; const tk = detail.data;
    e.target.value = '';
    if (!file || !tk) return;
    setUploading(true);
    try { await hub.files.upload(file, { attachable_type: 'ticket', attachable_id: tk.id }); toast(t('fileUploaded'), file.name); detail.reload(); }
    catch (err) { toast(isProblem(err) && err.status === 422 ? t('fileNotAllowed') : t('uploadFailed'), errorText(err), 'err'); }
    finally { setUploading(false); }
  };
  const openFile = async (fileId: string) => {
    try { const f = await hub.files.get(fileId); if (f.url) window.open(f.url, '_blank', 'noopener'); else toast(t('fileUnavailable'), '', 'err'); }
    catch (err) { toast(t('openFailed'), errorText(err), 'err'); }
  };
  const removeFile = async (fileId: string, version: number) => {
    if (!window.confirm(t('confirmDelete'))) return;
    try { await hub.files.remove(fileId, version); toast(t('fileDeleted'), '', 'warn'); detail.reload(); }
    catch (err) { toast(t('deleteFailed'), errorText(err), 'err'); detail.reload(); }
  };

  const tk = detail.data;
  return <>
    <div className="phead">
      <div>
        <button className="btn sm ghost" type="button" onClick={() => navigate('tickets')} style={{ marginBottom: 6 }}><Icon name="cl" size="sm" /> {t('back')}</button>
        <h1 tabIndex={-1}>{tk?.subject ?? t('detailTitle')}</h1>
        {tk ? <p><span className="mono">{tk.number}</span> · {tr(`type_${tk.type}`, tk.type)} · {tr(`channel_${tk.channel}`, tk.channel)} · {t('opened', { date: fmt(tk.created_at) })}</p> : null}
      </div>
      {tk ? <div className="acts"><Chip kind={prioKind(tk.priority)}>{t(`priority_${tk.priority}`)}</Chip><Chip kind="outline">{statusLabel(tk.status)}</Chip></div> : null}
    </div>
    {detail.error ? <Note kind="warn" role="alert">{t('loadError')} {errorText(detail.error)} <button className="btn sm" type="button" onClick={detail.reload}>{t('retry')}</button></Note>
      : detail.loading || !tk ? <Skeleton variant="table" rows={5} /> : <div className="tk-detail">
        <section className="card">
          <div className="card-b" style={{ paddingTop: 16 }}>
            <ol className="thread" aria-label={t('threadLabel')}>{(tk.messages ?? []).map((m) => {
              const kind = m.is_internal ? 'nota' : m.author_type === 'staff' ? 'agente' : 'cliente';
              return <li key={m.id} className={`msg ${kind}`}>
                <div className="mh"><span className="av"><Icon name={m.is_internal ? 'lock' : kind === 'cliente' ? 'user' : 'msg'} size="sm" /></span><b>{m.author_name ?? (kind === 'agente' ? t('supportTeam') : t('customer'))}</b><span>{kind === 'nota' ? t('internalHidden') : kind === 'cliente' ? t('customer') : t('agent')}</span><time>{fmt(m.created_at)}</time></div>
                <p>{m.body}</p>
              </li>;
            })}</ol>
            {!tk.messages?.length ? <div className="sub">{t('noMessages')}</div> : null}
          </div>
          {messageWrite ? <div className="composer">
            <div className="seg" role="group" aria-label={t('messageType')}>
              <button type="button" aria-pressed={!internal} onClick={() => setInternal(false)}><Icon name="send" size="sm" /> {t('replyCustomer')}</button>
              <button type="button" aria-pressed={internal} onClick={() => setInternal(true)}><Icon name="lock" size="sm" /> {t('internalNote')}</button>
            </div>
            <form onSubmit={send} style={{ display: 'grid', gap: 10 }}>
              <label className="field">{internal ? t('noteLabel') : t('replyLabel')}<textarea className={`input${internal ? ' rte-note' : ''}`} required rows={5} value={body} onChange={(e) => setBody(e.target.value)} placeholder={internal ? t('notePh') : t('replyPh')} /></label>
              <div style={{ display: 'flex', justifyContent: macroList.length ? 'space-between' : 'flex-end', gap: 8 }}>
                {macroList.length ? <select className="select" aria-label={t('insertMacroLabel')} value="" onChange={(e) => insertMacro(e.target.value)} style={{ maxWidth: 240 }}>
                  <option value="">{t('insertMacro')}</option>
                  {macroList.map((m) => <option key={m.id} value={m.id}>{m.title}</option>)}
                </select> : null}
                <button className="btn primary" disabled={busy || !body.trim()}><Icon name={internal ? 'lock' : 'send'} size="sm" /> {busy ? t('sending') : internal ? t('saveNote') : t('sendReply')}</button>
              </div>
            </form>
          </div> : null}
        </section>
        <aside className="stack">
          <section className="card"><div className="card-b" style={{ paddingTop: 14, display: 'grid', gap: 12 }}>
            <label className="field">{t('status')}{write ? <select className="select" value={tk.status} onChange={(e) => void changeStatus(e.target.value as TicketStatus)}><option value={tk.status}>{statusLabel(tk.status)}</option>{NEXT[tk.status].map((s) => <option key={s} value={s}>{statusLabel(s)}</option>)}</select> : <div>{statusLabel(tk.status)}</div>}</label>
            {write ? <label className="field">{t('priority')}<select className="select" value={tk.priority} onChange={(e) => void change({ priority: e.target.value as TicketPriority }, t('priorityUpdated'))}>{PRIORITIES.map((p) => <option key={p} value={p}>{t(`priority_${p}`)}</option>)}</select></label> : <div className="field">{t('priority')}<div>{t(`priority_${tk.priority}`)}</div></div>}
            {write && canUsers ? <label className="field">{t('assignee')}<select className="select" value={tk.assignee_id ?? ''} disabled={staff.loading} onChange={(e) => void change({ assignee_id: e.target.value || null }, e.target.value ? t('assigned') : t('unassignedTicket'))}>
              <option value="">{t('unassigned')}</option>
              {tk.assignee && !(staff.data ?? []).some((u) => u.id === tk.assignee_id) ? <option value={tk.assignee.id}>{tk.assignee.name}</option> : null}
              {(staff.data ?? []).map((u) => <option key={u.id} value={u.id}>{u.name}</option>)}
            </select></label> : <div className="field">{t('assignee')}<div>{tk.assignee?.name ?? t('unassigned')} {write && tk.assignee_id !== user.id ? <button className="btn sm" type="button" onClick={() => void change({ assignee_id: user.id }, t('assignedYou'))}>{t('assignMe')}</button> : null}</div></div>}
            {tk.contact ? <div className="field">{t('contact')}<div>{tk.contact.name}{tk.contact.email ? <div className="sub">{tk.contact.email}</div> : <div className="sub">{t('noEmail')}</div>}</div></div> : null}
            {tk.tenant_account ? <div className="field">{t('tenant')}<div><Chip kind="info">{tk.tenant_account.provider_name}</Chip>{tk.tenant_account.plan ? <span className="sub"> · {tk.tenant_account.plan}</span> : null}</div></div> : null}
            {tk.opened_by ? <div className="field">{t('openedBy')}<div>{tk.opened_by.name}{tk.opened_by.email ? <span className="sub"> · {tk.opened_by.email}</span> : null}</div></div> : null}
            <div className="field">{customerLabel}<div>{tk.customer ? <a className="rowlink" href={href('cliente', tk.customer.id)}>{tk.customer.name}</a> : t('noneAssociated', { label: customerLabel.toLowerCase() })}</div></div>
            {tk.department || tk.category ? <div className="field">{t('classification')}<div className="sub">{[tk.department, tk.category].filter(Boolean).join(' · ') || '—'}</div></div> : null}
          </div></section>
          <section className="card"><div className="card-h"><h2 className="sec">{t('slaTitle')}</h2>{tk.sla_breached ? <Chip kind="danger">{t('breached')}</Chip> : null}</div><div className="card-b" style={{ display: 'grid', gap: 10 }}>
            <div><small className="sub">{t('firstResponse')}</small><div>{tk.first_responded_at ? <Chip kind="ok" icon="check">{t('met')}</Chip> : fmtDue(tk.first_response_due_at) ? <Chip kind="warn" icon="clock">{t('due', { date: fmtDue(tk.first_response_due_at) })}</Chip> : <span className="sub">—</span>}</div></div>
            <div><small className="sub">{t('resolution')}</small><div>{tk.resolved_at ? <Chip kind="ok" icon="check">{t('resolved')}</Chip> : fmtDue(tk.resolution_due_at) ? <Chip kind={tk.sla_breached ? 'danger' : 'warn'} icon="clock">{t('due', { date: fmtDue(tk.resolution_due_at) })}</Chip> : <span className="sub">—</span>}</div></div>
          </div></section>
          {canLinks ? <section className="card"><div className="card-h"><h2 className="sec">{t('linksTitle')}</h2>{can('work.task.create') ? <button className="btn sm" type="button" disabled={tasking} onClick={() => void makeTask()}><Icon name="tasks" size="sm" /> {tasking ? t('creating') : t('createTask')}</button> : null}</div>
            <div className="card-b" style={{ display: 'grid', gap: 8 }}>
              {links.error ? <span className="sub">{t('linksError')} {errorText(links.error)}</span> : (links.data ?? []).length ? (links.data ?? []).map((l) => <div key={l.id} style={{ display: 'flex', alignItems: 'center', gap: 8 }}>
                <Icon name={l.linkable_type === 'task' ? 'tasks' : 'server'} size="sm" />
                <span style={{ flex: 1, minWidth: 0, overflowWrap: 'anywhere' }}>{l.label}{l.status === 'suspended' ? <> <Chip kind="warn">{t('suspended')}</Chip></> : null}</span>
                {l.linkable_type !== 'task' && can('helpdesk.ticket_link.delete') ? <button className="btn sm ghost" type="button" aria-label={t('removeItem', { name: l.label })} onClick={() => void unlink(l.id)}><Icon name="x" size="sm" /></button> : null}
              </div>) : <span className="sub">{t('noLinks')}</span>}
              {canLink && linkable.length ? <select className="select" aria-label={t('linkServiceLabel')} value="" onChange={(e) => void linkService(e.target.value)}><option value="">{t('linkService')}</option>{linkable.map((s) => <option key={s.id} value={s.id}>{s.code} · {s.label}</option>)}</select> : null}
            </div>
          </section> : null}
          <section className="card"><div className="card-h"><h2 className="sec">{t('attachments')}</h2>{fileWrite ? <>
            <input ref={fileInput} type="file" accept="image/jpeg,image/png,image/webp,application/pdf" style={{ display: 'none' }} onChange={(e) => void upload(e)} />
            <button className="btn sm" type="button" disabled={uploading} onClick={() => fileInput.current?.click()}><Icon name="upload" size="sm" /> {uploading ? t('uploading') : t('attach')}</button>
          </> : null}</div>
          {(tk.attachments ?? []).length ? <ul className="card-b" style={{ display: 'grid', gap: 8, listStyle: 'none', margin: 0 }}>{(tk.attachments ?? []).map((f) => <li key={f.id} style={{ display: 'flex', alignItems: 'center', gap: 8, flexWrap: 'wrap' }}>
            <Icon name="file" size="sm" />
            <button type="button" className="rowlink" style={{ flex: '1 1 auto', textAlign: 'left', minWidth: 0 }} onClick={() => void openFile(f.id)}>{f.original_name}</button>
            <span className="sub">{fileSize(f.size_bytes)}</span>
            {f.scan_status === 'infected' ? <Chip kind="danger">{t('infected')}</Chip> : f.scan_status === 'pending' ? <Chip kind="outline">{t('notScanned')}</Chip> : null}
            {fileDelete ? <button className="btn sm ghost" type="button" onClick={() => void removeFile(f.id, f.version)} aria-label={t('deleteItem', { name: f.original_name })}><Icon name="trash" size="sm" /></button> : null}
          </li>)}</ul> : <div className="card-b sub">{t('noFiles')}</div>}
          </section>
        </aside>
      </div>}
  </>;
}
