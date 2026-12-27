/**
 * Tablero propio por indicador (#kpi/<id> o #kpid/<id>) — prototipo vKpiDet
 * (l.3708) y kdDraw/kdCsv. Resumen con conciliación, evolución, desgloses
 * calculados sobre el listado y la tabla de registros con filtros, orden,
 * paginación y exportación CSV.
 */
import { useEffect, useMemo, useRef, useState } from 'react';
import { useTranslation } from 'react-i18next';
import i18n from '../../i18n';
import { hub } from '../../auth/client';
import type { KpiSeries } from '@hub/api';
import { useApp } from '../../app/context';
import { ROUTE_META, isRouteId } from '../../app/routeMeta';
import type { ViewProps } from '../../app/routes';
import { useViewState } from '../../app/storage';
import { Icon } from '../../components/Icon';
import { BrandTag, Chip, EmptyState, PageHead, Pager } from '../../components/ui';
import { BR, KBY, KD, KG, NF0, NF2, TODAY, fD, iso, kCmpOff, kDelta, kFmt, kGoal, kGroups, kLabels, kPerLabel, kPrev, kSpark, kStatus, money } from '../../data';
import type { BrandId, KpiDef } from '../../data';
import { CC, SpecChart, type ChartSpec } from './operacion-kpi/charts';
import { KDS, cBr, kValQ, kdFiltered, kdGroup, kdInit, kdLab, kdMeasLbl, kdMeasure, kdNum, kdRows, kdTxt, type KdCol, type KdFilterState, type KdRow } from './operacion-kpi/kds';
import { GoalsModal, KCard, KpiFilters, KpiInfoModal } from './operacion-kpi/parts';
import { cmpLabel, respFor, useKpiFilter, useKpiPrefs } from './operacion-kpi/state';
import { LIVE } from './clientes/shared';

