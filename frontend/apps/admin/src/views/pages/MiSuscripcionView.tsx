/**
 * Vista «mi-suscripcion» (#mi-suscripcion) — Multitenancy Fase 2: la suscripción
 * del PROPIO inquilino a la plataforma (NubeConecta). La usa el staff del
 * inquilino, no el operador. El backend resuelve la cuenta por la organización
 * del usuario autenticado (sin fuga entre inquilinos) y expone su plan, estado y
 * facturas, y permite pagarlas por Mercado Pago. Si la organización no es un
 * inquilino (p. ej. la operadora), la API responde 404 y la vista lo explica.
 */
import { Trans, useTranslation } from 'react-i18next';
import i18n from '../../i18n';
import { useState } from 'react';
import { type MySubscription, type MySubscriptionInvoice, type TenantAccountStatus, type TenantUsageLimits } from '@hub/api';
import { useApp } from '../../app/context';
import type { ViewProps } from '../../app/routes';
import { DataTable, type Column } from '../../components/DataTable';
import { Chip, EmptyState, Note, PageHead, Skeleton } from '../../components/ui';
import { downloadBlob, errorText, fDate, moneyMinor, useCan, useLoad } from './clientes/shared';
import { hub } from '../../auth/client';

const NS = 'mi-suscripcion-view';
i18n.addResourceBundle('es', NS, {
  status_trial: 'En prueba',
  status_active: 'Activa',
  status_past_due: 'Pago pendiente',
  status_suspended: 'Suspendida',
  status_cancelled: 'Cancelada',
  status_closed: 'Cerrada',
  cycle_monthly: 'mensual',
  cycle_annual: 'anual',
  metric_staff_users: 'Usuarios internos',
  metric_customers: 'Clientes',
  metric_services: 'Servicios',
  metric_brands: 'Marcas',
  unlimited: ' · ilimitado',
  inv_paid: 'Pagada',
  inv_issued: 'Emitida',
  inv_partially_paid: 'Pago parcial',
  inv_overdue: 'Vencida',
  inv_draft: 'Borrador',
  inv_void: 'Anulada',
  title: 'Mi suscripción',
  sub: 'Tu suscripción a la plataforma: el plan que tu empresa tiene contratado, su estado y tus comprobantes de pago.',
  notTenant: 'Sin suscripción de plataforma',
  notTenantText: 'Esta organización no es un inquilino de la plataforma, así que no tiene una suscripción que mostrar aquí.',
  loadError: 'No se pudo cargar:',
  retry: 'Reintentar',
  lastDay: 'último día',
  daysLeft_one: 'faltan {{count}} día',
  daysLeft_other: 'faltan {{count}} días',
  dataFile: 'mis-datos',
  invoiceFile: 'comprobante',
  exportReady: 'Exportación lista',
  exportReadyText: 'Se descargó un ZIP con tus datos.',
  exportFailed: 'No se pudo exportar',
  downloadFailed: 'No se pudo descargar',
  changePlan: 'Cambiar de plan',
  changePlanBody: 'Tu plan cambiará a <b>{{name}}</b>. Los nuevos límites aplican de inmediato; el precio nuevo se cobra en tu próxima renovación.',
  planUpdated: 'Plan actualizado',
  planUpdatedText: 'Tu nuevo plan ya está activo.',
  changeFailed: 'No se pudo cambiar de plan',
  missingReason: 'Falta el motivo',
  missingReasonText: 'Cuéntanos por qué quieres cancelar.',
  cancelSub: 'Cancelar suscripción',
  cancelBody: 'Tu suscripción se cancelará al <b>final del periodo que ya pagaste</b>. Hasta entonces sigues usando el servicio con normalidad; después podrás descargar una copia de tus datos.',
  scheduleCancel: 'Programar cancelación',
  cancelScheduled: 'Cancelación programada',
  cancelScheduledText: 'Se cancelará al terminar tu periodo pagado.',
  cancelFailed: 'No se pudo cancelar',
  activateSub: 'Activar suscripción',
  activateBody: 'Se creará tu suscripción al plan <b>{{name}}</b> y se emitirá la primera factura. Luego podrás pagarla con tarjeta.',
  contracted: 'contratado',
  activate: 'Activar',
  activated: 'Suscripción activada',
  activatedText: 'Ya puedes pagar tu primera factura.',
  activateFailed: 'No se pudo activar',
  payFailed: 'No se pudo iniciar el pago',
  colDoc: 'Comprobante',
  colDate: 'Fecha',
  colTotal: 'Total',
  colBalance: 'Saldo',
  colStatus: 'Estado',
  downloading: 'Descargando…',
  planLabel: 'Plan contratado',
  noPlan: 'Sin plan asignado',
  billing: 'cobro {{cycle}}',
  accountStatus: 'Estado de la cuenta',
  freeTrialUntil: 'Prueba gratis hasta el {{date}}',
  billingInactive: 'Cobro aún no activado',
  nextCharge: 'Próximo cobro el {{date}}',
  usage: 'Consumo de tu plan',
  usageHint: 'Cuando llegues a un tope no podrás crear más de ese recurso; para ampliarlo, cambia de plan o contrata un complemento con NubeConecta.',
  until: ' hasta el {{date}}',
  trialNote: 'Estás en tu periodo de prueba gratis{{until}}{{left}}. Usa la plataforma con todo tu plan sin pagar; cuando termine la prueba empezará el cobro con tu primera factura.',
  pastDueNote: 'Tienes un pago pendiente. Paga tu factura para evitar la suspensión del servicio.',
  cancelNote: 'Tu suscripción está programada para cancelarse el {{date}}. Si pagas o reactivas antes de esa fecha, seguirá activa.',
  activateTitleTrial: 'Activa tu suscripción',
  activateTitle: 'Activa el cobro de tu suscripción',
  trialExplain: 'Estás probando la plataforma gratis{{until}}. Cuando termine tu prueba se emitirá tu primera factura{{plan}}; si quieres, puedes activar el cobro antes.',
  ofPlan: ' del plan {{name}}',
  withPlan: ' con el plan {{name}}',
  activeExplain: 'Tu cuenta ya está activa{{plan}}, pero todavía no se ha emitido tu primera factura. Actívala para empezar a facturar tu plan con NubeConecta.',
  activateAndIssue: 'Activar y emitir primera factura',
  myDocs: 'Mis comprobantes',
  payCard: 'Pagar con tarjeta',
  noDocs: 'Sin comprobantes',
  noDocsSubscribed: 'Todavía no se ha emitido ninguna factura.',
  noDocsUnsubscribed: 'Activa tu suscripción para recibir tu primera factura.',
  docsCaption: 'Comprobantes de la suscripción',
  noOnlinePay: 'El pago en línea no está disponible ahora mismo. Escríbele a NubeConecta para regularizar el pago.',
  manage: 'Gestionar mi suscripción',
  choosePlan: 'Elige un plan…',
  changeHint: 'El plan nuevo aplica de inmediato; el precio se cobra en tu próxima renovación.',
  cancelMine: 'Cancelar mi suscripción',
  cancelHint: 'Se cancela al final del periodo que ya pagaste. Cuéntanos el motivo.',
  cancelPh: 'Motivo de la cancelación',
  yourData: 'Tus datos',
  exportMine: 'Exportar mis datos',
  exportEnding: 'Tu suscripción terminó. Descarga una copia de tus datos (clientes, servicios, dominios y comprobantes) antes del cierre definitivo.',
  exportAnytime: 'Descarga en cualquier momento una copia de tus datos en un archivo ZIP.',
  preparing: 'Preparando…',
  downloadZip: 'Descargar ZIP',
});
i18n.addResourceBundle('en', NS, {
  status_trial: 'On trial',
  status_active: 'Active',
  status_past_due: 'Payment due',
  status_suspended: 'Suspended',
  status_cancelled: 'Cancelled',
  status_closed: 'Closed',
  cycle_monthly: 'monthly',
  cycle_annual: 'annual',
  metric_staff_users: 'Internal users',
  metric_customers: 'Customers',
  metric_services: 'Services',
  metric_brands: 'Brands',
  unlimited: ' · unlimited',
  inv_paid: 'Paid',
  inv_issued: 'Issued',
  inv_partially_paid: 'Partially paid',
  inv_overdue: 'Overdue',
  inv_draft: 'Draft',
  inv_void: 'Void',
  title: 'My subscription',
  sub: 'Your platform subscription: the plan your company has, its status and your billing documents.',
  notTenant: 'No platform subscription',
  notTenantText: 'This organization is not a tenant of the platform, so there is no subscription to show here.',
  loadError: 'Could not load:',
  retry: 'Retry',
  lastDay: 'last day',
  daysLeft_one: '{{count}} day left',
  daysLeft_other: '{{count}} days left',
  dataFile: 'my-data',
  invoiceFile: 'invoice',
  exportReady: 'Export ready',
  exportReadyText: 'A ZIP with your data was downloaded.',
  exportFailed: 'Could not export',
  downloadFailed: 'Could not download',
  changePlan: 'Change plan',
  changePlanBody: 'Your plan will change to <b>{{name}}</b>. The new limits apply immediately; the new price is charged at your next renewal.',
  planUpdated: 'Plan updated',
  planUpdatedText: 'Your new plan is now active.',
  changeFailed: 'Could not change the plan',
  missingReason: 'Reason required',
  missingReasonText: 'Tell us why you want to cancel.',
  cancelSub: 'Cancel subscription',
  cancelBody: 'Your subscription will be cancelled at the <b>end of the period you already paid for</b>. Until then you keep using the service as usual; afterwards you can download a copy of your data.',
  scheduleCancel: 'Schedule cancellation',
  cancelScheduled: 'Cancellation scheduled',
  cancelScheduledText: 'It will be cancelled when your paid period ends.',
  cancelFailed: 'Could not cancel',
  activateSub: 'Activate subscription',
  activateBody: 'Your subscription to the <b>{{name}}</b> plan will be created and the first invoice issued. You can then pay it by card.',
  contracted: 'you signed up for',
  activate: 'Activate',
  activated: 'Subscription activated',
  activatedText: 'You can now pay your first invoice.',
  activateFailed: 'Could not activate',
  payFailed: 'Could not start the payment',
  colDoc: 'Document',
  colDate: 'Date',
  colTotal: 'Total',
  colBalance: 'Balance',
  colStatus: 'Status',
  downloading: 'Downloading…',
  planLabel: 'Current plan',
  noPlan: 'No plan assigned',
  billing: 'billed {{cycle}}',
  accountStatus: 'Account status',
  freeTrialUntil: 'Free trial until {{date}}',
  billingInactive: 'Billing not yet activated',
  nextCharge: 'Next charge on {{date}}',
  usage: 'Your plan usage',
  usageHint: 'When you reach a limit you cannot create more of that resource; to raise it, change plan or buy an add-on from NubeConecta.',
  until: ' until {{date}}',
  trialNote: 'You are on your free trial{{until}}{{left}}. Use the platform with your full plan at no cost; when the trial ends, billing starts with your first invoice.',
  pastDueNote: 'You have a payment due. Pay your invoice to avoid suspension of the service.',
  cancelNote: 'Your subscription is scheduled to be cancelled on {{date}}. If you pay or reactivate before that date, it stays active.',
  activateTitleTrial: 'Activate your subscription',
  activateTitle: 'Activate billing for your subscription',
  trialExplain: 'You are trying the platform for free{{until}}. When your trial ends your first invoice will be issued{{plan}}; you can activate billing earlier if you like.',
  ofPlan: ' for the {{name}} plan',
  withPlan: ' with the {{name}} plan',
  activeExplain: 'Your account is already active{{plan}}, but your first invoice has not been issued yet. Activate it to start billing your plan with NubeConecta.',
  activateAndIssue: 'Activate and issue first invoice',
  myDocs: 'My billing documents',
  payCard: 'Pay by card',
  noDocs: 'No documents',
  noDocsSubscribed: 'No invoice has been issued yet.',
  noDocsUnsubscribed: 'Activate your subscription to receive your first invoice.',
  docsCaption: 'Subscription billing documents',
  noOnlinePay: 'Online payment is not available right now. Contact NubeConecta to settle the payment.',
  manage: 'Manage my subscription',
  choosePlan: 'Choose a plan…',
  changeHint: 'The new plan applies immediately; the price is charged at your next renewal.',
  cancelMine: 'Cancel my subscription',
  cancelHint: 'It is cancelled at the end of the period you already paid for. Tell us why.',
  cancelPh: 'Reason for cancellation',
  yourData: 'Your data',
  exportMine: 'Export my data',
  exportEnding: 'Your subscription has ended. Download a copy of your data (customers, services, domains and billing documents) before the final closure.',
  exportAnytime: 'Download a copy of your data as a ZIP file at any time.',
  preparing: 'Preparing…',
  downloadZip: 'Download ZIP',
});

