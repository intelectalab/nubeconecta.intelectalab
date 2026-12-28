/**
 * Piezas del panel de indicadores: tarjeta (kCard), barra de filtros,
 * modal de definición y fórmula (kInfo), modal de metas (kGoals) y gráficos
 * por grupo (kCharts). Prototipo l.2938-3075.
 */
import { useState, type ReactNode } from 'react';
import { useTranslation } from 'react-i18next';
import i18n from '../../../i18n';
import { useApp } from '../../../app/context';
import { Icon } from '../../../components/Icon';
import { Modal } from '../../../components/Modal';
import { Chip, Kv } from '../../../components/ui';
import {
  AGENTS, BR, BRANDS, BRAND_SHARE, CATF, CHANNELS, COSTR, GOALS, KBY, KD, KG, ME, NF0, NF2, NODES, PACC, STAGES, SYM, TC,
  compact, conv, fLeads, kCmpOff, kDelta, kFmt, kGoal, kGroups, kLabels, kLen, kPerLabel, kPrev, kSpark, kStatus,
} from '../../../data';
import type { KpiDef, KpiFilter } from '../../../data';
import { ChartBox, CC, Spark, type ChartSpec } from './charts';
import { kValQ } from './kds';
import { CAT_OPTS, CUR_OPTS, PER_OPTS, RANGE_MONTHS, cmpLabel, type KpiBase } from './state';

