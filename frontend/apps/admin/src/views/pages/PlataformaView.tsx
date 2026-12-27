/**
 * Vista «plataforma» (#plataforma) — Multitenancy Fase 1: gestión de inquilinos
 * (organizaciones cliente del SaaS) y de los planes de suscripción, por el
 * operador. Conectada al backend (módulo Tenancy). El backend restringe estos
 * endpoints a la organización operadora y al superadministrador; si el usuario
 * no tiene acceso, la API responde 403 y la vista lo muestra.
 */
import { useState, type CSSProperties, type FormEvent } from 'react';
import { Trans, useTranslation } from 'react-i18next';
import i18n from '../../i18n';
import { type SaasPlan, type SaasPlanInput, type SaasStatus, type SiteTemplateSegment, type Tenant, type TenantCreated } from '@hub/api';
import { useApp } from '../../app/context';
import type { ViewProps } from '../../app/routes';
import { href } from '../../app/routeMeta';
import { DataTable, type Column } from '../../components/DataTable';
import { Icon } from '../../components/Icon';
import { Modal } from '../../components/Modal';
import { Chip, EmptyState, Note, PageHead, Skeleton, Tabs, Toolbar, type TabDef } from '../../components/ui';
import { countryOptions, errorText, fDate, moneyMinor, useCan, useLoad } from './clientes/shared';
import { hub } from '../../auth/client';

const tenancy = hub.tenancy;

