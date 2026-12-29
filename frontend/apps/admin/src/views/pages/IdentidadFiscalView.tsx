/**
 * Datos fiscales y de cobro (H1): el inquilino configura su entidad emisora (RUC),
 * cuentas bancarias y series de comprobante, y revisa sus medios de pago.
 * Sin esto no puede facturar ni cobrar. Backend: M-BRD (legal-entities,
 * bank-accounts, document-series) y M-BIL (payment-methods, solo lectura).
 */
import { useTranslation } from 'react-i18next';
import i18n from '../../i18n';
import { useState, type FormEvent } from 'react';
import {
  type BankAccount, type BankAccountInput, type BankAccountType, type Brand, type CursorPage, type DocumentSeries, type DocumentSeriesInput,
  type DocumentType, type LegalEntity, type LegalEntityInput,
} from '@hub/api';
import { hub } from '../../auth/client';
import { useApp } from '../../app/context';
import { Chip, EmptyState, Note, PageHead, Skeleton } from '../../components/ui';
import { errorText, useCan, useLoad, type Loadable } from './clientes/shared';

const api = hub.brands;
const NS = 'identidad-fiscal-view';
i18n.addResourceBundle('es', NS, {
  tabEntities: 'Entidades emisoras',
  tabBanks: 'Cuentas bancarias',
  tabSeries: 'Series de comprobante',
  tabMail: 'Correo de la marca',
  tabPayments: 'Medios de pago',
  soles: 'Soles (PEN)',
  dollars: 'Dólares (USD)',
  acChecking: 'Corriente',
  acSavings: 'Ahorros',
  acDetraction: 'Detracciones',
  dtInvoice: 'Factura',
  dtReceipt: 'Boleta',
  dtCredit: 'Nota de crédito',
  dtDebit: 'Nota de débito',
  crumbSettings: 'Configuración',
  title: 'Datos fiscales y de cobro',
  noPermission: 'No tiene permiso para ver los datos fiscales.',
  sub: 'Configure la entidad emisora (RUC), las cuentas bancarias y las series de comprobante con las que facturará y cobrará.',
  entitySaved: 'Entidad emisora guardada',
  entitySaveFailed: 'No se pudo guardar la entidad',
  confirmRemoveEntity: '¿Eliminar la entidad «{{name}}»? No podrá eliminarla si tiene comprobantes emitidos.',
  entityRemoved: 'Entidad eliminada',
  removeFailed: 'No se pudo eliminar',
  newEntity: 'Nueva entidad',
  legalName: 'Razón social',
  idType: 'Tipo de documento',
  taxId: 'RUC / documento',
  ruc: 'RUC',
  country: 'País',
  currency: 'Moneda',
  detractionAccount: 'Cuenta de detracciones',
  fiscalAddress: 'Dirección fiscal',
  exporter: 'Exportadora de servicios',
  saving: 'Guardando…',
  save: 'Guardar',
  cancel: 'Cancelar',
  entitiesError: 'No se pudieron cargar las entidades:',
  retry: 'Reintentar',
  exportsServices: 'Exporta servicios',
  edit: 'Editar',
  remove: 'Eliminar',
  noEntity: 'Sin entidad emisora',
  noEntityText: 'Registre su empresa (RUC y datos fiscales) para poder emitir comprobantes.',
  chooseEntity: 'Elija la entidad emisora',
  accountSaved: 'Cuenta bancaria guardada',
  accountSaveFailed: 'No se pudo guardar la cuenta',
  confirmRemoveAccount: '¿Eliminar la cuenta {{bank}} {{number}}?',
  accountRemoved: 'Cuenta eliminada',
  newAccount: 'Nueva cuenta',
  entityFirst: 'Primero registre una entidad emisora en la pestaña «Entidades emisoras».',
  entity: 'Entidad emisora',
  bank: 'Banco',
  accountType: 'Tipo de cuenta',
  accountNumber: 'Número de cuenta',
  cci: 'CCI',
  showOnInvoice: 'Mostrar en el comprobante',
  active: 'Activa',
  inactive: 'Inactiva',
  accountsError: 'No se pudieron cargar las cuentas:',
  account: 'Cuenta',
  type: 'Tipo',
  entityCol: 'Entidad',
  status: 'Estado',
  onDocument: 'En comprobante',
  noAccounts: 'Sin cuentas bancarias',
  noAccountsText: 'Agregue las cuentas donde recibirá los pagos de sus clientes.',
  seriesSaved: 'Serie guardada',
  seriesSaveFailed: 'No se pudo guardar la serie',
  confirmRemoveSeries: '¿Eliminar la serie {{series}}? Solo es posible si aún no tiene correlativo usado.',
  seriesRemoved: 'Serie eliminada',
  newSeries: 'Nueva serie',
  seriesLocked: 'El número de serie y el tipo no se editan una vez creada la serie: solo puede activarla o desactivarla.',
  docType: 'Tipo de comprobante',
  seriesField: 'Serie (ej. F001, B001)',
  seriesError: 'No se pudieron cargar las series:',
  series: 'Serie',
  document: 'Comprobante',
  sequence: 'Correlativo',
  nextNumber: 'próx. {{n}}',
  noSeries: 'Sin series de comprobante',
  noSeriesText: 'Cree al menos una serie (por ejemplo F001 para facturas) para poder emitir.',
  quickSeries: 'Crear B001 y F001',
  quickSeriesHint: '¿No sabe por dónde empezar? Creamos por usted la serie de boleta (B001) y la de factura (F001).',
  quickSeriesNone: 'Ya tenía sus series activas',
  noBrandPermission: 'No tiene permiso para ver las marcas.',
  senderSaved: 'Remitente de correo guardado',
  saveFailed: 'No se pudo guardar',
  senderHelp: 'Define desde qué dirección salen los correos a tus clientes (confirmaciones, facturas, avisos). Para que se envíen por tu propia cuenta de correo, además carga sus credenciales en «Proveedores», dentro de la conexión de la cuenta.',
  senderEmail: 'Remitente (correo)',
  senderName: 'Nombre del remitente',
  supportEmail: 'Correo de soporte',
  emailPh: 'hola@tudominio.com',
  senderNamePh: 'Soporte de Tu Marca',
  supportPh: 'soporte@tudominio.com',
  brandsError: 'No se pudieron cargar las marcas:',
  brand: 'Marca',
  sender: 'Remitente',
  name: 'Nombre',
  support: 'Soporte',
  noBrands: 'Sin marcas',
  noBrandsText: 'Tu plataforma todavía no tiene una marca configurada.',
  noPaymentPermission: 'No tiene permiso para ver los medios de pago.',
  availableMethods: 'Medios de pago disponibles',
  paymentsHelp: 'Los medios de pago (pasarela y transferencia) se habilitan según su plan y la configuración de la plataforma. Para cobrar con su propia pasarela, cargue sus credenciales en la Bóveda.',
  methodsError: 'No se pudieron cargar los medios de pago:',
  method: 'Medio',
  code: 'Código',
  inPortal: 'En portal',
  needsProof: 'Requiere constancia',
  yes: 'Sí',
  no: 'No',
  noMethods: 'Sin medios de pago',
  noMethodsText: 'Aún no hay medios de pago habilitados para su cuenta.',
}, true, true);
i18n.addResourceBundle('en', NS, {
  tabEntities: 'Issuing entities',
  tabBanks: 'Bank accounts',
  tabSeries: 'Document series',
  tabMail: 'Brand email',
  tabPayments: 'Payment methods',
  soles: 'Soles (PEN)',
  dollars: 'US dollars (USD)',
  acChecking: 'Checking',
  acSavings: 'Savings',
  acDetraction: 'Tax withholding (detracción)',
  dtInvoice: 'Invoice (factura)',
  dtReceipt: 'Receipt (boleta)',
  dtCredit: 'Credit note',
  dtDebit: 'Debit note',
  crumbSettings: 'Settings',
  title: 'Tax and collection details',
  noPermission: 'You do not have permission to view the tax details.',
  sub: 'Set up the issuing entity (RUC), bank accounts and document series you will use to invoice and get paid.',
  entitySaved: 'Issuing entity saved',
  entitySaveFailed: 'Could not save the entity',
  confirmRemoveEntity: 'Delete the entity “{{name}}”? It cannot be deleted if it has issued documents.',
  entityRemoved: 'Entity deleted',
  removeFailed: 'Could not delete',
  newEntity: 'New entity',
  legalName: 'Legal name',
  idType: 'ID type',
  taxId: 'RUC / tax ID',
  ruc: 'RUC',
  country: 'Country',
  currency: 'Currency',
  detractionAccount: 'Detracción account',
  fiscalAddress: 'Fiscal address',
  exporter: 'Service exporter',
  saving: 'Saving…',
  save: 'Save',
  cancel: 'Cancel',
  entitiesError: 'Could not load the entities:',
  retry: 'Retry',
  exportsServices: 'Exports services',
  edit: 'Edit',
  remove: 'Delete',
  noEntity: 'No issuing entity',
  noEntityText: 'Register your company (RUC and tax details) to be able to issue documents.',
  chooseEntity: 'Choose the issuing entity',
  accountSaved: 'Bank account saved',
  accountSaveFailed: 'Could not save the account',
  confirmRemoveAccount: 'Delete the account {{bank}} {{number}}?',
  accountRemoved: 'Account deleted',
  newAccount: 'New account',
  entityFirst: 'First register an issuing entity in the “Issuing entities” tab.',
  entity: 'Issuing entity',
  bank: 'Bank',
  accountType: 'Account type',
  accountNumber: 'Account number',
  cci: 'CCI (interbank code)',
  showOnInvoice: 'Show on the document',
  active: 'Active',
  inactive: 'Inactive',
  accountsError: 'Could not load the accounts:',
  account: 'Account',
  type: 'Type',
  entityCol: 'Entity',
  status: 'Status',
  onDocument: 'On documents',
  noAccounts: 'No bank accounts',
  noAccountsText: 'Add the accounts where you will receive your customers’ payments.',
  seriesSaved: 'Series saved',
  seriesSaveFailed: 'Could not save the series',
  confirmRemoveSeries: 'Delete series {{series}}? Only possible if no number has been used yet.',
  seriesRemoved: 'Series deleted',
  newSeries: 'New series',
  seriesLocked: 'The series code and type cannot be edited once the series exists: you can only activate or deactivate it.',
  docType: 'Document type',
  seriesField: 'Series (e.g. F001, B001)',
  seriesError: 'Could not load the series:',
  series: 'Series',
  document: 'Document',
  sequence: 'Sequence',
  nextNumber: 'next {{n}}',
  noSeries: 'No document series',
  noSeriesText: 'Create at least one series (for example F001 for invoices) to be able to issue.',
  quickSeries: 'Create B001 and F001',
  quickSeriesHint: 'Not sure where to start? We create your receipt series (B001) and invoice series (F001) for you.',
  quickSeriesNone: 'You already had active series',
  noBrandPermission: 'You do not have permission to view brands.',
  senderSaved: 'Email sender saved',
  saveFailed: 'Could not save',
  senderHelp: 'Set the address your customer emails are sent from (confirmations, invoices, notices). To send them through your own email account, also add its credentials in “Providers”, inside the account connection.',
  senderEmail: 'Sender (email)',
  senderName: 'Sender name',
  supportEmail: 'Support email',
  emailPh: 'hello@yourdomain.com',
  senderNamePh: 'Your Brand Support',
  supportPh: 'support@yourdomain.com',
  brandsError: 'Could not load the brands:',
  brand: 'Brand',
  sender: 'Sender',
  name: 'Name',
  support: 'Support',
  noBrands: 'No brands',
  noBrandsText: 'Your platform does not have a brand set up yet.',
  noPaymentPermission: 'You do not have permission to view payment methods.',
  availableMethods: 'Available payment methods',
  paymentsHelp: 'Payment methods (gateway and bank transfer) are enabled according to your plan and the platform settings. To collect through your own gateway, add its credentials in the Vault.',
  methodsError: 'Could not load the payment methods:',
  method: 'Method',
  code: 'Code',
  inPortal: 'In portal',
  needsProof: 'Requires proof',
  yes: 'Yes',
  no: 'No',
  noMethods: 'No payment methods',
  noMethodsText: 'No payment methods are enabled for your account yet.',
}, true, true);
type Tab = 'entidades' | 'bancos' | 'series' | 'correo' | 'pagos';
const TABS: [Tab, string][] = [['entidades', 'tabEntities'], ['bancos', 'tabBanks'], ['series', 'tabSeries'], ['correo', 'tabMail'], ['pagos', 'tabPayments']];