// Textos propios de la vista, co-ubicados en su espacio de nombres.
const NS = 'kpi-parts';
i18n.addResourceBundle('es', NS, {
  defFormulaOf: 'Definición y fórmula de {{name}}',
  defFormula: 'Definición y fórmula',
  unpinName: 'Desfijar {{name}}',
  pinName: 'Fijar {{name}}',
  unpin: 'Desfijar',
  pinTop: 'Fijar arriba',
  moveBefore: 'Mover antes',
  moveAfter: 'Mover después',
  hideName: 'Ocultar {{name}}',
  hide: 'Ocultar',
  ariaLoading: '{{name}}: cargando dato real…',
  ariaNoData: '{{name}}: sin datos. Ver detalle',
  ariaReal: '{{name}}: {{value}} (dato real del mes). Ver detalle',
  ariaTrend: '{{name}}: {{value}}, {{trend}} {{delta}} vs {{period}}. Ver detalle',
  trendBetter: 'mejora',
  trendWorse: 'empeora',
  trendSame: 'sin cambio',
  lastYearLc: 'año anterior',
  prevPeriodLc: 'periodo anterior',
  loading: 'Cargando…',
  noData: 'Sin datos',
  realData: 'Dato real',
  thisMonth: 'este mes',
  illustrative: 'ilustrativo',
  goalValue: 'Meta {{value}}',
  period: 'Periodo',
  from: 'Desde',
  to: 'Hasta',
  compareWith: 'Comparar con',
  prevPeriod: 'Periodo anterior',
  samePeriodLastYear: 'Mismo periodo del año anterior',
  prevYear: 'Año anterior',
  brand: 'Marca',
  allBrands: 'Todas las marcas',
  allBrandsLc: 'todas las marcas',
  currency: 'Moneda',
  category: 'Categoría',
  owner: 'Responsable',
  allOwners: 'Todos',
  close: 'Cerrar',
  viewDetail: 'Ver detalle',
  definition: 'Definición',
  formula: 'Fórmula',
  direction: 'Dirección deseada',
  higherBetter: '▲ Mayor es mejor',
  lowerBetter: '▼ Menor es mejor',
  higherBetterLc: '▲ mayor es mejor',
  lowerBetterLc: '▼ menor es mejor',
  aggregation: 'Agregación',
  aggSum: 'Suma del periodo',
  aggAvg: 'Promedio del periodo',
  aggLast: 'Valor al cierre del periodo',
  status: 'Estado',
  statusHelp: 'En meta: alcanza la meta · En riesgo: a menos de 10 % · Fuera: más lejos',
  unitDays: 'días',
  unitHours: 'horas',
  unitCount: 'cantidad',
  noChanges: 'Sin cambios',
  noChangesText: 'No modificó ninguna meta.',
  goalsSaved: 'Metas guardadas',
  goalsSavedText: '{{n}} metas · {{brand}} · {{period}}',
  goalsTitle: 'Metas por indicador',
  goalsSub: 'Se aplican al marcar estado y barra de avance de cada tarjeta',
  cancel: 'Cancelar',
  saveGoals: 'Guardar metas',
  group: 'Grupo',
  all: 'Todas',
  periodMonth: 'Mes',
  periodQuarter: 'Trimestre',
  periodYear: 'Año',
  periodMonthLc: 'mes',
  periodQuarterLc: 'trimestre',
  periodYearLc: 'año',
  indicator: 'Indicador',
  current: 'Actual',
  goal: 'Meta',
  unit: 'Unidad',
  goalOf: 'Meta de {{name}}',
  invalidNumber: 'Ingrese un número mayor o igual a 0.',
  chMrrWaterfall: 'Cascada de MRR',
  start: 'Inicio',
  new: 'Nuevos',
  expansions: 'Expansiones',
  churned: 'Bajas',
  contractions: 'Contracciones',
  end: 'Fin',
  chMrrTrend: 'Tendencia de MRR',
  chMrrTrendSub: '12 periodos · línea punteada: periodo comparado',
  chSalesChannel: 'Ventas por canal y marca',
  newCustomersSub: 'clientes nuevos · {{period}}',
  chOnlineQuote: 'En línea vs. cotización',
  closedShare: 'partes de las ventas cerradas',
  salesCount: '{{n}} ventas',
  online: 'En línea',
  quote: 'Cotización',
  chFunnel: 'Embudo por etapa',
  chFunnelSub: 'valor acumulado que alcanzó cada etapa · % de paso',
  chConvChannel: 'Conversión por canal',
  wonClosed: 'ganados ÷ cerrados',
  chCycle: 'Ciclo de venta',
  avgDays: 'días promedio',
  cycle: 'Ciclo',
  compared: 'Comparado',
  chInvoiced: 'Facturado, cobrado y reconocido',
  periods12: '12 periodos',
  invoiced: 'Facturado',
  collected: 'Cobrado',
  recognized: 'Reconocido',
  notDue: 'Por vencer',
  chAging: 'Deuda por antigüedad',
  last6: 'últimos 6 periodos',
  chMargin: 'Margen bruto por servicio',
  chProviderCost: 'Costos por proveedor',
  chProviderCostSub: 'US$ / mes convertido a S/',
  chSuspReact: 'Suspensiones vs. reactivaciones',
  suspensions: 'Suspensiones',
  reactivations: 'Reactivaciones',
  chPromises: 'Compromisos de pago',
  keptVsBroken: 'cumplidos vs. incumplidos',
  kept: 'Cumplidos',
  broken: 'Incumplidos',
  chVouchers: 'Vouchers validados',
  vouchersSub: 'y horas promedio de validación',
  vouchers: 'Vouchers',
  chNodes: 'Uso por nodo',
  thresholds: 'umbrales 70 · 85 · 95 %',
  availability: 'Disponibilidad',
  monitorsPct: '% de los monitores',
  target999: 'Meta 99.9 %',
  chMigration: 'Avance de migración',
  migratedPct: '% de cuentas migradas',
  progress: 'Avance',
  dayMon: 'Lun',
  dayTue: 'Mar',
  dayWed: 'Mié',
  dayThu: 'Jue',
  dayFri: 'Vie',
  daySat: 'Sáb',
  daySun: 'Dom',
  chLoad: 'Carga por técnico y día',
  chLoadSub: 'tickets atendidos · últimos 7 días',
  chSla: 'Cumplimiento de SLA',
  chTicketsTech: 'Tickets por técnico',
  chComplaints: 'Hojas recibidas y respondidas en plazo',
  received: 'Recibidas',
  onTime: 'En plazo',
  chConvBrand: 'Conversión por marca',
  sessionsPct: '% de sesiones con pedido',
  chWhois: 'Búsquedas WHOIS vs. registros',
  chWhoisSub: 'eje compartido en escala de registros ×50',
  searches50: 'Búsquedas ÷ 50',
  registrations: 'Registros',
});
i18n.addResourceBundle('en', NS, {
  defFormulaOf: 'Definition and formula of {{name}}',
  defFormula: 'Definition and formula',
  unpinName: 'Unpin {{name}}',
  pinName: 'Pin {{name}}',
  unpin: 'Unpin',
  pinTop: 'Pin to top',
  moveBefore: 'Move earlier',
  moveAfter: 'Move later',
  hideName: 'Hide {{name}}',
  hide: 'Hide',
  ariaLoading: '{{name}}: loading actual data…',
  ariaNoData: '{{name}}: no data. View details',
  ariaReal: '{{name}}: {{value}} (actual data for the month). View details',
  ariaTrend: '{{name}}: {{value}}, {{trend}} {{delta}} vs {{period}}. View details',
  trendBetter: 'improved',
  trendWorse: 'worsened',
  trendSame: 'unchanged',
  lastYearLc: 'previous year',
  prevPeriodLc: 'previous period',
  loading: 'Loading…',
  noData: 'No data',
  realData: 'Actual data',
  thisMonth: 'this month',
  illustrative: 'illustrative',
  goalValue: 'Target {{value}}',
  period: 'Period',
  from: 'From',
  to: 'To',
  compareWith: 'Compare with',
  prevPeriod: 'Previous period',
  samePeriodLastYear: 'Same period last year',
  prevYear: 'Previous year',
  brand: 'Brand',
  allBrands: 'All brands',
  allBrandsLc: 'all brands',
  currency: 'Currency',
  category: 'Category',
  owner: 'Owner',
  allOwners: 'All',
  close: 'Close',
  viewDetail: 'View details',
  definition: 'Definition',
  formula: 'Formula',
  direction: 'Desired direction',
  higherBetter: '▲ Higher is better',
  lowerBetter: '▼ Lower is better',
  higherBetterLc: '▲ higher is better',
  lowerBetterLc: '▼ lower is better',
  aggregation: 'Aggregation',
  aggSum: 'Sum over the period',
  aggAvg: 'Average over the period',
  aggLast: 'Value at period end',
  status: 'Status',
  statusHelp: 'On target: meets the target · At risk: within 10% · Off target: further away',
  unitDays: 'days',
  unitHours: 'hours',
  unitCount: 'count',
  noChanges: 'No changes',
  noChangesText: 'You did not change any target.',
  goalsSaved: 'Targets saved',
  goalsSavedText: '{{n}} targets · {{brand}} · {{period}}',
  goalsTitle: 'Targets by indicator',
  goalsSub: 'Used to set each card\'s status and progress bar',
  cancel: 'Cancel',
  saveGoals: 'Save targets',
  group: 'Group',
  all: 'All',
  periodMonth: 'Month',
  periodQuarter: 'Quarter',
  periodYear: 'Year',
  periodMonthLc: 'month',
  periodQuarterLc: 'quarter',
  periodYearLc: 'year',
  indicator: 'Indicator',
  current: 'Current',
  goal: 'Target',
  unit: 'Unit',
  goalOf: 'Target for {{name}}',
  invalidNumber: 'Enter a number greater than or equal to 0.',
  chMrrWaterfall: 'MRR waterfall',
  start: 'Start',
  new: 'New',
  expansions: 'Expansions',
  churned: 'Churn',
  contractions: 'Contractions',
  end: 'End',
  chMrrTrend: 'MRR trend',
  chMrrTrendSub: '12 periods · dashed line: comparison period',
  chSalesChannel: 'Sales by channel and brand',
  newCustomersSub: 'new customers · {{period}}',
  chOnlineQuote: 'Online vs. quote',
  closedShare: 'share of closed sales',
  salesCount: '{{n}} sales',
  online: 'Online',
  quote: 'Quote',
  chFunnel: 'Funnel by stage',
  chFunnelSub: 'cumulative value reaching each stage · pass-through %',
  chConvChannel: 'Conversion by channel',
  wonClosed: 'won ÷ closed',
  chCycle: 'Sales cycle',
  avgDays: 'average days',
  cycle: 'Cycle',
  compared: 'Compared',
  chInvoiced: 'Invoiced, collected and recognized',
  periods12: '12 periods',
  invoiced: 'Invoiced',
  collected: 'Collected',
  recognized: 'Recognized',
  notDue: 'Not yet due',
  chAging: 'Debt aging',
  last6: 'last 6 periods',
  chMargin: 'Gross margin by service',
  chProviderCost: 'Costs by provider',
  chProviderCostSub: 'US$ / month converted to S/',
  chSuspReact: 'Suspensions vs. reactivations',
  suspensions: 'Suspensions',
  reactivations: 'Reactivations',
  chPromises: 'Payment promises',
  keptVsBroken: 'kept vs. broken',
  kept: 'Kept',
  broken: 'Broken',
  chVouchers: 'Validated vouchers',
  vouchersSub: 'and average validation hours',
  vouchers: 'Vouchers',
  chNodes: 'Usage by node',
  thresholds: 'thresholds 70 · 85 · 95%',
  availability: 'Availability',
  monitorsPct: '% of monitors',
  target999: 'Target 99.9%',
  chMigration: 'Migration progress',
  migratedPct: '% of accounts migrated',
  progress: 'Progress',
  dayMon: 'Mon',
  dayTue: 'Tue',
  dayWed: 'Wed',
  dayThu: 'Thu',
  dayFri: 'Fri',
  daySat: 'Sat',
  daySun: 'Sun',
  chLoad: 'Workload by technician and day',
  chLoadSub: 'tickets handled · last 7 days',
  chSla: 'SLA compliance',
  chTicketsTech: 'Tickets by technician',
  chComplaints: 'Complaint forms received and answered on time',
  received: 'Received',
  onTime: 'On time',
  chConvBrand: 'Conversion by brand',
  sessionsPct: '% of sessions with an order',
  chWhois: 'WHOIS searches vs. registrations',
  chWhoisSub: 'shared axis on registration scale ×50',
  searches50: 'Searches ÷ 50',
  registrations: 'Registrations',
});

