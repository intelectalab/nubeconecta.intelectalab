/**
 * Vista «clientes» (#clientes) — listado de clientes (vClientes del prototipo l.1700).
 *
 * Con backend (por defecto) usa la API real de M-CUS (clientes/CustomerList);
 * en modo demo (VITE_DEMO=1) sigue con los datos de ejemplo.
 */
import { useEffect, useMemo, useState } from 'react';
import { useTranslation } from 'react-i18next';
import i18n from '../../i18n';
import CustomerList from './clientes/CustomerList';
import { LIVE } from './clientes/shared';
import { useActions } from '../../app/actions';
import { useApp, useMoney } from '../../app/context';
import { useViewState } from '../../app/storage';
import { filterParam, parseFilterParam } from '../../app/filterParam';
import type { ViewProps } from '../../app/routes';
import { DataTable, type Column } from '../../components/DataTable';
import { Icon } from '../../components/Icon';
import { BrandSelect, BrandTag, ClientLink, EmptyState, PageHead, SearchBox, Select, StatLine, StatusChip, Toolbar } from '../../components/ui';
import { BR, COUNTRIES, fClients, iso, NF0, norm, saldo, toPEN, TODAY } from '../../data';
import type { Client } from '../../data';

// Textos propios de la vista, co-ubicados en su espacio de nombres.
const NS = 'clientes-view';
i18n.addResourceBundle('es', NS, {
  state_Activo: 'Activo',
  state_Moroso: 'Moroso',
  state_Suspendido: 'Suspendido',
  state_Inactivo: 'Inactivo',
  states_Activo: 'Activos',
  states_Moroso: 'Morosos',
  states_Suspendido: 'Suspendidos',
  states_Inactivo: 'Inactivos',
  exportDone: 'Exportación generada',
  exportDoneText: '{{n}} clientes · {{file}} (simulado)',
  colCustomer: 'Cliente',
  brand: 'Marca',
  country: 'País',
  status: 'Estado',
  services: 'Servicios',
  balance: 'Saldo',
  owner: 'Ejecutivo',
  crumbOps: 'Operación',
  title: 'Clientes',
  sub: '{{n}} clientes · {{brands}} · un solo RUC emisor',
  fourBrands: '4 marcas',
  export: 'Exportar',
  newCustomer: 'Nuevo cliente',
  statMrr: 'MRR promedio',
  resultCount_one: '{{count}} resultado',
  resultCount_other: '{{count}} resultados',
  searchPh: 'Nombre, RUC, código o correo…',
  searchLabel: 'Buscar clientes',
  allStatuses: 'Todos los estados',
  allCountries: 'Todos los países',
  emptyFiltered: 'Sin clientes que coincidan',
  emptyFilteredText: 'Ajuste la búsqueda o limpie los filtros.',
  clearFilters: 'Limpiar filtros',
}, true, true);
i18n.addResourceBundle('en', NS, {
  state_Activo: 'Active',
  state_Moroso: 'Delinquent',
  state_Suspendido: 'Suspended',
  state_Inactivo: 'Inactive',
  states_Activo: 'Active',
  states_Moroso: 'Delinquent',
  states_Suspendido: 'Suspended',
  states_Inactivo: 'Inactive',
  exportDone: 'Export generated',
  exportDoneText: '{{n}} customers · {{file}} (simulated)',
  colCustomer: 'Customer',
  brand: 'Brand',
  country: 'Country',
  status: 'Status',
  services: 'Services',
  balance: 'Balance',
  owner: 'Account executive',
  crumbOps: 'Operations',
  title: 'Customers',
  sub: '{{n}} customers · {{brands}} · a single issuing RUC',
  fourBrands: '4 brands',
  export: 'Export',
  newCustomer: 'New customer',
  statMrr: 'Average MRR',
  resultCount_one: '{{count}} result',
  resultCount_other: '{{count}} results',
  searchPh: 'Name, RUC, code or email…',
  searchLabel: 'Search customers',
  allStatuses: 'All statuses',
  allCountries: 'All countries',
  emptyFiltered: 'No matching customers',
  emptyFilteredText: 'Adjust the search or clear the filters.',
  clearFilters: 'Clear filters',
}, true, true);

const PER = 25;
const STATES = ['Activo', 'Moroso', 'Suspendido', 'Inactivo'] as const;
const balOf = (c: Client) => c.invoices.filter((v) => v.status === 'Pendiente' || v.status === 'Vencida').reduce((a, v) => a + saldo(v), 0);

export default function ClientesView({ param }: ViewProps) {
  return LIVE ? <ClientesLive param={param} /> : <ClientesDemoView param={param} />;
}

