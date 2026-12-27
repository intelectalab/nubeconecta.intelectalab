/**
 * P-ORD-01 · Pedidos contra la API real (franja MVP): listado con filtros y cursor,
 * alta para un cliente real y ficha con aprobar / anular según permisos de /me.
 *
 * Tras aprobar, la ficha enlaza a los servicios (M-SRV) y al comprobante (M-BIL)
 * generados por OrderApproved. TODO(cobranza): pago del pedido.
 */
import { useCreateIntent } from '../../../app/useCreateIntent';
import { useEffect, useMemo, useRef, useState } from 'react';
import { useTranslation } from 'react-i18next';
import i18n from '../../../i18n';
import { INVOICE_STATUS_LABELS, INVOICE_TYPE_LABELS, isProblem, newIdempotencyKey, ORDER_STATUS_LABELS, SERVICE_STATUS_LABELS, type Order, type OrderFilters, type OrderStatus } from '@hub/api';
import { useApp } from '../../../app/context';
import { useViewState } from '../../../app/storage';
import { href } from '../../../app/routeMeta';
import { DataTable, type Column } from '../../../components/DataTable';
import { Icon } from '../../../components/Icon';
import { Sheet } from '../../../components/Modal';
import { Chip, EmptyState, Kv, Note, PageHead, SearchBox, Select, StatLine, Toolbar } from '../../../components/ui';
import { filterParam, parseFilterParam } from '../../../app/filterParam';
import { displayName, errorText, fDateTime, isUuid, moneyMinor, useCan, useLoad } from '../clientes/shared';
import { SERVICE_CHIP, servicesApi } from '../servicios/shared';
import { INVOICE_CHIP, invoiceNumber, invoicesApi } from '../facturas/shared';
import { OrderForm } from './OrderForm';
import { DomainRegistrations } from './DomainRegistrations';
import { ORDER_CHIP, ordersApi } from './shared';

const NS = 'order-list';
i18n.addResourceBundle('es', NS, {
  colOrder: 'Pedido',
  colCustomer: 'Cliente',
  colDetail: 'Detalle',
  status: 'Estado',
  total: 'Total',
  created: 'Creado',
  sub: 'Ventas registradas por el equipo comercial',
  newOrder: 'Nuevo pedido',
  statOrders: 'Pedidos',
  statManualReview: 'Revisión manual',
  statProvisioning: 'Aprovisionando',
  statFailed: 'Fallidos',
  statActive: 'Activos',
  loading: 'Cargando…',
  onPage: '{{n}} en esta página',
  searchLabel: 'Buscar pedidos',
  searchPh: 'N.º de pedido o cliente…',
  allStatuses: 'Todos los estados',
  currency: 'Moneda',
  allCurrencies: 'Todas las monedas',
  soles: 'Soles',
  dollars: 'Dólares',
  from: 'Desde',
  to: 'Hasta',
  sort: 'Orden',
  sortNewest: 'Más recientes',
  sortOldest: 'Más antiguos',
  sortTotal: 'Mayor total',
  sortNumber: 'Número',
  loadError: 'No se pudo cargar el listado:',
  retry: 'Reintentar',
  emptyFilteredTitle: 'Sin pedidos que coincidan',
  emptyTitle: 'Aún no hay pedidos',
  emptyFilteredText: 'Ajuste los filtros.',
  emptyText: 'Cree el primer pedido para un cliente.',
  clearFilters: 'Limpiar filtros',
  caption: 'Pedidos',
  prev: 'Anterior',
  next: 'Siguiente',
  toastCreated: 'Pedido creado',
  reasonRequired: 'Indique el motivo de la anulación.',
  toastApproved: 'Pedido aprobado',
  toastCancelled: 'Pedido anulado',
  orderTitleNumber: 'Pedido {{number}}',
  orderTitle: 'Pedido',
  edit: 'Editar',
  cancelOrder: 'Anular',
  processing: 'Procesando…',
  approve: 'Aprobar pedido',
  toastUpdated: 'Pedido actualizado',
  channel: 'Canal',
  channelOnline: 'En línea',
  channelSales: 'Comercial',
  approved: 'Aprobado',
  lines: 'Líneas',
  linesCaption: 'Líneas del pedido',
  description: 'Descripción',
  exportNoTax: 'Exportación · sin IGV',
  qty: 'Cant.',
  price: 'Precio',
  amount: 'Importe',
  subtotal: 'Subtotal',
  cancelReason: 'Motivo de la anulación *',
  back: 'Volver',
  confirmCancel: 'Confirmar anulación',
  outputsTitle: 'Generado al aprobar',
  service: 'Servicio',
  noServices: 'Sin servicios generados.',
  noInvoice: 'Sin comprobante generado.',
}, true, true);
i18n.addResourceBundle('en', NS, {
  colOrder: 'Order',
  colCustomer: 'Customer',
  colDetail: 'Details',
  status: 'Status',
  total: 'Total',
  created: 'Created',
  sub: 'Sales recorded by the sales team',
  newOrder: 'New order',
  statOrders: 'Orders',
  statManualReview: 'Manual review',
  statProvisioning: 'Provisioning',
  statFailed: 'Failed',
  statActive: 'Active',
  loading: 'Loading…',
  onPage: '{{n}} on this page',
  searchLabel: 'Search orders',
  searchPh: 'Order no. or customer…',
  allStatuses: 'All statuses',
  currency: 'Currency',
  allCurrencies: 'All currencies',
  soles: 'Soles',
  dollars: 'US dollars',
  from: 'From',
  to: 'To',
  sort: 'Sort',
  sortNewest: 'Newest',
  sortOldest: 'Oldest',
  sortTotal: 'Highest total',
  sortNumber: 'Number',
  loadError: 'The list could not be loaded:',
  retry: 'Retry',
  emptyFilteredTitle: 'No matching orders',
  emptyTitle: 'No orders yet',
  emptyFilteredText: 'Adjust the filters.',
  emptyText: 'Create the first order for a customer.',
  clearFilters: 'Clear filters',
  caption: 'Orders',
  prev: 'Previous',
  next: 'Next',
  toastCreated: 'Order created',
  reasonRequired: 'Enter the reason for cancelling.',
  toastApproved: 'Order approved',
  toastCancelled: 'Order cancelled',
  orderTitleNumber: 'Order {{number}}',
  orderTitle: 'Order',
  edit: 'Edit',
  cancelOrder: 'Cancel order',
  processing: 'Processing…',
  approve: 'Approve order',
  toastUpdated: 'Order updated',
  channel: 'Channel',
  channelOnline: 'Online',
  channelSales: 'Sales team',
  approved: 'Approved',
  lines: 'Lines',
  linesCaption: 'Order lines',
  description: 'Description',
  exportNoTax: 'Export · no IGV',
  qty: 'Qty',
  price: 'Price',
  amount: 'Amount',
  subtotal: 'Subtotal',
  cancelReason: 'Reason for cancelling *',
  back: 'Back',
  confirmCancel: 'Confirm cancellation',
  outputsTitle: 'Created on approval',
  service: 'Service',
  noServices: 'No services created.',
  noInvoice: 'No receipt document created.',
}, true, true);

