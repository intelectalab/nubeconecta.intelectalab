/**
 * Vista «cliente» (#cliente/<id>) — ficha 360 del cliente (vCliente del prototipo l.1760).
 *
 * Con backend y un id UUID usa la API real de M-CUS (clientes/CustomerFicha);
 * en modo demo (VITE_DEMO=1) o con un código de ejemplo (CL-…) sigue con mock.
 */
import CustomerFicha, { type MockTabId } from './clientes/CustomerFicha';
import { isUuid, LIVE } from './clientes/shared';
import { clients } from '../../data/db';
import { Fragment, useEffect, useMemo, useState } from 'react';
import { useTranslation } from 'react-i18next';
import i18n from '../../i18n';
import { useActions } from '../../app/actions';
import { useApp, useMoney } from '../../app/context';
import { useViewState } from '../../app/storage';
import type { ViewProps } from '../../app/routes';
import { Icon, SevIcon } from '../../components/Icon';
import { DualMoney } from '../../components/Money';
import { BrandTag, Chip, Crumbs, DayChip, EmptyState, Kv, Note, PageHead, PrioChip, Seg, SlaBar, StatusChip, SunatChip, Switch, Tabs } from '../../components/ui';
import { CBY, diffD, fD, fDs, fT, NOW, saldo, sumBy, TODAY } from '../../data';
import type { Client, Service, Ticket } from '../../data';
import { MockDomTable as DomTable } from './operacion/DomTable';
import { MapSvg, nodeTitle, projectsOf } from './operacion/clientMap';

