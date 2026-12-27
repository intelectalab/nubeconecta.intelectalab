/**
 * Gestor de «ajustes por ámbito» (herencia de settings: global → marca → producto → cliente → contrato, docs/09).
 * La pantalla principal edita el valor global; este panel gestiona las excepciones por marca, producto,
 * cliente o contrato para un ajuste concreto, según los niveles (`levels`) que ese ajuste admite.
 * Reusa la API real: settings.get (definición + overrides), settings.put (alta/edición) y settings.remove (quita el override).
 */
import { useEffect, useMemo, useRef, useState } from 'react';
import { useTranslation } from 'react-i18next';
import i18n from '../../../i18n';
import { isProblem, type SettingDetail, type SettingOverride, type SettingScope, type SettingValue } from '@hub/api';
import { useApp } from '../../../app/context';
import { Sheet } from '../../../components/Modal';
import { Chip, EmptyState, Note, Select, Skeleton, Switch } from '../../../components/ui';
import { DataTable, type Column } from '../../../components/DataTable';
import { Icon } from '../../../components/Icon';
import { CustomerSearch } from '../clientes/CustomerSearch';
import { errorText, hub, settingsApi, useCan } from './shared';

const NS = 'config-scope-overrides';
i18n.addResourceBundle('es', NS, {
  scopeBrand: 'Marca',
  scopeProduct: 'Producto',
  scopeCustomer: 'Cliente',
  scopeContract: 'Contrato',
  sourceGlobal: 'Valor global',
  sourceDefault: 'Valor por defecto',
  sourceUndefined: 'Sin definir',
  yes: 'Sí',
  no: 'No',
  confirmRemove: '¿Quitar la excepción de {{scope}} «{{name}}»? El valor volverá a heredarse.',
  removed: 'Excepción eliminada',
  removeFailed: 'No se pudo eliminar',
  checkData: 'Revise los datos.',
  colScope: 'Ámbito',
  colEntity: 'Entidad',
  colValue: 'Valor',
  colActions: 'Acciones',
  removeAria: 'Quitar excepción {{scope}}',
  sheetTitle: 'Ajustes por ámbito · {{label}}',
  effective: 'Efectivo: {{value}} ({{source}})',
  retry: 'Reintentar',
  onlyGlobal: 'Este ajuste solo admite valor global; no se puede variar por ámbito.',
  overrides: 'Excepciones',
  caption: 'Excepciones por ámbito',
  emptyTitle: 'Sin excepciones',
  emptyText: 'Todas las marcas, productos y clientes heredan el valor global.',
  readOnly: 'Solo lectura: requiere {{permission}}.',
  invalidJson: 'JSON inválido.',
  saved: 'Excepción guardada',
  invalidData: 'Revise los datos (valor o entidad no válidos).',
  addTitle: 'Agregar excepción',
  pickBrand: 'Elija una marca…',
  pickProduct: 'Elija un producto…',
  contractPh: 'UUID del contrato',
  valueForScope: 'Valor para este ámbito',
  on: 'Activado',
  off: 'Desactivado',
  saving: 'Guardando…',
  saveOverride: 'Guardar excepción',
}, true, true);
i18n.addResourceBundle('en', NS, {
  scopeBrand: 'Brand',
  scopeProduct: 'Product',
  scopeCustomer: 'Customer',
  scopeContract: 'Contract',
  sourceGlobal: 'Global value',
  sourceDefault: 'Default value',
  sourceUndefined: 'Not set',
  yes: 'Yes',
  no: 'No',
  confirmRemove: 'Remove the {{scope}} override “{{name}}”? The value will be inherited again.',
  removed: 'Override removed',
  removeFailed: 'Could not remove',
  checkData: 'Check the data.',
  colScope: 'Scope',
  colEntity: 'Entity',
  colValue: 'Value',
  colActions: 'Actions',
  removeAria: 'Remove {{scope}} override',
  sheetTitle: 'Settings by scope · {{label}}',
  effective: 'Effective: {{value}} ({{source}})',
  retry: 'Retry',
  onlyGlobal: 'This setting only accepts a global value; it cannot vary by scope.',
  overrides: 'Overrides',
  caption: 'Overrides by scope',
  emptyTitle: 'No overrides',
  emptyText: 'All brands, products and customers inherit the global value.',
  readOnly: 'Read-only: requires {{permission}}.',
  invalidJson: 'Invalid JSON.',
  saved: 'Override saved',
  invalidData: 'Check the data (invalid value or entity).',
  addTitle: 'Add override',
  pickBrand: 'Choose a brand…',
  pickProduct: 'Choose a product…',
  contractPh: 'Contract UUID',
  valueForScope: 'Value for this scope',
  on: 'On',
  off: 'Off',
  saving: 'Saving…',
  saveOverride: 'Save override',
}, true, true);
const tr = (key: string): string => i18n.t(key, { ns: NS });