const CURRENCIES: [string, string][] = [['PEN', 'soles'], ['USD', 'dollars']];
const ACCOUNT_TYPES: [BankAccountType, string][] = [['checking', 'acChecking'], ['savings', 'acSavings'], ['detraction', 'acDetraction']];
const DOC_TYPES: [DocumentType, string][] = [['invoice', 'dtInvoice'], ['receipt', 'dtReceipt'], ['credit_note', 'dtCredit'], ['debit_note', 'dtDebit']];
const label = (pairs: [string, string][], v: string) => {
  const key = pairs.find(([k]) => k === v)?.[1];
  return key ? i18n.t(key, { ns: NS }) : v;
};

export default function IdentidadFiscalView() {
  const { t } = useTranslation(NS);
  const can = useCan();
  const [tab, setTab] = useState<Tab>('entidades');
  // Las entidades emisoras son la base de cuentas y series: se cargan siempre.
  const entities = useLoad(() => can('brands.legal_entity.view') ? api.legalEntities.list({ size: 100 }) : Promise.resolve(null), []);
  const entityRows = entities.data?.data ?? [];

  if (!can('brands.legal_entity.view')) {
    return <><PageHead crumbs={[[t('crumbSettings'), 'ajustes'], [t('title'), 'identidad']]} title={t('title')} />
      <Note kind="warn" role="alert">{t('noPermission')}</Note></>;
  }

  return <>
    <PageHead crumbs={[[t('crumbSettings'), 'ajustes'], [t('title'), 'identidad']]} title={t('title')}
      sub={t('sub')} />
    <div className="tabs" role="tablist" style={{ display: 'flex', gap: 6, flexWrap: 'wrap', marginBottom: 16 }}>
      {TABS.map(([v, l]) => <button key={v} role="tab" aria-selected={tab === v} className={`btn sm ${tab === v ? 'primary' : ''}`} type="button" onClick={() => setTab(v)}>{t(l)}</button>)}
    </div>
    {tab === 'entidades' ? <LegalEntitiesSection load={entities} rows={entityRows} />
      : tab === 'bancos' ? <BankAccountsSection entities={entityRows} />
        : tab === 'series' ? <DocumentSeriesSection entities={entityRows} />
          : tab === 'correo' ? <BrandSenderSection />
            : <PaymentMethodsSection />}
  </>;
}

