/**
 * Cola de operaciones de dominio (M-DOM) en el panel: solicitudes de clientes y del staff
 * (cambio de titular, de contactos, de DNS, transferencia de salida/entrada, renovación).
 * Soporte revisa, aprueba, completa, rechaza o cancela. Nunca escribe el estado directo:
 * cada acción llama a la transición del backend (permiso domains.operation.approve/create).
 */
import { useState } from 'react';
import { isProblem, type DomainOperation, type DomainOperationStatus } from '@hub/api';
import { useApp } from '../../../app/context';
import { Modal } from '../../../components/Modal';
import { Chip, type ChipKind, EmptyState, Note, Select, Toolbar } from '../../../components/ui';
import { Icon } from '../../../components/Icon';
import { errorText, useCan, useLoad } from '../clientes/shared';
import { domainsApi, fDay as fDate } from './shared';

const PER = 25;

const TYPE_ES: Record<string, string> = {
  contact_change: 'Cambio de contactos',
  owner_change: 'Cambio de titular',
  nameserver_change: 'Cambio de servidores DNS',
  transfer_out: 'Transferencia de salida',
  transfer_in: 'Transferencia de entrada',
  renewal: 'Renovación',
};
const STATUS_ES: Record<string, string> = {
  requested: 'Pendiente de confirmación',
  email_confirmed: 'Confirmada por correo',
  in_review: 'En revisión',
  sent: 'En trámite',
  completed: 'Completada',
  rejected: 'Rechazada',
  cancelled: 'Cancelada',
};
const STATUS_CHIP: Record<string, ChipKind> = {
  requested: 'warn',
  email_confirmed: 'info',
  in_review: 'high',
  sent: 'info',
  completed: 'ok',
  rejected: 'danger',
  cancelled: 'neutral',
};

const STATUS_OPTIONS: [string, string][] = [
  ['', 'Todos los estados'],
  ['in_review', 'En revisión'],
  ['sent', 'En trámite'],
  ['requested', 'Pendiente de confirmación'],
  ['email_confirmed', 'Confirmada por correo'],
  ['completed', 'Completada'],
  ['rejected', 'Rechazada'],
  ['cancelled', 'Cancelada'],
];

/** Origen de la solicitud: cliente (contacto del portal) o staff (usuario del panel). */
function origin(op: DomainOperation): string {
  if (op.requested_by_contact_id) return 'Cliente';
  if (op.requested_by_user_id) return 'Staff';
  return '—';
}

