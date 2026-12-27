import { useTranslation } from 'react-i18next';
import i18n from '../../i18n';
import { useState } from 'react';
import { isProblem, type Role, type SettingDefinition, type SettingValue } from '@hub/api';
import { useApp } from '../../app/context';
import { Icon } from '../../components/Icon';
import { Note, PageHead, Select, Skeleton, Switch } from '../../components/ui';
import { identityApi } from './identidad/shared';
import { errorText, settingsApi, useCan, useLoad } from './configuracion/shared';
const NS = 'seguridad-view';
i18n.addResourceBundle('es', NS, {
  cxUpper: 'Mayúsculas (A-Z)',
  cxLower: 'Minúsculas (a-z)',
  cxNumber: 'Números (0-9)',
  cxSymbol: 'Símbolos (!@#…)',
  roleMfaLabel: 'Verificación en dos pasos para {{role}}',
  optGlobal: 'Según global',
  optRequired: 'Obligatorio',
  optOptional: 'Opcional',
  noValues: 'Sin valores configurados.',
  secPasswords: 'Contraseñas',
  secPasswordsDesc: 'Qué tan fuertes deben ser y cada cuánto caducan.',
  secMfa: 'Verificación en dos pasos',
  secMfaDesc: 'A quién se le exige el segundo factor al iniciar sesión.',
  secMethods: 'Métodos de verificación',
  secMethodsDesc: 'Con qué se verifica la identidad y por cuánto tiempo vale.',
  secSession: 'Acceso y sesión',
  secSessionDesc: 'Intentos de ingreso, bloqueo temporal y duración de la sesión.',
  secVault: 'Bóveda',
  secVaultDesc: 'Cuántas veces por hora se puede revelar un secreto.',
  security_password_min_length: 'Longitud mínima de la contraseña',
  security_password_complexity: 'Complejidad de la contraseña',
  security_password_expiry_days: 'Caducidad de la contraseña (días)',
  security_password_history_count: 'Historial de contraseñas',
  security_mfa_required_for_admin: 'Verificación en dos pasos obligatoria para administradores',
  security_mfa_required_for_staff: 'Verificación en dos pasos obligatoria para el personal',
  security_mfa_required_for_customers: 'Verificación en dos pasos obligatoria para clientes',
  security_mfa_required_by_role: 'Verificación en dos pasos por rol',
  security_mfa_app_enabled: 'Verificación en dos pasos con app',
  security_mfa_email_enabled: 'Verificación en dos pasos por correo',
  security_mfa_email_code_ttl_minutes: 'Validez del código por correo (minutos)',
  security_mfa_email_code_max_attempts: 'Intentos por código de correo',
  security_sensitive_action_mfa_max_age_minutes: 'Antigüedad máxima de la verificación en acciones sensibles (min)',
  security_login_max_attempts: 'Intentos de inicio de sesión antes del bloqueo',
  security_login_lockout_minutes: 'Minutos de bloqueo de cuenta',
  security_session_duration_hours: 'Duración de la sesión (horas)',
  security_trusted_device_days: 'Días de dispositivo de confianza',
  security_vault_reveal_limit_per_hour: 'Revelaciones de secretos por hora',
  otherSetting: 'otro ajuste',
  checkFields: 'Revise los campos.',
  securitySetting: 'Ajuste de seguridad',
  saving: 'Guardando…',
  readOnly: 'Solo lectura: no tiene permiso para editar este ajuste.',
  rolesPermission: 'Requiere el permiso identity.role.view para configurar la verificación en dos pasos por rol.',
  rolesLoading: 'Cargando roles…',
  rolesError: 'No se pudieron cargar los roles: {{error}}',
  noRoles: 'No hay roles para configurar.',
  saved: 'Ajuste de seguridad guardado',
  saveFailed: 'No se pudo guardar el ajuste',
  crumbSettings: 'Configuración',
  title: 'Seguridad',
  sub: 'Políticas de contraseñas, autenticación, acceso y sesión de la organización.',
  noPermission: 'No tiene permiso para consultar ajustes de seguridad (settings.setting.view).',
  retry: 'Reintentar',
  emptySection: 'No hay ajustes de esta sección en el catálogo.',
}, true, true);
i18n.addResourceBundle('en', NS, {
  cxUpper: 'Uppercase letters (A-Z)',
  cxLower: 'Lowercase letters (a-z)',
  cxNumber: 'Numbers (0-9)',
  cxSymbol: 'Symbols (!@#…)',
  roleMfaLabel: 'Two-step verification for {{role}}',
  optGlobal: 'Use global setting',
  optRequired: 'Required',
  optOptional: 'Optional',
  noValues: 'No values configured.',
  secPasswords: 'Passwords',
  secPasswordsDesc: 'How strong they must be and how often they expire.',
  secMfa: 'Two-step verification',
  secMfaDesc: 'Who must use a second factor when signing in.',
  secMethods: 'Verification methods',
  secMethodsDesc: 'How identity is verified and how long it stays valid.',
  secSession: 'Access and session',
  secSessionDesc: 'Sign-in attempts, temporary lockout and session duration.',
  secVault: 'Vault',
  secVaultDesc: 'How many times per hour a secret can be revealed.',
  security_password_min_length: 'Minimum password length',
  security_password_complexity: 'Password complexity',
  security_password_expiry_days: 'Password expiry (days)',
  security_password_history_count: 'Password history',
  security_mfa_required_for_admin: 'Two-step verification required for administrators',
  security_mfa_required_for_staff: 'Two-step verification required for staff',
  security_mfa_required_for_customers: 'Two-step verification required for customers',
  security_mfa_required_by_role: 'Two-step verification by role',
  security_mfa_app_enabled: 'Two-step verification with an app',
  security_mfa_email_enabled: 'Two-step verification by email',
  security_mfa_email_code_ttl_minutes: 'Email code validity (minutes)',
  security_mfa_email_code_max_attempts: 'Attempts per email code',
  security_sensitive_action_mfa_max_age_minutes: 'Maximum verification age for sensitive actions (min)',
  security_login_max_attempts: 'Sign-in attempts before lockout',
  security_login_lockout_minutes: 'Account lockout (minutes)',
  security_session_duration_hours: 'Session duration (hours)',
  security_trusted_device_days: 'Trusted device (days)',
  security_vault_reveal_limit_per_hour: 'Secret reveals per hour',
  otherSetting: 'another setting',
  checkFields: 'Check the fields.',
  securitySetting: 'Security setting',
  saving: 'Saving…',
  readOnly: 'Read only: you do not have permission to edit this setting.',
  rolesPermission: 'The identity.role.view permission is required to set up two-step verification by role.',
  rolesLoading: 'Loading roles…',
  rolesError: 'Could not load the roles: {{error}}',
  noRoles: 'There are no roles to configure.',
  saved: 'Security setting saved',
  saveFailed: 'Could not save the setting',
  crumbSettings: 'Settings',
  title: 'Security',
  sub: 'Password, authentication, access and session policies for the organisation.',
  noPermission: 'You do not have permission to view security settings (settings.setting.view).',
  retry: 'Retry',
  emptySection: 'There are no settings for this section in the catalogue.',
}, true, true);

