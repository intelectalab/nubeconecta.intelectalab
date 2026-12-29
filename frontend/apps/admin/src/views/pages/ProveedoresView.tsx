import { useEffect, useMemo, useState, type FormEvent } from 'react';
import { useTranslation } from 'react-i18next';
import i18n from '../../i18n';
import type { TFunction } from 'i18next';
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

// Textos propios de la vista, co-ubicados en su espacio de nombres.
const NS = 'proveedores-view';
i18n.addResourceBundle('es', NS, {
  mpTitle: 'Cobro con tarjeta (Mercado Pago)',
  mpConnected: 'Conectado',
  mpDisconnected: 'Sin conectar',
  mpSandbox: 'En modo de prueba',
  mpProd: 'En producción',
  mpIntro: 'Conecta la cuenta de Mercado Pago de tu empresa para cobrar en línea. El dinero llega a tu cuenta.',
  mpHow: '¿Dónde saco estas credenciales?',
  mpHowText: 'Entra a tu panel de Mercado Pago → «Tus integraciones» → crea una aplicación → «Credenciales de producción». Copia el «Access Token». La «Clave secreta de webhook» está en la configuración de notificaciones (Webhooks) de esa aplicación.',
  mpToken: 'Token de acceso (Access Token)',
  mpSecret: 'Clave secreta del webhook',
  mpConnect: 'Conectar y probar',
  mpConnecting: 'Probando…',
  mpOk: 'Mercado Pago quedó conectado.',
  mpFail: 'No se pudo conectar',
  mpReconnect: 'Cambiar credenciales',
  mpTested: 'Última prueba',
  eiTitle: 'Facturación electrónica',
  eiConnected: 'Conectada',
  eiDisconnected: 'Sin conectar',
  eiIntro: 'Conecta tu proveedor de comprobantes para emitir boletas y facturas electrónicas válidas ante SUNAT. Recomendamos Nubefact por su facilidad.',
  eiProvider: 'Proveedor',
  eiHow: '¿Dónde saco estos datos?',
  eiHowText: 'Con Nubefact: entra a tu cuenta → «Mi cuenta» → «Ruta y Token». Copia la «URL» de tu cuenta y el «Token». Antes de conectar, asegúrate de haber registrado tu RUC en «Datos fiscales y de cobro».',
  eiConnect: 'Conectar y probar',
  eiConnecting: 'Probando…',
  eiOk: 'La facturación electrónica quedó conectada.',
  eiFail: 'No se pudo conectar',
  eiReconnect: 'Cambiar credenciales',
  eiTested: 'Última prueba',
  ei_nubefact: 'Nubefact (recomendado)',
  ei_own_einvoice: 'Mi propio emisor (API)',
  ei_sunat: 'SUNAT (clave SOL)',
  f_ruc: 'RUC',
  f_route_url: 'URL de tu cuenta Nubefact',
  f_token: 'Token',
  f_base_url: 'URL base del API',
  f_api_key: 'Clave de API',
  f_webhook_secret: 'Clave del webhook',
  f_sol_user: 'Usuario SOL',
  f_sol_password: 'Clave SOL',
  noun_registrar: 'dominios',
  noun_hosting: 'cuentas',
  noun_cloud: 'instancias',
  noun_server: 'instancias',
  noun_payment: 'pagos',
  noun_email: 'correos',
  noun_bulk_email: 'correos',
  noun_einvoice: 'comprobantes',
  noun_default: 'elementos',
  connector_sunat: 'SUNAT · emisión pendiente',
  connector_own_einvoice: 'SaaS de facturación propio',
  connector_simulated_registrar: 'Registrador simulado (solo pruebas)',
  field_route_url: 'Ruta de Nubefact (empieza con https://)',
  field_base_url: 'Dirección del SaaS (empieza con https://)',
  field_api_user: 'Usuario de API',
  field_api_key: 'Clave de API (ApiKey)',
  field_username: 'Usuario',
  field_client_ip: 'IP autorizada',
  field_key: 'Clave de API',
  field_host: 'Host del panel (WHM)',
  field_token: 'Token de API',
  field_client_id: 'Client ID',
  field_client_secret: 'Client Secret',
  field_api_password: 'Contraseña de API',
  field_access_token: 'Token de acceso',
  field_webhook_secret: 'Clave secreta del webhook',
  field_password: 'Contraseña SMTP',
  field_ruc: 'RUC del emisor',
  field_sol_user: 'Usuario SOL',
  field_sol_password: 'Clave SOL',
  account_active: 'Activa',
  account_suspended: 'Suspendida',
  account_closed: 'Cerrada',
  active: 'Activo',
  inactive: 'Inactivo',
  type_hosting: 'Hosting',
  type_server: 'Servidor',
  type_cloud: 'Cloud',
  type_registrar: 'Registrador',
  type_email: 'Correo',
  type_ssl: 'SSL',
  type_cdn: 'CDN',
  type_bulk_email: 'Email masivo',
  type_payment: 'Pagos',
  type_einvoice: 'Facturación electrónica',
  type_saas: 'SaaS',
  type_dns: 'DNS',
  type_ai: 'IA',
  type_other: 'Otro',
  deleteProvider: 'Eliminar proveedor',
  confirmDeleteProvider: '¿Eliminar {{name}}?',
  delete: 'Eliminar',
  providerDeleted: 'Proveedor eliminado',
  deleteFailed: 'No se pudo eliminar',
  code: 'Código',
  provider: 'Proveedor',
  type: 'Tipo',
  origin: 'Origen',
  customer: 'Cliente',
  company: 'Empresa',
  status: 'Estado',
  currency: 'Moneda',
  actions: 'Acciones',
  edit: 'Editar',
  crumb: 'Infraestructura',
  providers: 'Proveedores',
  sub: 'Proveedores externos, sus cuentas y la conexión de cada cuenta (registrador, hosting, servidores, pagos, correo y facturación electrónica).',
  newProvider: 'Nuevo proveedor',
  activePlural: 'Activos',
  inactivePlural: 'Inactivos',
  fromCustomers: 'De clientes',
  loading: 'Cargando…',
  onPage: '{{n}} en esta página',
  searchLabel: 'Buscar proveedores',
  searchPh: 'Buscar…',
  allTypes: 'Todos los tipos',
  allStatuses: 'Todos los estados',
  allOrigins: 'Todos los orígenes',
  loadError: 'No se pudo cargar:',
  retry: 'Reintentar',
  empty: 'Sin proveedores',
  emptyText: 'No hay proveedores que coincidan con los filtros.',
  prev: 'Anterior',
  next: 'Siguiente',
  providerUpdated: 'Proveedor actualizado',
  providerCreated: 'Proveedor creado',
  reloadList: 'Recargue la lista.',
  editProvider: 'Editar proveedor',
  name: 'Nombre',
  portalUrl: 'Portal URL',
  costCurrency: 'Moneda de costo',
  internalNotes: 'Notas internas',
  slaNotes: 'Notas SLA',
  notes: 'Notas',
  cancel: 'Cancelar',
  saving: 'Guardando…',
  save: 'Guardar',
  deleteAccount: 'Eliminar cuenta',
  confirmDeleteAccount: '¿Eliminar la cuenta {{label}}?',
  accountDeleted: 'Cuenta eliminada',
  account: 'Cuenta',
  holder: 'Titular',
  cost: 'Costo',
  renewal: 'Renovación',
  close: 'Cerrar',
  portal: 'Portal',
  accounts: 'Cuentas',
  addAccount: 'Agregar cuenta',
  accountsCaption: 'Cuentas del proveedor',
  noAccounts: 'Sin cuentas',
  noAccountsText: 'Este proveedor aún no tiene cuentas.',
  connection: 'Conexión',
  connectionHint: 'Elija el conector, guarde las credenciales y pruebe o sincronice la conexión de cada cuenta.',
  accountUpdated: 'Cuenta actualizada',
  accountCreated: 'Cuenta creada',
  editAccount: 'Editar cuenta',
  newAccount: 'Nueva cuenta',
  label: 'Etiqueta',
  externalId: 'ID cuenta externa',
  costMinor: 'Costo (en céntimos/centavos)',
  billingCycle: 'Ciclo de facturación',
  integrationSaved: 'Integración guardada',
  imported: 'Dominios importados',
  importedText: '{{created}} nuevos, {{skipped}} ya existían.',
  importedFailed: '{{created}} nuevos, {{skipped}} ya existían, {{failed}} con error.',
  readOnly: 'Solo puede consultar esta integración; no tiene permiso para modificarla.',
  service: 'Servicio conectado',
  notConnected: 'Sin conectar',
  activeConnection: 'Conexión activa',
  credsSaved: 'Credenciales guardadas.',
  replaceCreds: 'Reemplazar credenciales',
  fillAll: 'Complete todos los campos para guardar las credenciales.',
  lastTest: 'Última prueba',
  lastSync: 'Última sincronización',
  webhook: 'Avisos del SaaS a este sistema (webhook):',
  sunatLive: 'Con la conexión activa, los comprobantes de ese RUC se envían de verdad a SUNAT. Deje una sola conexión activa por RUC.',
  testOk: 'Conexión correcta',
  testOkCount: 'Conexión correcta ({{count}} {{noun}})',
  testOkVersion: 'Conexión correcta ({{version}})',
  connectFailed: 'No se pudo conectar.',
  syncOk: 'Sincronización lista: {{domains}} dominios, {{updated}} actualizados, {{failed}} con error.',
  syncFailed: 'No se pudo sincronizar.',
  testing: 'Probando…',
  test: 'Probar conexión',
  syncing: 'Sincronizando…',
  sync: 'Sincronizar',
  importing: 'Importando…',
  importDomains: 'Importar dominios del registrador',
}, true, true);
i18n.addResourceBundle('en', NS, {
  mpTitle: 'Card payments (Mercado Pago)',
  mpConnected: 'Connected',
  mpDisconnected: 'Not connected',
  mpSandbox: 'In test mode',
  mpProd: 'In production',
  mpIntro: 'Connect your company\u2019s Mercado Pago account to charge online. The money arrives in your account.',
  mpHow: 'Where do I get these credentials?',
  mpHowText: 'Go to your Mercado Pago panel → "Your integrations" → create an application → "Production credentials". Copy the "Access Token". The "Webhook secret" is in that application\u2019s notifications (Webhooks) settings.',
  mpToken: 'Access token',
  mpSecret: 'Webhook secret',
  mpConnect: 'Connect and test',
  mpConnecting: 'Testing…',
  mpOk: 'Mercado Pago is now connected.',
  mpFail: 'Could not connect',
  mpReconnect: 'Change credentials',
  mpTested: 'Last test',
  eiTitle: 'Electronic invoicing',
  eiConnected: 'Connected',
  eiDisconnected: 'Not connected',
  eiIntro: 'Connect your e-invoicing provider to issue SUNAT-valid receipts and invoices. We recommend Nubefact for its simplicity.',
  eiProvider: 'Provider',
  eiHow: 'Where do I get these details?',
  eiHowText: 'With Nubefact: go to your account → "My account" → "Route and Token". Copy your account "URL" and the "Token". Before connecting, make sure you registered your RUC under "Tax and billing data".',
  eiConnect: 'Connect and test',
  eiConnecting: 'Testing…',
  eiOk: 'Electronic invoicing is now connected.',
  eiFail: 'Could not connect',
  eiReconnect: 'Change credentials',
  eiTested: 'Last test',
  ei_nubefact: 'Nubefact (recommended)',
  ei_own_einvoice: 'My own issuer (API)',
  ei_sunat: 'SUNAT (SOL password)',
  f_ruc: 'Tax ID (RUC)',
  f_route_url: 'Your Nubefact account URL',
  f_token: 'Token',
  f_base_url: 'API base URL',
  f_api_key: 'API key',
  f_webhook_secret: 'Webhook secret',
  f_sol_user: 'SOL user',
  f_sol_password: 'SOL password',
  noun_registrar: 'domains',
  noun_hosting: 'accounts',
  noun_cloud: 'instances',
  noun_server: 'instances',
  noun_payment: 'payments',
  noun_email: 'emails',
  noun_bulk_email: 'emails',
  noun_einvoice: 'documents',
  noun_default: 'items',
  connector_sunat: 'SUNAT · issuing pending',
  connector_own_einvoice: 'Own invoicing SaaS',
  connector_simulated_registrar: 'Simulated registrar (testing only)',
  field_route_url: 'Nubefact route (starts with https://)',
  field_base_url: 'SaaS address (starts with https://)',
  field_api_user: 'API user',
  field_api_key: 'API key (ApiKey)',
  field_username: 'Username',
  field_client_ip: 'Authorized IP',
  field_key: 'API key',
  field_host: 'Panel host (WHM)',
  field_token: 'API token',
  field_client_id: 'Client ID',
  field_client_secret: 'Client Secret',
  field_api_password: 'API password',
  field_access_token: 'Access token',
  field_webhook_secret: 'Webhook secret key',
  field_password: 'SMTP password',
  field_ruc: 'Issuer RUC',
  field_sol_user: 'SOL user',
  field_sol_password: 'SOL password',
  account_active: 'Active',
  account_suspended: 'Suspended',
  account_closed: 'Closed',
  active: 'Active',
  inactive: 'Inactive',
  type_hosting: 'Hosting',
  type_server: 'Server',
  type_cloud: 'Cloud',
  type_registrar: 'Registrar',
  type_email: 'Email',
  type_ssl: 'SSL',
  type_cdn: 'CDN',
  type_bulk_email: 'Bulk email',
  type_payment: 'Payments',
  type_einvoice: 'Electronic invoicing',
  type_saas: 'SaaS',
  type_dns: 'DNS',
  type_ai: 'AI',
  type_other: 'Other',
  deleteProvider: 'Delete provider',
  confirmDeleteProvider: 'Delete {{name}}?',
  delete: 'Delete',
  providerDeleted: 'Provider deleted',
  deleteFailed: 'Could not delete',
  code: 'Code',
  provider: 'Provider',
  type: 'Type',
  origin: 'Origin',
  customer: 'Customer',
  company: 'Company',
  status: 'Status',
  currency: 'Currency',
  actions: 'Actions',
  edit: 'Edit',
  crumb: 'Infrastructure',
  providers: 'Providers',
  sub: 'External providers, their accounts and each account connection (registrar, hosting, servers, payments, email and electronic invoicing).',
  newProvider: 'New provider',
  activePlural: 'Active',
  inactivePlural: 'Inactive',
  fromCustomers: 'From customers',
  loading: 'Loading…',
  onPage: '{{n}} on this page',
  searchLabel: 'Search providers',
  searchPh: 'Search…',
  allTypes: 'All types',
  allStatuses: 'All statuses',
  allOrigins: 'All origins',
  loadError: 'Could not load:',
  retry: 'Retry',
  empty: 'No providers',
  emptyText: 'No providers match the filters.',
  prev: 'Previous',
  next: 'Next',
  providerUpdated: 'Provider updated',
  providerCreated: 'Provider created',
  reloadList: 'Reload the list.',
  editProvider: 'Edit provider',
  name: 'Name',
  portalUrl: 'Portal URL',
  costCurrency: 'Cost currency',
  internalNotes: 'Internal notes',
  slaNotes: 'SLA notes',
  notes: 'Notes',
  cancel: 'Cancel',
  saving: 'Saving…',
  save: 'Save',
  deleteAccount: 'Delete account',
  confirmDeleteAccount: 'Delete account {{label}}?',
  accountDeleted: 'Account deleted',
  account: 'Account',
  holder: 'Holder',
  cost: 'Cost',
  renewal: 'Renewal',
  close: 'Close',
  portal: 'Portal',
  accounts: 'Accounts',
  addAccount: 'Add account',
  accountsCaption: 'Provider accounts',
  noAccounts: 'No accounts',
  noAccountsText: 'This provider has no accounts yet.',
  connection: 'Connection',
  connectionHint: 'Choose the connector, save the credentials and test or sync each account connection.',
  accountUpdated: 'Account updated',
  accountCreated: 'Account created',
  editAccount: 'Edit account',
  newAccount: 'New account',
  label: 'Label',
  externalId: 'External account ID',
  costMinor: 'Cost (in cents)',
  billingCycle: 'Billing cycle',
  integrationSaved: 'Integration saved',
  imported: 'Domains imported',
  importedText: '{{created}} new, {{skipped}} already existed.',
  importedFailed: '{{created}} new, {{skipped}} already existed, {{failed}} failed.',
  readOnly: 'You can only view this integration; you do not have permission to change it.',
  service: 'Connected service',
  notConnected: 'Not connected',
  activeConnection: 'Active connection',
  credsSaved: 'Credentials saved.',
  replaceCreds: 'Replace credentials',
  fillAll: 'Fill in all the fields to save the credentials.',
  lastTest: 'Last test',
  lastSync: 'Last sync',
  webhook: 'SaaS notifications to this system (webhook):',
  sunatLive: 'With the connection active, documents for that RUC are really sent to SUNAT. Keep only one active connection per RUC.',
  testOk: 'Connection successful',
  testOkCount: 'Connection successful ({{count}} {{noun}})',
  testOkVersion: 'Connection successful ({{version}})',
  connectFailed: 'Could not connect.',
  syncOk: 'Sync complete: {{domains}} domains, {{updated}} updated, {{failed}} failed.',
  syncFailed: 'Could not sync.',
  testing: 'Testing…',
  test: 'Test connection',
  syncing: 'Syncing…',
  sync: 'Sync',
  importing: 'Importing…',
  importDomains: 'Import domains from registrar',
}, true, true);

