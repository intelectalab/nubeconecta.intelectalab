/**
 * P-BIL-01 · Comprobantes contra la API real (franja MVP): listado con filtros y cursor,
 * ficha con líneas, IGV, total, estado SUNAT (simulado con HUB_EINVOICE_DRIVER=fake),
 * emisión del borrador, descarga del comprobante imprimible y anulación según permisos.
 *
 * Se usa como vista #facturas[/<uuid>] y embebida en la ficha del cliente (`customerId`).
 * Pagos: ficha con los pagos aplicados y «Registrar pago» (cobranza/PaymentForm).
 */
import { useCreateIntent } from '../../../app/useCreateIntent';
import { useEffect, useMemo, useRef, useState } from 'react';
import { useTranslation } from 'react-i18next';
import i18n from '../../../i18n';
import { CREDIT_NOTE_REASONS, CREDIT_NOTE_TOTAL_REASONS, DEBIT_NOTE_REASONS, FISCAL_STATUS_LABELS, INVOICE_STATUS_LABELS, INVOICE_TYPE_LABELS, isProblem, newIdempotencyKey, type Customer, type FiscalStatus, type Invoice, type InvoiceFilters, type InvoiceType, type ManualInvoiceInput, type NoteInput } from '@hub/api';
import { useApp } from '../../../app/context';
import { useViewState } from '../../../app/storage';
import { href } from '../../../app/routeMeta';
import { DataTable, type Column } from '../../../components/DataTable';
import { Icon } from '../../../components/Icon';
import { Modal, Sheet } from '../../../components/Modal';
import { Chip, EmptyState, Kv, Note, PageHead, SearchBox, Select, StatLine, Toolbar } from '../../../components/ui';
import { filterParam, parseFilterParam } from '../../../app/filterParam';
import { displayName, downloadBlob, errorText, fDate, fDateTime, isUuid, moneyMinor, useCan, useLoad } from '../clientes/shared';
import { FISCAL_CHIP, INVOICE_CHIP, invoiceNumber, invoicesApi, MVP_INVOICE_STATUSES } from './shared';
import { CustomerSearch } from '../clientes/CustomerSearch';
import PaymentForm from '../cobranza/PaymentForm';
import { paymentChip } from '../cobranza/shared';
import { paymentStatusLabel } from '@hub/api';