/** Etiquetas legibles para las clases de caracteres de la complejidad de contraseña. */
const COMPLEXITY_KEYS: Record<string, string> = {
  uppercase: 'cxUpper', lowercase: 'cxLower', number: 'cxNumber', symbol: 'cxSymbol',
};

/** Editor amable para `security.password.complexity`: un switch por clase de carácter, en vez de JSON crudo. */
function ComplexityEditor({ value, disabled, onChange }: { value: SettingValue; disabled: boolean; onChange: (next: SettingValue) => void }) {
  const { t } = useTranslation(NS);
  const map = (value && typeof value === 'object' && !Array.isArray(value) ? value : {}) as Record<string, boolean>;
  const keys = Object.keys(COMPLEXITY_KEYS);
  return (
    <div style={{ display: 'grid', gap: 6 }}>
      {keys.map((k) => (
        <Switch key={k} checked={map[k] === true} disabled={disabled} onChange={(next) => onChange({ ...map, [k]: next })}>
          {t(COMPLEXITY_KEYS[k])}
        </Switch>
      ))}
    </div>
  );
}

/** Editor amable para `security.mfa.required_by_role`: un select por rol, en vez de JSON crudo. */
function RoleMfaEditor({ value, roles, rolesMessage, disabled, onChange }: { value: SettingValue; roles: Role[]; rolesMessage: string; disabled: boolean; onChange: (next: SettingValue) => void }) {
  const { t } = useTranslation(NS);
  const map = (value && typeof value === 'object' && !Array.isArray(value) ? value : {}) as Record<string, string>;
  if (!roles.length) {
    return <small className="sub">{rolesMessage}</small>;
  }
  const set = (code: string, next: string) => {
    const copy = { ...map };
    if (next === '') { delete copy[code]; } else { copy[code] = next; }
    onChange(copy);
  };
  return (
    <div style={{ display: 'grid', gap: 6 }}>
      {roles.map((role) => (
        <label key={role.id} className="field" style={{ display: 'grid', gridTemplateColumns: 'minmax(0,1fr) minmax(110px,150px)', alignItems: 'center', gap: 8 }}>
          <span>{role.name}</span>
          <Select
            value={map[role.code] ?? ''}
            onChange={(next) => set(role.code, next)}
            disabled={disabled}
            label={t('roleMfaLabel', { role: role.name })}
            options={[['', t('optGlobal')], ['required', t('optRequired')], ['optional', t('optOptional')]]}
          />
        </label>
      ))}
    </div>
  );
}

