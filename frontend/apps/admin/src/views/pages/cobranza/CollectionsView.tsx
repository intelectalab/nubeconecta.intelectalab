/**
 * Cobranza contra la API real (franja MVP): P-BIL-08 vouchers por validar
 * (validar / rechazar con motivo), P-BIL-05 pagos (anular con motivo),
 * P-BIL-12 antigüedad de deuda y avisos de la secuencia de cobranza.
 * Sin recargo por mora (D-04) ni suspensión automática.
 */
import { useEffect, useMemo, useRef, useState, type FormEvent } from 'react';
import { useTranslation } from 'react-i18next';
import i18n from '../../../i18n';
import { AGING_LABELS, isProblem, newIdempotencyKey, PAYMENT_STATUS_LABELS, paymentStatusLabel, type AgingBucket, type DunningEvent, type Invoice, type Payment, type PaymentPromise, type PaymentPromiseStatus, type PaymentStatus } from '@hub/api';
import { useApp } from '../../../app/context';
import { useSession } from '../../../auth/session';
import { href } from '../../../app/routeMeta';
import { DataTable, type Column } from '../../../components/DataTable';
import { Icon } from '../../../components/Icon';
import { Modal } from '../../../components/Modal';
import { Chip, EmptyState, Note, PageHead, SearchBox, Select, Tabs, Toolbar } from '../../../components/ui';
import { displayName, downloadBlob, errorText, fDate, fDateTime, moneyMinor, useCan, useLoad } from '../clientes/shared';
import { paymentChip, paymentsApi } from './shared';

