/**
 * Mapa de servicios de la ficha 360 (projectsOf y mapSvg del prototipo, l.1718-1760).
 */
import type { KeyboardEvent } from 'react';
import { useTranslation } from 'react-i18next';
import i18n from '../../../i18n';
import { ICONS } from '../../../components/Icon';
import { addD, diffD, fD, TODAY } from '../../../data';
import type { Client, Cur } from '../../../data';

// Textos propios de la vista, co-ubicados en su espacio de nombres.
const NS = 'op-client-map';
i18n.addResourceBundle('es', NS, {
  perMonth: '{{v}}/mes',
  contaboVps: 'VPS Contabo',
  perYear: '{{v}}/año',
  included: 'Incluido',
  expiresReal: 'Vence (real)',
  expiresCom: 'Vence (comercial)',
  holder: 'Titular',
  company: 'Empresa',
  client: 'Cliente',
  domain: 'Dominio',
  managedDns: 'DNS administrado',
  p1Name: 'Web de turismo',
  p1Desc: 'Sitio público, reservas en línea y comunicaciones',
  awsOneZone: 'AWS · 1 zona',
  queriesMonth: 'Consultas/mes',
  records: 'Registros',
  health: 'Salud',
  cdn: 'Red de distribución (CDN)',
  trafficMonth: 'Tráfico/mes',
  cacheHits: 'Aciertos de caché',
  mainPop: 'PoP principal',
  cpanelMail: 'Correo cPanel',
  corpMail: 'Correo corporativo',
  mailboxes: 'Buzones',
  usage: 'Uso',
  mxRecords: 'Registros MX',
  vps: 'Servidor virtual (VPS)',
  disk: 'Disco',
  website: 'Sitio web',
  siteBlog: 'Sitio público + blog',
  onVps: 'En VPS Contabo',
  plugins: 'Plugins',
  pluginsValue: '23 (2 por actualizar)',
  lastBackup: 'Último backup',
  loadTime: 'Tiempo de carga',
  bookingEngine: 'Motor de reservas',
  bookingSystem: 'Sistema de reservas',
  customLaravel: 'Sistema a medida (Laravel)',
  internalTeam: 'Equipo interno · en VPS',
  jobQueue: 'Cola de trabajos',
  pendingJobs: '312 pendientes',
  version: 'Versión',
  ticket: 'Ticket',
  bulkMail: 'Envío de correos masivos',
  mailingTx: 'Mailing y transaccional',
  sendsMonth: 'Envíos/mes',
  deliverability: 'Entregabilidad',
  bounces: 'Rebotes',
  origin: 'origen',
  p2Desc: 'Colaboración y correo del equipo administrativo',
  sharedZone: 'AWS · zona compartida',
  mailCollab: 'Correo y colaboración',
  licenses: 'Licencias',
  storage: 'Almacenamiento',
  servers: 'Servidores',
  own: 'Propio',
  webHosting: 'Alojamiento web',
  virtualServer: 'Servidor virtual',
  plan: 'Plan',
  cycle: 'Ciclo',
  expires: 'Vence',
  presence: 'Presencia web',
  contracted: 'Componentes contratados',
  stOk: 'operativo',
  stWarn: 'requiere atención',
  stDanger: 'con incidencia',
  diagramLabel: 'Diagrama de componentes del proyecto {{name}}',
  nodeLabel: '{{title}}, estado {{status}}',
});
i18n.addResourceBundle('en', NS, {
  perMonth: '{{v}}/mo',
  contaboVps: 'Contabo VPS',
  perYear: '{{v}}/yr',
  included: 'Included',
  expiresReal: 'Expires (actual)',
  expiresCom: 'Expires (commercial)',
  holder: 'Holder',
  company: 'Company',
  client: 'Customer',
  domain: 'Domain',
  managedDns: 'Managed DNS',
  p1Name: 'Tourism website',
  p1Desc: 'Public site, online bookings and communications',
  awsOneZone: 'AWS · 1 zone',
  queriesMonth: 'Queries/month',
  records: 'Records',
  health: 'Health',
  cdn: 'Content delivery network (CDN)',
  trafficMonth: 'Traffic/month',
  cacheHits: 'Cache hit rate',
  mainPop: 'Main PoP',
  cpanelMail: 'cPanel email',
  corpMail: 'Business email',
  mailboxes: 'Mailboxes',
  usage: 'Usage',
  mxRecords: 'MX records',
  vps: 'Virtual server (VPS)',
  disk: 'Disk',
  website: 'Website',
  siteBlog: 'Public site + blog',
  onVps: 'On Contabo VPS',
  plugins: 'Plugins',
  pluginsValue: '23 (2 to update)',
  lastBackup: 'Last backup',
  loadTime: 'Load time',
  bookingEngine: 'Booking engine',
  bookingSystem: 'Booking system',
  customLaravel: 'Custom system (Laravel)',
  internalTeam: 'In-house team · on VPS',
  jobQueue: 'Job queue',
  pendingJobs: '312 pending',
  version: 'Version',
  ticket: 'Ticket',
  bulkMail: 'Bulk email sending',
  mailingTx: 'Mailing and transactional',
  sendsMonth: 'Sends/month',
  deliverability: 'Deliverability',
  bounces: 'Bounces',
  origin: 'origin',
  p2Desc: 'Collaboration and email for the admin team',
  sharedZone: 'AWS · shared zone',
  mailCollab: 'Email and collaboration',
  licenses: 'Licenses',
  storage: 'Storage',
  servers: 'Servers',
  own: 'Own',
  webHosting: 'Web hosting',
  virtualServer: 'Virtual server',
  plan: 'Plan',
  cycle: 'Cycle',
  expires: 'Expires',
  presence: 'Web presence',
  contracted: 'Contracted components',
  stOk: 'operational',
  stWarn: 'needs attention',
  stDanger: 'has an incident',
  diagramLabel: 'Component diagram for project {{name}}',
  nodeLabel: '{{title}}, status {{status}}',
});
const tx = (key: string, opts?: Record<string, unknown>): string => String(i18n.t(`${NS}:${key}`, opts ?? {}));