const PER = 25;

export default function OrderList({ param }: { param?: string | null }) {
  const { t } = useTranslation(NS);
  const { t: tc } = useTranslation();
  const { toast } = useApp();
  const can = useCan();
  const [q, setQ] = useViewState('ped.api.q', '');
  const [st, setSt] = useViewState('ped.api.st', '');
  const [cur, setCur] = useViewState('ped.api.cur', '');
  const [from, setFrom] = useViewState('ped.api.from', '');
  const [to, setTo] = useViewState('ped.api.to', '');
  const [sort, setSort] = useViewState('ped.api.sort', '-created_at');
  const [cursor, setCursor] = useState<string | null>(null);
  const [creating, setCreating] = useState(false);
  useCreateIntent('orders.order.create', () => setCreating(true));
  const [openId, setOpenId] = useState<string | null>(isUuid(param) ? param : null);
  // #pedidos/<uuid> abre la ficha; un token f~ aplica el filtro de un tile.
  useEffect(() => {
    if (!param) return;
    const f = parseFilterParam(param);
    if (f) {
      setSt(f.st ?? '');
      setCursor(null);
      return;
    }
    if (isUuid(param)) setOpenId(param);
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [param]);

  const filter = useMemo<OrderFilters>(() => ({ status: st as OrderFilters['status'], currency: cur as OrderFilters['currency'], created_from: from || undefined, created_to: to || undefined }), [st, cur, from, to]);
  const res = useLoad(() => ordersApi.list({ q: q || undefined, filter, sort, cursor, size: PER }), [q, filter, sort, cursor]);
  const summary = useLoad(() => ordersApi.summary(), []);
  const s = summary.data;
  const rows = res.data?.data ?? [];
  const meta = res.data?.meta;
  const filtered = !!(q || st || cur || from || to);

  const upd = (f: (v: string) => void) => (v: string) => {
    f(v);
    setCursor(null);
  };

  const columns: Column<Order>[] = [
    {
      key: 'n',
      header: t('colOrder'),
      className: 'nw',
      render: (o) => (
        <button type="button" className="rowlink mono" style={{ background: 'none', border: 0, padding: 0, cursor: 'pointer' }} onClick={() => setOpenId(o.id)}>
          {o.number}
        </button>
      ),
    },
    {
      key: 'c',
      header: t('colCustomer'),
      minWidth: 200,
      render: (o) =>
        o.customer ? (
          <>
            <a className="rowlink" href={href('cliente', o.customer.id)}>
              {displayName(o.customer)}
            </a>
            <div className="sub mono">{o.customer.code}</div>
          </>
        ) : (
          '—'
        ),
    },
    { key: 'i', header: t('colDetail'), render: (o) => <span className="sub">{o.items.filter((i) => i.config?.kind !== 'setup_fee').map((i) => i.description).join(' · ') || '—'}</span> },
    { key: 's', header: t('status'), render: (o) => <Chip kind={ORDER_CHIP[o.status]}>{ORDER_STATUS_LABELS[o.status]}</Chip> },
    { key: 't', header: t('total'), align: 'r', className: 'nw strong', render: (o) => moneyMinor(o.total_minor, o.currency) },
    { key: 'd', header: t('created'), className: 'nw', render: (o) => fDateTime(o.created_at) },
  ];

  return (
    <>
      <PageHead
        crumbs={[[tc('nav.groups.Operación'), 'pedidos'], [tc('nav.routes.pedidos')]]}
        title={tc('nav.routes.pedidos')}
        sub={t('sub')}
        actions={
          can('orders.order.create') ? (
            <button type="button" className="btn primary" onClick={() => setCreating(true)}>
              <Icon name="plus" size="sm" />
              {t('newOrder')}
            </button>
          ) : null
        }
      />
      {s ? (
        <StatLine
          items={[
            { label: t('statOrders'), value: s.total, to: 'pedidos', param: filterParam({}) },
            { label: t('statManualReview'), value: s.manual_review, tone: 'warn', to: 'pedidos', param: filterParam({ st: 'manual_review' }) },
            { label: t('statProvisioning'), value: s.provisioning, tone: 'info', to: 'pedidos', param: filterParam({ st: 'provisioning' }) },
            { label: t('statFailed'), value: s.failed, tone: 'danger', to: 'pedidos', param: filterParam({ st: 'failed' }) },
            { label: t('statActive'), value: s.active, tone: 'ok', to: 'pedidos', param: filterParam({ st: 'active' }) },
          ]}
        />
      ) : null}
      <section className="card">
        <Toolbar count={res.loading ? t('loading') : t('onPage', { n: `${rows.length}${meta?.has_more ? '+' : ''}` })}>
          <SearchBox value={q} onChange={upd(setQ)} label={t('searchLabel')} placeholder={t('searchPh')} />
          <Select value={st} onChange={upd(setSt)} label={t('status')} options={[['', t('allStatuses')], ...(Object.keys(ORDER_STATUS_LABELS) as OrderStatus[]).map((s): [string, string] => [s, ORDER_STATUS_LABELS[s]])]} />
          <Select value={cur} onChange={upd(setCur)} label={t('currency')} options={[['', t('allCurrencies')], ['PEN', t('soles')], ['USD', t('dollars')]]} />
          <label className="sub" style={{ display: 'inline-flex', gap: 4, alignItems: 'center' }}>
            {t('from')}
            <input className="input" type="date" value={from} onChange={(e) => upd(setFrom)(e.target.value)} />
          </label>
          <label className="sub" style={{ display: 'inline-flex', gap: 4, alignItems: 'center' }}>
            {t('to')}
            <input className="input" type="date" value={to} onChange={(e) => upd(setTo)(e.target.value)} />
          </label>
          <Select value={sort} onChange={upd(setSort)} label={t('sort')} options={[['-created_at', t('sortNewest')], ['created_at', t('sortOldest')], ['-total_minor', t('sortTotal')], ['number', t('sortNumber')]]} />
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
                <button
                  type="button"
                  className="btn sm"
                  onClick={() => {
                    setQ('');
                    setSt('');
                    setCur('');
                    setFrom('');
                    setTo('');
                    setCursor(null);
                  }}
                >
                  {t('clearFilters')}
                </button>
              ) : undefined
            }
          />
        ) : (
          <>
            <DataTable columns={columns} rows={rows} rowKey={(o) => o.id} caption={t('caption')} />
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
      {creating ? (
        <OrderForm
          onClose={() => setCreating(false)}
          onSaved={(o) => {
            setCreating(false);
            toast(t('toastCreated'), `${o.number} · ${moneyMinor(o.total_minor, o.currency)}`);
            res.reload();
            summary.reload();
            setOpenId(o.id);
          }}
        />
      ) : null}
      {openId ? <OrderSheet id={openId} onClose={() => setOpenId(null)} onChanged={() => { res.reload(); summary.reload(); }} /> : null}
    </>
  );
}

