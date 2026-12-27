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
import { Trans, useTranslation } from 'react-i18next';
import i18n from '../../i18n';

// Textos propios de la vista, co-ubicados en su espacio de nombres.
const NS = 'webhooks-view';
i18n.addResourceBundle('es', NS, {
  title: 'Webhooks salientes',
  sub: 'Recibe en tu propio sistema, firmados y al instante, los eventos de negocio que elijas. Te damos un secreto para verificar cada envío.',
  noFeatureTitle: 'Tu plan no incluye webhooks',
  noFeatureText: 'Para enviar eventos a tu sistema, contrata un plan que incluya esta función.',
  loadFailed: 'No se pudo cargar: {{error}}',
  retry: 'Reintentar',
  cancel: 'Cancelar',
  create: 'Crear webhook',
  secretOf: 'Secreto de {{url}}',
  newSecretOf: 'Nuevo secreto de {{url}}',
  emptyTitle: 'Aún no tienes webhooks',
  emptyCan: 'Usa “Crear webhook” para registrar la URL de tu sistema y elegir eventos.',
  emptyCannot: 'Pídele a un administrador de tu empresa que cree uno.',
  createdTitle: 'Webhook creado',
  createdText: 'Copia el secreto ahora: no se vuelve a mostrar.',
  createFailed: 'No se pudo crear',
  noFeature403: 'Tu plan no incluye webhooks.',
  check422: 'Revisa la URL y los eventos.',
  newHeading: 'Crear webhook saliente',
  urlLabel: 'URL de destino*',
  urlHelp: 'Debe aceptar POST con JSON. Enviamos la firma en la cabecera <code>X-Hub-Signature-256</code>.',
  descLabel: 'Descripción (opcional)',
  descPh: 'Para qué usas este webhook',
  eventsLegend: 'Eventos a enviar*',
  creating: 'Creando…',
  copied: 'Copiado',
  copiedText: 'El secreto está en tu portapapeles.',
  copyFailed: 'No se pudo copiar',
  copyFailedText: 'Selecciónalo y cópialo manualmente.',
  secretWarn: 'Guárdalo ahora. Por seguridad no lo volveremos a mostrar; si lo pierdes, rota el secreto.',
  copy: 'Copiar',
  saved: 'Ya lo guardé',
  testSent: 'Prueba enviada',
  testSentText: 'Encolamos un evento de prueba a tu URL.',
  testFailed: 'No se pudo probar',
  rotateTitle: 'Rotar secreto',
  rotateBody: 'Se generará un secreto nuevo para <b>{{url}}</b>. El anterior dejará de ser válido de inmediato; actualízalo en tu sistema.',
  rotateOk: 'Rotar',
  rotated: 'Secreto rotado',
  rotatedText: 'Copia el nuevo valor.',
  rotateFailed: 'No se pudo rotar',
  removeTitle: 'Eliminar webhook',
  removeBody: 'Dejaremos de enviar eventos a <b>{{url}}</b> y se borrará su historial de entregas. Esto no se puede deshacer.',
  remove: 'Eliminar',
  removed: 'Webhook eliminado',
  removedText: '{{url}} ya no recibe eventos.',
  removeFailed: 'No se pudo eliminar',
  paused: 'Webhook pausado',
  activated: 'Webhook activado',
  changeFailed: 'No se pudo cambiar',
  active: 'Activo',
  pausedChip: 'Pausado',
  succeeded: '{{n}} entregados',
  failedCount: '{{n}} fallidos',
  pending: '{{n}} en curso',
  nextRetry: 'Próximo reintento: {{date}}',
  hideDeliveries: 'Ocultar entregas',
  showDeliveries: 'Ver entregas',
  test: 'Probar',
  pause: 'Pausar',
  activate: 'Activar',
  retryQueued: 'Reenvío encolado',
  retryQueuedText: 'Lo intentaremos de nuevo.',
  resendFailed: 'No se pudo reenviar',
  deliveriesFailed: 'No se pudieron cargar las entregas.',
  noDeliveriesTitle: 'Sin entregas todavía',
  noDeliveriesText: 'Cuando ocurra un evento suscrito, aquí verás cada envío.',
  attempt: '· intento {{n}}',
  dSucceeded: 'Entregado',
  dFailed: 'Fallido',
  dPending: 'En curso',
  resend: 'Reenviar',
});
i18n.addResourceBundle('en', NS, {
  title: 'Outbound webhooks',
  sub: 'Receive the business events you choose in your own system, signed and in real time. We give you a secret to verify each delivery.',
  noFeatureTitle: 'Your plan does not include webhooks',
  noFeatureText: 'To send events to your system, subscribe to a plan that includes this feature.',
  loadFailed: 'Could not load: {{error}}',
  retry: 'Retry',
  cancel: 'Cancel',
  create: 'Create webhook',
  secretOf: 'Secret for {{url}}',
  newSecretOf: 'New secret for {{url}}',
  emptyTitle: 'You have no webhooks yet',
  emptyCan: 'Use “Create webhook” to register your system URL and choose events.',
  emptyCannot: 'Ask an administrator at your company to create one.',
  createdTitle: 'Webhook created',
  createdText: 'Copy the secret now: it will not be shown again.',
  createFailed: 'Could not create',
  noFeature403: 'Your plan does not include webhooks.',
  check422: 'Check the URL and the events.',
  newHeading: 'Create outbound webhook',
  urlLabel: 'Destination URL*',
  urlHelp: 'It must accept POST with JSON. We send the signature in the <code>X-Hub-Signature-256</code> header.',
  descLabel: 'Description (optional)',
  descPh: 'What you use this webhook for',
  eventsLegend: 'Events to send*',
  creating: 'Creating…',
  copied: 'Copied',
  copiedText: 'The secret is in your clipboard.',
  copyFailed: 'Could not copy',
  copyFailedText: 'Select it and copy it manually.',
  secretWarn: 'Save it now. For security we will not show it again; if you lose it, rotate the secret.',
  copy: 'Copy',
  saved: 'I have saved it',
  testSent: 'Test sent',
  testSentText: 'We queued a test event to your URL.',
  testFailed: 'Could not send the test',
  rotateTitle: 'Rotate secret',
  rotateBody: 'A new secret will be generated for <b>{{url}}</b>. The previous one will stop working immediately; update it in your system.',
  rotateOk: 'Rotate',
  rotated: 'Secret rotated',
  rotatedText: 'Copy the new value.',
  rotateFailed: 'Could not rotate',
  removeTitle: 'Delete webhook',
  removeBody: 'We will stop sending events to <b>{{url}}</b> and its delivery history will be erased. This cannot be undone.',
  remove: 'Delete',
  removed: 'Webhook deleted',
  removedText: '{{url}} no longer receives events.',
  removeFailed: 'Could not delete',
  paused: 'Webhook paused',
  activated: 'Webhook activated',
  changeFailed: 'Could not change',
  active: 'Active',
  pausedChip: 'Paused',
  succeeded: '{{n}} delivered',
  failedCount: '{{n}} failed',
  pending: '{{n}} in progress',
  nextRetry: 'Next retry: {{date}}',
  hideDeliveries: 'Hide deliveries',
  showDeliveries: 'View deliveries',
  test: 'Test',
  pause: 'Pause',
  activate: 'Activate',
  retryQueued: 'Resend queued',
  retryQueuedText: 'We will try again.',
  resendFailed: 'Could not resend',
  deliveriesFailed: 'Deliveries could not be loaded.',
  noDeliveriesTitle: 'No deliveries yet',
  noDeliveriesText: 'When a subscribed event occurs, you will see each delivery here.',
  attempt: '· attempt {{n}}',
  dSucceeded: 'Delivered',
  dFailed: 'Failed',
  dPending: 'In progress',
  resend: 'Resend',
});