/** Niveles gestionables desde este panel (el global se edita en el campo principal). */
const scopeLabels = (): Record<Exclude<SettingScope, 'global'>, string> => ({
  brand: tr('scopeBrand'),
  product: tr('scopeProduct'),
  customer: tr('scopeCustomer'),
  contract: tr('scopeContract'),
});
const sourceLabels = (): Record<string, string> => ({
  global: tr('sourceGlobal'), default: tr('sourceDefault'), brand: tr('scopeBrand'), product: tr('scopeProduct'), customer: tr('scopeCustomer'), contract: tr('scopeContract'), undefined: tr('sourceUndefined'),
});
// El motivo se guarda en el backend (bitácora): no depende del idioma de la interfaz.
const REASON_SCOPE: Record<Exclude<SettingScope, 'global'>, string> = { brand: 'Marca', product: 'Producto', customer: 'Cliente', contract: 'Contrato' };
const isUuid = (s: string) => /^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/i.test(s.trim());

/** Representación legible de un valor de ajuste para la tabla de overrides. */
function showValue(v: SettingValue, type: string, enumLabels?: Record<string, string>): string {
  if (v === null || v === undefined) return '—';
  if (type === 'boolean') return v === true ? tr('yes') : tr('no');
  if (type === 'enum') return enumLabels?.[String(v)] ?? String(v);
  if (type === 'json' || typeof v === 'object') return JSON.stringify(v);
  return String(v);
}