// Textos propios de la vista, co-ubicados en su espacio de nombres.
const NS = 'cliente-view';
i18n.addResourceBundle('es', NS, {
  crumbCustomers: 'Clientes',
  crumbCustomer: 'Cliente',
  notFound: 'Cliente no encontrado',
  notFoundById: 'No existe un cliente con el identificador «{{id}}». Búsquelo en el listado de clientes.',
  noSample: 'Sin datos de ejemplo',
  noDomains: 'Sin dominios',
  noDomainsText: 'Este cliente no tiene dominios registrados con nosotros.',
  weCannotFind: 'No encontramos este cliente',
  notFoundByCode: 'No existe un cliente con el código {{code}}.',
  backToCustomers: 'Volver a clientes',
  tabSummary: 'Resumen',
  tabMap: 'Mapa de servicios',
  tabServices: 'Servicios',
  tabDomains: 'Dominios',
  tabInvoices: 'Facturas',
  tabTickets: 'Tickets',
  tabContracts: 'Contratos',
  tabActivity: 'Actividad',
  headerAria: 'Cabecera del cliente',
  exec: 'Ejecutivo: {{name}}',
  since: 'Cliente desde {{date}}',
  balance: 'Saldo pendiente',
  openTicket: 'Abrir ticket',
  recordPayment: 'Registrar pago',
  sections: 'Secciones de la ficha',
  contactTax: 'Contacto y datos fiscales',
  contact: 'Contacto',
  email: 'Correo',
  phone: 'Teléfono',
  document: 'Documento',
  country: 'País',
  currency: 'Moneda',
  pen: 'Soles (S/)',
  usd: 'Dólares (US$)',
  voucher: 'Comprobante',
  boleta: 'Boleta',
  factura: 'Factura',
  upcoming: 'Próximos vencimientos',
  noActiveServices: 'Sin servicios activos',
  support: 'Soporte',
  noOpenTickets: 'Sin tickets abiertos.',
  noComponents: 'Sin componentes',
  noComponentsText: 'Este cliente aún no tiene servicios contratados.',
  clientViewOn: 'Vista cliente activada',
  internalViewOn: 'Vista interna activada',
  clientViewOnText: 'Se ocultan proveedores, nodos y costos.',
  internalViewOnText: 'Se muestran proveedores y costos internos.',
  stOk: 'Operativo',
  stWarn: 'Atención',
  stDown: 'Incidencia',
  project: 'Proyecto',
  clientView: 'Vista cliente',
  components_one: '{{count}} componente',
  components_other: '{{count}} componentes',
  clientViewLabel: 'Vista cliente:',
  clientViewHint: 'se ocultan proveedores, nodos y costos internos.',
  clickHint: 'Haga clic en un componente para resaltarlo.',
  scrollHint: 'Deslice horizontalmente para ver el diagrama completo.',
  needsAttention: 'Requiere atención',
  arrowsHint: 'Las flechas indican dependencia (de quien sirve a quien consume).',
  provider: 'Proveedor',
  rate: 'Tarifa',
  internalCost: 'Costo interno',
  suspendTitle: 'Suspender servicio',
  reactivateTitle: 'Reactivar servicio',
  willSuspend: 'Se suspenderá',
  willReactivate: 'Se reactivará',
  onNode: 'en',
  willNotify: 'Se notificará al cliente.',
  suspend: 'Suspender',
  reactivate: 'Reactivar',
  suspended: 'Servicio suspendido',
  reactivated: 'Servicio reactivado',
  noServices: 'Sin servicios',
  noServicesText: 'Agregue un servicio desde una cotización aprobada.',
  colService: 'Servicio',
  colPlan: 'Plan',
  colProviderNode: 'Proveedor / nodo',
  colCycle: 'Ciclo',
  colPrice: 'Precio',
  colDue: 'Vence',
  colStatus: 'Estado',
  colActions: 'Acciones',
  noInvoices: 'Sin comprobantes',
  colVoucher: 'Comprobante',
  colType: 'Tipo',
  colIssue: 'Emisión',
  colCur: 'Mon.',
  colTotal: 'Total',
  colBalance: 'Saldo',
  noTickets: 'Sin tickets',
  noTicketsText: 'El cliente no ha reportado incidencias.',
  colTicket: 'Ticket',
  colPriority: 'Prioridad',
  colSla: 'SLA de resolución',
  colAgent: 'Agente',
  colChannel: 'Canal',
  opened: 'abierto {{date}}',
  unassigned: 'Sin asignar',
  ctMaster: 'Contrato marco de servicios TI',
  ctSla: 'Acuerdo de nivel de servicio (SLA)',
  ctAnnex: 'Anexo: servicios cloud y VPS',
  indefinite: 'Indefinido',
  valid: 'Vigente',
  expiredRenew: 'Vencido · renovar',
  colDocument: 'Documento',
  colCode: 'Código',
  colSigned: 'Firmado',
  colValidUntil: 'Vigencia hasta',
  downloadPdf: 'Descargar PDF de {{code}}',
  evEscalated: 'Ticket TK-26410 escalado a prioridad alta',
  evReminder: 'Recordatorio automático de pago enviado (7 días antes)',
  evDns: 'DNS: nuevo registro CNAME reservas.andestravel.pe',
  evInvoice: 'Factura emitida y aceptada por SUNAT',
  evPayment: 'Pago recibido por PayPal (comisión trasladada como línea aparte)',
  evVps: 'Ampliación de VPS a Cloud VPS 20',
  evAnnex: 'Firma de anexo de soporte para el motor de reservas',
  system: 'Sistema',
}, true, true);
i18n.addResourceBundle('en', NS, {
  crumbCustomers: 'Customers',
  crumbCustomer: 'Customer',
  notFound: 'Customer not found',
  notFoundById: 'There is no customer with the identifier “{{id}}”. Search for it in the customer list.',
  noSample: 'No sample data',
  noDomains: 'No domains',
  noDomainsText: 'This customer has no domains registered with us.',
  weCannotFind: 'We could not find this customer',
  notFoundByCode: 'There is no customer with the code {{code}}.',
  backToCustomers: 'Back to customers',
  tabSummary: 'Summary',
  tabMap: 'Service map',
  tabServices: 'Services',
  tabDomains: 'Domains',
  tabInvoices: 'Invoices',
  tabTickets: 'Tickets',
  tabContracts: 'Contracts',
  tabActivity: 'Activity',
  headerAria: 'Customer header',
  exec: 'Account manager: {{name}}',
  since: 'Customer since {{date}}',
  balance: 'Outstanding balance',
  openTicket: 'Open ticket',
  recordPayment: 'Record payment',
  sections: 'Record sections',
  contactTax: 'Contact and tax details',
  contact: 'Contact',
  email: 'Email',
  phone: 'Phone',
  document: 'Document',
  country: 'Country',
  currency: 'Currency',
  pen: 'Soles (S/)',
  usd: 'US dollars (US$)',
  voucher: 'Receipt type',
  boleta: 'Sales receipt',
  factura: 'Invoice',
  upcoming: 'Upcoming due dates',
  noActiveServices: 'No active services',
  support: 'Support',
  noOpenTickets: 'No open tickets.',
  noComponents: 'No components',
  noComponentsText: 'This customer has no contracted services yet.',
  clientViewOn: 'Customer view on',
  internalViewOn: 'Internal view on',
  clientViewOnText: 'Providers, nodes and costs are hidden.',
  internalViewOnText: 'Providers and internal costs are shown.',
  stOk: 'Operational',
  stWarn: 'Attention',
  stDown: 'Incident',
  project: 'Project',
  clientView: 'Customer view',
  components_one: '{{count}} component',
  components_other: '{{count}} components',
  clientViewLabel: 'Customer view:',
  clientViewHint: 'providers, nodes and internal costs are hidden.',
  clickHint: 'Click a component to highlight it.',
  scrollHint: 'Scroll horizontally to see the full diagram.',
  needsAttention: 'Needs attention',
  arrowsHint: 'Arrows show dependency (from provider to consumer).',
  provider: 'Provider',
  rate: 'Rate',
  internalCost: 'Internal cost',
  suspendTitle: 'Suspend service',
  reactivateTitle: 'Reactivate service',
  willSuspend: 'This will suspend',
  willReactivate: 'This will reactivate',
  onNode: 'on',
  willNotify: 'The customer will be notified.',
  suspend: 'Suspend',
  reactivate: 'Reactivate',
  suspended: 'Service suspended',
  reactivated: 'Service reactivated',
  noServices: 'No services',
  noServicesText: 'Add a service from an approved quote.',
  colService: 'Service',
  colPlan: 'Plan',
  colProviderNode: 'Provider / node',
  colCycle: 'Cycle',
  colPrice: 'Price',
  colDue: 'Due',
  colStatus: 'Status',
  colActions: 'Actions',
  noInvoices: 'No invoices',
  colVoucher: 'Document',
  colType: 'Type',
  colIssue: 'Issued',
  colCur: 'Cur.',
  colTotal: 'Total',
  colBalance: 'Balance',
  noTickets: 'No tickets',
  noTicketsText: 'The customer has not reported any incidents.',
  colTicket: 'Ticket',
  colPriority: 'Priority',
  colSla: 'Resolution SLA',
  colAgent: 'Agent',
  colChannel: 'Channel',
  opened: 'opened {{date}}',
  unassigned: 'Unassigned',
  ctMaster: 'IT services master agreement',
  ctSla: 'Service level agreement (SLA)',
  ctAnnex: 'Annex: cloud and VPS services',
  indefinite: 'Open-ended',
  valid: 'In force',
  expiredRenew: 'Expired · renew',
  colDocument: 'Document',
  colCode: 'Code',
  colSigned: 'Signed',
  colValidUntil: 'Valid until',
  downloadPdf: 'Download PDF of {{code}}',
  evEscalated: 'Ticket TK-26410 escalated to high priority',
  evReminder: 'Automatic payment reminder sent (7 days before)',
  evDns: 'DNS: new CNAME record reservas.andestravel.pe',
  evInvoice: 'Invoice issued and accepted by SUNAT',
  evPayment: 'Payment received via PayPal (fee passed on as a separate line)',
  evVps: 'VPS upgraded to Cloud VPS 20',
  evAnnex: 'Support annex for the booking engine signed',
  system: 'System',
}, true, true);

