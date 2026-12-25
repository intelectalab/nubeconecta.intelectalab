/** Solicitudes de los clientes desde su área: cancelaciones por confirmar y cambios de plan que no se hicieron solos. */
import { useState } from 'react';
import type { CursorPage, ServiceRequest, ServiceRequestStatus } from '@hub/api';
import { useApp } from '../../app/context';
import { href } from '../../app/routeMeta';
import type { ViewProps } from '../../app/routes';
import { Modal } from '../../components/Modal';
import { Chip, EmptyState, Note, PageHead, Select, Skeleton, Toolbar } from '../../components/ui';
import { hub } from '../../auth/client';
import { errorText, fDate, useCan, useLoad } from './clientes/shared';

const STATUS: Record<ServiceRequestStatus, [string, string]> = {
  requested: ['Por confirmar', 'warn'], needs_attention: ['Requiere atención', 'err'], pending_payment: ['Esperando pago', 'info'], scheduled: ['Programada', 'info'],
  applying: ['Aplicándose', 'info'], completed: ['Hecha', 'ok'], rejected: ['No aceptada', 'neutral'], cancelled: ['Anulada', 'neutral'],
};
type Group = 'attention' | 'open' | 'closed';
type Action = 'approve' | 'reject' | 'retry' | 'complete';
const EMPTY: Record<Group, string> = { attention: 'No hay solicitudes esperando a su equipo.', open: 'Ningún cliente tiene solicitudes en curso.', closed: 'Todavía no se cerró ninguna solicitud.' };

function what(r: ServiceRequest): string {
  if (r.type === 'cancellation') return 'Cancelar el servicio';
  return `${r.direction === 'upgrade' ? 'Subir' : 'Bajar'} a ${r.to_plan?.name ?? 'otro plan'}`;
}

