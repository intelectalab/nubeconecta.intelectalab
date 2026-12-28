/**
 * Vista «infra» (#infra) — Inventario: recursos, servidores, nodos de hosting y cuentas.
 * Conectada al backend real (módulo Inventory). El chequeo/sincronización en vivo con
 * proveedores está fuera de alcance; last_synced_at/status se muestran como datos.
 */
import { useTranslation } from 'react-i18next';
import i18n from '../../i18n';
import { useMemo, useState, type FormEvent } from 'react';
import {
  isProblem, type CursorPage, type HostingAccount, type HostingAccountInput, type HostingNode, type HostingNodeInput,
  type ObjectStorageBucket, type Resource, type ResourceInput, type ResourceType, type Server, type ServerInput,
} from '@hub/api';
import { useApp } from '../../app/context';
import type { ViewProps } from '../../app/routes';
import { DataTable, type Column } from '../../components/DataTable';
import { Icon } from '../../components/Icon';
import { Modal } from '../../components/Modal';
import { Chip, EmptyState, Note, PageHead, SearchBox, Select, Skeleton, Tabs, Toolbar, type TabDef } from '../../components/ui';
import { CustomerSearch } from './clientes/CustomerSearch';
import { errorText, fDate, useCan, useLoad, type Loadable } from './clientes/shared';
import { hub } from '../../auth/client';
import {
  ACCOUNT_STATUS_CHIP, ACCOUNT_STATUS_EDIT, accountStatusLabel, inventoryApi, NODE_STATUS_CHIP, nodeStatusLabel,
  RESOURCE_STATUS_CHIP, RESOURCE_STATUS_EDIT, resourceStatusLabel, resourceTypeLabel,
} from './infra/shared';

