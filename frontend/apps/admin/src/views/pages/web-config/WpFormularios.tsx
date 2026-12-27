/**
 * WordPress › Formularios — constructor real de formularios embebibles
 * (web_connector.form.*). Lista por marca, edita la configuración y los campos
 * (agregar/quitar/reordenar) y guarda contra /api/v1/admin/web-connector/forms.
 */
import { useEffect, useRef, useState } from 'react';
import { useTranslation } from 'react-i18next';
import i18n from '../../../i18n';
import {
  type WebForm,
  type WebFormFieldDef,
  type WebFormInput,
  type WebFieldType,
  type WebFieldMapsTo,
  type WebFormDestination,
  type WebFormStatus,
} from '@hub/api';
import { useApp } from '../../../app/context';
import { Icon } from '../../../components/Icon';
import { Modal } from '../../../components/Modal';
import { Chip, Note } from '../../../components/ui';
import { ScBox } from './shared';
import { errorText, useCan, useLoad, useLookups } from '../clientes/shared';
import { hub } from '../../../auth/client';

const NS = 'wp-formularios';
i18n.addResourceBundle('es', NS, {
  type_text: 'Texto',
  type_textarea: 'Área de texto',
  type_email: 'Correo',
  type_phone: 'Teléfono',
  type_select: 'Lista',
  type_checkboxes: 'Casillas',
  type_file: 'Archivo',
  maps_name: 'Nombre',
  maps_email: 'Correo',
  maps_phone: 'Teléfono',
  maps_company: 'Empresa',
  maps_subject: 'Asunto',
  maps_message: 'Mensaje',
  dest_lead: 'Prospecto en el CRM',
  dest_ticket: 'Ticket de soporte',
  dest_email: 'Correo al responsable',
  status_draft: 'Borrador',
  status_active: 'Activo',
  status_inactive: 'Inactivo',
  confirmDelete: '¿Eliminar el formulario «{{name}}»? Esta acción no se puede deshacer.',
  deleted: 'Formulario eliminado',
  failed: 'No se pudo',
  brand: 'Marca',
  newForm: 'Nuevo formulario',
  loadError: 'No se pudo cargar:',
  retry: 'Reintentar',
  loading: 'Cargando…',
  noForms: 'Esta marca aún no tiene formularios. Crea el primero con «Nuevo formulario».',
  fieldsCount: '{{n}} campo(s)',
  edit: 'Editar',
  view: 'Ver',
  remove: 'Quitar',
  loadingForm: 'Cargando formulario…',
  errSlug: 'El identificador usa minúsculas, números y guiones (ej. contacto-ventas).',
  errName: 'Falta el nombre del formulario.',
  errLabels: 'Hay campos sin etiqueta.',
  errKey: 'La clave de un campo usa minúsculas, números y guion bajo, y empieza por letra.',
  errDupKeys: 'Hay claves de campo repetidas.',
  errOptions: 'Lista y casillas necesitan al menos una opción.',
  errSuccess: 'Un formulario activo necesita un mensaje de confirmación.',
  errConsent: 'Con consentimiento obligatorio indica el propósito y el texto de la casilla.',
  reviewForm: 'Revisa el formulario',
  saved: 'Formulario guardado',
  created: 'Formulario creado',
  saveFailed: 'No se pudo guardar',
  editForm: 'Editar formulario',
  close: 'Cerrar',
  cancel: 'Cancelar',
  save: 'Guardar',
  createForm: 'Crear formulario',
  identifier: 'Identificador (shortcode)',
  identifierPh: 'contacto-ventas',
  name: 'Nombre',
  fields: 'Campos',
  fieldLabelAria: 'Etiqueta del campo {{n}}',
  labelPh: 'Etiqueta',
  fieldKeyAria: 'Clave del campo {{n}}',
  keyPh: 'clave',
  fieldTypeAria: 'Tipo del campo {{n}}',
  fieldMapAria: 'Mapeo del campo {{n}}',
  noMapping: 'Sin mapeo',
  required: 'Obligatorio',
  optionsPh: 'Opciones separadas por comas',
  fieldOptionsAria: 'Opciones del campo {{n}}',
  moveUpAria: 'Subir campo {{n}}',
  moveDownAria: 'Bajar campo {{n}}',
  removeAria: 'Quitar campo {{n}}',
  newTypeAria: 'Tipo de campo nuevo',
  addField: 'Agregar campo',
  sending: 'Envío',
  destination: 'Destino',
  status: 'Estado',
  notifyEmail: 'Correo de aviso',
  notifyRequired: '(obligatorio para destino Correo)',
  optional: '(opcional)',
  notifyPh: 'web@marca.pe',
  consentCheck: 'Casilla de consentimiento obligatoria',
  purpose: 'Propósito',
  privacy: 'Privacidad',
  marketing: 'Marketing',
  consentText: 'Texto del consentimiento',
  successMsg: 'Mensaje de confirmación',
  successRequired: '(obligatorio si está activo)',
  redirect: 'Redirección tras enviar (opcional)',
  redirectPh: 'https://marca.pe/gracias',
  shortcode: 'Shortcode',
  slugFallback: 'identificador',
  each_lead: 'Cada envío crea un prospecto en el CRM',
  each_ticket: 'Cada envío crea un ticket de soporte',
  each_email: 'Cada envío crea un correo de aviso',
  forBrand: 'para la marca',
});
i18n.addResourceBundle('en', NS, {
  type_text: 'Text',
  type_textarea: 'Text area',
  type_email: 'Email',
  type_phone: 'Phone',
  type_select: 'Dropdown',
  type_checkboxes: 'Checkboxes',
  type_file: 'File',
  maps_name: 'Name',
  maps_email: 'Email',
  maps_phone: 'Phone',
  maps_company: 'Company',
  maps_subject: 'Subject',
  maps_message: 'Message',
  dest_lead: 'Lead in the CRM',
  dest_ticket: 'Support ticket',
  dest_email: 'Email to the person in charge',
  status_draft: 'Draft',
  status_active: 'Active',
  status_inactive: 'Inactive',
  confirmDelete: 'Delete the form “{{name}}”? This cannot be undone.',
  deleted: 'Form deleted',
  failed: 'Something went wrong',
  brand: 'Brand',
  newForm: 'New form',
  loadError: 'Could not load:',
  retry: 'Retry',
  loading: 'Loading…',
  noForms: 'This brand has no forms yet. Create the first one with “New form”.',
  fieldsCount: '{{n}} field(s)',
  edit: 'Edit',
  view: 'View',
  remove: 'Remove',
  loadingForm: 'Loading form…',
  errSlug: 'The identifier uses lowercase letters, numbers and hyphens (e.g. contact-sales).',
  errName: 'The form name is missing.',
  errLabels: 'Some fields have no label.',
  errKey: 'A field key uses lowercase letters, numbers and underscores, and starts with a letter.',
  errDupKeys: 'There are duplicate field keys.',
  errOptions: 'Dropdowns and checkboxes need at least one option.',
  errSuccess: 'An active form needs a confirmation message.',
  errConsent: 'With required consent, state the purpose and the checkbox text.',
  reviewForm: 'Check the form',
  saved: 'Form saved',
  created: 'Form created',
  saveFailed: 'Could not save',
  editForm: 'Edit form',
  close: 'Close',
  cancel: 'Cancel',
  save: 'Save',
  createForm: 'Create form',
  identifier: 'Identifier (shortcode)',
  identifierPh: 'contact-sales',
  name: 'Name',
  fields: 'Fields',
  fieldLabelAria: 'Label of field {{n}}',
  labelPh: 'Label',
  fieldKeyAria: 'Key of field {{n}}',
  keyPh: 'key',
  fieldTypeAria: 'Type of field {{n}}',
  fieldMapAria: 'Mapping of field {{n}}',
  noMapping: 'No mapping',
  required: 'Required',
  optionsPh: 'Comma-separated options',
  fieldOptionsAria: 'Options of field {{n}}',
  moveUpAria: 'Move field {{n}} up',
  moveDownAria: 'Move field {{n}} down',
  removeAria: 'Remove field {{n}}',
  newTypeAria: 'New field type',
  addField: 'Add field',
  sending: 'Submission',
  destination: 'Destination',
  status: 'Status',
  notifyEmail: 'Notification email',
  notifyRequired: '(required for the Email destination)',
  optional: '(optional)',
  notifyPh: 'web@brand.pe',
  consentCheck: 'Required consent checkbox',
  purpose: 'Purpose',
  privacy: 'Privacy',
  marketing: 'Marketing',
  consentText: 'Consent text',
  successMsg: 'Confirmation message',
  successRequired: '(required when active)',
  redirect: 'Redirect after submit (optional)',
  redirectPh: 'https://brand.pe/thanks',
  shortcode: 'Shortcode',
  slugFallback: 'identifier',
  each_lead: 'Each submission creates a lead in the CRM',
  each_ticket: 'Each submission creates a support ticket',
  each_email: 'Each submission creates a notification email',
  forBrand: 'for the brand',
});

