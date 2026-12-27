/**
 * Cola de operaciones de dominio (M-DOM) en el panel: solicitudes de clientes y del staff
 * (cambio de titular, de contactos, de DNS, transferencia de salida/entrada, renovación).
 * Soporte revisa, aprueba, completa, rechaza o cancela. Nunca escribe el estado directo:
 * cada acción llama a la transición del backend (permiso domains.operation.approve/create).
 */
import { useState } from 'react';
import { useTranslation } from 'react-i18next';
import { isProblem, type DomainOperation, type DomainOperationStatus } from '@hub/api';
import i18n from '../../../i18n';
import { useApp } from '../../../app/context';
import { Modal } from '../../../components/Modal';
import { Chip, type ChipKind, EmptyState, Note, Select, Toolbar } from '../../../components/ui';
import { Icon } from '../../../components/Icon';
import { errorText, useCan, useLoad } from '../clientes/shared';
import { domainsApi, fDay as fDate } from './shared';

const PER = 25;

const NS = 'domain-ops-queue';
i18n.addResourceBundle('es', NS, {
  type: {
    contact_change: 'Cambio de contactos',
    owner_change: 'Cambio de titular',
    nameserver_change: 'Cambio de servidores DNS',
    transfer_out: 'Transferencia de salida',
    transfer_in: 'Transferencia de entrada',
    renewal: 'Renovación',
  },
  status: {
    requested: 'Pendiente de confirmación',
    email_confirmed: 'Confirmada por correo',
    in_review: 'En revisión',
    sent: 'En trámite',
    completed: 'Completada',
    rejected: 'Rechazada',
    cancelled: 'Cancelada',
  },
  origin: { client: 'Cliente', staff: 'Staff', none: '—' },
  statusAll: 'Todos los estados',
  filterStatus: 'Estado',
  loading: 'Cargando…',
  onPage: '{{n}} en esta página',
  loadError: 'No se pudo cargar la cola:',
  retry: 'Reintentar',
  loadingOps: 'Cargando operaciones…',
  emptyFilteredTitle: 'Sin operaciones en este estado',
  emptyTitle: 'Sin operaciones',
  emptyFilteredText: 'Ninguna operación coincide con el filtro.',
  emptyText: 'Aún no hay operaciones de dominio solicitadas.',
  colType: 'Operación',
  colStatus: 'Estado',
  colOrigin: 'Origen',
  colRequested: 'Solicitada',
  colReason: 'Motivo del rechazo',
  colActions: 'Acciones',
  approve: 'Aprobar',
  complete: 'Completar',
  reject: 'Rechazar',
  cancel: 'Cancelar',
  prev: 'Anterior',
  next: 'Siguiente',
  dash: '—',
  toastApproved: 'Operación aprobada',
  toastCompleted: 'Operación completada',
  toastCancelled: 'Operación cancelada',
  toastChanged: 'La operación cambió',
  toastChangedText: 'Se recargó la cola con el estado actual; vuelva a intentarlo.',
  errActionFailed: 'No se pudo completar la acción',
  errRejectFailed: 'No se pudo rechazar la operación',
  rejectTitle: 'Rechazar operación',
  rejecting: 'Rechazando…',
  rejectNote: 'Se notificará al cliente el motivo del rechazo. Esta acción no se puede deshacer.',
  reasonLabel: 'Motivo*',
  reasonPh: 'Explique por qué se rechaza la solicitud.',
}, true, true);
i18n.addResourceBundle('en', NS, {
  type: {
    contact_change: 'Contact change',
    owner_change: 'Holder change',
    nameserver_change: 'Nameserver change',
    transfer_out: 'Transfer out',
    transfer_in: 'Transfer in',
    renewal: 'Renewal',
  },
  status: {
    requested: 'Pending confirmation',
    email_confirmed: 'Confirmed by email',
    in_review: 'Under review',
    sent: 'In progress',
    completed: 'Completed',
    rejected: 'Rejected',
    cancelled: 'Cancelled',
  },
  origin: { client: 'Client', staff: 'Staff', none: '—' },
  statusAll: 'All statuses',
  filterStatus: 'Status',
  loading: 'Loading…',
  onPage: '{{n}} on this page',
  loadError: 'The queue could not be loaded:',
  retry: 'Retry',
  loadingOps: 'Loading operations…',
  emptyFilteredTitle: 'No operations in this status',
  emptyTitle: 'No operations',
  emptyFilteredText: 'No operation matches the filter.',
  emptyText: 'No domain operations requested yet.',
  colType: 'Operation',
  colStatus: 'Status',
  colOrigin: 'Origin',
  colRequested: 'Requested',
  colReason: 'Rejection reason',
  colActions: 'Actions',
  approve: 'Approve',
  complete: 'Complete',
  reject: 'Reject',
  cancel: 'Cancel',
  prev: 'Previous',
  next: 'Next',
  dash: '—',
  toastApproved: 'Operation approved',
  toastCompleted: 'Operation completed',
  toastCancelled: 'Operation cancelled',
  toastChanged: 'The operation changed',
  toastChangedText: 'The queue was reloaded with the current status; please try again.',
  errActionFailed: 'The action could not be completed',
  errRejectFailed: 'The operation could not be rejected',
  rejectTitle: 'Reject operation',
  rejecting: 'Rejecting…',
  rejectNote: 'The customer will be notified of the rejection reason. This action cannot be undone.',
  reasonLabel: 'Reason*',
  reasonPh: 'Explain why the request is rejected.',
}, true, true);