const NS = 'infra-view';
i18n.addResourceBundle('es', NS, {
  tabResources: 'Recursos',
  tabServers: 'Servidores',
  tabNodes: 'Nodos de hosting',
  tabAccounts: 'Cuentas',
  tabBuckets: 'Buckets',
  buckets: 'Buckets de almacenamiento de objetos',
  bucketName: 'Bucket',
  usage: 'Uso',
  objects: 'Objetos',
  lastSync: 'Última lectura',
  notSynced: 'Sin lecturas',
  noBuckets: 'Sin buckets',
  searchBuckets: 'Buscar buckets',
  bucketsReadOnly: 'Solo lectura. Los buckets se crean al aprovisionar un servicio o se concilian por sincronización; no se crean a mano aquí.',
  crumbInfra: 'Infraestructura',
  inventory: 'Inventario',
  sub: 'Activos técnicos: recursos, servidores, nodos y cuentas de hosting.',
  sections: 'Secciones de inventario',
  previous: 'Anterior',
  next: 'Siguiente',
  loadFailed: 'No se pudo cargar:',
  retry: 'Reintentar',
  noMatches: 'No hay registros que coincidan con los filtros.',
  deleteResource: 'Eliminar recurso',
  confirmDelete: '¿Eliminar «{{name}}»?',
  delete: 'Eliminar',
  edit: 'Editar',
  resourceDeleted: 'Recurso eliminado',
  deleteFailed: 'No se pudo eliminar',
  name: 'Nombre',
  type: 'Tipo',
  status: 'Estado',
  cost: 'Costo',
  renewal: 'Renovación',
  loading: 'Cargando…',
  onThisPage: '{{n}} en esta página',
  searchResources: 'Buscar recursos',
  search: 'Buscar…',
  allTypes: 'Todos los tipos',
  allStatuses: 'Todos los estados',
  newResource: 'Nuevo recurso',
  noResources: 'Sin recursos',
  resourceUpdated: 'Recurso actualizado',
  resourceCreated: 'Recurso creado',
  reloadHint: '{{msg}} Recargue.',
  editName: 'Editar {{name}}',
  typeReq: 'Tipo*',
  nameReq: 'Nombre*',
  costCents: 'Costo (céntimos)',
  currency: 'Moneda',
  externalId: 'ID externo',
  providerAccount: 'Cuenta de proveedor (identificador)',
  cancel: 'Cancelar',
  save: 'Guardar',
  deleteServer: 'Eliminar servidor',
  serverDeleted: 'Servidor eliminado',
  publicIp: 'IP pública',
  specs: 'CPU/RAM/Disco',
  region: 'Región',
  tenancy: 'Tenencia',
  dedicated: 'Dedicado',
  shared: 'Compartido',
  searchServers: 'Buscar servidores',
  searchHostnameIp: 'Buscar hostname/IP…',
  newServer: 'Nuevo servidor',
  noServers: 'Sin servidores',
  servers: 'Servidores',
  serverUpdated: 'Servidor actualizado',
  serverCreated: 'Servidor creado',
  serverResource: 'Recurso (tipo servidor)*',
  select: 'Seleccione…',
  createServerResource: 'Cree primero un recurso de tipo «Servidor».',
  os: 'SO',
  privateIp: 'IP privada',
  disk: 'Disco (GB)',
  deleteNode: 'Eliminar nodo',
  nodeDeleted: 'Nodo eliminado',
  ownVps: 'VPS propio',
  reseller: 'Reseller',
  usage: 'Uso',
  accounts: 'Cuentas',
  clients: 'Clientes',
  searchNodes: 'Buscar nodos',
  searchHostname: 'Buscar hostname…',
  recommendNode: 'Recomendar nodo',
  newNode: 'Nuevo nodo',
  noNodes: 'Sin nodos',
  nodes: 'Nodos',
  diskPct: 'Disco {{n}}%',
  accountsPct: 'Cuentas {{n}}%',
  recommendSub: 'Nodos activos que aceptan cuentas nuevas y no superaron el umbral crítico, ordenados por capacidad disponible.',
  nodeCount_one: '{{count}} nodo',
  nodeCount_other: '{{count}} nodos',
  noCapacity: 'Sin nodos con capacidad',
  noCapacityText: 'Ningún nodo activo acepta cuentas nuevas con capacidad disponible. Revise los nodos o suba sus límites.',
  recommended: 'Nodos recomendados',
  freeAccounts: 'Cuentas libres',
  freeDisk: 'Disco libre',
  close: 'Cerrar',
  nodeUpdated: 'Nodo actualizado',
  nodeCreated: 'Nodo creado',
  nodeResource: 'Recurso (tipo nodo)*',
  createNodeResource: 'Cree primero un recurso de tipo «Nodo de hosting».',
  other: 'Otro',
  serverRequired: 'Servidor* (requerido para VPS propio)',
  accountsLimit: 'Límite de cuentas',
  accountsUsed: 'Cuentas usadas',
  diskQuota: 'Cuota de disco (MB)',
  diskUsed: 'Disco usado (MB)',
  thresholds: 'Umbrales de capacidad (%)',
  thresholdsHint: 'Opcional. Deje vacío para usar los umbrales globales de ajustes.',
  acceptsNew: 'Acepta cuentas nuevas',
  deleteAccount: 'Eliminar cuenta',
  accountDeleted: 'Cuenta eliminada',
  user: 'Usuario',
  domain: 'Dominio',
  node: 'Nodo',
  client: 'Cliente',
  noService: 'Cuenta sin servicio asociado',
  unregistered: 'Sin registrar',
  searchAccounts: 'Buscar cuentas',
  searchUserDomain: 'Buscar usuario/dominio…',
  registration: 'Registro',
  all: 'Todas',
  withService: 'Con servicio',
  newAccount: 'Nueva cuenta',
  noAccounts: 'Sin cuentas',
  accountUpdated: 'Cuenta actualizada',
  accountCreated: 'Cuenta creada',
  nodeReq: 'Nodo*',
  createNode: 'Cree primero un nodo de hosting.',
  userReq: 'Usuario*',
  primaryDomainReq: 'Dominio principal*',
  service: 'Servicio',
  noServiceOption: '— Sin servicio —',
});
i18n.addResourceBundle('en', NS, {
  tabResources: 'Resources',
  tabServers: 'Servers',
  tabNodes: 'Hosting nodes',
  tabAccounts: 'Accounts',
  tabBuckets: 'Buckets',
  buckets: 'Object storage buckets',
  bucketName: 'Bucket',
  usage: 'Usage',
  objects: 'Objects',
  lastSync: 'Last read',
  notSynced: 'Not read yet',
  noBuckets: 'No buckets',
  searchBuckets: 'Search buckets',
  bucketsReadOnly: 'Read-only. Buckets are created when provisioning a service or reconciled by sync; they are not created by hand here.',
  crumbInfra: 'Infrastructure',
  inventory: 'Inventory',
  sub: 'Technical assets: resources, servers, nodes and hosting accounts.',
  sections: 'Inventory sections',
  previous: 'Previous',
  next: 'Next',
  loadFailed: 'Could not load:',
  retry: 'Retry',
  noMatches: 'No records match the filters.',
  deleteResource: 'Delete resource',
  confirmDelete: 'Delete “{{name}}”?',
  delete: 'Delete',
  edit: 'Edit',
  resourceDeleted: 'Resource deleted',
  deleteFailed: 'Could not delete',
  name: 'Name',
  type: 'Type',
  status: 'Status',
  cost: 'Cost',
  renewal: 'Renewal',
  loading: 'Loading…',
  onThisPage: '{{n}} on this page',
  searchResources: 'Search resources',
  search: 'Search…',
  allTypes: 'All types',
  allStatuses: 'All statuses',
  newResource: 'New resource',
  noResources: 'No resources',
  resourceUpdated: 'Resource updated',
  resourceCreated: 'Resource created',
  reloadHint: '{{msg}} Please reload.',
  editName: 'Edit {{name}}',
  typeReq: 'Type*',
  nameReq: 'Name*',
  costCents: 'Cost (cents)',
  currency: 'Currency',
  externalId: 'External ID',
  providerAccount: 'Provider account (identifier)',
  cancel: 'Cancel',
  save: 'Save',
  deleteServer: 'Delete server',
  serverDeleted: 'Server deleted',
  publicIp: 'Public IP',
  specs: 'CPU/RAM/Disk',
  region: 'Region',
  tenancy: 'Tenancy',
  dedicated: 'Dedicated',
  shared: 'Shared',
  searchServers: 'Search servers',
  searchHostnameIp: 'Search hostname/IP…',
  newServer: 'New server',
  noServers: 'No servers',
  servers: 'Servers',
  serverUpdated: 'Server updated',
  serverCreated: 'Server created',
  serverResource: 'Resource (server type)*',
  select: 'Select…',
  createServerResource: 'First create a resource of type “Server”.',
  os: 'OS',
  privateIp: 'Private IP',
  disk: 'Disk (GB)',
  deleteNode: 'Delete node',
  nodeDeleted: 'Node deleted',
  ownVps: 'Own VPS',
  reseller: 'Reseller',
  usage: 'Usage',
  accounts: 'Accounts',
  clients: 'Customers',
  searchNodes: 'Search nodes',
  searchHostname: 'Search hostname…',
  recommendNode: 'Recommend node',
  newNode: 'New node',
  noNodes: 'No nodes',
  nodes: 'Nodes',
  diskPct: 'Disk {{n}}%',
  accountsPct: 'Accounts {{n}}%',
  recommendSub: 'Active nodes that accept new accounts and are below the critical threshold, sorted by available capacity.',
  nodeCount_one: '{{count}} node',
  nodeCount_other: '{{count}} nodes',
  noCapacity: 'No nodes with capacity',
  noCapacityText: 'No active node accepts new accounts with available capacity. Review the nodes or raise their limits.',
  recommended: 'Recommended nodes',
  freeAccounts: 'Free accounts',
  freeDisk: 'Free disk',
  close: 'Close',
  nodeUpdated: 'Node updated',
  nodeCreated: 'Node created',
  nodeResource: 'Resource (node type)*',
  createNodeResource: 'First create a resource of type “Hosting node”.',
  other: 'Other',
  serverRequired: 'Server* (required for own VPS)',
  accountsLimit: 'Account limit',
  accountsUsed: 'Accounts used',
  diskQuota: 'Disk quota (MB)',
  diskUsed: 'Disk used (MB)',
  thresholds: 'Capacity thresholds (%)',
  thresholdsHint: 'Optional. Leave empty to use the global thresholds from settings.',
  acceptsNew: 'Accepts new accounts',
  deleteAccount: 'Delete account',
  accountDeleted: 'Account deleted',
  user: 'Username',
  domain: 'Domain',
  node: 'Node',
  client: 'Customer',
  noService: 'Account with no associated service',
  unregistered: 'Unregistered',
  searchAccounts: 'Search accounts',
  searchUserDomain: 'Search username/domain…',
  registration: 'Registration',
  all: 'All',
  withService: 'With service',
  newAccount: 'New account',
  noAccounts: 'No accounts',
  accountUpdated: 'Account updated',
  accountCreated: 'Account created',
  nodeReq: 'Node*',
  createNode: 'First create a hosting node.',
  userReq: 'Username*',
  primaryDomainReq: 'Primary domain*',
  service: 'Service',
  noServiceOption: '— No service —',
});

type Tab = 'recursos' | 'servidores' | 'nodos' | 'cuentas' | 'buckets';
const TABS: { id: Tab; key: string; perm?: string }[] = [
  { id: 'recursos', key: 'tabResources' }, { id: 'servidores', key: 'tabServers' },
  { id: 'nodos', key: 'tabNodes' }, { id: 'cuentas', key: 'tabAccounts' },
  { id: 'buckets', key: 'tabBuckets', perm: 'inventory.object_storage.view' },
];
const RTYPES = Object.keys(resourceTypeLabel()) as ResourceType[];
const PER = 25;

