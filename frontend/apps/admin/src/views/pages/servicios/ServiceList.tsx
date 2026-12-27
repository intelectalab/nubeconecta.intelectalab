/**
 * P-SRV-01 · Servicios contra la API real (franja MVP): listado con filtros y cursor,
 * ficha con precio congelado, suscripción e historial, y cambios de estado
 * (activar, suspender, reactivar, cancelar) según permisos de /me.
 *
 * Se usa como vista #servicios[/<uuid>] y embebida en la ficha del cliente
 * (`customerId` fija el filtro y oculta la cabecera).
 * Fuera de la franja: terminated / handed_over, suspensión automática por mora
 * (TODO(cobranza)) y aprovisionamiento con conectores reales.
 */
import { useEffect, useMemo, useRef, useState } from 'react';
import { useTranslation } from 'react-i18next';
import i18n from '../../../i18n';
import { isProblem, newIdempotencyKey, type Service, type ServiceAction, type ServiceFilters } from '@hub/api';
import { useApp } from '../../../app/context';
import { useViewState } from '../../../app/storage';
import { href } from '../../../app/routeMeta';
import { filterParam, parseFilterParam } from '../../../app/filterParam';
import { DataTable, type Column } from '../../../components/DataTable';
import { Icon } from '../../../components/Icon';
import { Sheet } from '../../../components/Modal';
import { Chip, EmptyState, Kv, Note, PageHead, SearchBox, Select, StatLine, Toolbar } from '../../../components/ui';
import { displayName, errorText, fDate, fDateTime, isUuid, moneyMinor, useCan, useLoad } from '../clientes/shared';
import { MVP_SERVICE_STATUSES, SERVICE_ACTIONS, SERVICE_CHIP, servicesApi } from './shared';

