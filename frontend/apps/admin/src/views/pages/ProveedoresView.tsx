import { useEffect, useMemo, useState, type FormEvent } from 'react';
import { isProblem, type Provider, type ProviderAccount, type ProviderInput, type ProviderAccountInput, type ProviderType, type ProviderAccountIntegration, type ProviderConnectionTest, type ProviderSyncResult } from '@hub/api';
import { useApp } from '../../app/context';
import { filterParam, parseFilterParam } from '../../app/filterParam';
import type { ViewProps } from '../../app/routes';
import { DataTable, type Column } from '../../components/DataTable';
import { Icon } from '../../components/Icon';
import { Modal } from '../../components/Modal';
import { Chip, EmptyState, Note, PageHead, SearchBox, Select, Skeleton, StatLine, Switch, Toolbar } from '../../components/ui';
import { CustomerSearch } from './clientes/CustomerSearch';
import { errorText, fDate, fDateTime, useCan, useLoad } from './clientes/shared';
import { PROVIDER_STATUS_CHIP, PROVIDER_TYPE_LABEL, providersApi } from './proveedores/shared';
import { domainsApi } from './dominios/shared';

// Tipos de proveedor que admiten un conector (se puede probar/sincronizar la conexión).
const CONNECTED_TYPES = ['registrar', 'hosting', 'cloud', 'server', 'payment', 'email', 'bulk_email', 'einvoice'];
const COUNT_NOUN: Record<string, string> = { registrar: 'dominios', hosting: 'cuentas', cloud: 'instancias', server: 'instancias', payment: 'pagos', email: 'correos', bulk_email: 'correos', einvoice: 'comprobantes' };
const CONNECTOR_LABEL: Record<string, string> = { namecheap: 'Namecheap', namesilo: 'NameSilo', whm: 'WHM / cPanel', contabo: 'Contabo', mercadopago: 'Mercado Pago', elastic_email: 'Elastic Email (SMTP)', sunat: 'SUNAT · emisión pendiente', nubefact: 'Nubefact', own_einvoice: 'SaaS de facturación propio', simulated_registrar: 'Registrador simulado (solo pruebas)' };
const FIELD_LABEL: Record<string, string> = { route_url: 'Ruta de Nubefact (empieza con https://)', base_url: 'Dirección del SaaS (empieza con https://)', api_user: 'Usuario de API', api_key: 'Clave de API (ApiKey)', username: 'Usuario', client_ip: 'IP autorizada', key: 'Clave de API', host: 'Host del panel (WHM)', token: 'Token de API', client_id: 'Client ID', client_secret: 'Client Secret', api_password: 'Contraseña de API', access_token: 'Token de acceso', webhook_secret: 'Clave secreta del webhook', password: 'Contraseña SMTP', ruc: 'RUC del emisor', sol_user: 'Usuario SOL', sol_password: 'Clave SOL' };
/** Datos que no son secretos: se escriben a la vista para evitar errores. */
const PLAIN = new Set(['ruc', 'route_url', 'base_url']);
const connLabel = (c: string) => CONNECTOR_LABEL[c] ?? c;
// Estado de la cuenta del proveedor en español (el enum llega crudo del backend).
const ACCOUNT_STATUS_LABEL: Record<string, string> = { active: 'Activa', suspended: 'Suspendida', closed: 'Cerrada' };
const PROVIDER_STATUS_LABEL: Record<string, string> = { active: 'Activo', inactive: 'Inactivo' };

