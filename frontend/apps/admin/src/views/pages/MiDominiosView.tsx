/**
 * Vista «mi-dominios» (#mi-dominios) — Dominios propios del inquilino (W6, RN-TEN-014).
 * El staff del inquilino conecta su propio dominio para servir su panel o el portal de
 * sus clientes. El backend resuelve la cuenta por la organización de la sesión (sin fuga
 * entre inquilinos), exige la función `custom_portal_domain` para dar de alta y verifica
 * por DNS (TXT + CNAME) antes de activar con certificado. Si la organización no es un
 * inquilino (p. ej. la operadora), la API responde 404 y la vista lo explica.
 */
import { Trans, useTranslation } from 'react-i18next';
import i18n from '../../i18n';
import { useState } from 'react';
import {
  type TenantDnsRecord, type TenantDomain, type TenantDomainInput,
  type TenantDomainStatus,
} from '@hub/api';
import { useApp } from '../../app/context';
import type { ViewProps } from '../../app/routes';
import { Chip, EmptyState, Note, PageHead, Skeleton } from '../../components/ui';
import { errorText, fDateTime, useCan, useLoad } from './clientes/shared';
import { hub } from '../../auth/client';

const NS = 'mi-dominios-view';
i18n.addResourceBundle('es', NS, {
  kind_platform_subdomain: 'Subdominio de plataforma',
  kind_custom_portal: 'Portal de tus clientes',
  kind_custom_site: 'Tu página web',
  kind_custom_panel: 'Tu panel de administración',
  status_pending_dns: 'Esperando tus registros DNS',
  status_verifying: 'Verificando',
  status_active: 'Activo',
  status_failed: 'No se pudo verificar',
  status_removed: 'Quitado',
  ssl_pending: 'Certificado pendiente',
  ssl_issued: 'Certificado emitido',
  ssl_failed: 'Certificado falló',
  title: 'Mis dominios',
  sub: 'Conecta tu propio dominio para que tu panel y el portal de tus clientes se vean en tu marca. Te damos los registros DNS; en cuanto apunten, emitimos el certificado.',
  notTenant: 'Sin dominios de plataforma',
  notTenantText: 'Esta organización no es un inquilino de la plataforma, así que no gestiona dominios aquí.',
  loadError: 'No se pudo cargar:',
  retry: 'Reintentar',
  cancel: 'Cancelar',
  connect: 'Conectar un dominio',
  empty: 'Aún no conectaste un dominio propio',
  emptyCan: 'Usa “Conectar un dominio” para empezar; te mostraremos los registros DNS a crear.',
  emptyCannot: 'Pídele a un administrador de tu empresa que conecte un dominio.',
  added: 'Dominio agregado',
  addedText: 'Crea los registros DNS que te mostramos y verifícalo.',
  inUse: 'Ese dominio ya está en uso en la plataforma.',
  limitOrInvalid: 'Llegaste al máximo de dominios de tu plan, o el nombre no es válido.',
  notInPlan: 'Tu plan no incluye dominios propios.',
  addFailed: 'No se pudo agregar',
  connectOwn: 'Conectar un dominio propio',
  hostLabel: 'Dominio o subdominio*',
  hostPh: 'p. ej. panel.tuempresa.com',
  hostHint: 'Debes ser dueño del dominio y poder editar sus registros DNS.',
  useFor: '¿Para qué lo usarás?',
  optSite: 'Tu página web (Mi sitio)',
  optPortal: 'El portal de tus clientes',
  optPanel: 'Tu panel de administración',
  adding: 'Agregando…',
  addDomain: 'Agregar dominio',
  verifiedTitle: '¡Dominio verificado!',
  notYetTitle: 'Aún sin verificar',
  verifiedText: 'Tu dominio ya está activo con certificado.',
  checkRecords: 'Revisa los registros DNS e inténtalo de nuevo.',
  notSeen: 'Todavía no vemos tus registros DNS. La propagación puede tardar; seguimos revisando solos.',
  verifyFailed: 'No se pudo verificar',
  removeTitle: 'Quitar dominio',
  removeBody: 'Se dejará de servir tu marca en <b>{{host}}</b> y, si estaba activo, su certificado dejará de renovarse. Puedes volver a conectarlo más tarde.',
  remove: 'Quitar',
  removed: 'Dominio quitado',
  removedText: '{{host}} ya no se sirve.',
  removeFailed: 'No se pudo quitar',
  cannotRemovePlatform: 'El subdominio de plataforma no se puede quitar.',
  platformHint: 'Es el subdominio que te dio NubeConecta. Siempre está activo y no se puede quitar.',
  lastCheck: 'Última revisión: {{date}}',
  neverChecked: 'Sin revisar todavía.',
  verifying: 'Verificando…',
  verifyNow: 'Verificar ahora',
  dnsIntro: 'Crea estos registros en el DNS de tu dominio. En cuanto propaguen, tu dominio se activará con certificado automáticamente (revisamos cada pocos minutos).',
  copied: 'Copiado',
  copiedText: 'El valor está en tu portapapeles.',
  copyFailed: 'No se pudo copiar',
  copyManual: 'Copia el valor manualmente.',
  copy: 'Copiar',
  howTo: '¿Cómo lo hago?',
  guideTitle: 'Conectar tu dominio, paso a paso',
  guideGotIt: 'Entendido',
  guideStep1Title: '1. Pídelo aquí',
  guideStep1Body: 'En “Conectar un dominio”, escribe la dirección (p. ej. clientes.tuempresa.com) y elige si es para tu portal o tu panel. Te mostraremos dos registros DNS.',
  guideStep2Title: '2. Crea los 2 registros en tu DNS',
  guideStep2Body: 'Entra donde administras tu dominio y crea el CNAME y el TXT tal como te los mostramos (usa el botón Copiar). El TXT va en un nombre que empieza con “_nubeconecta-verify”.',
  guideStep3Title: '3. Verifica',
  guideStep3Body: 'Vuelve aquí y pulsa “Verificar ahora”. Cuando tus registros se publiquen, activamos el dominio y emitimos el certificado solos (revisamos cada pocos minutos).',
  guideWhereTitle: '¿Dónde pego esto? (según tu proveedor)',
  guideWhereCloudflare: 'Cloudflare: DNS → Records → Add record (deja el CNAME en “DNS only”, la nube en gris).',
  guideWhereGodaddy: 'GoDaddy: Mis productos → DNS → Agregar registro.',
  guideWhereNamecheap: 'Namecheap: Domain List → Manage → Advanced DNS → Add New Record.',
  guideWhereCpanel: 'cPanel: Dominios → Editor de Zona (Zone Editor) → Administrar → Agregar registro.',
  guideTip1: 'El TXT va en “_nubeconecta-verify.tu-dominio”, no en el dominio a secas (así convive con el CNAME).',
  guideTip2: 'Los cambios de DNS pueden tardar desde minutos hasta unas horas en propagarse.',
  guideTip3: 'Pega el valor del TXT exactamente como aparece, sin espacios de más ni punto final.',
  guideNoDomainTitle: '¿Todavía no tienes un dominio?',
  guideNoDomainBuy: 'Cómpralo en <a>AlojamientoPlus</a> (recomendado) y vuelve aquí a conectarlo.',
  guideNoDomainAlt: 'También sirve cualquier otro registrador (GoDaddy, Namecheap, etc.).',
  guideNoDomainFree: 'O usa tu subdominio gratis <b>{{host}}</b>, que siempre está activo.',
  guideNoDomainFreeGeneric: 'O usa el subdominio gratis que te dio NubeConecta, que siempre está activo.',
});
i18n.addResourceBundle('en', NS, {
  kind_platform_subdomain: 'Platform subdomain',
  kind_custom_portal: 'Your customer portal',
  kind_custom_site: 'Your website',
  kind_custom_panel: 'Your admin panel',
  status_pending_dns: 'Waiting for your DNS records',
  status_verifying: 'Verifying',
  status_active: 'Active',
  status_failed: 'Verification failed',
  status_removed: 'Removed',
  ssl_pending: 'Certificate pending',
  ssl_issued: 'Certificate issued',
  ssl_failed: 'Certificate failed',
  title: 'My domains',
  sub: 'Connect your own domain so your panel and your customer portal appear under your brand. We give you the DNS records; as soon as they point to us, we issue the certificate.',
  notTenant: 'No platform domains',
  notTenantText: 'This organization is not a tenant of the platform, so it does not manage domains here.',
  loadError: 'Could not load:',
  retry: 'Retry',
  cancel: 'Cancel',
  connect: 'Connect a domain',
  empty: 'You have not connected your own domain yet',
  emptyCan: 'Use “Connect a domain” to start; we will show you the DNS records to create.',
  emptyCannot: 'Ask an administrator at your company to connect a domain.',
  added: 'Domain added',
  addedText: 'Create the DNS records we show you and verify it.',
  inUse: 'That domain is already in use on the platform.',
  limitOrInvalid: 'You reached the maximum number of domains for your plan, or the name is not valid.',
  notInPlan: 'Your plan does not include custom domains.',
  addFailed: 'Could not add',
  connectOwn: 'Connect your own domain',
  hostLabel: 'Domain or subdomain*',
  hostPh: 'e.g. panel.yourcompany.com',
  hostHint: 'You must own the domain and be able to edit its DNS records.',
  useFor: 'What will you use it for?',
  optSite: 'Your website (My site)',
  optPortal: 'Your customer portal',
  optPanel: 'Your admin panel',
  adding: 'Adding…',
  addDomain: 'Add domain',
  verifiedTitle: 'Domain verified!',
  notYetTitle: 'Not verified yet',
  verifiedText: 'Your domain is now active with a certificate.',
  checkRecords: 'Check the DNS records and try again.',
  notSeen: 'We cannot see your DNS records yet. Propagation can take a while; we keep checking automatically.',
  verifyFailed: 'Could not verify',
  removeTitle: 'Remove domain',
  removeBody: 'Your brand will no longer be served at <b>{{host}}</b> and, if it was active, its certificate will stop renewing. You can connect it again later.',
  remove: 'Remove',
  removed: 'Domain removed',
  removedText: '{{host}} is no longer served.',
  removeFailed: 'Could not remove',
  cannotRemovePlatform: 'The platform subdomain cannot be removed.',
  platformHint: 'This is the subdomain NubeConecta gave you. It is always active and cannot be removed.',
  lastCheck: 'Last check: {{date}}',
  neverChecked: 'Not checked yet.',
  verifying: 'Verifying…',
  verifyNow: 'Verify now',
  dnsIntro: 'Create these records in your domain DNS. Once they propagate, your domain will be activated with a certificate automatically (we check every few minutes).',
  copied: 'Copied',
  copiedText: 'The value is in your clipboard.',
  copyFailed: 'Could not copy',
  copyManual: 'Copy the value manually.',
  copy: 'Copy',
  howTo: 'How do I do this?',
  guideTitle: 'Connect your domain, step by step',
  guideGotIt: 'Got it',
  guideStep1Title: '1. Request it here',
  guideStep1Body: 'In “Connect a domain”, type the address (e.g. clients.yourcompany.com) and choose whether it is for your portal or your panel. We will show you two DNS records.',
  guideStep2Title: '2. Create the 2 records in your DNS',
  guideStep2Body: 'Go to where you manage your domain and create the CNAME and the TXT exactly as we show them (use the Copy button). The TXT goes on a name starting with “_nubeconecta-verify”.',
  guideStep3Title: '3. Verify',
  guideStep3Body: 'Come back here and click “Verify now”. Once your records are published, we activate the domain and issue the certificate automatically (we check every few minutes).',
  guideWhereTitle: 'Where do I paste this? (by provider)',
  guideWhereCloudflare: 'Cloudflare: DNS → Records → Add record (keep the CNAME on “DNS only”, grey cloud).',
  guideWhereGodaddy: 'GoDaddy: My Products → DNS → Add record.',
  guideWhereNamecheap: 'Namecheap: Domain List → Manage → Advanced DNS → Add New Record.',
  guideWhereCpanel: 'cPanel: Domains → Zone Editor → Manage → Add record.',
  guideTip1: 'The TXT goes on “_nubeconecta-verify.your-domain”, not on the bare domain (so it can coexist with the CNAME).',
  guideTip2: 'DNS changes can take from minutes to a few hours to propagate.',
  guideTip3: 'Paste the TXT value exactly as shown, with no extra spaces or trailing dot.',
  guideNoDomainTitle: 'No domain yet?',
  guideNoDomainBuy: 'Buy it at <a>AlojamientoPlus</a> (recommended) and come back here to connect it.',
  guideNoDomainAlt: 'Any other registrar also works (GoDaddy, Namecheap, etc.).',
  guideNoDomainFree: 'Or use your free subdomain <b>{{host}}</b>, which is always active.',
  guideNoDomainFreeGeneric: 'Or use the free subdomain NubeConecta gave you, which is always active.',
});

