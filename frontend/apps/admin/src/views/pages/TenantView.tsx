/**
 * Vista «tenant» (#tenant/<id>) — ficha de página completa de un inquilino (SaaS),
 * con la misma perspectiva que la ficha de un cliente: cabecera 360, pestañas y
 * tarjetas. Solo del operador/superadmin (el backend restringe con `operator` y
 * los permisos `tenancy.tenant.*`). La acción principal es «Entrar a ver (solo
 * lectura)» el panel del inquilino; la gestión (plan, funciones, renovación,
 * suspensión) reutiliza los mismos modales que la lista.
 */
import { Trans, useTranslation } from 'react-i18next';
import i18n from '../../i18n';
import { useState } from 'react';
import type { Tenant } from '@hub/api';
import { useApp } from '../../app/context';
import type { ViewProps } from '../../app/routes';
import { Icon } from '../../components/Icon';
import { Chip, Crumbs, EmptyState, Kv, Note, PageSkeleton, Tabs, type TabDef } from '../../components/ui';
import { errorText, fDate, isUuid, useCan, useLoad } from './clientes/shared';
import { hub } from '../../auth/client';
import { FEATURE_LABEL, FeaturesModal, PlanChangeModal, RenewalCell, RenewModal, SAAS_CHIP, SAAS_LABEL, limit } from './PlataformaView';

const NS = 'tenant-view';
i18n.addResourceBundle('es', NS, {
  tabSummary: 'Resumen',
  tabFeatures: 'Funciones',
  accounts: 'Cuentas de la plataforma',
  account: 'Cuenta',
  notFound: 'Cuenta no encontrada',
  notFoundText: 'Busca la empresa en la lista de cuentas de la plataforma.',
  loadError: 'No se pudo cargar:',
  retry: 'Reintentar',
  enterFailed: 'No se pudo entrar',
  suspendTitle: 'Suspender empresa',
  reactivateTitle: 'Reactivar empresa',
  suspendBody: 'Se suspenderá <b>{{name}}</b> y se cerrarán las sesiones de sus usuarios.',
  reactivateBody: 'Se reactivará <b>{{name}}</b>.',
  suspend: 'Suspender',
  reactivate: 'Reactivar',
  suspendedToast: 'Empresa suspendida',
  reactivatedToast: 'Empresa reactivada',
  failed: 'No se pudo',
  headerLabel: 'Cabecera de la cuenta',
  noSubscription: 'Sin suscripción',
  suspended: 'Suspendido',
  planLine: 'Plan: {{name}}',
  noPlan: 'Sin plan',
  signedUp: 'Alta {{date}}',
  renewal: 'Renovación',
  entering: 'Entrando…',
  enter: 'Entrar a ver (solo lectura)',
  plan: 'Plan',
  features: 'Funciones',
  renew: 'Renovar',
  sections: 'Secciones de la ficha',
  companyData: 'Datos de la empresa',
  identifier: 'Identificador',
  subdomain: 'Subdominio',
  country: 'País',
  status: 'Estado',
  active: 'Activa',
  suspendedF: 'Suspendida',
  signup: 'Alta',
  subscription: 'Suscripción',
  planUsage: 'Uso del plan',
  staffUsers: 'Usuarios de equipo',
  customers: 'Clientes',
  services: 'Servicios',
  noUsage: 'Sin datos de uso.',
  activeFeatures: 'Funciones activas',
  noFeatures: 'Sin funciones activas. Concédelas desde «Funciones».',
});
i18n.addResourceBundle('en', NS, {
  tabSummary: 'Summary',
  tabFeatures: 'Features',
  accounts: 'Platform accounts',
  account: 'Account',
  notFound: 'Account not found',
  notFoundText: 'Look for the company in the list of platform accounts.',
  loadError: 'Could not load:',
  retry: 'Retry',
  enterFailed: 'Could not enter',
  suspendTitle: 'Suspend company',
  reactivateTitle: 'Reactivate company',
  suspendBody: '<b>{{name}}</b> will be suspended and its users will be signed out.',
  reactivateBody: '<b>{{name}}</b> will be reactivated.',
  suspend: 'Suspend',
  reactivate: 'Reactivate',
  suspendedToast: 'Company suspended',
  reactivatedToast: 'Company reactivated',
  failed: 'Could not complete',
  headerLabel: 'Account header',
  noSubscription: 'No subscription',
  suspended: 'Suspended',
  planLine: 'Plan: {{name}}',
  noPlan: 'No plan',
  signedUp: 'Signed up {{date}}',
  renewal: 'Renewal',
  entering: 'Entering…',
  enter: 'Enter to view (read only)',
  plan: 'Plan',
  features: 'Features',
  renew: 'Renew',
  sections: 'Record sections',
  companyData: 'Company details',
  identifier: 'Identifier',
  subdomain: 'Subdomain',
  country: 'Country',
  status: 'Status',
  active: 'Active',
  suspendedF: 'Suspended',
  signup: 'Signed up',
  subscription: 'Subscription',
  planUsage: 'Plan usage',
  staffUsers: 'Team users',
  customers: 'Customers',
  services: 'Services',
  noUsage: 'No usage data.',
  activeFeatures: 'Active features',
  noFeatures: 'No active features. Grant them from “Features”.',
});