const types = Object.keys(PROVIDER_TYPE_LABEL) as ProviderType[];
const PER = 25;
export default function ProveedoresView({ param }: ViewProps) {
  const { toast, dialogs } = useApp(); const can = useCan();
  const [type, setType] = useState(''); const [status, setStatus] = useState(''); const [origin, setOrigin] = useState(''); const [q, setQ] = useState('');
  const [cursor, setCursor] = useState<string | null>(null); const [reload, setReload] = useState(0); const [form, setForm] = useState<Provider | null | 'new'>(null); const [detail, setDetail] = useState<Provider | null>(null);
  // Un token f~ (de un tile) aplica los filtros de estado/origen.
  useEffect(() => { const f = parseFilterParam(param); if (!f) return; setStatus(f.status ?? ''); setOrigin(f.origin ?? ''); setCursor(null); }, [param]);
  const filter = useMemo(() => ({ type: type as ProviderType | '', status: status as 'active' | 'inactive' | '', origin: origin as 'company' | 'customer' | '' }), [type, status, origin]);
  const res = useLoad(() => providersApi.list({ filter, q: q || undefined, cursor, size: PER, sort: 'name' }), [filter, q, cursor, reload]);
  const summary = useLoad(() => providersApi.summary(), [reload]);
  const s = summary.data;
  const rows = res.data?.data ?? []; const meta = res.data?.meta; const refresh = () => setReload(x => x + 1);
  const remove = (p: Provider) => dialogs.confirm({ title: 'Eliminar proveedor', body: <p>¿Eliminar {p.name}?</p>, okLabel: 'Eliminar', onOk: async () => { try { await providersApi.remove(p.id, p.version); toast('Proveedor eliminado', p.name); refresh(); } catch (e) { if (isProblem(e) && e.status === 409) refresh(); toast('No se pudo eliminar', errorText(e), 'err'); } } });
  const cols: Column<Provider>[] = [
    { key: 'code', header: 'Código', className: 'mono nw', render: p => p.code },
    { key: 'name', header: 'Proveedor', className: 'strong', render: p => <button className="rowlink" onClick={() => setDetail(p)}>{p.name}</button> },
    { key: 'type', header: 'Tipo', render: p => PROVIDER_TYPE_LABEL[p.type] }, { key: 'origin', header: 'Origen', render: p => p.origin === 'customer' ? `Cliente${p.customer?.name ? ` · ${p.customer.name}` : ''}` : 'Empresa' },
    { key: 'status', header: 'Estado', render: p => <Chip kind={PROVIDER_STATUS_CHIP[p.status]}>{p.status === 'active' ? 'Activo' : 'Inactivo'}</Chip> },
    { key: 'cost_currency', header: 'Moneda', render: p => p.cost_currency },
    { key: 'actions', header: 'Acciones', align: 'r', render: p => <span className="nw">{can('providers.provider.update') ? <button className="btn sm" onClick={() => setForm(p)}>Editar</button> : null} {can('providers.provider.delete') ? <button className="btn sm danger" onClick={() => remove(p)}>Eliminar</button> : null}</span> },
  ];
  return <><PageHead crumbs={[[ 'Infraestructura', 'infra' ], ['Proveedores']]} title="Proveedores" sub="Proveedores externos, sus cuentas y la conexión de cada cuenta (registrador, hosting, servidores, pagos, correo y facturación electrónica)." actions={can('providers.provider.create') ? <button className="btn primary" onClick={() => setForm('new')}><Icon name="plus" size="sm"/> Nuevo proveedor</button> : null}/>
    {s ? <StatLine items={[
      { label: 'Proveedores', value: s.total, to: 'proveedores', param: filterParam({}) },
      { label: 'Activos', value: s.active, tone: 'ok', to: 'proveedores', param: filterParam({ status: 'active' }) },
      { label: 'Inactivos', value: s.inactive, to: 'proveedores', param: filterParam({ status: 'inactive' }) },
      { label: 'De clientes', value: s.customer_origin, tone: 'info', to: 'proveedores', param: filterParam({ origin: 'customer' }) },
    ]} /> : null}
    <section className="card"><Toolbar count={res.loading ? 'Cargando…' : `${rows.length}${meta?.has_more ? '+' : ''} en esta página`}><SearchBox label="Buscar proveedores" placeholder="Buscar…" value={q} onChange={(v) => {setQ(v);setCursor(null)}} />
      <Select label="Tipo" value={type} onChange={v => {setType(v);setCursor(null)}} options={[['','Todos los tipos'], ...types.map(t => [t, PROVIDER_TYPE_LABEL[t]] as [string,string])]} />
      <Select label="Estado" value={status} onChange={v => {setStatus(v);setCursor(null)}} options={[['','Todos los estados'],['active','Activo'],['inactive','Inactivo']]} />
      <Select label="Origen" value={origin} onChange={v => {setOrigin(v);setCursor(null)}} options={[['','Todos los orígenes'],['company','Empresa'],['customer','Cliente']]} />
      
    </Toolbar>{res.error ? <div className="card-b"><Note kind="warn">No se pudo cargar: {errorText(res.error)} <button className="btn sm" onClick={res.reload}>Reintentar</button></Note></div> : res.loading && !res.data ? <Skeleton variant="table" rows={5}/> : !rows.length ? <EmptyState title="Sin proveedores" text="No hay proveedores que coincidan con los filtros."/> : <><DataTable columns={cols} rows={rows} rowKey={p => p.id} caption="Proveedores"/><div className="card-b" style={{display:'flex',justifyContent:'flex-end',gap:8}}><button className="btn sm" disabled={res.loading||!meta?.prev_cursor} onClick={()=>setCursor(meta?.prev_cursor??null)}>Anterior</button><button className="btn sm" disabled={res.loading||!meta?.next_cursor} onClick={()=>setCursor(meta?.next_cursor??null)}>Siguiente</button></div></>}</section>
    {form ? <ProviderForm provider={form === 'new' ? undefined : form} onClose={()=>setForm(null)} onSaved={()=>{setForm(null);refresh()}}/> : null}
    {detail ? <ProviderDetail provider={detail} can={can} toast={toast} onClose={()=>setDetail(null)} onChanged={refresh}/> : null}
  </>;
}

