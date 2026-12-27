/**
 * P-CUS-02 · Formulario de cliente (alta y edición) contra la API real.
 *
 * - 422: errores RFC 9457 por campo bajo cada control.
 * - 409 possible_duplicate: panel de posibles duplicados con «Crear de todos modos».
 * - 409 duplicate_customer: el documento ya existe (no se puede forzar).
 * - 409 version_conflict (edición): aviso y opción de recargar.
 */
import { useMemo, useRef, useState, type FormEvent, type ReactNode } from 'react';
import { useTranslation } from 'react-i18next';
import i18n from '../../../i18n';
import { isProblem, newIdempotencyKey, TAX_ID_TYPES, type Customer, type CustomerInput, type DuplicateMatch, type TaxIdType } from '@hub/api';
import { Modal } from '../../../components/Modal';
import { Note } from '../../../components/ui';
import { href } from '../../../app/routeMeta';
import { countryOptions, customersApi, errorText, fieldErrors, taxLabel, typeOptions, useLookups } from './shared';

// Textos propios de la vista, co-ubicados en su espacio de nombres.
const NS = 'customer-form';
i18n.addResourceBundle('es', NS, {
  month1: 'Enero',
  month2: 'Febrero',
  month3: 'Marzo',
  month4: 'Abril',
  month5: 'Mayo',
  month6: 'Junio',
  month7: 'Julio',
  month8: 'Agosto',
  month9: 'Septiembre',
  month10: 'Octubre',
  month11: 'Noviembre',
  month12: 'Diciembre',
  editTitle: 'Editar {{code}}',
  newTitle: 'Nuevo cliente',
  version: 'Versión {{n}}',
  newSub: 'Se comprueba si ya existe por documento, correo y nombre.',
  lookupFilled: 'Documento válido · razón social autocompletada.',
  lookupValid: 'Documento válido.',
  discardConfirm: 'Hay cambios sin guardar. ¿Descartarlos?',
  brandRequired: 'Elija la marca de origen.',
  checkFields: 'Revise los campos marcados.',
  conflict: 'Otra persona modificó este cliente mientras lo editaba. Sus cambios no se guardaron.',
  reload: 'Recargar la versión actual',
  dupSimilar: 'Hay clientes parecidos.',
  dupExists: 'Ya existe un cliente con ese documento.',
  matchesIn: '(coincide en {{fields}})',
  matchTaxId: 'documento',
  matchEmail: 'correo',
  matchName: 'nombre',
  createAnyway: 'Crear de todos modos',
  type: 'Tipo',
  country: 'País',
  legalName: 'Razón social o nombre',
  legalNamePh: 'Ej. Inversiones Qori S.A.C.',
  tradeName: 'Nombre comercial',
  taxIdType: 'Tipo de documento',
  taxId: 'Número de documento',
  rucPh: '11 dígitos',
  dniPh: '8 dígitos',
  lookupBusy: 'Consultando el documento…',
  email: 'Correo',
  emailPh: 'contacto@empresa.pe',
  phone: 'Teléfono',
  address: 'Dirección fiscal',
  originBrand: 'Marca de origen',
  brandIdPh: 'Identificador de la marca',
  accountManager: 'Responsable',
  unassigned: 'Sin asignar',
  currency: 'Moneda',
  currencyPen: 'Soles (S/)',
  currencyUsd: 'Dólares (US$)',
  language: 'Idioma',
  langEs: 'Español',
  langEn: 'Inglés',
  timezone: 'Zona horaria',
  billingMode: 'Modo de facturación',
  consolidated: 'Consolidada',
  perService: 'Por servicio',
  unifiedDate: 'Fecha única anual',
  unifiedHint: 'Todos los servicios anuales renuevan el mismo día del año.',
  anchorMonth: 'Mes de la fecha única',
  anchorDay: 'Día de la fecha única',
  anchorDayHint: 'Del 1 al 28.',
  taxTreatment: 'Tratamiento tributario',
  taxed: 'Gravado',
  export: 'Exportación',
  withholding: 'Agente de retención de IGV',
  no: 'No',
  yes: 'Sí',
  status: 'Estado',
  active: 'Activo',
  inactive: 'Inactivo',
  cancel: 'Cancelar',
  saving: 'Guardando…',
  saveChanges: 'Guardar cambios',
  create: 'Crear cliente',
}, true, true);
i18n.addResourceBundle('en', NS, {
  month1: 'January',
  month2: 'February',
  month3: 'March',
  month4: 'April',
  month5: 'May',
  month6: 'June',
  month7: 'July',
  month8: 'August',
  month9: 'September',
  month10: 'October',
  month11: 'November',
  month12: 'December',
  editTitle: 'Edit {{code}}',
  newTitle: 'New customer',
  version: 'Version {{n}}',
  newSub: 'We check whether it already exists by document, email and name.',
  lookupFilled: 'Valid document · legal name filled in automatically.',
  lookupValid: 'Valid document.',
  discardConfirm: 'There are unsaved changes. Discard them?',
  brandRequired: 'Choose the source brand.',
  checkFields: 'Check the highlighted fields.',
  conflict: 'Someone else changed this customer while you were editing it. Your changes were not saved.',
  reload: 'Reload the current version',
  dupSimilar: 'There are similar customers.',
  dupExists: 'A customer with that document already exists.',
  matchesIn: '(matches on {{fields}})',
  matchTaxId: 'document',
  matchEmail: 'email',
  matchName: 'name',
  createAnyway: 'Create anyway',
  type: 'Type',
  country: 'Country',
  legalName: 'Legal name or full name',
  legalNamePh: 'E.g. Inversiones Qori S.A.C.',
  tradeName: 'Trade name',
  taxIdType: 'Document type',
  taxId: 'Document number',
  rucPh: '11 digits',
  dniPh: '8 digits',
  lookupBusy: 'Looking up the document…',
  email: 'Email',
  emailPh: 'contact@company.pe',
  phone: 'Phone',
  address: 'Tax address',
  originBrand: 'Source brand',
  brandIdPh: 'Brand identifier',
  accountManager: 'Account manager',
  unassigned: 'Unassigned',
  currency: 'Currency',
  currencyPen: 'Soles (S/)',
  currencyUsd: 'US dollars (US$)',
  language: 'Language',
  langEs: 'Spanish',
  langEn: 'English',
  timezone: 'Time zone',
  billingMode: 'Billing mode',
  consolidated: 'Consolidated',
  perService: 'Per service',
  unifiedDate: 'Single annual date',
  unifiedHint: 'All annual services renew on the same day of the year.',
  anchorMonth: 'Month of the single date',
  anchorDay: 'Day of the single date',
  anchorDayHint: 'From 1 to 28.',
  taxTreatment: 'Tax treatment',
  taxed: 'Taxed',
  export: 'Export',
  withholding: 'IGV (VAT) withholding agent',
  no: 'No',
  yes: 'Yes',
  status: 'Status',
  active: 'Active',
  inactive: 'Inactive',
  cancel: 'Cancel',
  saving: 'Saving…',
  saveChanges: 'Save changes',
  create: 'Create customer',
}, true, true);

