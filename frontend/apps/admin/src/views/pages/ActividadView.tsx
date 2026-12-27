/**
 * Vista «actividad» (#actividad) — Actividad del sistema: auditoría global de la
 * organización (quién hizo qué y cuándo), para gobernanza del superadmin.
 * Permiso: identity.audit_event.view. Las acciones del superadmin (privilegiadas)
 * solo las ve otro superadmin (lo hace cumplir el backend).
 */
import { useEffect, useMemo, useState } from 'react';
import { type Role, type SystemAuditEvent } from '@hub/api';
import type { ViewProps } from '../../app/routes';
import { useApp } from '../../app/context';
import { DataTable, type Column } from '../../components/DataTable';
import { Chip, EmptyState, Note, PageHead, SearchBox, Select, Skeleton, Toolbar } from '../../components/ui';
import { auditActionLabel, errorText, fDateTime, useCan, useLoad } from './clientes/shared';
import { identityApi } from './identidad/shared';
import { useTranslation } from 'react-i18next';
import i18n from '../../i18n';

const NS = 'actividad-view';
i18n.addResourceBundle('es', NS, {
  actor_user: 'Usuario',
  actor_system: 'Sistema',
  actor_connector: 'Conector',
  actor_api: 'API',
  colWhen: 'Cuándo',
  colWho: 'Quién',
  colAction: 'Acción',
  privileged: 'privilegiada',
  colEntity: 'Sobre',
  colCustomer: 'Cliente',
  viewRecord: 'Ver ficha',
  sub: 'Registro de todo lo que ocurre en el sistema: quién hizo qué y cuándo. Solo para superadministradores.',
  loading: 'Cargando…',
  onPage: '{{total}} en esta página',
  searchPerson: 'Buscar por persona',
  searchPersonPh: 'Nombre de quien actuó…',
  filterAction: 'Filtrar por acción',
  filterActionPh: 'Ej. invoice, secret, login…',
  role: 'Rol',
  allRoles: 'Todos los roles',
  actorType: 'Tipo de actor',
  all: 'Todos',
  from: 'Desde',
  to: 'Hasta',
  loadFailed: 'No se pudo cargar: {{error}}',
  retry: 'Reintentar',
  emptyTitle: 'Sin actividad',
  emptyText: 'No hay eventos que coincidan con los filtros.',
  prev: 'Anterior',
  next: 'Siguiente',
}, true, true);
i18n.addResourceBundle('en', NS, {
  actor_user: 'User',
  actor_system: 'System',
  actor_connector: 'Connector',
  actor_api: 'API',
  colWhen: 'When',
  colWho: 'Who',
  colAction: 'Action',
  privileged: 'privileged',
  colEntity: 'On',
  colCustomer: 'Customer',
  viewRecord: 'View record',
  sub: 'Log of everything that happens in the system: who did what and when. Superadministrators only.',
  loading: 'Loading…',
  onPage: '{{total}} on this page',
  searchPerson: 'Search by person',
  searchPersonPh: 'Name of who acted…',
  filterAction: 'Filter by action',
  filterActionPh: 'E.g. invoice, secret, login…',
  role: 'Role',
  allRoles: 'All roles',
  actorType: 'Actor type',
  all: 'All',
  from: 'From',
  to: 'To',
  loadFailed: 'Could not load: {{error}}',
  retry: 'Retry',
  emptyTitle: 'No activity',
  emptyText: 'No events match the filters.',
  prev: 'Previous',
  next: 'Next',
}, true, true);

const PER = 40;

