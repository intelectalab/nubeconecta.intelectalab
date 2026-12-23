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

const PER = 25;
const EINVOICE_PROVIDER: Record<string, string> = { nubefact: 'Nubefact', own: 'SaaS de facturación propio', own_einvoice: 'SaaS de facturación propio', fake: 'Simulador' };
const TYPES: InvoiceType[] = ['invoice', 'receipt'];
const FISCALS: FiscalStatus[] = ['not_applicable', 'pending', 'accepted', 'rejected', 'voided'];

export default function InvoiceList({ param, customerId }: { param?: string | null; customerId?: string }) {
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
      header: 'Comprobante',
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
            header: 'Cliente',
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
    { key: 'e', header: 'Emisión', className: 'nw', render: (i) => fDate(i.issue_date) },
    { key: 's', header: 'Estado', render: (i) => <Chip kind={INVOICE_CHIP[i.status]}>{INVOICE_STATUS_LABELS[i.status]}</Chip> },
    { key: 'f', header: 'SUNAT', render: (i) => <Chip kind={FISCAL_CHIP[i.fiscal_status]}>{FISCAL_STATUS_LABELS[i.fiscal_status]}</Chip> },
    { key: 't', header: 'Total', align: 'r', className: 'nw strong', render: (i) => moneyMinor(i.total_minor, i.currency) },
    { key: 'b', header: 'Saldo', align: 'r', className: 'nw', render: (i) => moneyMinor(i.balance_minor, i.currency) },
  ];

  return (
    <>
      {embedded ? null : (
        <PageHead
          crumbs={[['Finanzas', 'facturas'], ['Facturas y pagos']]}
          title="Facturas y pagos"
          sub="Comprobantes electrónicos generados al aprobar pedidos y en cada renovación."
          actions={
            canCreate ? (
              <button type="button" className="btn primary" onClick={() => setCreating(true)}>
                <Icon name="plus" size="sm" />
                Nueva factura
              </button>
            ) : undefined
          }
        />
      )}
      {embedded && canCreate ? (
        <div style={{ display: 'flex', justifyContent: 'flex-end', marginBottom: 8 }}>
          <button type="button" className="btn sm primary" onClick={() => setCreating(true)}>
            <Icon name="plus" size="sm" />
            Nueva factura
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
          El saldo es lo pendiente tras los pagos validados. Abra un comprobante para registrar un pago; los vouchers del portal se validan en Cobranza.
        </Note>
      )}
      {embedded || !s ? null : (
        <StatLine
          items={[
            { label: 'Comprobantes', value: s.total, to: 'facturas', param: filterParam({}) },
            { label: 'Borradores', value: s.draft, to: 'facturas', param: filterParam({ st: 'draft' }) },
            { label: 'Emitidas', value: s.issued, tone: 'info', to: 'facturas', param: filterParam({ st: 'issued' }) },
            { label: 'Vencidas', value: s.overdue, tone: 'danger', to: 'facturas', param: filterParam({ st: 'overdue' }) },
            { label: 'Pagadas', value: s.paid, tone: 'ok', to: 'facturas', param: filterParam({ st: 'paid' }) },
          ]}
        />
      )}
      <section className="card">
        <Toolbar count={res.loading ? 'Cargando…' : `${rows.length}${meta?.has_more ? '+' : ''} en esta página`}>
          {embedded ? null : <SearchBox value={q} onChange={upd(setQ)} label="Buscar comprobantes" placeholder="Número, cliente o RUC" />}
          <Select value={type} onChange={upd(setType)} label="Tipo" options={[['', 'Todos los tipos'], ...TYPES.map((t): [string, string] => [t, INVOICE_TYPE_LABELS[t]])]} />
          <Select value={st} onChange={upd(setSt)} label="Estado" options={[['', 'Todos los estados'], ...MVP_INVOICE_STATUSES.map((s): [string, string] => [s, INVOICE_STATUS_LABELS[s]])]} />
          <Select value={fiscal} onChange={upd(setFiscal)} label="Estado SUNAT" options={[['', 'SUNAT: todos'], ...FISCALS.map((s): [string, string] => [s, FISCAL_STATUS_LABELS[s]])]} />
          <Select value={cur} onChange={upd(setCur)} label="Moneda" options={[['', 'Todas las monedas'], ['PEN', 'Soles'], ['USD', 'Dólares']]} />
          <label className="sub" style={{ display: 'inline-flex', gap: 4, alignItems: 'center' }}>
            Emitido desde
            <input className="input" type="date" value={from} onChange={(e) => upd(setFrom)(e.target.value)} />
          </label>
          <label className="sub" style={{ display: 'inline-flex', gap: 4, alignItems: 'center' }}>
            hasta
            <input className="input" type="date" value={to} onChange={(e) => upd(setTo)(e.target.value)} />
          </label>
          <Select value={sort} onChange={upd(setSort)} label="Orden" options={[['-created_at', 'Más recientes'], ['created_at', 'Más antiguos'], ['-issue_date', 'Emisión reciente'], ['-total_minor', 'Mayor total'], ['number', 'Número']]} />
        </Toolbar>
        {res.error ? (
          <div className="card-b">
            <Note kind="warn" icon="tri" role="alert">
              No se pudo cargar el listado: {errorText(res.error)}{' '}
              <button type="button" className="btn sm" onClick={res.reload}>
                Reintentar
              </button>
            </Note>
          </div>
        ) : !res.loading && !rows.length ? (
          <EmptyState
            title={filtered ? 'Sin comprobantes que coincidan' : 'Aún no hay comprobantes'}
            text={filtered ? 'Ajuste los filtros.' : 'El comprobante se genera en borrador al aprobar un pedido.'}
            action={
              filtered ? (
                <button type="button" className="btn sm" onClick={clear}>
                  Limpiar filtros
                </button>
              ) : undefined
            }
          />
        ) : (
          <>
            <DataTable columns={columns} rows={rows} rowKey={(i) => i.id} caption="Comprobantes" />
            <div className="card-b" style={{ display: 'flex', justifyContent: 'flex-end', gap: 8 }}>
              <button type="button" className="btn sm" disabled={res.loading || !meta?.prev_cursor} onClick={() => setCursor(meta?.prev_cursor ?? null)}>
                <Icon name="cl" size="sm" />
                Anterior
              </button>
              <button type="button" className="btn sm" disabled={res.loading || !meta?.next_cursor} onClick={() => setCursor(meta?.next_cursor ?? null)}>
                Siguiente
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
      setMsg('Indique el motivo de la anulación (mínimo 3 caracteres).');
      return;
    }
    setBusy(true);
    setMsg(null);
    try {
      const next = kind === 'issue' ? await invoicesApi.issue(i.id, i.version, idem.current.issue) : await invoicesApi.void(i.id, reason.trim(), i.version, idem.current.void);
      idem.current[kind] = newIdempotencyKey();
      res.setData(next);
      setVoiding(false);
      toast(kind === 'issue' ? 'Comprobante emitido' : next.status === 'void' ? 'Comprobante anulado' : 'Anulación enviada a SUNAT', `${invoiceNumber(next)} · ${FISCAL_STATUS_LABELS[next.fiscal_status]}`, kind === 'issue' ? 'ok' : 'warn');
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
      downloadBlob(await invoicesApi.documentPdf(i.id), `${i.number ?? 'borrador-' + i.id.slice(0, 8)}.pdf`);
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
      toast('Envío en curso', 'La respuesta de SUNAT aparecerá aquí en unos segundos.');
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
      setMsg(isProblem(e) && e.status === 404 ? 'Ese archivo aún no está disponible. Vuelva a intentarlo en unos minutos.' : errorText(e));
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
      title={i ? `${INVOICE_TYPE_LABELS[i.type]} ${invoiceNumber(i)}` : 'Comprobante'}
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
              Previsualizar
            </button>
            <button type="button" className="btn" onClick={() => void download()}>
              <Icon name="download" size="sm" />
              Descargar
            </button>
            {canResend ? (
              <button type="button" className="btn" disabled={busy} onClick={() => void resend()}>
                <Icon name="refresh" size="sm" />
                {i.fiscal_status === 'rejected' ? 'Reenviar a SUNAT' : 'Consultar o reenviar'}
              </button>
            ) : null}
            {canNote ? (
              <>
                <button type="button" className="btn" disabled={busy} onClick={() => setNoteKind('credit_note')}>
                  Nota de crédito
                </button>
                <button type="button" className="btn" disabled={busy} onClick={() => setNoteKind('debit_note')}>
                  Nota de débito
                </button>
              </>
            ) : null}
            {canVoid && !voiding ? (
              <button type="button" className="btn" disabled={busy} onClick={() => setVoiding(true)}>
                Anular
              </button>
            ) : null}
            {canIssue ? (
              <button type="button" className="btn primary" disabled={busy} onClick={() => void run('issue')}>
                {busy ? 'Procesando…' : 'Emitir comprobante'}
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
        <p className="sub">Cargando…</p>
      ) : (
        <>
          <Kv
            items={[
              ['Cliente', i.customer ? <a href={href('cliente', i.customer.id)}>{displayName(i.customer)}</a> : '—'],
              ['Emisión', fDate(i.issue_date)],
              ['Vencimiento', fDate(i.due_date)],
              ['Moneda', i.currency],
              ['Origen', i.origin?.order_id ? <a href={href('pedidos', i.origin.order_id)}>Pedido</a> : i.origin?.type === 'renewal' ? 'Renovación' : '—'],
            ]}
          />
          <h3 style={{ margin: '16px 0 8px' }}>Líneas</h3>
          <DataTable
            rows={lines}
            rowKey={(l) => l.id}
            caption="Líneas del comprobante"
            columns={[
              {
                key: 'd',
                header: 'Descripción',
                render: (l) => (
                  <>
                    {l.service_id ? <a href={href('servicios', l.service_id)}>{l.description}</a> : l.description}
                    {l.period_start ? <div className="sub">Periodo {fDate(l.period_start)} – {fDate(l.period_end)}</div> : null}
                  </>
                ),
              },
              { key: 'q', header: 'Cant.', align: 'r', className: 'num', render: (l) => Number(l.quantity).toLocaleString('es-PE') },
              { key: 'u', header: 'P. unit.', align: 'r', className: 'nw', render: (l) => moneyMinor(l.unit_price_minor, i.currency) },
              { key: 'g', header: 'IGV', align: 'r', className: 'nw', render: (l) => moneyMinor(l.tax_minor, i.currency) },
              { key: 't', header: 'Total', align: 'r', className: 'nw strong', render: (l) => moneyMinor(l.total_minor, i.currency) },
            ]}
          />
          <Kv
            style={{ marginTop: 12 }}
            items={[
              ['Subtotal', moneyMinor(i.subtotal_minor, i.currency)],
              ...(i.discount_minor ? [['Descuento', moneyMinor(-i.discount_minor, i.currency)] as [string, string]] : []),
              [i.tax_treatment === 'export' ? 'IGV (exportación)' : `IGV${i.tax_rate_percent ? ` (${Number(i.tax_rate_percent)} %)` : ''}`, moneyMinor(i.tax_minor, i.currency)],
              [<b key="t">Total</b>, <b key="v">{moneyMinor(i.total_minor, i.currency)}</b>],
              ['Saldo pendiente', moneyMinor(i.balance_minor, i.currency)],
            ]}
          />
          {i.einvoice ? (
            <>
              <h3 style={{ margin: '16px 0 8px' }}>Respuesta SUNAT</h3>
              {i.einvoice.simulated ? (
                <Note kind="warn" icon="tri" style={{ marginBottom: 8 }}>
                  SIMULACIÓN: respuesta del conector de prueba, sin validez ante SUNAT.
                </Note>
              ) : null}
              {voidPending ? <Note icon="clock" style={{ marginBottom: 8 }}>Anulación en espera: SUNAT aún no la confirma. El comprobante sigue vigente hasta entonces.</Note> : null}
              {!voidPending && i.einvoice.void_message && i.status !== 'void' ? <Note kind="warn" icon="tri" style={{ marginBottom: 8 }}>SUNAT no aceptó la anulación: {i.einvoice.void_message}</Note> : null}
              {i.einvoice.late ? <Note kind="warn" icon="tri" style={{ marginBottom: 8 }}>Se envió fuera del plazo configurado. Consúltelo con su contador.</Note> : null}
              <Kv
                items={[
                  ['Proveedor', EINVOICE_PROVIDER[i.einvoice.provider] ?? i.einvoice.provider],
                  ['Código', i.einvoice.code ?? '—'],
                  ['Mensaje', i.einvoice.message],
                  ['Referencia', i.einvoice.reference ?? '—'],
                ]}
              />
              {i.fiscal_status === 'accepted' && !i.einvoice.simulated ? (
                <div style={{ display: 'flex', gap: 8, marginTop: 10 }}>
                  <button type="button" className="btn sm" onClick={() => void file('xml')}><Icon name="download" size="sm" />XML</button>
                  <button type="button" className="btn sm" onClick={() => void file('cdr')}><Icon name="download" size="sm" />Constancia (CDR)</button>
                </div>
              ) : null}
            </>
          ) : i.status === 'draft' ? (
            <Note icon="info" style={{ marginTop: 12 }}>
              {['self_service_checkout', 'domain_checkout'].includes(i.origin?.type ?? '')
                ? 'Compra en línea sin pagar. Se emite sola cuando se confirma el pago; no la emita a mano salvo que ya haya cobrado por otro medio.'
                : 'Borrador: al emitirlo se asigna serie y correlativo y se envía a SUNAT.'}
            </Note>
          ) : null}
          {i.status === 'void' ? (
            <Note icon="info" style={{ marginTop: 12 }}>
              Anulado el {fDateTime(i.voided_at)}
              {i.void_reason ? ` · ${i.void_reason}` : ''}.
            </Note>
          ) : null}
          {i.payments?.length ? (
            <>
              <h3 style={{ margin: '16px 0 8px' }}>Pagos</h3>
              <DataTable
                rows={i.payments}
                rowKey={(p) => p.payment_id}
                caption="Pagos del comprobante"
                columns={[
                  { key: 'f', header: 'Fecha', className: 'nw', render: (p) => fDate(p.received_at) },
                  { key: 'm', header: 'Medio', render: (p) => p.method ?? '—' },
                  { key: 'r', header: 'Referencia', className: 'mono', render: (p) => p.external_id ?? '—' },
                  { key: 's', header: 'Estado', render: (p) => <Chip kind={paymentChip(p)}>{paymentStatusLabel(p)}</Chip> },
                  { key: 'a', header: 'Aplicado', align: 'r', className: 'nw', render: (p) => moneyMinor(p.amount_minor, i.currency) },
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
                Registrar pago
              </button>
            )
          ) : null}
          {voiding ? (
            <label className="field full" htmlFor="inv-reason" style={{ marginTop: 12 }}>
              Motivo de la anulación *
              <textarea className="input" id="inv-reason" rows={2} value={reason} onChange={(e) => setReason(e.target.value)} />
              <span style={{ display: 'flex', gap: 8, marginTop: 6 }}>
                <button type="button" className="btn sm" onClick={() => setVoiding(false)}>
                  Volver
                </button>
                <button type="button" className="btn sm danger" disabled={busy} onClick={() => void run('void')}>
                  Confirmar anulación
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
                toast('Nota emitida', `${INVOICE_TYPE_LABELS[note.type]} ${invoiceNumber(note)}`, 'ok');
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

  const title = type === 'credit_note' ? 'Nueva nota de crédito' : 'Nueva nota de débito';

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
      sub={`Sobre ${INVOICE_TYPE_LABELS[invoice.type]} ${invoiceNumber(invoice)} · ${invoice.currency}`}
      footer={
        <>
          <button type="button" className="btn" onClick={onClose} disabled={busy}>
            Cancelar
          </button>
          <button type="button" className="btn primary" onClick={() => void submit()} disabled={!valid || busy}>
            {busy ? 'Emitiendo…' : 'Emitir nota'}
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
          Motivo (SUNAT)
          <Select value={reasonCode} onChange={setReasonCode} options={Object.entries(reasons).map(([k, v]): [string, string] => [k, `${k} · ${v}`])} />
        </label>
        <label className="field full">
          Sustento *
          <textarea className="input" rows={2} maxLength={500} value={reason} placeholder="Explique el motivo de la nota" onChange={(e) => setReason(e.target.value)} />
        </label>
      </div>

      {isTotal ? (
        <Note icon="info" style={{ marginTop: 12 }}>
          Este motivo acredita el <b>total</b> del comprobante ({moneyMinor(invoice.total_minor, invoice.currency)}) con sus mismas líneas. Si no tiene pagos aplicados, el comprobante quedará anulado.
        </Note>
      ) : (
        <>
          <h4 style={{ margin: '16px 0 8px' }}>Líneas</h4>
          <div style={{ display: 'grid', gridTemplateColumns: '1fr 80px 120px 36px', gap: 8, marginBottom: 4 }} aria-hidden="true">
            <span className="sub">Descripción</span>
            <span className="sub">Cant.</span>
            <span className="sub">P. unitario</span>
            <span />
          </div>
          <div style={{ display: 'grid', gap: 8 }}>
            {items.map((it, idx) => (
              <div key={idx} style={{ display: 'grid', gridTemplateColumns: '1fr 80px 120px 36px', gap: 8, alignItems: 'start' }}>
                <input className="input" type="text" value={it.description} maxLength={500} placeholder="Descripción" aria-label={`Descripción de la línea ${idx + 1}`} onChange={(e) => setItem(idx, { description: e.target.value })} />
                <input className="input" type="number" min="0.01" step="any" value={it.quantity} aria-label={`Cantidad de la línea ${idx + 1}`} onChange={(e) => setItem(idx, { quantity: e.target.value })} />
                <input className="input" type="number" min="0.01" step="0.01" value={it.price} placeholder="P. unitario" aria-label={`Precio unitario de la línea ${idx + 1}`} onChange={(e) => setItem(idx, { price: e.target.value })} />
                <button type="button" className="btn icon sm ghost" onClick={() => removeItem(idx)} disabled={items.length <= 1} aria-label={`Quitar la línea ${idx + 1}`}>
                  <Icon name="trash" size="sm" />
                </button>
              </div>
            ))}
          </div>
          <button type="button" className="btn sm" style={{ marginTop: 8 }} onClick={addItem}>
            <Icon name="plus" size="sm" /> Agregar línea
          </button>
          <Note icon="info" style={{ marginTop: 12 }}>
            Subtotal (sin IGV): <b>{moneyMinor(subtotalMinor, invoice.currency)}</b>. El IGV y el total definitivos los calcula el sistema según el tratamiento tributario del comprobante corregido.
          </Note>
        </>
      )}
    </Modal>
  );
}

/** Pop-up de previsualización del comprobante (HTML imprimible del backend) en un iframe del mismo origen. */
function InvoicePreview({ src, name, onDownload, onClose }: { src: string; name: string; onDownload: () => void; onClose: () => void }) {
  const ref = useRef<HTMLIFrameElement>(null);
  return (
    <Modal open wide bare onClose={onClose} title={`Previsualización · ${name}`}>
      <div className="modal-b" style={{ padding: 0 }}>
        <iframe ref={ref} src={src} title={`Comprobante ${name}`} style={{ width: '100%', height: '70vh', border: 0, background: '#fff' }} />
      </div>
      <div className="modal-f">
        <button type="button" className="btn" onClick={() => ref.current?.contentWindow?.print()}><Icon name="print" size="sm" /> Imprimir</button>
        <button type="button" className="btn" onClick={onDownload}><Icon name="download" size="sm" /> Descargar</button>
        <button type="button" className="btn primary" onClick={onClose}>Cerrar</button>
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
      toast(issue ? 'Comprobante emitido' : 'Borrador guardado', invoiceNumber(inv), issue ? 'ok' : undefined);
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
      title="Nueva factura"
      sub="Factura o boleta manual con líneas libres"
      footer={
        <>
          <button type="button" className="btn" onClick={onClose} disabled={!!busy}>
            Cancelar
          </button>
          <button type="button" className="btn" onClick={() => void submit(false)} disabled={!valid || !!busy}>
            {busy === 'draft' ? 'Guardando…' : 'Guardar borrador'}
          </button>
          {canIssue ? (
            <button type="button" className="btn primary" onClick={() => void submit(true)} disabled={!valid || !!busy}>
              {busy === 'issue' ? 'Emitiendo…' : 'Emitir'}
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
          Tipo de comprobante
          <Select value={type} onChange={(v) => setType(v as 'invoice' | 'receipt')} options={[['invoice', 'Factura'], ['receipt', 'Boleta']]} />
        </label>
        <label className="field">
          Moneda
          <Select value={currency} onChange={(v) => setCurrency(v as 'PEN' | 'USD')} options={[['PEN', 'Soles (S/)'], ['USD', 'Dólares ($)']]} />
        </label>
        <label className="field">
          Tratamiento
          <Select value={taxTreatment} onChange={(v) => setTaxTreatment(v as 'taxed' | 'export')} options={[['taxed', 'Gravado (IGV)'], ['export', 'Exportación (sin IGV)']]} />
        </label>
        <label className="field">
          Vencimiento <span className="sub">(opcional)</span>
          <input className="input" type="date" value={dueDate} min={new Date().toISOString().slice(0, 10)} onChange={(e) => setDueDate(e.target.value)} />
        </label>
      </div>

      <h4 style={{ margin: '16px 0 8px' }}>Líneas</h4>
      <div style={{ display: 'grid', gridTemplateColumns: '1fr 80px 120px 36px', gap: 8, marginBottom: 4 }} aria-hidden="true">
        <span className="sub">Descripción</span>
        <span className="sub">Cant.</span>
        <span className="sub">P. unitario</span>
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
              placeholder="Descripción"
              aria-label={`Descripción de la línea ${idx + 1}`}
              onChange={(e) => setItem(idx, { description: e.target.value })}
            />
            <input
              className="input"
              type="number"
              min="0.01"
              step="any"
              value={it.quantity}
              aria-label={`Cantidad de la línea ${idx + 1}`}
              onChange={(e) => setItem(idx, { quantity: e.target.value })}
            />
            <input
              className="input"
              type="number"
              min="0.01"
              step="0.01"
              value={it.price}
              placeholder="P. unitario"
              aria-label={`Precio unitario de la línea ${idx + 1}`}
              onChange={(e) => setItem(idx, { price: e.target.value })}
            />
            <button type="button" className="btn icon sm ghost" onClick={() => removeItem(idx)} disabled={items.length <= 1} aria-label={`Quitar la línea ${idx + 1}`}>
              <Icon name="trash" size="sm" />
            </button>
          </div>
        ))}
      </div>
      <button type="button" className="btn sm" style={{ marginTop: 8 }} onClick={addItem}>
        <Icon name="plus" size="sm" /> Agregar línea
      </button>

      <label className="field full" style={{ marginTop: 16 }}>
        Notas <span className="sub">(opcional)</span>
        <textarea className="input" rows={2} maxLength={2000} value={notes} onChange={(e) => setNotes(e.target.value)} />
      </label>

      <Note icon="info" style={{ marginTop: 12 }}>
        Subtotal (sin IGV): <b>{moneyMinor(subtotalMinor, currency)}</b>. El IGV y el total definitivos los calcula el sistema al guardar según el tratamiento tributario.
      </Note>
    </Modal>
  );
}
