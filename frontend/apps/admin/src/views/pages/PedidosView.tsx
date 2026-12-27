/**
 * Vista «pedidos» (#pedidos) — aprovisionamiento de pedidos (vPedidos del prototipo l.2791).
 */
import { useEffect, useMemo, useRef, useState } from 'react';
import { useApp } from '../../app/context';
import { useViewState } from '../../app/storage';
import { Icon } from '../../components/Icon';
import { Chip, ClientLink, EmptyState, PageHead, Seg, StatLine, Toolbar } from '../../components/ui';
import { addD, EJEC, fD, fT, inBrand, ORDERS, OSTEPS, plural, TASKS, TODAY } from '../../data';
import type { Order } from '../../data';
import OrderList from './pedidos/OrderList';
import type { ViewProps } from '../../app/routes';
import { filterParam, parseFilterParam } from '../../app/filterParam';
import { LIVE } from './clientes/shared';
import { useTranslation } from 'react-i18next';
import i18n from '../../i18n';

const NS = 'pedidos-view';
i18n.addResourceBundle('es', NS, {
  sub: 'Estado de aprovisionamiento de cada pedido, desde la compra hasta la entrega.',
  statWeek: 'Pedidos (7 días)',
  inProgress: 'En curso',
  withError: 'Con error',
  delivered: 'Entregados',
  orderOne: 'pedido',
  orderMany: 'pedidos',
  status: 'Estado',
  all: 'Todos',
  optError: 'Error',
  optDelivered: 'Entregado',
  colOrder: 'Pedido',
  colCustomer: 'Cliente',
  colProduct: 'Producto',
  colSource: 'Origen',
  colPayment: 'Pago',
  colProvisioning: 'Aprovisionamiento',
  colActions: 'Acciones',
  progress: 'Progreso: {{step}}',
  progressError: 'Progreso: {{step}} (con error)',
  retrying: 'Reintentando…',
  retry: 'Reintentar',
  waitingPayment: 'Esperando pago',
  advance: 'Avanzar',
  emptyTitle: 'Sin registros',
  emptyText: 'No hay datos para los filtros elegidos.',
  updated: 'Pedido actualizado',
  retryOk: 'Reintento correcto',
}, true, true);
i18n.addResourceBundle('en', NS, {
  sub: 'Provisioning status of each order, from purchase to delivery.',
  statWeek: 'Orders (7 days)',
  inProgress: 'In progress',
  withError: 'With errors',
  delivered: 'Delivered',
  orderOne: 'order',
  orderMany: 'orders',
  status: 'Status',
  all: 'All',
  optError: 'Error',
  optDelivered: 'Delivered',
  colOrder: 'Order',
  colCustomer: 'Customer',
  colProduct: 'Product',
  colSource: 'Source',
  colPayment: 'Payment',
  colProvisioning: 'Provisioning',
  colActions: 'Actions',
  progress: 'Progress: {{step}}',
  progressError: 'Progress: {{step}} (with error)',
  retrying: 'Retrying…',
  retry: 'Retry',
  waitingPayment: 'Waiting for payment',
  advance: 'Advance',
  emptyTitle: 'No records',
  emptyText: 'There is no data for the selected filters.',
  updated: 'Order updated',
  retryOk: 'Retry successful',
}, true, true);

type OdFilter = '' | 'En curso' | 'Error' | 'Entregado';
const LAST = OSTEPS.length - 1;

/** Con backend usa la API real de M-ORD (pedidos/OrderList); con VITE_DEMO=1, el prototipo. */
export default function PedidosView({ param }: ViewProps) {
  return LIVE ? <OrderList param={param} /> : <PedidosDemoView param={param} />;
}

