/**
 * Vista «tokens-api» (#tokens-api) — Tokens de la API pública (M-IDN §10, función del
 * plan `api_access`). El personal del inquilino (y la operadora, que tiene todas las
 * funciones) emite tokens bearer con alcances acotados para que sus programas llamen a
 * la API como su organización. El valor en claro se muestra UNA sola vez al crearlo;
 * después solo se puede revocar. El backend acota cada token a una lista blanca de
 * lecturas (y alta de tickets) y lo filtra por la organización de la sesión.
 */
import { useState } from 'react';
import type { ApiToken, ApiTokenAbility, ApiTokenInput } from '@hub/api';
import { useApp } from '../../app/context';
import type { ViewProps } from '../../app/routes';
import { Chip, EmptyState, Note, PageHead, Skeleton } from '../../components/ui';
import { errorText, fDateTime, useCan, useLoad } from './clientes/shared';
import { hub } from '../../auth/client';
import { Trans, useTranslation } from 'react-i18next';
import i18n from '../../i18n';

// Textos propios de la vista, co-ubicados en su espacio de nombres.
const NS = 'tokens-api-view';
i18n.addResourceBundle('es', NS, {
  ab_services_read: 'Ver servicios',
  ab_domains_read: 'Ver dominios',
  ab_invoices_read: 'Ver facturas',
  ab_tickets_read: 'Ver tickets',
  ab_tickets_write: 'Crear tickets',
  hint_services_read: 'Consultar la lista y el detalle de servicios.',
  hint_domains_read: 'Consultar dominios y sus contactos.',
  hint_invoices_read: 'Consultar facturas y descargar su comprobante.',
  hint_tickets_read: 'Consultar los tickets de soporte.',
  hint_tickets_write: 'Abrir tickets y responder mensajes.',
  title: 'Tokens de API',
  sub: 'Crea tokens para que tus propios programas consulten tu información (servicios, dominios, facturas, tickets) a través de nuestra API. Cada token usa solo los permisos que le des.',
  noAccessTitle: 'Tu plan no incluye acceso por API',
  noAccessText: 'Para emitir tokens de API, contrata un plan que incluya esta función.',
  loadFailed: 'No se pudo cargar: {{error}}',
  retry: 'Reintentar',
  cancel: 'Cancelar',
  newToken: 'Crear un token',
  emptyTitle: 'Aún no tienes tokens de API',
  emptyCan: 'Usa “Crear un token” para empezar; el valor se muestra una sola vez.',
  emptyCannot: 'Pídele a un administrador de tu empresa que cree un token.',
  activeTokens: 'Tokens activos',
  createdTitle: 'Token creado',
  createdText: 'Cópialo ahora: no se vuelve a mostrar.',
  noAccess403: 'Tu plan no incluye acceso por API.',
  check422: 'Revisa el nombre, los permisos y la fecha de expiración.',
  createFailed: 'No se pudo crear',
  newHeading: 'Crear un token de API',
  nameLabel: 'Nombre*',
  namePh: 'p. ej. Integración facturación',
  nameHelp: 'Un nombre para reconocer dónde se usa este token.',
  permissions: 'Permisos*',
  expiresOpt: 'Expira (opcional)',
  expiresHelp: 'Si lo dejas vacío, el token no caduca. Puedes revocarlo cuando quieras.',
  creating: 'Creando…',
  create: 'Crear token',
  copied: 'Copiado',
  copiedText: 'El token está en tu portapapeles.',
  copyFailed: 'No se pudo copiar',
  copyFailedText: 'Selecciónalo y cópialo manualmente.',
  revealTitle: 'Tu nuevo token: {{name}}',
  revealWarn: 'Guárdalo ahora en un lugar seguro. Por seguridad no lo volveremos a mostrar; si lo pierdes, revócalo y crea otro.',
  copy: 'Copiar',
  saved: 'Ya lo guardé',
  revokeTitle: 'Revocar token',
  revokeBody: 'El token <b>{{name}}</b> dejará de funcionar de inmediato. Los programas que lo usen dejarán de tener acceso. Esto no se puede deshacer.',
  revoke: 'Revocar',
  revoked: 'Token revocado',
  revokedText: '{{name}} ya no tiene acceso.',
  revokeFailed: 'No se pudo revocar',
  expired: 'Expirado',
  lastUsed: 'Último uso: {{date}}',
  neverUsed: 'Nunca se ha usado.',
  expiresOn: '· Expira: {{date}}',
  noExpiry: '· No caduca',
});
i18n.addResourceBundle('en', NS, {
  ab_services_read: 'View services',
  ab_domains_read: 'View domains',
  ab_invoices_read: 'View invoices',
  ab_tickets_read: 'View tickets',
  ab_tickets_write: 'Create tickets',
  hint_services_read: 'Read the list and details of services.',
  hint_domains_read: 'Read domains and their contacts.',
  hint_invoices_read: 'Read invoices and download their documents.',
  hint_tickets_read: 'Read support tickets.',
  hint_tickets_write: 'Open tickets and reply to messages.',
  title: 'API tokens',
  sub: 'Create tokens so your own programs can read your information (services, domains, invoices, tickets) through our API. Each token only uses the permissions you give it.',
  noAccessTitle: 'Your plan does not include API access',
  noAccessText: 'To issue API tokens, subscribe to a plan that includes this feature.',
  loadFailed: 'Could not load: {{error}}',
  retry: 'Retry',
  cancel: 'Cancel',
  newToken: 'Create a token',
  emptyTitle: 'You have no API tokens yet',
  emptyCan: 'Use “Create a token” to get started; the value is shown only once.',
  emptyCannot: 'Ask an administrator at your company to create a token.',
  activeTokens: 'Active tokens',
  createdTitle: 'Token created',
  createdText: 'Copy it now: it will not be shown again.',
  noAccess403: 'Your plan does not include API access.',
  check422: 'Check the name, permissions and expiry date.',
  createFailed: 'Could not create',
  newHeading: 'Create an API token',
  nameLabel: 'Name*',
  namePh: 'e.g. Billing integration',
  nameHelp: 'A name to recognize where this token is used.',
  permissions: 'Permissions*',
  expiresOpt: 'Expires (optional)',
  expiresHelp: 'If left empty, the token does not expire. You can revoke it at any time.',
  creating: 'Creating…',
  create: 'Create token',
  copied: 'Copied',
  copiedText: 'The token is in your clipboard.',
  copyFailed: 'Could not copy',
  copyFailedText: 'Select it and copy it manually.',
  revealTitle: 'Your new token: {{name}}',
  revealWarn: 'Save it now in a safe place. For security we will not show it again; if you lose it, revoke it and create another.',
  copy: 'Copy',
  saved: 'I have saved it',
  revokeTitle: 'Revoke token',
  revokeBody: 'The token <b>{{name}}</b> will stop working immediately. Programs using it will lose access. This cannot be undone.',
  revoke: 'Revoke',
  revoked: 'Token revoked',
  revokedText: '{{name}} no longer has access.',
  revokeFailed: 'Could not revoke',
  expired: 'Expired',
  lastUsed: 'Last used: {{date}}',
  neverUsed: 'Never used.',
  expiresOn: '· Expires: {{date}}',
  noExpiry: '· Does not expire',
});