const tenancy = hub.tenancy;

const STATUS_CHIP: Record<TenantDomainStatus, 'ok' | 'info' | 'warn' | 'danger' | ''> = {
  pending_dns: 'warn', verifying: 'info', active: 'ok', failed: 'danger', removed: '',
};

export default function MiDominiosView(_props: ViewProps) {
  const { t } = useTranslation(NS);
  const list = useLoad(() => tenancy.listMyDomains(), []);
  const notTenant = list.error && (list.error as { status?: number }).status === 404;

  return (
    <>
      <PageHead title={t('title')} sub={t('sub')} />
      {notTenant
        ? <div className="card"><div className="card-b"><EmptyState title={t('notTenant')} text={t('notTenantText')} icon="building" /></div></div>
        : list.error
          ? <div className="card"><div className="card-b"><Note kind="warn">{t('loadError')} {errorText(list.error)} <button className="btn sm" onClick={list.reload}>{t('retry')}</button></Note></div></div>
          : list.loading && !list.data
            ? <div className="card"><div className="card-b"><Skeleton rows={6} /></div></div>
            : <Loaded domains={(list.data ?? []).filter((d) => d.status !== 'removed')} reload={list.reload} />}
    </>
  );
}

function Loaded({ domains, reload }: { domains: TenantDomain[]; reload: () => void }) {
  const { t } = useTranslation(NS);
  const can = useCan();
  const canCreate = can('tenancy.tenant_domain.create');
  const [creating, setCreating] = useState(false);

  const customs = domains.filter((d) => d.kind !== 'platform_subdomain');
  const platform = domains.filter((d) => d.kind === 'platform_subdomain');

  return (
    <div style={{ display: 'grid', gap: 16, marginTop: 12 }}>
      <div style={{ display: 'flex', justifyContent: 'space-between', alignItems: 'center', gap: 8, flexWrap: 'wrap' }}>
        <GuideButton freeHost={platform[0]?.hostname} />
        {canCreate ? <button type="button" className="btn primary" onClick={() => setCreating((v) => !v)}>{creating ? t('cancel') : t('connect')}</button> : null}
      </div>

      {creating && canCreate ? <NewDomain onCreated={() => { setCreating(false); reload(); }} /> : null}

      {platform.map((d) => <DomainCard key={d.id} domain={d} reload={reload} />)}

      {customs.length === 0
        ? <div className="card"><div className="card-b"><EmptyState title={t('empty')} text={canCreate ? t('emptyCan') : t('emptyCannot')} icon="globe" /></div></div>
        : customs.map((d) => <DomainCard key={d.id} domain={d} reload={reload} />)}
    </div>
  );
}

