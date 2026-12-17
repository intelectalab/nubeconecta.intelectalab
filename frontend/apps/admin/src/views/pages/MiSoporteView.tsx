/**
 * Vista «mi-soporte» (#mi-soporte) — P-TEN-06: Soporte de NubeConecta en el panel
 * del propio inquilino. El staff del proveedor abre, ve y responde tickets con
 * NubeConecta sin otro inicio de sesión. El backend resuelve la cuenta por la
 * organización de la sesión (sin fuga entre inquilinos) y solo expone los mensajes
 * públicos, nunca las notas internas del operador. Si la organización no es un
 * inquilino (p. ej. la operadora), la API responde 404 y la vista lo explica.
 */
import { useState } from 'react';
import { type TenantSupportTicket, type TenantTicketAttachment, type TenantTicketInput, type TenantTicketPriority, type TenantTicketType } from '@hub/api';
import { useApp } from '../../app/context';
import type { ViewProps } from '../../app/routes';
import { DataTable, type Column } from '../../components/DataTable';
import { Chip, EmptyState, Note, PageHead, Skeleton } from '../../components/ui';
import { errorText, fDate, fDateTime, useCan, useLoad } from './clientes/shared';
import { hub } from '../../auth/client';

const tenancy = hub.tenancy;

const TYPE_LABEL: Record<TenantTicketType, string> = { incident: 'Incidente', request: 'Solicitud', question: 'Consulta', billing: 'Facturación' };
const PRIO_LABEL: Record<TenantTicketPriority, string> = { critical: 'Crítica', high: 'Alta', medium: 'Media', low: 'Baja' };
const PRIO_CHIP: Record<TenantTicketPriority, 'ok' | 'info' | 'warn' | 'danger' | ''> = { critical: 'danger', high: 'warn', medium: 'info', low: '' };
const STATUS_CHIP: Record<string, 'ok' | 'info' | 'warn' | 'danger' | ''> = {
  open: 'info', new: 'info', in_progress: 'info', waiting_support: 'info', waiting_customer: 'warn', pending: 'warn', resolved: 'ok', closed: '', reopened: 'warn',
};
const STATUS_LABEL: Record<string, string> = {
  open: 'Abierto', new: 'Nuevo', in_progress: 'En curso', waiting_support: 'En NubeConecta', waiting_customer: 'Esperando tu respuesta', pending: 'Pendiente', resolved: 'Resuelto', closed: 'Cerrado', reopened: 'Reabierto',
};
const statusLabel = (s: string) => STATUS_LABEL[s] ?? s;

export default function MiSoporteView(_props: ViewProps) {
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
      <PageHead title="Soporte NubeConecta" sub="Pide ayuda a NubeConecta sin salir de tu panel. Abre un ticket y sigue la conversación con el equipo de soporte." />
      {notTenant
        ? <div className="card"><div className="card-b"><EmptyState title="Soporte no disponible aquí" text="Esta organización no es un inquilino de la plataforma, así que no tiene soporte de NubeConecta que mostrar." icon="building" /></div></div>
        : list.error
          ? <div className="card"><div className="card-b"><Note kind="warn">No se pudo cargar: {errorText(list.error)} <button className="btn sm" onClick={list.reload}>Reintentar</button></Note></div></div>
          : list.loading && !list.data
            ? <div className="card"><div className="card-b"><Skeleton rows={6} /></div></div>
            : <Loaded tickets={list.data?.data ?? []} cancelled={cancelled} prioritySupport={prioritySupport} reload={list.reload} onOpen={setSelected} />}
    </>
  );
}