// Textos propios de la vista, co-ubicados en su espacio de nombres.
const NS = 'plataforma-view';
i18n.addResourceBundle('es', NS, {
  tabTenants: 'Empresas',
  tabPlans: 'Planes',
  segSmb: 'Pyme / B2B',
  segCloud: 'Cloud / VPS',
  segEntrepreneurs: 'Emprendedores',
  segEducation: 'Educación',
  segAgency: 'Agencia',
  segEnterprise: 'Empresa',
  saas_active: 'Activo',
  saas_trial: 'Prueba',
  saas_suspended: 'Suspendido',
  saas_cancelled: 'Cancelado',
  feat_wordpress_connector: 'Conector WordPress',
  feat_site_templates: 'Plantillas de sitio / Mi sitio',
  feat_ai_assistant: 'Asistente con IA',
  feat_service_map: 'Mapa de servicios',
  feat_vault: 'Bóveda de secretos',
  feat_api_access: 'Acceso a la API',
  feat_outbound_webhooks: 'Webhooks salientes',
  feat_kpi_dashboard: 'Panel de indicadores',
  feat_priority_support: 'Soporte prioritario',
  feat_custom_portal_domain: 'Dominio propio del portal',
  feat_custom_projects: 'Proyectos a medida',
  pageTitle: 'Cuentas de la plataforma',
  pageSub: 'Empresas que usan tu sistema como su propio panel (inquilinos del SaaS) y sus planes de suscripción.',
  tabsLabel: 'Secciones de la plataforma',
  suspendTitle: 'Suspender empresa',
  reactivateTitle: 'Reactivar empresa',
  suspendBody: 'Se suspenderá <b>{{name}}</b> y se cerrarán las sesiones de sus usuarios.',
  reactivateBody: 'Se reactivará <b>{{name}}</b>.',
  suspend: 'Suspender',
  reactivate: 'Reactivar',
  suspended: 'Empresa suspendida',
  reactivated: 'Empresa reactivada',
  failed: 'No se pudo',
  colCompany: 'Empresa',
  colPlan: 'Plan',
  colUsage: 'Uso (staff / clientes / servicios)',
  colSubscription: 'Suscripción',
  colRenewal: 'Renovación',
  view: 'Ver',
  plan: 'Plan',
  features: 'Funciones',
  renew: 'Renovar',
  newCompany: 'Nueva empresa',
  loadError: 'No se pudo cargar:',
  retry: 'Reintentar',
  noCompaniesTitle: 'Sin empresas',
  noCompaniesText: 'Aún no hay empresas. Crea la primera.',
  captionCompanies: 'Empresas',
  featureGranted: 'Función concedida',
  featureRevoked: 'Función retirada',
  featuresTitle: 'Funciones del plan',
  featuresNote: 'El operador tiene todas las funciones. Marca una función para concederla a este inquilino aunque su plan no la incluya; desmárcala para retirarla.',
  expired: 'vencido',
  inDays: 'en {{n}} d',
  renewed: 'Suscripción renovada',
  renewTitle: 'Renovar suscripción',
  renewNote: 'Fija una nueva fecha de vencimiento y reactiva la empresa si estaba suspendida. El cobro se gestiona aparte.',
  newExpiry: 'Nueva fecha de vencimiento*',
  cancel: 'Cancelar',
  companyCreated: 'Empresa creada',
  createFailed: 'No se pudo crear',
  formSub: 'Crea la organización, sus roles y su primer administrador',
  name: 'Nombre*',
  slug: 'Identificador (slug)*',
  slugPh: 'mi-empresa',
  subdomain: 'Subdominio',
  country: 'País',
  noPlan: '— Sin plan —',
  renewal: 'Renovación',
  firstAdmin: 'Primer administrador de la empresa',
  adminName: 'Nombre del admin*',
  adminEmail: 'Correo del admin*',
  commercialSite: 'Sitio comercial',
  hasSiteQuestion: '¿La empresa ya tiene su propia página comercial?',
  hasNot: 'No tiene',
  has: 'Sí tiene',
  siteUrl: 'Dirección de su web*',
  siteUrlPh: 'https://miempresa.com',
  pickTemplate: 'Elige una plantilla para su sitio{{optional}}. Se crea al instante y se arma con su marca.',
  pickTemplateOptional: ' (opcional, aunque ya tenga web)',
  noTemplates: 'No hay plantillas publicadas todavía. Publícalas en «Web → Plantillas de sitio».',
  noTemplate: 'Ninguna por ahora',
  decideLater: 'Decidir el sitio más tarde',
  createCompany: 'Crear empresa',
  credSub: 'Guarda estas credenciales ahora',
  credNote: 'Esta contraseña temporal se muestra <b>una sola vez</b>. Entrégasela al administrador de la empresa: al entrar deberá cambiarla y activar la verificación en dos pasos.',
  email: 'Correo',
  tempPassword: 'Contraseña temporal',
  siteQueued: 'Se registró el sitio con la plantilla elegida (en cola). El equipo lo arma con la marca de la empresa y publica su dirección.',
  gotIt: 'Entendido',
  planUpdated: 'Plan actualizado',
  changePlan: 'Cambiar plan',
  planRequired: 'Plan*',
  save: 'Guardar',
  archiveTitle: 'Archivar plan',
  archiveBody: '¿Archivar el plan <b>{{name}}</b>? Dejará de ofrecerse a empresas nuevas.',
  archive: 'Archivar',
  planArchived: 'Plan archivado',
  colPrice: 'Precio/mes',
  colLimits: 'Límites (staff / clientes / servicios / marcas)',
  colStatus: 'Estado',
  planActive: 'Activo',
  planArchivedStatus: 'Archivado',
  edit: 'Editar',
  newPlan: 'Nuevo plan',
  noPlansTitle: 'Sin planes',
  noPlansText: 'Crea el primer plan de suscripción.',
  planCreated: 'Plan creado',
  saveFailed: 'No se pudo guardar',
  editPlan: 'Editar plan',
  code: 'Código*',
  priceRequired: 'Precio/mes*',
  currency: 'Moneda*',
  maxStaff: 'Máx. usuarios staff',
  maxCustomers: 'Máx. clientes',
  maxServices: 'Máx. servicios',
  maxBrands: 'Máx. marcas',
  planFeatures: 'Funciones incluidas en el plan',
}, true, true);
i18n.addResourceBundle('en', NS, {
  tabTenants: 'Companies',
  tabPlans: 'Plans',
  segSmb: 'SMB / B2B',
  segCloud: 'Cloud / VPS',
  segEntrepreneurs: 'Entrepreneurs',
  segEducation: 'Education',
  segAgency: 'Agency',
  segEnterprise: 'Enterprise',
  saas_active: 'Active',
  saas_trial: 'Trial',
  saas_suspended: 'Suspended',
  saas_cancelled: 'Cancelled',
  feat_wordpress_connector: 'WordPress connector',
  feat_site_templates: 'Site templates / My site',
  feat_ai_assistant: 'AI assistant',
  feat_service_map: 'Service map',
  feat_vault: 'Secrets vault',
  feat_api_access: 'API access',
  feat_outbound_webhooks: 'Outbound webhooks',
  feat_kpi_dashboard: 'KPI dashboard',
  feat_priority_support: 'Priority support',
  feat_custom_portal_domain: 'Custom portal domain',
  feat_custom_projects: 'Custom projects',
  pageTitle: 'Platform accounts',
  pageSub: 'Companies that use your system as their own panel (SaaS tenants) and their subscription plans.',
  tabsLabel: 'Platform sections',
  suspendTitle: 'Suspend company',
  reactivateTitle: 'Reactivate company',
  suspendBody: '<b>{{name}}</b> will be suspended and its users will be signed out.',
  reactivateBody: '<b>{{name}}</b> will be reactivated.',
  suspend: 'Suspend',
  reactivate: 'Reactivate',
  suspended: 'Company suspended',
  reactivated: 'Company reactivated',
  failed: 'Could not complete',
  colCompany: 'Company',
  colPlan: 'Plan',
  colUsage: 'Usage (staff / customers / services)',
  colSubscription: 'Subscription',
  colRenewal: 'Renewal',
  view: 'View',
  plan: 'Plan',
  features: 'Features',
  renew: 'Renew',
  newCompany: 'New company',
  loadError: 'Could not load:',
  retry: 'Retry',
  noCompaniesTitle: 'No companies',
  noCompaniesText: 'There are no companies yet. Create the first one.',
  captionCompanies: 'Companies',
  featureGranted: 'Feature granted',
  featureRevoked: 'Feature removed',
  featuresTitle: 'Plan features',
  featuresNote: 'The operator has every feature. Check a feature to grant it to this tenant even if its plan does not include it; uncheck it to remove it.',
  expired: 'expired',
  inDays: 'in {{n}} d',
  renewed: 'Subscription renewed',
  renewTitle: 'Renew subscription',
  renewNote: 'Sets a new expiry date and reactivates the company if it was suspended. Billing is handled separately.',
  newExpiry: 'New expiry date*',
  cancel: 'Cancel',
  companyCreated: 'Company created',
  createFailed: 'Could not create',
  formSub: 'Creates the organization, its roles and its first administrator',
  name: 'Name*',
  slug: 'Identifier (slug)*',
  slugPh: 'my-company',
  subdomain: 'Subdomain',
  country: 'Country',
  noPlan: '— No plan —',
  renewal: 'Renewal',
  firstAdmin: 'First company administrator',
  adminName: 'Admin name*',
  adminEmail: 'Admin email*',
  commercialSite: 'Commercial website',
  hasSiteQuestion: 'Does the company already have its own commercial website?',
  hasNot: 'No, it does not',
  has: 'Yes, it does',
  siteUrl: 'Website address*',
  siteUrlPh: 'https://mycompany.com',
  pickTemplate: 'Choose a template for its site{{optional}}. It is created instantly and built with its brand.',
  pickTemplateOptional: ' (optional, even if it already has a website)',
  noTemplates: 'There are no published templates yet. Publish them in “Web → Site templates”.',
  noTemplate: 'None for now',
  decideLater: 'Decide on the site later',
  createCompany: 'Create company',
  credSub: 'Save these credentials now',
  credNote: 'This temporary password is shown <b>only once</b>. Give it to the company administrator: on first sign-in they must change it and turn on two-step verification.',
  email: 'Email',
  tempPassword: 'Temporary password',
  siteQueued: 'The site was registered with the chosen template (queued). The team builds it with the company brand and publishes its address.',
  gotIt: 'Got it',
  planUpdated: 'Plan updated',
  changePlan: 'Change plan',
  planRequired: 'Plan*',
  save: 'Save',
  archiveTitle: 'Archive plan',
  archiveBody: 'Archive the plan <b>{{name}}</b>? It will no longer be offered to new companies.',
  archive: 'Archive',
  planArchived: 'Plan archived',
  colPrice: 'Price/month',
  colLimits: 'Limits (staff / customers / services / brands)',
  colStatus: 'Status',
  planActive: 'Active',
  planArchivedStatus: 'Archived',
  edit: 'Edit',
  newPlan: 'New plan',
  noPlansTitle: 'No plans',
  noPlansText: 'Create the first subscription plan.',
  planCreated: 'Plan created',
  saveFailed: 'Could not save',
  editPlan: 'Edit plan',
  code: 'Code*',
  priceRequired: 'Price/month*',
  currency: 'Currency*',
  maxStaff: 'Max. staff users',
  maxCustomers: 'Max. customers',
  maxServices: 'Max. services',
  maxBrands: 'Max. brands',
  planFeatures: 'Features included in the plan',
}, true, true);