function NewDomain({ onCreated }: { onCreated: () => void }) {
  const { t } = useTranslation(NS);
  const { toast } = useApp();
  const [input, setInput] = useState<TenantDomainInput>({ hostname: '', kind: 'custom_portal' });
  const [busy, setBusy] = useState(false);
  const host = input.hostname.trim().toLowerCase();

  const submit = async (e: React.FormEvent) => {
    e.preventDefault();
    if (!host) return;
    setBusy(true);
    try {
      await tenancy.addMyDomain({ hostname: host, kind: input.kind });
      toast(t('added'), t('addedText'));
      onCreated();
    } catch (err) {
      const status = (err as { status?: number }).status;
      const msg = status === 409 ? t('inUse')
        : status === 422 ? t('limitOrInvalid')
          : status === 403 ? t('notInPlan')
            : errorText(err);
      toast(t('addFailed'), msg, 'err');
    } finally {
      setBusy(false);
    }
  };

  return (
    <form className="card" onSubmit={(e) => void submit(e)}>
      <div className="card-h"><strong>{t('connectOwn')}</strong></div>
      <div className="card-b" style={{ display: 'grid', gap: 12 }}>
        <label className="field full">{t('hostLabel')}
          <input className="input" required maxLength={253} value={input.hostname} disabled={busy} autoCapitalize="off" autoCorrect="off" spellCheck={false}
            onChange={(e) => setInput((p) => ({ ...p, hostname: e.target.value }))} placeholder={t('hostPh')} />
          <small className="sub">{t('hostHint')}</small>
        </label>
        <label className="field full">{t('useFor')}
          <select className="input" value={input.kind} disabled={busy} onChange={(e) => setInput((p) => ({ ...p, kind: e.target.value as TenantDomainInput['kind'] }))}>
            <option value="custom_site">{t('optSite')}</option>
            <option value="custom_portal">{t('optPortal')}</option>
            <option value="custom_panel">{t('optPanel')}</option>
          </select>
        </label>
      </div>
      <div className="card-f" style={{ display: 'flex', justifyContent: 'flex-end' }}>
        <button type="submit" className="btn primary" disabled={busy || !host}>{busy ? t('adding') : t('addDomain')}</button>
      </div>
    </form>
  );
}

