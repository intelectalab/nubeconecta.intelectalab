/** Alta rápida de ticket (P-HLP-02): cliente, contacto, servicio, canal, tipo, prioridad, asunto, descripción y adjuntos. */
import { useRef, useState, type FormEvent } from 'react';
import { useTranslation } from 'react-i18next';
import i18n from '../../../i18n';
import { isProblem, type TicketChannel, type TicketPriority, type TicketType } from '@hub/api';
import { useApp } from '../../../app/context';
import { hub } from '../../../auth/client';
import { Icon } from '../../../components/Icon';
import { Note } from '../../../components/ui';
import { CustomerSearch } from '../clientes/CustomerSearch';
import { errorText, useCan, useLoad } from '../clientes/shared';
import { supportApi } from './api';

const NS = 'soporte-new-ticket';
i18n.addResourceBundle('es', NS, {
  type_incident: 'Incidente',
  type_request: 'Solicitud',
  type_question: 'Consulta',
  type_billing: 'Facturación',
  type_complaint: 'Reclamo',
  type_security: 'Seguridad',
  channel_phone: 'Teléfono',
  channel_whatsapp: 'WhatsApp',
  channel_email: 'Correo',
  channel_portal: 'Portal',
  channel_web_form: 'Formulario web',
  channel_internal: 'Interno',
  priority_critical: 'Crítica',
  priority_high: 'Alta',
  priority_medium: 'Media',
  priority_low: 'Baja',
  tooBig: 'Archivo demasiado grande',
  tooBigText: '{{name}} supera los 10 MB.',
  chooseCustomer: 'Elija el {{label}}. Solo un ticket interno puede quedar sin él.',
  created: 'Ticket creado',
  checkFields: 'Revise los campos',
  createFailed: 'No se pudo crear el ticket',
  uploadFailed: 'No se pudo subir un adjunto',
  taskCreated: 'Tarea creada',
  taskFailed: 'No se pudo crear la tarea',
  contact: 'Contacto',
  chooseFirst: 'Elija primero el {{label}}',
  mainContact: 'Contacto principal',
  noEmail: 'sin correo',
  service: 'Servicio afectado',
  noServices: 'No tiene servicios',
  noneInParticular: 'Ninguno en particular',
  suspended: 'Este servicio está suspendido. Revise si tiene pagos pendientes antes de atender el pedido.',
  channel: 'Canal',
  type: 'Tipo',
  priority: 'Prioridad',
  assignTo: 'Asignar a',
  autoAssign: 'Automático por departamento',
  subject: 'Asunto',
  description: 'Descripción',
  descriptionPh: 'Qué pasa, desde cuándo y qué necesita',
  attachments: 'Adjuntos',
  addFiles: 'Agregar archivos',
  removeItem: 'Quitar {{name}}',
  filesHint: 'Imágenes (JPG, PNG, WEBP) y PDF, hasta 10 MB.',
  creating: 'Creando…',
  create: 'Crear ticket',
  createAsTask: 'Crear y convertir en tarea',
  cancel: 'Cancelar',
}, true, true);
i18n.addResourceBundle('en', NS, {
  type_incident: 'Incident',
  type_request: 'Request',
  type_question: 'Question',
  type_billing: 'Billing',
  type_complaint: 'Complaint',
  type_security: 'Security',
  channel_phone: 'Phone',
  channel_whatsapp: 'WhatsApp',
  channel_email: 'Email',
  channel_portal: 'Portal',
  channel_web_form: 'Web form',
  channel_internal: 'Internal',
  priority_critical: 'Critical',
  priority_high: 'High',
  priority_medium: 'Medium',
  priority_low: 'Low',
  tooBig: 'File too large',
  tooBigText: '{{name}} is larger than 10 MB.',
  chooseCustomer: 'Choose the {{label}}. Only an internal ticket can be left without one.',
  created: 'Ticket created',
  checkFields: 'Check the fields',
  createFailed: 'Could not create the ticket',
  uploadFailed: 'Could not upload an attachment',
  taskCreated: 'Task created',
  taskFailed: 'Could not create the task',
  contact: 'Contact',
  chooseFirst: 'Choose the {{label}} first',
  mainContact: 'Primary contact',
  noEmail: 'no email',
  service: 'Affected service',
  noServices: 'No services',
  noneInParticular: 'None in particular',
  suspended: 'This service is suspended. Check for pending payments before handling the request.',
  channel: 'Channel',
  type: 'Type',
  priority: 'Priority',
  assignTo: 'Assign to',
  autoAssign: 'Automatic by department',
  subject: 'Subject',
  description: 'Description',
  descriptionPh: 'What is happening, since when and what is needed',
  attachments: 'Attachments',
  addFiles: 'Add files',
  removeItem: 'Remove {{name}}',
  filesHint: 'Images (JPG, PNG, WEBP) and PDF, up to 10 MB.',
  creating: 'Creating…',
  create: 'Create ticket',
  createAsTask: 'Create and convert to task',
  cancel: 'Cancel',
}, true, true);

