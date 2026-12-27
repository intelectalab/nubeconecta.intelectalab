import { useEffect, useState } from 'react';
import { isProblem, type DomainExtension, type DomainExtensionInput, type DomainTldPrice, type DomainTldPriceInput, type DomainTldOperation } from '@hub/api';
import { useApp } from '../../../app/context';
import { DataTable, type Column } from '../../../components/DataTable';
import { Sheet } from '../../../components/Modal';
import { Icon } from '../../../components/Icon';
import { Chip, EmptyState, Note, Select, Skeleton, Spinner, Switch, Tabs, Toolbar } from '../../../components/ui';
import { errorText, useCan, useLoad } from '../clientes/shared';
import { catalogApi } from './shared';
import { hub } from '../../../auth/client';
import { useTranslation } from 'react-i18next';
import type { TFunction } from 'i18next';
import i18n from '../../../i18n';

const NS = 'catalogo-domains';
i18n.addResourceBundle('es', NS, {
  op_register: 'Registro',
  op_renew: 'Renovación',
  op_transfer: 'Transferencia',
  op_restore: 'Restauración',
  tabExtensions: 'Extensiones',
  tabPrices: 'Precios TLD',
  registrar: 'Registrador',
  onlineSale: 'Venta online',
  transfer: 'Transferencia',
  featured: 'Destacado',
  order: 'Orden',
  active: 'Activo',
  yes: 'Sí',
  no: 'No',
  edit: 'Editar',
  remove: 'Quitar',
  operation: 'Operación',
  currency: 'Moneda',
  price: 'Precio',
  validFrom: 'Vigencia desde',
  validTo: 'Vigencia hasta',
  extensionRemoved: 'Extensión quitada',
  extensionRemoveError: 'No se pudo quitar la extensión',
  priceRemoved: 'Precio quitado',
  priceRemoveError: 'No se pudo quitar el precio',
  tabsLabel: 'Secciones de dominios',
  extensionsCount: '{{n}} extensiones',
  newExtension: 'Nueva extensión',
  extensionsLoadError: 'No se pudieron cargar las extensiones:',
  retry: 'Reintentar',
  extensionsCaption: 'Extensiones de dominio',
  noExtensions: 'Sin extensiones',
  noExtensionsText: 'Agregue las extensiones de dominio que ofrece el catálogo.',
  pricesCount: '{{n}} precios',
  newPrice: 'Nuevo precio',
  pricesLoadError: 'No se pudieron cargar los precios:',
  pricesCaption: 'Precios de dominios TLD',
  noPrices: 'Sin precios TLD',
  noPricesText: 'Agregue el primer precio para una operación de dominio.',
  extensionUpdated: 'Extensión actualizada',
  extensionCreated: 'Extensión creada',
  extensionSaveError: 'No se pudo guardar la extensión',
  conflict: 'Cambió en otra sesión. Se recargaron los datos.',
  checkFields: 'Revise los campos. {{error}}',
  editTitle: 'Editar {{tld}}',
  domainCatalog: 'Catálogo de dominios',
  exampleTld: 'Por ejemplo .com',
  defaultRegistrar: 'Registrador predeterminado',
  chooseProvider: 'Elegir proveedor…',
  minMargin: 'Margen mínimo (%)',
  optional: 'Opcional',
  allowsTransferIn: 'Permite transferencias entrantes',
  saving: 'Guardando…',
  save: 'Guardar',
  priceUpdated: 'Precio actualizado',
  priceCreated: 'Precio creado',
  priceSaveError: 'No se pudo guardar el precio',
  editPriceTitle: 'Editar precio {{tld}}',
  newPriceTitle: 'Nuevo precio TLD',
  newPriceSub: 'Alta de vigencia y costos',
  provider: 'Proveedor',
  years: 'Años',
  yearsHint: 'De 1 a 10',
  yearsSummary: '{{n}} año(s)',
  costMinor: 'Costo (minor units)',
  minorHint: 'Ingresar centavos; 1234 = 12.34',
  costCurrency: 'Moneda del costo',
  currencyHint: 'Código de moneda, por ejemplo USD',
  priceMinor: 'Precio (minor units)',
  priceCurrency: 'Moneda del precio',
  pen: 'PEN · Soles',
  usd: 'USD · Dólares',
  validToHint: 'Opcional; vacío para dejar sin fecha final',
  linkedExtension: 'Extensión asociada (opcional)',
  none: '— Ninguna —',
});
i18n.addResourceBundle('en', NS, {
  op_register: 'Registration',
  op_renew: 'Renewal',
  op_transfer: 'Transfer',
  op_restore: 'Restore',
  tabExtensions: 'Extensions',
  tabPrices: 'TLD prices',
  registrar: 'Registrar',
  onlineSale: 'Online sale',
  transfer: 'Transfer',
  featured: 'Featured',
  order: 'Order',
  active: 'Active',
  yes: 'Yes',
  no: 'No',
  edit: 'Edit',
  remove: 'Remove',
  operation: 'Operation',
  currency: 'Currency',
  price: 'Price',
  validFrom: 'Valid from',
  validTo: 'Valid until',
  extensionRemoved: 'Extension removed',
  extensionRemoveError: 'Could not remove the extension',
  priceRemoved: 'Price removed',
  priceRemoveError: 'Could not remove the price',
  tabsLabel: 'Domain sections',
  extensionsCount: '{{n}} extensions',
  newExtension: 'New extension',
  extensionsLoadError: 'Could not load the extensions:',
  retry: 'Retry',
  extensionsCaption: 'Domain extensions',
  noExtensions: 'No extensions',
  noExtensionsText: 'Add the domain extensions offered in the catalog.',
  pricesCount: '{{n}} prices',
  newPrice: 'New price',
  pricesLoadError: 'Could not load the prices:',
  pricesCaption: 'TLD domain prices',
  noPrices: 'No TLD prices',
  noPricesText: 'Add the first price for a domain operation.',
  extensionUpdated: 'Extension updated',
  extensionCreated: 'Extension created',
  extensionSaveError: 'Could not save the extension',
  conflict: 'It was changed in another session. The data was reloaded.',
  checkFields: 'Check the fields. {{error}}',
  editTitle: 'Edit {{tld}}',
  domainCatalog: 'Domain catalog',
  exampleTld: 'For example .com',
  defaultRegistrar: 'Default registrar',
  chooseProvider: 'Choose provider…',
  minMargin: 'Minimum margin (%)',
  optional: 'Optional',
  allowsTransferIn: 'Allows incoming transfers',
  saving: 'Saving…',
  save: 'Save',
  priceUpdated: 'Price updated',
  priceCreated: 'Price created',
  priceSaveError: 'Could not save the price',
  editPriceTitle: 'Edit price {{tld}}',
  newPriceTitle: 'New TLD price',
  newPriceSub: 'New validity period and costs',
  provider: 'Provider',
  years: 'Years',
  yearsHint: 'From 1 to 10',
  yearsSummary: '{{n}} year(s)',
  costMinor: 'Cost (minor units)',
  minorHint: 'Enter cents; 1234 = 12.34',
  costCurrency: 'Cost currency',
  currencyHint: 'Currency code, for example USD',
  priceMinor: 'Price (minor units)',
  priceCurrency: 'Price currency',
  pen: 'PEN · Peruvian soles',
  usd: 'USD · US dollars',
  validToHint: 'Optional; leave empty for no end date',
  linkedExtension: 'Linked extension (optional)',
  none: '— None —',
});

