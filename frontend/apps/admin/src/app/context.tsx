/**
 * Contexto global del panel: marca, moneda, acceso por permiso real, tema,
 * navegación por hash, toasts, versión de datos (refresh) y diálogos imperativos.
 *
 * Uso típico en una vista:
 *
 *   const { brand, allowed, navigate, toast, refresh, dialogs } = useApp();
 *   const m = useMoney();                 // m.money(v, 'PEN'), m.dual(pair)…
 *   …mutar datos en memoria…; refresh(); toast('Pago registrado', 'F001-…');
 */
import { createContext, useCallback, useContext, useEffect, useMemo, useRef, useState, type ReactNode } from 'react';
import { conv, dualMoneyText, money as fmtMoney, moneyRaw, NF0, NF2, setExchangeRate, SYM, TC } from '../data/format';
import { BR } from '../data';
import type { BrandFilter, BrandId, Cur, CurView, MoneyPair, RoleName } from '../data/types';
import { href as mkHref, parseHash, ROUTE_META, routeAllowed, type RouteId } from './routeMeta';
import { useSession } from '../auth/session';
import { lsGet, lsSet } from './storage';

/* ---------- Toasts ---------- */
export type ToastKind = 'ok' | 'info' | 'warn' | 'err';
export interface ToastItem {
  id: number;
  t: string;
  s?: string;
  kind: ToastKind;
}

/* ---------- Diálogos imperativos ---------- */
export interface ConfirmOpts {
  title: ReactNode;
  /** Cuerpo (texto o nodos) */
  body?: ReactNode;
  /** Texto del botón de confirmación (por defecto "Confirmar") */
  okLabel?: string;
  /** Botón rojo (acción destructiva) */
  danger?: boolean;
  onOk: () => void;
}
export interface FormField {
  id: string;
  label: string;
  type?: 'text' | 'number' | 'email' | 'date' | 'select' | 'textarea' | 'tel' | 'url';
  /** Para type='select': valores o pares [valor, etiqueta] */
  options?: (string | [string, string])[];
  value?: string | number;
  req?: boolean;
  /** Ocupa las 2 columnas */
  full?: boolean;
  ph?: string;
  min?: number;
  step?: string;
  /** id de <datalist> para autocompletar (p. ej. 'dlClients') */
  list?: string;
}
export interface FormOpts {
  title: ReactNode;
  sub?: ReactNode;
  fields: FormField[];
  /** Contenido antes del formulario (p. ej. una <div className="note">) */
  pre?: ReactNode;
  /** Texto del botón (por defecto "Guardar") */
  submit?: string;
  wide?: boolean;
  /** Devuelve un mensaje de error o null */
  validate?: (v: Record<string, string>) => string | null;
  onSubmit: (v: Record<string, string>) => void;
}
export interface ModalOpts {
  title?: ReactNode;
  sub?: ReactNode;
  label?: string;
  wide?: boolean;
  footer?: ReactNode;
  className?: string;
}
export type DialogState =
  | { kind: 'confirm'; o: ConfirmOpts }
  | { kind: 'form'; o: FormOpts }
  | { kind: 'node'; o: ModalOpts; node: ReactNode };

export interface Dialogs {
  /** Diálogo de confirmación (confirmDlg del prototipo). */
  confirm: (o: ConfirmOpts) => void;
  /** Formulario genérico con validación (formDlg del prototipo). */
  form: (o: FormOpts) => void;
  /** Abre un modal con contenido libre (va dentro de .modal-b). */
  open: (node: ReactNode, o?: ModalOpts) => void;
  /** Cierra el diálogo imperativo abierto. */
  close: () => void;
}