/**
 * KPIs que el backend (/admin/kpis) puede devolver con dato real. Durante la
 * carga inicial se muestran como «cargando» en vez del valor ilustrativo, para
 * que no parpadee un número falso antes de llegar el real. Los demás KPIs son
 * siempre ilustrativos y se pintan de una vez (no parpadean).
 */
export const REAL_KPI_IDS = new Set<string>([
  // Cálculo en vivo (KpiController).
  'facturado', 'vencido', 'porvencer', 'mrr', 'arr', 'cobrado', 'vouch',
  'embudo', 'ganados', 'tkab', 'activos', 'domv', 'rrec',
  // Desde kpi_snapshots (DSH): el backend los sirve cuando el usuario tiene el permiso de la fuente.
  'nuevos', 'perdidos', 'churn', 'arpu', 'ltv', 'enlinea',
  'conv', 'ciclo', 'sinseg',
  'reconocido', 'dso', 'costos', 'refact', 'comis', 'recargos',
  'compcump', 'compinc', 'susp', 'react',
  'renov', 'migra', 'bkok', 'uptime', 'inc',
  'fr', 'sol', 'sla', 'csat', 'carga',
  'rplazo', 'rvenc', 'rtiempo',
  'ped', 'carr', 'convw', 'whois', 'regs',
]);