type TabId = 'resumen' | 'mapa' | 'servicios' | 'dominios' | 'facturas' | 'tickets' | 'contratos' | 'actividad';

const tkKind = (s: string) => (s === 'Resuelto' ? 'ok' : s === 'Nuevo' ? 'info' : s === 'Esperando cliente' ? '' : 'warn');

export default function ClienteView({ param }: ViewProps) {
  const { t } = useTranslation(NS);
  if (LIVE && isUuid(param)) return <CustomerFicha key={param} id={param} mockTab={(tab) => <MockTab tab={tab} />} />;
  if (LIVE) {
    // Con backend, un id que no es UUID (enlaces CL-… de vistas aún de ejemplo) no debe mezclar datos ficticios con reales.
    return (
      <>
        <PageHead crumbs={[[t('crumbCustomers'), 'clientes'], [t('crumbCustomer')]]} title={t('notFound')} />
        <EmptyState title={t('notFound')} text={t('notFoundById', { id: param ?? '' })} />
      </>
    );
  }
  return <ClienteDemoView param={param} />;
}

/**
 * TODO(modulo): pestañas de módulos que aún no existen (servicios SRV, dominios DOM,
 * facturas BIL, tickets HLP, contratos CON y mapa SMP). Se pintan con un cliente
 * de ejemplo hasta que esos módulos expongan su API por customer_id.
 */