export default function InfraView({ param }: ViewProps) {
  const can = useCan();
  const visible = TABS.filter((x) => !x.perm || can(x.perm));
  const initial = (visible.some((x) => x.id === param) ? param : 'recursos') as Tab;
  const [tab, setTab] = useState<Tab>(initial);
  const { t } = useTranslation(NS);
  const tabs: TabDef<Tab>[] = visible.map((x) => ({ id: x.id, label: t(x.key) }));
  return (
    <>
      <PageHead crumbs={[[t('crumbInfra'), 'infra'], [t('inventory')]]} title={t('inventory')} sub={t('sub')} />
      <section className="card">
        <Tabs<Tab> label={t('sections')} value={tab} onChange={setTab} tabs={tabs} />
        {tab === 'recursos' ? <Resources /> : tab === 'servidores' ? <Servers /> : tab === 'nodos' ? <Nodes /> : tab === 'cuentas' ? <Accounts /> : <Buckets />}
      </section>
    </>
  );
}

function Pager({ meta, loading, setCursor }: { meta?: { prev_cursor?: string | null; next_cursor?: string | null }; loading: boolean; setCursor: (c: string | null) => void }) {
  const { t } = useTranslation(NS);
  return (
    <div className="card-b" style={{ display: 'flex', justifyContent: 'flex-end', gap: 8 }}>
      <button className="btn sm" disabled={loading || !meta?.prev_cursor} onClick={() => setCursor(meta?.prev_cursor ?? null)}>{t('previous')}</button>
      <button className="btn sm" disabled={loading || !meta?.next_cursor} onClick={() => setCursor(meta?.next_cursor ?? null)}>{t('next')}</button>
    </div>
  );
}

function ListFrame<T>({ res, empty, children }: { res: Loadable<CursorPage<T>>; empty: string; children: (rows: T[]) => React.ReactNode }) {
  const { t } = useTranslation(NS);
  const rows = res.data?.data ?? [];
  if (res.error) return <div className="card-b"><Note kind="warn">{t('loadFailed')} {errorText(res.error)} <button className="btn sm" onClick={res.reload}>{t('retry')}</button></Note></div>;
  if (res.loading && !res.data) return <Skeleton variant="table" rows={5} />;
  if (!rows.length) return <EmptyState title={empty} text={t('noMatches')} />;
  return <>{children(rows)}</>;
}

/* ===================== Recursos ===================== */
function Resources() {
  const { t } = useTranslation(NS);
  const can = useCan();
  const { toast, dialogs } = useApp();
  const [type, setType] = useState('');
  const [status, setStatus] = useState('');
  const [q, setQ] = useState('');
  const [cursor, setCursor] = useState<string | null>(null);
  const [reload, setReload] = useState(0);
  const [form, setForm] = useState<Resource | 'new' | null>(null);
  const filter = useMemo(() => ({ type: type || undefined, status: status || undefined }), [type, status]);
  const res = useLoad(() => inventoryApi.resources.list({ filter, q: q || undefined, cursor, size: PER, sort: '-created_at' }), [filter, q, cursor, reload]);
  const refresh = () => setReload((x) => x + 1);
  const meta = res.data?.meta;
  const money = (r: Resource) => (r.cost_minor != null ? `${(r.cost_minor / 100).toFixed(2)} ${r.cost_currency ?? ''}` : '—');
  const del = (r: Resource) => dialogs.confirm({ title: t('deleteResource'), body: <p>{t('confirmDelete', { name: r.name })}</p>, okLabel: t('delete'), onOk: async () => { try { await inventoryApi.resources.remove(r.id, r.version); toast(t('resourceDeleted'), r.name); refresh(); } catch (e) { toast(t('deleteFailed'), errorText(e), 'err'); } } });
  const cols: Column<Resource>[] = [
    { key: 'name', header: t('name'), className: 'strong', render: (r) => r.name },
    { key: 'type', header: t('type'), render: (r) => resourceTypeLabel()[r.type] },
    { key: 'status', header: t('status'), render: (r) => <Chip kind={RESOURCE_STATUS_CHIP[r.status]}>{resourceStatusLabel()[r.status]}</Chip> },
    { key: 'cost', header: t('cost'), align: 'r', render: money },
    { key: 'renewal', header: t('renewal'), className: 'nw', render: (r) => fDate(r.renewal_date) },
    { key: 'actions', header: '', align: 'r', render: (r) => <div style={{ display: 'flex', gap: 5, justifyContent: 'flex-end' }}>{can('inventory.resource.update') ? <button className="btn sm" onClick={() => setForm(r)}>{t('edit')}</button> : null}{can('inventory.resource.delete') ? <button className="btn sm danger" onClick={() => del(r)}>{t('delete')}</button> : null}</div> },
  ];
  return (
    <>
      <Toolbar count={res.loading ? t('loading') : t('onThisPage', { n: `${(res.data?.data ?? []).length}${meta?.has_more ? '+' : ''}` })}>
        <SearchBox label={t('searchResources')} placeholder={t('search')} value={q} onChange={(v) => { setQ(v); setCursor(null); }} />
        <Select label={t('type')} value={type} onChange={(v) => { setType(v); setCursor(null); }} options={[['', t('allTypes')], ...RTYPES.map((ty) => [ty, resourceTypeLabel()[ty]] as [string, string])]} />
        <Select label={t('status')} value={status} onChange={(v) => { setStatus(v); setCursor(null); }} options={[['', t('allStatuses')], ...(Object.keys(resourceStatusLabel()) as (keyof ReturnType<typeof resourceStatusLabel>)[]).map((s) => [s, resourceStatusLabel()[s]] as [string, string])]} />
        {can('inventory.resource.create') ? <button className="btn primary" onClick={() => setForm('new')}><Icon name="plus" size="sm" /> {t('newResource')}</button> : null}
      </Toolbar>
      <ListFrame res={res} empty={t('noResources')}>{(rows) => <><DataTable columns={cols} rows={rows} rowKey={(r) => r.id} caption={t('tabResources')} /><Pager meta={meta} loading={res.loading} setCursor={setCursor} /></>}</ListFrame>
      {form ? <ResourceForm resource={form === 'new' ? undefined : form} onClose={() => setForm(null)} onSaved={() => { setForm(null); refresh(); }} /> : null}
    </>
  );
}

