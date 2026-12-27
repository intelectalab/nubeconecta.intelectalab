/**
 * Vista «mi-soporte» (#mi-soporte) — P-TEN-06: Soporte de NubeConecta en el panel
 * del propio inquilino. El staff del proveedor abre, ve y responde tickets con
 * NubeConecta sin otro inicio de sesión. El backend resuelve la cuenta por la
 * organización de la sesión (sin fuga entre inquilinos) y solo expone los mensajes
 * públicos, nunca las notas internas del operador. Si la organización no es un
 * inquilino (p. ej. la operadora), la API responde 404 y la vista lo explica.
 */
import { Trans, useTranslation } from 'react-i18next';
import i18n from '../../i18n';
import { useState } from 'react';
import { type TenantSupportTicket, type TenantTicketAttachment, type TenantTicketInput, type TenantTicketPriority, type TenantTicketType } from '@hub/api';
import { useApp } from '../../app/context';
import type { ViewProps } from '../../app/routes';
import { DataTable, type Column } from '../../components/DataTable';
import { Chip, EmptyState, Note, PageHead, Skeleton } from '../../components/ui';
import { errorText, fDate, fDateTime, useCan, useLoad } from './clientes/shared';
import { hub } from '../../auth/client';

const NS = 'mi-soporte-view';
i18n.addResourceBundle('es', NS, {
  type_incident: 'Incidente',
  type_request: 'Solicitud',
  type_question: 'Consulta',
  type_billing: 'Facturación',
  prio_critical: 'Crítica',
  prio_high: 'Alta',
  prio_medium: 'Media',
  prio_low: 'Baja',
  status_open: 'Abierto',
  status_new: 'Nuevo',
  status_in_progress: 'En curso',
  status_waiting_support: 'En NubeConecta',
  status_waiting_customer: 'Esperando tu respuesta',
  status_pending: 'Pendiente',
  status_resolved: 'Resuelto',
  status_closed: 'Cerrado',
  status_reopened: 'Reabierto',
  title: 'Soporte NubeConecta',
  sub: 'Pide ayuda a NubeConecta sin salir de tu panel. Abre un ticket y sigue la conversación con el equipo de soporte.',
  notTenant: 'Soporte no disponible aquí',
  notTenantText: 'Esta organización no es un inquilino de la plataforma, así que no tiene soporte de NubeConecta que mostrar.',
  loadError: 'No se pudo cargar:',
  retry: 'Reintentar',
  colNumber: 'Número',
  colSubject: 'Asunto',
  colType: 'Tipo',
  colPriority: 'Prioridad',
  colStatus: 'Estado',
  colFirstDue: 'Vence 1.ª respuesta',
  colResolutionDue: 'Vence solución',
  colUpdated: 'Última actualización',
  planNote: 'Los cambios de plan se hacen en <b>Mi suscripción</b>, no por ticket.',
  prioritySupport: 'Soporte prioritario',
  cancel: 'Cancelar',
  openTicket: 'Abrir ticket',
  empty: 'Todavía no abriste tickets con NubeConecta',
  emptyText: 'Usa “Abrir ticket” para pedir ayuda al equipo de soporte.',
  ticketOpened: 'Ticket abierto',
  createdWithFailures: 'Se creó {{number}}, pero {{n}} adjunto(s) no se pudieron subir.',
  created: 'Se creó {{number}}. El equipo de soporte fue avisado.',
  openFailed: 'No se pudo abrir el ticket',
  accountCancelled: 'Tu cuenta está cancelada: solo puedes responder tickets ya abiertos.',
  newTicket: 'Nuevo ticket con NubeConecta',
  subjectLabel: 'Asunto*',
  subjectPh: 'Resume tu solicitud en una línea',
  description: 'Descripción',
  descriptionPh: 'Cuéntanos con detalle qué necesitas o qué está fallando.',
  attachmentsOptional: 'Adjuntos (opcional)',
  attachmentsHint: 'Imágenes (JPG, PNG, WEBP) o PDF, hasta 10 MB cada uno.',
  opening: 'Abriendo…',
  ticket: 'Ticket',
  back: '← Volver a tickets',
  conversation: 'Conversación',
  noMessages: 'Sin mensajes todavía',
  you: 'Tú',
  detail: 'Detalle',
  support: 'Soporte',
  priority: 'Prioritario',
  opened: 'Abierto',
  resolved: 'Resuelto',
  closed: 'Cerrado',
  unavailable: 'No disponible',
  noLink: 'No se pudo generar el enlace de descarga.',
  attachmentFailed: 'No se pudo abrir el adjunto',
  someFailed: 'Algunos adjuntos fallaron',
  uploaded: 'Adjuntos subidos',
  filesFailed: '{{n}} archivo(s) no se pudieron subir.',
  addedToTicket: 'Se agregaron al ticket.',
  attachments: 'Adjuntos',
  noAttachments: 'Sin adjuntos.',
  uploading: 'Subiendo…',
  attachFile: 'Adjuntar archivo',
  ticketClosed: 'Este ticket está cerrado. Abre uno nuevo si necesitas más ayuda.',
  sendFailed: 'No se pudo enviar',
  noReplies: 'El ticket ya no admite respuestas.',
  reply: 'Responder',
  replyPh: 'Escribe tu respuesta para el equipo de NubeConecta.',
  sending: 'Enviando…',
});
i18n.addResourceBundle('en', NS, {
  type_incident: 'Incident',
  type_request: 'Request',
  type_question: 'Question',
  type_billing: 'Billing',
  prio_critical: 'Critical',
  prio_high: 'High',
  prio_medium: 'Medium',
  prio_low: 'Low',
  status_open: 'Open',
  status_new: 'New',
  status_in_progress: 'In progress',
  status_waiting_support: 'With NubeConecta',
  status_waiting_customer: 'Waiting for your reply',
  status_pending: 'Pending',
  status_resolved: 'Resolved',
  status_closed: 'Closed',
  status_reopened: 'Reopened',
  title: 'NubeConecta support',
  sub: 'Ask NubeConecta for help without leaving your panel. Open a ticket and follow the conversation with the support team.',
  notTenant: 'Support not available here',
  notTenantText: 'This organization is not a tenant of the platform, so there is no NubeConecta support to show.',
  loadError: 'Could not load:',
  retry: 'Retry',
  colNumber: 'Number',
  colSubject: 'Subject',
  colType: 'Type',
  colPriority: 'Priority',
  colStatus: 'Status',
  colFirstDue: '1st response due',
  colResolutionDue: 'Resolution due',
  colUpdated: 'Last update',
  planNote: 'Plan changes are made in <b>My subscription</b>, not by ticket.',
  prioritySupport: 'Priority support',
  cancel: 'Cancel',
  openTicket: 'Open ticket',
  empty: 'You have not opened any tickets with NubeConecta yet',
  emptyText: 'Use “Open ticket” to ask the support team for help.',
  ticketOpened: 'Ticket opened',
  createdWithFailures: '{{number}} was created, but {{n}} attachment(s) could not be uploaded.',
  created: '{{number}} was created. The support team has been notified.',
  openFailed: 'Could not open the ticket',
  accountCancelled: 'Your account is cancelled: you can only reply to tickets that are already open.',
  newTicket: 'New ticket with NubeConecta',
  subjectLabel: 'Subject*',
  subjectPh: 'Summarize your request in one line',
  description: 'Description',
  descriptionPh: 'Tell us in detail what you need or what is failing.',
  attachmentsOptional: 'Attachments (optional)',
  attachmentsHint: 'Images (JPG, PNG, WEBP) or PDF, up to 10 MB each.',
  opening: 'Opening…',
  ticket: 'Ticket',
  back: '← Back to tickets',
  conversation: 'Conversation',
  noMessages: 'No messages yet',
  you: 'You',
  detail: 'Details',
  support: 'Support',
  priority: 'Priority',
  opened: 'Opened',
  resolved: 'Resolved',
  closed: 'Closed',
  unavailable: 'Not available',
  noLink: 'The download link could not be generated.',
  attachmentFailed: 'Could not open the attachment',
  someFailed: 'Some attachments failed',
  uploaded: 'Attachments uploaded',
  filesFailed: '{{n}} file(s) could not be uploaded.',
  addedToTicket: 'They were added to the ticket.',
  attachments: 'Attachments',
  noAttachments: 'No attachments.',
  uploading: 'Uploading…',
  attachFile: 'Attach file',
  ticketClosed: 'This ticket is closed. Open a new one if you need more help.',
  sendFailed: 'Could not send',
  noReplies: 'The ticket no longer accepts replies.',
  reply: 'Reply',
  replyPh: 'Write your reply to the NubeConecta team.',
  sending: 'Sending…',
});