export type MapSt = 'ok' | 'warn' | 'danger';
export interface MapNode {
  k: string;
  col: number;
  row: number;
  ic: string;
  t: string;
  cli: string;
  sub: string;
  prov: string;
  st: MapSt;
  info: [string, string][];
  cost: string;
  price: string;
}
export interface MapProject {
  n: string;
  d: string;
  nodes: MapNode[];
  edges: [string, string, string][];
}

export function projectsOf(c: Client, money: (v: number, c: Cur) => string): MapProject[] {
  if (c.id === 'CL-1001')
    return [
      {
        n: tx('p1Name'),
        d: tx('p1Desc'),
        nodes: [
          { k: 'dom', col: 0, row: 1, ic: 'globe', t: 'andestravel.pe', cli: tx('domain'), sub: 'PoloDomains', prov: 'PoloDomains', st: 'ok', info: [[tx('expiresReal'), fD(addD(TODAY, 156))], [tx('expiresCom'), fD(addD(TODAY, 141))], [tx('holder'), tx('company')]], cost: tx('perMonth', { v: 'US$ 2.90' }), price: tx('perYear', { v: 'S/ 129' }) },
          { k: 'dns', col: 1, row: 1, ic: 'net', t: 'DNS Route 53', cli: tx('managedDns'), sub: tx('awsOneZone'), prov: 'AWS', st: 'ok', info: [[tx('queriesMonth'), '2.1 M'], [tx('records'), '34'], [tx('health'), 'OK']], cost: tx('perMonth', { v: 'US$ 1.35' }), price: tx('perMonth', { v: 'S/ 8' }) },
          { k: 'cdn', col: 2, row: 0, ic: 'layers', t: 'CDN Bunny.net', cli: tx('cdn'), sub: 'Pull zone andestravel', prov: 'Bunny.net', st: 'ok', info: [[tx('trafficMonth'), '184 GB'], [tx('cacheHits'), '93 %'], [tx('mainPop'), 'Lima']], cost: tx('perMonth', { v: 'US$ 1.84' }), price: tx('perMonth', { v: 'S/ 25' }) },
          { k: 'mail', col: 2, row: 2, ic: 'mail', t: tx('cpanelMail'), cli: tx('corpMail'), sub: 'BH-RES-02', prov: 'BanaHosting (reseller)', st: 'ok', info: [[tx('mailboxes'), '18'], [tx('usage'), '7.4 / 20 GB'], [tx('mxRecords'), 'OK']], cost: tx('perMonth', { v: 'US$ 1.10' }), price: tx('perYear', { v: 'S/ 349' }) },
          { k: 'vps', col: 3, row: 0, ic: 'cpu', t: tx('contaboVps'), cli: tx('vps'), sub: 'Cloud VPS 20 · 6 vCPU', prov: 'Contabo', st: 'ok', info: [['CPU', '38 %'], ['RAM', '7.1 / 12 GB'], [tx('disk'), '61 %'], ['IP', '203.0.113.201']], cost: tx('perMonth', { v: 'US$ 9.50' }), price: tx('perMonth', { v: 'S/ 180' }) },
          { k: 'wp', col: 4, row: 0, ic: 'box', t: 'WordPress 6.6', cli: tx('website'), sub: tx('siteBlog'), prov: tx('onVps'), st: 'ok', info: [[tx('plugins'), tx('pluginsValue')], [tx('lastBackup'), '08/10 02:00'], [tx('loadTime'), '1.4 s']], cost: tx('included'), price: tx('included') },
          { k: 'app', col: 4, row: 1, ic: 'code', t: tx('bookingEngine'), cli: tx('bookingSystem'), sub: tx('customLaravel'), prov: tx('internalTeam'), st: 'warn', info: [[tx('jobQueue'), tx('pendingJobs')], [tx('version'), '2.8.1'], [tx('ticket'), 'TK-26410']], cost: tx('perMonth', { v: '6 h' }), price: tx('perMonth', { v: 'S/ 540' }) },
          { k: 'mkt', col: 4, row: 2, ic: 'send', t: 'Elastic Email', cli: tx('bulkMail'), sub: tx('mailingTx'), prov: 'Elastic Email', st: 'ok', info: [[tx('sendsMonth'), '12,400'], [tx('deliverability'), '98.6 %'], [tx('bounces'), '0.9 %']], cost: tx('perMonth', { v: 'US$ 6.20' }), price: tx('perMonth', { v: 'S/ 85' }) },
        ],
        edges: [['dom', 'dns', 'NS'], ['dns', 'cdn', 'CNAME'], ['dns', 'mail', 'MX'], ['cdn', 'vps', tx('origin')], ['vps', 'wp', ''], ['vps', 'app', ''], ['app', 'mkt', 'SMTP']],
      },
      {
        n: tx('corpMail'),
        d: tx('p2Desc'),
        nodes: [
          { k: 'd2', col: 0, row: 0, ic: 'globe', t: 'andestravelexperience.com', cli: tx('domain'), sub: 'Namecheap', prov: 'Namecheap', st: 'warn', info: [[tx('expiresReal'), fD(addD(TODAY, 19))], [tx('expiresCom'), fD(addD(TODAY, 4))], [tx('holder'), tx('client')]], cost: tx('perMonth', { v: 'US$ 0.95' }), price: tx('perYear', { v: 'S/ 69' }) },
          { k: 'dn2', col: 1, row: 0, ic: 'net', t: 'DNS Route 53', cli: tx('managedDns'), sub: tx('sharedZone'), prov: 'AWS', st: 'ok', info: [[tx('records'), '12']], cost: tx('perMonth', { v: 'US$ 0.50' }), price: tx('included') },
          { k: 'gw', col: 2, row: 0, ic: 'mail', t: 'Google Workspace', cli: tx('mailCollab'), sub: 'Business Starter × 14', prov: 'Google Workspace', st: 'ok', info: [[tx('licenses'), '14 / 14'], [tx('storage'), '148 / 420 GB'], ['SPF/DKIM', 'OK']], cost: tx('perMonth', { v: 'US$ 100.80' }), price: tx('perMonth', { v: 'S/ 378' }) },
        ],
        edges: [['d2', 'dn2', 'NS'], ['dn2', 'gw', 'MX']],
      },
    ];
  const ns: MapNode[] = [];
  const es: [string, string, string][] = [];
  const dm = c.domains[0];
  const host = c.services.find((s) => s.t === 'Hosting cPanel' || s.t === 'VPS administrado');
  if (dm) {
    ns.push({ k: 'd', col: 0, row: 1, ic: 'globe', t: dm.d, cli: tx('domain'), sub: dm.reg, prov: dm.reg, st: diffD(dm.real, TODAY) < 15 ? 'warn' : 'ok', info: [[tx('expiresReal'), fD(dm.real)], [tx('expiresCom'), fD(dm.com)], [tx('holder'), dm.tit]], cost: tx('perMonth', { v: 'US$ 1.10' }), price: tx('perYear', { v: 'S/ 79' }) });
    ns.push({ k: 'n', col: 1, row: 1, ic: 'net', t: 'DNS', cli: tx('managedDns'), sub: dm.ns, prov: dm.ns === 'Route 53' ? 'AWS' : dm.ns === 'Bunny DNS' ? 'Bunny.net' : tx('own'), st: 'ok', info: [[tx('servers'), dm.ns]], cost: '—', price: tx('included') });
    es.push(['d', 'n', 'NS']);
  }
  if (host) {
    ns.push({
      k: 'h', col: 2, row: 1, ic: host.ic, t: host.t, cli: host.t === 'Hosting cPanel' ? tx('webHosting') : tx('virtualServer'), sub: host.node || host.plan, prov: host.prov, st: host.st === 'Activo' ? 'ok' : 'danger',
      info: [[tx('plan'), host.plan], [tx('cycle'), host.cy], [tx('expires'), fD(host.due)]], cost: host.node && host.node.startsWith('BH') ? tx('perMonth', { v: 'US$ 0.57' }) : tx('perMonth', { v: 'US$ 3.20' }), price: money(host.price, host.cur),
    });
    if (dm) es.push(['n', 'h', 'A']);
  }
  let r = 0;
  c.services
    .filter((s) => s !== host)
    .forEach((s) => {
      ns.push({ k: 's' + r, col: 3, row: r, ic: s.ic, t: s.t, cli: s.t, sub: s.plan, prov: s.prov, st: s.st === 'Activo' ? 'ok' : 'danger', info: [[tx('cycle'), s.cy], [tx('expires'), fD(s.due)]], cost: '—', price: money(s.price, s.cur) });
      es.push([host ? 'h' : dm ? 'n' : 's0', 's' + r, s.t.includes('Workspace') || s.t.includes('365') ? 'MX' : '']);
      r++;
    });
  if (!ns.length) return [];
  return [{ n: tx('presence'), d: tx('contracted'), nodes: ns, edges: es.filter((e) => e[0] !== e[1]) }];
}