function MockTab({ tab }: { tab: MockTabId }) {
  const { t } = useTranslation(NS);
  const m = useMoney();
  const c = clients[0];
  if (!c) return <EmptyState title={t('noSample')} />;
  if (tab === 'mapa') return <Mapa c={c} money={m.money} />;
  if (tab === 'servicios') return <Servicios c={c} />;
  if (tab === 'dominios') return <div className="card">{c.domains.length ? <DomTable list={c.domains} compact /> : <EmptyState title={t('noDomains')} />}</div>;
  if (tab === 'facturas') return <Facturas c={c} />;
  if (tab === 'tickets') return <Tickets c={c} />;
  return <Contratos c={c} />;
}

function ClienteDemoView({ param }: Pick<ViewProps, 'param'>) {
  const { t } = useTranslation(NS);
  const cid = param || 'CL-1001';
  const c = CBY[cid];
  if (!c) {
    return (
      <>
        <PageHead crumbs={[[t('crumbCustomers'), 'clientes'], [t('crumbCustomer')]]} title={t('notFound')} />
        <section className="card">
          <EmptyState
            title={t('weCannotFind')}
            text={t('notFoundByCode', { code: cid })}
            action={
              <a className="btn primary" href="#clientes">
                {t('backToCustomers')}
              </a>
            }
          />
        </section>
      </>
    );
  }
  return <Ficha key={c.id} c={c} />;
}

function Ficha({ c }: { c: Client }) {
  const { t } = useTranslation(NS);
  const act = useActions();
  const m = useMoney();
  const [tab, setTab] = useState<TabId>('resumen');

  const open = c.invoices.filter((v) => v.status === 'Pendiente' || v.status === 'Vencida');
  const bal = sumBy(open, (v) => [saldo(v), v.cur]);
  const openTk = c.tickets.filter((tk) => tk.status !== 'Resuelto');

  const tabs: { id: TabId; label: string; count?: number }[] = [
    { id: 'resumen', label: t('tabSummary') },
    { id: 'mapa', label: t('tabMap') },
    { id: 'servicios', label: t('tabServices'), count: c.services.length },
    { id: 'dominios', label: t('tabDomains'), count: c.domains.length },
    { id: 'facturas', label: t('tabInvoices'), count: c.invoices.length },
    { id: 'tickets', label: t('tabTickets'), count: openTk.length },
    { id: 'contratos', label: t('tabContracts') },
    { id: 'actividad', label: t('tabActivity') },
  ];

  let body: JSX.Element;
  if (tab === 'resumen') body = <Resumen c={c} />;
  else if (tab === 'mapa') body = <Mapa c={c} money={m.money} />;
  else if (tab === 'servicios') body = <Servicios c={c} />;
  else if (tab === 'dominios')
    body = <div className="card">{c.domains.length ? <DomTable list={c.domains} compact /> : <EmptyState title={t('noDomains')} text={t('noDomainsText')} />}</div>;
  else if (tab === 'facturas') body = <Facturas c={c} />;
  else if (tab === 'tickets') body = <Tickets c={c} />;
  else if (tab === 'contratos') body = <Contratos c={c} />;
  else body = <Actividad />;

  return (
    <>
      <Crumbs items={[[t('crumbCustomers'), 'clientes'], [c.name]]} />
      <section className="card c360" aria-label={t('headerAria')} style={{ marginBottom: 14 }}>
        <div>
          <div style={{ display: 'flex', gap: 8, flexWrap: 'wrap', alignItems: 'center', marginBottom: 6 }}>
            <StatusChip status={c.status} />
            <BrandTag brand={c.brand} />
            <span className="mono" style={{ color: 'var(--muted)', fontSize: 12 }}>
              {c.id}
            </span>
          </div>
          <h1 tabIndex={-1} id="ph1">
            {c.name}
          </h1>
          <div className="meta">
            <span>
              <Icon name="file" size="sm" />
              {c.doc}
            </span>
            <span>
              <Icon name="globe" size="sm" />
              {c.country}
            </span>
            <span>
              <Icon name="user" size="sm" />
              {t('exec', { name: c.exec })}
            </span>
            <span>
              <Icon name="cal" size="sm" />
              {t('since', { date: fD(c.since) })}
            </span>
          </div>
        </div>
        <div style={{ display: 'grid', gap: 12, justifyItems: 'end' }}>
          <div className="money">
            <div>
              <small>{t('balance')}</small>
              <b style={{ color: open.some((v) => v.status === 'Vencida') ? 'var(--danger-text)' : 'var(--text)' }}>
                <DualMoney r={bal} />
              </b>
            </div>
            <div>
              <small>MRR</small>
              <b>{m.money(c.mrr, c.cur)}</b>
            </div>
          </div>
          <div style={{ display: 'flex', gap: 8, flexWrap: 'wrap' }}>
            <button type="button" className="btn" onClick={() => act.newTicket(c.id)}>
              <Icon name="msg" size="sm" />
              {t('openTicket')}
            </button>
            <button type="button" className="btn primary" onClick={() => act.payDialog(c.id)}>
              <Icon name="card" size="sm" />
              {t('recordPayment')}
            </button>
          </div>
        </div>
      </section>
      <Tabs tabs={tabs} value={tab} onChange={setTab} label={t('sections')} style={{ marginBottom: 14 }} />
      <div role="tabpanel">{body}</div>
    </>
  );
}