const tenancy = hub.tenancy;

const PRIO_CHIP: Record<TenantTicketPriority, 'ok' | 'info' | 'warn' | 'danger' | ''> = { critical: 'danger', high: 'warn', medium: 'info', low: '' };
const STATUS_CHIP: Record<string, 'ok' | 'info' | 'warn' | 'danger' | ''> = {
  open: 'info', new: 'info', in_progress: 'info', waiting_support: 'info', waiting_customer: 'warn', pending: 'warn', resolved: 'ok', closed: '', reopened: 'warn',
};

export default function MiSoporteView(_props: ViewProps) {
  const { t: tr } = useTranslation(NS);
  const [selected, setSelected] = useState<string | null>(null);
  const list = useLoad(() => tenancy.listMyTickets({ size: 100, sort: '-created_at' }), []);
  // Estado de la cuenta: con la cuenta cancelada se oculta "Abrir ticket" (P-TEN-06).
  const sub = useLoad(() => tenancy.getMySubscription().catch(() => null), []);
  const notTenant = list.error && (list.error as { status?: number }).status === 404;
  const cancelled = sub.data?.status === 'cancelled';
  const prioritySupport = sub.data?.plan?.priority_support ?? false;

  if (selected) return <TicketDetail id={selected} prioritySupport={prioritySupport} back={() => { setSelected(null); void list.reload(); }} />;

  return (
    <>
      <PageHead title={tr('title')} sub={tr('sub')} />
      {notTenant
        ? <div className="card"><div className="card-b"><EmptyState title={tr('notTenant')} text={tr('notTenantText')} icon="building" /></div></div>
        : list.error
          ? <div className="card"><div className="card-b"><Note kind="warn">{tr('loadError')} {errorText(list.error)} <button className="btn sm" onClick={list.reload}>{tr('retry')}</button></Note></div></div>
          : list.loading && !list.data
            ? <div className="card"><div className="card-b"><Skeleton rows={6} /></div></div>
            : <Loaded tickets={list.data?.data ?? []} cancelled={cancelled} prioritySupport={prioritySupport} reload={list.reload} onOpen={setSelected} />}
    </>
  );
}

