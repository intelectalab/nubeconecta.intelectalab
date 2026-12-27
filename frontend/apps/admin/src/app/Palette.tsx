/**
 * Paleta de búsqueda global (Ctrl+K o «/»), prototipo l.1481-1517.
 * Busca pantallas, clientes, dominios, comprobantes, tickets, catálogo,
 * shortcodes y reclamos, y navega con parámetro (ver contrato de rutas).
 */
import { useEffect, useMemo, useRef, useState, type KeyboardEvent } from 'react';
import { useTranslation } from 'react-i18next';
import i18n from '../i18n';
import { isProblem, type SearchHit } from '@hub/api';
import { DEMO_MODE, hub } from '../auth/client';
import { Icon } from '../components/Icon';
import { Modal } from '../components/Modal';
import { HPLANS, TLDS } from '../data/catalog';
import { BR, CBY, fClients, fDom, fInv, fRecl, fTk } from '../data/db';
import { fD, money, moneyRaw, norm } from '../data/format';
import { SCDEF } from '../data/web';
import { useSession } from '../auth/session';
import { useActions } from './actions';
import { useApp } from './context';
import { DESKS, toolHelp } from './desks';
import { useWorkspace } from './workspace';
import { GROUPS, ROUTE_META, ROUTE_IDS, type RouteId } from './routeMeta';

interface PalItem {
  g: string;
  ic: string;
  t: string;
  s: string;
  run: () => void;
}

/** Resultados reales: el servidor solo devuelve los tipos que la persona puede ver. */
const HIT: Record<SearchHit['type'], { g: string; ic: string; r: RouteId; id: boolean }> = {
  customer: { g: 'Clientes', ic: 'building', r: 'cliente', id: true },
  domain: { g: 'Dominios', ic: 'globe', r: 'dominios', id: true },
  service: { g: 'Servicios', ic: 'box', r: 'servicios', id: true },
  invoice: { g: 'Comprobantes', ic: 'file', r: 'facturas', id: true },
  ticket: { g: 'Tickets', ic: 'msg', r: 'tickets', id: true },
  lead: { g: 'Prospectos', ic: 'funnel', r: 'crm', id: true },
  quote: { g: 'Cotizaciones', ic: 'receipt', r: 'cotizaciones', id: true },
  server: { g: 'Servidores', ic: 'server', r: 'infra', id: false },
};

export function Palette({ open, onClose }: { open: boolean; onClose: () => void }) {
  return open ? <PaletteInner onClose={onClose} /> : null;
}

