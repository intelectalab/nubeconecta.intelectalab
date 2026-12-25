/** Alta rápida de ticket (P-HLP-02): cliente, contacto, servicio, canal, tipo, prioridad, asunto, descripción y adjuntos. */
import { useRef, useState, type FormEvent } from 'react';
import { isProblem, type TicketChannel, type TicketPriority, type TicketType } from '@hub/api';
import { useApp } from '../../../app/context';
import { hub } from '../../../auth/client';
import { Icon } from '../../../components/Icon';
import { Note } from '../../../components/ui';
import { CustomerSearch } from '../clientes/CustomerSearch';
import { errorText, useCan, useLoad } from '../clientes/shared';
import { supportApi } from './api';

const TYPES: [TicketType, string][] = [['incident', 'Incidente'], ['request', 'Solicitud'], ['question', 'Consulta'], ['billing', 'Facturación'], ['complaint', 'Reclamo'], ['security', 'Seguridad']];
const CHANNELS: [TicketChannel, string][] = [['phone', 'Teléfono'], ['whatsapp', 'WhatsApp'], ['email', 'Correo'], ['portal', 'Portal'], ['web_form', 'Formulario web'], ['internal', 'Interno']];
const PRIORITIES: [TicketPriority, string][] = [['critical', 'Crítica'], ['high', 'Alta'], ['medium', 'Media'], ['low', 'Baja']];
const MAX_FILE = 10 * 1024 * 1024;

