/**
 * Vista «servicios» (#servicios[/<uuid>]) — servicios contratados (M-SRV, franja MVP).
 * Con backend usa la API real (servicios/ServiceList); en modo demo (VITE_DEMO=1)
 * no hay datos de servicios fuera de la ficha del cliente.
 */
import { useTranslation } from 'react-i18next';
import i18n from '../../i18n';
import type { ViewProps } from '../../app/routes';
import { EmptyState, PageHead } from '../../components/ui';
import { LIVE } from './clientes/shared';
import ServiceList from './servicios/ServiceList';

const NS = 'servicios-view';
i18n.addResourceBundle('es', NS, {
  sub: 'Servicios contratados por los clientes.',
  demoTitle: 'Modo demostración',
  demoText: 'Los servicios de ejemplo se ven en la ficha de cada cliente (pestaña Servicios).',
}, true, true);
i18n.addResourceBundle('en', NS, {
  sub: 'Services contracted by customers.',
  demoTitle: 'Demo mode',
  demoText: 'Sample services are shown on each customer’s record (Services tab).',
}, true, true);

export default function ServiciosView({ param }: ViewProps) {
  const { t } = useTranslation(NS);
  const { t: tc } = useTranslation();
  if (LIVE) return <ServiceList param={param} />;
  return (
    <>
      <PageHead crumbs={[[tc('nav.groups.Operación'), 'servicios'], [tc('nav.routes.servicios')]]} title={tc('nav.routes.servicios')} sub={t('sub')} />
      <section className="card">
        <EmptyState title={t('demoTitle')} text={t('demoText')} />
      </section>
    </>
  );
}
