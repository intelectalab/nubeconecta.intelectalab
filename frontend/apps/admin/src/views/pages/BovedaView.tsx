/**
 * Vista «boveda» (#boveda) — Bóveda (M-VLT) conectada al backend: accesos
 * cifrados, revelar con motivo + MFA reciente (step-up) + bitácora, concesiones
 * y enlaces de un solo uso. El valor nunca se lista; solo aparece al revelar.
 */
import { useTranslation } from 'react-i18next';
import i18n from '../../i18n';
import { useState, type FormEvent } from 'react';
import { isProblem, type OneTimeLinkPurpose, type Secret, type SecretKind, type SecretOwnerType } from '@hub/api';
import { useApp } from '../../app/context';
import type { ViewProps } from '../../app/routes';
import { DataTable, type Column } from '../../components/DataTable';
import { Icon } from '../../components/Icon';
import { Modal } from '../../components/Modal';
import { Chip, EmptyState, Note, PageHead, Skeleton, Toolbar } from '../../components/ui';
import { errorText, fDate, fDateTime, useCan, useLoad, useLookups } from './clientes/shared';
import { hub } from '../../auth/client';

const NS = 'boveda-view';
i18n.addResourceBundle('es', NS, {
  kind_ssh: 'SSH',
  kind_sftp: 'SFTP',
  kind_ftp: 'FTP',
  kind_cpanel: 'cPanel',
  kind_whm: 'WHM',
  kind_plesk: 'Plesk',
  kind_panel: 'Panel',
  kind_cloud: 'Cloud',
  kind_registrar: 'Registrador',
  kind_database: 'Base de datos',
  kind_app_admin: 'Admin de app',
  kind_api_token: 'Token API',
  kind_private_key: 'Llave privada',
  kind_other: 'Otro',
  owner_provider_account: 'Cuenta de proveedor',
  owner_server: 'Servidor',
  owner_hosting_account: 'Cuenta de hosting',
  owner_cloud_account: 'Cuenta cloud',
  owner_domain: 'Dominio',
  owner_resource: 'Recurso',
  owner_saas_instance: 'Instancia SaaS',
  owner_service: 'Servicio',
  owner_customer: 'Cliente',
  owner_webhook_endpoint: 'Webhook',
  owner_wp_site: 'Sitio WordPress',
  purpose_credential_delivery: 'Entrega de credencial',
  purpose_domain_auth_code: 'Código de autorización',
  purpose_welcome_access: 'Acceso de bienvenida',
  purpose_account_handover: 'Traspaso de cuenta',
  action_reveal: 'Revelada',
  action_copy: 'Copiada',
  action_connector_use: 'Uso por conector',
  action_reveal_denied: 'Denegada',
  action_one_time_link: 'Enlace de un solo uso',
  colAccess: 'Acceso',
  belongsTo: 'Pertenece a',
  customer: 'Cliente',
  userHost: 'Usuario / host',
  rotation: 'Rotación',
  reveal: 'Revelar',
  grants: 'Concesiones',
  link: 'Enlace',
  log: 'Bitácora',
  crumbInfra: 'Infraestructura',
  vault: 'Bóveda',
  title: 'Bóveda de accesos',
  sub: 'Credenciales cifradas. Revelar exige motivo y segundo factor reciente, y queda en bitácora.',
  addAccess: 'Agregar acceso',
  loadFailed: 'No se pudo cargar:',
  retry: 'Reintentar',
  emptyTitle: 'Sin accesos',
  emptyText: 'Aún no hay accesos en la bóveda. Agrega el primero.',
  accesses: 'Accesos',
  saved: 'Acceso guardado',
  savedText: 'La contraseña se cifró en la bóveda.',
  saveFailed: 'No se pudo guardar',
  formSub: 'El valor se cifra y nunca vuelve a mostrarse en el listado',
  typeReq: 'Tipo*',
  nameReq: 'Nombre*',
  namePlaceholder: 'cPanel de cliente X',
  belongsToReq: 'Pertenece a*',
  choose: '— Elegir —',
  ownerId: 'Identificador del propietario*',
  ownerIdPlaceholder: 'identificador del servidor, cuenta, etc.',
  user: 'Usuario',
  port: 'Puerto',
  valueReq: 'Valor / contraseña*',
  cancel: 'Cancelar',
  saveEncrypted: 'Guardar cifrado',
  codeSent: 'Código enviado',
  codeSentText: 'Revisa tu correo (vence en unos minutos).',
  sendFailed: 'No se pudo enviar',
  reenter2fa: 'Reingresa tu código 2FA',
  reenter2faText: 'La revelación exige segundo factor reciente.',
  revealFailed: 'No se pudo revelar',
  copied: 'Copiado',
  revealTitle: 'Revelar acceso',
  revealWarn: 'Quedará registrado quién, cuándo y por qué. Exige una concesión vigente y segundo factor reciente.',
  reasonReq: 'Motivo*',
  reasonPlaceholder: 'Atención de ticket TK-…',
  emailCode: 'Código enviado al correo*',
  code2fa: 'Código 2FA*',
  sending: 'Enviando…',
  resendCode: 'Reenviar código al correo',
  sendCode: 'Enviar código a mi correo',
  verifyReveal: 'Verificar y revelar',
  copyNow: 'Copia el valor ahora; al cerrar no vuelve a mostrarse.',
  value: 'Valor',
  copy: 'Copiar',
  close: 'Cerrar',
  grantAdded: 'Concesión otorgada',
  failed: 'No se pudo',
  grantRevoked: 'Concesión revocada',
  grantsTitle: 'Concesiones de acceso',
  grantTo: 'A',
  role: 'Rol',
  userTarget: 'Usuario',
  reason: 'Motivo',
  grant: 'Otorgar',
  noGrants: 'Sin concesiones. Nadie puede revelar este acceso.',
  active: 'Vigente',
  inactive: 'Inactiva',
  expires: '· vence {{date}}',
  revoke: 'Revocar',
  date: 'Fecha',
  action: 'Acción',
  clientConnector: '— (cliente/conector)',
  logTitle: 'Bitácora de accesos',
  noLogs: 'Sin movimientos registrados.',
  linkCreated: 'Enlace creado',
  linkCreatedText: 'Cópialo ahora: el token se muestra una sola vez.',
  reenter2faShort: 'Reingresa tu 2FA',
  linkMfaText: 'Crear un enlace exige segundo factor reciente (revela primero un acceso para refrescarlo).',
  linkRevoked: 'Enlace revocado',
  linksTitle: 'Enlaces de un solo uso',
  purpose: 'Propósito',
  expiresMin: 'Vence (min)',
  views: 'Vistas',
  createLink: 'Crear enlace',
  shareLink: 'Comparte este enlace (se muestra una sola vez):',
  copyLink: 'Copiar enlace',
  noLinks: 'Sin enlaces para este acceso.',
  available: 'Disponible',
  used: 'Usado',
  revoked: 'Revocado',
  expired: 'Vencido',
  viewsCount: '{{n}}/{{max}} vistas',
});
i18n.addResourceBundle('en', NS, {
  kind_ssh: 'SSH',
  kind_sftp: 'SFTP',
  kind_ftp: 'FTP',
  kind_cpanel: 'cPanel',
  kind_whm: 'WHM',
  kind_plesk: 'Plesk',
  kind_panel: 'Panel',
  kind_cloud: 'Cloud',
  kind_registrar: 'Registrar',
  kind_database: 'Database',
  kind_app_admin: 'App admin',
  kind_api_token: 'API token',
  kind_private_key: 'Private key',
  kind_other: 'Other',
  owner_provider_account: 'Provider account',
  owner_server: 'Server',
  owner_hosting_account: 'Hosting account',
  owner_cloud_account: 'Cloud account',
  owner_domain: 'Domain',
  owner_resource: 'Resource',
  owner_saas_instance: 'SaaS instance',
  owner_service: 'Service',
  owner_customer: 'Customer',
  owner_webhook_endpoint: 'Webhook',
  owner_wp_site: 'WordPress site',
  purpose_credential_delivery: 'Credential delivery',
  purpose_domain_auth_code: 'Authorization code',
  purpose_welcome_access: 'Welcome access',
  purpose_account_handover: 'Account handover',
  action_reveal: 'Revealed',
  action_copy: 'Copied',
  action_connector_use: 'Used by connector',
  action_reveal_denied: 'Denied',
  action_one_time_link: 'One-time link',
  colAccess: 'Access',
  belongsTo: 'Belongs to',
  customer: 'Customer',
  userHost: 'Username / host',
  rotation: 'Rotation',
  reveal: 'Reveal',
  grants: 'Grants',
  link: 'Link',
  log: 'Log',
  crumbInfra: 'Infrastructure',
  vault: 'Vault',
  title: 'Access vault',
  sub: 'Encrypted credentials. Revealing requires a reason and a recent second factor, and is logged.',
  addAccess: 'Add access',
  loadFailed: 'Could not load:',
  retry: 'Retry',
  emptyTitle: 'No access entries',
  emptyText: 'There are no entries in the vault yet. Add the first one.',
  accesses: 'Access entries',
  saved: 'Access saved',
  savedText: 'The password was encrypted in the vault.',
  saveFailed: 'Could not save',
  formSub: 'The value is encrypted and is never shown again in the list',
  typeReq: 'Type*',
  nameReq: 'Name*',
  namePlaceholder: 'Customer X cPanel',
  belongsToReq: 'Belongs to*',
  choose: '— Choose —',
  ownerId: 'Owner identifier*',
  ownerIdPlaceholder: 'server, account identifier, etc.',
  user: 'Username',
  port: 'Port',
  valueReq: 'Value / password*',
  cancel: 'Cancel',
  saveEncrypted: 'Save encrypted',
  codeSent: 'Code sent',
  codeSentText: 'Check your email (it expires in a few minutes).',
  sendFailed: 'Could not send',
  reenter2fa: 'Re-enter your 2FA code',
  reenter2faText: 'Revealing requires a recent second factor.',
  revealFailed: 'Could not reveal',
  copied: 'Copied',
  revealTitle: 'Reveal access',
  revealWarn: 'Who, when and why will be recorded. It requires an active grant and a recent second factor.',
  reasonReq: 'Reason*',
  reasonPlaceholder: 'Handling ticket TK-…',
  emailCode: 'Code sent by email*',
  code2fa: '2FA code*',
  sending: 'Sending…',
  resendCode: 'Resend code by email',
  sendCode: 'Send code to my email',
  verifyReveal: 'Verify and reveal',
  copyNow: 'Copy the value now; once closed it will not be shown again.',
  value: 'Value',
  copy: 'Copy',
  close: 'Close',
  grantAdded: 'Grant added',
  failed: 'Something went wrong',
  grantRevoked: 'Grant revoked',
  grantsTitle: 'Access grants',
  grantTo: 'To',
  role: 'Role',
  userTarget: 'User',
  reason: 'Reason',
  grant: 'Grant',
  noGrants: 'No grants. Nobody can reveal this access.',
  active: 'Active',
  inactive: 'Inactive',
  expires: '· expires {{date}}',
  revoke: 'Revoke',
  date: 'Date',
  action: 'Action',
  clientConnector: '— (customer/connector)',
  logTitle: 'Access log',
  noLogs: 'No activity recorded.',
  linkCreated: 'Link created',
  linkCreatedText: 'Copy it now: the token is shown only once.',
  reenter2faShort: 'Re-enter your 2FA',
  linkMfaText: 'Creating a link requires a recent second factor (reveal an access first to refresh it).',
  linkRevoked: 'Link revoked',
  linksTitle: 'One-time links',
  purpose: 'Purpose',
  expiresMin: 'Expires (min)',
  views: 'Views',
  createLink: 'Create link',
  shareLink: 'Share this link (shown only once):',
  copyLink: 'Copy link',
  noLinks: 'No links for this access.',
  available: 'Available',
  used: 'Used',
  revoked: 'Revoked',
  expired: 'Expired',
  viewsCount: '{{n}}/{{max}} views',
});

