import { useState } from 'react';
import type { DomainRegistration } from '@hub/api';
import { href } from '../../../app/routeMeta';
import { useApp } from '../../../app/context';
import { Chip, Note } from '../../../components/ui';
import { errorText, fDate, useCan, useLoad } from '../clientes/shared';
import { ordersApi } from './shared';

const STATE: Record<DomainRegistration['state'], [string, string]> = {
  pending: ['Por registrar', ''], in_progress: ['Registrando', 'info'], retrying: ['Se reintentará solo', 'warn'], needs_attention: ['Requiere atención', 'err'], registered: ['Registrado', 'ok'], in_transfer: ['Traslado en trámite', 'info'], completed: ['Trasladado', 'ok'],
};

/** Dominios comprados o traídos de otra empresa: en qué quedó el registro y cómo resolver lo que no salió solo. */
export function DomainRegistrations({ orderId, onChanged }: { orderId: string; onChanged: () => void }) {
  const { toast } = useApp();
  const can = useCan();
  const res = useLoad(() => ordersApi.domainRegistrations(orderId), [orderId]);
  const [busy, setBusy] = useState(false);
  const [manual, setManual] = useState<string | null>(null);
  const [date, setDate] = useState('');
  const [msg, setMsg] = useState<string | null>(null);
  const canRun = can('orders.provisioning_run.create');

  const run = async (fn: () => Promise<void>) => {
    setBusy(true);
    setMsg(null);
    try {
      await fn();
      onChanged();
    } catch (e) {
      setMsg(errorText(e));
    } finally {
      setBusy(false);
    }
  };

  return (
    <>
      <h3 style={{ margin: '16px 0 8px' }}>Dominio</h3>
      {res.error ? <Note kind="warn" icon="tri" role="alert">{errorText(res.error)}</Note> : !res.data ? <p className="sub">Cargando…</p> : res.data.map((d) => (
        <div key={d.order_item_id} style={{ display: 'grid', gap: 8 }}>
          <div>
            {d.domain_id ? <a className="mono" href={href('dominios', d.domain_id)}>{d.domain}</a> : <b className="mono">{d.domain}</b>} <Chip kind={STATE[d.state][1]}>{STATE[d.state][0]}</Chip>
            {d.registry_expires_at ? <span className="sub"> · vence {fDate(d.registry_expires_at)}</span> : null}
          </div>
          {d.message && d.state !== 'in_progress' ? <Note kind="warn" icon="tri">{d.message}</Note> : null}
          {canRun && !['registered', 'completed', 'in_progress'].includes(d.state) ? (
            <div style={{ display: 'flex', gap: 8, flexWrap: 'wrap', alignItems: 'end' }}>
              {d.state === 'in_transfer' ? null : <button type="button" className="btn sm" disabled={busy} onClick={() => void run(async () => {
                const r = await ordersApi.retryDomainRegistration(orderId, d.order_item_id);
                res.setData(r.data);
                const ok = ['registered', 'submitted', 'completed'].includes(r.meta.result);
                toast(ok ? (d.kind === 'transfer' ? 'Traslado pedido' : 'Dominio registrado') : 'Aún no se pudo', r.meta.message, ok ? undefined : 'warn');
              })}>{busy ? 'Procesando…' : 'Intentar ahora'}</button>}
              {can('domains.domain.create') && manual !== d.order_item_id ? <button type="button" className="btn sm ghost" onClick={() => setManual(d.order_item_id)}>{d.kind === 'transfer' ? 'Ya llegó al registrador' : 'Ya lo registré a mano'}</button> : null}
              {manual === d.order_item_id ? (
                <>
                  <label className="field">Vence en el registrador<input type="date" className="input" value={date} onChange={(e) => setDate(e.target.value)} /></label>
                  <button type="button" className="btn sm primary" disabled={busy || !date} onClick={() => void run(async () => {
                    res.setData(await ordersApi.completeDomainRegistration(orderId, d.order_item_id, date));
                    setManual(null);
                    toast('Dominio anotado', d.domain);
                  })}>Guardar</button>
                </>
              ) : null}
            </div>
          ) : null}
        </div>
      ))}
      {msg ? <Note kind="warn" icon="tri" role="alert" style={{ marginTop: 8 }}>{msg}</Note> : null}
    </>
  );
}
