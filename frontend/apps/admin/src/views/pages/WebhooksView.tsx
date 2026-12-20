/**
 * Vista «webhooks» (#webhooks) — Webhooks salientes (AUT, P-AUT-05, función del plan
 * outbound_webhooks). El integrador registra una URL que recibe, firmados con HMAC, los
 * eventos de negocio que elija; el secreto de firma se muestra una sola vez. Lista las
 * entregas (éxito/fallo) y permite probar, rotar el secreto, reenviar y eliminar. El
 * backend acota todo a la organización de la sesión y responde 403 si el plan no incluye
 * la función.
 */
import { useState } from 'react';
import {
  WEBHOOK_EVENTS, WEBHOOK_EVENT_LABELS,
  type OutboundWebhookDelivery, type WebhookEndpoint, type WebhookEndpointInput, type WebhookEvent,
} from '@hub/api';
import { useApp } from '../../app/context';
import type { ViewProps } from '../../app/routes';
import { Chip, EmptyState, Note, PageHead, Skeleton } from '../../components/ui';
import { errorText, fDateTime, useCan, useLoad } from './clientes/shared';
import { hub } from '../../auth/client';

const api = hub.automation.webhookEndpoints;
const deliveriesApi = hub.automation.webhookDeliveries;

export default function WebhooksView(_props: ViewProps) {
  const list = useLoad(() => api.list().then((p) => p.data), []);
  const noFeature = list.error && (list.error as { status?: number }).status === 403;

  return (
    <>
      <PageHead title="Webhooks salientes" sub="Recibe en tu propio sistema, firmados y al instante, los eventos de negocio que elijas. Te damos un secreto para verificar cada envío." />
      {noFeature
        ? <div className="card"><div className="card-b"><EmptyState title="Tu plan no incluye webhooks" text="Para enviar eventos a tu sistema, contrata un plan que incluya esta función." icon="activity" /></div></div>
        : list.error
          ? <div className="card"><div className="card-b"><Note kind="warn">No se pudo cargar: {errorText(list.error)} <button className="btn sm" onClick={list.reload}>Reintentar</button></Note></div></div>
          : list.loading && !list.data
            ? <div className="card"><div className="card-b"><Skeleton rows={5} /></div></div>
            : <Loaded endpoints={list.data ?? []} reload={list.reload} />}
    </>
  );
}

function Loaded({ endpoints, reload }: { endpoints: WebhookEndpoint[]; reload: () => void }) {
  const can = useCan();
  const canCreate = can('automation.webhook_endpoint.create');
  const [creating, setCreating] = useState(false);
  const [revealed, setRevealed] = useState<{ title: string; secret: string } | null>(null);

  return (
    <div style={{ display: 'grid', gap: 16, marginTop: 12 }}>
      <div style={{ display: 'flex', justifyContent: 'flex-end' }}>
        {canCreate ? <button type="button" className="btn primary" onClick={() => { setCreating((v) => !v); setRevealed(null); }}>{creating ? 'Cancelar' : 'Crear webhook'}</button> : null}
      </div>

      {revealed ? <SecretReveal title={revealed.title} secret={revealed.secret} onClose={() => setRevealed(null)} /> : null}

      {creating && canCreate
        ? <NewEndpoint onCreated={(e) => { setCreating(false); setRevealed({ title: `Secreto de ${e.url}`, secret: e.plain_secret ?? '' }); reload(); }} />
        : null}

      {endpoints.length === 0
        ? <div className="card"><div className="card-b"><EmptyState title="Aún no tienes webhooks" text={canCreate ? 'Usa “Crear webhook” para registrar la URL de tu sistema y elegir eventos.' : 'Pídele a un administrador de tu empresa que cree uno.'} icon="activity" /></div></div>
        : endpoints.map((e) => <EndpointCard key={e.id} endpoint={e} reload={reload} onSecret={(s) => setRevealed({ title: `Nuevo secreto de ${e.url}`, secret: s })} />)}
    </div>
  );
}