// Textos propios de la vista, co-ubicados en su espacio de nombres.
const NS = 'cobranza-collections';
i18n.addResourceBundle('es', NS, {
  dunning_scheduled: 'Programado',
  dunning_done: 'Enviado',
  dunning_failed: 'Falló',
  dunning_skipped: 'Omitido',
  dunning_cancelled: 'Cancelado',
  promise_open: 'Vigente',
  promise_kept: 'Cumplido',
  promise_broken: 'Incumplido',
  via_portal: 'Cliente (portal)',
  via_sales: 'Ventas',
  via_finance: 'Finanzas',
  via_webhook: 'Pasarela',
  via_import: 'Importación',
  invoice_issued: 'Emitido',
  invoice_partially_paid: 'Pagado parcial',
  invoice_overdue: 'Vencido',
  action_send_notice: 'Aviso de cobranza',
  action_create_finance_task: 'Tarea de finanzas',
  action_suspend_service: 'Suspender servicio',
  action_issue_debit_note: 'Nota de débito por mora',
  action_terminate_service: 'Dar de baja',
  action_deactivate: 'Dar de baja',
  offsetDue: 'El día del vencimiento',
  offsetBefore: '{{n}} días antes',
  offsetAfter: '{{n}} días después',
  channel_email: 'Correo',
  channel_portal: 'Portal',
  channel_whatsapp: 'WhatsApp',
  channel_phone: 'Teléfono',
  crumbFinance: 'Finanzas',
  title: 'Cobranza',
  sub: 'Vouchers por validar, pagos registrados, antigüedad de deuda y avisos de cobranza.',
  subOperator: 'Pagos registrados, antigüedad de deuda y avisos de cobranza.',
  sections: 'Secciones de cobranza',
  vouchersToValidate: 'Vouchers por validar',
  payments: 'Pagos',
  promises: 'Compromisos',
  aging: 'Antigüedad de deuda',
  notices: 'Avisos',
  reasonRequired: 'Indique el motivo (mínimo 3 caracteres).',
  paymentValidated: 'Pago validado y aplicado',
  voucherRejected: 'Voucher rechazado',
  paymentVoided: 'Pago anulado',
  colDate: 'Fecha',
  reportedAt: 'Reportado {{date}}',
  colCustomer: 'Cliente',
  colMethod: 'Medio',
  colReportedBy: 'Reportado por',
  colInvoices: 'Comprobantes',
  unapplied: 'Sin aplicar',
  colStatus: 'Estado',
  colAmount: 'Importe',
  colActions: 'Acciones',
  downloadProof: 'Descargar constancia',
  proof: 'Constancia',
  validate: 'Validar',
  reject: 'Rechazar',
  void: 'Anular',
  recordedPayments: 'Pagos registrados',
  vouchersSub: 'Constancias subidas por los clientes desde el portal',
  paymentsSub: 'Historial de pagos y su estado de validación',
  loading: 'Cargando…',
  onPage: '{{n}} en esta página',
  searchPayments: 'Buscar pagos',
  searchPaymentsPh: 'Cliente, comprobante u operación',
  allStatuses: 'Todos los estados',
  refresh: 'Actualizar',
  rejectReason: 'Motivo del rechazo (lo verá el cliente) *',
  voidReason: 'Motivo de la anulación *',
  back: 'Volver',
  confirmReject: 'Confirmar rechazo',
  confirmVoid: 'Confirmar anulación',
  loadError: 'No se pudo cargar:',
  retry: 'Reintentar',
  noVouchers: 'No hay vouchers por validar',
  noPayments: 'Sin pagos',
  noVouchersText: 'Las constancias que suban los clientes aparecerán aquí.',
  noPaymentsText: 'Registre un pago desde la ficha del comprobante.',
  prev: 'Anterior',
  next: 'Siguiente',
  confirmKept: '¿Marcar el compromiso como cumplido?',
  confirmBroken: '¿Marcar el compromiso como incumplido?',
  toastKept: 'Compromiso cumplido',
  toastBroken: 'Compromiso incumplido',
  failed: 'No se pudo',
  colInvoice: 'Comprobante',
  colPromisedDate: 'Fecha prometida',
  colSum: 'Monto',
  colNotes: 'Notas',
  promisesTitle: 'Compromisos de pago',
  promisesSub: 'Acuerdos del cliente para pagar un comprobante en una fecha (seguimiento de cobranza)',
  searchPromises: 'Buscar compromisos',
  searchPromisesPh: 'Cliente o comprobante',
  all: 'Todos',
  filterOpen: 'Vigentes',
  filterKept: 'Cumplidos',
  filterBroken: 'Incumplidos',
  newPromise: 'Nuevo compromiso',
  noPromises: 'Sin compromisos',
  noPromisesText: 'Registra un compromiso cuando un cliente acuerde pagar un comprobante en una fecha.',
  promiseSaved: 'Compromiso registrado',
  dueOn: 'vence {{date}}',
  saveFailed: 'No se pudo registrar',
  newPromiseTitle: 'Nuevo compromiso de pago',
  newPromiseSub: 'Elige el comprobante con saldo y la fecha acordada',
  balance: '{{amount}} de saldo',
  change: 'Cambiar',
  invoiceWithBalance: 'Comprobante con saldo*',
  searchInvoicePh: 'Buscar por número o cliente…',
  searching: 'Buscando…',
  noResults: 'Sin comprobantes con saldo para «{{q}}».',
  choose: 'Elegir',
  promisedDateReq: 'Fecha prometida*',
  amountOptional: 'Monto (opcional, por defecto el saldo)',
  notesPh: 'Acordado por teléfono, etc.',
  maxTermNote: 'El plazo máximo es 30 días. No altera la mora ni la suspensión; es un registro de seguimiento.',
  cancel: 'Cancelar',
  savePromise: 'Registrar compromiso',
  agingSub: 'Saldo pendiente por cliente según los días de atraso',
  asOf: 'Al {{date}}',
  currency: 'Moneda',
  allCurrencies: 'Todas las monedas',
  soles: 'Soles',
  dollars: 'Dólares',
  noDebt: 'Sin deuda pendiente',
  agingCaption: 'Antigüedad de deuda por cliente',
  colTotal: 'Total',
  colLastPayment: 'Último pago',
  totalCurrency: 'Total {{currency}}:',
  overdueLabel: 'Vencido:',
  sequenceTitle: 'Secuencia de avisos',
  sequenceSub: 'La línea de cobranza de cada comprobante: recordatorios, suspensión y nota de débito.',
  sequenceNote: 'Etapas registradas por el job diario según la secuencia configurada. Mientras no exista el canal de correo, las que tocan hoy quedan «pendientes de envío».',
  noNotices: 'Sin avisos registrados',
  noNoticesText: 'Aún no hay comprobantes en la secuencia de cobranza.',
  stageOne: '{{n}} etapa',
  stageMany: '{{n}} etapas',
  lastStage: 'Última:',
  pendingDelivery: 'Pendiente de envío',
  pickInvoice: 'Elige un comprobante',
  pickInvoiceText: 'Selecciona un comprobante de la izquierda para ver su secuencia.',
});
i18n.addResourceBundle('en', NS, {
  dunning_scheduled: 'Scheduled',
  dunning_done: 'Sent',
  dunning_failed: 'Failed',
  dunning_skipped: 'Skipped',
  dunning_cancelled: 'Cancelled',
  promise_open: 'Open',
  promise_kept: 'Kept',
  promise_broken: 'Broken',
  via_portal: 'Customer (portal)',
  via_sales: 'Sales',
  via_finance: 'Finance',
  via_webhook: 'Payment gateway',
  via_import: 'Import',
  invoice_issued: 'Issued',
  invoice_partially_paid: 'Partially paid',
  invoice_overdue: 'Overdue',
  action_send_notice: 'Collection notice',
  action_create_finance_task: 'Finance task',
  action_suspend_service: 'Suspend service',
  action_issue_debit_note: 'Late fee debit note',
  action_terminate_service: 'Terminate',
  action_deactivate: 'Terminate',
  offsetDue: 'On the due date',
  offsetBefore: '{{n}} days before',
  offsetAfter: '{{n}} days after',
  channel_email: 'Email',
  channel_portal: 'Portal',
  channel_whatsapp: 'WhatsApp',
  channel_phone: 'Phone',
  crumbFinance: 'Finance',
  title: 'Collections',
  sub: 'Vouchers to validate, recorded payments, debt aging and collection notices.',
  subOperator: 'Recorded payments, debt aging and collection notices.',
  sections: 'Collection sections',
  vouchersToValidate: 'Vouchers to validate',
  payments: 'Payments',
  promises: 'Payment promises',
  aging: 'Debt aging',
  notices: 'Notices',
  reasonRequired: 'Enter the reason (at least 3 characters).',
  paymentValidated: 'Payment validated and applied',
  voucherRejected: 'Voucher rejected',
  paymentVoided: 'Payment voided',
  colDate: 'Date',
  reportedAt: 'Reported {{date}}',
  colCustomer: 'Customer',
  colMethod: 'Method',
  colReportedBy: 'Reported by',
  colInvoices: 'Invoices',
  unapplied: 'Unapplied',
  colStatus: 'Status',
  colAmount: 'Amount',
  colActions: 'Actions',
  downloadProof: 'Download proof of payment',
  proof: 'Proof',
  validate: 'Validate',
  reject: 'Reject',
  void: 'Void',
  recordedPayments: 'Recorded payments',
  vouchersSub: 'Proofs of payment uploaded by customers from the portal',
  paymentsSub: 'Payment history and validation status',
  loading: 'Loading…',
  onPage: '{{n}} on this page',
  searchPayments: 'Search payments',
  searchPaymentsPh: 'Customer, invoice or transaction',
  allStatuses: 'All statuses',
  refresh: 'Refresh',
  rejectReason: 'Rejection reason (the customer will see it) *',
  voidReason: 'Reason for voiding *',
  back: 'Back',
  confirmReject: 'Confirm rejection',
  confirmVoid: 'Confirm void',
  loadError: 'Could not load:',
  retry: 'Retry',
  noVouchers: 'No vouchers to validate',
  noPayments: 'No payments',
  noVouchersText: 'Proofs of payment uploaded by customers will appear here.',
  noPaymentsText: 'Record a payment from the invoice page.',
  prev: 'Previous',
  next: 'Next',
  confirmKept: 'Mark the payment promise as kept?',
  confirmBroken: 'Mark the payment promise as broken?',
  toastKept: 'Payment promise kept',
  toastBroken: 'Payment promise broken',
  failed: 'Something went wrong',
  colInvoice: 'Invoice',
  colPromisedDate: 'Promised date',
  colSum: 'Amount',
  colNotes: 'Notes',
  promisesTitle: 'Payment promises',
  promisesSub: 'Customer agreements to pay an invoice on a given date (collection follow-up)',
  searchPromises: 'Search payment promises',
  searchPromisesPh: 'Customer or invoice',
  all: 'All',
  filterOpen: 'Open',
  filterKept: 'Kept',
  filterBroken: 'Broken',
  newPromise: 'New promise',
  noPromises: 'No payment promises',
  noPromisesText: 'Record a promise when a customer agrees to pay an invoice on a given date.',
  promiseSaved: 'Payment promise recorded',
  dueOn: 'due {{date}}',
  saveFailed: 'Could not record it',
  newPromiseTitle: 'New payment promise',
  newPromiseSub: 'Choose the invoice with a balance and the agreed date',
  balance: '{{amount}} balance',
  change: 'Change',
  invoiceWithBalance: 'Invoice with balance*',
  searchInvoicePh: 'Search by number or customer…',
  searching: 'Searching…',
  noResults: 'No invoices with a balance for “{{q}}”.',
  choose: 'Select',
  promisedDateReq: 'Promised date*',
  amountOptional: 'Amount (optional, defaults to the balance)',
  notesPh: 'Agreed over the phone, etc.',
  maxTermNote: 'The maximum term is 30 days. It does not change late fees or suspension; it is a follow-up record.',
  cancel: 'Cancel',
  savePromise: 'Record promise',
  agingSub: 'Outstanding balance per customer by days overdue',
  asOf: 'As of {{date}}',
  currency: 'Currency',
  allCurrencies: 'All currencies',
  soles: 'Soles',
  dollars: 'US dollars',
  noDebt: 'No outstanding debt',
  agingCaption: 'Debt aging by customer',
  colTotal: 'Total',
  colLastPayment: 'Last payment',
  totalCurrency: 'Total {{currency}}:',
  overdueLabel: 'Overdue:',
  sequenceTitle: 'Notice sequence',
  sequenceSub: 'The collection timeline of each invoice: reminders, suspension and debit note.',
  sequenceNote: 'Stages recorded by the daily job according to the configured sequence. Until the email channel exists, those due today remain “pending delivery”.',
  noNotices: 'No notices recorded',
  noNoticesText: 'There are no invoices in the collection sequence yet.',
  stageOne: '{{n}} stage',
  stageMany: '{{n}} stages',
  lastStage: 'Latest:',
  pendingDelivery: 'Pending delivery',
  pickInvoice: 'Choose an invoice',
  pickInvoiceText: 'Select an invoice on the left to see its sequence.',
});
const tr = (k: string) => i18n.t(`${NS}:${k}`);