function Loaded({ tickets, cancelled, prioritySupport, reload, onOpen }: { tickets: TenantSupportTicket[]; cancelled: boolean; prioritySupport: boolean; reload: () => void; onOpen: (id: string) => void }) {
  const can = useCan();
  const canCreate = can('tenancy.tenant_support_ticket.create');
  const [creating, setCreating] = useState(false);

  const columns: Column<TenantSupportTicket>[] = [
    { key: 'number', header: 'Número', render: (t) => <span className="mono">{t.number}</span>, sort: (t) => t.number },
    { key: 'subject', header: 'Asunto', className: 'strong', render: (t) => <button type="button" className="rowlink" onClick={() => onOpen(t.id)}>{t.subject}</button>, sort: (t) => t.subject, minWidth: 220 },
    { key: 'type', header: 'Tipo', render: (t) => TYPE_LABEL[t.type] ?? t.type },
    { key: 'priority', header: 'Prioridad', render: (t) => <Chip kind={PRIO_CHIP[t.priority]}>{PRIO_LABEL[t.priority] ?? t.priority}</Chip>, sort: (t) => t.priority },
    { key: 'status', header: 'Estado', render: (t) => <Chip kind={STATUS_CHIP[t.status] ?? ''}>{statusLabel(t.status)}</Chip>, sort: (t) => t.status },
    { key: 'fr', header: 'Vence 1.ª respuesta', render: (t) => <span className="num">{fDateTime(t.first_response_due_at)}</span>, sort: (t) => t.first_response_due_at ?? '' },
    { key: 'res', header: 'Vence solución', render: (t) => <span className="num">{fDateTime(t.resolution_due_at)}</span>, sort: (t) => t.resolution_due_at ?? '' },
    { key: 'upd', header: 'Última actualización', render: (t) => <span className="num">{fDate(t.updated_at)}</span>, sort: (t) => t.updated_at },
  ];

  return (
    <div style={{ display: 'grid', gap: 16 }}>
      <div style={{ display: 'flex', justifyContent: 'space-between', alignItems: 'center', gap: 12, flexWrap: 'wrap' }}>
        <div style={{ display: 'flex', gap: 8, alignItems: 'center', flexWrap: 'wrap' }}>
          <Note kind="warn">Los cambios de plan se hacen en <strong>Mi suscripción</strong>, no por ticket.</Note>
          {prioritySupport ? <Chip kind="ok">Soporte prioritario</Chip> : null}
        </div>
        {canCreate && !cancelled ? <button type="button" className="btn primary" onClick={() => setCreating((v) => !v)}>{creating ? 'Cancelar' : 'Abrir ticket'}</button> : null}
      </div>

      {creating && canCreate && !cancelled ? <NewTicket onCreated={(id) => { setCreating(false); reload(); onOpen(id); }} /> : null}

      <div className="card">
        <div className="card-b">
          {tickets.length === 0
            ? <EmptyState title="Todavía no abriste tickets con NubeConecta" text={canCreate && !cancelled ? 'Usa “Abrir ticket” para pedir ayuda al equipo de soporte.' : undefined} icon="msg" />
            : <DataTable columns={columns} rows={tickets} rowKey={(t) => t.id} defaultSort={{ key: 'upd', dir: -1 }} />}
        </div>
      </div>
    </div>
  );
}

function NewTicket({ onCreated }: { onCreated: (id: string) => void }) {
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
      toast('Ticket abierto', failed > 0 ? `Se creó ${ticket.number}, pero ${failed} adjunto(s) no se pudieron subir.` : `Se creó ${ticket.number}. El equipo de soporte fue avisado.`, failed > 0 ? 'warn' : 'ok');
      onCreated(ticket.id);
    } catch (err) {
      const status = (err as { status?: number }).status;
      toast('No se pudo abrir el ticket', status === 423 ? 'Tu cuenta está cancelada: solo puedes responder tickets ya abiertos.' : errorText(err), 'err');
    } finally {
      setBusy(false);
    }
  };

  return (
    <form className="card" onSubmit={(e) => void submit(e)}>
      <div className="card-h"><strong>Nuevo ticket con NubeConecta</strong></div>
      <div className="card-b" style={{ display: 'grid', gap: 12 }}>
        <label className="field full">Asunto*<input className="input" required maxLength={500} value={input.subject} disabled={busy} onChange={(e) => set('subject', e.target.value)} placeholder="Resume tu solicitud en una línea" /></label>
        <div style={{ display: 'grid', gridTemplateColumns: 'repeat(auto-fit,minmax(200px,1fr))', gap: 12 }}>
          <label className="field">Tipo
            <select className="input" value={input.type} disabled={busy} onChange={(e) => set('type', e.target.value as TenantTicketType)}>
              <option value="incident">Incidente</option>
              <option value="request">Solicitud</option>
              <option value="question">Consulta</option>
              <option value="billing">Facturación</option>
            </select>
          </label>
          <label className="field">Prioridad
            <select className="input" value={input.priority} disabled={busy} onChange={(e) => set('priority', e.target.value as TenantTicketPriority)}>
              <option value="low">Baja</option>
              <option value="medium">Media</option>
              <option value="high">Alta</option>
              <option value="critical">Crítica</option>
            </select>
          </label>
        </div>
        <label className="field full">Descripción<textarea className="input" rows={5} value={input.body ?? ''} disabled={busy} onChange={(e) => set('body', e.target.value)} placeholder="Cuéntanos con detalle qué necesitas o qué está fallando." /></label>
        <label className="field full">Adjuntos (opcional)
          <input type="file" className="input" multiple disabled={busy} accept="image/jpeg,image/png,image/webp,application/pdf" onChange={(e) => setFiles(Array.from(e.target.files ?? []))} />
          <small className="sub">Imágenes (JPG, PNG, WEBP) o PDF, hasta 10 MB cada uno.</small>
        </label>
      </div>
      <div className="card-f" style={{ display: 'flex', justifyContent: 'flex-end' }}>
        <button type="submit" className="btn primary" disabled={busy || !input.subject.trim()}>{busy ? 'Abriendo…' : 'Abrir ticket'}</button>
      </div>
    </form>
  );
}