/** Mapa de etiquetas que se traducen al leerse (lo consumen también otras vistas). */
function labelMap<K extends string>(keys: readonly K[], prefix: string): Record<K, string> {
  const map = {} as Record<K, string>;
  for (const key of keys) Object.defineProperty(map, key, { enumerable: true, get: () => i18n.t(`${prefix}${key}`, { ns: NS }) });
  return map;
}

type Tab = 'inquilinos' | 'planes';
const tabs = (t: (key: string) => string): TabDef<Tab>[] => [{ id: 'inquilinos', label: t('tabTenants') }, { id: 'planes', label: t('tabPlans') }];

const SEGMENT_KEY: Record<SiteTemplateSegment, string> = {
  smb_b2b: 'segSmb',
  cloud_vps: 'segCloud',
  entrepreneurs: 'segEntrepreneurs',
  education: 'segEducation',
  agency: 'segAgency',
  enterprise: 'segEnterprise',
};

/** Estilo de una tarjeta de plantilla seleccionable. */
const tplCard = (selected: boolean): CSSProperties => ({
  display: 'block',
  textAlign: 'left',
  padding: '10px 12px',
  borderRadius: 8,
  cursor: 'pointer',
  border: `1.5px solid ${selected ? 'var(--brand, #0056b2)' : 'var(--line)'}`,
  background: selected ? 'color-mix(in srgb, var(--brand, #0056b2) 8%, transparent)' : 'var(--bg, #fff)',
});

export const SAAS_CHIP: Record<SaasStatus, 'ok' | 'info' | 'warn' | 'danger' | ''> = { active: 'ok', trial: 'info', suspended: 'danger', cancelled: '' };
export const SAAS_LABEL: Record<SaasStatus, string> = labelMap<SaasStatus>(['active', 'trial', 'suspended', 'cancelled'], 'saas_');
export const limit = (n: number | null) => (n === null ? '∞' : String(n));

export default function PlataformaView({ param }: ViewProps) {
  const { t } = useTranslation(NS);
  const initial = (tabs(t).some((x) => x.id === param) ? param : 'inquilinos') as Tab;
  const [tab, setTab] = useState<Tab>(initial);

  return (
    <>
      <PageHead title={t('pageTitle')} sub={t('pageSub')} />
      <Tabs tabs={tabs(t)} value={tab} onChange={setTab} label={t('tabsLabel')} />
      {tab === 'inquilinos' ? <TenantsTab /> : <PlansTab />}
    </>
  );
}

/* ---------------------------------- Inquilinos ---------------------------------- */