/* ---------- Estado global ---------- */
export type Theme = 'light' | 'dark';
export interface AppState {
  brand: BrandFilter;
  setBrand: (b: BrandFilter) => void;
  /** Nombres de marca reales (id→nombre), poblados desde la API por el Shell. */
  brandNames: Record<string, string>;
  setBrandNames: (m: Record<string, string>) => void;
  /**
   * Resuelve el nombre visible de una marca (incluye «Todas las marcas»).
   * Prioriza la marca real cargada de la API; cae al mapa demo `BR`; y por
   * último al propio id, para no romper el render si la marca no se conoce.
   */
  brandName: (b: BrandFilter) => string;
  /** Moneda de visualización */
  cur: CurView;
  setCur: (c: CurView) => void;
  /**
   * Solo para el panel de indicadores: filtra qué grupos de KPI se muestran
   * (kGroups). No controla acceso; el acceso real lo da `allowed` por permiso.
   */
  role: RoleName;
  /**
   * ¿El usuario puede ver la ruta? Se calcula con los permisos reales de
   * /me.permissions (el permiso de vista de cada ruta, ver ROUTE_PERM) y el tipo
   * de organización (operador vs. inquilino). Es solo ocultamiento de la interfaz:
   * el backend aplica el permiso en cada acción. En modo demo no filtra.
   */
  allowed: (r: RouteId) => boolean;
  theme: Theme;
  toggleTheme: () => void;
  /** Ruta activa y parámetro (#ruta/param) */
  route: RouteId;
  param: string | null;
  /** Se incrementa en cada navegación (incluso a la misma ruta). */
  navSeq: number;
  /** Navega a una ruta (si ya está en ella, vuelve a cargarla). */
  navigate: (r: RouteId, param?: string | null) => void;
  /** Construye el href: href('cliente','CL-1001') => '#cliente/CL-1001' */
  href: (r: RouteId, param?: string | null) => string;
  /** Abre la ficha 360 de un cliente. */
  openClient: (cid: string) => void;
  /** Contador que cambia con cada refresh(); úselo en deps de useMemo. */
  dataVersion: number;
  /** Vuelve a renderizar tras mutar los datos en memoria. */
  refresh: () => void;
  toasts: ToastItem[];
  /** Aviso flotante (sustituye a alert). kind: 'ok' (defecto) | 'info' | 'warn' | 'err'. */
  toast: (t: string, s?: string, kind?: ToastKind) => void;
  dismissToast: (id: number) => void;
  dialogs: Dialogs;
  /** Estado interno del host de diálogos (lo usa App.tsx). */
  dialog: DialogState | null;
}

const Ctx = createContext<AppState | null>(null);

function initialTheme(): Theme {
  const t = lsGet('nc.theme');
  if (t === 'dark' || t === 'light') return t;
  try {
    return window.matchMedia('(prefers-color-scheme: dark)').matches ? 'dark' : 'light';
  } catch {
    return 'light';
  }
}

