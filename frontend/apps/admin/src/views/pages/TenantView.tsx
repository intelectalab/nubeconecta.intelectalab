/**
 * Vista «tenant» (#tenant/<id>) — ficha de página completa de un inquilino (SaaS),
 * con la misma perspectiva que la ficha de un cliente: cabecera 360, pestañas y
 * tarjetas. Solo del operador/superadmin (el backend restringe con `operator` y
 * los permisos `tenancy.tenant.*`). La acción principal es «Entrar a ver (solo
 * lectura)» el panel del inquilino; la gestión (plan, funciones, renovación,
 * suspensión) reutiliza los mismos modales que la lista.
 */
import { useState } from 'react';
import type { Tenant } from '@hub/api';
import { useApp } from '../../app/context';
import type { ViewProps } from '../../app/routes';
import { Icon } from '../../components/Icon';
import { Chip, Crumbs, EmptyState, Kv, Note, PageSkeleton, Tabs, type TabDef } from '../../components/ui';
import { errorText, fDate, isUuid, useCan, useLoad } from './clientes/shared';
import { hub } from '../../auth/client';
import { FEATURE_LABEL, FeaturesModal, PlanChangeModal, RenewalCell, RenewModal, SAAS_CHIP, SAAS_LABEL, limit } from './PlataformaView';

const tenancy = hub.tenancy;

type Tab = 'resumen' | 'funciones';
const TABS: TabDef<Tab>[] = [{ id: 'resumen', label: 'Resumen' }, { id: 'funciones', label: 'Funciones' }];

export default function TenantView({ param }: ViewProps) {
  if (!isUuid(param)) {
    return (
      <>
        <Crumbs items={[['Cuentas de la plataforma', 'plataforma'], ['Cuenta']]} />
        <section className="card"><EmptyState title="Cuenta no encontrada" text="Busca la empresa en la lista de cuentas de la plataforma." icon="building" /></section>
      </>
    );
  }
  return <TenantFicha key={param} id={param} />;
}

function TenantFicha({ id }: { id: string }) {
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
        <Crumbs items={[['Cuentas de la plataforma', 'plataforma'], ['Cuenta']]} />
        <section className="card"><div className="card-b"><Note kind="warn" icon="tri" role="alert">No se pudo cargar: {errorText(res.error)}{' '}<button type="button" className="btn sm" onClick={res.reload}>Reintentar</button></Note></div></section>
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
      toast('No se pudo entrar', errorText(e), 'err');
      setEntering(false);
    }
  };

  const toggleStatus = () => {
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

  return (
    <>
      <Crumbs items={[['Cuentas de la plataforma', 'plataforma'], [t.name]]} />
      <section className="card c360" aria-label="Cabecera de la cuenta" style={{ marginBottom: 14 }}>
        <div>
          <div style={{ display: 'flex', gap: 8, flexWrap: 'wrap', alignItems: 'center', marginBottom: 6 }}>
            <Chip kind={t.saas_status ? SAAS_CHIP[t.saas_status] : ''}>{t.saas_status ? SAAS_LABEL[t.saas_status] : 'Sin suscripción'}</Chip>
            {t.status !== 'active' ? <Chip kind="danger">Suspendido</Chip> : null}
            <span className="mono" style={{ color: 'var(--muted)', fontSize: 12 }}>{t.slug}</span>
          </div>
          <h1 tabIndex={-1} id="ph1">{t.name}</h1>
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
          <div style={{ display: 'flex', gap: 8, flexWrap: 'wrap', justifyContent: 'flex-end' }}>
            {canEnter ? (
              <button type="button" className="btn primary" disabled={entering} onClick={() => void enter()}>
                <Icon name="external" size="sm" /> {entering ? 'Entrando…' : 'Entrar a ver (solo lectura)'}
              </button>
            ) : null}
            {canUpdate ? (
              <>
                <button type="button" className="btn" onClick={() => setPlanFor(true)} disabled={activePlans.length === 0}>Plan</button>
                <button type="button" className="btn" onClick={() => setFeaturesFor(true)}>Funciones</button>
                <button type="button" className="btn" onClick={() => setRenewFor(true)}>Renovar</button>
                <button type="button" className={`btn${t.status === 'active' ? ' danger' : ''}`} onClick={toggleStatus}>{t.status === 'active' ? 'Suspender' : 'Reactivar'}</button>
              </>
            ) : null}
          </div>
        </div>
      </section>

      <Tabs tabs={TABS} value={tab} onChange={setTab} label="Secciones de la ficha" style={{ marginBottom: 14 }} />
      <div role="tabpanel">{tab === 'resumen' ? <Resumen t={t} /> : <Funciones t={t} />}</div>

      {planFor ? <PlanChangeModal tenant={t} plans={activePlans} onClose={() => setPlanFor(false)} onSaved={() => { setPlanFor(false); res.reload(); }} /> : null}
      {renewFor ? <RenewModal tenant={t} onClose={() => setRenewFor(false)} onSaved={() => { setRenewFor(false); res.reload(); }} /> : null}
      {featuresFor ? <FeaturesModal tenant={t} onClose={() => setFeaturesFor(false)} onSaved={() => res.reload()} /> : null}
    </>
  );
}

/* ---------- Resumen ---------- */
function Resumen({ t }: { t: Tenant }) {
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
        <div className="card-h"><h2 className="sec">Datos de la empresa</h2></div>
        <div className="card-b">
          <Kv items={[
            ['Identificador', <span className="mono">{t.slug}</span>],
            ['Subdominio', t.subdomain || '—'],
            ['País', t.country || '—'],
            ['Estado', t.status === 'active' ? 'Activa' : 'Suspendida'],
            ['Alta', fDate(t.created_at)],
          ]} />
        </div>
      </section>
      <section className="card">
        <div className="card-h"><h2 className="sec">Suscripción</h2></div>
        <div className="card-b">
          <Kv items={[
            ['Plan', t.plan?.name ?? 'Sin plan'],
            ['Estado', t.saas_status ? <Chip kind={SAAS_CHIP[t.saas_status]}>{SAAS_LABEL[t.saas_status]}</Chip> : '—'],
            ['Renovación', <RenewalCell t={t} />],
          ]} />
        </div>
      </section>
      <section className="card">
        <div className="card-h"><h2 className="sec">Uso del plan</h2></div>
        {t.usage ? (
          <div className="statline" aria-label="Uso del plan">
            {metric('Usuarios de equipo', t.usage.staff_users, t.limits.staff_users)}
            {metric('Clientes', t.usage.customers, t.limits.customers)}
            {metric('Servicios', t.usage.services, t.limits.services)}
          </div>
        ) : <div className="card-b"><span className="muted sm">Sin datos de uso.</span></div>}
      </section>
    </div>
  );
}

/* ---------- Funciones ---------- */
function Funciones({ t }: { t: Tenant }) {
  const feats = t.features ?? [];
  return (
    <section className="card">
      <div className="card-h"><h2 className="sec">Funciones activas</h2></div>
      <div className="card-b">
        {feats.length ? (
          <div style={{ display: 'flex', flexWrap: 'wrap', gap: 6 }}>
            {feats.map((c) => <Chip key={c} kind="info">{FEATURE_LABEL[c] ?? c}</Chip>)}
          </div>
        ) : <span className="muted sm">Sin funciones activas. Concédelas desde «Funciones».</span>}
      </div>
    </section>
  );
}