const TYPES: TicketType[] = ['incident', 'request', 'question', 'billing', 'complaint', 'security'];
const CHANNELS: TicketChannel[] = ['phone', 'whatsapp', 'email', 'portal', 'web_form', 'internal'];
const PRIORITIES: TicketPriority[] = ['critical', 'high', 'medium', 'low'];
const MAX_FILE = 10 * 1024 * 1024;

export default function NewTicketForm({ customerLabel, onCancel, onCreated }: { customerLabel: string; onCancel: () => void; onCreated: (id: string) => void }) {
  const { t } = useTranslation(NS);
  const { toast } = useApp();
  const can = useCan();
  const canServices = can('services.service.view');
  const canContacts = can('customers.contact.view');
  const canFiles = can('identity.file.create');
  const [customer, setCustomer] = useState('');
  const [contact, setContact] = useState('');
  const [service, setService] = useState('');
  const [channel, setChannel] = useState<TicketChannel>('phone');
  const [type, setType] = useState<TicketType>('incident');
  const [priority, setPriority] = useState<TicketPriority>('medium');
  const [subject, setSubject] = useState('');
  const [description, setDescription] = useState('');
  const [assignee, setAssignee] = useState('');
  const [files, setFiles] = useState<File[]>([]);
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState('');
  const fileInput = useRef<HTMLInputElement>(null);

  // Sin permiso para ver al personal, el campo no aparece y se asigna según el departamento.
  const staff = useLoad(() => hub.customers.staff().catch(() => [] as { id: string; name: string; email: string }[]), []);
  const contacts = useLoad(() => (customer && canContacts ? hub.customers.contacts.list(customer, { size: 100 }).then((r) => r.data) : Promise.resolve([])), [customer, canContacts]);
  const services = useLoad(() => (customer && canServices ? hub.services.list({ size: 100, filter: { customer_id: customer } }).then((r) => r.data) : Promise.resolve([])), [customer, canServices]);
  const chosen = (services.data ?? []).find((s) => s.id === service);

  const addFiles = (list: FileList | null) => {
    const next = Array.from(list ?? []);
    const big = next.find((f) => f.size > MAX_FILE);
    if (big) toast(t('tooBig'), t('tooBigText', { name: big.name }), 'warn');
    setFiles((cur) => [...cur, ...next.filter((f) => f.size <= MAX_FILE)]);
  };

  const submit = async (e: FormEvent) => {
    e.preventDefault();
    const withTask = ((e.nativeEvent as SubmitEvent).submitter as HTMLButtonElement | null)?.value === 'task';
    if (!customer && channel !== 'internal') { setError(t('chooseCustomer', { label: customerLabel.toLowerCase() })); return; }
    setError(''); setBusy(true);
    let id = '';
    try {
      const ticket = await supportApi.tickets.create({ customer_id: customer || null, contact_id: contact || null, service_id: service || null, channel, type, priority, assignee_id: assignee || undefined, subject: subject.trim(), description: description.trim() || undefined });
      id = ticket.id;
      toast(t('created'), ticket.number);
    } catch (err) {
      const text = errorText(err);
      setError(text); toast(isProblem(err) && err.status === 422 ? t('checkFields') : t('createFailed'), text, 'err'); setBusy(false);
      return;
    }
    // El ticket ya existe: lo que falle después se avisa, pero no se vuelve a crear.
    for (const file of files) {
      try { await hub.files.upload(file, { attachable_type: 'ticket', attachable_id: id }); }
      catch (err) { toast(t('uploadFailed'), `${file.name}: ${errorText(err)}`, 'err'); }
    }
    if (withTask) {
      try { const task = await supportApi.createTaskFromTicket(id); toast(t('taskCreated'), task.number); }
      catch (err) { toast(t('taskFailed'), errorText(err), 'err'); }
    }
    onCreated(id);
  };

  return (
    <form className="card card-b" onSubmit={(e) => void submit(e)} style={{ marginBottom: 16, paddingTop: 16 }}>
      <div className="form-grid">
        <CustomerSearch value={customer} label={customerLabel} onChange={(v) => { setCustomer(v ?? ''); setContact(''); setService(''); }} />
        <label className="field">{t('contact')}<select className="select" value={contact} disabled={!customer || contacts.loading} onChange={(e) => setContact(e.target.value)}>
          <option value="">{!customer ? t('chooseFirst', { label: customerLabel.toLowerCase() }) : t('mainContact')}</option>
          {(contacts.data ?? []).map((c) => <option key={c.id} value={c.id}>{c.name}{c.email ? ` · ${c.email}` : ` · ${t('noEmail')}`}</option>)}
        </select></label>
        <label className="field">{t('service')}<select className="select" value={service} disabled={!customer || services.loading} onChange={(e) => setService(e.target.value)}>
          <option value="">{customer && services.data && !services.data.length ? t('noServices') : t('noneInParticular')}</option>
          {(services.data ?? []).map((s) => <option key={s.id} value={s.id}>{s.code} · {s.label}</option>)}
        </select></label>
        {chosen?.status === 'suspended' ? <div className="full"><Note kind="warn">{t('suspended')}</Note></div> : null}
        <label className="field">{t('channel')}<select className="select" value={channel} onChange={(e) => setChannel(e.target.value as TicketChannel)}>{CHANNELS.map((v) => <option key={v} value={v}>{t(`channel_${v}`)}</option>)}</select></label>
        <label className="field">{t('type')}<select className="select" value={type} onChange={(e) => setType(e.target.value as TicketType)}>{TYPES.map((v) => <option key={v} value={v}>{t(`type_${v}`)}</option>)}</select></label>
        <label className="field">{t('priority')}<select className="select" value={priority} onChange={(e) => setPriority(e.target.value as TicketPriority)}>{PRIORITIES.map((v) => <option key={v} value={v}>{t(`priority_${v}`)}</option>)}</select></label>
        {(staff.data ?? []).length ? <label className="field">{t('assignTo')}<select className="select" value={assignee} onChange={(e) => setAssignee(e.target.value)}><option value="">{t('autoAssign')}</option>{(staff.data ?? []).map((u) => <option key={u.id} value={u.id}>{u.name}</option>)}</select></label> : null}
        <label className="field full">{t('subject')}<input className="input" required maxLength={500} value={subject} onChange={(e) => setSubject(e.target.value)} /></label>
        <label className="field full">{t('description')}<textarea className="input" rows={5} maxLength={20000} value={description} onChange={(e) => setDescription(e.target.value)} placeholder={t('descriptionPh')} /></label>
        {canFiles ? <div className="field full">
          <span>{t('attachments')}</span>
          <input ref={fileInput} type="file" multiple accept="image/jpeg,image/png,image/webp,application/pdf" style={{ display: 'none' }} onChange={(e) => { addFiles(e.target.files); e.target.value = ''; }} />
          <div style={{ display: 'flex', gap: 8, flexWrap: 'wrap', alignItems: 'center' }}>
            <button className="btn sm" type="button" onClick={() => fileInput.current?.click()}><Icon name="upload" size="sm" /> {t('addFiles')}</button>
            {files.length ? files.map((f, i) => <span key={`${f.name}-${i}`} className="chip">{f.name} <button type="button" className="btn sm ghost" aria-label={t('removeItem', { name: f.name })} onClick={() => setFiles((cur) => cur.filter((_, j) => j !== i))}><Icon name="x" size="sm" /></button></span>) : <span className="sub">{t('filesHint')}</span>}
          </div>
        </div> : null}
      </div>
      {error ? <p className="err" role="alert" style={{ margin: '10px 0 0' }}>{error}</p> : null}
      <div style={{ display: 'flex', gap: 8, flexWrap: 'wrap', marginTop: 14 }}>
        <button className="btn primary" type="submit" value="ticket" disabled={busy}>{busy ? t('creating') : t('create')}</button>
        {can('work.task.create') ? <button className="btn" type="submit" value="task" disabled={busy}>{t('createAsTask')}</button> : null}
        <button className="btn" type="button" disabled={busy} onClick={onCancel}>{t('cancel')}</button>
      </div>
    </form>
  );
}