function ProviderForm({provider,onClose,onSaved}:{provider?:Provider;onClose:()=>void;onSaved:()=>void}) {
  const {toast}=useApp(); const [busy,setBusy]=useState(false); const [msg,setMsg]=useState('');
  const [code,S]=useState(provider?.code??''); const [name,N]=useState(provider?.name??''); const [type,T]=useState<ProviderType>(provider?.type??'hosting'); const [origin,O]=useState(provider?.origin??'company'); const [url,U]=useState(provider?.portal_url??''); const [currency,C]=useState(provider?.cost_currency??'USD'); const [status,A]=useState(provider?.status??'active'); const [customer,D]=useState(provider?.customer_id??''); const [notes,I]=useState(provider?.notes_internal??''); const [sla,L]=useState(provider?.sla_notes??'');
  const submit=async(e:FormEvent)=>{e.preventDefault();setBusy(true);setMsg('');const input:ProviderInput={code:code.trim(),name:name.trim(),type,origin,portal_url:url||null,cost_currency:currency,status,customer_id:origin==='customer'?(customer||null):null,notes_internal:notes||null,sla_notes:sla||null};try{if(provider)await providersApi.update(provider.id,provider.version,input);else await providersApi.create(input);toast(provider?'Proveedor actualizado':'Proveedor creado',name);onSaved()}catch(err){if(isProblem(err)&&err.status===409){setMsg(`${errorText(err)} Recargue la lista.`)}else setMsg(errorText(err))}finally{setBusy(false)}};
  return <Modal open wide bare onClose={onClose} title={provider?'Editar proveedor':'Nuevo proveedor'}><form className="modal-b" onSubmit={e=>void submit(e)}><div className="form-grid">
    <label className="field">Código*<input required className="input" value={code} onChange={e=>S(e.target.value)}/></label><label className="field">Nombre*<input required className="input" value={name} onChange={e=>N(e.target.value)}/></label>
    <label className="field">Tipo*<select className="select" value={type} onChange={e=>T(e.target.value as ProviderType)}>{types.map(t=><option key={t} value={t}>{PROVIDER_TYPE_LABEL[t]}</option>)}</select></label><label className="field">Origen<select className="select" value={origin} onChange={e=>O(e.target.value as 'company'|'customer')}><option value="company">Empresa</option><option value="customer">Cliente</option></select></label>
    <label className="field">Portal URL<input className="input" type="url" value={url} onChange={e=>U(e.target.value)}/></label><label className="field">Moneda de costo<input className="input" value={currency} onChange={e=>C(e.target.value)}/></label><label className="field">Estado<select className="select" value={status} onChange={e=>A(e.target.value as 'active'|'inactive')}><option value="active">Activo</option><option value="inactive">Inactivo</option></select></label>
    {origin==='customer'?<CustomerSearch value={customer} onChange={v=>D(v??'')}/>:null}<label className="field full">Notas internas<textarea className="input" value={notes} onChange={e=>I(e.target.value)}/></label><label className="field full">Notas SLA<textarea className="input" value={sla} onChange={e=>L(e.target.value)}/></label>
    </div><div className="err" role="alert">{msg}</div><div className="modal-f"><button type="button" className="btn" onClick={onClose}>Cancelar</button><button className="btn primary" disabled={busy}>{busy?'Guardando…':'Guardar'}</button></div></form></Modal>;
}