/** Estados de dunning_events (CollectionsController). */
const DUNNING_STATUSES = ['scheduled', 'done', 'failed', 'skipped', 'cancelled'];
const dunningStatusLabel = (s: string): string => (DUNNING_STATUSES.includes(s) ? tr(`dunning_${s}`) : s);

type Tab = 'vouchers' | 'pagos' | 'compromisos' | 'antiguedad' | 'avisos';
const TABS: Tab[] = ['vouchers', 'pagos', 'compromisos', 'antiguedad', 'avisos'];
const PROMISE_STATUS: Record<PaymentPromiseStatus, { kind: 'warn' | 'ok' | 'danger' }> = {
  open: { kind: 'warn' },
  kept: { kind: 'ok' },
  broken: { kind: 'danger' },
};
const BUCKETS: AgingBucket[] = ['current', 'd1_30', 'd31_60', 'd61_90', 'd90_plus'];
/** Montos alineados con cifras tabulares. */
const NUM = { fontVariantNumeric: 'tabular-nums' } as const;

export default function CollectionsView({ param }: { param?: string | null }) {
  const { t } = useTranslation(NS);
  const can = useCan();
  const session = useSession();
  // El operador solo-SaaS cobra la suscripción de sus inquilinos por el panel/pasarela,
  // no por el portal del cliente: la bandeja «Vouchers por validar» (constancias del portal)
  // no aplica a ese nivel, así que se oculta. El backend sigue filtrando por organization_id.
  const isOperator = !session.demo && session.user.organization?.kind === 'operator';
  const defaultTab: Tab = isOperator ? 'pagos' : 'vouchers';
  const wanted = param as Tab;
  const initialTab: Tab = TABS.includes(wanted) && !(isOperator && wanted === 'vouchers') ? wanted : defaultTab;
  const [tab, setTab] = useState<Tab>(initialTab);
  return (
    <>
      <PageHead crumbs={[[t('crumbFinance'), 'cobranza'], [t('title')]]} title={t('title')} sub={isOperator ? t('subOperator') : t('sub')} />
      <Tabs<Tab>
        label={t('sections')}
        value={tab}
        onChange={setTab}
        tabs={[
          ...(isOperator ? [] : [{ id: 'vouchers' as Tab, label: t('vouchersToValidate') }]),
          { id: 'pagos', label: t('payments') },
          ...(can('billing.payment_promise.view') ? [{ id: 'compromisos' as Tab, label: t('promises') }] : []),
          { id: 'antiguedad', label: t('aging') },
          ...(can('billing.dunning_event.view') ? [{ id: 'avisos' as Tab, label: t('notices') }] : []),
        ]}
        style={{ marginBottom: 12 }}
      />
      {tab === 'vouchers' && !isOperator ? <PaymentsTab fixedStatus="reported" /> : tab === 'pagos' ? <PaymentsTab /> : tab === 'compromisos' ? <PromisesTab /> : tab === 'antiguedad' ? <AgingTab /> : <NoticesTab />}
    </>
  );
}