const vault = hub.vault;

const KINDS: SecretKind[] = [
  'ssh', 'sftp', 'ftp', 'cpanel', 'whm', 'plesk', 'panel', 'cloud', 'registrar', 'database', 'app_admin', 'api_token', 'private_key', 'other',
];
const OWNER_TYPES: SecretOwnerType[] = [
  'provider_account', 'server', 'hosting_account', 'cloud_account', 'domain', 'resource', 'saas_instance', 'service', 'customer', 'webhook_endpoint', 'wp_site',
];
const PURPOSES: OneTimeLinkPurpose[] = ['credential_delivery', 'domain_auth_code', 'welcome_access', 'account_handover'];

export default function BovedaView(_props: ViewProps) {
  const { t } = useTranslation(NS);
  const can = useCan();
  const canCreate = can('vault.secret.create');
  const res = useLoad(() => vault.list({ size: 100 }), []);
  const rows = res.data?.data ?? [];

  const [form, setForm] = useState(false);
  const [reveal, setReveal] = useState<Secret | null>(null);
  const [grants, setGrants] = useState<Secret | null>(null);
  const [logs, setLogs] = useState<Secret | null>(null);
  const [links, setLinks] = useState<Secret | null>(null);

  const cols: Column<Secret>[] = [
    { key: 'name', header: t('colAccess'), render: (s) => <div><strong>{s.name}</strong><div className="muted sm"><Chip kind="outline">{t(`kind_${s.kind}`)}</Chip></div></div>, sort: (s) => s.name },
    { key: 'owner', header: t('belongsTo'), render: (s) => t(`owner_${s.owner_type}`) },
    { key: 'customer', header: t('customer'), render: (s) => s.customer?.name ?? '—' },
    { key: 'cred', header: t('userHost'), className: 'mono sub', render: (s) => <span style={{ overflowWrap: 'anywhere' }}>{[s.username, s.host].filter(Boolean).join(' @ ') || '—'}</span> },
    { key: 'rot', header: t('rotation'), className: 'num', render: (s) => fDate(s.rotates_at), sort: (s) => s.rotates_at ?? '' },
    {
      key: 'actions', header: '', align: 'r', render: (s) => (
        <div style={{ display: 'flex', gap: 5, justifyContent: 'flex-end', flexWrap: 'wrap' }}>
          {can('vault.secret.reveal') ? <button className="btn sm" onClick={() => setReveal(s)}><Icon name="eye" size="sm" /> {t('reveal')}</button> : null}
          {can('vault.secret_grant.view') ? <button className="btn sm" onClick={() => setGrants(s)}>{t('grants')}</button> : null}
          {can('vault.one_time_link.create') ? <button className="btn sm" onClick={() => setLinks(s)}>{t('link')}</button> : null}
          {can('vault.secret_access_log.view') ? <button className="btn sm" onClick={() => setLogs(s)}>{t('log')}</button> : null}
        </div>
      ),
    },
  ];

  return (
    <>
      <PageHead
        crumbs={[[t('crumbInfra'), 'boveda'], [t('vault'), 'boveda']]}
        title={t('title')}
        sub={t('sub')}
        actions={canCreate ? <button type="button" className="btn primary" onClick={() => setForm(true)}><Icon name="plus" size="sm" /> {t('addAccess')}</button> : undefined}
      />
      <div className="card">
        <Toolbar />
        {res.error ? <div className="card-b"><Note kind="warn">{t('loadFailed')} {errorText(res.error)} <button className="btn sm" onClick={res.reload}>{t('retry')}</button></Note></div>
          : res.loading ? <div className="card-b"><Skeleton rows={6} /></div>
            : rows.length === 0 ? <div className="card-b"><EmptyState icon="key" title={t('emptyTitle')} text={t('emptyText')} /></div>
              : <DataTable columns={cols} rows={rows} rowKey={(s) => s.id} caption={t('accesses')} defaultSort={{ key: 'name', dir: 1 }} />}
      </div>

      {form ? <SecretForm onClose={() => setForm(false)} onSaved={() => { setForm(false); res.reload(); }} /> : null}
      {reveal ? <RevealModal secret={reveal} onClose={() => setReveal(null)} /> : null}
      {grants ? <GrantsModal secret={grants} onClose={() => setGrants(null)} /> : null}
      {logs ? <LogsModal secret={logs} onClose={() => setLogs(null)} /> : null}
      {links ? <LinksModal secret={links} onClose={() => setLinks(null)} /> : null}
    </>
  );
}