// Tipos de proveedor que admiten un conector (se puede probar/sincronizar la conexión).
const CONNECTED_TYPES = ['registrar', 'hosting', 'cloud', 'server', 'payment', 'email', 'bulk_email', 'einvoice'];
const CONNECTOR_LABEL: Record<string, string> = { namecheap: 'Namecheap', namesilo: 'NameSilo', whm: 'WHM / cPanel', contabo: 'Contabo', mercadopago: 'Mercado Pago', elastic_email: 'Elastic Email (SMTP)', nubefact: 'Nubefact' };
/** Conectores cuyo nombre se traduce (el resto son marcas). */
const TRANSLATED_CONNECTORS = new Set(['sunat', 'own_einvoice', 'simulated_registrar']);
/** Datos que no son secretos: se escriben a la vista para evitar errores. */
const PLAIN = new Set(['ruc', 'route_url', 'base_url']);
const connLabel = (t: TFunction, c: string) => (TRANSLATED_CONNECTORS.has(c) ? t(`connector_${c}`) : (CONNECTOR_LABEL[c] ?? c));
const types = Object.keys(PROVIDER_TYPE_LABEL) as ProviderType[];
const PER = 25;
/**
 * Conexión guiada de Mercado Pago (historia 554): el inquilino pega su token y su clave
 * de webhook en un solo paso; el sistema prueba y habilita la pasarela. Es a lo que lleva
 * el paso «cobro» del asistente «Activa tu tienda». Reusa providers.provider_account.*.
 */