function PaymentsTab({ fixedStatus }: { fixedStatus?: PaymentStatus }) {
  const { t } = useTranslation(NS);
  const { toast } = useApp();
  const can = useCan();
  const [status, setStatus] = useState<string>(fixedStatus ?? '');
  const [cursor, setCursor] = useState<string | null>(null);
  const [q, setQ] = useState('');
  const [qDeb, setQDeb] = useState('');
  // Búsqueda con debounce (300 ms): el término enviado a la API no cambia en cada tecla.
  useEffect(() => {
    const timer = setTimeout(() => {
      setCursor(null);
      setQDeb(q.trim());
    }, 300);
    return () => clearTimeout(timer);
  }, [q]);
  // «Vouchers por validar» = solo constancias subidas desde el portal; los pagos del panel sin validar están en «Pagos».
  const res = useLoad(() => paymentsApi.payments({ filter: { status: (fixedStatus ?? status) as PaymentStatus | '', reported_via: fixedStatus ? 'portal' : undefined }, q: qDeb || undefined, cursor, size: 25 }), [status, qDeb, cursor, fixedStatus]);
  const rows = res.data?.data ?? [];
  const meta = res.data?.meta;
  const [acting, setActing] = useState<{ id: string; kind: 'reject' | 'void' } | null>(null);
  const [reason, setReason] = useState('');
  const [busy, setBusy] = useState(false);
  const [msg, setMsg] = useState<string | null>(null);
  const keys = useRef<Record<string, string>>({});
  const keyFor = (k: string) => (keys.current[k] ??= newIdempotencyKey());

  const run = async (p: Payment, kind: 'validate' | 'reject' | 'void') => {
    if (kind !== 'validate' && reason.trim().length < 3) {
      setMsg(t('reasonRequired'));
      return;
    }
    const k = `${kind}:${p.id}`;
    setBusy(true);
    setMsg(null);
    try {
      const next =
        kind === 'validate'
          ? await paymentsApi.validatePayment(p.id, p.version, undefined, keyFor(k))
          : kind === 'reject'
            ? await paymentsApi.rejectPayment(p.id, reason.trim(), p.version, keyFor(k))
            : await paymentsApi.voidPayment(p.id, reason.trim(), p.version, keyFor(k));
      delete keys.current[k];
      setActing(null);
      setReason('');
      toast(kind === 'validate' ? t('paymentValidated') : kind === 'reject' ? t('voucherRejected') : t('paymentVoided'), moneyMinor(next.amount_minor, next.currency), kind === 'validate' ? 'ok' : 'warn');
      res.reload();
    } catch (e) {
      if (isProblem(e) && e.status >= 400 && e.status < 500) delete keys.current[k];
      setMsg(errorText(e));
      if (isProblem(e) && (e.code === 'version_conflict' || e.code === 'invalid_transition')) res.reload();
    } finally {
      setBusy(false);
    }
  };

  const proof = async (p: Payment) => {
    try {
      downloadBlob(await paymentsApi.paymentProof(p.id), p.proof?.original_name || `constancia-${p.id.slice(0, 8)}`);
    } catch (e) {
      setMsg(errorText(e));
    }
  };

  const columns: Column<Payment>[] = [
    { key: 'f', header: t('colDate'), className: 'nw', render: (p) => <>{fDate(p.received_at)}<div className="sub">{t('reportedAt', { date: fDateTime(p.created_at) })}</div></> },
    { key: 'c', header: t('colCustomer'), minWidth: 160, render: (p) => (p.customer ? <a className="rowlink" href={href('cliente', p.customer.id)}>{displayName(p.customer)}</a> : '—') },
    { key: 'm', header: t('colMethod'), render: (p) => <>{p.payment_method?.name ?? '—'}{p.external_id ? <div className="sub mono">{p.external_id}</div> : null}</> },
    { key: 'v', header: t('colReportedBy'), render: (p) => t(`via_${p.reported_via}`) },
    { key: 'i', header: t('colInvoices'), render: (p) => (p.allocations.length ? p.allocations.map((a) => <div key={a.invoice_id} className="mono">{a.invoice_number ?? '—'} · {moneyMinor(a.amount_minor, p.currency)}</div>) : <span className="sub">{t('unapplied')}</span>) },
    { key: 's', header: t('colStatus'), render: (p) => <><Chip kind={paymentChip(p)}>{paymentStatusLabel(p)}</Chip>{p.rejection_reason ? <div className="sub">{p.rejection_reason}</div> : null}</> },
    { key: 'a', header: t('colAmount'), align: 'r', className: 'nw strong', render: (p) => <span style={NUM}>{moneyMinor(p.amount_minor, p.currency)}</span> },
    {
      key: 'x',
      header: t('colActions'),
      align: 'r',
      render: (p) => (
        <span style={{ display: 'inline-flex', gap: 6, flexWrap: 'wrap', justifyContent: 'flex-end' }}>
          {p.has_proof ? (
            <button type="button" className="btn sm" onClick={() => void proof(p)} title={t('downloadProof')}>
              <Icon name="download" size="sm" />
              {t('proof')}
            </button>
          ) : null}
          {p.status === 'reported' && can('billing.payment.validate') ? (
            <>
              <button type="button" className="btn sm primary" disabled={busy} onClick={() => void run(p, 'validate')}>
                {t('validate')}
              </button>
              <button type="button" className="btn sm" disabled={busy} onClick={() => setActing({ id: p.id, kind: 'reject' })}>
                {t('reject')}
              </button>
            </>
          ) : null}
          {p.status === 'validated' && can('billing.payment.validate') ? (
            <button type="button" className="btn sm" disabled={busy} onClick={() => setActing({ id: p.id, kind: 'void' })}>
              {t('void')}
            </button>
          ) : null}
        </span>
      ),
    },
  ];
  const target = acting ? rows.find((r) => r.id === acting.id) : undefined;

  return (
    <section className="card">
      <div className="card-h">
        <h2 style={{ margin: 0, fontSize: 15 }}>{fixedStatus ? t('vouchersToValidate') : t('recordedPayments')}</h2>
        <span className="sub">{fixedStatus ? t('vouchersSub') : t('paymentsSub')}</span>
      </div>
      <Toolbar count={res.loading ? t('loading') : t('onPage', { n: `${rows.length}${meta?.has_more ? '+' : ''}` })}>
        <SearchBox value={q} onChange={setQ} label={t('searchPayments')} placeholder={t('searchPaymentsPh')} />
        {fixedStatus ? null : (
          <Select
            value={status}
            onChange={(v) => {
              setStatus(v);
              setCursor(null);
            }}
            label={t('colStatus')}
            options={[['', t('allStatuses')], ...(Object.keys(PAYMENT_STATUS_LABELS) as PaymentStatus[]).map((s): [string, string] => [s, PAYMENT_STATUS_LABELS[s]])]}
          />
        )}
        <button type="button" className="btn sm" onClick={res.reload}>
          <Icon name="refresh" size="sm" />
          {t('refresh')}
        </button>
      </Toolbar>
      {target && acting ? (
        <div className="card-b">
          <label className="field full" htmlFor="pay-reason">
            {acting.kind === 'reject' ? t('rejectReason') : t('voidReason')}
            <textarea className="input" id="pay-reason" rows={2} value={reason} onChange={(e) => setReason(e.target.value)} />
          </label>
          <span style={{ display: 'flex', gap: 8, marginTop: 6 }}>
            <button type="button" className="btn sm" onClick={() => setActing(null)}>
              {t('back')}
            </button>
            <button type="button" className="btn sm danger" disabled={busy} onClick={() => void run(target, acting.kind)}>
              {acting.kind === 'reject' ? t('confirmReject') : t('confirmVoid')}
            </button>
          </span>
        </div>
      ) : null}
      {msg ? (
        <div className="card-b err" role="alert">
          {msg}
        </div>
      ) : null}
      {res.error ? (
        <div className="card-b">
          <Note kind="warn" icon="tri" role="alert">
            {t('loadError')} {errorText(res.error)}{' '}
            <button type="button" className="btn sm" onClick={res.reload}>
              {t('retry')}
            </button>
          </Note>
        </div>
      ) : !res.loading && !rows.length ? (
        <EmptyState title={fixedStatus ? t('noVouchers') : t('noPayments')} text={fixedStatus ? t('noVouchersText') : t('noPaymentsText')} />
      ) : (
        <>
          <DataTable columns={columns} rows={rows} rowKey={(p) => p.id} caption={fixedStatus ? t('vouchersToValidate') : t('payments')} />
          <div className="card-b" style={{ display: 'flex', justifyContent: 'flex-end', gap: 8 }}>
            <button type="button" className="btn sm" disabled={res.loading || !meta?.prev_cursor} onClick={() => setCursor(meta?.prev_cursor ?? null)}>
              {t('prev')}
            </button>
            <button type="button" className="btn sm" disabled={res.loading || !meta?.next_cursor} onClick={() => setCursor(meta?.next_cursor ?? null)}>
              {t('next')}
            </button>
          </div>
        </>
      )}
    </section>
  );
}