function Loaded({ tickets, cancelled, prioritySupport, reload, onOpen }: { tickets: TenantSupportTicket[]; cancelled: boolean; prioritySupport: boolean; reload: () => void; onOpen: (id: string) => void }) {
  const { t: tr } = useTranslation(NS);
  const can = useCan();
  const canCreate = can('tenancy.tenant_support_ticket.create');
  const [creating, setCreating] = useState(false);

  const columns: Column<TenantSupportTicket>[] = [
    { key: 'number', header: tr('colNumber'), render: (t) => <span className="mono">{t.number}</span>, sort: (t) => t.number },
    { key: 'subject', header: tr('colSubject'), className: 'strong', render: (t) => <button type="button" className="rowlink" onClick={() => onOpen(t.id)}>{t.subject}</button>, sort: (t) => t.subject, minWidth: 220 },
    { key: 'type', header: tr('colType'), render: (t) => tr(`type_${t.type}`, { defaultValue: t.type }) },
    { key: 'priority', header: tr('colPriority'), render: (t) => <Chip kind={PRIO_CHIP[t.priority]}>{tr(`prio_${t.priority}`, { defaultValue: t.priority })}</Chip>, sort: (t) => t.priority },
    { key: 'status', header: tr('colStatus'), render: (t) => <Chip kind={STATUS_CHIP[t.status] ?? ''}>{tr(`status_${t.status}`, { defaultValue: t.status })}</Chip>, sort: (t) => t.status },
    { key: 'fr', header: tr('colFirstDue'), render: (t) => <span className="num">{fDateTime(t.first_response_due_at)}</span>, sort: (t) => t.first_response_due_at ?? '' },
    { key: 'res', header: tr('colResolutionDue'), render: (t) => <span className="num">{fDateTime(t.resolution_due_at)}</span>, sort: (t) => t.resolution_due_at ?? '' },
    { key: 'upd', header: tr('colUpdated'), render: (t) => <span className="num">{fDate(t.updated_at)}</span>, sort: (t) => t.updated_at },
  ];

  return (
    <div style={{ display: 'grid', gap: 16 }}>
      <div style={{ display: 'flex', justifyContent: 'space-between', alignItems: 'center', gap: 12, flexWrap: 'wrap' }}>
        <div style={{ display: 'flex', gap: 8, alignItems: 'center', flexWrap: 'wrap' }}>
          <Note kind="warn"><Trans t={tr} i18nKey="planNote" components={{ b: <strong /> }} /></Note>
          {prioritySupport ? <Chip kind="ok">{tr('prioritySupport')}</Chip> : null}
        </div>
        {canCreate && !cancelled ? <button type="button" className="btn primary" onClick={() => setCreating((v) => !v)}>{creating ? tr('cancel') : tr('openTicket')}</button> : null}
      </div>

      {creating && canCreate && !cancelled ? <NewTicket onCreated={(id) => { setCreating(false); reload(); onOpen(id); }} /> : null}

      <div className="card">
        <div className="card-b">
          {tickets.length === 0
            ? <EmptyState title={tr('empty')} text={canCreate && !cancelled ? tr('emptyText') : undefined} icon="msg" />
            : <DataTable columns={columns} rows={tickets} rowKey={(t) => t.id} defaultSort={{ key: 'upd', dir: -1 }} />}
        </div>
      </div>
    </div>
  );
}