/* ------------------------------------------------------------------ Entidades */
function LegalEntitiesSection({ load, rows }: { load: Loadable<CursorPage<LegalEntity> | null>; rows: LegalEntity[] }) {
  const { t } = useTranslation(NS);
  const { toast } = useApp();
  const can = useCan();
  const [editing, setEditing] = useState<LegalEntity | 'new' | null>(null);
  const [busy, setBusy] = useState(false);
  const canCreate = can('brands.legal_entity.create');
  const canUpdate = can('brands.legal_entity.update');
  const canDelete = can('brands.legal_entity.delete');

  const submit = async (ev: FormEvent<HTMLFormElement>) => {
    ev.preventDefault();
    const f = new FormData(ev.currentTarget);
    const input: LegalEntityInput = {
      legal_name: String(f.get('legal_name') ?? '').trim(),
      tax_id: String(f.get('tax_id') ?? '').trim(),
      tax_id_type: String(f.get('tax_id_type') ?? '').trim() || null,
      country: String(f.get('country') ?? 'PE').trim() || 'PE',
      currency: String(f.get('currency') ?? 'PEN') as LegalEntityInput['currency'],
      fiscal_address: String(f.get('fiscal_address') ?? '').trim() || null,
      is_services_exporter: f.get('is_services_exporter') === 'on',
      detraction_account: String(f.get('detraction_account') ?? '').trim() || null,
    };
    setBusy(true);
    try {
      if (editing === 'new') await api.legalEntities.create(input);
      else if (editing) await api.legalEntities.update(editing.id, editing.version, input);
      toast(t('entitySaved'), input.legal_name);
      setEditing(null); load.reload();
    } catch (err) { toast(t('entitySaveFailed'), errorText(err), 'err'); }
    finally { setBusy(false); }
  };
  const remove = async (e: LegalEntity) => {
    if (!window.confirm(t('confirmRemoveEntity', { name: e.legal_name }))) return;
    try { await api.legalEntities.remove(e.id, e.version); toast(t('entityRemoved')); load.reload(); }
    catch (err) { toast(t('removeFailed'), errorText(err), 'err'); }
  };

  const ed = editing && editing !== 'new' ? editing : null;
  return <>
    <section className="card card-b" style={{ marginBottom: 16 }}>
      <div className="card-h"><h2 className="sec">{t('tabEntities')}</h2>
        {canCreate ? <button className="btn primary sm" type="button" onClick={() => setEditing('new')}>{t('newEntity')}</button> : null}</div>
      {editing ? <form className="card-b" onSubmit={submit} style={{ display: 'grid', gap: 12, background: 'var(--surface-2, transparent)', borderRadius: 8 }}>
        <div className="grid g-3">
          <label className="field">{t('legalName')}<input className="input" name="legal_name" defaultValue={ed?.legal_name ?? ''} required maxLength={200} /></label>
          <label className="field">{t('idType')}<input className="input" name="tax_id_type" defaultValue={ed?.tax_id_type ?? 'RUC'} maxLength={20} /></label>
          <label className="field">{t('taxId')}<input className="input" name="tax_id" defaultValue={ed?.tax_id ?? ''} required maxLength={20} /></label>
          <label className="field">{t('country')}<input className="input" name="country" defaultValue={ed?.country ?? 'PE'} maxLength={2} /></label>
          <label className="field">{t('currency')}<select className="select" name="currency" defaultValue={ed?.currency ?? 'PEN'}>{CURRENCIES.map(([v, l]) => <option key={v} value={v}>{t(l)}</option>)}</select></label>
          <label className="field">{t('detractionAccount')}<input className="input" name="detraction_account" defaultValue={ed?.detraction_account ?? ''} maxLength={40} /></label>
        </div>
        <label className="field">{t('fiscalAddress')}<input className="input" name="fiscal_address" defaultValue={ed?.fiscal_address ?? ''} maxLength={300} /></label>
        <label className="check"><input type="checkbox" name="is_services_exporter" defaultChecked={ed?.is_services_exporter ?? false} /> {t('exporter')}</label>
        <div><button className="btn primary" disabled={busy}>{busy ? t('saving') : t('save')}</button>{' '}<button className="btn" type="button" onClick={() => setEditing(null)}>{t('cancel')}</button></div>
      </form> : null}
    </section>
    <section className="card" aria-busy={load.loading}>
      {load.error ? <div className="card-b"><Note kind="warn" role="alert">{t('entitiesError')} {errorText(load.error)} <button className="btn sm" type="button" onClick={load.reload}>{t('retry')}</button></Note></div>
        : load.loading ? <Skeleton variant="table" rows={3} />
          : rows.length ? <div className="tw"><table className="t"><thead><tr><th>{t('legalName')}</th><th>{t('ruc')}</th><th>{t('currency')}</th><th>{t('country')}</th><th /></tr></thead><tbody>{rows.map((e) => <tr key={e.id}>
            <td>{e.legal_name}{e.is_services_exporter ? <Chip kind="info">{t('exportsServices')}</Chip> : null}</td>
            <td className="mono">{e.tax_id}</td><td>{e.currency}</td><td>{e.country}</td>
            <td className="nw">{canUpdate ? <button className="btn sm" type="button" onClick={() => setEditing(e)}>{t('edit')}</button> : null}{' '}{canDelete ? <button className="btn sm danger" type="button" onClick={() => void remove(e)}>{t('remove')}</button> : null}</td>
          </tr>)}</tbody></table></div>
            : <EmptyState title={t('noEntity')} text={t('noEntityText')} />}
    </section>
  </>;
}