function SecretForm({ onClose, onSaved }: { onClose: () => void; onSaved: () => void }) {
  const { t } = useTranslation(NS);
  const { toast } = useApp();
  const [kind, setKind] = useState<SecretKind>('cpanel');
  const [name, setName] = useState('');
  const [ownerType, setOwnerType] = useState<SecretOwnerType>('service');
  const [ownerId, setOwnerId] = useState('');
  // Selector del propietario para los tipos con lista; el resto queda como texto.
  const svcList = useLoad(() => hub.services.list({ size: 200 }), []);
  const resList = useLoad(() => hub.inventory.resources.list({ size: 200 }), []);
  const domList = useLoad(() => hub.domains.list({ size: 200 }), []);
  const cliList = useLoad(() => hub.customers.list({ size: 200 }), []);
  const ownerOptions: [string, string][] | null =
    ownerType === 'service' ? (svcList.data?.data ?? []).map((s) => [s.id, `${s.label} (${s.code})`])
      : ownerType === 'resource' ? (resList.data?.data ?? []).map((r) => [r.id, r.name])
        : ownerType === 'domain' ? (domList.data?.data ?? []).map((d) => [d.id, d.name])
          : ownerType === 'customer' ? (cliList.data?.data ?? []).map((c) => [c.id, c.trade_name ?? c.legal_name])
            : null;
  const [username, setUsername] = useState('');
  const [host, setHost] = useState('');
  const [port, setPort] = useState('');
  const [value, setValue] = useState('');
  const [rotates, setRotates] = useState('');
  const [busy, setBusy] = useState(false);

  async function submit(e: FormEvent) {
    e.preventDefault();
    setBusy(true);
    try {
      await vault.create({
        kind, name, owner_type: ownerType, owner_id: ownerId, value,
        username: username || null, host: host || null, port: port ? Number(port) : null, rotates_at: rotates || null,
      });
      toast(t('saved'), t('savedText'));
      onSaved();
    } catch (err) {
      toast(t('saveFailed'), errorText(err), 'err');
    } finally {
      setBusy(false);
    }
  }

  return (
    <Modal open wide bare onClose={onClose} title={t('addAccess')} sub={t('formSub')}>
      <form className="modal-b" onSubmit={(e) => void submit(e)}>
        <label className="field">{t('typeReq')}<select className="input" value={kind} onChange={(e) => setKind(e.target.value as SecretKind)}>{KINDS.map((k) => <option key={k} value={k}>{t(`kind_${k}`)}</option>)}</select></label>
        <label className="field">{t('nameReq')}<input required className="input" value={name} onChange={(e) => setName(e.target.value)} placeholder={t('namePlaceholder')} /></label>
        <label className="field">{t('belongsToReq')}<select className="input" value={ownerType} onChange={(e) => { setOwnerType(e.target.value as SecretOwnerType); setOwnerId(''); }}>{OWNER_TYPES.map((o) => <option key={o} value={o}>{t(`owner_${o}`)}</option>)}</select></label>
        {ownerOptions ? (
          <label className="field">{t(`owner_${ownerType}`)}*<select required className="input" value={ownerId} onChange={(e) => setOwnerId(e.target.value)}><option value="">{t('choose')}</option>{ownerOptions.map(([v, l]) => <option key={v} value={v}>{l}</option>)}</select></label>
        ) : (
          <label className="field">{t('ownerId')}<input required className="input mono" value={ownerId} onChange={(e) => setOwnerId(e.target.value)} placeholder={t('ownerIdPlaceholder')} /></label>
        )}
        <label className="field">{t('user')}<input className="input" value={username} onChange={(e) => setUsername(e.target.value)} /></label>
        <label className="field">Host<input className="input" value={host} onChange={(e) => setHost(e.target.value)} /></label>
        <label className="field">{t('port')}<input className="input" type="number" min={1} max={65535} value={port} onChange={(e) => setPort(e.target.value)} /></label>
        <label className="field">{t('rotation')}<input className="input" type="date" value={rotates} onChange={(e) => setRotates(e.target.value)} /></label>
        <label className="field full">{t('valueReq')}<input required className="input" type="password" autoComplete="new-password" value={value} onChange={(e) => setValue(e.target.value)} /></label>
        <div className="modal-f"><button type="button" className="btn" onClick={onClose}>{t('cancel')}</button><button className="btn primary" disabled={busy}>{t('saveEncrypted')}</button></div>
      </form>
    </Modal>
  );
}

