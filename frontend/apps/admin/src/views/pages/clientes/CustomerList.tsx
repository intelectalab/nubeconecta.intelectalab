/**
 * P-CUS-01 · Clientes contra la API real: búsqueda, filtros, orden y
 * paginación por cursor (GET /api/v1/admin/customers).
 */
import { useCreateIntent } from '../../../app/useCreateIntent';
import { useEffect, useMemo, useState } from 'react';
import { useTranslation } from 'react-i18next';
import i18n from '../../../i18n';
import type { Customer, CustomerFilters } from '@hub/api';
import { useApp } from '../../../app/context';
import { useViewState } from '../../../app/storage';
import { href } from '../../../app/routeMeta';
import { DataTable, type Column } from '../../../components/DataTable';
import { Icon } from '../../../components/Icon';
import { Chip, EmptyState, Note, PageHead, SearchBox, Select, StatLine, Toolbar } from '../../../components/ui';
import { filterParam } from '../../../app/filterParam';
import { CustomerForm } from './CustomerForm';
import { countryName, countryOptions, customersApi, docOf, downloadBlob, errorText, moneyMinor, statusLabel, useCan, useLoad, useLookups } from './shared';

const PER = 25;
// Textos propios de la vista, co-ubicados en su espacio de nombres.
const NS = 'customer-list';
i18n.addResourceBundle('es', NS, {
  sortName: 'Razón social (A-Z)',
  sortRecent: 'Más recientes',
  sortCode: 'Código',
  sortUpdated: 'Modificados recientemente',
  unassigned: 'Sin asignar',
  exportDone: 'Exportación generada',
  exportDoneText: 'Hasta 10 000 clientes con los filtros actuales.',
  exportFailed: 'No se pudo exportar',
  colCustomer: 'Cliente',
  colDocument: 'Documento',
  country: 'País',
  brand: 'Marca',
  manager: 'Responsable',
  colServices: 'Servicios activos',
  colDebt: 'Deuda vencida',
  status: 'Estado',
  colTags: 'Etiquetas',
  crumbOps: 'Operación',
  title: 'Clientes',
  sub: 'Cartera única para todas las marcas',
  exporting: 'Exportando…',
  export: 'Exportar',
  newCustomer: 'Nuevo cliente',
  statActive: 'Activos',
  statInactive: 'Inactivos',
  withDebt: 'Con deuda vencida',
  statMrr: 'MRR promedio',
  loading: 'Cargando…',
  onPage: '{{n}} en esta página',
  searchPh: 'Nombre, documento, código o correo…',
  searchLabel: 'Buscar clientes',
  allBrands: 'Todas las marcas',
  allCountries: 'Todos los países',
  allManagers: 'Todos los responsables',
  allStatuses: 'Todos los estados',
  debt: 'Deuda',
  anyDebt: 'Con y sin deuda',
  sort: 'Orden',
  loadError: 'No se pudo cargar el listado:',
  retry: 'Reintentar',
  emptyFiltered: 'Sin clientes que coincidan',
  empty: 'Aún no hay clientes',
  emptyFilteredText: 'Ajuste la búsqueda o limpie los filtros.',
  emptyText: 'Cree el primer cliente para empezar.',
  clearFilters: 'Limpiar filtros',
  createCustomer: 'Crear cliente',
  prev: 'Anterior',
  next: 'Siguiente',
  created: 'Cliente creado',
}, true, true);
i18n.addResourceBundle('en', NS, {
  sortName: 'Legal name (A-Z)',
  sortRecent: 'Newest',
  sortCode: 'Code',
  sortUpdated: 'Recently modified',
  unassigned: 'Unassigned',
  exportDone: 'Export generated',
  exportDoneText: 'Up to 10,000 customers with the current filters.',
  exportFailed: 'Could not export',
  colCustomer: 'Customer',
  colDocument: 'Document',
  country: 'Country',
  brand: 'Brand',
  manager: 'Account manager',
  colServices: 'Active services',
  colDebt: 'Overdue debt',
  status: 'Status',
  colTags: 'Tags',
  crumbOps: 'Operations',
  title: 'Customers',
  sub: 'A single portfolio for all brands',
  exporting: 'Exporting…',
  export: 'Export',
  newCustomer: 'New customer',
  statActive: 'Active',
  statInactive: 'Inactive',
  withDebt: 'With overdue debt',
  statMrr: 'Average MRR',
  loading: 'Loading…',
  onPage: '{{n}} on this page',
  searchPh: 'Name, document, code or email…',
  searchLabel: 'Search customers',
  allBrands: 'All brands',
  allCountries: 'All countries',
  allManagers: 'All account managers',
  allStatuses: 'All statuses',
  debt: 'Debt',
  anyDebt: 'With or without debt',
  sort: 'Sort',
  loadError: 'The list could not be loaded:',
  retry: 'Retry',
  emptyFiltered: 'No matching customers',
  empty: 'No customers yet',
  emptyFilteredText: 'Adjust your search or clear the filters.',
  emptyText: 'Create the first customer to get started.',
  clearFilters: 'Clear filters',
  createCustomer: 'Create customer',
  prev: 'Previous',
  next: 'Next',
  created: 'Customer created',
}, true, true);