const NS = 'invoice-list';
i18n.addResourceBundle('es', NS, {
  providerNubefact: 'Nubefact',
  providerOwn: 'SaaS de facturación propio',
  providerFake: 'Simulador',
  colDocument: 'Comprobante',
  customer: 'Cliente',
  issueDate: 'Emisión',
  status: 'Estado',
  total: 'Total',
  balance: 'Saldo',
  sub: 'Comprobantes electrónicos generados al aprobar pedidos y en cada renovación.',
  newInvoice: 'Nueva factura',
  balanceNote: 'El saldo es lo pendiente tras los pagos validados. Abra un comprobante para registrar un pago; los vouchers del portal se validan en Cobranza.',
  statDocuments: 'Comprobantes',
  statDrafts: 'Borradores',
  statIssued: 'Emitidas',
  statOverdue: 'Vencidas',
  statPaid: 'Pagadas',
  loading: 'Cargando…',
  onPage: '{{n}} en esta página',
  searchLabel: 'Buscar comprobantes',
  searchPh: 'Número, cliente o RUC',
  type: 'Tipo',
  allTypes: 'Todos los tipos',
  allStatuses: 'Todos los estados',
  fiscalStatus: 'Estado SUNAT',
  fiscalAll: 'SUNAT: todos',
  currency: 'Moneda',
  allCurrencies: 'Todas las monedas',
  soles: 'Soles',
  dollars: 'Dólares',
  issuedFrom: 'Emitido desde',
  issuedTo: 'hasta',
  sort: 'Orden',
  sortNewest: 'Más recientes',
  sortOldest: 'Más antiguos',
  sortIssue: 'Emisión reciente',
  sortTotal: 'Mayor total',
  sortNumber: 'Número',
  loadError: 'No se pudo cargar el listado:',
  retry: 'Reintentar',
  emptyFilteredTitle: 'Sin comprobantes que coincidan',
  emptyTitle: 'Aún no hay comprobantes',
  emptyFilteredText: 'Ajuste los filtros.',
  emptyText: 'El comprobante se genera en borrador al aprobar un pedido.',
  clearFilters: 'Limpiar filtros',
  caption: 'Comprobantes',
  prev: 'Anterior',
  next: 'Siguiente',
  voidReasonRequired: 'Indique el motivo de la anulación (mínimo 3 caracteres).',
  toastIssued: 'Comprobante emitido',
  toastVoided: 'Comprobante anulado',
  toastVoidSent: 'Anulación enviada a SUNAT',
  draftFile: 'borrador-',
  toastSending: 'Envío en curso',
  toastSendingText: 'La respuesta de SUNAT aparecerá aquí en unos segundos.',
  fileNotReady: 'Ese archivo aún no está disponible. Vuelva a intentarlo en unos minutos.',
  preview: 'Previsualizar',
  download: 'Descargar',
  resendRejected: 'Reenviar a SUNAT',
  resendCheck: 'Consultar o reenviar',
  creditNote: 'Nota de crédito',
  debitNote: 'Nota de débito',
  voidAction: 'Anular',
  processing: 'Procesando…',
  issueDocument: 'Emitir comprobante',
  dueDate: 'Vencimiento',
  origin: 'Origen',
  originOrder: 'Pedido',
  originRenewal: 'Renovación',
  lines: 'Líneas',
  linesCaption: 'Líneas del comprobante',
  description: 'Descripción',
  period: 'Periodo',
  qty: 'Cant.',
  unitPriceShort: 'P. unit.',
  subtotal: 'Subtotal',
  discount: 'Descuento',
  taxExport: 'IGV (exportación)',
  pendingBalance: 'Saldo pendiente',
  sunatResponse: 'Respuesta SUNAT',
  simulated: 'SIMULACIÓN: respuesta del conector de prueba, sin validez ante SUNAT.',
  voidPending: 'Anulación en espera: SUNAT aún no la confirma. El comprobante sigue vigente hasta entonces.',
  voidRejected: 'SUNAT no aceptó la anulación: {{message}}',
  lateSend: 'Se envió fuera del plazo configurado. Consúltelo con su contador.',
  provider: 'Proveedor',
  code: 'Código',
  message: 'Mensaje',
  reference: 'Referencia',
  cdr: 'Constancia (CDR)',
  draftCheckout: 'Compra en línea sin pagar. Se emite sola cuando se confirma el pago; no la emita a mano salvo que ya haya cobrado por otro medio.',
  draftNote: 'Borrador: al emitirlo se asigna serie y correlativo y se envía a SUNAT.',
  voidedOn: 'Anulado el {{date}}',
  payments: 'Pagos',
  paymentsCaption: 'Pagos del comprobante',
  date: 'Fecha',
  method: 'Medio',
  applied: 'Aplicado',
  recordPayment: 'Registrar pago',
  voidReason: 'Motivo de la anulación *',
  back: 'Volver',
  confirmVoid: 'Confirmar anulación',
  toastNote: 'Nota emitida',
  newCreditNote: 'Nueva nota de crédito',
  newDebitNote: 'Nueva nota de débito',
  noteSub: 'Sobre {{doc}} · {{currency}}',
  cancel: 'Cancelar',
  issuing: 'Emitiendo…',
  issueNote: 'Emitir nota',
  noteReason: 'Motivo (SUNAT)',
  noteSupport: 'Sustento *',
  noteSupportPh: 'Explique el motivo de la nota',
  totalNoteBefore: 'Este motivo acredita el',
  totalNoteWord: 'total',
  totalNoteAfter: 'del comprobante ({{amount}}) con sus mismas líneas. Si no tiene pagos aplicados, el comprobante quedará anulado.',
  unitPrice: 'P. unitario',
  lineDescriptionAria: 'Descripción de la línea {{n}}',
  lineQtyAria: 'Cantidad de la línea {{n}}',
  linePriceAria: 'Precio unitario de la línea {{n}}',
  lineRemoveAria: 'Quitar la línea {{n}}',
  addLine: 'Agregar línea',
  subtotalNoTax: 'Subtotal (sin IGV):',
  noteTotalsHint: 'El IGV y el total definitivos los calcula el sistema según el tratamiento tributario del comprobante corregido.',
  previewTitle: 'Previsualización · {{name}}',
  previewFrame: 'Comprobante {{name}}',
  print: 'Imprimir',
  close: 'Cerrar',
  toastDraftSaved: 'Borrador guardado',
  manualSub: 'Factura o boleta manual con líneas libres',
  saving: 'Guardando…',
  saveDraft: 'Guardar borrador',
  issue: 'Emitir',
  docType: 'Tipo de comprobante',
  typeInvoice: 'Factura',
  typeReceipt: 'Boleta',
  solesSymbol: 'Soles (S/)',
  dollarsSymbol: 'Dólares ($)',
  treatment: 'Tratamiento',
  taxed: 'Gravado (IGV)',
  export: 'Exportación (sin IGV)',
  optional: '(opcional)',
  notes: 'Notas',
  manualTotalsHint: 'El IGV y el total definitivos los calcula el sistema al guardar según el tratamiento tributario.',
}, true, true);
i18n.addResourceBundle('en', NS, {
  providerNubefact: 'Nubefact',
  providerOwn: 'Own invoicing SaaS',
  providerFake: 'Simulator',
  colDocument: 'Document',
  customer: 'Customer',
  issueDate: 'Issue date',
  status: 'Status',
  total: 'Total',
  balance: 'Balance',
  sub: 'Electronic invoices and receipts created when orders are approved and on each renewal.',
  newInvoice: 'New invoice',
  balanceNote: 'The balance is what remains after validated payments. Open a document to record a payment; vouchers sent from the portal are validated in Collections.',
  statDocuments: 'Documents',
  statDrafts: 'Drafts',
  statIssued: 'Issued',
  statOverdue: 'Overdue',
  statPaid: 'Paid',
  loading: 'Loading…',
  onPage: '{{n}} on this page',
  searchLabel: 'Search documents',
  searchPh: 'Number, customer or RUC',
  type: 'Type',
  allTypes: 'All types',
  allStatuses: 'All statuses',
  fiscalStatus: 'SUNAT status',
  fiscalAll: 'SUNAT: all',
  currency: 'Currency',
  allCurrencies: 'All currencies',
  soles: 'Soles',
  dollars: 'US dollars',
  issuedFrom: 'Issued from',
  issuedTo: 'to',
  sort: 'Sort',
  sortNewest: 'Newest',
  sortOldest: 'Oldest',
  sortIssue: 'Recently issued',
  sortTotal: 'Highest total',
  sortNumber: 'Number',
  loadError: 'The list could not be loaded:',
  retry: 'Retry',
  emptyFilteredTitle: 'No matching documents',
  emptyTitle: 'No documents yet',
  emptyFilteredText: 'Adjust the filters.',
  emptyText: 'A draft document is created when an order is approved.',
  clearFilters: 'Clear filters',
  caption: 'Documents',
  prev: 'Previous',
  next: 'Next',
  voidReasonRequired: 'Enter the reason for voiding (at least 3 characters).',
  toastIssued: 'Document issued',
  toastVoided: 'Document voided',
  toastVoidSent: 'Void request sent to SUNAT',
  draftFile: 'draft-',
  toastSending: 'Sending',
  toastSendingText: 'The SUNAT response will appear here in a few seconds.',
  fileNotReady: 'That file is not available yet. Try again in a few minutes.',
  preview: 'Preview',
  download: 'Download',
  resendRejected: 'Resend to SUNAT',
  resendCheck: 'Check or resend',
  creditNote: 'Credit note',
  debitNote: 'Debit note',
  voidAction: 'Void',
  processing: 'Processing…',
  issueDocument: 'Issue document',
  dueDate: 'Due date',
  origin: 'Source',
  originOrder: 'Order',
  originRenewal: 'Renewal',
  lines: 'Lines',
  linesCaption: 'Document lines',
  description: 'Description',
  period: 'Period',
  qty: 'Qty',
  unitPriceShort: 'Unit price',
  subtotal: 'Subtotal',
  discount: 'Discount',
  taxExport: 'IGV (export)',
  pendingBalance: 'Outstanding balance',
  sunatResponse: 'SUNAT response',
  simulated: 'SIMULATION: response from the test connector, not valid with SUNAT.',
  voidPending: 'Void pending: SUNAT has not confirmed it yet. The document remains valid until then.',
  voidRejected: 'SUNAT did not accept the void request: {{message}}',
  lateSend: 'It was sent after the configured deadline. Check with your accountant.',
  provider: 'Provider',
  code: 'Code',
  message: 'Message',
  reference: 'Reference',
  cdr: 'Receipt (CDR)',
  draftCheckout: 'Unpaid online purchase. It is issued automatically once payment is confirmed; do not issue it by hand unless you have already collected payment another way.',
  draftNote: 'Draft: issuing it assigns the series and number and sends it to SUNAT.',
  voidedOn: 'Voided on {{date}}',
  payments: 'Payments',
  paymentsCaption: 'Document payments',
  date: 'Date',
  method: 'Method',
  applied: 'Applied',
  recordPayment: 'Record payment',
  voidReason: 'Reason for voiding *',
  back: 'Back',
  confirmVoid: 'Confirm void',
  toastNote: 'Note issued',
  newCreditNote: 'New credit note',
  newDebitNote: 'New debit note',
  noteSub: 'On {{doc}} · {{currency}}',
  cancel: 'Cancel',
  issuing: 'Issuing…',
  issueNote: 'Issue note',
  noteReason: 'Reason (SUNAT)',
  noteSupport: 'Justification *',
  noteSupportPh: 'Explain the reason for the note',
  totalNoteBefore: 'This reason credits the',
  totalNoteWord: 'total',
  totalNoteAfter: 'amount of the document ({{amount}}) with the same lines. If no payments have been applied, the document will be voided.',
  unitPrice: 'Unit price',
  lineDescriptionAria: 'Description of line {{n}}',
  lineQtyAria: 'Quantity of line {{n}}',
  linePriceAria: 'Unit price of line {{n}}',
  lineRemoveAria: 'Remove line {{n}}',
  addLine: 'Add line',
  subtotalNoTax: 'Subtotal (excl. IGV):',
  noteTotalsHint: 'The final IGV and total are calculated by the system according to the tax treatment of the document being corrected.',
  previewTitle: 'Preview · {{name}}',
  previewFrame: 'Document {{name}}',
  print: 'Print',
  close: 'Close',
  toastDraftSaved: 'Draft saved',
  manualSub: 'Manual invoice or receipt with free-form lines',
  saving: 'Saving…',
  saveDraft: 'Save draft',
  issue: 'Issue',
  docType: 'Document type',
  typeInvoice: 'Invoice',
  typeReceipt: 'Receipt',
  solesSymbol: 'Soles (S/)',
  dollarsSymbol: 'US dollars ($)',
  treatment: 'Tax treatment',
  taxed: 'Taxed (IGV)',
  export: 'Export (no IGV)',
  optional: '(optional)',
  notes: 'Notes',
  manualTotalsHint: 'The final IGV and total are calculated by the system on save according to the tax treatment.',
}, true, true);

