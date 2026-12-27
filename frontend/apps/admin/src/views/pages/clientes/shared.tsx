/**
 * Utilidades comunes de las vistas de clientes conectadas al backend (M-CUS).
 */
import { useCallback, useEffect, useRef, useState } from 'react';
import { isProblem, type BrandSummary, type ContactRole, type Customer, type CustomerStatus, type CustomerType, type TaxIdType } from '@hub/api';
import i18n from '../../../i18n';
import { useSession } from '../../../auth/session';
import { hub, DEMO_MODE } from '../../../auth/client';

// i18n de las utilidades que devuelven texto (errorText, auditActionLabel). Los textos
// visibles se guardan como claves `shared:*` y se resuelven con el idioma actual.
i18n.addResourceBundle('es', 'shared', {
  err: {
    versionConflict: 'Otra persona modificó este registro. Recargue para ver la versión actual.',
    forbidden: 'No tiene permiso para esta acción.',
    unexpected: 'Ocurrió un error inesperado.',
  },
  customerStatus: { active: 'Activo', inactive: 'Inactivo' },
  customerType: { company: 'Empresa', individual: 'Persona natural' },
  taxId: { ruc: 'RUC', dni: 'DNI', ce: 'Carné de extranjería', passport: 'Pasaporte', foreign_tax_id: 'ID fiscal extranjero', other: 'Otro' },
  contactRole: { billing: 'Facturación', administrative: 'Administrativo', technical: 'Técnico', authorized: 'Autorizado' },
  country: { PE: 'Perú', CL: 'Chile', CO: 'Colombia', EC: 'Ecuador', BO: 'Bolivia', AR: 'Argentina', MX: 'México', US: 'Estados Unidos', ES: 'España' },
  actor: { user: 'Usuario', system: 'Sistema', connector: 'Conector', plugin: 'Plugin', customer: 'Cliente' },
  docAbbr: 'Doc.',
  auditEntity: {
    customer: 'Cliente', contact: 'Contacto', customer_note: 'Nota', communication_consent: 'Consentimiento', order: 'Pedido', service: 'Servicio',
    invoice: 'Comprobante', payment: 'Pago', payment_checkout: 'Pago con tarjeta', subscription: 'Suscripción',
  },
  auditVerb: {
    created: 'creado', updated: 'actualizado', deleted: 'eliminado', restored: 'restaurado', merged: 'fusionado', exported: 'exportado',
    approved: 'aprobado', cancelled: 'anulado', activated: 'activado', suspended: 'suspendido', reactivated: 'reactivado', renewed: 'renovado',
    drafted: 'en borrador', issued: 'emitido', voided: 'anulado', discarded: 'descartado', paid: 'pagado', reported: 'reportado', validated: 'validado',
    rejected: 'rechazado', recorded: 'registrado', balance_updated: 'saldo actualizado', einvoice_accepted: 'aceptado por SUNAT', einvoice_rejected: 'rechazado por SUNAT',
    portal_access_granted: 'acceso al portal concedido', portal_access_revoked: 'acceso al portal retirado', portal_invitation_resent: 'invitación reenviada',
    personal_data_exported: 'datos personales exportados', personal_data_erased: 'datos personales eliminados', cancel_skipped: 'no se pudo anular',
  },
}, true, true);
i18n.addResourceBundle('en', 'shared', {
  err: {
    versionConflict: 'Someone else changed this record. Reload to see the current version.',
    forbidden: 'You do not have permission for this action.',
    unexpected: 'An unexpected error occurred.',
  },
  customerStatus: { active: 'Active', inactive: 'Inactive' },
  customerType: { company: 'Company', individual: 'Individual' },
  taxId: { ruc: 'RUC', dni: 'DNI', ce: 'Foreign ID card', passport: 'Passport', foreign_tax_id: 'Foreign tax ID', other: 'Other' },
  contactRole: { billing: 'Billing', administrative: 'Administrative', technical: 'Technical', authorized: 'Authorized' },
  country: { PE: 'Peru', CL: 'Chile', CO: 'Colombia', EC: 'Ecuador', BO: 'Bolivia', AR: 'Argentina', MX: 'Mexico', US: 'United States', ES: 'Spain' },
  actor: { user: 'User', system: 'System', connector: 'Connector', plugin: 'Plugin', customer: 'Customer' },
  docAbbr: 'Doc.',
  auditEntity: {
    customer: 'Customer', contact: 'Contact', customer_note: 'Note', communication_consent: 'Consent', order: 'Order', service: 'Service',
    invoice: 'Invoice', payment: 'Payment', payment_checkout: 'Card payment', subscription: 'Subscription',
  },
  auditVerb: {
    created: 'created', updated: 'updated', deleted: 'deleted', restored: 'restored', merged: 'merged', exported: 'exported',
    approved: 'approved', cancelled: 'cancelled', activated: 'activated', suspended: 'suspended', reactivated: 'reactivated', renewed: 'renewed',
    drafted: 'drafted', issued: 'issued', voided: 'voided', discarded: 'discarded', paid: 'paid', reported: 'reported', validated: 'validated',
    rejected: 'rejected', recorded: 'recorded', balance_updated: 'balance updated', einvoice_accepted: 'accepted by SUNAT', einvoice_rejected: 'rejected by SUNAT',
    portal_access_granted: 'portal access granted', portal_access_revoked: 'portal access revoked', portal_invitation_resent: 'invitation resent',
    personal_data_exported: 'personal data exported', personal_data_erased: 'personal data erased', cancel_skipped: 'could not cancel',
  },
}, true, true);