/** Despacha los ajustes de tipo json a un editor legible según su clave (nunca JSON crudo al usuario). */
function JsonSetting({ setting, value, roles, rolesMessage, disabled, onChange }: {
  setting: SettingDefinition; value: SettingValue; roles: Role[]; rolesMessage: string; disabled: boolean; onChange: (next: SettingValue) => void;
}) {
  const { t } = useTranslation(NS);
  if (setting.key === 'security.password.complexity') {
    return <ComplexityEditor value={value} disabled={disabled} onChange={onChange} />;
  }
  if (setting.key === 'security.mfa.required_by_role') {
    return <RoleMfaEditor value={value} roles={roles} rolesMessage={rolesMessage} disabled={disabled} onChange={onChange} />;
  }
  // Respaldo para cualquier otro json no previsto: pares clave/valor simples, sin volcar JSON crudo.
  const map = (value && typeof value === 'object' && !Array.isArray(value) ? value : {}) as Record<string, unknown>;
  const entries = Object.entries(map);
  return entries.length
    ? <ul className="sub" style={{ margin: 0, paddingLeft: 16 }}>{entries.map(([k, v]) => <li key={k}>{k}: {String(v)}</li>)}</ul>
    : <small className="sub">{t('noValues')}</small>;
}

const SECTIONS = [
  { title: 'secPasswords', icon: 'lock', desc: 'secPasswordsDesc', keys: ['security.password.min_length', 'security.password.complexity', 'security.password.expiry_days', 'security.password.history_count'] },
  { title: 'secMfa', icon: 'shield', desc: 'secMfaDesc', keys: ['security.mfa.required_for_admin', 'security.mfa.required_for_staff', 'security.mfa.required_for_customers', 'security.mfa.required_by_role'] },
  { title: 'secMethods', icon: 'key', desc: 'secMethodsDesc', keys: ['security.mfa.app_enabled', 'security.mfa.email_enabled', 'security.mfa.email_code_ttl_minutes', 'security.mfa.email_code_max_attempts', 'security.sensitive_action_mfa_max_age_minutes'] },
  { title: 'secSession', icon: 'clock', desc: 'secSessionDesc', keys: ['security.login_max_attempts', 'security.login_lockout_minutes', 'security.session_duration_hours'] },
  { title: 'secVault', icon: 'lock', desc: 'secVaultDesc', keys: ['security.vault.reveal_limit_per_hour'] },
];