const PER = 25;
const EINVOICE_PROVIDER: Record<string, string> = { nubefact: 'providerNubefact', own: 'providerOwn', own_einvoice: 'providerOwn', fake: 'providerFake' };
const TYPES: InvoiceType[] = ['invoice', 'receipt'];
const FISCALS: FiscalStatus[] = ['not_applicable', 'pending', 'accepted', 'rejected', 'voided'];

export default function InvoiceList({ param, customerId }: { param?: string | null; customerId?: string }) {
  const { t } = useTranslation(NS);
  const { t: tc } = useTranslation();
  const embedded = !!customerId;
  const ns = embedded ? `fac.c.${customerId}` : 'fac.api';
  const [q, setQ] = useViewState(`${ns}.q`, '');
  const [st, setSt] = useViewState(`${ns}.st`, '');
  const [type, setType] = useViewState(`${ns}.type`, '');
  const [fiscal, setFiscal] = useViewState(`${ns}.fiscal`, '');
  const [cur, setCur] = useViewState(`${ns}.cur`, '');
  const [from, setFrom] = useViewState(`${ns}.from`, '');
  const [to, setTo] = useViewState(`${ns}.to`, '');
  const [sort, setSort] = useViewState(`${ns}.sort`, '-created_at');
  const [cursor, setCursor] = useState<string | null>(null);
  const [openId, setOpenId] = useState<string | null>(isUuid(param) ? param : null);
  const [creating, setCreating] = useState(false);
  useCreateIntent('billing.invoice.create', () => setCreating(true));
  const can = useCan();
  const canCreate = can('billing.invoice.create');

  // #facturas/<uuid> abre la ficha; un token f~ aplica el filtro de un tile; otro texto se usa como búsqueda.
  useEffect(() => {
    if (!param) return;
    const f = parseFilterParam(param);
    if (f) {
      setSt(f.st ?? '');
      setFiscal(f.fiscal ?? '');
      setOpenId(null);
      setCursor(null);
      return;
    }
    if (isUuid(param)) setOpenId(param);
    else setQ(param);
    setCursor(null);
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [param]);

  const filter = useMemo<InvoiceFilters>(
    () => ({ status: st as InvoiceFilters['status'], type: type as InvoiceFilters['type'], fiscal_status: fiscal as InvoiceFilters['fiscal_status'], currency: cur as InvoiceFilters['currency'], customer_id: customerId, issued_from: from || undefined, issued_to: to || undefined }),
    [st, type, fiscal, cur, customerId, from, to],
  );
  const res = useLoad(() => invoicesApi.list({ q: q.trim() || undefined, filter, sort, cursor, size: PER }), [q, filter, sort, cursor]);
  const rows = res.data?.data ?? [];
  const meta = res.data?.meta;
  const filtered = !!(q || st || type || fiscal || cur || from || to);
  const summary = useLoad(() => (embedded ? Promise.resolve(null) : invoicesApi.summary()), [embedded]);
  const s = summary.data;
  const reloadList = () => { res.reload(); summary.reload(); };

  const upd = (f: (v: string) => void) => (v: string) => {
    f(v);
    setCursor(null);
  };
  const clear = () => {
    [setQ, setSt, setType, setFiscal, setCur, setFrom, setTo].forEach((f) => f(''));
    setCursor(null);
  };

  const columns: Column<Invoice>[] = [
    {
      key: 'n',
      header: t('colDocument'),
      className: 'nw',
      render: (i) => (
        <>
          <button type="button" className="rowlink mono" style={{ background: 'none', border: 0, padding: 0, cursor: 'pointer' }} onClick={() => setOpenId(i.id)}>
            {invoiceNumber(i)}
          </button>
          <div className="sub">{INVOICE_TYPE_LABELS[i.type]}</div>
        </>
      ),
    },
    ...(embedded
      ? []
      : [
          {
            key: 'c',
            header: t('customer'),
            minWidth: 180,
            render: (i: Invoice) =>
              i.customer ? (
                <>
                  <a className="rowlink" href={href('cliente', i.customer.id)}>
                    {displayName(i.customer)}
                  </a>
                  <div className="sub mono">{i.customer.code}</div>
                </>
              ) : (
                '—'
              ),
          },
        ]),
    { key: 'e', header: t('issueDate'), className: 'nw', render: (i) => fDate(i.issue_date) },
    { key: 's', header: t('status'), render: (i) => <Chip kind={INVOICE_CHIP[i.status]}>{INVOICE_STATUS_LABELS[i.status]}</Chip> },
    { key: 'f', header: 'SUNAT', render: (i) => <Chip kind={FISCAL_CHIP[i.fiscal_status]}>{FISCAL_STATUS_LABELS[i.fiscal_status]}</Chip> },
    { key: 't', header: t('total'), align: 'r', className: 'nw strong', render: (i) => moneyMinor(i.total_minor, i.currency) },
    { key: 'b', header: t('balance'), align: 'r', className: 'nw', render: (i) => moneyMinor(i.balance_minor, i.currency) },
  ];

  return (
    <>
      {embedded ? null : (
        <PageHead
          crumbs={[[tc('nav.groups.Finanzas'), 'facturas'], [tc('nav.routes.facturas')]]}
          title={tc('nav.routes.facturas')}
          sub={t('sub')}
          actions={
            canCreate ? (
              <button type="button" className="btn primary" onClick={() => setCreating(true)}>
                <Icon name="plus" size="sm" />
                {t('newInvoice')}
              </button>
            ) : undefined
          }
        />
      )}
      {embedded && canCreate ? (
        <div style={{ display: 'flex', justifyContent: 'flex-end', marginBottom: 8 }}>
          <button type="button" className="btn sm primary" onClick={() => setCreating(true)}>
            <Icon name="plus" size="sm" />
            {t('newInvoice')}
          </button>
        </div>
      ) : null}
      {canCreate ? (
        <ManualInvoiceForm
          open={creating}
          onClose={() => setCreating(false)}
          presetCustomerId={customerId}
          canIssue={can('billing.invoice.issue')}
          onSaved={(inv) => {
            setCreating(false);
            reloadList();
            setOpenId(inv.id);
          }}
        />
      ) : null}
      {embedded ? null : (
        <Note icon="info" style={{ marginBottom: 12 }}>
          {t('balanceNote')}
        </Note>
      )}
      {embedded || !s ? null : (
        <StatLine
          items={[
            { label: t('statDocuments'), value: s.total, to: 'facturas', param: filterParam({}) },
            { label: t('statDrafts'), value: s.draft, to: 'facturas', param: filterParam({ st: 'draft' }) },
            { label: t('statIssued'), value: s.issued, tone: 'info', to: 'facturas', param: filterParam({ st: 'issued' }) },
            { label: t('statOverdue'), value: s.overdue, tone: 'danger', to: 'facturas', param: filterParam({ st: 'overdue' }) },
            { label: t('statPaid'), value: s.paid, tone: 'ok', to: 'facturas', param: filterParam({ st: 'paid' }) },
          ]}
        />
      )}
      <section className="card">
        <Toolbar count={res.loading ? t('loading') : t('onPage', { n: `${rows.length}${meta?.has_more ? '+' : ''}` })}>
          {embedded ? null : <SearchBox value={q} onChange={upd(setQ)} label={t('searchLabel')} placeholder={t('searchPh')} />}
          <Select value={type} onChange={upd(setType)} label={t('type')} options={[['', t('allTypes')], ...TYPES.map((v): [string, string] => [v, INVOICE_TYPE_LABELS[v]])]} />
          <Select value={st} onChange={upd(setSt)} label={t('status')} options={[['', t('allStatuses')], ...MVP_INVOICE_STATUSES.map((s): [string, string] => [s, INVOICE_STATUS_LABELS[s]])]} />
          <Select value={fiscal} onChange={upd(setFiscal)} label={t('fiscalStatus')} options={[['', t('fiscalAll')], ...FISCALS.map((s): [string, string] => [s, FISCAL_STATUS_LABELS[s]])]} />
          <Select value={cur} onChange={upd(setCur)} label={t('currency')} options={[['', t('allCurrencies')], ['PEN', t('soles')], ['USD', t('dollars')]]} />
          <label className="sub" style={{ display: 'inline-flex', gap: 4, alignItems: 'center' }}>
            {t('issuedFrom')}
            <input className="input" type="date" value={from} onChange={(e) => upd(setFrom)(e.target.value)} />
          </label>
          <label className="sub" style={{ display: 'inline-flex', gap: 4, alignItems: 'center' }}>
            {t('issuedTo')}
            <input className="input" type="date" value={to} onChange={(e) => upd(setTo)(e.target.value)} />
          </label>
          <Select value={sort} onChange={upd(setSort)} label={t('sort')} options={[['-created_at', t('sortNewest')], ['created_at', t('sortOldest')], ['-issue_date', t('sortIssue')], ['-total_minor', t('sortTotal')], ['number', t('sortNumber')]]} />
        </Toolbar>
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
          <EmptyState
            title={filtered ? t('emptyFilteredTitle') : t('emptyTitle')}
            text={filtered ? t('emptyFilteredText') : t('emptyText')}
            action={
              filtered ? (
                <button type="button" className="btn sm" onClick={clear}>
                  {t('clearFilters')}
                </button>
              ) : undefined
            }
          />
        ) : (
          <>
            <DataTable columns={columns} rows={rows} rowKey={(i) => i.id} caption={t('caption')} />
            <div className="card-b" style={{ display: 'flex', justifyContent: 'flex-end', gap: 8 }}>
              <button type="button" className="btn sm" disabled={res.loading || !meta?.prev_cursor} onClick={() => setCursor(meta?.prev_cursor ?? null)}>
                <Icon name="cl" size="sm" />
                {t('prev')}
              </button>
              <button type="button" className="btn sm" disabled={res.loading || !meta?.next_cursor} onClick={() => setCursor(meta?.next_cursor ?? null)}>
                {t('next')}
                <Icon name="cr" size="sm" />
              </button>
            </div>
          </>
        )}
      </section>
      {openId ? <InvoiceSheet id={openId} onClose={() => setOpenId(null)} onChanged={reloadList} /> : null}
    </>
  );
}