function CardGatewayCard() {
  const { t } = useTranslation(NS);
  const { toast } = useApp();
  const st = useLoad(() => providersApi.cardGateway.status(), []);
  const [open, setOpen] = useState(false);
  const [howOpen, setHowOpen] = useState(false);
  const [token, setToken] = useState('');
  const [secret, setSecret] = useState('');
  const [busy, setBusy] = useState(false);
  const [err, setErr] = useState('');

  if (st.loading) return <section className="card" style={{ marginBottom: 14 }}><div className="card-b"><Skeleton variant="table" rows={2} /></div></section>;
  const s = st.data;
  const connected = !!s?.connected;

  const submit = async (e: FormEvent) => {
    e.preventDefault();
    setBusy(true); setErr('');
    try {
      const r = await providersApi.cardGateway.connect(token.trim(), secret.trim());
      if (r.connected) { toast(t('mpOk')); setOpen(false); setToken(''); setSecret(''); st.reload(); }
      else setErr(r.test?.error || t('mpFail'));
    } catch (e2) { setErr(errorText(e2)); }
    finally { setBusy(false); }
  };

  return (
    <section className="card" style={{ marginBottom: 14, borderLeft: `4px solid ${connected ? 'var(--ok, #16a34a)' : 'var(--brand, #2563eb)'}` }}>
      <div className="card-h" style={{ display: 'flex', alignItems: 'center', gap: 10, flexWrap: 'wrap' }}>
        <span style={{ fontWeight: 700 }}><Icon name="card" size="sm" /> {t('mpTitle')}</span>
        <Chip kind={connected ? 'ok' : 'warn'}>{connected ? t('mpConnected') : t('mpDisconnected')}</Chip>
        {s ? <span className="sub">{s.sandbox ? t('mpSandbox') : t('mpProd')}</span> : null}
      </div>
      <div className="card-b" style={{ display: 'grid', gap: 10 }}>
        <div className="muted sm">{t('mpIntro')}</div>
        {connected && !open ? (
          <div style={{ display: 'flex', gap: 8, alignItems: 'center', flexWrap: 'wrap' }}>
            {s?.last_tested_at ? <span className="sub">{t('mpTested')}: {fDateTime(s.last_tested_at)}</span> : null}
            <button type="button" className="btn sm" onClick={() => setOpen(true)}>{t('mpReconnect')}</button>
          </div>
        ) : (
          <form onSubmit={submit} style={{ display: 'grid', gap: 10, maxWidth: 560 }}>
            <button type="button" className="btn sm" onClick={() => setHowOpen((v) => !v)} aria-expanded={howOpen}><Icon name={howOpen ? 'cu' : 'cd'} size="sm" /> {t('mpHow')}</button>
            {howOpen ? <div className="muted sm">{t('mpHowText')}</div> : null}
            <label style={{ display: 'grid', gap: 4 }}><span className="sub">{t('mpToken')}</span><input className="input" value={token} onChange={(e) => setToken(e.target.value)} autoComplete="off" required /></label>
            <label style={{ display: 'grid', gap: 4 }}><span className="sub">{t('mpSecret')}</span><input className="input" value={secret} onChange={(e) => setSecret(e.target.value)} autoComplete="off" required /></label>
            {err ? <Note kind="warn" role="alert">{t('mpFail')}: {err}</Note> : null}
            <div style={{ display: 'flex', gap: 8 }}>
              <button type="submit" className="btn primary" disabled={busy || !token.trim() || !secret.trim()}>{busy ? t('mpConnecting') : t('mpConnect')}</button>
              {connected ? <button type="button" className="btn" onClick={() => setOpen(false)} disabled={busy}>{t('close')}</button> : null}
            </div>
          </form>
        )}
      </div>
    </section>
  );
}

