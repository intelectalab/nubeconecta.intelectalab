import { toQuery, type HttpClient } from './http';

export type IdentityAudience = 'staff' | 'customer';
export type UserStatus = 'active' | 'disabled' | 'locked';

export interface AdminUserRole {
  id: string;
  code: string;
  name: string;
  expires_at: string | null;
}

/** Campos de UserResource. */
export interface AdminUser {
  id: string;
  type: IdentityAudience;
  name: string;
  email: string;
  status: UserStatus | string;
  locale: 'es' | 'en' | null;
  timezone: string | null;
  mfa_enabled: boolean;
  mfa_method: string | null;
  must_change_password: boolean;
  locked_until: string | null;
  last_login_at: string | null;
  disabled_at: string | null;
  /** Departamentos de soporte del usuario (solo relevante para staff). */
  helpdesk_departments: string[];
  roles: AdminUserRole[];
  version: number;
  created_at: string;
  updated_at: string;
}

/** store requiere password; los demás campos opcionales coinciden con el controlador. */
export interface AdminUserInput {
  name: string;
  email: string;
  type: IdentityAudience;
  password: string;
  locale?: 'es' | 'en';
  timezone?: string;
  role_ids?: string[];
  helpdesk_departments?: string[];
}

export interface Role {
  id: string;
  code: string;
  name: string;
  description: string | null;
  audience: IdentityAudience;
  is_system: boolean;
  copied_from_role_id: string | null;
  /** Presente al cargar una ficha; el listado no eager-loads esta relación. */
  permissions?: string[];
  version: number;
  created_at: string;
  updated_at: string;
}

export interface RoleInput {
  code: string;
  name: string;
  description?: string | null;
  audience: IdentityAudience;
  permissions?: string[];
}

export interface RoleCopyInput {
  code: string;
  name: string;
  description?: string | null;
}

export interface Permission {
  id: string;
  code: string;
  module: string;
  entity: string;
  action: string;
  description: string | null;
  is_sensitive: boolean;
}

export interface PermissionMatrix {
  modules: { module: string; entities: { entity: string; actions: { code: string; action: string; is_sensitive: boolean }[] }[] }[];
  roles: { id: string; code: string; name: string; audience: IdentityAudience; is_system: boolean; version: number; permissions: string[] }[];
}

export interface IdentityListParams {
  q?: string;
  sort?: string;
  cursor?: string | null;
  size?: number;
  type?: IdentityAudience | '';
  status?: string;
  audience?: IdentityAudience | '';
}

export interface IdentityCursorPage<T> {
  data: T[];
  meta: { next_cursor: string | null; prev_cursor: string | null; has_more: boolean; page_size: number };
  links: { next: string | null; prev: string | null };
}

/** Evento de auditoría global («Actividad del sistema», superadmin). */
export interface SystemAuditEvent {
  id: string;
  occurred_at: string | null;
  action: string;
  actor_type: 'user' | 'system' | 'connector' | 'api';
  actor: { id: string; name: string; roles: string[] } | null;
  entity_type: string;
  entity_id: string | null;
  customer_id: string | null;
  privileged: boolean;
}

export interface AuditEventParams {
  cursor?: string | null;
  size?: number;
  /** Prefijo de la acción (ej. "invoice" → invoice.*). */
  action?: string;
  actor_type?: '' | 'user' | 'system' | 'connector' | 'api';
  entity_type?: string;
  /** Busca por nombre del actor. */
  actor_q?: string;
  /** Código de rol del actor. */
  role?: string;
  /** Fechas YYYY-MM-DD (inclusivas). */
  from?: string;
  to?: string;
}

export type ApiTokenAbility = 'services:read' | 'domains:read' | 'invoices:read' | 'tickets:read' | 'tickets:write';

export interface ApiToken {
  id: number;
  organization_id: string;
  name: string;
  customer_id: string | null;
  abilities: ApiTokenAbility[];
  last_used_at: string | null;
  expires_at: string | null;
  created_at: string | null;
  updated_at: string | null;
  /** Solo presente en la respuesta de creación; no se vuelve a mostrar. */
  plain_text_token?: string;
}

export interface ApiTokenInput {
  name: string;
  abilities: ApiTokenAbility[];
  customer_id?: string | null;
  expires_at?: string | null;
}

interface Envelope<T> { data: T }
const enc = encodeURIComponent;
const unwrap = <T>(r: Envelope<T>): T => r.data;
const pageQuery = (p: IdentityListParams) => toQuery({
  sort: p.sort,
  filter: { q: p.q, type: p.type, status: p.status, audience: p.audience },
  page: { size: p.size, cursor: p.cursor ?? undefined },
});
const auditQuery = (p: AuditEventParams) => toQuery({
  sort: '-occurred_at',
  filter: { action: p.action, actor_type: p.actor_type, entity_type: p.entity_type, actor_q: p.actor_q, role: p.role, from: p.from, to: p.to },
  page: { size: p.size, cursor: p.cursor ?? undefined },
});