function TenantsTab() {
  const { t } = useTranslation(NS);
  const { toast, dialogs } = useApp();
  const can = useCan();
  const canCreate = can('tenancy.tenant.create');
  const canUpdate = can('tenancy.tenant.update');

  const res = useLoad(() => tenancy.listTenants({ size: 100 }), []);
  const plansRes = useLoad(() => tenancy.listPlans(), []);
  const rows = res.data?.data ?? [];
  const activePlans = (plansRes.data ?? []).filter((p) => p.status === 'active');

  const [form, setForm] = useState(false);
  const [created, setCreated] = useState<TenantCreated | null>(null);
  const [planFor, setPlanFor] = useState<Tenant | null>(null);
  const [renewFor, setRenewFor] = useState<Tenant | null>(null);
  const [featuresFor, setFeaturesFor] = useState<Tenant | null>(null);

  const toggleStatus = (tenant: Tenant) => {
    const suspend = tenant.status === 'active';
    dialogs.confirm({
      title: suspend ? t('suspendTitle') : t('reactivateTitle'),
      body: <p><Trans t={t} i18nKey={suspend ? 'suspendBody' : 'reactivateBody'} values={{ name: tenant.name }} components={{ b: <strong /> }} /></p>,
      okLabel: suspend ? t('suspend') : t('reactivate'),
      onOk: async () => {
        try {
          await (suspend ? tenancy.suspendTenant(tenant.id) : tenancy.reactivateTenant(tenant.id));
          toast(suspend ? t('suspended') : t('reactivated'));
          res.reload();
        } catch (e) {
          toast(t('failed'), errorText(e), 'err');
        }
      },
    });
  };

  const cols: Column<Tenant>[] = [
    { key: 'name', header: t('colCompany'), render: (x) => <div><a className="rowlink" href={href('tenant', x.id)}>{x.name}</a><div className="muted sm">{x.slug}</div></div>, sort: (x) => x.name },
    { key: 'plan', header: t('colPlan'), render: (x) => x.plan?.name ?? '—' },
    { key: 'usage', header: t('colUsage'), render: (x) => <UsageCell t={x} /> },
    { key: 'saas', header: t('colSubscription'), render: (x) => (x.saas_status ? <Chip kind={SAAS_CHIP[x.saas_status]}>{SAAS_LABEL[x.saas_status]}</Chip> : '—') },
    { key: 'renewal', header: t('colRenewal'), render: (x) => <RenewalCell t={x} />, sort: (x) => x.saas_renewal_date ?? '' },
    {
      key: 'actions', header: '', align: 'r', render: (x) => (
        <div style={{ display: 'flex', gap: 5, justifyContent: 'flex-end' }}>
          <a className="btn sm" href={href('tenant', x.id)}>{t('view')}</a>
          {canUpdate ? (
            <>
              <button className="btn sm" onClick={() => setPlanFor(x)} disabled={activePlans.length === 0}>{t('plan')}</button>
              <button className="btn sm" onClick={() => setFeaturesFor(x)}>{t('features')}</button>
              <button className="btn sm" onClick={() => setRenewFor(x)}>{t('renew')}</button>
              <button className={`btn sm${x.status === 'active' ? ' danger' : ''}`} onClick={() => toggleStatus(x)}>{x.status === 'active' ? t('suspend') : t('reactivate')}</button>
            </>
          ) : null}
        </div>
      ),
    },
  ];

  return (
    <div className="card" style={{ marginTop: 12 }}>
      <Toolbar>
        {canCreate ? <button className="btn primary" onClick={() => setForm(true)}><Icon name="plus" size="sm" /> {t('newCompany')}</button> : null}
      </Toolbar>
      {res.error ? <div className="card-b"><Note kind="warn">{t('loadError')} {errorText(res.error)} <button className="btn sm" onClick={res.reload}>{t('retry')}</button></Note></div>
        : res.loading ? <div className="card-b"><Skeleton rows={5} /></div>
          : rows.length === 0 ? <div className="card-b"><EmptyState title={t('noCompaniesTitle')} text={t('noCompaniesText')} icon="building" /></div>
            : <DataTable columns={cols} rows={rows} rowKey={(x) => x.id} caption={t('captionCompanies')} defaultSort={{ key: 'created', dir: -1 }} />}

      {form ? <TenantForm plans={activePlans} onClose={() => setForm(false)} onCreated={(c) => { setForm(false); setCreated(c); res.reload(); }} /> : null}
      {created ? <CredentialsModal created={created} onClose={() => setCreated(null)} /> : null}
      {planFor ? <PlanChangeModal tenant={planFor} plans={activePlans} onClose={() => setPlanFor(null)} onSaved={() => { setPlanFor(null); res.reload(); }} /> : null}
      {renewFor ? <RenewModal tenant={renewFor} onClose={() => setRenewFor(null)} onSaved={() => { setRenewFor(null); res.reload(); }} /> : null}
      {featuresFor ? <FeaturesModal tenant={featuresFor} onClose={() => setFeaturesFor(null)} onSaved={() => res.reload()} /> : null}
    </div>
  );
}