/* ---------- Resumen ---------- */
function Resumen({ c }: { c: Client }) {
  const { t } = useTranslation(NS);
  const act = useActions();
  const m = useMoney();
  const nx = c.services
    .filter((s) => s.st === 'Activo')
    .sort((a, b) => a.due.getTime() - b.due.getTime())
    .slice(0, 5);
  const openTk = c.tickets.filter((tk) => tk.status !== 'Resuelto');
  return (
    <div className="grid g-3">
      <section className="card">
        <div className="card-h">
          <h2 className="sec">{t('contactTax')}</h2>
        </div>
        <div className="card-b">
          <Kv
            items={[
              [t('contact'), c.contact],
              [t('email'), <span className="mono">{c.email}</span>],
              [t('phone'), <span className="mono">{c.phone}</span>],
              [t('document'), c.doc],
              [t('country'), c.country],
              [t('currency'), c.cur === 'PEN' ? t('pen') : t('usd')],
              [t('voucher'), c.person ? t('boleta') : t('factura')],
            ]}
          />
        </div>
      </section>
      <section className="card">
        <div className="card-h">
          <h2 className="sec">{t('upcoming')}</h2>
        </div>
        {nx.length ? (
          <ul className="rows">
            {nx.map((s) => (
              <li key={s.id}>
                <Icon name={s.ic} />
                <div className="grow">
                  <b>{s.t}</b>
                  <small>
                    {s.plan} · {m.money(s.price, s.cur)}
                  </small>
                </div>
                <DayChip n={diffD(s.due, TODAY)} />
              </li>
            ))}
          </ul>
        ) : (
          <EmptyState title={t('noActiveServices')} />
        )}
      </section>
      <section className="card">
        <div className="card-h">
          <h2 className="sec">{t('support')}</h2>
          <button type="button" className="btn sm" onClick={() => act.newTicket(c.id)}>
            <Icon name="plus" size="sm" />
            {t('openTicket')}
          </button>
        </div>
        {openTk.length ? (
          <ul className="rows">
            {openTk.map((tk) => (
              <li key={tk.id}>
                <SevIcon sev={tk.prio} />
                <div className="grow">
                  <b>{tk.sub}</b>
                  <small className="mono">{tk.id}</small> <small>· {tk.status}</small>
                </div>
              </li>
            ))}
          </ul>
        ) : (
          <div className="card-b">
            <Note icon="check">{t('noOpenTickets')}</Note>
          </div>
        )}
      </section>
    </div>
  );
}