/* ---------- Tarjeta de indicador ---------- */
export interface KCardProps {
  k: KpiDef;
  F: KpiFilter;
  pinned: boolean;
  onOpen: (id: string) => void;
  onInfo: (id: string) => void;
  onPin: (id: string) => void;
  /** Modo personalización: índice y total para mover/ocultar */
  custom?: { idx: number; n: number; onMove: (id: string, d: -1 | 1) => void; onHide: (id: string) => void } | null;
  /** Valor REAL del indicador (del backend). Si está, se muestra en vez del simulado y se oculta la tendencia/meta simuladas. */
  real?: number;
  /** Carga inicial del backend en curso: en los KPIs con dato real muestra «cargando» en vez del valor ilustrativo (evita el parpadeo). */
  loading?: boolean;
  /** Modo real (no demo): sin dato del backend se muestra «Sin datos», nunca un valor simulado. */
  live?: boolean;
}
export function KCard({ k, F, pinned, onOpen, onInfo, onPin, custom, real, loading, live }: KCardProps) {
  const { t } = useTranslation(NS);
  const isReal = typeof real === 'number' && Number.isFinite(real);
  const pending = !!loading && !isReal && REAL_KPI_IDS.has(k.id);
  // En producción no se inventan cifras: sin dato real (y sin carga en curso) la tarjeta
  // dice «Sin datos». El valor ilustrativo solo se usa en la demo (live = false).
  const noData = !!live && !isReal && !pending;
  const v = isReal ? (real as number) : kValQ(k, F);
  const p = kPrev(k, F);
  const dl = kDelta(k, v, p);
  const g = kGoal(k, F);
  const [st, sc, r] = kStatus(k, v, g);
  const cur = F.cur;
  return (
    <article className="card kc" data-kid={k.id}>
      <div className="kc-h">
        <button type="button" className="kc-t" onClick={() => onOpen(k.id)}>
          {k.n}
        </button>
        <span className="kc-tools">
          <button type="button" className="kc-ib" onClick={() => onInfo(k.id)} aria-label={t('defFormulaOf', { name: k.n })} title={t('defFormula')}>
            ⓘ
          </button>
          <button type="button" className={`kc-ib${pinned ? ' on' : ''}`} onClick={() => onPin(k.id)} aria-pressed={pinned} aria-label={t(pinned ? 'unpinName' : 'pinName', { name: k.n })} title={pinned ? t('unpin') : t('pinTop')}>
            <Icon name="bolt" size="sm" />
          </button>
          {custom ? (
            <>
              <button type="button" className="kc-ib" data-move={`${k.id}|-1`} onClick={() => custom.onMove(k.id, -1)} aria-label={t('moveBefore')} disabled={custom.idx === 0}>
                ←
              </button>
              <button type="button" className="kc-ib" data-move={`${k.id}|1`} onClick={() => custom.onMove(k.id, 1)} aria-label={t('moveAfter')} disabled={custom.idx === custom.n - 1}>
                →
              </button>
              <button type="button" className="kc-ib" onClick={() => custom.onHide(k.id)} aria-label={t('hideName', { name: k.n })} title={t('hide')}>
                <Icon name="x" size="sm" />
              </button>
            </>
          ) : null}
        </span>
      </div>
      <button
        type="button"
        className="kc-b"
        onClick={() => onOpen(k.id)}
        aria-label={
          pending
            ? t('ariaLoading', { name: k.n })
            : noData
            ? t('ariaNoData', { name: k.n })
            : isReal
            ? t('ariaReal', { name: k.n, value: kFmt(k, v, cur) })
            : t('ariaTrend', { name: k.n, value: kFmt(k, v, cur), trend: t(dl.cls === 'good' ? 'trendBetter' : dl.cls === 'bad' ? 'trendWorse' : 'trendSame'), delta: dl.txt.slice(2), period: t(F.kCmp === 'anual' ? 'lastYearLc' : 'prevPeriodLc') })
        }
      >
        {pending ? (
          <>
            <span className="kc-v num"><span className="skel" style={{ display: 'inline-block', width: 96, height: 22, verticalAlign: 'middle' }} /></span>
            <span className="kc-row"><span className="kc-vs">{t('loading')}</span></span>
          </>
        ) : noData ? (
          <>
            <span className="kc-v num" style={{ color: 'var(--muted)' }}>—</span>
            <span className="kc-row"><span className="kc-vs">{t('noData')}</span></span>
          </>
        ) : isReal ? (
          <>
            <span className="kc-v num">{kFmt(k, v, cur, true)}</span>
            <span className="kc-row">
              <span className="kc-d good">{t('realData')}</span>
              <span className="kc-vs">{t('thisMonth')}</span>
            </span>
          </>
        ) : (
          <>
            <span className="kc-v num">{kFmt(k, v, cur, true)}</span>
            <span className="kc-row">
              <span className={`kc-d ${dl.cls}`}>{dl.txt}</span>
              <span className="kc-vs">vs {kFmt(k, p, cur, true)} · {t('illustrative')}</span>
            </span>
            <Spark v={kSpark(k, F)} cls={dl.cls} />
          </>
        )}
      </button>
      {isReal || pending || noData ? null : (
        <div className="kc-g">
          <div className="kc-gt">
            <span>{t('goalValue', { value: kFmt(k, g, cur, true) })}</span>
            <Chip kind={sc}>{st}</Chip>
          </div>
          <div className="bar thin">
            <i className={sc === 'ok' ? 'l1' : sc === 'warn' ? 'l2' : 'l4'} style={{ width: `${Math.min(100, r * 100)}%` }} />
          </div>
        </div>
      )}
    </article>
  );
}