function PromisesTab() {
  const { t } = useTranslation(NS);
  const { toast } = useApp();
  const can = useCan();
  const canCreate = can('billing.payment_promise.create');
  const canUpdate = can('billing.payment_promise.update');
  const [status, setStatus] = useState('');
  const [cursor, setCursor] = useState<string | null>(null);
  const [q, setQ] = useState('');
  const [qDeb, setQDeb] = useState('');
  const [creating, setCreating] = useState(false);
  const [busy, setBusy] = useState(false);
  useEffect(() => {
    const timer = setTimeout(() => { setCursor(null); setQDeb(q.trim()); }, 300);
    return () => clearTimeout(timer);
  }, [q]);
  const res = useLoad(() => paymentsApi.promises({ filter: { status: status as PaymentPromiseStatus | '' }, q: qDeb || undefined, cursor, size: 25 }), [status, qDeb, cursor]);
  const rows = res.data?.data ?? [];
  const meta = res.data?.meta;

  const resolve = async (p: PaymentPromise, kind: 'kept' | 'broken') => {
    if (!window.confirm(kind === 'kept' ? t('confirmKept') : t('confirmBroken'))) return;
    setBusy(true);
    try {
      await paymentsApi.resolvePromise(p.id, kind, p.version);
      toast(kind === 'kept' ? t('toastKept') : t('toastBroken'), '', kind === 'kept' ? 'ok' : 'warn');
      res.reload();
    } catch (e) {
      toast(t('failed'), errorText(e), 'err');
    } finally {
      setBusy(false);
    }
  };

  const columns: Column<PaymentPromise>[] = [
    { key: 'i', header: t('colInvoice'), className: 'nw', render: (p) => <>{p.invoice?.number ? <a className="rowlink mono" href={href('facturas')}>{p.invoice.number}</a> : <span className="mono">—</span>}<div className="sub">{p.invoice ? INVOICE_STATUS_LABEL(p.invoice.status) : ''}</div></> },
    { key: 'c', header: t('colCustomer'), minWidth: 160, render: (p) => (p.customer ? <a className="rowlink" href={href('cliente', p.customer.id)}>{p.customer.trade_name || p.customer.legal_name}</a> : '—') },
    { key: 'd', header: t('colPromisedDate'), className: 'nw', render: (p) => fDate(p.promised_date) },
    { key: 'a', header: t('colSum'), align: 'r', className: 'nw strong', render: (p) => <span style={NUM}>{p.amount_minor != null && p.currency ? moneyMinor(p.amount_minor, p.currency) : '—'}</span> },
    { key: 's', header: t('colStatus'), render: (p) => <><Chip kind={PROMISE_STATUS[p.status].kind}>{t(`promise_${p.status}`)}</Chip>{p.resolved_at ? <div className="sub">{fDate(p.resolved_at)}</div> : null}</> },
    { key: 'n', header: t('colNotes'), minWidth: 160, render: (p) => p.notes ? <span className="sub">{p.notes}</span> : <span className="sub">—</span> },
    {
      key: 'x', header: t('colActions'), align: 'r',
      render: (p) => (canUpdate && p.status === 'open' ? (
        <span style={{ display: 'inline-flex', gap: 6, justifyContent: 'flex-end' }}>
          <button type="button" className="btn sm primary" disabled={busy} onClick={() => void resolve(p, 'kept')}>{t('promise_kept')}</button>
          <button type="button" className="btn sm danger" disabled={busy} onClick={() => void resolve(p, 'broken')}>{t('promise_broken')}</button>
        </span>
      ) : null),
    },
  ];

  return (
    <section className="card">
      <div className="card-h">
        <h2 style={{ margin: 0, fontSize: 15 }}>{t('promisesTitle')}</h2>
        <span className="sub">{t('promisesSub')}</span>
      </div>
      <Toolbar count={res.loading ? t('loading') : t('onPage', { n: `${rows.length}${meta?.has_more ? '+' : ''}` })}>
        <SearchBox value={q} onChange={setQ} label={t('searchPromises')} placeholder={t('searchPromisesPh')} />
        <Select value={status} onChange={(v) => { setStatus(v); setCursor(null); }} label={t('colStatus')} options={[['', t('all')], ['open', t('filterOpen')], ['kept', t('filterKept')], ['broken', t('filterBroken')]]} />
        {canCreate ? <button type="button" className="btn sm primary" onClick={() => setCreating(true)}><Icon name="plus" size="sm" /> {t('newPromise')}</button> : null}
        <button type="button" className="btn sm" onClick={res.reload}><Icon name="refresh" size="sm" /> {t('refresh')}</button>
      </Toolbar>
      {res.error ? (
        <div className="card-b"><Note kind="warn" icon="tri" role="alert">{t('loadError')} {errorText(res.error)} <button type="button" className="btn sm" onClick={res.reload}>{t('retry')}</button></Note></div>
      ) : !res.loading && !rows.length ? (
        <EmptyState title={t('noPromises')} text={t('noPromisesText')} />
      ) : (
        <>
          <DataTable columns={columns} rows={rows} rowKey={(p) => p.id} caption={t('promisesTitle')} />
          <div className="card-b" style={{ display: 'flex', justifyContent: 'flex-end', gap: 8 }}>
            <button type="button" className="btn sm" disabled={res.loading || !meta?.prev_cursor} onClick={() => setCursor(meta?.prev_cursor ?? null)}>{t('prev')}</button>
            <button type="button" className="btn sm" disabled={res.loading || !meta?.next_cursor} onClick={() => setCursor(meta?.next_cursor ?? null)}>{t('next')}</button>
          </div>
        </>
      )}
      {creating ? <CreatePromiseModal onClose={() => setCreating(false)} onSaved={() => { setCreating(false); res.reload(); }} /> : null}
    </section>
  );
}