function ResourceForm({ resource, onClose, onSaved }: { resource?: Resource; onClose: () => void; onSaved: () => void }) {
  const { t } = useTranslation(NS);
  const { toast } = useApp();
  const [type, setType] = useState<ResourceType>(resource?.type ?? 'other');
  const [name, setName] = useState(resource?.name ?? '');
  const [status, setStatus] = useState<string>(resource?.status && RESOURCE_STATUS_EDIT.includes(resource.status) ? resource.status : 'active');
  const [costMinor, setCostMinor] = useState(resource?.cost_minor != null ? String(resource.cost_minor) : '');
  const [costCur, setCostCur] = useState(resource?.cost_currency ?? '');
  const [renewal, setRenewal] = useState(resource?.renewal_date?.slice(0, 10) ?? '');
  const [externalId, setExternalId] = useState(resource?.external_id ?? '');
  const [providerAccount, setProviderAccount] = useState(resource?.provider_account_id ?? '');
  const [msg, setMsg] = useState('');
  const [busy, setBusy] = useState(false);
  const submit = async (e: FormEvent) => {
    e.preventDefault(); setBusy(true);
    const input: ResourceInput = {
      type, name: name.trim(), status: status as ResourceInput['status'],
      cost_minor: costMinor === '' ? null : Number(costMinor), cost_currency: costCur.trim() ? costCur.trim().toUpperCase() : null,
      renewal_date: renewal || null, external_id: externalId.trim() || null, provider_account_id: providerAccount.trim() || null,
    };
    try { if (resource) await inventoryApi.resources.update(resource.id, resource.version, input); else await inventoryApi.resources.create(input); toast(resource ? t('resourceUpdated') : t('resourceCreated'), name); onSaved(); }
    catch (err) { setMsg(isProblem(err) && err.status === 409 ? t('reloadHint', { msg: errorText(err) }) : errorText(err)); } finally { setBusy(false); }
  };
  return (
    <Modal open wide bare onClose={onClose} title={resource ? t('editName', { name: resource.name }) : t('newResource')}>
      <form className="modal-b" onSubmit={(e) => void submit(e)}>
        <div className="form-grid">
          <label className="field">{t('typeReq')}<select className="select" value={type} onChange={(e) => setType(e.target.value as ResourceType)}>{RTYPES.map((ty) => <option key={ty} value={ty}>{resourceTypeLabel()[ty]}</option>)}</select></label>
          <label className="field">{t('status')}<select className="select" value={status} onChange={(e) => setStatus(e.target.value)}>{RESOURCE_STATUS_EDIT.map((s) => <option key={s} value={s}>{resourceStatusLabel()[s]}</option>)}</select></label>
          <label className="field full">{t('nameReq')}<input required className="input" value={name} onChange={(e) => setName(e.target.value)} /></label>
          <label className="field">{t('costCents')}<input className="input" type="number" min={0} value={costMinor} onChange={(e) => setCostMinor(e.target.value)} /></label>
          <label className="field">{t('currency')}<input className="input" placeholder="USD" maxLength={3} value={costCur} onChange={(e) => setCostCur(e.target.value)} /></label>
          <label className="field">{t('renewal')}<input className="input" type="date" value={renewal} onChange={(e) => setRenewal(e.target.value)} /></label>
          <label className="field">{t('externalId')}<input className="input" value={externalId} onChange={(e) => setExternalId(e.target.value)} /></label>
          <label className="field full">{t('providerAccount')}<input className="input" value={providerAccount} onChange={(e) => setProviderAccount(e.target.value)} /></label>
        </div>
        <div className="err" role="alert">{msg}</div>
        <div className="modal-f"><button type="button" className="btn" onClick={onClose}>{t('cancel')}</button><button className="btn primary" disabled={busy}>{t('save')}</button></div>
      </form>
    </Modal>
  );
}

/* ===================== Servidores ===================== */
function Servers() {
  const { t } = useTranslation(NS);
  const can = useCan();
  const { toast, dialogs } = useApp();
  const [q, setQ] = useState('');
  const [cursor, setCursor] = useState<string | null>(null);
  const [reload, setReload] = useState(0);
  const [form, setForm] = useState<Server | 'new' | null>(null);
  const res = useLoad(() => inventoryApi.servers.list({ q: q || undefined, cursor, size: PER, sort: '-created_at' }), [q, cursor, reload]);
  const refresh = () => setReload((x) => x + 1);
  const meta = res.data?.meta;
  const del = (s: Server) => dialogs.confirm({ title: t('deleteServer'), body: <p>{t('confirmDelete', { name: s.hostname })}</p>, okLabel: t('delete'), onOk: async () => { try { await inventoryApi.servers.remove(s.id, s.version); toast(t('serverDeleted'), s.hostname); refresh(); } catch (e) { toast(t('deleteFailed'), errorText(e), 'err'); } } });
  const cols: Column<Server>[] = [
    { key: 'hostname', header: 'Hostname', className: 'strong', render: (s) => s.hostname },
    { key: 'ip', header: t('publicIp'), className: 'mono', render: (s) => s.public_ip ?? '—' },
    { key: 'specs', header: t('specs'), render: (s) => `${s.cpu ?? '—'} vCPU · ${s.ram_mb ?? '—'} MB · ${s.disk_gb ?? '—'} GB` },
    { key: 'region', header: t('region'), render: (s) => s.region ?? '—' },
    { key: 'tenancy', header: t('tenancy'), render: (s) => (s.tenancy === 'dedicated' ? t('dedicated') : t('shared')) },
    { key: 'actions', header: '', align: 'r', render: (s) => <div style={{ display: 'flex', gap: 5, justifyContent: 'flex-end' }}>{can('inventory.server.update') ? <button className="btn sm" onClick={() => setForm(s)}>{t('edit')}</button> : null}{can('inventory.server.delete') ? <button className="btn sm danger" onClick={() => del(s)}>{t('delete')}</button> : null}</div> },
  ];
  return (
    <>
      <Toolbar count={res.loading ? t('loading') : t('onThisPage', { n: `${(res.data?.data ?? []).length}${meta?.has_more ? '+' : ''}` })}>
        <SearchBox label={t('searchServers')} placeholder={t('searchHostnameIp')} value={q} onChange={(v) => { setQ(v); setCursor(null); }} />
        {can('inventory.server.create') ? <button className="btn primary" onClick={() => setForm('new')}><Icon name="plus" size="sm" /> {t('newServer')}</button> : null}
      </Toolbar>
      <ListFrame res={res} empty={t('noServers')}>{(rows) => <><DataTable columns={cols} rows={rows} rowKey={(s) => s.id} caption={t('servers')} /><Pager meta={meta} loading={res.loading} setCursor={setCursor} /></>}</ListFrame>
      {form ? <ServerForm server={form === 'new' ? undefined : form} onClose={() => setForm(null)} onSaved={() => { setForm(null); refresh(); }} /> : null}
    </>
  );
}

