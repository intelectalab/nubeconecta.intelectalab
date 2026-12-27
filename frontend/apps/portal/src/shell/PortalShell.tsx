/**
 * Armazón del portal (demo y real): cabecera con la misma estructura que el admin
 * (marca, etiqueta de modo, buscador, moneda, avisos, tema y usuario), asistente flotante; menú lateral agrupado con tarjeta de cuenta; migas;
 * contenedor de página. El contenido de cada pantalla va como `children`.
 */
import { useCallback, useEffect, useMemo, useRef, useState, type ReactNode } from 'react';
import { useTranslation } from 'react-i18next';
import { Icon } from '@hub/ui';
import type { Me } from '@hub/api';
import { AssistantChat } from '../components/AssistantChat';
import { useLoginBranding } from '../components/AuthFrame';
import { LanguageSwitcher } from '../components/LanguageSwitcher';
import { initials } from '../auth/client';
import { NAV_OF, type NavGroup, type Route } from './routes';

export type Currency = 'PEN' | 'USD';

/** Elemento buscable con Ctrl K: servicio, dominio o comprobante del cliente. */
export interface SearchItem {
  kind: 'Servicio' | 'Dominio' | 'Comprobante';
  label: string;
  sub?: string;
  onPick: () => void;
}

/** Aviso de la campana de la cabecera. */
export interface PortalNotif {
  id: string;
  icon: string;
  title: string;
  sub: string;
  route: Route;
  onPick?: () => void;
  /** Con backend: estado de lectura del servidor (sustituye al estado local de la demo). */
  read?: boolean;
}

const THEME_KEY = 'portal.theme';
type Theme = 'light' | 'dark';
function storedTheme(): Theme | null {
  try {
    const t = localStorage.getItem(THEME_KEY);
    return t === 'dark' || t === 'light' ? t : null;
  } catch {
    return null;
  }
}
function systemDark(): boolean {
  try {
    return window.matchMedia('(prefers-color-scheme: dark)').matches;
  } catch {
    return false;
  }
}
const isMobile = () => window.matchMedia('(max-width:900px)').matches;
const KIND_ICON: Record<SearchItem['kind'], string> = { Servicio: 'server', Dominio: 'globe', Comprobante: 'receipt' };

/** Destinos de la barra inferior móvil (los demás viven en la hoja "Más"). El rótulo se traduce por id. */
const BOTTOM_NAV: Array<{ id: 'resumen' | 'servicios' | 'facturas' | 'soporte'; icon: string }> = [
  { id: 'resumen', icon: 'home' },
  { id: 'servicios', icon: 'server' },
  { id: 'facturas', icon: 'wallet' },
  { id: 'soporte', icon: 'msg' },
];

function MenuIcon() {
  return (
    <svg className="i" viewBox="0 0 24 24" aria-hidden="true" focusable="false">
      <path d="M4 6h16M4 12h16M4 18h16" />
    </svg>
  );
}

