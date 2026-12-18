/**
 * Vista «plataforma» (#plataforma) — Multitenancy Fase 1: gestión de inquilinos
 * (organizaciones cliente del SaaS) y de los planes de suscripción, por el
 * operador. Conectada al backend (módulo Tenancy). El backend restringe estos
 * endpoints a la organización operadora y al superadministrador; si el usuario
 * no tiene acceso, la API responde 403 y la vista lo muestra.
 */
import { useState, type CSSProperties, type FormEvent } from 'react';
import { type SaasPlan, type SaasPlanInput, type SaasStatus, type SiteTemplateSegment, type Tenant, type TenantCreated } from '@hub/api';
import { useApp } from '../../app/context';
import type { ViewProps } from '../../app/routes';
import { DataTable, type Column } from '../../components/DataTable';
import { Icon } from '../../components/Icon';
import { Modal } from '../../components/Modal';
import { Chip, EmptyState, Note, PageHead, Skeleton, Tabs, Toolbar, type TabDef } from '../../components/ui';
import { COUNTRY_OPTIONS, errorText, fDate, moneyMinor, useCan, useLoad } from './clientes/shared';
import { hub } from '../../auth/client';

const tenancy = hub.tenancy;

type Tab = 'inquilinos' | 'planes';
const TABS: TabDef<Tab>[] = [{ id: 'inquilinos', label: 'Empresas' }, { id: 'planes', label: 'Planes' }];

