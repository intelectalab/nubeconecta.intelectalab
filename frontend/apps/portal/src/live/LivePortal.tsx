/**
 * Portal del cliente contra la API real (franja MVP; con VITE_DEMO=1 se usa el
 * mock de App.tsx). Solo datos del cliente de la sesión (el backend lo toma del
 * contacto enlazado; lo ajeno responde 404):
 *  - P-PRT-02 Resumen (/portal/summary)
 *  - P-PRT-03/04 Servicios y detalle (/portal/services)
 *  - P-PRT-07/08 Comprobantes, detalle con pagos y envío de voucher (/portal/invoices)
 *  - P-PRT-09 Pagos y vouchers (/portal/payments)
 *  - P-PRT-14 Datos de facturación (/portal/account)
 * Pago con tarjeta (D-18, Mercado Pago Checkout Pro) cuando el comprobante lo
 * ofrece (`card_payment.available`); PayPal en línea no está disponible todavía.
 * La presentación usa las piezas compartidas de components/ui (mismo diseño que
 * el portal de muestra y el admin); el armazón lo pone App via shell/PortalShell.
 */
import { useCallback, useEffect, useRef, useState, type CSSProperties } from 'react';
import { Icon } from '@hub/ui';
import i18n from 'i18next';
import { Trans, useTranslation } from 'react-i18next';
import { StorePage, TransfersCard } from './Store';
import { ServiceOptionsCard } from './ServiceOptions';
import {
  isProblem,
  newIdempotencyKey,
  type CardCheckout,
  type Invoice,
  type Payment,
  type PaymentMethodOption,
  type PortalSummary,
  type Service,
  type PortalCustomerInput,
  type PortalContact,
  type ContactRole,
  type ContactInput,
  type PortalRole,
  type PortalConsentInput,
  type PasswordPolicy,
  type Me,
  type PortalTicket,
  type PortalTicketAttachment,
  type PortalTicketStatus,
  type PortalTicketType,
  type PortalTicketPriority,
  type PortalComplaint,
  type PortalComplaintInput,
  type PortalComplaintStatus,
  type PortalComplaintType,
  type PortalComplaintCurrency,
  type PortalKbArticle,
  type PortalDomain,
  type PortalSession,
  type PortalContract,
  type RestoreRequest,
  type RestoreRequestStatus,
  type RestoreTargetKind,
  type PortalBackupPolicy,
  type PortalStatusItem,
  type PlatformStatus,
  type PortalBackupRun,
  type BackupRunStatus,
} from '@hub/api';
import { hub } from '../auth/client';
import { Alert, Card, CardBody, Chip, DetailHead, Empty, Field, FormGrid, Hello, Kpi, Kpis, Kv, Loading, Note, PageHead, Pager, Seg, Table, type Tone } from '../components/ui';
import { RichOut } from '../components/richOut';

export type LiveRoute = 'resumen' | 'servicios' | 'servicio-detalle' | 'contratar' | 'facturas' | 'pagar' | 'perfil' | 'usuarios' | 'seguridad' | 'soporte' | 'ayuda' | 'ticket-detalle' | 'dominios' | 'contratos' | 'respaldos' | 'estado' | 'sesiones';
export const LIVE_ROUTES: LiveRoute[] = ['resumen', 'servicios', 'servicio-detalle', 'contratar', 'facturas', 'pagar', 'perfil', 'usuarios', 'seguridad', 'soporte', 'ayuda', 'ticket-detalle', 'dominios', 'contratos', 'respaldos', 'estado', 'sesiones'];

const MONEY: Record<string, Intl.NumberFormat> = {
  PEN: new Intl.NumberFormat('es-PE', { style: 'currency', currency: 'PEN' }),
  USD: new Intl.NumberFormat('es-PE', { style: 'currency', currency: 'USD' }),
};
const money = (minor: number, cur: string) => (MONEY[cur] ?? MONEY.PEN).format(minor / 100);
/** Traducción fuera de componentes (los componentes se suscriben con useTranslation y re-renderizan al cambiar de idioma). */
const tr = (key: string, fallback?: string | null, opts?: Record<string, unknown>): string => i18n.t(key, { defaultValue: fallback ?? key, ...opts }) as string;
/** Etiqueta traducida de un enum (live.<group>.<key>); si no existe, el valor crudo. */
const lbl = (group: string, key: string | null | undefined): string => (key ? tr(`live.${group}.${key}`, key) : '—');
const paymentLabel = (p: { status: string; voided: boolean }): string => (p.voided ? tr('live.paymentStatus.voided') : lbl('paymentStatus', p.status));
const cycleLabel = (cycle: string | null | undefined) => (cycle ? lbl('cycle', cycle) : '—');
/** Fechas YYYY-MM-DD sin desplazamiento de zona. */
const fDate = (iso: string | null | undefined) => {
  if (!iso) return '—';
  const [y, m, d] = iso.slice(0, 10).split('-');
  return `${d}/${m}/${y}`;
};
/**
 * Fecha de un TIMESTAMP de evento (created_at, received_at…) en la zona local del cliente.
 * fDate corta el día del ISO en UTC, lo que para una hora de la tarde en Lima mostraría el día
 * siguiente; aquí se formatea con new Date. Si llega una fecha pura (YYYY-MM-DD, sin hora) se corta
 * igual que fDate para no desfasarla. Usar solo en timestamps, no en fechas puras/deadlines.
 */
const fDay = (iso: string | null | undefined) => {
  if (!iso) return '—';
  if (!iso.includes('T')) return fDate(iso);
  const dt = new Date(iso);
  if (Number.isNaN(dt.getTime())) return fDate(iso);
  const z = (n: number) => String(n).padStart(2, '0');
  return `${z(dt.getDate())}/${z(dt.getMonth() + 1)}/${dt.getFullYear()}`;
};
const todayIso = () => {
  const d = new Date();
  return `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, '0')}-${String(d.getDate()).padStart(2, '0')}`;
};
/** "Ahora" en hora local con formato datetime-local (YYYY-MM-DDTHH:mm); no usar toISOString (es UTC). */
const nowLocalIso = () => {
  const d = new Date();
  const z = (n: number) => String(n).padStart(2, '0');
  return `${d.getFullYear()}-${z(d.getMonth() + 1)}-${z(d.getDate())}T${z(d.getHours())}:${z(d.getMinutes())}`;
};
function parseMinor(text: string): number | null {
  const m = /^(\d{1,12})(?:[.,](\d{0,2}))?$/.exec(text.trim());
  return m ? Number(m[1]) * 100 + Number((m[2] ?? '').padEnd(2, '0')) : null;
}
const minorToInput = (minor: number) => `${Math.trunc(minor / 100)}.${String(minor % 100).padStart(2, '0')}`;

function errorText(e: unknown): string {
  if (isProblem(e)) return e.status === 403 ? tr('live.common.noPermission') : e.userMessage;
  return tr('live.common.unexpected');
}