export const customersApi = hub.customers;

/** true cuando las vistas de clientes usan el backend real (no el modo demo). */
export const LIVE = !DEMO_MODE;

export const isUuid = (s: string | null | undefined): s is string => !!s && /^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/i.test(s);

/** Permisos efectivos de /me. */
export function useCan(): (perm: string) => boolean {
  const { user } = useSession();
  return useCallback((perm: string) => user.permissions.includes(perm), [user.permissions]);
}

/** Etiquetas traducidas al idioma actual (claves `shared:*`). */
export const statusLabel = (s: CustomerStatus): string => i18n.t(`shared:customerStatus.${s}`);
export const typeLabel = (t: CustomerType): string => i18n.t(`shared:customerType.${t}`);
export const taxLabel = (t: TaxIdType): string => i18n.t(`shared:taxId.${t}`);
export const roleLabel = (r: ContactRole): string => i18n.t(`shared:contactRole.${r}`);
/** Opciones [valor, etiqueta] de tipo de cliente, para selectores. */
export const typeOptions = (): [string, string][] => (['company', 'individual'] as CustomerType[]).map((t) => [t, typeLabel(t)]);

/** Países frecuentes (ISO 3166-1 alfa-2). El backend acepta cualquier código de 2 letras. */
const COUNTRY_CODES = ['PE', 'CL', 'CO', 'EC', 'BO', 'AR', 'MX', 'US', 'ES'];
export const countryName = (code: string): string => (i18n.exists(`shared:country.${code}`) ? i18n.t(`shared:country.${code}`) : code);
/** Opciones [código, nombre traducido] de país, para selectores. */
export const countryOptions = (): [string, string][] => COUNTRY_CODES.map((c) => [c, countryName(c)]);

export const actorLabel = (a: string): string => (i18n.exists(`shared:actor.${a}`) ? i18n.t(`shared:actor.${a}`) : a);

export const docOf = (c: Pick<Customer, 'tax_id_type' | 'tax_id'>) => (c.tax_id ? `${c.tax_id_type ? taxLabel(c.tax_id_type) : i18n.t('shared:docAbbr')} ${c.tax_id}` : '—');
export const displayName = (c: Pick<Customer, 'trade_name' | 'legal_name'>) => c.trade_name || c.legal_name;

const MONEY: Record<string, Intl.NumberFormat> = {
  PEN: new Intl.NumberFormat('es-PE', { style: 'currency', currency: 'PEN' }),
  USD: new Intl.NumberFormat('es-PE', { style: 'currency', currency: 'USD' }),
};
/** Importe en unidades menores (céntimos) → texto. */
export const moneyMinor = (minor: number, cur: string) => (MONEY[cur] ?? MONEY.PEN).format(minor / 100);

