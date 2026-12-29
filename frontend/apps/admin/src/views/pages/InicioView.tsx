/**
 * Resumen del día (#inicio) — prototipo vInicio (l.1557), attention(),
 * renewals() y drawChart(). KPIs, gráfico facturado vs. cobrado, cola de
 * atención por severidad, capacidad de nodos y renovaciones próximas.
 * Respeta el filtro global de marca y la moneda de visualización.
 */
import { useMemo, useState, type ReactNode } from 'react';
import { useTranslation } from 'react-i18next';
import type { TFunction } from 'i18next';
import i18n from '../../i18n';
import { api, type Attention, type Cashflow, type CashflowSeries, type DashboardSummary, type HostingNode } from '@hub/api';
import { useApp, useMoney } from '../../app/context';
import { useSession } from '../../auth/session';
import { filterParam } from '../../app/filterParam';
import { useActions } from '../../app/actions';
import { href, type RouteId } from '../../app/routeMeta';
import type { ViewProps } from '../../app/routes';
import { NEW } from '../../app/useCreateIntent';
import { useWorkspace } from '../../app/workspace';
import { DeskHome } from './DeskHome';
import TenantOnboarding from './TenantOnboarding';
import { Icon, SevIcon } from '../../components/Icon';
import { DualMoney } from '../../components/Money';
import { CapBar, DayChip, EmptyState, KpiCard, Legend, Note, PageHead } from '../../components/ui';
import {
  MES, MESL, NF0, NF2, SEV,
  compact, fD, fDL, moneyRaw,
} from '../../data';
import type { MoneyPair, Sev } from '../../data';
import { useWidth } from './operacion-kpi/charts';
import { errorText, LIVE, useCan, useLoad, type Loadable } from './clientes/shared';