/* ------------------------------------------------------------------ Cuentas bancarias */
function BankAccountsSection({ entities }: { entities: LegalEntity[] }) {
  const { t } = useTranslation(NS);
  const { toast } = useApp();
  const can = useCan();
  const load = useLoad(() => api.bankAccounts.list({ size: 100 }), []);
  const rows = load.data?.data ?? [];
  const [editing, setEditing] = useState<BankAccount | 'new' | null>(null);
  const [busy, setBusy] = useState(false);
  const canCreate = can('brands.bank_account.create');
  const canUpdate = can('brands.bank_account.update');
  const canDelete = can('brands.bank_account.delete');
  const entityName = (id: string) => entities.find((e) => e.id === id)?.legal_name ?? '—';

  const submit = async (ev: FormEvent<HTMLFormElement>) => {
    ev.preventDefault();
    const f = new FormData(ev.currentTarget);
    const input: BankAccountInput = {
      legal_entity_id: String(f.get('legal_entity_id') ?? ''),
      bank_name: String(f.get('bank_name') ?? '').trim(),
      account_type: String(f.get('account_type') ?? 'checking') as BankAccountType,
      account_number: String(f.get('account_number') ?? '').trim(),
      cci: String(f.get('cci') ?? '').trim() || null,
      currency: String(f.get('currency') ?? 'PEN') as BankAccountInput['currency'],
      show_on_invoice: f.get('show_on_invoice') === 'on',
      is_active: f.get('is_active') === 'on',
    };
    if (!input.legal_entity_id) { toast(t('chooseEntity'), '', 'err'); return; }
    setBusy(true);
    try {
      if (editing === 'new') await api.bankAccounts.create(input);
      else if (editing) await api.bankAccounts.update(editing.id, editing.version, input);
      toast(t('accountSaved'), input.bank_name);
      setEditing(null); load.reload();
    } catch (err) { toast(t('accountSaveFailed'), errorText(err), 'err'); }
    finally { setBusy(false); }
  };
  const remove = async (a: BankAccount) => {
    if (!window.confirm(t('confirmRemoveAccount', { bank: a.bank_name, number: a.account_number }))) return;
    try { await api.bankAccounts.remove(a.id, a.version); toast(t('accountRemoved')); load.reload(); }
    catch (err) { toast(t('removeFailed'), errorText(err), 'err'); }
  };

  const ed = editing && editing !== 'new' ? editing : null;
  const noEntities = entities.length === 0;
  return <>
    <section className="card card-b" style={{ marginBottom: 16 }}>
      <div className="card-h"><h2 className="sec">{t('tabBanks')}</h2>
        {canCreate && !noEntities ? <button className="btn primary sm" type="button" onClick={() => setEditing('new')}>{t('newAccount')}</button> : null}</div>
      {noEntities ? <Note kind="warn">{t('entityFirst')}</Note> : null}
      {editing ? <form className="card-b" onSubmit={submit} style={{ display: 'grid', gap: 12 }}>
        <div className="grid g-3">
          <label className="field">{t('entity')}<select className="select" name="legal_entity_id" defaultValue={ed?.legal_entity_id ?? entities[0]?.id ?? ''}>{entities.map((e) => <option key={e.id} value={e.id}>{e.legal_name}</option>)}</select></label>
          <label className="field">{t('bank')}<input className="input" name="bank_name" defaultValue={ed?.bank_name ?? ''} required maxLength={120} /></label>
          <label className="field">{t('accountType')}<select className="select" name="account_type" defaultValue={ed?.account_type ?? 'checking'}>{ACCOUNT_TYPES.map(([v, l]) => <option key={v} value={v}>{t(l)}</option>)}</select></label>
          <label className="field">{t('accountNumber')}<input className="input" name="account_number" defaultValue={ed?.account_number ?? ''} required maxLength={40} /></label>
          <label className="field">{t('cci')}<input className="input" name="cci" defaultValue={ed?.cci ?? ''} maxLength={40} /></label>
          <label className="field">{t('currency')}<select className="select" name="currency" defaultValue={ed?.currency ?? 'PEN'}>{CURRENCIES.map(([v, l]) => <option key={v} value={v}>{t(l)}</option>)}</select></label>
        </div>
        <div style={{ display: 'flex', gap: 16, flexWrap: 'wrap' }}>
          <label className="check"><input type="checkbox" name="show_on_invoice" defaultChecked={ed?.show_on_invoice ?? true} /> {t('showOnInvoice')}</label>
          <label className="check"><input type="checkbox" name="is_active" defaultChecked={ed?.is_active ?? true} /> {t('active')}</label>
        </div>
        <div><button className="btn primary" disabled={busy}>{busy ? t('saving') : t('save')}</button>{' '}<button className="btn" type="button" onClick={() => setEditing(null)}>{t('cancel')}</button></div>
      </form> : null}
    </section>
    <section className="card" aria-busy={load.loading}>
      {load.error ? <div className="card-b"><Note kind="warn" role="alert">{t('accountsError')} {errorText(load.error)} <button className="btn sm" type="button" onClick={load.reload}>{t('retry')}</button></Note></div>
        : load.loading ? <Skeleton variant="table" rows={3} />
          : rows.length ? <div className="tw"><table className="t"><thead><tr><th>{t('bank')}</th><th>{t('account')}</th><th>{t('cci')}</th><th>{t('type')}</th><th>{t('currency')}</th><th>{t('entityCol')}</th><th>{t('status')}</th><th /></tr></thead><tbody>{rows.map((a) => <tr key={a.id}>
            <td>{a.bank_name}</td><td className="mono">{a.account_number}</td><td className="mono sub">{a.cci ?? '—'}</td>
            <td>{label(ACCOUNT_TYPES, a.account_type)}</td><td>{a.currency}</td><td className="sub">{entityName(a.legal_entity_id)}</td>
            <td><Chip kind={a.is_active ? 'ok' : 'neutral'}>{a.is_active ? t('active') : t('inactive')}</Chip>{a.show_on_invoice ? <Chip kind="info">{t('onDocument')}</Chip> : null}</td>
            <td className="nw">{canUpdate ? <button className="btn sm" type="button" onClick={() => setEditing(a)}>{t('edit')}</button> : null}{' '}{canDelete ? <button className="btn sm danger" type="button" onClick={() => void remove(a)}>{t('remove')}</button> : null}</td>
          </tr>)}</tbody></table></div>
            : <EmptyState title={t('noAccounts')} text={t('noAccountsText')} />}
    </section>
  </>;
}

