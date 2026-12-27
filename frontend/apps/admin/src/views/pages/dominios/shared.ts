/** Utilidades de las vistas de dominios conectadas al backend (M-DOM). */
import i18n from '../../../i18n';
import { useEffect, useState } from 'react';
import type { DomainContactRole, DomainHolder, DomainStatus } from '@hub/api';
import { hub } from '../../../auth/client';

export const domainsApi = hub.domains;

const NS = 'dominios-shared';
i18n.addResourceBundle('es', NS, {
  holder_company: 'Empresa',
  holder_customer: 'Cliente',
  status_active: 'Activo',
  status_expired: 'Vencido',
  status_redemption: 'En redención',
  status_pending_transfer: 'Transferencia pendiente',
  status_transferred_out: 'Transferido',
  status_not_found: 'No encontrado',
  role_registrant: 'Titular (registrant)',
  role_admin: 'Administrativo',
  role_tech: 'Técnico',
  role_billing: 'Facturación',
});
i18n.addResourceBundle('en', NS, {
  holder_company: 'Company',
  holder_customer: 'Customer',
  status_active: 'Active',
  status_expired: 'Expired',
  status_redemption: 'In redemption',
  status_pending_transfer: 'Pending transfer',
  status_transferred_out: 'Transferred out',
  status_not_found: 'Not found',
  role_registrant: 'Registrant',
  role_admin: 'Administrative',
  role_tech: 'Technical',
  role_billing: 'Billing',
});

export const holderLabel = (): Record<DomainHolder, string> => ({
  company: i18n.t(`${NS}:holder_company`),
  customer: i18n.t(`${NS}:holder_customer`),
});
export const domainStatusLabel = (): Record<DomainStatus, string> => ({
  active: i18n.t(`${NS}:status_active`),
  expired: i18n.t(`${NS}:status_expired`),
  redemption: i18n.t(`${NS}:status_redemption`),
  pending_transfer: i18n.t(`${NS}:status_pending_transfer`),
  transferred_out: i18n.t(`${NS}:status_transferred_out`),
  not_found: i18n.t(`${NS}:status_not_found`),
});
export const contactRoleLabel = (): Record<DomainContactRole, string> => ({
  registrant: i18n.t(`${NS}:role_registrant`),
  admin: i18n.t(`${NS}:role_admin`),
  tech: i18n.t(`${NS}:role_tech`),
  billing: i18n.t(`${NS}:role_billing`),
});

export interface RegistrarOption { id: string; label: string }

/** Cuentas de proveedores de tipo registrador (para selectores). `denied` = sin permiso o sin endpoint accesible. */
export function useRegistrarAccounts(): { options: RegistrarOption[]; loading: boolean; denied: boolean } {
  const [state, setState] = useState<{ options: RegistrarOption[]; loading: boolean; denied: boolean }>({ options: [], loading: true, denied: false });
  useEffect(() => {
    let alive = true;
    hub.providers
      .list({ filter: { type: 'registrar' }, size: 100 })
      .then(async (page) => {
        const groups = await Promise.all(page.data.map((p) => hub.providers.accounts(p.id, { size: 100 }).then((a) => a.data.map((acc): RegistrarOption => ({ id: acc.id, label: `${p.name} · ${acc.label}` })))));
        if (alive) setState({ options: groups.flat(), loading: false, denied: false });
      })
      .catch(() => {
        if (alive) setState({ options: [], loading: false, denied: true });
      });
    return () => {
      alive = false;
    };
  }, []);
  return state;
}

const DAY = new Intl.DateTimeFormat('es-PE', { dateStyle: 'medium' });
/** Fecha YYYY-MM-DD → texto local (sin desfase de zona horaria). */
export const fDay = (s: string | null | undefined): string => {
  if (!s) return '—';
  const m = /^(\d{4})-(\d{2})-(\d{2})/.exec(s);
  return m ? DAY.format(new Date(Number(m[1]), Number(m[2]) - 1, Number(m[3]))) : s;
};
