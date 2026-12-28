/**
 * Vista «cobranza» (#cobranza[/pestaña]) — Bandeja de cobranza.
 * Guía: prototipo/panel.html vCobranza (l.1659) y acciones cobTab, cobSel,
 * remind, commit, commitDone, validate, reject, bulkRemind, clearCob (l.3423-3439).
 */
import { useEffect, useMemo, useRef, type ReactNode } from 'react';
import { useTranslation } from 'react-i18next';
import i18n from '../../i18n';
import { useActions } from '../../app/actions';
import { useApp, useMoney } from '../../app/context';
import type { ViewProps } from '../../app/routes';
import { useViewState } from '../../app/storage';
import { DualMoney } from '../../components/Money';
import { Icon } from '../../components/Icon';
import { Chip, ClientLink, DayChip, EmptyState, Link, Note, PageHead, Pager, SearchBox, StatLine, Tabs } from '../../components/ui';
import { addD, CBY, commits, diffD, fD, fDs, fInv, fromIso, fT, IBY, iso, NOW, norm, plural, saldo, SEQ, sumBy, TODAY, vouchers } from '../../data';
import type { Invoice } from '../../data';
import { LIVE } from './clientes/shared';
import CollectionsView from './cobranza/CollectionsView';
import { activeCommit, cobData, InvLink, pageOf, PER, seqFor, SeqTimeline } from './finanzas/shared';