/* ------------------------------------------------------------------ Series */
function DocumentSeriesSection({ entities }: { entities: LegalEntity[] }) {
  const { t } = useTranslation(NS);
  const { toast } = useApp();
  const can = useCan();
  const load = useLoad(() => api.documentSeries.list({ size: 100 }), []);
  const rows = load.data?.data ?? [];
  const [editing, setEditing] = useState<DocumentSeries | 'new' | null>(null);
  const [busy, setBusy] = useState(false);
  const canCreate = can('brands.document_series.create');
  const canUpdate = can('brands.document_series.update');
  const canDelete = can('brands.document_series.delete');
  const entityName = (id: string) => entities.find((e) => e.id === id)?.legal_name ?? '—';

  const submit = async (ev: FormEvent<HTMLFormElement>) => {
    ev.preventDefault();
    const f = new FormData(ev.currentTarget);
    const input: DocumentSeriesInput = {
      legal_entity_id: String(f.get('legal_entity_id') ?? ''),
      document_type: String(f.get('document_type') ?? 'invoice') as DocumentType,
      series: String(f.get('series') ?? '').trim().toUpperCase(),
      is_active: f.get('is_active') === 'on',
    };
    if (!input.legal_entity_id) { toast(t('chooseEntity'), '', 'err'); return; }
    setBusy(true);
    try {
      if (editing === 'new') await api.documentSeries.create(input);
      else if (editing) await api.documentSeries.update(editing.id, editing.version, { is_active: input.is_active });
      toast(t('seriesSaved'), input.series);
      setEditing(null); load.reload();
    } catch (err) { toast(t('seriesSaveFailed'), errorText(err), 'err'); }
    finally { setBusy(false); }
  };
  const remove = async (s: DocumentSeries) => {
    if (!window.confirm(t('confirmRemoveSeries', { series: s.series }))) return;
    try { await api.documentSeries.remove(s.id, s.version); toast(t('seriesRemoved')); load.reload(); }
    catch (err) { toast(t('removeFailed'), errorText(err), 'err'); }
  };
  const [quickBusy, setQuickBusy] = useState(false);
  const quickSetup = async () => {
    setQuickBusy(true);
    try {
      const r = await api.documentSeries.suggest();
      toast(t('seriesSaved'), r.data.created > 0 ? r.data.series.map((s) => s.series).join(', ') : t('quickSeriesNone'));
      load.reload();
    } catch (err) { toast(t('seriesSaveFailed'), errorText(err), 'err'); }
    finally { setQuickBusy(false); }
  };

  const ed = editing && editing !== 'new' ? editing : null;
  const noEntities = entities.length === 0;
  return <>
    <section className="card card-b" style={{ marginBottom: 16 }}>
      <div className="card-h"><h2 className="sec">{t('tabSeries')}</h2>
        <div className="acts">
          {canCreate && !noEntities ? <button className="btn sm" type="button" disabled={quickBusy} onClick={quickSetup}>{quickBusy ? t('saving') : t('quickSeries')}</button> : null}
          {canCreate && !noEntities ? <button className="btn primary sm" type="button" onClick={() => setEditing('new')}>{t('newSeries')}</button> : null}
        </div></div>
      {noEntities ? <Note kind="warn">{t('entityFirst')}</Note> : null}
      {!noEntities && rows.length === 0 && !editing ? <Note>{t('quickSeriesHint')}</Note> : null}
      {ed ? <Note>{t('seriesLocked')}</Note> : null}
      {editing ? <form className="card-b" onSubmit={submit} style={{ display: 'grid', gap: 12 }}>
        <div className="grid g-3">
          <label className="field">{t('entity')}<select className="select" name="legal_entity_id" defaultValue={ed?.legal_entity_id ?? entities[0]?.id ?? ''} disabled={!!ed}>{entities.map((e) => <option key={e.id} value={e.id}>{e.legal_name}</option>)}</select></label>
          <label className="field">{t('docType')}<select className="select" name="document_type" defaultValue={ed?.document_type ?? 'invoice'} disabled={!!ed}>{DOC_TYPES.map(([v, l]) => <option key={v} value={v}>{t(l)}</option>)}</select></label>
          <label className="field">{t('seriesField')}<input className="input" name="series" defaultValue={ed?.series ?? ''} required maxLength={8} disabled={!!ed} style={{ textTransform: 'uppercase' }} /></label>
        </div>
        <label className="check"><input type="checkbox" name="is_active" defaultChecked={ed?.is_active ?? true} /> {t('active')}</label>
        <div><button className="btn primary" disabled={busy}>{busy ? t('saving') : t('save')}</button>{' '}<button className="btn" type="button" onClick={() => setEditing(null)}>{t('cancel')}</button></div>
      </form> : null}
    </section>
    <section className="card" aria-busy={load.loading}>
      {load.error ? <div className="card-b"><Note kind="warn" role="alert">{t('seriesError')} {errorText(load.error)} <button className="btn sm" type="button" onClick={load.reload}>{t('retry')}</button></Note></div>
        : load.loading ? <Skeleton variant="table" rows={3} />
          : rows.length ? <div className="tw"><table className="t"><thead><tr><th>{t('series')}</th><th>{t('document')}</th><th>{t('sequence')}</th><th>{t('entityCol')}</th><th>{t('status')}</th><th /></tr></thead><tbody>{rows.map((s) => <tr key={s.id}>
            <td className="mono">{s.series}</td><td>{label(DOC_TYPES, s.document_type)}</td><td className="mono sub">{t('nextNumber', { n: s.next_number })}</td><td className="sub">{entityName(s.legal_entity_id)}</td>
            <td><Chip kind={s.is_active ? 'ok' : 'neutral'}>{s.is_active ? t('active') : t('inactive')}</Chip></td>
            <td className="nw">{canUpdate ? <button className="btn sm" type="button" onClick={() => setEditing(s)}>{t('edit')}</button> : null}{' '}{canDelete ? <button className="btn sm danger" type="button" onClick={() => void remove(s)}>{t('remove')}</button> : null}</td>
          </tr>)}</tbody></table></div>
            : <EmptyState title={t('noSeries')} text={t('noSeriesText')} />}
    </section>
  </>;
}

