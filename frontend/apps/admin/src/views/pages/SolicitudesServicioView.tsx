/** Solicitudes de los clientes desde su área: cancelaciones por confirmar y cambios de plan que no se hicieron solos. */
import { Trans, useTranslation } from 'react-i18next';
import i18n from '../../i18n';
import { useState } from 'react';
import type { CursorPage, ServiceRequest, ServiceRequestStatus } from '@hub/api';
import { useApp } from '../../app/context';
import { href } from '../../app/routeMeta';
import type { ViewProps } from '../../app/routes';
import { Modal } from '../../components/Modal';
import { Chip, EmptyState, Note, PageHead, Select, Skeleton, Toolbar } from '../../components/ui';
import { hub } from '../../auth/client';
import { errorText, fDate, useCan, useLoad } from './clientes/shared';

// Textos propios de la vista, co-ubicados en su espacio de nombres.
const NS = 'solicitudes-servicio-view';
i18n.addResourceBundle('es', NS, {
  requested: 'Por confirmar',
  needs_attention: 'Requiere atención',
  pending_payment: 'Esperando pago',
  scheduled: 'Programada',
  applying: 'Aplicándose',
  completed: 'Hecha',
  rejected: 'No aceptada',
  cancelled: 'Anulada',
  emptyAttention: 'No hay solicitudes esperando a su equipo.',
  emptyOpen: 'Ningún cliente tiene solicitudes en curso.',
  emptyClosed: 'Todavía no se cerró ninguna solicitud.',
  cancelService: 'Cancelar el servicio',
  upgradeTo: 'Subir a {{plan}}',
  downgradeTo: 'Bajar a {{plan}}',
  otherPlan: 'otro plan',
  notYet: 'Todavía no se pudo',
  failed: 'No se pudo completar',
  confirmTitle: 'Confirmar la cancelación',
  confirmBody: '«{{service}}» de <b>{{customer}}</b> se cancelará el <b>{{date}}</b>. Ese día la cuenta se suspende y se crea una tarea para hacer el respaldo y darla de baja.',
  confirmCancel: 'Confirmar cancelación',
  cancelConfirmed: 'Cancelación confirmada',
  operation: 'Operación',
  title: 'Solicitudes de clientes',
  sub: 'Cambios de plan y cancelaciones que piden desde su área.',
  loading: 'Cargando…',
  oneRequest: '1 solicitud',
  requests: '{{n}} solicitudes',
  show: 'Mostrar',
  toHandle: 'Por atender',
  allOpen: 'Todas las abiertas',
  closed: 'Cerradas',
  retry: 'Reintentar',
  nothing: 'Nada pendiente',
  requestedOn: 'Pedido el {{date}}',
  forDate: 'para el {{date}}',
  reason: 'Motivo: {{text}}',
  answer: 'Respuesta al cliente: {{text}}',
  alreadyPaid: 'El cliente ya pagó la diferencia.',
  rejectAndReply: 'No cancelar y responder',
  applying2: 'Se está aplicando',
  tryNow: 'Intentar ahora',
  noteTitle: 'Anotar el cambio de plan',
  noteBody: 'Úselo solo si ya cambió el plan en el proveedor. El servicio quedará con {{plan}}.',
  changed: 'Ya lo cambié',
  planUpdated: 'Plan actualizado',
  cannot: 'No se puede hacer',
  prev: 'Anteriores',
  next: 'Siguientes',
  replyTitle: 'Responder al cliente',
  back: 'Volver',
  replySent: 'Respuesta enviada',
  sendReply: 'Enviar respuesta',
  customerSees: 'Qué verá el cliente en su área',
  refundNote: 'Ya pagó la diferencia. Coordine la devolución con Finanzas: aquí no se devuelve dinero.',
}, true, true);
i18n.addResourceBundle('en', NS, {
  requested: 'To confirm',
  needs_attention: 'Needs attention',
  pending_payment: 'Awaiting payment',
  scheduled: 'Scheduled',
  applying: 'Applying',
  completed: 'Done',
  rejected: 'Declined',
  cancelled: 'Voided',
  emptyAttention: 'No requests are waiting for your team.',
  emptyOpen: 'No customer has requests in progress.',
  emptyClosed: 'No request has been closed yet.',
  cancelService: 'Cancel the service',
  upgradeTo: 'Upgrade to {{plan}}',
  downgradeTo: 'Downgrade to {{plan}}',
  otherPlan: 'another plan',
  notYet: 'Not done yet',
  failed: 'Could not complete',
  confirmTitle: 'Confirm cancellation',
  confirmBody: '"{{service}}" of <b>{{customer}}</b> will be cancelled on <b>{{date}}</b>. That day the account is suspended and a task is created to back it up and close it.',
  confirmCancel: 'Confirm cancellation',
  cancelConfirmed: 'Cancellation confirmed',
  operation: 'Operations',
  title: 'Customer requests',
  sub: 'Plan changes and cancellations requested from their area.',
  loading: 'Loading…',
  oneRequest: '1 request',
  requests: '{{n}} requests',
  show: 'Show',
  toHandle: 'To handle',
  allOpen: 'All open',
  closed: 'Closed',
  retry: 'Retry',
  nothing: 'Nothing pending',
  requestedOn: 'Requested on {{date}}',
  forDate: 'for {{date}}',
  reason: 'Reason: {{text}}',
  answer: 'Reply to customer: {{text}}',
  alreadyPaid: 'The customer already paid the difference.',
  rejectAndReply: 'Do not cancel and reply',
  applying2: 'Being applied',
  tryNow: 'Try now',
  noteTitle: 'Record the plan change',
  noteBody: 'Use this only if you already changed the plan at the provider. The service will be left on {{plan}}.',
  changed: 'I already changed it',
  planUpdated: 'Plan updated',
  cannot: 'Cannot be done',
  prev: 'Previous',
  next: 'Next',
  replyTitle: 'Reply to the customer',
  back: 'Back',
  replySent: 'Reply sent',
  sendReply: 'Send reply',
  customerSees: 'What the customer will see in their area',
  refundNote: 'They already paid the difference. Coordinate the refund with Finance: no money is returned here.',
}, true, true);
const tr = (key: string, opts?: Record<string, unknown>): string => String(i18n.t(key, { ns: NS, ...opts }));

