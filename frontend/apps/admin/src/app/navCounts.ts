/**
 * Contadores del menú lateral (navCounts del prototipo, l.1347).
 * [cantidad, caliente(rojo)] por ruta. Se recalcula con brand y dataVersion.
 */
import { DEMO_MODE } from '../auth/client';
import { fDom, fInv, fLeads, fTk, inBrand, reclHot, slaLeft, vouchers } from '../data/db';
import { diffD, TODAY } from '../data/format';
import { WEB_SUBMISSIONS, webInBrand } from '../data/webInbox';
import type { BrandFilter } from '../data/types';
import type { RouteId } from './routeMeta';

export type NavCounts = Partial<Record<RouteId, [number, boolean]>>;

export function navCounts(brand: BrandFilter): NavCounts {
  // En producción (datos reales) no se calculan contadores desde los datos de
  // ejemplo: evita badges falsos (p. ej. "Cobranza 85") sobre una base vacía.
  // Los contadores reales llegan por API en app/workspace.tsx.
  if (!DEMO_MODE) return {};
  const inv = fInv(brand);
  return {
    cobranza: [vouchers.filter((v) => v.st === 'Por validar' && inBrand(brand, v.cid)).length + inv.filter((v) => v.status === 'Vencida').length, true],
    tickets: [fTk(brand).filter((t) => t.status !== 'Resuelto' && slaLeft(t) < 0).length, true],
    reclamos: [reclHot(brand).length, true],
    dominios: [
      fDom(brand).filter((d) => {
        const x = diffD(d.real, TODAY);
        return x >= 0 && x <= 30;
      }).length,
      false,
    ],
    solicitudes: [WEB_SUBMISSIONS.filter((s) => s.status === 'received' && webInBrand(brand, s)).length, false],
    crm: [fLeads(brand).filter((l) => !l.done && diffD(l.next, TODAY) === 0).length, false],
  };
}