const STATUS_CHIP: Record<string, ChipKind> = {
  requested: 'warn',
  email_confirmed: 'info',
  in_review: 'high',
  sent: 'info',
  completed: 'ok',
  rejected: 'danger',
  cancelled: 'neutral',
};

/** Origen de la solicitud: cliente (contacto del portal) o staff (usuario del panel). */
function originKey(op: DomainOperation): string {
  if (op.requested_by_contact_id) return 'origin.client';
  if (op.requested_by_user_id) return 'origin.staff';
  return 'origin.none';
}

export function DomainOperationsQueue({ onOpenDomain }: { onOpenDomain?: (domainId: string) => void }) {
  const { t } = useTranslation(NS);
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

  const typeLabel = (type: string) => t(`type.${type}`, type);

  const statusOptions: [string, string][] = [
    ['', t('statusAll')],
    ['in_review', t('status.in_review')],
    ['sent', t('status.sent')],
    ['requested', t('status.requested')],
    ['email_confirmed', t('status.email_confirmed')],
    ['completed', t('status.completed')],
    ['rejected', t('status.rejected')],
    ['cancelled', t('status.cancelled')],
  ];

  const handle = (e: unknown, title: string) => {
    if (isProblem(e) && e.code === 'version_conflict') {
      res.reload();
      toast(t('toastChanged'), t('toastChangedText'), 'info');
    } else toast(title, errorText(e), 'err');
  };

  const run = async (op: DomainOperation, title: string, fn: () => Promise<unknown>) => {
    setBusy(op.id);
    try {
      await fn();
      toast(title, typeLabel(op.type));
      res.reload();
    } catch (e) {
      handle(e, t('errActionFailed'));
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
        <Toolbar count={res.loading ? t('loading') : t('onPage', { n: `${rows.length}${meta?.has_more ? '+' : ''}` })}>
          <Select value={status} onChange={changeStatus} label={t('filterStatus')} options={statusOptions} />
        </Toolbar>
        {res.error ? (
          <div className="card-b">
            <Note kind="warn" icon="tri" role="alert">
              {t('loadError')} {errorText(res.error)}{' '}
              <button type="button" className="btn sm" onClick={res.reload}>{t('retry')}</button>
            </Note>
          </div>
        ) : !res.data && res.loading ? (
          <div className="card-b">{t('loadingOps')}</div>
        ) : !rows.length ? (
          <EmptyState title={status ? t('emptyFilteredTitle') : t('emptyTitle')} text={status ? t('emptyFilteredText') : t('emptyText')} />
        ) : (
          <>
            <div className="tw">
              <table className="t">
                <thead>
                  <tr>
                    <th>{t('colType')}</th>
                    <th>{t('colStatus')}</th>
                    <th>{t('colOrigin')}</th>
                    <th>{t('colRequested')}</th>
                    <th>{t('colReason')}</th>
                    <th className="r">{t('colActions')}</th>
                  </tr>
                </thead>
                <tbody>
                  {rows.map((op) => (
                    <tr key={op.id}>
                      <td className="nw">
                        {onOpenDomain ? (
                          <button type="button" className="rowlink strong" style={{ background: 'none', border: 0, padding: 0, cursor: 'pointer', textAlign: 'left' }} onClick={() => onOpenDomain(op.domain_id)}>
                            {typeLabel(op.type)}
                          </button>
                        ) : (
                          <b>{typeLabel(op.type)}</b>
                        )}
                      </td>
                      <td><Chip kind={STATUS_CHIP[op.status] ?? ''}>{t(`status.${op.status}`, op.status)}</Chip></td>
                      <td className="nw">{t(originKey(op))}</td>
                      <td className="num nw">{fDate(op.created_at)}</td>
                      <td className="sub">{op.rejection_reason ?? t('dash')}</td>
                      <td className="r nw">
                        {canReview && op.status === 'in_review' ? (
                          <button type="button" className="btn sm primary" disabled={busy === op.id} onClick={() => void run(op, t('toastApproved'), () => domainsApi.approveOperation(op.id, op.version))}>
                            <Icon name="check" size="sm" />{t('approve')}
                          </button>
                        ) : null}{' '}
                        {canReview && op.status === 'sent' ? (
                          <button type="button" className="btn sm primary" disabled={busy === op.id} onClick={() => void run(op, t('toastCompleted'), () => domainsApi.completeOperation(op.id, op.version))}>
                            <Icon name="check" size="sm" />{t('complete')}
                          </button>
                        ) : null}{' '}
                        {canReview && (op.status === 'in_review' || op.status === 'sent') ? (
                          <button type="button" className="btn sm" disabled={busy === op.id} onClick={() => setRejecting(op)}>{t('reject')}</button>
                        ) : null}{' '}
                        {canCancel && (op.status === 'requested' || op.status === 'email_confirmed' || op.status === 'in_review') ? (
                          <button type="button" className="btn sm" disabled={busy === op.id} onClick={() => void run(op, t('toastCancelled'), () => domainsApi.cancelOperation(op.id, op.version))}>{t('cancel')}</button>
                        ) : null}
                      </td>
                    </tr>
                  ))}
                </tbody>
              </table>
            </div>
            <div className="card-b" style={{ display: 'flex', justifyContent: 'flex-end', gap: 8 }}>
              <button type="button" className="btn sm" disabled={res.loading || !meta?.prev_cursor} onClick={() => setCursor(meta?.prev_cursor ?? null)}><Icon name="cl" size="sm" />{t('prev')}</button>
              <button type="button" className="btn sm" disabled={res.loading || !meta?.next_cursor} onClick={() => setCursor(meta?.next_cursor ?? null)}>{t('next')}<Icon name="cr" size="sm" /></button>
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
            handle(e, t('errRejectFailed'));
          }}
        />
      ) : null}
    </>
  );
}

function RejectDialog({ op, onClose, onDone, onError }: { op: DomainOperation; onClose: () => void; onDone: () => void; onError: (e: unknown) => void }) {
  const { t } = useTranslation(NS);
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
      title={t('rejectTitle')}
      sub={t(`type.${op.type}`, op.type)}
      footer={
        <>
          <button type="button" className="btn" onClick={onClose}>{t('cancel')}</button>
          <button type="button" className="btn primary" disabled={busy || !reason.trim()} onClick={() => void submit()}>{busy ? t('rejecting') : t('reject')}</button>
        </>
      }
    >
      <p style={{ marginTop: 0 }}>{t('rejectNote')}</p>
      <label className="field">{t('reasonLabel')}<textarea className="input" rows={3} value={reason} onChange={(e) => setReason(e.target.value)} placeholder={t('reasonPh')} /></label>
    </Modal>
  );
}