type ExtensionDraft = {
  tld: string; default_registrar_id: string; min_margin_percent: string;
  sellable_online: boolean; allows_transfer_in: boolean; is_featured: boolean; sort_order: string; is_active: boolean;
};
type PriceDraft = {
  tld: string; provider_id: string; operation: DomainTldOperation; years: string;
  cost_minor: string; cost_currency: string; price_minor: string; currency: 'PEN' | 'USD';
  effective_from: string; effective_to: string; domain_extension_id: string;
};
const initialExtension = (): ExtensionDraft => ({ tld: '', default_registrar_id: '', min_margin_percent: '', sellable_online: true, allows_transfer_in: true, is_featured: false, sort_order: '0', is_active: true });
const initialPrice = (): PriceDraft => ({ tld: '', provider_id: '', operation: 'register', years: '1', cost_minor: '', cost_currency: 'USD', price_minor: '', currency: 'PEN', effective_from: new Date().toISOString().slice(0, 10), effective_to: '', domain_extension_id: '' });
const shortId = (id: string) => `${id.slice(0, 8)}…`;
const operationKeys: DomainTldOperation[] = ['register', 'renew', 'transfer', 'restore'];
const operationLabel = (t: TFunction, value: DomainTldOperation) => operationKeys.includes(value) ? t(`op_${value}`) : value;