/* ---------- Mapa de servicios ---------- */
function Mapa({ c, money }: { c: Client; money: (v: number, cur: 'PEN' | 'USD') => string }) {
  const { toast } = useApp();
  const { t } = useTranslation(NS);
  const ps = useMemo(() => projectsOf(c, money), [c, money]);
  const [proj, setProj] = useState(0);
  const [sel, setSel] = useState<string | null>(null);
  const [cv, setCv] = useViewState('cli.clientView', false);

  useEffect(() => {
    if (!sel) return;
    document.getElementById('comp-' + sel)?.scrollIntoView({ block: 'nearest' });
  }, [sel]);

  if (!ps.length) return <EmptyState title={t('noComponents')} text={t('noComponentsText')} />;
  const pi = Math.min(proj, ps.length - 1);
  const p = ps[pi];
  const toggleCv = (v: boolean) => {
    setCv(v);
    toast(v ? t('clientViewOn') : t('internalViewOn'), v ? t('clientViewOnText') : t('internalViewOnText'), 'info');
  };
  const stTxt = (s: string) => (s === 'ok' ? t('stOk') : s === 'warn' ? t('stWarn') : t('stDown'));
  const stKind = (s: string) => (s === 'ok' ? 'ok' : s === 'warn' ? 'warn' : 'danger');
  return (
    <div className="card">
      <div className="toolbar" style={{ justifyContent: 'space-between' }}>
        <div style={{ display: 'flex', gap: 8, flexWrap: 'wrap', alignItems: 'center' }}>
          <span style={{ fontSize: 12.5, color: 'var(--muted)', fontWeight: 600 }}>{t('project')}</span>
          <Seg
            label={t('project')}
            value={String(pi)}
            onChange={(k) => {
              setProj(+k);
              setSel(null);
            }}
            options={ps.map((x, k): [string, string] => [String(k), x.n])}
          />
        </div>
        <Switch checked={cv} onChange={toggleCv}>
          {t('clientView')}
        </Switch>
      </div>
      <div className="card-b" style={{ paddingTop: 14, display: 'grid', gap: 14 }}>
        <p style={{ margin: 0, color: 'var(--muted)', fontSize: 13 }}>
          {p.d} · {t('components', { count: p.nodes.length })} ·{' '}
          {cv ? (
            <>
              <b style={{ color: 'var(--text)' }}>{t('clientViewLabel')}</b> {t('clientViewHint')}
            </>
          ) : (
            t('clickHint')
          )}
        </p>
        <div className="mapwrap">
          <MapSvg p={p} sel={sel} clientView={cv} onSel={(k) => setSel((s) => (s === k ? null : k))} />
        </div>
        <p className="maphint" style={{ margin: '-6px 0 0', fontSize: 12, color: 'var(--muted)' }}>
          {t('scrollHint')}
        </p>
        <div className="legend">
          <span>
            <i style={{ background: 'var(--ok)', borderRadius: '50%' }} />
            {t('stOk')}
          </span>
          <span>
            <i style={{ background: 'var(--warn)', borderRadius: '50%' }} />
            {t('needsAttention')}
          </span>
          <span>
            <i style={{ background: 'var(--danger)', borderRadius: '50%' }} />
            {t('stDown')}
          </span>
          <span>{t('arrowsHint')}</span>
        </div>
        <div className="grid g-4">
          {p.nodes.map((n) => (
            <article key={n.k} className={`comp${sel === n.k ? ' sel' : ''}`} id={`comp-${n.k}`}>
              <div className="comp-h">
                <span className="ico">
                  <Icon name={n.ic} size="sm" />
                </span>
                <b>{nodeTitle(n, cv)}</b>
                <Chip kind={stKind(n.st)}>{stTxt(n.st)}</Chip>
              </div>
              <dl>
                {cv ? null : (
                  <>
                    <dt>{t('provider')}</dt>
                    <dd>{n.prov}</dd>
                  </>
                )}
                {n.info.map(([a, b]) => (
                  <Fragment key={a}>
                    <dt>{a}</dt>
                    <dd>{b}</dd>
                  </Fragment>
                ))}
                <dt>{t('rate')}</dt>
                <dd>{n.price}</dd>
                {cv ? null : (
                  <>
                    <dt>{t('internalCost')}</dt>
                    <dd>{n.cost}</dd>
                  </>
                )}
              </dl>
            </article>
          ))}
        </div>
      </div>
    </div>
  );
}