/** Ficha del pedido: líneas, totales del backend y transiciones permitidas. */
function OrderSheet({ id, onClose, onChanged }: { id: string; onClose: () => void; onChanged: () => void }) {
  const { t } = useTranslation(NS);
  const { toast } = useApp();
  const can = useCan();
  const res = useLoad(() => ordersApi.get(id), [id]);
  const [busy, setBusy] = useState(false);
  const [cancelling, setCancelling] = useState(false);
  const [editing, setEditing] = useState(false);
  const [reason, setReason] = useState('');
  const [msg, setMsg] = useState<string | null>(null);
  const idem = useRef({ approve: newIdempotencyKey(), cancel: newIdempotencyKey() });
  const o = res.data;

  const run = async (kind: 'approve' | 'cancel') => {
    if (!o) return;
    if (kind === 'cancel' && !reason.trim()) {
      setMsg(t('reasonRequired'));
      return;
    }
    setBusy(true);
    setMsg(null);
    try {
      const next = kind === 'approve' ? await ordersApi.approve(o.id, o.version, idem.current.approve) : await ordersApi.cancel(o.id, reason.trim(), o.version, idem.current.cancel);
      res.setData(next);
      setCancelling(false);
      toast(kind === 'approve' ? t('toastApproved') : t('toastCancelled'), next.number);
      onChanged();
    } catch (e) {
      if (isProblem(e) && e.status >= 400 && e.status < 500) idem.current[kind] = newIdempotencyKey();
      setMsg(errorText(e));
      if (isProblem(e) && e.code === 'version_conflict') res.reload();
    } finally {
      setBusy(false);
    }
  };

  const canApprove = !!o && o.status === 'draft' && can('orders.order.approve');
  const canCancel = !!o && (o.status === 'draft' || o.status === 'approved') && can('orders.order.update');
  const lines = o?.items ?? [];

  return (
    <Sheet
      open
      onClose={onClose}
      title={o ? t('orderTitleNumber', { number: o.number }) : t('orderTitle')}
      sub={o ? <Chip kind={ORDER_CHIP[o.status]}>{ORDER_STATUS_LABELS[o.status]}</Chip> : undefined}
      footer={
        canApprove || canCancel || (!!o && o.status === 'draft' && can('orders.order.update')) ? (
          <>
            {!!o && o.status === 'draft' && can('orders.order.update') ? (
              <button type="button" className="btn" disabled={busy} onClick={() => setEditing(true)}>{t('edit')}</button>
            ) : null}
            {canCancel && !cancelling ? (
              <button type="button" className="btn" disabled={busy} onClick={() => setCancelling(true)}>
                {t('cancelOrder')}
              </button>
            ) : null}
            {canApprove ? (
              <button type="button" className="btn primary" disabled={busy} onClick={() => void run('approve')}>
                {busy ? t('processing') : t('approve')}
              </button>
            ) : null}
          </>
        ) : undefined
      }
    >
      {editing && o ? (
        <OrderForm
          order={o}
          onClose={() => setEditing(false)}
          onConflict={() => res.reload()}
          onSaved={(updated) => {
            setEditing(false);
            res.setData(updated);
            onChanged();
            toast(t('toastUpdated'), `${updated.number} · ${moneyMinor(updated.total_minor, updated.currency)}`);
          }}
        />
      ) : null}
      {res.error ? (
        <Note kind="warn" icon="tri" role="alert">
          {errorText(res.error)}
        </Note>
      ) : !o ? (
        <p className="sub">{t('loading')}</p>
      ) : (
        <>
          <Kv
            items={[
              [t('colCustomer'), o.customer ? <a href={href('cliente', o.customer.id)}>{displayName(o.customer)}</a> : '—'],
              [t('channel'), o.channel === 'online' ? t('channelOnline') : t('channelSales')],
              [t('currency'), o.currency],
              [t('created'), fDateTime(o.created_at)],
              [t('approved'), o.approved_at ? fDateTime(o.approved_at) : '—'],
            ]}
          />
          <h3 style={{ margin: '16px 0 8px' }}>{t('lines')}</h3>
          <DataTable
            rows={lines}
            rowKey={(i) => i.id}
            caption={t('linesCaption')}
            columns={[
              { key: 'd', header: t('description'), render: (i) => (<>{i.description}{i.config?.tax?.treatment === 'export' ? <div className="sub">{t('exportNoTax')}</div> : null}</>) },
              { key: 'q', header: t('qty'), align: 'r', className: 'num', render: (i) => Number(i.quantity).toLocaleString('es-PE') },
              { key: 'u', header: t('price'), align: 'r', className: 'nw', render: (i) => moneyMinor(i.unit_price_minor, i.currency) },
              { key: 'a', header: t('amount'), align: 'r', className: 'nw strong', render: (i) => moneyMinor(i.amount_minor, i.currency) },
            ]}
          />
          <Kv
            style={{ marginTop: 12 }}
            items={[
              [t('subtotal'), moneyMinor(o.subtotal_minor, o.currency)],
              [`IGV${o.tax_rate_percent ? ` (${Number(o.tax_rate_percent)} %)` : ''}`, moneyMinor(o.tax_minor, o.currency)],
              [<b key="t">{t('total')}</b>, <b key="v">{moneyMinor(o.total_minor, o.currency)}</b>],
            ]}
          />
          {o.notes ? (
            <p className="sub" style={{ marginTop: 10 }}>
              {o.notes}
            </p>
          ) : null}
          {o.status !== 'draft' && o.status !== 'cancelled' ? <OrderOutputs orderId={o.id} /> : null}
          {o.status !== 'draft' && lines.some((l) => ['register_domain', 'transfer_domain'].includes(String(l.config?.kind))) ? <DomainRegistrations orderId={o.id} onChanged={onChanged} /> : null}
          {cancelling ? (
            <label className="field full" htmlFor="os-reason" style={{ marginTop: 12 }}>
              {t('cancelReason')}
              <textarea className="input" id="os-reason" rows={2} value={reason} onChange={(e) => setReason(e.target.value)} />
              <span style={{ display: 'flex', gap: 8, marginTop: 6 }}>
                <button type="button" className="btn sm" onClick={() => setCancelling(false)}>
                  {t('back')}
                </button>
                <button type="button" className="btn sm danger" disabled={busy} onClick={() => void run('cancel')}>
                  {t('confirmCancel')}
                </button>
              </span>
            </label>
          ) : null}
          <div className="err" role="alert">
            {msg}
          </div>
        </>
      )}
    </Sheet>
  );
}