const tenancy = hub.tenancy;

type Tab = 'resumen' | 'funciones';

export default function TenantView({ param }: ViewProps) {
  const { t: tr } = useTranslation(NS);
  if (!isUuid(param)) {
    return (
      <>
        <Crumbs items={[[tr('accounts'), 'plataforma'], [tr('account')]]} />
        <section className="card"><EmptyState title={tr('notFound')} text={tr('notFoundText')} icon="building" /></section>
      </>
    );
  }
  return <TenantFicha key={param} id={param} />;
}

function TenantFicha({ id }: { id: string }) {
  const { t: tr } = useTranslation(NS);
  const tabs: TabDef<Tab>[] = [{ id: 'resumen', label: tr('tabSummary') }, { id: 'funciones', label: tr('tabFeatures') }];
  const { toast, dialogs } = useApp();
  const can = useCan();
  const canUpdate = can('tenancy.tenant.update');
  const canEnter = can('tenancy.tenant.impersonate');

  const res = useLoad(() => tenancy.getTenant(id), [id]);
  const plansRes = useLoad(() => tenancy.listPlans(), []);
  const activePlans = (plansRes.data ?? []).filter((p) => p.status === 'active');
  const t = res.data;

  const [tab, setTab] = useState<Tab>('resumen');
  const [planFor, setPlanFor] = useState(false);
  const [renewFor, setRenewFor] = useState(false);
  const [featuresFor, setFeaturesFor] = useState(false);
  const [entering, setEntering] = useState(false);

  if (res.loading) return <PageSkeleton />;
  if (res.error || !t) {
    return (
      <>
        <Crumbs items={[[tr('accounts'), 'plataforma'], [tr('account')]]} />
        <section className="card"><div className="card-b"><Note kind="warn" icon="tri" role="alert">{tr('loadError')} {errorText(res.error)}{' '}<button type="button" className="btn sm" onClick={res.reload}>{tr('retry')}</button></Note></div></section>
      </>
    );
  }

  // "Entrar a ver": recarga el panel ya en la organización del inquilino (solo lectura).
  const enter = async () => {
    setEntering(true);
    try {
      await tenancy.enterTenant(t.id);
      window.location.hash = '#inicio';
      window.location.reload();
    } catch (e) {
      toast(tr('enterFailed'), errorText(e), 'err');
      setEntering(false);
    }
  };

  const toggleStatus = () => {
    const suspend = t.status === 'active';
    dialogs.confirm({
      title: suspend ? tr('suspendTitle') : tr('reactivateTitle'),
      body: <p><Trans t={tr} i18nKey={suspend ? 'suspendBody' : 'reactivateBody'} values={{ name: t.name }} components={{ b: <strong /> }} /></p>,
      okLabel: suspend ? tr('suspend') : tr('reactivate'),
      onOk: async () => {
        try {
          await (suspend ? tenancy.suspendTenant(t.id) : tenancy.reactivateTenant(t.id));
          toast(suspend ? tr('suspendedToast') : tr('reactivatedToast'));
          res.reload();
        } catch (e) {
          toast(tr('failed'), errorText(e), 'err');
        }
      },
    });
  };

  return (
    <>
      <Crumbs items={[['Cuentas de la plataforma', 'plataforma'], [t.name]]} />
      <section className="card c360" aria-label={tr('headerLabel')} style={{ marginBottom: 14 }}>
        <div>
          <div style={{ display: 'flex', gap: 8, flexWrap: 'wrap', alignItems: 'center', marginBottom: 6 }}>
            <Chip kind={t.saas_status ? SAAS_CHIP[t.saas_status] : ''}>{t.saas_status ? SAAS_LABEL[t.saas_status] : tr('noSubscription')}</Chip>
            {t.status !== 'active' ? <Chip kind="danger">{tr('suspended')}</Chip> : null}
            <span className="mono" style={{ color: 'var(--muted)', fontSize: 12 }}>{t.slug}</span>
          </div>
          <h1 tabIndex={-1} id="ph1">{t.name}</h1>
          <div className="meta">
            <span><Icon name="tag" size="sm" /> {tr('planLine', { name: t.plan?.name ?? tr('noPlan') })}</span>
            <span><Icon name="globe" size="sm" /> {t.country || '—'}</span>
            {t.subdomain ? <span><Icon name="link" size="sm" /> {t.subdomain}</span> : null}
            <span><Icon name="cal" size="sm" /> {tr('signedUp', { date: fDate(t.created_at) })}</span>
          </div>
        </div>
        <div style={{ display: 'grid', gap: 12, justifyItems: 'end' }}>
          <div className="money">
            <div><small>{tr('renewal')}</small><b><RenewalCell t={t} /></b></div>
          </div>
          <div style={{ display: 'flex', gap: 8, flexWrap: 'wrap', justifyContent: 'flex-end' }}>
            {canEnter ? (
              <button type="button" className="btn primary" disabled={entering} onClick={() => void enter()}>
                <Icon name="external" size="sm" /> {entering ? tr('entering') : tr('enter')}
              </button>
            ) : null}
            {canUpdate ? (
              <>
                <button type="button" className="btn" onClick={() => setPlanFor(true)} disabled={activePlans.length === 0}>{tr('plan')}</button>
                <button type="button" className="btn" onClick={() => setFeaturesFor(true)}>{tr('features')}</button>
                <button type="button" className="btn" onClick={() => setRenewFor(true)}>{tr('renew')}</button>
                <button type="button" className={`btn${t.status === 'active' ? ' danger' : ''}`} onClick={toggleStatus}>{t.status === 'active' ? tr('suspend') : tr('reactivate')}</button>
              </>
            ) : null}
          </div>
        </div>
      </section>

      <Tabs tabs={tabs} value={tab} onChange={setTab} label={tr('sections')} style={{ marginBottom: 14 }} />
      <div role="tabpanel">{tab === 'resumen' ? <Resumen t={t} /> : <Funciones t={t} />}</div>

      {planFor ? <PlanChangeModal tenant={t} plans={activePlans} onClose={() => setPlanFor(false)} onSaved={() => { setPlanFor(false); res.reload(); }} /> : null}
      {renewFor ? <RenewModal tenant={t} onClose={() => setRenewFor(false)} onSaved={() => { setRenewFor(false); res.reload(); }} /> : null}
      {featuresFor ? <FeaturesModal tenant={t} onClose={() => setFeaturesFor(false)} onSaved={() => res.reload()} /> : null}
    </>
  );
}