function NewEndpoint({ onCreated }: { onCreated: (e: WebhookEndpoint) => void }) {
  const { toast } = useApp();
  const [input, setInput] = useState<WebhookEndpointInput>({ url: '', events: [] });
  const [busy, setBusy] = useState(false);
  const url = input.url.trim();
  const toggle = (ev: WebhookEvent) =>
    setInput((p) => ({ ...p, events: p.events.includes(ev) ? p.events.filter((x) => x !== ev) : [...p.events, ev] }));

  const submit = async (e: React.FormEvent) => {
    e.preventDefault();
    if (!url || input.events.length === 0) return;
    setBusy(true);
    try {
      const created = await api.create({ url, events: input.events, description: input.description || undefined });
      toast('Webhook creado', 'Copia el secreto ahora: no se vuelve a mostrar.');
      onCreated(created);
    } catch (err) {
      const status = (err as { status?: number }).status;
      toast('No se pudo crear', status === 403 ? 'Tu plan no incluye webhooks.' : status === 422 ? 'Revisa la URL y los eventos.' : errorText(err), 'err');
    } finally {
      setBusy(false);
    }
  };

  return (
    <form className="card" onSubmit={(e) => void submit(e)}>
      <div className="card-h"><strong>Crear webhook saliente</strong></div>
      <div className="card-b" style={{ display: 'grid', gap: 12 }}>
        <label className="field full">URL de destino*
          <input className="input" required type="url" maxLength={2000} value={input.url} disabled={busy} autoCapitalize="off" autoCorrect="off" spellCheck={false}
            onChange={(e) => setInput((p) => ({ ...p, url: e.target.value }))} placeholder="https://tusistema.com/webhooks/nubeconecta" />
          <small className="sub">Debe aceptar POST con JSON. Enviamos la firma en la cabecera <code>X-Hub-Signature-256</code>.</small>
        </label>
        <label className="field full">Descripción (opcional)
          <input className="input" maxLength={500} value={input.description ?? ''} disabled={busy}
            onChange={(e) => setInput((p) => ({ ...p, description: e.target.value }))} placeholder="Para qué usas este webhook" />
        </label>
        <fieldset className="field full" style={{ border: 0, padding: 0, margin: 0 }}>
          <legend style={{ padding: 0, marginBottom: 6, fontWeight: 600 }}>Eventos a enviar*</legend>
          <div style={{ display: 'grid', gridTemplateColumns: 'repeat(auto-fill, minmax(220px, 1fr))', gap: 6 }}>
            {WEBHOOK_EVENTS.map((ev) => (
              <label key={ev} style={{ display: 'flex', gap: 8, alignItems: 'center', cursor: 'pointer' }}>
                <input type="checkbox" checked={input.events.includes(ev)} disabled={busy} onChange={() => toggle(ev)} />
                <span>{WEBHOOK_EVENT_LABELS[ev]}</span>
              </label>
            ))}
          </div>
        </fieldset>
      </div>
      <div className="card-f" style={{ display: 'flex', justifyContent: 'flex-end' }}>
        <button type="submit" className="btn primary" disabled={busy || !url || input.events.length === 0}>{busy ? 'Creando…' : 'Crear webhook'}</button>
      </div>
    </form>
  );
}

function SecretReveal({ title, secret, onClose }: { title: string; secret: string; onClose: () => void }) {
  const { toast } = useApp();
  const copy = async () => {
    try { await navigator.clipboard.writeText(secret); toast('Copiado', 'El secreto está en tu portapapeles.'); }
    catch { toast('No se pudo copiar', 'Selecciónalo y cópialo manualmente.', 'warn'); }
  };
  return (
    <div className="card" style={{ borderColor: 'var(--ok, #16a34a)' }}>
      <div className="card-h"><strong>{title}</strong></div>
      <div className="card-b" style={{ display: 'grid', gap: 10 }}>
        <Note kind="warn">Guárdalo ahora. Por seguridad no lo volveremos a mostrar; si lo pierdes, rota el secreto.</Note>
        <div style={{ display: 'flex', gap: 8, alignItems: 'center' }}>
          <code className="mono" style={{ flex: 1, wordBreak: 'break-all', border: '1px solid var(--border)', borderRadius: 8, padding: '8px 10px', fontSize: 13 }}>{secret}</code>
          <button type="button" className="btn sm" onClick={() => void copy()}>Copiar</button>
        </div>
      </div>
      <div className="card-f" style={{ display: 'flex', justifyContent: 'flex-end' }}>
        <button type="button" className="btn ghost sm" onClick={onClose}>Ya lo guardé</button>
      </div>
    </div>
  );
}