const INVOICE_STATUS_LABEL = (s: string): string => (['issued', 'partially_paid', 'overdue'].includes(s) ? tr(`invoice_${s}`) : s);

function CreatePromiseModal({ onClose, onSaved }: { onClose: () => void; onSaved: () => void }) {
  const { t } = useTranslation(NS);
  const { toast } = useApp();
  const [q, setQ] = useState('');
  const [qDeb, setQDeb] = useState('');
  const [picked, setPicked] = useState<Invoice | null>(null);
  const [date, setDate] = useState('');
  const [amount, setAmount] = useState('');
  const [notes, setNotes] = useState('');
  const [busy, setBusy] = useState(false);
  const maxDate = new Date(Date.now() + 30 * 864e5).toISOString().slice(0, 10);
  useEffect(() => {
    const timer = setTimeout(() => setQDeb(q.trim()), 300);
    return () => clearTimeout(timer);
  }, [q]);
  const search = useLoad(() => (qDeb ? paymentsApi.list({ q: qDeb, filter: { has_balance: 'true' }, size: 8 }).then((r) => r.data) : Promise.resolve([] as Invoice[])), [qDeb]);
  const results = search.data ?? [];

  const pick = (inv: Invoice) => {
    setPicked(inv);
    setAmount(String((inv.balance_minor / 100).toFixed(2)));
  };

  async function submit(e: FormEvent) {
    e.preventDefault();
    if (!picked || !date) return;
    setBusy(true);
    try {
      await paymentsApi.createPromise({ invoice_id: picked.id, promised_date: date, amount_minor: amount.trim() ? Math.round(Number(amount) * 100) : null, notes: notes.trim() || null });
      toast(t('promiseSaved'), `${picked.number ?? ''} · ${t('dueOn', { date: fDate(date) })}`);
      onSaved();
    } catch (err) {
      toast(t('saveFailed'), errorText(err), 'err');
    } finally {
      setBusy(false);
    }
  }

  return (
    <Modal open bare onClose={onClose} title={t('newPromiseTitle')} sub={t('newPromiseSub')}>
      <form className="modal-b" onSubmit={(e) => void submit(e)}>
        {picked ? (
          <div className="field full" style={{ display: 'flex', alignItems: 'center', gap: 10, justifyContent: 'space-between' }}>
            <span><b className="mono">{picked.number ?? '—'}</b> · {t('balance', { amount: moneyMinor(picked.balance_minor, picked.currency) })}</span>
            <button type="button" className="btn sm" onClick={() => setPicked(null)}>{t('change')}</button>
          </div>
        ) : (
          <>
            <label className="field full">{t('invoiceWithBalance')}<input className="input" value={q} placeholder={t('searchInvoicePh')} onChange={(e) => setQ(e.target.value)} /></label>
            {qDeb ? (
              search.loading ? <p className="sub">{t('searching')}</p>
              : results.length === 0 ? <p className="sub">{t('noResults', { q: qDeb })}</p>
              : (
                <ul className="rows full">
                  {results.map((inv) => (
                    <li key={inv.id} style={{ display: 'flex', alignItems: 'center', gap: 8 }}>
                      <div className="grow"><b className="mono">{inv.number ?? '—'}</b> <span className="sub">· {INVOICE_STATUS_LABEL(inv.status)}</span><div className="sub">{t('balance', { amount: moneyMinor(inv.balance_minor, inv.currency) })}</div></div>
                      <button type="button" className="btn sm" onClick={() => pick(inv)}>{t('choose')}</button>
                    </li>
                  ))}
                </ul>
              )
            ) : null}
          </>
        )}
        <label className="field">{t('promisedDateReq')}<input required type="date" className="input" value={date} max={maxDate} onChange={(e) => setDate(e.target.value)} /></label>
        <label className="field">{t('amountOptional')}<input className="input" type="number" min={0} step="0.01" value={amount} onChange={(e) => setAmount(e.target.value)} /></label>
        <label className="field full">{t('colNotes')}<textarea className="input" rows={2} value={notes} onChange={(e) => setNotes(e.target.value)} placeholder={t('notesPh')} /></label>
        <Note icon="info">{t('maxTermNote')}</Note>
        <div className="modal-f"><button type="button" className="btn" onClick={onClose}>{t('cancel')}</button><button className="btn primary" disabled={busy || !picked || !date}>{t('savePromise')}</button></div>
      </form>
    </Modal>
  );
}