// Textos propios de la vista, co-ubicados en su espacio de nombres.
const NS = 'inicio-view';
i18n.addResourceBundle('es', NS, {
  ticketsSla_one: '{{count}} ticket fuera de SLA',
  ticketsSla_other: '{{count}} tickets fuera de SLA',
  attend: 'Atender',
  payments_one: '{{count}} pago por validar',
  payments_other: '{{count}} pagos por validar',
  validate: 'Validar',
  domains_one: '{{count}} dominio expira en ≤ 7 días sin renovación automática',
  domains_other: '{{count}} dominios expiran en ≤ 7 días sin renovación automática',
  renew: 'Renovar',
  invoices_one: '{{count}} comprobante vence hoy',
  invoices_other: '{{count}} comprobantes vencen hoy',
  review: 'Revisar',
  followups_one: '{{count}} seguimiento comercial para hoy',
  followups_other: '{{count}} seguimientos comerciales para hoy',
  openCrm: 'Abrir CRM',
  morning: 'Buenos días',
  afternoon: 'Buenas tardes',
  evening: 'Buenas noches',
  crumbOps: 'Operación',
  crumbSummary: 'Resumen del día',
  matters_one: '{{count}} asunto requiere atención',
  matters_other: '{{count}} asuntos requieren atención',
  opsSummary: 'Resumen operativo',
  collectionsTray: 'Bandeja de cobranza',
  newCompany: 'Nueva empresa',
  newCustomer: 'Nuevo cliente',
  kpiLoadError: 'No se pudieron cargar las KPI:',
  retry: 'Reintentar',
  kpiAria: 'Indicadores clave',
  mrrLabel: 'Ingresos recurrentes (MRR)',
  mrrMeta: 'Ingreso recurrente mensual',
  receivable: 'Por cobrar',
  overdueMeta: 'Vencido: {{amount}}',
  due30: 'Vencen en 30 días',
  servicesUnit: 'servicios',
  subscriptions: 'Suscripciones',
  openTickets: 'Tickets abiertos',
  outOfSla: '{{n}} fuera de SLA',
  allInSla: 'Todos dentro de SLA',
  unassigned: '{{n}} sin asignar',
  nodeUsage: 'Uso de nodos de hosting',
  averageSmall: 'promedio',
  noNodesMeta: 'Sin nodos registrados',
  hotNodes_one: '{{count}} nodo sobre 85 %',
  hotNodes_other: '{{count}} nodos sobre 85 %',
  noCritical: 'Sin nodos críticos',
  nodes_one: '{{count}} nodo',
  nodes_other: '{{count}} nodos',
  attentionTitle: 'Atención hoy',
  bySeverity: 'ordenado por severidad',
  attentionError: 'No se pudo cargar la atención:',
  noInfoTitle: 'Sin información',
  noInfoText: 'Su rol no incluye ninguna de las fuentes de atención.',
  nothingUrgent: 'Nada urgente por hoy.',
  capacityTitle: 'Capacidad de nodos',
  loadError: 'No se pudo cargar:',
  noNodesTitle: 'Sin nodos',
  noNodesText: 'No hay nodos de hosting registrados.',
  ownVps: 'VPS propio',
  reseller: 'reseller',
  seeInfra: 'Ver infraestructura',
  renewalsTitle: 'Renovaciones próximas',
  next30: 'próximos 30 días',
  noRenewalsTitle: 'Sin renovaciones',
  noRenewalsText: 'No hay renovaciones en los próximos 30 días.',
  colDate: 'Fecha',
  colConcept: 'Concepto',
  colCustomer: 'Cliente',
  colAmount: 'Monto',
  colDue: 'Plazo',
  seeAllDue: 'Ver todos los vencimientos',
  moreNumbers: 'Más cifras',
  accounts: '{{used}}/{{limit}} cuentas',
  noMetrics: 'Sin métricas de capacidad',
  chartTitle: 'Facturado vs. cobrado',
  last12: 'últimos 12 meses',
  inCurrency: ' · en {{symbol}}',
  billed: 'Facturado',
  collected: 'Cobrado',
  cashflowError: 'No se pudo cargar el flujo de caja:',
  noMovesTitle: 'Sin movimientos en el periodo',
  noMovesText: 'No hay facturación ni cobros en los últimos 12 meses.',
  collectionRate: 'El último mes está en curso. Tasa de cobro de los {{n}} meses cerrados:',
  byMethod: 'Cobrado por medio de pago',
  noPayments: 'Sin cobros este mes',
  chartAria: 'Gráfico de barras y línea: facturado y cobrado por mes',
  tipBilled: 'Facturado: {{amount}}',
  tipCollected: 'Cobrado: {{amount}}',
  tipRate: 'Tasa: {{rate}} %',
}, true, true);
i18n.addResourceBundle('en', NS, {
  ticketsSla_one: '{{count}} ticket past SLA',
  ticketsSla_other: '{{count}} tickets past SLA',
  attend: 'Handle',
  payments_one: '{{count}} payment to validate',
  payments_other: '{{count}} payments to validate',
  validate: 'Validate',
  domains_one: '{{count}} domain expires in ≤ 7 days without auto-renewal',
  domains_other: '{{count}} domains expire in ≤ 7 days without auto-renewal',
  renew: 'Renew',
  invoices_one: '{{count}} invoice due today',
  invoices_other: '{{count}} invoices due today',
  review: 'Review',
  followups_one: '{{count}} sales follow-up for today',
  followups_other: '{{count}} sales follow-ups for today',
  openCrm: 'Open CRM',
  morning: 'Good morning',
  afternoon: 'Good afternoon',
  evening: 'Good evening',
  crumbOps: 'Operations',
  crumbSummary: 'Daily summary',
  matters_one: '{{count}} item needs attention',
  matters_other: '{{count}} items need attention',
  opsSummary: 'Operations summary',
  collectionsTray: 'Collections inbox',
  newCompany: 'New company',
  newCustomer: 'New customer',
  kpiLoadError: 'Could not load the KPIs:',
  retry: 'Retry',
  kpiAria: 'Key indicators',
  mrrLabel: 'Recurring revenue (MRR)',
  mrrMeta: 'Monthly recurring revenue',
  receivable: 'Receivable',
  overdueMeta: 'Overdue: {{amount}}',
  due30: 'Due in 30 days',
  servicesUnit: 'services',
  subscriptions: 'Subscriptions',
  openTickets: 'Open tickets',
  outOfSla: '{{n}} past SLA',
  allInSla: 'All within SLA',
  unassigned: '{{n}} unassigned',
  nodeUsage: 'Hosting node usage',
  averageSmall: 'average',
  noNodesMeta: 'No nodes registered',
  hotNodes_one: '{{count}} node above 85 %',
  hotNodes_other: '{{count}} nodes above 85 %',
  noCritical: 'No critical nodes',
  nodes_one: '{{count}} node',
  nodes_other: '{{count}} nodes',
  attentionTitle: 'Needs attention today',
  bySeverity: 'sorted by severity',
  attentionError: 'Could not load the attention list:',
  noInfoTitle: 'No information',
  noInfoText: 'Your role does not include any of the attention sources.',
  nothingUrgent: 'Nothing urgent for today.',
  capacityTitle: 'Node capacity',
  loadError: 'Could not load:',
  noNodesTitle: 'No nodes',
  noNodesText: 'There are no hosting nodes registered.',
  ownVps: 'Own VPS',
  reseller: 'reseller',
  seeInfra: 'View infrastructure',
  renewalsTitle: 'Upcoming renewals',
  next30: 'next 30 days',
  noRenewalsTitle: 'No renewals',
  noRenewalsText: 'There are no renewals in the next 30 days.',
  colDate: 'Date',
  colConcept: 'Item',
  colCustomer: 'Customer',
  colAmount: 'Amount',
  colDue: 'Time left',
  seeAllDue: 'View all due dates',
  moreNumbers: 'More figures',
  accounts: '{{used}}/{{limit}} accounts',
  noMetrics: 'No capacity metrics',
  chartTitle: 'Billed vs. collected',
  last12: 'last 12 months',
  inCurrency: ' · in {{symbol}}',
  billed: 'Billed',
  collected: 'Collected',
  cashflowError: 'Could not load the cash flow:',
  noMovesTitle: 'No activity in this period',
  noMovesText: 'There is no billing or collection in the last 12 months.',
  collectionRate: 'The latest month is still in progress. Collection rate for the {{n}} closed months:',
  byMethod: 'Collected by payment method',
  noPayments: 'No collections this month',
  chartAria: 'Bar and line chart: billed and collected by month',
  tipBilled: 'Billed: {{amount}}',
  tipCollected: 'Collected: {{amount}}',
  tipRate: 'Rate: {{rate}} %',
}, true, true);