export function DomainOperationsQueue({ onOpenDomain }: { onOpenDomain?: (domainId: string) => void }) {
  const can = useCan();
  const { toast } = useApp();
  const canReview = can('domains.operation.approve');
  const canCancel = can('domains.operation.create');
  const [status, setStatus] = useState('');
  const [cursor, setCursor] = useState<string | null>(null);
  const [busy, setBusy] = useState<string | null>(null);
  const [rejecting, setRejecting] = useState<DomainOperation | null>(null);

  const res = useLoad(() => domainsApi.operations({ filter: { status: (status || undefined) as DomainOperationStatus | undefined }, size: PER, cursor }), [status, cursor]);
  const rows = res.data?.data ?? [];
  const meta = res.data?.meta;

  const handle = (e: unknown, title: string) => {
    if (isProblem(e) && e.code === 'version_conflict') {
      res.reload();
      toast('La operación cambió', 'Se recargó la cola con el estado actual; vuelva a intentarlo.', 'info');
    } else toast(title, errorText(e), 'err');
  };

  const run = async (op: DomainOperation, title: string, fn: () => Promise<unknown>) => {
    setBusy(op.id);
    try {
      await fn();
      toast(title, TYPE_ES[op.type] ?? op.type);
      res.reload();
    } catch (e) {
      handle(e, 'No se pudo completar la acción');
    } finally {
      setBusy(null);
    }
  };

  const changeStatus = (v: string) => {
    setStatus(v);
    setCursor(null);
  };

  return (
    <>
      <section className="card">
        <Toolbar count={res.loading ? 'Cargando…' : `${rows.length}${meta?.has_more ? '+' : ''} en esta página`}>
          <Select value={status} onChange={changeStatus} label="Estado" options={STATUS_OPTIONS} />
        </Toolbar>
        {res.error ? (
          <div className="card-b">
            <Note kind="warn" icon="tri" role="alert">
              No se pudo cargar la cola: {errorText(res.error)}{' '}
              <button type="button" className="btn sm" onClick={res.reload}>Reintentar</button>
            </Note>
          </div>
        ) : !res.data && res.loading ? (
          <div className="card-b">Cargando operaciones…</div>
        ) : !rows.length ? (
          <EmptyState title={status ? 'Sin operaciones en este estado' : 'Sin operaciones'} text={status ? 'Ninguna operación coincide con el filtro.' : 'Aún no hay operaciones de dominio solicitadas.'} />
        ) : (
          <>
            <div className="tw">
              <table className="t">
                <thead>
                  <tr>
                    <th>Operación</th>
                    <th>Estado</th>
                    <th>Origen</th>
                    <th>Solicitada</th>
                    <th>Motivo del rechazo</th>
                    <th className="r">Acciones</th>
                  </tr>
                </thead>
                <tbody>
                  {rows.map((op) => (
                    <tr key={op.id}>
                      <td className="nw">
                        {onOpenDomain ? (
                          <button type="button" className="rowlink strong" style={{ background: 'none', border: 0, padding: 0, cursor: 'pointer', textAlign: 'left' }} onClick={() => onOpenDomain(op.domain_id)}>
                            {TYPE_ES[op.type] ?? op.type}
                          </button>
                        ) : (
                          <b>{TYPE_ES[op.type] ?? op.type}</b>
                        )}
                      </td>
                      <td><Chip kind={STATUS_CHIP[op.status] ?? ''}>{STATUS_ES[op.status] ?? op.status}</Chip></td>
                      <td className="nw">{origin(op)}</td>
                      <td className="num nw">{fDate(op.created_at)}</td>
                      <td className="sub">{op.rejection_reason ?? '—'}</td>
                      <td className="r nw">
                        {canReview && op.status === 'in_review' ? (
                          <button type="button" className="btn sm primary" disabled={busy === op.id} onClick={() => void run(op, 'Operación aprobada', () => domainsApi.approveOperation(op.id, op.version))}>
                            <Icon name="check" size="sm" />Aprobar
                          </button>
                        ) : null}{' '}
                        {canReview && op.status === 'sent' ? (
                          <button type="button" className="btn sm primary" disabled={busy === op.id} onClick={() => void run(op, 'Operación completada', () => domainsApi.completeOperation(op.id, op.version))}>
                            <Icon name="check" size="sm" />Completar
                          </button>
                        ) : null}{' '}
                        {canReview && (op.status === 'in_review' || op.status === 'sent') ? (
                          <button type="button" className="btn sm" disabled={busy === op.id} onClick={() => setRejecting(op)}>Rechazar</button>
                        ) : null}{' '}
                        {canCancel && (op.status === 'requested' || op.status === 'email_confirmed' || op.status === 'in_review') ? (
                          <button type="button" className="btn sm" disabled={busy === op.id} onClick={() => void run(op, 'Operación cancelada', () => domainsApi.cancelOperation(op.id, op.version))}>Cancelar</button>
                        ) : null}
                      </td>
                    </tr>
                  ))}
                </tbody>
              </table>
            </div>
            <div className="card-b" style={{ display: 'flex', justifyContent: 'flex-end', gap: 8 }}>
              <button type="button" className="btn sm" disabled={res.loading || !meta?.prev_cursor} onClick={() => setCursor(meta?.prev_cursor ?? null)}><Icon name="cl" size="sm" />Anterior</button>
              <button type="button" className="btn sm" disabled={res.loading || !meta?.next_cursor} onClick={() => setCursor(meta?.next_cursor ?? null)}>Siguiente<Icon name="cr" size="sm" /></button>
            </div>
          </>
        )}
      </section>
      {rejecting ? (
        <RejectDialog
          op={rejecting}
          onClose={() => setRejecting(null)}
          onDone={() => {
            setRejecting(null);
            res.reload();
          }}
          onError={(e) => {
            setRejecting(null);
            handle(e, 'No se pudo rechazar la operación');
          }}
        />
      ) : null}
    </>
  );
}

function RejectDialog({ op, onClose, onDone, onError }: { op: DomainOperation; onClose: () => void; onDone: () => void; onError: (e: unknown) => void }) {
  const [reason, setReason] = useState('');
  const [busy, setBusy] = useState(false);
  const submit = async () => {
    if (!reason.trim()) return;
    setBusy(true);
    try {
      await domainsApi.rejectOperation(op.id, reason.trim(), op.version);
      onDone();
    } catch (e) {
      onError(e);
    } finally {
      setBusy(false);
    }
  };
  return (
    <Modal
      open
      onClose={onClose}
      title="Rechazar operación"
      sub={TYPE_ES[op.type] ?? op.type}
      footer={
        <>
          <button type="button" className="btn" onClick={onClose}>Cancelar</button>
          <button type="button" className="btn primary" disabled={busy || !reason.trim()} onClick={() => void submit()}>{busy ? 'Rechazando…' : 'Rechazar'}</button>
        </>
      }
    >
      <p style={{ marginTop: 0 }}>Se notificará al cliente el motivo del rechazo. Esta acción no se puede deshacer.</p>
      <label className="field">Motivo*<textarea className="input" rows={3} value={reason} onChange={(e) => setReason(e.target.value)} placeholder="Explique por qué se rechaza la solicitud." /></label>
    </Modal>
  );
}