/** Nombres claros de cada función del plan (léxico orientado al cliente). */
export const FEATURE_LABEL: Record<string, string> = labelMap<string>([
  'wordpress_connector',
  'site_templates',
  'ai_assistant',
  'service_map',
  'vault',
  'api_access',
  'outbound_webhooks',
  'kpi_dashboard',
  'priority_support',
  'custom_portal_domain',
  'custom_projects',
], 'feat_');
const ALL_FEATURES = Object.keys(FEATURE_LABEL);
/** Reservadas en el contrato pero sin implementar: no se ofrecen para asignar (regla 12). */
const UNAVAILABLE_FEATURES = ['ai_assistant'];
/**
 * Funciones que el operador puede marcar: las implementadas, más las que el plan o el
 * inquilino ya tuviera (para poder verlas y retirarlas aunque hayan dejado de ofrecerse).
 */
const assignableFeatures = (current: readonly string[] = []): string[] =>
  ALL_FEATURES.filter((c) => !UNAVAILABLE_FEATURES.includes(c) || current.includes(c));

/**
 * Conceder o retirar funciones del plan a un inquilino (RN-TEN-022). Marca cada
 * función del catálogo; conceder crea un complemento, retirar lo cierra. Una
 * función incluida en el plan reaparece al retirarla (el plan la sigue dando).
 */
export function FeaturesModal({ tenant, onClose, onSaved }: { tenant: Tenant; onClose: () => void; onSaved: () => void }) {
  const { t } = useTranslation(NS);
  const { toast } = useApp();
  const [active, setActive] = useState<string[]>(tenant.features ?? []);
  const [busy, setBusy] = useState<string | null>(null);

  const toggle = async (code: string, on: boolean) => {
    setBusy(code);
    try {
      const updated = on ? await tenancy.grantTenantFeature(tenant.id, code) : await tenancy.revokeTenantFeature(tenant.id, code);
      setActive(updated.features ?? []);
      toast(on ? t('featureGranted') : t('featureRevoked'));
      onSaved();
    } catch (e) {
      toast(t('failed'), errorText(e), 'err');
    } finally {
      setBusy(null);
    }
  };

  return (
    <Modal open bare onClose={onClose} title={t('featuresTitle')} sub={tenant.name}>
      <div className="form-b" style={{ display: 'grid', gap: 6 }}>
        <Note>{t('featuresNote')}</Note>
        {assignableFeatures(active).map((code) => {
          const on = active.includes(code);
          return (
            <label key={code} style={{ display: 'flex', alignItems: 'center', gap: 8, padding: '4px 0' }}>
              <input type="checkbox" checked={on} disabled={busy === code} onChange={(e) => toggle(code, e.target.checked)} />
              <span>{FEATURE_LABEL[code]}</span>
            </label>
          );
        })}
      </div>
    </Modal>
  );
}

/** Uso vs tope del plan; marca en rojo la métrica que alcanzó o superó su límite. */
export function UsageCell({ t }: { t: Tenant }) {
  if (!t.usage) return <>—</>;
  const cell = (used: number, lim: number | null) => {
    const over = lim !== null && used >= lim;
    return <span style={over ? { color: 'var(--danger, #c0392b)', fontWeight: 600 } : undefined}>{used}/{limit(lim)}</span>;
  };
  return <span>{cell(t.usage.staff_users, t.limits.staff_users)} · {cell(t.usage.customers, t.limits.customers)} · {cell(t.usage.services, t.limits.services)}</span>;
}

/** Fecha de renovación con aviso de vencido / por vencer. */
export function RenewalCell({ t: tenant }: { t: Tenant }) {
  const { t } = useTranslation(NS);
  if (!tenant.saas_renewal_date) return <>—</>;
  const d = tenant.renewal_in_days;
  const chip = d === null ? null : d < 0 ? <Chip kind="danger">{t('expired')}</Chip> : d <= 7 ? <Chip kind="warn">{t('inDays', { n: d })}</Chip> : null;
  return <span>{fDate(tenant.saas_renewal_date)} {chip}</span>;
}

export function RenewModal({ tenant, onClose, onSaved }: { tenant: Tenant; onClose: () => void; onSaved: () => void }) {
  const { t } = useTranslation(NS);
  const { toast } = useApp();
  const [date, setDate] = useState('');
  const [busy, setBusy] = useState(false);

  async function submit(e: FormEvent) {
    e.preventDefault();
    setBusy(true);
    try {
      await tenancy.renewTenant(tenant.id, date);
      toast(t('renewed'));
      onSaved();
    } catch (err) {
      toast(t('failed'), errorText(err), 'err');
    } finally {
      setBusy(false);
    }
  }

  return (
    <Modal open bare onClose={onClose} title={t('renewTitle')} sub={tenant.name}>
      <form className="modal-b" onSubmit={(e) => void submit(e)}>
        <Note icon="info">{t('renewNote')}</Note>
        <label className="field full">{t('newExpiry')}<input required type="date" className="input" value={date} onChange={(e) => setDate(e.target.value)} /></label>
        <div className="modal-f"><button type="button" className="btn" onClick={onClose}>{t('cancel')}</button><button className="btn primary" disabled={busy || !date}>{t('renew')}</button></div>
      </form>
    </Modal>
  );
}