const tenancy = hub.tenancy;

const STATUS_CHIP: Record<TenantAccountStatus, 'ok' | 'info' | 'warn' | 'danger' | ''> = {
  trial: 'info', active: 'ok', past_due: 'warn', suspended: 'danger', cancelled: '', closed: '',
};

const METRICS: (keyof TenantUsageLimits)[] = ['customers', 'services', 'staff_users', 'brands'];

function UsageBar({ metric, used, cap }: { metric: keyof TenantUsageLimits; used: number; cap: number | null }) {
  const { t } = useTranslation(NS);
  const pct = cap === null || cap <= 0 ? 0 : Math.min(100, Math.round((used / cap) * 100));
  const near = cap !== null && pct >= 90;
  const full = cap !== null && used >= cap;
  return (
    <div style={{ display: 'grid', gap: 4 }}>
      <div style={{ display: 'flex', justifyContent: 'space-between', fontSize: 13 }}>
        <span>{t(`metric_${metric}`)}</span>
        <span className="muted">{used}{cap === null ? t('unlimited') : ` / ${cap}`}</span>
      </div>
      {cap !== null ? <div style={{ height: 7, borderRadius: 4, background: 'var(--surface-3, #e5e7eb)', overflow: 'hidden' }}>
        <div style={{ width: `${pct}%`, height: '100%', background: full ? 'var(--danger, #dc2626)' : near ? 'var(--warn, #d97706)' : 'var(--primary, #2563eb)' }} />
      </div> : null}
    </div>
  );
}

