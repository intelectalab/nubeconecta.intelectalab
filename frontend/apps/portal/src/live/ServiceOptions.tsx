/** Lo que el cliente puede hacer con un servicio suyo: cambiar de plan, renovar por adelantado o cancelar. */
import { useState, type ReactNode } from 'react';
import { type PlanOption, type ServiceRequest } from '@hub/api';
import { hub } from '../auth/client';
import { Alert, Card, Field, Kv, Loading, type Tone } from '../components/ui';
import { errorText, Failed, fDate, money, useLoad } from './shared';

type Panel = 'plan' | 'renew' | 'cancel';
const OPEN = ['requested', 'pending_payment', 'scheduled', 'applying'];

function describe(r: ServiceRequest): { title: string; text: string; tone: Tone } {
  if (r.type === 'cancellation') {
    if (r.status === 'requested') return { title: 'Pidió cancelar este servicio', text: 'Lo revisaremos y le confirmaremos. Mientras tanto sigue funcionando.', tone: 'warn' };
    if (r.status === 'scheduled') return { title: `Este servicio se cancela el ${fDate(r.effective_on)}`, text: 'Hasta ese día funciona con normalidad y no se le cobrará otro periodo.', tone: 'warn' };
    return { title: 'No se canceló el servicio', text: r.resolution_note ?? '', tone: 'info' };
  }
  const plan = r.to_plan?.name ?? 'el plan nuevo';
  if (r.status === 'pending_payment') return { title: `Falta pagar el cambio a ${plan}`, text: 'Su plan actual no cambia hasta que pague.', tone: 'warn' };
  if (r.status === 'scheduled') return { title: `Cambia a ${plan} el ${fDate(r.effective_on)}`, text: 'Hasta ese día conserva su plan actual.', tone: 'info' };
  if (r.status === 'applying') return { title: `Estamos cambiando su plan a ${plan}`, text: 'Le tomará poco tiempo. Su servicio sigue funcionando.', tone: 'info' };
  return { title: 'No se cambió el plan', text: r.resolution_note ?? '', tone: 'info' };
}