const DT = new Intl.DateTimeFormat('es-PE', { dateStyle: 'medium', timeStyle: 'short' });
const D = new Intl.DateTimeFormat('es-PE', { dateStyle: 'medium' });
export const fDateTime = (iso: string | null | undefined) => (iso ? DT.format(new Date(iso)) : '—');
/**
 * Una fecha sin hora (YYYY-MM-DD) se interpreta como día calendario local, no como
 * medianoche UTC: así no se corre un día en husos negativos (p. ej. Lima, UTC-5).
 * Los timestamps completos (con hora) se formatean tal cual.
 */
export const fDate = (iso: string | null | undefined) => {
  if (!iso) return '—';
  const m = /^(\d{4})-(\d{2})-(\d{2})$/.exec(iso);
  const d = m ? new Date(Number(m[1]), Number(m[2]) - 1, Number(m[3])) : new Date(iso);
  return D.format(d);
};

/** Etiqueta de una acción de auditoría (entidad + verbo), traducida al idioma actual. */
export const auditActionLabel = (action: string) => {
  const i = action.indexOf('.');
  if (i < 0) return action;
  const entityKey = `shared:auditEntity.${action.slice(0, i)}`;
  const verbKey = `shared:auditVerb.${action.slice(i + 1)}`;
  return i18n.exists(entityKey) && i18n.exists(verbKey) ? `${i18n.t(entityKey)} ${i18n.t(verbKey)}` : action;
};

/** Mensaje legible para un error de la API (RFC 9457) o de red. */
export function errorText(e: unknown): string {
  if (isProblem(e)) {
    if (e.code === 'version_conflict') return i18n.t('shared:err.versionConflict');
    if (e.status === 403) return i18n.t('shared:err.forbidden');
    return e.userMessage;
  }
  return i18n.t('shared:err.unexpected');
}

/** Errores de validación 422 por campo (`errors` de RFC 9457). */
export function fieldErrors(e: unknown): Record<string, string> {
  if (!isProblem(e)) return {};
  const out: Record<string, string> = {};
  for (const [k, v] of Object.entries(e.errors)) if (v[0]) out[k] = v[0];
  return out;
}

export interface Loadable<T> {
  data: T | null;
  error: unknown;
  loading: boolean;
  reload: () => void;
  setData: (d: T) => void;
}

/** Carga asíncrona con cancelación al desmontar o cambiar `deps`. */
export function useLoad<T>(fn: () => Promise<T>, deps: unknown[]): Loadable<T> {
  const [data, setData] = useState<T | null>(null);
  const [error, setError] = useState<unknown>(null);
  const [loading, setLoading] = useState(true);
  const [tick, setTick] = useState(0);
  const fnRef = useRef(fn);
  fnRef.current = fn;
  useEffect(() => {
    let alive = true;
    setLoading(true);
    setError(null);
    fnRef.current().then(
      (d) => {
        if (alive) {
          setData(d);
          setLoading(false);
        }
      },
      (e: unknown) => {
        if (alive) {
          setError(e);
          setLoading(false);
        }
      },
    );
    return () => {
      alive = false;
    };
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [...deps, tick]);
  return { data, error, loading, reload: () => setTick((t) => t + 1), setData };
}

/** Marcas y responsables para selectores; si falta el permiso, listas vacías. */
export function useLookups(): { brands: BrandSummary[]; staff: { id: string; name: string }[] } {
  const can = useCan();
  const canBrands = can('brands.brand.view');
  const canUsers = can('identity.user.view');
  const brands = useLoad(() => (canBrands ? customersApi.brands() : Promise.resolve([])), [canBrands]);
  const staff = useLoad(() => (canUsers ? customersApi.staff() : Promise.resolve([])), [canUsers]);
  return { brands: brands.data ?? [], staff: staff.data ?? [] };
}

export function downloadBlob(blob: Blob, name: string) {
  const url = URL.createObjectURL(blob);
  const a = document.createElement('a');
  a.href = url;
  a.download = name;
  document.body.appendChild(a);
  a.click();
  a.remove();
  setTimeout(() => URL.revokeObjectURL(url), 1000);
}