const PER = 25;
// Textos propios de la vista, co-ubicados en su espacio de nombres.
const NS = 'kpi-detalle-view';
i18n.addResourceBundle('es', NS, {
  months: 'ene,feb,mar,abr,may,jun,jul,ago,sep,oct,nov,dic',
  crumbOps: 'Operación',
  crumbPanel: 'Panel de indicadores',
  indicator: 'Indicador',
  unavailableTitle: 'Indicador no disponible',
  notFoundTitle: 'No encontramos este indicador',
  notFoundText: 'No existe o su rol ({{role}}) no tiene acceso a su grupo.',
  backToPanel: 'Volver al panel',
  docTitle: '{{name}} · Panel NubeConecta',
  byTitle: '{{name}} por {{column}}',
  evoOf: 'Evolución de {{name}}',
  estimatedSuffix: ' (estimado)',
  realDataSuffix: ' (datos reales)',
  realSuffix: ' (real)',
  goal: 'Meta',
  csvPrefix: 'indicador',
  exportQueued: 'Exportación en cola',
  exportQueuedText: '{{name}} · {{rows}} filas · {{size}} KB (simulado: el sistema la envía por enlace firmado)',
  unpinned: 'Indicador desfijado',
  pinned: 'Indicador fijado arriba',
  footFiltered: 'Filtro ({{n}} de {{total}} filas)',
  footTotal: 'Total del listado ({{total}} filas)',
  average: 'promedio',
  panel: 'Panel',
  goTo: 'Ir a {{module}}',
  formula: 'Fórmula',
  exportCsv: 'Exportar CSV',
  filtersLabel: 'Filtros del indicador',
  currentMonth: 'Mes actual',
  currentMonthReal: 'Mes actual · dato real',
  previousMonth: 'Mes anterior',
  previousMonthReal: 'Mes anterior · dato real',
  change: 'Variación',
  status: 'Estado',
  recordsLabel: 'Registros',
  filteredValue: 'Valor con su filtro',
  liveNoData: 'Este indicador aún no tiene datos reales en el sistema. Se mostrará aquí cuando haya movimiento registrado.',
  liveReal: 'El valor del mes y la evolución son datos reales del sistema{{estimate}}. El desglose por registro aún no se alimenta de datos reales.',
  liveEstimate: ' (la evolución es una estimación por fechas de suscripción)',
  reconOk: 'El total del listado ({{measure}}) coincide con el indicador.',
  reconWarn: 'El listado no coincide con el indicador; revise la fórmula.',
  noteEstimated: ' Ojo: el valor del mes es real; la evolución es una estimación por fechas de suscripción. El listado, los desgloses y la meta siguen siendo ilustrativos.',
  noteReal: ' Ojo: el valor del mes y la evolución son datos reales; el listado, los desgloses y la meta siguen siendo ilustrativos.',
  sharedInfra: ' Este indicador es de infraestructura compartida: no se separa por marca.',
  evoMonths: 'Evolución · 12 meses',
  evoPeriods: 'Evolución · 12 periodos',
  subNoData: 'sin datos',
  subEstimated: 'estimación por fechas de suscripción (toda la organización)',
  subReal: 'datos reales del sistema (toda la organización, sin filtros)',
  subIllustrative: 'valor del indicador, periodo de comparación y meta · ilustrativo',
  noDataTitle: 'Sin datos',
  noDataEvo: 'Aún no hay datos reales para trazar la evolución de este indicador.',
  by: 'Por {{column}}',
  byYourFilter: 'según su filtro',
  allRows: 'todas las filas',
  clickToFilter: 'clic para filtrar',
  nothingToChart: 'Sin datos para graficar.',
  recordsTitle: 'Registros del indicador',
  noRealTitle: 'Sin datos reales',
  noRealText: 'El listado detallado por registro aún no se alimenta de datos reales del sistema.',
  searchSr: 'Buscar en los registros',
  searchPh: 'Buscar en {{entity}}…',
  allOf: '{{column}}: todos',
  clearFilters: 'Limpiar filtros',
  count_one: '{{n}} registro',
  count_other: '{{n}} registros',
  emptyFiltered: 'Sin registros con estos filtros',
  emptyPeriod: 'Sin registros en el periodo',
  emptyFilteredText: 'Cambie o limpie los filtros de la tabla.',
  emptyPeriodText: 'Pruebe otro periodo o marca.',
  othersAria: 'Otros indicadores del grupo',
  othersTitle: 'Otros indicadores de {{group}}',
}, true, true);
i18n.addResourceBundle('en', NS, {
  months: 'Jan,Feb,Mar,Apr,May,Jun,Jul,Aug,Sep,Oct,Nov,Dec',
  crumbOps: 'Operations',
  crumbPanel: 'KPI dashboard',
  indicator: 'KPI',
  unavailableTitle: 'KPI not available',
  notFoundTitle: 'We could not find this KPI',
  notFoundText: 'It does not exist or your role ({{role}}) has no access to its group.',
  backToPanel: 'Back to dashboard',
  docTitle: '{{name}} · NubeConecta Panel',
  byTitle: '{{name}} by {{column}}',
  evoOf: '{{name}} over time',
  estimatedSuffix: ' (estimated)',
  realDataSuffix: ' (actual data)',
  realSuffix: ' (actual)',
  goal: 'Target',
  csvPrefix: 'kpi',
  exportQueued: 'Export queued',
  exportQueuedText: '{{name}} · {{rows}} rows · {{size}} KB (simulated: the system sends it through a signed link)',
  unpinned: 'KPI unpinned',
  pinned: 'KPI pinned to the top',
  footFiltered: 'Filter ({{n}} of {{total}} rows)',
  footTotal: 'List total ({{total}} rows)',
  average: 'average',
  panel: 'Dashboard',
  goTo: 'Go to {{module}}',
  formula: 'Formula',
  exportCsv: 'Export CSV',
  filtersLabel: 'KPI filters',
  currentMonth: 'Current month',
  currentMonthReal: 'Current month · actual data',
  previousMonth: 'Previous month',
  previousMonthReal: 'Previous month · actual data',
  change: 'Change',
  status: 'Status',
  recordsLabel: 'Records',
  filteredValue: 'Value with your filter',
  liveNoData: 'This KPI has no actual data in the system yet. It will show up here once there is recorded activity.',
  liveReal: 'The monthly value and the trend are actual system data{{estimate}}. The per-record breakdown is not fed by actual data yet.',
  liveEstimate: ' (the trend is an estimate based on subscription dates)',
  reconOk: 'The list total ({{measure}}) matches the KPI.',
  reconWarn: 'The list does not match the KPI; check the formula.',
  noteEstimated: ' Note: the monthly value is actual; the trend is an estimate based on subscription dates. The list, the breakdowns and the target are still illustrative.',
  noteReal: ' Note: the monthly value and the trend are actual data; the list, the breakdowns and the target are still illustrative.',
  sharedInfra: ' This KPI is about shared infrastructure: it is not split by brand.',
  evoMonths: 'Trend · 12 months',
  evoPeriods: 'Trend · 12 periods',
  subNoData: 'no data',
  subEstimated: 'estimate based on subscription dates (whole organization)',
  subReal: 'actual system data (whole organization, no filters)',
  subIllustrative: 'KPI value, comparison period and target · illustrative',
  noDataTitle: 'No data',
  noDataEvo: 'There is no actual data yet to plot the trend of this KPI.',
  by: 'By {{column}}',
  byYourFilter: 'per your filter',
  allRows: 'all rows',
  clickToFilter: 'click to filter',
  nothingToChart: 'No data to chart.',
  recordsTitle: 'KPI records',
  noRealTitle: 'No actual data',
  noRealText: 'The detailed record list is not fed by actual system data yet.',
  searchSr: 'Search records',
  searchPh: 'Search {{entity}}…',
  allOf: '{{column}}: all',
  clearFilters: 'Clear filters',
  count_one: '{{n}} record',
  count_other: '{{n}} records',
  emptyFiltered: 'No records with these filters',
  emptyPeriod: 'No records in this period',
  emptyFilteredText: 'Change or clear the table filters.',
  emptyPeriodText: 'Try another period or brand.',
  othersAria: 'Other KPIs in this group',
  othersTitle: 'Other KPIs in {{group}}',
}, true, true);
/** 'YYYY-MM' -> 'mmm yy'. */
const kMonthLabel = (m: string, months: string[]) => `${months[Number(m.slice(5, 7)) - 1] ?? m} ${m.slice(2, 4)}`;