/** Ficha del comprobante: líneas, IGV, total, respuesta SUNAT, descarga, emisión y anulación. */
export function InvoiceSheet({ id, onClose, onChanged }: { id: string; onClose: () => void; onChanged?: () => void }) {
  const { t } = useTranslation(NS);
  const { toast } = useApp();
  const can = useCan();
  const res = useLoad(() => invoicesApi.get(id), [id]);
  const [busy, setBusy] = useState(false);
  const [voiding, setVoiding] = useState(false);
  const [reason, setReason] = useState('');
  const [msg, setMsg] = useState<string | null>(null);
  const [paying, setPaying] = useState(false);
  const [preview, setPreview] = useState(false);
  const [noteKind, setNoteKind] = useState<'credit_note' | 'debit_note' | null>(null);
  const idem = useRef({ issue: newIdempotencyKey(), void: newIdempotencyKey() });
  const i = res.data;

  const run = async (kind: 'issue' | 'void') => {
    if (!i) return;
    if (kind === 'void' && reason.trim().length < 3) {
      setMsg(t('voidReasonRequired'));
      return;
    }
    setBusy(true);
    setMsg(null);
    try {
      const next = kind === 'issue' ? await invoicesApi.issue(i.id, i.version, idem.current.issue) : await invoicesApi.void(i.id, reason.trim(), i.version, idem.current.void);
      idem.current[kind] = newIdempotencyKey();
      res.setData(next);
      setVoiding(false);
      toast(kind === 'issue' ? t('toastIssued') : next.status === 'void' ? t('toastVoided') : t('toastVoidSent'), `${invoiceNumber(next)} · ${FISCAL_STATUS_LABELS[next.fiscal_status]}`, kind === 'issue' ? 'ok' : 'warn');
      onChanged?.();
    } catch (e) {
      if (isProblem(e) && e.status >= 400 && e.status < 500) idem.current[kind] = newIdempotencyKey();
      setMsg(errorText(e));
      if (isProblem(e) && e.code === 'version_conflict') res.reload();
    } finally {
      setBusy(false);
    }
  };

  const download = async () => {
    if (!i) return;
    setMsg(null);
    try {
      downloadBlob(await invoicesApi.documentPdf(i.id), `${i.number ?? t('draftFile') + i.id.slice(0, 8)}.pdf`);
    } catch (e) {
      setMsg(errorText(e));
    }
  };

  const resend = async () => {
    if (!i) return;
    setBusy(true);
    setMsg(null);
    try {
      await invoicesApi.retryEInvoice(i.id);
      toast(t('toastSending'), t('toastSendingText'));
      res.reload();
      onChanged?.();
    } catch (e) {
      setMsg(errorText(e));
    } finally {
      setBusy(false);
    }
  };

  const file = async (kind: 'xml' | 'cdr') => {
    if (!i) return;
    setMsg(null);
    try {
      downloadBlob(await invoicesApi.einvoiceFile(i.id, kind), kind === 'xml' ? `${i.number}.xml` : `${i.number}-cdr.zip`);
    } catch (e) {
      setMsg(isProblem(e) && e.status === 404 ? t('fileNotReady') : errorText(e));
    }
  };

  const voidPending = !!i?.einvoice?.void_pending;
  const canResend = !!i && i.status !== 'draft' && i.status !== 'void' && !voidPending && (i.fiscal_status === 'pending' || i.fiscal_status === 'rejected') && can('billing.invoice.issue');
  const canIssue = !!i && i.status === 'draft' && can('billing.invoice.issue');
  // Igual que InvoiceService::void: emitido, sin pagos aplicados y con respuesta de SUNAT.
  const canVoid = !!i && i.status === 'issued' && i.balance_minor === i.total_minor && i.fiscal_status !== 'pending' && !voidPending && can('billing.invoice.void');
  // Igual que NoteService::assertCorrectable: nota sobre factura/boleta emitida (no rechazada ni dada de baja).
  const canNote =
    !!i &&
    (i.type === 'invoice' || i.type === 'receipt') &&
    ['issued', 'partially_paid', 'paid', 'overdue'].includes(i.status) &&
    i.fiscal_status !== 'rejected' &&
    i.fiscal_status !== 'voided' &&
    can('billing.invoice.create');
  const lines = i?.items ?? [];

  return (
    <Sheet
      open
      onClose={onClose}
      title={i ? `${INVOICE_TYPE_LABELS[i.type]} ${invoiceNumber(i)}` : t('colDocument')}
      sub={
        i ? (
          <>
            <Chip kind={INVOICE_CHIP[i.status]}>{INVOICE_STATUS_LABELS[i.status]}</Chip> <Chip kind={FISCAL_CHIP[i.fiscal_status]}>{FISCAL_STATUS_LABELS[i.fiscal_status]}</Chip>
          </>
        ) : undefined
      }
      footer={
        i ? (
          <>
            <button type="button" className="btn" onClick={() => setPreview(true)}>
              <Icon name="eye" size="sm" />
              {t('preview')}
            </button>
            <button type="button" className="btn" onClick={() => void download()}>
              <Icon name="download" size="sm" />
              {t('download')}
            </button>
            {canResend ? (
              <button type="button" className="btn" disabled={busy} onClick={() => void resend()}>
                <Icon name="refresh" size="sm" />
                {i.fiscal_status === 'rejected' ? t('resendRejected') : t('resendCheck')}
              </button>
            ) : null}
            {canNote ? (
              <>
                <button type="button" className="btn" disabled={busy} onClick={() => setNoteKind('credit_note')}>
                  {t('creditNote')}
                </button>
                <button type="button" className="btn" disabled={busy} onClick={() => setNoteKind('debit_note')}>
                  {t('debitNote')}
                </button>
              </>
            ) : null}
            {canVoid && !voiding ? (
              <button type="button" className="btn" disabled={busy} onClick={() => setVoiding(true)}>
                {t('voidAction')}
              </button>
            ) : null}
            {canIssue ? (
              <button type="button" className="btn primary" disabled={busy} onClick={() => void run('issue')}>
                {busy ? t('processing') : t('issueDocument')}
              </button>
            ) : null}
          </>
        ) : undefined
      }
    >
      {res.error ? (
        <Note kind="warn" icon="tri" role="alert">
          {errorText(res.error)}
        </Note>
      ) : !i ? (
        <p className="sub">{t('loading')}</p>
      ) : (
        <>
          <Kv
            items={[
              [t('customer'), i.customer ? <a href={href('cliente', i.customer.id)}>{displayName(i.customer)}</a> : '—'],
              [t('issueDate'), fDate(i.issue_date)],
              [t('dueDate'), fDate(i.due_date)],
              [t('currency'), i.currency],
              [t('origin'), i.origin?.order_id ? <a href={href('pedidos', i.origin.order_id)}>{t('originOrder')}</a> : i.origin?.type === 'renewal' ? t('originRenewal') : '—'],
            ]}
          />
          <h3 style={{ margin: '16px 0 8px' }}>{t('lines')}</h3>
          <DataTable
            rows={lines}
            rowKey={(l) => l.id}
            caption={t('linesCaption')}
            columns={[
              {
                key: 'd',
                header: t('description'),
                render: (l) => (
                  <>
                    {l.service_id ? <a href={href('servicios', l.service_id)}>{l.description}</a> : l.description}
                    {l.period_start ? <div className="sub">{t('period')} {fDate(l.period_start)} – {fDate(l.period_end)}</div> : null}
                  </>
                ),
              },
              { key: 'q', header: t('qty'), align: 'r', className: 'num', render: (l) => Number(l.quantity).toLocaleString('es-PE') },
              { key: 'u', header: t('unitPriceShort'), align: 'r', className: 'nw', render: (l) => moneyMinor(l.unit_price_minor, i.currency) },
              { key: 'g', header: 'IGV', align: 'r', className: 'nw', render: (l) => moneyMinor(l.tax_minor, i.currency) },
              { key: 't', header: t('total'), align: 'r', className: 'nw strong', render: (l) => moneyMinor(l.total_minor, i.currency) },
            ]}
          />
          <Kv
            style={{ marginTop: 12 }}
            items={[
              [t('subtotal'), moneyMinor(i.subtotal_minor, i.currency)],
              ...(i.discount_minor ? [[t('discount'), moneyMinor(-i.discount_minor, i.currency)] as [string, string]] : []),
              [i.tax_treatment === 'export' ? t('taxExport') : `IGV${i.tax_rate_percent ? ` (${Number(i.tax_rate_percent)} %)` : ''}`, moneyMinor(i.tax_minor, i.currency)],
              [<b key="t">{t('total')}</b>, <b key="v">{moneyMinor(i.total_minor, i.currency)}</b>],
              [t('pendingBalance'), moneyMinor(i.balance_minor, i.currency)],
            ]}
          />
          {i.einvoice ? (
            <>
              <h3 style={{ margin: '16px 0 8px' }}>{t('sunatResponse')}</h3>
              {i.einvoice.simulated ? (
                <Note kind="warn" icon="tri" style={{ marginBottom: 8 }}>
                  {t('simulated')}
                </Note>
              ) : null}
              {voidPending ? <Note icon="clock" style={{ marginBottom: 8 }}>{t('voidPending')}</Note> : null}
              {!voidPending && i.einvoice.void_message && i.status !== 'void' ? <Note kind="warn" icon="tri" style={{ marginBottom: 8 }}>{t('voidRejected', { message: i.einvoice.void_message })}</Note> : null}
              {i.einvoice.late ? <Note kind="warn" icon="tri" style={{ marginBottom: 8 }}>{t('lateSend')}</Note> : null}
              <Kv
                items={[
                  [t('provider'), EINVOICE_PROVIDER[i.einvoice.provider] ? t(EINVOICE_PROVIDER[i.einvoice.provider]) : i.einvoice.provider],
                  [t('code'), i.einvoice.code ?? '—'],
                  [t('message'), i.einvoice.message],
                  [t('reference'), i.einvoice.reference ?? '—'],
                ]}
              />
              {i.fiscal_status === 'accepted' && !i.einvoice.simulated ? (
                <div style={{ display: 'flex', gap: 8, marginTop: 10 }}>
                  <button type="button" className="btn sm" onClick={() => void file('xml')}><Icon name="download" size="sm" />XML</button>
                  <button type="button" className="btn sm" onClick={() => void file('cdr')}><Icon name="download" size="sm" />{t('cdr')}</button>
                </div>
              ) : null}
            </>
          ) : i.status === 'draft' ? (
            <Note icon="info" style={{ marginTop: 12 }}>
              {['self_service_checkout', 'domain_checkout'].includes(i.origin?.type ?? '')
                ? t('draftCheckout')
                : t('draftNote')}
            </Note>
          ) : null}
          {i.status === 'void' ? (
            <Note icon="info" style={{ marginTop: 12 }}>
              {t('voidedOn', { date: fDateTime(i.voided_at) })}
              {i.void_reason ? ` · ${i.void_reason}` : ''}.
            </Note>
          ) : null}
          {i.payments?.length ? (
            <>
              <h3 style={{ margin: '16px 0 8px' }}>{t('payments')}</h3>
              <DataTable
                rows={i.payments}
                rowKey={(p) => p.payment_id}
                caption={t('paymentsCaption')}
                columns={[
                  { key: 'f', header: t('date'), className: 'nw', render: (p) => fDate(p.received_at) },
                  { key: 'm', header: t('method'), render: (p) => p.method ?? '—' },
                  { key: 'r', header: t('reference'), className: 'mono', render: (p) => p.external_id ?? '—' },
                  { key: 's', header: t('status'), render: (p) => <Chip kind={paymentChip(p)}>{paymentStatusLabel(p)}</Chip> },
                  { key: 'a', header: t('applied'), align: 'r', className: 'nw', render: (p) => moneyMinor(p.amount_minor, i.currency) },
                ]}
              />
            </>
          ) : null}
          {['issued', 'partially_paid', 'overdue'].includes(i.status) && i.balance_minor > 0 && can('billing.payment.create') ? (
            paying ? (
              <PaymentForm
                customerId={i.customer_id}
                currency={i.currency}
                invoiceId={i.id}
                onCancel={() => setPaying(false)}
                onDone={() => {
                  setPaying(false);
                  res.reload();
                  onChanged?.();
                }}
              />
            ) : (
              <button type="button" className="btn primary" style={{ marginTop: 12 }} onClick={() => setPaying(true)}>
                <Icon name="plus" size="sm" />
                {t('recordPayment')}
              </button>
            )
          ) : null}
          {voiding ? (
            <label className="field full" htmlFor="inv-reason" style={{ marginTop: 12 }}>
              {t('voidReason')}
              <textarea className="input" id="inv-reason" rows={2} value={reason} onChange={(e) => setReason(e.target.value)} />
              <span style={{ display: 'flex', gap: 8, marginTop: 6 }}>
                <button type="button" className="btn sm" onClick={() => setVoiding(false)}>
                  {t('back')}
                </button>
                <button type="button" className="btn sm danger" disabled={busy} onClick={() => void run('void')}>
                  {t('confirmVoid')}
                </button>
              </span>
            </label>
          ) : null}
          <div className="err" role="alert">
            {msg}
          </div>
          {preview ? <InvoicePreview src={invoicesApi.documentPath(i.id)} name={invoiceNumber(i)} onDownload={() => void download()} onClose={() => setPreview(false)} /> : null}
          {noteKind ? (
            <NoteForm
              invoice={i}
              type={noteKind}
              onClose={() => setNoteKind(null)}
              onDone={(note) => {
                setNoteKind(null);
                toast(t('toastNote'), `${INVOICE_TYPE_LABELS[note.type]} ${invoiceNumber(note)}`, 'ok');
                res.reload();
                onChanged?.();
              }}
            />
          ) : null}
        </>
      )}
    </Sheet>
  );
}