function Palette({ open, onClose, loadItems }: { open: boolean; onClose: () => void; loadItems: () => Promise<SearchItem[]> }) {
  const { t } = useTranslation();
  const [q, setQ] = useState('');
  const [items, setItems] = useState<SearchItem[]>([]);
  const [sel, setSel] = useState(0);
  const inputRef = useRef<HTMLInputElement>(null);
  // loadItems puede recrearse en cada render del padre (p. ej. el sondeo de avisos cada 60s);
  // por eso el efecto depende solo de `open` y lee loadItems por ref, para no borrar lo tecleado.
  const loadItemsRef = useRef(loadItems);
  loadItemsRef.current = loadItems;
  useEffect(() => {
    if (!open) return;
    setQ('');
    setSel(0);
    let alive = true;
    loadItemsRef.current()
      .then((r) => alive && setItems(r))
      .catch(() => alive && setItems([]));
    setTimeout(() => inputRef.current?.focus(), 0);
    return () => {
      alive = false;
    };
  }, [open]);
  const found = useMemo(() => {
    const t = q.trim().toLowerCase();
    return items.filter((i) => !t || `${i.label} ${i.sub ?? ''} ${i.kind}`.toLowerCase().includes(t)).slice(0, 30);
  }, [items, q]);
  if (!open) return null;
  const pick = (i: SearchItem | undefined) => {
    if (!i) return;
    onClose();
    i.onPick();
  };
  return (
    <div className="pal-root" onMouseDown={(e) => e.target === e.currentTarget && onClose()}>
      <div className="pal" role="dialog" aria-modal="true" aria-label={t('shell.searchDialog')}>
        <div className="pal-in">
          <Icon name="search" />
          <input
            ref={inputRef}
            value={q}
            placeholder={t('shell.searchBtn')}
            aria-label={t('shell.searchDialog')}
            onChange={(e) => {
              setQ(e.target.value);
              setSel(0);
            }}
            onKeyDown={(e) => {
              if (e.key === 'Escape') onClose();
              else if (e.key === 'ArrowDown') {
                e.preventDefault();
                setSel((v) => Math.min(v + 1, found.length - 1));
              } else if (e.key === 'ArrowUp') {
                e.preventDefault();
                setSel((v) => Math.max(v - 1, 0));
              } else if (e.key === 'Enter') pick(found[sel]);
            }}
          />
          <kbd>Esc</kbd>
        </div>
        <div className="pal-res">
          {found.length === 0 ? (
            <div className="pal-empty">{t('shell.searchEmpty')}</div>
          ) : (
            found.map((i, k) => (
              <div key={`${i.kind}-${i.label}-${k}`} className="pal-it" role="option" aria-selected={k === sel} onMouseEnter={() => setSel(k)} onClick={() => pick(i)}>
                <span className="ico">
                  <Icon name={KIND_ICON[i.kind]} />
                </span>
                <span className="grow">
                  <b>{i.label}</b>
                  <small>
                    {i.kind}
                    {i.sub ? ` · ${i.sub}` : ''}
                  </small>
                </span>
              </div>
            ))
          )}
        </div>
        <div className="pal-foot">
          <span>{t('shell.navHint')}</span>
          <span>{t('shell.openHint')}</span>
          <span>{t('shell.closeHint')}</span>
        </div>
      </div>
    </div>
  );
}

export interface PortalShellProps {
  user: Me;
  /** Cuenta de cliente mostrada en la tarjeta del menú y bajo el nombre. */
  account: { name: string; tag: string };
  demo: boolean;
  cur: Currency;
  onCur: (c: Currency) => void;
  route: Route;
  go: (r: Route) => void;
  nav: NavGroup[];
  /** Texto de la miga actual; por defecto el nombre de la ruta. */
  crumb?: string;
  onLogout: () => void;
  /** Carga los elementos buscables (servicios, dominios, comprobantes). */
  loadSearch: () => Promise<SearchItem[]>;
  /** Avisos de la campana (facturas vencidas, servicios con incidencias, tickets por responder). */
  notifs?: PortalNotif[];
  /** Con backend: marcar un aviso / todos como leídos en el servidor. */
  onReadNotif?: (id: string) => void;
  onReadAllNotifs?: () => void;
  /** Vista "ver como cliente" (staff): franja superior de solo lectura con botón para salir. */
  impersonation?: { account: string; onExit: () => void } | null;
  children: ReactNode;
}