/** Servicios y comprobante generados al aprobar el pedido (filter[order_id]). */
function OrderOutputs({ orderId }: { orderId: string }) {
  const { t } = useTranslation(NS);
  const can = useCan();
  const canSrv = can('services.service.view');
  const canInv = can('billing.invoice.view');
  const srv = useLoad(() => (canSrv ? servicesApi.list({ filter: { order_id: orderId }, size: 50 }).then((r) => r.data) : Promise.resolve([])), [orderId, canSrv]);
  const inv = useLoad(() => (canInv ? invoicesApi.list({ filter: { order_id: orderId }, size: 10 }).then((r) => r.data) : Promise.resolve([])), [orderId, canInv]);
  if (!canSrv && !canInv) return null;
  return (
    <>
      <h3 style={{ margin: '16px 0 8px' }}>{t('outputsTitle')}</h3>
      {srv.error || inv.error ? (
        <Note kind="warn" icon="tri" role="alert">
          {errorText(srv.error ?? inv.error)}
        </Note>
      ) : srv.loading || inv.loading ? (
        <p className="sub">{t('loading')}</p>
      ) : (
        <ul style={{ margin: 0, paddingLeft: 18, display: 'grid', gap: 6 }}>
          {(srv.data ?? []).map((s) => (
            <li key={s.id}>
              {t('service')} <a href={href('servicios', s.id)}>{s.code} · {s.label}</a> <Chip kind={SERVICE_CHIP[s.status]}>{SERVICE_STATUS_LABELS[s.status]}</Chip>
            </li>
          ))}
          {(inv.data ?? []).map((i) => (
            <li key={i.id}>
              {INVOICE_TYPE_LABELS[i.type]} <a href={href('facturas', i.id)}>{invoiceNumber(i)}</a> · {moneyMinor(i.total_minor, i.currency)} <Chip kind={INVOICE_CHIP[i.status]}>{INVOICE_STATUS_LABELS[i.status]}</Chip>
            </li>
          ))}
          {canSrv && !srv.data?.length ? <li className="sub">{t('noServices')}</li> : null}
          {canInv && !inv.data?.length ? <li className="sub">{t('noInvoice')}</li> : null}
          {/* TODO(cobranza): pago del pedido y su validación. */}
        </ul>
      )}
    </>
  );
}