export function DomainsPanel() {
  const { t } = useTranslation(NS);
  const [tab, setTab] = useState('extensions');
  const [extensionEditor, setExtensionEditor] = useState<{ item?: DomainExtension } | null>(null);
  const [priceEditor, setPriceEditor] = useState<{ item?: DomainTldPrice } | null>(null);
  const extensions = useLoad(() => catalogApi.domainExtensions.list({ size: 100, sort: 'sort_order' }), []);
  const prices = useLoad(() => catalogApi.domainTldPrices.list({ size: 100, sort: 'effective_from' }), []);
  const extensionRows = extensions.data?.data ?? [];
  const priceRows = prices.data?.data ?? [];
  const tabs = [{ id: 'extensions', label: t('tabExtensions') }, { id: 'prices', label: t('tabPrices') }];

  const extensionColumns: Column<DomainExtension>[] = [
    { key: 'tld', header: 'TLD', className: 'mono nw', render: (x) => <button type="button" className="rowlink" style={{ background: 'none', border: 0, padding: 0, cursor: 'pointer' }} onClick={() => setExtensionEditor({ item: x })}>{x.tld}</button> },
    { key: 'registrar', header: t('registrar'), className: 'mono', render: (x) => shortId(x.default_registrar_id) },
    { key: 'online', header: t('onlineSale'), render: (x) => x.sellable_online ? t('yes') : t('no') },
    { key: 'transfer', header: t('transfer'), render: (x) => x.allows_transfer_in ? t('yes') : t('no') },
    { key: 'featured', header: t('featured'), render: (x) => x.is_featured ? t('yes') : t('no') },
    { key: 'order', header: t('order'), align: 'r', render: (x) => x.sort_order },
    { key: 'active', header: t('active'), render: (x) => <Chip kind={x.is_active ? 'ok' : ''}>{x.is_active ? t('yes') : t('no')}</Chip> },
    { key: 'actions', header: '', render: (x) => <span style={{ display: 'flex', gap: 6 }}>{canUpdateExtension() ? <button type="button" className="btn sm" onClick={() => setExtensionEditor({ item: x })}>{t('edit')}</button> : null}{canDeleteExtension() ? <button type="button" className="btn sm" onClick={() => void removeExtension(x)}>{t('remove')}</button> : null}</span> },
  ];
  const priceColumns: Column<DomainTldPrice>[] = [
    { key: 'tld', header: 'TLD', className: 'mono nw', render: (x) => <button type="button" className="rowlink" style={{ background: 'none', border: 0, padding: 0, cursor: 'pointer' }} onClick={() => setPriceEditor({ item: x })}>{x.tld}</button> },
    { key: 'op', header: t('operation'), render: (x) => operationLabel(t, x.operation) },
    { key: 'currency', header: t('currency'), className: 'nw', render: (x) => x.currency },
    { key: 'price', header: t('price'), align: 'r', className: 'nw', render: (x) => `${x.currency} ${(x.price_minor / 100).toFixed(2)}` },
    { key: 'from', header: t('validFrom'), className: 'nw', render: (x) => x.effective_from },
    { key: 'to', header: t('validTo'), className: 'nw', render: (x) => x.effective_to ?? '—' },
    { key: 'actions', header: '', render: (x) => <span style={{ display: 'flex', gap: 6 }}>{canUpdatePrice() ? <button type="button" className="btn sm" onClick={() => setPriceEditor({ item: x })}>{t('edit')}</button> : null}{canDeletePrice() ? <button type="button" className="btn sm" onClick={() => void removePrice(x)}>{t('remove')}</button> : null}</span> },
  ];

  const can = useCan();
  const { toast } = useApp();
  function canUpdateExtension() { return can('catalog.domain_extension.update'); }
  function canDeleteExtension() { return can('catalog.domain_extension.delete'); }
  function canUpdatePrice() { return can('catalog.domain_tld_price.update'); }
  function canDeletePrice() { return can('catalog.domain_tld_price.delete'); }
  async function removeExtension(x: DomainExtension) {
    try { await catalogApi.domainExtensions.remove(x.id); toast(t('extensionRemoved'), x.tld); extensions.reload(); }
    catch (e) { toast(t('extensionRemoveError'), errorText(e), 'err'); if (isProblem(e) && e.status === 409) extensions.reload(); }
  }
  async function removePrice(x: DomainTldPrice) {
    try { await catalogApi.domainTldPrices.remove(x.id); toast(t('priceRemoved'), `${x.tld} · ${operationLabel(t, x.operation)}`); prices.reload(); }
    catch (e) { toast(t('priceRemoveError'), errorText(e), 'err'); if (isProblem(e) && e.status === 409) prices.reload(); }
  }

  return <>
    <Tabs tabs={tabs} value={tab} onChange={setTab} label={t('tabsLabel')} style={{ marginBottom: 14 }} />
    {tab === 'extensions' ? <section className="card" aria-busy={extensions.loading}>
      <Toolbar count={extensions.loading ? <Spinner size="sm" /> : t('extensionsCount', { n: extensionRows.length })}>
        {can('catalog.domain_extension.create') ? <button type="button" className="btn primary" onClick={() => setExtensionEditor({})}><Icon name="plus" size="sm" /> {t('newExtension')}</button> : null}
      </Toolbar>
      {extensions.error ? <div className="card-b"><Note kind="warn" role="alert">{t('extensionsLoadError')} {errorText(extensions.error)} <button type="button" className="btn sm" onClick={extensions.reload}>{t('retry')}</button></Note></div>
        : extensions.loading ? <Skeleton variant="table" rows={5} />
          : extensionRows.length ? <DataTable columns={extensionColumns} rows={extensionRows} rowKey={(x) => x.id} caption={t('extensionsCaption')} />
            : <EmptyState title={t('noExtensions')} text={t('noExtensionsText')} />}
    </section> : <section className="card" aria-busy={prices.loading}>
      <Toolbar count={prices.loading ? <Spinner size="sm" /> : t('pricesCount', { n: priceRows.length })}>
        {can('catalog.domain_tld_price.create') ? <button type="button" className="btn primary" onClick={() => setPriceEditor({})}><Icon name="plus" size="sm" /> {t('newPrice')}</button> : null}
      </Toolbar>
      {prices.error ? <div className="card-b"><Note kind="warn" role="alert">{t('pricesLoadError')} {errorText(prices.error)} <button type="button" className="btn sm" onClick={prices.reload}>{t('retry')}</button></Note></div>
        : prices.loading ? <Skeleton variant="table" rows={5} />
          : priceRows.length ? <DataTable columns={priceColumns} rows={priceRows} rowKey={(x) => x.id} caption={t('pricesCaption')} />
            : <EmptyState title={t('noPrices')} text={t('noPricesText')} />}
    </section>}
    {extensionEditor ? <ExtensionEditor item={extensionEditor.item} onClose={() => setExtensionEditor(null)} onSaved={() => { setExtensionEditor(null); extensions.reload(); }} /> : null}
    {priceEditor ? <PriceEditor item={priceEditor.item} onClose={() => setPriceEditor(null)} onSaved={() => { setPriceEditor(null); prices.reload(); }} /> : null}
  </>;
}

