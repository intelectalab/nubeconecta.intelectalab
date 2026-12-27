/**
 * Vista «wp» (#wp) — WordPress y shortcodes (prototipo vWp, l.2472-2518, y
 * ampliación [hub_whois]/[hub_servidores], l.3256-3280).
 * Parámetros: #wp/<pestaña> o #wp/generador/<shortcode>.
 */
import { useEffect, useState } from 'react';
import { useTranslation } from 'react-i18next';
import i18n from '../../i18n';
import { useApp } from '../../app/context';
import type { ViewProps } from '../../app/routes';
import { useViewState } from '../../app/storage';
import { PageHead, Tabs } from '../../components/ui';
import { SCDEF, type BrandId } from '../../data';
import WpSitios from './web-config/WpSitios';
import WpGenerador from './web-config/WpGenerador';
import WpPlantillas from './web-config/WpPlantillas';
import WpInstalaciones from './web-config/WpInstalaciones';
import WpWidget from './web-config/WpWidget';
import WpFormularios from './web-config/WpFormularios';
import { WpContacto, WpLegales } from './web-config/WpContactoLegales';
import type { ScVals } from './web-config/wpData';

const NS = 'wp-view';
i18n.addResourceBundle('es', NS, {
  sub: 'Conecta tu sitio web y genera los bloques que muestran datos del sistema (planes, precios, formularios) en tus páginas.',
  sections: 'Secciones de WordPress',
  tabs: {
    sitios: 'Sitios conectados',
    plantillas: 'Plantillas de sitio',
    instalaciones: 'Instalar plantilla',
    generador: 'Generador de bloques',
    widget: 'Widget embebible',
    formularios: 'Formularios',
    contacto: 'Contacto por marca',
    legales: 'Documentos legales',
  },
}, true, true);
i18n.addResourceBundle('en', NS, {
  sub: 'Connect your website and generate the blocks that show system data (plans, prices, forms) on your pages.',
  sections: 'WordPress sections',
  tabs: {
    sitios: 'Connected sites',
    plantillas: 'Site templates',
    instalaciones: 'Install template',
    generador: 'Block generator',
    widget: 'Embeddable widget',
    formularios: 'Forms',
    contacto: 'Contact by brand',
    legales: 'Legal documents',
  },
}, true, true);

type Tab = 'sitios' | 'plantillas' | 'instalaciones' | 'generador' | 'widget' | 'formularios' | 'contacto' | 'legales';
const TABS: Tab[] = ['sitios', 'plantillas', 'instalaciones', 'generador', 'widget', 'formularios', 'contacto', 'legales'];

export default function WpView({ param }: ViewProps) {
  const { t } = useTranslation(NS);
  const { t: tc } = useTranslation();
  const { brand } = useApp();
  const gb: BrandId = brand === 'all' ? 'nc' : brand;
  const [tab, setTab] = useViewState<Tab>('wp.tab', 'sitios');
  const [scName, setScName] = useViewState('wp.scName', 'hub_planes');
  const [scVals, setScVals] = useViewState<ScVals>('wp.scVals', {});
  const [scBrand, setScBrand] = useViewState<BrandId>('wp.scBrand', gb);
  const [, setCtBrand] = useViewState<BrandId>('wp.ctBrand', gb);

  /* Parámetro de ruta: pestaña o generador/<shortcode> */
  useEffect(() => {
    if (!param) return;
    const [t, sc] = param.split('/');
    if ((TABS as string[]).includes(t)) setTab(t as Tab);
    if (t === 'generador' && sc && SCDEF[sc]) setScName(sc);
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [param]);
  /* El filtro global de marca fija la marca de las pestañas por marca */
  useEffect(() => {
    if (brand === 'all') return;
    setScBrand(brand);
    setCtBrand(brand);
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [brand]);

  const [nSites, setNSites] = useState<number | null>(null);
  return (
    <>
      <PageHead
        crumbs={[[tc('nav.groups.Web'), 'wp'], [tc('nav.routes.wp'), 'wp']]}
        title={tc('nav.routes.wp')}
        sub={t('sub')}
      />
      <section className="card">
        <Tabs<Tab>
          label={t('sections')}
          value={tab}
          onChange={setTab}
          tabs={[
            { id: 'sitios', label: t('tabs.sitios'), count: nSites ?? undefined },
            { id: 'plantillas', label: t('tabs.plantillas') },
            { id: 'instalaciones', label: t('tabs.instalaciones') },
            { id: 'generador', label: t('tabs.generador'), count: Object.keys(SCDEF).length },
            { id: 'widget', label: t('tabs.widget') },
            { id: 'formularios', label: t('tabs.formularios') },
            { id: 'contacto', label: t('tabs.contacto') },
            { id: 'legales', label: t('tabs.legales') },
          ]}
        />
        <div role="tabpanel" aria-label={t(`tabs.${tab}`)}>
          {tab === 'sitios' ? <WpSitios onCount={setNSites} /> : null}
          {tab === 'plantillas' ? <WpPlantillas /> : null}
          {tab === 'instalaciones' ? <WpInstalaciones /> : null}
          {tab === 'generador' ? <WpGenerador name={scName} setName={setScName} vals={scVals} setVals={setScVals} brand={scBrand} setBrand={setScBrand} /> : null}
          {tab === 'widget' ? <WpWidget /> : null}
          {tab === 'formularios' ? <WpFormularios /> : null}
          {tab === 'contacto' ? <WpContacto /> : null}
          {tab === 'legales' ? <WpLegales /> : null}
        </div>
      </section>
    </>
  );
}