export function PortalShell({ user, account, demo, cur, onCur, route, go, nav, crumb, onLogout, loadSearch, notifs = [], onReadNotif, onReadAllNotifs, impersonation = null, children }: PortalShellProps) {
  const { t } = useTranslation();
  const brand = useLoginBranding();
  useEffect(() => { if (brand.brand_name) document.title = `${t('shell.titlePrefix')} · ${brand.brand_name}`; }, [brand.brand_name, t]);
  const [pop, setPop] = useState<'notif' | 'user' | null>(null);
  const [read, setRead] = useState<Set<string>>(() => new Set());
  const notifRef = useRef<HTMLDivElement>(null);
  const userRef = useRef<HTMLDivElement>(null);
  const [drawer, setDrawer] = useState(false);
  const [sheet, setSheet] = useState(false);
  const [palOpen, setPalOpen] = useState(false);
  const [explicit, setExplicit] = useState<Theme | null>(storedTheme);
  const [sysDark, setSysDark] = useState(systemDark);
  const theme: Theme = explicit ?? (sysDark ? 'dark' : 'light');
  useEffect(() => {
    if (explicit) document.documentElement.setAttribute('data-theme', explicit);
  }, [explicit]);
  useEffect(() => {
    let mq: MediaQueryList;
    try {
      mq = window.matchMedia('(prefers-color-scheme: dark)');
    } catch {
      return;
    }
    const on = () => setSysDark(mq.matches);
    mq.addEventListener?.('change', on);
    return () => mq.removeEventListener?.('change', on);
  }, []);
  const toggleTheme = () => {
    const n: Theme = theme === 'dark' ? 'light' : 'dark';
    setExplicit(n);
    try {
      localStorage.setItem(THEME_KEY, n);
    } catch {
      /* sin almacenamiento: la preferencia dura la sesión */
    }
  };
  useEffect(() => {
    const onKey = (e: KeyboardEvent) => {
      if ((e.ctrlKey || e.metaKey) && e.key.toLowerCase() === 'k') {
        e.preventDefault();
        setPalOpen((v) => !v);
      }
    };
    window.addEventListener('keydown', onKey);
    return () => window.removeEventListener('keydown', onKey);
  }, []);
  useEffect(() => {
    setDrawer(false);
    setPop(null);
  }, [route]);
  /* Cierra los menús de la cabecera al hacer clic fuera o con Escape (devuelve el foco al botón). */
  useEffect(() => {
    if (!pop) return;
    const box = pop === 'notif' ? notifRef : userRef;
    const onDown = (e: MouseEvent) => {
      if (box.current && !box.current.contains(e.target as Node)) setPop(null);
    };
    const onKey = (e: KeyboardEvent) => {
      if (e.key !== 'Escape') return;
      setPop(null);
      box.current?.querySelector<HTMLButtonElement>('button')?.focus();
    };
    document.addEventListener('mousedown', onDown);
    document.addEventListener('keydown', onKey);
    return () => {
      document.removeEventListener('mousedown', onDown);
      document.removeEventListener('keydown', onKey);
    };
  }, [pop]);
  const isNotifRead = (n: PortalNotif) => (n.read !== undefined ? n.read : read.has(n.id));
  const unread = notifs.filter((n) => !isNotifRead(n)).length;
  const loadItems = useCallback(() => loadSearch(), [loadSearch]);
  const roleName = user.roles[0]?.name ?? '';
  const active = NAV_OF[route];
  const facturasBadge = nav.flatMap((g) => g.items).find((i) => i.id === 'facturas')?.badge;
  const moreActive = !BOTTOM_NAV.some((b) => b.id === active);
  const link = (r: Route) => (e: React.MouseEvent) => {
    e.preventDefault();
    go(r);
  };

  return (
    <div className={`app${drawer ? " drawer" : ""}${impersonation ? " imp" : ""}`} id="app">
      {impersonation ? (
        <div className="imp-bar" role="status">
          <span>
            {t('shell.impersonation')} <b>{impersonation.account}</b> · {t('shell.readOnly')}
          </span>
          <button type="button" className="imp-exit" onClick={impersonation.onExit}>
            {t('shell.exitView')}
          </button>
        </div>
      ) : null}
      <header className="topbar" role="banner">
        <button type="button" className="tb-btn tb-burger" onClick={() => { if (isMobile()) setDrawer((v) => !v); }} aria-label={t('shell.openMenu')} aria-controls="sidebar" aria-expanded={drawer}>
          <MenuIcon />
        </button>
        <a className="logo" href="#resumen" onClick={link('resumen')} aria-label={t('shell.goToSummary', { brand: brand.brand_name })}>
          {brand.logo_url
            ? <img className="logo-full" src={brand.logo_url} alt={brand.brand_name} style={{ maxHeight: 34, width: 'auto' }} />
            : <b className="logo-text" style={{ fontSize: 18 }}>{brand.brand_name}</b>}
        </a>
        <span className={`demo-badge${demo ? '' : ' live'}`} title={demo ? t('shell.demoTitle') : t('shell.liveTitle')}>
          {demo ? t('shell.demoBadge') : t('shell.liveBadge')}
        </span>

        <button type="button" className="tb-search" onClick={() => { setPop(null); setPalOpen(true); }} aria-label={t('shell.searchAria')}>
          <Icon name="search" className="sm" />
          <span>{t('shell.searchBtn')}</span>
          <kbd>Ctrl K</kbd>
        </button>
        <div className="tb-spacer" />

        <div className="tb-select">
          <label htmlFor="selCur">{t('shell.currency')}</label>
          <select id="selCur" aria-label={t('shell.currencyAria')} value={cur} onChange={(e) => onCur(e.target.value as Currency)}>
            <option value="PEN">{t('shell.pen')}</option>
            <option value="USD">{t('shell.usd')}</option>
          </select>
        </div>

        <LanguageSwitcher />

        <div className="anchor" ref={notifRef}>
          <button type="button" className="tb-btn" onClick={() => setPop((p) => (p === 'notif' ? null : 'notif'))} aria-label={t('shell.notifsAria', { count: unread })} aria-haspopup="true" aria-expanded={pop === 'notif'}>
            <Icon name="bell" />
            {unread ? <span className="dot">{unread}</span> : null}
          </button>
          <div className={`pop${pop === 'notif' ? ' open' : ''}`} role="region" aria-label={t('shell.notifs')}>
            {pop === 'notif' ? (
              <>
                <div className="pop-h">
                  <b>{t('shell.notifs')}</b>
                  <button type="button" className="btn ghost sm" autoFocus disabled={!unread} onClick={() => { setRead(new Set(notifs.map((n) => n.id))); onReadAllNotifs?.(); }}>
                    {t('shell.markAllRead')}
                  </button>
                </div>
                {notifs.length === 0 ? (
                  <div className="pop-empty">{t('shell.noNotifs')}</div>
                ) : (
                  <ul className="pop-list">
                    {notifs.map((n) => {
                      const isUnread = !isNotifRead(n);
                      return (
                        <li key={n.id}>
                          <button
                            type="button"
                            onClick={() => {
                              setRead((s) => new Set(s).add(n.id));
                              if (isUnread) onReadNotif?.(n.id);
                              setPop(null);
                              if (n.onPick) n.onPick();
                              else go(n.route);
                            }}
                          >
                            {isUnread ? <i className="unread" aria-label={t('shell.unread')} /> : <i className="read" />}
                            <Icon name={n.icon} />
                            <span style={{ flex: 1, minWidth: 0 }}>
                              <b style={{ fontWeight: isUnread ? 700 : 500 }}>{n.title}</b>
                              <small>{n.sub}</small>
                            </span>
                          </button>
                        </li>
                      );
                    })}
                  </ul>
                )}
              </>
            ) : null}
          </div>
        </div>

        <button type="button" className="tb-btn" onClick={toggleTheme} aria-label={theme === 'dark' ? t('shell.themeToLight') : t('shell.themeToDark')}>
          <Icon name={theme === 'dark' ? 'sun' : 'moon'} />
        </button>

        <div className="anchor" ref={userRef}>
          <button type="button" className="tb-user" onClick={() => setPop((p) => (p === 'user' ? null : 'user'))} aria-haspopup="true" aria-expanded={pop === 'user'} aria-label={t('shell.userMenu')}>
            <span className="avatar">{initials(user.name)}</span>
            <span className="who">
              <b>{user.name}</b>
              <small>{account.name}</small>
            </span>
          </button>
          <div className={`pop umenu${pop === 'user' ? ' open' : ''}`} style={{ width: 'min(270px,calc(100vw - 24px))' }}>
            {pop === 'user' ? (
              <>
                <div className="who">
                  <b>{user.name}</b>
                  <small>{user.email}</small>
                  <small>
                    {account.name}
                    {roleName ? ` · ${roleName}` : ''}
                  </small>
                  {demo ? <small>{t('shell.demoMode')}</small> : null}
                </div>
                <div className="ttl">{t('shell.yourAccount')}</div>
                <button type="button" className="mi" autoFocus onClick={() => { setPop(null); go('perfil'); }}>
                  <Icon name="building" /> {t('shell.billingData')}
                </button>
                <button type="button" className="mi" onClick={() => { setPop(null); go('seguridad'); }}>
                  <Icon name="shield" /> {t('shell.securityAccess')}
                </button>
                <button type="button" className="mi" onClick={() => { setPop(null); go('soporte'); }}>
                  <Icon name="msg" /> {t('shell.supportCenter')}
                </button>
                <div style={{ borderTop: '1px solid var(--border)', marginTop: 6, paddingTop: 6 }}>
                  <button
                    type="button"
                    className="mi"
                    onClick={() => {
                      setPop(null);
                      onLogout();
                    }}
                    disabled={demo}
                    title={demo ? t('shell.logoutDemoDisabled') : undefined}
                  >
                    <Icon name="logout" /> {t('shell.logout')}
                  </button>
                </div>
              </>
            ) : null}
          </div>
        </div>
      </header>

      <div className="scrim" onClick={() => setDrawer(false)} />
      <nav className="sidebar" id="sidebar" aria-label={t('shell.mainNav')}>
        <div className="acct">
          <div className="ico">
            <Icon name="building" />
          </div>
          <div style={{ minWidth: 0, overflow: 'hidden' }}>
            <b style={{ textOverflow: 'ellipsis', overflow: 'hidden', whiteSpace: 'nowrap' }}>{account.name}</b>
            <small>{account.tag}</small>
          </div>
        </div>

        {nav.map((group) => (
          <div key={group.title} className="nav-group">
            <div className="nav-title">
              <span>{group.title}</span>
            </div>
            <div style={{ display: 'grid', gap: 2 }}>
              {group.items.map((item) => (
                <a key={item.id} href={`#${item.id}`} onClick={link(item.id)} className={`nav-item ${active === item.id ? 'active' : ''}`} aria-current={active === item.id ? 'page' : undefined}>
                  <Icon name={item.icon} />
                  <span className="lbl">{item.label}</span>
                  {item.badge ? <span className={`cnt ${item.hot ? 'hot' : ''}`}>{item.badge}</span> : null}
                </a>
              ))}
            </div>
          </div>
        ))}
      </nav>

      <AssistantChat userName={user.name.split(' ')[0]} brandName={brand.brand_name} onOpenTicket={() => go('soporte')} />

      <Palette open={palOpen} onClose={() => setPalOpen(false)} loadItems={loadItems} />

      <main className="main" id="main">
        <div className="page">
          <div className="crumbs">
            <a href="#resumen" onClick={link('resumen')}>
              {t('common.portal')}
            </a>
            <Icon name="cr" className="sm" />
            <span aria-current="page">{crumb ?? t(`crumbs.${route}`)}</span>
          </div>
          {children}
        </div>
      </main>

      {/* Navegación inferior (solo móvil): destinos principales + hoja "Más" con el resto. */}
      <nav className="bnav" aria-label={t('shell.bottomNav')}>
        {BOTTOM_NAV.map((item) => (
          <a key={item.id} href={`#${item.id}`} onClick={link(item.id)} aria-current={active === item.id ? 'page' : undefined} aria-label={t(`shell.bottom.${item.id}`)}>
            <Icon name={item.icon} />
            <span>{t(`shell.bottom.${item.id}`)}</span>
            {item.id === 'facturas' && facturasBadge ? <span className="b">{facturasBadge}</span> : null}
          </a>
        ))}
        <button type="button" onClick={() => setSheet(true)} aria-current={moreActive ? 'page' : undefined} aria-haspopup="dialog" aria-expanded={sheet} aria-label={t('shell.moreMenu')}>
          <MenuIcon />
          <span>{t('shell.more')}</span>
        </button>
      </nav>

      <div className={`sheet-root${sheet ? ' open' : ''}`} onMouseDown={(e) => e.target === e.currentTarget && setSheet(false)} role="dialog" aria-modal="true" aria-label={t('shell.moreOptions')}>
        <div className="bsheet">
          <button type="button" className="grip" aria-label={t('shell.closeSheet')} onClick={() => setSheet(false)} />
          <h2>{t('shell.menu')}</h2>
          {nav.map((group) => (
            <div key={group.title} style={{ marginBottom: 10 }}>
              <div className="nav-title"><span>{group.title}</span></div>
              <div style={{ display: 'grid', gap: 2 }}>
                {group.items.map((item) => (
                  <a
                    key={item.id}
                    href={`#${item.id}`}
                    onClick={(e) => { e.preventDefault(); setSheet(false); go(item.id); }}
                    className={`nav-item ${active === item.id ? 'active' : ''}`}
                    aria-current={active === item.id ? 'page' : undefined}
                  >
                    <Icon name={item.icon} />
                    <span className="lbl">{item.label}</span>
                    {item.badge ? <span className={`cnt ${item.hot ? 'hot' : ''}`}>{item.badge}</span> : null}
                  </a>
                ))}
              </div>
            </div>
          ))}
        </div>
      </div>
    </div>
  );
}