const SEGMENT_LABEL: Record<SiteTemplateSegment, string> = {
  smb_b2b: 'Pyme / B2B',
  cloud_vps: 'Cloud / VPS',
  entrepreneurs: 'Emprendedores',
  education: 'Educación',
  agency: 'Agencia',
  enterprise: 'Empresa',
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

const SAAS_CHIP: Record<SaasStatus, 'ok' | 'info' | 'warn' | 'danger' | ''> = { active: 'ok', trial: 'info', suspended: 'danger', cancelled: '' };
const SAAS_LABEL: Record<SaasStatus, string> = { active: 'Activo', trial: 'Prueba', suspended: 'Suspendido', cancelled: 'Cancelado' };
const limit = (n: number | null) => (n === null ? '∞' : String(n));

export default function PlataformaView({ param }: ViewProps) {
  const initial = (TABS.some((t) => t.id === param) ? param : 'inquilinos') as Tab;
  const [tab, setTab] = useState<Tab>(initial);

  return (
    <>
      <PageHead title="Tenants" sub="Empresas que usan tu sistema como su propio panel (inquilinos del SaaS) y sus planes de suscripción." />
      <Tabs tabs={TABS} value={tab} onChange={setTab} label="Secciones de la plataforma" />
      {tab === 'inquilinos' ? <TenantsTab /> : <PlansTab />}
    </>
  );
}

/* ---------------------------------- Inquilinos ---------------------------------- */

function TenantsTab() {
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
  const [viewFor, setViewFor] = useState<Tenant | null>(null);

  const toggleStatus = (t: Tenant) => {
    const suspend = t.status === 'active';
    dialogs.confirm({
      title: suspend ? 'Suspender empresa' : 'Reactivar empresa',
      body: <p>{suspend ? <>Se suspenderá <strong>{t.name}</strong> y se cerrarán las sesiones de sus usuarios.</> : <>Se reactivará <strong>{t.name}</strong>.</>}</p>,
      okLabel: suspend ? 'Suspender' : 'Reactivar',
      onOk: async () => {
        try {
          await (suspend ? tenancy.suspendTenant(t.id) : tenancy.reactivateTenant(t.id));
          toast(suspend ? 'Empresa suspendida' : 'Empresa reactivada');
          res.reload();
        } catch (e) {
          toast('No se pudo', errorText(e), 'err');
        }
      },
    });
  };

  const cols: Column<Tenant>[] = [
    { key: 'name', header: 'Empresa', render: (t) => <div><button type="button" className="rowlink" onClick={() => setViewFor(t)}>{t.name}</button><div className="muted sm">{t.slug}</div></div>, sort: (t) => t.name },
    { key: 'plan', header: 'Plan', render: (t) => t.plan?.name ?? '—' },
    { key: 'usage', header: 'Uso (staff / clientes / servicios)', render: (t) => <UsageCell t={t} /> },
    { key: 'saas', header: 'Suscripción', render: (t) => (t.saas_status ? <Chip kind={SAAS_CHIP[t.saas_status]}>{SAAS_LABEL[t.saas_status]}</Chip> : '—') },
    { key: 'renewal', header: 'Renovación', render: (t) => <RenewalCell t={t} />, sort: (t) => t.saas_renewal_date ?? '' },
    {
      key: 'actions', header: '', align: 'r', render: (t) => (
        <div style={{ display: 'flex', gap: 5, justifyContent: 'flex-end' }}>
          <button className="btn sm" onClick={() => setViewFor(t)}>Ver</button>
          {canUpdate ? (
            <>
              <button className="btn sm" onClick={() => setPlanFor(t)} disabled={activePlans.length === 0}>Plan</button>
              <button className="btn sm" onClick={() => setFeaturesFor(t)}>Funciones</button>
              <button className="btn sm" onClick={() => setRenewFor(t)}>Renovar</button>
              <button className={`btn sm${t.status === 'active' ? ' danger' : ''}`} onClick={() => toggleStatus(t)}>{t.status === 'active' ? 'Suspender' : 'Reactivar'}</button>
            </>
          ) : null}
        </div>
      ),
    },
  ];

  return (
    <div className="card" style={{ marginTop: 12 }}>
      <Toolbar>
        {canCreate ? <button className="btn primary" onClick={() => setForm(true)}><Icon name="plus" size="sm" /> Nueva empresa</button> : null}
      </Toolbar>
      {res.error ? <div className="card-b"><Note kind="warn">No se pudo cargar: {errorText(res.error)} <button className="btn sm" onClick={res.reload}>Reintentar</button></Note></div>
        : res.loading ? <div className="card-b"><Skeleton rows={5} /></div>
          : rows.length === 0 ? <div className="card-b"><EmptyState title="Sin empresas" text="Aún no hay empresas. Crea la primera." icon="building" /></div>
            : <DataTable columns={cols} rows={rows} rowKey={(t) => t.id} caption="Empresas" defaultSort={{ key: 'created', dir: -1 }} />}

      {form ? <TenantForm plans={activePlans} onClose={() => setForm(false)} onCreated={(c) => { setForm(false); setCreated(c); res.reload(); }} /> : null}
      {created ? <CredentialsModal created={created} onClose={() => setCreated(null)} /> : null}
      {planFor ? <PlanChangeModal tenant={planFor} plans={activePlans} onClose={() => setPlanFor(null)} onSaved={() => { setPlanFor(null); res.reload(); }} /> : null}
      {renewFor ? <RenewModal tenant={renewFor} onClose={() => setRenewFor(null)} onSaved={() => { setRenewFor(null); res.reload(); }} /> : null}
      {featuresFor ? <FeaturesModal tenant={featuresFor} onClose={() => setFeaturesFor(null)} onSaved={() => res.reload()} /> : null}
      {viewFor ? <TenantDetailModal tenant={viewFor} onClose={() => setViewFor(null)} /> : null}
    </div>
  );
}

/** Ficha de solo lectura del tenant: empresa, suscripción, uso y funciones activas. */
function TenantDetailModal({ tenant: t, onClose }: { tenant: Tenant; onClose: () => void }) {
  const can = useCan();
  const { toast } = useApp();
  const canEnter = can('tenancy.tenant.impersonate');
  const [entering, setEntering] = useState(false);
  const feats = t.features ?? [];
  // "Entrar a ver": recarga el panel ya en la organización del inquilino (solo lectura).
  const enter = async () => {
    setEntering(true);
    try {
      await tenancy.enterTenant(t.id);
      window.location.hash = '#inicio';
      window.location.reload();
    } catch (e) {
      toast('No se pudo entrar', errorText(e), 'err');
      setEntering(false);
    }
  };
  const enterBtn = canEnter ? (
    <button type="button" className="btn primary" disabled={entering} onClick={() => void enter()}>
      <Icon name="external" size="sm" /> {entering ? 'Entrando…' : 'Entrar a ver (solo lectura)'}
    </button>
  ) : null;

  // Una métrica de uso (usado / tope) como tarjeta; marca en rojo si alcanzó el límite.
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
    <Modal open wide bare onClose={onClose} title={t.name} sub="Ficha del tenant">
      <div className="modal-b" style={{ display: 'grid', gap: 14 }}>
        <section className="card c360" aria-label="Cabecera del tenant">
          <div>
            <div style={{ display: 'flex', gap: 8, flexWrap: 'wrap', alignItems: 'center', marginBottom: 6 }}>
              <Chip kind={t.saas_status ? SAAS_CHIP[t.saas_status] : ''}>{t.saas_status ? SAAS_LABEL[t.saas_status] : 'Sin suscripción'}</Chip>
              {t.status !== 'active' ? <Chip kind="danger">Suspendido</Chip> : null}
              <span className="mono" style={{ color: 'var(--muted)', fontSize: 12 }}>{t.slug}</span>
            </div>
            <h1 tabIndex={-1}>{t.name}</h1>
            <div className="meta">
              <span><Icon name="tag" size="sm" /> Plan: {t.plan?.name ?? 'Sin plan'}</span>
              <span><Icon name="globe" size="sm" /> {t.country || '—'}</span>
              {t.subdomain ? <span><Icon name="link" size="sm" /> {t.subdomain}</span> : null}
              <span><Icon name="cal" size="sm" /> Alta {fDate(t.created_at)}</span>
            </div>
          </div>
          <div style={{ display: 'grid', gap: 12, justifyItems: 'end' }}>
            <div className="money">
              <div><small>Renovación</small><b><RenewalCell t={t} /></b></div>
            </div>
            {enterBtn}
          </div>
        </section>

        {t.usage ? (
          <div className="statline card" aria-label="Uso del plan">
            {metric('Usuarios de equipo', t.usage.staff_users, t.limits.staff_users)}
            {metric('Clientes', t.usage.customers, t.limits.customers)}
            {metric('Servicios', t.usage.services, t.limits.services)}
          </div>
        ) : null}

        <section className="card">
          <div className="card-h"><h2 className="sec">Funciones activas</h2></div>
          <div className="card-b">
            {feats.length ? (
              <div style={{ display: 'flex', flexWrap: 'wrap', gap: 6 }}>
                {feats.map((c) => <Chip key={c} kind="info">{FEATURE_LABEL[c] ?? c}</Chip>)}
              </div>
            ) : <span className="muted sm">Sin funciones activas.</span>}
          </div>
        </section>
      </div>
      <div className="modal-f">
        {enterBtn}
        <button type="button" className="btn" onClick={onClose}>Cerrar</button>
      </div>
    </Modal>
  );
}

