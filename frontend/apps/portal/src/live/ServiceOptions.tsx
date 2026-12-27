/** Lo que el cliente puede hacer con un servicio suyo: cambiar de plan, renovar por adelantado o cancelar. */
import { useState, type ReactNode } from 'react';
import i18n from 'i18next';
import { useTranslation } from 'react-i18next';
import { type PlanOption, type ServiceRequest } from '@hub/api';
import { hub } from '../auth/client';
import { Alert, Card, Field, Kv, Loading, type Tone } from '../components/ui';
import { errorText, Failed, fDate, money, useLoad } from './shared';

const tr = (key: string, fallback?: string, opts?: Record<string, unknown>): string => i18n.t(key, { defaultValue: fallback ?? key, ...opts }) as string;

type Panel = 'plan' | 'renew' | 'cancel';
const OPEN = ['requested', 'pending_payment', 'scheduled', 'applying'];

function describe(r: ServiceRequest): { title: string; text: string; tone: Tone } {
  if (r.type === 'cancellation') {
    if (r.status === 'requested') return { title: tr('live.serviceOptions.cancelRequestedTitle', 'Pidió cancelar este servicio'), text: tr('live.serviceOptions.cancelRequestedText', 'Lo revisaremos y le confirmaremos. Mientras tanto sigue funcionando.'), tone: 'warn' };
    if (r.status === 'scheduled') return { title: tr('live.serviceOptions.cancelScheduledTitle', 'Este servicio se cancela el {{date}}', { date: fDate(r.effective_on) }), text: tr('live.serviceOptions.cancelScheduledText', 'Hasta ese día funciona con normalidad y no se le cobrará otro periodo.'), tone: 'warn' };
    return { title: tr('live.serviceOptions.notCancelledTitle', 'No se canceló el servicio'), text: r.resolution_note ?? '', tone: 'info' };
  }
  const plan = r.to_plan?.name ?? tr('live.serviceOptions.theNewPlan', 'el plan nuevo');
  if (r.status === 'pending_payment') return { title: tr('live.serviceOptions.pendingPaymentTitle', 'Falta pagar el cambio a {{plan}}', { plan }), text: tr('live.serviceOptions.pendingPaymentText', 'Su plan actual no cambia hasta que pague.'), tone: 'warn' };
  if (r.status === 'scheduled') return { title: tr('live.serviceOptions.changeOnDate', 'Cambia a {{plan}} el {{date}}', { plan, date: fDate(r.effective_on) }), text: tr('live.serviceOptions.keepPlanUntilThen', 'Hasta ese día conserva su plan actual.'), tone: 'info' };
  if (r.status === 'applying') return { title: tr('live.serviceOptions.applyingTitle', 'Estamos cambiando su plan a {{plan}}', { plan }), text: tr('live.serviceOptions.applyingText', 'Le tomará poco tiempo. Su servicio sigue funcionando.'), tone: 'info' };
  return { title: tr('live.serviceOptions.notChangedTitle', 'No se cambió el plan'), text: r.resolution_note ?? '', tone: 'info' };
}