/* ---------- Resumen ---------- */
function Resumen({ t }: { t: Tenant }) {
  const { t: tr } = useTranslation(NS);
  const metric = (label: string, used: number, lim: number | null) => {
    const over = lim !== null && used >= lim;
    return (
      <div key={label}>
        <small>{label}</small>
        <b style={over ? { color: 'var(--danger, #c0392b)' } : undefined}>
          {used}<span style={{ fontSize: 13, color: 'var(--muted)', fontWeight: 600 }}> / {limit(lim)}</span>
        </b>
      </div>
    );
  };
  return (
    <div className="grid g-3">
      <section className="card">
        <div className="card-h"><h2 className="sec">{tr('companyData')}</h2></div>
        <div className="card-b">
          <Kv items={[
            [tr('identifier'), <span className="mono">{t.slug}</span>],
            [tr('subdomain'), t.subdomain || '—'],
            [tr('country'), t.country || '—'],
            [tr('status'), t.status === 'active' ? tr('active') : tr('suspendedF')],
            [tr('signup'), fDate(t.created_at)],
          ]} />
        </div>
      </section>
      <section className="card">
        <div className="card-h"><h2 className="sec">{tr('subscription')}</h2></div>
        <div className="card-b">
          <Kv items={[
            [tr('plan'), t.plan?.name ?? tr('noPlan')],
            [tr('status'), t.saas_status ? <Chip kind={SAAS_CHIP[t.saas_status]}>{SAAS_LABEL[t.saas_status]}</Chip> : '—'],
            [tr('renewal'), <RenewalCell t={t} />],
          ]} />
        </div>
      </section>
      <section className="card">
        <div className="card-h"><h2 className="sec">{tr('planUsage')}</h2></div>
        {t.usage ? (
          <div className="statline" aria-label={tr('planUsage')}>
            {metric(tr('staffUsers'), t.usage.staff_users, t.limits.staff_users)}
            {metric(tr('customers'), t.usage.customers, t.limits.customers)}
            {metric(tr('services'), t.usage.services, t.limits.services)}
          </div>
        ) : <div className="card-b"><span className="muted sm">{tr('noUsage')}</span></div>}
      </section>
    </div>
  );
}

/* ---------- Funciones ---------- */
function Funciones({ t }: { t: Tenant }) {
  const { t: tr } = useTranslation(NS);
  const feats = t.features ?? [];
  return (
    <section className="card">
      <div className="card-h"><h2 className="sec">{tr('activeFeatures')}</h2></div>
      <div className="card-b">
        {feats.length ? (
          <div style={{ display: 'flex', flexWrap: 'wrap', gap: 6 }}>
            {feats.map((c) => <Chip key={c} kind="info">{FEATURE_LABEL[c] ?? c}</Chip>)}
          </div>
        ) : <span className="muted sm">{tr('noFeatures')}</span>}
      </div>
    </section>
  );
}
