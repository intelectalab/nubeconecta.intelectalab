/**
 * Vista «mi-dominios» (#mi-dominios) — Dominios propios del inquilino (W6, RN-TEN-014).
 * El staff del inquilino conecta su propio dominio para servir su panel o el portal de
 * sus clientes. El backend resuelve la cuenta por la organización de la sesión (sin fuga
 * entre inquilinos), exige la función `custom_portal_domain` para dar de alta y verifica
 * por DNS (TXT + CNAME) antes de activar con certificado. Si la organización no es un
 * inquilino (p. ej. la operadora), la API responde 404 y la vista lo explica.
 */
import { useState } from 'react';
import {
  type TenantDnsRecord, type TenantDomain, type TenantDomainInput,
  type TenantDomainKind, type TenantDomainSslStatus, type TenantDomainStatus,
} from '@hub/api';
import { useApp } from '../../app/context';
import type { ViewProps } from '../../app/routes';
import { Chip, EmptyState, Note, PageHead, Skeleton } from '../../components/ui';
import { errorText, fDateTime, useCan, useLoad } from './clientes/shared';
import { hub } from '../../auth/client';

const tenancy = hub.tenancy;

const KIND_LABEL: Record<TenantDomainKind, string> = {
  platform_subdomain: 'Subdominio de plataforma',
  custom_portal: 'Portal de tus clientes',
  custom_site: 'Tu página web',
  custom_panel: 'Tu panel de administración',
};
const STATUS_LABEL: Record<TenantDomainStatus, string> = {
  pending_dns: 'Esperando tus registros DNS', verifying: 'Verificando', active: 'Activo', failed: 'No se pudo verificar', removed: 'Quitado',
};
const STATUS_CHIP: Record<TenantDomainStatus, 'ok' | 'info' | 'warn' | 'danger' | ''> = {
  pending_dns: 'warn', verifying: 'info', active: 'ok', failed: 'danger', removed: '',
};
const SSL_LABEL: Record<TenantDomainSslStatus, string> = { pending: 'Certificado pendiente', issued: 'Certificado emitido', failed: 'Certificado falló' };

export default function MiDominiosView(_props: ViewProps) {
  const list = useLoad(() => tenancy.listMyDomains(), []);
  const notTenant = list.error && (list.error as { status?: number }).status === 404;

  return (
    <>
      <PageHead title="Mis dominios" sub="Conecta tu propio dominio para que tu panel y el portal de tus clientes se vean en tu marca. Te damos los registros DNS; en cuanto apunten, emitimos el certificado." />
      {notTenant
        ? <div className="card"><div className="card-b"><EmptyState title="Sin dominios de plataforma" text="Esta organización no es un inquilino de la plataforma, así que no gestiona dominios aquí." icon="building" /></div></div>
        : list.error
          ? <div className="card"><div className="card-b"><Note kind="warn">No se pudo cargar: {errorText(list.error)} <button className="btn sm" onClick={list.reload}>Reintentar</button></Note></div></div>
          : list.loading && !list.data
            ? <div className="card"><div className="card-b"><Skeleton rows={6} /></div></div>
            : <Loaded domains={(list.data ?? []).filter((d) => d.status !== 'removed')} reload={list.reload} />}
    </>
  );
}