function TenantForm({ plans, onClose, onCreated }: { plans: SaasPlan[]; onClose: () => void; onCreated: (c: TenantCreated) => void }) {
  const { t } = useTranslation(NS);
  const { toast } = useApp();
  const [name, setName] = useState('');
  const [slug, setSlug] = useState('');
  const [subdomain, setSubdomain] = useState('');
  const [country, setCountry] = useState('PE');
  const [planId, setPlanId] = useState('');
  const [renewal, setRenewal] = useState('');
  const [adminName, setAdminName] = useState('');
  const [adminEmail, setAdminEmail] = useState('');
  const [hasSite, setHasSite] = useState(false);
  const [siteUrl, setSiteUrl] = useState('');
  const [templateId, setTemplateId] = useState('');
  const [busy, setBusy] = useState(false);

  // Plantillas de sitio publicadas (catálogo del operador) para que el inquilino elija una.
  const tplRes = useLoad(() => hub.webConnector.siteTemplates.list({ filter: { status: 'published' }, size: 50 }), []);
  const templates = tplRes.data?.data ?? [];

  const slugify = (s: string) => s.toLowerCase().normalize('NFD').replace(/[̀-ͯ]/g, '').replace(/[^a-z0-9]+/g, '-').replace(/^-+|-+$/g, '');

  async function submit(e: FormEvent) {
    e.preventDefault();
    setBusy(true);
    try {
      const created = await tenancy.createTenant({
        name, slug: slug || slugify(name), subdomain: subdomain || null, country,
        saas_plan_id: planId || null, saas_renewal_date: renewal || null,
        admin_name: adminName, admin_email: adminEmail,
        has_commercial_site: hasSite, commercial_site_url: hasSite ? (siteUrl || null) : null,
        site_template_id: templateId || null,
      });
      toast(t('companyCreated'));
      onCreated(created);
    } catch (err) {
      toast(t('createFailed'), errorText(err), 'err');
    } finally {
      setBusy(false);
    }
  }

  return (
    <Modal open wide bare onClose={onClose} title={t('newCompany')} sub={t('formSub')}>
      <form className="modal-b" onSubmit={(e) => void submit(e)}>
        <label className="field">{t('name')}<input required className="input" value={name} onChange={(e) => { setName(e.target.value); if (!slug) setSlug(''); }} /></label>
        <label className="field">{t('slug')}<input required className="input" value={slug} placeholder={slugify(name) || t('slugPh')} pattern="[a-z0-9\-]+" onChange={(e) => setSlug(e.target.value)} /></label>
        <label className="field">{t('subdomain')}<input className="input" value={subdomain} placeholder="hostinga" pattern="[a-z0-9][a-z0-9-]*" onChange={(e) => setSubdomain(e.target.value.toLowerCase())} /></label>
        <label className="field">{t('country')}<select className="input" value={country} onChange={(e) => setCountry(e.target.value)}>{countryOptions().map(([c, n]) => <option key={c} value={c}>{n}</option>)}</select></label>
        <label className="field">{t('plan')}<select className="input" value={planId} onChange={(e) => setPlanId(e.target.value)}><option value="">{t('noPlan')}</option>{plans.map((p) => <option key={p.id} value={p.id}>{p.name}</option>)}</select></label>
        <label className="field">{t('renewal')}<input className="input" type="date" value={renewal} onChange={(e) => setRenewal(e.target.value)} /></label>
        <div className="field full" style={{ borderTop: '1px solid var(--line)', paddingTop: 10, fontWeight: 600 }}>{t('firstAdmin')}</div>
        <label className="field">{t('adminName')}<input required className="input" value={adminName} onChange={(e) => setAdminName(e.target.value)} /></label>
        <label className="field">{t('adminEmail')}<input required className="input" type="email" value={adminEmail} onChange={(e) => setAdminEmail(e.target.value)} /></label>

        <div className="field full" style={{ borderTop: '1px solid var(--line)', paddingTop: 10, fontWeight: 600 }}>{t('commercialSite')}</div>
        <div className="field full">
          <span className="muted sm" style={{ display: 'block', marginBottom: 6 }}>{t('hasSiteQuestion')}</span>
          <div style={{ display: 'flex', gap: 8 }}>
            <button type="button" className={`btn${!hasSite ? ' primary' : ''}`} onClick={() => setHasSite(false)}>{t('hasNot')}</button>
            <button type="button" className={`btn${hasSite ? ' primary' : ''}`} onClick={() => setHasSite(true)}>{t('has')}</button>
          </div>
        </div>
        {hasSite ? (
          <label className="field full">{t('siteUrl')}<input required={hasSite} className="input" type="url" placeholder={t('siteUrlPh')} value={siteUrl} onChange={(e) => setSiteUrl(e.target.value)} /></label>
        ) : null}
        <div className="field full">
          <span className="muted sm" style={{ display: 'block', marginBottom: 6 }}>{t('pickTemplate', { optional: hasSite ? t('pickTemplateOptional') : '' })}</span>
          {tplRes.loading ? <Skeleton /> : templates.length === 0 ? (
            <Note>{t('noTemplates')}</Note>
          ) : (
            <div style={{ display: 'grid', gridTemplateColumns: 'repeat(auto-fill, minmax(180px, 1fr))', gap: 8 }}>
              <button type="button" onClick={() => setTemplateId('')} style={tplCard(templateId === '')}>
                <strong>{t('noTemplate')}</strong>
                <span className="muted sm">{t('decideLater')}</span>
              </button>
              {templates.map((tpl) => (
                <button key={tpl.id} type="button" onClick={() => setTemplateId(tpl.id)} style={tplCard(templateId === tpl.id)}>
                  <strong>{tpl.name}</strong>
                  <span className="muted sm">{t(SEGMENT_KEY[tpl.segment])}</span>
                  {tpl.description ? <span className="muted sm" style={{ display: 'block', marginTop: 4 }}>{tpl.description}</span> : null}
                </button>
              ))}
            </div>
          )}
        </div>

        <div className="modal-f"><button type="button" className="btn" onClick={onClose}>{t('cancel')}</button><button className="btn primary" disabled={busy}>{t('createCompany')}</button></div>
      </form>
    </Modal>
  );
}