function PedidosDemoView({ param }: Pick<ViewProps, 'param'>) {
  const { t } = useTranslation(NS);
  const { t: tc } = useTranslation();
  const { brand, dataVersion, toast, refresh } = useApp();
  const [f, setF] = useViewState<OdFilter>('ped.st', '');
  const [busy, setBusy] = useState<Record<string, boolean>>({});
  const timers = useRef<number[]>([]);
  useEffect(() => {
    const fl = parseFilterParam(param);
    if (!fl) return;
    const st = fl.st ?? '';
    setF(st === 'En curso' || st === 'Error' || st === 'Entregado' ? st : '');
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [param]);
  useEffect(() => () => timers.current.forEach((t) => window.clearTimeout(t)), []);

  const all = useMemo(() => ORDERS.filter((o) => inBrand(brand, o.cid)), [brand, dataVersion]);
  const rows = all.filter((o) => !f || (f === 'Error' ? !!o.err : f === 'En curso' ? !o.err && o.step < LAST : o.step === LAST));

  const next = (o: Order) => {
    o.step++;
    if (o.step === 1) o.pay = 'Pagado';
    toast(t('updated'), `${o.id} · ${OSTEPS[o.step]}`);
    if (o.step === LAST) TASKS.unshift({ id: 'TA-' + (300 + TASKS.length), t: `Confirmar entrega con el cliente: ${o.prod}`, cid: o.cid, orig: o.id, who: EJEC[0], due: addD(TODAY, 1), col: 'Por hacer', prio: 'baja' });
    refresh();
  };
  const retry = (o: Order) => {
    setBusy((b) => ({ ...b, [o.id]: true }));
    timers.current.push(
      window.setTimeout(() => {
        o.err = null;
        o.step = Math.min(LAST, o.step + 1);
        setBusy((b) => ({ ...b, [o.id]: false }));
        toast(t('retryOk'), `${o.id} · ${OSTEPS[o.step]}`);
        refresh();
      }, 1000),
    );
  };

  return (
    <>
      <PageHead crumbs={[[tc('nav.groups.Operación'), 'pedidos'], [tc('nav.routes.pedidos')]]} title={tc('nav.routes.pedidos')} sub={t('sub')} />
      <div className="card" style={{ marginBottom: 16 }}>
        <StatLine
          items={[
            { label: t('statWeek'), value: all.length, to: 'pedidos', param: filterParam({}) },
            { label: t('inProgress'), value: all.filter((o) => !o.err && o.step < LAST).length, to: 'pedidos', param: filterParam({ st: 'En curso' }) },
            { label: t('withError'), value: all.filter((o) => o.err).length, tone: 'danger', to: 'pedidos', param: filterParam({ st: 'Error' }) },
            { label: t('delivered'), value: all.filter((o) => o.step === LAST).length, tone: 'ok', to: 'pedidos', param: filterParam({ st: 'Entregado' }) },
          ]}
        />
      </div>
      <section className="card">
        <Toolbar count={plural(rows.length, t('orderOne'), t('orderMany'))}>
          <Seg<OdFilter>
            label={t('status')}
            value={f}
            onChange={setF}
            options={[
              ['', t('all')],
              ['En curso', t('inProgress')],
              ['Error', t('optError')],
              ['Entregado', t('optDelivered')],
            ]}
          />
        </Toolbar>
        {rows.length ? (
          <div className="tw">
            <table className="t">
              <thead>
                <tr>
                  <th>{t('colOrder')}</th>
                  <th>{t('colCustomer')}</th>
                  <th>{t('colProduct')}</th>
                  <th>{t('colSource')}</th>
                  <th>{t('colPayment')}</th>
                  <th>{t('colProvisioning')}</th>
                  <th className="r">{t('colActions')}</th>
                </tr>
              </thead>
              <tbody>
                {rows.map((o) => (
                  <tr key={o.id}>
                    <td className="nw">
                      <b className="mono">{o.id}</b>
                      <div className="sub">
                        {fD(o.at)} {fT(o.at)}
                      </div>
                    </td>
                    <td style={{ minWidth: 170 }}>
                      <ClientLink cid={o.cid} />
                    </td>
                    <td>{o.prod}</td>
                    <td className="sub nw">{o.orig}</td>
                    <td>
                      <Chip kind={o.pay === 'Pagado' ? 'ok' : 'warn'}>{o.pay}</Chip>
                    </td>
                    <td style={{ minWidth: 300 }}>
                      <ol className="osteps" aria-label={t(o.err ? 'progressError' : 'progress', { step: OSTEPS[o.step] })}>
                        {OSTEPS.map((s, i) => (
                          <li key={s} className={o.err && i === o.step ? 'err' : i < o.step || o.step === LAST ? 'done' : i === o.step ? 'cur' : ''} title={s} aria-current={i === o.step ? 'step' : undefined}>
                            <span />
                            {s}
                          </li>
                        ))}
                      </ol>
                      {o.err ? (
                        <small style={{ color: 'var(--danger-text)', fontWeight: 600, fontSize: 12 }}>
                          <Icon name="oct" size="sm" /> {o.err}
                        </small>
                      ) : null}
                    </td>
                    <td className="r nw">
                      {o.err ? (
                        <button type="button" className="btn sm primary" disabled={busy[o.id]} onClick={() => retry(o)}>
                          {busy[o.id] ? (
                            <>
                              <span className="spin" aria-hidden="true" />
                              {t('retrying')}
                            </>
                          ) : (
                            <>
                              <Icon name="refresh" size="sm" />
                              {t('retry')}
                            </>
                          )}
                        </button>
                      ) : o.step < LAST ? (
                        <button type="button" className="btn sm" onClick={() => next(o)} disabled={o.step === 0 && o.pay === 'Pendiente'} title={o.step === 0 && o.pay === 'Pendiente' ? t('waitingPayment') : undefined}>
                          {t('advance')}
                        </button>
                      ) : (
                        <span className="sub">—</span>
                      )}
                    </td>
                  </tr>
                ))}
              </tbody>
            </table>
          </div>
        ) : (
          <EmptyState title={t('emptyTitle')} text={t('emptyText')} />
        )}
      </section>
    </>
  );
}