const api = hub.identity.apiTokens;

const ABILITIES: ApiTokenAbility[] = ['services:read', 'domains:read', 'invoices:read', 'tickets:read', 'tickets:write'];
/** `:` separa espacios de nombres en i18next, así que la clave usa `_`. */
const abilityKey = (code: string) => code.replace(':', '_');

export default function TokensApiView(_props: ViewProps) {
  const { t } = useTranslation(NS);
  const list = useLoad(() => api.list(), []);
  const notTenant = list.error && (list.error as { status?: number }).status === 403;

  return (
    <>
      <PageHead title={t('title')} sub={t('sub')} />
      {notTenant
        ? <div className="card"><div className="card-b"><EmptyState title={t('noAccessTitle')} text={t('noAccessText')} icon="key" /></div></div>
        : list.error
          ? <div className="card"><div className="card-b"><Note kind="warn">{t('loadFailed', { error: errorText(list.error) })} <button className="btn sm" onClick={list.reload}>{t('retry')}</button></Note></div></div>
          : list.loading && !list.data
            ? <div className="card"><div className="card-b"><Skeleton rows={5} /></div></div>
            : <Loaded tokens={list.data ?? []} reload={list.reload} />}
    </>
  );
}

function Loaded({ tokens, reload }: { tokens: ApiToken[]; reload: () => void }) {
  const { t: tr } = useTranslation(NS);
  const can = useCan();
  const canCreate = can('identity.api_token.create');
  const [creating, setCreating] = useState(false);
  const [justCreated, setJustCreated] = useState<ApiToken | null>(null);

  return (
    <div style={{ display: 'grid', gap: 16, marginTop: 12 }}>
      <div style={{ display: 'flex', justifyContent: 'flex-end' }}>
        {canCreate ? <button type="button" className="btn primary" onClick={() => { setCreating((v) => !v); setJustCreated(null); }}>{creating ? tr('cancel') : tr('newToken')}</button> : null}
      </div>

      {justCreated ? <NewTokenReveal token={justCreated} onClose={() => setJustCreated(null)} /> : null}

      {creating && canCreate
        ? <NewToken onCreated={(t) => { setCreating(false); setJustCreated(t); reload(); }} />
        : null}

      {tokens.length === 0
        ? <div className="card"><div className="card-b"><EmptyState title={tr('emptyTitle')} text={canCreate ? tr('emptyCan') : tr('emptyCannot')} icon="key" /></div></div>
        : (
          <div className="card">
            <div className="card-h"><strong>{tr('activeTokens')}</strong></div>
            <div className="card-b" style={{ display: 'grid', gap: 10 }}>
              {tokens.map((t) => <TokenRow key={t.id} token={t} reload={reload} />)}
            </div>
          </div>
        )}
    </div>
  );
}