/* ---------- Barra de filtros ---------- */
export function KpiFilters({ F, setF, resp, lead, label }: { F: KpiFilter; setF: <K extends keyof KpiBase>(k: K, v: KpiBase[K]) => void; resp: string[]; lead?: ReactNode; label: string }) {
  const { setBrand, setCur } = useApp();
  const { t } = useTranslation(NS);
  return (
    <section className="card kfilters" aria-label={label}>
      <div className="toolbar">
        {lead}
        <label className="field">
          {t('period')}
          <select className="select" value={F.kPer} onChange={(e) => setF('kPer', e.target.value as KpiBase['kPer'])}>
            {PER_OPTS.map(([v, l]) => (
              <option key={v} value={v}>
                {l}
              </option>
            ))}
          </select>
        </label>
        {F.kPer === 'rango' ? (
          <>
            <label className="field">
              {t('from')}
              <select className="select" value={F.kFrom} onChange={(e) => setF('kFrom', +e.target.value)}>
                {RANGE_MONTHS.map(([v, l]) => (
                  <option key={v} value={v}>
                    {l}
                  </option>
                ))}
              </select>
            </label>
            <label className="field">
              {t('to')}
              <select className="select" value={F.kTo} onChange={(e) => setF('kTo', +e.target.value)}>
                {RANGE_MONTHS.map(([v, l]) => (
                  <option key={v} value={v}>
                    {l}
                  </option>
                ))}
              </select>
            </label>
          </>
        ) : null}
        <label className="field">
          {t('compareWith')}
          <select className="select" value={F.kCmp} onChange={(e) => setF('kCmp', e.target.value as KpiBase['kCmp'])}>
            <option value="anterior">{t('prevPeriod')}</option>
            <option value="anual">{t('samePeriodLastYear')}</option>
          </select>
        </label>
        <label className="field">
          {t('brand')}
          <select className="select" value={F.brand} onChange={(e) => setBrand(e.target.value as KpiFilter['brand'])}>
            <option value="all">{t('allBrands')}</option>
            {BRANDS.map((b) => (
              <option key={b.id} value={b.id}>
                {b.n}
              </option>
            ))}
          </select>
        </label>
        <label className="field">
          {t('currency')}
          <select className="select" value={F.cur} onChange={(e) => setCur(e.target.value as KpiFilter['cur'])}>
            {CUR_OPTS.map(([v, l]) => (
              <option key={v} value={v}>
                {l}
              </option>
            ))}
          </select>
        </label>
        <label className="field">
          {t('category')}
          <select className="select" value={F.kCat} onChange={(e) => setF('kCat', e.target.value)}>
            {CAT_OPTS.map(([v, l]) => (
              <option key={v} value={v}>
                {l}
              </option>
            ))}
          </select>
        </label>
        <label className="field">
          {t('owner')}
          <select className="select" value={F.kResp} onChange={(e) => setF('kResp', e.target.value)}>
            <option value="">{t('allOwners')}</option>
            {resp.map((r) => (
              <option key={r} value={r}>
                {r}
              </option>
            ))}
          </select>
        </label>
      </div>
    </section>
  );
}

/* ---------- Definición y fórmula ---------- */
export function KpiInfoModal({ id, onClose, onOpen }: { id: string | null; onClose: () => void; onOpen: (id: string) => void }) {
  const { t } = useTranslation(NS);
  const k = id ? KBY[id] : null;
  return (
    <Modal
      open={!!k}
      onClose={onClose}
      title={k?.n}
      sub={k ? KG.find((g) => g[0] === k.g)?.[1] : undefined}
      footer={
        <>
          <button type="button" className="btn" onClick={onClose}>
            {t('close')}
          </button>
          {k ? (
            <button type="button" className="btn primary" onClick={() => onOpen(k.id)}>
              {t('viewDetail')}
            </button>
          ) : null}
        </>
      }
    >
      {k ? (
        <Kv
          items={[
            [t('definition'), k.def],
            [t('formula'), <span key="f" className="mono" style={{ fontWeight: 500 }}>{k.f}</span>],
            [t('direction'), k.dir === 'up' ? t('higherBetter') : t('lowerBetter')],
            [t('aggregation'), { sum: t('aggSum'), avg: t('aggAvg'), last: t('aggLast') }[k.agg]],
            [t('status'), t('statusHelp')],
          ]}
        />
      ) : null}
    </Modal>
  );
}

