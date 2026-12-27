/**
 * Shell del panel administrativo (prototipo/panel.html l.910-944 y l.1355-1426):
 * topbar (logo, buscador, marca, moneda, portal, notificaciones, tema, usuario),
 * sidebar con 7 grupos colapsables y contadores, menú móvil (drawer), paleta
 * Ctrl+K, toasts y diálogos. Renderiza la vista de la ruta activa desde
 * src/app/routes.tsx.
 */
import { Suspense, useCallback, useEffect, useMemo, useRef, useState } from 'react';
import './styles/panel.css';
import { AppProvider, useApp } from './app/context';
import { navCounts } from './app/navCounts';
import { Palette } from './app/Palette';
import { GROUPS, ROUTE_META, ROUTE_IDS, href, type GroupName, type RouteId } from './app/routeMeta';
import { VIEWS } from './app/routes';
import { countsFrom, TODO } from './app/desks';
import { useWorkspace, WorkspaceProvider } from './app/workspace';
import { lsGet, lsSet } from './app/storage';
import { applyPanelColor, PORTAL_URL, storedPanelColor } from './app/theme';
import { brandThemeHasSurface, brandThemePrimary, type PublicBrandTheme } from '@hub/api';
import { ChangeMfaModal } from './components/ChangeMfaModal';
import { DialogHost } from './components/dialogs';
import { Icon, LogoMark } from './components/Icon';
import { overlayOpen } from './components/Modal';
import { PageSkeleton } from './components/ui';
import { ViewBoundary } from './components/ViewBoundary';
import { AuthGate } from './auth/AuthGate';
import { DEMO_MODE } from './auth/client';
import { initials, useSession } from './auth/session';
import { hub } from './auth/client';
import type { Attention, UserNotification } from '@hub/api';
import { filterParam } from './app/filterParam';
import { fDate, LIVE, useCan, useLoad } from './views/pages/clientes/shared';
import type { BrandFilter, CurView } from './data/types';
import { useTranslation } from 'react-i18next';
import type { TFunction } from 'i18next';
import i18n, { adoptUserLocale, setLang, type Lang } from './i18n';
import { LanguageSwitcher } from './components/LanguageSwitcher';

interface BellItem {
  key: string;
  n: number;
  label: string;
  icon: string;
  route: RouteId;
  param?: string;
}

/** Tiempo relativo corto para el feed de notificaciones (traducido). */
function relTime(iso: string, t: TFunction): string {
  const ts = new Date(iso).getTime();
  if (!Number.isFinite(ts)) return '';
  const s = Math.max(0, Math.round((Date.now() - ts) / 1000));
  if (s < 60) return t('time.now');
  const m = Math.round(s / 60);
  if (m < 60) return t('time.min', { count: m });
  const h = Math.round(m / 60);
  if (h < 24) return t('time.hour', { count: h });
  const d = Math.round(h / 24);
  if (d < 7) return t('time.day', { count: d });
  return new Date(ts).toLocaleDateString(i18n.language === 'en' ? 'en-US' : 'es-PE', { day: '2-digit', month: 'short' });
}

/**
 * Aviso de mora para el banner del panel del inquilino. Se deriva de las facturas
 * reales de la suscripción (no es decorativo): pendiente de pago → aviso; vencida
 * (pasó due_date) o cuenta suspendida → crítico. Sin facturas por pagar → null.
 */
function subscriptionNotice(sub: import('@hub/api').MySubscription | null, t: TFunction): { severity: 'warn' | 'crit'; text: string } | null {
  if (!sub) return null;
  const open = sub.invoices.filter((i) => i.payable);
  if (sub.status === 'closed') return { severity: 'crit', text: t('sub.closed') };
  if (sub.status === 'cancelled') return { severity: 'crit', text: t('sub.cancelled') };
  if (sub.status === 'suspended') return { severity: 'crit', text: t('sub.suspended') };
  if (sub.status === 'trial' && sub.trial_ends_at) {
    return { severity: 'warn', text: t('sub.trial', { date: fDate(sub.trial_ends_at) }) };
  }
  if (open.length === 0) return null;
  const today = new Date().toISOString().slice(0, 10);
  const overdue = open.filter((i) => i.due_date !== null && i.due_date < today);
  if (overdue.length > 0) return { severity: 'crit', text: t('sub.overdue', { count: overdue.length }) };
  return { severity: 'warn', text: t('sub.pending', { count: open.length }) };
}