/** Distribución en dos columnas equilibradas por altura (cada columna es una pila independiente, sin huecos). */
const SEG_COLUMNS: string[][] = [
  ['secPasswords', 'secMethods', 'secVault'],
  ['secMfa', 'secSession'],
];

/** Etiqueta traducida por clave de ajuste: nunca se muestra la clave cruda al usuario. */
function keyLabel(key: string): string | null {
  const id = key.replace(/\./g, '_');
  return i18n.exists(id, { ns: NS }) ? i18n.t(id, { ns: NS }) : null;
}

type LabeledSetting = SettingDefinition;

/** Sustituye claves técnicas (security.x.y) del texto de ayuda por su etiqueta traducida. */
function cleanDescription(text: string) {
  return text.replace(/security\.[a-z_.]+[a-z]/g, (k) => {
    const name = keyLabel(k);
    return name ? `«${name}»` : i18n.t('otherSetting', { ns: NS });
  });
}

/** Input numérico controlado con borrador local; guarda al salir del campo o con Enter. */
function NumberInput({ setting, value, disabled, label, save }: {
  setting: SettingDefinition; value: SettingValue; disabled: boolean; label: string; save: (v: number) => void;
}) {
  const current = value == null ? '' : String(value);
  const [draft, setDraft] = useState<string | null>(null);
  const commit = () => {
    const raw = draft;
    setDraft(null);
    if (raw == null || raw.trim() === '') return;
    const next = Number(raw);
    if (Number.isFinite(next) && next !== Number(value)) save(next);
  };
  return (
    <input
      className="input"
      type="number"
      step={setting.type === 'integer' ? 1 : 'any'}
      value={draft ?? current}
      disabled={disabled}
      aria-label={label}
      onChange={(event) => setDraft(event.target.value)}
      onBlur={commit}
      onKeyDown={(event) => { if (event.key === 'Enter') event.currentTarget.blur(); }}
    />
  );
}

/** Input de texto controlado con borrador local. */
function TextInput({ value, disabled, label, save }: { value: SettingValue; disabled: boolean; label: string; save: (v: string) => void }) {
  const current = String(value ?? '');
  const [draft, setDraft] = useState<string | null>(null);
  return (
    <input
      className="input"
      value={draft ?? current}
      aria-label={label}
      disabled={disabled}
      onChange={(event) => setDraft(event.target.value)}
      onBlur={() => { const raw = draft; setDraft(null); if (raw != null && raw !== current) save(raw); }}
    />
  );
}

function messageFor(error: unknown) {
  return isProblem(error) && error.status === 422 ? i18n.t('checkFields', { ns: NS }) : errorText(error);
}

function settingLabel(setting: LabeledSetting) {
  return keyLabel(setting.key) ?? i18n.t('securitySetting', { ns: NS });
}

function SecuritySetting({ setting, canEdit, busy, roles, rolesMessage, save }: {
  setting: LabeledSetting;
  canEdit: boolean;
  busy: boolean;
  roles: Role[];
  rolesMessage: string;
  save: (setting: SettingDefinition, value: SettingValue) => void;
}) {
  const { t } = useTranslation(NS);
  const value = setting.effective.value ?? setting.default;
  const label = settingLabel(setting);
  const disabled = !canEdit || busy;

  return (
    <div className="field" key={setting.key} style={{ minWidth: 0, gap: 6 }}>
      <strong>{label}</strong>
      {setting.description ? <small className="sub">{cleanDescription(setting.description)}</small> : null}
      {setting.type === 'boolean' ? (
        <Switch checked={value === true} onChange={(next) => save(setting, next)} disabled={disabled}>
          {busy ? t('saving') : undefined}
        </Switch>
      ) : setting.type === 'enum' ? (
        <Select
          value={String(value ?? '')}
          onChange={(next) => save(setting, next === '' ? null : next)}
          options={setting.enum_values ?? []}
          disabled={disabled}
          label={label}
        />
      ) : ['integer', 'decimal', 'number'].includes(setting.type) ? (
        <NumberInput setting={setting} value={value} disabled={disabled} label={label} save={(next) => save(setting, next)} />
      ) : setting.type === 'json' ? (
        <JsonSetting
          setting={setting}
          value={value}
          roles={roles}
          rolesMessage={rolesMessage}
          disabled={disabled}
          onChange={(next) => save(setting, next)}
        />
      ) : (
        <TextInput value={value} disabled={disabled} label={label} save={(next) => save(setting, next)} />
      )}
      {!canEdit ? <small className="sub">{t('readOnly')}</small> : null}
    </div>
  );
}