/** CustomerList lee sus filtros de useViewState al montar: se hidratan desde el token y se remonta. */
function ClientesLive({ param }: { param?: string | null }) {
  const [, setSt] = useViewState('cli.api.st', '');
  const [, setPais] = useViewState('cli.api.pais', '');
  const [, setMarca] = useViewState('cli.api.marca', '');
  const [, setResp] = useViewState('cli.api.resp', '');
  const [, setDeuda] = useViewState('cli.api.deuda', '');
  const [, setQ] = useViewState('cli.api.q', '');
  const [gen, setGen] = useState(0);
  useEffect(() => {
    const f = parseFilterParam(param);
    if (!f) return;
    setQ(f.q ?? '');
    setSt(f.st ?? '');
    setPais(f.pais ?? '');
    setMarca(f.marca ?? '');
    setResp(f.resp ?? '');
    setDeuda(f.deuda ?? '');
    setGen((g) => g + 1);
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [param]);
  return <CustomerList key={gen} />;
}

function ClientesDemoView({ param }: { param?: string | null }) {
  const { t } = useTranslation(NS);
  const { brand, brandName, dataVersion, toast } = useApp();
  const m = useMoney();
  const act = useActions();
  const [q, setQ] = useViewState('cli.q', '');
  const [st, setSt] = useViewState('cli.st', '');
  const [pais, setPais] = useViewState('cli.pais', '');
  const [page, setPage] = useViewState('cli.page', 0);

  useEffect(() => {
    const f = parseFilterParam(param);
    if (!f) return;
    const est: Record<string, string> = { active: 'Activo', inactive: 'Inactivo' };
    setQ(f.q ?? '');
    setSt(f.st ? (est[f.st] ?? f.st) : '');
    setPais(f.pais ?? '');
    setPage(0);
  }, [param, setQ, setSt, setPais, setPage]);

  const all = useMemo(() => fClients(brand), [brand, dataVersion]);
  const rows = useMemo(() => {
    const n = norm(q);
    return all.filter((c) => (!n || norm(c.name).includes(n) || norm(c.doc).includes(n) || norm(c.id).includes(n) || norm(c.email).includes(n)) && (!st || c.status === st) && (!pais || c.country === pais));
  }, [all, q, st, pais]);
  const pages = Math.max(1, Math.ceil(rows.length / PER));
  const pg = Math.min(page, pages - 1);

  const upd = (f: (v: string) => void) => (v: string) => {
    f(v);
    setPage(0);
  };
  const clear = () => {
    setQ('');
    setSt('');
    setPais('');
    setPage(0);
  };
  const exportCsv = () => toast(t('exportDone'), t('exportDoneText', { n: rows.length, file: `clientes_${iso(TODAY)}.csv` }));

  const avg = all.reduce((a, c) => a + toPEN(c.mrr, c.cur), 0) / Math.max(1, all.length);

  const columns: Column<Client>[] = [
    {
      key: 'name',
      header: t('colCustomer'),
      minWidth: 220,
      sort: (c) => c.name,
      render: (c) => (
        <>
          <ClientLink cid={c.id} />
          <div className="sub">
            <span className="mono">{c.id}</span> · {c.doc}
          </div>
        </>
      ),
    },
    { key: 'brand', header: t('brand'), sort: (c) => BR[c.brand].n, render: (c) => <BrandTag brand={c.brand} /> },
    { key: 'country', header: t('country'), className: 'nw', sort: (c) => c.country, render: (c) => c.country },
    { key: 'status', header: t('status'), sort: (c) => c.status, render: (c) => <StatusChip status={c.status} /> },
    { key: 'svc', header: t('services'), align: 'r', className: 'num', sort: (c) => c.services.filter((s) => s.st !== 'Cancelado').length, render: (c) => c.services.filter((s) => s.st !== 'Cancelado').length },
    { key: 'mrr', header: 'MRR', align: 'r', sort: (c) => toPEN(c.mrr, c.cur), render: (c) => m.money(c.mrr, c.cur) },
    {
      key: 'bal',
      header: t('balance'),
      align: 'r',
      sort: (c) => toPEN(balOf(c), c.cur),
      render: (c) => {
        const b = balOf(c);
        return b ? (
          <span className="strong" style={c.status !== 'Activo' ? { color: 'var(--danger-text)' } : undefined}>
            {m.money(b, c.cur)}
          </span>
        ) : (
          '—'
        );
      },
    },
    { key: 'exec', header: t('owner'), className: 'nw', sort: (c) => c.exec, render: (c) => c.exec },
  ];

  return (
    <>
      <PageHead
        crumbs={[[t('crumbOps'), 'clientes'], [t('title')]]}
        title={t('title')}
        sub={t('sub', { n: NF0.format(all.length), brands: brand === 'all' ? t('fourBrands') : brandName(brand) })}
        actions={
          <>
            <button type="button" className="btn" onClick={exportCsv}>
              <Icon name="download" size="sm" />
              {t('export')}
            </button>
            <button type="button" className="btn primary" onClick={act.newClient}>
              <Icon name="plus" size="sm" />
              {t('newCustomer')}
            </button>
          </>
        }
      />
      <div className="card" style={{ marginBottom: 16 }}>
        <StatLine items={[...STATES.map((s) => ({ label: t(`states_${s}`), value: NF0.format(all.filter((c) => c.status === s).length), to: 'clientes' as const, param: filterParam({ st: s }) })), { label: t('statMrr'), value: m.money(avg, 'PEN'), to: 'clientes' as const, param: filterParam({ st: 'Activo' }) }]} />
      </div>
      <section className="card">
        <Toolbar count={t('resultCount', { count: rows.length })}>
          <SearchBox value={q} onChange={upd(setQ)} placeholder={t('searchPh')} label={t('searchLabel')} />
          <BrandSelect />
          <Select value={st} onChange={upd(setSt)} label={t('status')} options={[['', t('allStatuses')], ...STATES.map((s): [string, string] => [s, t(`state_${s}`)])]} />
          <Select value={pais} onChange={upd(setPais)} label={t('country')} options={[['', t('allCountries')], ...COUNTRIES.map((c): [string, string] => [c[0], c[0]])]} />
        </Toolbar>
        {rows.length ? (
          <DataTable columns={columns} rows={rows} rowKey={(c) => c.id} pageSize={PER} page={pg} onPage={setPage} />
        ) : (
          <EmptyState
            title={t('emptyFiltered')}
            text={t('emptyFilteredText')}
            action={
              <button type="button" className="btn sm" onClick={clear}>
                {t('clearFilters')}
              </button>
            }
          />
        )}
      </section>
    </>
  );
}