export default function NewTicketForm({ customerLabel, onCancel, onCreated }: { customerLabel: string; onCancel: () => void; onCreated: (id: string) => void }) {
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
    if (big) toast('Archivo demasiado grande', `${big.name} supera los 10 MB.`, 'warn');
    setFiles((cur) => [...cur, ...next.filter((f) => f.size <= MAX_FILE)]);
  };

  const submit = async (e: FormEvent) => {
    e.preventDefault();
    const withTask = ((e.nativeEvent as SubmitEvent).submitter as HTMLButtonElement | null)?.value === 'task';
    if (!customer && channel !== 'internal') { setError(`Elija el ${customerLabel.toLowerCase()}. Solo un ticket interno puede quedar sin él.`); return; }
    setError(''); setBusy(true);
    let id = '';
    try {
      const ticket = await supportApi.tickets.create({ customer_id: customer || null, contact_id: contact || null, service_id: service || null, channel, type, priority, assignee_id: assignee || undefined, subject: subject.trim(), description: description.trim() || undefined });
      id = ticket.id;
      toast('Ticket creado', ticket.number);
    } catch (err) {
      const text = errorText(err);
      setError(text); toast(isProblem(err) && err.status === 422 ? 'Revise los campos' : 'No se pudo crear el ticket', text, 'err'); setBusy(false);
      return;
    }
    // El ticket ya existe: lo que falle después se avisa, pero no se vuelve a crear.
    for (const file of files) {
      try { await hub.files.upload(file, { attachable_type: 'ticket', attachable_id: id }); }
      catch (err) { toast('No se pudo subir un adjunto', `${file.name}: ${errorText(err)}`, 'err'); }
    }
    if (withTask) {
      try { const task = await supportApi.createTaskFromTicket(id); toast('Tarea creada', task.number); }
      catch (err) { toast('No se pudo crear la tarea', errorText(err), 'err'); }
    }
    onCreated(id);
  };

  return (
    <form className="card card-b" onSubmit={(e) => void submit(e)} style={{ marginBottom: 16, paddingTop: 16 }}>
      <div className="form-grid">
        <CustomerSearch value={customer} label={customerLabel} onChange={(v) => { setCustomer(v ?? ''); setContact(''); setService(''); }} />
        <label className="field">Contacto<select className="select" value={contact} disabled={!customer || contacts.loading} onChange={(e) => setContact(e.target.value)}>
          <option value="">{!customer ? `Elija primero el ${customerLabel.toLowerCase()}` : 'Contacto principal'}</option>
          {(contacts.data ?? []).map((c) => <option key={c.id} value={c.id}>{c.name}{c.email ? ` · ${c.email}` : ' · sin correo'}</option>)}
        </select></label>
        <label className="field">Servicio afectado<select className="select" value={service} disabled={!customer || services.loading} onChange={(e) => setService(e.target.value)}>
          <option value="">{customer && services.data && !services.data.length ? 'No tiene servicios' : 'Ninguno en particular'}</option>
          {(services.data ?? []).map((s) => <option key={s.id} value={s.id}>{s.code} · {s.label}</option>)}
        </select></label>
        {chosen?.status === 'suspended' ? <div className="full"><Note kind="warn">Este servicio está suspendido. Revise si tiene pagos pendientes antes de atender el pedido.</Note></div> : null}
        <label className="field">Canal<select className="select" value={channel} onChange={(e) => setChannel(e.target.value as TicketChannel)}>{CHANNELS.map(([v, l]) => <option key={v} value={v}>{l}</option>)}</select></label>
        <label className="field">Tipo<select className="select" value={type} onChange={(e) => setType(e.target.value as TicketType)}>{TYPES.map(([v, l]) => <option key={v} value={v}>{l}</option>)}</select></label>
        <label className="field">Prioridad<select className="select" value={priority} onChange={(e) => setPriority(e.target.value as TicketPriority)}>{PRIORITIES.map(([v, l]) => <option key={v} value={v}>{l}</option>)}</select></label>
        {(staff.data ?? []).length ? <label className="field">Asignar a<select className="select" value={assignee} onChange={(e) => setAssignee(e.target.value)}><option value="">Automático por departamento</option>{(staff.data ?? []).map((u) => <option key={u.id} value={u.id}>{u.name}</option>)}</select></label> : null}
        <label className="field full">Asunto<input className="input" required maxLength={500} value={subject} onChange={(e) => setSubject(e.target.value)} /></label>
        <label className="field full">Descripción<textarea className="input" rows={5} maxLength={20000} value={description} onChange={(e) => setDescription(e.target.value)} placeholder="Qué pasa, desde cuándo y qué necesita" /></label>
        {canFiles ? <div className="field full">
          <span>Adjuntos</span>
          <input ref={fileInput} type="file" multiple accept="image/jpeg,image/png,image/webp,application/pdf" style={{ display: 'none' }} onChange={(e) => { addFiles(e.target.files); e.target.value = ''; }} />
          <div style={{ display: 'flex', gap: 8, flexWrap: 'wrap', alignItems: 'center' }}>
            <button className="btn sm" type="button" onClick={() => fileInput.current?.click()}><Icon name="upload" size="sm" /> Agregar archivos</button>
            {files.length ? files.map((f, i) => <span key={`${f.name}-${i}`} className="chip">{f.name} <button type="button" className="btn sm ghost" aria-label={`Quitar ${f.name}`} onClick={() => setFiles((cur) => cur.filter((_, j) => j !== i))}><Icon name="x" size="sm" /></button></span>) : <span className="sub">Imágenes (JPG, PNG, WEBP) y PDF, hasta 10 MB.</span>}
          </div>
        </div> : null}
      </div>
      {error ? <p className="err" role="alert" style={{ margin: '10px 0 0' }}>{error}</p> : null}
      <div style={{ display: 'flex', gap: 8, flexWrap: 'wrap', marginTop: 14 }}>
        <button className="btn primary" type="submit" value="ticket" disabled={busy}>{busy ? 'Creando…' : 'Crear ticket'}</button>
        {can('work.task.create') ? <button className="btn" type="submit" value="task" disabled={busy}>Crear y convertir en tarea</button> : null}
        <button className="btn" type="button" disabled={busy} onClick={onCancel}>Cancelar</button>
      </div>
    </form>
  );
}