const api = hub.automation.webhookEndpoints;
const deliveriesApi = hub.automation.webhookDeliveries;

export default function WebhooksView(_props: ViewProps) {
  const { t } = useTranslation(NS);
  const list = useLoad(() => api.list().then((p) => p.data), []);
  const noFeature = list.error && (list.error as { status?: number }).status === 403;

  return (
    <>
      <PageHead title={t('title')} sub={t('sub')} />
      {noFeature
        ? <div className="card"><div className="card-b"><EmptyState title={t('noFeatureTitle')} text={t('noFeatureText')} icon="activity" /></div></div>
        : list.error
          ? <div className="card"><div className="card-b"><Note kind="warn">{t('loadFailed', { error: errorText(list.error) })} <button className="btn sm" onClick={list.reload}>{t('retry')}</button></Note></div></div>
          : list.loading && !list.data
            ? <div className="card"><div className="card-b"><Skeleton rows={5} /></div></div>
            : <Loaded endpoints={list.data ?? []} reload={list.reload} />}
    </>
  );
}

function Loaded({ endpoints, reload }: { endpoints: WebhookEndpoint[]; reload: () => void }) {
  const { t } = useTranslation(NS);
  const can = useCan();
  const canCreate = can('automation.webhook_endpoint.create');
  const [creating, setCreating] = useState(false);
  const [revealed, setRevealed] = useState<{ title: string; secret: string } | null>(null);

  return (
    <div style={{ display: 'grid', gap: 16, marginTop: 12 }}>
      <div style={{ display: 'flex', justifyContent: 'flex-end' }}>
        {canCreate ? <button type="button" className="btn primary" onClick={() => { setCreating((v) => !v); setRevealed(null); }}>{creating ? t('cancel') : t('create')}</button> : null}
      </div>

      {revealed ? <SecretReveal title={revealed.title} secret={revealed.secret} onClose={() => setRevealed(null)} /> : null}

      {creating && canCreate
        ? <NewEndpoint onCreated={(e) => { setCreating(false); setRevealed({ title: t('secretOf', { url: e.url }), secret: e.plain_secret ?? '' }); reload(); }} />
        : null}

      {endpoints.length === 0
        ? <div className="card"><div className="card-b"><EmptyState title={t('emptyTitle')} text={canCreate ? t('emptyCan') : t('emptyCannot')} icon="activity" /></div></div>
        : endpoints.map((e) => <EndpointCard key={e.id} endpoint={e} reload={reload} onSecret={(s) => setRevealed({ title: t('newSecretOf', { url: e.url }), secret: s })} />)}
    </div>
  );
}