function CredentialsModal({ created, onClose }: { created: TenantCreated; onClose: () => void }) {
  const { t } = useTranslation(NS);
  return (
    <Modal open bare onClose={onClose} title={t('companyCreated')} sub={t('credSub')}>
      <div className="modal-b">
        <Note icon="info"><Trans t={t} i18nKey="credNote" components={{ b: <strong /> }} /></Note>
        <div style={{ marginTop: 12, display: 'grid', gap: 8 }}>
          <div><span className="muted sm">{t('email')}</span><div className="mono strong">{created.admin.email}</div></div>
          <div><span className="muted sm">{t('tempPassword')}</span><div className="mono strong" style={{ fontSize: 16 }}>{created.temporary_password}</div></div>
        </div>
        {created.site_install ? (
          <Note icon="info" style={{ marginTop: 12 }}>{t('siteQueued')}</Note>
        ) : null}
      </div>
      <div className="modal-f"><button className="btn primary" onClick={onClose}>{t('gotIt')}</button></div>
    </Modal>
  );
}

export function PlanChangeModal({ tenant, plans, onClose, onSaved }: { tenant: Tenant; plans: SaasPlan[]; onClose: () => void; onSaved: () => void }) {
  const { t } = useTranslation(NS);
  const { toast } = useApp();
  const [planId, setPlanId] = useState(tenant.plan?.id ?? plans[0]?.id ?? '');
  const [busy, setBusy] = useState(false);

  async function submit(e: FormEvent) {
    e.preventDefault();
    setBusy(true);
    try {
      await tenancy.changeTenantPlan(tenant.id, planId);
      toast(t('planUpdated'));
      onSaved();
    } catch (err) {
      toast(t('failed'), errorText(err), 'err');
    } finally {
      setBusy(false);
    }
  }

  return (
    <Modal open bare onClose={onClose} title={t('changePlan')} sub={tenant.name}>
      <form className="modal-b" onSubmit={(e) => void submit(e)}>
        <label className="field full">{t('planRequired')}<select required className="input" value={planId} onChange={(e) => setPlanId(e.target.value)}>{plans.map((p) => <option key={p.id} value={p.id}>{p.name}</option>)}</select></label>
        <div className="modal-f"><button type="button" className="btn" onClick={onClose}>{t('cancel')}</button><button className="btn primary" disabled={busy || !planId}>{t('save')}</button></div>
      </form>
    </Modal>
  );
}

/* ------------------------------------ Planes ------------------------------------ */

function PlansTab() {
  const { t } = useTranslation(NS);
  const { toast, dialogs } = useApp();
  const can = useCan();
  const canManage = can('tenancy.plan.manage');

  const res = useLoad(() => tenancy.listPlans(), []);
  const rows = res.data ?? [];
  const [form, setForm] = useState<SaasPlan | 'new' | null>(null);

  const archive = (p: SaasPlan) => dialogs.confirm({
    title: t('archiveTitle'), body: <p><Trans t={t} i18nKey="archiveBody" values={{ name: p.name }} components={{ b: <strong /> }} /></p>, okLabel: t('archive'),
    onOk: async () => { try { await tenancy.archivePlan(p.id); toast(t('planArchived')); res.reload(); } catch (e) { toast(t('failed'), errorText(e), 'err'); } },
  });

  const cols: Column<SaasPlan>[] = [
    { key: 'name', header: t('colPlan'), render: (p) => <div><strong>{p.name}</strong><div className="muted sm">{p.code}</div></div>, sort: (p) => p.name },
    { key: 'price', header: t('colPrice'), align: 'r', className: 'num', render: (p) => moneyMinor(p.price_minor, p.currency), sort: (p) => p.price_minor },
    { key: 'limits', header: t('colLimits'), render: (p) => `${limit(p.max_staff_users)} / ${limit(p.max_customers)} / ${limit(p.max_services)} / ${limit(p.max_brands)}` },
    { key: 'status', header: t('colStatus'), render: (p) => <Chip kind={p.status === 'active' ? 'ok' : ''}>{p.status === 'active' ? t('planActive') : t('planArchivedStatus')}</Chip> },
    {
      key: 'actions', header: '', align: 'r', render: (p) => (canManage ? (
        <div style={{ display: 'flex', gap: 5, justifyContent: 'flex-end' }}>
          <button className="btn sm" onClick={() => setForm(p)}>{t('edit')}</button>
          {p.status === 'active' ? <button className="btn sm danger" onClick={() => archive(p)}>{t('archive')}</button> : null}
        </div>
      ) : null),
    },
  ];

  return (
    <div className="card" style={{ marginTop: 12 }}>
      <Toolbar>
        {canManage ? <button className="btn primary" onClick={() => setForm('new')}><Icon name="plus" size="sm" /> {t('newPlan')}</button> : null}
      </Toolbar>
      {res.error ? <div className="card-b"><Note kind="warn">{t('loadError')} {errorText(res.error)} <button className="btn sm" onClick={res.reload}>{t('retry')}</button></Note></div>
        : res.loading ? <div className="card-b"><Skeleton rows={4} /></div>
          : rows.length === 0 ? <div className="card-b"><EmptyState title={t('noPlansTitle')} text={t('noPlansText')} icon="tag" /></div>
            : <DataTable columns={cols} rows={rows} rowKey={(p) => p.id} caption={t('tabPlans')} />}
      {form ? <PlanForm plan={form === 'new' ? null : form} onClose={() => setForm(null)} onSaved={() => { setForm(null); res.reload(); }} /> : null}
    </div>
  );
}

