/**
 * Vista «conciliación» (#conciliacion) — Conciliación de la liquidación de la pasarela.
 *
 * Importa el reporte de settlement del proveedor (CSV) y cuadra cada cobro contra los
 * pagos registrados: `matched` (igual importe), `difference` (importe distinto → revisar)
 * o `unmatched` (sin pago; los reembolsos/contracargos/ajustes también quedan aquí).
 * Permisos: ver = billing.payment.view, importar = billing.payment.validate.
 */
import { useMemo, useState } from 'react';
import { useTranslation } from 'react-i18next';
import i18n from '../../i18n';
import {
  isProblem,
  SETTLEMENT_STATUS_LABELS,
  SETTLEMENT_TYPE_LABELS,
  type PaymentMethodOption,
  type SettlementImportResult,
  type SettlementLine,
  type SettlementStatus,
} from '@hub/api';
import { useApp } from '../../app/context';
import { useViewState } from '../../app/storage';
import type { ViewProps } from '../../app/routes';
import { DataTable, type Column } from '../../components/DataTable';
import { Icon } from '../../components/Icon';
import { Modal } from '../../components/Modal';
import { Chip, EmptyState, Note, PageHead, Select, StatLine, Toolbar } from '../../components/ui';
import { hub } from '../../auth/client';
import { errorText, moneyMinor, useCan, useLoad } from './clientes/shared';