function NewTicket({ onCreated }: { onCreated: (id: string) => void }) {
  const { t: tr } = useTranslation(NS);
  const { toast } = useApp();
  const [input, setInput] = useState<TenantTicketInput>({ subject: '', type: 'incident', priority: 'medium', body: '' });
  const [files, setFiles] = useState<File[]>([]);
  const [busy, setBusy] = useState(false);
  const set = <K extends keyof TenantTicketInput>(k: K, v: TenantTicketInput[K]) => setInput((p) => ({ ...p, [k]: v }));

  const submit = async (e: React.FormEvent) => {
    e.preventDefault();
    if (!input.subject.trim()) return;
    setBusy(true);
    try {
      const ticket = await tenancy.openMyTicket({ subject: input.subject.trim(), type: input.type, priority: input.priority, body: input.body?.trim() || undefined });
      let failed = 0;
      for (const f of files) {
        try { await tenancy.uploadMyTicketAttachment(ticket.id, f); } catch { failed += 1; }
      }
      toast(tr('ticketOpened'), failed > 0 ? tr('createdWithFailures', { number: ticket.number, n: failed }) : tr('created', { number: ticket.number }), failed > 0 ? 'warn' : 'ok');
      onCreated(ticket.id);
    } catch (err) {
      const status = (err as { status?: number }).status;
      toast(tr('openFailed'), status === 423 ? tr('accountCancelled') : errorText(err), 'err');
    } finally {
      setBusy(false);
    }
  };

  return (
    <form className="card" onSubmit={(e) => void submit(e)}>
      <div className="card-h"><strong>{tr('newTicket')}</strong></div>
      <div className="card-b" style={{ display: 'grid', gap: 12 }}>
        <label className="field full">{tr('subjectLabel')}<input className="input" required maxLength={500} value={input.subject} disabled={busy} onChange={(e) => set('subject', e.target.value)} placeholder={tr('subjectPh')} /></label>
        <div style={{ display: 'grid', gridTemplateColumns: 'repeat(auto-fit,minmax(200px,1fr))', gap: 12 }}>
          <label className="field">{tr('colType')}
            <select className="input" value={input.type} disabled={busy} onChange={(e) => set('type', e.target.value as TenantTicketType)}>
              <option value="incident">{tr('type_incident')}</option>
              <option value="request">{tr('type_request')}</option>
              <option value="question">{tr('type_question')}</option>
              <option value="billing">{tr('type_billing')}</option>
            </select>
          </label>
          <label className="field">{tr('colPriority')}
            <select className="input" value={input.priority} disabled={busy} onChange={(e) => set('priority', e.target.value as TenantTicketPriority)}>
              <option value="low">{tr('prio_low')}</option>
              <option value="medium">{tr('prio_medium')}</option>
              <option value="high">{tr('prio_high')}</option>
              <option value="critical">{tr('prio_critical')}</option>
            </select>
          </label>
        </div>
        <label className="field full">{tr('description')}<textarea className="input" rows={5} value={input.body ?? ''} disabled={busy} onChange={(e) => set('body', e.target.value)} placeholder={tr('descriptionPh')} /></label>
        <label className="field full">{tr('attachmentsOptional')}
          <input type="file" className="input" multiple disabled={busy} accept="image/jpeg,image/png,image/webp,application/pdf" onChange={(e) => setFiles(Array.from(e.target.files ?? []))} />
          <small className="sub">{tr('attachmentsHint')}</small>
        </label>
      </div>
      <div className="card-f" style={{ display: 'flex', justifyContent: 'flex-end' }}>
        <button type="submit" className="btn primary" disabled={busy || !input.subject.trim()}>{busy ? tr('opening') : tr('openTicket')}</button>
      </div>
    </form>
  );
}