const TYPES: WebFieldType[] = ['text', 'textarea', 'email', 'phone', 'select', 'checkboxes', 'file'];
const MAPS: WebFieldMapsTo[] = ['name', 'email', 'phone', 'company', 'subject', 'message'];
const DESTS: WebFormDestination[] = ['lead', 'ticket', 'email'];
const STATUSES: WebFormStatus[] = ['draft', 'active', 'inactive'];

/** Campo en edición (la etiqueta y las opciones se editan como texto plano en español). */
interface UField {
  key: string;
  label: string;
  type: WebFieldType;
  required: boolean;
  options: string; // separadas por coma; solo lista/casillas
  maps_to: WebFieldMapsTo | '';
}

const slug = (s: string) => s.toLowerCase().normalize('NFD').replace(/[̀-ͯ]/g, '').replace(/[^a-z0-9]+/g, '-').replace(/^-+|-+$/g, '') || 'opcion';
const hasOpts = (t: WebFieldType) => t === 'select' || t === 'checkboxes';

function toUField(f: WebFormFieldDef): UField {
  return {
    key: f.key,
    label: f.label?.es ?? '',
    type: f.field_type,
    required: !!f.is_required,
    options: (f.options ?? []).map((o) => o.label?.es ?? o.value).join(', '),
    maps_to: f.maps_to ?? '',
  };
}

