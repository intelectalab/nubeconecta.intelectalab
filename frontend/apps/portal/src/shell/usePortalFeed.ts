/**
 * Avisos reales del cliente (campana): lee /api/v1/portal/notifications, refresca cada minuto
 * y expone marcar uno / todos como leídos. Sin sesión o en demo no hace nada.
 */
import { useCallback, useEffect, useState } from 'react';
import type { UserNotification } from '@hub/api';
import { hub } from '../auth/client';
import { ROUTES, type Route } from './routes';
import type { PortalNotif } from './PortalShell';

const ICON: Record<string, string> = { ticket: 'msg', invoice: 'receipt', service: 'server' };

/** Fecha amable: "hace 5 min", "ayer", "12 dic". */
function friendly(iso: string): string {
  const t = new Date(iso).getTime();
  if (Number.isNaN(t)) return '';
  const min = Math.round((Date.now() - t) / 60000);
  if (min < 1) return 'ahora mismo';
  if (min < 60) return `hace ${min} min`;
  const h = Math.round(min / 60);
  if (h < 24) return `hace ${h} h`;
  const d = Math.round(h / 24);
  if (d === 1) return 'ayer';
  if (d < 7) return `hace ${d} días`;
  return new Date(iso).toLocaleDateString('es-PE', { day: 'numeric', month: 'short' });
}

function routeOf(link: string | null): Route {
  const h = (link ?? '').replace(/^#\/?/, '');
  return (ROUTES as readonly string[]).includes(h) ? (h as Route) : 'resumen';
}

export function usePortalFeed(enabled: boolean, go: (r: Route) => void) {
  const [items, setItems] = useState<UserNotification[]>([]);
  const load = useCallback(() => {
    hub.notifications.portalFeed.list().then((r) => setItems(r.data), () => undefined);
  }, []);
  useEffect(() => {
    if (!enabled) {
      setItems([]); // al cerrar sesión, no dejar los avisos del usuario anterior (máquina compartida).
      return;
    }
    load();
    const t = window.setInterval(load, 60000);
    return () => window.clearInterval(t);
  }, [enabled, load]);

  const notifs: PortalNotif[] = items.map((n) => ({
    id: n.id,
    icon: ICON[n.type.split('.')[0] ?? ''] ?? 'bell',
    title: n.title,
    sub: [n.body, friendly(n.created_at)].filter(Boolean).join(' · '),
    route: routeOf(n.link),
    onPick: () => go(routeOf(n.link)),
    read: n.read_at !== null,
  }));
  const readOne = (id: string) => {
    setItems((l) => l.map((n) => (n.id === id ? { ...n, read_at: new Date().toISOString() } : n)));
    void hub.notifications.portalFeed.markRead(id).catch(load);
  };
  const readAll = () => {
    setItems((l) => l.map((n) => ({ ...n, read_at: n.read_at ?? new Date().toISOString() })));
    void hub.notifications.portalFeed.markAllRead().catch(load);
  };
  return { notifs, readOne, readAll };
}
