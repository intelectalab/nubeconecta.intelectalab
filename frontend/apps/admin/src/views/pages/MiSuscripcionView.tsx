/**
 * Vista «mi-suscripcion» (#mi-suscripcion) — Multitenancy Fase 2: la suscripción
 * del PROPIO inquilino a la plataforma (NubeConecta). La usa el staff del
 * inquilino, no el operador. El backend resuelve la cuenta por la organización
 * del usuario autenticado (sin fuga entre inquilinos) y expone su plan, estado y
 * facturas, y permite pagarlas por Mercado Pago. Si la organización no es un
 * inquilino (p. ej. la operadora), la API responde 404 y la vista lo explica.
 */
import { useState } from 'react';
import { type MySubscription, type MySubscriptionInvoice, type TenantAccountStatus, type TenantUsageLimits } from '@hub/api';
import { useApp } from '../../app/context';
import type { ViewProps } from '../../app/routes';
import { DataTable, type Column } from '../../components/DataTable';
import { Chip, EmptyState, Note, PageHead, Skeleton } from '../../components/ui';
import { downloadBlob, errorText, fDate, moneyMinor, useCan, useLoad } from './clientes/shared';
import { hub } from '../../auth/client';

const tenancy = hub.tenancy;

const STATUS_CHIP: Record<TenantAccountStatus, 'ok' | 'info' | 'warn' | 'danger' | ''> = {
  trial: 'info', active: 'ok', past_due: 'warn', suspended: 'danger', cancelled: '', closed: '',
};
const STATUS_LABEL: Record<TenantAccountStatus, string> = {
  trial: 'En prueba', active: 'Activa', past_due: 'Pago pendiente', suspended: 'Suspendida', cancelled: 'Cancelada', closed: 'Cerrada',
};
const CYCLE_LABEL: Record<string, string> = { monthly: 'mensual', annual: 'anual' };

const METRIC_LABEL: Record<keyof TenantUsageLimits, string> = {
  staff_users: 'Usuarios internos', customers: 'Clientes', services: 'Servicios', brands: 'Marcas',
};
const METRICS: (keyof TenantUsageLimits)[] = ['customers', 'services', 'staff_users', 'brands'];