/* ------------------------------------------------------------------ Correo de la marca */
function BrandSenderSection() {
  const { t } = useTranslation(NS);
  const { toast } = useApp();
  const can = useCan();
  const canView = can('brands.brand.view');
  const canUpdate = can('brands.brand.update');
  const load = useLoad(() => canView ? api.list({ size: 100, sort: 'code' }) : Promise.resolve(null), []);
  const rows = load.data?.data ?? [];
  const [editing, setEditing] = useState<Brand | null>(null);
  const [busy, setBusy] = useState(false);

  if (!canView) return <section className="card card-b"><Note kind="warn">{t('noBrandPermission')}</Note></section>;

  const submit = async (ev: FormEvent<HTMLFormElement>) => {
    ev.preventDefault();
    if (!editing) return;
    const f = new FormData(ev.currentTarget);
    const input = {
      email_from: String(f.get('email_from') ?? '').trim() || null,
      email_from_name: String(f.get('email_from_name') ?? '').trim() || null,
      support_email: String(f.get('support_email') ?? '').trim() || null,
    };
    setBusy(true);
    try {
      await api.update(editing.id, editing.version, input);
      toast(t('senderSaved'), editing.name);
      setEditing(null); load.reload();
    } catch (err) { toast(t('saveFailed'), errorText(err), 'err'); }
    finally { setBusy(false); }
  };

  return <>
    <section className="card card-b" style={{ marginBottom: 16 }}>
      <div className="card-h"><h2 className="sec">{t('tabMail')}</h2></div>
      <p className="sub">{t('senderHelp')}</p>
      {editing ? <form className="card-b" onSubmit={submit} style={{ display: 'grid', gap: 12 }}>
        <div className="grid g-3">
          <label className="field">{t('senderEmail')}<input className="input" type="email" name="email_from" defaultValue={editing.email_from ?? ''} maxLength={200} placeholder={t('emailPh')} /></label>
          <label className="field">{t('senderName')}<input className="input" name="email_from_name" defaultValue={editing.email_from_name ?? ''} maxLength={200} placeholder={t('senderNamePh')} /></label>
          <label className="field">{t('supportEmail')}<input className="input" type="email" name="support_email" defaultValue={editing.support_email ?? ''} maxLength={200} placeholder={t('supportPh')} /></label>
        </div>
        <div><button className="btn primary" disabled={busy}>{busy ? t('saving') : t('save')}</button>{' '}<button className="btn" type="button" onClick={() => setEditing(null)}>{t('cancel')}</button></div>
      </form> : null}
    </section>
    <section className="card" aria-busy={load.loading}>
      {load.error ? <div className="card-b"><Note kind="warn" role="alert">{t('brandsError')} {errorText(load.error)} <button className="btn sm" type="button" onClick={load.reload}>{t('retry')}</button></Note></div>
        : load.loading ? <Skeleton variant="table" rows={2} />
          : rows.length ? <div className="tw"><table className="t"><thead><tr><th>{t('brand')}</th><th>{t('sender')}</th><th>{t('name')}</th><th>{t('support')}</th><th /></tr></thead><tbody>{rows.map((b) => <tr key={b.id}>
            <td>{b.name}</td>
            <td className="mono sub">{b.email_from ?? '—'}</td>
            <td className="sub">{b.email_from_name ?? '—'}</td>
            <td className="mono sub">{b.support_email ?? '—'}</td>
            <td className="nw">{canUpdate ? <button className="btn sm" type="button" onClick={() => setEditing(b)}>{t('edit')}</button> : null}</td>
          </tr>)}</tbody></table></div>
            : <EmptyState title={t('noBrands')} text={t('noBrandsText')} />}
    </section>
  </>;
}