/* ---------- Servicios ---------- */
function Servicios({ c }: { c: Client }) {
  const { dialogs, toast, refresh } = useApp();
  const { t } = useTranslation(NS);
  const m = useMoney();
  const toggle = (s: Service) => {
    const to = s.st === 'Activo' ? 'Suspendido' : 'Activo';
    const susp = to === 'Suspendido';
    dialogs.confirm({
      title: susp ? t('suspendTitle') : t('reactivateTitle'),
      body: (
        <p style={{ margin: 0 }}>
          {susp ? t('willSuspend') : t('willReactivate')}{' '}
          <b>
            {s.t} — {s.plan}
          </b>
          {s.node ? (
            <>
              {' '}
              {t('onNode')} <span className="mono">{s.node}</span>
            </>
          ) : null}
          . {t('willNotify')}
        </p>
      ),
      okLabel: susp ? t('suspend') : t('reactivate'),
      danger: susp,
      onOk: () => {
        s.st = to;
        toast(susp ? t('suspended') : t('reactivated'), `${s.t} · ${c.name}`, susp ? 'warn' : 'ok');
        refresh();
      },
    });
  };
  if (!c.services.length)
    return (
      <div className="card">
        <EmptyState title={t('noServices')} text={t('noServicesText')} />
      </div>
    );
  return (
    <div className="card">
      <div className="tw">
        <table className="t">
          <thead>
            <tr>
              <th>{t('colService')}</th>
              <th>{t('colPlan')}</th>
              <th>{t('colProviderNode')}</th>
              <th>{t('colCycle')}</th>
              <th className="r">{t('colPrice')}</th>
              <th>{t('colDue')}</th>
              <th>{t('colStatus')}</th>
              <th className="r">{t('colActions')}</th>
            </tr>
          </thead>
          <tbody>
            {c.services.map((s) => (
              <tr key={s.id}>
                <td className="strong nw">
                  <Icon name={s.ic} size="sm" /> {s.t}
                </td>
                <td>{s.plan}</td>
                <td>
                  {s.prov}
                  {s.node ? (
                    <>
                      {' '}
                      · <span className="mono">{s.node}</span>
                    </>
                  ) : null}
                </td>
                <td>{s.cy}</td>
                <td className="r">{m.money(s.price, s.cur)}</td>
                <td className="num nw">
                  {fD(s.due)} <DayChip n={diffD(s.due, TODAY)} />
                </td>
                <td>
                  <StatusChip status={s.st} />
                </td>
                <td className="r">
                  {s.st === 'Activo' ? (
                    <button type="button" className="btn sm" onClick={() => toggle(s)}>
                      <Icon name="pause" size="sm" />
                      {t('suspend')}
                    </button>
                  ) : s.st === 'Suspendido' ? (
                    <button type="button" className="btn sm success" onClick={() => toggle(s)}>
                      {t('reactivate')}
                    </button>
                  ) : null}
                </td>
              </tr>
            ))}
          </tbody>
        </table>
      </div>
    </div>
  );
}

/* ---------- Facturas ---------- */
function Facturas({ c }: { c: Client }) {
  const { href } = useApp();
  const act = useActions();
  const m = useMoney();
  const { t } = useTranslation(NS);
  if (!c.invoices.length)
    return (
      <div className="card">
        <EmptyState title={t('noInvoices')} />
      </div>
    );
  const list = c.invoices.slice().sort((a, b) => b.issue.getTime() - a.issue.getTime());
  return (
    <div className="card">
      <div className="tw">
        <table className="t">
          <thead>
            <tr>
              <th>{t('colVoucher')}</th>
              <th>{t('colType')}</th>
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
            {list.map((v) => (
              <tr key={v.id}>
                <td>
                  <a
                    className="rowlink mono"
                    href={href('facturas', v.id)}
                    onClick={(e) => {
                      e.preventDefault();
                      act.openInvoice(v.id);
                    }}
                  >
                    {v.num}
                  </a>
                  {v.ref ? <div className="sub">ref. {v.ref}</div> : null}
                </td>
                <td className="nw">{v.type}</td>
                <td className="num nw">{fD(v.issue)}</td>
                <td className="num nw">{fD(v.due)}</td>
                <td>{v.cur === 'PEN' ? 'S/' : 'US$'}</td>
                <td className="r">{m.money(v.total, v.cur)}</td>
                <td className={`r ${saldo(v) ? 'strong' : ''}`}>{saldo(v) && v.type !== 'Nota de crédito' ? m.money(saldo(v), v.cur) : '—'}</td>
                <td>
                  <StatusChip status={v.status} />
                </td>
                <td>
                  <SunatChip s={v.sunat} />
                </td>
              </tr>
            ))}
          </tbody>
        </table>
      </div>
    </div>
  );
}