/** Nombres claros de cada función del plan (léxico orientado al cliente). */
const FEATURE_LABEL: Record<string, string> = {
  wordpress_connector: 'Conector WordPress',
  site_templates: 'Plantillas de sitio / Mi sitio',
  ai_assistant: 'Asistente con IA',
  service_map: 'Mapa de servicios',
  vault: 'Bóveda de secretos',
  api_access: 'Acceso a la API',
  outbound_webhooks: 'Webhooks salientes',
  kpi_dashboard: 'Panel de indicadores',
  priority_support: 'Soporte prioritario',
  custom_portal_domain: 'Dominio propio del portal',
  custom_projects: 'Proyectos a medida',
};
const ALL_FEATURES = Object.keys(FEATURE_LABEL);

/**
 * Conceder o retirar funciones del plan a un inquilino (RN-TEN-022). Marca cada
 * función del catálogo; conceder crea un complemento, retirar lo cierra. Una
 * función incluida en el plan reaparece al retirarla (el plan la sigue dando).
 */
function FeaturesModal({ tenant, onClose, onSaved }: { tenant: Tenant; onClose: () => void; onSaved: () => void }) {
  const { toast } = useApp();
  const [active, setActive] = useState<string[]>(tenant.features ?? []);
  const [busy, setBusy] = useState<string | null>(null);

  const toggle = async (code: string, on: boolean) => {
    setBusy(code);
    try {
      const updated = on ? await tenancy.grantTenantFeature(tenant.id, code) : await tenancy.revokeTenantFeature(tenant.id, code);
      setActive(updated.features ?? []);
      toast(on ? 'Función concedida' : 'Función retirada');
      onSaved();
    } catch (e) {
      toast('No se pudo', errorText(e), 'err');
    } finally {
      setBusy(null);
    }
  };

  return (
    <Modal open bare onClose={onClose} title="Funciones del plan" sub={tenant.name}>
      <div className="form-b" style={{ display: 'grid', gap: 6 }}>
        <Note>El operador tiene todas las funciones. Marca una función para concederla a este inquilino aunque su plan no la incluya; desmárcala para retirarla.</Note>
        {ALL_FEATURES.map((code) => {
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
function UsageCell({ t }: { t: Tenant }) {
  if (!t.usage) return <>—</>;
  const cell = (used: number, lim: number | null) => {
    const over = lim !== null && used >= lim;
    return <span style={over ? { color: 'var(--danger, #c0392b)', fontWeight: 600 } : undefined}>{used}/{limit(lim)}</span>;
  };
  return <span>{cell(t.usage.staff_users, t.limits.staff_users)} · {cell(t.usage.customers, t.limits.customers)} · {cell(t.usage.services, t.limits.services)}</span>;
}

/** Fecha de renovación con aviso de vencido / por vencer. */
function RenewalCell({ t }: { t: Tenant }) {
  if (!t.saas_renewal_date) return <>—</>;
  const d = t.renewal_in_days;
  const chip = d === null ? null : d < 0 ? <Chip kind="danger">vencido</Chip> : d <= 7 ? <Chip kind="warn">en {d} d</Chip> : null;
  return <span>{fDate(t.saas_renewal_date)} {chip}</span>;
}

function RenewModal({ tenant, onClose, onSaved }: { tenant: Tenant; onClose: () => void; onSaved: () => void }) {
  const { toast } = useApp();
  const [date, setDate] = useState('');
  const [busy, setBusy] = useState(false);

  async function submit(e: FormEvent) {
    e.preventDefault();
    setBusy(true);
    try {
      await tenancy.renewTenant(tenant.id, date);
      toast('Suscripción renovada');
      onSaved();
    } catch (err) {
      toast('No se pudo', errorText(err), 'err');
    } finally {
      setBusy(false);
    }
  }

  return (
    <Modal open bare onClose={onClose} title="Renovar suscripción" sub={tenant.name}>
      <form className="modal-b" onSubmit={(e) => void submit(e)}>
        <Note icon="info">Fija una nueva fecha de vencimiento y reactiva la empresa si estaba suspendida. El cobro se gestiona aparte.</Note>
        <label className="field full">Nueva fecha de vencimiento*<input required type="date" className="input" value={date} onChange={(e) => setDate(e.target.value)} /></label>
        <div className="modal-f"><button type="button" className="btn" onClick={onClose}>Cancelar</button><button className="btn primary" disabled={busy || !date}>Renovar</button></div>
      </form>
    </Modal>
  );
}

function TenantForm({ plans, onClose, onCreated }: { plans: SaasPlan[]; onClose: () => void; onCreated: (c: TenantCreated) => void }) {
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
      toast('Empresa creada');
      onCreated(created);
    } catch (err) {
      toast('No se pudo crear', errorText(err), 'err');
    } finally {
      setBusy(false);
    }
  }

  return (
    <Modal open wide bare onClose={onClose} title="Nueva empresa" sub="Crea la organización, sus roles y su primer administrador">
      <form className="modal-b" onSubmit={(e) => void submit(e)}>
        <label className="field">Nombre*<input required className="input" value={name} onChange={(e) => { setName(e.target.value); if (!slug) setSlug(''); }} /></label>
        <label className="field">Identificador (slug)*<input required className="input" value={slug} placeholder={slugify(name) || 'mi-empresa'} pattern="[a-z0-9\-]+" onChange={(e) => setSlug(e.target.value)} /></label>
        <label className="field">Subdominio<input className="input" value={subdomain} placeholder="hostinga" pattern="[a-z0-9][a-z0-9-]*" onChange={(e) => setSubdomain(e.target.value.toLowerCase())} /></label>
        <label className="field">País<select className="input" value={country} onChange={(e) => setCountry(e.target.value)}>{COUNTRY_OPTIONS.map(([c, n]) => <option key={c} value={c}>{n}</option>)}</select></label>
        <label className="field">Plan<select className="input" value={planId} onChange={(e) => setPlanId(e.target.value)}><option value="">— Sin plan —</option>{plans.map((p) => <option key={p.id} value={p.id}>{p.name}</option>)}</select></label>
        <label className="field">Renovación<input className="input" type="date" value={renewal} onChange={(e) => setRenewal(e.target.value)} /></label>
        <div className="field full" style={{ borderTop: '1px solid var(--line)', paddingTop: 10, fontWeight: 600 }}>Primer administrador de la empresa</div>
        <label className="field">Nombre del admin*<input required className="input" value={adminName} onChange={(e) => setAdminName(e.target.value)} /></label>
        <label className="field">Correo del admin*<input required className="input" type="email" value={adminEmail} onChange={(e) => setAdminEmail(e.target.value)} /></label>

        <div className="field full" style={{ borderTop: '1px solid var(--line)', paddingTop: 10, fontWeight: 600 }}>Sitio comercial</div>
        <div className="field full">
          <span className="muted sm" style={{ display: 'block', marginBottom: 6 }}>¿La empresa ya tiene su propia página comercial?</span>
          <div style={{ display: 'flex', gap: 8 }}>
            <button type="button" className={`btn${!hasSite ? ' primary' : ''}`} onClick={() => setHasSite(false)}>No tiene</button>
            <button type="button" className={`btn${hasSite ? ' primary' : ''}`} onClick={() => setHasSite(true)}>Sí tiene</button>
          </div>
        </div>
        {hasSite ? (
          <label className="field full">Dirección de su web*<input required={hasSite} className="input" type="url" placeholder="https://miempresa.com" value={siteUrl} onChange={(e) => setSiteUrl(e.target.value)} /></label>
        ) : null}
        <div className="field full">
          <span className="muted sm" style={{ display: 'block', marginBottom: 6 }}>Elige una plantilla para su sitio{hasSite ? ' (opcional, aunque ya tenga web)' : ''}. Se crea al instante y se arma con su marca.</span>
          {tplRes.loading ? <Skeleton /> : templates.length === 0 ? (
            <Note>No hay plantillas publicadas todavía. Publícalas en «Web → Plantillas de sitio».</Note>
          ) : (
            <div style={{ display: 'grid', gridTemplateColumns: 'repeat(auto-fill, minmax(180px, 1fr))', gap: 8 }}>
              <button type="button" onClick={() => setTemplateId('')} style={tplCard(templateId === '')}>
                <strong>Ninguna por ahora</strong>
                <span className="muted sm">Decidir el sitio más tarde</span>
              </button>
              {templates.map((t) => (
                <button key={t.id} type="button" onClick={() => setTemplateId(t.id)} style={tplCard(templateId === t.id)}>
                  <strong>{t.name}</strong>
                  <span className="muted sm">{SEGMENT_LABEL[t.segment]}</span>
                  {t.description ? <span className="muted sm" style={{ display: 'block', marginTop: 4 }}>{t.description}</span> : null}
                </button>
              ))}
            </div>
          )}
        </div>

        <div className="modal-f"><button type="button" className="btn" onClick={onClose}>Cancelar</button><button className="btn primary" disabled={busy}>Crear empresa</button></div>
      </form>
    </Modal>
  );
}

function CredentialsModal({ created, onClose }: { created: TenantCreated; onClose: () => void }) {
  return (
    <Modal open bare onClose={onClose} title="Empresa creada" sub="Guarda estas credenciales ahora">
      <div className="modal-b">
        <Note icon="info">Esta contraseña temporal se muestra <strong>una sola vez</strong>. Entrégasela al administrador de la empresa: al entrar deberá cambiarla y activar la verificación en dos pasos.</Note>
        <div style={{ marginTop: 12, display: 'grid', gap: 8 }}>
          <div><span className="muted sm">Correo</span><div className="mono strong">{created.admin.email}</div></div>
          <div><span className="muted sm">Contraseña temporal</span><div className="mono strong" style={{ fontSize: 16 }}>{created.temporary_password}</div></div>
        </div>
        {created.site_install ? (
          <Note icon="info" style={{ marginTop: 12 }}>Se registró el sitio con la plantilla elegida (en cola). El equipo lo arma con la marca de la empresa y publica su dirección.</Note>
        ) : null}
      </div>
      <div className="modal-f"><button className="btn primary" onClick={onClose}>Entendido</button></div>
    </Modal>
  );
}

function PlanChangeModal({ tenant, plans, onClose, onSaved }: { tenant: Tenant; plans: SaasPlan[]; onClose: () => void; onSaved: () => void }) {
  const { toast } = useApp();
  const [planId, setPlanId] = useState(tenant.plan?.id ?? plans[0]?.id ?? '');
  const [busy, setBusy] = useState(false);

  async function submit(e: FormEvent) {
    e.preventDefault();
    setBusy(true);
    try {
      await tenancy.changeTenantPlan(tenant.id, planId);
      toast('Plan actualizado');
      onSaved();
    } catch (err) {
      toast('No se pudo', errorText(err), 'err');
    } finally {
      setBusy(false);
    }
  }

  return (
    <Modal open bare onClose={onClose} title="Cambiar plan" sub={tenant.name}>
      <form className="modal-b" onSubmit={(e) => void submit(e)}>
        <label className="field full">Plan*<select required className="input" value={planId} onChange={(e) => setPlanId(e.target.value)}>{plans.map((p) => <option key={p.id} value={p.id}>{p.name}</option>)}</select></label>
        <div className="modal-f"><button type="button" className="btn" onClick={onClose}>Cancelar</button><button className="btn primary" disabled={busy || !planId}>Guardar</button></div>
      </form>
    </Modal>
  );
}

/* ------------------------------------ Planes ------------------------------------ */

function PlansTab() {
  const { toast, dialogs } = useApp();
  const can = useCan();
  const canManage = can('tenancy.plan.manage');

  const res = useLoad(() => tenancy.listPlans(), []);
  const rows = res.data ?? [];
  const [form, setForm] = useState<SaasPlan | 'new' | null>(null);

  const archive = (p: SaasPlan) => dialogs.confirm({
    title: 'Archivar plan', body: <p>¿Archivar el plan <strong>{p.name}</strong>? Dejará de ofrecerse a empresas nuevas.</p>, okLabel: 'Archivar',
    onOk: async () => { try { await tenancy.archivePlan(p.id); toast('Plan archivado'); res.reload(); } catch (e) { toast('No se pudo', errorText(e), 'err'); } },
  });

  const cols: Column<SaasPlan>[] = [
    { key: 'name', header: 'Plan', render: (p) => <div><strong>{p.name}</strong><div className="muted sm">{p.code}</div></div>, sort: (p) => p.name },
    { key: 'price', header: 'Precio/mes', align: 'r', className: 'num', render: (p) => moneyMinor(p.price_minor, p.currency), sort: (p) => p.price_minor },
    { key: 'limits', header: 'Límites (staff / clientes / servicios / marcas)', render: (p) => `${limit(p.max_staff_users)} / ${limit(p.max_customers)} / ${limit(p.max_services)} / ${limit(p.max_brands)}` },
    { key: 'status', header: 'Estado', render: (p) => <Chip kind={p.status === 'active' ? 'ok' : ''}>{p.status === 'active' ? 'Activo' : 'Archivado'}</Chip> },
    {
      key: 'actions', header: '', align: 'r', render: (p) => (canManage ? (
        <div style={{ display: 'flex', gap: 5, justifyContent: 'flex-end' }}>
          <button className="btn sm" onClick={() => setForm(p)}>Editar</button>
          {p.status === 'active' ? <button className="btn sm danger" onClick={() => archive(p)}>Archivar</button> : null}
        </div>
      ) : null),
    },
  ];

  return (
    <div className="card" style={{ marginTop: 12 }}>
      <Toolbar>
        {canManage ? <button className="btn primary" onClick={() => setForm('new')}><Icon name="plus" size="sm" /> Nuevo plan</button> : null}
      </Toolbar>
      {res.error ? <div className="card-b"><Note kind="warn">No se pudo cargar: {errorText(res.error)} <button className="btn sm" onClick={res.reload}>Reintentar</button></Note></div>
        : res.loading ? <div className="card-b"><Skeleton rows={4} /></div>
          : rows.length === 0 ? <div className="card-b"><EmptyState title="Sin planes" text="Crea el primer plan de suscripción." icon="tag" /></div>
            : <DataTable columns={cols} rows={rows} rowKey={(p) => p.id} caption="Planes" />}
      {form ? <PlanForm plan={form === 'new' ? null : form} onClose={() => setForm(null)} onSaved={() => { setForm(null); res.reload(); }} /> : null}
    </div>
  );
}

function PlanForm({ plan, onClose, onSaved }: { plan: SaasPlan | null; onClose: () => void; onSaved: () => void }) {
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
      toast(plan ? 'Plan actualizado' : 'Plan creado');
      onSaved();
    } catch (err) {
      toast('No se pudo guardar', errorText(err), 'err');
    } finally {
      setBusy(false);
    }
  }

  return (
    <Modal open wide bare onClose={onClose} title={plan ? 'Editar plan' : 'Nuevo plan'}>
      <form className="modal-b" onSubmit={(e) => void submit(e)}>
        <label className="field">Código*<input required className="input" value={code} pattern="[a-z0-9_\-]+" placeholder="pro" onChange={(e) => setCode(e.target.value)} /></label>
        <label className="field">Nombre*<input required className="input" value={name} onChange={(e) => setName(e.target.value)} /></label>
        <label className="field">Precio/mes*<input required className="input" type="number" min={0} step="0.01" value={price} onChange={(e) => setPrice(e.target.value)} /></label>
        <label className="field">Moneda*<select className="input" value={currency} onChange={(e) => setCurrency(e.target.value as 'PEN' | 'USD')}><option value="PEN">PEN</option><option value="USD">USD</option></select></label>
        <label className="field">Máx. usuarios staff<input className="input" type="number" min={1} value={staff} placeholder="∞" onChange={(e) => setStaff(e.target.value)} /></label>
        <label className="field">Máx. clientes<input className="input" type="number" min={1} value={customers} placeholder="∞" onChange={(e) => setCustomers(e.target.value)} /></label>
        <label className="field">Máx. servicios<input className="input" type="number" min={1} value={services} placeholder="∞" onChange={(e) => setServices(e.target.value)} /></label>
        <label className="field">Máx. marcas<input className="input" type="number" min={1} value={brands} placeholder="∞" onChange={(e) => setBrands(e.target.value)} /></label>
        <fieldset className="field" style={{ gridColumn: '1 / -1', border: '1px solid var(--border)', borderRadius: 8, padding: 10 }}>
          <legend style={{ padding: '0 6px' }}>Funciones incluidas en el plan</legend>
          <div style={{ display: 'grid', gridTemplateColumns: 'repeat(auto-fill, minmax(220px, 1fr))', gap: 6 }}>
            {ALL_FEATURES.map((code) => (
              <label key={code} style={{ display: 'flex', alignItems: 'center', gap: 8 }}>
                <input type="checkbox" checked={features.includes(code)} onChange={(e) => toggleFeature(code, e.target.checked)} />
                <span>{FEATURE_LABEL[code]}</span>
              </label>
            ))}
          </div>
        </fieldset>
        <div className="modal-f"><button type="button" className="btn" onClick={onClose}>Cancelar</button><button className="btn primary" disabled={busy}>Guardar</button></div>
      </form>
    </Modal>
  );
}