interface Att {
  sev: Sev;
  n: number;
  t: string;
  r: RouteId;
  /** param de la ruta destino (token f~ de filtro o pestaña) */
  p?: string;
  cta: string;
}

/** Pestaña de Cobranza: en vivo las secciones son otras que en la demo. */
const COB_VENCIDAS = LIVE ? 'antiguedad' : 'vencidas';
const COB_PRONTO = LIVE ? 'antiguedad' : 'pronto';

export default function InicioView(_props: ViewProps) {
  const { brand, brandName, navigate, dataVersion } = useApp();
  const { t } = useTranslation(NS);
  const session = useSession();
  const user = session.user;
  // El operador solo-SaaS gestiona a sus inquilinos en "Cuentas de la plataforma", no en "Clientes".
  const isOperator = !session.demo && user.organization?.kind === 'operator';
  const isTenant = !session.demo && user.organization?.kind === 'tenant';
  const can = useCan();
  const { desk } = useWorkspace();
  const canNodes = !LIVE || can('inventory.hosting_node.view');
  const canCash = !LIVE || can('billing.invoice.view');
  const canRenewals = !LIVE || can('services.service.view') || can('domains.domain.view');
  const m = useMoney();
  const act = useActions();
  // TODO: filtrar por marca cuando el selector use brand_id reales
  const summary = useLoad<DashboardSummary>(() => api.dashboard.summary(), [dataVersion]);
  const nodesRes = useLoad(() => (canNodes ? api.inventory.hostingNodes.list({ size: 100, sort: 'hostname' }) : Promise.resolve(null)), [dataVersion, canNodes]);
  const nodes = useMemo(() => (nodesRes.data?.data ?? []).filter((n) => n.status !== 'retired'), [nodesRes.data]);

  const D = useMemo(() => {
    const pcts = nodes.map(nodePct).filter((p): p is number => p !== null);
    const avg = pcts.length ? Math.round(pcts.reduce((a, b) => a + b, 0) / pcts.length) : null;
    const hot = pcts.filter((p) => p >= 85).length;
    return { avg, hot, count: nodes.length };
  }, [nodes]);

  const mrr = summary.data?.mrr?.reduce<MoneyPair>((pair, item) => {
    pair[item.currency] = item.amount_minor / 100;
    return pair;
  }, { PEN: 0, USD: 0 });
  const receivable = summary.data?.receivable?.reduce<MoneyPair>((pair, item) => {
    pair[item.currency] = item.total_minor / 100;
    return pair;
  }, { PEN: 0, USD: 0 });
  const overdue = summary.data?.receivable?.reduce<MoneyPair>((pair, item) => {
    pair[item.currency] = item.overdue_minor / 100;
    return pair;
  }, { PEN: 0, USD: 0 });

  const cashflow = useLoad<Cashflow | null>(() => (canCash ? api.billing.cashflow() : Promise.resolve(null)), [dataVersion, canCash]);
  const attention = useLoad<Attention | null>(() => (LIVE ? Promise.resolve(null) : api.dashboard.attention()), [dataVersion]);

  const att = useMemo<Att[]>(() => {
    const d = attention.data;
    if (!d) return [];
    const a: Att[] = [];
    const add = (v: number | undefined, sev: Sev, key: string, r: RouteId, cta: string, p?: string) => {
      if (v !== undefined && v > 0) a.push({ sev, n: v, t: t(key, { count: v }), r, p, cta });
    };
    add(d.tickets_overdue_sla, 'critica', 'ticketsSla', 'tickets', t('attend'), filterParam({ status: 'open' }));
    add(d.payments_to_validate, 'alta', 'payments', 'cobranza', t('validate'), 'vouchers');
    add(d.domains_expiring_7d, 'alta', 'domains', 'dominios', t('renew'), filterParam({ d30: '1' }));
    add(d.invoices_due_today, 'media', 'invoices', 'cobranza', t('review'), COB_PRONTO);
    add(d.sales_followups_today, 'baja', 'followups', 'crm', t('openCrm'), filterParam({ st: 'open' }));
    return a.sort((x, y) => SEV[x.sev].r - SEV[y.sev].r);
  }, [attention.data, t]);
  const pending = att.filter((x) => x.n > 0).length;

  const renewalsRes = useLoad(() => (canRenewals ? api.dashboard.renewals() : Promise.resolve([])), [dataVersion, canRenewals]);
  const renewals = renewalsRes.data ?? [];

  const fdl = fDL(new Date());
  const hour = new Date().getHours();
  const greet = hour < 12 ? t('morning') : hour < 19 ? t('afternoon') : t('evening');
  const firstName = user.name.trim().split(/\s+/)[0] || user.name;
  const vencidoMeta = overdue ? m.dual(overdue, true) : '—';

  return (
    <>
      <PageHead
        crumbs={[[t('crumbOps'), 'inicio'], [t('crumbSummary'), 'inicio']]}
        title={`${greet}, ${firstName}`}
        sub={`${fdl[0].toUpperCase() + fdl.slice(1)} · ${brandName(brand)} · ${LIVE ? i18n.t(desk.goal) : attention.data ? t('matters', { count: pending }) : t('opsSummary')}`}
        actions={
          <>
            {/* Con datos reales, los accesos salen del escritorio de cada rol. */}
            {LIVE ? null : (
              <>
                <button type="button" className="btn" onClick={() => navigate('cobranza')}>
                  <Icon name="wallet" size="sm" />
                  {t('collectionsTray')}
                </button>
                {isOperator ? (
                  <button type="button" className="btn primary" onClick={() => navigate('plataforma')}>
                    <Icon name="plus" size="sm" />
                    {t('newCompany')}
                  </button>
                ) : (
                  <button type="button" className="btn primary" onClick={() => (LIVE ? navigate('clientes', NEW) : act.newClient())}>
                    <Icon name="plus" size="sm" />
                    {t('newCustomer')}
                  </button>
                )}
              </>
            )}
          </>
        }
      />
      {isTenant && desk.id === 'admin' ? <TenantOnboarding /> : null}
      {LIVE ? <DeskHome /> : null}
      <MoreNumbers open={desk.id === 'admin'} plain={!LIVE}>
      {summary.error ? <Note kind="warn" role="alert" style={{ marginBottom: 12 }}>{t('kpiLoadError')} {errorText(summary.error)} <button type="button" className="btn sm" onClick={summary.reload}>{t('retry')}</button></Note> : null}
      <section className="grid g-kpi" aria-label={t('kpiAria')}>
        {!LIVE || summary.data?.mrr ? <KpiCard label={t('mrrLabel')} icon="activity" value={mrr ? <DualMoney r={mrr} int twin /> : '—'} meta={t('mrrMeta')} to={isOperator ? 'plataforma' : 'clientes'} param={isOperator ? undefined : filterParam({ st: 'active' })} /> : null}
        {!LIVE || summary.data?.receivable ? <KpiCard label={t('receivable')} icon="wallet" value={receivable ? <DualMoney r={receivable} int twin /> : '—'} meta={<span className="delta-dn">{t('overdueMeta', { amount: vencidoMeta })}</span>} to="cobranza" param={COB_VENCIDAS} /> : null}
        {!LIVE || summary.data?.services_due_30 !== undefined ? (
          <KpiCard
            label={t('due30')}
            icon="cal"
            value={
              <>
                {summary.data?.services_due_30 !== undefined ? NF0.format(summary.data.services_due_30) : '—'} <small>{t('servicesUnit')}</small>
              </>
            }
            meta={t('subscriptions')}
            to="servicios"
          />
        ) : null}
        {!LIVE || summary.data?.tickets ? (
          <KpiCard
            label={t('openTickets')}
            icon="msg"
            value={summary.data?.tickets ? `${summary.data.tickets.open}` : '—'}
            meta={
              <>
                {summary.data?.tickets ? <>{summary.data.tickets.overdue_sla ? <span className="delta-dn">{t('outOfSla', { n: summary.data.tickets.overdue_sla })}</span> : t('allInSla')} · {t('unassigned', { n: summary.data.tickets.unassigned })}</> : '—'}
              </>
            }
            to="tickets"
            param={filterParam({ status: 'open' })}
          />
        ) : null}
        {!LIVE || canNodes ? (
          <KpiCard
            label={t('nodeUsage')}
            icon="server"
            value={D.avg === null ? <>—</> : <>{D.avg} % <small>{t('averageSmall')}</small></>}
            meta={
              D.count === 0 ? t('noNodesMeta') : (
                <>
                  {D.hot ? <span className="delta-dn">{t('hotNodes', { count: D.hot })}</span> : t('noCritical')} · {t('nodes', { count: D.count })}
                </>
              )
            }
            to="infra"
          />
        ) : null}
      </section>
      <div style={{ height: 16 }} />
      <div className={canCash && !LIVE ? 'grid g-2' : 'grid'}>
        {canCash ? <CashflowCard cashflow={cashflow} /> : null}
        {LIVE ? null : <section className="card" aria-labelledby="hAtt">
          <div className="card-h">
            <h2 className="sec" id="hAtt">
              {t('attentionTitle')}
            </h2>
            <span className="sub">{t('bySeverity')}</span>
          </div>
          {attention.error ? (
            <Note kind="warn" role="alert" style={{ margin: 12 }}>
              {t('attentionError')} {errorText(attention.error)} <button type="button" className="btn sm" onClick={attention.reload}>{t('retry')}</button>
            </Note>
          ) : attention.loading && !attention.data ? (
            <p style={{ margin: 16, color: 'var(--muted)' }}>—</p>
          ) : !att.length ? (
            <EmptyState title={t('noInfoTitle')} text={t('noInfoText')} />
          ) : (
            <>
              {pending === 0 ? <p style={{ margin: '12px 16px 0', color: 'var(--muted)' }}>{t('nothingUrgent')}</p> : null}
              <ul className="att">
                {att.map((a) => (
                  <li key={a.r + a.t} className={a.sev} style={a.n === 0 ? { opacity: 0.55 } : undefined}>
                    <SevIcon sev={a.sev} />
                    <div className="tx">
                      <span className="lvl">{SEV[a.sev].l}</span>
                      <b>{a.t}</b>
                    </div>
                    <button type="button" className="btn sm" onClick={() => navigate(a.r, a.p)} aria-label={`${a.cta}: ${a.t}`}>
                      {a.cta}
                    </button>
                  </li>
                ))}
              </ul>
            </>
          )}
        </section>}
      </div>
      <div style={{ height: 16 }} />
      <div className={canNodes && canRenewals ? 'grid g-2e' : 'grid'} style={canNodes && canRenewals ? { alignItems: 'start' } : undefined}>
        {canNodes ? <section className="card" aria-labelledby="hCap">
          <div className="card-h">
            <h2 className="sec" id="hCap">
              {t('capacityTitle')}
            </h2>
            <Legend
              items={[
                ['var(--ok)', '<70'],
                ['var(--warn)', '70–85'],
                ['var(--high)', '85–95'],
                ['var(--danger)', '≥95 %'],
              ]}
            />
          </div>
          <div className="card-b" style={{ display: 'grid', gap: 14 }}>
            {nodesRes.loading && !nodesRes.data ? (
              <p style={{ color: 'var(--muted)' }}>—</p>
            ) : nodesRes.error ? (
              <Note kind="warn">{t('loadError')} {errorText(nodesRes.error)} <button type="button" className="btn sm" onClick={nodesRes.reload}>{t('retry')}</button></Note>
            ) : nodes.length === 0 ? (
              <EmptyState title={t('noNodesTitle')} text={t('noNodesText')} />
            ) : (
              nodes.map((n) => (
                <CapBar
                  key={n.id}
                  p={nodePct(n) ?? 0}
                  label={
                    <>
                      <b className="mono">{n.hostname}</b> <span style={{ color: 'var(--muted)' }}>· {n.kind === 'own_vps' ? t('ownVps') : t('reseller')}</span>
                    </>
                  }
                  detail={capDetail(n, t)}
                />
              ))
            )}
          </div>
          <div className="card-f">
            <a className="btn ghost sm" href="#infra">
              {t('seeInfra')}
              <Icon name="arrow" size="sm" />
            </a>
          </div>
        </section> : null}
        {canRenewals ? <section className="card" aria-labelledby="hRen">
          <div className="card-h">
            <h2 className="sec" id="hRen">
              {t('renewalsTitle')}
            </h2>
            <span className="sub">{t('next30')}</span>
          </div>
          {renewalsRes.error ? (
            <Note kind="warn" role="alert" style={{ margin: 12 }}>{t('loadError')} {errorText(renewalsRes.error)} <button type="button" className="btn sm" onClick={renewalsRes.reload}>{t('retry')}</button></Note>
          ) : renewalsRes.loading && !renewalsRes.data ? (
            <p style={{ margin: 16, color: 'var(--muted)' }}>—</p>
          ) : !renewals.length ? (
            <EmptyState title={t('noRenewalsTitle')} text={t('noRenewalsText')} />
          ) : (
            <>
              <div className="tw">
                <table className="t">
                  <thead>
                    <tr>
                      <th>{t('colDate')}</th>
                      <th>{t('colConcept')}</th>
                      <th>{t('colCustomer')}</th>
                      <th className="r">{t('colAmount')}</th>
                      <th className="nw">{t('colDue')}</th>
                    </tr>
                  </thead>
                  <tbody>
                    {renewals.slice(0, 8).map((x) => (
                      <tr key={`${x.kind}-${x.id}`}>
                        <td className="nw num">{fD(new Date(x.date + 'T00:00:00'))}</td>
                        <td className={x.mono ? 'mono' : ''} style={{ maxWidth: 150, overflow: 'hidden', textOverflow: 'ellipsis', whiteSpace: 'nowrap' }}>{x.label}</td>
                        <td style={{ maxWidth: 140, overflow: 'hidden', textOverflow: 'ellipsis', whiteSpace: 'nowrap' }}>
                          {x.customer ? <a className="rowlink" href={href('cliente', x.customer.id)}>{x.customer.name}</a> : <span className="sub">—</span>}
                        </td>
                        <td className="r nw">{x.amount_minor != null && x.currency ? m.money(x.amount_minor / 100, x.currency, true) : '—'}</td>
                        <td className="nw">
                          <DayChip n={x.days_until} />
                        </td>
                      </tr>
                    ))}
                  </tbody>
                </table>
              </div>
              <div className="card-f">
                <a className="btn ghost sm" href="#dominios">
                  {t('seeAllDue')}
                  <Icon name="arrow" size="sm" />
                </a>
              </div>
            </>
          )}
        </section> : null}
      </div>
      </MoreNumbers>
    </>
  );
}