function ProviderDetail({provider,can,toast,onClose,onChanged}:{provider:Provider;can:(p:string)=>boolean;toast:(title:string,body?:string,kind?:'info'|'warn'|'err')=>void;onClose:()=>void;onChanged:()=>void}) {
  const {dialogs}=useApp();const [reload,setReload]=useState(0);const [form,setForm]=useState<ProviderAccount|null|'new'>(null);const [cursor,setCursor]=useState<string|null>(null);const res=useLoad(()=>can('providers.provider_account.view')?providersApi.accounts(provider.id,{cursor,size:25,sort:'label'}):Promise.resolve({data:[],meta:{next_cursor:null,prev_cursor:null,has_more:false,page_size:25},links:{next:null,prev:null}}), [provider.id,cursor,reload]);const rows=res.data?.data??[];const meta=res.data?.meta;
  const remove=(a:ProviderAccount)=>dialogs.confirm({title:'Eliminar cuenta',body:<p>¿Eliminar la cuenta {a.label}?</p>,okLabel:'Eliminar',onOk:async()=>{try{await providersApi.removeAccount(a.id,a.version);toast('Cuenta eliminada',a.label);setReload(x=>x+1)}catch(e){if(isProblem(e)&&e.status===409)setReload(x=>x+1);toast('No se pudo eliminar',errorText(e),'err')}}});
  const cols:Column<ProviderAccount>[]=[{key:'label',header:'Cuenta',className:'strong',render:a=>a.label},{key:'owner',header:'Titular',render:a=>a.owner==='customer'?'Cliente':'Empresa'},{key:'status',header:'Estado',render:a=><Chip kind={a.status==='active'?'ok':a.status==='suspended'?'warn':''}>{ACCOUNT_STATUS_LABEL[a.status]??a.status}</Chip>},{key:'cost',header:'Costo',render:a=>a.cost_minor==null?'—':`${a.cost_minor} ${a.cost_currency??provider.cost_currency}`},{key:'renewal',header:'Renovación',render:a=>fDate(a.renewal_date)},{key:'actions',header:'Acciones',align:'r',render:a=><>{can('providers.provider_account.update')?<button className="btn sm" onClick={()=>setForm(a)}>Editar</button>:null} {can('providers.provider_account.delete')?<button className="btn sm danger" onClick={()=>remove(a)}>Eliminar</button>:null}</>}];
  return <Modal open wide onClose={onClose} title={`${provider.name} · ${provider.code}`} sub={`${PROVIDER_TYPE_LABEL[provider.type]} · ${provider.origin==='customer'?'Cliente':'Empresa'} · ${PROVIDER_STATUS_LABEL[provider.status]??provider.status}`} footer={<button className="btn" onClick={onClose}>Cerrar</button>}><div className="kv"><div>Portal</div><div>{provider.portal_url??'—'}</div><div>Moneda</div><div>{provider.cost_currency}</div><div>Notas</div><div>{provider.notes_internal??'—'}</div></div><div className="card-h"><h3 className="sec">Cuentas</h3>{can('providers.provider_account.create')?<button className="btn sm primary" onClick={()=>setForm('new')}>Agregar cuenta</button>:null}</div>{res.error?<Note kind="warn">{errorText(res.error)}</Note>:res.loading&&!res.data?<Skeleton variant="table" rows={3}/>:rows.length?<DataTable columns={cols} rows={rows} rowKey={a=>a.id} caption="Cuentas del proveedor"/>:<EmptyState title="Sin cuentas" text="Este proveedor aún no tiene cuentas."/>}<div className="card-b" style={{display:'flex',justifyContent:'flex-end',gap:8}}><button className="btn sm" disabled={!meta?.prev_cursor} onClick={()=>setCursor(meta?.prev_cursor??null)}>Anterior</button><button className="btn sm" disabled={!meta?.next_cursor} onClick={()=>setCursor(meta?.next_cursor??null)}>Siguiente</button></div>{CONNECTED_TYPES.includes(provider.type)&&rows.length?<><div className="card-h"><h3 className="sec">Conexión</h3><span className="sub">Elija el conector, guarde las credenciales y pruebe o sincronice la conexión de cada cuenta.</span></div><div className="stack">{rows.map(a=><IntegrationCard key={a.id} account={a} providerType={provider.type}/>)}</div></>:null}{form?<AccountForm provider={provider} account={form==='new'?undefined:form} onClose={()=>setForm(null)} onSaved={()=>{setForm(null);setReload(x=>x+1);onChanged()}} toast={toast}/>:null}</Modal>;
}