function Loaded({ domains, reload }: { domains: TenantDomain[]; reload: () => void }) {
  const can = useCan();
  const canCreate = can('tenancy.tenant_domain.create');
  const [creating, setCreating] = useState(false);

  const customs = domains.filter((d) => d.kind !== 'platform_subdomain');
  const platform = domains.filter((d) => d.kind === 'platform_subdomain');

  return (
    <div style={{ display: 'grid', gap: 16, marginTop: 12 }}>
      <div style={{ display: 'flex', justifyContent: 'flex-end' }}>
        {canCreate ? <button type="button" className="btn primary" onClick={() => setCreating((v) => !v)}>{creating ? 'Cancelar' : 'Conectar un dominio'}</button> : null}
      </div>

      {creating && canCreate ? <NewDomain onCreated={() => { setCreating(false); reload(); }} /> : null}

      {platform.map((d) => <DomainCard key={d.id} domain={d} reload={reload} />)}

      {customs.length === 0
        ? <div className="card"><div className="card-b"><EmptyState title="Aún no conectaste un dominio propio" text={canCreate ? 'Usa “Conectar un dominio” para empezar; te mostraremos los registros DNS a crear.' : 'Pídele a un administrador de tu empresa que conecte un dominio.'} icon="globe" /></div></div>
        : customs.map((d) => <DomainCard key={d.id} domain={d} reload={reload} />)}
    </div>
  );
}

function NewDomain({ onCreated }: { onCreated: () => void }) {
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
      toast('Dominio agregado', 'Crea los registros DNS que te mostramos y verifícalo.');
      onCreated();
    } catch (err) {
      const status = (err as { status?: number }).status;
      const msg = status === 409 ? 'Ese dominio ya está en uso en la plataforma.'
        : status === 422 ? 'Llegaste al máximo de dominios de tu plan, o el nombre no es válido.'
          : status === 403 ? 'Tu plan no incluye dominios propios.'
            : errorText(err);
      toast('No se pudo agregar', msg, 'err');
    } finally {
      setBusy(false);
    }
  };

  return (
    <form className="card" onSubmit={(e) => void submit(e)}>
      <div className="card-h"><strong>Conectar un dominio propio</strong></div>
      <div className="card-b" style={{ display: 'grid', gap: 12 }}>
        <label className="field full">Dominio o subdominio*
          <input className="input" required maxLength={253} value={input.hostname} disabled={busy} autoCapitalize="off" autoCorrect="off" spellCheck={false}
            onChange={(e) => setInput((p) => ({ ...p, hostname: e.target.value }))} placeholder="p. ej. panel.tuempresa.com" />
          <small className="sub">Debes ser dueño del dominio y poder editar sus registros DNS.</small>
        </label>
        <label className="field full">¿Para qué lo usarás?
          <select className="input" value={input.kind} disabled={busy} onChange={(e) => setInput((p) => ({ ...p, kind: e.target.value as TenantDomainInput['kind'] }))}>
            <option value="custom_site">Tu página web (Mi sitio)</option>
            <option value="custom_portal">El portal de tus clientes</option>
            <option value="custom_panel">Tu panel de administración</option>
          </select>
        </label>
      </div>
      <div className="card-f" style={{ display: 'flex', justifyContent: 'flex-end' }}>
        <button type="submit" className="btn primary" disabled={busy || !host}>{busy ? 'Agregando…' : 'Agregar dominio'}</button>
      </div>
    </form>
  );
}