/* ---------- Metas por indicador ---------- */
const unitLabels = (t: (key: string) => string): Record<string, string> => ({ money: 'S/', pct: '%', days: t('unitDays'), hours: t('unitHours'), min: 'min', num: t('unitCount') });
const PERIOD_KEY = { mes: 'periodMonthLc', trimestre: 'periodQuarterLc', año: 'periodYearLc' } as const;
interface GoalDraft {
  g: string;
  b: KpiFilter['brand'];
  p: 'mes' | 'trimestre' | 'año';
  tmp: Record<string, number>;
}
export function GoalsModal({ open, group, F, onClose }: { open: boolean; group: string; F: KpiFilter; onClose: () => void }) {
  if (!open) return null;
  return <GoalsInner group={group} F={F} onClose={onClose} />;
}
function GoalsInner({ group, F, onClose }: { group: string; F: KpiFilter; onClose: () => void }) {
  const { role, toast, refresh, brandName } = useApp();
  const { t } = useTranslation(NS);
  const UNIT_L = unitLabels(t);
  const gs = kGroups(role);
  const [GD, setGD] = useState<GoalDraft>(() => ({ g: gs.some((x) => x[0] === group) ? group : gs[0][0], b: F.brand, p: F.kPer === 'rango' ? 'mes' : F.kPer, tmp: {} }));
  const [err, setErr] = useState('');
  const FG: KpiFilter = { ...F, brand: GD.b, kPer: GD.p };
  const ks = KD.filter((k) => k.g === GD.g);
  const n = Object.keys(GD.tmp).length;
  const save = () => {
    if (!n) {
      toast(t('noChanges'), t('noChangesText'), 'info');
      return;
    }
    Object.assign(GOALS, GD.tmp);
    onClose();
    toast(t('goalsSaved'), t('goalsSavedText', { n, brand: GD.b === 'all' ? t('allBrandsLc') : brandName(GD.b), period: t(PERIOD_KEY[GD.p]) }));
    refresh();
  };
  return (
    <Modal
      open
      wide
      onClose={onClose}
      title={t('goalsTitle')}
      sub={t('goalsSub')}
      initialFocus="select"
      footer={
        <>
          <button type="button" className="btn" onClick={onClose}>
            {t('cancel')}
          </button>
          <button type="button" className="btn primary" onClick={save}>
            <Icon name="check" size="sm" />
            {t('saveGoals')}{n ? ` (${n})` : ''}
          </button>
        </>
      }
    >
      <div className="form-grid" style={{ gridTemplateColumns: 'repeat(auto-fit, minmax(min(100%, 180px), 1fr))' }}>
        <label className="field">
          {t('group')}
          <select className="select" value={GD.g} onChange={(e) => setGD((d) => ({ ...d, g: e.target.value }))}>
            {gs.map(([v, l]) => (
              <option key={v} value={v}>
                {l}
              </option>
            ))}
          </select>
        </label>
        <label className="field">
          {t('brand')}
          <select className="select" value={GD.b} onChange={(e) => setGD((d) => ({ ...d, b: e.target.value as KpiFilter['brand'] }))}>
            <option value="all">{t('all')}</option>
            {BRANDS.map((b) => (
              <option key={b.id} value={b.id}>
                {b.n}
              </option>
            ))}
          </select>
        </label>
        <label className="field">
          {t('period')}
          <select className="select" value={GD.p} onChange={(e) => setGD((d) => ({ ...d, p: e.target.value as GoalDraft['p'] }))}>
            <option value="mes">{t('periodMonth')}</option>
            <option value="trimestre">{t('periodQuarter')}</option>
            <option value="año">{t('periodYear')}</option>
          </select>
        </label>
      </div>
      <div className="tw" style={{ border: '1px solid var(--border)', borderRadius: 8 }}>
        <table className="t">
          <thead>
            <tr>
              <th>{t('indicator')}</th>
              <th className="r">{t('current')}</th>
              <th className="r">{t('goal')}</th>
              <th>{t('unit')}</th>
            </tr>
          </thead>
          <tbody>
            {ks.map((k) => {
              const key = `${k.id}|${GD.b}|${GD.p}`;
              const cur = GD.tmp[key] ?? kGoal(k, FG);
              return (
                <tr key={key}>
                  <td>
                    <b>{k.n}</b>
                    <div className="sub">{k.dir === 'up' ? t('higherBetterLc') : t('lowerBetterLc')}</div>
                  </td>
                  <td className="r num">{kFmt(k, kValQ(k, FG), F.cur)}</td>
                  <td className="r">
                    <input
                      key={key}
                      className="input"
                      type="number"
                      step="any"
                      min={0}
                      defaultValue={+cur.toFixed(2)}
                      aria-label={t('goalOf', { name: k.n })}
                      style={{ width: 140, textAlign: 'right' }}
                      onBlur={(e) => {
                        const v = parseFloat(e.target.value);
                        if (!(v >= 0)) {
                          setErr(t('invalidNumber'));
                          return;
                        }
                        setErr('');
                        // Como el evento «change» del prototipo: solo cuenta si el valor cambió
                        if (GD.tmp[key] === undefined && e.target.value === e.target.defaultValue) return;
                        setGD((d) => ({ ...d, tmp: { ...d.tmp, [key]: v } }));
                      }}
                    />
                  </td>
                  <td className="sub">{UNIT_L[k.unit]}</td>
                </tr>
              );
            })}
          </tbody>
        </table>
      </div>
      <span className="err" role="alert">
        {err}
      </span>
    </Modal>
  );
}

