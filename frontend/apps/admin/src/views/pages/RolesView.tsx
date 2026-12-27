import { useEffect, useMemo, useState } from 'react';
import { isProblem, type AdminUser, type AdminUserInput, type IdentityAudience, type Permission, type Role, type RoleInput } from '@hub/api';
import type { ViewProps } from '../../app/routes';
import { useApp } from '../../app/context';
import { DataTable, type Column } from '../../components/DataTable';
import { Modal } from '../../components/Modal';
import { Chip, Note, PageHead, Select, Tabs, Toolbar } from '../../components/ui';
import { errorText, useCan, useLoad } from './clientes/shared';
import { identityApi } from './identidad/shared';
import { hub } from '../../auth/client';
import { useTranslation } from 'react-i18next';
import i18n from '../../i18n';

// Textos propios de la vista, co-ubicados en su espacio de nombres.
const NS = 'roles-view';
i18n.addResourceBundle('es', NS, {
  staff: 'Personal',
  customer: 'Cliente',
  check422: 'Revise los campos e inténtelo de nuevo.',
  userUpdated: 'Usuario actualizado',
  userCreated: 'Usuario creado',
  enableTitle: 'Habilitar usuario',
  disableTitle: 'Deshabilitar usuario',
  enableBody: 'El usuario podrá volver a ingresar.',
  disableBody: 'Se revocarán sus sesiones activas y no podrá ingresar.',
  enable: 'Habilitar',
  disable: 'Deshabilitar',
  userEnabled: 'Usuario habilitado',
  userDisabled: 'Usuario deshabilitado',
  roleCopied: 'Rol copiado',
  roleUpdated: 'Rol actualizado',
  roleCreated: 'Rol creado',
  permsSaved: 'Permisos guardados',
  deleteRole: 'Eliminar rol',
  deleteRoleBody: 'Se eliminará el rol «{{name}}».',
  delete: 'Eliminar',
  roleDeleted: 'Rol eliminado',
  colUser: 'Usuario',
  colType: 'Tipo',
  colStatus: 'Estado',
  active: 'Activo',
  disabled: 'Deshabilitado',
  roles: 'Roles',
  actions: 'Acciones',
  editRoles: 'Editar / roles',
  deleteUser: 'Eliminar usuario',
  deleteUserBody: 'Se eliminará la cuenta de {{name}}.',
  userDeleted: 'Usuario eliminado',
  colCode: 'Código',
  colRole: 'Rol',
  systemRole: 'Rol del sistema',
  audience: 'Audiencia',
  description: 'Descripción',
  permissions: 'Permisos',
  edit: 'Editar',
  copy: 'Copiar',
  crumbConfig: 'Configuración',
  title: 'Usuarios y roles',
  sub: 'Cuentas del panel, roles y permisos',
  inviteUser: 'Invitar usuario',
  newRole: 'Nuevo rol',
  tabUsers: 'Usuarios',
  tabRoles: 'Roles y permisos',
  noPerm: 'No tiene permiso para ver usuarios ni roles.',
  loading: 'Cargando…',
  usersCount: '{{n}} usuarios',
  rolesCount: '{{n}} roles',
  usersFailed: 'No se pudo cargar usuarios: {{error}}',
  retry: 'Reintentar',
  usersCaption: 'Usuarios del panel',
  previous: 'Anterior',
  next: 'Siguiente',
  allAudiences: 'Todas las audiencias',
  rolesFailed: 'No se pudo cargar roles/permisos: {{error}}',
  matrixTitle: 'Matriz de permisos',
  matrixSub: 'Permisos asignados por rol',
  selectRole: 'Seleccione un rol para ver su matriz.',
  roleToEdit: 'Rol para editar',
  sensitive: '· sensible',
  saving: 'Guardando…',
  savePerms: 'Guardar permisos',
  noPerms: 'Sin permisos asignados.',
  matrixCount: 'La matriz cargada incluye {{n}} roles.',
  editUserRoles: 'Editar usuario y roles',
  passwordNote: 'La contraseña inicial debe cambiarse al ingresar.',
  name: 'Nombre',
  email: 'Correo',
  tempPassword: 'Contraseña temporal',
  passwordHint: 'Se exige cambio de contraseña al primer ingreso.',
  departments: 'Departamentos de soporte',
  departmentsHint: 'Los tickets se asignan automáticamente entre el personal del departamento al que entran.',
  noDepartments: 'No hay departamentos configurados (ajuste «helpdesk.departments»).',
  cancel: 'Cancelar',
  saveUser: 'Guardar usuario',
  copyRole: 'Copiar rol',
  editRole: 'Editar rol',
  copySuffix: '{{name}} (copia)',
  saveRole: 'Guardar rol',
});
i18n.addResourceBundle('en', NS, {
  staff: 'Staff',
  customer: 'Customer',
  check422: 'Check the fields and try again.',
  userUpdated: 'User updated',
  userCreated: 'User created',
  enableTitle: 'Enable user',
  disableTitle: 'Disable user',
  enableBody: 'The user will be able to sign in again.',
  disableBody: 'Their active sessions will be revoked and they will not be able to sign in.',
  enable: 'Enable',
  disable: 'Disable',
  userEnabled: 'User enabled',
  userDisabled: 'User disabled',
  roleCopied: 'Role copied',
  roleUpdated: 'Role updated',
  roleCreated: 'Role created',
  permsSaved: 'Permissions saved',
  deleteRole: 'Delete role',
  deleteRoleBody: 'The role “{{name}}” will be deleted.',
  delete: 'Delete',
  roleDeleted: 'Role deleted',
  colUser: 'User',
  colType: 'Type',
  colStatus: 'Status',
  active: 'Active',
  disabled: 'Disabled',
  roles: 'Roles',
  actions: 'Actions',
  editRoles: 'Edit / roles',
  deleteUser: 'Delete user',
  deleteUserBody: 'The account of {{name}} will be deleted.',
  userDeleted: 'User deleted',
  colCode: 'Code',
  colRole: 'Role',
  systemRole: 'System role',
  audience: 'Audience',
  description: 'Description',
  permissions: 'Permissions',
  edit: 'Edit',
  copy: 'Copy',
  crumbConfig: 'Settings',
  title: 'Users and roles',
  sub: 'Panel accounts, roles and permissions',
  inviteUser: 'Invite user',
  newRole: 'New role',
  tabUsers: 'Users',
  tabRoles: 'Roles and permissions',
  noPerm: 'You do not have permission to view users or roles.',
  loading: 'Loading…',
  usersCount: '{{n}} users',
  rolesCount: '{{n}} roles',
  usersFailed: 'Users could not be loaded: {{error}}',
  retry: 'Retry',
  usersCaption: 'Panel users',
  previous: 'Previous',
  next: 'Next',
  allAudiences: 'All audiences',
  rolesFailed: 'Roles/permissions could not be loaded: {{error}}',
  matrixTitle: 'Permission matrix',
  matrixSub: 'Permissions assigned by role',
  selectRole: 'Select a role to see its matrix.',
  roleToEdit: 'Role to edit',
  sensitive: '· sensitive',
  saving: 'Saving…',
  savePerms: 'Save permissions',
  noPerms: 'No permissions assigned.',
  matrixCount: 'The loaded matrix includes {{n}} roles.',
  editUserRoles: 'Edit user and roles',
  passwordNote: 'The initial password must be changed on sign-in.',
  name: 'Name',
  email: 'Email',
  tempPassword: 'Temporary password',
  passwordHint: 'A password change is required on first sign-in.',
  departments: 'Support departments',
  departmentsHint: 'Tickets are automatically assigned among the staff of the department they arrive in.',
  noDepartments: 'No departments configured (setting “helpdesk.departments”).',
  cancel: 'Cancel',
  saveUser: 'Save user',
  copyRole: 'Copy role',
  editRole: 'Edit role',
  copySuffix: '{{name}} (copy)',
  saveRole: 'Save role',
});

