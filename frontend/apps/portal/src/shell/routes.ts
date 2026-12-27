/**
 * Rutas del portal (demo y real) y navegación por hash (#facturas, #servicios…):
 * la ruta inicial sale del hash y cualquier cambio del hash cambia de pantalla.
 */
import { useCallback, useEffect, useState } from 'react';
import type { TFunction } from 'i18next';

export const ROUTES = [
  'resumen',
  'servicios',
  'servicio-detalle',
  'contratar',
  'dominios',
  'facturas',
  'pagar',
  'soporte',
  'ayuda',
  'ticket-detalle',
  'respaldos',
  'estado',
  'contratos',
  'usuarios',
  'seguridad',
  'sesiones',
  'perfil',
] as const;
export type Route = (typeof ROUTES)[number];

/** Elemento del menú lateral que queda activo para cada ruta. */
export const NAV_OF: Record<Route, Route> = {
  resumen: 'resumen',
  servicios: 'servicios',
  'servicio-detalle': 'servicios',
  contratar: 'contratar',
  dominios: 'dominios',
  facturas: 'facturas',
  pagar: 'facturas',
  soporte: 'soporte',
  ayuda: 'ayuda',
  'ticket-detalle': 'soporte',
  respaldos: 'respaldos',
  estado: 'estado',
  contratos: 'contratos',
  usuarios: 'usuarios',
  seguridad: 'seguridad',
  sesiones: 'sesiones',
  perfil: 'perfil',
};

export interface NavItem {
  id: Route;
  label: string;
  icon: string;
  badge?: number;
  hot?: boolean;
}
export interface NavGroup {
  title: string;
  items: NavItem[];
}

/** Menú lateral agrupado; `badges` pone contadores por ruta (demo: avisos de ejemplo). */
export function navGroups(t: TFunction, badges: Partial<Record<Route, number>> = {}): NavGroup[] {
  return [
    {
      title: t('nav.groups.account'),
      items: [
        { id: 'resumen', label: t('nav.items.resumen'), icon: 'home' },
        { id: 'servicios', label: t('nav.items.servicios'), icon: 'server', badge: badges.servicios },
        { id: 'contratar', label: t('nav.items.contratar'), icon: 'card' },
        { id: 'dominios', label: t('nav.items.dominios'), icon: 'globe' },
        { id: 'respaldos', label: t('nav.items.respaldos'), icon: 'archive' },
        { id: 'estado', label: t('nav.items.estado'), icon: 'activity' },
      ],
    },
    {
      title: t('nav.groups.paymentsSupport'),
      items: [
        { id: 'facturas', label: t('nav.items.facturas'), icon: 'wallet', badge: badges.facturas, hot: true },
        { id: 'soporte', label: t('nav.items.soporte'), icon: 'msg' },
        { id: 'ayuda', label: t('nav.items.ayuda'), icon: 'book' },
      ],
    },
    {
      title: t('nav.groups.company'),
      items: [
        { id: 'contratos', label: t('nav.items.contratos'), icon: 'contract' },
        { id: 'usuarios', label: t('nav.items.usuarios'), icon: 'users' },
        { id: 'seguridad', label: t('nav.items.seguridad'), icon: 'shield' },
        { id: 'sesiones', label: t('nav.items.sesiones'), icon: 'key' },
        { id: 'perfil', label: t('nav.items.perfil'), icon: 'building' },
      ],
    },
  ];
}

export function routeFromHash(hash: string): Route {
  const h = hash.replace(/^#\/?/, '').split(/[?/]/)[0];
  return (ROUTES as readonly string[]).includes(h) ? (h as Route) : 'resumen';
}

/** Ruta sincronizada con `location.hash` (carga inicial, cambios de hash y botón atrás). */
export function useHashRoute(): [Route, (r: Route) => void] {
  const [route, setRoute] = useState<Route>(() => routeFromHash(window.location.hash));
  useEffect(() => {
    const on = () => setRoute(routeFromHash(window.location.hash));
    window.addEventListener('hashchange', on);
    return () => window.removeEventListener('hashchange', on);
  }, []);
  const go = useCallback((r: Route) => {
    setRoute(r);
    if (routeFromHash(window.location.hash) !== r) window.location.hash = r;
  }, []);
  return [route, go];
}