function EndpointCard({ endpoint, reload, onSecret }: { endpoint: WebhookEndpoint; reload: () => void; onSecret: (s: string) => void }) {
  const { toast, dialogs } = useApp();
  const can = useCan();
  const [busy, setBusy] = useState(false);
  const [showDeliveries, setShowDeliveries] = useState(false);
  const canUpdate = can('automation.webhook_endpoint.update');

  const test = async () => {
    setBusy(true);
    try { await api.test(endpoint.id); toast('Prueba enviada', 'Encolamos un evento de prueba a tu URL.'); }
    catch (err) { toast('No se pudo probar', errorText(err), 'err'); }
    finally { setBusy(false); }
  };
  const rotate = () => {
    dialogs.confirm({
      title: 'Rotar secreto',
      body: <p>Se generará un secreto nuevo para <strong>{endpoint.url}</strong>. El anterior dejará de ser válido de inmediato; actualízalo en tu sistema.</p>,
      okLabel: 'Rotar',
      onOk: async () => {
        setBusy(true);
        try { const e = await api.rotateSecret(endpoint.id); onSecret(e.plain_secret ?? ''); toast('Secreto rotado', 'Copia el nuevo valor.'); reload(); }
        catch (err) { toast('No se pudo rotar', errorText(err), 'err'); }
        finally { setBusy(false); }
      },
    });
  };
  const remove = () => {
    dialogs.confirm({
      title: 'Eliminar webhook',
      body: <p>Dejaremos de enviar eventos a <strong>{endpoint.url}</strong> y se borrará su historial de entregas. Esto no se puede deshacer.</p>,
      okLabel: 'Eliminar', danger: true,
      onOk: async () => {
        setBusy(true);
        try { await api.remove(endpoint.id); toast('Webhook eliminado', `${endpoint.url} ya no recibe eventos.`); reload(); }
        catch (err) { toast('No se pudo eliminar', errorText(err), 'err'); }
        finally { setBusy(false); }
      },
    });
  };
  const toggleActive = async () => {
    setBusy(true);
    try { await api.update(endpoint.id, endpoint.version, { is_active: !endpoint.is_active }); toast(endpoint.is_active ? 'Webhook pausado' : 'Webhook activado', ''); reload(); }
    catch (err) { toast('No se pudo cambiar', errorText(err), 'err'); }
    finally { setBusy(false); }
  };

  const d = endpoint.deliveries;
  return (
    <div className="card">
      <div className="card-h" style={{ display: 'flex', alignItems: 'center', justifyContent: 'space-between', gap: 12, flexWrap: 'wrap' }}>
        <div style={{ display: 'grid', gap: 2, minWidth: 0 }}>
          <strong style={{ wordBreak: 'break-all' }}>{endpoint.url}</strong>
          {endpoint.description ? <small className="sub">{endpoint.description}</small> : null}
        </div>
        <Chip kind={endpoint.is_active ? 'ok' : ''}>{endpoint.is_active ? 'Activo' : 'Pausado'}</Chip>
      </div>
      <div className="card-b" style={{ display: 'grid', gap: 12 }}>
        <div style={{ display: 'flex', gap: 6, flexWrap: 'wrap' }}>
          {endpoint.events.map((ev) => <Chip key={ev}>{WEBHOOK_EVENT_LABELS[ev as WebhookEvent] ?? ev}</Chip>)}
        </div>
        <div style={{ display: 'flex', gap: 10, flexWrap: 'wrap', alignItems: 'center' }}>
          <Chip kind="ok">{d.succeeded} entregados</Chip>
          <Chip kind={d.failed > 0 ? 'danger' : ''}>{d.failed} fallidos</Chip>
          {d.pending > 0 ? <Chip kind="warn">{d.pending} en curso</Chip> : null}
          {d.next_retry_at ? <small className="sub">Próximo reintento: {fDateTime(d.next_retry_at)}</small> : null}
        </div>
        <div style={{ display: 'flex', gap: 8, flexWrap: 'wrap', justifyContent: 'space-between' }}>
          <button type="button" className="btn ghost sm" onClick={() => setShowDeliveries((v) => !v)}>{showDeliveries ? 'Ocultar entregas' : 'Ver entregas'}</button>
          {canUpdate ? (
            <div style={{ display: 'flex', gap: 8, flexWrap: 'wrap' }}>
              <button type="button" className="btn sm" onClick={() => void test()} disabled={busy}>Probar</button>
              <button type="button" className="btn sm" onClick={() => void toggleActive()} disabled={busy}>{endpoint.is_active ? 'Pausar' : 'Activar'}</button>
              <button type="button" className="btn ghost sm" onClick={rotate} disabled={busy}>Rotar secreto</button>
              {can('automation.webhook_endpoint.delete') ? <button type="button" className="btn ghost sm" onClick={remove} disabled={busy}>Eliminar</button> : null}
            </div>
          ) : null}
        </div>
        {showDeliveries ? <Deliveries endpointId={endpoint.id} /> : null}
      </div>
    </div>
  );
}