function ServerForm({ server, onClose, onSaved }: { server?: Server; onClose: () => void; onSaved: () => void }) {
  const { t } = useTranslation(NS);
  const { toast } = useApp();
  const resources = useLoad(() => inventoryApi.resources.list({ filter: { type: 'server' }, size: 100, sort: 'name' }), []);
  const [resourceId, setResourceId] = useState(server?.resource_id ?? '');
  const [hostname, setHostname] = useState(server?.hostname ?? '');
  const [os, setOs] = useState(server?.os ?? '');
  const [publicIp, setPublicIp] = useState(server?.public_ip ?? '');
  const [privateIp, setPrivateIp] = useState(server?.private_ip ?? '');
  const [cpu, setCpu] = useState(server?.cpu != null ? String(server.cpu) : '');
  const [ram, setRam] = useState(server?.ram_mb != null ? String(server.ram_mb) : '');
  const [disk, setDisk] = useState(server?.disk_gb != null ? String(server.disk_gb) : '');
  const [region, setRegion] = useState(server?.region ?? '');
  const [tenancy, setTenancy] = useState<string>(server?.tenancy ?? 'dedicated');
  const [msg, setMsg] = useState('');
  const [busy, setBusy] = useState(false);
  const opts = resources.data?.data ?? [];
  const num = (v: string) => (v === '' ? null : Number(v));
  const submit = async (e: FormEvent) => {
    e.preventDefault(); setBusy(true);
    const input: ServerInput = { resource_id: resourceId, hostname: hostname.trim(), os: os.trim() || null, public_ip: publicIp.trim() || null, private_ip: privateIp.trim() || null, cpu: num(cpu), ram_mb: num(ram), disk_gb: num(disk), region: region.trim() || null, tenancy: tenancy as ServerInput['tenancy'] };
    try { if (server) await inventoryApi.servers.update(server.id, server.version, input); else await inventoryApi.servers.create(input); toast(server ? t('serverUpdated') : t('serverCreated'), hostname); onSaved(); }
    catch (err) { setMsg(isProblem(err) && err.status === 409 ? t('reloadHint', { msg: errorText(err) }) : errorText(err)); } finally { setBusy(false); }
  };
  return (
    <Modal open wide bare onClose={onClose} title={server ? t('editName', { name: server.hostname }) : t('newServer')}>
      <form className="modal-b" onSubmit={(e) => void submit(e)}>
        <div className="form-grid">
          <label className="field full">{t('serverResource')}<select required className="select" value={resourceId} onChange={(e) => setResourceId(e.target.value)}><option value="">{t('select')}</option>{opts.map((r) => <option key={r.id} value={r.id}>{r.name}</option>)}</select>{!opts.length ? <span className="sub">{t('createServerResource')}</span> : null}</label>
          <label className="field full">Hostname*<input required className="input" value={hostname} onChange={(e) => setHostname(e.target.value)} /></label>
          <label className="field">{t('os')}<input className="input" value={os} onChange={(e) => setOs(e.target.value)} /></label>
          <label className="field">{t('region')}<input className="input" value={region} onChange={(e) => setRegion(e.target.value)} /></label>
          <label className="field">{t('publicIp')}<input className="input" value={publicIp} onChange={(e) => setPublicIp(e.target.value)} /></label>
          <label className="field">{t('privateIp')}<input className="input" value={privateIp} onChange={(e) => setPrivateIp(e.target.value)} /></label>
          <label className="field">vCPU<input className="input" type="number" min={1} value={cpu} onChange={(e) => setCpu(e.target.value)} /></label>
          <label className="field">RAM (MB)<input className="input" type="number" min={1} value={ram} onChange={(e) => setRam(e.target.value)} /></label>
          <label className="field">{t('disk')}<input className="input" type="number" min={1} value={disk} onChange={(e) => setDisk(e.target.value)} /></label>
          <label className="field">{t('tenancy')}<select className="select" value={tenancy} onChange={(e) => setTenancy(e.target.value)}><option value="dedicated">{t('dedicated')}</option><option value="shared">{t('shared')}</option></select></label>
        </div>
        <div className="err" role="alert">{msg}</div>
        <div className="modal-f"><button type="button" className="btn" onClick={onClose}>{t('cancel')}</button><button className="btn primary" disabled={busy}>{t('save')}</button></div>
      </form>
    </Modal>
  );
}

/* ===================== Buckets de almacenamiento de objetos ===================== */
function fmtBytes(n: number | null | undefined): string {
  if (n == null) return '—';
  const u = ['B', 'KB', 'MB', 'GB', 'TB', 'PB'];
  let v = n;
  let i = 0;
  while (v >= 1024 && i < u.length - 1) { v /= 1024; i += 1; }
  return `${v >= 10 || i === 0 ? Math.round(v) : v.toFixed(1)} ${u[i]}`;
}

function Buckets() {
  const { t } = useTranslation(NS);
  const [q, setQ] = useState('');
  const [cursor, setCursor] = useState<string | null>(null);
  const res = useLoad(() => inventoryApi.objectStorageBuckets.list({ q: q || undefined, cursor, size: PER, sort: '-created_at' }), [q, cursor]);
  const meta = res.data?.meta;
  const cols: Column<ObjectStorageBucket>[] = [
    { key: 'bucket_name', header: t('bucketName'), className: 'strong', render: (b) => b.bucket_name },
    { key: 'region', header: t('region'), render: (b) => b.region ?? '—' },
    { key: 'usage', header: t('usage'), render: (b) => `${fmtBytes(b.used_bytes)}${b.quota_bytes != null ? ` / ${fmtBytes(b.quota_bytes)}` : ''}${b.usage_percent != null ? ` (${b.usage_percent}%)` : ''}` },
    { key: 'objects', header: t('objects'), render: (b) => b.object_count.toLocaleString() },
    { key: 'status', header: t('status'), render: (b) => <Chip kind={b.resource?.status === 'active' ? 'ok' : 'warn'}>{b.resource?.status ?? '—'}</Chip> },
    { key: 'sync', header: t('lastSync'), render: (b) => b.usage_synced_at ? new Date(b.usage_synced_at).toLocaleString() : t('notSynced') },
  ];
  return (
    <>
      <Toolbar count={res.loading ? t('loading') : t('onThisPage', { n: `${(res.data?.data ?? []).length}${meta?.has_more ? '+' : ''}` })}>
        <SearchBox label={t('searchBuckets')} placeholder={t('searchBuckets')} value={q} onChange={(v) => { setQ(v); setCursor(null); }} />
      </Toolbar>
      <Note icon="info">{t('bucketsReadOnly')}</Note>
      <ListFrame res={res} empty={t('noBuckets')}>{(rows) => <><DataTable columns={cols} rows={rows} rowKey={(b) => b.id} caption={t('buckets')} /><Pager meta={meta} loading={res.loading} setCursor={setCursor} /></>}</ListFrame>
    </>
  );
}

