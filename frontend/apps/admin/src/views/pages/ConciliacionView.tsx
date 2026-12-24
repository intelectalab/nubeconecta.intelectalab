/**
 * Vista «conciliación» (#conciliacion) — Conciliación de la liquidación de la pasarela.
 *
 * Importa el reporte de settlement del proveedor (CSV) y cuadra cada cobro contra los
 * pagos registrados: `matched` (igual importe), `difference` (importe distinto → revisar)
 * o `unmatched` (sin pago; los reembolsos/contracargos/ajustes también quedan aquí).
 * Permisos: ver = billing.payment.view, importar = billing.payment.validate.
 */
import { useMemo, useState } from 'react';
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

const PER = 50;
const billing = hub.billing;

const DAYFMT = new Intl.DateTimeFormat('es-PE', { dateStyle: 'medium' });
/** Fecha-solo (AAAA-MM-DD) como medianoche local: evita el corrimiento de un día que da `new Date('AAAA-MM-DD')` (UTC) en zonas negativas. */
const fDay = (iso: string | null) => (iso ? DAYFMT.format(new Date(`${iso}T00:00:00`)) : '—');

const STATUS_TONE: Record<SettlementStatus, 'ok' | 'danger' | 'warn'> = { matched: 'ok', difference: 'danger', unmatched: 'warn' };
const methodLabel = (m: PaymentMethodOption) => m.name;