function useLoad<T>(fn: () => Promise<T>, deps: unknown[]) {
  const [data, setData] = useState<T | null>(null);
  const [error, setError] = useState<unknown>(null);
  const [loading, setLoading] = useState(true);
  const [tick, setTick] = useState(0);
  useEffect(() => {
    let alive = true;
    setLoading(true);
    setError(null);
    fn()
      .then((d) => alive && setData(d))
      .catch((e) => alive && setError(e))
      .finally(() => alive && setLoading(false));
    return () => {
      alive = false;
    };
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [...deps, tick]);
  return { data, error, loading, reload: useCallback(() => setTick((t) => t + 1), []) };
}

const INV_CHIP: Record<string, Tone> = { issued: 'warn', partially_paid: 'warn', paid: 'ok', overdue: 'danger', void: '' };
const PAY_CHIP = (p: Pick<Payment, 'status' | 'voided'>): Tone => (p.voided ? '' : p.status === 'validated' ? 'ok' : p.status === 'reported' ? 'warn' : p.status === 'rejected' ? 'danger' : 'info');
const SRV_CHIP: Record<string, Tone> = { active: 'ok', pending: 'info', suspended: 'danger', terminated: '', cancelled: '', handed_over: '' };
const SRV_ICON: Record<string, string> = { active: 'server', pending: 'clock', suspended: 'tri', terminated: 'archive', cancelled: 'archive', handed_over: 'archive' };

const InvChip = ({ i }: { i: Pick<Invoice, 'status'> }) => <Chip tone={INV_CHIP[i.status] ?? ''}>{lbl('invoiceStatus', i.status)}</Chip>;
const SrvChip = ({ s }: { s: Pick<Service, 'status'> }) => <Chip tone={SRV_CHIP[s.status] ?? ''}>{lbl('serviceStatus', s.status)}</Chip>;

function Failed({ error, onRetry }: { error: unknown; onRetry: () => void }) {
  const { t } = useTranslation();
  return (
    <Alert
      tone="warn"
      role="alert"
      title={t('live.common.loadFailed')}
      text={errorText(error)}
      action={
        <button type="button" className="btn sm" onClick={onRetry}>
          {t('live.common.retry')}
        </button>
      }
    />
  );
}

const EXT_BY_MIME: Record<string, string> = { 'application/pdf': '.pdf', 'image/png': '.png', 'image/jpeg': '.jpg', 'image/webp': '.webp' };
function download(blob: Blob, name: string) {
  const url = URL.createObjectURL(blob);
  const a = document.createElement('a');
  a.href = url;
  // Si el nombre no trae extensión (p. ej. "constancia-abcd1234"), derivarla del tipo del archivo
  // para que abra al doble clic.
  a.download = /\.[a-z0-9]{2,4}$/i.test(name) ? name : name + (EXT_BY_MIME[blob.type] ?? '');
  a.click();
  setTimeout(() => URL.revokeObjectURL(url), 1000);
}

export function LivePortal({ route, go, can, userName }: { route: LiveRoute; go: (r: LiveRoute) => void; can: (perm: string) => boolean; userName: string }) {
  const [serviceId, setServiceId] = useState<string | null>(null);
  const [invoiceId, setInvoiceId] = useState<string | null>(null);
  const [ticketId, setTicketId] = useState<string | null>(null);
  const [cardReturn, setCardReturn] = useState(readCardReturn);
  // Al cambiar de ruta desde el menú se cierra la ficha abierta; openX marca que el cambio de ruta viene de abrir una ficha.
  const opening = useRef(false);
  useEffect(() => {
    if (opening.current) {
      opening.current = false;
      return;
    }
    setInvoiceId(null);
    setServiceId(null);
    setTicketId(null);
  }, [route]);
  const openService = (id: string) => {
    opening.current = route !== 'servicio-detalle';
    setServiceId(id);
    go('servicio-detalle');
  };
  const openInvoice = (id: string) => {
    opening.current = route !== 'facturas';
    setInvoiceId(id);
    go('facturas');
  };
  const openTicket = (id: string) => {
    opening.current = route !== 'ticket-detalle';
    setTicketId(id);
    go('ticket-detalle');
  };

  if (cardReturn) {
    const close = (invoice: string | null) => {
      window.history.replaceState(null, '', window.location.pathname);
      setCardReturn(null);
      if (invoice) openInvoice(invoice);
    };
    return <CardReturnPage checkoutId={cardReturn.checkout} paymentId={cardReturn.paymentId} close={close} />;
  }
  if (route === 'resumen') return <SummaryPage openInvoice={openInvoice} go={go} userName={userName} />;
  if (route === 'servicios') return <ServicesPage openService={openService} />;
  if (route === 'servicio-detalle') return serviceId ? <ServicePage id={serviceId} back={() => go('servicios')} can={can} openInvoice={openInvoice} /> : <ServicesPage openService={openService} />;
  if (route === 'contratar') return <StorePage canTransfer={can('portal.domain_operation.create')} go={go} />;
  if (route === 'soporte') return <SupportPage openTicket={openTicket} />;
  if (route === 'ayuda') return <HelpPage go={go} />;
  if (route === 'ticket-detalle') return ticketId ? <SupportTicketPage id={ticketId} back={() => go('soporte')} /> : <SupportPage openTicket={openTicket} />;
  if (route === 'perfil') return <ProfilePage />;
  if (route === 'usuarios') return <ContactsPage canGrant={can('portal.user.create')} canRevoke={can('portal.user.delete')} />;
  if (route === 'seguridad') return <SecurityPage />;
  if (route === 'pagar') return <PaymentsPage go={go} />;
  if (route === 'dominios') return <DomainsPage canOperate={can('portal.domain_operation.create')} />;
  if (route === 'contratos') return <ContractsPage canSign={can('portal.contract.update')} />;
  if (route === 'estado') return <StatusPage />;
  if (route === 'sesiones') return <SessionsPage />;
  if (route === 'respaldos') return <RestoresPage canCreate={can('portal.restore_request.create')} />;
  return invoiceId ? <InvoicePage id={invoiceId} back={() => setInvoiceId(null)} canPay={can('portal.payment.create')} /> : <InvoicesPage openInvoice={setInvoiceId} go={go} canPay={can('portal.payment.create')} />;
}

/* ---------- Centro de ayuda ---------- */
function HelpPage({ go }: { go: (r: LiveRoute) => void }) {
  const { t } = useTranslation();
  const [q, setQ] = useState('');
  const [cursor, setCursor] = useState<string | null>(null);
  const [articleId, setArticleId] = useState<string | null>(null);
  const res = useLoad(() => hub.support.portalKb.list({ q: q.trim() || undefined, size: 25, cursor }), [q, cursor]);
  const rows = res.data?.data ?? [];
  const meta = res.data?.meta;

  if (articleId) return <HelpArticlePage id={articleId} back={() => setArticleId(null)} />;

  return <div style={{ display: 'grid', gap: 20 }}>
    <PageHead
      title={t('live.help.title')}
      lead={t('live.help.lead')}
      actions={<button type="button" className="btn primary" onClick={() => go('soporte')}>{t('live.help.openTicket')}</button>}
    />
    {res.error ? <Failed error={res.error} onRetry={res.reload} /> : null}
    <Card title={t('live.help.articles')} icon="book" sub={res.data ? t('live.help.articleCount', { n: rows.length }) : undefined}>
      <div className="card-b" style={{ paddingBottom: 0 }}>
        <Field label={t('live.help.search')}>
          <input
            className="input"
            type="search"
            value={q}
            placeholder={t('live.help.searchPlaceholder')}
            onChange={(e) => { setQ(e.target.value); setCursor(null); }}
          />
        </Field>
      </div>
      {res.loading && !res.data ? <Loading inCard /> : !rows.length ? (
        <Empty icon="book"><b>{t('live.help.emptyTitle')}</b>{q.trim() ? t('live.help.emptySearch') : t('live.help.emptyNone')}</Empty>
      ) : (
        <div className="card-b">
          <div className="help-grid">
            {rows.map((article) => <button key={article.id} type="button" className="help-card" onClick={() => setArticleId(article.id)}>
              <span className="hc-cat">{article.category?.name ?? t('live.help.general')}</span>
              <span className="hc-title">{article.title}</span>
              <span className="hc-meta">{t('live.help.updated')} {fDay(article.updated_at ?? article.published_at)}</span>
              <span className="hc-go">{t('live.help.read')}</span>
            </button>)}
          </div>
        </div>
      )}
      <Pager loading={res.loading} prev={meta?.prev_cursor} next={meta?.next_cursor} onPrev={() => setCursor(meta?.prev_cursor ?? null)} onNext={() => setCursor(meta?.next_cursor ?? null)} />
    </Card>
  </div>;
}

function HelpArticlePage({ id, back }: { id: string; back: () => void }) {
  const { t } = useTranslation();
  const res = useLoad(() => hub.support.portalKb.get(id), [id]);
  const article: PortalKbArticle | null = res.data;
  return <div style={{ display: 'grid', gap: 20 }}>
    <PageHead
      back={{ label: t('live.help.back'), onClick: back }}
      title={article?.title ?? t('live.help.articleFallback')}
      lead={article?.category?.name ?? undefined}
      actions={<button type="button" className="btn primary" onClick={() => back()}>{t('live.help.viewArticles')}</button>}
    />
    {res.error ? <Failed error={res.error} onRetry={res.reload} /> : null}
    {res.loading && !article ? <Loading /> : null}
    {article ? <Card title={article.title} icon="book"><div className="card-b"><RichOut html={article.body ?? ''} /></div></Card> : null}
  </div>;
}

/* ---------- P-PRT-02 Resumen ---------- */
function SummaryPage({ openInvoice, go, userName }: { openInvoice: (id: string) => void; go: (r: LiveRoute) => void; userName: string }) {
  const { t } = useTranslation();
  const res = useLoad(() => hub.billing.portalSummary(), []);
  const s: PortalSummary | null = res.data;
  const statusRes = useLoad(() => hub.monitoring.portalStatus().catch(() => null), []);
  const platform = statusRes.data;
  const debt = s?.debt ?? [];
  const hasDebt = debt.some((d) => d.balance_minor > 0);
  const overdue = debt.filter((d) => d.overdue_minor > 0);
  const fmtDebt = (key: 'balance_minor' | 'overdue_minor') => debt.filter((d) => d[key] > 0).map((d) => money(d[key], d.currency)).join(' + ');
  return (
    <div style={{ display: 'grid', gap: 20 }}>
      <Hello
        title={t('live.summary.hello', { name: userName.split(' ')[0] })}
        text={t('live.summary.intro')}
        actions={
          <>
            {hasDebt ? (
              <button className="btn primary" onClick={() => go('facturas')}>
                <Icon name="card" /> {t('live.summary.payPending', { amount: fmtDebt('balance_minor') })}
              </button>
            ) : null}
            <button className="btn" onClick={() => go('pagar')}>
              <Icon name="receipt" /> {t('live.summary.paymentsVouchers')}
            </button>
          </>
        }
      />
      {res.error ? <Failed error={res.error} onRetry={res.reload} /> : null}
      {res.loading && !s ? <Loading /> : null}
      {s ? (
        <>
          {platform && platform.status !== 'operational' ? (
            <Alert
              tone={platform.status === 'major_outage' ? 'danger' : 'warn'}
              icon="tri"
              title={platform.status === 'major_outage' ? t('live.summary.outage') : t('live.summary.slow')}
              text={t('live.summary.working')}
              action={
                <button className="btn sm" onClick={() => go('estado')}>
                  {t('live.summary.viewStatus')}
                </button>
              }
            />
          ) : null}
          {overdue.length ? (
            <Alert
              tone="danger"
              icon="receipt"
              title={t('live.summary.overdueTitle', { amount: fmtDebt('overdue_minor') })}
              text={t('live.summary.overdueText')}
              action={
                <button className="btn sm primary" onClick={() => go('facturas')}>
                  {t('live.summary.payNow')}
                </button>
              }
            />
          ) : null}
          {s.services.suspended ? (
            <Alert
              tone="warn"
              icon="tri"
              title={t('live.summary.suspendedTitle', { n: s.services.suspended })}
              text={t('live.summary.suspendedText')}
              action={
                <button className="btn sm" onClick={() => go('servicios')}>
                  {t('live.summary.viewServices')}
                </button>
              }
            />
          ) : null}

          <Kpis>
            <Kpi
              label={t('live.summary.activeServices')}
              icon="server"
              tone="ok"
              value={s.services.active}
              meta={`${s.services.suspended ? t('live.summary.nSuspended', { n: s.services.suspended }) : t('live.summary.noneSuspended')}${s.services.pending ? ` · ${t('live.summary.nPending', { n: s.services.pending })}` : ''}`}
              metaColor={s.services.suspended ? 'var(--warn-text)' : 'var(--ok-text)'}
              onClick={() => go('servicios')}
            />
            <Kpi
              label={t('live.summary.pendingBalance')}
              icon="wallet"
              tone="warn"
              value={hasDebt ? fmtDebt('balance_minor') : money(0, 'PEN')}
              meta={overdue.length ? t('live.summary.overdueAmount', { amount: fmtDebt('overdue_minor') }) : t('live.summary.noOverdue')}
              metaColor={overdue.length ? 'var(--danger-text)' : 'var(--muted)'}
              onClick={() => go('facturas')}
            />
            <Kpi label={t('live.summary.vouchersReview')} icon="receipt" value={s.pending_vouchers} meta={t('live.summary.vouchersMeta')} onClick={() => go('pagar')} />
            <Kpi label={t('live.summary.upcoming')} icon="clock" value={s.upcoming_invoices.length} meta={s.upcoming_invoices.length ? t('live.summary.upcomingSome') : t('live.summary.upcomingNone')} onClick={() => go('facturas')} />
          </Kpis>

          <Card
            title={t('live.summary.upcoming')}
            icon="receipt"
            actions={
              <button type="button" className="btn sm ghost" onClick={() => go('facturas')}>
                {t('live.summary.viewInvoices')}
              </button>
            }
          >
            {s.upcoming_invoices.length ? (
              <Table cols={[{ label: t('live.common.invoice') }, { label: t('live.common.due') }, { label: t('live.common.status') }, { label: t('live.common.balance'), right: true }, { label: t('live.common.action'), right: true }]}>
                {s.upcoming_invoices.map((i) => (
                  <tr key={i.id}>
                    <td className="nw mono" style={{ fontWeight: 700 }}>
                      {i.number}
                    </td>
                    <td className="num">{fDate(i.due_date)}</td>
                    <td>
                      <InvChip i={i} />
                    </td>
                    <td className="r num" style={{ fontWeight: 700 }}>
                      {money(i.balance_minor, i.currency)}
                    </td>
                    <td className="r">
                      <button type="button" className="btn sm primary" onClick={() => openInvoice(i.id)}>
                        {t('live.common.viewAndPay')}
                      </button>
                    </td>
                  </tr>
                ))}
              </Table>
            ) : (
              <Empty icon="check">
                <b>{t('live.common.upToDate')}</b>
                {t('live.common.noPendingInvoices')}
              </Empty>
            )}
          </Card>
        </>
      ) : null}
    </div>
  );
}

/* ---------- P-PRT-03 / 04 Servicios ---------- */
function ServicesPage({ openService }: { openService: (id: string) => void }) {
  const { t } = useTranslation();
  const res = useLoad(() => hub.services.portalList({ size: 100 }), []);
  const rows: Service[] = res.data?.data ?? [];
  const alerts = rows.filter((s) => s.status === 'suspended').length;
  return (
    <div style={{ display: 'grid', gap: 20 }}>
      <PageHead title={t('live.services.title')} lead={res.data && alerts ? t('live.services.needAttention', { n: alerts }) : t('live.services.lead')} />
      {res.error ? <Failed error={res.error} onRetry={res.reload} /> : null}
      <Card title={t('live.services.card')} icon="server" sub={res.data ? t('live.services.count', { n: rows.length }) : undefined}>
        {res.loading ? (
          <Loading inCard />
        ) : !rows.length ? (
          <Empty icon="server">
            <b>{t('live.services.emptyTitle')}</b>
            {t('live.services.emptyText')}
          </Empty>
        ) : (
          <Table cols={[{ label: t('live.services.colService') }, { label: t('live.services.colPlan') }, { label: t('live.services.colCycle') }, { label: t('live.common.status') }, { label: t('live.services.colDue') }, { label: t('live.services.colRenewal') }, { label: t('live.common.action'), right: true }]}>
            {rows.map((s) => (
              <tr key={s.id}>
                <td>
                  <b style={{ display: 'block', fontSize: 13.5 }}>{s.label}</b>
                  <small className="sub mono">{s.code}</small>
                </td>
                <td>{s.plan?.name ?? s.product?.name ?? '—'}</td>
                <td>{cycleLabel(s.cycle)}</td>
                <td>
                  <SrvChip s={s} />
                </td>
                <td className="num">{fDate(s.commercial_due_date)}</td>
                <td>{s.auto_renew ? t('live.common.automatic') : t('live.common.manual')}</td>
                <td className="r nw">
                  <button type="button" className="btn sm primary" onClick={() => openService(s.id)}>
                    {t('live.services.details')}
                  </button>
                </td>
              </tr>
            ))}
          </Table>
        )}
      </Card>
    </div>
  );
}

/** "Entrar a cPanel con un clic": pide una sesión de un solo uso y la abre en pestaña nueva. */
function CpanelCard({ service }: { service: Service }) {
  const { t } = useTranslation();
  const [loading, setLoading] = useState(false);
  const [error, setError] = useState<string | null>(null);
  if (service.vps) return null;
  const open = async () => {
    setLoading(true);
    setError(null);
    // Abrir la pestaña DENTRO del gesto del clic (si se abre tras el await, Safari la bloquea);
    // luego se le fija la URL. opener=null conserva el aislamiento de noopener.
    const tab = window.open('about:blank', '_blank');
    if (tab) tab.opener = null;
    try {
      const res = await hub.services.portalOpenCpanel(service.id);
      if (tab) tab.location.replace(res.url);
      else window.open(res.url, '_blank', 'noopener');
    } catch (e) {
      if (tab) tab.close();
      setError(errorText(e));
    } finally {
      setLoading(false);
    }
  };
  return (
    <Card title={t('live.cpanel.title')} icon="globe">
      <CardBody style={{ padding: '14px 18px', display: 'grid', gap: 10 }}>
        {error ? <Alert tone="danger" text={error} /> : null}
        <button type="button" className="btn primary" onClick={open} disabled={loading} style={{ justifySelf: 'start' }}>
          {loading ? t('live.cpanel.opening') : t('live.cpanel.open')}
        </button>
      </CardBody>
    </Card>
  );
}

const VPS_STATUS: Record<string, Tone> = { provisioning: 'warn', ready: 'ok', provision_timeout: 'danger' };

/** Tarjeta de acceso al VPS: muestra IP/usuario/estado y revela la contraseña (una vez, con bitácora). */
function VpsAccessCard({ service }: { service: Service }) {
  const { t } = useTranslation();
  const vps = service.vps;
  const [cred, setCred] = useState<{ username: string; ip: string | null; password: string } | null>(null);
  const [loading, setLoading] = useState(false);
  const [error, setError] = useState<string | null>(null);
  const [copied, setCopied] = useState(false);
  const [codeStep, setCodeStep] = useState(false);
  const [code, setCode] = useState('');
  if (!vps) return null;
  const st = { label: lbl('vpsStatus', vps.status), tone: (VPS_STATUS[vps.status ?? ''] ?? '') as Tone };
  const ip = cred?.ip ?? vps.ip;
  const user = cred?.username ?? vps.username;

  /** Paso 1: pide al backend que envíe un código de verificación al correo del cliente. */
  const requestCode = async () => {
    setLoading(true);
    setError(null);
    try {
      const res = await hub.services.portalRevealAccess(service.id);
      if ('password' in res) {
        setCred(res);
        setCodeStep(false);
      } else {
        setCodeStep(true);
        setCode('');
        if (!res.sent) setError(t('live.vps.sendFailed'));
      }
    } catch {
      setError(t('live.vps.startFailed'));
    } finally {
      setLoading(false);
    }
  };

  /** Paso 2: verifica el código del correo y, si es válido, revela la contraseña. */
  const verify = async () => {
    if (code.trim().length < 6) {
      setError(t('live.vps.enterCode'));
      return;
    }
    setLoading(true);
    setError(null);
    try {
      const res = await hub.services.portalRevealAccess(service.id, code.trim());
      if ('password' in res) {
        setCred(res);
        setCodeStep(false);
        setCode('');
      } else {
        setError(t('live.vps.revealFailed'));
      }
    } catch (err) {
      // Solo un código inválido/vencido (422) sugiere pedir otro; 429/5xx/red muestran su motivo real.
      setError(isProblem(err) && err.status === 422 ? t('live.vps.invalidCode') : errorText(err));
    } finally {
      setLoading(false);
    }
  };
  const copy = async (text: string) => {
    try {
      await navigator.clipboard.writeText(text);
      setCopied(true);
      setTimeout(() => setCopied(false), 1500);
    } catch {
      /* el navegador puede bloquear el portapapeles; el valor es seleccionable igual */
    }
  };
  const boxStyle: CSSProperties = { padding: '6px 10px', background: 'var(--surface-2, #f1f5ef)', borderRadius: 8, userSelect: 'all' };

  return (
    <Card title={t('live.vps.title')} icon="server">
      <CardBody style={{ padding: '14px 18px', display: 'grid', gap: 12 }}>
        <Kv
          cols="150px 1fr"
          rows={[
            [t('live.common.status'), <Chip tone={st.tone}>{st.label}</Chip>],
            [t('live.vps.ip'), ip ? <span className="mono">{ip}</span> : <span style={{ color: 'var(--muted)' }}>{t('live.vps.assigning')}</span>],
            [t('live.vps.user'), <span className="mono">{user}</span>],
          ]}
        />
        {cred ? (
          <div style={{ display: 'grid', gap: 10 }}>
            <div style={{ display: 'grid', gap: 6 }}>
              <span style={{ fontSize: 13, color: 'var(--muted)' }}>{t('live.vps.password')}</span>
              <div style={{ display: 'flex', gap: 8, alignItems: 'center', flexWrap: 'wrap' }}>
                <code className="mono" style={boxStyle}>{cred.password}</code>
                <button type="button" className="btn ghost" onClick={() => copy(cred.password)}>{copied ? t('live.vps.copied') : t('live.vps.copy')}</button>
              </div>
            </div>
            {ip ? (
              <div style={{ display: 'grid', gap: 6 }}>
                <span style={{ fontSize: 13, color: 'var(--muted)' }}>{t('live.vps.ssh')}</span>
                <code className="mono" style={boxStyle}>ssh {user}@{ip}</code>
              </div>
            ) : null}
            <Note>{t('live.vps.saveNote')}</Note>
          </div>
        ) : codeStep ? (
          <div style={{ display: 'grid', gap: 10 }}>
            <Note>{t('live.vps.codeSentNote')}</Note>
            {error ? <Alert tone="danger" text={error} /> : null}
            <label className="field" style={{ maxWidth: 220 }}>
              <span style={{ fontSize: 13, color: 'var(--muted)' }}>{t('live.vps.emailCode')}</span>
              <input
                className="input mono"
                inputMode="numeric"
                autoComplete="one-time-code"
                maxLength={6}
                value={code}
                onChange={(e) => setCode(e.target.value.replace(/\D/g, '').slice(0, 6))}
                placeholder="000000"
                autoFocus
              />
            </label>
            <div style={{ display: 'flex', gap: 8, alignItems: 'center', flexWrap: 'wrap' }}>
              <button type="button" className="btn primary" disabled={loading} onClick={verify}>
                {loading ? t('live.vps.verifying') : t('live.vps.verify')}
              </button>
              <button type="button" className="btn ghost" disabled={loading} onClick={requestCode}>{t('live.vps.resend')}</button>
            </div>
          </div>
        ) : (
          <div style={{ display: 'grid', gap: 8 }}>
            {error ? <Alert tone="danger" text={error} /> : null}
            <button type="button" className="btn primary" style={{ justifySelf: 'start' }} disabled={!vps.has_credential || loading} onClick={requestCode}>
              {loading ? t('live.vps.sendingCode') : t('live.vps.reveal')}
            </button>
            {!vps.has_credential ? <span style={{ fontSize: 13, color: 'var(--muted)' }}>{t('live.vps.notReady')}</span> : null}
          </div>
        )}
      </CardBody>
    </Card>
  );
}


/** Formatea un consumo en MB a una unidad legible (MB/GB/TB). Otras unidades se muestran tal cual. */
function fmtUsage(value: number, unit: string): string {
  if (unit !== 'MB') return `${Number.isInteger(value) ? value : value.toFixed(1)} ${unit}`;
  if (value >= 1024 * 1024) return `${(value / (1024 * 1024)).toFixed(1)} TB`;
  if (value >= 1024) return `${(value / 1024).toFixed(1)} GB`;
  return `${Math.round(value)} MB`;
}

type UsageMetric = { metric: string; value: number; unit: string; measured_at: string | null };

/** Consumo del servicio: barra de espacio usado/contratado y demás métricas públicas (último valor leído por API). */
function UsageCard({ usage }: { usage?: UsageMetric[] }) {
  const { t } = useTranslation();
  if (!usage || usage.length === 0) return null;
  const by = new Map(usage.map((m) => [m.metric, m]));
  const measuredAt = usage.find((m) => m.measured_at)?.measured_at ?? null;
  const special = ['disk_used', 'disk_quota', 'storage_used', 'storage_quota'];
  const rest = usage.filter((m) => !special.includes(m.metric));
  const bar = (key: 'disk' | 'storage') => {
    const used = by.get(`${key}_used`);
    const quota = by.get(`${key}_quota`);
    if (!used || !quota) return null;
    const pct = quota.value > 0 ? Math.min(100, Math.round((used.value / quota.value) * 100)) : null;
    const fill = pct !== null && pct >= 90 ? 'var(--danger)' : pct !== null && pct >= 75 ? 'var(--warn)' : 'var(--brand)';
    return (
      <div key={key} style={{ display: 'grid', gap: 6 }}>
        <div style={{ display: 'flex', justifyContent: 'space-between', gap: 8, fontSize: 14 }}>
          <span>{t(`live.usage.${key}`)}</span>
          <span className="num">{t('live.usage.of', { used: fmtUsage(used.value, used.unit), total: fmtUsage(quota.value, quota.unit) })}{pct !== null ? ` · ${pct}%` : ''}</span>
        </div>
        {pct !== null ? (
          <div style={{ height: 8, borderRadius: 999, background: 'var(--border)', overflow: 'hidden' }}>
            <div style={{ height: '100%', width: `${pct}%`, borderRadius: 999, background: fill }} />
          </div>
        ) : null}
      </div>
    );
  };
  return (
    <Card title={t('live.usage.title')} icon="server">
      <CardBody style={{ padding: '14px 18px', display: 'grid', gap: 12 }}>
        {bar('disk')}
        {bar('storage')}
        {rest.length ? <Kv cols="150px 1fr" rows={rest.map((m) => [lbl('usage', m.metric), <span className="num">{fmtUsage(m.value, m.unit)}</span>])} /> : null}
        {measuredAt ? <small className="sub">{t('live.usage.updated')} {fDay(measuredAt)}</small> : null}
      </CardBody>
    </Card>
  );
}

function ServicePage({ id, back, can, openInvoice }: { id: string; back: () => void; can: (p: string) => boolean; openInvoice: (invoiceId: string) => void }) {
  const { t } = useTranslation();
  const res = useLoad(() => hub.services.portalGet(id), [id]);
  const s = res.data;
  return (
    <div style={{ display: 'grid', gap: 20 }}>
      <DetailHead
        icon={s ? (SRV_ICON[s.status] ?? 'server') : 'server'}
        title={s?.label ?? t('live.service.title')}
        text={s ? `${s.product?.name ?? ''}${s.plan ? ` · ${s.plan.name}` : ''} · ${cycleLabel(s.cycle)}` : undefined}
        chip={s ? <SrvChip s={s} /> : undefined}
        actions={
          <button type="button" className="btn ghost" onClick={back}>
            {t('live.service.back')}
          </button>
        }
      />
      {res.error ? <Failed error={res.error} onRetry={res.reload} /> : null}
      {s ? (
        <div className="detail">
          <div className="stack" style={{ display: 'grid', gap: 16 }}>
            {s.access?.url ? (
              <Card title={t('live.service.accessTitle')} icon="globe">
                <CardBody style={{ padding: '14px 18px', display: 'grid', gap: 10 }}>
                  {s.access.notes ? <p style={{ margin: 0 }}>{s.access.notes}</p> : null}
                  <a className="btn primary" href={s.access.url} target="_blank" rel="noopener noreferrer" style={{ justifySelf: 'start' }}>
                    {s.access.label || t('live.service.access')} →
                  </a>
                </CardBody>
              </Card>
            ) : null}
            <VpsAccessCard service={s} />
            <CpanelCard service={s} />
            <Card title={t('live.service.dataTitle')} icon="sliders">
              <CardBody style={{ padding: '14px 18px' }}>
                <Kv
                  cols="150px 1fr"
                  rows={[
                    [t('live.common.status'), <SrvChip s={s} />],
                    [t('live.service.code'), <span className="mono">{s.code}</span>],
                    [t('live.service.product'), s.product?.name ?? '—'],
                    [t('live.service.plan'), s.plan?.name ?? '—'],
                    [t('live.services.colCycle'), cycleLabel(s.cycle)],
                  ]}
                />
              </CardBody>
            </Card>
            <UsageCard usage={s.usage} />
          </div>
          <div className="stack" style={{ display: 'grid', gap: 16 }}>
            <Card title={t('live.service.yourPlan')} icon="receipt">
              <CardBody style={{ padding: '14px 18px' }}>
                <Kv
                  rows={[
                    [t('live.service.price'), <span className="num" style={{ color: 'var(--brand-text)' }}>{s.price.unit_price_minor !== null && s.price.currency ? `${money(s.price.unit_price_minor, s.price.currency)} × ${Number(s.price.quantity)}` : '—'}</span>],
                    [t('live.service.start'), <span className="num">{fDate(s.starts_on)}</span>],
                    [t('live.service.commercialDue'), <span className="num">{fDate(s.commercial_due_date)}</span>],
                    [t('live.service.nextInvoice'), <span className="num">{fDate(s.subscription?.next_invoice_date ?? null)}</span>],
                    [t('live.service.autoRenew'), s.auto_renew ? t('live.common.yes') : t('live.common.no')],
                  ]}
                />
              </CardBody>
            </Card>
            {['active', 'suspended'].includes(s.status) ? <ServiceOptionsCard serviceId={id} canRenew={can('portal.order.create')} canRequest={can('portal.service_request.create')} openInvoice={openInvoice} onChanged={res.reload} /> : null}
          </div>
        </div>
      ) : res.loading ? (
        <Loading />
      ) : null}
    </div>
  );
}

/* ---------- P-PRT-07 Comprobantes ---------- */
const DOMAIN_TONE: Record<PortalDomain['status'], Tone> = { active: 'ok', expired: 'danger', redemption: 'danger', pending_transfer: 'warn', transferred_out: '', not_found: '' };

/** Cambio guiado de servidores DNS: DNS del hosting (un clic) o personalizados (2 a 4). */
function NameserversPanel({ domain, onSaved }: { domain: PortalDomain; onSaved: () => void }) {
  const { t } = useTranslation();
  const [mode, setMode] = useState<'hosting' | 'custom'>(domain.hosting_nameservers.length ? 'hosting' : 'custom');
  const [custom, setCustom] = useState<string[]>(domain.nameservers.length >= 2 ? domain.nameservers.slice(0, 4) : ['', '']);
  const [busy, setBusy] = useState(false);
  const [msg, setMsg] = useState<{ tone: 'ok' | 'danger'; text: string } | null>(null);

  const setAt = (i: number, v: string) => setCustom((c) => c.map((x, j) => (j === i ? v : x)));
  const filled = custom.map((s) => s.trim()).filter(Boolean);
  const valid = mode === 'hosting' ? domain.hosting_nameservers.length >= 2 : filled.length >= 2;

  const save = async () => {
    if (!window.confirm(t('live.domains.confirmChange'))) return;
    setBusy(true);
    setMsg(null);
    try {
      await hub.domains.portalSetNameservers(domain.id, mode === 'hosting' ? { mode } : { mode, nameservers: filled });
      setMsg({ tone: 'ok', text: t('live.domains.saved') });
      onSaved();
    } catch (err) {
      setMsg({ tone: 'danger', text: isProblem(err) ? err.detail || err.title : t('live.domains.saveFailed') });
    } finally {
      setBusy(false);
    }
  };

  const current = domain.nameservers.length ? domain.nameservers.map((n) => <div key={n} className="mono">{n}</div>) : <span style={{ color: 'var(--muted)' }}>{t('live.domains.noData')}</span>;

  return (
    <div style={{ display: 'grid', gap: 12, padding: '4px 0' }}>
      <div>
        <b style={{ fontSize: 13 }}>{t('live.domains.currentNs')}</b>
        <div style={{ fontSize: 13 }}>{current}</div>
      </div>
      {!domain.can_manage_dns ? (
        <small className="sub">{t('live.domains.contactSupport')}</small>
      ) : (
        <>
          {msg ? <Alert tone={msg.tone === 'ok' ? 'ok' : 'danger'} text={msg.text} /> : null}
          <label style={{ display: 'flex', gap: 8, alignItems: 'flex-start', fontSize: 14 }}>
            <input type="radio" name={`ns-${domain.id}`} checked={mode === 'hosting'} disabled={!domain.hosting_nameservers.length} onChange={() => setMode('hosting')} />
            <span>
              <b>{t('live.domains.useHosting')}</b>
              {domain.hosting_nameservers.length ? <span className="mono" style={{ display: 'block', fontSize: 12.5 }}>{domain.hosting_nameservers.join(' · ')}</span> : null}
            </span>
          </label>
          <label style={{ display: 'flex', gap: 8, alignItems: 'flex-start', fontSize: 14 }}>
            <input type="radio" name={`ns-${domain.id}`} checked={mode === 'custom'} onChange={() => setMode('custom')} />
            <b>{t('live.domains.custom')}</b>
          </label>
          {mode === 'custom' ? (
            <div style={{ display: 'grid', gap: 8, maxWidth: 360 }}>
              {custom.map((v, i) => (
                <input key={i} className="input" value={v} placeholder={t('live.domains.nsPlaceholder', { n: i + 1 })} onChange={(e) => setAt(i, e.target.value)} aria-label={t('live.domains.nsAria', { n: i + 1 })} />
              ))}
              {custom.length < 4 ? <button type="button" className="btn sm" onClick={() => setCustom((c) => [...c, ''])}>{t('live.domains.addNs')}</button> : null}
              <small className="sub">{t('live.domains.atLeastTwo')}</small>
            </div>
          ) : null}
          <div>
            <button type="button" className="btn primary" disabled={busy || !valid} onClick={() => void save()}>{busy ? t('live.common.saving') : t('live.domains.saveDns')}</button>
          </div>
        </>
      )}
    </div>
  );
}

const DOMAIN_OP_TONE: Record<string, Tone> = { requested: 'warn', email_confirmed: 'info', in_review: 'info', sent: 'info', completed: 'ok', rejected: 'danger', cancelled: '' };

/** Formularios de operación de dominio del cliente (renovar, transferir, titular, contactos). */
function DomainOpsPanel({ domain, onDone }: { domain: PortalDomain; onDone: () => void }) {
  const { t } = useTranslation();
  type Action = 'renewal' | 'transfer_out' | 'owner_change' | 'contact_change';
  const [action, setAction] = useState<Action | null>(null);
  const [holder, setHolder] = useState({ name: '', email: '', doc: '' });
  const [contact, setContact] = useState({ name: '', email: '' });
  const [busy, setBusy] = useState(false);
  const [msg, setMsg] = useState<{ tone: 'ok' | 'danger'; text: string } | null>(null);

  const submit = async () => {
    if (!action) return;
    setBusy(true);
    setMsg(null);
    try {
      const input = { type: action } as Parameters<typeof hub.domains.portalRequestOperation>[1];
      if (action === 'owner_change') input.new_holder = { name: holder.name, email: holder.email, document: holder.doc };
      if (action === 'contact_change') input.contacts = [{ role: 'admin', name: contact.name, email: contact.email }];
      await hub.domains.portalRequestOperation(domain.id, input);
      setMsg({ tone: 'ok', text: action === 'renewal' ? t('live.domainOps.okRegistered') : t('live.domainOps.okEmail') });
      setAction(null);
      onDone();
    } catch (err) {
      setMsg({ tone: 'danger', text: isProblem(err) ? err.detail || err.title : t('live.domainOps.failed') });
    } finally {
      setBusy(false);
    }
  };

  const ACTIONS: { id: Action; icon: string }[] = [
    { id: 'renewal', icon: 'clock' },
    { id: 'transfer_out', icon: 'arrow' },
    { id: 'owner_change', icon: 'user' },
    { id: 'contact_change', icon: 'users' },
  ];

  return (
    <div style={{ display: 'grid', gap: 12, padding: '4px 0' }}>
      {msg ? <Alert tone={msg.tone === 'ok' ? 'ok' : 'danger'} role="status" text={msg.text} /> : null}
      <div style={{ display: 'flex', gap: 8, flexWrap: 'wrap' }}>
        {ACTIONS.map((a) => (
          <button key={a.id} type="button" className={`btn sm${action === a.id ? ' primary' : ''}`} onClick={() => { setAction((x) => (x === a.id ? null : a.id)); setMsg(null); }}>
            <Icon name={a.icon} className="sm" /> {t(`live.domainOps.action.${a.id}`)}
          </button>
        ))}
      </div>
      {action ? (
        <div style={{ display: 'grid', gap: 10, maxWidth: 420, borderTop: '1px solid var(--border)', paddingTop: 12 }}>
          <p className="sub" style={{ fontSize: 13, margin: 0 }}>{t(`live.domainOps.warn.${action}`)}</p>
          {action === 'owner_change' ? (
            <>
              <input className="input" placeholder={t('live.domainOps.holderName')} value={holder.name} onChange={(e) => setHolder({ ...holder, name: e.target.value })} />
              <input className="input" type="email" placeholder={t('live.domainOps.holderEmail')} value={holder.email} onChange={(e) => setHolder({ ...holder, email: e.target.value })} />
              <input className="input" placeholder={t('live.domainOps.holderDoc')} value={holder.doc} onChange={(e) => setHolder({ ...holder, doc: e.target.value })} />
            </>
          ) : null}
          {action === 'contact_change' ? (
            <>
              <input className="input" placeholder={t('live.domainOps.contactName')} value={contact.name} onChange={(e) => setContact({ ...contact, name: e.target.value })} />
              <input className="input" type="email" placeholder={t('live.domainOps.contactEmail')} value={contact.email} onChange={(e) => setContact({ ...contact, email: e.target.value })} />
            </>
          ) : null}
          <div>
            <button type="button" className="btn primary" disabled={busy} onClick={() => void submit()}>
              {busy ? t('live.common.saving') : t('live.domainOps.send')}
            </button>
          </div>
        </div>
      ) : null}
    </div>
  );
}

/** "Mis solicitudes" de operaciones de dominio, con opción de cancelar las que siguen en curso. */
function MyDomainRequests({ reloadKey }: { reloadKey: number }) {
  const { t } = useTranslation();
  const res = useLoad(() => hub.domains.portalOperations({ size: 50 }), [reloadKey]);
  const rows = res.data?.data ?? [];
  const [busy, setBusy] = useState<string | null>(null);
  const cancellable = (s: string) => s === 'requested' || s === 'email_confirmed' || s === 'in_review';
  const cancel = async (id: string) => {
    if (!window.confirm(t('live.domainOps.cancelConfirm'))) return;
    setBusy(id);
    try { await hub.domains.portalCancelOperation(id); res.reload(); } finally { setBusy(null); }
  };
  if (!res.loading && !res.error && !rows.length) return null;
  return (
    <Card title={t('live.domainOps.myRequests')} icon="clock">
      {res.error ? <Failed error={res.error} onRetry={res.reload} /> : res.loading ? <Loading inCard /> : (
        <Table cols={[{ label: t('live.domainOps.colType') }, { label: t('live.common.status') }, { label: t('live.common.date') }, { label: '', right: true }]}>
          {rows.map((o) => (
            <tr key={o.id}>
              <td>{t(`live.domainOps.action.${o.type}`, o.type)}</td>
              <td><Chip tone={DOMAIN_OP_TONE[o.status] ?? ''}>{t(`live.domainOps.status.${o.status}`)}</Chip></td>
              <td className="num">{fDate(o.created_at)}</td>
              <td className="r">{cancellable(o.status) ? <button type="button" className="btn sm" disabled={busy === o.id} onClick={() => void cancel(o.id)}>{t('live.domainOps.cancel')}</button> : null}</td>
            </tr>
          ))}
        </Table>
      )}
    </Card>
  );
}

function DomainsPage({ canOperate }: { canOperate: boolean }) {
  const { t } = useTranslation();
  const res = useLoad(() => hub.domains.portalList({ size: 100 }), []);
  const rows: PortalDomain[] = res.data?.data ?? [];
  const [openId, setOpenId] = useState<string | null>(null);
  const [opsId, setOpsId] = useState<string | null>(null);
  const [reqKey, setReqKey] = useState(0);
  return (
    <div style={{ display: 'grid', gap: 20 }}>
      <PageHead title={t('live.domains.title')} lead={t('live.domains.lead')} />
      {res.error ? <Failed error={res.error} onRetry={res.reload} /> : null}
      <Card title={t('live.domains.card')} icon="globe" sub={res.data ? t('live.domains.count', { n: rows.length }) : undefined}>
        {res.loading && !res.data ? (
          <Loading inCard />
        ) : !rows.length ? (
          <Empty icon="globe">
            <b>{t('live.domains.emptyTitle')}</b>
            {t('live.domains.emptyText')}
          </Empty>
        ) : (
          <Table cols={[{ label: t('live.domains.colDomain') }, { label: t('live.common.status') }, { label: t('live.common.expires') }, { label: t('live.domains.colDays') }, { label: t('live.services.colRenewal') }, { label: '', right: true }]}>
            {rows.flatMap((d) => [
              <tr key={d.id}>
                <td>
                  <b style={{ display: 'block', fontSize: 13.5 }}>{d.name}</b>
                  <small className="sub mono">.{d.tld}</small>
                </td>
                <td>
                  <Chip tone={DOMAIN_TONE[d.status]}>{lbl('domainStatus', d.status)}</Chip>
                </td>
                <td className="num">{fDate(d.registry_expires_at)}</td>
                <td className="num">{d.days_remaining === null ? '—' : `${d.days_remaining} d`}</td>
                <td>{d.auto_renew ? t('live.common.automatic') : t('live.common.manual')}</td>
                <td className="r" style={{ whiteSpace: 'nowrap' }}>
                  <button type="button" className="btn sm" onClick={() => { setOpenId((o) => (o === d.id ? null : d.id)); setOpsId(null); }}>{openId === d.id ? t('live.common.close') : t('live.domains.nameservers')}</button>{' '}
                  {canOperate ? <button type="button" className="btn sm" onClick={() => { setOpsId((o) => (o === d.id ? null : d.id)); setOpenId(null); }}>{opsId === d.id ? t('live.common.close') : t('live.domainOps.opsButton')}</button> : null}
                </td>
              </tr>,
              ...(openId === d.id ? [<tr key={`${d.id}-dns`}><td colSpan={6} data-label=""><NameserversPanel domain={d} onSaved={res.reload} /></td></tr>] : []),
              ...(opsId === d.id ? [<tr key={`${d.id}-ops`}><td colSpan={6} data-label=""><DomainOpsPanel domain={d} onDone={() => setReqKey((k) => k + 1)} /></td></tr>] : []),
            ])}
          </Table>
        )}
      </Card>
      {canOperate ? <MyDomainRequests reloadKey={reqKey} /> : null}
      <TransfersCard canManage={canOperate} />
    </div>
  );
}

const CONTRACT_TONE: Record<PortalContract['status'], Tone> = { draft: '', in_review: '', approved: 'info', sent: 'info', signed_active: 'ok', expired: 'warn', terminated: 'danger' };

function ContractsPage({ canSign }: { canSign: boolean }) {
  const { t } = useTranslation();
  const res = useLoad(() => hub.contracts.portalList({ size: 100 }), []);
  const rows: PortalContract[] = res.data?.data ?? [];
  const [docId, setDocId] = useState<string | null>(null);
  const [msg, setMsg] = useState<string | null>(null);
  const doc = async (id: string) => {
    try {
      download(await hub.contracts.portalDocument(id), 'contrato.html');
    } catch (e) {
      setMsg(errorText(e));
    }
  };
  const [signing, setSigning] = useState<string | null>(null);
  const [ok, setOk] = useState<string | null>(null);
  const sign = async (c: PortalContract) => {
    if (!window.confirm(t('live.contracts.confirmSign'))) return;
    setSigning(c.id);
    setMsg(null);
    setOk(null);
    try {
      await hub.contracts.portalSignContract(c.id, c.current_version);
      setOk(t('live.contracts.signed'));
      res.reload();
    } catch (e) {
      setMsg(errorText(e));
    } finally {
      setSigning(null);
    }
  };
  return (
    <div style={{ display: 'grid', gap: 20 }}>
      <PageHead title={t('live.contracts.title')} lead={t('live.contracts.lead')} />
      {res.error ? <Failed error={res.error} onRetry={res.reload} /> : null}
      {msg ? <Alert tone="warn" role="alert" title={msg} /> : null}
      {ok ? <Alert tone="ok" role="status" title={ok} /> : null}
      <Card title={t('live.contracts.card')} icon="file" sub={res.data ? t('live.contracts.count', { n: rows.length }) : undefined}>
        {res.loading ? (
          <Loading inCard />
        ) : !rows.length ? (
          <Empty icon="file">
            <b>{t('live.contracts.emptyTitle')}</b>
            {t('live.contracts.emptyText')}
          </Empty>
        ) : (
          <Table cols={[{ label: t('live.contracts.colType') }, { label: t('live.contracts.colBrand') }, { label: t('live.common.status') }, { label: t('live.contracts.colFrom') }, { label: t('live.contracts.colTo') }, { label: t('live.contracts.colVersion'), right: true }, { label: '', right: true }]}>
            {rows.map((c) => (
              <tr key={c.id}>
                <td>{lbl('contractKind', c.kind)}</td>
                <td>{c.brand?.name ?? '—'}</td>
                <td>
                  <Chip tone={CONTRACT_TONE[c.status]}>{lbl('contractStatus', c.status)}</Chip>
                </td>
                <td className="num">{fDate(c.starts_on)}</td>
                <td className="num">{fDate(c.ends_on)}</td>
                <td className="r num">v{c.current_version}</td>
                <td className="r">
                  {canSign && c.can_sign ? (
                    <button type="button" className="btn sm primary" disabled={signing === c.id} onClick={() => void sign(c)}>
                      <Icon name="check" className="sm" /> {signing === c.id ? t('live.contracts.signing') : t('live.contracts.sign')}
                    </button>
                  ) : null}{' '}
                  <button type="button" className="btn sm" onClick={() => setDocId(c.id)}>
                    <Icon name="eye" className="sm" /> {t('live.contracts.document')}
                  </button>
                </td>
              </tr>
            ))}
          </Table>
        )}
      </Card>
      <LegalDocsCard />
      {docId ? (
        <DocPreview src={hub.contracts.portalDocumentPath(docId)} name={t('live.contracts.docName')} onDownload={() => void doc(docId)} onClose={() => setDocId(null)} />
      ) : null}
    </div>
  );
}

function LegalDocsCard() {
  const { t } = useTranslation();
  const res = useLoad(() => hub.webConnector.portalLegal.list(), []);
  const docs = res.data ?? [];
  const [busy, setBusy] = useState<string | null>(null);
  const [msg, setMsg] = useState<string | null>(null);
  const accept = async (versionId: string) => {
    setBusy(versionId);
    try {
      await hub.webConnector.portalLegal.accept(versionId);
      res.reload();
    } catch (e) {
      setMsg(errorText(e));
    } finally {
      setBusy(null);
    }
  };
  if (!res.loading && !res.error && !docs.length) return null;
  return (
    <Card title={t('live.legal.title')} icon="file" sub={docs.length ? t('live.legal.count', { n: docs.length }) : undefined}>
      {msg ? <Alert tone="warn" role="alert" title={msg} /> : null}
      {res.error ? (
        <Failed error={res.error} onRetry={res.reload} />
      ) : res.loading ? (
        <Loading inCard />
      ) : (
        <Table cols={[{ label: t('live.legal.colDoc') }, { label: t('live.contracts.colVersion') }, { label: t('live.legal.colSince') }, { label: '', right: true }]}>
          {docs.map((d) => (
            <tr key={d.version_id}>
              <td>{d.title}</td>
              <td>{d.version_label}</td>
              <td className="num">{d.effective_at ? fDate(d.effective_at) : '—'}</td>
              <td className="r">
                {d.accepted ? (
                  <Chip tone="ok">{t('live.legal.accepted')}</Chip>
                ) : (
                  <button type="button" className="btn sm primary" disabled={busy === d.version_id} onClick={() => void accept(d.version_id)}>
                    {busy === d.version_id ? t('live.legal.accepting') : t('live.legal.accept')}
                  </button>
                )}
              </td>
            </tr>
          ))}
        </Table>
      )}
    </Card>
  );
}

const RESTORE_KINDS: RestoreTargetKind[] = ['website', 'database', 'mailbox', 'full_account'];
const RESTORE_TONE: Record<RestoreRequestStatus, Tone> = { requested: 'warn', approved: 'info', rejected: 'danger', in_progress: 'info', completed: 'ok', failed: 'danger', cancelled: '' };

const BACKUP_RUN_TONE: Record<BackupRunStatus, Tone> = { running: 'info', succeeded: 'ok', failed: 'danger', partial: 'warn' };
const fDateTime = (iso: string | null | undefined) => {
  if (!iso) return '—';
  const dt = new Date(iso);
  if (Number.isNaN(dt.getTime())) return fDate(iso);
  const p = (n: number) => String(n).padStart(2, '0');
  return `${p(dt.getDate())}/${p(dt.getMonth() + 1)}/${dt.getFullYear()} ${p(dt.getHours())}:${p(dt.getMinutes())}`;
};
const fBytes = (n: number | null | undefined) => {
  if (n === null || n === undefined) return '—';
  if (n < 1024) return `${n} B`;
  const units = ['KB', 'MB', 'GB', 'TB'];
  let v = n / 1024;
  let i = 0;
  while (v >= 1024 && i < units.length - 1) { v /= 1024; i += 1; }
  return `${v.toFixed(v >= 10 ? 0 : 1)} ${units[i]}`;
};

/* ---------- Estado del servicio ---------- */
const PLATFORM_TONE: Record<PlatformStatus, Tone> = { operational: 'ok', degraded: 'warn', major_outage: 'danger' };
const SEVERITY_TONE: Record<string, Tone> = { critical: 'danger', high: 'danger', medium: 'warn', low: 'info' };

function StatusList({ items, scheduled }: { items: PortalStatusItem[]; scheduled?: boolean }) {
  const { t } = useTranslation();
  return (
    <div style={{ display: 'grid', gap: 12 }}>
      {items.map((i, n) => (
        <div key={`${i.title}-${n}`} style={{ borderBottom: n < items.length - 1 ? '1px solid var(--line)' : undefined, paddingBottom: 12 }}>
          <div style={{ display: 'flex', gap: 8, alignItems: 'center', flexWrap: 'wrap' }}>
            <b>{i.title}</b>
            <Chip tone={SEVERITY_TONE[i.severity] ?? ''}>{t('live.status.severity')} {lbl('severity', i.severity)}</Chip>
            <Chip tone="info">{lbl('incidentStatus', i.status)}</Chip>
          </div>
          {i.summary ? <p style={{ margin: '6px 0 0' }}>{i.summary}</p> : null}
          <div style={{ fontSize: 12, color: 'var(--muted)', marginTop: 4 }}>{scheduled ? t('live.status.scheduledFor') : t('live.status.since')} {fDateTime(i.started_at)}</div>
        </div>
      ))}
    </div>
  );
}

function SessionsPage() {
  const { t } = useTranslation();
  const res = useLoad(() => hub.sessions.portalListSessions(), []);
  const rows: PortalSession[] = res.data ?? [];
  const [busyId, setBusyId] = useState<string | null>(null);
  const [msg, setMsg] = useState<{ tone: Tone; text: string } | null>(null);
  async function close(s: PortalSession) {
    if (!window.confirm(t('live.sessions.confirmClose'))) return;
    setBusyId(s.id);
    setMsg(null);
    try {
      await hub.sessions.portalRevokeSession(s.id);
      setMsg({ tone: 'ok', text: t('live.sessions.closed') });
      res.reload();
    } catch (err) {
      setMsg({ tone: 'danger', text: isProblem(err) ? err.detail || err.title : t('live.sessions.closeFailed') });
    } finally {
      setBusyId(null);
    }
  }
  return (
    <div style={{ display: 'grid', gap: 20 }}>
      <PageHead title={t('live.sessions.title')} lead={t('live.sessions.lead')} />
      {msg ? <Alert tone={msg.tone} title={msg.text} /> : null}
      {res.error ? <Failed error={res.error} onRetry={res.reload} /> : null}
      <Card title={t('live.sessions.card')} icon="shield" sub={res.data ? t('live.sessions.count', { n: rows.length }) : undefined}>
        {res.loading && !res.data ? (
          <Loading inCard />
        ) : !rows.length ? (
          <Empty icon="shield"><b>{t('live.sessions.emptyTitle')}</b>{t('live.sessions.emptyText')}</Empty>
        ) : (
          <Table cols={[{ label: t('live.sessions.colDevice') }, { label: t('live.vps.ip') }, { label: t('live.sessions.colLast') }, { label: '' }]}>
            {rows.map((s) => (
              <tr key={s.id}>
                <td><b>{s.device}</b> {s.is_current ? <Chip tone="ok">{t('live.sessions.current')}</Chip> : null}</td>
                <td className="mono">{s.ip ?? '—'}</td>
                <td>{s.last_activity_at ? new Date(s.last_activity_at).toLocaleString('es-PE', { dateStyle: 'medium', timeStyle: 'short' }) : '—'}</td>
                <td className="r">
                  {s.is_current ? null : (
                    <button className="btn sm" type="button" disabled={busyId === s.id} onClick={() => void close(s)}>
                      {busyId === s.id ? t('live.sessions.closing') : t('live.sessions.close')}
                    </button>
                  )}
                </td>
              </tr>
            ))}
          </Table>
        )}
      </Card>
    </div>
  );
}

function StatusPage() {
  const { t } = useTranslation();
  const res = useLoad(() => hub.monitoring.portalStatus(), []);
  const s = res.data;
  const info = s ? { title: t(`live.platform.${s.status}.title`), text: t(`live.platform.${s.status}.text`), tone: PLATFORM_TONE[s.status] } : null;
  return (
    <div style={{ display: 'grid', gap: 20 }}>
      <PageHead title={t('live.status.title')} lead={t('live.status.lead')} />
      {res.error ? <Failed error={res.error} onRetry={res.reload} /> : null}
      {res.loading && !s ? <Loading /> : null}
      {s && info ? (
        <>
          <Alert tone={info.tone} icon={s.status === 'operational' ? 'check' : 'tri'} title={info.title} text={info.text} />
          <Card title={t('live.status.active')} icon="activity">
            {s.active.length ? <StatusList items={s.active} /> : <Empty icon="check"><b>{t('live.status.allOk')}</b>{t('live.status.noIncidents')}</Empty>}
          </Card>
          <Card title={t('live.status.scheduled')} icon="clock">
            {s.scheduled.length ? <StatusList items={s.scheduled} scheduled /> : <Empty icon="clock"><b>{t('live.status.noMaintTitle')}</b>{t('live.status.noMaintText')}</Empty>}
          </Card>
        </>
      ) : null}
    </div>
  );
}

function RestoresPage({ canCreate }: { canCreate: boolean }) {
  const { t } = useTranslation();
  const res = useLoad(() => hub.monitoring.portalListRestoreRequests({ size: 50 }), []);
  const services = useLoad(() => (canCreate ? hub.services.portalList({ size: 100 }) : Promise.resolve(null)), [canCreate]);
  const policiesRes = useLoad(() => hub.monitoring.portalListBackupPolicies({ size: 100 }), []);
  const runsRes = useLoad(() => hub.monitoring.portalListBackupRuns({ size: 200 }), []);
  const rows: RestoreRequest[] = res.data?.data ?? [];
  const svcRows = services.data?.data ?? [];
  const policies: PortalBackupPolicy[] = policiesRes.data?.data ?? [];
  const runs: PortalBackupRun[] = runsRes.data?.data ?? [];

  const [open, setOpen] = useState(false);
  const [serviceId, setServiceId] = useState('');
  const [kind, setKind] = useState<RestoreTargetKind>('website');
  const [name, setName] = useState('');
  const [point, setPoint] = useState('');
  const [confirm, setConfirm] = useState(false);
  const [busy, setBusy] = useState(false);
  const [msg, setMsg] = useState<{ tone: Tone; text: string } | null>(null);

  // Puntos de restauración reales del servicio elegido (respaldos correctos o parciales).
  const pointOptions = runs.filter((r) => r.service?.id === serviceId && r.started_at && (r.status === 'succeeded' || r.status === 'partial'));

  async function submit(e: React.FormEvent) {
    e.preventDefault();
    if (!serviceId || !name.trim() || !point || !confirm) { setMsg({ tone: 'danger', text: t('live.backups.incomplete') }); return; }
    setBusy(true);
    setMsg(null);
    try {
      await hub.monitoring.portalCreateRestoreRequest({ service_id: serviceId, target_kind: kind, target_name: name.trim(), restore_point_at: new Date(point).toISOString(), overwrite_confirmed: true });
      setMsg({ tone: 'ok', text: t('live.backups.sent') });
      setOpen(false); setServiceId(''); setName(''); setPoint(''); setConfirm(false);
      res.reload();
    } catch (err) {
      setMsg({ tone: 'danger', text: isProblem(err) ? err.detail || err.title : t('live.backups.sendFailed') });
    } finally {
      setBusy(false);
    }
  }

  const cancel = async (r: RestoreRequest) => {
    if (!window.confirm(t('live.backups.confirmCancel', { code: r.code }))) return;
    try { await hub.monitoring.portalCancelRestoreRequest(r.id, r.version); res.reload(); } catch (err) { setMsg({ tone: 'danger', text: isProblem(err) ? err.detail || err.title : t('live.backups.cancelFailed') }); }
  };

  return (
    <div style={{ display: 'grid', gap: 20 }}>
      <PageHead title={t('live.backups.title')} lead={t('live.backups.lead')} />
      {msg ? <Alert tone={msg.tone} text={msg.text} /> : null}
      {res.error ? <Failed error={res.error} onRetry={res.reload} /> : null}

      <Card title={t('live.backups.yours')} icon="archive" sub={policiesRes.data ? t('live.backups.policyCount', { n: policies.length }) : undefined}>
        {policiesRes.loading && !policiesRes.data ? <Loading inCard /> : policiesRes.error ? (
          <Failed error={policiesRes.error} onRetry={policiesRes.reload} />
        ) : !policies.length ? (
          <Empty icon="archive"><b>{t('live.backups.emptyTitle')}</b>{t('live.backups.emptyText')}</Empty>
        ) : (
          <Table cols={[{ label: t('live.services.colService') }, { label: t('live.backups.colWhat') }, { label: t('live.backups.colFreq') }, { label: t('live.backups.colRetention') }, { label: t('live.backups.colLast') }]}>
            {policies.map((p) => (
              <tr key={p.id}>
                <td>{p.service?.label ?? p.service?.code ?? '—'}</td>
                <td>{p.name}{p.encrypted ? <div style={{ fontSize: 12, color: 'var(--muted)' }}>{t('live.backups.encrypted')}</div> : null}</td>
                <td>{lbl('backupFreq', p.frequency)}{!p.is_active ? <div style={{ fontSize: 12, color: 'var(--muted)' }}>{t('live.backups.paused')}</div> : null}</td>
                <td className="num nw">{t('live.backups.days', { n: p.retention_days })}</td>
                <td>{p.last_run ? <><Chip tone={BACKUP_RUN_TONE[p.last_run.status]}>{lbl('backupRun', p.last_run.status)}</Chip><div style={{ fontSize: 12, color: 'var(--muted)' }}>{fDateTime(p.last_run.started_at)} · {fBytes(p.last_run.size_bytes)}</div></> : <span style={{ color: 'var(--muted)' }}>{t('live.backups.noBackups')}</span>}</td>
              </tr>
            ))}
          </Table>
        )}
      </Card>

      {canCreate ? (
        <Card title={t('live.backups.requestTitle')} icon="restore" actions={<button type="button" className="btn sm" onClick={() => setOpen((o) => !o)}>{open ? t('live.common.close') : t('live.backups.newRequest')}</button>}>
          {open ? (
            <form onSubmit={submit} style={{ display: 'grid', gap: 14 }}>
              <FormGrid>
                <Field label={t('live.backups.fService')}>
                  <select className="input" value={serviceId} onChange={(e) => { setServiceId(e.target.value); setPoint(''); }} required>
                    <option value="">{t('live.backups.chooseService')}</option>
                    {svcRows.map((s) => <option key={s.id} value={s.id}>{s.label || s.code}</option>)}
                  </select>
                </Field>
                <Field label={t('live.backups.fWhat')}>
                  <select className="input" value={kind} onChange={(e) => setKind(e.target.value as RestoreTargetKind)}>
                    {RESTORE_KINDS.map((k) => <option key={k} value={k}>{lbl('restoreTarget', k)}</option>)}
                  </select>
                </Field>
                <Field label={t('live.backups.fName')}>
                  <input className="input" value={name} onChange={(e) => setName(e.target.value)} placeholder={t('live.backups.namePlaceholder')} required />
                </Field>
                <Field label={t('live.backups.fPoint')}>
                  {serviceId && pointOptions.length ? (
                    <select className="input" value={point} onChange={(e) => setPoint(e.target.value)} required>
                      <option value="">{t('live.backups.chooseBackup')}</option>
                      {pointOptions.map((r) => <option key={r.id} value={r.started_at ?? ''}>{fDateTime(r.started_at)} · {fBytes(r.size_bytes)} · {lbl('backupRun', r.status)}</option>)}
                    </select>
                  ) : (
                    <>
                      <input className="input" type="datetime-local" value={point} max={nowLocalIso()} onChange={(e) => setPoint(e.target.value)} required />
                      {serviceId ? <small className="sub">{t('live.backups.noPoints')}</small> : null}
                    </>
                  )}
                </Field>
              </FormGrid>
              <label style={{ display: 'flex', gap: 8, alignItems: 'flex-start', fontSize: 14 }}>
                <input type="checkbox" checked={confirm} onChange={(e) => setConfirm(e.target.checked)} />
                <Trans i18nKey="live.backups.overwrite" components={{ b: <b /> }} />
              </label>
              <div><button className="btn primary" disabled={busy}>{busy ? t('live.common.sending') : t('live.backups.submit')}</button></div>
            </form>
          ) : (
            <p style={{ margin: 0, color: 'var(--muted)' }}>{t('live.backups.hint')}</p>
          )}
        </Card>
      ) : null}

      <Card title={t('live.backups.mine')} icon="archive" sub={res.data ? t('live.backups.requestCount', { n: rows.length }) : undefined}>
        {res.loading ? <Loading inCard /> : !rows.length ? (
          <Empty icon="archive"><b>{t('live.backups.noRequestsTitle')}</b>{t('live.backups.noRequestsText')}</Empty>
        ) : (
          <Table cols={[{ label: t('live.common.code') }, { label: t('live.services.colService') }, { label: t('live.backups.colTarget') }, { label: t('live.backups.colPoint') }, { label: t('live.common.status') }, { label: '', right: true }]}>
            {rows.map((r) => (
              <tr key={r.id}>
                <td className="mono">{r.code}{r.ticket ? <div style={{ fontSize: 12, color: 'var(--muted)' }}>{r.ticket.number}</div> : null}</td>
                <td>{r.service?.label ?? r.service?.code ?? '—'}</td>
                <td>{lbl('restoreTarget', r.target_kind)}<div style={{ fontSize: 12, color: 'var(--muted)' }}>{r.target_name}</div></td>
                <td className="num">{fDay(r.restore_point_at)}</td>
                <td><Chip tone={RESTORE_TONE[r.status]}>{lbl('restoreStatus', r.status)}</Chip>{r.rejection_reason ? <div style={{ fontSize: 12, color: 'var(--muted)' }}>{r.rejection_reason}</div> : null}</td>
                <td className="r">{(r.status === 'requested' || r.status === 'approved') ? <button type="button" className="btn sm" onClick={() => void cancel(r)}>{t('live.common.cancel')}</button> : null}</td>
              </tr>
            ))}
          </Table>
        )}
      </Card>
    </div>
  );
}

function InvoicesPage({ openInvoice, go, canPay }: { openInvoice: (id: string) => void; go: (r: LiveRoute) => void; canPay: boolean }) {
  const { t } = useTranslation();
  const [filter, setFilter] = useState<'pend' | 'all'>('pend');
  const [cursor, setCursor] = useState<string | null>(null);
  const res = useLoad(() => hub.billing.portalList({ filter: filter === 'pend' ? { has_balance: 'true' } : {}, sort: '-issue_date', cursor, size: 25 }), [filter, cursor]);
  const rows: Invoice[] = res.data?.data ?? [];
  const meta = res.data?.meta;
  const [sel, setSel] = useState<string[]>([]);
  const [busy, setBusy] = useState(false);
  const [payMsg, setPayMsg] = useState<string | null>(null);
  const isPayable = (i: Invoice) => ['issued', 'partially_paid', 'overdue'].includes(i.status) && i.balance_minor > 0;
  const chosen = rows.filter((i) => sel.includes(i.id) && isPayable(i));
  const currencies = new Set(chosen.map((i) => i.currency));
  const sameCurrency = currencies.size <= 1;
  const total = chosen.reduce((n, i) => n + i.balance_minor, 0);
  const toggle = (id: string) => setSel((s) => (s.includes(id) ? s.filter((x) => x !== id) : [...s, id]));
  const payBatch = async () => {
    setBusy(true);
    setPayMsg(null);
    try {
      const c = await hub.billing.portalStartCardPaymentBatch(chosen.map((i) => i.id), newIdempotencyKey());
      if (!c.redirect_url) throw new Error(t('live.card.noLink'));
      window.location.assign(c.redirect_url);
    } catch (e) {
      setPayMsg(errorText(e));
      setBusy(false);
    }
  };
  return (
    <div style={{ display: 'grid', gap: 20 }}>
      <PageHead
        title={t('live.invoices.title')}
        lead={t('live.invoices.lead')}
        actions={
          <button type="button" className="btn" onClick={() => go('pagar')}>
            <Icon name="receipt" className="sm" /> {t('live.invoices.history')}
          </button>
        }
      />
      <Card>
        <div className="toolbar" style={{ display: 'flex', justifyContent: 'space-between', flexWrap: 'wrap', gap: 10 }}>
          <Seg
            label={t('live.invoices.filter')}
            value={filter}
            options={[
              { id: 'pend', label: t('live.invoices.toPay') },
              { id: 'all', label: t('live.invoices.all') },
            ]}
            onChange={(f) => {
              setFilter(f);
              setCursor(null);
            }}
          />
        </div>
        {res.error ? (
          <CardBody>
            <Failed error={res.error} onRetry={res.reload} />
          </CardBody>
        ) : res.loading ? (
          <Loading inCard />
        ) : !rows.length ? (
          <Empty icon="receipt">
            <b>{filter === 'pend' ? t('live.common.upToDate') : t('live.invoices.emptyTitle')}</b>
            {filter === 'pend' ? t('live.common.noPendingInvoices') : t('live.invoices.emptyText')}
          </Empty>
        ) : (
          <Table cols={[...(canPay ? [{ label: '' }] : []), { label: t('live.common.invoice') }, { label: t('live.invoices.colIssue') }, { label: t('live.common.due') }, { label: t('live.common.total'), right: true }, { label: t('live.common.balance'), right: true }, { label: t('live.common.status') }, { label: t('live.common.action'), right: true }]}>
            {rows.map((i) => (
              <tr key={i.id}>
                {canPay ? (
                  <td>
                    {isPayable(i) ? <input type="checkbox" aria-label={t('live.invoices.select', { number: i.number ?? t('live.invoices.invoiceWord') })} checked={sel.includes(i.id)} onChange={() => toggle(i.id)} /> : null}
                  </td>
                ) : null}
                <td className="nw">
                  <span className="mono" style={{ fontWeight: 700 }}>
                    {i.number}
                  </span>
                  <div className="sub">{lbl('invoiceType', i.type)}</div>
                </td>
                <td className="num">{fDate(i.issue_date)}</td>
                <td className="num">{fDate(i.due_date)}</td>
                <td className="r num">{money(i.total_minor, i.currency)}</td>
                <td className="r num" style={{ fontWeight: 700 }}>
                  {money(i.balance_minor, i.currency)}
                </td>
                <td>
                  <InvChip i={i} />
                </td>
                <td className="r nw">
                  <button type="button" className={`btn sm${i.balance_minor > 0 ? ' primary' : ' ghost'}`} onClick={() => openInvoice(i.id)}>
                    {i.balance_minor > 0 ? t('live.common.viewAndPay') : t('live.common.view')}
                  </button>
                </td>
              </tr>
            ))}
          </Table>
        )}
        {canPay && chosen.length > 0 ? (
          <CardBody style={{ display: 'grid', gap: 8 }}>
            <div style={{ display: 'flex', justifyContent: 'space-between', alignItems: 'center', flexWrap: 'wrap', gap: 10 }}>
              <span>
                <b>{t(chosen.length === 1 ? 'live.invoices.selectedOne' : 'live.invoices.selectedMany', { n: chosen.length })}</b>
                {sameCurrency ? <> · {t('live.invoices.totalLower')} <b>{money(total, chosen[0].currency)}</b></> : null}
              </span>
              <button type="button" className="btn primary" disabled={busy || !sameCurrency} onClick={() => void payBatch()}>
                <Icon name="card" className="sm" /> {busy ? t('live.card.redirecting') : t('live.invoices.paySelected')}
              </button>
            </div>
            {!sameCurrency ? <Alert tone="warn" title={t('live.invoices.sameCurrency')} /> : null}
            {payMsg ? <Alert tone="warn" role="alert" title={payMsg} /> : null}
          </CardBody>
        ) : null}
        <Pager loading={res.loading} prev={meta?.prev_cursor} next={meta?.next_cursor} onPrev={() => setCursor(meta?.prev_cursor ?? null)} onNext={() => setCursor(meta?.next_cursor ?? null)} />
      </Card>
    </div>
  );
}

/** Pop-up de previsualización del comprobante (HTML imprimible del backend) en un iframe del mismo origen. */
function DocPreview({ src, name, onDownload, onClose }: { src: string; name: string; onDownload: () => void; onClose: () => void }) {
  const { t } = useTranslation();
  const ref = useRef<HTMLIFrameElement>(null);
  return (
    <div role="dialog" aria-label={t('live.doc.previewAria', { name })} onClick={onClose} style={{ position: 'fixed', inset: 0, zIndex: 200, background: 'rgba(0,0,0,.5)', display: 'grid', placeItems: 'center', padding: 16 }}>
      <div onClick={(e) => e.stopPropagation()} style={{ background: '#fff', borderRadius: 12, width: 'min(900px, 100%)', height: 'min(92vh, 100%)', display: 'flex', flexDirection: 'column', overflow: 'hidden', boxShadow: '0 20px 60px rgba(0,0,0,.35)' }}>
        <div style={{ display: 'flex', alignItems: 'center', justifyContent: 'space-between', gap: 8, padding: '12px 16px', borderBottom: '1px solid #e5e7eb' }}>
          <b>{t('live.doc.preview')} · {name}</b>
          <button type="button" className="btn ghost" onClick={onClose} aria-label={t('live.common.close')}>✕</button>
        </div>
        <iframe ref={ref} src={src} title={t('live.doc.iframeTitle', { name })} style={{ flex: 1, width: '100%', minHeight: 0, border: 0, background: '#fff' }} />
        <div style={{ display: 'flex', flexWrap: 'wrap', gap: 8, justifyContent: 'flex-end', padding: '12px 16px', borderTop: '1px solid #e5e7eb' }}>
          <button type="button" className="btn" onClick={() => ref.current?.contentWindow?.print()}>{t('live.doc.print')}</button>
          <button type="button" className="btn" onClick={onDownload}>{t('live.doc.download')}</button>
          <button type="button" className="btn primary" onClick={onClose}>{t('live.common.close')}</button>
        </div>
      </div>
    </div>
  );
}

/* ---------- P-PRT-08 Detalle de comprobante, pagos y voucher ---------- */
function InvoicePage({ id, back, canPay }: { id: string; back: () => void; canPay: boolean }) {
  const { t } = useTranslation();
  const res = useLoad(() => hub.billing.portalGet(id), [id]);
  const i = res.data;
  const [msg, setMsg] = useState<string | null>(null);
  const [preview, setPreview] = useState(false);
  const payable = !!i && ['issued', 'partially_paid', 'overdue'].includes(i.status) && i.balance_minor > 0;
  const doc = async () => {
    if (!i) return;
    try {
      download(await hub.billing.portalDocumentPdf(i.id), `${i.number ?? 'comprobante'}.pdf`);
    } catch (e) {
      setMsg(errorText(e));
    }
  };
  return (
    <div style={{ display: 'grid', gap: 20 }}>
      <PageHead
        back={{ label: t('live.invoice.back'), onClick: back }}
        title={i ? `${lbl('invoiceType', i.type)} ${i.number ?? ''}` : t('live.common.invoice')}
        lead={i ? t('live.invoice.lead', { issue: fDate(i.issue_date), due: fDate(i.due_date) }) : undefined}
        actions={
          i ? (
            <span style={{ display: 'inline-flex', gap: 6 }}>
              <button type="button" className="btn" onClick={() => setPreview(true)}>
                <Icon name="eye" className="sm" /> {t('live.invoice.preview')}
              </button>
              <button type="button" className="btn" onClick={() => void doc()}>
                <Icon name="file" className="sm" /> {t('live.doc.download')}
              </button>
            </span>
          ) : null
        }
      />
      {res.error ? <Failed error={res.error} onRetry={res.reload} /> : null}
      {msg ? <Alert tone="warn" role="alert" title={msg} /> : null}
      {preview && i ? <DocPreview src={hub.billing.portalDocumentPath(i.id)} name={i.number ?? 'comprobante'} onDownload={() => void doc()} onClose={() => setPreview(false)} /> : null}
      {i ? (
        <>
          <div className="detail">
            <div className="stack" style={{ display: 'grid', gap: 16 }}>
              <Card
                title={t('live.invoice.detail')}
                icon="receipt"
                actions={
                  <span style={{ display: 'inline-flex', gap: 6 }}>
                    <InvChip i={i} />
                    <Chip outline>{lbl('fiscalStatus', i.fiscal_status)}</Chip>
                  </span>
                }
              >
                <Table cols={[{ label: t('live.invoice.colDesc') }, { label: t('live.invoice.colQty'), right: true }, { label: t('live.common.total'), right: true }]}>
                  {(i.items ?? []).map((l) => (
                    <tr key={l.id}>
                      <td>
                        {l.description}
                        {l.period_start ? (
                          <div className="sub">
                            {t('live.invoice.period')} {fDate(l.period_start)} – {fDate(l.period_end)}
                          </div>
                        ) : null}
                      </td>
                      <td className="r num">{Number(l.quantity).toLocaleString('es-PE')}</td>
                      <td className="r num">{money(l.total_minor, i.currency)}</td>
                    </tr>
                  ))}
                </Table>
              </Card>
              <Card title={t('live.invoice.payments')} icon="wallet">
                {i.payments?.length ? (
                  <Table cols={[{ label: t('live.common.date') }, { label: t('live.common.method') }, { label: t('live.invoice.colOperation') }, { label: t('live.common.status') }, { label: t('live.invoice.colApplied'), right: true }]}>
                    {i.payments.map((p) => (
                      <tr key={p.payment_id}>
                        <td className="num">{fDay(p.received_at)}</td>
                        <td>{p.method ?? '—'}</td>
                        <td className="mono">{p.external_id ?? '—'}</td>
                        <td>
                          <Chip tone={PAY_CHIP(p)}>{paymentLabel(p)}</Chip>
                        </td>
                        <td className="r num">{money(p.amount_minor, i.currency)}</td>
                      </tr>
                    ))}
                  </Table>
                ) : (
                  <Empty>{t('live.invoice.noPayments')}</Empty>
                )}
              </Card>
            </div>
            <div className="stack" style={{ display: 'grid', gap: 16 }}>
              <aside className="card sumbox">
                <h2 className="sec">{t('live.invoice.summary')}</h2>
                <div className="ln">
                  <span>{t('live.invoice.subtotal')}</span>
                  <span className="num">{money(i.subtotal_minor, i.currency)}</span>
                </div>
                <div className="ln">
                  <span>IGV</span>
                  <span className="num">{money(i.tax_minor, i.currency)}</span>
                </div>
                <div className="ln">
                  <span>{t('live.common.total')}</span>
                  <span className="num">{money(i.total_minor, i.currency)}</span>
                </div>
                <div className="ln tot">
                  <span>{t('live.summary.pendingBalance')}</span>
                  <span className="num">{money(i.balance_minor, i.currency)}</span>
                </div>
              </aside>
              {payable && canPay && i.card_payment?.available ? <CardPayBox invoice={i} /> : null}
              {payable && !canPay ? <Note tone="warn">{t('live.invoice.cannotReport')}</Note> : null}
            </div>
          </div>
          {payable && canPay ? <VoucherForm invoice={i} onSent={res.reload} /> : null}
        </>
      ) : res.loading ? (
        <Loading />
      ) : null}
    </div>
  );
}

/* ---------- Pago con tarjeta (Mercado Pago Checkout Pro) ---------- */
const UUID_RE = /^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/i;

/** Retorno desde Mercado Pago: ?card_return=<intento>&payment_id=… (MP envía "null" si no hubo pago). */
function readCardReturn(): { checkout: string; paymentId: string | null } | null {
  const q = new URLSearchParams(window.location.search);
  const checkout = q.get('card_return') ?? '';
  if (!UUID_RE.test(checkout)) return null;
  const raw = q.get('payment_id') ?? q.get('collection_id') ?? '';
  return { checkout, paymentId: /^\d{1,20}$/.test(raw) ? raw : null };
}

function CardPayBox({ invoice }: { invoice: Invoice }) {
  const { t } = useTranslation();
  const [busy, setBusy] = useState(false);
  const [msg, setMsg] = useState<string | null>(null);
  const pay = async () => {
    setBusy(true);
    setMsg(null);
    try {
      const c = await hub.billing.portalStartCardPayment(invoice.id, newIdempotencyKey());
      if (!c.redirect_url) throw new Error(t('live.card.noLink'));
      window.location.assign(c.redirect_url);
    } catch (e) {
      setMsg(errorText(e));
      setBusy(false);
    }
  };
  return (
    <Card title={t('live.card.title')} icon="card">
      <CardBody style={{ display: 'grid', gap: 12 }}>
        <p className="sub" style={{ margin: 0, color: 'var(--muted)', fontSize: 13 }}>
          <Trans i18nKey="live.card.intro" values={{ amount: money(invoice.balance_minor, invoice.currency) }} components={{ b: <b /> }} />
        </p>
        {msg ? <Alert tone="warn" role="alert" title={msg} /> : null}
        <div className="gw" style={{ display: 'flex', gap: 8, alignItems: 'center', fontSize: 12.5, color: 'var(--muted)' }}>
          <Icon name="lock" className="sm" />
          <span>{t('live.card.secure')}</span>
        </div>
        <div>
          <button type="button" className="btn primary" disabled={busy} onClick={() => void pay()}>
            <Icon name="card" className="sm" /> {busy ? t('live.card.redirecting') : t('live.card.pay')}
          </button>
        </div>
      </CardBody>
    </Card>
  );
}

const CARD_RESULT: Record<CardCheckout['status'], { tone: Tone; icon: string }> = {
  approved: { tone: 'info', icon: 'check' },
  pending: { tone: 'warn', icon: 'clock' },
  declined: { tone: 'danger', icon: 'oct' },
  created: { tone: 'warn', icon: 'tri' },
  expired: { tone: 'warn', icon: 'clock' },
  cancelled: { tone: 'warn', icon: 'tri' },
};

function CardReturnPage({ checkoutId, paymentId, close }: { checkoutId: string; paymentId: string | null; close: (invoiceId: string | null) => void }) {
  const { t } = useTranslation();
  // La confirmación (POST, con límite de tasa) se envía una sola vez aunque el efecto corra dos veces (StrictMode);
  // «Actualizar estado» consulta el intento (GET) y «Reintentar» vuelve a confirmar.
  const confirm = useRef<Promise<CardCheckout> | null>(null);
  const res = useLoad(() => (confirm.current ??= hub.billing.portalConfirmCardPayment(checkoutId, paymentId)), [checkoutId, paymentId]);
  const retry = () => {
    confirm.current = null;
    res.reload();
  };
  const refresh = () => {
    confirm.current = hub.billing.portalCardPayment(checkoutId);
    res.reload();
  };
  const c = res.data;
  const r = c ? { ...CARD_RESULT[c.status], title: t(`live.cardResult.${c.status}.title`), text: t(`live.cardResult.${c.status}.text`) } : null;
  return (
    <div style={{ display: 'grid', gap: 20 }}>
      <PageHead title={t('live.card.title')} lead={t('live.card.resultLead')} />
      {res.error ? <Failed error={res.error} onRetry={retry} /> : null}
      {res.loading && !c ? <Loading text={t('live.card.confirming')} /> : null}
      {c && r ? (
        <Card title={r.title} icon="card">
          <CardBody style={{ display: 'grid', gap: 12 }}>
            <Alert tone={r.tone} icon={r.icon} title={r.title} text={`${r.text}${c.message ? ` ${c.message}` : ''}`} />
            <Kv rows={[[t('live.card.amount'), <span className="num">{money(c.amount_minor, c.currency)}</span>], c.surcharge_minor > 0 ? [t('live.card.surcharge'), <span className="num">{money(c.surcharge_minor, c.currency)}</span>] : null]} />
            <span style={{ display: 'flex', gap: 8 }}>
              <button type="button" className="btn primary" onClick={() => close(c.invoice_id)}>
                {t('live.card.viewInvoice')}
              </button>
              {c.status === 'pending' ? (
                <button type="button" className="btn" onClick={refresh}>
                  {t('live.card.refresh')}
                </button>
              ) : null}
            </span>
          </CardBody>
        </Card>
      ) : null}
      {res.error ? (
        <div>
          <button type="button" className="btn" onClick={() => close(null)}>
            {t('live.card.home')}
          </button>
        </div>
      ) : null}
    </div>
  );
}

const ACCEPT = 'application/pdf,image/jpeg,image/png,image/webp';
const MAX_BYTES = 5 * 1024 * 1024;

function VoucherForm({ invoice, onSent }: { invoice: Invoice; onSent: () => void }) {
  const { t } = useTranslation();
  const methods = useLoad(() => hub.billing.portalPaymentMethods(), []);
  const list: PaymentMethodOption[] = methods.data ?? [];
  const [method, setMethod] = useState('');
  const [amount, setAmount] = useState(minorToInput(invoice.balance_minor));
  const [date, setDate] = useState(todayIso());
  const [ref, setRef] = useState('');
  const [file, setFile] = useState<File | null>(null);
  const [errs, setErrs] = useState<Record<string, string>>({});
  const [msg, setMsg] = useState<string | null>(null);
  const [done, setDone] = useState(false);
  const [busy, setBusy] = useState(false);
  const key = useRef(newIdempotencyKey());
  const [progress, setProgress] = useState<number | null>(null);

  useEffect(() => {
    if (!method && list.length) setMethod(list.find((m) => m.kind === 'bank_transfer')?.id ?? list[0].id);
  }, [list, method]);

  const submit = async (e: React.FormEvent) => {
    e.preventDefault();
    const minor = parseMinor(amount);
    const local: Record<string, string> = {};
    if (!method) local.payment_method_id = t('live.voucher.chooseMethod');
    if (!minor) local.amount_minor = t('live.voucher.enterAmount');
    if (!file) local.file = t('live.voucher.attach');
    else if (file.size > MAX_BYTES) local.file = t('live.voucher.tooBig');
    else if (!ACCEPT.split(',').includes(file.type)) local.file = t('live.voucher.badFormat');
    setErrs(local);
    if (Object.keys(local).length || !file || !minor) return;
    setBusy(true);
    setMsg(null);
    setProgress(0);
    try {
      await hub.billing.portalSubmitVoucher(invoice.id, { payment_method_id: method, amount_minor: minor, received_at: date, external_id: ref.trim() || undefined, file }, key.current, setProgress);
      key.current = newIdempotencyKey();
      setDone(true);
      onSent();
    } catch (err) {
      if (isProblem(err) && err.status >= 400 && err.status < 500) key.current = newIdempotencyKey();
      if (isProblem(err)) {
        const fe: Record<string, string> = {};
        for (const [k, v] of Object.entries(err.errors)) if (v[0]) fe[k] = v[0];
        setErrs(fe);
      }
      setMsg(errorText(err));
    } finally {
      setBusy(false);
      setProgress(null);
    }
  };

  if (done) {
    return (
      <Card title={t('live.voucher.title')} icon="file">
        <CardBody style={{ display: 'grid', gap: 10 }}>
          <Alert tone="info" icon="check" title={t('live.voucher.receivedTitle')} text={t('live.voucher.receivedText')} />
          <div>
            <button type="button" className="btn sm" onClick={() => setDone(false)}>
              {t('live.voucher.sendAnother')}
            </button>
          </div>
        </CardBody>
      </Card>
    );
  }

  return (
    <Card title={t('live.voucher.title')} icon="file">
      <form className="card-b" onSubmit={(e) => void submit(e)} noValidate>
        <p className="sub" style={{ marginTop: 0, color: 'var(--muted)', fontSize: 13 }}>
          {t('live.voucher.intro')}{invoice.card_payment?.available ? ` ${t('live.voucher.preferCard')}` : ` ${t('live.voucher.cardSoon')}`}
        </p>
        <FormGrid>
          <Field label={t('live.voucher.fMethod')} error={errs.payment_method_id}>
            <select className="input" value={method} onChange={(e) => setMethod(e.target.value)}>
              {list.map((m) => (
                <option key={m.id} value={m.id}>
                  {m.name}
                </option>
              ))}
            </select>
          </Field>
          <Field label={t('live.voucher.fAmount', { currency: invoice.currency })} error={errs.amount_minor}>
            <input className="input num" inputMode="decimal" value={amount} onChange={(e) => setAmount(e.target.value)} />
          </Field>
          <Field label={t('live.voucher.fDate')} error={errs.received_at}>
            <input className="input" type="date" max={todayIso()} value={date} onChange={(e) => setDate(e.target.value)} />
          </Field>
          <Field label={t('live.voucher.fRef')} error={errs.external_id}>
            <input className="input" maxLength={120} value={ref} onChange={(e) => setRef(e.target.value)} />
          </Field>
          <Field label={t('live.voucher.fFile')} error={errs.file} style={{ gridColumn: '1 / -1' }}>
            <input className="input" type="file" accept={ACCEPT} onChange={(e) => setFile(e.target.files?.[0] ?? null)} />
          </Field>
        </FormGrid>
        {msg ? (
          <div className="err" role="alert" style={{ marginTop: 8 }}>
            {msg}
          </div>
        ) : null}
        {progress !== null ? (
          <div style={{ marginTop: 10 }} role="status" aria-live="polite">
            <progress value={Math.round(progress * 100)} max={100} style={{ width: '100%' }} aria-label={t('live.voucher.progressAria')} />
            <span className="sub">{progress < 1 ? t('live.voucher.uploadingPct', { pct: Math.round(progress * 100) }) : t('live.voucher.processing')}</span>
          </div>
        ) : null}
        <button type="submit" className="btn primary" style={{ marginTop: 12 }} disabled={busy}>
          <Icon name="file" className="sm" /> {busy ? (progress !== null && progress < 1 ? t('live.voucher.uploading', { pct: Math.round(progress * 100) }) : t('live.common.sending')) : t('live.voucher.send')}
        </button>
      </form>
    </Card>
  );
}

/* ---------- P-PRT-09 Pagos y vouchers ---------- */
function PaymentsPage({ go }: { go: (r: LiveRoute) => void }) {
  const { t } = useTranslation();
  const [cursor, setCursor] = useState<string | null>(null);
  const res = useLoad(() => hub.billing.portalPayments({ cursor, size: 25 }), [cursor]);
  const rows: Payment[] = res.data?.data ?? [];
  const meta = res.data?.meta;
  const [msg, setMsg] = useState<string | null>(null);
  const proof = async (p: Payment) => {
    try {
      download(await hub.billing.portalPaymentProof(p.id), `constancia-${p.id.slice(0, 8)}`);
    } catch (e) {
      setMsg(errorText(e));
    }
  };
  return (
    <div style={{ display: 'grid', gap: 20 }}>
      <PageHead back={{ label: t('live.invoice.back'), onClick: () => go('facturas') }} title={t('live.summary.paymentsVouchers')} lead={t('live.payments.lead')} />
      {msg ? <Alert tone="warn" role="alert" title={msg} /> : null}
      <Card title={t('live.payments.history')} icon="wallet">
        {res.error ? (
          <CardBody>
            <Failed error={res.error} onRetry={res.reload} />
          </CardBody>
        ) : res.loading ? (
          <Loading inCard />
        ) : !rows.length ? (
          <Empty icon="wallet">
            <b>{t('live.payments.emptyTitle')}</b>
            {t('live.payments.emptyText')}
          </Empty>
        ) : (
          <Table cols={[{ label: t('live.common.date') }, { label: t('live.common.method') }, { label: t('live.payments.colInvoices') }, { label: t('live.common.status') }, { label: t('live.payments.colAmount'), right: true }, { label: t('live.payments.colProof'), right: true }]}>
            {rows.map((p) => (
              <tr key={p.id}>
                <td className="num">{fDay(p.received_at)}</td>
                <td>
                  {p.payment_method?.name ?? '—'}
                  {p.external_id ? <div className="sub mono">{p.external_id}</div> : null}
                </td>
                <td className="mono">{p.allocations.map((a) => a.invoice_number).filter(Boolean).join(', ') || '—'}</td>
                <td>
                  <Chip tone={PAY_CHIP(p)}>{p.status === 'reported' ? t('live.payments.pendingValidation') : paymentLabel(p)}</Chip>
                  {p.rejection_reason ? <div className="sub">{t('live.payments.reason')} {p.rejection_reason}</div> : null}
                </td>
                <td className="r num" style={{ fontWeight: 700 }}>
                  {money(p.amount_minor, p.currency)}
                </td>
                <td className="r nw">
                  {p.has_proof ? (
                    <button type="button" className="btn sm ghost" onClick={() => void proof(p)}>
                      {t('live.common.view')}
                    </button>
                  ) : (
                    '—'
                  )}
                </td>
              </tr>
            ))}
          </Table>
        )}
        <Pager loading={res.loading} prev={meta?.prev_cursor} next={meta?.next_cursor} onPrev={() => setCursor(meta?.prev_cursor ?? null)} onNext={() => setCursor(meta?.next_cursor ?? null)} />
      </Card>
    </div>
  );
}

/* ---------- P-PRT Soporte y tickets ---------- */
const TICKET_STATUS_TONE: Record<PortalTicketStatus, Tone> = {
  new: 'info', open: 'info', in_progress: 'warn', waiting_customer: 'warn', waiting_provider: 'info', escalated: 'danger', resolved: 'ok', closed: '', reopened: 'warn',
};
const TICKET_TYPES: PortalTicketType[] = ['incident', 'request', 'question', 'billing'];
const TICKET_PRIORITIES: PortalTicketPriority[] = ['critical', 'high', 'medium', 'low'];
const TicketStatusChip = ({ status }: { status: PortalTicketStatus }) => <Chip tone={TICKET_STATUS_TONE[status]}>{lbl('ticketStatus', status)}</Chip>;

function SupportPage({ openTicket }: { openTicket: (id: string) => void }) {
  const { t } = useTranslation();
  const [section, setSection] = useState<'tickets' | 'complaints'>('tickets');
  const [complaintId, setComplaintId] = useState<string | null>(null);
  return <div style={{ display: 'grid', gap: 20 }}>
    <Seg label={t('live.support.sectionAria')} value={section} onChange={(v) => { setSection(v); setComplaintId(null); }} options={[{ id: 'tickets', label: t('live.support.tickets') }, { id: 'complaints', label: t('live.support.complaints') }]} />
    {section === 'tickets' ? <SupportTickets openTicket={openTicket} /> : complaintId
      ? <PortalComplaintPage id={complaintId} back={() => setComplaintId(null)} />
      : <PortalComplaintsPage openComplaint={setComplaintId} />}
  </div>;
}

function SupportTickets({ openTicket }: { openTicket: (id: string) => void }) {
  const { t } = useTranslation();
  const [cursor, setCursor] = useState<string | null>(null);
  const [ticketFilter, setTicketFilter] = useState<'open' | 'closed' | 'all'>('open');
  const [creating, setCreating] = useState(false);
  const [subject, setSubject] = useState('');
  const [type, setType] = useState<PortalTicketType>('question');
  const [priority, setPriority] = useState<PortalTicketPriority | ''>('');
  const [body, setBody] = useState('');
  const [errors, setErrors] = useState<Record<string, string>>({});
  const [msg, setMsg] = useState<string | null>(null);
  const [busy, setBusy] = useState(false);
  const res = useLoad(() => hub.support.portalTickets.list({ size: 25, cursor, state: ticketFilter }), [cursor, ticketFilter]);
  const summaryRes = useLoad(() => hub.support.portalTickets.summary(), []);
  const rows = res.data?.data ?? [];
  const counts = summaryRes.data ?? { all: 0, open: 0, closed: 0 };
  const meta = res.data?.meta;
  const submit = async (e: React.FormEvent) => {
    e.preventDefault(); setBusy(true); setMsg(null); setErrors({});
    try {
      const ticket = await hub.support.portalTickets.create({ subject, type, ...(priority ? { priority } : {}), ...(body.trim() ? { body: body.trim() } : {}) });
      openTicket(ticket.id);
    } catch (err) {
      if (isProblem(err) && err.status === 422) setMsg(t('live.common.reviewFields'));
      else if (isProblem(err) && err.status === 409) { setMsg(t('live.support.changedList')); res.reload(); }
      else setMsg(errorText(err));
      if (isProblem(err)) setErrors(Object.fromEntries(Object.entries(err.errors).map(([k, v]) => [k, v[0] ?? ''])));
    } finally { setBusy(false); }
  };
  return <div style={{ display: 'grid', gap: 20 }}>
    <PageHead title={t('live.support.title')} lead={t('live.support.lead')} actions={<button type="button" className="btn primary" onClick={() => { setCreating((v) => !v); setMsg(null); }}><Icon name="msg" className="sm" /> {creating ? t('live.common.cancel') : t('live.support.create')}</button>} />
    {res.error ? <Failed error={res.error} onRetry={res.reload} /> : null}
    {msg ? <Alert tone="warn" role="alert" title={msg} /> : null}
    {creating ? <Card title={t('live.support.newTicket')} icon="msg"><form className="card-b" onSubmit={(e) => void submit(e)} noValidate>
      <FormGrid>
        <Field label={t('live.support.fSubject')} error={errors.subject}><input className="input" maxLength={500} value={subject} onChange={(e) => setSubject(e.target.value)} /></Field>
        <Field label={t('live.support.fType')} error={errors.type}><select className="input" value={type} onChange={(e) => setType(e.target.value as PortalTicketType)}>{TICKET_TYPES.map((v) => <option key={v} value={v}>{lbl('ticketType', v)}</option>)}</select></Field>
        <Field label={t('live.support.fPriority')} error={errors.priority}><select className="input" value={priority} onChange={(e) => setPriority(e.target.value as PortalTicketPriority | '')}><option value="">{t('live.common.unspecified')}</option>{TICKET_PRIORITIES.map((v) => <option key={v} value={v}>{lbl('priority', v)}</option>)}</select></Field>
      </FormGrid>
      <Field label={t('live.support.fBody')} error={errors.body}><textarea className="input" rows={4} value={body} onChange={(e) => setBody(e.target.value)} /></Field>
      <button className="btn primary" type="submit" disabled={busy}>{busy ? t('live.support.creating') : t('live.support.create')}</button>
    </form></Card> : null}
    <Card title={t('live.support.mine')} icon="msg">
      <div className="card-b" style={{ paddingBottom: 0 }}>
        <Seg label={t('live.support.filterAria')} value={ticketFilter} onChange={(v) => { setTicketFilter(v as typeof ticketFilter); setCursor(null); }} options={[{ id: 'open', label: t('live.support.fOpen', { n: counts.open }) }, { id: 'closed', label: t('live.support.fClosed', { n: counts.closed }) }, { id: 'all', label: t('live.support.fAll', { n: counts.all }) }]} />
      </div>
      {res.loading && !res.data ? <Loading inCard /> : !rows.length ? <Empty icon="msg">{counts.all ? t('live.support.emptyView') : t('live.support.emptyAll')}</Empty> : <Table cols={[{ label: t('live.common.code') }, { label: t('live.support.colSubject') }, { label: t('live.support.fType') }, { label: t('live.support.colPriority') }, { label: t('live.support.colLast') }, { label: t('live.common.status') }, { label: t('live.common.action'), right: true }]}>
        {rows.map((tk) => <tr key={tk.id}><td className="mono nw" style={{ fontWeight: 700 }}>{tk.number}</td><td><b>{tk.subject}</b></td><td>{lbl('ticketType', tk.type)}</td><td><Chip tone={tk.priority === 'critical' || tk.priority === 'high' ? 'danger' : tk.priority === 'medium' ? 'info' : ''}>{lbl('priority', tk.priority)}</Chip></td><td className="nw">{fDay(tk.updated_at)}</td><td><TicketStatusChip status={tk.status} /></td><td className="r nw"><button type="button" className="btn sm primary" onClick={() => openTicket(tk.id)}>{t('live.support.viewThread')}</button></td></tr>)}
      </Table>}
      <Pager loading={res.loading} prev={meta?.prev_cursor} next={meta?.next_cursor} onPrev={() => setCursor(meta?.prev_cursor ?? null)} onNext={() => setCursor(meta?.next_cursor ?? null)} />
    </Card>
  </div>;
}

function SupportTicketPage({ id, back }: { id: string; back: () => void }) {
  const { t } = useTranslation();
  const res = useLoad(() => hub.support.portalTickets.get(id), [id]);
  const [body, setBody] = useState('');
  const [msg, setMsg] = useState<string | null>(null);
  const [busy, setBusy] = useState(false);
  const [errors, setErrors] = useState<Record<string, string>>({});
  const [attachmentError, setAttachmentError] = useState<string | null>(null);
  const [uploading, setUploading] = useState(false);
  const fileInput = useRef<HTMLInputElement>(null);
  const ticket: PortalTicket | null = res.data;
  const formatTicketDate = (value: string) => new Date(value).toLocaleString('es-PE', { dateStyle: 'medium', timeStyle: 'short' });
  const formatFileSize = (bytes: number) => bytes < 1024 * 1024 ? `${Math.max(1, Math.round(bytes / 1024))} KB` : `${(bytes / (1024 * 1024)).toFixed(1)} MB`;
  const openAttachment = async (attachment: PortalTicketAttachment) => {
    setAttachmentError(null);
    try {
      const f = await hub.portalFiles.get(attachment.id);
      if (f.url) window.open(f.url, '_blank', 'noopener');
      else setAttachmentError(t('live.ticket.openFailed'));
    } catch (err) { setAttachmentError(errorText(err)); }
  };
  const uploadAttachment = async (file?: File) => {
    if (!file || !ticket) return;
    setAttachmentError(null);
    if (file.size > 5 * 1024 * 1024) {
      setAttachmentError(t('live.ticket.tooBig'));
      if (fileInput.current) fileInput.current.value = '';
      return;
    }
    setUploading(true);
    try { await hub.portalFiles.upload(file, 'ticket', ticket.id); res.reload(); }
    catch (err) { setAttachmentError(errorText(err)); }
    finally { setUploading(false); if (fileInput.current) fileInput.current.value = ''; }
  };
  const submit = async (e: React.FormEvent) => {
    e.preventDefault(); setBusy(true); setMsg(null); setErrors({});
    try { await hub.support.portalTickets.addMessage(id, { body }); setBody(''); setMsg(t('live.ticket.sent')); res.reload(); }
    catch (err) {
      if (isProblem(err) && err.status === 422) setMsg(t('live.common.reviewFields'));
      else if (isProblem(err) && err.status === 409) { setMsg(t('live.ticket.changed')); res.reload(); }
      else setMsg(errorText(err));
      if (isProblem(err)) setErrors(Object.fromEntries(Object.entries(err.errors).map(([k, v]) => [k, v[0] ?? ''])));
    } finally { setBusy(false); }
  };
  return <div style={{ display: 'grid', gap: 20 }}>
    <PageHead back={{ label: t('live.ticket.back'), onClick: back }} title={ticket?.subject ?? t('live.ticket.fallback')} lead={ticket ? t('live.ticket.lead', { number: ticket.number, date: fDay(ticket.created_at) }) : undefined} actions={ticket ? <><Chip tone={ticket.priority === 'critical' || ticket.priority === 'high' ? 'danger' : 'info'}>{t('live.ticket.priority')} {lbl('priority', ticket.priority)}</Chip><TicketStatusChip status={ticket.status} /></> : undefined} />
    {res.error ? <Failed error={res.error} onRetry={res.reload} /> : null}
    {msg ? <Alert tone={msg === t('live.ticket.sent') ? 'info' : 'warn'} role="alert" title={msg} /> : null}
    {res.loading && !ticket ? <Loading /> : null}
    {ticket ? <div className="tk-detail">
      <div style={{ display: 'grid', gap: 16, minWidth: 0 }}>
        <Card title={t('live.ticket.conversation')} icon="msg" sub={t('live.ticket.messageCount', { n: ticket.messages.length })}>
          {ticket.messages.length ? <div className="card-b" style={{ padding: '16px 18px' }}><ul className="thread">{ticket.messages.map((m) => {
            const isCustomer = m.author !== 'Soporte';
            return <li key={m.id} className={`msg ${isCustomer ? 'cliente' : 'agente'}`}><div className="mh"><span className="av" aria-hidden="true">{isCustomer ? 'T' : <Icon name="msg" className="sm" />}</span><b>{isCustomer ? t('live.ticket.you') : t('live.ticket.support')}</b><span className={`chip ${isCustomer ? 'outline' : 'info'}`}>{isCustomer ? t('live.ticket.customer') : t('live.ticket.team')}</span><time>{formatTicketDate(m.created_at)}</time></div><p style={{ whiteSpace: 'pre-wrap' }}>{m.body}</p></li>;
          })}</ul></div> : <CardBody><Empty>{t('live.ticket.noMessages')}</Empty></CardBody>}
          <form className="composer" onSubmit={(e) => void submit(e)} noValidate>
            <Field label={t('live.ticket.reply')} error={errors.body}><textarea className="input" rows={4} value={body} onChange={(e) => setBody(e.target.value)} placeholder={t('live.ticket.replyPlaceholder')} /></Field>
            <input ref={fileInput} type="file" hidden accept="image/jpeg,image/png,image/webp,application/pdf" aria-label={t('live.ticket.pickAria')} onChange={(e) => void uploadAttachment(e.target.files?.[0])} />
            <div className="comp-tools"><button className="btn sm" type="button" disabled={uploading} onClick={() => fileInput.current?.click()}><Icon name="file" className="sm" /> {t('live.ticket.attach')}</button>{uploading ? <span role="status" className="sub">{t('live.ticket.uploading')}</span> : null}<span className="sub">{t('live.ticket.attachHint')}</span></div>
            {attachmentError ? <p role="alert" style={{ color: 'var(--danger-text)', margin: 0 }}>{attachmentError}</p> : null}
            <div style={{ display: 'flex', justifyContent: 'space-between', alignItems: 'center', flexWrap: 'wrap', gap: 10 }}><span className="sub">{t('live.ticket.avgResponse')}</span><button type="submit" className="btn primary" disabled={busy}><Icon name="check" className="sm" /> {busy ? t('live.common.sending') : t('live.ticket.sendReply')}</button></div>
          </form>
        </Card>
        <Card title={t('live.ticket.attachments')} icon="file" sub={t('live.ticket.fileCount', { n: ticket.attachments?.length ?? 0 })}>
          {ticket.attachments?.length ? <div className="card-b" style={{ display: 'grid', gap: 10 }}>{ticket.attachments.map((a) => <div key={a.id} style={{ display: 'flex', alignItems: 'center', gap: 10, minWidth: 0 }}><Icon name="file" /><button type="button" className="btn sm ghost" onClick={() => void openAttachment(a)} style={{ minWidth: 0, overflow: 'hidden' }}><span style={{ overflow: 'hidden', textOverflow: 'ellipsis', whiteSpace: 'nowrap', minWidth: 0 }}>{a.original_name}</span></button><span className="sub nw">{formatFileSize(a.size_bytes)}</span></div>)}</div> : <CardBody><Empty icon="file">{t('live.ticket.noAttachments')}</Empty></CardBody>}
        </Card>
      </div>
      <aside style={{ display: 'grid', gap: 16 }}>
        <Card title={t('live.ticket.caseDetails')} icon="info"><CardBody style={{ display: 'grid', gap: 12 }}><Kv rows={[[t('live.support.fType'), lbl('ticketType', ticket.type)], [t('live.support.colPriority'), lbl('priority', ticket.priority)], [t('live.common.status'), lbl('ticketStatus', ticket.status)], [t('live.ticket.lastUpdate'), formatTicketDate(ticket.updated_at)], [t('live.ticket.channel'), t('live.ticket.channelWeb')]]} /><Note tone="warn">{t('live.ticket.sla')}</Note></CardBody></Card>
        <div className="card" style={{ background: 'var(--surface-2)' }}><div className="card-b" style={{ padding: '14px 18px', fontSize: 12.5, color: 'var(--muted)' }}><strong style={{ color: 'var(--text)', display: 'block', marginBottom: 4 }}>{t('live.ticket.urgentTitle')}</strong>{t('live.ticket.urgentText')}</div></div>
      </aside>
    </div> : null}
  </div>;
}

const COMPLAINT_TYPES: PortalComplaintType[] = ['claim', 'grievance'];
const COMPLAINT_STATUS_TONES: Record<PortalComplaintStatus, Tone> = { received: 'info', in_progress: 'warn', answered: 'ok', closed: '' };
const COMPLAINT_STATUS_CHIP = ({ status }: { status: PortalComplaintStatus }) => <Chip tone={COMPLAINT_STATUS_TONES[status]}>{lbl('complaintStatus', status)}</Chip>;

function PortalComplaintsPage({ openComplaint }: { openComplaint: (id: string) => void }) {
  const { t } = useTranslation();
  const [cursor, setCursor] = useState<string | null>(null);
  const [creating, setCreating] = useState(false);
  const [type, setType] = useState<PortalComplaintType>('claim');
  const [serviceId, setServiceId] = useState('');
  const [serviceDescription, setServiceDescription] = useState('');
  const [detail, setDetail] = useState('');
  const [consumerRequest, setConsumerRequest] = useState('');
  const [amount, setAmount] = useState('');
  const [currency, setCurrency] = useState<PortalComplaintCurrency>('PEN');
  const [errors, setErrors] = useState<Record<string, string>>({});
  const [msg, setMsg] = useState<string | null>(null);
  const [busy, setBusy] = useState(false);
  const res = useLoad(() => hub.support.portalComplaints.list({ size: 25, cursor }), [cursor]);
  const servicesRes = useLoad(() => hub.services.portalList({ size: 100 }), []);
  const services = servicesRes.data?.data ?? [];
  const rows = res.data?.data ?? [];
  const meta = res.data?.meta;
  const submit = async (e: React.FormEvent) => {
    e.preventDefault(); setBusy(true); setMsg(null); setErrors({});
    const local: Record<string, string> = {};
    const amountMinor = amount.trim() ? parseMinor(amount) : null;
    if (!serviceId && !serviceDescription.trim()) local.service_description = t('live.complaints.errService');
    if (amount.trim() && amountMinor === null) local.amount_minor = t('live.complaints.errAmount');
    if (!detail.trim()) local.detail = t('live.complaints.errDetail');
    if (!consumerRequest.trim()) local.consumer_request = t('live.complaints.errRequest');
    if (Object.keys(local).length) { setErrors(local); setMsg(t('live.common.reviewFields')); setBusy(false); return; }
    const input: PortalComplaintInput = { complaint_type: type, ...(serviceId ? { service_id: serviceId } : { service_description: serviceDescription.trim() }), ...(amountMinor !== null ? { amount_minor: amountMinor, currency } : {}), detail: detail.trim(), consumer_request: consumerRequest.trim() };
    try {
      const complaint = await hub.support.portalComplaints.create(input);
      setCreating(false); openComplaint(complaint.id);
    } catch (err) {
      if (isProblem(err) && err.status === 422) setMsg(t('live.complaints.registerFailed'));
      else if (isProblem(err) && err.status === 409) { setMsg(t('live.complaints.changedList')); res.reload(); }
      else setMsg(errorText(err));
      if (isProblem(err)) setErrors(Object.fromEntries(Object.entries(err.errors).map(([k, v]) => [k, v[0] ?? ''])));
    } finally { setBusy(false); }
  };
  return <div style={{ display: 'grid', gap: 20 }}>
    <PageHead title={t('live.complaints.title')} lead={t('live.complaints.lead')} actions={<button type="button" className="btn primary" onClick={() => { setCreating((v) => !v); setMsg(null); }}><Icon name="plus" className="sm" /> {creating ? t('live.common.cancel') : t('live.complaints.register')}</button>} />
    {res.error ? <Failed error={res.error} onRetry={res.reload} /> : null}
    {msg ? <Alert tone="warn" role="alert" title={msg} /> : null}
    {creating ? <Card title={t('live.complaints.formTitle')} icon="msg"><form className="card-b" onSubmit={(e) => void submit(e)} noValidate>
      <Note tone="warn">{t('live.complaints.note')}</Note>
      <FormGrid>
        <Field label={t('live.complaints.fType')} error={errors.complaint_type}><select className="input" value={type} onChange={(e) => setType(e.target.value as PortalComplaintType)}>{COMPLAINT_TYPES.map((v) => <option key={v} value={v}>{lbl('complaintType', v)}</option>)}</select></Field>
        <Field label={t('live.complaints.fService')}><select className="input" value={serviceId} onChange={(e) => setServiceId(e.target.value)}><option value="">{t('live.complaints.otherService')}</option>{services.map((s) => <option key={s.id} value={s.id}>{s.code} · {s.label}</option>)}</select>{servicesRes.error ? <small className="sub">{t('live.complaints.servicesFailed')}</small> : null}</Field>
      </FormGrid>
      {!serviceId ? <Field label={t('live.complaints.fServiceDesc')} error={errors.service_description}><input className="input" maxLength={1000} value={serviceDescription} onChange={(e) => setServiceDescription(e.target.value)} /></Field> : null}
      <Field label={t('live.complaints.fDetail')} error={errors.detail}><textarea className="input" rows={5} value={detail} onChange={(e) => setDetail(e.target.value)} /></Field>
      <Field label={t('live.complaints.fRequest')} error={errors.consumer_request}><textarea className="input" rows={3} value={consumerRequest} onChange={(e) => setConsumerRequest(e.target.value)} /></Field>
      <FormGrid><Field label={t('live.complaints.fAmount')} error={errors.amount_minor}><input className="input" inputMode="decimal" placeholder="0.00" value={amount} onChange={(e) => setAmount(e.target.value)} /></Field><Field label={t('live.complaints.fCurrency')}><select className="input" value={currency} onChange={(e) => setCurrency(e.target.value as PortalComplaintCurrency)}><option value="PEN">{t('live.complaints.pen')}</option><option value="USD">{t('live.complaints.usd')}</option></select></Field></FormGrid>
      <button className="btn primary" type="submit" disabled={busy}>{busy ? t('live.complaints.registering') : t('live.complaints.register')}</button>
    </form></Card> : null}
    <Card title={t('live.complaints.mine')} icon="msg">
      {res.loading && !res.data ? <Loading inCard /> : !rows.length ? <Empty icon="msg">{t('live.complaints.empty')}</Empty> : <Table cols={[{ label: t('live.common.code') }, { label: t('live.complaints.colType') }, { label: t('live.common.status') }, { label: t('live.complaints.colReceived') }, { label: t('live.common.due') }, { label: t('live.common.action'), right: true }]}>
        {rows.map((c) => <tr key={c.id}><td className="mono nw">{c.code}</td><td>{lbl('complaintType', c.complaint_type)}</td><td><COMPLAINT_STATUS_CHIP status={c.status} /></td><td className="nw">{fDay(c.received_at)}</td><td className="nw">{fDate(c.due_at)}</td><td className="r nw"><button type="button" className="btn sm" onClick={() => openComplaint(c.id)}>{t('live.complaints.viewDetail')}</button></td></tr>)}
      </Table>}
      <Pager loading={res.loading} prev={meta?.prev_cursor} next={meta?.next_cursor} onPrev={() => setCursor(meta?.prev_cursor ?? null)} onNext={() => setCursor(meta?.next_cursor ?? null)} />
    </Card>
  </div>;
}

function PortalComplaintPage({ id, back }: { id: string; back: () => void }) {
  const { t } = useTranslation();
  const res = useLoad(() => hub.support.portalComplaints.get(id), [id]);
  const complaint: PortalComplaint | null = res.data;
  return <div style={{ display: 'grid', gap: 20 }}>
    <PageHead back={{ label: t('live.complaint.back'), onClick: back }} title={complaint?.code ?? t('live.complaint.fallback')} lead={complaint ? t('live.complaint.registeredOn', { date: fDay(complaint.received_at) }) : undefined} actions={complaint ? <COMPLAINT_STATUS_CHIP status={complaint.status} /> : undefined} />
    {res.error ? <Failed error={res.error} onRetry={res.reload} /> : null}
    {res.loading && !complaint ? <Loading /> : null}
    {complaint ? <>
      <Alert tone="info" title={t('live.complaint.sheet', { code: complaint.code })} text={t('live.complaint.sheetText')} />
      <Card title={t('live.complaint.detail')} icon="msg"><CardBody><Kv rows={[[t('live.common.code'), complaint.code], [t('live.complaints.colType'), lbl('complaintType', complaint.complaint_type)], [t('live.common.status'), lbl('complaintStatus', complaint.status)], [t('live.complaints.colReceived'), fDay(complaint.received_at)], [t('live.complaint.deadline'), fDate(complaint.due_at)], [t('live.complaints.colService'), complaint.service_description], [t('live.complaint.amount'), complaint.amount_minor !== null && complaint.currency ? money(complaint.amount_minor, complaint.currency) : t('live.complaint.notIndicated')], [t('live.complaints.fDetail').replace(' *', ''), complaint.detail], [t('live.complaints.fRequest').replace(' *', ''), complaint.consumer_request]]} /></CardBody></Card>
      <Card title={t('live.complaint.responses')} icon="msg">{complaint.responses.length ? <div className="card-b" style={{ display: 'grid', gap: 14 }}>{complaint.responses.map((response, index) => <article key={`${response.sent_at}-${index}`} style={{ border: '1px solid var(--border)', borderRadius: 10, padding: 14 }}><div style={{ display: 'flex', justifyContent: 'space-between', gap: 12, flexWrap: 'wrap' }}><b>{response.is_final ? t('live.complaint.final') : t('live.complaint.official')}</b><time className="sub">{new Date(response.sent_at).toLocaleString('es-PE')}</time></div><p style={{ whiteSpace: 'pre-wrap', marginBottom: 0 }}>{response.body}</p></article>)}</div> : <CardBody><Empty>{t('live.complaint.noResponses')}</Empty></CardBody>}</Card>
    </> : null}
  </div>;
}

/* ---------- P-PRT Perfil, contactos y seguridad ---------- */
const CONTACT_ROLES: ContactRole[] = ['billing', 'administrative', 'technical', 'authorized'];
const CONSENT_CHANNELS: Array<PortalConsentInput['channel']> = ['all', 'email', 'whatsapp', 'sms', 'phone'];

function ProfilePage() {
  const { t } = useTranslation();
  const res = useLoad(() => hub.customers.portalAccount(), []);
  const a = res.data;
  const [form, setForm] = useState<PortalCustomerInput | null>(null);
  const [errors, setErrors] = useState<Record<string, string>>({});
  const [msg, setMsg] = useState<string | null>(null);
  const [busy, setBusy] = useState(false);
  useEffect(() => { if (a) setForm({ version: a.version, legal_name: a.legal_name, trade_name: a.trade_name, tax_id_type: a.tax_id_type, tax_id: a.tax_id, address: a.address, email: a.email, phone: a.phone, locale: a.locale, timezone: a.timezone }); }, [a]);
  // Se guarda el texto tal cual (el backend convierte "" → null en los campos opcionales);
  // nulificar aquí dejaba el input no controlado y mandaba null en campos requeridos.
  const set = (key: keyof PortalCustomerInput, value: string) => setForm((f) => f ? { ...f, [key]: value } as PortalCustomerInput : f);
  const submit = async (e: React.FormEvent) => {
    e.preventDefault(); if (!form) return;
    setBusy(true); setMsg(null); setErrors({});
    try { await hub.customers.portalUpdateAccount(form); setMsg(t('live.profile.saved')); res.reload(); }
    catch (err) { if (isProblem(err) && err.status === 422) setMsg(t('live.common.reviewFields')); else if (isProblem(err) && err.status === 409) { setMsg(t('live.profile.conflict')); res.reload(); } else setMsg(errorText(err)); if (isProblem(err)) setErrors(Object.fromEntries(Object.entries(err.errors).map(([k, v]) => [k, v[0] ?? '']))) }
    finally { setBusy(false); }
  };
  return <div style={{ display: 'grid', gap: 20 }}>
    <PageHead title={t('live.profile.title')} lead={t('live.profile.lead')} />
    {res.error ? <Failed error={res.error} onRetry={res.reload} /> : null}{msg ? <Alert tone={msg === t('live.profile.saved') ? 'info' : 'warn'} role="alert" title={msg} /> : null}
    {!a && res.loading ? <Loading /> : null}
    {a && form ? <Card title={t('live.profile.account')} icon="building" actions={<Chip outline>{a.code}</Chip>}><form className="card-b" onSubmit={(e) => void submit(e)} noValidate>
      <FormGrid>
        <Field label={t('live.profile.fLegal')} error={errors.legal_name}><input className="input" value={form.legal_name} onChange={(e) => set('legal_name', e.target.value)} /></Field>
        <Field label={t('live.profile.fTrade')} error={errors.trade_name}><input className="input" value={form.trade_name ?? ''} onChange={(e) => set('trade_name', e.target.value)} /></Field>
        <Field label={t('live.profile.fDocType')} error={errors.tax_id_type}><select className="input" value={form.tax_id_type ?? ''} onChange={(e) => set('tax_id_type', e.target.value)}><option value="">{t('live.common.unspecified')}</option>{['ruc','dni','ce','passport','foreign_tax_id','other'].map((v) => <option key={v} value={v}>{lbl('docType', v)}</option>)}</select></Field>
        <Field label={t('live.profile.fDocNumber')} error={errors.tax_id}><input className="input" value={form.tax_id ?? ''} onChange={(e) => set('tax_id', e.target.value)} /></Field>
        <Field label={t('live.profile.fAddress')} error={errors.address}><input className="input" value={form.address ?? ''} onChange={(e) => set('address', e.target.value)} /></Field>
        <Field label={t('live.common.email')} error={errors.email}><input className="input" type="email" value={form.email ?? ''} onChange={(e) => set('email', e.target.value)} /></Field>
        <Field label={t('live.common.phone')} error={errors.phone}><input className="input" value={form.phone ?? ''} onChange={(e) => set('phone', e.target.value)} /></Field>
        <Field label={t('live.common.language')} error={errors.locale}><select className="input" value={form.locale ?? 'es'} onChange={(e) => set('locale', e.target.value)}><option value="es">{t('live.common.spanish')}</option><option value="en">{t('live.common.english')}</option></select></Field>
        <Field label={t('live.profile.fTimezone')} error={errors.timezone}><input className="input" value={form.timezone ?? ''} onChange={(e) => set('timezone', e.target.value)} /></Field>
      </FormGrid>
      <div className="ro-block">
        <span className="ro-cap">{t('live.profile.billingConfig')}</span>
        <Kv cols="180px 1fr" rows={[
          [t('live.profile.country'), lbl('country', a.country)],
          [t('live.profile.currency'), lbl('currency', a.currency)],
          [t('live.profile.taxTreatment'), lbl('taxTreatment', a.tax_treatment)],
          [t('live.profile.invoicing'), lbl('consolidation', a.invoice_consolidation)],
        ]} />
      </div>
      <button className="btn primary" type="submit" disabled={busy} style={{ marginTop: 18 }}>{busy ? t('live.common.saving') : t('live.profile.saveChanges')}</button>
    </form></Card> : null}
  </div>;
}


function ContactsPage({ canGrant, canRevoke }: { canGrant: boolean; canRevoke: boolean }) {
  const { t } = useTranslation();
  const [granting, setGranting] = useState<PortalContact | null>(null); const [grantRole, setGrantRole] = useState<PortalRole>('customer_user');
  const [linkInfo, setLinkInfo] = useState<{ name: string; link: string; hours: number } | null>(null);
  const res = useLoad(() => hub.customers.portalContacts(), []);
  const consentRes = useLoad(() => hub.customers.portalConsents(), []);
  const [editing, setEditing] = useState<PortalContact | null>(null);
  const [name, setName] = useState(''); const [email, setEmail] = useState(''); const [phone, setPhone] = useState(''); const [whatsapp, setWhatsapp] = useState(''); const [locale, setLocale] = useState<'es'|'en'>('es'); const [roles, setRoles] = useState<ContactRole[]>([]);
  const [errors, setErrors] = useState<Record<string,string>>({}); const [msg, setMsg] = useState<string|null>(null); const [busy, setBusy] = useState(false);
  const rows: PortalContact[] = res.data ?? []; const allowed = consentRes.data?.marketing_allowed_channels ?? [];
  const reset = () => { setEditing(null); setName(''); setEmail(''); setPhone(''); setWhatsapp(''); setLocale('es'); setRoles([]); setErrors({}); };
  const beginEdit = (c: PortalContact) => { setEditing(c); setName(c.name); setEmail(c.email ?? ''); setPhone(c.phone ?? ''); setWhatsapp(c.whatsapp ?? ''); setLocale((c.locale === 'en' ? 'en' : 'es')); setRoles(c.roles ?? []); setErrors({}); };
  const submit = async (e: React.FormEvent) => { e.preventDefault(); setBusy(true); setMsg(null); setErrors({}); const input: ContactInput = { name, email: email || null, phone: phone || null, whatsapp: whatsapp || null, locale, roles };
    try { if (editing) await hub.customers.portalUpdateContact(editing.id, editing.version, input); else await hub.customers.portalCreateContact(input); reset(); setMsg(t('live.contacts.saved')); res.reload(); }
    catch (err) { if (isProblem(err) && err.status === 422) setMsg(t('live.common.reviewFields')); else if (isProblem(err) && err.status === 409) { setMsg(t('live.contacts.changed')); reset(); res.reload(); } else setMsg(errorText(err)); if (isProblem(err)) setErrors(Object.fromEntries(Object.entries(err.errors).map(([k,v])=>[k,v[0] ?? '']))); }
    finally { setBusy(false); }
  };
  const remove = async (c: PortalContact) => { if (!window.confirm(t('live.contacts.confirmDelete', { name: c.name }))) return; setMsg(null); try { await hub.customers.portalDeleteContact(c.id); setMsg(t('live.contacts.deleted')); res.reload(); } catch (err) { setMsg(isProblem(err) && err.status === 409 ? t('live.contacts.cannotDelete') : errorText(err)); res.reload(); } };
  const access = async (run: () => Promise<unknown>, ok: string) => { setMsg(null); setLinkInfo(null); try { await run(); setMsg(ok); } catch (err) { setMsg(isProblem(err) && err.status === 409 ? (err.code === 'already_activated' ? t('live.contacts.alreadyActivatedLong') : isProblem(err) && err.code === 'cannot_revoke_self' ? t('live.contacts.cannotRevokeSelf') : t('live.contacts.stateChanged')) : isProblem(err) && err.status === 422 ? t('live.contacts.grantFailed') : errorText(err)); } finally { res.reload(); } };
  const confirmGrant = () => { const c = granting; if (!c) return; setGranting(null); void access(() => hub.customers.portalGrantAccess(c.id, grantRole), t('live.contacts.invited', { email: c.email })); };
  const changeRole = (c: PortalContact) => { const to: PortalRole = c.portal_role === 'customer_admin' ? 'customer_user' : 'customer_admin'; if (window.confirm(t('live.contacts.confirmRole', { name: c.name, from: lbl('accessRole', c.portal_role ?? 'customer_user'), to: lbl('accessRole', to) }))) void access(() => hub.customers.portalChangeAccessRole(c.id, to), t('live.contacts.roleChanged', { name: c.name, role: lbl('accessRole', to) })); };
  const revokeAccess = (c: PortalContact) => { if (window.confirm(t('live.contacts.confirmRevoke', { name: c.name }))) void access(() => hub.customers.portalRevokeAccess(c.id), t('live.contacts.revoked', { name: c.name })); };
  const resend = (c: PortalContact) => void access(() => hub.customers.portalResendInvitation(c.id), t('live.contacts.resent', { email: c.email }));
  const inviteLink = async (c: PortalContact) => { setMsg(null); try { const l = await hub.customers.portalInvitationLink(c.id); setLinkInfo({ name: c.name, link: l.link, hours: l.expires_hours }); } catch (err) { setMsg(isProblem(err) && err.code === 'already_activated' ? t('live.contacts.alreadyActivated') : errorText(err)); } };
  const [consentBusy, setConsentBusy] = useState(false);
  const consent = async (channel: PortalConsentInput['channel'], granted: boolean) => { setMsg(null); setConsentBusy(true); try { await hub.customers.portalRecordConsent({ channel, granted }); consentRes.reload(); } catch (err) { setMsg(isProblem(err) && err.status === 422 ? t('live.common.reviewFields') : isProblem(err) && err.status === 409 ? t('live.contacts.consentChanged') : errorText(err)); consentRes.reload(); } finally { setConsentBusy(false); } };
  return <div style={{ display:'grid', gap:20 }}><PageHead title={t('live.contacts.title')} lead={t('live.contacts.lead')} />
    {msg ? <Alert tone="warn" role="alert" title={msg} /> : null}{res.error ? <Failed error={res.error} onRetry={res.reload} /> : null}
    <Card title={t('live.contacts.card')} icon="users" actions={<button className="btn sm" type="button" onClick={reset}>{t('live.contacts.new')}</button>}>
      {res.loading && !res.data ? <Loading inCard /> : !rows.length ? <Empty icon="users">{t('live.contacts.empty')}</Empty> : <Table cols={[{label:t('live.contacts.colName')}, {label:t('live.common.email')}, {label:t('live.common.phone')}, {label:t('live.contacts.colRoles')}, {label:t('live.contacts.colAccess')}, {label:t('live.contacts.colActions'),right:true}]}>{rows.map(c => <tr key={c.id}><td>{c.name}{c.is_primary ? <div className="sub">{t('live.contacts.primary')}</div> : null}</td><td>{c.email ?? '—'}</td><td>{c.phone ?? '—'}</td><td>{c.roles.map(r => lbl('contactRole', r)).join(', ') || '—'}</td><td>{c.portal_role ? <>{lbl('accessRole', c.portal_role)}<div className="sub">{c.portal_activated ? t('live.contacts.withAccess') : t('live.contacts.pendingInvite')}</div></> : t('live.contacts.noAccess')}{c.is_self ? <div className="sub">{t('live.contacts.you')}</div> : null}</td><td className="r nw"><button className="btn sm ghost" type="button" onClick={() => beginEdit(c)}>{t('live.contacts.edit')}</button> {canGrant && !c.portal_role && c.email ? <button className="btn sm ghost" type="button" onClick={() => { setGranting(c); setGrantRole('customer_user'); }}>{t('live.contacts.grant')}</button> : null}{canGrant && c.portal_role && !c.is_self ? <button className="btn sm ghost" type="button" onClick={() => changeRole(c)}>{t('live.contacts.changeRole')}</button> : null}{canGrant && c.portal_role && !c.portal_activated ? <> <button className="btn sm ghost" type="button" onClick={() => resend(c)}>{t('live.contacts.resend')}</button> <button className="btn sm ghost" type="button" onClick={() => void inviteLink(c)}>{t('live.contacts.copyLink')}</button></> : null}{canRevoke && c.portal_role && !c.is_self ? <button className="btn sm ghost" type="button" onClick={() => revokeAccess(c)}>{t('live.contacts.revoke')}</button> : null} {!c.portal_role ? <button className="btn sm ghost" type="button" onClick={() => void remove(c)}>{t('live.contacts.delete')}</button> : null}</td></tr>)}</Table>}
      <CardBody>{granting ? <Note tone="warn"><b>{t('live.contacts.grantTitle', { name: granting.name })}</b><div style={{display:'flex',gap:10,alignItems:'center',flexWrap:'wrap',marginTop:8}}><select className="input" style={{maxWidth:260}} value={grantRole} onChange={e=>setGrantRole(e.target.value as PortalRole)}><option value="customer_user">{t('live.contacts.roleUserOpt')}</option><option value="customer_admin">{t('live.contacts.roleAdminOpt')}</option></select><button className="btn primary sm" type="button" onClick={confirmGrant}>{t('live.contacts.sendInvite', { email: granting.email })}</button><button className="btn sm" type="button" onClick={() => setGranting(null)}>{t('live.common.cancel')}</button></div></Note> : null}{linkInfo ? <Note tone="warn"><b>{t('live.contacts.linkTitle', { name: linkInfo.name })}</b> {t('live.contacts.linkMeta', { hours: linkInfo.hours })}<pre style={{whiteSpace:'pre-wrap',wordBreak:'break-all'}}>{linkInfo.link}</pre>{t('live.contacts.linkHint')}</Note> : <p className="sub">{t('live.contacts.rolesHelp')}</p>}</CardBody>
    </Card>
    <Card title={editing ? t('live.contacts.editTitle', { name: editing.name }) : t('live.contacts.createTitle')} icon="user"><form className="card-b" onSubmit={(e)=>void submit(e)} noValidate><FormGrid>
      <Field label={t('live.contacts.fName')} error={errors.name}><input className="input" value={name} onChange={e=>setName(e.target.value)} /></Field><Field label={t('live.common.email')} error={errors.email}><input className="input" type="email" value={email} onChange={e=>setEmail(e.target.value)} /></Field><Field label={t('live.common.phone')} error={errors.phone}><input className="input" value={phone} onChange={e=>setPhone(e.target.value)} /></Field><Field label={t('live.contacts.fWhatsapp')} error={errors.whatsapp}><input className="input" value={whatsapp} onChange={e=>setWhatsapp(e.target.value)} /></Field><Field label={t('live.common.language')} error={errors.locale}><select className="input" value={locale} onChange={e=>setLocale(e.target.value as 'es'|'en')}><option value="es">{t('live.common.spanish')}</option><option value="en">{t('live.common.english')}</option></select></Field>
    </FormGrid><Field label={t('live.contacts.colRoles')}><div style={{display:'flex',gap:14,flexWrap:'wrap'}}>{CONTACT_ROLES.map(r=><label key={r}><input type="checkbox" checked={roles.includes(r)} onChange={e=>setRoles(old=>e.target.checked?[...old,r]:old.filter(x=>x!==r))}/> {lbl('contactRole', r)}</label>)}</div></Field>
      {errors.version ? <Alert tone="warn" title={errors.version} /> : null}<button className="btn primary" type="submit" disabled={busy} style={{marginTop:12}}>{busy?t('live.common.saving'):editing?t('live.contacts.saveContact'):t('live.contacts.createTitle')}</button>{editing ? <button className="btn" type="button" onClick={reset} style={{marginLeft:8}}>{t('live.common.cancel')}</button> : null}
    </form></Card>
    <Card title={t('live.contacts.consents')} icon="mail"><CardBody style={{display:'grid',gap:12}}><p className="sub">{t('live.contacts.consentsHelp')}</p>{consentRes.error ? <Failed error={consentRes.error} onRetry={consentRes.reload}/> : consentRes.loading && !consentRes.data ? <Loading/> : <>{CONSENT_CHANNELS.map(c=><div key={c} style={{display:'flex',justifyContent:'space-between',alignItems:'center',gap:8}}><span>{lbl('channel', c)} <small className="sub">{allowed.includes('all') || allowed.includes(c) ? t('live.contacts.allowed') : t('live.contacts.notAllowed')}</small></span><span><button className="btn sm" type="button" disabled={consentBusy} onClick={()=>void consent(c,true)}>{t('live.contacts.allow')}</button> <button className="btn sm" type="button" disabled={consentBusy} onClick={()=>void consent(c,false)}>{t('live.contacts.withdraw')}</button></span></div>)}<small className="sub">{t('live.contacts.lastChange')} {fDay(consentRes.data?.last_recorded_at)}</small></>}</CardBody></Card>
  </div>;
}

function SecurityPage() {
  const { t } = useTranslation();
  const meRes = useLoad(() => hub.auth.me(), []); const policyRes = useLoad(() => hub.auth.passwordPolicy(), []);
  const [current,setCurrent]=useState(''); const [password,setPassword]=useState(''); const [confirm,setConfirm]=useState(''); const [totpCode,setTotpCode]=useState('');
  const [enrollment,setEnrollment]=useState<{secret:string;otpauth_uri:string}|null>(null); const [recovery,setRecovery]=useState<string[]|null>(null); const [errors,setErrors]=useState<Record<string,string>>({}); const [msg,setMsg]=useState<string|null>(null); const [busy,setBusy]=useState(false);
  const p: PasswordPolicy | null = policyRes.data; const me: Me | null = meRes.data;
  const changePassword = async (e:React.FormEvent) => { e.preventDefault(); const local:Record<string,string>={}; const rules=(p?.complexity??{}) as Record<string,boolean>; if(!current)local.current_password=t('live.security.enterCurrent'); if(password.length<(p?.min_length??8))local.password=t('live.security.minChars', { n: p?.min_length??8 }); if(rules.uppercase&&rules.lowercase&&(!/[A-Z]/.test(password)||!/[a-z]/.test(password)))local.password=t('live.security.needUpperLower');else if(rules.uppercase&&!/[A-Z]/.test(password))local.password=t('live.security.needUpper');else if(rules.lowercase&&!/[a-z]/.test(password))local.password=t('live.security.needLower'); if(rules.number&&!/\d/.test(password))local.password=t('live.security.needNumber'); if(rules.symbol&&!/[^A-Za-z0-9]/.test(password))local.password=t('live.security.needSymbol'); if(password!==confirm)local.password_confirmation=t('live.security.mismatch'); setErrors(local); if(Object.keys(local).length)return; setBusy(true);setMsg(null);try{await hub.auth.changePassword(current,password,confirm);setCurrent('');setPassword('');setConfirm('');setMsg(t('live.security.updated'));}catch(err){if(isProblem(err)&&err.status===422)setMsg(t('live.common.reviewFields'));else if(isProblem(err)&&err.status===409){setMsg(t('live.security.policyChanged'));policyRes.reload();}else setMsg(errorText(err));if(isProblem(err))setErrors(Object.fromEntries(Object.entries(err.errors).map(([k,v])=>[k,v[0]??''])));}finally{setBusy(false);}};
  const start = async()=>{setBusy(true);setMsg(null);try{setEnrollment(await hub.auth.startTotp());setRecovery(null);}catch(err){setMsg(isProblem(err)&&err.status===409?t('live.security.alreadyActive'):errorText(err));meRes.reload();}finally{setBusy(false);}};
  const confirmTotp = async(e:React.FormEvent)=>{e.preventDefault();setBusy(true);setMsg(null);try{const r=await hub.auth.confirmTotp(totpCode);setRecovery(r.recovery_codes);setEnrollment(null);setTotpCode('');setMsg(t('live.security.activated'));meRes.reload();}catch(err){setMsg(isProblem(err)&&err.status===422?t('live.security.checkCode'):errorText(err));if(isProblem(err))setErrors({code:err.errors.code?.[0]??''});}finally{setBusy(false);}};
  const disable=async()=>{const code=window.prompt(t('live.security.disablePrompt'));if(!code)return;setBusy(true);setMsg(null);try{await hub.auth.stepUp(code);await hub.auth.disableTotp();setMsg(t('live.security.disabled'));meRes.reload();}catch(err){setMsg(isProblem(err)&&err.status===403?t('live.security.mfaRequiredPolicy'):isProblem(err)&&err.status===409?t('live.security.mfaInactive'):isProblem(err)&&err.status===422?t('live.security.invalidCode'):errorText(err));meRes.reload();}finally{setBusy(false);}};
  const complexity=(p?.complexity??{}) as Record<string,boolean>; const requirements=[['uppercase',t('live.security.reqUpper')],['lowercase',t('live.security.reqLower')],['number',t('live.security.reqNumber')],['symbol',t('live.security.reqSymbol')]].filter(([k])=>complexity[k]);
  return <div style={{display:'grid',gap:20}}><PageHead title={t('live.security.title')} lead={t('live.security.lead')} />{msg?<Alert tone="warn" role="alert" title={msg}/>:null}
    <Card title={t('live.security.password')} icon="lock">{policyRes.error?<CardBody><Failed error={policyRes.error} onRetry={policyRes.reload}/></CardBody>:<form className="card-b" onSubmit={e=>void changePassword(e)} noValidate><p className="sub">{t('live.security.policy', { n: p?.min_length??8 })}{requirements.length?`; ${t('live.security.include', { list: requirements.map(([,label])=>label.toLowerCase()).join(', ') })}`:''}. {p?.history_count?t('live.security.history', { n: p.history_count }):''}</p><FormGrid><Field label={t('live.security.fCurrent')} error={errors.current_password}><input className="input" type="password" autoComplete="current-password" value={current} onChange={e=>setCurrent(e.target.value)}/></Field><Field label={t('live.security.fNew')} error={errors.password}><input className="input" type="password" autoComplete="new-password" value={password} onChange={e=>setPassword(e.target.value)}/></Field><Field label={t('live.security.fConfirm')} error={errors.password_confirmation}><input className="input" type="password" autoComplete="new-password" value={confirm} onChange={e=>setConfirm(e.target.value)}/></Field></FormGrid><button className="btn primary" type="submit" disabled={busy||policyRes.loading} style={{marginTop:12}}>{busy?t('live.security.updating'):t('live.security.change')}</button></form>}</Card>
    <Card title={t('live.security.mfaTitle')} icon="shield"><CardBody style={{display:'grid',gap:12}}>{meRes.error?<Failed error={meRes.error} onRetry={meRes.reload}/>:meRes.loading&&!me?<Loading/>:<><Alert tone={me?.mfa.enabled?'info':'warn'} title={me?.mfa.enabled?t('live.security.mfaOn'):t('live.security.mfaOff')} text={me?.mfa.required?t('live.security.mfaRequired'):me?.mfa.enrollment_required?t('live.security.mfaEnroll'):t('live.security.mfaStatus')}/>{me?.mfa.enabled?<button className="btn" type="button" disabled={busy||me.mfa.required} onClick={()=>void disable()}>{me.mfa.required?t('live.security.mfaRequiredBtn'):t('live.security.disableTotp')}</button>:<button className="btn primary" type="button" disabled={busy||!!enrollment} onClick={()=>void start()}>{busy?t('live.security.preparing'):t('live.security.enroll')}</button>}{enrollment?<form onSubmit={e=>void confirmTotp(e)}><p>{t('live.security.addKey')}</p><p className="mono" style={{wordBreak:'break-all'}}>{enrollment.secret}</p><p className="sub" style={{wordBreak:'break-all'}}>{t('live.security.uri')} {enrollment.otpauth_uri}</p><Field label={t('live.security.fCode')} error={errors.code}><input className="input" inputMode="numeric" autoComplete="one-time-code" value={totpCode} onChange={e=>setTotpCode(e.target.value)}/></Field><button className="btn primary" type="submit" disabled={busy} style={{marginTop:10}}>{t('live.security.confirmTotp')}</button></form>:null}{recovery?<Note tone="warn"><b>{t('live.security.recoveryTitle')}</b><pre style={{whiteSpace:'pre-wrap'}}>{recovery.join('\n')}</pre>{t('live.security.recoveryHint')}</Note>:null}</>}</CardBody></Card>
  </div>;
}