// Textos propios de la vista, co-ubicados en su espacio de nombres.
const NS = 'conciliacion-view';
i18n.addResourceBundle('es', NS, {
  colDate: 'Fecha',
  colType: 'Tipo',
  colTxId: 'ID de la transacción',
  colGross: 'Bruto',
  colFee: 'Comisión',
  colNet: 'Neto',
  colPayout: 'Abono',
  status: 'Estado',
  colPayment: 'Pago',
  linked: 'Vinculado',
  crumbFinance: 'Finanzas',
  title: 'Conciliación de pagos',
  sub: 'Importa el reporte de liquidación de la pasarela y revisa qué cobros cuadran con los pagos registrados.',
  importSettlement: 'Importar liquidación',
  helpStart: 'Un cobro con el mismo importe que su pago queda',
  helpMatched: 'Cuadrada',
  helpDiff: '; si el importe difiere,',
  helpDifference: 'Con diferencia',
  helpNone: '(revísalo); si no hay pago,',
  helpUnmatched: 'Sin pago',
  helpEnd: '. Reembolsos, contracargos y ajustes quedan como «Sin pago» para revisión. El neto es bruto menos comisión.',
  statGross: 'Bruto liquidado',
  statFee: 'Comisión retenida',
  statNet: 'Neto abonado',
  statLines: 'Líneas',
  filterByStatus: 'Filtrar por estado',
  clearFilter: 'Quitar filtro',
  loading: 'Cargando…',
  onPage: '{{n}} en esta página',
  paymentMethod: 'Método de pago',
  noMethods: 'Sin métodos',
  allStatuses: 'Todos los estados',
  from: 'Desde',
  to: 'hasta',
  order: 'Orden',
  sortRecentDate: 'Fecha reciente',
  sortOldDate: 'Fecha antigua',
  sortRecentImport: 'Importación reciente',
  sortGross: 'Mayor bruto',
  loadError: 'No se pudo cargar la conciliación:',
  retry: 'Reintentar',
  emptyFiltered: 'Sin líneas que coincidan',
  empty: 'Aún no hay liquidaciones importadas',
  emptyFilteredText: 'Ajusta los filtros.',
  emptyText: 'Importa el reporte CSV de tu pasarela para empezar a conciliar.',
  caption: 'Líneas de liquidación',
  prev: 'Anterior',
  next: 'Siguiente',
  errMethod: 'Elige el método de pago de la liquidación.',
  errFile: 'Pega el CSV o sube el archivo de la liquidación.',
  imported: 'Liquidación importada',
  importedText: '{{imported}} nuevas · {{matched}} cuadradas',
  dialogSub: 'El reporte de settlement de tu pasarela (CSV).',
  close: 'Cerrar',
  cancel: 'Cancelar',
  importing: 'Importando…',
  import: 'Importar',
  resNew: 'Nuevas',
  resMatched: 'Cuadradas',
  resDuplicated: 'Repetidas',
  rowsWithError: '{{n}} fila(s) con error:',
  importComplete: 'Importación completa. Las filas repetidas se ignoran, así que puedes reimportar el mismo archivo sin duplicar.',
  csvFile: 'Archivo CSV',
  orPaste: 'o pega el contenido',
  columns: 'Columnas:',
  colsDate: '(AAAA-MM-DD),',
  colsType: '(cobro/reembolso/contracargo/ajuste),',
  colsCurrency: '(PEN/USD) y',
  colsEnd: '(opcional). El neto se calcula solo.',
});
i18n.addResourceBundle('en', NS, {
  colDate: 'Date',
  colType: 'Type',
  colTxId: 'Transaction ID',
  colGross: 'Gross',
  colFee: 'Fee',
  colNet: 'Net',
  colPayout: 'Payout',
  status: 'Status',
  colPayment: 'Payment',
  linked: 'Linked',
  crumbFinance: 'Finance',
  title: 'Payment reconciliation',
  sub: 'Import the gateway settlement report and check which charges match the recorded payments.',
  importSettlement: 'Import settlement',
  helpStart: 'A charge with the same amount as its payment is marked',
  helpMatched: 'Matched',
  helpDiff: '; if the amount differs,',
  helpDifference: 'With difference',
  helpNone: '(review it); if there is no payment,',
  helpUnmatched: 'No payment',
  helpEnd: '. Refunds, chargebacks and adjustments remain as “No payment” for review. Net is gross minus fee.',
  statGross: 'Gross settled',
  statFee: 'Fees withheld',
  statNet: 'Net paid out',
  statLines: 'Lines',
  filterByStatus: 'Filter by status',
  clearFilter: 'Clear filter',
  loading: 'Loading…',
  onPage: '{{n}} on this page',
  paymentMethod: 'Payment method',
  noMethods: 'No methods',
  allStatuses: 'All statuses',
  from: 'From',
  to: 'to',
  order: 'Sort',
  sortRecentDate: 'Newest date',
  sortOldDate: 'Oldest date',
  sortRecentImport: 'Latest import',
  sortGross: 'Highest gross',
  loadError: 'Could not load the reconciliation:',
  retry: 'Retry',
  emptyFiltered: 'No matching lines',
  empty: 'No settlements imported yet',
  emptyFilteredText: 'Adjust the filters.',
  emptyText: 'Import your gateway\'s CSV report to start reconciling.',
  caption: 'Settlement lines',
  prev: 'Previous',
  next: 'Next',
  errMethod: 'Choose the payment method for the settlement.',
  errFile: 'Paste the CSV or upload the settlement file.',
  imported: 'Settlement imported',
  importedText: '{{imported}} new · {{matched}} matched',
  dialogSub: 'Your gateway\'s settlement report (CSV).',
  close: 'Close',
  cancel: 'Cancel',
  importing: 'Importing…',
  import: 'Import',
  resNew: 'New',
  resMatched: 'Matched',
  resDuplicated: 'Duplicated',
  rowsWithError: '{{n}} row(s) with errors:',
  importComplete: 'Import complete. Repeated rows are ignored, so you can re-import the same file without duplicates.',
  csvFile: 'CSV file',
  orPaste: 'or paste the contents',
  columns: 'Columns:',
  colsDate: '(YYYY-MM-DD),',
  colsType: '(cobro/reembolso/contracargo/ajuste),',
  colsCurrency: '(PEN/USD) and',
  colsEnd: '(optional). Net is calculated automatically.',
});

const PER = 50;
const billing = hub.billing;

const DAYFMT = new Intl.DateTimeFormat('es-PE', { dateStyle: 'medium' });
/** Fecha-solo (AAAA-MM-DD) como medianoche local: evita el corrimiento de un día que da `new Date('AAAA-MM-DD')` (UTC) en zonas negativas. */
const fDay = (iso: string | null) => (iso ? DAYFMT.format(new Date(`${iso}T00:00:00`)) : '—');

const STATUS_TONE: Record<SettlementStatus, 'ok' | 'danger' | 'warn'> = { matched: 'ok', difference: 'danger', unmatched: 'warn' };
const methodLabel = (m: PaymentMethodOption) => m.name;