export default function ConciliacionView(_props: ViewProps) {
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
    { key: 'd', header: 'Fecha', className: 'nw', render: (l) => fDay(l.settlement_date) },
    { key: 't', header: 'Tipo', render: (l) => SETTLEMENT_TYPE_LABELS[l.transaction_type] },
    { key: 'x', header: 'ID de la transacción', className: 'mono', render: (l) => l.external_id },
    { key: 'g', header: 'Bruto', align: 'r', className: 'nw', render: (l) => moneyMinor(l.gross_minor, l.currency) },
    { key: 'f', header: 'Comisión', align: 'r', className: 'nw', render: (l) => moneyMinor(l.fee_minor, l.currency) },
    { key: 'n', header: 'Neto', align: 'r', className: 'nw strong', render: (l) => moneyMinor(l.net_minor, l.currency) },
    { key: 'r', header: 'Abono', className: 'mono', render: (l) => l.payout_reference || '—' },
    { key: 's', header: 'Estado', render: (l) => <Chip kind={STATUS_TONE[l.status]}>{SETTLEMENT_STATUS_LABELS[l.status]}</Chip> },
    { key: 'p', header: 'Pago', render: (l) => (l.matched_payment_id ? <Chip kind="ok" icon="check">Vinculado</Chip> : <span className="sub">—</span>) },
  ];

  return (
    <>
      <PageHead
        crumbs={[['Finanzas', 'facturas'], ['Conciliación de pagos']]}
        title="Conciliación de pagos"
        sub="Importa el reporte de liquidación de la pasarela y revisa qué cobros cuadran con los pagos registrados."
        actions={canImport ? <button type="button" className="btn primary" onClick={() => setImporting(true)}><Icon name="upload" size="sm" /> Importar liquidación</button> : null}
      />

      <Note icon="info" style={{ marginBottom: 12 }}>
        Un cobro con el mismo importe que su pago queda <b>Cuadrada</b>; si el importe difiere, <b>Con diferencia</b> (revísalo); si no hay pago, <b>Sin pago</b>. Reembolsos, contracargos y ajustes quedan como «Sin pago» para revisión. El neto es bruto menos comisión.
      </Note>

      {s ? (
        <StatLine
          items={[
            { label: 'Bruto liquidado', value: moneyMinor(s.gross_minor, currency) },
            { label: 'Comisión retenida', value: moneyMinor(s.fee_minor, currency), tone: 'warn' },
            { label: 'Neto abonado', value: moneyMinor(s.net_minor, currency), tone: 'ok' },
            { label: 'Líneas', value: s.lines },
          ]}
        />
      ) : null}

      {/* Tiles de estado clicables → filtran la tabla (tarjetas interactivas). */}
      {s && s.lines > 0 ? (
        <div className="statline" role="group" aria-label="Filtrar por estado" style={{ display: 'flex', gap: 10, flexWrap: 'wrap', marginBottom: 16 }}>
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
          {status ? <button type="button" className="btn sm ghost" onClick={() => toggleStatus(status as SettlementStatus)}>Quitar filtro</button> : null}
        </div>
      ) : null}

      <section className="card">
        <Toolbar count={list.loading ? 'Cargando…' : `${rows.length}${meta?.next_cursor ? '+' : ''} en esta página`}>
          <Select
            value={activeMethod}
            onChange={upd(setMethod)}
            label="Método de pago"
            options={methodList.length ? methodList.map((m): [string, string] => [m.id, methodLabel(m)]) : [['', 'Sin métodos']]}
            disabled={methods.loading || methodList.length === 0}
          />
          <Select value={status} onChange={upd(setStatus)} label="Estado" options={[['', 'Todos los estados'], ...(['matched', 'difference', 'unmatched'] as SettlementStatus[]).map((st): [string, string] => [st, SETTLEMENT_STATUS_LABELS[st]])]} />
          <label className="sub" style={{ display: 'inline-flex', gap: 4, alignItems: 'center' }}>Desde<input className="input" type="date" value={from} onChange={(e) => upd(setFrom)(e.target.value)} /></label>
          <label className="sub" style={{ display: 'inline-flex', gap: 4, alignItems: 'center' }}>hasta<input className="input" type="date" value={to} onChange={(e) => upd(setTo)(e.target.value)} /></label>
          <Select value={sort} onChange={upd(setSort)} label="Orden" options={[['-settlement_date', 'Fecha reciente'], ['settlement_date', 'Fecha antigua'], ['-created_at', 'Importación reciente'], ['-gross_minor', 'Mayor bruto']]} />
        </Toolbar>

        {list.error ? (
          <div className="card-b"><Note kind="warn" icon="tri" role="alert">No se pudo cargar la conciliación: {errorText(list.error)} <button type="button" className="btn sm" onClick={list.reload}>Reintentar</button></Note></div>
        ) : !list.loading && rows.length === 0 ? (
          <EmptyState
            icon="check"
            title={status || from || to ? 'Sin líneas que coincidan' : 'Aún no hay liquidaciones importadas'}
            text={status || from || to ? 'Ajusta los filtros.' : 'Importa el reporte CSV de tu pasarela para empezar a conciliar.'}
            action={canImport && !(status || from || to) ? <button type="button" className="btn sm primary" onClick={() => setImporting(true)}><Icon name="upload" size="sm" /> Importar liquidación</button> : undefined}
          />
        ) : (
          <>
            <DataTable columns={columns} rows={rows} rowKey={(l) => l.id} caption="Líneas de liquidación" />
            <div className="card-b" style={{ display: 'flex', justifyContent: 'flex-end', gap: 8 }}>
              <button type="button" className="btn sm" disabled={list.loading || !meta?.prev_cursor} onClick={() => setCursor(meta?.prev_cursor ?? null)}><Icon name="cl" size="sm" /> Anterior</button>
              <button type="button" className="btn sm" disabled={list.loading || !meta?.next_cursor} onClick={() => setCursor(meta?.next_cursor ?? null)}>Siguiente <Icon name="cr" size="sm" /></button>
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
  const { toast } = useApp();
  const [method, setMethod] = useState(defaultMethod);
  const [csv, setCsv] = useState('');
  const [file, setFile] = useState<File | null>(null);
  const [busy, setBusy] = useState(false);
  const [msg, setMsg] = useState<string | null>(null);
  const [result, setResult] = useState<SettlementImportResult | null>(null);

  const submit = async () => {
    if (!method) { setMsg('Elige el método de pago de la liquidación.'); return; }
    if (!file && csv.trim() === '') { setMsg('Pega el CSV o sube el archivo de la liquidación.'); return; }
    setBusy(true); setMsg(null);
    try {
      const r = await billing.importSettlements(method, file ? { file } : { csv });
      setResult(r);
      toast('Liquidación importada', `${r.imported} nuevas · ${r.matched} cuadradas`, 'ok');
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
      title="Importar liquidación"
      sub="El reporte de settlement de tu pasarela (CSV)."
      footer={
        result ? (
          <button type="button" className="btn primary" onClick={onClose}>Cerrar</button>
        ) : (
          <>
            <button type="button" className="btn" onClick={onClose}>Cancelar</button>
            <button type="button" className="btn primary" disabled={busy} onClick={() => void submit()}>{busy ? 'Importando…' : 'Importar'}</button>
          </>
        )
      }
    >
      {result ? (
        <div style={{ display: 'grid', gap: 12 }}>
          <StatLine
            style={{ marginBottom: 0 }}
            items={[
              { label: 'Nuevas', value: result.imported },
              { label: 'Cuadradas', value: result.matched, tone: 'ok' },
              { label: 'Con diferencia', value: result.difference, tone: 'danger' },
              { label: 'Sin pago', value: result.unmatched, tone: 'warn' },
              { label: 'Repetidas', value: result.duplicated },
            ]}
          />
          {result.errors.length ? (
            <Note kind="warn" icon="tri">
              <b>{result.errors.length} fila(s) con error:</b>
              <ul style={{ margin: '6px 0 0', paddingLeft: 18 }}>{result.errors.slice(0, 10).map((e, i) => <li key={i}>{e}</li>)}</ul>
            </Note>
          ) : <Note icon="info">Importación completa. Las filas repetidas se ignoran, así que puedes reimportar el mismo archivo sin duplicar.</Note>}
        </div>
      ) : (
        <div style={{ display: 'grid', gap: 14 }}>
          <label className="field">Método de pago
            <select className="select" value={method} onChange={(e) => setMethod(e.target.value)}>
              {methods.length === 0 ? <option value="">Sin métodos</option> : null}
              {methods.map((m) => <option key={m.id} value={m.id}>{methodLabel(m)}</option>)}
            </select>
          </label>
          <label className="field">Archivo CSV
            <input className="input" type="file" accept=".csv,text/csv,text/plain" onChange={(e) => setFile(e.target.files?.[0] ?? null)} />
          </label>
          <label className="field">o pega el contenido
            <textarea className="textarea" rows={6} value={csv} onChange={(e) => setCsv(e.target.value)} placeholder={'fecha,tipo,external_id,bruto,comision,moneda,referencia\n2026-12-10,cobro,MP-123,450.00,15.50,PEN,ABONO-7'} disabled={!!file} spellCheck={false} />
          </label>
          <Note icon="info">
            Columnas: <code>fecha</code> (AAAA-MM-DD), <code>tipo</code> (cobro/reembolso/contracargo/ajuste), <code>external_id</code>, <code>bruto</code>, <code>comision</code>, <code>moneda</code> (PEN/USD) y <code>referencia</code> (opcional). El neto se calcula solo.
          </Note>
          <div className="err" role="alert">{msg}</div>
        </div>
      )}
    </Modal>
  );
}