function DomainCard({ domain, reload }: { domain: TenantDomain; reload: () => void }) {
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
        d.status === 'active' ? '¡Dominio verificado!' : d.status === 'failed' ? 'No se pudo verificar' : 'Aún sin verificar',
        d.status === 'active' ? 'Tu dominio ya está activo con certificado.'
          : d.status === 'failed' ? (d.failure_reason ?? 'Revisa los registros DNS e inténtalo de nuevo.')
            : 'Todavía no vemos tus registros DNS. La propagación puede tardar; seguimos revisando solos.',
        d.status === 'active' ? 'ok' : d.status === 'failed' ? 'err' : 'warn',
      );
      reload();
    } catch (err) {
      toast('No se pudo verificar', errorText(err), 'err');
    } finally {
      setBusy(false);
    }
  };

  const remove = () => {
    dialogs.confirm({
      title: 'Quitar dominio',
      body: <p>Se dejará de servir tu marca en <strong>{domain.hostname}</strong> y, si estaba activo, su certificado dejará de renovarse. Puedes volver a conectarlo más tarde.</p>,
      okLabel: 'Quitar',
      danger: true,
      onOk: async () => {
        setBusy(true);
        try {
          await tenancy.removeMyDomain(domain.id);
          toast('Dominio quitado', `${domain.hostname} ya no se sirve.`);
          reload();
        } catch (err) {
          const status = (err as { status?: number }).status;
          toast('No se pudo quitar', status === 422 ? 'El subdominio de plataforma no se puede quitar.' : errorText(err), 'err');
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
          <small className="sub">{KIND_LABEL[domain.kind]}</small>
        </div>
        <div style={{ display: 'flex', gap: 8, alignItems: 'center', flexWrap: 'wrap' }}>
          <Chip kind={STATUS_CHIP[domain.status] ?? ''}>{STATUS_LABEL[domain.status] ?? domain.status}</Chip>
          {domain.status === 'active' ? <Chip kind={domain.ssl_status === 'issued' ? 'ok' : 'warn'}>{SSL_LABEL[domain.ssl_status]}</Chip> : null}
        </div>
      </div>

      <div className="card-b" style={{ display: 'grid', gap: 12 }}>
        {domain.status === 'failed' && domain.failure_reason
          ? <Note kind="warn">{domain.failure_reason}</Note> : null}

        {needsDns ? <DnsInstructions records={domain.dns_records} /> : null}

        {isPlatform
          ? <small className="sub">Es el subdominio que te dio NubeConecta. Siempre está activo y no se puede quitar.</small>
          : (
            <div style={{ display: 'flex', gap: 8, alignItems: 'center', justifyContent: 'space-between', flexWrap: 'wrap' }}>
              <small className="sub">{domain.last_checked_at ? `Última revisión: ${fDateTime(domain.last_checked_at)}` : 'Sin revisar todavía.'}</small>
              <div style={{ display: 'flex', gap: 8 }}>
                {domain.status !== 'active' && can('tenancy.tenant_domain.update')
                  ? <button type="button" className="btn sm" onClick={() => void verify()} disabled={busy}>{busy ? 'Verificando…' : 'Verificar ahora'}</button> : null}
                {can('tenancy.tenant_domain.delete')
                  ? <button type="button" className="btn ghost sm" onClick={remove} disabled={busy}>Quitar</button> : null}
              </div>
            </div>
          )}
      </div>
    </div>
  );
}

function DnsInstructions({ records }: { records: TenantDnsRecord[] }) {
  if (records.length === 0) return null;
  return (
    <div style={{ display: 'grid', gap: 8 }}>
      <small className="sub">Crea estos registros en el DNS de tu dominio. En cuanto propaguen, tu dominio se activará con certificado automáticamente (revisamos cada pocos minutos).</small>
      <div style={{ display: 'grid', gap: 8 }}>
        {records.map((r, i) => <DnsRow key={i} record={r} />)}
      </div>
    </div>
  );
}

function DnsRow({ record }: { record: TenantDnsRecord }) {
  const { toast } = useApp();
  const copy = async (value: string) => {
    try {
      await navigator.clipboard.writeText(value);
      toast('Copiado', 'El valor está en tu portapapeles.');
    } catch {
      toast('No se pudo copiar', 'Copia el valor manualmente.', 'warn');
    }
  };
  return (
    <div style={{ display: 'grid', gridTemplateColumns: '64px minmax(0,1fr) auto', gap: 8, alignItems: 'center', border: '1px solid var(--border)', borderRadius: 8, padding: '8px 10px' }}>
      <Chip>{record.type}</Chip>
      <div style={{ display: 'grid', gap: 2, minWidth: 0 }}>
        <span className="mono" style={{ wordBreak: 'break-all', fontSize: 13 }}>{record.name}</span>
        <span className="mono sub" style={{ wordBreak: 'break-all', fontSize: 12 }}>→ {record.value}</span>
      </div>
      <button type="button" className="btn ghost sm" onClick={() => void copy(record.value)}>Copiar</button>
    </div>
  );
}