function NewToken({ onCreated }: { onCreated: (t: ApiToken) => void }) {
  const { t } = useTranslation(NS);
  const { toast } = useApp();
  const [input, setInput] = useState<ApiTokenInput>({ name: '', abilities: [] });
  const [busy, setBusy] = useState(false);
  const name = input.name.trim();
  const toggle = (code: ApiTokenAbility) =>
    setInput((p) => ({ ...p, abilities: p.abilities.includes(code) ? p.abilities.filter((a) => a !== code) : [...p.abilities, code] }));

  const submit = async (e: React.FormEvent) => {
    e.preventDefault();
    if (!name || input.abilities.length === 0) return;
    setBusy(true);
    try {
      const token = await api.create({
        name,
        abilities: input.abilities,
        expires_at: input.expires_at ? new Date(input.expires_at).toISOString() : undefined,
      });
      toast(t('createdTitle'), t('createdText'));
      onCreated(token);
    } catch (err) {
      const status = (err as { status?: number }).status;
      const msg = status === 403 ? t('noAccess403')
        : status === 422 ? t('check422')
          : errorText(err);
      toast(t('createFailed'), msg, 'err');
    } finally {
      setBusy(false);
    }
  };

  return (
    <form className="card" onSubmit={(e) => void submit(e)}>
      <div className="card-h"><strong>{t('newHeading')}</strong></div>
      <div className="card-b" style={{ display: 'grid', gap: 12 }}>
        <label className="field full">{t('nameLabel')}
          <input className="input" required maxLength={120} value={input.name} disabled={busy}
            onChange={(e) => setInput((p) => ({ ...p, name: e.target.value }))} placeholder={t('namePh')} />
          <small className="sub">{t('nameHelp')}</small>
        </label>

        <fieldset className="field full" style={{ border: 0, padding: 0, margin: 0 }}>
          <legend style={{ padding: 0, marginBottom: 6, fontWeight: 600 }}>{t('permissions')}</legend>
          <div style={{ display: 'grid', gap: 6 }}>
            {ABILITIES.map((code) => (
              <label key={code} style={{ display: 'flex', gap: 8, alignItems: 'flex-start', cursor: 'pointer' }}>
                <input type="checkbox" checked={input.abilities.includes(code)} disabled={busy} onChange={() => toggle(code)} style={{ marginTop: 3 }} />
                <span style={{ display: 'grid', gap: 1 }}>
                  <span>{t(`ab_${abilityKey(code)}`)}</span>
                  <small className="sub">{t(`hint_${abilityKey(code)}`)}</small>
                </span>
              </label>
            ))}
          </div>
        </fieldset>

        <label className="field full">{t('expiresOpt')}
          <input className="input" type="date" value={input.expires_at ?? ''} disabled={busy}
            min={new Date(Date.now() + 86400000).toISOString().slice(0, 10)}
            onChange={(e) => setInput((p) => ({ ...p, expires_at: e.target.value || undefined }))} />
          <small className="sub">{t('expiresHelp')}</small>
        </label>
      </div>
      <div className="card-f" style={{ display: 'flex', justifyContent: 'flex-end' }}>
        <button type="submit" className="btn primary" disabled={busy || !name || input.abilities.length === 0}>{busy ? t('creating') : t('create')}</button>
      </div>
    </form>
  );
}