const stLabel = (s: MapSt) => tx(s === 'ok' ? 'stOk' : s === 'warn' ? 'stWarn' : 'stDanger');
const tr = (t: string, m: number) => (t.length > m ? t.slice(0, m - 1) + '…' : t);
const isDom = (k: string) => k === 'dom' || k === 'd' || k === 'd2';

export function nodeTitle(n: MapNode, clientView: boolean) {
  return clientView ? n.cli : n.t;
}
function nodeSub(n: MapNode, clientView: boolean) {
  return clientView ? (isDom(n.k) ? n.t : n.cli === n.t ? '' : n.t) : n.sub;
}

type SvgIcon = (p: Record<string, unknown>) => JSX.Element;

export function MapSvg({ p, sel, clientView, onSel }: { p: MapProject; sel: string | null; clientView: boolean; onSel: (k: string) => void }) {
  const { t } = useTranslation(NS);
  const W = 160, H = 62, CW = 218, RH = 96, P = 20;
  const maxC = Math.max(...p.nodes.map((n) => n.col));
  const maxR = Math.max(2, ...p.nodes.map((n) => n.row));
  const vw = P * 2 + maxC * CW + W;
  const vh = P * 2 + maxR * RH + H;
  const pos: Record<string, { x: number; y: number; n: MapNode }> = Object.fromEntries(p.nodes.map((n) => [n.k, { x: P + n.col * CW, y: P + n.row * RH, n }]));
  const onKey = (e: KeyboardEvent<SVGGElement>, k: string) => {
    if (e.key === 'Enter' || e.key === ' ') {
      e.preventDefault();
      onSel(k);
    }
  };
  return (
    <svg viewBox={`0 0 ${vw} ${vh}`} role="group" aria-label={t('diagramLabel', { name: p.n })} style={{ minWidth: Math.min(820, vw), maxWidth: vw * 1.25, width: '100%' }}>
      <defs>
        <marker id="arr" viewBox="0 0 10 10" refX="9" refY="5" markerWidth="7" markerHeight="7" orient="auto-start-reverse">
          <path d="M0 0 10 5 0 10z" fill="var(--brand-line)" />
        </marker>
      </defs>
      {p.edges.map(([a, b, l], i) => {
        const A = pos[a], B = pos[b];
        if (!A || !B) return null;
        let x1: number, y1: number, x2: number, y2: number, d: string;
        if (B.n.col > A.n.col) {
          x1 = A.x + W; y1 = A.y + H / 2; x2 = B.x; y2 = B.y + H / 2;
          const mx = (x1 + x2) / 2;
          d = `M${x1} ${y1}C${mx} ${y1} ${mx} ${y2} ${x2 - 2} ${y2}`;
        } else if (B.n.col < A.n.col) {
          x1 = A.x; y1 = A.y + H / 2; x2 = B.x + W; y2 = B.y + H / 2;
          const mx = (x1 + x2) / 2;
          d = `M${x1} ${y1}C${mx} ${y1} ${mx} ${y2} ${x2 + 2} ${y2}`;
        } else {
          x1 = A.x + W / 2; y1 = A.y + (B.y > A.y ? H : 0); x2 = B.x + W / 2; y2 = B.y + (B.y > A.y ? 0 : H);
          d = `M${x1} ${y1}L${x2} ${y2 + (B.y > A.y ? -2 : 2)}`;
        }
        const lx = (x1 + x2) / 2, ly = (y1 + y2) / 2, w = l.length * 6.6 + 10;
        return (
          <g key={i}>
            <path className="medge" d={d} markerEnd="url(#arr)" />
            {l ? (
              <>
                <rect className="medge-bg" x={lx - w / 2} y={ly - 9} width={w} height={18} rx={4} />
                <text className="medge-l" x={lx} y={ly + 4} textAnchor="middle">
                  {l}
                </text>
              </>
            ) : null}
          </g>
        );
      })}
      {p.nodes.map((n) => {
        const { x, y } = pos[n.k];
        const title = nodeTitle(n, clientView);
        const sub = nodeSub(n, clientView);
        const Ic = ((ICONS as Record<string, unknown>)[n.ic] || ICONS.dot) as SvgIcon;
        return (
          <g key={n.k} className={`mnode${sel === n.k ? ' sel' : ''}`} tabIndex={0} role="button" aria-pressed={sel === n.k} aria-label={t('nodeLabel', { title: `${title}${sub ? ', ' + sub : ''}`, status: stLabel(n.st) })} onClick={() => onSel(n.k)} onKeyDown={(e) => onKey(e, n.k)}>
            <title>{`${n.t} — ${n.sub}`}</title>
            <rect className="box" x={x} y={y} width={W} height={H} rx={9} />
            <Ic className="ic" x={x + 10} y={y + 11} width={20} height={20} aria-hidden="true" focusable="false" />
            <text className="t" x={x + 38} y={y + 25}>
              {tr(title, 17)}
            </text>
            {sub ? (
              <text className="s" x={x + 38} y={y + 43}>
                {tr(sub, 20)}
              </text>
            ) : null}
            <circle className={`mdot ${n.st}`} cx={x + W - 11} cy={y + 11} r={4.5} />
          </g>
        );
      })}
    </svg>
  );
}