/* ===================== Nodos de hosting ===================== */
function Nodes() {
  const { t } = useTranslation(NS);
  const can = useCan();
  const { toast, dialogs } = useApp();
  const [kind, setKind] = useState('');
  const [status, setStatus] = useState('');
  const [q, setQ] = useState('');
  const [cursor, setCursor] = useState<string | null>(null);
  const [reload, setReload] = useState(0);
  const [form, setForm] = useState<HostingNode | 'new' | null>(null);
  const [recommend, setRecommend] = useState(false);
  const filter = useMemo(() => ({ kind: kind || undefined, status: status || undefined }), [kind, status]);
  const res = useLoad(() => inventoryApi.hostingNodes.list({ filter, q: q || undefined, cursor, size: PER, sort: '-created_at' }), [filter, q, cursor, reload]);
  const refresh = () => setReload((x) => x + 1);
  const meta = res.data?.meta;
  const del = (n: HostingNode) => dialogs.confirm({ title: t('deleteNode'), body: <p>{t('confirmDelete', { name: n.hostname })}</p>, okLabel: t('delete'), onOk: async () => { try { await inventoryApi.hostingNodes.remove(n.id, n.version); toast(t('nodeDeleted'), n.hostname); refresh(); } catch (e) { toast(t('deleteFailed'), errorText(e), 'err'); } } });
  const accounts = (n: HostingNode) => (n.accounts_used != null && n.accounts_limit ? `${n.accounts_used}/${n.accounts_limit}` : '—');
  const cols: Column<HostingNode>[] = [
    { key: 'hostname', header: 'Hostname', className: 'strong', render: (n) => n.hostname },
    { key: 'kind', header: t('type'), render: (n) => (n.kind === 'own_vps' ? t('ownVps') : t('reseller')) },
    { key: 'panel', header: 'Panel', render: (n) => n.panel.toUpperCase() },
    { key: 'usage', header: t('usage'), render: (n) => <CapacityCell node={n} /> },
    { key: 'accounts', header: t('accounts'), render: accounts },
    { key: 'clients', header: t('clients'), render: (n) => (n.clients_count != null ? n.clients_count : '—') },
    { key: 'status', header: t('status'), render: (n) => <Chip kind={NODE_STATUS_CHIP[n.status]}>{nodeStatusLabel()[n.status]}</Chip> },
    { key: 'actions', header: '', align: 'r', render: (n) => <div style={{ display: 'flex', gap: 5, justifyContent: 'flex-end' }}>{can('inventory.hosting_node.update') ? <button className="btn sm" onClick={() => setForm(n)}>{t('edit')}</button> : null}{can('inventory.hosting_node.delete') ? <button className="btn sm danger" onClick={() => del(n)}>{t('delete')}</button> : null}</div> },
  ];
  return (
    <>
      <Toolbar count={res.loading ? t('loading') : t('onThisPage', { n: `${(res.data?.data ?? []).length}${meta?.has_more ? '+' : ''}` })}>
        <SearchBox label={t('searchNodes')} placeholder={t('searchHostname')} value={q} onChange={(v) => { setQ(v); setCursor(null); }} />
        <Select label={t('type')} value={kind} onChange={(v) => { setKind(v); setCursor(null); }} options={[['', t('allTypes')], ['reseller', t('reseller')], ['own_vps', t('ownVps')]]} />
        <Select label={t('status')} value={status} onChange={(v) => { setStatus(v); setCursor(null); }} options={[['', t('allStatuses')], ...(Object.keys(nodeStatusLabel()) as (keyof ReturnType<typeof nodeStatusLabel>)[]).map((s) => [s, nodeStatusLabel()[s]] as [string, string])]} />
        {can('inventory.hosting_node.view') ? <button className="btn" onClick={() => setRecommend(true)}><Icon name="gauge" size="sm" /> {t('recommendNode')}</button> : null}
        {can('inventory.hosting_node.create') ? <button className="btn primary" onClick={() => setForm('new')}><Icon name="plus" size="sm" /> {t('newNode')}</button> : null}
      </Toolbar>
      <ListFrame res={res} empty={t('noNodes')}>{(rows) => <><DataTable columns={cols} rows={rows} rowKey={(n) => n.id} caption={t('nodes')} /><Pager meta={meta} loading={res.loading} setCursor={setCursor} /></>}</ListFrame>
      {form ? <NodeForm node={form === 'new' ? undefined : form} onClose={() => setForm(null)} onSaved={() => { setForm(null); refresh(); }} /> : null}
      {recommend ? <RecommendModal onClose={() => setRecommend(false)} /> : null}
    </>
  );
}

/** Celda de capacidad: % de uso (cuello de botella entre disco y cuentas) con color por umbral. */
function CapacityCell({ node }: { node: HostingNode }) {
  const { t } = useTranslation(NS);
  const c = node.capacity;
  if (!c || c.usage_percent == null) return <span className="sub">—</span>;
  const kind = c.over_critical ? 'danger' : c.threshold_level != null ? 'warn' : 'ok';
  const parts: string[] = [];
  if (c.disk_percent != null) parts.push(t('diskPct', { n: c.disk_percent }));
  if (c.accounts_percent != null) parts.push(t('accountsPct', { n: c.accounts_percent }));
  return <Chip kind={kind} title={parts.join(' · ') || undefined}>{c.usage_percent}%</Chip>;
}

/** Recomienda nodos con capacidad para un cliente nuevo (historia 42). */
function RecommendModal({ onClose }: { onClose: () => void }) {
  const { t } = useTranslation(NS);
  const [kind, setKind] = useState('');
  const res = useLoad(() => inventoryApi.hostingNodes.recommend({ kind: kind ? (kind as HostingNode['kind']) : undefined, limit: 10 }), [kind]);
  const rows = res.data ?? [];
  return (
    <Modal open wide bare onClose={onClose} title={t('recommendNode')}>
      <div className="modal-b">
        <p className="sub">{t('recommendSub')}</p>
        <Toolbar count={res.loading ? t('loading') : t('nodeCount', { count: rows.length })}>
          <Select label={t('type')} value={kind} onChange={setKind} options={[['', t('allTypes')], ['reseller', t('reseller')], ['own_vps', t('ownVps')]]} />
        </Toolbar>
        {res.error ? <Note kind="warn">{t('loadFailed')} {errorText(res.error)} <button className="btn sm" onClick={res.reload}>{t('retry')}</button></Note>
          : res.loading && !res.data ? <Skeleton variant="table" rows={4} />
          : !rows.length ? <EmptyState title={t('noCapacity')} text={t('noCapacityText')} />
          : <DataTable<HostingNode>
              caption={t('recommended')}
              rowKey={(n) => n.id}
              rows={rows}
              columns={[
                { key: 'hostname', header: 'Hostname', className: 'strong', render: (n) => n.hostname },
                { key: 'kind', header: t('type'), render: (n) => (n.kind === 'own_vps' ? t('ownVps') : t('reseller')) },
                { key: 'usage', header: t('usage'), render: (n) => <CapacityCell node={n} /> },
                { key: 'free_accounts', header: t('freeAccounts'), render: (n) => (n.capacity?.accounts_available != null ? n.capacity.accounts_available : '—') },
                { key: 'free_disk', header: t('freeDisk'), render: (n) => (n.capacity?.disk_available_mb != null ? `${Math.round(n.capacity.disk_available_mb / 1024)} GB` : '—') },
              ]}
            />}
      </div>
      <div className="modal-f"><button type="button" className="btn primary" onClick={onClose}>{t('close')}</button></div>
    </Modal>
  );
}