function NewTokenReveal({ token, onClose }: { token: ApiToken; onClose: () => void }) {
  const { t } = useTranslation(NS);
  const { toast } = useApp();
  const value = token.plain_text_token ?? '';
  const copy = async () => {
    try {
      await navigator.clipboard.writeText(value);
      toast(t('copied'), t('copiedText'));
    } catch {
      toast(t('copyFailed'), t('copyFailedText'), 'warn');
    }
  };
  return (
    <div className="card" style={{ borderColor: 'var(--ok, #16a34a)' }}>
      <div className="card-h"><strong>{t('revealTitle', { name: token.name })}</strong></div>
      <div className="card-b" style={{ display: 'grid', gap: 10 }}>
        <Note kind="warn">{t('revealWarn')}</Note>
        <div style={{ display: 'flex', gap: 8, alignItems: 'center' }}>
          <code className="mono" style={{ flex: 1, wordBreak: 'break-all', border: '1px solid var(--border)', borderRadius: 8, padding: '8px 10px', fontSize: 13 }}>{value}</code>
          <button type="button" className="btn sm" onClick={() => void copy()}>{t('copy')}</button>
        </div>
      </div>
      <div className="card-f" style={{ display: 'flex', justifyContent: 'flex-end' }}>
        <button type="button" className="btn ghost sm" onClick={onClose}>{t('saved')}</button>
      </div>
    </div>
  );
}

function TokenRow({ token, reload }: { token: ApiToken; reload: () => void }) {
  const { t } = useTranslation(NS);
  const { toast, dialogs } = useApp();
  const can = useCan();
  const [busy, setBusy] = useState(false);
  const expired = token.expires_at !== null && new Date(token.expires_at) < new Date();

  const revoke = () => {
    dialogs.confirm({
      title: t('revokeTitle'),
      body: <p><Trans t={t} i18nKey="revokeBody" values={{ name: token.name }} components={{ b: <strong /> }} /></p>,
      okLabel: t('revoke'),
      danger: true,
      onOk: async () => {
        setBusy(true);
        try {
          await api.remove(token.id);
          toast(t('revoked'), t('revokedText', { name: token.name }));
          reload();
        } catch (err) {
          toast(t('revokeFailed'), errorText(err), 'err');
        } finally {
          setBusy(false);
        }
      },
    });
  };

  return (
    <div style={{ display: 'flex', gap: 12, alignItems: 'center', justifyContent: 'space-between', flexWrap: 'wrap', border: '1px solid var(--border)', borderRadius: 8, padding: '10px 12px' }}>
      <div style={{ display: 'grid', gap: 4, minWidth: 0 }}>
        <div style={{ display: 'flex', gap: 8, alignItems: 'center', flexWrap: 'wrap' }}>
          <strong style={{ wordBreak: 'break-word' }}>{token.name}</strong>
          {expired ? <Chip kind="danger">{t('expired')}</Chip> : null}
        </div>
        <div style={{ display: 'flex', gap: 6, flexWrap: 'wrap' }}>
          {token.abilities.map((a) => <Chip key={a}>{t(`ab_${abilityKey(a)}`, { defaultValue: a })}</Chip>)}
        </div>
        <small className="sub">
          {token.last_used_at ? t('lastUsed', { date: fDateTime(token.last_used_at) }) : t('neverUsed')}
          {' '}
            {token.expires_at ? t('expiresOn', { date: fDateTime(token.expires_at) }) : t('noExpiry')}
        </small>
      </div>
      {can('identity.api_token.delete')
        ? <button type="button" className="btn ghost sm" onClick={revoke} disabled={busy}>{t('revoke')}</button> : null}
    </div>
  );
}