// Textos propios de la vista, co-ubicados en su espacio de nombres.
const NS = 'cobranza-view';
i18n.addResourceBundle('es', NS, {
  tab_pronto: 'Vence pronto',
  tab_vencidas: 'Vencidas',
  tab_vouchers: 'Vouchers por validar',
  tab_compromisos: 'Compromisos',
  tab_suspensiones: 'Suspensiones programadas',
  finalSent: 'Aviso final enviado',
  reminderSent: 'Recordatorio enviado',
  emailWhatsapp: 'correo y WhatsApp',
  promiseTitle: 'Registrar compromiso de pago',
  promisedDate: 'Fecha comprometida',
  amountIn: 'Monto ({{symbol}})',
  recordedBy: 'Registrado por',
  confirmedBy: 'Confirmado por',
  chCall: 'Llamada',
  chEmail: 'Correo',
  note: 'Nota',
  promisePause: 'Mientras el compromiso esté vigente se pausan la suspensión y el recargo por mora de este comprobante.',
  savePromise: 'Registrar compromiso',
  errDate: 'Indique la fecha comprometida.',
  errPast: 'La fecha no puede ser anterior a hoy.',
  errMax: 'El plazo máximo de un compromiso es 30 días.',
  errAmount: 'Ingrese un monto válido.',
  confirmedVia: 'Confirmado por {{channel}}',
  promiseSaved: 'Compromiso registrado',
  pausedUntil: 'Suspensión en pausa hasta el {{date}}',
  keptTitle: 'Marcar compromiso como cumplido',
  keptBodyStart: 'Se registrará el pago de {{amount}} del comprobante',
  keptBodyEnd: 'y se cerrará el compromiso.',
  confirm: 'Confirmar',
  promiseKept: 'Compromiso cumplido',
  reconciled: '{{number}} conciliado',
  validateTitle: 'Validar voucher',
  operation: 'Operación',
  amountLabel: 'Monto:',
  receivedAt: 'recibido {{date}}',
  applyTo: 'Aplicar a:',
  balanceWord: 'saldo {{amount}}',
  validateHint: 'Confirme que la operación aparece en el estado de cuenta bancario. Al validar se concilia el comprobante.',
  validateHintReactivate: 'Confirme que la operación aparece en el estado de cuenta bancario. Al validar se concilia el comprobante y se reactiva el servicio.',
  validatePayment: 'Validar pago',
  voucherValidated: 'Voucher validado',
  paidFull: 'pagada',
  paidPartial: 'con pago parcial',
  rejectTitle: 'Rechazar voucher',
  reason: 'Motivo',
  reasonNotFound: 'Operación no encontrada en el banco',
  reasonMismatch: 'Monto no coincide',
  reasonUnreadable: 'Imagen ilegible',
  reasonDuplicate: 'Voucher duplicado',
  customerMessage: 'Mensaje al cliente',
  rejectMessage: 'Hola, no pudimos validar su voucher. ¿Podría enviarnos nuevamente la constancia?',
  rejectSubmit: 'Rechazar y notificar',
  voucherRejected: 'Voucher rechazado',
  customerNotified: 'Se notificó al cliente por correo y WhatsApp.',
  bulkTitle: 'Enviar avisos del día',
  bulkBodyStart: 'Se enviarán',
  bulkBodyEnd: 'avisos programados para hoy ({{date}}) según la secuencia configurada.',
  sendNow: 'Enviar ahora',
  noticesSent: 'Avisos enviados',
  noticesSentText: '{{n}} avisos por correo y WhatsApp',
  colInvoice: 'Comprobante',
  colCustomer: 'Cliente',
  colDue: 'Vence',
  colWasDue: 'Venció',
  colBalance: 'Saldo',
  colLastNotice: 'Último aviso',
  colService: 'Servicio',
  colActions: 'Acciones',
  manual: 'Manual',
  promiseOn: 'Compromiso {{date}}',
  toTerminate: 'Por dar de baja',
  suspended: 'Suspendido',
  active: 'Activo',
  sendReminderOf: 'Enviar recordatorio de {{number}}',
  sendReminder: 'Enviar recordatorio',
  promise: 'Compromiso',
  viewSequenceOf: 'Ver secuencia de avisos de {{number}}',
  viewSequence: 'Ver secuencia de avisos',
  colBankOp: 'Banco · operación',
  colAmount: 'Monto',
  colReceived: 'Recibido',
  colStatusActions: 'Estado / acciones',
  validate: 'Validar',
  reject: 'Rechazar',
  voucherValid: 'Validado',
  voucherNotValid: 'Rechazado',
  colPromisedDate: 'Fecha comprometida',
  colStatus: 'Estado',
  today: 'hoy',
  inDays: 'en {{n}} d',
  daysAgo: 'hace {{n}} d',
  st_open: 'Vigente',
  st_kept: 'Cumplido',
  st_broken: 'Incumplido',
  markKept: 'Marcar cumplido',
  reminder: 'Recordatorio',
  colScheduledAction: 'Acción programada',
  colDate: 'Fecha',
  colAffected: 'Servicios afectados',
  paused: 'En pausa',
  kindSuspension: 'Suspensión',
  kindTermination: 'Baja',
  tomorrow: '(mañana)',
  finalNotice: 'Aviso final',
  sequenceTitle: 'Secuencia de avisos',
  edit: 'Editar',
  dueInline: 'vence {{date}}',
  pickInvoice: 'Seleccione un comprobante',
  pickInvoiceText: 'Use el ícono del ojo en la tabla para ver su secuencia.',
  currentRules: 'Reglas vigentes',
  rulesSequence: 'Avisos a 30, 15, 7 y 3 días, y el día del vencimiento. Suspensión al día siguiente; baja a los 10 días de suspendido. El recargo por mora se emite como nota de débito.',
  rulesVouchers: 'Los vouchers de transferencia los valida Finanzas; al validar se concilia el comprobante y se reactiva el servicio si estaba suspendido.',
  configureSequence: 'Configurar secuencia',
  crumbFinance: 'Finanzas',
  title: 'Bandeja de cobranza',
  sub: 'Seguimiento de vencimientos, vouchers, compromisos y suspensiones.',
  statReceivable: 'Por cobrar',
  statOverdue: 'Vencido',
  statOpenPromises: 'Compromisos vigentes',
  statSuspTomorrow: 'Suspensiones mañana',
  trays: 'Bandejas de cobranza',
  searchPh: 'Buscar cliente o comprobante…',
  searchLabel: 'Buscar en la bandeja',
  record: 'registro',
  records: 'registros',
  noMatches: 'Sin coincidencias',
  emptyTray: 'Bandeja vacía',
  noMatchesText: 'Ningún registro coincide con la búsqueda.',
  emptyTrayText: 'No hay registros en esta bandeja para la marca seleccionada.',
  clearSearch: 'Limpiar búsqueda',
});
i18n.addResourceBundle('en', NS, {
  tab_pronto: 'Due soon',
  tab_vencidas: 'Overdue',
  tab_vouchers: 'Vouchers to validate',
  tab_compromisos: 'Payment promises',
  tab_suspensiones: 'Scheduled suspensions',
  finalSent: 'Final notice sent',
  reminderSent: 'Reminder sent',
  emailWhatsapp: 'email and WhatsApp',
  promiseTitle: 'Record payment promise',
  promisedDate: 'Promised date',
  amountIn: 'Amount ({{symbol}})',
  recordedBy: 'Recorded by',
  confirmedBy: 'Confirmed via',
  chCall: 'Phone call',
  chEmail: 'Email',
  note: 'Note',
  promisePause: 'While the promise is open, suspension and late fees are paused for this invoice.',
  savePromise: 'Record promise',
  errDate: 'Enter the promised date.',
  errPast: 'The date cannot be earlier than today.',
  errMax: 'The maximum term for a promise is 30 days.',
  errAmount: 'Enter a valid amount.',
  confirmedVia: 'Confirmed via {{channel}}',
  promiseSaved: 'Payment promise recorded',
  pausedUntil: 'Suspension paused until {{date}}',
  keptTitle: 'Mark promise as kept',
  keptBodyStart: 'A payment of {{amount}} will be recorded for invoice',
  keptBodyEnd: 'and the promise will be closed.',
  confirm: 'Confirm',
  promiseKept: 'Payment promise kept',
  reconciled: '{{number}} reconciled',
  validateTitle: 'Validate voucher',
  operation: 'Transaction',
  amountLabel: 'Amount:',
  receivedAt: 'received {{date}}',
  applyTo: 'Apply to:',
  balanceWord: 'balance {{amount}}',
  validateHint: 'Confirm that the transaction appears on the bank statement. Validating reconciles the invoice.',
  validateHintReactivate: 'Confirm that the transaction appears on the bank statement. Validating reconciles the invoice and reactivates the service.',
  validatePayment: 'Validate payment',
  voucherValidated: 'Voucher validated',
  paidFull: 'paid',
  paidPartial: 'partially paid',
  rejectTitle: 'Reject voucher',
  reason: 'Reason',
  reasonNotFound: 'Transaction not found at the bank',
  reasonMismatch: 'Amount does not match',
  reasonUnreadable: 'Unreadable image',
  reasonDuplicate: 'Duplicate voucher',
  customerMessage: 'Message to the customer',
  rejectMessage: 'Hello, we could not validate your voucher. Could you send us the proof of payment again?',
  rejectSubmit: 'Reject and notify',
  voucherRejected: 'Voucher rejected',
  customerNotified: 'The customer was notified by email and WhatsApp.',
  bulkTitle: 'Send today\'s notices',
  bulkBodyStart: 'This will send',
  bulkBodyEnd: 'notices scheduled for today ({{date}}) according to the configured sequence.',
  sendNow: 'Send now',
  noticesSent: 'Notices sent',
  noticesSentText: '{{n}} notices by email and WhatsApp',
  colInvoice: 'Invoice',
  colCustomer: 'Customer',
  colDue: 'Due',
  colWasDue: 'Was due',
  colBalance: 'Balance',
  colLastNotice: 'Last notice',
  colService: 'Service',
  colActions: 'Actions',
  manual: 'Manual',
  promiseOn: 'Promise {{date}}',
  toTerminate: 'Pending termination',
  suspended: 'Suspended',
  active: 'Active',
  sendReminderOf: 'Send reminder for {{number}}',
  sendReminder: 'Send reminder',
  promise: 'Promise',
  viewSequenceOf: 'View notice sequence for {{number}}',
  viewSequence: 'View notice sequence',
  colBankOp: 'Bank · transaction',
  colAmount: 'Amount',
  colReceived: 'Received',
  colStatusActions: 'Status / actions',
  validate: 'Validate',
  reject: 'Reject',
  voucherValid: 'Validated',
  voucherNotValid: 'Rejected',
  colPromisedDate: 'Promised date',
  colStatus: 'Status',
  today: 'today',
  inDays: 'in {{n}} d',
  daysAgo: '{{n}} d ago',
  st_open: 'Open',
  st_kept: 'Kept',
  st_broken: 'Broken',
  markKept: 'Mark as kept',
  reminder: 'Reminder',
  colScheduledAction: 'Scheduled action',
  colDate: 'Date',
  colAffected: 'Affected services',
  paused: 'Paused',
  kindSuspension: 'Suspension',
  kindTermination: 'Termination',
  tomorrow: '(tomorrow)',
  finalNotice: 'Final notice',
  sequenceTitle: 'Notice sequence',
  edit: 'Edit',
  dueInline: 'due {{date}}',
  pickInvoice: 'Select an invoice',
  pickInvoiceText: 'Use the eye icon in the table to see its sequence.',
  currentRules: 'Current rules',
  rulesSequence: 'Notices at 30, 15, 7 and 3 days, and on the due date. Suspension the next day; termination 10 days after suspension. Late fees are issued as a debit note.',
  rulesVouchers: 'Finance validates transfer vouchers; validating reconciles the invoice and reactivates the service if it was suspended.',
  configureSequence: 'Configure sequence',
  crumbFinance: 'Finance',
  title: 'Collections inbox',
  sub: 'Track due dates, vouchers, payment promises and suspensions.',
  statReceivable: 'Receivable',
  statOverdue: 'Overdue',
  statOpenPromises: 'Open promises',
  statSuspTomorrow: 'Suspensions tomorrow',
  trays: 'Collection trays',
  searchPh: 'Search customer or invoice…',
  searchLabel: 'Search the tray',
  record: 'record',
  records: 'records',
  noMatches: 'No matches',
  emptyTray: 'Empty tray',
  noMatchesText: 'No records match your search.',
  emptyTrayText: 'There are no records in this tray for the selected brand.',
  clearSearch: 'Clear search',
});