function PlanForm({ plan, onClose, onSaved }: { plan: SaasPlan | null; onClose: () => void; onSaved: () => void }) {
  const { t } = useTranslation(NS);
  const { toast } = useApp();
  const [code, setCode] = useState(plan?.code ?? '');
  const [name, setName] = useState(plan?.name ?? '');
  const [price, setPrice] = useState(plan ? String(plan.price_minor / 100) : '');
  const [currency, setCurrency] = useState<'PEN' | 'USD'>(plan?.currency ?? 'PEN');
  const [staff, setStaff] = useState(plan?.max_staff_users != null ? String(plan.max_staff_users) : '');
  const [customers, setCustomers] = useState(plan?.max_customers != null ? String(plan.max_customers) : '');
  const [services, setServices] = useState(plan?.max_services != null ? String(plan.max_services) : '');
  const [brands, setBrands] = useState(plan?.max_brands != null ? String(plan.max_brands) : '');
  const [features, setFeatures] = useState<string[]>(plan?.features ?? []);
  const [busy, setBusy] = useState(false);

  const num = (s: string): number | null => (s.trim() === '' ? null : Math.max(1, Math.round(Number(s))));
  const toggleFeature = (code: string, on: boolean) => setFeatures((prev) => (on ? [...new Set([...prev, code])] : prev.filter((c) => c !== code)));

  async function submit(e: FormEvent) {
    e.preventDefault();
    setBusy(true);
    const input: SaasPlanInput = {
      code, name, price_minor: Math.max(0, Math.round(Number(price) * 100)), currency,
      max_staff_users: num(staff), max_customers: num(customers), max_services: num(services), max_brands: num(brands),
      features,
    };
    try {
      if (plan) await tenancy.updatePlan(plan.id, input); else await tenancy.createPlan(input);
      toast(plan ? t('planUpdated') : t('planCreated'));
      onSaved();
    } catch (err) {
      toast(t('saveFailed'), errorText(err), 'err');
    } finally {
      setBusy(false);
    }
  }

  return (
    <Modal open wide bare onClose={onClose} title={plan ? t('editPlan') : t('newPlan')}>
      <form className="modal-b" onSubmit={(e) => void submit(e)}>
        <label className="field">{t('code')}<input required className="input" value={code} pattern="[a-z0-9_\-]+" placeholder="pro" onChange={(e) => setCode(e.target.value)} /></label>
        <label className="field">{t('name')}<input required className="input" value={name} onChange={(e) => setName(e.target.value)} /></label>
        <label className="field">{t('priceRequired')}<input required className="input" type="number" min={0} step="0.01" value={price} onChange={(e) => setPrice(e.target.value)} /></label>
        <label className="field">{t('currency')}<select className="input" value={currency} onChange={(e) => setCurrency(e.target.value as 'PEN' | 'USD')}><option value="PEN">PEN</option><option value="USD">USD</option></select></label>
        <label className="field">{t('maxStaff')}<input className="input" type="number" min={1} value={staff} placeholder="∞" onChange={(e) => setStaff(e.target.value)} /></label>
        <label className="field">{t('maxCustomers')}<input className="input" type="number" min={1} value={customers} placeholder="∞" onChange={(e) => setCustomers(e.target.value)} /></label>
        <label className="field">{t('maxServices')}<input className="input" type="number" min={1} value={services} placeholder="∞" onChange={(e) => setServices(e.target.value)} /></label>
        <label className="field">{t('maxBrands')}<input className="input" type="number" min={1} value={brands} placeholder="∞" onChange={(e) => setBrands(e.target.value)} /></label>
        <fieldset className="field" style={{ gridColumn: '1 / -1', border: '1px solid var(--border)', borderRadius: 8, padding: 10 }}>
          <legend style={{ padding: '0 6px' }}>{t('planFeatures')}</legend>
          <div style={{ display: 'grid', gridTemplateColumns: 'repeat(auto-fill, minmax(220px, 1fr))', gap: 6 }}>
            {assignableFeatures(features).map((code) => (
              <label key={code} style={{ display: 'flex', alignItems: 'center', gap: 8 }}>
                <input type="checkbox" checked={features.includes(code)} onChange={(e) => toggleFeature(code, e.target.checked)} />
                <span>{FEATURE_LABEL[code]}</span>
              </label>
            ))}
          </div>
        </fieldset>
        <div className="modal-f"><button type="button" className="btn" onClick={onClose}>{t('cancel')}</button><button className="btn primary" disabled={busy}>{t('save')}</button></div>
      </form>
    </Modal>
  );
}