type Tab = 'usuarios' | 'roles';
type UserDraft = { name: string; email: string; type: IdentityAudience; password: string; roles: string[]; departments: string[] };
type RoleDraft = { code: string; name: string; description: string; audience: IdentityAudience };
const PAGE_SIZE = 50;

export default function RolesView({ param }: ViewProps) {
  const { t } = useTranslation(NS);
  const { toast, dialogs } = useApp();
  const can = useCan();
  const [tab, setTab] = useState<Tab>(param === 'roles' ? 'roles' : 'usuarios');
  const [userCursor, setUserCursor] = useState<string | null>(null);
  const [usersTick, setUsersTick] = useState(0);
  const [rolesTick, setRolesTick] = useState(0);
  const [userModal, setUserModal] = useState<{ user?: AdminUser } | null>(null);
  const [roleModal, setRoleModal] = useState<{ role?: Role; copy?: boolean } | null>(null);
  const [busy, setBusy] = useState(false);
  const [formError, setFormError] = useState('');
  const [roleFilter, setRoleFilter] = useState<IdentityAudience | ''>('');
  const [selectedRoleId, setSelectedRoleId] = useState('');
  const canUsers = can('identity.user.view');
  const canRoles = can('identity.role.view');
  const canPermissionView = can('identity.permission.view');
  const canSettings = can('settings.setting.view');
  const deptList = useLoad(() => canSettings ? hub.settings.settings.resolve('helpdesk.departments') : Promise.resolve(null), [canSettings]);
  const departments = useMemo(() => Array.isArray(deptList.data) ? (deptList.data as unknown[]).filter((d): d is string => typeof d === 'string') : [], [deptList.data]);
  const userList = useLoad(() => canUsers ? identityApi.users.list({ size: PAGE_SIZE, cursor: userCursor }) : Promise.resolve(null), [canUsers, userCursor, usersTick]);
  const roleList = useLoad(() => canRoles ? identityApi.roles.list() : Promise.resolve(null), [canRoles, rolesTick]);
  const permissionList = useLoad(() => canPermissionView ? identityApi.permissions.list() : Promise.resolve([] as Permission[]), [canPermissionView]);
  const matrix = useLoad(() => canPermissionView ? identityApi.permissions.matrix() : Promise.resolve(null), [canPermissionView, rolesTick]);
  const users = userList.data?.data ?? [];
  const roles = roleList.data?.data ?? [];
  const shownRoles = roles.filter((r) => !roleFilter || r.audience === roleFilter);
  const activeRole = roles.find((r) => r.id === selectedRoleId) ?? shownRoles[0] ?? null;
  const matrixRole = activeRole ? matrix.data?.roles.find((r) => r.id === activeRole.id) : null;
  const permissions = permissionList.data ?? [];
  const grouped = useMemo(() => permissions.reduce<Record<string, Record<string, Permission[]>>>((acc, p) => {
    (acc[p.module] ??= {})[p.entity] ??= [];
    acc[p.module][p.entity].push(p);
    return acc;
  }, {}), [permissions]);

  useEffect(() => { if (param === 'usuarios' || param === 'roles') setTab(param); }, [param]);
  useEffect(() => {
    if (!canUsers && canRoles) setTab('roles');
    else if (canUsers && !canRoles) setTab('usuarios');
  }, [canUsers, canRoles]);
  useEffect(() => {
    if (!shownRoles.some((r) => r.id === selectedRoleId)) setSelectedRoleId(shownRoles[0]?.id ?? '');
  }, [shownRoles, selectedRoleId]);

  const reloadUsers = () => setUsersTick((n) => n + 1);
  const reloadRoles = () => setRolesTick((n) => n + 1);
  const handleError = (e: unknown, reload: () => void) => {
    if (isProblem(e) && e.status === 409) reload();
    setFormError(isProblem(e) && e.status === 422 ? t('check422') : errorText(e));
  };

  const saveUser = async (e: React.FormEvent<HTMLFormElement>) => {
    e.preventDefault();
    if (!userModal) return;
    const data = new FormData(e.currentTarget);
    const draft: UserDraft = {
      name: String(data.get('name') ?? '').trim(), email: String(data.get('email') ?? '').trim(),
      type: String(data.get('type')) as IdentityAudience, password: String(data.get('password') ?? ''),
      roles: data.getAll('roles').map(String), departments: data.getAll('departments').map(String),
    };
    // El selector de departamentos solo se muestra para personal; para clientes no se envía.
    const isStaff = (userModal.user?.type ?? draft.type) === 'staff';
    setBusy(true); setFormError('');
    try {
      if (userModal.user) {
        const next = await identityApi.users.update(userModal.user.id, userModal.user.version, { name: draft.name, email: draft.email, ...(isStaff ? { helpdesk_departments: draft.departments } : {}) });
        if (canRoles && JSON.stringify(next.roles.map((r) => r.id).sort()) !== JSON.stringify(draft.roles.slice().sort())) await identityApi.users.setRoles(next.id, draft.roles);
      } else {
        const input: AdminUserInput = { name: draft.name, email: draft.email, type: draft.type, password: draft.password, role_ids: canRoles ? draft.roles : undefined, ...(isStaff ? { helpdesk_departments: draft.departments } : {}) };
        await identityApi.users.create(input);
      }
      setUserModal(null); reloadUsers(); toast(userModal.user ? t('userUpdated') : t('userCreated'), draft.email);
    } catch (err) { handleError(err, reloadUsers); }
    finally { setBusy(false); }
  };

  const toggleStatus = (user: AdminUser) => {
    const enabling = user.status !== 'active';
    dialogs.confirm({
      title: enabling ? t('enableTitle') : t('disableTitle'),
      body: <p style={{ margin: 0 }}>{enabling ? t('enableBody') : t('disableBody')}</p>,
      okLabel: enabling ? t('enable') : t('disable'), danger: !enabling,
      onOk: () => { void (async () => { try { await (enabling ? identityApi.users.enable(user.id) : identityApi.users.disable(user.id)); reloadUsers(); toast(enabling ? t('userEnabled') : t('userDisabled'), user.email); } catch (e) { setFormError(isProblem(e) && e.status === 422 ? t('check422') : errorText(e)); if (isProblem(e) && e.status === 409) reloadUsers(); } })(); },
    });
  };

  const saveRole = async (e: React.FormEvent<HTMLFormElement>) => {
    e.preventDefault();
    if (!roleModal) return;
    const data = new FormData(e.currentTarget);
    const draft: RoleDraft = { code: String(data.get('code') ?? '').trim(), name: String(data.get('name') ?? '').trim(), description: String(data.get('description') ?? '').trim(), audience: String(data.get('audience')) as IdentityAudience };
    setBusy(true); setFormError('');
    try {
      let saved: Role;
      if (roleModal.copy && roleModal.role) saved = await identityApi.roles.copy(roleModal.role.id, { code: draft.code, name: draft.name, description: draft.description || null });
      else if (roleModal.role) saved = await identityApi.roles.update(roleModal.role.id, roleModal.role.version, { code: draft.code, name: draft.name, description: draft.description || null });
      else { const input: RoleInput = { ...draft, description: draft.description || null }; saved = await identityApi.roles.create(input); }
      setRoleModal(null); setSelectedRoleId(saved.id); reloadRoles(); toast(roleModal.copy ? t('roleCopied') : roleModal.role ? t('roleUpdated') : t('roleCreated'), saved.name);
    } catch (err) { handleError(err, reloadRoles); }
    finally { setBusy(false); }
  };

  const savePermissions = async (e: React.FormEvent<HTMLFormElement>) => {
    e.preventDefault();
    if (!activeRole) return;
    const codes = Array.from(new FormData(e.currentTarget).getAll('permission')).map(String);
    setBusy(true); setFormError('');
    try { await identityApi.roles.setPermissions(activeRole.id, codes, activeRole.version); reloadRoles(); toast(t('permsSaved'), activeRole.name); }
    catch (err) { handleError(err, reloadRoles); }
    finally { setBusy(false); }
  };

  const removeRole = (role: Role) => dialogs.confirm({ title: t('deleteRole'), body: <p style={{ margin: 0 }}>{t('deleteRoleBody', { name: role.name })}</p>, okLabel: t('delete'), danger: true, onOk: () => { void identityApi.roles.remove(role.id).then(() => { reloadRoles(); setSelectedRoleId(''); toast(t('roleDeleted'), role.name, 'warn'); }).catch((e: unknown) => { setFormError(isProblem(e) && e.status === 422 ? t('check422') : errorText(e)); if (isProblem(e) && e.status === 409) reloadRoles(); }); } });

  const userColumns: Column<AdminUser>[] = [
    { key: 'name', header: t('colUser'), sort: (u) => u.name, render: (u) => <><b>{u.name}</b><div className="sub">{u.email}</div></> },
    { key: 'type', header: t('colType'), render: (u) => t(u.type, { defaultValue: u.type }) },
    { key: 'status', header: t('colStatus'), render: (u) => <Chip kind={u.status === 'active' ? 'ok' : 'warn'}>{u.status === 'active' ? t('active') : u.status === 'disabled' ? t('disabled') : u.status}</Chip> },
    { key: 'roles', header: t('roles'), render: (u) => u.roles.map((r) => <Chip key={r.id}>{r.name}</Chip>) },
    { key: 'actions', header: t('actions'), render: (u) => <span style={{ display: 'flex', gap: 6 }}>
      {can('identity.user.update') ? <button type="button" className="btn sm" onClick={() => { setFormError(''); setUserModal({ user: u }); }}>{t('editRoles')}</button> : null}
      {can('identity.user.update') ? <button type="button" className="btn sm" onClick={() => toggleStatus(u)}>{u.status === 'active' ? t('disable') : t('enable')}</button> : null}
      {can('identity.user.delete') ? <button type="button" className="btn sm danger" onClick={() => dialogs.confirm({ title: t('deleteUser'), body: <p style={{ margin: 0 }}>{t('deleteUserBody', { name: u.name })}</p>, okLabel: t('delete'), danger: true, onOk: () => { void identityApi.users.remove(u.id).then(() => { reloadUsers(); toast(t('userDeleted'), u.email, 'warn'); }).catch((e: unknown) => { setFormError(errorText(e)); if (isProblem(e) && e.status === 409) reloadUsers(); }); } })}>{t('delete')}</button> : null}
    </span> },
  ];
  const roleColumns: Column<Role>[] = [
    { key: 'code', header: t('colCode'), sort: (r) => r.code, className: 'mono', render: (r) => r.code },
    { key: 'name', header: t('colRole'), sort: (r) => r.name, render: (r) => <><b>{r.name}</b>{r.is_system ? <div className="sub">{t('systemRole')}</div> : null}</> },
    { key: 'audience', header: t('audience'), render: (r) => t(r.audience, { defaultValue: r.audience }) },
    { key: 'description', header: t('description'), render: (r) => r.description || '—' },
    { key: 'permissions', header: t('permissions'), align: 'r', render: (r) => matrix.data?.roles.find((mr) => mr.id === r.id)?.permissions.length ?? r.permissions?.length ?? '—' },
    { key: 'actions', header: t('actions'), render: (r) => <span style={{ display: 'flex', gap: 6 }}>
      {can('identity.role.update') ? <button type="button" className="btn sm" onClick={() => { setFormError(''); setRoleModal({ role: r }); }}>{t('edit')}</button> : null}
      {can('identity.role.create') ? <button type="button" className="btn sm" onClick={() => { setFormError(''); setRoleModal({ role: r, copy: true }); }}>{t('copy')}</button> : null}
      {can('identity.role.delete') ? <button type="button" className="btn sm danger" disabled={r.is_system} onClick={() => removeRole(r)}>{t('delete')}</button> : null}
    </span> },
  ];

  const userError = userList.error;
  const roleError = roleList.error || (canPermissionView ? permissionList.error || matrix.error : null);
  return <>
    <PageHead crumbs={[[ t('crumbConfig'), 'roles' ], [t('title')]]} title={t('title')} sub={t('sub')} actions={tab === 'usuarios' && can('identity.user.create') ? <button className="btn primary" type="button" onClick={() => { setFormError(''); setUserModal({}); }}>{t('inviteUser')}</button> : tab === 'roles' && can('identity.role.create') ? <button className="btn primary" type="button" onClick={() => { setFormError(''); setRoleModal({}); }}>{t('newRole')}</button> : null} />
    <Tabs label={t('title')} value={tab} onChange={setTab} tabs={[...(canUsers ? [{ id: 'usuarios' as const, label: t('tabUsers') }] : []), ...(canRoles ? [{ id: 'roles' as const, label: t('tabRoles') }] : [])]} />
    {!canUsers && !canRoles ? <section className="card"><div className="card-b"><Note kind="warn">{t('noPerm')}</Note></div></section> : null}
    {tab === 'usuarios' && canUsers ? <section className="card">
      <Toolbar count={userList.loading ? t('loading') : t('usersCount', { n: `${users.length}${userList.data?.meta.has_more ? '+' : ''}` })} />
      {userError ? <div className="card-b"><Note kind="warn" role="alert">{t('usersFailed', { error: errorText(userError) })} <button className="btn sm" type="button" onClick={userList.reload}>{t('retry')}</button></Note></div> : userList.loading && !userList.data ? <div className="card-b" aria-busy="true"><div className="skel" style={{ height: 220 }} /></div> : <>
        {formError ? <div className="card-b"><Note kind="warn" role="alert">{formError}</Note></div> : null}
        <DataTable rows={users} rowKey={(u) => u.id} columns={userColumns} caption={t('usersCaption')} />
        <div className="card-b" style={{ display: 'flex', justifyContent: 'flex-end', gap: 8 }}><button type="button" className="btn sm" disabled={userList.loading || !userList.data?.meta.prev_cursor} onClick={() => setUserCursor(userList.data?.meta.prev_cursor ?? null)}>{t('previous')}</button><button type="button" className="btn sm" disabled={userList.loading || !userList.data?.meta.next_cursor} onClick={() => setUserCursor(userList.data?.meta.next_cursor ?? null)}>{t('next')}</button></div>
      </>}
    </section> : null}
    {tab === 'roles' && canRoles ? <>
      <section className="card">
        <Toolbar count={roleList.loading ? t('loading') : t('rolesCount', { n: shownRoles.length })}><Select label={t('audience')} value={roleFilter} onChange={(v) => setRoleFilter(v as IdentityAudience | '')} options={ [['', t('allAudiences')], ['staff', t('staff')], ['customer', t('customer')]] } /></Toolbar>
        {roleError ? <div className="card-b"><Note kind="warn" role="alert">{t('rolesFailed', { error: errorText(roleError) })} <button className="btn sm" type="button" onClick={() => { roleList.reload(); permissionList.reload(); matrix.reload(); }}>{t('retry')}</button></Note></div> : roleList.loading && !roleList.data ? <div className="card-b" aria-busy="true"><div className="skel" style={{ height: 200 }} /></div> : <>
          {formError ? <div className="card-b"><Note kind="warn" role="alert">{formError}</Note></div> : null}
          <DataTable rows={shownRoles} rowKey={(r) => r.id} columns={roleColumns} caption={t('roles')} />
        </>}
      </section>
      {canPermissionView ? <section className="card" style={{ marginTop: 16 }}>
        <div className="card-h"><h2 className="sec">{t('matrixTitle')}</h2><span className="sub">{t('matrixSub')}</span></div>
        {!activeRole ? <div className="card-b sub">{t('selectRole')}</div> : matrix.loading && !matrix.data ? <div className="card-b" aria-busy="true"><div className="skel" style={{ height: 160 }} /></div> : <>
          <div className="card-b"><label className="field">{t('roleToEdit')}<Select value={activeRole.id} onChange={setSelectedRoleId} options={shownRoles.map((r) => [r.id, `${r.name} (${r.code})`])} /></label></div>
          {can('identity.role.update') ? <form key={`${activeRole.id}:${matrixRole?.version ?? activeRole.version}`} onSubmit={(e) => void savePermissions(e)}>
            <div className="card-b" style={{ display: 'grid', gap: 14 }}>{Object.entries(grouped).map(([module, entities]) => <section key={module}>
              <h3 style={{ margin: '0 0 8px' }}>{module}</h3>
              <div style={{ display: 'grid', gridTemplateColumns: 'repeat(auto-fit,minmax(220px,1fr))', gap: 10 }}>{Object.entries(entities).map(([entity, rows]) => <fieldset key={entity} className="card" style={{ padding: 12, margin: 0 }}><legend>{entity}</legend>{rows.filter((p) => activeRole.audience === 'customer' ? p.code.startsWith('portal.') : !p.code.startsWith('portal.')).map((p) => <label key={p.code} style={{ display: 'flex', gap: 8, alignItems: 'flex-start', margin: '7px 0' }}><input type="checkbox" name="permission" value={p.code} defaultChecked={(matrixRole?.permissions ?? activeRole.permissions ?? []).includes(p.code)} disabled={busy || matrix.loading} /><span>{p.action}<small className="sub" style={{ display: 'block' }}>{p.code}{p.is_sensitive ? ` ${t('sensitive')}` : ''}</small></span></label>)}</fieldset>)}</div>
            </section>)}</div>
            <div className="card-f" style={{ display: 'flex', justifyContent: 'flex-end' }}><button className="btn primary" type="submit" disabled={busy}>{busy ? t('saving') : t('savePerms')}</button></div>
          </form> : <div className="card-b">{(matrixRole?.permissions ?? activeRole.permissions ?? []).join(', ') || t('noPerms')}</div>}
          {matrix.data ? <div className="card-b sub">{t('matrixCount', { n: matrix.data.roles.length })}</div> : null}
        </>}
      </section> : null}
    </> : null}

    <Modal open={!!userModal} onClose={() => !busy && setUserModal(null)} title={userModal?.user ? t('editUserRoles') : t('inviteUser')} sub={t('passwordNote')} wide>
      <form onSubmit={(e) => void saveUser(e)}>
        <div className="form-grid">
          <label className="field full">{t('name')}<input className="input" name="name" required defaultValue={userModal?.user?.name ?? ''} /></label>
          <label className="field full">{t('email')}<input className="input" name="email" type="email" required defaultValue={userModal?.user?.email ?? ''} /></label>
          {!userModal?.user ? <><label className="field">{t('colType')}<select className="select" name="type" defaultValue="staff"><option value="staff">{t('staff')}</option><option value="customer">{t('customer')}</option></select></label><label className="field">{t('tempPassword')}<input className="input" name="password" type="password" autoComplete="new-password" minLength={12} required /><small className="hint">{t('passwordHint')}</small></label></> : null}
          {canRoles ? <fieldset className="field full"><legend>{t('roles')}</legend><div style={{ display: 'grid', gridTemplateColumns: 'repeat(auto-fit,minmax(200px,1fr))', gap: 8 }}>{roles.filter((r) => r.audience === (userModal?.user?.type ?? 'staff')).map((r) => <label key={r.id} style={{ display: 'flex', gap: 8 }}><input type="checkbox" name="roles" value={r.id} defaultChecked={userModal?.user?.roles.some((ur) => ur.id === r.id)} />{r.name}</label>)}</div></fieldset> : null}
          {(userModal?.user?.type ?? 'staff') === 'staff' ? <fieldset className="field full"><legend>{t('departments')}</legend><small className="hint">{t('departmentsHint')}</small>{departments.length ? <div style={{ display: 'grid', gridTemplateColumns: 'repeat(auto-fit,minmax(200px,1fr))', gap: 8, marginTop: 8 }}>{departments.map((d) => <label key={d} style={{ display: 'flex', gap: 8 }}><input type="checkbox" name="departments" value={d} defaultChecked={userModal?.user?.helpdesk_departments?.includes(d)} />{d}</label>)}</div> : <small className="sub" style={{ display: 'block', marginTop: 8 }}>{t('noDepartments')}</small>}</fieldset> : null}
          {formError ? <div className="err full" role="alert">{formError}</div> : null}
        </div>
        <div className="modal-f"><button type="button" className="btn" disabled={busy} onClick={() => setUserModal(null)}>{t('cancel')}</button><button type="submit" className="btn primary" disabled={busy}>{busy ? t('saving') : t('saveUser')}</button></div>
      </form>
    </Modal>
    <Modal open={!!roleModal} onClose={() => !busy && setRoleModal(null)} title={roleModal?.copy ? t('copyRole') : roleModal?.role ? t('editRole') : t('newRole')}>
      <form onSubmit={(e) => void saveRole(e)}>
        <div className="form-grid">
          <label className="field">{t('colCode')}<input className="input" name="code" required pattern="[a-z][a-z0-9_]{1,62}" defaultValue={roleModal?.copy && roleModal.role ? `${roleModal.role.code}_copy` : roleModal?.role?.code ?? ''} /></label>
          <label className="field">{t('audience')}<select className="select" name="audience" disabled={!!roleModal?.role} defaultValue={roleModal?.role?.audience ?? 'staff'}><option value="staff">{t('staff')}</option><option value="customer">{t('customer')}</option></select></label>
          <label className="field full">{t('name')}<input className="input" name="name" required maxLength={200} defaultValue={roleModal?.copy && roleModal.role ? t('copySuffix', { name: roleModal.role.name }) : roleModal?.role?.name ?? ''} /></label>
          <label className="field full">{t('description')}<textarea className="input" name="description" rows={3} maxLength={2000} defaultValue={roleModal?.role?.description ?? ''} /></label>
          {formError ? <div className="err full" role="alert">{formError}</div> : null}
        </div>
        <div className="modal-f"><button type="button" className="btn" disabled={busy} onClick={() => setRoleModal(null)}>{t('cancel')}</button><button type="submit" className="btn primary" disabled={busy}>{busy ? t('saving') : t('saveRole')}</button></div>
      </form>
    </Modal>
  </>;
}