type CobTab = 'pronto' | 'vencidas' | 'vouchers' | 'compromisos' | 'suspensiones';
const TABS: CobTab[] = ['pronto', 'vencidas', 'vouchers', 'compromisos', 'suspensiones'];
const isTab = (x: string | null): x is CobTab => !!x && TABS.some((k) => k === x);
/** Estados del prototipo (dato en español) → clave de texto. */
const PROMISE_ST_KEY: Record<string, string> = { Vigente: 'st_open', Cumplido: 'st_kept', Incumplido: 'st_broken' };

function CliCell({ cid }: { cid: string }) {
  return CBY[cid] ? <ClientLink cid={cid} sub /> : <span className="sub">—</span>;
}

/** Con backend usa la API real de M-BIL (cobranza/CollectionsView); con VITE_DEMO=1, el prototipo. */
export default function CobranzaView({ param }: ViewProps) {
  return LIVE ? <CollectionsView param={param} /> : <CobranzaDemoView param={param} />;
}

function CobranzaDemoView({ param }: Pick<ViewProps, 'param'>) {
  const { t } = useTranslation(NS);
  const { brand, dataVersion, dialogs, toast, refresh } = useApp();
  const m = useMoney();
  const act = useActions();
  const [tab, setTabState] = useViewState<CobTab>('cob.tab', 'pronto');
  const [q, setQ] = useViewState('cob.q', '');
  const [page, setPage] = useViewState('cob.page', 0);
  const [selId, setSel] = useViewState<string | null>('cob.sel', null);
  const seqRef = useRef<HTMLHeadingElement>(null);

  // Pestaña inicial desde la ruta (#cobranza/vouchers)
  useEffect(() => {
    if (isTab(param) && param !== tab) {
      setTabState(param);
      setPage(0);
      setSel(null);
    }
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [param]);

  const setTab = (k: CobTab) => {
    setTabState(k);
    setSel(null);
    setPage(0);
  };

  const D = useMemo(() => cobData(brand), [brand, dataVersion]);
  const open = useMemo(() => fInv(brand).filter((v) => v.status === 'Pendiente' || v.status === 'Vencida'), [brand, dataVersion]);
  const qn = norm(q);
  const match = (cid: string) => !qn || norm(CBY[cid]?.name || '').includes(qn);

  const cnt = (k: CobTab) => (k === 'vouchers' ? D.vouchers.filter((v) => v.st === 'Por validar').length : k === 'compromisos' ? D.compromisos.filter((c) => c.st === 'Vigente').length : D[k].length);
  const suspManana = D.suspensiones.filter((x) => x.kind === 'Suspensión' && !activeCommit(x.v.id)).length;

  /* ---------- Acciones ---------- */
  const remind = (v: Invoice, final?: boolean) => {
    v.remind.push(new Date(NOW));
    toast(final ? t('finalSent') : t('reminderSent'), `${v.num} · ${CBY[v.cid].name} · ${t('emailWhatsapp')}`);
    refresh();
  };

  const commitDlg = (v: Invoice) => {
    dialogs.form({
      title: t('promiseTitle'),
      sub: `${v.num} · ${CBY[v.cid].name}`,
      fields: [
        { id: 'd', label: t('promisedDate'), type: 'date', value: iso(addD(TODAY, 3)), req: true },
        { id: 'amt', label: t('amountIn', { symbol: v.cur === 'PEN' ? 'S/' : 'US$' }), type: 'number', step: '0.01', min: 0, value: saldo(v).toFixed(2), req: true },
        { id: 'by', label: t('recordedBy'), type: 'select', options: ['Rosa Mendoza', 'Lucía Paredes', 'Renzo Vargas'], value: 'Rosa Mendoza' },
        { id: 'ch', label: t('confirmedBy'), type: 'select', options: ['WhatsApp', t('chCall'), t('chEmail')], value: 'WhatsApp' },
        { id: 'note', label: t('note'), type: 'textarea', full: true, value: '' },
      ],
      pre: <Note icon="handshake">{t('promisePause')}</Note>,
      submit: t('savePromise'),
      validate: (x) => {
        if (!x.d) return t('errDate');
        const d = fromIso(x.d);
        if (diffD(d, TODAY) < 0) return t('errPast');
        if (diffD(d, TODAY) > 30) return t('errMax');
        if (!(+x.amt > 0)) return t('errAmount');
        return null;
      },
      onSubmit: (x) => {
        const d = fromIso(x.d);
        commits.unshift({ id: 'CP-' + (401 + commits.length), inv: v.id, cid: v.cid, date: d, amt: +x.amt, cur: v.cur, note: x.note || t('confirmedVia', { channel: x.ch }), by: x.by, st: 'Vigente' });
        toast(t('promiseSaved'), t('pausedUntil', { date: fD(d) }));
        refresh();
      },
    });
  };

  const commitDone = (id: string) => {
    const c = commits.find((x) => x.id === id);
    if (!c) return;
    const v = IBY[c.inv];
    dialogs.confirm({
      title: t('keptTitle'),
      body: (
        <p style={{ margin: 0 }}>
          {t('keptBodyStart', { amount: m.money(c.amt, c.cur) })} <b className="mono">{v.num}</b> {t('keptBodyEnd')}
        </p>
      ),
      okLabel: t('confirm'),
      onOk: () => {
        c.st = 'Cumplido';
        v.paid = Math.min(v.total, v.paid + c.amt);
        v.payments.push({ d: TODAY, m: 'Transferencia', amt: c.amt });
        if (saldo(v) <= 0) v.status = 'Pagada';
        toast(t('promiseKept'), t('reconciled', { number: v.num }));
        refresh();
      },
    });
  };

  const validate = (id: string) => {
    const x = vouchers.find((v) => v.id === id);
    if (!x) return;
    const v = IBY[x.inv];
    const c = CBY[x.cid];
    dialogs.confirm({
      title: t('validateTitle'),
      body: (
        <>
          <div className="voucher">
            <b>
              {x.bank} · {t('operation')} <span className="mono">{x.op}</span>
            </b>
            <span>
              {t('amountLabel')} <b className="num">{m.money(x.amt, x.cur)}</b> · {t('receivedAt', { date: `${fD(x.at)} ${fT(x.at)}` })}
            </span>
            <span>
              {t('applyTo')} <b className="mono">{v.num}</b> ({c.name}) · {t('balanceWord', { amount: m.money(saldo(v), v.cur) })}
            </span>
          </div>
          <p style={{ margin: 0, fontSize: 13, color: 'var(--muted)' }}>
            {c.status === 'Suspendido' ? t('validateHintReactivate') : t('validateHint')}
          </p>
        </>
      ),
      okLabel: t('validatePayment'),
      onOk: () => {
        x.st = 'Validado';
        v.paid = Math.min(v.total, v.paid + x.amt);
        v.payments.push({ d: TODAY, m: 'Transferencia ' + x.bank, amt: x.amt });
        if (saldo(v) <= 0) v.status = 'Pagada';
        toast(t('voucherValidated'), `${x.id} · ${v.num} ${v.status === 'Pagada' ? t('paidFull') : t('paidPartial')}`);
        refresh();
      },
    });
  };

  const reject = (id: string) => {
    const x = vouchers.find((v) => v.id === id);
    if (!x) return;
    dialogs.form({
      title: t('rejectTitle'),
      sub: `${x.id} · ${x.bank} · ${x.op}`,
      fields: [
        { id: 'r', label: t('reason'), type: 'select', full: true, options: [t('reasonNotFound'), t('reasonMismatch'), t('reasonUnreadable'), t('reasonDuplicate')], value: t('reasonNotFound') },
        { id: 'n', label: t('customerMessage'), type: 'textarea', full: true, value: t('rejectMessage') },
      ],
      submit: t('rejectSubmit'),
      onSubmit: () => {
        x.st = 'Rechazado';
        toast(t('voucherRejected'), t('customerNotified'), 'warn');
        refresh();
      },
    });
  };

  const bulkRemind = () => {
    const due = fInv(brand).filter((v) => (v.status === 'Pendiente' || v.status === 'Vencida') && SEQ.some((s) => diffD(addD(v.due, s.off), TODAY) === 0));
    dialogs.confirm({
      title: t('bulkTitle'),
      body: (
        <p style={{ margin: 0 }}>
          {t('bulkBodyStart')} <b>{due.length}</b> {t('bulkBodyEnd', { date: fD(TODAY) })}
        </p>
      ),
      okLabel: t('sendNow'),
      onOk: () => {
        due.forEach((v) => v.remind.push(new Date(NOW)));
        toast(t('noticesSent'), t('noticesSentText', { n: due.length }));
        refresh();
      },
    });
  };

  const pickSel = (id: string) => {
    setSel(id);
    if (window.matchMedia('(max-width:1360px)').matches) window.setTimeout(() => seqRef.current?.scrollIntoView({ block: 'start' }), 0);
  };

  const onPage = (p: number) => {
    setPage(p);
    setSel(null);
    document.getElementById('main')?.scrollTo?.({ top: 0 });
  };

  /* ---------- Tabla por pestaña ---------- */
  let count = 0;
  let table: ReactNode = null;
  let effSel: Invoice | null = null;
  let curPage = page;

  if (tab === 'pronto' || tab === 'vencidas') {
    const rows = D[tab].filter((v) => match(v.cid) || norm(v.num).includes(qn));
    count = rows.length;
    const pg = pageOf(rows, page);
    curPage = pg.page;
    const selV = (selId && rows.find((v) => v.id === selId)) || rows[0] || null;
    effSel = selV;
    table = (
      <table className="t">
        <thead>
          <tr>
            <th>{t('colInvoice')}</th>
            <th>{t('colCustomer')}</th>
            <th>{tab === 'pronto' ? t('colDue') : t('colWasDue')}</th>
            <th className="r">{t('colBalance')}</th>
            <th>{tab === 'pronto' ? t('colLastNotice') : t('colService')}</th>
            <th className="r">{t('colActions')}</th>
          </tr>
        </thead>
        <tbody>
          {pg.slice.map((v) => {
            const n = diffD(v.due, TODAY);
            const lastAuto = seqFor(v).filter((x) => x.s === 'done').pop();
            const sent = v.remind.length ? `${t('manual')} · ${fT(v.remind[v.remind.length - 1])}` : lastAuto ? `${lastAuto.act} · ${fDs(lastAuto.d)}` : '—';
            const cm = activeCommit(v.id);
            const isSel = selV?.id === v.id;
            return (
              <tr key={v.id} style={isSel ? { boxShadow: 'inset 3px 0 0 var(--brand)' } : undefined}>
                <td>
                  <InvLink v={v} onOpen={act.openInvoice} />
                </td>
                <td style={{ minWidth: 170 }}>
                  <CliCell cid={v.cid} />
                </td>
                <td className="num nw">
                  {fD(v.due)}
                  <div style={{ marginTop: 3 }}>
                    <DayChip n={n} />
                  </div>
                </td>
                <td className="r strong">{m.money(saldo(v), v.cur)}</td>
                <td>
                  {tab === 'pronto' ? (
                    <span className="sub">{sent}</span>
                  ) : cm ? (
                    <Chip kind="info" icon="handshake">
                      {t('promiseOn', { date: fDs(cm.date) })}
                    </Chip>
                  ) : -n >= 1 ? (
                    <Chip kind="danger" icon="pause">
                      {-n > 10 ? t('toTerminate') : t('suspended')}
                    </Chip>
                  ) : (
                    <Chip kind="ok">{t('active')}</Chip>
                  )}
                </td>
                <td>
                  <div className="acts">
                    <button type="button" className="btn sm icon" onClick={() => remind(v)} aria-label={t('sendReminderOf', { number: v.num })} title={t('sendReminder')}>
                      <Icon name="send" size="sm" />
                    </button>
                    {tab === 'vencidas' ? (
                      <button type="button" className="btn sm" onClick={() => commitDlg(v)}>
                        <Icon name="handshake" size="sm" />
                        {t('promise')}
                      </button>
                    ) : null}
                    <button
                      type="button"
                      className="btn sm icon"
                      onClick={() => pickSel(v.id)}
                      aria-label={t('viewSequenceOf', { number: v.num })}
                      title={t('viewSequence')}
                      aria-pressed={isSel}
                      style={isSel ? { borderColor: 'var(--brand)', color: 'var(--brand-text)' } : undefined}
                    >
                      <Icon name="eye" size="sm" />
                    </button>
                  </div>
                </td>
              </tr>
            );
          })}
        </tbody>
      </table>
    );
  } else if (tab === 'vouchers') {
    const rows = D.vouchers.filter((v) => match(v.cid));
    count = rows.length;
    const pg = pageOf(rows, page);
    curPage = pg.page;
    table = (
      <table className="t">
        <thead>
          <tr>
            <th>Voucher</th>
            <th>{t('colCustomer')}</th>
            <th>{t('colInvoice')}</th>
            <th>{t('colBankOp')}</th>
            <th className="r">{t('colAmount')}</th>
            <th>{t('colReceived')}</th>
            <th className="r">{t('colStatusActions')}</th>
          </tr>
        </thead>
        <tbody>
          {pg.slice.map((x) => (
            <tr key={x.id} className={x.st !== 'Por validar' ? 'done' : undefined}>
              <td className="mono">{x.id}</td>
              <td style={{ minWidth: 160 }}>
                <CliCell cid={x.cid} />
              </td>
              <td>{IBY[x.inv] ? <InvLink v={IBY[x.inv]} onOpen={act.openInvoice} /> : '—'}</td>
              <td className="nw">
                {x.bank}
                <div className="sub mono">{x.op}</div>
              </td>
              <td className="r strong">{m.money(x.amt, x.cur)}</td>
              <td className="num nw">
                {fD(x.at)}
                <div className="sub">{fT(x.at)}</div>
              </td>
              <td>
                {x.st === 'Por validar' ? (
                  <div className="acts">
                    <button type="button" className="btn sm success" onClick={() => validate(x.id)}>
                      <Icon name="check" size="sm" />
                      {t('validate')}
                    </button>
                    <button type="button" className="btn sm" onClick={() => reject(x.id)}>
                      {t('reject')}
                    </button>
                  </div>
                ) : (
                  <Chip kind={x.st === 'Validado' ? 'ok' : 'danger'} icon={x.st === 'Validado' ? 'check' : 'x'}>
                    {x.st === 'Validado' ? t('voucherValid') : t('voucherNotValid')}
                  </Chip>
                )}
              </td>
            </tr>
          ))}
        </tbody>
      </table>
    );
  } else if (tab === 'compromisos') {
    const rows = D.compromisos.filter((c) => match(c.cid));
    count = rows.length;
    const pg = pageOf(rows, page);
    curPage = pg.page;
    table = (
      <table className="t">
        <thead>
          <tr>
            <th>{t('promise')}</th>
            <th>{t('colCustomer')}</th>
            <th>{t('colInvoice')}</th>
            <th>{t('colPromisedDate')}</th>
            <th className="r">{t('colAmount')}</th>
            <th>{t('note')}</th>
            <th>{t('colStatus')}</th>
            <th className="r">{t('colActions')}</th>
          </tr>
        </thead>
        <tbody>
          {pg.slice.map((c) => {
            const n = diffD(c.date, TODAY);
            const v = IBY[c.inv];
            return (
              <tr key={c.id}>
                <td className="mono">{c.id}</td>
                <td>
                  <CliCell cid={c.cid} />
                </td>
                <td>{v ? <InvLink v={v} onOpen={act.openInvoice} /> : '—'}</td>
                <td className="nw num">
                  {fD(c.date)} {c.st === 'Vigente' ? <span className="sub">({n === 0 ? t('today') : n > 0 ? t('inDays', { n }) : t('daysAgo', { n: -n })})</span> : null}
                </td>
                <td className="r strong">{m.money(c.amt, c.cur)}</td>
                <td style={{ minWidth: 200 }}>
                  <span className="sub">
                    {c.note} · {c.by}
                  </span>
                </td>
                <td>
                  <Chip kind={c.st === 'Cumplido' ? 'ok' : c.st === 'Incumplido' ? 'danger' : 'info'}>{PROMISE_ST_KEY[c.st] ? t(PROMISE_ST_KEY[c.st]) : c.st}</Chip>
                </td>
                <td className="r nw">
                  {c.st === 'Vigente' ? (
                    <button type="button" className="btn sm" onClick={() => commitDone(c.id)}>
                      <Icon name="check" size="sm" />
                      {t('markKept')}
                    </button>
                  ) : c.st === 'Incumplido' && v ? (
                    <button type="button" className="btn sm" onClick={() => remind(v)}>
                      <Icon name="send" size="sm" />
                      {t('reminder')}
                    </button>
                  ) : null}
                </td>
              </tr>
            );
          })}
        </tbody>
      </table>
    );
  } else {
    const rows = D.suspensiones.filter((x) => match(x.v.cid));
    count = rows.length;
    const pg = pageOf(rows, page);
    curPage = pg.page;
    table = (
      <table className="t">
        <thead>
          <tr>
            <th>{t('colScheduledAction')}</th>
            <th>{t('colDate')}</th>
            <th>{t('colCustomer')}</th>
            <th>{t('colAffected')}</th>
            <th>{t('colInvoice')}</th>
            <th className="r">{t('colBalance')}</th>
            <th className="r">{t('colActions')}</th>
          </tr>
        </thead>
        <tbody>
          {pg.slice.map((x) => {
            const c = CBY[x.v.cid];
            const cm = activeCommit(x.v.id);
            return (
              <tr key={`${x.kind}-${x.v.id}`}>
                <td>
                  {cm ? (
                    <Chip kind="info" icon="handshake">
                      {t('paused')}
                    </Chip>
                  ) : (
                    <Chip kind={x.kind === 'Baja' ? 'danger' : 'high'} icon={x.kind === 'Baja' ? 'trash' : 'pause'}>
                      {x.kind === 'Baja' ? t('kindTermination') : t('kindSuspension')}
                    </Chip>
                  )}
                </td>
                <td className="num nw">
                  {fD(x.d)}
                  {diffD(x.d, TODAY) === 1 ? <span className="sub"> {t('tomorrow')}</span> : null}
                </td>
                <td>
                  <CliCell cid={x.v.cid} />
                </td>
                <td>
                  <span className="sub">
                    {(c?.services || [])
                      .filter((s) => s.st !== 'Cancelado')
                      .map((s) => s.t)
                      .slice(0, 3)
                      .join(', ')}
                  </span>
                </td>
                <td>
                  <InvLink v={x.v} onOpen={act.openInvoice} />
                </td>
                <td className="r strong">{m.money(saldo(x.v), x.v.cur)}</td>
                <td>
                  {cm ? (
                    <span className="sub">{t('promiseOn', { date: fD(cm.date) })}</span>
                  ) : (
                    <div className="acts">
                      <button type="button" className="btn sm" onClick={() => commitDlg(x.v)}>
                        <Icon name="handshake" size="sm" />
                        {t('savePromise')}
                      </button>
                      <button type="button" className="btn sm" onClick={() => remind(x.v, true)}>
                        <Icon name="send" size="sm" />
                        {t('finalNotice')}
                      </button>
                    </div>
                  )}
                </td>
              </tr>
            );
          })}
        </tbody>
      </table>
    );
  }

  const side =
    tab === 'pronto' || tab === 'vencidas' ? (
      <aside className="card" aria-labelledby="hSeq">
        <div className="card-h">
          <h2 className="sec" id="hSeq" ref={seqRef}>
            {t('sequenceTitle')}
          </h2>
          <Link to="ajustes" className="btn ghost sm">
            <Icon name="edit" size="sm" />
            {t('edit')}
          </Link>
        </div>
        <div className="card-b">
          {effSel ? (
            <>
              <div style={{ marginBottom: 12 }}>
                <b className="mono">{effSel.num}</b>
                <div className="sub" style={{ color: 'var(--muted)', fontSize: 12.5 }}>
                  {CBY[effSel.cid]?.name} · {t('dueInline', { date: fD(effSel.due) })} · {m.money(saldo(effSel), effSel.cur)}
                </div>
              </div>
              <SeqTimeline inv={effSel} />
            </>
          ) : (
            <EmptyState title={t('pickInvoice')} text={t('pickInvoiceText')} icon="eye" />
          )}
        </div>
      </aside>
    ) : (
      <aside className="card" aria-label={t('currentRules')}>
        <div className="card-h">
          <h2 className="sec">{t('currentRules')}</h2>
        </div>
        <div className="card-b" style={{ display: 'grid', gap: 10, fontSize: 13 }}>
          <Note>{t('rulesSequence')}</Note>
          <Note icon="upload">{t('rulesVouchers')}</Note>
          <Link to="ajustes" className="btn sm">
            <Icon name="sliders" size="sm" />
            {t('configureSequence')}
          </Link>
        </div>
      </aside>
    );

  return (
    <>
      <PageHead
        crumbs={[[t('crumbFinance'), 'cobranza'], [t('title')]]}
        title={t('title')}
        sub={t('sub')}
        actions={
          <button type="button" className="btn primary" onClick={bulkRemind}>
            <Icon name="send" size="sm" />
            {t('bulkTitle')}
          </button>
        }
      />
      <StatLine
        items={[
          { label: t('statReceivable'), to: 'cobranza', param: 'pronto', value: <DualMoney r={sumBy(open, (v) => [saldo(v), v.cur])} int /> },
          { label: t('statOverdue'), to: 'cobranza', param: 'vencidas', value: <DualMoney r={sumBy(open.filter((v) => v.status === 'Vencida'), (v) => [saldo(v), v.cur])} int />, tone: 'danger' },
          { label: t('tab_vouchers'), value: cnt('vouchers'), to: 'cobranza', param: 'vouchers' },
          { label: t('statOpenPromises'), value: cnt('compromisos'), to: 'cobranza', param: 'compromisos' },
          { label: t('statSuspTomorrow'), value: suspManana, to: 'cobranza', param: 'suspensiones' },
        ]}
      />
      <div className="split">
        <section className="card" aria-label={t('trays')}>
          <Tabs label={t('trays')} value={tab} onChange={setTab} tabs={TABS.map((id) => ({ id, label: t(`tab_${id}`), count: cnt(id) }))} />
          <div className="toolbar">
            <SearchBox
              value={q}
              onChange={(v) => {
                setQ(v);
                setPage(0);
              }}
              placeholder={t('searchPh')}
              label={t('searchLabel')}
            />
            <span className="count">{plural(count, t('record'), t('records'))}</span>
          </div>
          {count ? (
            <>
              <div className="tw">{table}</div>
              {count > PER ? <Pager page={curPage} total={count} per={PER} onPage={onPage} /> : null}
            </>
          ) : (
            <EmptyState
              title={qn ? t('noMatches') : t('emptyTray')}
              text={qn ? t('noMatchesText') : t('emptyTrayText')}
              icon={qn ? 'search' : 'check'}
              action={
                qn ? (
                  <button type="button" className="btn sm" onClick={() => setQ('')}>
                    {t('clearSearch')}
                  </button>
                ) : undefined
              }
            />
          )}
        </section>
        {side}
      </div>
    </>
  );
}