function EInvoiceCard() {
  const { t } = useTranslation(NS);
  const { toast } = useApp();
  const st = useLoad(() => providersApi.eInvoice.status(), []);
  const [open, setOpen] = useState(false);
  const [howOpen, setHowOpen] = useState(false);
  const [connector, setConnector] = useState('nubefact');
  const [vals, setVals] = useState<Record<string, string>>({});
  const [busy, setBusy] = useState(false);
  const [err, setErr] = useState('');

  if (st.loading) return <section className="card" style={{ marginBottom: 14 }}><div className="card-b"><Skeleton variant="table" rows={2} /></div></section>;
  const s = st.data?.data;
  const meta = st.data?.meta;
  const connected = !!s?.connected;
  const connectors = meta?.connectors ?? ['nubefact', 'own_einvoice', 'sunat'];
  const fields = meta?.fields?.[connector] ?? ['ruc', 'route_url', 'token'];
  const allFilled = fields.every((f) => (vals[f] ?? '').trim() !== '');

  const submit = async (e: FormEvent) => {
    e.preventDefault();
    setBusy(true); setErr('');
    try {
      const payload: Record<string, string> = {};
      fields.forEach((f) => { payload[f] = (vals[f] ?? '').trim(); });
      const r = await providersApi.eInvoice.connect(connector, payload);
      if (r.connected) { toast(t('eiOk')); setOpen(false); setVals({}); st.reload(); }
      else setErr(r.test?.error || t('eiFail'));
    } catch (e2) { setErr(errorText(e2)); }
    finally { setBusy(false); }
  };

  return (
    <section className="card" style={{ marginBottom: 14, borderLeft: `4px solid ${connected ? 'var(--ok, #16a34a)' : 'var(--brand, #2563eb)'}` }}>
      <div className="card-h" style={{ display: 'flex', alignItems: 'center', gap: 10, flexWrap: 'wrap' }}>
        <span style={{ fontWeight: 700 }}><Icon name="doc" size="sm" /> {t('eiTitle')}</span>
        <Chip kind={connected ? 'ok' : 'warn'}>{connected ? t('eiConnected') : t('eiDisconnected')}</Chip>
        {connected && s?.connector ? <span className="sub">{t(`ei_${s.connector}`)}</span> : null}
      </div>
      <div className="card-b" style={{ display: 'grid', gap: 10 }}>
        <div className="muted sm">{t('eiIntro')}</div>
        {connected && !open ? (
          <div style={{ display: 'flex', gap: 8, alignItems: 'center', flexWrap: 'wrap' }}>
            {s?.last_tested_at ? <span className="sub">{t('eiTested')}: {fDateTime(s.last_tested_at)}</span> : null}
            <button type="button" className="btn sm" onClick={() => setOpen(true)}>{t('eiReconnect')}</button>
          </div>
        ) : (
          <form onSubmit={submit} style={{ display: 'grid', gap: 10, maxWidth: 560 }}>
            <label style={{ display: 'grid', gap: 4 }}><span className="sub">{t('eiProvider')}</span>
              <select className="select" value={connector} onChange={(e) => { setConnector(e.target.value); setVals({}); }}>
                {connectors.map((c) => <option key={c} value={c}>{t(`ei_${c}`)}</option>)}
              </select>
            </label>
            <button type="button" className="btn sm" onClick={() => setHowOpen((v) => !v)} aria-expanded={howOpen}><Icon name={howOpen ? 'cu' : 'cd'} size="sm" /> {t('eiHow')}</button>
            {howOpen ? <div className="muted sm">{t('eiHowText')}</div> : null}
            {fields.map((f) => (
              <label key={f} style={{ display: 'grid', gap: 4 }}><span className="sub">{t(`f_${f}`)}</span>
                <input className="input" value={vals[f] ?? ''} onChange={(e) => setVals((v) => ({ ...v, [f]: e.target.value }))} autoComplete="off" required />
              </label>
            ))}
            {err ? <Note kind="warn" role="alert">{t('eiFail')}: {err}</Note> : null}
            <div style={{ display: 'flex', gap: 8 }}>
              <button type="submit" className="btn primary" disabled={busy || !allFilled}>{busy ? t('eiConnecting') : t('eiConnect')}</button>
              {connected ? <button type="button" className="btn" onClick={() => setOpen(false)} disabled={busy}>{t('close')}</button> : null}
            </div>
          </form>
        )}
      </div>
    </section>
  );
}