function RevealModal({ secret, onClose }: { secret: Secret; onClose: () => void }) {
  const { t } = useTranslation(NS);
  const { toast } = useApp();
  const [reason, setReason] = useState('');
  const [value, setValue] = useState<string | null>(null);
  const [needCode, setNeedCode] = useState(false);
  const [method, setMethod] = useState<'totp' | 'email'>('totp');
  const [code, setCode] = useState('');
  const [busy, setBusy] = useState(false);
  const [sending, setSending] = useState(false);

  async function doReveal() {
    const v = await vault.reveal(secret.id, reason);
    setValue(v);
  }

  async function sendEmail() {
    setSending(true);
    try {
      await hub.auth.sendStepUpEmail();
      setMethod('email');
      setCode('');
      toast(t('codeSent'), t('codeSentText'), 'info');
    } catch (err) {
      toast(t('sendFailed'), errorText(err), 'err');
    } finally {
      setSending(false);
    }
  }

  async function submit(e: FormEvent) {
    e.preventDefault();
    setBusy(true);
    try {
      if (needCode) {
        await hub.auth.stepUp(code.trim(), method);
        setNeedCode(false);
      }
      await doReveal();
    } catch (err) {
      if (isProblem(err) && err.code === 'mfa_required') {
        setNeedCode(true);
        toast(t('reenter2fa'), t('reenter2faText'), 'info');
      } else {
        toast(t('revealFailed'), errorText(err), 'err');
      }
    } finally {
      setBusy(false);
    }
  }

  const copy = () => { try { void navigator.clipboard.writeText(value ?? ''); toast(t('copied')); } catch { /* sin portapapeles */ } };

  return (
    <Modal open bare onClose={onClose} title={t('revealTitle')} sub={`${secret.name} · ${t(`kind_${secret.kind}`)}`}>
      {value === null ? (
        <form className="modal-b" onSubmit={(e) => void submit(e)}>
          <Note kind="warn" icon="shield">{t('revealWarn')}</Note>
          <label className="field full" style={{ marginTop: 10 }}>{t('reasonReq')}<input required className="input" value={reason} onChange={(e) => setReason(e.target.value)} placeholder={t('reasonPlaceholder')} /></label>
          {needCode ? (
            <label className="field full">
              {method === 'email' ? t('emailCode') : t('code2fa')}
              <input required className="input mono" value={code} onChange={(e) => setCode(e.target.value)} inputMode="numeric" autoComplete="one-time-code" placeholder="123456" />
              <button type="button" className="btn ghost sm" style={{ marginTop: 6, justifySelf: 'start' }} onClick={() => void sendEmail()} disabled={sending}>
                <Icon name="mail" size="sm" /> {sending ? t('sending') : method === 'email' ? t('resendCode') : t('sendCode')}
              </button>
            </label>
          ) : null}
          <div className="modal-f"><button type="button" className="btn" onClick={onClose}>{t('cancel')}</button><button className="btn primary" disabled={busy || reason.trim().length < 3}>{needCode ? t('verifyReveal') : t('reveal')}</button></div>
        </form>
      ) : (
        <>
          <div className="modal-b">
            <Note icon="info">{t('copyNow')}</Note>
            <div style={{ marginTop: 12 }}>
              {secret.username ? <div><span className="muted sm">{t('user')}</span><div className="mono strong">{secret.username}</div></div> : null}
              <div style={{ marginTop: 8 }}><span className="muted sm">{t('value')}</span><div className="mono strong" style={{ wordBreak: 'break-all', fontSize: 15 }}>{value}</div></div>
            </div>
          </div>
          <div className="modal-f"><button type="button" className="btn" onClick={copy}><Icon name="copy" size="sm" /> {t('copy')}</button><button className="btn primary" onClick={onClose}>{t('close')}</button></div>
        </>
      )}
    </Modal>
  );
}