export function AppProvider({ children }: { children: ReactNode }) {
  const session = useSession();
  const [brand, setBrand] = useState<BrandFilter>('all');
  const [brandNames, setBrandNames] = useState<Record<string, string>>({});
  const [cur, setCur] = useState<CurView>('orig');
  const [theme, setTheme] = useState<Theme>(initialTheme);
  const [explicitTheme, setExplicitTheme] = useState<boolean>(() => {
    const t = lsGet('nc.theme');
    return t === 'dark' || t === 'light';
  });
  const [loc, setLoc] = useState<{ route: RouteId; param: string | null; n: number }>(() => ({ ...(parseHash(location.hash) || { route: 'inicio' as RouteId, param: null }), n: 0 }));
  const [dataVersion, setDataVersion] = useState(0);
  const [toasts, setToasts] = useState<ToastItem[]>([]);
  const [dialog, setDialog] = useState<DialogState | null>(null);
  const toastId = useRef(0);

  // La consolidación "Todo en S/ / US$" usa la tasa USD↔PEN configurable que el backend
  // expone en me.display.exchange_rate (ajuste tenancy.public.usd_pen_rate), no un valor fijo.
  const exchangeRate = session.user.display?.exchange_rate;
  useEffect(() => {
    // Solo reconsolida si la tasa cambió de verdad (evita un refetch inútil cuando coincide).
    if (setExchangeRate(exchangeRate)) setDataVersion((v) => v + 1);
  }, [exchangeRate]);

  // Acceso por permiso real + tipo de organización (solo oculta; el backend aplica
  // el permiso en cada acción). En modo demo no se filtra.
  const orgKind = session.user.organization?.kind;
  const perms = session.user.permissions;
  const features = session.user.organization?.features;
  const allowed = useCallback(
    (r: RouteId): boolean => routeAllowed(r, { permissions: perms, orgKind, demo: session.demo, features }),
    [session.demo, orgKind, perms, features],
  );
  const allowedRef = useRef(allowed);
  allowedRef.current = allowed;

  const dismissToast = useCallback((id: number) => setToasts((l) => l.filter((x) => x.id !== id)), []);
  const toast = useCallback(
    (t: string, s?: string, kind: ToastKind = 'ok') => {
      const id = ++toastId.current;
      setToasts((l) => [...l, { id, t, s, kind }].slice(-3));
      window.setTimeout(() => dismissToast(id), 4200);
    },
    [dismissToast],
  );

  /* Tema */
  useEffect(() => {
    if (explicitTheme) document.documentElement.setAttribute('data-theme', theme);
  }, [theme, explicitTheme]);
  useEffect(() => {
    if (explicitTheme) return;
    let mq: MediaQueryList | null = null;
    try {
      mq = window.matchMedia('(prefers-color-scheme: dark)');
    } catch {
      return;
    }
    const on = () => setTheme(mq && mq.matches ? 'dark' : 'light');
    mq.addEventListener?.('change', on);
    return () => mq?.removeEventListener?.('change', on);
  }, [explicitTheme]);
  const toggleTheme = useCallback(() => {
    setTheme((t) => {
      const n: Theme = t === 'dark' ? 'light' : 'dark';
      lsSet('nc.theme', n);
      return n;
    });
    setExplicitTheme(true);
  }, []);

  /* Router por hash */
  const applyHash = useCallback(() => {
    const p = parseHash(location.hash);
    if (!p) {
      history.replaceState(null, '', '#inicio');
      setLoc((l) => ({ route: 'inicio', param: null, n: l.n + 1 }));
      return;
    }
    if (!allowedRef.current(p.route)) {
      toast('Acceso restringido', `No tienes permiso para ver ${ROUTE_META[p.route].t}.`, 'warn');
      history.replaceState(null, '', '#inicio');
      setLoc((l) => ({ route: 'inicio', param: null, n: l.n + 1 }));
      return;
    }
    setLoc((l) => ({ ...p, n: l.n + 1 }));
  }, [toast]);
  useEffect(() => {
    window.addEventListener('hashchange', applyHash);
    applyHash();
    return () => window.removeEventListener('hashchange', applyHash);
  }, [applyHash]);
  const navigate = useCallback(
    (r: RouteId, param?: string | null) => {
      const h = mkHref(r, param);
      if (location.hash === h) applyHash();
      else location.hash = h.slice(1);
    },
    [applyHash],
  );
  const openClient = useCallback((cid: string) => navigate('cliente', cid), [navigate]);

  const refresh = useCallback(() => setDataVersion((v) => v + 1), []);

  const brandName = useCallback(
    (b: BrandFilter): string => {
      if (b === 'all') return 'Todas las marcas';
      return brandNames[b] ?? BR[b as BrandId]?.n ?? String(b);
    },
    [brandNames],
  );

  const dialogs = useMemo<Dialogs>(
    () => ({
      confirm: (o) => setDialog({ kind: 'confirm', o }),
      form: (o) => setDialog({ kind: 'form', o }),
      open: (node, o) => setDialog({ kind: 'node', o: o || {}, node }),
      close: () => setDialog(null),
    }),
    [],
  );

  const value = useMemo<AppState>(
    () => ({
      brand, setBrand, brandNames, setBrandNames, brandName, cur, setCur, role: 'Administrador', allowed, theme, toggleTheme,
      route: loc.route, param: loc.param, navSeq: loc.n, navigate, href: mkHref, openClient,
      dataVersion, refresh, toasts, toast, dismissToast, dialogs, dialog,
    }),
    [brand, brandNames, brandName, cur, allowed, theme, toggleTheme, loc, navigate, openClient, dataVersion, refresh, toasts, toast, dismissToast, dialogs, dialog],
  );
  return <Ctx.Provider value={value}>{children}</Ctx.Provider>;
}

/** Acceso al estado global. Debe usarse dentro de <AppProvider>. */
export function useApp(): AppState {
  const v = useContext(Ctx);
  if (!v) throw new Error('useApp debe usarse dentro de <AppProvider>');
  return v;
}

/** Atajo: función toast. */
export const useToast = () => useApp().toast;

/**
 * Formateadores de dinero enlazados a la moneda de visualización activa.
 *
 *   const m = useMoney();
 *   m.money(349, 'PEN')            // "S/ 349.00" o "US$ 93.07" según la moneda elegida
 *   m.money(349, 'PEN', true)      // sin decimales
 *   m.raw(10, 'USD')               // sin conversión
 *   m.dual({PEN: 100, USD: 20})    // "S/ 100.00 + US$ 20.00" (o total convertido)
 *   m.total({PEN, USD}, 'PEN')     // suma convertida a una moneda
 */
export function useMoney() {
  const { cur } = useApp();
  return useMemo(
    () => ({
      cur,
      /** Moneda efectiva para totales: PEN salvo que la vista sea USD */
      target: (cur === 'USD' ? 'USD' : 'PEN') as Cur,
      sym: (c: Cur) => SYM[c],
      conv: (v: number, from: Cur) => conv(v, from, cur),
      money: (v: number, from: Cur, int?: boolean) => fmtMoney(v, from, cur, { int }),
      raw: (v: number, c: Cur, int?: boolean) => moneyRaw(v, c, int),
      dual: (r: MoneyPair, int?: boolean) => dualMoneyText(r, cur, int),
      total: (r: MoneyPair, to: Cur) => (to === 'PEN' ? r.PEN + r.USD * TC : r.USD + r.PEN / TC),
      n0: (v: number) => NF0.format(v),
      n2: (v: number) => NF2.format(v),
    }),
    [cur],
  );
}