export default function SolicitudesServicioView(_props: ViewProps) {
  const can = useCan();
  const { toast, dialogs } = useApp();
  const [group, setGroup] = useState<Group>('attention');
  const [cursor, setCursor] = useState<string | null>(null);
  const [tick, setTick] = useState(0);
  const [busy, setBusy] = useState<string | null>(null);
  const [rejecting, setRejecting] = useState<ServiceRequest | null>(null);
  const [note, setNote] = useState('');
  const res = useLoad<CursorPage<ServiceRequest>>(() => hub.services.requests({ group, size: 25, cursor }), [group, cursor, tick]);
  const rows = res.data?.data ?? [];
  const meta = res.data?.meta;
  const canCancel = can('services.service.delete');
  const canUpdate = can('orders.provisioning_run.create');

  const act = async (r: ServiceRequest, action: Action, done: string, text?: string) => {
    setBusy(r.id);
    try {
      const after = await hub.services.decideRequest(r.id, action, text);
      toast(after.status === 'needs_attention' ? 'Todavía no se pudo' : done, after.last_error ?? r.service?.label ?? '', after.status === 'needs_attention' ? 'warn' : undefined);
      setRejecting(null);
      setNote('');
    } catch (e) {
      toast('No se pudo completar', errorText(e), 'err');
    } finally {
      setBusy(null);
      setTick((n) => n + 1);
    }
  };
  const approve = (r: ServiceRequest) => dialogs.confirm({
    title: 'Confirmar la cancelación',
    body: <p style={{ margin: 0 }}>«{r.service?.label}» de <b>{r.customer?.name}</b> se cancelará el <b>{fDate(r.effective_on)}</b>. Ese día la cuenta se suspende y se crea una tarea para hacer el respaldo y darla de baja.</p>,
    okLabel: 'Confirmar cancelación', danger: true, onOk: () => act(r, 'approve', 'Cancelación confirmada'),
  });

  return (
    <>
      <PageHead crumbs={[['Operación', 'servicios'], ['Solicitudes de clientes']]} title="Solicitudes de clientes" sub="Cambios de plan y cancelaciones que piden desde su área." />
      <section className="card">
        <Toolbar count={res.loading ? 'Cargando…' : rows.length === 1 && !meta?.has_more ? '1 solicitud' : `${rows.length}${meta?.has_more ? '+' : ''} solicitudes`}>
          <Select label="Mostrar" value={group} onChange={(v) => { setGroup(v as Group); setCursor(null); }} options={[['attention', 'Por atender'], ['open', 'Todas las abiertas'], ['closed', 'Cerradas']]} />
        </Toolbar>
        {res.error ? <div className="card-b"><Note kind="warn" icon="tri" role="alert">{errorText(res.error)} <button type="button" className="btn sm" onClick={() => setTick((n) => n + 1)}>Reintentar</button></Note></div>
          : res.loading && !res.data ? <div className="card-b"><Skeleton /></div>
          : !rows.length ? <EmptyState title="Nada pendiente" text={EMPTY[group]} /> : (
            <div className="card-b" style={{ display: 'grid', gap: 12 }}>
              {rows.map((r) => (
                <article key={r.id} style={{ border: '1px solid var(--border)', borderRadius: 10, padding: 14, display: 'grid', gap: 8 }}>
                  <div style={{ display: 'flex', gap: 8, flexWrap: 'wrap', alignItems: 'center' }}>
                    <b>{what(r)}</b><Chip kind={STATUS[r.status][1]}>{STATUS[r.status][0]}</Chip>
                    <span className="sub">Pedido el {fDate(r.created_at)}{r.effective_on ? ` · para el ${fDate(r.effective_on)}` : ''}</span>
                  </div>
                  <div>{r.customer ? <a href={href('cliente', r.customer.id)}>{r.customer.name}</a> : null}{r.service ? <> · <a href={href('servicios', r.service.id)}>{r.service.code} · {r.service.label}</a></> : null}</div>
                  {r.reason ? <div className="sub">Motivo: {r.reason}</div> : null}
                  {r.resolution_note ? <div className="sub">Respuesta al cliente: {r.resolution_note}</div> : null}
                  {r.last_error && r.status === 'needs_attention' ? <Note kind="warn" icon="tri">{r.last_error}{r.direction === 'upgrade' ? ' El cliente ya pagó la diferencia.' : ''}</Note> : null}
                  {r.status === 'requested' && canCancel ? (
                    <div style={{ display: 'flex', gap: 8 }}>
                      <button type="button" className="btn sm primary" disabled={busy === r.id} onClick={() => approve(r)}>Confirmar cancelación</button>
                      <button type="button" className="btn sm" disabled={busy === r.id} onClick={() => setRejecting(r)}>No cancelar y responder</button>
                    </div>
                  ) : null}
                  {r.status === 'needs_attention' ? (
                    <div style={{ display: 'flex', gap: 8, flexWrap: 'wrap' }}>
                      {canUpdate ? <button type="button" className="btn sm primary" disabled={busy === r.id} onClick={() => void act(r, 'retry', 'Se está aplicando')}>Intentar ahora</button> : null}
                      {canUpdate ? <button type="button" className="btn sm" disabled={busy === r.id} onClick={() => dialogs.confirm({ title: 'Anotar el cambio de plan', body: <p style={{ margin: 0 }}>Úselo solo si ya cambió el plan en el proveedor. El servicio quedará con {r.to_plan?.name}.</p>, okLabel: 'Ya lo cambié', onOk: () => act(r, 'complete', 'Plan actualizado') })}>Ya lo cambié</button> : null}
                      {canCancel ? <button type="button" className="btn sm ghost" disabled={busy === r.id} onClick={() => setRejecting(r)}>No se puede hacer</button> : null}
                    </div>
                  ) : null}
                </article>
              ))}
              {meta?.prev_cursor || meta?.next_cursor ? (
                <div style={{ display: 'flex', gap: 8 }}>
                  <button type="button" className="btn sm" disabled={!meta.prev_cursor} onClick={() => setCursor(meta.prev_cursor)}>Anteriores</button>
                  <button type="button" className="btn sm" disabled={!meta.next_cursor} onClick={() => setCursor(meta.next_cursor)}>Siguientes</button>
                </div>
              ) : null}
            </div>
          )}
      </section>
      {rejecting ? (
        <Modal open title="Responder al cliente" onClose={() => setRejecting(null)} footer={<><button type="button" className="btn" onClick={() => setRejecting(null)}>Volver</button><button type="button" className="btn primary" disabled={note.trim().length < 3 || busy !== null} onClick={() => void act(rejecting, 'reject', 'Respuesta enviada', note.trim())}>Enviar respuesta</button></>}>
          <label className="field">Qué verá el cliente en su área<textarea className="input" rows={4} maxLength={1000} value={note} onChange={(e) => setNote(e.target.value)} /></label>
          {rejecting.type === 'plan_change' && rejecting.direction === 'upgrade' ? <Note kind="warn" icon="tri" style={{ marginTop: 10 }}>Ya pagó la diferencia. Coordine la devolución con Finanzas: aquí no se devuelve dinero.</Note> : null}
        </Modal>
      ) : null}
    </>
  );
}