export default function ConciliacionView(_props: ViewProps) {
  const { t } = useTranslation(NS);
  const can = useCan();
  const canImport = can('billing.payment.validate');
  const canMethods = can('billing.payment.create');

  const methods = useLoad(() => (canMethods ? billing.paymentMethods() : Promise.resolve([])), [canMethods]);
  const methodList = methods.data ?? [];
  // Por defecto, el primer método de pasarela (tarjeta); si no hay, el primero.
  const defaultMethod = useMemo(() => methodList.find((m) => m.kind === 'card_gateway')?.id ?? methodList[0]?.id ?? '', [methodList]);

  const [method, setMethod] = useViewState('conc.method', '');
  const activeMethod = method || defaultMethod;
  const [status, setStatus] = useViewState('conc.status', '');
  const [from, setFrom] = useViewState('conc.from', '');
  const [to, setTo] = useViewState('conc.to', '');
  const [sort, setSort] = useViewState('conc.sort', '-settlement_date');
  const [cursor, setCursor] = useState<string | null>(null);
  const [importing, setImporting] = useState(false);

  const scope = useMemo(() => ({ payment_method_id: activeMethod || undefined, from: from || undefined, to: to || undefined }), [activeMethod, from, to]);
  const list = useLoad(
    () => billing.settlements({ sort, cursor, size: PER, filter: { ...scope, status: (status || undefined) as SettlementStatus | undefined } }),
    [sort, cursor, scope, status],
  );
  const summary = useLoad(() => billing.settlementSummary(scope), [scope]);
  const rows = list.data?.data ?? [];
  const meta = list.data?.meta;
  const s = summary.data;

  const reload = () => { list.reload(); summary.reload(); };
  const upd = (f: (v: string) => void) => (v: string) => { f(v); setCursor(null); };
  const toggleStatus = (st: SettlementStatus) => { setStatus((cur) => (cur === st ? '' : st)); setCursor(null); };

  const currency = rows[0]?.currency ?? 'PEN';
  const columns: Column<SettlementLine>[] = [
    { key: 'd', header: t('colDate'), className: 'nw', render: (l) => fDay(l.settlement_date) },
    { key: 't', header: t('colType'), render: (l) => SETTLEMENT_TYPE_LABELS[l.transaction_type] },
    { key: 'x', header: t('colTxId'), className: 'mono', render: (l) => l.external_id },
    { key: 'g', header: t('colGross'), align: 'r', className: 'nw', render: (l) => moneyMinor(l.gross_minor, l.currency) },
    { key: 'f', header: t('colFee'), align: 'r', className: 'nw', render: (l) => moneyMinor(l.fee_minor, l.currency) },
    { key: 'n', header: t('colNet'), align: 'r', className: 'nw strong', render: (l) => moneyMinor(l.net_minor, l.currency) },
    { key: 'r', header: t('colPayout'), className: 'mono', render: (l) => l.payout_reference || '—' },
    { key: 's', header: t('status'), render: (l) => <Chip kind={STATUS_TONE[l.status]}>{SETTLEMENT_STATUS_LABELS[l.status]}</Chip> },
    { key: 'p', header: t('colPayment'), render: (l) => (l.matched_payment_id ? <Chip kind="ok" icon="check">{t('linked')}</Chip> : <span className="sub">—</span>) },
  ];

  return (
    <>
      <PageHead
        crumbs={[[t('crumbFinance'), 'facturas'], [t('title')]]}
        title={t('title')}
        sub={t('sub')}
        actions={canImport ? <button type="button" className="btn primary" onClick={() => setImporting(true)}><Icon name="upload" size="sm" /> {t('importSettlement')}</button> : null}
      />

      <Note icon="info" style={{ marginBottom: 12 }}>
        {t('helpStart')} <b>{t('helpMatched')}</b>{t('helpDiff')} <b>{t('helpDifference')}</b> {t('helpNone')} <b>{t('helpUnmatched')}</b>{t('helpEnd')}
      </Note>

      {s ? (
        <StatLine
          items={[
            { label: t('statGross'), value: moneyMinor(s.gross_minor, currency) },
            { label: t('statFee'), value: moneyMinor(s.fee_minor, currency), tone: 'warn' },
            { label: t('statNet'), value: moneyMinor(s.net_minor, currency), tone: 'ok' },
            { label: t('statLines'), value: s.lines },
          ]}
        />
      ) : null}

      {/* Tiles de estado clicables → filtran la tabla (tarjetas interactivas). */}
      {s && s.lines > 0 ? (
        <div className="statline" role="group" aria-label={t('filterByStatus')} style={{ display: 'flex', gap: 10, flexWrap: 'wrap', marginBottom: 16 }}>
          {(['matched', 'difference', 'unmatched'] as SettlementStatus[]).map((st) => (
            <button
              key={st}
              type="button"
              className={`btn${status === st ? ' primary' : ''}`}
              aria-pressed={status === st}
              onClick={() => toggleStatus(st)}
            >
              <Chip kind={STATUS_TONE[st]}>{SETTLEMENT_STATUS_LABELS[st]}</Chip>
              <b style={{ marginLeft: 6 }}>{st === 'matched' ? s.matched : st === 'difference' ? s.difference : s.unmatched}</b>
            </button>
          ))}
          {status ? <button type="button" className="btn sm ghost" onClick={() => toggleStatus(status as SettlementStatus)}>{t('clearFilter')}</button> : null}
        </div>
      ) : null}

      <section className="card">
        <Toolbar count={list.loading ? t('loading') : t('onPage', { n: `${rows.length}${meta?.next_cursor ? '+' : ''}` })}>
          <Select
            value={activeMethod}
            onChange={upd(setMethod)}
            label={t('paymentMethod')}
            options={methodList.length ? methodList.map((m): [string, string] => [m.id, methodLabel(m)]) : [['', t('noMethods')]]}
            disabled={methods.loading || methodList.length === 0}
          />
          <Select value={status} onChange={upd(setStatus)} label={t('status')} options={[['', t('allStatuses')], ...(['matched', 'difference', 'unmatched'] as SettlementStatus[]).map((st): [string, string] => [st, SETTLEMENT_STATUS_LABELS[st]])]} />
          <label className="sub" style={{ display: 'inline-flex', gap: 4, alignItems: 'center' }}>{t('from')}<input className="input" type="date" value={from} onChange={(e) => upd(setFrom)(e.target.value)} /></label>
          <label className="sub" style={{ display: 'inline-flex', gap: 4, alignItems: 'center' }}>{t('to')}<input className="input" type="date" value={to} onChange={(e) => upd(setTo)(e.target.value)} /></label>
          <Select value={sort} onChange={upd(setSort)} label={t('order')} options={[['-settlement_date', t('sortRecentDate')], ['settlement_date', t('sortOldDate')], ['-created_at', t('sortRecentImport')], ['-gross_minor', t('sortGross')]]} />
        </Toolbar>

        {list.error ? (
          <div className="card-b"><Note kind="warn" icon="tri" role="alert">{t('loadError')} {errorText(list.error)} <button type="button" className="btn sm" onClick={list.reload}>{t('retry')}</button></Note></div>
        ) : !list.loading && rows.length === 0 ? (
          <EmptyState
            icon="check"
            title={status || from || to ? t('emptyFiltered') : t('empty')}
            text={status || from || to ? t('emptyFilteredText') : t('emptyText')}
            action={canImport && !(status || from || to) ? <button type="button" className="btn sm primary" onClick={() => setImporting(true)}><Icon name="upload" size="sm" /> {t('importSettlement')}</button> : undefined}
          />
        ) : (
          <>
            <DataTable columns={columns} rows={rows} rowKey={(l) => l.id} caption={t('caption')} />
            <div className="card-b" style={{ display: 'flex', justifyContent: 'flex-end', gap: 8 }}>
              <button type="button" className="btn sm" disabled={list.loading || !meta?.prev_cursor} onClick={() => setCursor(meta?.prev_cursor ?? null)}><Icon name="cl" size="sm" /> {t('prev')}</button>
              <button type="button" className="btn sm" disabled={list.loading || !meta?.next_cursor} onClick={() => setCursor(meta?.next_cursor ?? null)}>{t('next')} <Icon name="cr" size="sm" /></button>
            </div>
          </>
        )}
      </section>

      {importing ? (
        <ImportDialog
          methods={methodList}
          defaultMethod={activeMethod}
          onClose={() => setImporting(false)}
          onImported={reload}
        />
      ) : null}
    </>
  );
}