type Vals = Record<string, string>;

const MONTHS = ['1', '2', '3', '4', '5', '6', '7', '8', '9', '10', '11', '12'];
// Día 1-28: siempre válido en todos los meses (la base lo restringe así).
const DAYS: [string, string][] = Array.from({ length: 28 }, (_, i) => [String(i + 1), String(i + 1)] as [string, string]);

const EMPTY: Vals = {
  type: 'company', legal_name: '', trade_name: '', tax_id_type: 'ruc', tax_id: '', country: 'PE', currency: 'PEN', locale: 'es', timezone: 'America/Lima',
  email: '', phone: '', address: '', origin_brand_id: '', account_manager_id: '', invoice_consolidation: 'consolidated', billing_anchor_month: '', billing_anchor_day: '', tax_treatment: 'taxed', is_withholding_agent: '0', status: 'active',
};

function fromCustomer(c: Customer): Vals {
  return {
    type: c.type, legal_name: c.legal_name, trade_name: c.trade_name ?? '', tax_id_type: c.tax_id_type ?? '', tax_id: c.tax_id ?? '', country: c.country, currency: c.currency,
    locale: c.locale, timezone: c.timezone, email: c.email ?? '', phone: c.phone ?? '', address: c.address ?? '', origin_brand_id: c.origin_brand_id,
    account_manager_id: c.account_manager_id ?? '', invoice_consolidation: c.invoice_consolidation,
    billing_anchor_month: c.billing_anchor_month ? String(c.billing_anchor_month) : '', billing_anchor_day: c.billing_anchor_day ? String(c.billing_anchor_day) : '',
    tax_treatment: c.tax_treatment, is_withholding_agent: c.is_withholding_agent ? '1' : '0', status: c.status,
  };
}

const nul = (s: string) => (s.trim() === '' ? null : s.trim());