function PaletteInner({ onClose }: { onClose: () => void }) {
  const { brand, cur, allowed, navigate, dataVersion } = useApp();
  const { t: tp } = useTranslation();
  const act = useActions();
  const [q, setQ] = useState('');
  const [idx, setIdx] = useState(0);
  const listRef = useRef<HTMLDivElement>(null);
  const { user } = useSession();
  const { pins } = useWorkspace();
  const [found, setFound] = useState<{ q: string; hits: SearchHit[]; error: string | null }>({ q: '', hits: [], error: null });
  const term = q.trim();
  const searching = !DEMO_MODE && term.length >= 2 && found.q !== term;

  useEffect(() => {
    if (DEMO_MODE || term.length < 2) return;
    let alive = true;
    // Espera a que termine de escribir y descarta respuestas de búsquedas anteriores.
    const t = window.setTimeout(() => {
      hub.dashboard.search(term).then(
        (hits) => alive && setFound({ q: term, hits, error: null }),
        (e) => alive && setFound({ q: term, hits: [], error: isProblem(e) && e.status === 429 ? 'Demasiadas búsquedas seguidas. Espere un momento.' : 'No se pudo buscar. Inténtelo otra vez.' }),
      );
    }, 250);
    return () => {
      alive = false;
      window.clearTimeout(t);
    };
  }, [term]);

  const items = useMemo<PalItem[]>(() => {
    const n = norm(q).trim();
    const go = (r: RouteId, p?: string) => () => navigate(r, p);
    const scr = ROUTE_IDS.filter((k) => !ROUTE_META[k].hidden && allowed(k) && (!n || (!DEMO_MODE && norm(toolHelp(k) ?? '').includes(n)) || norm(ROUTE_META[k].t).includes(n) || norm(ROUTE_META[k].g).includes(n)))
      .sort((a, b) => GROUPS.indexOf(ROUTE_META[a].g) - GROUPS.indexOf(ROUTE_META[b].g))
      .map((k) => ({ g: 'Pantallas', ic: ROUTE_META[k].ic, t: ROUTE_META[k].t, s: (DEMO_MODE ? null : toolHelp(k)) ?? ROUTE_META[k].g, run: go(k) }));
    if (!DEMO_MODE) {
      const seen = new Set<string>();
      const acts = DESKS.flatMap((d) => d.actions)
        .filter((a) => {
          if (!n || seen.has(a.t) || !allowed(a.r) || (a.perm && !user.permissions.includes(a.perm)) || !norm(`${tp(a.t)} ${tp(a.s)}`).includes(n)) return false;
          seen.add(a.t);
          return true;
        })
        .slice(0, 4)
        .map((a) => ({ g: 'Acciones', ic: a.ic, t: tp(a.t), s: tp(a.s), run: go(a.r, a.p) }));
      const hits = (term.length >= 2 ? found.hits : [])
        .filter((h) => allowed(HIT[h.type].r))
        .map((h) => ({ g: HIT[h.type].g, ic: HIT[h.type].ic, t: h.title, s: h.subtitle, run: go(HIT[h.type].r, HIT[h.type].id ? h.id : undefined) }))
        .sort((x, y) => Object.values(HIT).findIndex((v) => v.g === x.g) - Object.values(HIT).findIndex((v) => v.g === y.g));
      const mine = pins.map((k) => ({ g: 'Mi trabajo', ic: ROUTE_META[k].ic, t: ROUTE_META[k].t, s: toolHelp(k) ?? ROUTE_META[k].g, run: go(k) }));
      return n ? [...acts, ...hits, ...scr.slice(0, 6).map((x) => ({ ...x, g: 'Herramientas' }))] : mine;
    }
    const groups: PalItem[][] = [scr.slice(0, n ? 6 : 10)];
    if (n) {
      groups.push(
        fClients(brand)
          .filter((c) => norm(c.name).includes(n) || norm(c.doc).includes(n) || norm(c.id).includes(n))
          .slice(0, 6)
          .map((c) => ({ g: 'Clientes', ic: 'building', t: c.name, s: `${c.id} · ${c.doc} · ${BR[c.brand].n}`, run: go('cliente', c.id) })),
      );
      groups.push(
        fDom(brand)
          .filter((d) => d.d.includes(n))
          .slice(0, 5)
          .map((d) => ({ g: 'Dominios', ic: 'globe', t: d.d, s: `${CBY[d.cid].name} · vence ${fD(d.real)}`, run: go('dominios', d.d) })),
      );
      groups.push(
        fInv(brand)
          .filter((v) => norm(v.num).includes(n))
          .slice(0, 5)
          .map((v) => ({
            g: 'Facturas', ic: 'file', t: `${v.type} ${v.num}`, s: `${CBY[v.cid].name} · ${money(v.total, v.cur, cur)}`,
            run: () => {
              navigate('facturas');
              window.setTimeout(() => act.openInvoice(v.id), 300);
            },
          })),
      );
      groups.push(
        fTk(brand)
          .filter((t) => norm(t.id).includes(n) || norm(t.sub).includes(n))
          .slice(0, 5)
          .map((t) => ({ g: 'Tickets', ic: 'msg', t: `${t.id} · ${t.sub}`, s: `${CBY[t.cid].name} · ${t.status}`, run: go('tickets', t.id) })),
      );
      groups.push(
        HPLANS.filter((p) => (brand === 'all' || p.brand === brand) && norm(p.name + ' ' + BR[p.brand].n + ' ' + p.whm).includes(n))
          .slice(0, 4)
          .map((p) => ({ g: 'Catálogo', ic: 'tag', t: `${p.name} · ${BR[p.brand].n}`, s: `Hosting · ${moneyRaw(p.p.PEN.m, 'PEN')}/mes · ${p.whm}`, run: go('catalogo', 'hosting') })),
      );
      groups.push(
        TLDS.filter((t) => t.tld.includes(n))
          .slice(0, 3)
          .map((t) => ({ g: 'Catálogo', ic: 'globe', t: `Extensión ${t.tld}`, s: `${t.reg} · ${moneyRaw(t.pPEN, 'PEN')}`, run: go('catalogo', 'dominios') })),
      );
      groups.push(
        Object.keys(SCDEF)
          .filter((k) => k.includes(n.replace(/\s/g, '_')))
          .slice(0, 4)
          .map((k) => ({ g: 'Shortcodes', ic: 'code', t: '[' + k + ']', s: SCDEF[k].d, run: go('wp', 'generador/' + k) })),
      );
      if (allowed('reclamos'))
        groups.push(
          fRecl(brand)
            .filter((r) => norm(r.id + ' ' + r.nombre + ' ' + r.det).includes(n))
            .slice(0, 4)
            .map((r) => ({ g: 'Reclamos', ic: 'book', t: `${r.id} · ${r.tipo}`, s: `${r.nombre} · ${r.st}`, run: go('reclamos', r.id) })),
        );
    }
    return groups.flat();
    // dataVersion invalida resultados tras cambios en los datos
  }, [q, brand, cur, allowed, navigate, act, dataVersion, found, term, pins, user.permissions, tp, i18n.language]);

  const run = (it: PalItem | undefined) => {
    if (!it) return;
    onClose();
    it.run();
  };
  const move = (i: number) => {
    setIdx(i);
    window.requestAnimationFrame(() => listRef.current?.querySelector(`#po${i}`)?.scrollIntoView({ block: 'nearest' }));
  };
  const onKey = (e: KeyboardEvent<HTMLInputElement>) => {
    if (e.key === 'ArrowDown') {
      e.preventDefault();
      move(Math.min(items.length - 1, idx + 1));
    } else if (e.key === 'ArrowUp') {
      e.preventDefault();
      move(Math.max(0, idx - 1));
    } else if (e.key === 'Enter') {
      e.preventDefault();
      run(items[idx]);
    }
  };

  let last = '';
  return (
    <Modal open onClose={onClose} label="Búsqueda global" className="pal" initialFocus="#palQ" bare>
      <div className="pal-in">
        <Icon name="search" />
        <input
          id="palQ"
          type="text"
          role="combobox"
          aria-expanded="true"
          aria-controls="palRes"
          aria-autocomplete="list"
          aria-activedescendant={items.length ? `po${idx}` : undefined}
          placeholder="Buscar un cliente, dominio, RUC, comprobante o tarea…"
          autoComplete="off"
          value={q}
          onChange={(e) => {
            setQ(e.target.value);
            setIdx(0);
          }}
          onKeyDown={onKey}
        />
        <kbd>Esc</kbd>
      </div>
      <div className="pal-res" id="palRes" role="listbox" aria-label="Resultados" ref={listRef}>
        {found.error && !searching && term.length >= 2 ? <p className="pop-empty" role="alert">{found.error}</p> : null}
        {searching ? <p className="pop-empty">Buscando…</p> : null}
        {!items.length && (searching || !!found.error) ? null : !items.length ? (
          <div className="empty">
            <div className="ring">
              <Icon name="search" size="lg" />
            </div>
            <b>Sin resultados</b>
            <span>No encontramos «{q}». Pruebe con un RUC, dominio o número de comprobante.</span>
          </div>
        ) : (
          items.map((it, k) => {
            const head = it.g !== last;
            last = it.g;
            return (
              <div key={k}>
                {head ? (
                  <div className="pal-g" role="presentation">
                    {it.g}
                  </div>
                ) : null}
                <div className="pal-it" role="option" id={`po${k}`} aria-selected={k === idx} onClick={() => run(it)} onMouseMove={() => idx !== k && setIdx(k)}>
                  <span className="ico">
                    <Icon name={it.ic} size="sm" />
                  </span>
                  <span className="grow">
                    <b>{it.t}</b>
                    <small>{it.s}</small>
                  </span>
                  <Icon name="arrow" size="sm" />
                </div>
              </div>
            );
          })
        )}
      </div>
      <div className="pal-foot">
        <span>
          <kbd>↑</kbd> <kbd>↓</kbd> moverse
        </span>
        <span>
          <kbd>Enter</kbd> abrir
        </span>
        <span>
          <kbd>Esc</kbd> cerrar
        </span>
      </div>
    </Modal>
  );
}