export default function ProveedoresView({ param }: ViewProps) {
  const { toast, dialogs } = useApp(); const can = useCan(); const { t } = useTranslation(NS);
  const [type, setType] = useState(''); const [status, setStatus] = useState(''); const [origin, setOrigin] = useState(''); const [q, setQ] = useState('');
  const [cursor, setCursor] = useState<string | null>(null); const [reload, setReload] = useState(0); const [form, setForm] = useState<Provider | null | 'new'>(null); const [detail, setDetail] = useState<Provider | null>(null);
  // Un token f~ (de un tile) aplica los filtros de estado/origen.
  useEffect(() => { const f = parseFilterParam(param); if (!f) return; setStatus(f.status ?? ''); setOrigin(f.origin ?? ''); setCursor(null); }, [param]);
  const filter = useMemo(() => ({ type: type as ProviderType | '', status: status as 'active' | 'inactive' | '', origin: origin as 'company' | 'customer' | '' }), [type, status, origin]);
  const res = useLoad(() => providersApi.list({ filter, q: q || undefined, cursor, size: PER, sort: 'name' }), [filter, q, cursor, reload]);
  const summary = useLoad(() => providersApi.summary(), [reload]);
  const s = summary.data;
  const rows = res.data?.data ?? []; const meta = res.data?.meta; const refresh = () => setReload(x => x + 1);
  const remove = (p: Provider) => dialogs.confirm({ title: t('deleteProvider'), body: <p>{t('confirmDeleteProvider', { name: p.name })}</p>, okLabel: t('delete'), onOk: async () => { try { await providersApi.remove(p.id, p.version); toast(t('providerDeleted'), p.name); refresh(); } catch (e) { if (isProblem(e) && e.status === 409) refresh(); toast(t('deleteFailed'), errorText(e), 'err'); } } });
  const cols: Column<Provider>[] = [
    { key: 'code', header: t('code'), className: 'mono nw', render: p => p.code },
    { key: 'name', header: t('provider'), className: 'strong', render: p => <button className="rowlink" onClick={() => setDetail(p)}>{p.name}</button> },
    { key: 'type', header: t('type'), render: p => t(`type_${p.type}`) }, { key: 'origin', header: t('origin'), render: p => p.origin === 'customer' ? `${t('customer')}${p.customer?.name ? ` · ${p.customer.name}` : ''}` : t('company') },
    { key: 'status', header: t('status'), render: p => <Chip kind={PROVIDER_STATUS_CHIP[p.status]}>{p.status === 'active' ? t('active') : t('inactive')}</Chip> },
    { key: 'cost_currency', header: t('currency'), render: p => p.cost_currency },
    { key: 'actions', header: t('actions'), align: 'r', render: p => <span className="nw">{can('providers.provider.update') ? <button className="btn sm" onClick={() => setForm(p)}>{t('edit')}</button> : null} {can('providers.provider.delete') ? <button className="btn sm danger" onClick={() => remove(p)}>{t('delete')}</button> : null}</span> },
  ];
  return <><PageHead crumbs={[[ t('crumb'), 'infra' ], [t('providers')]]} title={t('providers')} sub={t('sub')} actions={can('providers.provider.create') ? <button className="btn primary" onClick={() => setForm('new')}><Icon name="plus" size="sm"/> {t('newProvider')}</button> : null}/>
    {can('providers.provider_account.update') ? <CardGatewayCard /> : null}
    {can('providers.provider_account.update') ? <EInvoiceCard /> : null}
    {s ? <StatLine items={[
      { label: t('providers'), value: s.total, to: 'proveedores', param: filterParam({}) },
      { label: t('activePlural'), value: s.active, tone: 'ok', to: 'proveedores', param: filterParam({ status: 'active' }) },
      { label: t('inactivePlural'), value: s.inactive, to: 'proveedores', param: filterParam({ status: 'inactive' }) },
      { label: t('fromCustomers'), value: s.customer_origin, tone: 'info', to: 'proveedores', param: filterParam({ origin: 'customer' }) },
    ]} /> : null}
    <section className="card"><Toolbar count={res.loading ? t('loading') : t('onPage', { n: `${rows.length}${meta?.has_more ? '+' : ''}` })}><SearchBox label={t('searchLabel')} placeholder={t('searchPh')} value={q} onChange={(v) => {setQ(v);setCursor(null)}} />
      <Select label={t('type')} value={type} onChange={v => {setType(v);setCursor(null)}} options={[['',t('allTypes')], ...types.map(ty => [ty, t(`type_${ty}`)] as [string,string])]} />
      <Select label={t('status')} value={status} onChange={v => {setStatus(v);setCursor(null)}} options={[['',t('allStatuses')],['active',t('active')],['inactive',t('inactive')]]} />
      <Select label={t('origin')} value={origin} onChange={v => {setOrigin(v);setCursor(null)}} options={[['',t('allOrigins')],['company',t('company')],['customer',t('customer')]]} />
      
    </Toolbar>{res.error ? <div className="card-b"><Note kind="warn">{t('loadError')} {errorText(res.error)} <button className="btn sm" onClick={res.reload}>{t('retry')}</button></Note></div> : res.loading && !res.data ? <Skeleton variant="table" rows={5}/> : !rows.length ? <EmptyState title={t('empty')} text={t('emptyText')}/> : <><DataTable columns={cols} rows={rows} rowKey={p => p.id} caption={t('providers')}/><div className="card-b" style={{display:'flex',justifyContent:'flex-end',gap:8}}><button className="btn sm" disabled={res.loading||!meta?.prev_cursor} onClick={()=>setCursor(meta?.prev_cursor??null)}>{t('prev')}</button><button className="btn sm" disabled={res.loading||!meta?.next_cursor} onClick={()=>setCursor(meta?.next_cursor??null)}>{t('next')}</button></div></>}</section>
    {form ? <ProviderForm provider={form === 'new' ? undefined : form} onClose={()=>setForm(null)} onSaved={()=>{setForm(null);refresh()}}/> : null}
    {detail ? <ProviderDetail provider={detail} can={can} toast={toast} onClose={()=>setDetail(null)} onChanged={refresh}/> : null}
  </>;
}