function GrantsModal({ secret, onClose }: { secret: Secret; onClose: () => void }) {
  const { t } = useTranslation(NS);
  const { toast } = useApp();
  const { staff } = useLookups();
  const rolesRes = useLoad(() => hub.identity.roles.list().then((r) => r.data), []);
  const res = useLoad(() => vault.grants(secret.id), []);
  const [target, setTarget] = useState<'user' | 'role'>('role');
  const [targetId, setTargetId] = useState('');
  const [reason, setReason] = useState('');
  const [busy, setBusy] = useState(false);

  async function add(e: FormEvent) {
    e.preventDefault();
    if (!targetId) return;
    setBusy(true);
    try {
      await vault.createGrant(secret.id, { [target === 'user' ? 'user_id' : 'role_id']: targetId, reason: reason || undefined });
      toast(t('grantAdded'));
      setTargetId(''); setReason('');
      res.reload();
    } catch (err) {
      toast(t('failed'), errorText(err), 'err');
    } finally {
      setBusy(false);
    }
  }

  const revoke = async (id: string) => {
    try { await vault.revokeGrant(secret.id, id); toast(t('grantRevoked')); res.reload(); } catch (err) { toast(t('failed'), errorText(err), 'err'); }
  };

  return (
    <Modal open wide bare onClose={onClose} title={t('grantsTitle')} sub={secret.name}>
      <div className="modal-b">
        <form onSubmit={(e) => void add(e)} className="fields-row" style={{ display: 'grid', gridTemplateColumns: '120px 1fr 1fr auto', gap: 8, alignItems: 'end' }}>
          <label className="field">{t('grantTo')}<select className="input" value={target} onChange={(e) => { setTarget(e.target.value as 'user' | 'role'); setTargetId(''); }}><option value="role">{t('role')}</option><option value="user">{t('userTarget')}</option></select></label>
          <label className="field">{target === 'role' ? t('role') : t('userTarget')}
            <select className="input" value={targetId} onChange={(e) => setTargetId(e.target.value)}>
              <option value="">{t('choose')}</option>
              {target === 'role' ? (rolesRes.data ?? []).filter((r) => r.audience === 'staff').map((r) => <option key={r.id} value={r.id}>{r.name}</option>)
                : staff.map((u) => <option key={u.id} value={u.id}>{u.name}</option>)}
            </select>
          </label>
          <label className="field">{t('reason')}<input className="input" value={reason} onChange={(e) => setReason(e.target.value)} /></label>
          <button className="btn primary" disabled={busy || !targetId}>{t('grant')}</button>
        </form>

        <div style={{ marginTop: 14 }}>
          {res.loading ? <Skeleton rows={3} /> : (res.data ?? []).length === 0 ? <p className="sub">{t('noGrants')}</p> : (
            <ul className="rows">
              {(res.data ?? []).map((g) => (
                <li key={g.id} style={{ display: 'flex', alignItems: 'center', gap: 8 }}>
                  <div className="grow">
                    <b>{g.user?.name ?? g.role?.name ?? '—'}</b> <Chip kind={g.active ? 'ok' : ''}>{g.active ? t('active') : t('inactive')}</Chip>
                    <small className="sub"> {g.reason ?? ''}{g.expires_at ? ` ${t('expires', { date: fDate(g.expires_at) })}` : ''}</small>
                  </div>
                  {g.revoked_at === null ? <button className="btn sm danger" onClick={() => void revoke(g.id)}>{t('revoke')}</button> : null}
                </li>
              ))}
            </ul>
          )}
        </div>
      </div>
      <div className="modal-f"><button className="btn primary" onClick={onClose}>{t('close')}</button></div>
    </Modal>
  );
}