/* ---------- Tickets ---------- */
function Tickets({ c }: { c: Client }) {
  const { href } = useApp();
  const act = useActions();
  const { t } = useTranslation(NS);
  if (!c.tickets.length)
    return (
      <div className="card">
        <EmptyState
          title={t('noTickets')}
          text={t('noTicketsText')}
          action={
            <button type="button" className="btn sm" onClick={() => act.newTicket(c.id)}>
              {t('openTicket')}
            </button>
          }
        />
      </div>
    );
  return (
    <div className="card">
      <div className="tw">
        <table className="t">
          <thead>
            <tr>
              <th>{t('colTicket')}</th>
              <th>{t('colPriority')}</th>
              <th>{t('colStatus')}</th>
              <th>{t('colSla')}</th>
              <th>{t('colAgent')}</th>
              <th>{t('colChannel')}</th>
            </tr>
          </thead>
          <tbody>
            {c.tickets.map((tk: Ticket) => (
              <tr key={tk.id}>
                <td style={{ minWidth: 220 }}>
                  <a className="rowlink" href={href('tickets', tk.id)}>
                    {tk.sub}
                  </a>
                  <div className="sub">
                    <span className="mono">{tk.id}</span> · {t('opened', { date: `${fDs(tk.created)} ${fT(tk.created)}` })}
                  </div>
                </td>
                <td>
                  <PrioChip p={tk.prio} />
                </td>
                <td>
                  <Chip kind={tkKind(tk.status)}>{tk.status}</Chip>
                </td>
                <td>
                  <SlaBar t={tk} />
                </td>
                <td className="nw">{tk.agent ? tk.agent : <span className="sub">{t('unassigned')}</span>}</td>
                <td>{tk.ch}</td>
              </tr>
            ))}
          </tbody>
        </table>
      </div>
    </div>
  );
}

/* ---------- Contratos ---------- */
function Contratos({ c }: { c: Client }) {
  const act = useActions();
  const { t } = useTranslation(NS);
  const ks: [string, string, Date, string, 'valid' | 'expiredRenew'][] = [
    [t('ctMaster'), 'CT-2021-118', c.since, t('indefinite'), 'valid'],
    [t('ctSla'), 'SLA-2024-031', new Date(2024, 0, 10), fD(new Date(2026, 11, 31)), 'valid'],
    [t('ctAnnex'), 'AX-2025-077', new Date(2025, 4, 2), fD(new Date(2026, 4, 1)), 'expiredRenew'],
  ];
  return (
    <div className="card">
      <div className="tw">
        <table className="t">
          <thead>
            <tr>
              <th>{t('colDocument')}</th>
              <th>{t('colCode')}</th>
              <th>{t('colSigned')}</th>
              <th>{t('colValidUntil')}</th>
              <th>{t('colStatus')}</th>
              <th className="r">{t('colActions')}</th>
            </tr>
          </thead>
          <tbody>
            {ks.map((k) => (
              <tr key={k[1]}>
                <td className="strong">
                  <Icon name="contract" size="sm" /> {k[0]}
                </td>
                <td className="mono">{k[1]}</td>
                <td className="num">{fD(k[2])}</td>
                <td className="num">{k[3]}</td>
                <td>
                  <Chip kind={k[4] === 'valid' ? 'ok' : 'warn'}>{t(k[4])}</Chip>
                </td>
                <td className="r">
                  <button type="button" className="btn sm" onClick={() => act.fakeDownload(k[1])} aria-label={t('downloadPdf', { code: k[1] })}>
                    <Icon name="download" size="sm" />
                    PDF
                  </button>
                </td>
              </tr>
            ))}
          </tbody>
        </table>
      </div>
    </div>
  );
}

/* ---------- Actividad ---------- */
const EVENTS: [Date, string, string, string][] = [
  [NOW, 'msg', 'evEscalated', 'Diego Rojas'],
  [new Date(2026, 9, 7, 16, 20), 'send', 'evReminder', 'system'],
  [new Date(2026, 9, 5, 11, 5), 'globe', 'evDns', 'Ana Salazar'],
  [new Date(2026, 8, 20, 9, 0), 'file', 'evInvoice', 'system'],
  [new Date(2026, 8, 9, 18, 42), 'card', 'evPayment', 'system'],
  [new Date(2026, 7, 28, 10, 15), 'cpu', 'evVps', 'Jorge Quispe'],
  [new Date(2026, 7, 2, 15, 30), 'contract', 'evAnnex', 'Lucía Paredes'],
];
function Actividad() {
  const { t } = useTranslation(NS);
  return (
    <div className="card">
      <div className="card-b" style={{ paddingTop: 16 }}>
        <ol className="tl">
          {EVENTS.map((e, i) => (
            <li key={i}>
              <span className="nd now" />
              <div className="w">
                <b>{t(e[2])}</b>
                <span>
                  {fD(e[0])} {fT(e[0])}
                </span>
              </div>
              <small>{e[3] === 'system' ? t('system') : e[3]}</small>
            </li>
          ))}
        </ol>
      </div>
    </div>
  );
}
