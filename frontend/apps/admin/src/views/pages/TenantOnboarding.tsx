/**
 * Primeros pasos del inquilino (H2): checklist que aparece en el inicio mientras
 * la configuración mínima para facturar y cobrar esté incompleta. Al completarse,
 * desaparece (no molesta). Enlaza a «Datos fiscales y de cobro» y «Mi suscripción».
 */
import { useTranslation } from 'react-i18next';
import i18n from '../../i18n';
import { useApp } from '../../app/context';
import { Icon } from '../../components/Icon';
import { Skeleton } from '../../components/ui';
import { useCan, useLoad } from './clientes/shared';
import { hub } from '../../auth/client';

const NS = 'tenant-onboarding';
i18n.addResourceBundle('es', NS, {
  fiscalTitle: 'Completa tus datos fiscales',
  fiscalText: 'Registra tu RUC y la razón social con la que emitirás comprobantes.',
  bankTitle: 'Agrega una cuenta bancaria',
  bankText: 'Para que tus clientes sepan dónde pagarte.',
  seriesTitle: 'Crea una serie de comprobante',
  seriesText: 'Por ejemplo F001 para facturas o B001 para boletas.',
  heading: 'Primeros pasos para empezar a facturar',
  pending_one: '{{count}} pendiente',
  pending_other: '{{count}} pendientes',
  doIt: 'Hacerlo',
  footer: 'Cuando completes estos pasos, este aviso desaparecerá.',
});
i18n.addResourceBundle('en', NS, {
  fiscalTitle: 'Complete your tax details',
  fiscalText: 'Register your RUC (tax ID) and the legal name you will issue documents with.',
  bankTitle: 'Add a bank account',
  bankText: 'So your customers know where to pay you.',
  seriesTitle: 'Create a document series',
  seriesText: 'For example F001 for invoices or B001 for receipts.',
  heading: 'First steps to start invoicing',
  pending_one: '{{count}} pending',
  pending_other: '{{count}} pending',
  doIt: 'Do it',
  footer: 'Once you complete these steps, this notice will disappear.',
});

const PLACEHOLDER_TAX_IDS = new Set(['', 'POR-COMPLETAR', 'POR COMPLETAR']);

export default function TenantOnboarding() {
  const { t } = useTranslation(NS);
  const { navigate } = useApp();
  const can = useCan();
  const canFiscal = can('brands.legal_entity.view');

  const entities = useLoad(() => canFiscal ? hub.brands.legalEntities.list({ size: 100 }) : Promise.resolve(null), []);
  const banks = useLoad(() => canFiscal ? hub.brands.bankAccounts.list({ size: 100 }) : Promise.resolve(null), []);
  const series = useLoad(() => canFiscal ? hub.brands.documentSeries.list({ size: 100 }) : Promise.resolve(null), []);

  if (!canFiscal) return null;
  const loading = entities.loading || banks.loading || series.loading;
  if (loading) return <section className="card" style={{ marginBottom: 16 }}><div className="card-b"><Skeleton variant="table" rows={2} /></div></section>;
  // Ante un error de carga no mostramos el checklist (evita falsos «pendiente»).
  if (entities.error || banks.error || series.error) return null;

  const ents = entities.data?.data ?? [];
  const hasFiscal = ents.some((e) => !PLACEHOLDER_TAX_IDS.has((e.tax_id ?? '').trim().toUpperCase()));
  const hasBank = (banks.data?.data ?? []).some((b) => b.is_active);
  const hasSeries = (series.data?.data ?? []).some((s) => s.is_active);

  const steps = [
    { done: hasFiscal, title: t('fiscalTitle'), text: t('fiscalText'), route: 'identidad' as const },
    { done: hasBank, title: t('bankTitle'), text: t('bankText'), route: 'identidad' as const },
    { done: hasSeries, title: t('seriesTitle'), text: t('seriesText'), route: 'identidad' as const },
  ];
  const pending = steps.filter((s) => !s.done).length;
  if (pending === 0) return null; // todo listo: no estorbar

  return (
    <section className="card" style={{ marginBottom: 16, borderLeft: '4px solid var(--primary, #2563eb)' }}>
      <div className="card-h" style={{ display: 'flex', alignItems: 'center', justifyContent: 'space-between' }}>
        <span><Icon name="rocket" size="sm" /> {t('heading')}</span>
        <span className="muted sm">{t('pending', { count: pending })}</span>
      </div>
      <div className="card-b" style={{ display: 'grid', gap: 10 }}>
        {steps.map((s, i) => (
          <div key={i} style={{ display: 'flex', alignItems: 'center', gap: 12 }}>
            <span aria-hidden="true" style={{ color: s.done ? 'var(--ok, #16a34a)' : 'var(--muted, #9ca3af)', fontWeight: 700, minWidth: 18 }}>{s.done ? '✓' : '○'}</span>
            <div style={{ flex: 1 }}>
              <div style={{ fontWeight: 600, textDecoration: s.done ? 'line-through' : 'none', opacity: s.done ? 0.6 : 1 }}>{s.title}</div>
              {!s.done ? <div className="muted sm">{s.text}</div> : null}
            </div>
            {!s.done ? <button className="btn sm primary" type="button" onClick={() => navigate(s.route)}>{t('doIt')}</button> : null}
          </div>
        ))}
        <div className="muted sm" style={{ marginTop: 4 }}>{t('footer')}</div>
      </div>
    </section>
  );
}