/**
 * Alta de nota de crédito/débito enlazada a un comprobante emitido (P-BIL-04, RN-BIL-017, billing.invoice.create).
 * Un comprobante emitido no se edita: se corrige con una nota. La moneda y el IGV son los del comprobante corregido.
 * Los motivos de crédito "total" (01 anulación, 06 devolución total) acreditan el comprobante completo y no admiten líneas.
 */
function NoteForm({ invoice, type, onClose, onDone }: { invoice: Invoice; type: 'credit_note' | 'debit_note'; onClose: () => void; onDone: (note: Invoice) => void }) {
  const { t } = useTranslation(NS);
  const reasons = type === 'credit_note' ? CREDIT_NOTE_REASONS : DEBIT_NOTE_REASONS;
  const [reasonCode, setReasonCode] = useState(() => Object.keys(reasons)[0]);
  const [reason, setReason] = useState('');
  const [items, setItems] = useState<DraftItem[]>([{ ...EMPTY_ITEM }]);
  const [busy, setBusy] = useState(false);
  const [err, setErr] = useState('');
  const idem = useRef(newIdempotencyKey());

  const isTotal = type === 'credit_note' && CREDIT_NOTE_TOTAL_REASONS.includes(reasonCode);

  const setItem = (idx: number, patch: Partial<DraftItem>) => setItems((xs) => xs.map((x, k) => (k === idx ? { ...x, ...patch } : x)));
  const addItem = () => setItems((xs) => [...xs, { ...EMPTY_ITEM }]);
  const removeItem = (idx: number) => setItems((xs) => (xs.length > 1 ? xs.filter((_, k) => k !== idx) : xs));

  const parsedItems = items.map((it) => ({ description: it.description.trim(), quantity: Number(it.quantity) || 0, minor: Math.round((Number(it.price) || 0) * 100) }));
  const subtotalMinor = parsedItems.reduce((acc, it) => acc + (it.quantity > 0 ? Math.round(it.minor * it.quantity) : 0), 0);
  const itemsValid = parsedItems.length > 0 && parsedItems.every((it) => it.description.length > 0 && it.quantity > 0 && it.minor >= 1);
  const valid = reason.trim().length >= 3 && (isTotal || itemsValid);

  const title = type === 'credit_note' ? t('newCreditNote') : t('newDebitNote');

  const submit = async () => {
    if (!valid || busy) return;
    setBusy(true);
    setErr('');
    const input: NoteInput = {
      reason_code: reasonCode,
      reason: reason.trim(),
      ...(isTotal ? {} : { items: parsedItems.map((it) => ({ description: it.description, quantity: it.quantity, unit_price_minor: it.minor })) }),
    };
    try {
      const note = type === 'credit_note' ? await invoicesApi.creditNote(invoice.id, input, idem.current) : await invoicesApi.debitNote(invoice.id, input, idem.current);
      onDone(note);
    } catch (e) {
      setErr(errorText(e));
      setBusy(false);
      if (isProblem(e) && e.status >= 400 && e.status < 500) idem.current = newIdempotencyKey();
    }
  };

  return (
    <Modal
      open
      onClose={onClose}
      wide
      title={title}
      sub={t('noteSub', { doc: `${INVOICE_TYPE_LABELS[invoice.type]} ${invoiceNumber(invoice)}`, currency: invoice.currency })}
      footer={
        <>
          <button type="button" className="btn" onClick={onClose} disabled={busy}>
            {t('cancel')}
          </button>
          <button type="button" className="btn primary" onClick={() => void submit()} disabled={!valid || busy}>
            {busy ? t('issuing') : t('issueNote')}
          </button>
        </>
      }
    >
      {err ? (
        <Note kind="warn" icon="tri" role="alert" style={{ marginBottom: 12 }}>
          {err}
        </Note>
      ) : null}
      <div className="form-grid">
        <label className="field full">
          {t('noteReason')}
          <Select value={reasonCode} onChange={setReasonCode} options={Object.entries(reasons).map(([k, v]): [string, string] => [k, `${k} · ${v}`])} />
        </label>
        <label className="field full">
          {t('noteSupport')}
          <textarea className="input" rows={2} maxLength={500} value={reason} placeholder={t('noteSupportPh')} onChange={(e) => setReason(e.target.value)} />
        </label>
      </div>

      {isTotal ? (
        <Note icon="info" style={{ marginTop: 12 }}>
          {t('totalNoteBefore')} <b>{t('totalNoteWord')}</b> {t('totalNoteAfter', { amount: moneyMinor(invoice.total_minor, invoice.currency) })}
        </Note>
      ) : (
        <>
          <h4 style={{ margin: '16px 0 8px' }}>{t('lines')}</h4>
          <div style={{ display: 'grid', gridTemplateColumns: '1fr 80px 120px 36px', gap: 8, marginBottom: 4 }} aria-hidden="true">
            <span className="sub">{t('description')}</span>
            <span className="sub">{t('qty')}</span>
            <span className="sub">{t('unitPrice')}</span>
            <span />
          </div>
          <div style={{ display: 'grid', gap: 8 }}>
            {items.map((it, idx) => (
              <div key={idx} style={{ display: 'grid', gridTemplateColumns: '1fr 80px 120px 36px', gap: 8, alignItems: 'start' }}>
                <input className="input" type="text" value={it.description} maxLength={500} placeholder={t('description')} aria-label={t('lineDescriptionAria', { n: idx + 1 })} onChange={(e) => setItem(idx, { description: e.target.value })} />
                <input className="input" type="number" min="0.01" step="any" value={it.quantity} aria-label={t('lineQtyAria', { n: idx + 1 })} onChange={(e) => setItem(idx, { quantity: e.target.value })} />
                <input className="input" type="number" min="0.01" step="0.01" value={it.price} placeholder={t('unitPrice')} aria-label={t('linePriceAria', { n: idx + 1 })} onChange={(e) => setItem(idx, { price: e.target.value })} />
                <button type="button" className="btn icon sm ghost" onClick={() => removeItem(idx)} disabled={items.length <= 1} aria-label={t('lineRemoveAria', { n: idx + 1 })}>
                  <Icon name="trash" size="sm" />
                </button>
              </div>
            ))}
          </div>
          <button type="button" className="btn sm" style={{ marginTop: 8 }} onClick={addItem}>
            <Icon name="plus" size="sm" /> {t('addLine')}
          </button>
          <Note icon="info" style={{ marginTop: 12 }}>
            {t('subtotalNoTax')} <b>{moneyMinor(subtotalMinor, invoice.currency)}</b>. {t('noteTotalsHint')}
          </Note>
        </>
      )}
    </Modal>
  );
}