function NodeForm({ node, onClose, onSaved }: { node?: HostingNode; onClose: () => void; onSaved: () => void }) {
  const { t } = useTranslation(NS);
  const { toast } = useApp();
  const resources = useLoad(() => inventoryApi.resources.list({ filter: { type: 'hosting_node' }, size: 100, sort: 'name' }), []);
  const servers = useLoad(() => inventoryApi.servers.list({ size: 100, sort: 'hostname' }), []);
  const [resourceId, setResourceId] = useState(node?.resource_id ?? '');
  const [kind, setKind] = useState<string>(node?.kind ?? 'reseller');
  const [serverId, setServerId] = useState(node?.server_id ?? '');
  const [panel, setPanel] = useState<string>(node?.panel ?? 'whm');
  const [hostname, setHostname] = useState(node?.hostname ?? '');
  const [ip, setIp] = useState(node?.ip ?? '');
  const [limit, setLimit] = useState(node?.accounts_limit != null ? String(node.accounts_limit) : '');
  const [used, setUsed] = useState(node?.accounts_used != null ? String(node.accounts_used) : '');
  const [diskQuota, setDiskQuota] = useState(node?.disk_quota_mb != null ? String(node.disk_quota_mb) : '');
  const [diskUsed, setDiskUsed] = useState(node?.disk_used_mb != null ? String(node.disk_used_mb) : '');
  const [thresholds, setThresholds] = useState(node?.capacity_thresholds?.join(', ') ?? '');
  const [status, setStatus] = useState<string>(node?.status ?? 'active');
  const [accepts, setAccepts] = useState(node?.accepts_new_accounts ?? true);
  const [msg, setMsg] = useState('');
  const [busy, setBusy] = useState(false);
  const rOpts = resources.data?.data ?? [];
  const sOpts = servers.data?.data ?? [];
  const submit = async (e: FormEvent) => {
    e.preventDefault(); setBusy(true);
    const th = thresholds.split(',').map((s) => Number(s.trim())).filter((n) => Number.isFinite(n) && n > 0 && n <= 100);
    const input: HostingNodeInput = { resource_id: resourceId, kind: kind as HostingNodeInput['kind'], server_id: kind === 'own_vps' ? (serverId || null) : null, panel: panel as HostingNodeInput['panel'], hostname: hostname.trim(), ip: ip.trim() || null, accounts_limit: limit === '' ? null : Number(limit), accounts_used: used === '' ? null : Number(used), disk_quota_mb: diskQuota === '' ? null : Number(diskQuota), disk_used_mb: diskUsed === '' ? null : Number(diskUsed), capacity_thresholds: th.length ? th : null, status: status as HostingNodeInput['status'], accepts_new_accounts: accepts };
    try { if (node) await inventoryApi.hostingNodes.update(node.id, node.version, input); else await inventoryApi.hostingNodes.create(input); toast(node ? t('nodeUpdated') : t('nodeCreated'), hostname); onSaved(); }
    catch (err) { setMsg(isProblem(err) && err.status === 409 ? t('reloadHint', { msg: errorText(err) }) : errorText(err)); } finally { setBusy(false); }
  };
  return (
    <Modal open wide bare onClose={onClose} title={node ? t('editName', { name: node.hostname }) : t('newNode')}>
      <form className="modal-b" onSubmit={(e) => void submit(e)}>
        <div className="form-grid">
          <label className="field full">{t('nodeResource')}<select required className="select" value={resourceId} onChange={(e) => setResourceId(e.target.value)}><option value="">{t('select')}</option>{rOpts.map((r) => <option key={r.id} value={r.id}>{r.name}</option>)}</select>{!rOpts.length ? <span className="sub">{t('createNodeResource')}</span> : null}</label>
          <label className="field">{t('typeReq')}<select className="select" value={kind} onChange={(e) => setKind(e.target.value)}><option value="reseller">{t('reseller')}</option><option value="own_vps">{t('ownVps')}</option></select></label>
          <label className="field">Panel<select className="select" value={panel} onChange={(e) => setPanel(e.target.value)}><option value="whm">WHM</option><option value="plesk">Plesk</option><option value="other">{t('other')}</option></select></label>
          {kind === 'own_vps' ? <label className="field full">{t('serverRequired')}<select required className="select" value={serverId} onChange={(e) => setServerId(e.target.value)}><option value="">{t('select')}</option>{sOpts.map((s) => <option key={s.id} value={s.id}>{s.hostname}</option>)}</select></label> : null}
          <label className="field full">Hostname*<input required className="input" value={hostname} onChange={(e) => setHostname(e.target.value)} /></label>
          <label className="field">IP<input className="input" value={ip} onChange={(e) => setIp(e.target.value)} /></label>
          <label className="field">{t('accountsLimit')}<input className="input" type="number" min={0} value={limit} onChange={(e) => setLimit(e.target.value)} /></label>
          <label className="field">{t('accountsUsed')}<input className="input" type="number" min={0} value={used} onChange={(e) => setUsed(e.target.value)} /></label>
          <label className="field">{t('diskQuota')}<input className="input" type="number" min={0} value={diskQuota} onChange={(e) => setDiskQuota(e.target.value)} /></label>
          <label className="field">{t('diskUsed')}<input className="input" type="number" min={0} value={diskUsed} onChange={(e) => setDiskUsed(e.target.value)} /></label>
          <label className="field full">{t('thresholds')}<input className="input" placeholder="70, 85, 95" value={thresholds} onChange={(e) => setThresholds(e.target.value)} /><span className="sub">{t('thresholdsHint')}</span></label>
          <label className="field">{t('status')}<select className="select" value={status} onChange={(e) => setStatus(e.target.value)}>{(Object.keys(nodeStatusLabel()) as (keyof ReturnType<typeof nodeStatusLabel>)[]).map((s) => <option key={s} value={s}>{nodeStatusLabel()[s]}</option>)}</select></label>
          <label className="field"><span><input type="checkbox" checked={accepts} onChange={(e) => setAccepts(e.target.checked)} /> {t('acceptsNew')}</span></label>
        </div>
        <div className="err" role="alert">{msg}</div>
        <div className="modal-f"><button type="button" className="btn" onClick={onClose}>{t('cancel')}</button><button className="btn primary" disabled={busy}>{t('save')}</button></div>
      </form>
    </Modal>
  );
}