const SORTS: [string, string][] = [
  ['legal_name', 'sortName'],
  ['-created_at', 'sortRecent'],
  ['code', 'sortCode'],
  ['-updated_at', 'sortUpdated'],
];

export default function CustomerList() {
  const { t } = useTranslation(NS);
  const { toast, navigate } = useApp();
  const can = useCan();
  const { brands, staff } = useLookups();
  const [q, setQ] = useViewState('cli.api.q', '');
  const [st, setSt] = useViewState('cli.api.st', '');
  const [pais, setPais] = useViewState('cli.api.pais', '');
  const [marca, setMarca] = useViewState('cli.api.marca', '');
  const [resp, setResp] = useViewState('cli.api.resp', '');
  const [deuda, setDeuda] = useViewState('cli.api.deuda', '');
  const [sort, setSort] = useViewState('cli.api.sort', 'legal_name');
  const [cursor, setCursor] = useState<string | null>(null);
  const [qDeb, setQDeb] = useState(q);
  const [creating, setCreating] = useState(false);
  useCreateIntent('customers.customer.create', () => setCreating(true));
  const [exporting, setExporting] = useState(false);

  useEffect(() => {
    const timer = setTimeout(() => {
      // Sin efectos dentro del updater (React los exige puros): el cursor se reinicia aquí.
      setCursor(null);
      setQDeb(q.trim());
    }, 300);
    return () => clearTimeout(timer);
  }, [q]);

  const filter = useMemo<CustomerFilters>(
    () => ({ status: st as CustomerFilters['status'], country: pais, origin_brand_id: marca, account_manager_id: resp, has_overdue_debt: deuda === '1' }),
    [st, pais, marca, resp, deuda],
  );

  const res = useLoad(() => customersApi.list({ q: qDeb, filter, sort, cursor, size: PER }), [qDeb, filter, sort, cursor]);
  const summary = useLoad(() => customersApi.summary(), []);
  const s = summary.data;
  const rows = res.data?.data ?? [];
  const meta = res.data?.meta;
  const brandName = (id: string) => brands.find((b) => b.id === id)?.name ?? '—';
  const staffName = (id: string | null) => (id ? (staff.find((u) => u.id === id)?.name ?? '—') : t('unassigned'));
  const filtered = !!(q || st || pais || marca || resp || deuda);

  // Cualquier cambio de criterio vuelve a la primera página.
  const upd = (f: (v: string) => void) => (v: string) => {
    f(v);
    setCursor(null);
  };
  const clear = () => {
    setQ('');
    setSt('');
    setPais('');
    setMarca('');
    setResp('');
    setDeuda('');
    setCursor(null);
  };

  const exportCsv = async () => {
    setExporting(true);
    try {
      const blob = await customersApi.exportCsv({ q: qDeb, filter });
      downloadBlob(blob, `clientes_${new Date().toISOString().slice(0, 10)}.csv`);
      toast(t('exportDone'), t('exportDoneText'));
    } catch (e) {
      toast(t('exportFailed'), errorText(e), 'err');
    } finally {
      setExporting(false);
    }
  };

  const columns: Column<Customer>[] = [
    {
      key: 'name',
      header: t('colCustomer'),
      minWidth: 220,
      render: (c) => (
        <>
          <a className="rowlink" href={href('cliente', c.id)}>
            {c.trade_name || c.legal_name}
          </a>
          <div className="sub">
            <span className="mono">{c.code}</span>
            {c.trade_name ? ` · ${c.legal_name}` : ''}
          </div>
        </>
      ),
    },
    { key: 'doc', header: t('colDocument'), className: 'nw', render: (c) => docOf(c) },
    { key: 'country', header: t('country'), className: 'nw', render: (c) => countryName(c.country) },
    { key: 'brand', header: t('brand'), className: 'nw', render: (c) => brandName(c.origin_brand_id) },
    { key: 'exec', header: t('manager'), className: 'nw', render: (c) => staffName(c.account_manager_id) },
    { key: 'svc', header: t('colServices'), align: 'r', className: 'num', render: (c) => c.active_services_count ?? 0 },
    { key: 'mrr', header: 'MRR', align: 'r', className: 'num', render: (c) => (c.mrr_minor ? moneyMinor(c.mrr_minor, c.currency) : '—') },
    {
      key: 'debt',
      header: t('colDebt'),
      align: 'r',
      render: (c) => (c.overdue_balance_minor ? <span style={{ color: 'var(--danger-text)', fontWeight: 600 }}>{moneyMinor(c.overdue_balance_minor, c.currency)}</span> : '—'),
    },
    { key: 'status', header: t('status'), render: (c) => <Chip kind={c.status === 'active' ? 'ok' : ''}>{statusLabel(c.status)}</Chip> },
    {
      key: 'tags',
      header: t('colTags'),
      render: (c) =>
        c.tags.length ? (
          <span style={{ display: 'inline-flex', gap: 4, flexWrap: 'wrap' }}>
            {c.tags.map((tag) => (
              <Chip key={tag.id}>{tag.name}</Chip>
            ))}
          </span>
        ) : (
          '—'
        ),
    },
  ];

  const canCreate = can('customers.customer.create');

  return (
    <>
      <PageHead
        crumbs={[[t('crumbOps'), 'clientes'], [t('title')]]}
        title={t('title')}
        sub={t('sub')}
        actions={
          <>
            {can('customers.customer.export') ? (
              <button type="button" className="btn" onClick={() => void exportCsv()} disabled={exporting}>
                <Icon name="download" size="sm" />
                {exporting ? t('exporting') : t('export')}
              </button>
            ) : null}
            {canCreate ? (
              <button type="button" className="btn primary" onClick={() => setCreating(true)}>
                <Icon name="plus" size="sm" />
                {t('newCustomer')}
              </button>
            ) : null}
          </>
        }
      />
      {s ? (
        <StatLine
          items={[
            { label: t('title'), value: s.total, to: 'clientes', param: filterParam({}) },
            { label: t('statActive'), value: s.active, tone: 'ok', to: 'clientes', param: filterParam({ st: 'active' }) },
            { label: t('statInactive'), value: s.inactive, to: 'clientes', param: filterParam({ st: 'inactive' }) },
            { label: t('withDebt'), value: s.with_overdue, tone: 'danger', to: 'clientes', param: filterParam({ deuda: '1' }) },
            { label: t('statMrr'), value: moneyMinor(s.avg_mrr_minor ?? 0, 'PEN') },
          ]}
        />
      ) : null}
      <section className="card">
        <Toolbar count={res.loading ? t('loading') : t('onPage', { n: `${rows.length}${meta?.has_more ? '+' : ''}` })}>
          <SearchBox value={q} onChange={upd(setQ)} placeholder={t('searchPh')} label={t('searchLabel')} />
          <Select value={marca} onChange={upd(setMarca)} label={t('brand')} options={[['', t('allBrands')], ...brands.map((b): [string, string] => [b.id, b.name])]} />
          <Select value={pais} onChange={upd(setPais)} label={t('country')} options={[['', t('allCountries')], ...countryOptions()]} />
          <Select value={resp} onChange={upd(setResp)} label={t('manager')} options={[['', t('allManagers')], ...staff.map((u): [string, string] => [u.id, u.name])]} />
          <Select value={st} onChange={upd(setSt)} label={t('status')} options={[['', t('allStatuses')], ['active', t('statActive')], ['inactive', t('statInactive')]]} />
          <Select value={deuda} onChange={upd(setDeuda)} label={t('debt')} options={[['', t('anyDebt')], ['1', t('withDebt')]]} />
          <Select value={sort} onChange={upd(setSort)} label={t('sort')} options={SORTS.map(([v, k]): [string, string] => [v, t(k)])} />
        </Toolbar>
        {/* TODO(filtros-guardados): filtros guardados, etiqueta y campos personalizados filtrables (P-CUS-01). */}
        {res.error ? (
          <div className="card-b">
            <Note kind="warn" icon="tri" role="alert">
              {t('loadError')} {errorText(res.error)}{' '}
              <button type="button" className="btn sm" onClick={res.reload}>
                {t('retry')}
              </button>
            </Note>
          </div>
        ) : !res.loading && !rows.length ? (
          <EmptyState
            title={filtered ? t('emptyFiltered') : t('empty')}
            text={filtered ? t('emptyFilteredText') : t('emptyText')}
            action={
              filtered ? (
                <button type="button" className="btn sm" onClick={clear}>
                  {t('clearFilters')}
                </button>
              ) : canCreate ? (
                <button type="button" className="btn sm primary" onClick={() => setCreating(true)}>
                  {t('createCustomer')}
                </button>
              ) : undefined
            }
          />
        ) : (
          <>
            <DataTable columns={columns} rows={rows} rowKey={(c) => c.id} caption={t('title')} />
            <div className="card-b" style={{ display: 'flex', justifyContent: 'flex-end', gap: 8 }}>
              <button type="button" className="btn sm" disabled={res.loading || !meta?.prev_cursor} onClick={() => setCursor(meta?.prev_cursor ?? null)}>
                <Icon name="cl" size="sm" />
                {t('prev')}
              </button>
              <button type="button" className="btn sm" disabled={res.loading || !meta?.next_cursor} onClick={() => setCursor(meta?.next_cursor ?? null)}>
                {t('next')}
                <Icon name="cr" size="sm" />
              </button>
            </div>
          </>
        )}
      </section>
      {creating ? (
        <CustomerForm
          open
          onClose={() => setCreating(false)}
          onSaved={(c) => {
            setCreating(false);
            toast(t('created'), `${c.legal_name} · ${c.code}`);
            navigate('cliente', c.id);
          }}
        />
      ) : null}
    </>
  );
}
