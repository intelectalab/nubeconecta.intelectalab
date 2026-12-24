/**
 * Ventas en línea: qué falta para cobrar y los interruptores de lo que el cliente puede comprar o hacer
 * por su cuenta, en la web y en su área. Cada interruptor es un ajuste del sistema (docs/09).
 */
import { useState } from 'react';
import { isProblem, type OnlineSalesReadiness, type SettingDefinition } from '@hub/api';
import { useApp } from '../../app/context';
import { Icon } from '../../components/Icon';
import { Note, PageHead, Skeleton, Switch } from '../../components/ui';
import { hub } from '../../auth/client';
import { errorText, settingsApi, useCan, useLoad } from './configuracion/shared';

interface Option { key: string; title: string; help: string }
const GROUPS: { title: string; sub: string; options: Option[] }[] = [
  { title: 'En su página web', sub: 'Vale para «Mi sitio» y para una web propia conectada.', options: [
    { key: 'orders.online.enabled', title: 'Vender en línea', help: 'Interruptor general. Apagado, nadie puede comprar.' },
    { key: 'web_connector.embed.checkout_enabled', title: 'Comprar desde la página web', help: 'Los botones «Contratar» abren la compra y cobran con Mercado Pago.' },
    { key: 'orders.online.domain_purchase_enabled', title: 'Comprar dominios', help: 'El dominio se registra solo cuando el pago se confirma. Es una compra real en su registrador.' },
  ] },
  { title: 'En el área de clientes', sub: 'Lo que cada cliente puede hacer sin pedir ayuda.', options: [
    { key: 'portal.actions.purchase.enabled', title: 'Contratar más servicios', help: 'Ve sus planes y compra con sus datos ya puestos.' },
    { key: 'portal.actions.renewal.enabled', title: 'Renovar antes del vencimiento', help: 'Paga el siguiente periodo por adelantado.' },
    { key: 'portal.actions.plan_change.enabled', title: 'Cambiar de plan', help: 'Al subir paga la diferencia. Al bajar, el cambio se aplica al vencer.' },
    { key: 'portal.actions.cancellation.enabled', title: 'Pedir la cancelación', help: 'Usted la confirma en «Solicitudes de clientes».' },
    { key: 'portal.actions.domain_transfer.enabled', title: 'Traer un dominio de otra empresa', help: 'Antes, cargue el precio de traslado de cada extensión.' },
  ] },
];

export default function VentasEnLineaView() {
  const can = useCan();
  const { toast } = useApp();
  const [busy, setBusy] = useState<string | null>(null);
  const ready = useLoad<OnlineSalesReadiness>(() => hub.webConnector.salesReadiness(), []);
  const settings = useLoad<{ data: SettingDefinition[]; meta: { total: number } }>(() => settingsApi.settings.list(), []);
  const byKey = new Map((settings.data?.data ?? []).map((s) => [s.key, s]));

  const change = async (s: SettingDefinition, title: string, value: boolean) => {
    if (value && s.key === 'orders.online.domain_purchase_enabled' && !window.confirm('Cada dominio pagado se comprará de verdad en su registrador, con el saldo de su cuenta. ¿Activar?')) return;
    setBusy(s.key);
    try {
      await settingsApi.settings.put(s.key, { scope_type: 'global', value, version: s.effective.version ?? undefined });
      toast(value ? 'Activado' : 'Desactivado', title);
      settings.reload();
      ready.reload();
    } catch (e) {
      toast('No se pudo guardar', isProblem(e) && e.status === 409 ? 'Otra persona lo cambió. Vuelva a intentarlo.' : errorText(e), 'err');
      if (isProblem(e) && e.status === 409) settings.reload();
    } finally { setBusy(null); }
  };

  const missing = (ready.data?.items ?? []).filter((i) => !i.done).length;
  return <>
    <PageHead crumbs={[['Configuración', 'ventas-en-linea'], ['Ventas en línea', 'ventas-en-linea']]} title="Ventas en línea" sub="Prepare el cobro y elija qué pueden hacer sus clientes por su cuenta." />

    <section className="card" style={{ marginBottom: 16 }}>
      <div className="card-h"><h2 className="sec">{!ready.data ? 'Para empezar a vender' : ready.data.ready ? 'Todo listo para vender' : missing === 1 ? 'Falta 1 paso para vender' : `Faltan ${missing} pasos para vender`}</h2></div>
      <div className="card-b">
        {ready.error ? <Note kind="warn" role="alert">{errorText(ready.error)} <button className="btn sm" onClick={ready.reload}>Reintentar</button></Note> : !ready.data ? <Skeleton rows={6} /> : (
          <ol style={{ listStyle: 'none', margin: 0, padding: 0 }}>{ready.data.items.map((i) => (
            <li key={i.key} style={{ display: 'flex', gap: 12, alignItems: 'center', padding: '11px 0', borderBottom: '1px solid var(--border)' }}>
              <span style={{ color: i.done ? 'var(--ok)' : 'var(--muted)', display: 'inline-flex' }}><Icon name={i.done ? 'check' : 'clock'} /></span>
              <span style={{ flex: 1 }}><strong>{i.title}</strong><span className="sr-only">{i.done ? ': listo' : ': pendiente'}</span>{i.done ? null : <small className="sub" style={{ display: 'block' }}>{i.help}</small>}</span>
              {!i.done && i.screen && i.screen !== 'ventas-en-linea' ? <a className="btn sm" href={`#${i.screen}`}>Resolver</a> : null}
            </li>
          ))}</ol>
        )}
      </div>
    </section>

    {GROUPS.map((g) => (
      <section className="card" style={{ marginBottom: 16 }} key={g.title}>
        <div className="card-h"><div><h2 className="sec">{g.title}</h2><small className="sub">{g.sub}</small></div></div>
        <div className="card-b">
          {settings.error ? <Note kind="warn" role="alert">{errorText(settings.error)} <button className="btn sm" onClick={settings.reload}>Reintentar</button></Note> : !settings.data ? <Skeleton rows={g.options.length} /> : g.options.map((o) => {
            const s = byKey.get(o.key);
            if (!s) return null;
            const on = (s.effective.value ?? s.default) === true;
            return (
              <div key={o.key} style={{ display: 'flex', gap: 16, alignItems: 'center', justifyContent: 'space-between', padding: '11px 0', borderBottom: '1px solid var(--border)' }}>
                <div><strong>{o.title}</strong><small className="sub" style={{ display: 'block' }}>{o.help}</small></div>
                <Switch checked={on} label={o.title} disabled={busy !== null || !can(s.edit_permission)} onChange={(v) => void change(s, o.title, v)}>{busy === o.key ? 'Guardando…' : on ? 'Activado' : 'Apagado'}</Switch>
              </div>
            );
          })}
        </div>
      </section>
    ))}
  </>;
}