const STATUS_TONE: Record<ServiceRequestStatus, string> = {
  requested: 'warn', needs_attention: 'err', pending_payment: 'info', scheduled: 'info',
  applying: 'info', completed: 'ok', rejected: 'neutral', cancelled: 'neutral',
};
type Group = 'attention' | 'open' | 'closed';
type Action = 'approve' | 'reject' | 'retry' | 'complete';
const EMPTY: Record<Group, string> = { attention: 'emptyAttention', open: 'emptyOpen', closed: 'emptyClosed' };

function what(r: ServiceRequest): string {
  if (r.type === 'cancellation') return tr('cancelService');
  return tr(r.direction === 'upgrade' ? 'upgradeTo' : 'downgradeTo', { plan: r.to_plan?.name ?? tr('otherPlan') });
}

export default function SolicitudesServicioView(_props: ViewProps) {
  const { t } = useTranslation(NS);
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
      toast(after.status === 'needs_attention' ? t('notYet') : done, after.last_error ?? r.service?.label ?? '', after.status === 'needs_attention' ? 'warn' : undefined);
      setRejecting(null);
      setNote('');
    } catch (e) {
      toast(t('failed'), errorText(e), 'err');
    } finally {
      setBusy(null);
      setTick((n) => n + 1);
    }
  };
  const approve = (r: ServiceRequest) => dialogs.confirm({
    title: t('confirmTitle'),
    body: <p style={{ margin: 0 }}><Trans t={t} i18nKey="confirmBody" values={{ service: r.service?.label, customer: r.customer?.name, date: fDate(r.effective_on) }} components={{ b: <b /> }} /></p>,
    okLabel: t('confirmCancel'), danger: true, onOk: () => act(r, 'approve', t('cancelConfirmed')),
  });

  return (
    <>
      <PageHead crumbs={[[t('operation'), 'servicios'], [t('title')]]} title={t('title')} sub={t('sub')} />
      <section className="card">
        <Toolbar count={res.loading ? t('loading') : rows.length === 1 && !meta?.has_more ? t('oneRequest') : t('requests', { n: `${rows.length}${meta?.has_more ? '+' : ''}` })}>
          <Select label={t('show')} value={group} onChange={(v) => { setGroup(v as Group); setCursor(null); }} options={[['attention', t('toHandle')], ['open', t('allOpen')], ['closed', t('closed')]]} />
        </Toolbar>
        {res.error ? <div className="card-b"><Note kind="warn" icon="tri" role="alert">{errorText(res.error)} <button type="button" className="btn sm" onClick={() => setTick((n) => n + 1)}>{t('retry')}</button></Note></div>
          : res.loading && !res.data ? <div className="card-b"><Skeleton /></div>
          : !rows.length ? <EmptyState title={t('nothing')} text={t(EMPTY[group])} /> : (
            <div className="card-b" style={{ display: 'grid', gap: 12 }}>
              {rows.map((r) => (
                <article key={r.id} style={{ border: '1px solid var(--border)', borderRadius: 10, padding: 14, display: 'grid', gap: 8 }}>
                  <div style={{ display: 'flex', gap: 8, flexWrap: 'wrap', alignItems: 'center' }}>
                    <b>{what(r)}</b><Chip kind={STATUS_TONE[r.status]}>{t(r.status)}</Chip>
                    <span className="sub">{t('requestedOn', { date: fDate(r.created_at) })}{r.effective_on ? ` · ${t('forDate', { date: fDate(r.effective_on) })}` : ''}</span>
                  </div>
                  <div>{r.customer ? <a href={href('cliente', r.customer.id)}>{r.customer.name}</a> : null}{r.service ? <> · <a href={href('servicios', r.service.id)}>{r.service.code} · {r.service.label}</a></> : null}</div>
                  {r.reason ? <div className="sub">{t('reason', { text: r.reason })}</div> : null}
                  {r.resolution_note ? <div className="sub">{t('answer', { text: r.resolution_note })}</div> : null}
                  {r.last_error && r.status === 'needs_attention' ? <Note kind="warn" icon="tri">{r.last_error}{r.direction === 'upgrade' ? ` ${t('alreadyPaid')}` : ''}</Note> : null}
                  {r.status === 'requested' && canCancel ? (
                    <div style={{ display: 'flex', gap: 8 }}>
                      <button type="button" className="btn sm primary" disabled={busy === r.id} onClick={() => approve(r)}>{t('confirmCancel')}</button>
                      <button type="button" className="btn sm" disabled={busy === r.id} onClick={() => setRejecting(r)}>{t('rejectAndReply')}</button>
                    </div>
                  ) : null}
                  {r.status === 'needs_attention' ? (
                    <div style={{ display: 'flex', gap: 8, flexWrap: 'wrap' }}>
                      {canUpdate ? <button type="button" className="btn sm primary" disabled={busy === r.id} onClick={() => void act(r, 'retry', t('applying2'))}>{t('tryNow')}</button> : null}
                      {canUpdate ? <button type="button" className="btn sm" disabled={busy === r.id} onClick={() => dialogs.confirm({ title: t('noteTitle'), body: <p style={{ margin: 0 }}>{t('noteBody', { plan: r.to_plan?.name })}</p>, okLabel: t('changed'), onOk: () => act(r, 'complete', t('planUpdated')) })}>{t('changed')}</button> : null}
                      {canCancel ? <button type="button" className="btn sm ghost" disabled={busy === r.id} onClick={() => setRejecting(r)}>{t('cannot')}</button> : null}
                    </div>
                  ) : null}
                </article>
              ))}
              {meta?.prev_cursor || meta?.next_cursor ? (
                <div style={{ display: 'flex', gap: 8 }}>
                  <button type="button" className="btn sm" disabled={!meta.prev_cursor} onClick={() => setCursor(meta.prev_cursor)}>{t('prev')}</button>
                  <button type="button" className="btn sm" disabled={!meta.next_cursor} onClick={() => setCursor(meta.next_cursor)}>{t('next')}</button>
                </div>
              ) : null}
            </div>
          )}
      </section>
      {rejecting ? (
        <Modal open title={t('replyTitle')} onClose={() => setRejecting(null)} footer={<><button type="button" className="btn" onClick={() => setRejecting(null)}>{t('back')}</button><button type="button" className="btn primary" disabled={note.trim().length < 3 || busy !== null} onClick={() => void act(rejecting, 'reject', t('replySent'), note.trim())}>{t('sendReply')}</button></>}>
          <label className="field">{t('customerSees')}<textarea className="input" rows={4} maxLength={1000} value={note} onChange={(e) => setNote(e.target.value)} /></label>
          {rejecting.type === 'plan_change' && rejecting.direction === 'upgrade' ? <Note kind="warn" icon="tri" style={{ marginTop: 10 }}>{t('refundNote')}</Note> : null}
        </Modal>
      ) : null}
    </>
  );
}