const INVOICE_CHIP: Record<string, 'ok' | 'info' | 'warn' | 'danger' | ''> = {
  paid: 'ok', issued: 'info', partially_paid: 'warn', overdue: 'danger', draft: '', void: '',
};

export default function MiSuscripcionView(_props: ViewProps) {
  const { t } = useTranslation(NS);
  const res = useLoad(() => tenancy.getMySubscription(), []);
  const notTenant = res.error && (res.error as { status?: number }).status === 404;

  return (
    <>
      <PageHead title={t('title')} sub={t('sub')} />
      {res.error
        ? notTenant
          ? <div className="card"><div className="card-b"><EmptyState title={t('notTenant')} text={t('notTenantText')} icon="building" /></div></div>
          : <div className="card"><div className="card-b"><Note kind="warn">{t('loadError')} {errorText(res.error)} <button className="btn sm" onClick={res.reload}>{t('retry')}</button></Note></div></div>
        : res.loading || !res.data
          ? <div className="card"><div className="card-b"><Skeleton rows={6} /></div></div>
          : <Loaded sub={res.data} reload={res.reload} />}
    </>
  );
}

function Loaded({ sub, reload }: { sub: MySubscription; reload: () => void }) {
  const { t } = useTranslation(NS);
  const { toast, dialogs } = useApp();
  const can = useCan();
  const [busy, setBusy] = useState(false);
  const [exporting, setExporting] = useState(false);
  const [docBusy, setDocBusy] = useState<string | null>(null);
  const [planId, setPlanId] = useState('');
  const [reason, setReason] = useState('');
  const canExport = can('tenancy.tenant_subscription.export');
  // Suscribir, pagar, cambiar de plan y cancelar cambian de estado: exigen el permiso de escritura.
  const canManage = can('tenancy.tenant_subscription.update');
  const ending = sub.status === 'cancelled' || sub.status === 'closed';
  const trialDaysLeft = sub.status === 'trial' && sub.trial_ends_at
    ? Math.max(0, Math.ceil((new Date(sub.trial_ends_at).getTime() - Date.now()) / 86400000))
    : null;
  const trialLeftText = trialDaysLeft == null ? '' : trialDaysLeft === 0 ? t('lastDay') : t('daysLeft', { count: trialDaysLeft });

  const exportData = async () => {
    setExporting(true);
    try {
      const blob = await tenancy.downloadMyData();
      downloadBlob(blob, `${t('dataFile')}-${new Date().toISOString().slice(0, 10)}.zip`);
      toast(t('exportReady'), t('exportReadyText'));
    } catch (e) {
      toast(t('exportFailed'), errorText(e), 'err');
    } finally {
      setExporting(false);
    }
  };

  const downloadInvoice = async (i: MySubscriptionInvoice) => {
    setDocBusy(i.id);
    try {
      const blob = await tenancy.downloadMyInvoice(i.id);
      downloadBlob(blob, `${i.number || t('invoiceFile')}.pdf`);
    } catch (e) {
      toast(t('downloadFailed'), errorText(e), 'err');
    } finally {
      setDocBusy(null);
    }
  };

  const otherPlans = sub.available_plans.filter((p) => p.code !== sub.plan?.code);
  const canCancel = !sub.cancel_at && (sub.status === 'active' || sub.status === 'trial' || sub.status === 'past_due' || sub.status === 'suspended');

  const doChangePlan = () => {
    const target = sub.available_plans.find((p) => p.id === planId);
    if (!target) return;
    dialogs.confirm({
      title: t('changePlan'),
      body: <p><Trans t={t} i18nKey="changePlanBody" values={{ name: target.name }} components={{ b: <strong /> }} /></p>,
      okLabel: t('changePlan'),
      onOk: async () => {
        setBusy(true);
        try {
          await tenancy.changeMyPlan(planId);
          toast(t('planUpdated'), t('planUpdatedText'));
          setPlanId('');
          reload();
        } catch (e) {
          toast(t('changeFailed'), errorText(e), 'err');
        } finally {
          setBusy(false);
        }
      },
    });
  };

  const doCancel = () => {
    const r = reason.trim();
    if (r.length < 3) {
      toast(t('missingReason'), t('missingReasonText'), 'err');
      return;
    }
    dialogs.confirm({
      title: t('cancelSub'),
      body: <p><Trans t={t} i18nKey="cancelBody" components={{ b: <strong /> }} /></p>,
      okLabel: t('scheduleCancel'),
      onOk: async () => {
        setBusy(true);
        try {
          await tenancy.cancelMySubscription(r);
          toast(t('cancelScheduled'), t('cancelScheduledText'));
          setReason('');
          reload();
        } catch (e) {
          toast(t('cancelFailed'), errorText(e), 'err');
        } finally {
          setBusy(false);
        }
      },
    });
  };

  const payable = sub.invoices.filter((i) => i.payable);
  const canPay = canManage && sub.card_payment_available && payable.length > 0;

  const startSubscribe = () => {
    dialogs.confirm({
      title: t('activateSub'),
      body: <p><Trans t={t} i18nKey="activateBody" values={{ name: sub.plan?.name ?? t('contracted') }} components={{ b: <strong /> }} /></p>,
      okLabel: t('activate'),
      onOk: async () => {
        setBusy(true);
        try {
          await tenancy.subscribeMine();
          toast(t('activated'), t('activatedText'));
          reload();
        } catch (e) {
          toast(t('activateFailed'), errorText(e), 'err');
        } finally {
          setBusy(false);
        }
      },
    });
  };

  const startPay = async () => {
    setBusy(true);
    try {
      const { redirect_url } = await tenancy.payMine();
      // Redirige al checkout de Mercado Pago; el pago se confirma por webhook.
      window.location.assign(redirect_url);
    } catch (e) {
      toast(t('payFailed'), errorText(e), 'err');
      setBusy(false);
    }
  };

  const cols: Column<MySubscriptionInvoice>[] = [
    { key: 'number', header: t('colDoc'), render: (i) => <strong>{i.number}</strong> },
    { key: 'issue', header: t('colDate'), render: (i) => fDate(i.issue_date), sort: (i) => i.issue_date ?? '' },
    { key: 'total', header: t('colTotal'), align: 'r', className: 'num', render: (i) => moneyMinor(i.total_minor, i.currency), sort: (i) => i.total_minor },
    { key: 'balance', header: t('colBalance'), align: 'r', className: 'num', render: (i) => (i.balance_minor > 0 ? moneyMinor(i.balance_minor, i.currency) : '—') },
    { key: 'status', header: t('colStatus'), render: (i) => <Chip kind={INVOICE_CHIP[i.status] ?? ''}>{t(`inv_${i.status}`, { defaultValue: i.status })}</Chip> },
    { key: 'doc', header: '', align: 'r', render: (i) => <button className="btn sm ghost" onClick={() => downloadInvoice(i)} disabled={docBusy === i.id}>{docBusy === i.id ? t('downloading') : 'PDF'}</button> },
  ];

  return (
    <>
      <div className="grid" style={{ gridTemplateColumns: 'repeat(auto-fit, minmax(220px, 1fr))', gap: 12, marginTop: 12 }}>
        <div className="card"><div className="card-b">
          <div className="muted sm">{t('planLabel')}</div>
          <div style={{ fontSize: 20, fontWeight: 700, marginTop: 4 }}>{sub.plan?.name ?? t('noPlan')}</div>
          {sub.plan ? <div className="muted sm" style={{ marginTop: 2 }}>{moneyMinor(sub.plan.price_minor, sub.plan.currency)} · {t('billing', { cycle: t(`cycle_${sub.billing_cycle}`, { defaultValue: sub.billing_cycle }) })}</div> : null}
        </div></div>
        <div className="card"><div className="card-b">
          <div className="muted sm">{t('accountStatus')}</div>
          <div style={{ marginTop: 8 }}><Chip kind={STATUS_CHIP[sub.status] ?? ''}>{t(`status_${sub.status}`, { defaultValue: sub.status })}</Chip></div>
          {sub.status === 'trial' && sub.trial_ends_at ? <div className="muted sm" style={{ marginTop: 6 }}>{t('freeTrialUntil', { date: fDate(sub.trial_ends_at) })}{trialLeftText ? ` · ${trialLeftText}` : ''}</div> : null}
          {!sub.subscribed && sub.status !== 'trial' ? <div className="muted sm" style={{ marginTop: 6 }}>{t('billingInactive')}</div> : null}
          {sub.subscribed && sub.next_billing_date ? <div className="muted sm" style={{ marginTop: 6 }}>{t('nextCharge', { date: fDate(sub.next_billing_date) })}</div> : null}
        </div></div>
      </div>

      <div className="card" style={{ marginTop: 12 }}>
        <div className="card-h">{t('usage')}</div>
        <div className="card-b" style={{ display: 'grid', gridTemplateColumns: 'repeat(auto-fit, minmax(240px, 1fr))', gap: 16 }}>
          {METRICS.map((m) => <UsageBar key={m} metric={m} used={sub.usage[m] ?? 0} cap={sub.limits[m]} />)}
        </div>
        <div className="card-b" style={{ paddingTop: 0 }}><div className="muted sm">{t('usageHint')}</div></div>
      </div>

      {sub.status === 'trial' ? <Note style={{ marginTop: 12 }}>{t('trialNote', { until: sub.trial_ends_at ? t('until', { date: fDate(sub.trial_ends_at) }) : '', left: trialLeftText ? ` (${trialLeftText})` : '' })}</Note> : null}

      {sub.status === 'past_due' ? <Note kind="warn" style={{ marginTop: 12 }}>{t('pastDueNote')}</Note> : null}

      {sub.cancel_at ? <Note kind="warn" style={{ marginTop: 12 }}>{t('cancelNote', { date: fDate(sub.cancel_at) })}</Note> : null}

      {!sub.subscribed ? (
        <div className="card" style={{ marginTop: 12 }}><div className="card-b" style={{ display: 'flex', alignItems: 'center', justifyContent: 'space-between', gap: 12, flexWrap: 'wrap' }}>
          <div>
            <strong>{sub.status === 'trial' ? t('activateTitleTrial') : t('activateTitle')}</strong>
            <div className="muted sm">{sub.status === 'trial'
              ? t('trialExplain', { until: sub.trial_ends_at ? t('until', { date: fDate(sub.trial_ends_at) }) : '', plan: sub.plan ? t('ofPlan', { name: sub.plan.name }) : '' })
              : t('activeExplain', { plan: sub.plan ? t('withPlan', { name: sub.plan.name }) : '' })}</div>
          </div>
          {canManage ? <button className="btn primary" onClick={startSubscribe} disabled={busy}>{sub.status === 'trial' ? t('activateSub') : t('activateAndIssue')}</button> : null}
        </div></div>
      ) : null}

      <div className="card" style={{ marginTop: 12 }}>
        <div className="card-h" style={{ display: 'flex', alignItems: 'center', justifyContent: 'space-between' }}>
          <span>{t('myDocs')}</span>
          {canPay ? <button className="btn primary sm" onClick={startPay} disabled={busy}>{t('payCard')}</button> : null}
        </div>
        {sub.invoices.length === 0
          ? <div className="card-b"><EmptyState title={t('noDocs')} text={sub.subscribed ? t('noDocsSubscribed') : t('noDocsUnsubscribed')} icon="file" /></div>
          : <DataTable columns={cols} rows={sub.invoices} rowKey={(i) => i.id} caption={t('docsCaption')} />}
        {sub.subscribed && payable.length > 0 && !sub.card_payment_available
          ? <div className="card-b"><Note>{t('noOnlinePay')}</Note></div>
          : null}
      </div>

      {canManage && sub.subscribed && !ending && (otherPlans.length > 0 || canCancel) ? (
        <div className="card" style={{ marginTop: 12 }}>
          <div className="card-h">{t('manage')}</div>
          {otherPlans.length > 0 ? (
            <div className="card-b" style={{ display: 'flex', alignItems: 'flex-end', gap: 12, flexWrap: 'wrap' }}>
              <label style={{ display: 'grid', gap: 4, flex: '1 1 260px' }}>
                <span className="sm">{t('changePlan')}</span>
                <select className="input" value={planId} onChange={(e) => setPlanId(e.target.value)}>
                  <option value="">{t('choosePlan')}</option>
                  {otherPlans.map((p) => <option key={p.id} value={p.id}>{p.name} — {moneyMinor(p.price_minor, p.currency)}</option>)}
                </select>
                <span className="muted sm">{t('changeHint')}</span>
              </label>
              <button className="btn" onClick={doChangePlan} disabled={busy || planId === ''}>{t('changePlan')}</button>
            </div>
          ) : null}
          {canCancel ? (
            <div className="card-b" style={{ borderTop: otherPlans.length > 0 ? '1px solid var(--border, #e5e7eb)' : undefined }}>
              <strong>{t('cancelMine')}</strong>
              <div className="muted sm" style={{ marginTop: 2, marginBottom: 8 }}>{t('cancelHint')}</div>
              <textarea className="input" rows={2} maxLength={500} value={reason} onChange={(e) => setReason(e.target.value)} placeholder={t('cancelPh')} style={{ width: '100%' }} />
              <div style={{ marginTop: 8 }}><button className="btn danger" onClick={doCancel} disabled={busy || reason.trim().length < 3}>{t('scheduleCancel')}</button></div>
            </div>
          ) : null}
        </div>
      ) : null}

      {canExport ? (
        <div className="card" style={{ marginTop: 12 }}>
          <div className="card-h">{t('yourData')}</div>
          <div className="card-b" style={{ display: 'flex', alignItems: 'center', justifyContent: 'space-between', gap: 12, flexWrap: 'wrap' }}>
            <div>
              <strong>{t('exportMine')}</strong>
              <div className="muted sm">{ending
                ? t('exportEnding')
                : t('exportAnytime')}</div>
            </div>
            <button className={`btn ${ending ? 'primary' : ''}`} onClick={exportData} disabled={exporting}>{exporting ? t('preparing') : t('downloadZip')}</button>
          </div>
        </div>
      ) : null}
    </>
  );
}