function TicketDetail({ id, prioritySupport, back }: { id: string; prioritySupport: boolean; back: () => void }) {
  const can = useCan();
  const canReply = can('tenancy.tenant_support_ticket.create');
  const res = useLoad(() => tenancy.getMyTicket(id), [id]);
  const t = res.data;
  const closed = t ? t.status === 'closed' : false;

  return (
    <div style={{ display: 'grid', gap: 16 }}>
      <PageHead
        title={t ? t.subject : 'Ticket'}
        sub={t ? `${t.number} · ${TYPE_LABEL[t.type] ?? t.type}` : undefined}
        actions={<button type="button" className="btn ghost" onClick={back}>← Volver a tickets</button>}
      />
      {res.error
        ? <div className="card"><div className="card-b"><Note kind="warn">No se pudo cargar: {errorText(res.error)} <button className="btn sm" onClick={res.reload}>Reintentar</button></Note></div></div>
        : !t
          ? <div className="card"><div className="card-b"><Skeleton rows={6} /></div></div>
          : (
            <div className="detail" style={{ display: 'grid', gridTemplateColumns: 'minmax(0,1fr) 300px', gap: 16, alignItems: 'start' }}>
              <div style={{ display: 'grid', gap: 16 }}>
                <div className="card">
                  <div className="card-h"><strong>Conversación</strong></div>
                  <div className="card-b" style={{ display: 'grid', gap: 12 }}>
                    {(t.messages ?? []).length === 0
                      ? <EmptyState title="Sin mensajes todavía" icon="msg" />
                      : (t.messages ?? []).map((m) => {
                        const mine = m.author_type === 'customer';
                        return (
                          <div key={m.id} style={{ justifySelf: mine ? 'end' : 'start', maxWidth: '85%', background: mine ? 'var(--brand-soft)' : 'var(--surface-2)', border: '1px solid var(--border)', borderRadius: 10, padding: '10px 12px' }}>
                            <div style={{ display: 'flex', justifyContent: 'space-between', gap: 12, marginBottom: 4 }}>
                              <strong style={{ fontSize: 13 }}>{mine ? (m.author_name ?? 'Tú') : (m.author_name ?? 'NubeConecta')}</strong>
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
                <div className="card-h"><strong>Detalle</strong></div>
                <div className="card-b" style={{ display: 'grid', gap: 10 }}>
                  <Row label="Estado"><Chip kind={STATUS_CHIP[t.status] ?? ''}>{statusLabel(t.status)}</Chip></Row>
                  <Row label="Prioridad"><Chip kind={PRIO_CHIP[t.priority]}>{PRIO_LABEL[t.priority] ?? t.priority}</Chip></Row>
                  <Row label="Tipo">{TYPE_LABEL[t.type] ?? t.type}</Row>
                  <Row label="Vence 1.ª respuesta"><span className="num">{fDateTime(t.first_response_due_at)}</span></Row>
                  <Row label="Vence solución"><span className="num">{fDateTime(t.resolution_due_at)}</span></Row>
                  {prioritySupport ? <Row label="Soporte"><Chip kind="ok">Prioritario</Chip></Row> : null}
                  <Row label="Abierto"><span className="num">{fDateTime(t.created_at)}</span></Row>
                  {t.resolved_at ? <Row label="Resuelto"><span className="num">{fDateTime(t.resolved_at)}</span></Row> : null}
                  {t.closed_at ? <Row label="Cerrado"><span className="num">{fDateTime(t.closed_at)}</span></Row> : null}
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
  const { toast } = useApp();
  const [busy, setBusy] = useState(false);

  const open = async (fileId: string) => {
    try {
      const a = await tenancy.getMyTicketAttachment(id, fileId);
      if (a.temporary_url) window.open(a.temporary_url, '_blank', 'noopener,noreferrer');
      else toast('No disponible', 'No se pudo generar el enlace de descarga.', 'err');
    } catch (err) {
      toast('No se pudo abrir el adjunto', errorText(err), 'err');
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
    toast(failed > 0 ? 'Algunos adjuntos fallaron' : 'Adjuntos subidos', failed > 0 ? `${failed} archivo(s) no se pudieron subir.` : 'Se agregaron al ticket.', failed > 0 ? 'warn' : 'ok');
    onChanged();
  };

  return (
    <div className="card">
      <div className="card-h"><strong>Adjuntos</strong></div>
      <div className="card-b" style={{ display: 'grid', gap: 10 }}>
        {attachments.length === 0
          ? <small className="sub">Sin adjuntos.</small>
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
            {busy ? 'Subiendo…' : 'Adjuntar archivo'}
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
  const { toast } = useApp();
  const [body, setBody] = useState('');
  const [busy, setBusy] = useState(false);

  if (closed) return <Note kind="warn">Este ticket está cerrado. Abre uno nuevo si necesitas más ayuda.</Note>;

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
      toast('No se pudo enviar', status === 409 ? 'El ticket ya no admite respuestas.' : errorText(err), 'err');
    } finally {
      setBusy(false);
    }
  };

  return (
    <form className="card" onSubmit={(e) => void send(e)}>
      <div className="card-b" style={{ display: 'grid', gap: 10 }}>
        <label className="field full">Responder<textarea className="input" rows={3} value={body} disabled={busy} onChange={(e) => setBody(e.target.value)} placeholder="Escribe tu respuesta para el equipo de NubeConecta." /></label>
        <div style={{ display: 'flex', justifyContent: 'flex-end' }}>
          <button type="submit" className="btn primary" disabled={busy || !body.trim()}>{busy ? 'Enviando…' : 'Responder'}</button>
        </div>
      </div>
    </form>
  );
}