export function createIdentityApi(http: HttpClient) {
  const base = '/api/v1/admin';
  return {
    users: {
      list: (params: IdentityListParams = {}) => http.get<IdentityCursorPage<AdminUser>>(`${base}/users${pageQuery(params)}`),
      get: (id: string) => http.get<Envelope<AdminUser>>(`${base}/users/${enc(id)}`).then(unwrap),
      create: (input: AdminUserInput) => http.post<Envelope<AdminUser>>(`${base}/users`, input).then(unwrap),
      update: async (id: string, versionOrInput: number | Partial<AdminUserInput> | undefined, maybeInput?: Partial<AdminUserInput>) => {
        const version = typeof versionOrInput === 'number' ? versionOrInput : undefined;
        const input = typeof versionOrInput === 'object' && versionOrInput !== null ? versionOrInput : maybeInput ?? {};
        const currentVersion = version ?? (await http.get<Envelope<AdminUser>>(`${base}/users/${enc(id)}`)).data.version;
        return http.patch<Envelope<AdminUser>>(`${base}/users/${enc(id)}`, { ...input, version: currentVersion }).then(unwrap);
      },
      remove: (id: string) => http.delete<void>(`${base}/users/${enc(id)}`),
      disable: (id: string) => http.post<Envelope<AdminUser>>(`${base}/users/${enc(id)}/disable`).then(unwrap),
      enable: (id: string) => http.post<Envelope<AdminUser>>(`${base}/users/${enc(id)}/enable`).then(unwrap),
      setRoles: (id: string, roleIds: string[]) => http.put<Envelope<AdminUser>>(`${base}/users/${enc(id)}/roles`, { roles: roleIds.map((rid) => ({ id: rid })) }).then(unwrap),
    },
    roles: {
      list: () => http.get<IdentityCursorPage<Role>>(`${base}/roles${toQuery({ page: { size: 100 } })}`),
      get: (id: string) => http.get<Envelope<Role>>(`${base}/roles/${enc(id)}`).then(unwrap),
      create: (input: RoleInput) => http.post<Envelope<Role>>(`${base}/roles`, input).then(unwrap),
      update: async (id: string, versionOrInput: number | Partial<RoleInput> | undefined, maybeInput?: Partial<RoleInput>) => {
        const version = typeof versionOrInput === 'number' ? versionOrInput : undefined;
        const input = typeof versionOrInput === 'object' && versionOrInput !== null ? versionOrInput : maybeInput ?? {};
        const currentVersion = version ?? (await http.get<Envelope<Role>>(`${base}/roles/${enc(id)}`)).data.version;
        return http.patch<Envelope<Role>>(`${base}/roles/${enc(id)}`, { ...input, version: currentVersion }).then(unwrap);
      },
      remove: (id: string) => http.delete<void>(`${base}/roles/${enc(id)}`),
      copy: async (id: string, input?: RoleCopyInput) => {
        const source = input ? null : await http.get<Envelope<Role>>(`${base}/roles/${enc(id)}`).then(unwrap);
        const body = input ?? { code: `${source!.code}_copy`, name: `${source!.name} (copia)`, description: source!.description };
        return http.post<Envelope<Role>>(`${base}/roles/${enc(id)}/copy`, body).then(unwrap);
      },
      setPermissions: async (id: string, permissionCodes: string[], version?: number) => {
        const currentVersion = version ?? (await http.get<Envelope<Role>>(`${base}/roles/${enc(id)}`)).data.version;
        return http.put<Envelope<Role>>(`${base}/roles/${enc(id)}/permissions`, { version: currentVersion, permissions: permissionCodes }).then(unwrap);
      },
    },
    permissions: {
      list: () => http.get<Envelope<Permission[]>>(`${base}/permissions`).then(unwrap),
      matrix: () => http.get<Envelope<PermissionMatrix>>(`${base}/permissions/matrix`).then(unwrap),
    },
    auditEvents: {
      list: (params: AuditEventParams = {}) => http.get<IdentityCursorPage<SystemAuditEvent>>(`${base}/audit-events${auditQuery(params)}`),
    },
    apiTokens: {
      list: () => http.get<Envelope<ApiToken[]>>(`${base}/api-tokens`).then(unwrap),
      get: (id: number) => http.get<Envelope<ApiToken>>(`${base}/api-tokens/${id}`).then(unwrap),
      create: (input: ApiTokenInput) => http.post<Envelope<ApiToken>>(`${base}/api-tokens`, input).then(unwrap),
      remove: (id: number) => http.delete<void>(`${base}/api-tokens/${id}`),
    },
  };
}

export type IdentityApi = ReturnType<typeof createIdentityApi>;