function NewEndpoint({ onCreated }: { onCreated: (e: WebhookEndpoint) => void }) {
  const { t } = useTranslation(NS);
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
      toast(t('createdTitle'), t('createdText'));
      onCreated(created);
    } catch (err) {
      const status = (err as { status?: number }).status;
      toast(t('createFailed'), status === 403 ? t('noFeature403') : status === 422 ? t('check422') : errorText(err), 'err');
    } finally {
      setBusy(false);
    }
  };

  return (
    <form className="card" onSubmit={(e) => void submit(e)}>
      <div className="card-h"><strong>{t('newHeading')}</strong></div>
      <div className="card-b" style={{ display: 'grid', gap: 12 }}>
        <label className="field full">{t('urlLabel')}
          <input className="input" required type="url" maxLength={2000} value={input.url} disabled={busy} autoCapitalize="off" autoCorrect="off" spellCheck={false}
            onChange={(e) => setInput((p) => ({ ...p, url: e.target.value }))} placeholder="https://tusistema.com/webhooks/nubeconecta" />
          <small className="sub"><Trans t={t} i18nKey="urlHelp" components={{ code: <code /> }} /></small>
        </label>
        <label className="field full">{t('descLabel')}
          <input className="input" maxLength={500} value={input.description ?? ''} disabled={busy}
            onChange={(e) => setInput((p) => ({ ...p, description: e.target.value }))} placeholder={t('descPh')} />
        </label>
        <fieldset className="field full" style={{ border: 0, padding: 0, margin: 0 }}>
          <legend style={{ padding: 0, marginBottom: 6, fontWeight: 600 }}>{t('eventsLegend')}</legend>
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
        <button type="submit" className="btn primary" disabled={busy || !url || input.events.length === 0}>{busy ? t('creating') : t('create')}</button>
      </div>
    </form>
  );
}