function TicketDetail({ id, prioritySupport, back }: { id: string; prioritySupport: boolean; back: () => void }) {
  const { t: tr } = useTranslation(NS);
  const can = useCan();
  const canReply = can('tenancy.tenant_support_ticket.create');
  const res = useLoad(() => tenancy.getMyTicket(id), [id]);
  const t = res.data;
  const closed = t ? t.status === 'closed' : false;

  return (
    <div style={{ display: 'grid', gap: 16 }}>
      <PageHead
        title={t ? t.subject : tr('ticket')}
        sub={t ? `${t.number} · ${tr(`type_${t.type}`, { defaultValue: t.type })}` : undefined}
        actions={<button type="button" className="btn ghost" onClick={back}>{tr('back')}</button>}
      />
      {res.error
        ? <div className="card"><div className="card-b"><Note kind="warn">{tr('loadError')} {errorText(res.error)} <button className="btn sm" onClick={res.reload}>{tr('retry')}</button></Note></div></div>
        : !t
          ? <div className="card"><div className="card-b"><Skeleton rows={6} /></div></div>
          : (
            <div className="detail" style={{ display: 'grid', gridTemplateColumns: 'minmax(0,1fr) 300px', gap: 16, alignItems: 'start' }}>
              <div style={{ display: 'grid', gap: 16 }}>
                <div className="card">
                  <div className="card-h"><strong>{tr('conversation')}</strong></div>
                  <div className="card-b" style={{ display: 'grid', gap: 12 }}>
                    {(t.messages ?? []).length === 0
                      ? <EmptyState title={tr('noMessages')} icon="msg" />
                      : (t.messages ?? []).map((m) => {
                        const mine = m.author_type === 'customer';
                        return (
                          <div key={m.id} style={{ justifySelf: mine ? 'end' : 'start', maxWidth: '85%', background: mine ? 'var(--brand-soft)' : 'var(--surface-2)', border: '1px solid var(--border)', borderRadius: 10, padding: '10px 12px' }}>
                            <div style={{ display: 'flex', justifyContent: 'space-between', gap: 12, marginBottom: 4 }}>
                              <strong style={{ fontSize: 13 }}>{mine ? (m.author_name ?? tr('you')) : (m.author_name ?? 'NubeConecta')}</strong>
                              <small className="sub">{fDateTime(m.created_at)}</small>
                            </div>
                            <div style={{ whiteSpace: 'pre-wrap' }}>{m.body}</div>
                          </div>
                        );
                      })}
                  </div>
                </div>
                {canReply ? <Reply id={t.id} closed={closed} onReplied={res.reload} /> : null}
              </div>

              <div className="card">
                <div className="card-h"><strong>{tr('detail')}</strong></div>
                <div className="card-b" style={{ display: 'grid', gap: 10 }}>
                  <Row label={tr('colStatus')}><Chip kind={STATUS_CHIP[t.status] ?? ''}>{tr(`status_${t.status}`, { defaultValue: t.status })}</Chip></Row>
                  <Row label={tr('colPriority')}><Chip kind={PRIO_CHIP[t.priority]}>{tr(`prio_${t.priority}`, { defaultValue: t.priority })}</Chip></Row>
                  <Row label={tr('colType')}>{tr(`type_${t.type}`, { defaultValue: t.type })}</Row>
                  <Row label={tr('colFirstDue')}><span className="num">{fDateTime(t.first_response_due_at)}</span></Row>
                  <Row label={tr('colResolutionDue')}><span className="num">{fDateTime(t.resolution_due_at)}</span></Row>
                  {prioritySupport ? <Row label={tr('support')}><Chip kind="ok">{tr('priority')}</Chip></Row> : null}
                  <Row label={tr('opened')}><span className="num">{fDateTime(t.created_at)}</span></Row>
                  {t.resolved_at ? <Row label={tr('resolved')}><span className="num">{fDateTime(t.resolved_at)}</span></Row> : null}
                  {t.closed_at ? <Row label={tr('closed')}><span className="num">{fDateTime(t.closed_at)}</span></Row> : null}
                </div>
                <Attachments id={t.id} attachments={t.attachments ?? []} canUpload={canReply && !closed} onChanged={res.reload} />
              </div>
            </div>
          )}
    </div>
  );
}