/* ---------- Gráficos por grupo ---------- */
export function KpiGroupCharts({ g, F }: { g: string; F: KpiFilter }) {
  const { t } = useTranslation(NS);
  const L = kLabels(F);
  const sp = (id: string) => kSpark(KBY[id], F);
  const bf = BRAND_SHARE[F.brand] * CATF[F.kCat];
  const money0 = (v: number) => {
    const [x, c] = conv(v, 'PEN', F.cur);
    return `${SYM[c]} ${compact(x)}`;
  };
  const pct0 = (v: number) => NF0.format(v) + ' %';
  const n0 = (v: number) => NF0.format(v);
  const per = kPerLabel(F);
  const brands = BRANDS.filter((b) => F.brand === 'all' || b.id === F.brand);
  const boxes: { id: string; title: string; sub?: string; spec: ChartSpec; wide?: boolean }[] = [];
  const add = (id: string, title: string, sub: string, spec: ChartSpec, wide?: boolean) => boxes.push({ id, title, sub, spec, wide });
  const cmpN = F.kCmp === 'anual' ? t('prevYear') : t('prevPeriod');
  if (g === 'comercial') {
    const mrr = kValQ(KBY.mrr, F);
    const nu = mrr * 0.052, ex = mrr * 0.018, ba = mrr * 0.027, co = mrr * 0.006;
    const st2 = mrr - nu - ex + ba + co;
    add('wf', t('chMrrWaterfall'), per, { type: 'waterfall', fmt: money0, h: 240, items: [{ n: t('start'), v: st2, t: 'total' }, { n: t('new'), v: nu, t: 'up' }, { n: t('expansions'), v: ex, t: 'up' }, { n: t('churned'), v: ba, t: 'down' }, { n: t('contractions'), v: co, t: 'down' }, { n: t('end'), v: mrr, t: 'total' }] });
    add('mrrT', t('chMrrTrend'), t('chMrrTrendSub'), { type: 'line', labels: L, fmt: money0, series: [{ n: 'MRR', v: sp('mrr') }, { n: cmpN, v: kSpark(KBY.mrr, F, kCmpOff(F)), dash: true, c: 'var(--faint)' }] });
    const ch = CHANNELS.map((c, i) => [c, [31, 27, 9, 22, 11][i]] as [string, number]);
    add('canal', t('chSalesChannel'), t('newCustomersSub', { period: per }), { type: 'bars', labels: ch.map((c) => c[0]), fmt: n0, series: brands.map((b) => ({ n: b.n, v: ch.map((c) => Math.max(0, Math.round(c[1] * BRAND_SHARE[b.id] * kLen(F) * CATF[F.kCat] * 1.2))), c: CC[BRANDS.indexOf(b)] })) });
    const ol = kValQ(KBY.enlinea, F);
    add('olc', t('chOnlineQuote'), t('closedShare'), { type: 'donut', h: 200, fmt: (v) => t('salesCount', { n: NF0.format(v) }), items: [{ n: t('online'), v: Math.round(ol * kLen(F) * bf * 1.4) }, { n: t('quote'), v: Math.round((100 - ol) * kLen(F) * bf * 1.4) }] });
  }
  if (g === 'crm') {
    const st = STAGES.slice(0, 5).map((s2) => ({ n: s2 as string, v: 0 }));
    fLeads(F.brand).forEach((l) => {
      const i = STAGES.indexOf(l.stage);
      for (let j = 0; j <= Math.min(i, 4); j++) if (l.stage !== 'Perdido') st[j].v += l.val;
    });
    add('fun', t('chFunnel'), t('chFunnelSub'), { type: 'funnel', fmt: money0, items: st, h: 230 });
    add('convc', t('chConvChannel'), t('wonClosed'), { type: 'hbar', fmt: pct0, max: 100, items: CHANNELS.map((c, i) => ({ n: c, v: [16, 21, 12, 34, 9][i] * (1 + (kLen(F) - 1) * 0.01) })) });
    add('ciclo', t('chCycle'), t('avgDays'), { type: 'line', labels: L, fmt: (v) => NF0.format(v) + ' d', series: [{ n: t('cycle'), v: sp('ciclo') }, { n: t('compared'), v: kSpark(KBY.ciclo, F, kCmpOff(F)), dash: true, c: 'var(--faint)' }] }, true);
  }
  if (g === 'finanzas') {
    add('fcr', t('chInvoiced'), t('periods12'), { type: 'line', labels: L, fmt: money0, series: [{ n: t('invoiced'), v: sp('facturado') }, { n: t('collected'), v: sp('cobrado') }, { n: t('recognized'), v: sp('reconocido') }] }, true);
    const B = [t('notDue'), '1–30 d', '31–60 d', '61–90 d', '> 90 d'];
    const L6 = L.slice(6);
    add('aging', t('chAging'), t('last6'), { type: 'stack', labels: L6, fmt: money0, series: B.map((b, j) => ({ n: b, v: L6.map((_, i) => [30000, 15500, 3200, 1500, 2400][j] * bf * (1 + 0.04 * Math.sin(i + j)) * (1 - 0.02 * i)), c: ['var(--c1)', 'var(--c3)', 'var(--c4)', 'var(--danger)', 'var(--c5)'][j] })) });
    add('mserv', t('chMargin'), '%', { type: 'hbar', fmt: pct0, max: 100, items: Object.entries(COSTR).slice(0, 8).map(([k2, v]) => ({ n: k2, v: (1 - v) * 100, c: 1 - v < 0.3 ? 'var(--c4)' : 'var(--c2)' })) });
    add('cprov', t('chProviderCost'), t('chProviderCostSub'), { type: 'hbar', fmt: money0, items: PACC.filter((a) => a.cost).sort((a, b) => b.cost - a.cost).slice(0, 8).map((a) => ({ n: a.p + (a.type === 'Reseller' ? ' ' + (a.acc.split(' ')[1] || '') : ''), v: a.cost * TC * kLen(F) })) });
  }
  if (g === 'cobranza') {
    add('susre', t('chSuspReact'), t('periods12'), { type: 'bars', labels: L, fmt: n0, series: [{ n: t('suspensions'), v: sp('susp'), c: 'var(--c4)' }, { n: t('reactivations'), v: sp('react'), c: 'var(--c2)' }] }, true);
    const cc = sp('compcump');
    add('comp', t('chPromises'), t('keptVsBroken'), { type: 'stack', labels: L, fmt: n0, series: [{ n: t('kept'), v: cc.map((x) => Math.round(x / 10)), c: 'var(--c2)' }, { n: t('broken'), v: cc.map((x) => Math.round((100 - x) / 10)), c: 'var(--danger)' }] });
    add('vou', t('chVouchers'), t('vouchersSub'), { type: 'bars', labels: L, fmt: n0, series: [{ n: t('vouchers'), v: sp('vouch') }] });
  }
  if (g === 'operacion') {
    add('nod', t('chNodes'), t('thresholds'), { type: 'hbar', fmt: pct0, max: 100, marks: [70, 85, 95], items: NODES.map((n) => ({ n: n.id, v: n.p, c: n.p >= 95 ? 'var(--danger)' : n.p >= 85 ? 'var(--c4)' : n.p >= 70 ? 'var(--c3)' : 'var(--c2)' })) });
    add('upt', t('availability'), t('monitorsPct'), { type: 'line', labels: L, ml: 64, fmt: (v) => NF2.format(v) + ' %', series: [{ n: t('availability'), v: sp('uptime') }, { n: t('target999'), v: L.map(() => 99.9), dash: true, c: 'var(--c4)' }] });
    add('mig', t('chMigration'), t('migratedPct'), { type: 'line', labels: L, fmt: pct0, series: [{ n: t('progress'), v: sp('migra') }] });
  }
  if (g === 'soporte') {
    const days = [t('dayMon'), t('dayTue'), t('dayWed'), t('dayThu'), t('dayFri'), t('daySat'), t('daySun')];
    const ag = AGENTS.filter((a) => a !== ME);
    add('heat', t('chLoad'), t('chLoadSub'), { type: 'heat', rows: ag, cols: days, h: Math.max(170, ag.length * 34 + 30), data: ag.map((a, i) => days.map((_, j) => Math.max(0, Math.round((j < 5 ? 9 : 3) + ((i * 3 + j * 5) % 7) - 2 + (a === F.kResp ? 3 : 0))))) }, true);
    add('slat', t('chSla'), '%', { type: 'line', labels: L, fmt: pct0, series: [{ n: 'SLA', v: sp('sla') }, { n: 'CSAT', v: sp('csat') }] });
    add('tecn', t('chTicketsTech'), per, { type: 'hbar', fmt: n0, items: ag.map((a, i) => ({ n: a, v: Math.round([42, 38, 35, 28][i % 4] * kLen(F) * (F.kResp && F.kResp !== a ? 0.9 : 1)) })) });
  }
  if (g === 'reclamos') {
    const rr = sp('rrec');
    const rp = sp('rplazo');
    add('recl', t('chComplaints'), t('periods12'), { type: 'bars', labels: L, fmt: n0, series: [{ n: t('received'), v: rr }, { n: t('onTime'), v: rr.map((x, i) => (x * rp[i]) / 100), c: 'var(--c2)' }] }, true);
  }
  if (g === 'web') {
    const L6 = L.slice(6);
    add('convb', t('chConvBrand'), t('sessionsPct'), { type: 'bars', labels: L6, fmt: (v) => NF2.format(v) + ' %', series: brands.map((b, j) => ({ n: b.n, v: L6.map((_, i) => [2.6, 2.2, 1.7, 1.4][BRANDS.indexOf(b)] * (1 + 0.05 * Math.sin(i + j))), c: CC[BRANDS.indexOf(b)] })) });
    add('whr', t('chWhois'), t('chWhoisSub'), { type: 'line', labels: L, fmt: n0, series: [{ n: t('searches50'), v: sp('whois').map((x) => x / 50) }, { n: t('registrations'), v: sp('regs'), c: 'var(--c2)' }] });
  }
  if (!boxes.length) return null;
  return (
    <div className="kcharts">
      {boxes.map((b) => (
        <ChartBox key={b.id} title={b.title} sub={b.sub} spec={b.spec} wide={b.wide} />
      ))}
    </div>
  );
}

/** Marca o «todas las marcas» para subtítulos. */
export const brandLabel = (b: KpiFilter['brand'], lower = true): string => (b === 'all' ? String(i18n.t(NS + ':' + (lower ? 'allBrandsLc' : 'allBrands'))) : (BR[b]?.n ?? String(b)));
export { cmpLabel };