const isMobile = () => {
  try {
    return window.matchMedia('(max-width:900px)').matches;
  } catch {
    return false;
  }
};
const reducedMotion = () => {
  try {
    return window.matchMedia('(prefers-reduced-motion: reduce)').matches;
  } catch {
    return false;
  }
};
const CUR_OPTS: [CurView, string][] = [['orig', 'topbar.cur.orig'], ['PEN', 'topbar.cur.pen'], ['USD', 'topbar.cur.usd']];

export default function App() {
  return (
    <AuthGate>
      <AppProvider>
        <WorkspaceProvider>
          <Shell />
        </WorkspaceProvider>
      </AppProvider>
    </AuthGate>
  );
}

function BrandOptions({ brands, allLabel }: { brands: { id: string; name: string }[]; allLabel: string }) {
  return (
    <>
      <option value="all">{allLabel}</option>
      {brands.map((b) => (
        <option key={b.id} value={b.id}>
          {b.name}
        </option>
      ))}
    </>
  );
}
function CurOptions() {
  const { t } = useTranslation();
  return (
    <>
      {CUR_OPTS.map(([v, k]) => (
        <option key={v} value={v}>
          {t(k)}
        </option>
      ))}
    </>
  );
}

function Shell() {
  const app = useApp();
  const { t } = useTranslation();
  const session = useSession();
  const me = session.user;
  const can = useCan();
  // Si el usuario no eligió idioma a mano, el panel adopta el de su perfil (users.locale).
  useEffect(() => {
    if (!session.demo) adoptUserLocale(me.locale);
  }, [me.locale, session.demo]);
  const canBrands = can('brands.brand.view');
  const brandsLoad = useLoad(
    () => (canBrands ? hub.brands.list({ size: 100, sort: 'code' }).then((r) => r.data.map((b) => ({ id: b.id, name: b.name, theme: b.theme ?? null }))) : Promise.resolve([])),
    [canBrands],
  );
  // Referencia estable: sin memo, `?? []` crea un array nuevo en cada render mientras
  // data es null, lo que dispara en bucle el efecto de setBrandNames (loop de render).
  const brands = useMemo(() => brandsLoad.data ?? [], [brandsLoad.data]);
  // Aviso de mora del inquilino (solo org inquilina, backend real): banner en el panel.
  const isTenant = !session.demo && me.organization?.kind === 'tenant';
  // El operador solo-SaaS no tiene clientes de hosting: oculta el acceso al portal del cliente.
  const isOperator = !session.demo && me.organization?.kind === 'operator';
  // "Entrar a ver el tenant" (solo lectura): banner permanente + salir (recarga al operador).
  const tenantImp = me.tenant_impersonation ?? null;
  const [exitingTenant, setExitingTenant] = useState(false);
  const exitTenantView = async () => {
    setExitingTenant(true);
    try {
      await hub.tenancy.exitTenant();
    } catch {
      /* la sesión pudo expirar; igual recargamos */
    }
    window.location.hash = '#inicio';
    window.location.reload();
  };
  // Solo quien puede ver la suscripción recibe el aviso de mora (los demás no la consultan).
  const canSub = isTenant && app.allowed('mi-suscripcion');
  const subLoad = useLoad(() => (canSub ? hub.tenancy.getMySubscription() : Promise.resolve(null)), [canSub]);
  const billingNotice = useMemo(() => subscriptionNotice(subLoad.data ?? null, t), [subLoad.data, t]);
  const ws = useWorkspace();
  const { desks, desk, pins, tools } = ws;
  const attentionLoad = useLoad<Attention | null>(() => (DEMO_MODE ? hub.dashboard.attention() : Promise.resolve(null)), []);
  // Feed persistente por usuario; si falla (401/403/red) la campana sigue con "Atención hoy".
  const feedLoad = useLoad(() => hub.notifications.feed.list(), []);
  const { route, param, navSeq, brand, setBrand, setBrandNames, cur, setCur, allowed, theme, toggleTheme, navigate, toasts, dismissToast, dialogs, toast, dataVersion } = app;

  // Publica los nombres de marca reales al contexto para que cualquier vista
  // resuelva el nombre por id (el filtro global usa ids reales, no claves demo).
  useEffect(() => {
    setBrandNames(Object.fromEntries(brands.map((b) => [b.id, b.name])));
  }, [brands, setBrandNames]);

  const [collapsed, setCollapsed] = useState(() => lsGet('nc.collapsed') === '1');
  const [drawer, setDrawer] = useState(false);
  const [navCol, setNavCol] = useState<Set<string>>(() => {
    try {
      const x = JSON.parse(lsGet('nc.navcol') || '[]');
      return new Set(Array.isArray(x) ? (x as string[]) : []);
    } catch {
      return new Set();
    }
  });
  const [pop, setPop] = useState<null | 'notif' | 'user'>(null);
  const [palOpen, setPalOpen] = useState(false);
  const [mfaOpen, setMfaOpen] = useState(false);
  const [loading, setLoading] = useState(true);
  const btnMenu = useRef<HTMLButtonElement>(null);
  const btnNotif = useRef<HTMLButtonElement>(null);
  const btnUser = useRef<HTMLButtonElement>(null);
  const mainRef = useRef<HTMLElement>(null);
  const sideRef = useRef<HTMLElement>(null);

  /* Color de panel guardado */
  useEffect(() => {
    const pc = storedPanelColor();
    if (pc) applyPanelColor(pc);
  }, []);

  /* Aplica la paleta publicada desde Apariencia para la superficie «panel». Un color
     elegido localmente (nc.panelColor) tiene prioridad: no lo pisamos. */
  useEffect(() => {
    if (storedPanelColor()) return;
    for (const b of brands) {
      const theme = (b.theme ?? null) as PublicBrandTheme['theme'];
      if (!brandThemeHasSurface(theme, 'admin')) continue;
      const primary = brandThemePrimary(theme, 'light');
      if (primary) {
        applyPanelColor(primary);
        break;
      }
    }
  }, [brands]);

  /* Cambio de ruta: esqueleto breve, scroll arriba, foco en h1 */
  useEffect(() => {
    setLoading(true);
    setPop(null);
    if (isMobile()) setDrawer(false);
    if (mainRef.current) mainRef.current.scrollTop = 0;
    const timer = window.setTimeout(() => setLoading(false), reducedMotion() ? 60 : 240);
    return () => window.clearTimeout(timer);
  }, [route, param, navSeq]);
  /* Título del documento (reacciona al cambio de idioma). */
  useEffect(() => {
    document.title = `${t(`nav.routes.${route}`)} · ${t('app.titleSuffix')}`;
  }, [route, t]);
  useEffect(() => {
    if (loading) return;
    const h = document.getElementById('ph1');
    h?.focus({ preventScroll: true });
  }, [loading]);

  /* Atajos globales */
  useEffect(() => {
    const onKey = (e: KeyboardEvent) => {
      const mod = e.ctrlKey || e.metaKey;
      if (mod && e.key.toLowerCase() === 'k') {
        e.preventDefault();
        setPop(null);
        setPalOpen((o) => !o);
        return;
      }
      const el = e.target as HTMLElement;
      const tag = (el.tagName || '').toLowerCase();
      const typing = tag === 'input' || tag === 'textarea' || tag === 'select' || el.isContentEditable;
      if (e.key === '/' && !typing && !overlayOpen()) {
        e.preventDefault();
        setPalOpen(true);
        return;
      }
      if (e.key === 'Escape' && !overlayOpen()) {
        if (pop) {
          const b = pop === 'user' ? btnUser.current : btnNotif.current;
          setPop(null);
          b?.focus();
          return;
        }
        if (drawer) {
          setDrawer(false);
          btnMenu.current?.focus();
        }
      }
    };
    document.addEventListener('keydown', onKey);
    return () => document.removeEventListener('keydown', onKey);
  }, [pop, drawer]);

  /* Cerrar popovers al hacer clic fuera */
  useEffect(() => {
    if (!pop) return;
    const onDown = (e: MouseEvent) => {
      const t = e.target as Node;
      if (!(t instanceof Element) || !t.closest('.anchor')) setPop(null);
    };
    document.addEventListener('mousedown', onDown);
    return () => document.removeEventListener('mousedown', onDown);
  }, [pop]);

  /* Al pasar a escritorio se cierra el drawer */
  useEffect(() => {
    let tm = 0;
    const onR = () => {
      window.clearTimeout(tm);
      tm = window.setTimeout(() => {
        if (!isMobile()) setDrawer(false);
      }, 120);
    };
    window.addEventListener('resize', onR);
    return () => window.removeEventListener('resize', onR);
  }, []);
  useEffect(() => {
    if (drawer) {
      const a = sideRef.current?.querySelector<HTMLElement>('.nav-item.active') || sideRef.current?.querySelector<HTMLElement>('a');
      a?.focus();
    }
  }, [drawer]);

  const toggleNav = () => {
    if (isMobile()) setDrawer((d) => !d);
    else
      setCollapsed((c) => {
        lsSet('nc.collapsed', c ? '0' : '1');
        return !c;
      });
  };
  const toggleGroup = (g: GroupName) => {
    if (collapsed && !isMobile()) return;
    setNavCol((s) => {
      const n = new Set(s);
      if (n.has(g)) n.delete(g);
      else n.add(g);
      lsSet('nc.navcol', JSON.stringify([...n]));
      return n;
    });
  };
  const [fullNav, setFullNav] = useState(() => lsGet('nc.fullnav') === '1');
  const toggleFullNav = () => {
    lsSet('nc.fullnav', fullNav ? '0' : '1');
    setFullNav(!fullNav);
  };
  const liveCounts = useMemo(() => countsFrom(ws.queue), [ws.queue]);
  const counts = useMemo(() => ({ ...navCounts(brand), ...liveCounts }), [brand, dataVersion, liveCounts]);
  const bellItems = useMemo<BellItem[]>(() => {
    // Con datos reales, la campana avisa solo de lo urgente que esta persona puede resolver.
    if (!DEMO_MODE) return TODO.filter((t) => t.hot && allowed(t.r) && (ws.queue?.[t.k] ?? 0) > 0).map((t) => ({ key: t.k, n: ws.queue?.[t.k] ?? 0, label: i18n.t(ws.queue?.[t.k] === 1 ? t.one : t.many), icon: ROUTE_META[t.r].ic, route: t.r, param: t.p }));
    const d = attentionLoad.data;
    if (!d) return [];
    const items: BellItem[] = [];
    const add = (key: string, v: number | undefined, label: string, icon: string, route: RouteId, param?: string) => {
      if (v !== undefined && v > 0) items.push({ key, n: v, label, icon, route, param });
    };
    add('sla', d.tickets_overdue_sla, 'tickets fuera de SLA', 'msg', 'tickets', filterParam({ status: 'open' }));
    add('pay', d.payments_to_validate, 'pagos por validar', 'wallet', 'cobranza', 'vouchers');
    add('dom', d.domains_expiring_7d, 'dominios por vencer (7 días)', 'globe', 'dominios', filterParam({ d30: '1' }));
    add('inv', d.invoices_due_today, 'facturas que vencen hoy', 'cal', 'cobranza', LIVE ? 'antiguedad' : 'pronto');
    add('crm', d.sales_followups_today, 'seguimientos de hoy', 'activity', 'crm', filterParam({ st: 'open' }));
    return items;
  }, [attentionLoad.data, ws.queue, allowed, i18n.language]);
  const feedItems: UserNotification[] = feedLoad.data?.data ?? [];
  const feedUnread = feedLoad.data?.meta.unread_count ?? 0;
  // Badge = pendientes de "Atención hoy" + no leídas del feed (ambos visibles en el popover).
  const attentionCount = bellItems.reduce((s, i) => s + i.n, 0);
  const bellTotal = attentionCount + feedUnread;
  const markFeedRead = (id: string) => {
    void hub.notifications.feed.markRead(id).then(feedLoad.reload, () => undefined);
  };
  const markFeedAllRead = () => {
    void hub.notifications.feed.markAllRead().then(feedLoad.reload, () => undefined);
  };
  const activeOf = useCallback((k: RouteId) => route === k || ROUTE_META[route].parent === k, [route]);
  const View = VIEWS[route];
  const openTool = tools.find((k) => activeOf(k) && !pins.includes(k)) ?? null;
  const navItem = (k: RouteId) => {
    const r = ROUTE_META[k];
    const act = activeOf(k);
    const c = counts[k];
    return (
      <a key={k} className={`nav-item${act ? ' active' : ''}`} href={href(k)} aria-current={act ? 'page' : undefined} title={t(`nav.routes.${k}`)}>
        <Icon name={r.ic} />
        <span>{t(`nav.routes.${k}`)}</span>
        {c && c[0] ? (
          <em className={`cnt${c[1] ? ' hot' : ''}`} aria-label={t('nav.pending', { count: c[0] })}>
            {c[0]}
          </em>
        ) : null}
      </a>
    );
  };

  return (
    <>
      <a className="skip" href="#main" onClick={(e) => { e.preventDefault(); mainRef.current?.focus(); }}>
        {t('topbar.skip')}
      </a>
      <div className={['app', collapsed && 'collapsed', drawer && 'drawer'].filter(Boolean).join(' ')} id="app">
        <header className="topbar" role="banner">
          <button ref={btnMenu} type="button" className="tb-btn" onClick={toggleNav} aria-label={t('topbar.toggleMenu')} aria-controls="sidebar" aria-expanded={isMobile() ? drawer : !collapsed}>
            <Icon name="menu" />
          </button>
          <a className="logo" href="#inicio" aria-label={t('topbar.goHome')}>
            <LogoMark full />
            <LogoMark />
          </a>
          {DEMO_MODE ? (
            <span className="demo-badge" title={t('topbar.sampleDataTitle')}>
              {t('topbar.sampleData')}
            </span>
          ) : null}
          <button type="button" className="tb-search" onClick={() => { setPop(null); setPalOpen(true); }} aria-label={t('topbar.searchAria')}>
            <Icon name="search" size="sm" />
            <span>{t('topbar.searchPlaceholder')}</span>
            <kbd>Ctrl K</kbd>
          </button>
          <div className="tb-spacer" />
          <div className="tb-select">
            <label htmlFor="selBrand">{t('topbar.brand')}</label>
            <select id="selBrand" aria-label={t('topbar.brandAria')} value={brand} onChange={(e) => setBrand(e.target.value as BrandFilter)}>
              <BrandOptions brands={brands} allLabel={t('topbar.allBrands')} />
            </select>
          </div>
          <div className="tb-select">
            <label htmlFor="selCur">{t('topbar.currency')}</label>
            <select id="selCur" aria-label={t('topbar.currencyAria')} value={cur} onChange={(e) => setCur(e.target.value as CurView)}>
              <CurOptions />
            </select>
          </div>
          <LanguageSwitcher />
          {!isOperator ? (
            <a className="tb-portal" href={PORTAL_URL} target="_blank" rel="noopener" aria-label={t('topbar.viewPortalAria')} title={t('topbar.viewPortalTitle')}>
              <Icon name="external" size="sm" />
              <span>{t('topbar.viewPortal')}</span>
            </a>
          ) : null}
          <div className="anchor">
            <button ref={btnNotif} type="button" className="tb-btn" onClick={() => setPop((p) => (p === 'notif' ? null : 'notif'))} aria-label={bellTotal ? t('notif.bellSome', { attention: attentionCount, unread: feedUnread }) : t('notif.bellNone')} aria-haspopup="true" aria-expanded={pop === 'notif'}>
              <Icon name="bell" />
              {bellTotal ? <span className="dot">{bellTotal}</span> : null}
            </button>
            <div className={`pop${pop === 'notif' ? ' open' : ''}`} role="region" aria-label="Notificaciones">
              {pop === 'notif' ? (
                <>
                  <p className="pop-legend">
                    <span>{t('notif.forToday', { count: attentionCount })}</span>
                    <span>{t('notif.unread', { count: feedUnread })}</span>
                  </p>
                  <div className="pop-h">
                    <b>{t('notif.attentionToday')}</b>
                    <button type="button" className="btn ghost sm" autoFocus onClick={() => { attentionLoad.reload(); ws.reloadQueue(); feedLoad.reload(); }}>
                      {t('common.reload')}
                    </button>
                  </div>
                  <ul className="pop-list">
                    {bellItems.length ? (
                      bellItems.map((it) => (
                        <li key={it.key}>
                          <a href={href(it.route, it.param)} onClick={() => setPop(null)}>
                            <Icon name={it.icon} />
                            <span className="pn">
                              <span className="pn-top">
                                <b>{it.label}</b>
                              </span>
                            </span>
                            <span className="pill">{it.n}</span>
                          </a>
                        </li>
                      ))
                    ) : (
                      <li>
                        <p className="pop-empty">{attentionLoad.error || ws.queueError ? t('common.notAvailable') : attentionLoad.loading || (!DEMO_MODE && !ws.queue) ? t('common.loading') : t('notif.noNews')}</p>
                      </li>
                    )}
                  </ul>
                  {feedItems.length ? (
                    <>
                      <div className="pop-h">
                        <b>{t('notif.myNotifications')}</b>
                        {feedUnread ? (
                          <button type="button" className="btn ghost sm" onClick={markFeedAllRead}>
                            {t('notif.markAllRead')}
                          </button>
                        ) : null}
                      </div>
                      <ul className="pop-list">
                        {feedItems.map((n) => {
                          const open = () => {
                            if (!n.read_at) markFeedRead(n.id);
                            setPop(null);
                          };
                          const content = (
                            <>
                              {n.read_at ? <span className="read" /> : <span className="unread" aria-label={t('notif.unreadMark')} />}
                              <span className="pn">
                                <span className="pn-top">
                                  <b>{n.title}</b>
                                  <span className="pn-when">{relTime(n.created_at, t)}</span>
                                </span>
                                {n.body ? <small>{n.body}</small> : null}
                              </span>
                            </>
                          );
                          return (
                            <li key={n.id} className={n.read_at ? undefined : 'un'}>
                              {n.link ? (
                                <a href={n.link} onClick={open}>{content}</a>
                              ) : (
                                <button type="button" onClick={open}>{content}</button>
                              )}
                            </li>
                          );
                        })}
                      </ul>
                    </>
                  ) : null}
                  <div className="pop-foot">
                    <a href="#inicio" onClick={() => setPop(null)}>{t('notif.viewAllHome')}</a>
                  </div>
                </>
              ) : null}
            </div>
          </div>
          <button type="button" className="tb-btn" onClick={toggleTheme} aria-label={theme === 'dark' ? t('topbar.themeToLight') : t('topbar.themeToDark')}>
            <Icon name={theme === 'dark' ? 'sun' : 'moon'} />
          </button>
          <div className="anchor">
            <button ref={btnUser} type="button" className="tb-user" onClick={() => setPop((p) => (p === 'user' ? null : 'user'))} aria-haspopup="true" aria-expanded={pop === 'user'} aria-label={t('topbar.userMenu')}>
              <span className="avatar">{initials(me.name)}</span>
              <span className="who">
                <b>{me.name}</b>
                <small>{me.roles[0]?.name ?? (session.demo ? t('user.admin') : t('user.staff'))}</small>
              </span>
            </button>
            <div className={`pop umenu${pop === 'user' ? ' open' : ''}`} style={{ width: 'min(270px,calc(100vw - 24px))' }}>
              {pop === 'user' ? (
                <>
                  <div className="who">
                    <b>{me.name}</b>
                    <small>{me.email}</small>
                    {session.demo ? <small>{t('user.demoMode')}</small> : null}
                  </div>
                  <div className="ttl">{me.roles.length > 1 ? t('user.yourRoles') : t('user.yourRole')}</div>
                  <div className="who" style={{ padding: '0 10px 6px' }}>
                    <b>{me.roles.length ? me.roles.map((r) => r.name).join(', ') : session.demo ? t('user.adminDemo') : t('user.staff')}</b>
                    <small>{t('user.menuNote')}</small>
                  </div>
                  <div style={{ borderTop: '1px solid var(--border)', marginTop: 6, paddingTop: 6 }}>
                    {!isOperator ? (
                      <a className="mi" href={PORTAL_URL} target="_blank" rel="noopener">
                        <Icon name="external" />
                        {t('topbar.viewPortal')}
                      </a>
                    ) : null}
                    {allowed('ajustes') ? (
                      <button type="button" className="mi" onClick={() => { setPop(null); navigate('ajustes'); }}>
                        <Icon name="sliders" />
                        {t('user.dunningSla')}
                      </button>
                    ) : null}
                    {session.demo ? null : (
                      <button type="button" className="mi" onClick={() => { setPop(null); setMfaOpen(true); }}>
                        <Icon name="shield" />
                        {t('user.twoStep')}
                      </button>
                    )}
                    <button
                      type="button"
                      className="mi"
                      onClick={() => {
                        setPop(null);
                        dialogs.confirm({
                          title: t('user.logoutQ'),
                          body: session.demo ? t('user.logoutBodyDemo') : t('user.logoutBody'),
                          okLabel: t('user.logout'),
                          onOk: () => {
                            if (session.demo) toast(t('user.demoSessionSim'), '', 'info');
                            else void session.logout();
                          },
                        });
                      }}
                    >
                      <Icon name="logout" />
                      {t('user.logout')}
                    </button>
                  </div>
                </>
              ) : null}
            </div>
          </div>
        </header>

        <nav ref={sideRef} className="sidebar" id="sidebar" aria-label={t('nav.mainNav')}>
          <div className="drawer-ctx">
            <div style={{ display: 'flex', justifyContent: 'space-between', alignItems: 'center' }}>
              <b style={{ fontFamily: 'var(--f-head)', fontSize: 15, color: 'var(--text)' }}>{t('nav.menu')}</b>
              <button type="button" className="btn icon sm ghost" onClick={() => setDrawer(false)} aria-label={t('nav.closeMenu')}>
                <Icon name="x" />
              </button>
            </div>
            <label>
              {t('topbar.brand')}
              <select className="select" value={brand} onChange={(e) => setBrand(e.target.value as BrandFilter)}>
                <BrandOptions brands={brands} allLabel={t('topbar.allBrands')} />
              </select>
            </label>
            <label>
              {t('topbar.currency')}
              <select className="select" value={cur} onChange={(e) => setCur(e.target.value as CurView)}>
                <CurOptions />
              </select>
            </label>
            <label>
              {t('common.language')}
              <select className="select" value={i18n.language === 'en' ? 'en' : 'es'} onChange={(e) => setLang(e.target.value as Lang)}>
                <option value="es">{t('common.spanish')}</option>
                <option value="en">{t('common.english')}</option>
              </select>
            </label>
            {!isOperator ? (
              <a className="btn sm" href={PORTAL_URL} target="_blank" rel="noopener">
                <Icon name="external" size="sm" />
                {t('topbar.viewPortal')}
              </a>
            ) : null}
          </div>
          {desks.length > 1 ? (
            <label className="desk-pick">
              {t('nav.desk')}
              <select className="select" value={desk.id} onChange={(e) => { ws.setDesk(e.target.value); navigate('inicio'); }}>
                {desks.map((d) => <option key={d.id} value={d.id}>{t(d.name)}</option>)}
              </select>
            </label>
          ) : null}
          {fullNav ? (
            <>
              {GROUPS.map((g) => {
                // allowed() oculta por permiso real de /me + tipo de organización (operador
                // vs. inquilino). Solo oculta: el backend aplica el permiso en cada acción.
                const items = ROUTE_IDS.filter((k) => ROUTE_META[k].g === g && !ROUTE_META[k].hidden && allowed(k));
                if (!items.length) return null;
                const hasAct = items.some(activeOf);
                const col = navCol.has(g) && !hasAct;
                return (
                  <div key={g} className={`nav-group${col ? ' col' : ''}`} role="group" aria-label={t(`nav.groups.${g}`)}>
                    <button type="button" className="nav-title" onClick={() => toggleGroup(g)} aria-expanded={!col}>
                      <span>{t(`nav.groups.${g}`)}</span>
                      <Icon name="cd" size="sm" />
                    </button>
                    <div className="nav-items">
                      {items.map(navItem)}
                    </div>
                  </div>
                );
              })}
            </>
          ) : (
            <div className="nav-group" role="group" aria-label={t('nav.myWork')}>
              {navItem('inicio')}
              <div className="nav-title" style={{ cursor: 'default' }}>{t('nav.myWork')}</div>
              {pins.map(navItem)}
              {/* La pantalla abierta siempre se ve en el menú, aunque no esté fijada. */}
              {openTool ? navItem(openTool) : null}
              <a className={`nav-item all${route === 'herramientas' ? ' active' : ''}`} href={href('herramientas')} aria-current={route === 'herramientas' ? 'page' : undefined} title={t('nav.allTools')}>
                <Icon name="layers" />
                <span>{t('nav.allTools')}</span>
              </a>
            </div>
          )}
          <div className="nav-foot">
            <button type="button" className="collapse-btn" onClick={toggleFullNav}>
              <Icon name="list" />
              <span>{fullNav ? t('nav.seeOnlyMyWork') : t('nav.seeFullMenu')}</span>
            </button>
            <button type="button" className="collapse-btn" onClick={toggleNav} aria-label={t('nav.collapseAria')}>
              <Icon name="panel" />
              <span>{t('nav.collapseMenu')}</span>
            </button>
          </div>
        </nav>
        <div className="scrim" onClick={() => setDrawer(false)} />
        <main ref={mainRef} className="main" id="main" tabIndex={-1}>
          {tenantImp ? (
            <div className="sub-banner crit" role="alert">
              <Icon name="external" />
              <span>{t('banner.tenantView', { name: tenantImp.name })}</span>
              <button type="button" disabled={exitingTenant} onClick={() => void exitTenantView()}>
                {exitingTenant ? t('banner.exiting') : t('banner.exitView')}
              </button>
            </div>
          ) : null}
          {billingNotice ? (
            <div className={`sub-banner ${billingNotice.severity}`} role="alert">
              <Icon name="tri" />
              <span>{billingNotice.text}</span>
              {route === 'mi-suscripcion' ? null : (
                <button type="button" onClick={() => navigate('mi-suscripcion')}>
                  {t('banner.viewMySub')}
                </button>
              )}
            </div>
          ) : null}
          <div className="page" key={`${route}|${param ?? ''}|${navSeq}`}>
            {loading ? (
              <PageSkeleton />
            ) : (
              <ViewBoundary title={t(`nav.routes.${route}`)}>
                <Suspense fallback={<PageSkeleton />}>
                  <div className="page-enter">
                    <View route={route} param={param} />
                  </div>
                </Suspense>
              </ViewBoundary>
            )}
          </div>
        </main>
      </div>

      <div className="toasts" role="status" aria-live="polite">
        {toasts.map((ts) => (
          <div key={ts.id} className={`toast ${ts.kind}`}>
            <Icon name={ts.kind === 'ok' ? 'check' : ts.kind === 'err' ? 'oct' : ts.kind === 'warn' ? 'tri' : 'info'} />
            <div>
              <b>{ts.t}</b>
              {ts.s ? <small>{ts.s}</small> : null}
            </div>
            <button type="button" aria-label={t('common.dismiss')} onClick={() => dismissToast(ts.id)}>
              <Icon name="x" size="sm" />
            </button>
          </div>
        ))}
      </div>
      <DialogHost />
      <Palette open={palOpen} onClose={() => setPalOpen(false)} />
      {mfaOpen ? <ChangeMfaModal email={me.email} onClose={() => setMfaOpen(false)} onDone={() => toast(t('user.twoStepDone'), t('user.twoStepDoneBody'))} /> : null}
    </>
  );
}