function toInput(v: Vals): CustomerInput {
  const unified = v.invoice_consolidation === 'unified_date';
  return {
    type: v.type as CustomerInput['type'], legal_name: v.legal_name.trim(), trade_name: nul(v.trade_name), tax_id_type: (nul(v.tax_id) ? v.tax_id_type || null : null) as CustomerInput['tax_id_type'],
    tax_id: nul(v.tax_id), country: v.country.toUpperCase(), currency: v.currency as CustomerInput['currency'], locale: v.locale as CustomerInput['locale'], timezone: v.timezone,
    email: nul(v.email), phone: nul(v.phone), address: nul(v.address), origin_brand_id: v.origin_brand_id, account_manager_id: nul(v.account_manager_id),
    invoice_consolidation: v.invoice_consolidation as CustomerInput['invoice_consolidation'], tax_treatment: v.tax_treatment as CustomerInput['tax_treatment'], is_withholding_agent: v.is_withholding_agent === '1',
    billing_anchor_month: unified ? (v.billing_anchor_month ? Number(v.billing_anchor_month) : null) : null,
    billing_anchor_day: unified ? (v.billing_anchor_day ? Number(v.billing_anchor_day) : null) : null,
    status: v.status as CustomerInput['status'],
  };
}

/** Solo los campos que cambiaron (PATCH parcial). */
function diff(a: CustomerInput, b: CustomerInput): CustomerInput {
  const out: Record<string, unknown> = {};
  for (const k of Object.keys(b) as (keyof CustomerInput)[]) if (a[k] !== b[k]) out[k] = b[k];
  return out as CustomerInput;
}

export interface CustomerFormProps {
  open: boolean;
  onClose: () => void;
  /** Cliente a editar; sin él es un alta. */
  customer?: Customer;
  onSaved: (c: Customer) => void;
  /** Recargar tras un conflicto de versión. */
  onReload?: () => void;
}

