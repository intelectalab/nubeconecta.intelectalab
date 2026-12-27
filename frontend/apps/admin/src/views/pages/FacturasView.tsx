/**
 * Vista «facturas» (#facturas[/número]) — Facturas y pagos.
 * Guía: prototipo/panel.html vFacturas (l.1884), facRows, invTable,
 * emitDocDlg (l.3384) y acciones facPage / clearFac.
 * Param: número de comprobante (abre su detalle) o texto de búsqueda.
 */
import { useEffect, useMemo } from 'react';
import { useTranslation } from 'react-i18next';
import i18n from '../../i18n';
import type { TFunction } from 'i18next';
import { ClientDatalist, useActions } from '../../app/actions';
import { useApp, useMoney } from '../../app/context';
import type { ViewProps } from '../../app/routes';
import { filterParam, parseFilterParam } from '../../app/filterParam';
import { useViewState } from '../../app/storage';
import { DualMoney } from '../../components/Money';
import { Icon } from '../../components/Icon';
import { EmptyState, PageHead, Pager, SearchBox, Select, StatLine } from '../../components/ui';
import { addD, addInv, CBY, diffD, fInv, findClient, IBY, NF0, norm, sumBy, TODAY } from '../../data';
import type { Cur, InvoiceType } from '../../data';
import { InvTable, pageOf, PER } from './finanzas/shared';
import InvoiceList from './facturas/InvoiceList';
import { LIVE } from './clientes/shared';

// Textos propios de la vista, co-ubicados en su espacio de nombres.
const NS = 'facturas-view';
i18n.addResourceBundle('es', NS, {
  all: '{{label}}: todos',
  type_Factura: 'Factura',
  type_Boleta: 'Boleta',
  'type_Nota de crédito': 'Nota de crédito',
  'type_Nota de débito': 'Nota de débito',
  sunat_Aceptada: 'Aceptada',
  sunat_Pendiente: 'Pendiente',
  sunat_Rechazada: 'Rechazada',
  sunat_Observada: 'Observada',
  state_Pagada: 'Pagada',
  state_Pendiente: 'Pendiente',
  state_Vencida: 'Vencida',
  state_Aplicada: 'Aplicada',
  issueTitle: 'Emitir comprobante',
  issueSub: 'Se envía a SUNAT al confirmar',
  customer: 'Cliente',
  customerPh: 'Escriba para buscar…',
  type: 'Tipo',
  currency: 'Moneda',
  concept: 'Concepto',
  conceptDefault: 'Hosting cPanel — Pyme (12 meses)',
  amount: 'Valor de venta (sin IGV)',
  dueDays: 'Vence en (días)',
  submit: 'Emitir y enviar',
  pickCustomer: 'Seleccione un cliente existente.',
  validAmount: 'Ingrese un monto válido.',
  issued: 'Comprobante emitido',
  sending: '{{num}} · enviando a SUNAT…',
  accepted: 'Aceptado por SUNAT',
  cdr: '{{num}} · CDR recibido',
  crumb: 'Finanzas',
  title: 'Facturas y pagos',
  sub: 'Comprobantes electrónicos emitidos con un solo RUC para las 4 marcas.',
  statIssued: 'Emitido (30 días)',
  documents: 'Comprobantes',
  statPending: 'Pendientes SUNAT',
  statRejected: 'Rechazados / observados',
  searchPh: 'Número o cliente…',
  searchLabel: 'Buscar comprobantes',
  status: 'Estado',
  count_one: '{{n}} comprobante',
  count_other: '{{n}} comprobantes',
  empty: 'Sin comprobantes',
  emptyText: 'Ningún comprobante coincide con los filtros.',
  clear: 'Limpiar filtros',
}, true, true);
i18n.addResourceBundle('en', NS, {
  all: '{{label}}: all',
  type_Factura: 'Invoice',
  type_Boleta: 'Sales receipt',
  'type_Nota de crédito': 'Credit note',
  'type_Nota de débito': 'Debit note',
  sunat_Aceptada: 'Accepted',
  sunat_Pendiente: 'Pending',
  sunat_Rechazada: 'Rejected',
  sunat_Observada: 'Flagged',
  state_Pagada: 'Paid',
  state_Pendiente: 'Pending',
  state_Vencida: 'Overdue',
  state_Aplicada: 'Applied',
  issueTitle: 'Issue document',
  issueSub: 'It is sent to SUNAT on confirmation',
  customer: 'Customer',
  customerPh: 'Type to search…',
  type: 'Type',
  currency: 'Currency',
  concept: 'Description',
  conceptDefault: 'cPanel hosting — SMB (12 months)',
  amount: 'Net amount (excl. IGV)',
  dueDays: 'Due in (days)',
  submit: 'Issue and send',
  pickCustomer: 'Select an existing customer.',
  validAmount: 'Enter a valid amount.',
  issued: 'Document issued',
  sending: '{{num}} · sending to SUNAT…',
  accepted: 'Accepted by SUNAT',
  cdr: '{{num}} · CDR received',
  crumb: 'Finance',
  title: 'Invoices and payments',
  sub: 'Electronic documents issued under a single RUC for the 4 brands.',
  statIssued: 'Issued (30 days)',
  documents: 'Documents',
  statPending: 'Pending at SUNAT',
  statRejected: 'Rejected / flagged',
  searchPh: 'Number or customer…',
  searchLabel: 'Search documents',
  status: 'Status',
  count_one: '{{n}} document',
  count_other: '{{n}} documents',
  empty: 'No documents',
  emptyText: 'No documents match the filters.',
  clear: 'Clear filters',
}, true, true);