function LogsModal({ secret, onClose }: { secret: Secret; onClose: () => void }) {
  const { t } = useTranslation(NS);
  const res = useLoad(() => vault.accessLogs(secret.id, { size: 50 }), []);
  const rows = res.data?.data ?? [];
  const cols: Column<(typeof rows)[number]>[] = [
    { key: 'when', header: t('date'), className: 'num nw', render: (l) => fDateTime(l.created_at), sort: (l) => l.created_at ?? '' },
    { key: 'action', header: t('action'), render: (l) => <Chip kind={l.action === 'reveal_denied' ? 'danger' : l.action === 'reveal' ? 'warn' : ''}>{t(`action_${l.action}`, { defaultValue: l.action })}</Chip> },
    { key: 'user', header: t('userTarget'), render: (l) => l.user?.name ?? t('clientConnector') },
    { key: 'reason', header: t('reason'), render: (l) => l.reason ?? '—' },
    { key: 'ip', header: 'IP', className: 'mono sub', render: (l) => l.ip ?? '—' },
  ];

  return (
    <Modal open wide bare onClose={onClose} title={t('logTitle')} sub={secret.name}>
      <div className="modal-b">
        {res.loading ? <Skeleton rows={5} /> : rows.length === 0 ? <p className="sub">{t('noLogs')}</p>
          : <DataTable columns={cols} rows={rows} rowKey={(l) => l.id} caption={t('log')} />}
      </div>
      <div className="modal-f"><button className="btn primary" onClick={onClose}>{t('close')}</button></div>
    </Modal>
  );
}

