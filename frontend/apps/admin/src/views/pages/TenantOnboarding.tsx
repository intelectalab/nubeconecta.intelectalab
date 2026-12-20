/**
 * Primeros pasos del inquilino (H2): checklist que aparece en el inicio mientras
 * la configuración mínima para facturar y cobrar esté incompleta. Al completarse,
 * desaparece (no molesta). Enlaza a «Datos fiscales y de cobro» y «Mi suscripción».
 */
import { useApp } from '../../app/context';
import { Icon } from '../../components/Icon';
import { Skeleton } from '../../components/ui';
import { useCan, useLoad } from './clientes/shared';
import { hub } from '../../auth/client';

const PLACEHOLDER_TAX_IDS = new Set(['', 'POR-COMPLETAR', 'POR COMPLETAR']);

export default function TenantOnboarding() {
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
    { done: hasFiscal, title: 'Completa tus datos fiscales', text: 'Registra tu RUC y la razón social con la que emitirás comprobantes.', route: 'identidad' as const },
    { done: hasBank, title: 'Agrega una cuenta bancaria', text: 'Para que tus clientes sepan dónde pagarte.', route: 'identidad' as const },
    { done: hasSeries, title: 'Crea una serie de comprobante', text: 'Por ejemplo F001 para facturas o B001 para boletas.', route: 'identidad' as const },
  ];
  const pending = steps.filter((s) => !s.done).length;
  if (pending === 0) return null; // todo listo: no estorbar

  return (
    <section className="card" style={{ marginBottom: 16, borderLeft: '4px solid var(--primary, #2563eb)' }}>
      <div className="card-h" style={{ display: 'flex', alignItems: 'center', justifyContent: 'space-between' }}>
        <span><Icon name="rocket" size="sm" /> Primeros pasos para empezar a facturar</span>
        <span className="muted sm">{pending} {pending === 1 ? 'pendiente' : 'pendientes'}</span>
      </div>
      <div className="card-b" style={{ display: 'grid', gap: 10 }}>
        {steps.map((s, i) => (
          <div key={i} style={{ display: 'flex', alignItems: 'center', gap: 12 }}>
            <span aria-hidden="true" style={{ color: s.done ? 'var(--ok, #16a34a)' : 'var(--muted, #9ca3af)', fontWeight: 700, minWidth: 18 }}>{s.done ? '✓' : '○'}</span>
            <div style={{ flex: 1 }}>
              <div style={{ fontWeight: 600, textDecoration: s.done ? 'line-through' : 'none', opacity: s.done ? 0.6 : 1 }}>{s.title}</div>
              {!s.done ? <div className="muted sm">{s.text}</div> : null}
            </div>
            {!s.done ? <button className="btn sm primary" type="button" onClick={() => navigate(s.route)}>Hacerlo</button> : null}
          </div>
        ))}
        <div className="muted sm" style={{ marginTop: 4 }}>Cuando completes estos pasos, este aviso desaparecerá.</div>
      </div>
    </section>
  );
}