function UsageBar({ metric, used, cap }: { metric: keyof TenantUsageLimits; used: number; cap: number | null }) {
  const pct = cap === null || cap <= 0 ? 0 : Math.min(100, Math.round((used / cap) * 100));
  const near = cap !== null && pct >= 90;
  const full = cap !== null && used >= cap;
  return (
    <div style={{ display: 'grid', gap: 4 }}>
      <div style={{ display: 'flex', justifyContent: 'space-between', fontSize: 13 }}>
        <span>{METRIC_LABEL[metric]}</span>
        <span className="muted">{used}{cap === null ? ' · ilimitado' : ` / ${cap}`}</span>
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
const INVOICE_LABEL: Record<string, string> = {
  paid: 'Pagada', issued: 'Emitida', partially_paid: 'Pago parcial', overdue: 'Vencida', draft: 'Borrador', void: 'Anulada',
};

export default function MiSuscripcionView(_props: ViewProps) {
  const res = useLoad(() => tenancy.getMySubscription(), []);
  const notTenant = res.error && (res.error as { status?: number }).status === 404;

  return (
    <>
      <PageHead title="Mi suscripción" sub="Tu suscripción a la plataforma: el plan que tu empresa tiene contratado, su estado y tus comprobantes de pago." />
      {res.error
        ? notTenant
          ? <div className="card"><div className="card-b"><EmptyState title="Sin suscripción de plataforma" text="Esta organización no es un inquilino de la plataforma, así que no tiene una suscripción que mostrar aquí." icon="building" /></div></div>
          : <div className="card"><div className="card-b"><Note kind="warn">No se pudo cargar: {errorText(res.error)} <button className="btn sm" onClick={res.reload}>Reintentar</button></Note></div></div>
        : res.loading || !res.data
          ? <div className="card"><div className="card-b"><Skeleton rows={6} /></div></div>
          : <Loaded sub={res.data} reload={res.reload} />}
    </>
  );
}

function Loaded({ sub, reload }: { sub: MySubscription; reload: () => void }) {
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
  const trialLeftText = trialDaysLeft == null ? '' : trialDaysLeft === 0 ? 'último día' : `faltan ${trialDaysLeft} día${trialDaysLeft === 1 ? '' : 's'}`;

  const exportData = async () => {
    setExporting(true);
    try {
      const blob = await tenancy.downloadMyData();
      downloadBlob(blob, `mis-datos-${new Date().toISOString().slice(0, 10)}.zip`);
      toast('Exportación lista', 'Se descargó un ZIP con tus datos.');
    } catch (e) {
      toast('No se pudo exportar', errorText(e), 'err');
    } finally {
      setExporting(false);
    }
  };

  const downloadInvoice = async (i: MySubscriptionInvoice) => {
    setDocBusy(i.id);
    try {
      const blob = await tenancy.downloadMyInvoice(i.id);
      downloadBlob(blob, `${i.number || 'comprobante'}.pdf`);
    } catch (e) {
      toast('No se pudo descargar', errorText(e), 'err');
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
      title: 'Cambiar de plan',
      body: <p>Tu plan cambiará a <strong>{target.name}</strong>. Los nuevos límites aplican de inmediato; el precio nuevo se cobra en tu próxima renovación.</p>,
      okLabel: 'Cambiar de plan',
      onOk: async () => {
        setBusy(true);
        try {
          await tenancy.changeMyPlan(planId);
          toast('Plan actualizado', 'Tu nuevo plan ya está activo.');
          setPlanId('');
          reload();
        } catch (e) {
          toast('No se pudo cambiar de plan', errorText(e), 'err');
        } finally {
          setBusy(false);
        }
      },
    });
  };

  const doCancel = () => {
    const r = reason.trim();
    if (r.length < 3) {
      toast('Falta el motivo', 'Cuéntanos por qué quieres cancelar.', 'err');
      return;
    }
    dialogs.confirm({
      title: 'Cancelar suscripción',
      body: <p>Tu suscripción se cancelará al <strong>final del periodo que ya pagaste</strong>. Hasta entonces sigues usando el servicio con normalidad; después podrás descargar una copia de tus datos.</p>,
      okLabel: 'Programar cancelación',
      onOk: async () => {
        setBusy(true);
        try {
          await tenancy.cancelMySubscription(r);
          toast('Cancelación programada', 'Se cancelará al terminar tu periodo pagado.');
          setReason('');
          reload();
        } catch (e) {
          toast('No se pudo cancelar', errorText(e), 'err');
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
      title: 'Activar suscripción',
      body: <p>Se creará tu suscripción al plan <strong>{sub.plan?.name ?? 'contratado'}</strong> y se emitirá la primera factura. Luego podrás pagarla con tarjeta.</p>,
      okLabel: 'Activar',
      onOk: async () => {
        setBusy(true);
        try {
          await tenancy.subscribeMine();
          toast('Suscripción activada', 'Ya puedes pagar tu primera factura.');
          reload();
        } catch (e) {
          toast('No se pudo activar', errorText(e), 'err');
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
      toast('No se pudo iniciar el pago', errorText(e), 'err');
      setBusy(false);
    }
  };

  const cols: Column<MySubscriptionInvoice>[] = [
    { key: 'number', header: 'Comprobante', render: (i) => <strong>{i.number}</strong> },
    { key: 'issue', header: 'Fecha', render: (i) => fDate(i.issue_date), sort: (i) => i.issue_date ?? '' },
    { key: 'total', header: 'Total', align: 'r', className: 'num', render: (i) => moneyMinor(i.total_minor, i.currency), sort: (i) => i.total_minor },
    { key: 'balance', header: 'Saldo', align: 'r', className: 'num', render: (i) => (i.balance_minor > 0 ? moneyMinor(i.balance_minor, i.currency) : '—') },
    { key: 'status', header: 'Estado', render: (i) => <Chip kind={INVOICE_CHIP[i.status] ?? ''}>{INVOICE_LABEL[i.status] ?? i.status}</Chip> },
    { key: 'doc', header: '', align: 'r', render: (i) => <button className="btn sm ghost" onClick={() => downloadInvoice(i)} disabled={docBusy === i.id}>{docBusy === i.id ? 'Descargando…' : 'PDF'}</button> },
  ];

  return (
    <>
      <div className="grid" style={{ gridTemplateColumns: 'repeat(auto-fit, minmax(220px, 1fr))', gap: 12, marginTop: 12 }}>
        <div className="card"><div className="card-b">
          <div className="muted sm">Plan contratado</div>
          <div style={{ fontSize: 20, fontWeight: 700, marginTop: 4 }}>{sub.plan?.name ?? 'Sin plan asignado'}</div>
          {sub.plan ? <div className="muted sm" style={{ marginTop: 2 }}>{moneyMinor(sub.plan.price_minor, sub.plan.currency)} · cobro {CYCLE_LABEL[sub.billing_cycle] ?? sub.billing_cycle}</div> : null}
        </div></div>
        <div className="card"><div className="card-b">
          <div className="muted sm">Estado de la cuenta</div>
          <div style={{ marginTop: 8 }}><Chip kind={STATUS_CHIP[sub.status] ?? ''}>{STATUS_LABEL[sub.status] ?? sub.status}</Chip></div>
          {sub.status === 'trial' && sub.trial_ends_at ? <div className="muted sm" style={{ marginTop: 6 }}>Prueba gratis hasta el {fDate(sub.trial_ends_at)}{trialLeftText ? ` · ${trialLeftText}` : ''}</div> : null}
          {!sub.subscribed && sub.status !== 'trial' ? <div className="muted sm" style={{ marginTop: 6 }}>Cobro aún no activado</div> : null}
          {sub.subscribed && sub.next_billing_date ? <div className="muted sm" style={{ marginTop: 6 }}>Próximo cobro el {fDate(sub.next_billing_date)}</div> : null}
        </div></div>
      </div>

      <div className="card" style={{ marginTop: 12 }}>
        <div className="card-h">Consumo de tu plan</div>
        <div className="card-b" style={{ display: 'grid', gridTemplateColumns: 'repeat(auto-fit, minmax(240px, 1fr))', gap: 16 }}>
          {METRICS.map((m) => <UsageBar key={m} metric={m} used={sub.usage[m] ?? 0} cap={sub.limits[m]} />)}
        </div>
        <div className="card-b" style={{ paddingTop: 0 }}><div className="muted sm">Cuando llegues a un tope no podrás crear más de ese recurso; para ampliarlo, cambia de plan o contrata un complemento con NubeConecta.</div></div>
      </div>

      {sub.status === 'trial' ? <Note style={{ marginTop: 12 }}>Estás en tu periodo de prueba gratis{sub.trial_ends_at ? ` hasta el ${fDate(sub.trial_ends_at)}` : ''}{trialLeftText ? ` (${trialLeftText})` : ''}. Usa la plataforma con todo tu plan sin pagar; cuando termine la prueba empezará el cobro con tu primera factura.</Note> : null}

      {sub.status === 'past_due' ? <Note kind="warn" style={{ marginTop: 12 }}>Tienes un pago pendiente. Paga tu factura para evitar la suspensión del servicio.</Note> : null}

      {sub.cancel_at ? <Note kind="warn" style={{ marginTop: 12 }}>Tu suscripción está programada para cancelarse el {fDate(sub.cancel_at)}. Si pagas o reactivas antes de esa fecha, seguirá activa.</Note> : null}

      {!sub.subscribed ? (
        <div className="card" style={{ marginTop: 12 }}><div className="card-b" style={{ display: 'flex', alignItems: 'center', justifyContent: 'space-between', gap: 12, flexWrap: 'wrap' }}>
          <div>
            <strong>{sub.status === 'trial' ? 'Activa tu suscripción' : 'Activa el cobro de tu suscripción'}</strong>
            <div className="muted sm">{sub.status === 'trial'
              ? `Estás probando la plataforma gratis${sub.trial_ends_at ? ` hasta el ${fDate(sub.trial_ends_at)}` : ''}. Cuando termine tu prueba se emitirá tu primera factura${sub.plan ? ` del plan ${sub.plan.name}` : ''}; si quieres, puedes activar el cobro antes.`
              : `Tu cuenta ya está activa${sub.plan ? ` con el plan ${sub.plan.name}` : ''}, pero todavía no se ha emitido tu primera factura. Actívala para empezar a facturar tu plan con NubeConecta.`}</div>
          </div>
          {canManage ? <button className="btn primary" onClick={startSubscribe} disabled={busy}>{sub.status === 'trial' ? 'Activar suscripción' : 'Activar y emitir primera factura'}</button> : null}
        </div></div>
      ) : null}

      <div className="card" style={{ marginTop: 12 }}>
        <div className="card-h" style={{ display: 'flex', alignItems: 'center', justifyContent: 'space-between' }}>
          <span>Mis comprobantes</span>
          {canPay ? <button className="btn primary sm" onClick={startPay} disabled={busy}>Pagar con tarjeta</button> : null}
        </div>
        {sub.invoices.length === 0
          ? <div className="card-b"><EmptyState title="Sin comprobantes" text={sub.subscribed ? 'Todavía no se ha emitido ninguna factura.' : 'Activa tu suscripción para recibir tu primera factura.'} icon="file" /></div>
          : <DataTable columns={cols} rows={sub.invoices} rowKey={(i) => i.id} caption="Comprobantes de la suscripción" />}
        {sub.subscribed && payable.length > 0 && !sub.card_payment_available
          ? <div className="card-b"><Note>El pago en línea no está disponible ahora mismo. Escríbele a NubeConecta para regularizar el pago.</Note></div>
          : null}
      </div>

      {canManage && sub.subscribed && !ending && (otherPlans.length > 0 || canCancel) ? (
        <div className="card" style={{ marginTop: 12 }}>
          <div className="card-h">Gestionar mi suscripción</div>
          {otherPlans.length > 0 ? (
            <div className="card-b" style={{ display: 'flex', alignItems: 'flex-end', gap: 12, flexWrap: 'wrap' }}>
              <label style={{ display: 'grid', gap: 4, flex: '1 1 260px' }}>
                <span className="sm">Cambiar de plan</span>
                <select className="input" value={planId} onChange={(e) => setPlanId(e.target.value)}>
                  <option value="">Elige un plan…</option>
                  {otherPlans.map((p) => <option key={p.id} value={p.id}>{p.name} — {moneyMinor(p.price_minor, p.currency)}</option>)}
                </select>
                <span className="muted sm">El plan nuevo aplica de inmediato; el precio se cobra en tu próxima renovación.</span>
              </label>
              <button className="btn" onClick={doChangePlan} disabled={busy || planId === ''}>Cambiar de plan</button>
            </div>
          ) : null}
          {canCancel ? (
            <div className="card-b" style={{ borderTop: otherPlans.length > 0 ? '1px solid var(--border, #e5e7eb)' : undefined }}>
              <strong>Cancelar mi suscripción</strong>
              <div className="muted sm" style={{ marginTop: 2, marginBottom: 8 }}>Se cancela al final del periodo que ya pagaste. Cuéntanos el motivo.</div>
              <textarea className="input" rows={2} maxLength={500} value={reason} onChange={(e) => setReason(e.target.value)} placeholder="Motivo de la cancelación" style={{ width: '100%' }} />
              <div style={{ marginTop: 8 }}><button className="btn danger" onClick={doCancel} disabled={busy || reason.trim().length < 3}>Programar cancelación</button></div>
            </div>
          ) : null}
        </div>
      ) : null}

      {canExport ? (
        <div className="card" style={{ marginTop: 12 }}>
          <div className="card-h">Tus datos</div>
          <div className="card-b" style={{ display: 'flex', alignItems: 'center', justifyContent: 'space-between', gap: 12, flexWrap: 'wrap' }}>
            <div>
              <strong>Exportar mis datos</strong>
              <div className="muted sm">{ending
                ? 'Tu suscripción terminó. Descarga una copia de tus datos (clientes, servicios, dominios y comprobantes) antes del cierre definitivo.'
                : 'Descarga en cualquier momento una copia de tus datos en un archivo ZIP.'}</div>
            </div>
            <button className={`btn ${ending ? 'primary' : ''}`} onClick={exportData} disabled={exporting}>{exporting ? 'Preparando…' : 'Descargar ZIP'}</button>
          </div>
        </div>
      ) : null}
    </>
  );
}
