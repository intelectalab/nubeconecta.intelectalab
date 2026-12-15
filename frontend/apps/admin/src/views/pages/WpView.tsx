/**
 * Vista «wp» (#wp) — WordPress y shortcodes (prototipo vWp, l.2472-2518, y
 * ampliación [hub_whois]/[hub_servidores], l.3256-3280).
 * Parámetros: #wp/<pestaña> o #wp/generador/<shortcode>.
 */
import { useEffect, useState } from 'react';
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

type Tab = 'sitios' | 'plantillas' | 'instalaciones' | 'generador' | 'widget' | 'formularios' | 'contacto' | 'legales';
const TABS: Tab[] = ['sitios', 'plantillas', 'instalaciones', 'generador', 'widget', 'formularios', 'contacto', 'legales'];
const TAB_LABEL: Record<Tab, string> = { widget: 'Widget embebible', sitios: 'Sitios conectados', plantillas: 'Plantillas de sitio', instalaciones: 'Instalar plantilla', generador: 'Generador de bloques', formularios: 'Formularios', contacto: 'Contacto por marca', legales: 'Documentos legales' };

export default function WpView({ param }: ViewProps) {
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
        crumbs={[['Web', 'wp'], ['Tu web', 'wp']]}
        title="Tu web"
        sub="Conecta tu sitio web y genera los bloques que muestran datos del sistema (planes, precios, formularios) en tus páginas."
      />
      <section className="card">
        <Tabs<Tab>
          label="Secciones de WordPress"
          value={tab}
          onChange={setTab}
          tabs={[
            { id: 'sitios', label: 'Sitios conectados', count: nSites ?? undefined },
            { id: 'plantillas', label: 'Plantillas de sitio' },
            { id: 'instalaciones', label: 'Instalar plantilla' },
            { id: 'generador', label: 'Generador de bloques', count: Object.keys(SCDEF).length },
            { id: 'widget', label: 'Widget embebible' },
            { id: 'formularios', label: 'Formularios' },
            { id: 'contacto', label: 'Contacto por marca' },
            { id: 'legales', label: 'Documentos legales' },
          ]}
        />
        <div role="tabpanel" aria-label={TAB_LABEL[tab]}>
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