export default function KpiDetalleView({ param }: ViewProps) {
  const { role, navigate } = useApp();
  const { t } = useTranslation(NS);
  const [, setTab] = useViewState<string | null>('kpi.tab', null);
  // '#kpi/<grupo>' llega aquí: abre el panel en esa pestaña
  const isGroup = !!param && KG.some((g) => g[0] === param);
  useEffect(() => {
    if (isGroup && param) {
      setTab(param);
      navigate('kpi');
    }
  }, [isGroup, param]); // eslint-disable-line react-hooks/exhaustive-deps
  const k = param ? KBY[param] : undefined;
  if (isGroup) return null;
  if (!k || !kGroups(role).some((g) => g[0] === k.g) || !KDS[k.id]) {
    return (
      <>
        <PageHead crumbs={[[t('crumbOps'), 'kpi'], [t('crumbPanel'), 'kpi'], [t('indicator'), 'kpi']]} title={t('unavailableTitle')} />
        <section className="card">
          <EmptyState
            title={t('notFoundTitle')}
            text={t('notFoundText', { role })}
            action={
              <a className="btn primary" href="#kpi">
                {t('backToPanel')}
              </a>
            }
          />
        </section>
      </>
    );
  }
  return <KpiDetail key={k.id} k={k} />;
}

function Cell({ c, v }: { c: KdCol; v: KdRow[string] }) {
  const { cur } = useApp();
  if (v == null || v === '') return <span className="sub">—</span>;
  switch (c.t) {
    case 'client':
      return (
        <>
          <a className="rowlink" href={`#cliente/${encodeURIComponent(v.id)}`}>
            {v.name}
          </a>
          <div className="sub mono">{v.id}</div>
        </>
      );
    case 'brand':
      return BR[v as BrandId] ? <BrandTag brand={v as BrandId} /> : <>{String(v)}</>;
    case 'date':
      return <span className="nw num">{fD(v)}</span>;
    case 'money':
      return <span className="num">{money(v, 'PEN', cur)}</span>;
    case 'pct':
      return <span className="num">{NF2.format(v)} %</span>;
    case 'n1':
      return <span className="num">{NF2.format(v).replace(/0$/, '')}</span>;
    case 'int':
      return <span className="num">{NF0.format(Math.round(v))}</span>;
    case 'chip':
      return <Chip kind={(c.map && c.map[v]) || 'neutral'}>{String(v)}</Chip>;
    case 'id':
      return <b className="mono">{String(v)}</b>;
    case 'mono':
      return <span className="mono">{String(v)}</span>;
    default:
      return <>{String(v)}</>;
  }
}