export function ServiceOptionsCard({ serviceId, canRenew, canRequest, openInvoice, onChanged }: { serviceId: string; canRenew: boolean; canRequest: boolean; openInvoice: (id: string) => void; onChanged: () => void }) {
  const { t } = useTranslation();
  const res = useLoad(() => hub.portalStore.serviceOptions(serviceId), [serviceId]);
  const [panel, setPanel] = useState<Panel | null>(null);
  const [plan, setPlan] = useState<PlanOption | null>(null);
  const [when, setWhen] = useState<'end_of_period' | 'immediate'>('end_of_period');
  const [reason, setReason] = useState('');
  const [busy, setBusy] = useState(false);
  const [msg, setMsg] = useState<{ tone: Tone; text: string } | null>(null);
  const o = res.data;
  if (!canRenew && !canRequest) return null;

  const run = async (fn: () => Promise<{ redirect_url?: string | null } | unknown>, done: string) => {
    setBusy(true);
    setMsg(null);
    try {
      const r = (await fn()) as { redirect_url?: string | null };
      if (r?.redirect_url) {
        window.location.assign(r.redirect_url);
        return;
      }
      setMsg({ tone: 'ok', text: done });
      setPanel(null);
      setPlan(null);
      setReason('');
      onChanged();
      res.reload();
    } catch (e) {
      setMsg({ tone: 'danger', text: errorText(e) });
      res.reload(); // pudo cambiar el importe o el estado
      setPlan(null);
    } finally {
      setBusy(false);
    }
  };

  const last = o?.requests[0];
  const open = o?.requests.find((r) => OPEN.includes(r.status));
  const shown = open ?? (last?.status === 'rejected' ? last : undefined);
  const info = shown ? describe(shown) : null;
  const why = (reasonText: string | null, invoice: string | null) => (
    <Alert tone="info" title={reasonText ?? t('live.serviceOptions.unavailable')} action={invoice ? <button type="button" className="btn sm primary" onClick={() => openInvoice(invoice)}>{t('live.serviceOptions.payInvoice')}</button> : undefined} />
  );
  const tab = (id: Panel, label: string): ReactNode => <button type="button" className={`btn${panel === id ? ' primary' : ''}`} aria-expanded={panel === id} onClick={() => { setPanel(panel === id ? null : id); setMsg(null); setPlan(null); }}>{label}</button>;

  return (
    <Card title={t('live.serviceOptions.title')} icon="sliders">
      <div className="card-b" style={{ display: 'grid', gap: 14 }}>
        {res.error ? <Failed error={res.error} onRetry={res.reload} /> : null}
        {res.loading && !o ? <Loading inCard /> : null}
        {msg ? <Alert tone={msg.tone} role={msg.tone === 'danger' ? 'alert' : 'status'} title={msg.text} /> : null}
        {shown && info ? (
          <Alert tone={info.tone} title={info.title} text={info.text} action={shown.can_cancel && canRequest ? (
            <span style={{ display: 'flex', gap: 8, flexWrap: 'wrap' }}>
              {shown.status === 'pending_payment' && shown.to_plan ? (
                // Mismo plan: el servidor reusa el cobro ya calculado y no pide el importe otra vez.
                <button type="button" className="btn sm primary" disabled={busy} onClick={() => void run(() => hub.portalStore.changePlan(serviceId, shown.to_plan!.id, 0), '')}>{t('live.serviceOptions.continuePayment')}</button>
              ) : null}
              <button type="button" className="btn sm" disabled={busy} onClick={() => void run(() => hub.portalStore.withdraw(serviceId, shown.id), shown.type === 'cancellation' ? t('live.serviceOptions.serviceContinues') : t('live.serviceOptions.planChangeVoided'))}>
                {shown.type === 'cancellation' ? t('live.serviceOptions.keepService') : t('live.serviceOptions.voidChange')}
              </button>
            </span>
          ) : undefined} />
        ) : null}
        {o ? (
          <>
            <div style={{ display: 'flex', gap: 8, flexWrap: 'wrap' }}>
              {canRequest && !open ? tab('plan', t('live.serviceOptions.changePlan')) : null}
              {canRenew ? tab('renew', t('live.serviceOptions.renewNow')) : null}
              {canRequest && !open ? tab('cancel', t('live.serviceOptions.cancelService')) : null}
            </div>
            {panel === 'plan' ? (
              !o.plan_change.available ? why(o.plan_change.reason, o.plan_change.invoice_id) : plan ? (
                <div style={{ display: 'grid', gap: 12 }}>
                  {plan.direction === 'upgrade' ? (
                    <Kv rows={[
                      [t('live.serviceOptions.newPlan'), <b>{plan.name}</b>],
                      [t('live.serviceOptions.newPlanForDays', { days: plan.days_left }), <span className="num">{money(plan.charge_minor, plan.currency)}</span>],
                      [t('live.serviceOptions.lessPaid'), <span className="num">− {money(plan.credit_minor, plan.currency)}</span>],
                      [t('live.serviceOptions.igv'), <span className="num">{money(plan.tax_minor, plan.currency)}</span>],
                      [t('live.serviceOptions.totalToday'), <b className="num">{money(plan.total_minor, plan.currency)}</b>],
                      [t('live.serviceOptions.onRenewal'), <span className="num">{t('live.serviceOptions.plusTax', { amount: money(plan.new_price_minor, plan.currency) })}</span>],
                    ]} />
                  ) : (
                    <Alert tone="info" title={t('live.serviceOptions.willSwitchTitle', { plan: plan.name, date: fDate(plan.effective_on) })} text={t('live.serviceOptions.willSwitchText', { amount: money(plan.new_price_minor, plan.currency) })} />
                  )}
                  <div style={{ display: 'flex', gap: 8 }}>
                    <button type="button" className="btn primary" disabled={busy} onClick={() => void run(() => hub.portalStore.changePlan(serviceId, plan.plan_id, plan.total_minor), t('live.serviceOptions.changeScheduled'))}>
                      {busy ? t('live.serviceOptions.processing') : plan.direction === 'upgrade' ? t('live.serviceOptions.payAndChange', { total: money(plan.total_minor, plan.currency) }) : t('live.serviceOptions.scheduleChange')}
                    </button>
                    <button type="button" className="btn ghost" onClick={() => setPlan(null)}>{t('live.serviceOptions.back')}</button>
                  </div>
                </div>
              ) : (
                <div style={{ display: 'grid', gap: 8 }}>
                  {o.plan_change.plans.map((p) => (
                    <div key={p.plan_id} style={{ display: 'flex', gap: 12, justifyContent: 'space-between', alignItems: 'center', flexWrap: 'wrap', border: '1px solid var(--border)', borderRadius: 8, padding: '10px 14px' }}>
                      <span>
                        <b>{p.name}</b>
                        <small className="sub" style={{ display: 'block' }}>{t('live.serviceOptions.plusTaxOnRenewal', { amount: money(p.new_price_minor, p.currency) })}{p.disk_mb ? ` · ${p.disk_mb >= 1024 ? `${Number((p.disk_mb / 1024).toFixed(1))} GB` : `${p.disk_mb} MB`}` : ''}</small>
                        {p.blocked_reason ? <small style={{ color: 'var(--warn-text)' }}>{p.blocked_reason}</small> : null}
                      </span>
                      <button type="button" className="btn sm" disabled={p.blocked_reason !== null} onClick={() => setPlan(p)}>{p.direction === 'upgrade' ? t('live.serviceOptions.upgradeToday', { total: money(p.total_minor, p.currency) }) : t('live.serviceOptions.downgradeAtEnd')}</button>
                    </div>
                  ))}
                </div>
              )
            ) : null}
            {panel === 'renew' ? (
              !o.renewal.available || o.renewal.total_minor === undefined || !o.renewal.currency ? why(o.renewal.reason, o.renewal.invoice_id) : (
                <div style={{ display: 'grid', gap: 12 }}>
                  <Kv rows={[[t('live.serviceOptions.period'), <span className="num">{t('live.serviceOptions.periodRange', { start: fDate(o.renewal.period_start), end: fDate(o.renewal.period_end) })}</span>], [t('live.serviceOptions.totalWithTax'), <b className="num">{money(o.renewal.total_minor, o.renewal.currency)}</b>]]} />
                  <div><button type="button" className="btn primary" disabled={busy} onClick={() => void run(() => hub.portalStore.renew(serviceId, o.renewal.total_minor!), '')}>{busy ? t('live.serviceOptions.goingToMercadoPago') : t('live.serviceOptions.pay', { total: money(o.renewal.total_minor, o.renewal.currency) })}</button></div>
                </div>
              )
            ) : null}
            {panel === 'cancel' ? (
              !o.cancellation.available ? why(o.cancellation.reason, null) : (
                <form onSubmit={(e) => { e.preventDefault(); void run(() => hub.portalStore.cancelService(serviceId, when, reason.trim()), t('live.serviceOptions.cancelReceived')); }} style={{ display: 'grid', gap: 12 }}>
                  <Alert tone="warn" title={t('live.serviceOptions.beforeCancelTitle')} text={t('live.serviceOptions.beforeCancelText')} />
                  <fieldset style={{ border: 0, padding: 0, margin: 0, display: 'grid', gap: 6 }}>
                    <legend style={{ fontWeight: 600, marginBottom: 6 }}>{t('live.serviceOptions.when')}</legend>
                    <label><input type="radio" name="when" checked={when === 'end_of_period'} onChange={() => setWhen('end_of_period')} /> {o.cancellation.due_date ? t('live.serviceOptions.atEndOn', { date: fDate(o.cancellation.due_date) }) : t('live.serviceOptions.atEnd')}</label>
                    <label><input type="radio" name="when" checked={when === 'immediate'} onChange={() => setWhen('immediate')} /> {t('live.serviceOptions.asSoonAsPossible')}</label>
                  </fieldset>
                  <Field label={t('live.serviceOptions.whyCancel')}><textarea className="input" rows={3} minLength={3} maxLength={1000} required value={reason} onChange={(e) => setReason(e.target.value)} /></Field>
                  <div><button type="submit" className="btn primary" disabled={busy || reason.trim().length < 3}>{busy ? t('live.serviceOptions.sending') : t('live.serviceOptions.requestCancellation')}</button></div>
                </form>
              )
            ) : null}
          </>
        ) : null}
      </div>
    </Card>
  );
}