function Deliveries({ endpointId }: { endpointId: string }) {
  const { toast } = useApp();
  const list = useLoad(() => deliveriesApi.list({ filter: { webhook_endpoint_id: endpointId }, size: 20 }).then((p) => p.data), [endpointId]);
  const can = useCan();

  const retry = async (d: OutboundWebhookDelivery) => {
    try { await deliveriesApi.retry(d.id); toast('Reenvío encolado', 'Lo intentaremos de nuevo.'); list.reload(); }
    catch (err) { toast('No se pudo reenviar', errorText(err), 'err'); }
  };

  if (list.loading && !list.data) return <Skeleton rows={3} />;
  if (list.error) return <Note kind="warn">No se pudieron cargar las entregas.</Note>;
  const rows = list.data ?? [];
  if (rows.length === 0) return <EmptyState title="Sin entregas todavía" text="Cuando ocurra un evento suscrito, aquí verás cada envío." icon="activity" />;

  return (
    <div style={{ display: 'grid', gap: 6 }}>
      {rows.map((d) => (
        <div key={d.id} style={{ display: 'flex', gap: 10, alignItems: 'center', justifyContent: 'space-between', flexWrap: 'wrap', border: '1px solid var(--border)', borderRadius: 8, padding: '6px 10px' }}>
          <div style={{ display: 'grid', gap: 1, minWidth: 0 }}>
            <span style={{ fontSize: 13 }}>{d.event_type} <span className="sub">· intento {d.attempt}</span></span>
            <small className="sub">{fDateTime(d.created_at)}{d.response_status ? ` · HTTP ${d.response_status}` : ''}</small>
          </div>
          <div style={{ display: 'flex', gap: 8, alignItems: 'center' }}>
            <Chip kind={d.status === 'succeeded' ? 'ok' : d.status === 'failed' ? 'danger' : 'warn'}>{d.status === 'succeeded' ? 'Entregado' : d.status === 'failed' ? 'Fallido' : 'En curso'}</Chip>
            {d.status === 'failed' && can('automation.outbound_webhook_delivery.update') ? <button type="button" className="btn ghost sm" onClick={() => void retry(d)}>Reenviar</button> : null}
          </div>
        </div>
      ))}
    </div>
  );
}