function DomainCard({ domain, reload }: { domain: TenantDomain; reload: () => void }) {
  const { t } = useTranslation(NS);
  const { toast, dialogs } = useApp();
  const can = useCan();
  const [busy, setBusy] = useState(false);
  const isPlatform = domain.kind === 'platform_subdomain';
  const needsDns = !isPlatform && (domain.status === 'pending_dns' || domain.status === 'verifying' || domain.status === 'failed');

  const verify = async () => {
    setBusy(true);
    try {
      const d = await tenancy.verifyMyDomain(domain.id);
      toast(
        d.status === 'active' ? t('verifiedTitle') : d.status === 'failed' ? t('verifyFailed') : t('notYetTitle'),
        d.status === 'active' ? t('verifiedText')
          : d.status === 'failed' ? (d.failure_reason ?? t('checkRecords'))
            : t('notSeen'),
        d.status === 'active' ? 'ok' : d.status === 'failed' ? 'err' : 'warn',
      );
      reload();
    } catch (err) {
      toast(t('verifyFailed'), errorText(err), 'err');
    } finally {
      setBusy(false);
    }
  };

  const remove = () => {
    dialogs.confirm({
      title: t('removeTitle'),
      body: <p><Trans t={t} i18nKey="removeBody" values={{ host: domain.hostname }} components={{ b: <strong /> }} /></p>,
      okLabel: t('remove'),
      danger: true,
      onOk: async () => {
        setBusy(true);
        try {
          await tenancy.removeMyDomain(domain.id);
          toast(t('removed'), t('removedText', { host: domain.hostname }));
          reload();
        } catch (err) {
          const status = (err as { status?: number }).status;
          toast(t('removeFailed'), status === 422 ? t('cannotRemovePlatform') : errorText(err), 'err');
        } finally {
          setBusy(false);
        }
      },
    });
  };

  return (
    <div className="card">
      <div className="card-h" style={{ display: 'flex', alignItems: 'center', justifyContent: 'space-between', gap: 12, flexWrap: 'wrap' }}>
        <div style={{ display: 'grid', gap: 2 }}>
          <strong style={{ wordBreak: 'break-all' }}>{domain.hostname}</strong>
          <small className="sub">{t(`kind_${domain.kind}`)}</small>
        </div>
        <div style={{ display: 'flex', gap: 8, alignItems: 'center', flexWrap: 'wrap' }}>
          <Chip kind={STATUS_CHIP[domain.status] ?? ''}>{t(`status_${domain.status}`, { defaultValue: domain.status })}</Chip>
          {domain.status === 'active' ? <Chip kind={domain.ssl_status === 'issued' ? 'ok' : 'warn'}>{t(`ssl_${domain.ssl_status}`)}</Chip> : null}
        </div>
      </div>

      <div className="card-b" style={{ display: 'grid', gap: 12 }}>
        {domain.status === 'failed' && domain.failure_reason
          ? <Note kind="warn">{domain.failure_reason}</Note> : null}

        {needsDns ? <DnsInstructions records={domain.dns_records} /> : null}

        {isPlatform
          ? <small className="sub">{t('platformHint')}</small>
          : (
            <div style={{ display: 'flex', gap: 8, alignItems: 'center', justifyContent: 'space-between', flexWrap: 'wrap' }}>
              <small className="sub">{domain.last_checked_at ? t('lastCheck', { date: fDateTime(domain.last_checked_at) }) : t('neverChecked')}</small>
              <div style={{ display: 'flex', gap: 8 }}>
                {domain.status !== 'active' && can('tenancy.tenant_domain.update')
                  ? <button type="button" className="btn sm" onClick={() => void verify()} disabled={busy}>{busy ? t('verifying') : t('verifyNow')}</button> : null}
                {can('tenancy.tenant_domain.delete')
                  ? <button type="button" className="btn ghost sm" onClick={remove} disabled={busy}>{t('remove')}</button> : null}
              </div>
            </div>
          )}
      </div>
    </div>
  );
}