/** Pop-up de previsualización del comprobante (HTML imprimible del backend) en un iframe del mismo origen. */
function InvoicePreview({ src, name, onDownload, onClose }: { src: string; name: string; onDownload: () => void; onClose: () => void }) {
  const ref = useRef<HTMLIFrameElement>(null);
  const { t } = useTranslation(NS);
  return (
    <Modal open wide bare onClose={onClose} title={t('previewTitle', { name })}>
      <div className="modal-b" style={{ padding: 0 }}>
        <iframe ref={ref} src={src} title={t('previewFrame', { name })} style={{ width: '100%', height: '70vh', border: 0, background: '#fff' }} />
      </div>
      <div className="modal-f">
        <button type="button" className="btn" onClick={() => ref.current?.contentWindow?.print()}><Icon name="print" size="sm" /> {t('print')}</button>
        <button type="button" className="btn" onClick={onDownload}><Icon name="download" size="sm" /> {t('download')}</button>
        <button type="button" className="btn primary" onClick={onClose}>{t('close')}</button>
      </div>
    </Modal>
  );
}

/** Línea editable del formulario de factura manual (precio en unidades mayores, como lo teclea el usuario). */
interface DraftItem {
  description: string;
  quantity: string;
  price: string;
}

const EMPTY_ITEM: DraftItem = { description: '', quantity: '1', price: '' };