function ExtensionEditor({ item, onClose, onSaved }: { item?: DomainExtension; onClose: () => void; onSaved: () => void }) {
  const { t } = useTranslation(NS);
  const { toast } = useApp();
  const can = useCan();
  const [draft, setDraft] = useState<ExtensionDraft>(initialExtension);
  const [busy, setBusy] = useState(false);
  const providers = useLoad(() => hub.providers.list({ size: 200 }), []);
  const allowed = item ? can('catalog.domain_extension.update') : can('catalog.domain_extension.create');
  useEffect(() => { if (item) setDraft({ tld: item.tld, default_registrar_id: item.default_registrar_id, min_margin_percent: item.min_margin_percent == null ? '' : String(item.min_margin_percent), sellable_online: item.sellable_online, allows_transfer_in: item.allows_transfer_in, is_featured: item.is_featured, sort_order: String(item.sort_order), is_active: item.is_active }); }, [item]);
  const save = async () => {
    const input: DomainExtensionInput = { tld: draft.tld.trim(), default_registrar_id: draft.default_registrar_id.trim(), min_margin_percent: draft.min_margin_percent === '' ? null : Number(draft.min_margin_percent), sellable_online: draft.sellable_online, allows_transfer_in: draft.allows_transfer_in, is_featured: draft.is_featured, sort_order: Number(draft.sort_order), is_active: draft.is_active };
    setBusy(true);
    try {
      if (item) await catalogApi.domainExtensions.update(item.id, item.version, input);
      else await catalogApi.domainExtensions.create(input);
      toast(item ? t('extensionUpdated') : t('extensionCreated'), input.tld); onSaved();
    } catch (e) {
      const conflict = isProblem(e) && e.status === 409;
      toast(t('extensionSaveError'), conflict ? t('conflict') : isProblem(e) && e.status === 422 ? t('checkFields', { error: errorText(e) }) : errorText(e), 'err');
      if (conflict) onSaved();
    } finally { setBusy(false); }
  };
  const set = <K extends keyof ExtensionDraft>(key: K, value: ExtensionDraft[K]) => setDraft((x) => ({ ...x, [key]: value }));
  return <Sheet open onClose={onClose} title={item ? t('editTitle', { tld: item.tld }) : t('newExtension')} sub={t('domainCatalog')}>
    <div style={{ display: 'grid', gap: 12 }}>
      <DomainField label="TLD" value={draft.tld} disabled={!allowed} hint={t('exampleTld')} onChange={(v) => set('tld', v)} />
      <label className="field">{t('defaultRegistrar')}<Select value={draft.default_registrar_id} disabled={!allowed} options={[['', t('chooseProvider')], ...(providers.data?.data ?? []).map((p) => [p.id, `${p.name} (${p.code})`] as [string, string])]} onChange={(v) => set('default_registrar_id', v)} /></label>
      <div className="grid g-2"><DomainField label={t('minMargin')} type="number" value={draft.min_margin_percent} disabled={!allowed} hint={t('optional')} onChange={(v) => set('min_margin_percent', v)} /><DomainField label={t('order')} type="number" value={draft.sort_order} disabled={!allowed} onChange={(v) => set('sort_order', v)} /></div>
      <SwitchRow label={t('onlineSale')} checked={draft.sellable_online} disabled={!allowed} onChange={(v) => set('sellable_online', v)} />
      <SwitchRow label={t('allowsTransferIn')} checked={draft.allows_transfer_in} disabled={!allowed} onChange={(v) => set('allows_transfer_in', v)} />
      <SwitchRow label={t('featured')} checked={draft.is_featured} disabled={!allowed} onChange={(v) => set('is_featured', v)} />
      <SwitchRow label={t('active')} checked={draft.is_active} disabled={!allowed} onChange={(v) => set('is_active', v)} />
      {allowed ? <button type="button" className="btn primary" disabled={busy || !draft.tld.trim() || !draft.default_registrar_id.trim() || draft.sort_order === ''} onClick={() => void save()}>{busy ? t('saving') : t('save')}</button> : null}
    </div>
  </Sheet>;
}