function KpiDetail({ k }: { k: KpiDef }) {
  const { role, allowed, toast, navigate, dataVersion } = useApp();
  const { t } = useTranslation(NS);
  const { F, setF } = useKpiFilter();
  const [prefs, setPrefs] = useKpiPrefs();
  const [S0, setS] = useViewState<KdFilterState>('kpid.F', () => kdInit(k.id));
  const S = S0.id === k.id ? S0 : kdInit(k.id);
  // Actualización funcional: el buscador con retardo no pisa cambios hechos mientras tanto
  const upd = (p: Partial<KdFilterState>) => setS((prev) => ({ ...(prev.id === k.id ? prev : kdInit(k.id)), ...p }));
  const [q, setQ] = useState(S.q);
  const qRef = useRef<HTMLInputElement>(null);
  const [info, setInfo] = useState<string | null>(null);
  const [goals, setGoals] = useState(false);
  const qt = useRef(0);
  useEffect(() => () => window.clearTimeout(qt.current), []);

  useEffect(() => {
    document.title = t('docTitle', { name: k.n });
  }, [k.n, t]);

  // Serie mensual REAL (solo KPIs de flujo con permiso); si falla o no existe, queda la ilustrativa.
  const [real, setReal] = useState<KpiSeries | null>(null);
  useEffect(() => {
    let alive = true;
    setReal(null);
    hub.dashboard
      .kpiSeries(k.id)
      .then((s) => alive && setReal(s.points.length ? s : null))
      .catch(() => alive && setReal(null));
    return () => {
      alive = false;
    };
  }, [k.id]);

  const sp = KDS[k.id];
  const gname = KG.find((g) => g[0] === k.g)?.[1] || '';
  const cur = F.cur;
  const vSim = kValQ(k, F);
  const rl = real?.points ?? null;
  // En producción (live) solo mostramos cifras reales. Sin serie real no hay valor del mes
  // que enseñar: la tarjeta de cabecera y los desgloses dicen «Sin datos» en vez de simular.
  const noData = LIVE && !rl;
  const v = rl ? rl[rl.length - 1].value : vSim;
  const p = rl && rl.length > 1 ? rl[rl.length - 2].value : kPrev(k, F);
  const dl = kDelta(k, v, p);
  const g = kGoal(k, F);
  const [stt, sc] = kStatus(k, v, g);
  const all = useMemo(() => kdRows(k, F), [k, F, dataVersion]); // eslint-disable-line react-hooks/exhaustive-deps
  const rows = useMemo(() => kdFiltered(k, all, S, cur), [k, all, S, cur]);
  const filt = !!(S.q.trim() || S.dim || S.st || S.x2);
  const tot = kdMeasure(k, all);
  const fv = kdMeasure(k, rows);
  const ok = Math.abs((tot ?? 0) - vSim) <= Math.max(1e-6, Math.abs(vSim) * 1e-9) + (sp.m.t === 'count' ? 0.5 : 0);
  const dc = sp.cols.find((c) => c.dim);
  const scol = sp.cols.find((c) => c.st);
  const xc = sp.cols.find((c) => c.x2);
  const c2 = scol || xc || (dc && dc.t !== 'brand' && !sp.nobrand ? cBr : null);
  const pages = Math.max(1, Math.ceil(rows.length / PER));
  const pg = Math.min(S.pg, pages - 1);
  const page = rows.slice(pg * PER, (pg + 1) * PER);
  const others = KD.filter((x) => x.g === k.g && x.id !== k.id);
  const modMeta = isRouteId(sp.mod) ? ROUTE_META[sp.mod] : null;

  const opts = (col: KdCol): string[] => [...new Set(all.map((r) => String(r[col.k])))].sort((a, b) => kdLab(col, a).localeCompare(kdLab(col, b), 'es', { numeric: true }));

  const hbSpec = (col: KdCol): ChartSpec | null => {
    const it = kdGroup(k, rows, col)
      .slice(0, 10)
      .map((x, i) => ({ n: x.n, v: Math.max(0, x.v), c: CC[i % CC.length] }));
    if (!it.length) return null;
    return { type: 'hbar', fmt: (x) => kFmt(k, x, cur, true), items: it, h: Math.max(110, it.length * 32 + 12), title: t('byTitle', { name: k.n, column: col.l }), max: sp.m.t === 'share' || k.unit === 'pct' ? 100 : undefined };
  };
  const L = kLabels(F);
  const rp = real?.points ?? null;
  const estimated = !!real?.estimated;
  const evoReal: ChartSpec | null = rp
    ? { type: 'line', labels: rp.map((x) => kMonthLabel(x.month, t('months').split(','))), fmt: (x) => kFmt(k, x, cur, true), ml: 72, h: 240, title: t('evoOf', { name: k.n }) + (estimated ? t('estimatedSuffix') : t('realDataSuffix')), series: [{ n: k.n + (estimated ? t('estimatedSuffix') : t('realSuffix')), v: rp.map((x) => x.value) }] }
    : null;
  const evo: ChartSpec = evoReal ?? { type: 'line', labels: L, fmt: (x) => kFmt(k, x, cur, true), ml: 72, h: 240, title: t('evoOf', { name: k.n }), series: [{ n: k.n, v: kSpark(k, F) }, { n: cmpLabel(F), v: kSpark(k, F, kCmpOff(F)), dash: true, c: 'var(--faint)' }, { n: t('goal'), v: L.map(() => g), dash: true, c: 'var(--c4)' }] };

  const onQ = (val: string) => {
    setQ(val);
    window.clearTimeout(qt.current);
    qt.current = window.setTimeout(() => upd({ q: val, pg: 0 }), 180);
  };
  const clear = () => {
    setQ('');
    window.clearTimeout(qt.current);
    setS({ ...kdInit(k.id), sort: S.sort, dir: S.dir });
    qRef.current?.focus();
  };
  const sortBy = (c: string) => upd(S.sort === c ? { dir: S.dir === 1 ? -1 : 1, pg: 0 } : { sort: c, dir: -1, pg: 0 });
  const csv = () => {
    const qq = (s: unknown) => {
      const x = String(s ?? '');
      return /[",;\n]/.test(x) ? `"${x.replace(/"/g, '""')}"` : x;
    };
    const cc = cur === 'orig' ? 'PEN' : cur;
    const head = sp.cols.map((c) => (c.t === 'money' ? `${c.l} (${cc})` : c.l));
    const text = '﻿' + [head, ...rows.map((r) => sp.cols.map((c) => kdTxt(c, r[c.k], cur)))].map((l) => l.map(qq).join(',')).join('\r\n');
    const name = `${t('csvPrefix')}-${k.id}_${F.kPer}_${F.brand}_${iso(TODAY)}.csv`;
    toast(t('exportQueued'), t('exportQueuedText', { name, rows: NF0.format(rows.length), size: Math.round(text.length / 1024) }), 'info');
  };
  const pin = (id: string) => {
    const on = prefs.pins.includes(id);
    setPrefs({ ...prefs, pins: on ? prefs.pins.filter((x) => x !== id) : [...prefs.pins, id] });
    toast(on ? t('unpinned') : t('pinned'), KBY[id].n, 'info');
  };
  const openK = (id: string) => {
    setInfo(null);
    navigate('kpid', id);
  };

  const foot = () => {
    const m = sp.m;
    const lab = filt ? t('footFiltered', { n: NF0.format(rows.length), total: NF0.format(all.length) }) : t('footTotal', { total: NF0.format(all.length) });
    const val = filt ? fv : tot;
    const sumM = (key: string) => money(rows.reduce((a, o) => a + o[key], 0), 'PEN', cur);
    return (
      <tfoot>
        <tr>
          {sp.cols.map((c, i) => {
            if (i === 0)
              return (
                <td key={c.k}>
                  <b>{lab}</b>
                </td>
              );
            if (m.t === 'sum' && (c.k === m.f || (m.also || []).includes(c.k)))
              return (
                <td key={c.k} className="r">
                  <b className="num">{sumM(c.k)}</b>
                </td>
              );
            if ((m.t === 'avg' || m.t === 'avgc') && c.k === m.f)
              return (
                <td key={c.k} className="r">
                  <b className="num">{val == null ? '—' : kFmt(k, val, cur)}</b>
                  <div className="sub">{t('average')}</div>
                </td>
              );
            if (m.t === 'share' && c.k === m.f)
              return (
                <td key={c.k}>
                  <b className="num">{val == null ? '—' : kFmt(k, val, cur)}</b>
                  <div className="sub">{m.y}</div>
                </td>
              );
            if (m.t === 'margin' && (c.k === m.p || c.k === m.c))
              return (
                <td key={c.k} className="r">
                  <b className="num">{sumM(c.k)}</b>
                </td>
              );
            if ((m.t === 'margin' && c.k === 'mg') || (m.t === 'ratio' && c.k === 'cv'))
              return (
                <td key={c.k} className="r">
                  <b className="num">{val == null ? '—' : kFmt(k, val, cur)}</b>
                </td>
              );
            if (m.t === 'ratio' && (c.k === m.n || c.k === m.d))
              return (
                <td key={c.k} className="r">
                  <b className="num">{NF0.format(rows.reduce((a, o) => a + o[c.k], 0))}</b>
                </td>
              );
            return <td key={c.k} />;
          })}
        </tr>
      </tfoot>
    );
  };

  const dimSpec = dc ? hbSpec(dc) : null;
  const xSpec = c2 ? hbSpec(c2) : null;
  const brandName = F.brand === 'all' ? '' : ' · ' + (BR[F.brand as BrandId]?.n ?? String(F.brand));

  return (
    <>
      <PageHead
        crumbs={[[t('crumbOps'), 'kpi'], [t('crumbPanel'), 'kpi'], [k.n, 'kpid', k.id]]}
        title={k.n}
        sub={`${gname} · ${k.def}`}
        actions={
          <>
            <a className="btn" href="#kpi">
              <Icon name="cl" size="sm" />
              {t('panel')}
            </a>
            {modMeta && isRouteId(sp.mod) && allowed(sp.mod) ? (
              <a className="btn" href={`#${sp.mod}`}>
                <Icon name={modMeta.ic} size="sm" />
                {t('goTo', { module: modMeta.t })}
              </a>
            ) : null}
            <button type="button" className="btn" onClick={() => setInfo(k.id)}>
              ⓘ {t('formula')}
            </button>
            <button type="button" className="btn" onClick={() => setGoals(true)}>
              <Icon name="tasks" size="sm" />
              {t('goal')}
            </button>
            <button type="button" className="btn primary" onClick={csv}>
              <Icon name="download" size="sm" />
              {t('exportCsv')}
            </button>
          </>
        }
      />
      <KpiFilters
        F={F}
        setF={setF}
        resp={respFor(k.g)}
        label={t('filtersLabel')}
        lead={
          <label className="field">
            {t('indicator')}
            <select className="select" value={k.id} onChange={(e) => navigate('kpid', e.target.value)}>
              {kGroups(role).map(([gid, gl]) => (
                <optgroup key={gid} label={gl}>
                  {KD.filter((x) => x.g === gid).map((x) => (
                    <option key={x.id} value={x.id}>
                      {x.n}
                    </option>
                  ))}
                </optgroup>
              ))}
            </select>
          </label>
        }
      />
      <section className="card" style={{ marginBottom: 16 }}>
        <div className="statline kd-stats">
          <div>
            <small>{noData ? t('currentMonth') : rl ? t('currentMonthReal') : kPerLabel(F)}</small>
            <b className="kd-big" style={noData ? { color: 'var(--muted)' } : undefined}>{noData ? '—' : kFmt(k, v, cur)}</b>
          </div>
          <div>
            <small>{noData ? t('previousMonth') : rl ? t('previousMonthReal') : cmpLabel(F)}</small>
            <b>{noData ? '—' : kFmt(k, p, cur)}</b>
          </div>
          <div>
            <small>{t('change')}</small>
            <b className={noData ? 'kc-d' : `kc-d ${dl.cls}`}>{noData ? '—' : dl.txt}</b>
          </div>
          <div>
            <small>{t('goal')}</small>
            <b>{kFmt(k, g, cur)}</b>
          </div>
          <div>
            <small>{t('status')}</small>
            <b>{noData ? '—' : <Chip kind={sc}>{stt}</Chip>}</b>
          </div>
          <div>
            <small>{t('recordsLabel')}</small>
            <b>
              {LIVE ? '—' : <>{NF0.format(all.length)} <span className="sub">{sp.e}</span></>}
            </b>
          </div>
          {!LIVE && filt ? (
            <div className="kd-fv">
              <small>{t('filteredValue')}</small>
              <b>{fv == null ? '—' : kFmt(k, fv, cur)}</b>
            </div>
          ) : null}
        </div>
        <div className={`kd-recon ${LIVE ? 'ok' : ok ? 'ok' : 'warn'}`}>
          <Icon name={LIVE ? 'info' : ok ? 'check' : 'info'} size="sm" />
          <span>
            {LIVE ? (
              noData
                ? t('liveNoData')
                : t('liveReal', { estimate: estimated ? t('liveEstimate') : '' })
            ) : (
              <>
                {ok ? t('reconOk', { measure: kdMeasLbl(k) }) : t('reconWarn')}
                {sp.note ? ' ' + sp.note : ''}
                {rl ? (estimated ? t('noteEstimated') : t('noteReal')) : ''}
              </>
            )}
            {sp.nobrand && F.brand !== 'all' ? t('sharedInfra') : ''}
          </span>
        </div>
      </section>
      <div className="kcharts kd-charts">
        <section className="card kwide">
          <div className="card-h">
            <h2 className="sec">{rl ? t('evoMonths') : t('evoPeriods')}</h2>
            <span className="sub">{noData ? t('subNoData') : rl ? (estimated ? t('subEstimated') : t('subReal')) : t('subIllustrative')}</span>
          </div>
          <div className="card-b">
            {noData ? <EmptyState title={t('noDataTitle')} text={t('noDataEvo')} /> : <SpecChart spec={evo} id="kdEvo" />}
          </div>
        </section>
        {!LIVE && dc ? (
          <section className="card">
            <div className="card-h">
              <h2 className="sec">{t('by', { column: dc.l.toLowerCase() })}</h2>
              <span className="sub">{filt ? t('byYourFilter') : t('allRows')} · {t('clickToFilter')}</span>
            </div>
            <div className="card-b">
              {dimSpec ? <SpecChart spec={dimSpec} /> : <p className="sub" style={{ margin: '8px 0' }}>{t('nothingToChart')}</p>}
              <div className="kd-chips">
                {kdGroup(k, rows, dc)
                  .slice(0, 12)
                  .map((x) => (
                    <button key={x.id} type="button" className={`btn sm${S.dim === x.id ? ' primary' : ''}`} aria-pressed={S.dim === x.id} onClick={() => upd({ dim: S.dim === x.id ? '' : x.id, pg: 0 })}>
                      {x.n} · {kFmt(k, x.v, cur, true)}
                    </button>
                  ))}
              </div>
            </div>
          </section>
        ) : null}
        {!LIVE && c2 ? (
          <section className="card">
            <div className="card-h">
              <h2 className="sec">{t('by', { column: c2.l.toLowerCase() })}</h2>
              <span className="sub">{filt ? t('byYourFilter') : t('allRows')}</span>
            </div>
            <div className="card-b">{xSpec ? <SpecChart spec={xSpec} /> : <p className="sub" style={{ margin: '8px 0' }}>{t('nothingToChart')}</p>}</div>
          </section>
        ) : null}
      </div>
      {LIVE ? (
        <section className="card" style={{ marginTop: 16 }}>
          <div className="card-h">
            <h2 className="sec">{t('recordsTitle')}</h2>
          </div>
          <EmptyState
            title={t('noRealTitle')}
            text={t('noRealText')}
          />
        </section>
      ) : (
      <section className="card" style={{ marginTop: 16 }}>
        <div className="card-h">
          <h2 className="sec">{t('recordsTitle')}</h2>
          <span className="sub">
            {sp.e} · {kPerLabel(F)}
            {brandName}
          </span>
        </div>
        <div className="toolbar">
          <label className="input-ic">
            <span className="sr-only">{t('searchSr')}</span>
            <Icon name="search" />
            <input ref={qRef} className="input" type="search" placeholder={t('searchPh', { entity: sp.e })} value={q} onChange={(e) => onQ(e.target.value)} />
          </label>
          {[
            ['dim', dc, S.dim],
            ['x2', xc, S.x2],
            ['st', scol, S.st],
          ].map(([key, col, val]) =>
            col ? (
              <select key={key as string} className="select" aria-label={(col as KdCol).l} value={val as string} onChange={(e) => upd({ [key as string]: e.target.value, pg: 0 } as Partial<KdFilterState>)}>
                <option value="">{t('allOf', { column: (col as KdCol).l })}</option>
                {opts(col as KdCol).map((x) => (
                  <option key={x} value={x}>
                    {kdLab(col as KdCol, x)}
                  </option>
                ))}
              </select>
            ) : null,
          )}
          {filt ? (
            <button type="button" className="btn ghost sm" onClick={clear}>
              <Icon name="x" size="sm" />
              {t('clearFilters')}
            </button>
          ) : null}
          <span className="count">{t('count', { count: rows.length, n: NF0.format(rows.length) })}</span>
        </div>
        {rows.length ? (
          <>
            <div className="tw">
              <table className="t kd-t">
                <thead>
                  <tr>
                    {sp.cols.map((c) => {
                      const on = S.sort === c.k;
                      return (
                        <th key={c.k} className={kdNum(c) ? 'r' : ''} aria-sort={on ? (S.dir > 0 ? 'ascending' : 'descending') : 'none'}>
                          <button type="button" className="th-sort" onClick={() => sortBy(c.k)}>
                            {c.l}
                            <span aria-hidden="true">{on ? (S.dir > 0 ? '▲' : '▼') : '↕'}</span>
                          </button>
                        </th>
                      );
                    })}
                  </tr>
                </thead>
                <tbody>
                  {page.map((r, i) => (
                    <tr key={pg * PER + i}>
                      {sp.cols.map((c) => (
                        <td key={c.k} className={kdNum(c) ? 'r' : ''}>
                          <Cell c={c} v={r[c.k]} />
                        </td>
                      ))}
                    </tr>
                  ))}
                </tbody>
                {foot()}
              </table>
            </div>
            <Pager
              page={pg}
              total={rows.length}
              per={PER}
              onPage={(n) => {
                upd({ pg: n });
                document.querySelector('.kd-t')?.scrollIntoView({ block: 'nearest' });
              }}
            />
          </>
        ) : (
          <EmptyState
            title={all.length ? t('emptyFiltered') : t('emptyPeriod')}
            text={all.length ? t('emptyFilteredText') : t('emptyPeriodText')}
            action={
              filt ? (
                <button type="button" className="btn" onClick={clear}>
                  {t('clearFilters')}
                </button>
              ) : undefined
            }
          />
        )}
      </section>
      )}
      {others.length ? (
        <section className="kd-more" aria-label={t('othersAria')}>
          <h2 className="sec" style={{ margin: '18px 0 10px' }}>
            {t('othersTitle', { group: gname })}
          </h2>
          <div className="kgrid">
            {others.map((x) => (
              <KCard key={x.id} k={x} F={F} pinned={prefs.pins.includes(x.id)} onOpen={openK} onInfo={setInfo} onPin={pin} live={LIVE} />
            ))}
          </div>
        </section>
      ) : null}
      <KpiInfoModal id={info} onClose={() => setInfo(null)} onOpen={openK} />
      <GoalsModal open={goals} group={k.g} F={F} onClose={() => setGoals(false)} />
    </>
  );
}