export function ScopeOverridesSheet({
  settingKey,
  label,
  enumLabels,
  onClose,
  onChanged,
}: {
  settingKey: string;
  label: string;
  enumLabels?: Record<string, string>;
  onClose: () => void;
  onChanged?: () => void;
}) {
  const { t } = useTranslation(NS);
  const { toast, brandNames } = useApp();
  const can = useCan();
  const [detail, setDetail] = useState<SettingDetail | null>(null);
  const [loading, setLoading] = useState(true);
  const [err, setErr] = useState<string | null>(null);
  const [brands, setBrands] = useState<[string, string][]>([]);
  const [products, setProducts] = useState<[string, string][]>([]);
  const [names, setNames] = useState<Record<string, string>>({});

  const load = async () => {
    setLoading(true);
    setErr(null);
    try {
      setDetail(await settingsApi.settings.get(settingKey));
    } catch (e) {
      setErr(errorText(e));
    } finally {
      setLoading(false);
    }
  };
  useEffect(() => {
    void load();
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [settingKey]);

  // Niveles distintos de 'global' que el ajuste admite (docs/09 levels).
  const scopes = useMemo(() => (detail?.levels ?? []).filter((l): l is Exclude<SettingScope, 'global'> => l !== 'global'), [detail]);
  const editable = !!detail && can(detail.edit_permission);
  const overrides = useMemo(() => (detail?.values ?? []).filter((v) => v.scope_type !== 'global'), [detail]);

  // Catálogos para los selectores de marca/producto (solo si el ajuste los admite).
  useEffect(() => {
    if (scopes.includes('brand') && brands.length === 0) {
      hub.brands.list({ size: 100, sort: 'name' }).then((r) => setBrands(r.data.map((b) => [b.id, b.name]))).catch(() => undefined);
    }
    if (scopes.includes('product') && products.length === 0) {
      hub.catalog.products.list({ size: 100 }).then((r) => setProducts(r.data.map((p) => [p.id, p.name]))).catch(() => undefined);
    }
  }, [scopes, brands.length, products.length]);

  // Resuelve el nombre de cada ámbito (marca por el mapa del contexto; producto/cliente bajo demanda).
  useEffect(() => {
    for (const o of overrides) {
      if (!o.scope_id || names[o.scope_id]) continue;
      if (o.scope_type === 'brand') {
        if (brandNames[o.scope_id]) setNames((m) => ({ ...m, [o.scope_id as string]: brandNames[o.scope_id as string] }));
      } else if (o.scope_type === 'product') {
        hub.catalog.products.get(o.scope_id).then((p) => setNames((m) => ({ ...m, [o.scope_id as string]: p.name }))).catch(() => undefined);
      } else if (o.scope_type === 'customer') {
        hub.customers.get(o.scope_id).then((c) => setNames((m) => ({ ...m, [o.scope_id as string]: c.trade_name || c.legal_name }))).catch(() => undefined);
      }
    }
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [overrides, brandNames]);

  const scopeName = (o: SettingOverride) => (o.scope_id ? names[o.scope_id] ?? `${o.scope_id.slice(0, 8)}…` : '—');

  const remove = async (o: SettingOverride) => {
    if (!window.confirm(t('confirmRemove', { scope: scopeLabels()[o.scope_type as Exclude<SettingScope, 'global'>], name: scopeName(o) }))) return;
    try {
      await settingsApi.settings.remove(settingKey, o.scope_type, o.scope_id ?? undefined, o.version);
      toast(t('removed'), label);
      await load();
      onChanged?.();
    } catch (e) {
      toast(t('removeFailed'), isProblem(e) && e.status === 422 ? t('checkData') : errorText(e), 'err');
      if (isProblem(e) && e.status === 409) void load();
    }
  };

  const columns: Column<SettingOverride>[] = [
    { key: 's', header: t('colScope'), render: (o) => <Chip kind="info">{scopeLabels()[o.scope_type as Exclude<SettingScope, 'global'>] ?? o.scope_type}</Chip> },
    { key: 'n', header: t('colEntity'), render: (o) => scopeName(o) },
    { key: 'v', header: t('colValue'), className: 'strong', render: (o) => showValue(o.value, detail?.type ?? 'string', enumLabels) },
    ...(editable
      ? [{ key: 'a', header: t('colActions'), render: (o: SettingOverride) => <button type="button" className="btn sm" onClick={() => void remove(o)} aria-label={t('removeAria', { scope: scopeLabels()[o.scope_type as Exclude<SettingScope, 'global'>] })}><Icon name="trash" size="sm" /></button> }]
      : []),
  ];

  return (
    <Sheet open onClose={onClose} title={t('sheetTitle', { label })} sub={detail ? <Chip kind="info">{t('effective', { value: showValue(detail.effective.value, detail.type, enumLabels), source: sourceLabels()[detail.effective.source] ?? detail.effective.source })}</Chip> : undefined}>
      {loading ? (
        <Skeleton rows={4} />
      ) : err ? (
        <Note kind="warn" icon="tri" role="alert">
          {err} <button type="button" className="btn sm" onClick={() => void load()}>{t('retry')}</button>
        </Note>
      ) : !detail ? null : (
        <>
          <p className="sub" style={{ marginTop: 0 }}>{detail.description}</p>
          {scopes.length === 0 ? (
            <Note icon="info">{t('onlyGlobal')}</Note>
          ) : (
            <>
              <h3 style={{ margin: '12px 0 8px' }}>{t('overrides')}</h3>
              {overrides.length ? (
                <DataTable rows={overrides} rowKey={(o) => `${o.scope_type}:${o.scope_id}`} columns={columns} caption={t('caption')} />
              ) : (
                <EmptyState title={t('emptyTitle')} text={t('emptyText')} icon="layers" />
              )}
              {editable ? (
                <AddOverride
                  detail={detail}
                  scopes={scopes}
                  brands={brands}
                  products={products}
                  enumLabels={enumLabels}
                  onSaved={async () => {
                    await load();
                    onChanged?.();
                  }}
                />
              ) : (
                <Note kind="warn" icon="lock" style={{ marginTop: 12 }}>{t('readOnly', { permission: detail.edit_permission })}</Note>
              )}
            </>
          )}
        </>
      )}
    </Sheet>
  );
}

/** Formulario de alta de una excepción: ámbito + entidad + valor (del tipo del ajuste). */
function AddOverride({
  detail,
  scopes,
  brands,
  products,
  enumLabels,
  onSaved,
}: {
  detail: SettingDetail;
  scopes: Exclude<SettingScope, 'global'>[];
  brands: [string, string][];
  products: [string, string][];
  enumLabels?: Record<string, string>;
  onSaved: () => Promise<void>;
}) {
  const { t } = useTranslation(NS);
  const { toast } = useApp();
  const [scope, setScope] = useState<Exclude<SettingScope, 'global'>>(scopes[0]);
  const [scopeId, setScopeId] = useState('');
  const [value, setValue] = useState<SettingValue>(detail.effective.value ?? detail.default);
  const [jsonText, setJsonText] = useState(() => JSON.stringify(detail.effective.value ?? detail.default ?? {}, null, 2));
  const [busy, setBusy] = useState(false);
  const [err, setErr] = useState('');
  const idemReset = useRef(0);

  const resetId = () => setScopeId('');
  const idValid = scope === 'customer' ? isUuid(scopeId) : scope === 'contract' ? isUuid(scopeId) : !!scopeId;

  const save = async () => {
    if (!idValid || busy) return;
    let v: SettingValue = value;
    if (detail.type === 'json') {
      try {
        v = JSON.parse(jsonText) as SettingValue;
      } catch {
        setErr(t('invalidJson'));
        return;
      }
    }
    setBusy(true);
    setErr('');
    try {
      await settingsApi.settings.put(detail.key, { scope_type: scope, scope_id: scopeId.trim(), value: v, reason: `Excepción por ${REASON_SCOPE[scope]}` });
      toast(t('saved'), `${scopeLabels()[scope]} · ${detail.key}`);
      resetId();
      idemReset.current += 1;
      await onSaved();
    } catch (e) {
      setErr(isProblem(e) && e.status === 422 ? t('invalidData') : errorText(e));
    } finally {
      setBusy(false);
    }
  };

  return (
    <div className="card" style={{ marginTop: 16, padding: 12 }}>
      <h4 style={{ margin: '0 0 8px' }}>{t('addTitle')}</h4>
      {err ? (
        <Note kind="warn" icon="tri" role="alert" style={{ marginBottom: 8 }}>
          {err}
        </Note>
      ) : null}
      <div className="form-grid">
        {scopes.length > 1 ? (
          <label className="field">
            {t('colScope')}
            <Select value={scope} onChange={(v) => { setScope(v as Exclude<SettingScope, 'global'>); resetId(); }} options={scopes.map((s): [string, string] => [s, scopeLabels()[s]])} />
          </label>
        ) : null}
        <div className="field">
          {scopeLabels()[scope]}
          {scope === 'brand' ? (
            <Select value={scopeId} onChange={setScopeId} options={[['', t('pickBrand')], ...brands]} />
          ) : scope === 'product' ? (
            <Select value={scopeId} onChange={setScopeId} options={[['', t('pickProduct')], ...products]} />
          ) : scope === 'customer' ? (
            <CustomerSearch value={scopeId} onChange={(id) => setScopeId(id ?? '')} />
          ) : (
            <input className="input" value={scopeId} placeholder={t('contractPh')} onChange={(e) => setScopeId(e.target.value)} />
          )}
        </div>
      </div>
      <label className="field full" style={{ marginTop: 8 }}>
        {t('valueForScope')}
        {detail.type === 'boolean' ? (
          <Switch checked={value === true} onChange={(v) => setValue(v)}>
            {value === true ? t('on') : t('off')}
          </Switch>
        ) : detail.type === 'enum' ? (
          <Select value={String(value ?? '')} onChange={(v) => setValue(v === '' ? null : v)} options={[['', '—'], ...(detail.enum_values ?? []).map((v): [string, string] => [v, enumLabels?.[v] ?? v])]} />
        ) : ['integer', 'decimal', 'number'].includes(detail.type) ? (
          <input className="input" type="number" step={detail.type === 'integer' ? 1 : 'any'} value={value == null ? '' : String(value)} onChange={(e) => setValue(e.target.value === '' ? null : Number(e.target.value))} />
        ) : detail.type === 'json' ? (
          <textarea className="input" rows={4} value={jsonText} onChange={(e) => setJsonText(e.target.value)} />
        ) : (
          <input className="input" value={String(value ?? '')} onChange={(e) => setValue(e.target.value)} />
        )}
      </label>
      <button type="button" className="btn primary" style={{ marginTop: 8 }} disabled={!idValid || busy} onClick={() => void save()}>
        {busy ? t('saving') : t('saveOverride')}
      </button>
    </div>
  );
}