function AgingTab() {
  const { t } = useTranslation(NS);
  const [cur, setCur] = useState('');
  const res = useLoad(() => paymentsApi.aging({ currency: cur as '' | 'PEN' | 'USD' }), [cur]);
  const rows = res.data?.data ?? [];
  return (
    <section className="card">
      <div className="card-h">
        <h2 style={{ margin: 0, fontSize: 15 }}>{t('aging')}</h2>
        <span className="sub">{t('agingSub')}</span>
      </div>
      <Toolbar count={res.data ? t('asOf', { date: fDate(res.data.meta.as_of) }) : t('loading')}>
        <Select value={cur} onChange={setCur} label={t('currency')} options={[['', t('allCurrencies')], ['PEN', t('soles')], ['USD', t('dollars')]]} />
      </Toolbar>
      {res.error ? (
        <div className="card-b">
          <Note kind="warn" icon="tri" role="alert">
            {errorText(res.error)}
          </Note>
        </div>
      ) : !res.loading && !rows.length ? (
        <EmptyState title={t('noDebt')} />
      ) : (
        <DataTable
          rows={rows}
          rowKey={(r) => `${r.customer_id}-${r.currency}`}
          caption={t('agingCaption')}
          columns={[
            { key: 'c', header: t('colCustomer'), minWidth: 160, render: (r) => (r.customer ? <a className="rowlink" href={href('cliente', r.customer.id)}>{displayName(r.customer)}</a> : '—') },
            { key: 'm', header: t('currency'), render: (r) => r.currency },
            ...BUCKETS.map((b) => ({ key: b, header: AGING_LABELS[b], align: 'r' as const, className: 'nw', render: (r: (typeof rows)[number]) => (r.buckets[b] ? <span style={NUM}>{moneyMinor(r.buckets[b], r.currency)}</span> : <span className="sub">—</span>) })),
            { key: 't', header: t('colTotal'), align: 'r', className: 'nw strong', render: (r) => <span style={NUM}>{moneyMinor(r.total_minor, r.currency)}</span> },
            { key: 'u', header: t('colLastPayment'), className: 'nw', render: (r) => fDate(r.last_payment_at) },
          ]}
        />
      )}
      {res.data?.meta.totals.length ? (
        <div className="card-b" style={{ display: 'flex', flexWrap: 'wrap', gap: 8, justifyContent: 'flex-end', alignItems: 'center' }}>
          {res.data.meta.totals.map((tot) => (
            <span key={tot.currency} style={{ display: 'inline-flex', gap: 6, alignItems: 'center', ...NUM }}>
              <Chip kind="info">{t('totalCurrency', { currency: tot.currency })} {moneyMinor(tot.total_minor, tot.currency)}</Chip>
              <Chip kind={tot.overdue_minor > 0 ? 'danger' : 'ok'}>{t('overdueLabel')} {moneyMinor(tot.overdue_minor, tot.currency)}</Chip>
            </span>
          ))}
        </div>
      ) : null}
    </section>
  );
}