/** Modal de importación: elegir método, pegar el CSV o subir el archivo, y ver el resultado. */
function ImportDialog({ methods, defaultMethod, onClose, onImported }: { methods: PaymentMethodOption[]; defaultMethod: string; onClose: () => void; onImported: () => void }) {
  const { t } = useTranslation(NS);
  const { toast } = useApp();
  const [method, setMethod] = useState(defaultMethod);
  const [csv, setCsv] = useState('');
  const [file, setFile] = useState<File | null>(null);
  const [busy, setBusy] = useState(false);
  const [msg, setMsg] = useState<string | null>(null);
  const [result, setResult] = useState<SettlementImportResult | null>(null);

  const submit = async () => {
    if (!method) { setMsg(t('errMethod')); return; }
    if (!file && csv.trim() === '') { setMsg(t('errFile')); return; }
    setBusy(true); setMsg(null);
    try {
      const r = await billing.importSettlements(method, file ? { file } : { csv });
      setResult(r);
      toast(t('imported'), t('importedText', { imported: r.imported, matched: r.matched }), 'ok');
      onImported();
    } catch (e) {
      setMsg(errorText(e));
      if (isProblem(e) && e.status === 422) setMsg(errorText(e));
    } finally { setBusy(false); }
  };

  return (
    <Modal
      open
      onClose={onClose}
      title={t('importSettlement')}
      sub={t('dialogSub')}
      footer={
        result ? (
          <button type="button" className="btn primary" onClick={onClose}>{t('close')}</button>
        ) : (
          <>
            <button type="button" className="btn" onClick={onClose}>{t('cancel')}</button>
            <button type="button" className="btn primary" disabled={busy} onClick={() => void submit()}>{busy ? t('importing') : t('import')}</button>
          </>
        )
      }
    >
      {result ? (
        <div style={{ display: 'grid', gap: 12 }}>
          <StatLine
            style={{ marginBottom: 0 }}
            items={[
              { label: t('resNew'), value: result.imported },
              { label: t('resMatched'), value: result.matched, tone: 'ok' },
              { label: t('helpDifference'), value: result.difference, tone: 'danger' },
              { label: t('helpUnmatched'), value: result.unmatched, tone: 'warn' },
              { label: t('resDuplicated'), value: result.duplicated },
            ]}
          />
          {result.errors.length ? (
            <Note kind="warn" icon="tri">
              <b>{t('rowsWithError', { n: result.errors.length })}</b>
              <ul style={{ margin: '6px 0 0', paddingLeft: 18 }}>{result.errors.slice(0, 10).map((e, i) => <li key={i}>{e}</li>)}</ul>
            </Note>
          ) : <Note icon="info">{t('importComplete')}</Note>}
        </div>
      ) : (
        <div style={{ display: 'grid', gap: 14 }}>
          <label className="field">{t('paymentMethod')}
            <select className="select" value={method} onChange={(e) => setMethod(e.target.value)}>
              {methods.length === 0 ? <option value="">{t('noMethods')}</option> : null}
              {methods.map((m) => <option key={m.id} value={m.id}>{methodLabel(m)}</option>)}
            </select>
          </label>
          <label className="field">{t('csvFile')}
            <input className="input" type="file" accept=".csv,text/csv,text/plain" onChange={(e) => setFile(e.target.files?.[0] ?? null)} />
          </label>
          <label className="field">{t('orPaste')}
            <textarea className="textarea" rows={6} value={csv} onChange={(e) => setCsv(e.target.value)} placeholder={'fecha,tipo,external_id,bruto,comision,moneda,referencia\n2026-12-10,cobro,MP-123,450.00,15.50,PEN,ABONO-7'} disabled={!!file} spellCheck={false} />
          </label>
          <Note icon="info">
            {t('columns')} <code>fecha</code> {t('colsDate')} <code>tipo</code> {t('colsType')} <code>external_id</code>, <code>bruto</code>, <code>comision</code>, <code>moneda</code> {t('colsCurrency')} <code>referencia</code> {t('colsEnd')}
          </Note>
          <div className="err" role="alert">{msg}</div>
        </div>
      )}
    </Modal>
  );
}