/** Cifras generales: Dirección las ve abiertas; los demás roles las conservan un clic más abajo. */
function MoreNumbers({ open, plain, children }: { open: boolean; plain: boolean; children: ReactNode }) {
  const { t } = useTranslation(NS);
  if (plain) return <>{children}</>;
  return <details className="more-nums" open={open} key={String(open)}><summary>{t('moreNumbers')}</summary>{children}</details>;
}

/** Utilización del nodo: el mayor de cuentas y disco (datos reales de hosting_nodes); null si no hay métricas. */
function nodePct(n: HostingNode): number | null {
  const pcts: number[] = [];
  if (n.accounts_limit && n.accounts_used != null) pcts.push((n.accounts_used / n.accounts_limit) * 100);
  if (n.disk_quota_mb && n.disk_used_mb != null) pcts.push((n.disk_used_mb / n.disk_quota_mb) * 100);
  return pcts.length ? Math.min(100, Math.round(Math.max(...pcts))) : null;
}

function capDetail(n: HostingNode, t: TFunction): string {
  const parts: string[] = [];
  if (n.accounts_used != null || n.accounts_limit != null) parts.push(t('accounts', { used: n.accounts_used ?? 0, limit: n.accounts_limit ?? '∞' }));
  if (n.disk_used_mb != null && n.disk_quota_mb) parts.push(`${Math.round(n.disk_used_mb / 1024)}/${Math.round(n.disk_quota_mb / 1024)} GB`);
  return parts.join(' · ') || t('noMetrics');
}