function SecretReveal({ title, secret, onClose }: { title: string; secret: string; onClose: () => void }) {
  const { t } = useTranslation(NS);
  const { toast } = useApp();
  const copy = async () => {
    try { await navigator.clipboard.writeText(secret); toast(t('copied'), t('copiedText')); }
    catch { toast(t('copyFailed'), t('copyFailedText'), 'warn'); }
  };
  return (
    <div className="card" style={{ borderColor: 'var(--ok, #16a34a)' }}>
      <div className="card-h"><strong>{title}</strong></div>
      <div className="card-b" style={{ display: 'grid', gap: 10 }}>
        <Note kind="warn">{t('secretWarn')}</Note>
        <div style={{ display: 'flex', gap: 8, alignItems: 'center' }}>
          <code className="mono" style={{ flex: 1, wordBreak: 'break-all', border: '1px solid var(--border)', borderRadius: 8, padding: '8px 10px', fontSize: 13 }}>{secret}</code>
          <button type="button" className="btn sm" onClick={() => void copy()}>{t('copy')}</button>
        </div>
      </div>
      <div className="card-f" style={{ display: 'flex', justifyContent: 'flex-end' }}>
        <button type="button" className="btn ghost sm" onClick={onClose}>{t('saved')}</button>
      </div>
    </div>
  );
}

function EndpointCard({ endpoint, reload, onSecret }: { endpoint: WebhookEndpoint; reload: () => void; onSecret: (s: string) => void }) {
  const { t } = useTranslation(NS);
  const { toast, dialogs } = useApp();
  const can = useCan();
  const [busy, setBusy] = useState(false);
  const [showDeliveries, setShowDeliveries] = useState(false);
  const canUpdate = can('automation.webhook_endpoint.update');

  const test = async () => {
    setBusy(true);
    try { await api.test(endpoint.id); toast(t('testSent'), t('testSentText')); }
    catch (err) { toast(t('testFailed'), errorText(err), 'err'); }
    finally { setBusy(false); }
  };
  const rotate = () => {
    dialogs.confirm({
      title: t('rotateTitle'),
      body: <p><Trans t={t} i18nKey="rotateBody" values={{ url: endpoint.url }} components={{ b: <strong /> }} /></p>,
      okLabel: t('rotateOk'),
      onOk: async () => {
        setBusy(true);
        try { const e = await api.rotateSecret(endpoint.id); onSecret(e.plain_secret ?? ''); toast(t('rotated'), t('rotatedText')); reload(); }
        catch (err) { toast(t('rotateFailed'), errorText(err), 'err'); }
        finally { setBusy(false); }
      },
    });
  };
  const remove = () => {
    dialogs.confirm({
      title: t('removeTitle'),
      body: <p><Trans t={t} i18nKey="removeBody" values={{ url: endpoint.url }} components={{ b: <strong /> }} /></p>,
      okLabel: t('remove'), danger: true,
      onOk: async () => {
        setBusy(true);
        try { await api.remove(endpoint.id); toast(t('removed'), t('removedText', { url: endpoint.url })); reload(); }
        catch (err) { toast(t('removeFailed'), errorText(err), 'err'); }
        finally { setBusy(false); }
      },
    });
  };
  const toggleActive = async () => {
    setBusy(true);
    try { await api.update(endpoint.id, endpoint.version, { is_active: !endpoint.is_active }); toast(endpoint.is_active ? t('paused') : t('activated'), ''); reload(); }
    catch (err) { toast(t('changeFailed'), errorText(err), 'err'); }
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
        <Chip kind={endpoint.is_active ? 'ok' : ''}>{endpoint.is_active ? t('active') : t('pausedChip')}</Chip>
      </div>
      <div className="card-b" style={{ display: 'grid', gap: 12 }}>
        <div style={{ display: 'flex', gap: 6, flexWrap: 'wrap' }}>
          {endpoint.events.map((ev) => <Chip key={ev}>{WEBHOOK_EVENT_LABELS[ev as WebhookEvent] ?? ev}</Chip>)}
        </div>
        <div style={{ display: 'flex', gap: 10, flexWrap: 'wrap', alignItems: 'center' }}>
          <Chip kind="ok">{t('succeeded', { n: d.succeeded })}</Chip>
          <Chip kind={d.failed > 0 ? 'danger' : ''}>{t('failedCount', { n: d.failed })}</Chip>
          {d.pending > 0 ? <Chip kind="warn">{t('pending', { n: d.pending })}</Chip> : null}
          {d.next_retry_at ? <small className="sub">{t('nextRetry', { date: fDateTime(d.next_retry_at) })}</small> : null}
        </div>
        <div style={{ display: 'flex', gap: 8, flexWrap: 'wrap', justifyContent: 'space-between' }}>
          <button type="button" className="btn ghost sm" onClick={() => setShowDeliveries((v) => !v)}>{showDeliveries ? t('hideDeliveries') : t('showDeliveries')}</button>
          {canUpdate ? (
            <div style={{ display: 'flex', gap: 8, flexWrap: 'wrap' }}>
              <button type="button" className="btn sm" onClick={() => void test()} disabled={busy}>{t('test')}</button>
              <button type="button" className="btn sm" onClick={() => void toggleActive()} disabled={busy}>{endpoint.is_active ? t('pause') : t('activate')}</button>
              <button type="button" className="btn ghost sm" onClick={rotate} disabled={busy}>{t('rotateTitle')}</button>
              {can('automation.webhook_endpoint.delete') ? <button type="button" className="btn ghost sm" onClick={remove} disabled={busy}>{t('remove')}</button> : null}
            </div>
          ) : null}
        </div>
        {showDeliveries ? <Deliveries endpointId={endpoint.id} /> : null}
      </div>
    </div>
  );
}