function LinksModal({ secret, onClose }: { secret: Secret; onClose: () => void }) {
  const { t } = useTranslation(NS);
  const { toast } = useApp();
  const res = useLoad(() => vault.oneTimeLinks(secret.id), []);
  const [purpose, setPurpose] = useState<OneTimeLinkPurpose>('credential_delivery');
  const [minutes, setMinutes] = useState('1440');
  const [maxViews, setMaxViews] = useState('1');
  const [busy, setBusy] = useState(false);
  const [created, setCreated] = useState<{ token: string; path: string } | null>(null);

  async function create(e: FormEvent) {
    e.preventDefault();
    setBusy(true);
    try {
      const r = await vault.createOneTimeLink({ purpose, secret_id: secret.id, max_views: Number(maxViews), expires_in_minutes: Number(minutes) });
      setCreated({ token: r.token, path: window.location.origin + r.consume_path });
      toast(t('linkCreated'), t('linkCreatedText'));
      res.reload();
    } catch (err) {
      if (isProblem(err) && err.code === 'mfa_required') toast(t('reenter2faShort'), t('linkMfaText'), 'info');
      else toast(t('failed'), errorText(err), 'err');
    } finally {
      setBusy(false);
    }
  }

  const revoke = async (id: string) => {
    try { await vault.revokeOneTimeLink(id); toast(t('linkRevoked')); res.reload(); } catch (err) { toast(t('failed'), errorText(err), 'err'); }
  };

  return (
    <Modal open wide bare onClose={onClose} title={t('linksTitle')} sub={secret.name}>
      <div className="modal-b">
        <form onSubmit={(e) => void create(e)} className="fields-row" style={{ display: 'grid', gridTemplateColumns: '1fr 120px 100px auto', gap: 8, alignItems: 'end' }}>
          <label className="field">{t('purpose')}<select className="input" value={purpose} onChange={(e) => setPurpose(e.target.value as OneTimeLinkPurpose)}>{PURPOSES.map((p) => <option key={p} value={p}>{t(`purpose_${p}`)}</option>)}</select></label>
          <label className="field">{t('expiresMin')}<input className="input" type="number" min={5} max={20160} value={minutes} onChange={(e) => setMinutes(e.target.value)} /></label>
          <label className="field">{t('views')}<input className="input" type="number" min={1} max={10} value={maxViews} onChange={(e) => setMaxViews(e.target.value)} /></label>
          <button className="btn primary" disabled={busy}>{t('createLink')}</button>
        </form>

        {created ? (
          <Note kind="warn" style={{ marginTop: 12 }}>
            <b>{t('shareLink')}</b>
            <div className="mono" style={{ wordBreak: 'break-all', marginTop: 6 }}>{created.path}</div>
            <button className="btn sm" style={{ marginTop: 6 }} onClick={() => { try { void navigator.clipboard.writeText(created.path); toast(t('copied')); } catch { /* */ } }}><Icon name="copy" size="sm" /> {t('copyLink')}</button>
          </Note>
        ) : null}

        <div style={{ marginTop: 14 }}>
          {res.loading ? <Skeleton rows={3} /> : (res.data ?? []).length === 0 ? <p className="sub">{t('noLinks')}</p> : (
            <ul className="rows">
              {(res.data ?? []).map((l) => (
                <li key={l.id} style={{ display: 'flex', alignItems: 'center', gap: 8 }}>
                  <div className="grow">
                    <b>{t(`purpose_${l.purpose}`)}</b> <Chip kind={l.usable ? 'ok' : ''}>{l.usable ? t('available') : l.consumed_at ? t('used') : l.revoked_at ? t('revoked') : t('expired')}</Chip>
                    <small className="sub"> {t('viewsCount', { n: l.views_count, max: l.max_views })}{l.expires_at ? ` ${t('expires', { date: fDateTime(l.expires_at) })}` : ''}</small>
                  </div>
                  {l.usable ? <button className="btn sm danger" onClick={() => void revoke(l.id)}>{t('revoke')}</button> : null}
                </li>
              ))}
            </ul>
          )}
        </div>
      </div>
      <div className="modal-f"><button className="btn primary" onClick={onClose}>{t('close')}</button></div>
    </Modal>
  );
}