export default function SeguridadView() {
  const { t } = useTranslation(NS);
  const { toast } = useApp();
  const can = useCan();
  const canView = can('settings.setting.view');
  const settings = useLoad(
    () => canView ? settingsApi.settings.list() : Promise.resolve({ data: [], meta: { total: 0 } }),
    [canView],
  );
  const [savingKey, setSavingKey] = useState<string | null>(null);
  const definitions = (settings.data?.data ?? []).filter((setting) => setting.key.startsWith('security.'));
  // Roles para el editor de "MFA por rol" (reemplaza el JSON crudo).
  const canRoles = can('identity.role.view');
  const roleList = useLoad(() => canRoles ? identityApi.roles.list() : Promise.resolve(null), [canRoles]);
  const roles = roleList.data?.data ?? [];
  const rolesMessage = !canRoles
    ? t('rolesPermission')
    : roleList.loading ? t('rolesLoading')
    : roleList.error ? t('rolesError', { error: errorText(roleList.error) })
    : t('noRoles');

  const saveSetting = async (setting: SettingDefinition, value: SettingValue) => {
    setSavingKey(setting.key);
    try {
      await settingsApi.settings.put(setting.key, { scope_type: 'global', value, version: setting.effective.version ?? undefined });
      toast(t('saved'), keyLabel(setting.key) ?? undefined);
      settings.reload();
    } catch (error) {
      toast(t('saveFailed'), messageFor(error), 'err');
      if (isProblem(error) && error.status === 409) settings.reload();
    } finally {
      setSavingKey(null);
    }
  };

  return (
    <>
      <PageHead
        crumbs={[[ t('crumbSettings'), 'ajustes' ], [ t('title'), 'seguridad' ]]}
        title={t('title')}
        sub={t('sub')}
      />
      {!canView ? (
        <Note kind="warn" icon="lock">{t('noPermission')}</Note>
      ) : settings.loading ? (
        <Skeleton rows={8} />
      ) : settings.error ? (
        <Note kind="warn" role="alert">
          {messageFor(settings.error)} <button className="btn sm" type="button" onClick={settings.reload}>{t('retry')}</button>
        </Note>
      ) : (
        <div className="seg-cols">
          {SEG_COLUMNS.map((titles, col) => (
            <div className="stack" key={col}>
              {titles.map((title) => {
                const section = SECTIONS.find((s) => s.title === title);
                if (!section) return null;
                const rows = section.keys
                  .map((key) => definitions.find((definition) => definition.key === key))
                  .filter((definition): definition is SettingDefinition => !!definition);
                return (
                  <section className="card" key={section.title} aria-label={t(section.title)}>
                    <div className="card-h">
                      <h2 className="sec"><Icon name={section.icon} size="sm" />{t(section.title)}</h2>
                      {section.desc ? <p className="sub" style={{ margin: '2px 0 0' }}>{t(section.desc)}</p> : null}
                    </div>
                    <div className="card-b">
                      {rows.length ? (
                        <div className="stack">
                          {rows.map((setting) => (
                            <SecuritySetting
                              key={setting.key}
                              setting={setting}
                              canEdit={can(setting.edit_permission)}
                              busy={savingKey === setting.key}
                              roles={roles}
                              rolesMessage={rolesMessage}
                              save={(definition, value) => void saveSetting(definition, value)}
                            />
                          ))}
                        </div>
                      ) : <p className="sub">{t('emptySection')}</p>}
                    </div>
                  </section>
                );
              })}
            </div>
          ))}
        </div>
      )}
    </>
  );
}