/* ===================== Cuentas de hosting ===================== */
function Accounts() {
  const { t } = useTranslation(NS);
  const can = useCan();
  const { toast, dialogs } = useApp();
  const [status, setStatus] = useState('');
  const [reg, setReg] = useState('');
  const [q, setQ] = useState('');
  const [cursor, setCursor] = useState<string | null>(null);
  const [reload, setReload] = useState(0);
  const [form, setForm] = useState<HostingAccount | 'new' | null>(null);
  const filter = useMemo(() => ({ status: status || undefined, unregistered: reg === 'yes' ? true : reg === 'no' ? false : undefined }), [status, reg]);
  const res = useLoad(() => inventoryApi.hostingAccounts.list({ filter, q: q || undefined, cursor, size: PER, sort: '-created_at' }), [filter, q, cursor, reload]);
  const refresh = () => setReload((x) => x + 1);
  const meta = res.data?.meta;
  const del = (a: HostingAccount) => dialogs.confirm({ title: t('deleteAccount'), body: <p>{t('confirmDelete', { name: a.username })}</p>, okLabel: t('delete'), onOk: async () => { try { await inventoryApi.hostingAccounts.remove(a.id, a.version); toast(t('accountDeleted'), a.username); refresh(); } catch (e) { toast(t('deleteFailed'), errorText(e), 'err'); } } });
  const cols: Column<HostingAccount>[] = [
    { key: 'username', header: t('user'), className: 'strong', render: (a) => a.username },
    { key: 'domain', header: t('domain'), render: (a) => a.primary_domain },
    { key: 'node', header: t('node'), render: (a) => a.hosting_node?.hostname ?? '—' },
    { key: 'client', header: t('client'), render: (a) => (a.is_unregistered ? <Chip kind="warn" title={t('noService')}>{t('unregistered')}</Chip> : (a.customer?.name ?? '—')) },
    { key: 'status', header: t('status'), render: (a) => <Chip kind={ACCOUNT_STATUS_CHIP[a.status]}>{accountStatusLabel()[a.status]}</Chip> },
    { key: 'actions', header: '', align: 'r', render: (a) => <div style={{ display: 'flex', gap: 5, justifyContent: 'flex-end' }}>{can('inventory.hosting_account.update') ? <button className="btn sm" onClick={() => setForm(a)}>{t('edit')}</button> : null}{can('inventory.hosting_account.delete') ? <button className="btn sm danger" onClick={() => del(a)}>{t('delete')}</button> : null}</div> },
  ];
  return (
    <>
      <Toolbar count={res.loading ? t('loading') : t('onThisPage', { n: `${(res.data?.data ?? []).length}${meta?.has_more ? '+' : ''}` })}>
        <SearchBox label={t('searchAccounts')} placeholder={t('searchUserDomain')} value={q} onChange={(v) => { setQ(v); setCursor(null); }} />
        <Select label={t('status')} value={status} onChange={(v) => { setStatus(v); setCursor(null); }} options={[['', t('allStatuses')], ...(Object.keys(accountStatusLabel()) as (keyof ReturnType<typeof accountStatusLabel>)[]).map((s) => [s, accountStatusLabel()[s]] as [string, string])]} />
        <Select label={t('registration')} value={reg} onChange={(v) => { setReg(v); setCursor(null); }} options={[['', t('all')], ['yes', t('unregistered')], ['no', t('withService')]]} />
        {can('inventory.hosting_account.create') ? <button className="btn primary" onClick={() => setForm('new')}><Icon name="plus" size="sm" /> {t('newAccount')}</button> : null}
      </Toolbar>
      <ListFrame res={res} empty={t('noAccounts')}>{(rows) => <><DataTable columns={cols} rows={rows} rowKey={(a) => a.id} caption={t('accounts')} /><Pager meta={meta} loading={res.loading} setCursor={setCursor} /></>}</ListFrame>
      {form ? <AccountForm account={form === 'new' ? undefined : form} onClose={() => setForm(null)} onSaved={() => { setForm(null); refresh(); }} /> : null}
    </>
  );
}

function AccountForm({ account, onClose, onSaved }: { account?: HostingAccount; onClose: () => void; onSaved: () => void }) {
  const { t } = useTranslation(NS);
  const { toast } = useApp();
  const nodes = useLoad(() => inventoryApi.hostingNodes.list({ size: 100, sort: 'hostname' }), []);
  const services = useLoad(() => hub.services.list({ size: 200 }), []);
  const [nodeId, setNodeId] = useState(account?.hosting_node_id ?? '');
  const [username, setUsername] = useState(account?.username ?? '');
  const [domain, setDomain] = useState(account?.primary_domain ?? '');
  const [status, setStatus] = useState<string>(account?.status && ACCOUNT_STATUS_EDIT.includes(account.status) ? account.status : 'active');
  const [serviceId, setServiceId] = useState(account?.service_id ?? '');
  const [customerId, setCustomerId] = useState(account?.customer_id ?? '');
  const [msg, setMsg] = useState('');
  const [busy, setBusy] = useState(false);
  const nOpts = nodes.data?.data ?? [];
  const submit = async (e: FormEvent) => {
    e.preventDefault(); setBusy(true);
    const input: HostingAccountInput = { hosting_node_id: nodeId, username: username.trim(), primary_domain: domain.trim(), status: status as HostingAccountInput['status'], service_id: serviceId.trim() || null, customer_id: customerId.trim() || null };
    try { if (account) await inventoryApi.hostingAccounts.update(account.id, account.version, input); else await inventoryApi.hostingAccounts.create(input); toast(account ? t('accountUpdated') : t('accountCreated'), username); onSaved(); }
    catch (err) { setMsg(isProblem(err) && err.status === 409 ? t('reloadHint', { msg: errorText(err) }) : errorText(err)); } finally { setBusy(false); }
  };
  return (
    <Modal open wide bare onClose={onClose} title={account ? t('editName', { name: account.username }) : t('newAccount')}>
      <form className="modal-b" onSubmit={(e) => void submit(e)}>
        <div className="form-grid">
          <label className="field full">{t('nodeReq')}<select required className="select" value={nodeId} onChange={(e) => setNodeId(e.target.value)}><option value="">{t('select')}</option>{nOpts.map((n) => <option key={n.id} value={n.id}>{n.hostname}</option>)}</select>{!nOpts.length ? <span className="sub">{t('createNode')}</span> : null}</label>
          <label className="field">{t('userReq')}<input required className="input" value={username} onChange={(e) => setUsername(e.target.value)} /></label>
          <label className="field">{t('primaryDomainReq')}<input required className="input" value={domain} onChange={(e) => setDomain(e.target.value)} /></label>
          <label className="field">{t('status')}<select className="select" value={status} onChange={(e) => setStatus(e.target.value)}>{ACCOUNT_STATUS_EDIT.map((s) => <option key={s} value={s}>{accountStatusLabel()[s]}</option>)}</select></label>
          <label className="field">{t('service')}<select className="select" value={serviceId} onChange={(e) => setServiceId(e.target.value)}><option value="">{t('noServiceOption')}</option>{(services.data?.data ?? []).map((s) => <option key={s.id} value={s.id}>{s.label} ({s.code})</option>)}</select></label>
          <CustomerSearch value={customerId} onChange={(v) => setCustomerId(v ?? '')} />
        </div>
        <div className="err" role="alert">{msg}</div>
        <div className="modal-f"><button type="button" className="btn" onClick={onClose}>{t('cancel')}</button><button className="btn primary" disabled={busy}>{t('save')}</button></div>
      </form>
    </Modal>
  );
}