const TYPES = ['Factura', 'Boleta', 'Nota de crédito', 'Nota de débito'];
const SUNATS = ['Aceptada', 'Pendiente', 'Rechazada', 'Observada'];
const STATES = ['Pagada', 'Pendiente', 'Vencida', 'Aplicada'];
const opts = (t: TFunction, label: string, prefix: string, list: string[]): [string, string][] => [['', t('all', { label })], ...list.map((o): [string, string] => [o, t(`${prefix}_${o}`)])];

/** Con backend usa la API real de M-BIL (facturas/InvoiceList); con VITE_DEMO=1, el prototipo. */
export default function FacturasView({ param }: ViewProps) {
  return LIVE ? <InvoiceList param={param} /> : <FacturasDemoView param={param} />;
}

function FacturasDemoView({ param }: Pick<ViewProps, 'param'>) {
  const { brand, dataVersion, dialogs, toast, refresh } = useApp();
  const m = useMoney();
  const act = useActions();
  const { t } = useTranslation(NS);
  const [q, setQ] = useViewState('fac.q', '');
  const [fType, setType] = useViewState('fac.type', '');
  const [fSunat, setSunat] = useViewState('fac.sunat', '');
  const [fSt, setSt] = useViewState('fac.st', '');
  const [page, setPage] = useViewState('fac.page', 0);

  // #facturas/<número>: abre el detalle; otro texto se usa como búsqueda.
  useEffect(() => {
    if (!param) return;
    const fl = parseFilterParam(param);
    if (fl) {
      // Token f~clave=valor de un tile: reemplaza los filtros (type, sunat, st).
      setType(fl.type ?? '');
      setSunat(fl.sunat ?? '');
      setSt(fl.st ?? '');
      setQ('');
      setPage(0);
      return;
    }
    if (IBY[param]) act.openInvoice(param);
    else {
      setQ(param);
      setPage(0);
    }
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [param]);

  const all = useMemo(() => fInv(brand), [brand, dataVersion]);
  const rows = useMemo(() => {
    const qn = norm(q);
    return all
      .filter((v) => (!qn || norm(v.num).includes(qn) || norm(CBY[v.cid]?.name || '').includes(qn)) && (!fType || v.type === fType) && (!fSunat || v.sunat === fSunat) && (!fSt || v.status === fSt))
      .sort((a, b) => b.issue.getTime() - a.issue.getTime() || b.num.localeCompare(a.num));
  }, [all, q, fType, fSunat, fSt, dataVersion]);
  const mon = all.filter((v) => (v.issue.getMonth() === TODAY.getMonth() && v.issue.getFullYear() === 2026) || diffD(TODAY, v.issue) <= 30);
  const pg = pageOf(rows, page);

  const clear = () => {
    setQ('');
    setType('');
    setSunat('');
    setSt('');
    setPage(0);
  };
  const withReset = (fn: (v: string) => void) => (v: string) => {
    fn(v);
    setPage(0);
  };

  const emitDoc = () => {
    dialogs.form({
      title: t('issueTitle'),
      sub: t('issueSub'),
      pre: <ClientDatalist />,
      fields: [
        { id: 'c', label: t('customer'), req: true, full: true, ph: t('customerPh'), list: 'dlClients' },
        { id: 'type', label: t('type'), type: 'select', options: TYPES.map((o): [string, string] => [o, t(`type_${o}`)]), value: 'Factura' },
        { id: 'cur', label: t('currency'), type: 'select', options: [['PEN', 'S/'], ['USD', 'US$']], value: 'PEN' },
        { id: 'd', label: t('concept'), req: true, full: true, value: t('conceptDefault') },
        { id: 'amt', label: t('amount'), type: 'number', step: '0.01', min: 0, value: '349.00', req: true },
        { id: 'days', label: t('dueDays'), type: 'select', options: ['0', '7', '15', '30'], value: '15' },
      ],
      submit: t('submit'),
      validate: (v) => (!findClient(v.c) ? t('pickCustomer') : +v.amt > 0 ? null : t('validAmount')),
      onSubmit: (v) => {
        const c = findClient(v.c);
        if (!c) return;
        const type = v.type as InvoiceType;
        const inv = addInv(c, {
          type,
          cur: v.cur as Cur,
          issue: TODAY,
          due: addD(TODAY, +v.days),
          lines: [{ d: v.d, q: 1, pu: (type === 'Nota de crédito' ? -1 : 1) * +v.amt }],
          sunat: 'Pendiente',
        });
        // Como el prototipo: limpia solo la búsqueda y vuelve a la primera página.
        setQ('');
        setPage(0);
        toast(t('issued'), t('sending', { num: inv.num }), 'info');
        refresh();
        window.setTimeout(() => {
          inv.sunat = 'Aceptada';
          toast(t('accepted'), t('cdr', { num: inv.num }));
          refresh();
        }, 2400);
      },
    });
  };

  return (
    <>
      <PageHead
        crumbs={[[t('crumb'), 'facturas'], [t('title')]]}
        title={t('title')}
        sub={t('sub')}
        actions={
          <button type="button" className="btn primary" onClick={emitDoc}>
            <Icon name="plus" size="sm" />
            {t('issueTitle')}
          </button>
        }
      />
      <StatLine
        items={[
          { label: t('statIssued'), value: <DualMoney r={sumBy(mon.filter((v) => v.type !== 'Nota de crédito'), (v) => [v.total, v.cur])} int /> },
          { label: t('documents'), value: NF0.format(all.length), to: 'facturas', param: filterParam({}) },
          { label: t('statPending'), value: all.filter((v) => v.sunat === 'Pendiente').length, tone: 'warn', to: 'facturas', param: filterParam({ sunat: 'Pendiente' }) },
          { label: t('statRejected'), value: all.filter((v) => v.sunat === 'Rechazada' || v.sunat === 'Observada').length, tone: 'danger', to: 'facturas', param: filterParam({ sunat: 'Rechazada' }) },
        ]}
      />
      <section className="card" aria-label={t('documents')}>
        <div className="toolbar">
          <SearchBox value={q} onChange={withReset(setQ)} placeholder={t('searchPh')} label={t('searchLabel')} />
          <Select value={fType} onChange={withReset(setType)} options={opts(t, t('type'), 'type', TYPES)} label={t('type')} />
          <Select value={fSunat} onChange={withReset(setSunat)} options={opts(t, 'SUNAT', 'sunat', SUNATS)} label="SUNAT" />
          <Select value={fSt} onChange={withReset(setSt)} options={opts(t, t('status'), 'state', STATES)} label={t('status')} />
          <span className="count">{t('count', { count: rows.length, n: NF0.format(rows.length) })}</span>
        </div>
        {rows.length ? (
          <>
            <InvTable list={pg.slice} onOpen={act.openInvoice} money={(v, c) => m.money(v, c)} />
            <Pager
              page={pg.page}
              total={rows.length}
              per={PER}
              onPage={(p) => {
                setPage(p);
                document.getElementById('main')?.scrollTo?.({ top: 0 });
              }}
            />
          </>
        ) : (
          <EmptyState
            title={t('empty')}
            text={t('emptyText')}
            icon="receipt"
            action={
              <button type="button" className="btn sm" onClick={clear}>
                {t('clear')}
              </button>
            }
          />
        )}
      </section>
    </>
  );
}