function AccountForm({provider,account,onClose,onSaved,toast}:{provider:Provider;account?:ProviderAccount;onClose:()=>void;onSaved:()=>void;toast:(title:string,body?:string)=>void}) {
  const [label,L]=useState(account?.label??'');const [owner,O]=useState(account?.owner??'company');const [status,S]=useState(account?.status??'active');const [external,E]=useState(account?.external_account_id??'');const [renewal,R]=useState(account?.renewal_date?.slice(0,10)??'');const [cost,C]=useState(account?.cost_minor==null?'':String(account.cost_minor));const [currency,U]=useState(account?.cost_currency??provider.cost_currency);const [cycle,B]=useState(account?.billing_cycle??'');const [customer,D]=useState(account?.customer_id??'');const [msg,M]=useState('');const [busy,G]=useState(false);
  const submit=async(e:FormEvent)=>{e.preventDefault();G(true);const input:ProviderAccountInput={label:label.trim(),owner,status,external_account_id:external||null,renewal_date:renewal||null,cost_minor:cost===''?null:Number(cost),cost_currency:currency||null,billing_cycle:cycle||null,customer_id:customer||null};try{if(account)await providersApi.updateAccount(account.id,account.version,input);else await providersApi.createAccount(provider.id,input);toast(account?'Cuenta actualizada':'Cuenta creada',label);onSaved()}catch(err){if(isProblem(err)&&err.status===409)M(`${errorText(err)} Recargue la lista.`);else M(errorText(err))}finally{G(false)}};
  return <Modal open wide bare onClose={onClose} title={account?'Editar cuenta':'Nueva cuenta'}><form className="modal-b" onSubmit={e=>void submit(e)}><div className="form-grid"><label className="field">Etiqueta*<input required className="input" value={label} onChange={e=>L(e.target.value)}/></label><label className="field">Titular<select className="select" value={owner} onChange={e=>O(e.target.value as 'company'|'customer')}><option value="company">Empresa</option><option value="customer">Cliente</option></select></label><label className="field">Estado<select className="select" value={status} onChange={e=>S(e.target.value as 'active'|'suspended'|'closed')}><option value="active">Activa</option><option value="suspended">Suspendida</option><option value="closed">Cerrada</option></select></label><label className="field">ID cuenta externa<input className="input" value={external} onChange={e=>E(e.target.value)}/></label><label className="field">Renovación<input className="input" type="date" value={renewal} onChange={e=>R(e.target.value)}/></label><label className="field">Costo (en céntimos/centavos)<input className="input" type="number" step="1" value={cost} onChange={e=>C(e.target.value)}/></label><label className="field">Moneda<input className="input" value={currency} onChange={e=>U(e.target.value)}/></label><label className="field">Ciclo de facturación<input className="input" value={cycle} onChange={e=>B(e.target.value)}/></label><CustomerSearch value={customer} onChange={v=>D(v??'')}/></div><div className="err" role="alert">{msg}</div><div className="modal-f"><button type="button" className="btn" onClick={onClose}>Cancelar</button><button className="btn primary" disabled={busy}>Guardar</button></div></form></Modal>;
}