const fmtCur = (v: number, c: string, int?: boolean): string => (c === 'PEN' || c === 'USD' ? moneyRaw(v, c, int) : `${c} ${NF2.format(v)}`);
const symOf = (c: string): string => (c === 'PEN' ? 'S/' : c === 'USD' ? 'US$' : c);

/** 'YYYY-MM' -> [año, mes 0-11]. */
function parseMonth(m: string): [number, number] {
  const [y, mo] = m.split('-');
  return [Number(y), Number(mo) - 1];
}

/** Gráfico facturado vs. cobrado (selector de moneda) + cobrado por medio de pago del mes actual. */
function CashflowCard({ cashflow }: { cashflow: Loadable<Cashflow | null> }) {
  const { t } = useTranslation(NS);
  const [sel, setSel] = useState<string | null>(null);
  const cf = cashflow.data;
  const currencies = useMemo(() => {
    if (!cf) return [];
    return Array.from(new Set([...cf.billed, ...cf.collected].map((s) => s.currency))).sort();
  }, [cf]);
  const cur = sel && currencies.includes(sel) ? sel : currencies.includes('PEN') ? 'PEN' : currencies[0];
  const series = (list: CashflowSeries[]): number[] =>
    cf ? (list.find((s) => s.currency === cur)?.points.map((p) => p.amount_minor / 100) ?? cf.months.map(() => 0)) : [];
  const billed = series(cf?.billed ?? []);
  const coll = series(cf?.collected ?? []);
  const hasData = !!cf && !!cur && [...billed, ...coll].some((v) => v > 0);
  const last = cf && cf.months.length ? parseMonth(cf.months[cf.months.length - 1]) : null;
  const methods = (cf?.methods ?? []).filter((x) => x.currency === cur);
  const mTotal = methods.reduce((a, x) => a + x.amount_minor, 0);
  // Tasa de cobro de los meses cerrados (todos menos el actual), solo con datos reales.
  const bClosed = billed.slice(0, -1).reduce((a, v) => a + v, 0);
  const cClosed = coll.slice(0, -1).reduce((a, v) => a + v, 0);
  return (
    <section className="card" aria-labelledby="hChart">
      <div className="card-h">
        <h2 className="sec" id="hChart">
          {t('chartTitle')} <span className="sub">{t('last12')}{cur ? t('inCurrency', { symbol: symOf(cur) }) : ''}</span>
        </h2>
        <div className="legend">
          {currencies.length > 1
            ? currencies.map((c) => (
                <button key={c} type="button" className={`btn sm${c === cur ? ' primary' : ''}`} aria-pressed={c === cur} onClick={() => setSel(c)}>
                  {c}
                </button>
              ))
            : null}
          <span>
            <i style={{ background: 'var(--chart-bar)' }} />
            {t('billed')}
          </span>
          <span>
            <i style={{ background: 'var(--chart-line)', height: 3, borderRadius: 2, verticalAlign: 3 }} />
            {t('collected')}
          </span>
        </div>
      </div>
      <div className="card-b">
        {cashflow.error ? (
          <Note kind="warn" role="alert">
            {t('cashflowError')} {errorText(cashflow.error)} <button type="button" className="btn sm" onClick={cashflow.reload}>{t('retry')}</button>
          </Note>
        ) : !cf ? (
          <p style={{ color: 'var(--muted)' }}>—</p>
        ) : !hasData || !cur ? (
          <EmptyState title={t('noMovesTitle')} text={t('noMovesText')} />
        ) : (
          <>
            <BilledChart months={cf.months} billed={billed} collected={coll} currency={cur} />
            {bClosed > 0 ? (
              <p style={{ margin: '8px 0 0', fontSize: 12.5, color: 'var(--muted)' }}>
                {t('collectionRate', { n: cf.months.length - 1 })}{' '}
                <b className="num" style={{ color: 'var(--text)' }}>
                  {((cClosed / bClosed) * 100).toFixed(1)} %
                </b>
                .
              </p>
            ) : null}
            <div style={{ borderTop: '1px solid var(--border)', marginTop: 14, paddingTop: 12 }}>
              <h3 style={{ fontSize: 13, fontWeight: 600, marginBottom: 6 }}>
                {t('byMethod')}{' '}
                <span style={{ fontWeight: 500, color: 'var(--muted)', fontFamily: 'var(--f-body)', fontSize: 12 }}>· {last ? `${MESL[last[1]]} ${last[0]}` : ''}</span>
              </h3>
              {!methods.length ? (
                <p style={{ margin: 0, fontSize: 12.5, color: 'var(--muted)' }}>{t('noPayments')}</p>
              ) : (
                methods.map((x) => {
                  const p = mTotal > 0 ? (x.amount_minor / mTotal) * 100 : 0;
                  return (
                    <div key={x.kind + x.name} className="hbar" style={{ gridTemplateColumns: 'minmax(0,190px) minmax(0,1fr) 110px' }}>
                      <span className="ellip" title={x.name}>
                        {x.name}
                      </span>
                      <div className="bar" role="meter" aria-valuemin={0} aria-valuemax={100} aria-valuenow={Math.round(p)} aria-label={`${x.name}: ${p.toFixed(0)} %`}>
                        <i style={{ width: `${p}%` }} />
                      </div>
                      <span className="v">{fmtCur(x.amount_minor / 100, x.currency)}</span>
                    </div>
                  );
                })
              )}
            </div>
          </>
        )}
      </div>
    </section>
  );
}