function DnsInstructions({ records }: { records: TenantDnsRecord[] }) {
  const { t } = useTranslation(NS);
  if (records.length === 0) return null;
  return (
    <div style={{ display: 'grid', gap: 8 }}>
      <div style={{ display: 'flex', justifyContent: 'space-between', alignItems: 'center', gap: 8, flexWrap: 'wrap' }}>
        <small className="sub">{t('dnsIntro')}</small>
        <GuideButton />
      </div>
      <div style={{ display: 'grid', gap: 8 }}>
        {records.map((r, i) => <DnsRow key={i} record={r} />)}
      </div>
    </div>
  );
}

/** Botón pequeño que abre la guía paso a paso para conectar el dominio en el DNS. */
function GuideButton({ freeHost }: { freeHost?: string }) {
  const { t } = useTranslation(NS);
  const { dialogs } = useApp();
  return (
    <button
      type="button"
      className="btn ghost sm"
      onClick={() => dialogs.open(<Guide freeHost={freeHost} />, {
        title: t('guideTitle'),
        wide: true,
        footer: <button type="button" className="btn primary" onClick={dialogs.close}>{t('guideGotIt')}</button>,
      })}
    >
      {t('howTo')}
    </button>
  );
}

/** Contenido de la guía: 3 pasos, dónde pegar por proveedor, consejos y qué hacer si aún no tienes dominio. */
function Guide({ freeHost }: { freeHost?: string }) {
  const { t } = useTranslation(NS);
  return (
    <div style={{ display: 'grid', gap: 16 }}>
      <ol style={{ display: 'grid', gap: 12, margin: 0, paddingLeft: 18 }}>
        <li><strong>{t('guideStep1Title')}</strong><div className="sub">{t('guideStep1Body')}</div></li>
        <li><strong>{t('guideStep2Title')}</strong><div className="sub">{t('guideStep2Body')}</div></li>
        <li><strong>{t('guideStep3Title')}</strong><div className="sub">{t('guideStep3Body')}</div></li>
      </ol>
      <div>
        <strong>{t('guideWhereTitle')}</strong>
        <ul className="sub" style={{ margin: '6px 0 0', paddingLeft: 18, display: 'grid', gap: 4 }}>
          <li>{t('guideWhereCloudflare')}</li>
          <li>{t('guideWhereGodaddy')}</li>
          <li>{t('guideWhereNamecheap')}</li>
          <li>{t('guideWhereCpanel')}</li>
        </ul>
      </div>
      <Note kind="warn">
        <ul style={{ margin: 0, paddingLeft: 18, display: 'grid', gap: 4 }}>
          <li>{t('guideTip1')}</li>
          <li>{t('guideTip2')}</li>
          <li>{t('guideTip3')}</li>
        </ul>
      </Note>
      <div style={{ borderTop: '1px solid var(--border)', paddingTop: 12 }}>
        <strong>{t('guideNoDomainTitle')}</strong>
        <ul style={{ margin: '6px 0 0', paddingLeft: 18, display: 'grid', gap: 4 }}>
          <li><Trans t={t} i18nKey="guideNoDomainBuy" components={{ a: <a href="https://www.alojamientoplus.com" target="_blank" rel="noopener noreferrer" /> }} /></li>
          <li>{t('guideNoDomainAlt')}</li>
          {freeHost
            ? <li><Trans t={t} i18nKey="guideNoDomainFree" values={{ host: freeHost }} components={{ b: <strong /> }} /></li>
            : <li>{t('guideNoDomainFreeGeneric')}</li>}
        </ul>
      </div>
    </div>
  );
}

function DnsRow({ record }: { record: TenantDnsRecord }) {
  const { t } = useTranslation(NS);
  const { toast } = useApp();
  const copy = async (value: string) => {
    try {
      await navigator.clipboard.writeText(value);
      toast(t('copied'), t('copiedText'));
    } catch {
      toast(t('copyFailed'), t('copyManual'), 'warn');
    }
  };
  return (
    <div style={{ display: 'grid', gridTemplateColumns: '64px minmax(0,1fr) auto', gap: 8, alignItems: 'center', border: '1px solid var(--border)', borderRadius: 8, padding: '8px 10px' }}>
      <Chip>{record.type}</Chip>
      <div style={{ display: 'grid', gap: 2, minWidth: 0 }}>
        <span className="mono" style={{ wordBreak: 'break-all', fontSize: 13 }}>{record.name}</span>
        <span className="mono sub" style={{ wordBreak: 'break-all', fontSize: 12 }}>→ {record.value}</span>
      </div>
      <button type="button" className="btn ghost sm" onClick={() => void copy(record.value)}>{t('copy')}</button>
    </div>
  );
}