// Textos propios de la vista, co-ubicados en su espacio de nombres.
const NS = 'service-list';
i18n.addResourceBundle('es', NS, {
  col_service: 'Servicio',
  col_customer: 'Cliente',
  col_status: 'Estado',
  col_cycle: 'Ciclo',
  col_price: 'Precio',
  col_due: 'Vence',
  crumbOps: 'Operación',
  title: 'Servicios',
  sub: 'Servicios contratados por los clientes, creados al aprobar cada pedido.',
  statTotal: 'Servicios',
  statActive: 'Activos',
  statPending: 'Pendientes',
  statSuspended: 'Suspendidos',
  statDue30: 'Vencen en 30 días',
  loading: 'Cargando…',
  onPage: '{{n}} en esta página',
  searchLabel: 'Buscar servicios',
  searchPh: 'Código, nombre o cliente',
  allStatuses: 'Todos los estados',
  dueFrom: 'Vence desde',
  dueTo: 'hasta',
  sortLabel: 'Orden',
  sortNewest: 'Más recientes',
  sortOldest: 'Más antiguos',
  sortDue: 'Próximos a vencer',
  sortCode: 'Código',
  loadError: 'No se pudo cargar el listado:',
  retry: 'Reintentar',
  emptyFiltered: 'Sin servicios que coincidan',
  empty: 'Aún no hay servicios',
  emptyFilteredText: 'Ajuste los filtros.',
  emptyText: 'Los servicios se crean al aprobar un pedido.',
  clearFilters: 'Limpiar filtros',
  prev: 'Anterior',
  next: 'Siguiente',
  reasonRequired: 'Indique el motivo (mínimo 3 caracteres).',
  toastStatus: 'Servicio: {{status}}',
  sheetTitle: 'Servicio',
  processing: 'Procesando…',
  kvCode: 'Código',
  kvCustomer: 'Cliente',
  kvProduct: 'Producto',
  kvPlan: 'Plan',
  kvFrozenPrice: 'Precio congelado',
  kvStart: 'Inicio',
  kvDue: 'Vencimiento comercial',
  kvAutoRenew: 'Renovación automática',
  yes: 'Sí',
  no: 'No',
  kvOrder: 'Pedido de origen',
  viewOrder: 'Ver pedido',
  subscription: 'Suscripción',
  subStatus: 'Estado',
  subActive: 'Activa',
  subPaused: 'En pausa',
  subCancelled: 'Cancelada',
  subCycle: 'Ciclo',
  subAmount: 'Importe',
  subNextInvoice: 'Próxima factura',
  pendingNote: 'Pendiente de aprovisionar: al activarlo se crea la suscripción y empieza a renovarse.',
  history: 'Historial',
  historyCaption: 'Historial de estados',
  histDate: 'Fecha',
  histStatus: 'Estado',
  histReason: 'Motivo',
  orderApproval: 'Aprobación del pedido',
  reasonFor: 'Motivo para «{{action}}» *',
  back: 'Volver',
  confirm: 'Confirmar: {{action}}',
  accessSaved: 'Acceso actualizado',
  accessSavedText: 'El cliente lo verá en su portal.',
  saveFailed: 'No se pudo guardar',
  accessTitle: 'Acceso del cliente',
  accessHelp: 'URL del panel y guía que verá el cliente en su portal. Las credenciales se entregan por la Bóveda (enlace de un solo uso), no aquí.',
  accessUrl: 'URL del panel',
  accessUrlPh: 'https://panel.ejemplo.com',
  accessLabel: 'Etiqueta del botón',
  accessLabelPh: 'Acceder a tu servicio',
  accessNotes: 'Guía / notas',
  saving: 'Guardando…',
  saveAccess: 'Guardar acceso',
  status_pending: 'Pendiente de aprovisionar',
  status_active: 'Activo',
  status_suspended: 'Suspendido',
  status_terminated: 'Dado de baja',
  status_cancelled: 'Cancelado',
  status_handed_over: 'Entregado',
  cycle_monthly: 'Mensual',
  cycle_quarterly: 'Trimestral',
  cycle_semiannual: 'Semestral',
  cycle_annual: 'Anual',
  cycle_biennial: 'Bienal',
  cycle_triennial: 'Trienal',
  cycle_one_time: 'Pago único',
  cycle_hourly: 'Por hora',
  action_activate: 'Activar',
  action_suspend: 'Suspender',
  action_reactivate: 'Reactivar',
  action_cancel: 'Cancelar servicio',
}, true, true);
i18n.addResourceBundle('en', NS, {
  col_service: 'Service',
  col_customer: 'Customer',
  col_status: 'Status',
  col_cycle: 'Cycle',
  col_price: 'Price',
  col_due: 'Due',
  crumbOps: 'Operations',
  title: 'Services',
  sub: 'Services purchased by customers, created when each order is approved.',
  statTotal: 'Services',
  statActive: 'Active',
  statPending: 'Pending',
  statSuspended: 'Suspended',
  statDue30: 'Due within 30 days',
  loading: 'Loading…',
  onPage: '{{n}} on this page',
  searchLabel: 'Search services',
  searchPh: 'Code, name or customer',
  allStatuses: 'All statuses',
  dueFrom: 'Due from',
  dueTo: 'to',
  sortLabel: 'Sort',
  sortNewest: 'Newest first',
  sortOldest: 'Oldest first',
  sortDue: 'Due soonest',
  sortCode: 'Code',
  loadError: 'The list could not be loaded:',
  retry: 'Retry',
  emptyFiltered: 'No matching services',
  empty: 'No services yet',
  emptyFilteredText: 'Adjust the filters.',
  emptyText: 'Services are created when an order is approved.',
  clearFilters: 'Clear filters',
  prev: 'Previous',
  next: 'Next',
  reasonRequired: 'Enter the reason (at least 3 characters).',
  toastStatus: 'Service: {{status}}',
  sheetTitle: 'Service',
  processing: 'Processing…',
  kvCode: 'Code',
  kvCustomer: 'Customer',
  kvProduct: 'Product',
  kvPlan: 'Plan',
  kvFrozenPrice: 'Locked-in price',
  kvStart: 'Start date',
  kvDue: 'Commercial due date',
  kvAutoRenew: 'Auto-renewal',
  yes: 'Yes',
  no: 'No',
  kvOrder: 'Source order',
  viewOrder: 'View order',
  subscription: 'Subscription',
  subStatus: 'Status',
  subActive: 'Active',
  subPaused: 'Paused',
  subCancelled: 'Cancelled',
  subCycle: 'Cycle',
  subAmount: 'Amount',
  subNextInvoice: 'Next invoice',
  pendingNote: 'Pending provisioning: activating it creates the subscription and renewals begin.',
  history: 'History',
  historyCaption: 'Status history',
  histDate: 'Date',
  histStatus: 'Status',
  histReason: 'Reason',
  orderApproval: 'Order approval',
  reasonFor: 'Reason to “{{action}}” *',
  back: 'Back',
  confirm: 'Confirm: {{action}}',
  accessSaved: 'Access updated',
  accessSavedText: 'The customer will see it in their portal.',
  saveFailed: 'Could not save',
  accessTitle: 'Customer access',
  accessHelp: 'Panel URL and guide the customer will see in their portal. Credentials are delivered through the Vault (one-time link), not here.',
  accessUrl: 'Panel URL',
  accessUrlPh: 'https://panel.example.com',
  accessLabel: 'Button label',
  accessLabelPh: 'Access your service',
  accessNotes: 'Guide / notes',
  saving: 'Saving…',
  saveAccess: 'Save access',
  status_pending: 'Pending provisioning',
  status_active: 'Active',
  status_suspended: 'Suspended',
  status_terminated: 'Terminated',
  status_cancelled: 'Cancelled',
  status_handed_over: 'Handed over',
  cycle_monthly: 'Monthly',
  cycle_quarterly: 'Quarterly',
  cycle_semiannual: 'Semiannual',
  cycle_annual: 'Annual',
  cycle_biennial: 'Biennial',
  cycle_triennial: 'Triennial',
  cycle_one_time: 'One-time',
  cycle_hourly: 'Hourly',
  action_activate: 'Activate',
  action_suspend: 'Suspend',
  action_reactivate: 'Reactivate',
  action_cancel: 'Cancel service',
}, true, true);