function Deliveries({ endpointId }: { endpointId: string }) {
  const { t } = useTranslation(NS);
  const { toast } = useApp();
  const list = useLoad(() => deliveriesApi.list({ filter: { webhook_endpoint_id: endpointId }, size: 20 }).then((p) => p.data), [endpointId]);
  const can = useCan();

  const retry = async (d: OutboundWebhookDelivery) => {
    try { await deliveriesApi.retry(d.id); toast(t('retryQueued'), t('retryQueuedText')); list.reload(); }
    catch (err) { toast(t('resendFailed'), errorText(err), 'err'); }
  };

  if (list.loading && !list.data) return <Skeleton rows={3} />;
  if (list.error) return <Note kind="warn">{t('deliveriesFailed')}</Note>;
  const rows = list.data ?? [];
  if (rows.length === 0) return <EmptyState title={t('noDeliveriesTitle')} text={t('noDeliveriesText')} icon="activity" />;

  return (
    <div style={{ display: 'grid', gap: 6 }}>
      {rows.map((d) => (
        <div key={d.id} style={{ display: 'flex', gap: 10, alignItems: 'center', justifyContent: 'space-between', flexWrap: 'wrap', border: '1px solid var(--border)', borderRadius: 8, padding: '6px 10px' }}>
          <div style={{ display: 'grid', gap: 1, minWidth: 0 }}>
            <span style={{ fontSize: 13 }}>{d.event_type} <span className="sub">{t('attempt', { n: d.attempt })}</span></span>
            <small className="sub">{fDateTime(d.created_at)}{d.response_status ? ` · HTTP ${d.response_status}` : ''}</small>
          </div>
          <div style={{ display: 'flex', gap: 8, alignItems: 'center' }}>
            <Chip kind={d.status === 'succeeded' ? 'ok' : d.status === 'failed' ? 'danger' : 'warn'}>{d.status === 'succeeded' ? t('dSucceeded') : d.status === 'failed' ? t('dFailed') : t('dPending')}</Chip>
            {d.status === 'failed' && can('automation.outbound_webhook_delivery.update') ? <button type="button" className="btn ghost sm" onClick={() => void retry(d)}>{t('resend')}</button> : null}
          </div>
        </div>
      ))}
    </div>
  );
}
