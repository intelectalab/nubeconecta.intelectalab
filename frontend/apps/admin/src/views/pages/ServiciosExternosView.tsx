import { useEffect, useState } from 'react';
import { isProblem, type Provider, type ProviderAccount, type ProviderAccountIntegration, type ProviderConnectionTest, type ProviderSyncResult } from '@hub/api';
import { useApp } from '../../app/context';
import type { ViewProps } from '../../app/routes';
import { Icon } from '../../components/Icon';
import { Chip, EmptyState, Note, PageHead, Select, Skeleton, Switch } from '../../components/ui';
import { errorText, fDateTime, useCan, useLoad } from './clientes/shared';
import { providersApi } from './proveedores/shared';
import { domainsApi } from './dominios/shared';

const CONNECTED_TYPES = ['registrar', 'hosting', 'cloud', 'server', 'payment', 'email', 'bulk_email', 'einvoice'];
const COUNT_NOUN: Record<string, string> = { registrar: 'dominios', hosting: 'cuentas', cloud: 'instancias', server: 'instancias', payment: 'pagos', email: 'correos', bulk_email: 'correos', einvoice: 'comprobantes' };
const CONNECTOR_LABEL: Record<string, string> = { namecheap: 'Namecheap', namesilo: 'NameSilo', whm: 'WHM / cPanel', contabo: 'Contabo', mercadopago: 'Mercado Pago', elastic_email: 'Elastic Email (SMTP)', sunat: 'SUNAT · emisión pendiente' };
const FIELD_LABEL: Record<string, string> = { api_user: 'Usuario de API', api_key: 'Clave de API (ApiKey)', username: 'Usuario', client_ip: 'IP autorizada', key: 'Clave de API', host: 'Host del panel (WHM)', token: 'Token de API', client_id: 'Client ID', client_secret: 'Client Secret', api_password: 'Contraseña de API', access_token: 'Token de acceso', webhook_secret: 'Clave secreta del webhook', password: 'Contraseña SMTP', ruc: 'RUC', sol_user: 'Usuario SOL', sol_password: 'Clave SOL' };
const connLabel = (c: string) => CONNECTOR_LABEL[c] ?? c;
const noList = { data: [] as ProviderAccount[], meta: { next_cursor: null, prev_cursor: null, has_more: false, page_size: 100 }, links: { next: null, prev: null } };

export default function ServiciosExternosView(_: ViewProps) {
  const can = useCan();
  const canView = can('providers.provider_account.view');
  const res = useLoad(() => providersApi.list({ size: 200, sort: 'name' }), []);
  const rows = (res.data?.data ?? []).filter(p => CONNECTED_TYPES.includes(p.type));
  return <><PageHead crumbs={[['Infraestructura', 'infra'], ['Servicios externos']]} title="Servicios externos" sub="Conecte sus cuentas de registradores, hosting (WHM/cPanel), servidores (Contabo), pagos (Mercado Pago), correo (Elastic Email) y facturación electrónica (SUNAT, emisión pendiente de activar) para probar la conexión y mantenerlas al día."/>
    {!canView ? <Note kind="warn">No tiene permiso para ver las cuentas de servicios externos.</Note> : res.error ? <Note kind="warn">No se pudo cargar: {errorText(res.error)} <button className="btn sm" onClick={res.reload}>Reintentar</button></Note>
      : res.loading && !res.data ? <Skeleton variant="table" rows={3}/>
      : !rows.length ? <EmptyState title="Sin servicios externos" text="Aún no hay proveedores de registrador, hosting o servidores. Créelos primero en Proveedores."/>
      : <div className="stack">{rows.map(p => <ProviderBlock key={p.id} provider={p}/>)}</div>}
  </>;
}

function ProviderBlock({ provider }: { provider: Provider }) {
  const res = useLoad(() => providersApi.accounts(provider.id, { size: 100, sort: 'label' }).catch(() => noList), [provider.id]);
  const accounts = res.data?.data ?? [];
  return <section className="card"><div className="card-h"><h3 className="sec">{provider.name}</h3><Chip kind={provider.status === 'active' ? 'ok' : ''}>{provider.status === 'active' ? 'Activo' : 'Inactivo'}</Chip></div>
    {res.error ? <div className="card-b"><Note kind="warn">{errorText(res.error)}</Note></div> : res.loading && !res.data ? <Skeleton variant="table" rows={2}/>
      : !accounts.length ? <EmptyState title="Sin cuentas" text="Este proveedor aún no tiene cuentas."/>
      : <div className="stack">{accounts.map(a => <IntegrationCard key={a.id} account={a} providerType={provider.type}/>)}</div>}
  </section>;
}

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
      {showFields ? <div className="form-grid">{fields.map(f => <label key={f} className="field">{FIELD_LABEL[f] ?? f}<input className="input" type="password" autoComplete="new-password" value={creds[f] ?? ''} disabled={!canEdit || !!busy} onChange={e => setCreds(c => ({ ...c, [f]: e.target.value }))}/></label>)}</div> : null}
      {showFields && !filled && Object.values(creds).some(v => v !== '') ? <Note kind="warn">Complete todos los campos para guardar las credenciales.</Note> : null}
    </div> : null}
    <div className="kv"><div>Última prueba</div><div>{fDateTime(a.last_tested_at)}</div><div>Última sincronización</div><div>{fDateTime(a.last_synced_at)}</div></div>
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