function ProviderForm({provider,onClose,onSaved}:{provider?:Provider;onClose:()=>void;onSaved:()=>void}) {
  const {toast}=useApp(); const {t}=useTranslation(NS); const [busy,setBusy]=useState(false); const [msg,setMsg]=useState('');
  const [code,S]=useState(provider?.code??''); const [name,N]=useState(provider?.name??''); const [type,T]=useState<ProviderType>(provider?.type??'hosting'); const [origin,O]=useState(provider?.origin??'company'); const [url,U]=useState(provider?.portal_url??''); const [currency,C]=useState(provider?.cost_currency??'USD'); const [status,A]=useState(provider?.status??'active'); const [customer,D]=useState(provider?.customer_id??''); const [notes,I]=useState(provider?.notes_internal??''); const [sla,L]=useState(provider?.sla_notes??'');
  const submit=async(e:FormEvent)=>{e.preventDefault();setBusy(true);setMsg('');const input:ProviderInput={code:code.trim(),name:name.trim(),type,origin,portal_url:url||null,cost_currency:currency,status,customer_id:origin==='customer'?(customer||null):null,notes_internal:notes||null,sla_notes:sla||null};try{if(provider)await providersApi.update(provider.id,provider.version,input);else await providersApi.create(input);toast(provider?t('providerUpdated'):t('providerCreated'),name);onSaved()}catch(err){if(isProblem(err)&&err.status===409){setMsg(`${errorText(err)} ${t('reloadList')}`)}else setMsg(errorText(err))}finally{setBusy(false)}};
  return <Modal open wide bare onClose={onClose} title={provider?t('editProvider'):t('newProvider')}><form className="modal-b" onSubmit={e=>void submit(e)}><div className="form-grid">
    <label className="field">{t('code')}*<input required className="input" value={code} onChange={e=>S(e.target.value)}/></label><label className="field">{t('name')}*<input required className="input" value={name} onChange={e=>N(e.target.value)}/></label>
    <label className="field">{t('type')}*<select className="select" value={type} onChange={e=>T(e.target.value as ProviderType)}>{types.map(ty=><option key={ty} value={ty}>{t(`type_${ty}`)}</option>)}</select></label><label className="field">{t('origin')}<select className="select" value={origin} onChange={e=>O(e.target.value as 'company'|'customer')}><option value="company">{t('company')}</option><option value="customer">{t('customer')}</option></select></label>
    <label className="field">{t('portalUrl')}<input className="input" type="url" value={url} onChange={e=>U(e.target.value)}/></label><label className="field">{t('costCurrency')}<input className="input" value={currency} onChange={e=>C(e.target.value)}/></label><label className="field">{t('status')}<select className="select" value={status} onChange={e=>A(e.target.value as 'active'|'inactive')}><option value="active">{t('active')}</option><option value="inactive">{t('inactive')}</option></select></label>
    {origin==='customer'?<CustomerSearch value={customer} onChange={v=>D(v??'')}/>:null}<label className="field full">{t('internalNotes')}<textarea className="input" value={notes} onChange={e=>I(e.target.value)}/></label><label className="field full">{t('slaNotes')}<textarea className="input" value={sla} onChange={e=>L(e.target.value)}/></label>
    </div><div className="err" role="alert">{msg}</div><div className="modal-f"><button type="button" className="btn" onClick={onClose}>{t('cancel')}</button><button className="btn primary" disabled={busy}>{busy?t('saving'):t('save')}</button></div></form></Modal>;
}