/** Etiqueta del ciclo en el idioma activo; un código desconocido se muestra tal cual. */
const cycleLabel = (c: string | null | undefined) => (c ? i18n.t(`${NS}:cycle_${c}`, { defaultValue: c }) : '—');

const PER = 25;

export const servicePrice = (s: Service) => (s.price.unit_price_minor !== null && s.price.currency ? moneyMinor(s.price.unit_price_minor, s.price.currency) : '—');

export default function ServiceList({ param, customerId }: { param?: string | null; customerId?: string }) {
  const { t } = useTranslation(NS);
  const embedded = !!customerId;
  const ns = embedded ? `srv.c.${customerId}` : 'srv.api'; // filtros por cliente: no se comparten entre fichas
  const [q, setQ] = useViewState(`${ns}.q`, '');
  const [st, setSt] = useViewState(`${ns}.st`, '');
  const [from, setFrom] = useViewState(`${ns}.from`, '');
  const [to, setTo] = useViewState(`${ns}.to`, '');
  const [sort, setSort] = useViewState(`${ns}.sort`, '-created_at');
  const [cursor, setCursor] = useState<string | null>(null);
  const [openId, setOpenId] = useState<string | null>(isUuid(param) ? param : null);

  // #servicios/<uuid> abre la ficha; un token f~ aplica el filtro de un tile; otro texto se usa como búsqueda.
  useEffect(() => {
    if (!param) return;
    const f = parseFilterParam(param);
    if (f) {
      setSt(f.st ?? '');
      setFrom(f.from ?? '');
      setTo(f.to ?? '');
      setOpenId(null);
      setCursor(null);
      return;
    }
    if (isUuid(param)) setOpenId(param);
    else setQ(param);
    setCursor(null);
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [param]);

  const filter = useMemo<ServiceFilters>(() => ({ status: st as ServiceFilters['status'], customer_id: customerId, due_from: from || undefined, due_to: to || undefined }), [st, customerId, from, to]);
  const res = useLoad(() => servicesApi.list({ q: q.trim() || undefined, filter, sort, cursor, size: PER }), [q, filter, sort, cursor]);
  const rows = res.data?.data ?? [];
  const meta = res.data?.meta;
  const filtered = !!(q || st || from || to);
  const summary = useLoad(() => (embedded ? Promise.resolve(null) : servicesApi.summary()), [embedded]);
  const s = summary.data;
  const today = new Date().toISOString().slice(0, 10);
  const in30 = new Date(Date.now() + 30 * 86400000).toISOString().slice(0, 10);

  const upd = (f: (v: string) => void) => (v: string) => {
    f(v);
    setCursor(null);
  };
  const clear = () => {
    setQ('');
    setSt('');
    setFrom('');
    setTo('');
    setCursor(null);
  };

  const columns: Column<Service>[] = [
    {
      key: 'c',
      header: t('col_service'),
      minWidth: 200,
      render: (s) => (
        <>
          <button type="button" className="rowlink" style={{ background: 'none', border: 0, padding: 0, cursor: 'pointer', textAlign: 'left' }} onClick={() => setOpenId(s.id)}>
            {s.label}
          </button>
          <div className="sub mono">{s.code}</div>
        </>
      ),
    },
    ...(embedded
      ? []
      : [
          {
            key: 'cl',
            header: t('col_customer'),
            minWidth: 180,
            render: (s: Service) =>
              s.customer ? (
                <>
                  <a className="rowlink" href={href('cliente', s.customer.id)}>
                    {displayName(s.customer)}
                  </a>
                  <div className="sub mono">{s.customer.code}</div>
                </>
              ) : (
                '—'
              ),
          },
        ]),
    { key: 's', header: t('col_status'), render: (s) => <Chip kind={SERVICE_CHIP[s.status]}>{t(`status_${s.status}`)}</Chip> },
    { key: 'cy', header: t('col_cycle'), className: 'nw', render: (s) => cycleLabel(s.cycle) },
    { key: 'p', header: t('col_price'), align: 'r', className: 'nw strong', render: servicePrice },
    { key: 'v', header: t('col_due'), className: 'nw', render: (s) => fDate(s.commercial_due_date) },
  ];

  return (
    <>
      {embedded ? null : <PageHead crumbs={[[t('crumbOps'), 'servicios'], [t('title')]]} title={t('title')} sub={t('sub')} />}
      {embedded || !s ? null : (
        <StatLine
          items={[
            { label: t('statTotal'), value: s.total, to: 'servicios', param: filterParam({}) },
            { label: t('statActive'), value: s.active, tone: 'ok', to: 'servicios', param: filterParam({ st: 'active' }) },
            { label: t('statPending'), value: s.pending, tone: 'info', to: 'servicios', param: filterParam({ st: 'pending' }) },
            { label: t('statSuspended'), value: s.suspended, tone: 'warn', to: 'servicios', param: filterParam({ st: 'suspended' }) },
            { label: t('statDue30'), value: s.due_30, tone: 'high', to: 'servicios', param: filterParam({ st: 'active', from: today, to: in30 }) },
          ]}
        />
      )}
      <section className="card">
        <Toolbar count={res.loading ? t('loading') : t('onPage', { n: `${rows.length}${meta?.has_more ? '+' : ''}` })}>
          {embedded ? null : <SearchBox value={q} onChange={upd(setQ)} label={t('searchLabel')} placeholder={t('searchPh')} />}
          <Select value={st} onChange={upd(setSt)} label={t('col_status')} options={[['', t('allStatuses')], ...MVP_SERVICE_STATUSES.map((s): [string, string] => [s, t(`status_${s}`)])]} />
          <label className="sub" style={{ display: 'inline-flex', gap: 4, alignItems: 'center' }}>
            {t('dueFrom')}
            <input className="input" type="date" value={from} onChange={(e) => upd(setFrom)(e.target.value)} />
          </label>
          <label className="sub" style={{ display: 'inline-flex', gap: 4, alignItems: 'center' }}>
            {t('dueTo')}
            <input className="input" type="date" value={to} onChange={(e) => upd(setTo)(e.target.value)} />
          </label>
          <Select value={sort} onChange={upd(setSort)} label={t('sortLabel')} options={[['-created_at', t('sortNewest')], ['created_at', t('sortOldest')], ['commercial_due_date', t('sortDue')], ['code', t('sortCode')]]} />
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
            title={filtered ? t('emptyFiltered') : t('empty')}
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
            <DataTable columns={columns} rows={rows} rowKey={(s) => s.id} caption={t('title')} />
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
      {openId ? <ServiceSheet id={openId} onClose={() => setOpenId(null)} onChanged={() => { res.reload(); summary.reload(); }} /> : null}
    </>
  );
}

/** Ficha del servicio: datos, suscripción, historial y transiciones permitidas. */
export function ServiceSheet({ id, onClose, onChanged }: { id: string; onClose: () => void; onChanged?: () => void }) {
  const { t } = useTranslation(NS);
  const { toast } = useApp();
  const can = useCan();
  const res = useLoad(() => servicesApi.get(id), [id]);
  const [busy, setBusy] = useState(false);
  const [pending, setPending] = useState<ServiceAction | null>(null);
  const [reason, setReason] = useState('');
  const [msg, setMsg] = useState<string | null>(null);
  const idem = useRef<Record<ServiceAction, string>>({ activate: newIdempotencyKey(), suspend: newIdempotencyKey(), reactivate: newIdempotencyKey(), cancel: newIdempotencyKey() });
  const s = res.data;
  const actions = s ? SERVICE_ACTIONS.filter((a) => a.from.includes(s.status) && can(a.perm)) : [];
  const current = SERVICE_ACTIONS.find((a) => a.action === pending);

  const run = async (action: ServiceAction) => {
    if (!s) return;
    const def = SERVICE_ACTIONS.find((a) => a.action === action);
    if (def?.reason && reason.trim().length < 3) {
      setMsg(t('reasonRequired'));
      return;
    }
    setBusy(true);
    setMsg(null);
    try {
      const next = await servicesApi.transition(s.id, action, def?.reason ? reason.trim() : undefined, s.version, idem.current[action]);
      idem.current[action] = newIdempotencyKey();
      res.setData(next);
      setPending(null);
      setReason('');
      toast(t('toastStatus', { status: t(`status_${next.status}`).toLowerCase() }), `${next.code} · ${next.label}`, next.status === 'active' ? 'ok' : 'warn');
      onChanged?.();
    } catch (e) {
      if (isProblem(e) && e.status >= 400 && e.status < 500) idem.current[action] = newIdempotencyKey();
      setMsg(errorText(e));
      if (isProblem(e) && e.code === 'version_conflict') res.reload();
    } finally {
      setBusy(false);
    }
  };

  return (
    <Sheet
      open
      onClose={onClose}
      title={s ? s.label : t('sheetTitle')}
      sub={s ? <Chip kind={SERVICE_CHIP[s.status]}>{t(`status_${s.status}`)}</Chip> : undefined}
      footer={
        actions.length && !pending ? (
          <>
            {actions.map((a) => (
              <button
                key={a.action}
                type="button"
                className={a.danger ? 'btn' : a.action === 'activate' || a.action === 'reactivate' ? 'btn primary' : 'btn'}
                disabled={busy}
                onClick={() => {
                  setMsg(null);
                  if (a.reason) setPending(a.action);
                  else void run(a.action);
                }}
              >
                {busy ? t('processing') : t(`action_${a.action}`)}
              </button>
            ))}
          </>
        ) : undefined
      }
    >
      {res.error ? (
        <Note kind="warn" icon="tri" role="alert">
          {errorText(res.error)}
        </Note>
      ) : !s ? (
        <p className="sub">{t('loading')}</p>
      ) : (
        <>
          <Kv
            items={[
              [t('kvCode'), <span key="c" className="mono">{s.code}</span>],
              [t('kvCustomer'), s.customer ? <a href={href('cliente', s.customer.id)}>{displayName(s.customer)}</a> : '—'],
              [t('kvProduct'), s.product?.name ?? '—'],
              [t('kvPlan'), s.plan ? `${s.plan.name} · ${cycleLabel(s.plan.cycle)}` : '—'],
              [t('kvFrozenPrice'), `${servicePrice(s)} × ${Number(s.price.quantity).toLocaleString('es-PE')}`],
              [t('kvStart'), fDate(s.starts_on)],
              [t('kvDue'), fDate(s.commercial_due_date)],
              [t('kvAutoRenew'), s.auto_renew ? t('yes') : t('no')],
              [t('kvOrder'), s.order_id ? <a href={href('pedidos', s.order_id)}>{t('viewOrder')}</a> : '—'],
            ]}
          />
          {s.subscription ? (
            <>
              <h3 style={{ margin: '16px 0 8px' }}>{t('subscription')}</h3>
              <Kv
                items={[
                  [t('subStatus'), s.subscription.status === 'active' ? t('subActive') : s.subscription.status === 'paused' ? t('subPaused') : t('subCancelled')],
                  [t('subCycle'), cycleLabel(s.subscription.cycle)],
                  [t('subAmount'), moneyMinor(s.subscription.price_minor, s.subscription.currency)],
                  [t('subNextInvoice'), fDate(s.subscription.next_invoice_date)],
                ]}
              />
            </>
          ) : s.status === 'pending' ? (
            <Note icon="info" style={{ marginTop: 12 }}>
              {t('pendingNote')}
            </Note>
          ) : null}
          {s.history?.length ? (
            <>
              <h3 style={{ margin: '16px 0 8px' }}>{t('history')}</h3>
              <DataTable
                rows={s.history}
                rowKey={(h, i) => `${h.occurred_at}-${i}`}
                caption={t('historyCaption')}
                columns={[
                  { key: 'd', header: t('histDate'), className: 'nw', render: (h) => fDateTime(h.occurred_at) },
                  { key: 's', header: t('histStatus'), render: (h) => t(`status_${h.to_status}`) },
                  { key: 'r', header: t('histReason'), render: (h) => <span className="sub">{h.reason || (h.trigger_source === 'order' ? t('orderApproval') : '—')}</span> },
                ]}
              />
            </>
          ) : null}
          {can('services.service.update') ? <AccessForm service={s} onSaved={res.setData} /> : null}
          {current ? (
            <label className="field full" htmlFor="srv-reason" style={{ marginTop: 12 }}>
              {t('reasonFor', { action: t(`action_${current.action}`).toLowerCase() })}
              <textarea className="input" id="srv-reason" rows={2} value={reason} onChange={(e) => setReason(e.target.value)} />
              <span style={{ display: 'flex', gap: 8, marginTop: 6 }}>
                <button type="button" className="btn sm" onClick={() => setPending(null)}>
                  {t('back')}
                </button>
                <button type="button" className={current.danger ? 'btn sm danger' : 'btn sm primary'} disabled={busy} onClick={() => void run(current.action)}>
                  {busy ? t('processing') : t('confirm', { action: t(`action_${current.action}`).toLowerCase() })}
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

/** Acceso del cliente al servicio (URL del panel + guía). Lo ve el cliente en su portal. */
function AccessForm({ service, onSaved }: { service: Service; onSaved: (s: Service) => void }) {
  const { t } = useTranslation(NS);
  const { toast } = useApp();
  const [url, setUrl] = useState(service.access?.url ?? '');
  const [label, setLabel] = useState(service.access?.label ?? '');
  const [notes, setNotes] = useState(service.access?.notes ?? '');
  const [busy, setBusy] = useState(false);

  const save = async () => {
    setBusy(true);
    try {
      const next = await servicesApi.setAccess(service.id, { url: url.trim() || null, label: label.trim() || null, notes: notes.trim() || null }, service.version);
      onSaved(next);
      toast(t('accessSaved'), t('accessSavedText'));
    } catch (e) {
      toast(t('saveFailed'), errorText(e), 'err');
    } finally {
      setBusy(false);
    }
  };

  return (
    <>
      <h3 style={{ margin: '16px 0 8px' }}>{t('accessTitle')}</h3>
      <p className="sub" style={{ marginTop: 0 }}>{t('accessHelp')}</p>
      <label className="field full">{t('accessUrl')}<input className="input" type="url" value={url} placeholder={t('accessUrlPh')} onChange={(e) => setUrl(e.target.value)} /></label>
      <label className="field full">{t('accessLabel')}<input className="input" value={label} placeholder={t('accessLabelPh')} onChange={(e) => setLabel(e.target.value)} /></label>
      <label className="field full">{t('accessNotes')}<textarea className="input" rows={2} value={notes} onChange={(e) => setNotes(e.target.value)} /></label>
      <button type="button" className="btn primary sm" disabled={busy} onClick={() => void save()}>{busy ? t('saving') : t('saveAccess')}</button>
    </>
  );
}