function PriceEditor({ item, onClose, onSaved }: { item?: DomainTldPrice; onClose: () => void; onSaved: () => void }) {
  const { t } = useTranslation(NS);
  const { toast } = useApp();
  const can = useCan();
  const [draft, setDraft] = useState<PriceDraft>(initialPrice);
  const [busy, setBusy] = useState(false);
  const priceProviders = useLoad(() => hub.providers.list({ size: 200 }), []);
  const exts = useLoad(() => catalogApi.domainExtensions.list({ size: 200 }), []);
  const allowed = item ? can('catalog.domain_tld_price.update') : can('catalog.domain_tld_price.create');
  useEffect(() => { if (item) setDraft({ tld: item.tld, provider_id: item.provider_id, operation: item.operation, years: String(item.years), cost_minor: String(item.cost_minor), cost_currency: item.cost_currency, price_minor: String(item.price_minor), currency: item.currency, effective_from: item.effective_from, effective_to: item.effective_to ?? '', domain_extension_id: item.domain_extension_id ?? '' }); }, [item]);
  const save = async () => {
    let input: DomainTldPriceInput;
    if (item) {
      // El endpoint de actualización solo admite estos cuatro campos.
      input = { cost_minor: Number(draft.cost_minor), cost_currency: draft.cost_currency.trim(), price_minor: Number(draft.price_minor), effective_to: draft.effective_to || null };
    } else {
      input = { tld: draft.tld.trim(), provider_id: draft.provider_id.trim(), operation: draft.operation, years: Number(draft.years), cost_minor: Number(draft.cost_minor), cost_currency: draft.cost_currency.trim(), price_minor: Number(draft.price_minor), currency: draft.currency, effective_from: draft.effective_from, effective_to: draft.effective_to || null, domain_extension_id: draft.domain_extension_id.trim() || null };
    }
    setBusy(true);
    try {
      if (item) await catalogApi.domainTldPrices.update(item.id, item.version, input);
      else await catalogApi.domainTldPrices.create(input);
      toast(item ? t('priceUpdated') : t('priceCreated'), item?.tld ?? draft.tld); onSaved();
    } catch (e) {
      const conflict = isProblem(e) && e.status === 409;
      toast(t('priceSaveError'), conflict ? t('conflict') : isProblem(e) && e.status === 422 ? t('checkFields', { error: errorText(e) }) : errorText(e), 'err');
      if (conflict) onSaved();
    } finally { setBusy(false); }
  };
  const set = <K extends keyof PriceDraft>(key: K, value: PriceDraft[K]) => setDraft((x) => ({ ...x, [key]: value }));
  const valid = draft.cost_minor !== '' && draft.price_minor !== '' && draft.cost_currency.trim() && (item || (draft.tld.trim() && draft.provider_id.trim() && draft.effective_from && Number(draft.years) >= 1 && Number(draft.years) <= 10));
  return <Sheet open onClose={onClose} title={item ? t('editPriceTitle', { tld: item.tld }) : t('newPriceTitle')} sub={item ? `${operationLabel(t, item.operation)} · ${item.currency} · ${item.effective_from}` : t('newPriceSub')}>
    <div style={{ display: 'grid', gap: 12 }}>
      {!item ? <>
        <div className="grid g-2"><DomainField label="TLD" value={draft.tld} disabled={!allowed} hint={t('exampleTld')} onChange={(v) => set('tld', v)} /><label className="field">{t('provider')}<Select value={draft.provider_id} disabled={!allowed} options={[['', t('chooseProvider')], ...(priceProviders.data?.data ?? []).map((p) => [p.id, `${p.name} (${p.code})`] as [string, string])]} onChange={(v) => set('provider_id', v)} /></label></div>
        <div className="grid g-2"><label className="field">{t('operation')}<Select value={draft.operation} disabled={!allowed} options={operationKeys.map((key) => [key, t(`op_${key}`)] as [string, string])} onChange={(v) => set('operation', v as DomainTldOperation)} /></label><DomainField label={t('years')} type="number" value={draft.years} disabled={!allowed} hint={t('yearsHint')} onChange={(v) => set('years', v)} /></div>
      </> : <p className="sub">{item.tld} · {operationLabel(t, item.operation)} · {t('yearsSummary', { n: item.years })} · {item.currency}</p>}
      <div className="grid g-2"><DomainField label={t('costMinor')} type="number" value={draft.cost_minor} disabled={!allowed} hint={t('minorHint')} onChange={(v) => set('cost_minor', v)} /><DomainField label={t('costCurrency')} value={draft.cost_currency} disabled={!allowed} hint={t('currencyHint')} onChange={(v) => set('cost_currency', v)} /></div>
      <div className="grid g-2"><DomainField label={t('priceMinor')} type="number" value={draft.price_minor} disabled={!allowed} hint={t('minorHint')} onChange={(v) => set('price_minor', v)} />{!item ? <label className="field">{t('priceCurrency')}<Select value={draft.currency} disabled={!allowed} options={[["PEN", t('pen')], ['USD', t('usd')]]} onChange={(v) => set('currency', v as 'PEN' | 'USD')} /></label> : null}</div>
      {!item ? <div className="grid g-2"><DomainField label={t('validFrom')} type="date" value={draft.effective_from} disabled={!allowed} onChange={(v) => set('effective_from', v)} /><DomainField label={t('validTo')} type="date" value={draft.effective_to} disabled={!allowed} hint={t('optional')} onChange={(v) => set('effective_to', v)} /></div> : <DomainField label={t('validTo')} type="date" value={draft.effective_to} disabled={!allowed} hint={t('validToHint')} onChange={(v) => set('effective_to', v)} />}
      {!item ? <label className="field">{t('linkedExtension')}<Select value={draft.domain_extension_id} disabled={!allowed} options={[['', t('none')], ...(exts.data?.data ?? []).map((x) => [x.id, x.tld] as [string, string])]} onChange={(v) => set('domain_extension_id', v)} /></label> : null}
      {allowed ? <button type="button" className="btn primary" disabled={busy || !valid} onClick={() => void save()}>{busy ? t('saving') : t('save')}</button> : null}
    </div>
  </Sheet>;
}

function DomainField({ label, value, onChange, disabled, hint, type = 'text' }: { label: string; value: string; onChange: (value: string) => void; disabled?: boolean; hint?: string; type?: string }) {
  return <label className="field">{label}<input className="input" type={type} value={value} disabled={disabled} onChange={(e) => onChange(e.target.value)} />{hint ? <small className="hint">{hint}</small> : null}</label>;
}
function SwitchRow({ label, checked, disabled, onChange }: { label: string; checked: boolean; disabled?: boolean; onChange: (value: boolean) => void }) {
  return <div style={{ display: 'flex', alignItems: 'center', gap: 10 }}><span>{label}</span><Switch checked={checked} disabled={disabled} label={label} onChange={onChange} /></div>;
}
