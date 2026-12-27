/** Selectores compartidos por los formularios de alta y edición de dominios. */
import { useTranslation } from 'react-i18next';
import i18n from '../../../i18n';
import type { ReactNode } from 'react';
import { CustomerSearch } from '../clientes/CustomerSearch';
import type { useRegistrarAccounts } from './shared';

const NS = 'domain-fields';
i18n.addResourceBundle('es', NS, {
  registrar: 'Registrador',
  loading: 'Cargando…',
  denied: 'No disponible (sin permiso)',
  none: 'Sin registrador',
  current: '(registrador actual)',
});
i18n.addResourceBundle('en', NS, {
  registrar: 'Registrar',
  loading: 'Loading…',
  denied: 'Not available (no permission)',
  none: 'No registrar',
  current: '(current registrar)',
});

export function CustomerField({ value, onChange, disabled, error }: { value: string; onChange: (v: string) => void; disabled?: boolean; error?: ReactNode }) {
  return <CustomerSearch value={value} onChange={(id) => onChange(id ?? '')} disabled={disabled} error={error} />;
}

export function RegistrarField({ value, onChange, registrars, error }: { value: string; onChange: (v: string) => void; registrars: ReturnType<typeof useRegistrarAccounts>; error?: ReactNode }) {
  const { t } = useTranslation(NS);
  return (
    <label className="field">{t('registrar')}
      <select className="select" value={value} disabled={registrars.denied} onChange={(e) => onChange(e.target.value)}>
        <option value="">{registrars.loading ? t('loading') : registrars.denied ? t('denied') : t('none')}</option>
        {value && !registrars.loading && !registrars.options.some((o) => o.id === value) ? <option value={value}>{t('current')}</option> : null}
        {registrars.options.map((o) => <option key={o.id} value={o.id}>{o.label}</option>)}
      </select>
      {error}
    </label>
  );
}
