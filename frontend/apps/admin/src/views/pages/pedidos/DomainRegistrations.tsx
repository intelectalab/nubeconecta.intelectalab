import { useTranslation } from 'react-i18next';
import i18n from '../../../i18n';
import { useState } from 'react';
import type { DomainRegistration } from '@hub/api';
import { href } from '../../../app/routeMeta';
import { useApp } from '../../../app/context';
import { Chip, Note } from '../../../components/ui';
import { errorText, fDate, useCan, useLoad } from '../clientes/shared';
import { ordersApi } from './shared';

// Textos propios de la vista, co-ubicados en su espacio de nombres.
const NS = 'domain-registrations';
i18n.addResourceBundle('es', NS, {
  pending: 'Por registrar',
  in_progress: 'Registrando',
  retrying: 'Se reintentará solo',
  needs_attention: 'Requiere atención',
  registered: 'Registrado',
  in_transfer: 'Traslado en trámite',
  completed: 'Trasladado',
  domain: 'Dominio',
  loading: 'Cargando…',
  expires: 'vence {{date}}',
  transferRequested: 'Traslado pedido',
  domainRegistered: 'Dominio registrado',
  notYet: 'Aún no se pudo',
  processing: 'Procesando…',
  tryNow: 'Intentar ahora',
  arrived: 'Ya llegó al registrador',
  manual: 'Ya lo registré a mano',
  registryExpiry: 'Vence en el registrador',
  recorded: 'Dominio anotado',
  save: 'Guardar',
}, true, true);
i18n.addResourceBundle('en', NS, {
  pending: 'To register',
  in_progress: 'Registering',
  retrying: 'Will retry automatically',
  needs_attention: 'Needs attention',
  registered: 'Registered',
  in_transfer: 'Transfer in progress',
  completed: 'Transferred',
  domain: 'Domain',
  loading: 'Loading…',
  expires: 'expires {{date}}',
  transferRequested: 'Transfer requested',
  domainRegistered: 'Domain registered',
  notYet: 'Not done yet',
  processing: 'Processing…',
  tryNow: 'Try now',
  arrived: 'It already arrived at the registrar',
  manual: 'I already registered it manually',
  registryExpiry: 'Expiry at the registrar',
  recorded: 'Domain recorded',
  save: 'Save',
}, true, true);

const STATE_TONE: Record<DomainRegistration['state'], string> = {
  pending: '', in_progress: 'info', retrying: 'warn', needs_attention: 'err', registered: 'ok', in_transfer: 'info', completed: 'ok',
};

/** Dominios comprados o traídos de otra empresa: en qué quedó el registro y cómo resolver lo que no salió solo. */
export function DomainRegistrations({ orderId, onChanged }: { orderId: string; onChanged: () => void }) {
  const { t } = useTranslation(NS);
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
      <h3 style={{ margin: '16px 0 8px' }}>{t('domain')}</h3>
      {res.error ? <Note kind="warn" icon="tri" role="alert">{errorText(res.error)}</Note> : !res.data ? <p className="sub">{t('loading')}</p> : res.data.map((d) => (
        <div key={d.order_item_id} style={{ display: 'grid', gap: 8 }}>
          <div>
            {d.domain_id ? <a className="mono" href={href('dominios', d.domain_id)}>{d.domain}</a> : <b className="mono">{d.domain}</b>} <Chip kind={STATE_TONE[d.state]}>{t(d.state)}</Chip>
            {d.registry_expires_at ? <span className="sub"> · {t('expires', { date: fDate(d.registry_expires_at) })}</span> : null}
          </div>
          {d.message && d.state !== 'in_progress' ? <Note kind="warn" icon="tri">{d.message}</Note> : null}
          {canRun && !['registered', 'completed', 'in_progress'].includes(d.state) ? (
            <div style={{ display: 'flex', gap: 8, flexWrap: 'wrap', alignItems: 'end' }}>
              {d.state === 'in_transfer' ? null : <button type="button" className="btn sm" disabled={busy} onClick={() => void run(async () => {
                const r = await ordersApi.retryDomainRegistration(orderId, d.order_item_id);
                res.setData(r.data);
                const ok = ['registered', 'submitted', 'completed'].includes(r.meta.result);
                toast(ok ? (d.kind === 'transfer' ? t('transferRequested') : t('domainRegistered')) : t('notYet'), r.meta.message, ok ? undefined : 'warn');
              })}>{busy ? t('processing') : t('tryNow')}</button>}
              {can('domains.domain.create') && manual !== d.order_item_id ? <button type="button" className="btn sm ghost" onClick={() => setManual(d.order_item_id)}>{d.kind === 'transfer' ? t('arrived') : t('manual')}</button> : null}
              {manual === d.order_item_id ? (
                <>
                  <label className="field">{t('registryExpiry')}<input type="date" className="input" value={date} onChange={(e) => setDate(e.target.value)} /></label>
                  <button type="button" className="btn sm primary" disabled={busy || !date} onClick={() => void run(async () => {
                    res.setData(await ordersApi.completeDomainRegistration(orderId, d.order_item_id, date));
                    setManual(null);
                    toast(t('recorded'), d.domain);
                  })}>{t('save')}</button>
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