/**
 * Alta de factura o boleta manual con líneas libres (P-BIL "Nueva factura", billing.invoice.create).
 * Al elegir cliente se autocompletan marca de origen, moneda y tratamiento tributario (editables).
 * "Guardar borrador" deja el comprobante en draft; "Emitir" lo numera en el acto (exige billing.invoice.issue).
 */
function ManualInvoiceForm({
  open,
  onClose,
  onSaved,
  presetCustomerId,
  canIssue,
}: {
  open: boolean;
  onClose: () => void;
  onSaved: (invoice: Invoice) => void;
  presetCustomerId?: string;
  canIssue: boolean;
}) {
  const { t } = useTranslation(NS);
  const { toast } = useApp();
  const [customerId, setCustomerId] = useState('');
  const [brandId, setBrandId] = useState('');
  const [type, setType] = useState<'invoice' | 'receipt'>('invoice');
  const [currency, setCurrency] = useState<'PEN' | 'USD'>('PEN');
  const [taxTreatment, setTaxTreatment] = useState<'taxed' | 'export'>('taxed');
  const [dueDate, setDueDate] = useState('');
  const [notes, setNotes] = useState('');
  const [items, setItems] = useState<DraftItem[]>([{ ...EMPTY_ITEM }]);
  const [busy, setBusy] = useState<false | 'draft' | 'issue'>(false);
  const [err, setErr] = useState('');
  const idem = useRef(newIdempotencyKey());

  // Reinicia el formulario cada vez que se abre (y aplica el cliente preseleccionado de la ficha).
  useEffect(() => {
    if (!open) return;
    setCustomerId(presetCustomerId ?? '');
    setBrandId('');
    setType('invoice');
    setCurrency('PEN');
    setTaxTreatment('taxed');
    setDueDate('');
    setNotes('');
    setItems([{ ...EMPTY_ITEM }]);
    setBusy(false);
    setErr('');
    idem.current = newIdempotencyKey();
  }, [open, presetCustomerId]);

  const onCustomer = (c: Customer | null) => {
    if (!c) {
      setBrandId('');
      return;
    }
    setBrandId(c.origin_brand_id);
    setCurrency(c.currency === 'USD' ? 'USD' : 'PEN');
    setTaxTreatment(c.tax_treatment === 'export' ? 'export' : 'taxed');
  };

  const setItem = (idx: number, patch: Partial<DraftItem>) =>
    setItems((xs) => xs.map((x, i) => (i === idx ? { ...x, ...patch } : x)));
  const addItem = () => setItems((xs) => [...xs, { ...EMPTY_ITEM }]);
  const removeItem = (idx: number) => setItems((xs) => (xs.length > 1 ? xs.filter((_, i) => i !== idx) : xs));

  const parsedItems = items.map((it) => ({
    description: it.description.trim(),
    quantity: Number(it.quantity) || 0,
    minor: Math.round((Number(it.price) || 0) * 100),
  }));
  const subtotalMinor = parsedItems.reduce((acc, it) => acc + (it.quantity > 0 ? Math.round(it.minor * it.quantity) : 0), 0);
  const valid =
    !!customerId &&
    !!brandId &&
    parsedItems.length > 0 &&
    parsedItems.every((it) => it.description.length > 0 && it.quantity > 0 && it.minor >= 1);

  const submit = async (issue: boolean) => {
    if (!valid || busy) return;
    setBusy(issue ? 'issue' : 'draft');
    setErr('');
    const input: ManualInvoiceInput = {
      customer_id: customerId,
      brand_id: brandId,
      type,
      currency,
      tax_treatment: taxTreatment,
      due_date: dueDate || null,
      notes: notes.trim() || null,
      issue,
      items: parsedItems.map((it) => ({ description: it.description, quantity: it.quantity, unit_price_minor: it.minor })),
    };
    try {
      const inv = await invoicesApi.create(input, idem.current);
      toast(issue ? t('toastIssued') : t('toastDraftSaved'), invoiceNumber(inv), issue ? 'ok' : undefined);
      onSaved(inv);
    } catch (e) {
      setErr(errorText(e));
      setBusy(false);
      idem.current = newIdempotencyKey();
    }
  };

  return (
    <Modal
      open={open}
      onClose={onClose}
      wide
      title={t('newInvoice')}
      sub={t('manualSub')}
      footer={
        <>
          <button type="button" className="btn" onClick={onClose} disabled={!!busy}>
            {t('cancel')}
          </button>
          <button type="button" className="btn" onClick={() => void submit(false)} disabled={!valid || !!busy}>
            {busy === 'draft' ? t('saving') : t('saveDraft')}
          </button>
          {canIssue ? (
            <button type="button" className="btn primary" onClick={() => void submit(true)} disabled={!valid || !!busy}>
              {busy === 'issue' ? t('issuing') : t('issue')}
            </button>
          ) : null}
        </>
      }
    >
      {err ? (
        <Note kind="warn" icon="tri" role="alert" style={{ marginBottom: 12 }}>
          {err}
        </Note>
      ) : null}
      <div className="form-grid">
        <CustomerSearch value={customerId} onChange={(id) => setCustomerId(id ?? '')} onSelect={onCustomer} disabled={!!presetCustomerId} activeOnly />
        <label className="field">
          {t('docType')}
          <Select value={type} onChange={(v) => setType(v as 'invoice' | 'receipt')} options={[['invoice', t('typeInvoice')], ['receipt', t('typeReceipt')]]} />
        </label>
        <label className="field">
          {t('currency')}
          <Select value={currency} onChange={(v) => setCurrency(v as 'PEN' | 'USD')} options={[['PEN', t('solesSymbol')], ['USD', t('dollarsSymbol')]]} />
        </label>
        <label className="field">
          {t('treatment')}
          <Select value={taxTreatment} onChange={(v) => setTaxTreatment(v as 'taxed' | 'export')} options={[['taxed', t('taxed')], ['export', t('export')]]} />
        </label>
        <label className="field">
          {t('dueDate')} <span className="sub">{t('optional')}</span>
          <input className="input" type="date" value={dueDate} min={new Date().toISOString().slice(0, 10)} onChange={(e) => setDueDate(e.target.value)} />
        </label>
      </div>

      <h4 style={{ margin: '16px 0 8px' }}>{t('lines')}</h4>
      <div style={{ display: 'grid', gridTemplateColumns: '1fr 80px 120px 36px', gap: 8, marginBottom: 4 }} aria-hidden="true">
        <span className="sub">{t('description')}</span>
        <span className="sub">{t('qty')}</span>
        <span className="sub">{t('unitPrice')}</span>
        <span />
      </div>
      <div style={{ display: 'grid', gap: 8 }}>
        {items.map((it, idx) => (
          <div key={idx} style={{ display: 'grid', gridTemplateColumns: '1fr 80px 120px 36px', gap: 8, alignItems: 'start' }}>
            <input
              className="input"
              type="text"
              value={it.description}
              maxLength={500}
              placeholder={t('description')}
              aria-label={t('lineDescriptionAria', { n: idx + 1 })}
              onChange={(e) => setItem(idx, { description: e.target.value })}
            />
            <input
              className="input"
              type="number"
              min="0.01"
              step="any"
              value={it.quantity}
              aria-label={t('lineQtyAria', { n: idx + 1 })}
              onChange={(e) => setItem(idx, { quantity: e.target.value })}
            />
            <input
              className="input"
              type="number"
              min="0.01"
              step="0.01"
              value={it.price}
              placeholder={t('unitPrice')}
              aria-label={t('linePriceAria', { n: idx + 1 })}
              onChange={(e) => setItem(idx, { price: e.target.value })}
            />
            <button type="button" className="btn icon sm ghost" onClick={() => removeItem(idx)} disabled={items.length <= 1} aria-label={t('lineRemoveAria', { n: idx + 1 })}>
              <Icon name="trash" size="sm" />
            </button>
          </div>
        ))}
      </div>
      <button type="button" className="btn sm" style={{ marginTop: 8 }} onClick={addItem}>
        <Icon name="plus" size="sm" /> {t('addLine')}
      </button>

      <label className="field full" style={{ marginTop: 16 }}>
        {t('notes')} <span className="sub">{t('optional')}</span>
        <textarea className="input" rows={2} maxLength={2000} value={notes} onChange={(e) => setNotes(e.target.value)} />
      </label>

      <Note icon="info" style={{ marginTop: 12 }}>
        {t('subtotalNoTax')} <b>{moneyMinor(subtotalMinor, currency)}</b>. {t('manualTotalsHint')}
      </Note>
    </Modal>
  );
}