function freshFields(): UField[] {
  return [
    { key: 'nombre', label: 'Nombre', type: 'text', required: true, options: '', maps_to: 'name' },
    { key: 'correo', label: 'Correo', type: 'email', required: true, options: '', maps_to: 'email' },
  ];
}

export default function WpFormularios() {
  const { t } = useTranslation(NS);
  const { toast } = useApp();
  const can = useCan();
  const canEdit = can('web_connector.form.create') || can('web_connector.form.update');
  const { brands } = useLookups();
  const [brandId, setBrandId] = useState('');
  useEffect(() => {
    if (!brandId && brands[0]) setBrandId(brands[0].id);
  }, [brands, brandId]);

  const res = useLoad(() => (brandId ? hub.webConnector.forms.list(brandId).then((r) => r.data) : Promise.resolve([] as WebForm[])), [brandId]);
  const forms = res.data ?? [];
  const brand = brands.find((b) => b.id === brandId);
  const [editing, setEditing] = useState<WebForm | 'new' | null>(null);

  const remove = async (f: WebForm) => {
    if (!window.confirm(t('confirmDelete', { name: f.name }))) return;
    try {
      await hub.webConnector.forms.remove(f.id);
      toast(t('deleted'));
      res.reload();
    } catch (e) {
      toast(t('failed'), errorText(e), 'err');
    }
  };

  return (
    <div className="card-b" style={{ paddingTop: 16 }}>
      <div style={{ display: 'flex', gap: 10, alignItems: 'flex-end', flexWrap: 'wrap', marginBottom: 14 }}>
        <label className="field" htmlFor="fmB" style={{ minWidth: 200 }}>
          {t('brand')}
          <select id="fmB" className="select" value={brandId} onChange={(e) => setBrandId(e.target.value)}>
            {brands.map((b) => (
              <option key={b.id} value={b.id}>{b.name}</option>
            ))}
          </select>
        </label>
        <span style={{ flex: 1 }} />
        {canEdit ? (
          <button type="button" className="btn primary" disabled={!brandId} onClick={() => setEditing('new')}>
            <Icon name="plus" size="sm" /> {t('newForm')}
          </button>
        ) : null}
      </div>

      {res.error ? (
        <Note kind="warn">{t('loadError')} {errorText(res.error)} <button type="button" className="btn sm" onClick={res.reload}>{t('retry')}</button></Note>
      ) : res.loading ? (
        <p className="sub">{t('loading')}</p>
      ) : forms.length === 0 ? (
        <p className="sub">{t('noForms')}</p>
      ) : (
        <ul className="rows">
          {forms.map((f) => (
            <li key={f.id} style={{ display: 'flex', alignItems: 'center', gap: 10 }}>
              <div className="grow">
                <b>{f.name}</b>{' '}
                <Chip kind={f.status === 'active' ? 'ok' : f.status === 'inactive' ? 'warn' : ''}>{t(`status_${f.status}`)}</Chip>{' '}
                <span className="sub">{t(`dest_${f.destination}`)} · {t('fieldsCount', { n: f.fields_count ?? 0 })}</span>
                <div className="mono" style={{ marginTop: 2 }}>[hub_formulario id="{f.code}"]</div>
              </div>
              <button type="button" className="btn sm" onClick={() => setEditing(f)}>{canEdit ? t('edit') : t('view')}</button>
              {can('web_connector.form.delete') ? (
                <button type="button" className="btn sm danger" onClick={() => void remove(f)}>{t('remove')}</button>
              ) : null}
            </li>
          ))}
        </ul>
      )}

      {editing && brandId ? (
        <FormEditor
          brandId={brandId}
          brandCode={brand?.code ?? ''}
          form={editing === 'new' ? null : editing}
          readOnly={!canEdit}
          onClose={() => setEditing(null)}
          onSaved={() => { setEditing(null); res.reload(); }}
        />
      ) : null}
    </div>
  );
}