/** Barras (facturado) + línea (cobrado) con tooltip por mes (drawChart). */
function BilledChart({ months, billed: b, collected: c, currency }: { months: string[]; billed: number[]; collected: number[]; currency: string }) {
  const { t } = useTranslation(NS);
  const [ref, w] = useWidth<HTMLDivElement>(600);
  const [tip, setTip] = useState<{ i: number; x: number; y: number } | null>(null);
  const W = Math.max(280, w);
  const H = W < 500 ? 220 : 270;
  const mg = { l: W < 500 ? 44 : 58, r: 10, t: 12, b: 28 };
  const max = Math.max(...b, ...c, 1);
  const step = Math.pow(10, Math.floor(Math.log10(max / 4)));
  const nice = [1, 2, 2.5, 5, 10].map((x) => x * step).find((x) => max / x <= 5) || step * 10;
  const ymax = Math.ceil(max / nice) * nice;
  const iw = W - mg.l - mg.r;
  const ih = H - mg.t - mg.b;
  const bw = iw / (months.length || 12);
  const y = (v: number) => mg.t + ih - (v / ymax) * ih;
  const ticks: number[] = [];
  for (let v = 0; v <= ymax + 1e-6; v += nice) ticks.push(v);
  const sym = symOf(currency);
  return (
    <div className="chart-box" ref={ref} role="img" aria-label={t('chartAria')}>
      <svg width={W} height={H} viewBox={`0 0 ${W} ${H}`} onMouseLeave={() => setTip(null)}>
        {ticks.map((v) => (
          <g key={v}>
            <line className="gridl" x1={mg.l} x2={W - mg.r} y1={y(v)} y2={y(v)} />
            <text className="ax" x={mg.l - 8} y={y(v) + 4} textAnchor="end">
              {sym} {compact(v)}
            </text>
          </g>
        ))}
        {b.map((v, i) => (
          <rect key={'b' + i} x={mg.l + i * bw + bw * 0.18} y={y(v)} width={bw * 0.64} height={mg.t + ih - y(v)} rx={3} fill="var(--chart-bar)" />
        ))}
        <polyline fill="none" stroke="var(--chart-line)" strokeWidth={2.4} strokeLinejoin="round" points={c.map((v, i) => `${mg.l + i * bw + bw / 2},${y(v)}`).join(' ')} />
        {c.map((v, i) => (
          <circle key={'c' + i} cx={mg.l + i * bw + bw / 2} cy={y(v)} r={3.5} fill="var(--surface)" stroke="var(--chart-line)" strokeWidth={2} />
        ))}
        {months.map((ym, i) => {
          if (W < 500 && i % 2) return null;
          const [yr, mo] = parseMonth(ym);
          return (
            <text key={'m' + i} className="ax" x={mg.l + i * bw + bw / 2} y={H - 8} textAnchor="middle">
              {MES[mo]}
              {mo === 0 || i === 0 ? ' ' + String(yr).slice(2) : ''}
            </text>
          );
        })}
        {months.map((_, i) => (
          <rect key={'h' + i} x={mg.l + i * bw} y={mg.t} width={bw} height={ih} fill="transparent" onMouseMove={(e) => setTip({ i, x: e.clientX, y: e.clientY })} />
        ))}
      </svg>
      {tip && months[tip.i] ? (
        <div className="tip" style={{ display: 'block', left: Math.min(tip.x + 14, window.innerWidth - 200), top: tip.y + 14 }}>
          <b>
            {MESL[parseMonth(months[tip.i])[1]]} {parseMonth(months[tip.i])[0]}
          </b>
          <br />
          {t('tipBilled', { amount: fmtCur(b[tip.i], currency) })}
          <br />
          {t('tipCollected', { amount: fmtCur(c[tip.i], currency) })}
          {b[tip.i] > 0 ? (
            <>
              <br />
              {t('tipRate', { rate: ((c[tip.i] / b[tip.i]) * 100).toFixed(1) })}
            </>
          ) : null}
        </div>
      ) : null}
    </div>
  );
}