const DUNNING_ACTIONS = ['send_notice', 'create_finance_task', 'suspend_service', 'issue_debit_note', 'terminate_service', 'deactivate'];
const dunningActionLabel = (a: string): string => (DUNNING_ACTIONS.includes(a) ? tr(`action_${a}`) : a);
const offsetLabel = (d: number) => (d === 0 ? tr('offsetDue') : d < 0 ? i18n.t(`${NS}:offsetBefore`, { n: -d }) : i18n.t(`${NS}:offsetAfter`, { n: d }));
const CHANNELS = ['email', 'portal', 'whatsapp', 'phone'];
const channelLabel = (c: string): string => (CHANNELS.includes(c) ? tr(`channel_${c}`) : c);
const isHardAction = (a: string) => a === 'suspend_service' || a === 'terminate_service' || a === 'deactivate';

/** Secuencia de avisos por comprobante (maestro-detalle): la línea de dunning de la factura seleccionada. */
function NoticesTab() {
  const { t } = useTranslation(NS);
  const res = useLoad(() => paymentsApi.dunningEvents(), []);
  const rows = res.data ?? [];
  const groups = useMemo(() => {
    const map = new Map<string, { invoice_id: string; invoice_number: string; customer_name: string; events: DunningEvent[] }>();
    for (const e of rows) {
      if (!map.has(e.invoice_id)) map.set(e.invoice_id, { invoice_id: e.invoice_id, invoice_number: e.invoice_number ?? '—', customer_name: e.customer_name, events: [] });
      map.get(e.invoice_id)!.events.push(e);
    }
    return [...map.values()].map((g) => ({ ...g, events: g.events.slice().sort((a, b) => a.scheduled_for.localeCompare(b.scheduled_for)) }));
  }, [rows]);
  const [sel, setSel] = useState<string | null>(null);
  const selected = groups.find((g) => g.invoice_id === sel) ?? groups[0];

  return (
    <section className="card">
      <div className="card-h">
        <h2 style={{ margin: 0, fontSize: 15 }}>{t('sequenceTitle')}</h2>
        <span className="sub">{t('sequenceSub')}</span>
      </div>
      <div className="card-b"><Note icon="info">{t('sequenceNote')}</Note></div>
      {res.error ? <div className="card-b"><Note kind="warn" icon="tri" role="alert">{errorText(res.error)} <button className="btn sm" type="button" onClick={res.reload}>{t('retry')}</button></Note></div>
        : !res.loading && !groups.length ? <EmptyState title={t('noNotices')} text={t('noNoticesText')} />
          : (
            <div style={{ display: 'grid', gridTemplateColumns: 'minmax(220px, 300px) minmax(0, 1fr)', gap: 0, borderTop: '1px solid var(--outline-variant, rgba(0,0,0,.08))' }}>
              <div style={{ borderRight: '1px solid var(--outline-variant, rgba(0,0,0,.08))', maxHeight: 520, overflowY: 'auto' }}>
                {groups.map((g) => {
                  const active = selected?.invoice_id === g.invoice_id;
                  const last = g.events[g.events.length - 1];
                  return <button key={g.invoice_id} type="button" onClick={() => setSel(g.invoice_id)} aria-current={active ? 'true' : undefined}
                    style={{ width: '100%', textAlign: 'left', padding: '10px 14px', display: 'grid', gap: 2, background: active ? 'var(--surface-container-high, rgba(0,0,0,.05))' : 'transparent', borderLeft: active ? '3px solid var(--primary, #0f7a4f)' : '3px solid transparent' }}>
                    <strong style={{ fontSize: 13 }}>{g.customer_name}</strong>
                    <span className="sub mono">{g.invoice_number} · {t(g.events.length === 1 ? 'stageOne' : 'stageMany', { n: g.events.length })}</span>
                    {last ? <span className="sub">{t('lastStage')} {fDate(last.scheduled_for)} · {dunningStatusLabel(last.status)}</span> : null}
                  </button>;
                })}
              </div>
              <div style={{ padding: 16 }}>
                {selected ? <>
                  <div style={{ marginBottom: 12 }}><strong>{selected.customer_name}</strong> <span className="sub mono">· {selected.invoice_number}</span></div>
                  <ol style={{ listStyle: 'none', margin: 0, padding: 0, display: 'grid', gap: 12 }}>
                    {selected.events.map((e) => {
                      const hard = isHardAction(e.action);
                      const pending = e.detail.delivery === 'pending_channel';
                      const dot = e.status === 'failed' ? 'var(--danger-text)' : hard ? 'var(--danger-text)' : e.status === 'done' ? 'var(--ok-text, #137a3f)' : 'var(--muted)';
                      const chans = (e.detail.channels ?? []).map((c) => channelLabel(c)).join(' + ');
                      return <li key={e.id} style={{ display: 'flex', gap: 12, alignItems: 'flex-start' }}>
                        <span aria-hidden style={{ marginTop: 5, width: 11, height: 11, borderRadius: '50%', flex: '0 0 auto', background: e.status === 'done' ? dot : 'transparent', border: `2px solid ${dot}` }} />
                        <div style={{ flex: 1, minWidth: 0 }}>
                          <div style={{ display: 'flex', justifyContent: 'space-between', gap: 8, flexWrap: 'wrap' }}>
                            <strong>{dunningActionLabel(e.action)}</strong>
                            <small className="sub">{fDate(e.scheduled_for)}</small>
                          </div>
                          <small className="sub">{offsetLabel(e.detail.offset_days ?? 0)}{chans ? ` · ${chans}` : ''}{e.detail.recipient ? ` · ${e.detail.recipient}` : ''}</small>
                          <div style={{ marginTop: 3 }}><Chip kind={pending ? 'warn' : e.status === 'failed' ? 'danger' : e.status === 'done' ? 'ok' : ''}>{pending ? t('pendingDelivery') : dunningStatusLabel(e.status)}</Chip></div>
                        </div>
                      </li>;
                    })}
                  </ol>
                </> : <EmptyState title={t('pickInvoice')} text={t('pickInvoiceText')} />}
              </div>
            </div>
          )}
    </section>
  );
}
