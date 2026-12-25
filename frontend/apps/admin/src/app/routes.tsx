/**
 * Registro de rutas -> componente de vista. Cada vista vive en
 * src/views/pages/<Nombre>View.tsx con `export default function XView(props: ViewProps)`.
 * Se cargan con React.lazy (code-splitting por ruta).
 * Los metadatos (título, grupo, icono, padre, oculta) están en ./routeMeta.ts.
 */
import { lazy, type ComponentType, type LazyExoticComponent } from 'react';
import type { RouteId } from './routeMeta';
const InicioView = lazy(() => import('../views/pages/InicioView'));
const HerramientasView = lazy(() => import('../views/pages/HerramientasView'));
const WhoisView = lazy(() => import('../views/pages/WhoisView'));
const KpiView = lazy(() => import('../views/pages/KpiView'));
const KpiDetalleView = lazy(() => import('../views/pages/KpiDetalleView'));
const ClientesView = lazy(() => import('../views/pages/ClientesView'));
const ClienteView = lazy(() => import('../views/pages/ClienteView'));
const DominiosView = lazy(() => import('../views/pages/DominiosView'));
const PedidosView = lazy(() => import('../views/pages/PedidosView'));
const ServiciosView = lazy(() => import('../views/pages/ServiciosView'));
const SolicitudesServicioView = lazy(() => import('../views/pages/SolicitudesServicioView'));
const MacrosView = lazy(() => import('../views/pages/MacrosView'));
const TareasView = lazy(() => import('../views/pages/TareasView'));
const CrmView = lazy(() => import('../views/pages/CrmView'));
const SolicitudesView = lazy(() => import('../views/pages/SolicitudesView'));
const CotizacionesView = lazy(() => import('../views/pages/CotizacionesView'));
const ProyectosView = lazy(() => import('../views/pages/ProyectosView'));
const BibliotecaCondicionesView = lazy(() => import('../views/pages/BibliotecaCondicionesView'));
const ContratosView = lazy(() => import('../views/pages/ContratosView'));
const VentasEnLineaView = lazy(() => import('../views/pages/VentasEnLineaView'));
const CatalogoView = lazy(() => import('../views/pages/CatalogoView'));
const CobranzaView = lazy(() => import('../views/pages/CobranzaView'));
const FacturasView = lazy(() => import('../views/pages/FacturasView'));
const ConciliacionView = lazy(() => import('../views/pages/ConciliacionView'));
const ReportesView = lazy(() => import('../views/pages/ReportesView'));
const TicketsView = lazy(() => import('../views/pages/TicketsView'));
const ReclamosView = lazy(() => import('../views/pages/ReclamosView'));
const PrivacidadView = lazy(() => import('../views/pages/PrivacidadView'));
const AyudaView = lazy(() => import('../views/pages/AyudaView'));
const BlogView = lazy(() => import('../views/pages/BlogView'));
const InfraView = lazy(() => import('../views/pages/InfraView'));
const MonitoreoView = lazy(() => import('../views/pages/MonitoreoView'));
const AlertasView = lazy(() => import('../views/pages/AlertasView'));
const ProveedoresView = lazy(() => import('../views/pages/ProveedoresView'));
const CloudView = lazy(() => import('../views/pages/CloudView'));
const CorreoView = lazy(() => import('../views/pages/CorreoView'));
const BovedaView = lazy(() => import('../views/pages/BovedaView'));
const RespaldosView = lazy(() => import('../views/pages/RespaldosView'));
const WpView = lazy(() => import('../views/pages/WpView'));
const MiSitioView = lazy(() => import('../views/pages/MiSitioView'));
const PlataformaView = lazy(() => import('../views/pages/PlataformaView'));
const TenantView = lazy(() => import('../views/pages/TenantView'));
const MiSuscripcionView = lazy(() => import('../views/pages/MiSuscripcionView'));
const MiSoporteView = lazy(() => import('../views/pages/MiSoporteView'));
const MiDominiosView = lazy(() => import('../views/pages/MiDominiosView'));
const AjustesView = lazy(() => import('../views/pages/AjustesView'));
const IdentidadFiscalView = lazy(() => import('../views/pages/IdentidadFiscalView'));
const MigracionesView = lazy(() => import('../views/pages/MigracionesView'));
const AparienciaView = lazy(() => import('../views/pages/AparienciaView'));
const AccesoPortalView = lazy(() => import('../views/pages/AccesoPortalView'));
const PlantillasView = lazy(() => import('../views/pages/PlantillasView'));
const SeguridadView = lazy(() => import('../views/pages/SeguridadView'));
const RolesView = lazy(() => import('../views/pages/RolesView'));
const TokensApiView = lazy(() => import('../views/pages/TokensApiView'));
const WebhooksView = lazy(() => import('../views/pages/WebhooksView'));
const ActividadView = lazy(() => import('../views/pages/ActividadView'));

