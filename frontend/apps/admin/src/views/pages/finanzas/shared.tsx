/**
 * Helpers de las vistas de Finanzas (cobranza, facturas, reportes).
 * Portados de prototipo/panel.html: seqFor / timeline (l.1637-1648),
 * cobData (l.1649) e invTable (l.1880).
 */
import type { MouseEvent, ReactNode } from 'react';
import { useTranslation } from 'react-i18next';
import i18n from '../../../i18n';
import type { TFunction } from 'i18next';
import { href } from '../../../app/routeMeta';
import { Icon } from '../../../components/Icon';
import { ClientLink, Note, StatusChip, SunatChip } from '../../../components/ui';
import { addD, CBY, commits, diffD, fD, fInv, inBrand, saldo, SEQ, TODAY, vouchers } from '../../../data';
import type { BrandFilter, Commitment, Cur, Invoice, SeqStep, Voucher } from '../../../data';

// Textos propios de la vista, co-ubicados en su espacio de nombres.
const NS = 'finanzas-shared';
i18n.addResourceBundle('es', NS, {
  before_one: '{{count}} día antes',
  before_other: '{{count}} días antes',
  dueDay: 'Día del vencimiento',
  after_one: '{{count}} día después',
  after_other: '{{count}} días después',
  seq_done: 'Enviado',
  seq_now: 'Programado hoy',
  seq_skip: 'Cancelado (comprobante pagado)',
  seq_hold: 'En pausa por compromiso de pago',
  seq_next: 'Programado',
  commit: 'Compromiso de pago vigente hasta el {{date}}. La suspensión y el recargo quedan en pausa.',
  colVoucher: 'Comprobante',
  colType: 'Tipo',
  colCustomer: 'Cliente',
  colIssue: 'Emisión',
  colDue: 'Vence',
  colCur: 'Mon.',
  colTotal: 'Total',
  colBalance: 'Saldo',
  colStatus: 'Estado',
}, true, true);
i18n.addResourceBundle('en', NS, {
  before_one: '{{count}} day before',
  before_other: '{{count}} days before',
  dueDay: 'Due date',
  after_one: '{{count}} day after',
  after_other: '{{count}} days after',
  seq_done: 'Sent',
  seq_now: 'Scheduled today',
  seq_skip: 'Cancelled (document paid)',
  seq_hold: 'Paused due to payment commitment',
  seq_next: 'Scheduled',
  commit: 'Payment commitment in force until {{date}}. Suspension and surcharge are on hold.',
  colVoucher: 'Document',
  colType: 'Type',
  colCustomer: 'Customer',
  colIssue: 'Issued',
  colDue: 'Due',
  colCur: 'Cur.',
  colTotal: 'Total',
  colBalance: 'Balance',
  colStatus: 'Status',
}, true, true);

/** Filas por página (PER del prototipo). */
export const PER = 25;

export type SeqState = 'done' | 'now' | 'next' | 'skip' | 'hold';
export interface SeqItem extends SeqStep {
  d: Date;
  s: SeqState;
}

/** Compromiso vigente de un comprobante (si existe). */
export const activeCommit = (invId: string): Commitment | undefined => commits.find((c) => c.inv === invId && c.st === 'Vigente');

/** Etapas de la secuencia de avisos aplicadas a un comprobante. */
export function seqFor(inv: Invoice): SeqItem[] {
  const paid = inv.status === 'Pagada';
  const cm = activeCommit(inv.id);
  return SEQ.slice()
    .sort((a, b) => a.off - b.off)
    .map((st) => {
      const d = addD(inv.due, st.off);
      let s: SeqState = diffD(d, TODAY) < 0 ? 'done' : diffD(d, TODAY) === 0 ? 'now' : 'next';
      if (paid && s !== 'done') s = 'skip';
      if (cm && s !== 'done' && /Suspender|baja|débito/.test(st.act)) s = 'hold';
      return { ...st, d, s };
    });
}

const offLabel = (t: TFunction, o: number) => (o < 0 ? t('before', { count: -o }) : o === 0 ? t('dueDay') : t('after', { count: o }));

/** Línea de tiempo de la secuencia de avisos (timeline del prototipo). */
export function SeqTimeline({ inv }: { inv: Invoice }) {
  const { t } = useTranslation(NS);
  const items = seqFor(inv);
  const cm = activeCommit(inv.id);
  return (
    <>
      <ol className="tl">
        {items.map((x, i) => {
          const cls = x.s === 'done' ? 'done' : x.s === 'now' ? 'now' : /Suspender|baja/.test(x.act) && x.s !== 'skip' && x.s !== 'hold' ? 'bad' : '';
          return (
            <li key={i}>
              <span className={`nd ${cls}`}>{x.s === 'done' ? <Icon name="check" /> : null}</span>
              <div className="w">
                <b>{x.act}</b>
                <span>{fD(x.d)}</span>
              </div>
              <small>
                {offLabel(t, x.off)} · {x.ch} · {t(`seq_${x.s}`)}
              </small>
            </li>
          );
        })}
      </ol>
      {cm ? (
        <Note kind="warn" icon="handshake">
          {t('commit', { date: fD(cm.date) })}
        </Note>
      ) : null}
    </>
  );
}

