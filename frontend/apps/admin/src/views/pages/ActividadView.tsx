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

const PER = 40;
const ACTOR_TYPE: Record<string, string> = { user: 'Usuario', system: 'Sistema', connector: 'Conector', api: 'API' };

export default function ActividadView(_props: ViewProps) {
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
    { key: 'occurred_at', header: 'Cuándo', className: 'nw', render: (e) => fDateTime(e.occurred_at) },
    {
      key: 'actor', header: 'Quién', render: (e) => e.actor
        ? <span>{e.actor.name}{e.actor.roles.length ? <small className="sub"> · {e.actor.roles.join(', ')}</small> : null}</span>
        : <span className="sub">{ACTOR_TYPE[e.actor_type] ?? e.actor_type}</span>,
    },
    {
      key: 'action', header: 'Acción', render: (e) => <span>{auditActionLabel(e.action)}{e.privileged ? <> <Chip kind="warn">privilegiada</Chip></> : null}</span>,
    },
    { key: 'entity', header: 'Sobre', render: (e) => <span className="nw">{e.entity_type}{e.entity_id ? <small className="sub mono"> {e.entity_id.slice(0, 8)}</small> : null}</span> },
    {
      key: 'customer', header: 'Cliente', render: (e) => e.customer_id
        ? <button className="rowlink" onClick={() => openClient(e.customer_id!)}>Ver ficha</button>
        : <span className="sub">—</span>,
    },
  ];

  return <>
    <PageHead crumbs={[['Actividad del sistema']]} title="Actividad del sistema" sub="Registro de todo lo que ocurre en el sistema: quién hizo qué y cuándo. Solo para superadministradores." />
    <section className="card">
      <Toolbar count={res.loading ? 'Cargando…' : `${rows.length}${meta?.has_more ? '+' : ''} en esta página`}>
        <SearchBox label="Buscar por persona" placeholder="Nombre de quien actuó…" value={actorQ} onChange={setActorQ} />
        <SearchBox label="Filtrar por acción" placeholder="Ej. invoice, secret, login…" value={action} onChange={setAction} />
        {canViewRoles ? <Select label="Rol" value={role} onChange={setRole} options={[['', 'Todos los roles'], ...roles.map((r) => [r.code, r.name] as [string, string])]} /> : null}
        <Select label="Tipo de actor" value={actorType} onChange={setActorType} options={[['', 'Todos'], ['user', 'Usuario'], ['system', 'Sistema'], ['connector', 'Conector'], ['api', 'API']]} />
        <label className="field">Desde<input className="input" type="date" value={from} max={to || undefined} onChange={(e) => setFrom(e.target.value)} /></label>
        <label className="field">Hasta<input className="input" type="date" value={to} min={from || undefined} onChange={(e) => setTo(e.target.value)} /></label>
      </Toolbar>
      {res.error ? (
        <div className="card-b"><Note kind="warn">No se pudo cargar: {errorText(res.error)} <button className="btn sm" onClick={res.reload}>Reintentar</button></Note></div>
      ) : res.loading && !res.data ? (
        <Skeleton variant="table" rows={6} />
      ) : !rows.length ? (
        <EmptyState title="Sin actividad" text="No hay eventos que coincidan con los filtros." />
      ) : <>
        <DataTable columns={cols} rows={rows} rowKey={(e) => e.id} caption="Actividad del sistema" />
        <div className="card-b" style={{ display: 'flex', justifyContent: 'flex-end', gap: 8 }}>
          <button className="btn sm" disabled={res.loading || !meta?.prev_cursor} onClick={() => setCursor(meta?.prev_cursor ?? null)}>Anterior</button>
          <button className="btn sm" disabled={res.loading || !meta?.next_cursor} onClick={() => setCursor(meta?.next_cursor ?? null)}>Siguiente</button>
        </div>
      </>}
    </section>
  </>;
}