export function ServiceOptionsCard({ serviceId, canRenew, canRequest, openInvoice, onChanged }: { serviceId: string; canRenew: boolean; canRequest: boolean; openInvoice: (id: string) => void; onChanged: () => void }) {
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
    <Alert tone="info" title={reasonText ?? 'No disponible.'} action={invoice ? <button type="button" className="btn sm primary" onClick={() => openInvoice(invoice)}>Pagar factura</button> : undefined} />
  );
  const tab = (id: Panel, label: string): ReactNode => <button type="button" className={`btn${panel === id ? ' primary' : ''}`} aria-expanded={panel === id} onClick={() => { setPanel(panel === id ? null : id); setMsg(null); setPlan(null); }}>{label}</button>;

  return (
    <Card title="Opciones de este servicio" icon="sliders">
      <div className="card-b" style={{ display: 'grid', gap: 14 }}>
        {res.error ? <Failed error={res.error} onRetry={res.reload} /> : null}
        {res.loading && !o ? <Loading inCard /> : null}
        {msg ? <Alert tone={msg.tone} role={msg.tone === 'danger' ? 'alert' : 'status'} title={msg.text} /> : null}
        {shown && info ? (
          <Alert tone={info.tone} title={info.title} text={info.text} action={shown.can_cancel && canRequest ? (
            <span style={{ display: 'flex', gap: 8, flexWrap: 'wrap' }}>
              {shown.status === 'pending_payment' && shown.to_plan ? (
                // Mismo plan: el servidor reusa el cobro ya calculado y no pide el importe otra vez.
                <button type="button" className="btn sm primary" disabled={busy} onClick={() => void run(() => hub.portalStore.changePlan(serviceId, shown.to_plan!.id, 0), '')}>Continuar con el pago</button>
              ) : null}
              <button type="button" className="btn sm" disabled={busy} onClick={() => void run(() => hub.portalStore.withdraw(serviceId, shown.id), shown.type === 'cancellation' ? 'Listo: su servicio continúa.' : 'Cambio de plan anulado.')}>
                {shown.type === 'cancellation' ? 'Conservar el servicio' : 'Anular el cambio'}
              </button>
            </span>
          ) : undefined} />
        ) : null}
        {o ? (
          <>
            <div style={{ display: 'flex', gap: 8, flexWrap: 'wrap' }}>
              {canRequest && !open ? tab('plan', 'Cambiar de plan') : null}
              {canRenew ? tab('renew', 'Renovar ahora') : null}
              {canRequest && !open ? tab('cancel', 'Cancelar servicio') : null}
            </div>
            {panel === 'plan' ? (
              !o.plan_change.available ? why(o.plan_change.reason, o.plan_change.invoice_id) : plan ? (
                <div style={{ display: 'grid', gap: 12 }}>
                  {plan.direction === 'upgrade' ? (
                    <Kv rows={[
                      ['Plan nuevo', <b>{plan.name}</b>],
                      [`Plan nuevo por ${plan.days_left} día(s)`, <span className="num">{money(plan.charge_minor, plan.currency)}</span>],
                      ['Menos lo que ya pagó', <span className="num">− {money(plan.credit_minor, plan.currency)}</span>],
                      ['IGV', <span className="num">{money(plan.tax_minor, plan.currency)}</span>],
                      ['Total de hoy', <b className="num">{money(plan.total_minor, plan.currency)}</b>],
                      ['Al renovar', <span className="num">{money(plan.new_price_minor, plan.currency)} más IGV</span>],
                    ]} />
                  ) : (
                    <Alert tone="info" title={`Pasará a ${plan.name} el ${fDate(plan.effective_on)}`} text={`Hoy no paga nada. Conserva su plan actual hasta esa fecha y luego renovará por ${money(plan.new_price_minor, plan.currency)} más IGV. No hay devolución por el tiempo que queda.`} />
                  )}
                  <div style={{ display: 'flex', gap: 8 }}>
                    <button type="button" className="btn primary" disabled={busy} onClick={() => void run(() => hub.portalStore.changePlan(serviceId, plan.plan_id, plan.total_minor), 'Listo: el cambio quedó programado.')}>
                      {busy ? 'Procesando…' : plan.direction === 'upgrade' ? `Pagar ${money(plan.total_minor, plan.currency)} y cambiar` : 'Programar el cambio'}
                    </button>
                    <button type="button" className="btn ghost" onClick={() => setPlan(null)}>Volver</button>
                  </div>
                </div>
              ) : (
                <div style={{ display: 'grid', gap: 8 }}>
                  {o.plan_change.plans.map((p) => (
                    <div key={p.plan_id} style={{ display: 'flex', gap: 12, justifyContent: 'space-between', alignItems: 'center', flexWrap: 'wrap', border: '1px solid var(--border)', borderRadius: 8, padding: '10px 14px' }}>
                      <span>
                        <b>{p.name}</b>
                        <small className="sub" style={{ display: 'block' }}>{money(p.new_price_minor, p.currency)} más IGV al renovar{p.disk_mb ? ` · ${p.disk_mb >= 1024 ? `${Number((p.disk_mb / 1024).toFixed(1))} GB` : `${p.disk_mb} MB`}` : ''}</small>
                        {p.blocked_reason ? <small style={{ color: 'var(--warn-text)' }}>{p.blocked_reason}</small> : null}
                      </span>
                      <button type="button" className="btn sm" disabled={p.blocked_reason !== null} onClick={() => setPlan(p)}>{p.direction === 'upgrade' ? `Subir · hoy ${money(p.total_minor, p.currency)}` : 'Bajar al vencer'}</button>
                    </div>
                  ))}
                </div>
              )
            ) : null}
            {panel === 'renew' ? (
              !o.renewal.available || o.renewal.total_minor === undefined || !o.renewal.currency ? why(o.renewal.reason, o.renewal.invoice_id) : (
                <div style={{ display: 'grid', gap: 12 }}>
                  <Kv rows={[['Periodo', <span className="num">{fDate(o.renewal.period_start)} al {fDate(o.renewal.period_end)}</span>], ['Total con IGV', <b className="num">{money(o.renewal.total_minor, o.renewal.currency)}</b>]]} />
                  <div><button type="button" className="btn primary" disabled={busy} onClick={() => void run(() => hub.portalStore.renew(serviceId, o.renewal.total_minor!), '')}>{busy ? 'Llevándolo a Mercado Pago…' : `Pagar ${money(o.renewal.total_minor, o.renewal.currency)}`}</button></div>
                </div>
              )
            ) : null}
            {panel === 'cancel' ? (
              !o.cancellation.available ? why(o.cancellation.reason, null) : (
                <form onSubmit={(e) => { e.preventDefault(); void run(() => hub.portalStore.cancelService(serviceId, when, reason.trim()), 'Recibimos su pedido. Le confirmaremos aquí.'); }} style={{ display: 'grid', gap: 12 }}>
                  <Alert tone="warn" title="Antes de cancelar, descargue sus archivos y correos" text="Al terminar, su web y sus correos dejarán de funcionar. Una persona confirmará su pedido." />
                  <fieldset style={{ border: 0, padding: 0, margin: 0, display: 'grid', gap: 6 }}>
                    <legend style={{ fontWeight: 600, marginBottom: 6 }}>¿Cuándo?</legend>
                    <label><input type="radio" name="when" checked={when === 'end_of_period'} onChange={() => setWhen('end_of_period')} /> Al vencer{o.cancellation.due_date ? `, el ${fDate(o.cancellation.due_date)}` : ''} (recomendado)</label>
                    <label><input type="radio" name="when" checked={when === 'immediate'} onChange={() => setWhen('immediate')} /> Cuanto antes, sin devolución por los días que quedan</label>
                  </fieldset>
                  <Field label="¿Por qué desea cancelar? *"><textarea className="input" rows={3} minLength={3} maxLength={1000} required value={reason} onChange={(e) => setReason(e.target.value)} /></Field>
                  <div><button type="submit" className="btn primary" disabled={busy || reason.trim().length < 3}>{busy ? 'Enviando…' : 'Pedir la cancelación'}</button></div>
                </form>
              )
            ) : null}
          </>
        ) : null}
      </div>
    </Card>
  );
}