export interface SuspItem {
  v: Invoice;
  kind: 'Suspensión' | 'Baja';
  d: Date;
}
export interface CobData {
  pronto: Invoice[];
  vencidas: Invoice[];
  vouchers: Voucher[];
  compromisos: Commitment[];
  suspensiones: SuspItem[];
}
/** Bandejas de cobranza para la marca activa (cobData). */
export function cobData(brand: BrandFilter): CobData {
  const inv = fInv(brand).filter((v) => v.type !== 'Nota de crédito');
  const susp: SuspItem[] = [
    ...inv.filter((v) => v.status === 'Pendiente' && diffD(v.due, TODAY) === 0 && v.type !== 'Nota de débito').map((v): SuspItem => ({ v, kind: 'Suspensión', d: addD(TODAY, 1) })),
    ...inv
      .filter((v) => v.status === 'Vencida' && v.type !== 'Nota de débito' && diffD(TODAY, v.due) >= 6)
      .map((v): SuspItem => ({ v, kind: 'Baja', d: addD(v.due, 11) }))
      .filter((x) => diffD(x.d, TODAY) >= 0),
  ].sort((a, b) => a.d.getTime() - b.d.getTime());
  return {
    pronto: inv.filter((v) => v.status === 'Pendiente' && diffD(v.due, TODAY) >= 0 && diffD(v.due, TODAY) <= 30).sort((a, b) => a.due.getTime() - b.due.getTime()),
    vencidas: inv.filter((v) => v.status === 'Vencida').sort((a, b) => a.due.getTime() - b.due.getTime()),
    vouchers: vouchers.filter((v) => inBrand(brand, v.cid)),
    compromisos: commits.filter((c) => inBrand(brand, c.cid)),
    suspensiones: susp,
  };
}

/** Enlace al comprobante que abre su modal de detalle. */
export function InvLink({ v, onOpen, className = 'mono', sub = true }: { v: Invoice; onOpen: (id: string) => void; className?: string; sub?: boolean }) {
  const click = (e: MouseEvent<HTMLAnchorElement>) => {
    e.preventDefault();
    onOpen(v.id);
  };
  return (
    <>
      <a className={className} href={href('facturas', v.num)} onClick={click}>
        {v.num}
      </a>
      {sub ? <div className="sub">{v.type}</div> : null}
    </>
  );
}

/** Tabla de comprobantes (invTable del prototipo). */
export function InvTable({ list, compact, onOpen, money }: { list: Invoice[]; compact?: boolean; onOpen: (id: string) => void; money: (v: number, c: Cur) => ReactNode }) {
  const { t } = useTranslation(NS);
  return (
    <div className="tw">
      <table className="t">
        <thead>
          <tr>
            <th>{t('colVoucher')}</th>
            <th>{t('colType')}</th>
            {compact ? null : <th>{t('colCustomer')}</th>}
            <th>{t('colIssue')}</th>
            <th>{t('colDue')}</th>
            <th>{t('colCur')}</th>
            <th className="r">{t('colTotal')}</th>
            <th className="r">{t('colBalance')}</th>
            <th>{t('colStatus')}</th>
            <th>SUNAT</th>
          </tr>
        </thead>
        <tbody>
          {list.map((v) => {
            const s = saldo(v);
            return (
              <tr key={v.id}>
                <td>
                  <InvLink v={v} onOpen={onOpen} className="rowlink mono" sub={false} />
                  {v.ref ? <div className="sub">ref. {v.ref}</div> : null}
                </td>
                <td className="nw">{v.type}</td>
                {compact ? null : (
                  <td style={{ minWidth: 200 }}>
                    {CBY[v.cid] ? <ClientLink cid={v.cid} light /> : '—'}
                  </td>
                )}
                <td className="num nw">{fD(v.issue)}</td>
                <td className="num nw">{fD(v.due)}</td>
                <td>{v.cur === 'PEN' ? 'S/' : 'US$'}</td>
                <td className="r">{money(v.total, v.cur)}</td>
                <td className={`r${s ? ' strong' : ''}`}>{s && v.type !== 'Nota de crédito' ? money(s, v.cur) : '—'}</td>
                <td>
                  <StatusChip status={v.status} />
                </td>
                <td>
                  <SunatChip s={v.sunat} />
                </td>
              </tr>
            );
          })}
        </tbody>
      </table>
    </div>
  );
}

/** Recorta filas a la página indicada (con página acotada al rango). */
export function pageOf<T>(rows: T[], page: number, per = PER): { slice: T[]; page: number } {
  const pages = Math.max(1, Math.ceil(rows.length / per));
  const p = Math.min(Math.max(0, page), pages - 1);
  return { slice: rows.slice(p * per, (p + 1) * per), page: p };
}