function FormEditor({ brandId, brandCode, form, readOnly, onClose, onSaved }: {
  brandId: string; brandCode: string; form: WebForm | null; readOnly: boolean; onClose: () => void; onSaved: () => void;
}) {
  const { t } = useTranslation(NS);
  const [full, setFull] = useState<WebForm | null>(form && form.fields ? form : null);
  const [loadErr, setLoadErr] = useState('');
  // Carga los campos completos al abrir uno existente (el listado no los trae).
  useEffect(() => {
    if (form && !form.fields) {
      hub.webConnector.forms.get(form.id).then(setFull).catch((e) => setLoadErr(errorText(e)));
    }
  }, [form]);

  const loaded = !form || !!full;
  if (form && !loaded) {
    return (
      <Modal open onClose={onClose} title={t('loadingForm')}>
        {loadErr ? <Note kind="warn">{t('loadError')} {loadErr}</Note> : <p className="sub">{t('loading')}</p>}
      </Modal>
    );
  }
  return <FormEditorBody brandId={brandId} brandCode={brandCode} form={full} readOnly={readOnly} onClose={onClose} onSaved={onSaved} />;
}

function FormEditorBody({ brandId, brandCode, form, readOnly, onClose, onSaved }: {
  brandId: string; brandCode: string; form: WebForm | null; readOnly: boolean; onClose: () => void; onSaved: () => void;
}) {
  const { toast } = useApp();
  const { t } = useTranslation(NS);
  const [code, setCode] = useState(form?.code ?? '');
  const [name, setName] = useState(form?.name ?? '');
  const [status, setStatus] = useState<WebFormStatus>(form?.status ?? 'draft');
  const [destination, setDestination] = useState<WebFormDestination>(form?.destination ?? 'lead');
  const [notifyEmail, setNotifyEmail] = useState(form?.notify_email ?? '');
  const [consent, setConsent] = useState(form?.consent_required ?? true);
  const [consentPurpose, setConsentPurpose] = useState<'marketing' | 'privacy'>(form?.consent_purpose ?? 'privacy');
  const [consentText, setConsentText] = useState(form?.consent_text?.es ?? 'Acepto la política de privacidad.');
  const [successMsg, setSuccessMsg] = useState(form?.success_message?.es ?? '¡Gracias! Te responderemos pronto.');
  const [redirect, setRedirect] = useState(form?.redirect_url ?? '');
  const [fields, setFields] = useState<UField[]>(form?.fields ? form.fields.map(toUField) : freshFields());
  const [addType, setAddType] = useState<WebFieldType>('text');
  const [busy, setBusy] = useState(false);
  const listRef = useRef<HTMLOListElement>(null);

  const setField = (k: number, patch: Partial<UField>) => setFields((xs) => xs.map((x, i) => (i === k ? { ...x, ...patch } : x)));
  const move = (k: number, d: number) => setFields((xs) => {
    const j = k + d;
    if (j < 0 || j >= xs.length) return xs;
    const next = xs.slice();
    [next[k], next[j]] = [next[j], next[k]];
    return next;
  });
  const del = (k: number) => setFields((xs) => (xs.length <= 1 ? xs : xs.filter((_, i) => i !== k)));
  const add = () => {
    const n = fields.length + 1;
    setFields((xs) => [...xs, { key: `campo_${n}`, label: `Campo ${n}`, type: addType, required: false, options: hasOpts(addType) ? 'Opción 1, Opción 2' : '', maps_to: addType === 'email' ? 'email' : '' }]);
  };

  function buildInput(): WebFormInput | string {
    const c = code.trim().toLowerCase();
    if (!/^[a-z0-9]+(-[a-z0-9]+)*$/.test(c)) return t('errSlug');
    if (!name.trim()) return t('errName');
    if (fields.some((x) => !x.label.trim())) return t('errLabels');
    if (fields.some((x) => !/^[a-z][a-z0-9_]*$/.test(x.key))) return t('errKey');
    if (new Set(fields.map((x) => x.key)).size !== fields.length) return t('errDupKeys');
    if (fields.some((x) => hasOpts(x.type) && !x.options.trim())) return t('errOptions');
    if (status === 'active' && !successMsg.trim()) return t('errSuccess');
    if (consent && (!consentText.trim() || !consentPurpose)) return t('errConsent');

    const outFields: WebFormFieldDef[] = fields.map((x) => ({
      key: x.key.trim(),
      label: { es: x.label.trim() },
      field_type: x.type,
      is_required: x.required,
      options: hasOpts(x.type)
        ? x.options.split(',').map((o) => o.trim()).filter(Boolean).map((o) => ({ value: slug(o), label: { es: o } }))
        : undefined,
      maps_to: x.maps_to || null,
    }));
    return {
      brand_id: brandId,
      code: c,
      name: name.trim(),
      status,
      destination,
      notify_email: notifyEmail.trim() || null,
      consent_required: consent,
      consent_purpose: consent ? consentPurpose : null,
      consent_text: consent ? { es: consentText.trim() } : {},
      success_message: successMsg.trim() ? { es: successMsg.trim() } : {},
      redirect_url: redirect.trim() || null,
      fields: outFields,
    };
  }

  async function save() {
    const input = buildInput();
    if (typeof input === 'string') {
      toast(t('reviewForm'), input, 'err');
      return;
    }
    setBusy(true);
    try {
      if (form) await hub.webConnector.forms.update(form.id, form.version, input);
      else await hub.webConnector.forms.create(input);
      toast(form ? t('saved') : t('created'), `[hub_formulario id="${input.code}"]`);
      onSaved();
    } catch (e) {
      toast(t('saveFailed'), errorText(e), 'err');
    } finally {
      setBusy(false);
    }
  }

  return (
    <Modal
      open
      wide
      onClose={onClose}
      title={form ? t('editForm') : t('newForm')}
      footer={
        <>
          <button type="button" className="btn" onClick={onClose}>{readOnly ? t('close') : t('cancel')}</button>
          {!readOnly ? <button type="button" className="btn primary" disabled={busy} onClick={() => void save()}><Icon name="check" size="sm" /> {form ? t('save') : t('createForm')}</button> : null}
        </>
      }
    >
          <div className="grid g-2">
            {/* Columna izquierda: identidad + campos */}
            <div className="stack">
              <div className="form-grid">
                <label className="field" htmlFor="fmCode">
                  {t('identifier')}
                  <input className="input" id="fmCode" value={code} disabled={!!form || readOnly} placeholder={t('identifierPh')} onChange={(e) => setCode(e.target.value)} />
                </label>
                <label className="field" htmlFor="fmName">
                  {t('name')}
                  <input className="input" id="fmName" value={name} disabled={readOnly} onChange={(e) => setName(e.target.value)} />
                </label>
              </div>

              <div>
                <h3 className="fs">{t('fields')}</h3>
                <ol className="blk-list" ref={listRef}>
                  {fields.map((x, k) => (
                    <li key={k}>
                      <span className="blk-n">{k + 1}</span>
                      <div className="grow">
                        <input className="input sm" value={x.label} disabled={readOnly} onChange={(e) => setField(k, { label: e.target.value })} aria-label={t('fieldLabelAria', { n: k + 1 })} placeholder={t('labelPh')} />
                        <input className="input sm" value={x.key} disabled={readOnly} onChange={(e) => setField(k, { key: e.target.value })} aria-label={t('fieldKeyAria', { n: k + 1 })} placeholder={t('keyPh')} style={{ maxWidth: 140 }} />
                        <select className="select sm" value={x.type} disabled={readOnly} onChange={(e) => setField(k, { type: e.target.value as WebFieldType })} aria-label={t('fieldTypeAria', { n: k + 1 })}>
                          {TYPES.map((ft) => <option key={ft} value={ft}>{t(`type_${ft}`)}</option>)}
                        </select>
                        <select className="select sm" value={x.maps_to} disabled={readOnly} onChange={(e) => setField(k, { maps_to: e.target.value as WebFieldMapsTo | '' })} aria-label={t('fieldMapAria', { n: k + 1 })}>
                          <option value="">{t('noMapping')}</option>
                          {MAPS.map((m) => <option key={m} value={m}>→ {t(`maps_${m}`)}</option>)}
                        </select>
                        <label className="check">
                          <input type="checkbox" checked={x.required} disabled={readOnly} onChange={(e) => setField(k, { required: e.target.checked })} />
                          {t('required')}
                        </label>
                        {hasOpts(x.type) ? (
                          <input className="input sm" value={x.options} disabled={readOnly} onChange={(e) => setField(k, { options: e.target.value })} placeholder={t('optionsPh')} aria-label={t('fieldOptionsAria', { n: k + 1 })} />
                        ) : null}
                      </div>
                      {!readOnly ? (
                        <>
                          <button type="button" className="btn sm icon" onClick={() => move(k, -1)} aria-label={t('moveUpAria', { n: k + 1 })} disabled={k === 0}><Icon name="cd" size="sm" style={{ transform: 'rotate(180deg)' }} /></button>
                          <button type="button" className="btn sm icon" onClick={() => move(k, 1)} aria-label={t('moveDownAria', { n: k + 1 })} disabled={k === fields.length - 1}><Icon name="cd" size="sm" /></button>
                          <button type="button" className="btn sm icon" onClick={() => del(k)} aria-label={t('removeAria', { n: k + 1 })} disabled={fields.length <= 1}><Icon name="trash" size="sm" /></button>
                        </>
                      ) : null}
                    </li>
                  ))}
                </ol>
                {!readOnly ? (
                  <div style={{ display: 'flex', gap: 8, marginTop: 10 }}>
                    <select className="select" value={addType} onChange={(e) => setAddType(e.target.value as WebFieldType)} aria-label={t('newTypeAria')} style={{ width: 'auto' }}>
                      {TYPES.map((ft) => <option key={ft} value={ft}>{t(`type_${ft}`)}</option>)}
                    </select>
                    <button type="button" className="btn" onClick={add}><Icon name="plus" size="sm" /> {t('addField')}</button>
                  </div>
                ) : null}
              </div>
            </div>

            {/* Columna derecha: envío + confirmación */}
            <div className="stack">
              <div className="form-grid">
                <h3 className="full fs">{t('sending')}</h3>
                <label className="field" htmlFor="fmDest">
                  {t('destination')}
                  <select id="fmDest" className="select" value={destination} disabled={readOnly} onChange={(e) => setDestination(e.target.value as WebFormDestination)}>
                    {DESTS.map((d) => <option key={d} value={d}>{t(`dest_${d}`)}</option>)}
                  </select>
                </label>
                <label className="field" htmlFor="fmStatus">
                  {t('status')}
                  <select id="fmStatus" className="select" value={status} disabled={readOnly} onChange={(e) => setStatus(e.target.value as WebFormStatus)}>
                    {STATUSES.map((s) => <option key={s} value={s}>{t(`status_${s}`)}</option>)}
                  </select>
                </label>
                <label className="field full" htmlFor="fmNotify">
                  {t('notifyEmail')} {destination === 'email' ? t('notifyRequired') : t('optional')}
                  <input className="input" id="fmNotify" type="email" value={notifyEmail} disabled={readOnly} placeholder={t('notifyPh')} onChange={(e) => setNotifyEmail(e.target.value)} />
                </label>
                <label className="check full">
                  <input type="checkbox" checked={consent} disabled={readOnly} onChange={(e) => setConsent(e.target.checked)} />
                  {t('consentCheck')}
                </label>
                {consent ? (
                  <>
                    <label className="field" htmlFor="fmCp">
                      {t('purpose')}
                      <select id="fmCp" className="select" value={consentPurpose} disabled={readOnly} onChange={(e) => setConsentPurpose(e.target.value as 'marketing' | 'privacy')}>
                        <option value="privacy">{t('privacy')}</option>
                        <option value="marketing">{t('marketing')}</option>
                      </select>
                    </label>
                    <label className="field full" htmlFor="fmCt">
                      {t('consentText')}
                      <input className="input" id="fmCt" value={consentText} disabled={readOnly} onChange={(e) => setConsentText(e.target.value)} />
                    </label>
                  </>
                ) : null}
                <label className="field full" htmlFor="fmMsg">
                  {t('successMsg')} {status === 'active' ? t('successRequired') : ''}
                  <textarea className="input" id="fmMsg" rows={2} value={successMsg} disabled={readOnly} onChange={(e) => setSuccessMsg(e.target.value)} />
                </label>
                <label className="field full" htmlFor="fmRedir">
                  {t('redirect')}
                  <input className="input" id="fmRedir" value={redirect} disabled={readOnly} placeholder={t('redirectPh')} onChange={(e) => setRedirect(e.target.value)} />
                </label>
              </div>
              <div className="field">
                {t('shortcode')}
                <ScBox code={`[hub_formulario id="${code || t('slugFallback')}"]`} id="scForm" />
              </div>
              <Note icon="arrow">
                {t(`each_${destination}`)}
                {brandCode ? <> {t('forBrand')} <b>{brandCode}</b></> : null}.
              </Note>
            </div>
          </div>
    </Modal>
  );
}