function ProviderDetail({provider,can,toast,onClose,onChanged}:{provider:Provider;can:(p:string)=>boolean;toast:(title:string,body?:string,kind?:'info'|'warn'|'err')=>void;onClose:()=>void;onChanged:()=>void}) {
  const {dialogs}=useApp();const {t}=useTranslation(NS);const [reload,setReload]=useState(0);const [form,setForm]=useState<ProviderAccount|null|'new'>(null);const [cursor,setCursor]=useState<string|null>(null);const res=useLoad(()=>can('providers.provider_account.view')?providersApi.accounts(provider.id,{cursor,size:25,sort:'label'}):Promise.resolve({data:[],meta:{next_cursor:null,prev_cursor:null,has_more:false,page_size:25},links:{next:null,prev:null}}), [provider.id,cursor,reload]);const rows=res.data?.data??[];const meta=res.data?.meta;
  const remove=(a:ProviderAccount)=>dialogs.confirm({title:t('deleteAccount'),body:<p>{t('confirmDeleteAccount',{label:a.label})}</p>,okLabel:t('delete'),onOk:async()=>{try{await providersApi.removeAccount(a.id,a.version);toast(t('accountDeleted'),a.label);setReload(x=>x+1)}catch(e){if(isProblem(e)&&e.status===409)setReload(x=>x+1);toast(t('deleteFailed'),errorText(e),'err')}}});
  const cols:Column<ProviderAccount>[]=[{key:'label',header:t('account'),className:'strong',render:a=>a.label},{key:'owner',header:t('holder'),render:a=>a.owner==='customer'?t('customer'):t('company')},{key:'status',header:t('status'),render:a=><Chip kind={a.status==='active'?'ok':a.status==='suspended'?'warn':''}>{t(`account_${a.status}`,{defaultValue:a.status})}</Chip>},{key:'cost',header:t('cost'),render:a=>a.cost_minor==null?'—':`${a.cost_minor} ${a.cost_currency??provider.cost_currency}`},{key:'renewal',header:t('renewal'),render:a=>fDate(a.renewal_date)},{key:'actions',header:t('actions'),align:'r',render:a=><>{can('providers.provider_account.update')?<button className="btn sm" onClick={()=>setForm(a)}>{t('edit')}</button>:null} {can('providers.provider_account.delete')?<button className="btn sm danger" onClick={()=>remove(a)}>{t('delete')}</button>:null}</>}];
  return <Modal open wide onClose={onClose} title={`${provider.name} · ${provider.code}`} sub={`${t(`type_${provider.type}`)} · ${provider.origin==='customer'?t('customer'):t('company')} · ${t(provider.status,{defaultValue:provider.status})}`} footer={<button className="btn" onClick={onClose}>{t('close')}</button>}><div className="kv"><div>{t('portal')}</div><div>{provider.portal_url??'—'}</div><div>{t('currency')}</div><div>{provider.cost_currency}</div><div>{t('notes')}</div><div>{provider.notes_internal??'—'}</div></div><div className="card-h"><h3 className="sec">{t('accounts')}</h3>{can('providers.provider_account.create')?<button className="btn sm primary" onClick={()=>setForm('new')}>{t('addAccount')}</button>:null}</div>{res.error?<Note kind="warn">{errorText(res.error)}</Note>:res.loading&&!res.data?<Skeleton variant="table" rows={3}/>:rows.length?<DataTable columns={cols} rows={rows} rowKey={a=>a.id} caption={t('accountsCaption')}/>:<EmptyState title={t('noAccounts')} text={t('noAccountsText')}/>}<div className="card-b" style={{display:'flex',justifyContent:'flex-end',gap:8}}><button className="btn sm" disabled={!meta?.prev_cursor} onClick={()=>setCursor(meta?.prev_cursor??null)}>{t('prev')}</button><button className="btn sm" disabled={!meta?.next_cursor} onClick={()=>setCursor(meta?.next_cursor??null)}>{t('next')}</button></div>{CONNECTED_TYPES.includes(provider.type)&&rows.length?<><div className="card-h"><h3 className="sec">{t('connection')}</h3><span className="sub">{t('connectionHint')}</span></div><div className="stack">{rows.map(a=><IntegrationCard key={a.id} account={a} providerType={provider.type}/>)}</div></>:null}{form?<AccountForm provider={provider} account={form==='new'?undefined:form} onClose={()=>setForm(null)} onSaved={()=>{setForm(null);setReload(x=>x+1);onChanged()}} toast={toast}/>:null}</Modal>;
}

function AccountForm({provider,account,onClose,onSaved,toast}:{provider:Provider;account?:ProviderAccount;onClose:()=>void;onSaved:()=>void;toast:(title:string,body?:string)=>void}) {
  const {t}=useTranslation(NS);const [label,L]=useState(account?.label??'');const [owner,O]=useState(account?.owner??'company');const [status,S]=useState(account?.status??'active');const [external,E]=useState(account?.external_account_id??'');const [renewal,R]=useState(account?.renewal_date?.slice(0,10)??'');const [cost,C]=useState(account?.cost_minor==null?'':String(account.cost_minor));const [currency,U]=useState(account?.cost_currency??provider.cost_currency);const [cycle,B]=useState(account?.billing_cycle??'');const [customer,D]=useState(account?.customer_id??'');const [msg,M]=useState('');const [busy,G]=useState(false);
  const submit=async(e:FormEvent)=>{e.preventDefault();G(true);const input:ProviderAccountInput={label:label.trim(),owner,status,external_account_id:external||null,renewal_date:renewal||null,cost_minor:cost===''?null:Number(cost),cost_currency:currency||null,billing_cycle:cycle||null,customer_id:customer||null};try{if(account)await providersApi.updateAccount(account.id,account.version,input);else await providersApi.createAccount(provider.id,input);toast(account?t('accountUpdated'):t('accountCreated'),label);onSaved()}catch(err){if(isProblem(err)&&err.status===409)M(`${errorText(err)} ${t('reloadList')}`);else M(errorText(err))}finally{G(false)}};
  return <Modal open wide bare onClose={onClose} title={account?t('editAccount'):t('newAccount')}><form className="modal-b" onSubmit={e=>void submit(e)}><div className="form-grid"><label className="field">{t('label')}*<input required className="input" value={label} onChange={e=>L(e.target.value)}/></label><label className="field">{t('holder')}<select className="select" value={owner} onChange={e=>O(e.target.value as 'company'|'customer')}><option value="company">{t('company')}</option><option value="customer">{t('customer')}</option></select></label><label className="field">{t('status')}<select className="select" value={status} onChange={e=>S(e.target.value as 'active'|'suspended'|'closed')}><option value="active">{t('account_active')}</option><option value="suspended">{t('account_suspended')}</option><option value="closed">{t('account_closed')}</option></select></label><label className="field">{t('externalId')}<input className="input" value={external} onChange={e=>E(e.target.value)}/></label><label className="field">{t('renewal')}<input className="input" type="date" value={renewal} onChange={e=>R(e.target.value)}/></label><label className="field">{t('costMinor')}<input className="input" type="number" step="1" value={cost} onChange={e=>C(e.target.value)}/></label><label className="field">{t('currency')}<input className="input" value={currency} onChange={e=>U(e.target.value)}/></label><label className="field">{t('billingCycle')}<input className="input" value={cycle} onChange={e=>B(e.target.value)}/></label><CustomerSearch value={customer} onChange={v=>D(v??'')}/></div><div className="err" role="alert">{msg}</div><div className="modal-f"><button type="button" className="btn" onClick={onClose}>{t('cancel')}</button><button className="btn primary" disabled={busy}>{t('save')}</button></div></form></Modal>;
}