function fmtBytes(n: number): string {
  if (n < 1024) return `${n} B`;
  if (n < 1024 * 1024) return `${Math.round(n / 1024)} KB`;
  return `${(n / (1024 * 1024)).toFixed(1)} MB`;
}

function Attachments({ id, attachments, canUpload, onChanged }: { id: string; attachments: TenantTicketAttachment[]; canUpload: boolean; onChanged: () => void }) {
  const { t: tr } = useTranslation(NS);
  const { toast } = useApp();
  const [busy, setBusy] = useState(false);

  const open = async (fileId: string) => {
    try {
      const a = await tenancy.getMyTicketAttachment(id, fileId);
      if (a.temporary_url) window.open(a.temporary_url, '_blank', 'noopener,noreferrer');
      else toast(tr('unavailable'), tr('noLink'), 'err');
    } catch (err) {
      toast(tr('attachmentFailed'), errorText(err), 'err');
    }
  };

  const upload = async (list: FileList | null) => {
    const picked = Array.from(list ?? []);
    if (picked.length === 0) return;
    setBusy(true);
    let failed = 0;
    for (const f of picked) {
      try { await tenancy.uploadMyTicketAttachment(id, f); } catch { failed += 1; }
    }
    setBusy(false);
    toast(failed > 0 ? tr('someFailed') : tr('uploaded'), failed > 0 ? tr('filesFailed', { n: failed }) : tr('addedToTicket'), failed > 0 ? 'warn' : 'ok');
    onChanged();
  };

  return (
    <div className="card">
      <div className="card-h"><strong>{tr('attachments')}</strong></div>
      <div className="card-b" style={{ display: 'grid', gap: 10 }}>
        {attachments.length === 0
          ? <small className="sub">{tr('noAttachments')}</small>
          : <ul style={{ listStyle: 'none', margin: 0, padding: 0, display: 'grid', gap: 6 }}>
            {attachments.map((a) => (
              <li key={a.id} style={{ display: 'flex', justifyContent: 'space-between', gap: 8, alignItems: 'center' }}>
                <button type="button" className="rowlink" onClick={() => void open(a.id)} style={{ textAlign: 'left', wordBreak: 'break-word' }}>{a.original_name}</button>
                <small className="sub num">{fmtBytes(a.size_bytes)}</small>
              </li>
            ))}
          </ul>}
        {canUpload
          ? <label className="btn ghost sm" style={{ justifySelf: 'start', cursor: busy ? 'default' : 'pointer' }}>
            {busy ? tr('uploading') : tr('attachFile')}
            <input type="file" multiple hidden disabled={busy} accept="image/jpeg,image/png,image/webp,application/pdf" onChange={(e) => { void upload(e.target.files); e.target.value = ''; }} />
          </label>
          : null}
      </div>
    </div>
  );
}

function Row({ label, children }: { label: string; children: React.ReactNode }) {
  return <div style={{ display: 'flex', justifyContent: 'space-between', gap: 12, alignItems: 'center' }}><small className="sub">{label}</small><span>{children}</span></div>;
}

function Reply({ id, closed, onReplied }: { id: string; closed: boolean; onReplied: () => void }) {
  const { t: tr } = useTranslation(NS);
  const { toast } = useApp();
  const [body, setBody] = useState('');
  const [busy, setBusy] = useState(false);

  if (closed) return <Note kind="warn">{tr('ticketClosed')}</Note>;

  const send = async (e: React.FormEvent) => {
    e.preventDefault();
    if (!body.trim()) return;
    setBusy(true);
    try {
      await tenancy.replyMyTicket(id, body.trim());
      setBody('');
      onReplied();
    } catch (err) {
      const status = (err as { status?: number }).status;
      toast(tr('sendFailed'), status === 409 ? tr('noReplies') : errorText(err), 'err');
    } finally {
      setBusy(false);
    }
  };

  return (
    <form className="card" onSubmit={(e) => void send(e)}>
      <div className="card-b" style={{ display: 'grid', gap: 10 }}>
        <label className="field full">{tr('reply')}<textarea className="input" rows={3} value={body} disabled={busy} onChange={(e) => setBody(e.target.value)} placeholder={tr('replyPh')} /></label>
        <div style={{ display: 'flex', justifyContent: 'flex-end' }}>
          <button type="submit" className="btn primary" disabled={busy || !body.trim()}>{busy ? tr('sending') : tr('reply')}</button>
        </div>
      </div>
    </form>
  );
}