/** Props uniformes que recibe toda vista. */
export interface ViewProps {
  /** Ruta activa (p. ej. 'cliente') */
  route: RouteId;
  /**
   * Parámetro del hash tras la primera «/» (decodificado) o null.
   * '#cliente/CL-1001' => 'CL-1001' · '#kpid/mrr' (o '#kpi/mrr') => 'mrr'
   * '#wp/generador/hub_planes' => 'generador/hub_planes'
   */
  param: string | null;
}

/**
 * Cada vista se carga bajo demanda (React.lazy) para que el bundle inicial no
 * incluya las 29 pantallas; App.tsx envuelve la vista en <Suspense> con
 * <PageSkeleton /> como fallback.
 */
export const VIEWS: Record<RouteId, LazyExoticComponent<ComponentType<ViewProps>>> = {
  inicio: InicioView,
  herramientas: HerramientasView,
  whois: WhoisView,
  kpi: KpiView,
  kpid: KpiDetalleView,
  clientes: ClientesView,
  cliente: ClienteView,
  dominios: DominiosView,
  pedidos: PedidosView,
  servicios: ServiciosView,
  'solicitudes-servicio': SolicitudesServicioView,
  tareas: TareasView,
  crm: CrmView,
  solicitudes: SolicitudesView,
  cotizaciones: CotizacionesView,
  proyectos: ProyectosView,
  'biblioteca-condiciones': BibliotecaCondicionesView,
  contratos: ContratosView,
  catalogo: CatalogoView,
  cobranza: CobranzaView,
  facturas: FacturasView,
  conciliacion: ConciliacionView,
  reportes: ReportesView,
  tickets: TicketsView,
  macros: MacrosView,
  reclamos: ReclamosView,
  privacidad: PrivacidadView,
  ayuda: AyudaView,
  blog: BlogView,
  infra: InfraView,
  monitoreo: MonitoreoView,
  alertas: AlertasView,
  proveedores: ProveedoresView,
  // «Servicios externos» se fusionó con Proveedores (la conexión vive en la ficha del proveedor);
  // se mantiene la ruta como redirección para no romper enlaces antiguos.
  'servicios-externos': ProveedoresView,
  cloud: CloudView,
  correo: CorreoView,
  boveda: BovedaView,
  respaldos: RespaldosView,
  wp: WpView,
  'mi-sitio': MiSitioView,
  plataforma: PlataformaView,
  tenant: TenantView,
  'mi-suscripcion': MiSuscripcionView,
  'mi-soporte': MiSoporteView,
  'mi-dominios': MiDominiosView,
  'ventas-en-linea': VentasEnLineaView,
  ajustes: AjustesView,
  identidad: IdentidadFiscalView,
  migraciones: MigracionesView,
  apariencia: AparienciaView,
  'acceso-portal': AccesoPortalView,
  plantillas: PlantillasView,
  seguridad: SeguridadView,
  roles: RolesView,
  'tokens-api': TokensApiView,
  webhooks: WebhooksView,
  actividad: ActividadView,
};