// Conexión de una cuenta de proveedor (antes vivía en «Servicios externos»): elegir
// conector, guardar credenciales (van cifradas a la Bóveda), probar y sincronizar.
function IntegrationCard({ account, providerType }: { account: ProviderAccount; providerType: string }) {
  const { toast } = useApp(); const can = useCan(); const canEdit = can('providers.provider_account.update');
  const isRegistrar = providerType === 'registrar';
  const canImport = can('domains.domain.create') && isRegistrar;
  const countNoun = COUNT_NOUN[providerType] ?? 'elementos';
  const [reload, setReload] = useState(0);
  const res = useLoad(() => providersApi.getIntegration(account.id), [account.id, reload]);
  const [info, setInfo] = useState<ProviderAccountIntegration | null>(null);
  const [connector, setConnector] = useState(''); const [enabled, setEnabled] = useState(false);
  const [creds, setCreds] = useState<Record<string, string>>({}); const [replacing, setReplacing] = useState(false);
  const [busy, setBusy] = useState<'' | 'save' | 'test' | 'sync' | 'import'>(''); const [msg, setMsg] = useState('');
  const [test, setTest] = useState<ProviderConnectionTest | null>(null); const [sync, setSync] = useState<ProviderSyncResult | null>(null);
  const apply = (r: ProviderAccountIntegration) => { setInfo(r); setConnector(r.data.connector ?? ''); setEnabled(r.data.connector_enabled); setCreds({}); setReplacing(false); };
  useEffect(() => { if (res.data) apply(res.data); }, [res.data]);

  if (res.error && !info) return <div className="card-b"><Note kind="warn">{account.label}: {errorText(res.error)} <button className="btn sm" onClick={res.reload}>Reintentar</button></Note></div>;
  if (!info) return <Skeleton variant="table" rows={2}/>;
  const a = info.data; const supported = info.meta.supported; const connectors = Object.keys(supported);
  const fields = connector ? supported[connector] ?? [] : [];
  const hasCreds = info.meta.has_credentials && connector === (a.connector ?? '');
  const showFields = !!connector && (!hasCreds || replacing);
  const filled = fields.every(f => (creds[f] ?? '').trim() !== '');
  const dirty = connector !== (a.connector ?? '') || enabled !== a.connector_enabled || (showFields && Object.values(creds).some(v => v !== ''));

  const save = async () => {
    setBusy('save'); setMsg('');
    try {
      const input: Parameters<typeof providersApi.putIntegration>[2] = { connector: connector || null, connector_enabled: enabled };
      if (showFields && filled) input.credentials = Object.fromEntries(fields.map(f => [f, creds[f].trim()]));
      apply(await providersApi.putIntegration(a.id, a.version, input));
      toast('Integración guardada', a.label);
    } catch (e) { if (isProblem(e) && e.status === 409) setReload(x => x + 1); setMsg(errorText(e)); } finally { setBusy(''); }
  };
  const run = async (kind: 'test' | 'sync') => {
    setBusy(kind); setMsg('');
    try {
      if (kind === 'test') setTest(await providersApi.testConnection(a.id)); else setSync(await providersApi.syncAccount(a.id));
      setReload(x => x + 1);
    } catch (e) { setMsg(errorText(e)); } finally { setBusy(''); }
  };

  const importDomains = async () => {
    setBusy('import'); setMsg('');
    try {
      const r = await domainsApi.importFromRegistrar(a.id);
      toast('Dominios importados', `${r.created} nuevos, ${r.skipped} ya existían${r.failed ? `, ${r.failed} con error` : ''}.`);
      setReload(x => x + 1);
    } catch (e) { setMsg(errorText(e)); } finally { setBusy(''); }
  };

  return <div className="card-b stack"><h4 className="sec">{a.label}</h4>
    {!canEdit ? <Note>Solo puede consultar esta integración; no tiene permiso para modificarla.</Note> : null}
    <div className="form-grid">
      <label className="field">Servicio conectado<Select label="Servicio conectado" value={connector} disabled={!canEdit || !!busy} onChange={v => { setConnector(v); setCreds({}); setReplacing(false); }} options={[['', 'Sin conectar'], ...connectors.map(c => [c, connLabel(c)] as [string, string])]}/></label>
      <div className="field">Conexión activa<Switch checked={enabled} onChange={setEnabled} label="Conexión activa" disabled={!canEdit || !!busy || !connector}/></div>
    </div>
    {connector ? <div className="stack">
      {hasCreds && !replacing ? <Note icon="shield">Credenciales guardadas. {canEdit ? <button className="btn sm" onClick={() => setReplacing(true)}>Reemplazar credenciales</button> : null}</Note> : null}
      {showFields ? <div className="form-grid">{fields.map(f => <label key={f} className="field">{FIELD_LABEL[f] ?? f}<input className="input" type={PLAIN.has(f) ? 'text' : 'password'} autoComplete="new-password" value={creds[f] ?? ''} disabled={!canEdit || !!busy} onChange={e => setCreds(c => ({ ...c, [f]: e.target.value }))}/></label>)}</div> : null}
      {showFields && !filled && Object.values(creds).some(v => v !== '') ? <Note kind="warn">Complete todos los campos para guardar las credenciales.</Note> : null}
    </div> : null}
    <div className="kv"><div>Última prueba</div><div>{fDateTime(a.last_tested_at)}</div><div>Última sincronización</div><div>{fDateTime(a.last_synced_at)}</div></div>
    {connector === 'own_einvoice' ? <Note icon="link">Avisos del SaaS a este sistema (webhook): <code className="mono">{`${window.location.origin}/api/v1/webhooks/einvoice?account=${a.id}`}</code></Note> : null}
    {providerType === 'einvoice' && enabled ? <Note>Con la conexión activa, los comprobantes de ese RUC se envían de verdad a SUNAT. Deje una sola conexión activa por RUC.</Note> : null}
    {test ? <Note kind={test.ok ? undefined : 'warn'} icon={test.ok ? 'check' : 'info'}>{test.ok ? `Conexión correcta${test.count != null ? ` (${test.count} ${countNoun})` : test.version ? ` (${test.version})` : ''}` : test.error || 'No se pudo conectar.'}</Note> : null}
    {sync ? <Note kind={sync.ok ? undefined : 'warn'}>{sync.ok ? `Sincronización lista: ${sync.domains ?? 0} dominios, ${sync.updated ?? 0} actualizados, ${sync.failed ?? 0} con error.` : sync.error || 'No se pudo sincronizar.'}</Note> : null}
    {msg ? <div className="err" role="alert">{msg}</div> : null}
    <div style={{ display: 'flex', gap: 8, flexWrap: 'wrap' }}>
      {canEdit ? <button className="btn primary" disabled={!!busy || !dirty || (showFields && Object.values(creds).some(v => v !== '') && !filled)} onClick={() => void save()}>{busy === 'save' ? 'Guardando…' : 'Guardar'}</button> : null}
      <button className="btn" disabled={!!busy || !a.connector || dirty} onClick={() => void run('test')}><Icon name="activity" size="sm"/> {busy === 'test' ? 'Probando…' : 'Probar conexión'}</button>
      {canEdit && isRegistrar ? <button className="btn" disabled={!!busy || !a.connector || !a.connector_enabled || dirty} onClick={() => void run('sync')}>{busy === 'sync' ? 'Sincronizando…' : 'Sincronizar'}</button> : null}
      {canImport ? <button className="btn" disabled={!!busy || !a.connector || !a.connector_enabled || dirty} onClick={() => void importDomains()}>{busy === 'import' ? 'Importando…' : 'Importar dominios del registrador'}</button> : null}
    </div>
  </div>;
}