// Conexión de una cuenta de proveedor (antes vivía en «Servicios externos»): elegir
// conector, guardar credenciales (van cifradas a la Bóveda), probar y sincronizar.
function IntegrationCard({ account, providerType }: { account: ProviderAccount; providerType: string }) {
  const { toast } = useApp(); const can = useCan(); const { t } = useTranslation(NS); const canEdit = can('providers.provider_account.update');
  const isRegistrar = providerType === 'registrar';
  const canImport = can('domains.domain.create') && isRegistrar;
  const countNoun = t(`noun_${providerType}`, { defaultValue: t('noun_default') });
  const [reload, setReload] = useState(0);
  const res = useLoad(() => providersApi.getIntegration(account.id), [account.id, reload]);
  const [info, setInfo] = useState<ProviderAccountIntegration | null>(null);
  const [connector, setConnector] = useState(''); const [enabled, setEnabled] = useState(false);
  const [creds, setCreds] = useState<Record<string, string>>({}); const [replacing, setReplacing] = useState(false);
  const [busy, setBusy] = useState<'' | 'save' | 'test' | 'sync' | 'import'>(''); const [msg, setMsg] = useState('');
  const [test, setTest] = useState<ProviderConnectionTest | null>(null); const [sync, setSync] = useState<ProviderSyncResult | null>(null);
  const apply = (r: ProviderAccountIntegration) => { setInfo(r); setConnector(r.data.connector ?? ''); setEnabled(r.data.connector_enabled); setCreds({}); setReplacing(false); };
  useEffect(() => { if (res.data) apply(res.data); }, [res.data]);

  if (res.error && !info) return <div className="card-b"><Note kind="warn">{account.label}: {errorText(res.error)} <button className="btn sm" onClick={res.reload}>{t('retry')}</button></Note></div>;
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
      toast(t('integrationSaved'), a.label);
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
      toast(t('imported'), t(r.failed ? 'importedFailed' : 'importedText', { created: r.created, skipped: r.skipped, failed: r.failed }));
      setReload(x => x + 1);
    } catch (e) { setMsg(errorText(e)); } finally { setBusy(''); }
  };

  return <div className="card-b stack"><h4 className="sec">{a.label}</h4>
    {!canEdit ? <Note>{t('readOnly')}</Note> : null}
    <div className="form-grid">
      <label className="field">{t('service')}<Select label={t('service')} value={connector} disabled={!canEdit || !!busy} onChange={v => { setConnector(v); setCreds({}); setReplacing(false); }} options={[['', t('notConnected')], ...connectors.map(c => [c, connLabel(t, c)] as [string, string])]}/></label>
      <div className="field">{t('activeConnection')}<Switch checked={enabled} onChange={setEnabled} label={t('activeConnection')} disabled={!canEdit || !!busy || !connector}/></div>
    </div>
    {connector ? <div className="stack">
      {hasCreds && !replacing ? <Note icon="shield">{t('credsSaved')} {canEdit ? <button className="btn sm" onClick={() => setReplacing(true)}>{t('replaceCreds')}</button> : null}</Note> : null}
      {showFields ? <div className="form-grid">{fields.map(f => <label key={f} className="field">{t(`field_${f}`, { defaultValue: f })}<input className="input" type={PLAIN.has(f) ? 'text' : 'password'} autoComplete="new-password" value={creds[f] ?? ''} disabled={!canEdit || !!busy} onChange={e => setCreds(c => ({ ...c, [f]: e.target.value }))}/></label>)}</div> : null}
      {showFields && !filled && Object.values(creds).some(v => v !== '') ? <Note kind="warn">{t('fillAll')}</Note> : null}
    </div> : null}
    <div className="kv"><div>{t('lastTest')}</div><div>{fDateTime(a.last_tested_at)}</div><div>{t('lastSync')}</div><div>{fDateTime(a.last_synced_at)}</div></div>
    {connector === 'own_einvoice' ? <Note icon="link">{t('webhook')} <code className="mono">{`${window.location.origin}/api/v1/webhooks/einvoice?account=${a.id}`}</code></Note> : null}
    {providerType === 'einvoice' && enabled ? <Note>{t('sunatLive')}</Note> : null}
    {test ? <Note kind={test.ok ? undefined : 'warn'} icon={test.ok ? 'check' : 'info'}>{test.ok ? (test.count != null ? t('testOkCount', { count: test.count, noun: countNoun }) : test.version ? t('testOkVersion', { version: test.version }) : t('testOk')) : test.error || t('connectFailed')}</Note> : null}
    {sync ? <Note kind={sync.ok ? undefined : 'warn'}>{sync.ok ? t('syncOk', { domains: sync.domains ?? 0, updated: sync.updated ?? 0, failed: sync.failed ?? 0 }) : sync.error || t('syncFailed')}</Note> : null}
    {msg ? <div className="err" role="alert">{msg}</div> : null}
    <div style={{ display: 'flex', gap: 8, flexWrap: 'wrap' }}>
      {canEdit ? <button className="btn primary" disabled={!!busy || !dirty || (showFields && Object.values(creds).some(v => v !== '') && !filled)} onClick={() => void save()}>{busy === 'save' ? t('saving') : t('save')}</button> : null}
      <button className="btn" disabled={!!busy || !a.connector || dirty} onClick={() => void run('test')}><Icon name="activity" size="sm"/> {busy === 'test' ? t('testing') : t('test')}</button>
      {canEdit && isRegistrar ? <button className="btn" disabled={!!busy || !a.connector || !a.connector_enabled || dirty} onClick={() => void run('sync')}>{busy === 'sync' ? t('syncing') : t('sync')}</button> : null}
      {canImport ? <button className="btn" disabled={!!busy || !a.connector || !a.connector_enabled || dirty} onClick={() => void importDomains()}>{busy === 'import' ? t('importing') : t('importDomains')}</button> : null}
    </div>
  </div>;
}