export function CustomerForm({ open, onClose, customer, onSaved, onReload }: CustomerFormProps) {
  const { t } = useTranslation(NS);
  const { brands, staff } = useLookups();
  const initial = useMemo(() => (customer ? fromCustomer(customer) : EMPTY), [customer]);
  const [vals, setVals] = useState<Vals>(initial);
  const [errs, setErrs] = useState<Record<string, string>>({});
  const [msg, setMsg] = useState<string | null>(null);
  const [dups, setDups] = useState<{ list: DuplicateMatch[]; forceable: boolean } | null>(null);
  const [conflict, setConflict] = useState(false);
  const [busy, setBusy] = useState(false);
  const [lookupBusy, setLookupBusy] = useState(false);
  const [lookupNote, setLookupNote] = useState<string | null>(null);
  const idem = useRef(newIdempotencyKey());
  const lookupSeq = useRef(0);

  const brandId = vals.origin_brand_id || brands[0]?.id || '';
  const dirty = JSON.stringify(vals) !== JSON.stringify(initial);
  const set = (k: string) => (x: string) => setVals((p) => ({ ...p, [k]: x }));

  // Consulta el documento al salir del campo: valida el formato (RUC/DNI) y, si hay
  // conector externo (SUNAT/RENIEC), autocompleta la razón social y la dirección si
  // están vacías. Sin conector el servicio igual valida el formato (ayuda, no bloquea).
  const runLookup = async () => {
    const taxId = vals.tax_id.trim();
    const type = vals.tax_id_type;
    if (!taxId || (type !== 'ruc' && type !== 'dni')) return;
    const seq = ++lookupSeq.current; // ignora respuestas obsoletas si el campo cambió entretanto
    setLookupBusy(true);
    setLookupNote(null);
    setErrs((p) => {
      const n = { ...p };
      delete n.tax_id;
      return n;
    });
    try {
      const res = await customersApi.taxIdLookup(type as TaxIdType, taxId, vals.country || undefined);
      if (seq !== lookupSeq.current) return;
      const name = typeof res.lookup?.legal_name === 'string' ? res.lookup.legal_name : '';
      const addr = typeof res.lookup?.address === 'string' ? res.lookup.address : '';
      const filledName = !!name && !vals.legal_name.trim();
      setVals((p) => {
        const next = { ...p };
        if (res.tax_id) next.tax_id = res.tax_id; // documento normalizado por el backend
        if (name && !p.legal_name.trim()) next.legal_name = name;
        if (addr && !p.address.trim()) next.address = addr;
        return next;
      });
      setLookupNote(filledName ? t('lookupFilled') : t('lookupValid'));
    } catch (e) {
      if (seq !== lookupSeq.current) return;
      const fe = fieldErrors(e);
      if (fe.tax_id) setErrs((p) => ({ ...p, tax_id: fe.tax_id }));
      // Otros errores (conector caído, red): el lookup es una ayuda, no bloquea el alta.
    } finally {
      if (seq === lookupSeq.current) setLookupBusy(false);
    }
  };

  const close = () => {
    if (dirty && !busy && !window.confirm(t('discardConfirm'))) return;
    onClose();
  };

  const save = async (confirmDuplicates = false) => {
    if (!customer && !brandId) {
      // Las marcas aún no cargan (o no hay permiso para listarlas): no enviar un alta sin marca.
      setErrs({ origin_brand_id: t('brandRequired') });
      return;
    }
    setBusy(true);
    setMsg(null);
    setErrs({});
    try {
      const input = toInput({ ...vals, origin_brand_id: brandId });
      let saved: Customer;
      if (customer) {
        saved = await customersApi.update(customer.id, customer.version, diff(toInput(initial), input));
      } else {
        saved = await customersApi.create({ ...input, confirm_duplicates: confirmDuplicates || undefined }, idem.current);
      }
      onSaved(saved);
    } catch (e) {
      setErrs(fieldErrors(e));
      // Un 4xx definitivo queda guardado con la clave: el reintento corregido necesita otra (si no, 422 idempotency_key_reused).
      if (isProblem(e) && e.status >= 400 && e.status < 500) idem.current = newIdempotencyKey();
      if (isProblem(e) && (e.code === 'possible_duplicate' || e.code === 'duplicate_customer')) {
        setDups({ list: (e.extensions.duplicates as DuplicateMatch[] | undefined) ?? [], forceable: e.code === 'possible_duplicate' });
        idem.current = newIdempotencyKey();
      } else if (isProblem(e) && e.code === 'version_conflict') {
        setConflict(true);
      } else {
        setMsg(isProblem(e) && e.status === 422 ? t('checkFields') : errorText(e));
      }
    } finally {
      setBusy(false);
    }
  };

  const submit = (ev: FormEvent) => {
    ev.preventDefault();
    void save(false);
  };

  const field = (k: string, label: string, control: ReactNode, opts: { full?: boolean; req?: boolean; hint?: string } = {}) => (
    <label className={`field${opts.full ? ' full' : ''}`} htmlFor={`cf-${k}`}>
      {label}
      {opts.req ? ' *' : ''}
      {control}
      {opts.hint && !errs[k] ? <small className="hint">{opts.hint}</small> : null}
      {errs[k] ? (
        <span className="err" id={`cf-${k}-err`}>
          {errs[k]}
        </span>
      ) : null}
    </label>
  );
  const input = (k: string, type = 'text', ph?: string) => (
    <input className="input" id={`cf-${k}`} type={type} value={vals[k]} placeholder={ph} aria-invalid={!!errs[k]} aria-describedby={errs[k] ? `cf-${k}-err` : undefined} onChange={(e) => set(k)(e.target.value)} />
  );
  const select = (k: string, options: [string, string][], value = vals[k]) => (
    <select className="select" id={`cf-${k}`} value={value} aria-invalid={!!errs[k]} onChange={(e) => set(k)(e.target.value)}>
      {options.map(([v, l]) => (
        <option key={v} value={v}>
          {l}
        </option>
      ))}
    </select>
  );

  const COUNTRY_OPTS = countryOptions();
  const countryOpts = COUNTRY_OPTS.some((c) => c[0] === vals.country) ? COUNTRY_OPTS : [...COUNTRY_OPTS, [vals.country, vals.country] as [string, string]];

  return (
    <Modal open={open} onClose={close} title={customer ? t('editTitle', { code: customer.code }) : t('newTitle')} sub={customer ? t('version', { n: customer.version }) : t('newSub')} wide bare>
      <form onSubmit={submit} noValidate style={{ display: 'contents' }}>
        <div className="modal-b">
          {conflict ? (
            <Note kind="warn" icon="tri" role="alert">
              {t('conflict')}{' '}
              {onReload ? (
                <button type="button" className="btn sm" onClick={onReload}>
                  {t('reload')}
                </button>
              ) : null}
            </Note>
          ) : null}
          {dups ? (
            <Note kind="warn" icon="users" role="alert">
              <b>{dups.forceable ? t('dupSimilar') : t('dupExists')}</b>
              <ul style={{ margin: '6px 0' }}>
                {dups.list.map((d) => (
                  <li key={d.id}>
                    <a href={href('cliente', d.id)} target="_blank" rel="noreferrer">
                      {d.code} · {d.legal_name}
                    </a>{' '}
                    <small>{t('matchesIn', { fields: d.matches.map((m) => (m === 'tax_id' ? t('matchTaxId') : m === 'email' ? t('matchEmail') : t('matchName'))).join(', ') })}</small>
                  </li>
                ))}
              </ul>
              {dups.forceable ? (
                <button type="button" className="btn sm" disabled={busy} onClick={() => void save(true)}>
                  {t('createAnyway')}
                </button>
              ) : null}
            </Note>
          ) : null}
          <div className="form-grid">
            {field('type', t('type'), select('type', typeOptions()), { req: true })}
            {field('country', t('country'), select('country', countryOpts), { req: true })}
            {field('legal_name', t('legalName'), input('legal_name', 'text', t('legalNamePh')), { full: true, req: true })}
            {field('trade_name', t('tradeName'), input('trade_name'), { full: true })}
            {field('tax_id_type', t('taxIdType'), select('tax_id_type', [['', '—'], ...TAX_ID_TYPES.map((x): [string, string] => [x, taxLabel(x)])]))}
            {field(
              'tax_id',
              t('taxId'),
              <input
                className="input"
                id="cf-tax_id"
                type="text"
                value={vals.tax_id}
                placeholder={vals.tax_id_type === 'ruc' ? t('rucPh') : vals.tax_id_type === 'dni' ? t('dniPh') : ''}
                aria-invalid={!!errs.tax_id}
                aria-describedby={errs.tax_id ? 'cf-tax_id-err' : undefined}
                onChange={(e) => {
                  set('tax_id')(e.target.value);
                  if (lookupNote) setLookupNote(null);
                }}
                onBlur={() => void runLookup()}
              />,
              { hint: lookupBusy ? t('lookupBusy') : (vals.tax_id_type === 'ruc' || vals.tax_id_type === 'dni') && lookupNote ? lookupNote : undefined },
            )}
            {field('email', t('email'), input('email', 'email', t('emailPh')))}
            {field('phone', t('phone'), input('phone', 'tel'))}
            {field('address', t('address'), input('address'), { full: true })}
            {field('origin_brand_id', t('originBrand'), brands.length ? select('origin_brand_id', brands.map((b) => [b.id, b.name]), brandId) : input('origin_brand_id', 'text', t('brandIdPh')), { req: true })}
            {field('account_manager_id', t('accountManager'), select('account_manager_id', [['', t('unassigned')], ...staff.map((u): [string, string] => [u.id, u.name])]))}
            {field('currency', t('currency'), select('currency', [['PEN', t('currencyPen')], ['USD', t('currencyUsd')]]), { req: true })}
            {field('locale', t('language'), select('locale', [['es', t('langEs')], ['en', t('langEn')]]))}
            {field('timezone', t('timezone'), input('timezone'))}
            {field('invoice_consolidation', t('billingMode'), select('invoice_consolidation', [['consolidated', t('consolidated')], ['per_service', t('perService')], ['unified_date', t('unifiedDate')]]), {
              hint: vals.invoice_consolidation === 'unified_date' ? t('unifiedHint') : undefined,
            })}
            {vals.invoice_consolidation === 'unified_date' ? field('billing_anchor_month', t('anchorMonth'), select('billing_anchor_month', [['', '—'], ...MONTHS.map((m): [string, string] => [m, t(`month${m}`)])]), { req: true }) : null}
            {vals.invoice_consolidation === 'unified_date' ? field('billing_anchor_day', t('anchorDay'), select('billing_anchor_day', [['', '—'], ...DAYS]), { req: true, hint: t('anchorDayHint') }) : null}
            {field('tax_treatment', t('taxTreatment'), select('tax_treatment', [['taxed', t('taxed')], ['export', t('export')]]))}
            {field('is_withholding_agent', t('withholding'), select('is_withholding_agent', [['0', t('no')], ['1', t('yes')]]))}
            {customer ? field('status', t('status'), select('status', [['active', t('active')], ['inactive', t('inactive')]])) : null}
          </div>
          <div className="err" role="alert">
            {msg}
          </div>
        </div>
        <div className="modal-f">
          <button type="button" className="btn" onClick={close}>
            {t('cancel')}
          </button>
          <button className="btn primary" type="submit" disabled={busy || conflict || (!!customer && !dirty)}>
            {busy ? t('saving') : customer ? t('saveChanges') : t('create')}
          </button>
        </div>
      </form>
    </Modal>
  );
}