export default function ActividadView(_props: ViewProps) {
  const { t } = useTranslation(NS);
  const { t: tc } = useTranslation();
  const { openClient } = useApp();
  const can = useCan();
  // El filtro por rol requiere poder ver roles (identity.role.view). Un admin con
  // audit_event.view pero sin role.view no debe disparar un 403 ni ver un filtro vacío.
  const canViewRoles = can('identity.role.view');
  const [actorQ, setActorQ] = useState('');
  const [action, setAction] = useState('');
  const [role, setRole] = useState('');
  const [actorType, setActorType] = useState('');
  const [from, setFrom] = useState('');
  const [to, setTo] = useState('');
  const [cursor, setCursor] = useState<string | null>(null);

  // Al cambiar cualquier filtro, vuelve a la primera página.
  useEffect(() => { setCursor(null); }, [actorQ, action, role, actorType, from, to]);

  const rolesRes = useLoad(() => (canViewRoles ? identityApi.roles.list() : Promise.resolve({ data: [] as Role[] })), [canViewRoles]);
  const roles = (rolesRes.data?.data ?? []) as Role[];

  const params = useMemo(() => ({
    actor_q: actorQ || undefined, action: action || undefined, role: role || undefined,
    actor_type: (actorType || undefined) as SystemAuditEvent['actor_type'] | undefined,
    from: from || undefined, to: to || undefined, cursor, size: PER,
  }), [actorQ, action, role, actorType, from, to, cursor]);
  const res = useLoad(() => identityApi.auditEvents.list(params), [params]);
  const rows = res.data?.data ?? [];
  const meta = res.data?.meta;

  const cols: Column<SystemAuditEvent>[] = [
    { key: 'occurred_at', header: t('colWhen'), className: 'nw', render: (e) => fDateTime(e.occurred_at) },
    {
      key: 'actor', header: t('colWho'), render: (e) => e.actor
        ? <span>{e.actor.name}{e.actor.roles.length ? <small className="sub"> · {e.actor.roles.join(', ')}</small> : null}</span>
        : <span className="sub">{t(`actor_${e.actor_type}`, { defaultValue: e.actor_type })}</span>,
    },
    {
      key: 'action', header: t('colAction'), render: (e) => <span>{auditActionLabel(e.action)}{e.privileged ? <> <Chip kind="warn">{t('privileged')}</Chip></> : null}</span>,
    },
    { key: 'entity', header: t('colEntity'), render: (e) => <span className="nw">{e.entity_type}{e.entity_id ? <small className="sub mono"> {e.entity_id.slice(0, 8)}</small> : null}</span> },
    {
      key: 'customer', header: t('colCustomer'), render: (e) => e.customer_id
        ? <button className="rowlink" onClick={() => openClient(e.customer_id!)}>{t('viewRecord')}</button>
        : <span className="sub">—</span>,
    },
  ];

  return <>
    <PageHead crumbs={[[tc('nav.routes.actividad')]]} title={tc('nav.routes.actividad')} sub={t('sub')} />
    <section className="card">
      <Toolbar count={res.loading ? t('loading') : t('onPage', { total: `${rows.length}${meta?.has_more ? '+' : ''}` })}>
        <SearchBox label={t('searchPerson')} placeholder={t('searchPersonPh')} value={actorQ} onChange={setActorQ} />
        <SearchBox label={t('filterAction')} placeholder={t('filterActionPh')} value={action} onChange={setAction} />
        {canViewRoles ? <Select label={t('role')} value={role} onChange={setRole} options={[['', t('allRoles')], ...roles.map((r) => [r.code, r.name] as [string, string])]} /> : null}
        <Select label={t('actorType')} value={actorType} onChange={setActorType} options={[['', t('all')], ['user', t('actor_user')], ['system', t('actor_system')], ['connector', t('actor_connector')], ['api', t('actor_api')]]} />
        <label className="field">{t('from')}<input className="input" type="date" value={from} max={to || undefined} onChange={(e) => setFrom(e.target.value)} /></label>
        <label className="field">{t('to')}<input className="input" type="date" value={to} min={from || undefined} onChange={(e) => setTo(e.target.value)} /></label>
      </Toolbar>
      {res.error ? (
        <div className="card-b"><Note kind="warn">{t('loadFailed', { error: errorText(res.error) })} <button className="btn sm" onClick={res.reload}>{t('retry')}</button></Note></div>
      ) : res.loading && !res.data ? (
        <Skeleton variant="table" rows={6} />
      ) : !rows.length ? (
        <EmptyState title={t('emptyTitle')} text={t('emptyText')} />
      ) : <>
        <DataTable columns={cols} rows={rows} rowKey={(e) => e.id} caption={tc('nav.routes.actividad')} />
        <div className="card-b" style={{ display: 'flex', justifyContent: 'flex-end', gap: 8 }}>
          <button className="btn sm" disabled={res.loading || !meta?.prev_cursor} onClick={() => setCursor(meta?.prev_cursor ?? null)}>{t('prev')}</button>
          <button className="btn sm" disabled={res.loading || !meta?.next_cursor} onClick={() => setCursor(meta?.next_cursor ?? null)}>{t('next')}</button>
        </div>
      </>}
    </section>
  </>;
}