/* ------------------------------------------------------------------ Medios de pago */
function PaymentMethodsSection() {
  const { t } = useTranslation(NS);
  const can = useCan();
  const load = useLoad(() => can('billing.payment.create') ? hub.billing.paymentMethods() : Promise.resolve(null), []);
  const rows = load.data ?? [];
  if (!can('billing.payment.create')) return <section className="card card-b"><Note kind="warn">{t('noPaymentPermission')}</Note></section>;
  return <section className="card" aria-busy={load.loading}>
    <div className="card-h"><h2 className="sec">{t('availableMethods')}</h2></div>
    <div className="card-b"><p className="sub">{t('paymentsHelp')}</p></div>
    {load.error ? <div className="card-b"><Note kind="warn" role="alert">{t('methodsError')} {errorText(load.error)} <button className="btn sm" type="button" onClick={load.reload}>{t('retry')}</button></Note></div>
      : load.loading ? <Skeleton variant="table" rows={2} />
        : rows.length ? <div className="tw"><table className="t"><thead><tr><th>{t('method')}</th><th>{t('code')}</th><th>{t('inPortal')}</th><th>{t('needsProof')}</th></tr></thead><tbody>{rows.map((m) => <tr key={m.id}>
          <td>{m.name}</td><td className="mono sub">{m.code}</td><td>{m.available_in_portal ? <Chip kind="ok">{t('yes')}</Chip> : <Chip kind="neutral">{t('no')}</Chip>}</td><td className="sub">{m.requires_proof ? t('yes') : t('no')}</td>
        </tr>)}</tbody></table></div>
          : <EmptyState title={t('noMethods')} text={t('noMethodsText')} />}
  </section>;
}
