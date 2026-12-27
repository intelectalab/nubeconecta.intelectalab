import { useEffect, useMemo, useState } from 'react';
import { useTranslation } from 'react-i18next';
import i18n from '../../../i18n';
import { isProblem, type ServiceType, type ServiceTypeField, type DeliveryTask, type FieldOption, type ProductCategory, type ServiceComponentKind, type FieldType, type FilledBy, type I18nText, type ServiceTypeSaleMode } from '@hub/api';
import { useApp } from '../../../app/context';
import { DataTable, type Column } from '../../../components/DataTable';
import { Sheet } from '../../../components/Modal';
import { Chip, EmptyState, Note, SearchBox, Select, Skeleton, Spinner, Switch, Tabs, Toolbar } from '../../../components/ui';
import { errorText, useCan, useLoad, useLookups } from '../clientes/shared';
import { catalogApi } from './shared';
import { hub } from '../../../auth/client';

const NS = 'catalog-service-types';
i18n.addResourceBundle('es', NS, {
  kind_server: 'Servidor',
  kind_hosting: 'Hosting',
  kind_domain: 'Dominio',
  kind_dns: 'DNS',
  kind_cdn: 'CDN',
  kind_email: 'Correo',
  kind_bulk_email: 'Correo masivo',
  kind_ssl_certificate: 'Certificado SSL',
  kind_database: 'Base de datos',
  kind_storage: 'Almacenamiento',
  kind_wordpress_site: 'Sitio WordPress',
  kind_custom_system: 'Sistema a medida',
  kind_moodle_platform: 'Plataforma Moodle',
  kind_license: 'Licencia',
  kind_other: 'Otro',
  ft_text: 'Texto',
  ft_number: 'Número',
  ft_select: 'Selección',
  ft_date: 'Fecha',
  ft_file: 'Archivo',
  ft_checkbox: 'Casilla',
  stDraft: 'Borrador',
  stActive: 'Activo',
  stArchived: 'Archivado',
  code: 'Código',
  name: 'Nombre',
  category: 'Categoría',
  status: 'Estado',
  sale: 'Venta',
  online: 'En línea',
  quoteOnly: 'Solo cotización',
  typeCount: '{{n}} tipos',
  searchPh: 'Nombre o código…',
  searchLabel: 'Buscar tipos de servicio',
  allStatuses: 'Todos los estados',
  allCategories: 'Todas las categorías',
  newTypeBtn: '＋ Nuevo tipo',
  categoriesError: 'No se pudieron cargar las categorías: {{error}}',
  typesError: 'No se pudieron cargar los tipos: {{error}}',
  retry: 'Reintentar',
  serviceTypes: 'Tipos de servicio',
  prev: 'Anterior',
  next: 'Siguiente',
  empty: 'Sin tipos de servicio',
  adjustFilters: 'Ajuste la búsqueda o los filtros.',
  createFirst: 'Cree el primer tipo de servicio.',
  conflict: 'Cambió en otra sesión. Se recargaron los datos.',
  checkFields: 'Revise los campos. {{error}}',
  typeSaved: 'Tipo de servicio guardado',
  typeCreated: 'Tipo de servicio creado',
  typeSaveFailed: 'No se pudo guardar el tipo',
  typeActivated: 'Tipo activado',
  typeArchived: 'Tipo archivado',
  activateFailed: 'No se pudo activar',
  archiveFailed: 'No se pudo archivar',
  checkFieldsTitle: 'Revise los campos',
  addOneOption: 'Agregue al menos una opción.',
  fieldUpdated: 'Campo actualizado',
  fieldAdded: 'Campo agregado',
  fieldSaveFailed: 'No se pudo guardar el campo',
  fieldRemoved: 'Campo quitado',
  cannotRemove: 'No se puede quitar',
  fieldHasValues: 'El campo tiene valores; desactívelo.',
  fieldRemoveFailed: 'No se pudo quitar el campo',
  tabIdentity: 'Identidad',
  tabFields: 'Campos',
  tabTasks: 'Tareas de entrega',
  tabPortal: 'Campos del portal',
  serviceType: 'Tipo de servicio',
  newServiceType: 'Nuevo tipo de servicio',
  loadingType: 'Cargando tipo de servicio',
  sectionsLabel: 'Secciones del tipo de servicio',
  codeHint: 'Minúsculas y guiones; por ejemplo soporte-premium',
  nameEs: 'Nombre (es)',
  nameEn: 'Nombre (en)',
  descEs: 'Descripción (es)',
  descEn: 'Descripción (en)',
  icon: 'Icono',
  iconHint: 'Nombre de icono',
  selectCategory: 'Seleccione una categoría',
  saleMode: 'Modalidad de venta',
  component: 'Componente',
  none: 'Ninguno',
  requiresContract: 'Requiere contrato',
  defaultProvider: 'Proveedor predeterminado',
  brands: 'Marcas',
  saving: 'Guardando…',
  save: 'Guardar',
  activationNote: 'Para activar un tipo debe tener al menos una marca asignada. El servidor valida también los demás requisitos y mostrará el detalle si la activación no es válida.',
  activate: 'Activar',
  archive: 'Archivar',
  loadingFields: 'Cargando campos',
  typeFields: 'Campos del tipo',
  noFields: 'Sin campos',
  noFieldsText: 'Agregue campos para capturar datos al contratar el servicio.',
  editField: 'Editar campo',
  addField: 'Agregar campo',
  key: 'Clave',
  type: 'Tipo',
  labelEs: 'Etiqueta (es)',
  filledBy: 'Lo llena',
  customer: 'Cliente',
  support: 'Soporte',
  position: 'Posición',
  positionHint: 'Vacío: se agrega al final',
  required: 'Obligatorio',
  requiredField: 'Campo obligatorio',
  active: 'Activo',
  activeField: 'Campo activo',
  options: 'Opciones',
  optionValue: 'Valor {{n}}',
  optionLabel: 'Etiqueta {{n}} (es)',
  addOption: '＋ Opción',
  saveField: 'Guardar campo',
  cancelEdit: 'Cancelar edición',
  taskTitle: 'Tarea {{n}} (es)',
  role: 'Rol',
  dueDays: 'Días para vencer',
  checklist: 'Checklist (un elemento por línea)',
  removeTask: 'Quitar tarea',
  addTask: '＋ Agregar tarea',
  saveTasks: 'Guardar tareas',
  portalIntro: 'Seleccione qué campos verá el cliente en el portal.',
  savePortal: 'Guardar campos del portal',
  label: 'Etiqueta',
  yes: 'Sí',
  no: 'No',
  edit: 'Editar',
  remove: 'Quitar',
});
i18n.addResourceBundle('en', NS, {
  kind_server: 'Server',
  kind_hosting: 'Hosting',
  kind_domain: 'Domain',
  kind_dns: 'DNS',
  kind_cdn: 'CDN',
  kind_email: 'Email',
  kind_bulk_email: 'Bulk email',
  kind_ssl_certificate: 'SSL certificate',
  kind_database: 'Database',
  kind_storage: 'Storage',
  kind_wordpress_site: 'WordPress site',
  kind_custom_system: 'Custom system',
  kind_moodle_platform: 'Moodle platform',
  kind_license: 'License',
  kind_other: 'Other',
  ft_text: 'Text',
  ft_number: 'Number',
  ft_select: 'Selection',
  ft_date: 'Date',
  ft_file: 'File',
  ft_checkbox: 'Checkbox',
  stDraft: 'Draft',
  stActive: 'Active',
  stArchived: 'Archived',
  code: 'Code',
  name: 'Name',
  category: 'Category',
  status: 'Status',
  sale: 'Sales channel',
  online: 'Online',
  quoteOnly: 'Quote only',
  typeCount: '{{n}} types',
  searchPh: 'Name or code…',
  searchLabel: 'Search service types',
  allStatuses: 'All statuses',
  allCategories: 'All categories',
  newTypeBtn: '＋ New type',
  categoriesError: 'Could not load the categories: {{error}}',
  typesError: 'Could not load the types: {{error}}',
  retry: 'Retry',
  serviceTypes: 'Service types',
  prev: 'Previous',
  next: 'Next',
  empty: 'No service types',
  adjustFilters: 'Adjust the search or filters.',
  createFirst: 'Create the first service type.',
  conflict: 'It was changed in another session. The data was reloaded.',
  checkFields: 'Check the fields. {{error}}',
  typeSaved: 'Service type saved',
  typeCreated: 'Service type created',
  typeSaveFailed: 'Could not save the type',
  typeActivated: 'Type activated',
  typeArchived: 'Type archived',
  activateFailed: 'Could not activate',
  archiveFailed: 'Could not archive',
  checkFieldsTitle: 'Check the fields',
  addOneOption: 'Add at least one option.',
  fieldUpdated: 'Field updated',
  fieldAdded: 'Field added',
  fieldSaveFailed: 'Could not save the field',
  fieldRemoved: 'Field removed',
  cannotRemove: 'Cannot remove',
  fieldHasValues: 'The field has values; deactivate it.',
  fieldRemoveFailed: 'Could not remove the field',
  tabIdentity: 'Identity',
  tabFields: 'Fields',
  tabTasks: 'Delivery tasks',
  tabPortal: 'Portal fields',
  serviceType: 'Service type',
  newServiceType: 'New service type',
  loadingType: 'Loading service type',
  sectionsLabel: 'Service type sections',
  codeHint: 'Lowercase letters and hyphens; for example premium-support',
  nameEs: 'Name (es)',
  nameEn: 'Name (en)',
  descEs: 'Description (es)',
  descEn: 'Description (en)',
  icon: 'Icon',
  iconHint: 'Icon name',
  selectCategory: 'Select a category',
  saleMode: 'Sales mode',
  component: 'Component',
  none: 'None',
  requiresContract: 'Requires contract',
  defaultProvider: 'Default provider',
  brands: 'Brands',
  saving: 'Saving…',
  save: 'Save',
  activationNote: 'To activate a type it must have at least one brand assigned. The server also validates the other requirements and will show the details if the activation is not valid.',
  activate: 'Activate',
  archive: 'Archive',
  loadingFields: 'Loading fields',
  typeFields: 'Type fields',
  noFields: 'No fields',
  noFieldsText: 'Add fields to capture data when the service is purchased.',
  editField: 'Edit field',
  addField: 'Add field',
  key: 'Key',
  type: 'Type',
  labelEs: 'Label (es)',
  filledBy: 'Filled by',
  customer: 'Customer',
  support: 'Support',
  position: 'Position',
  positionHint: 'Empty: added at the end',
  required: 'Required',
  requiredField: 'Required field',
  active: 'Active',
  activeField: 'Active field',
  options: 'Options',
  optionValue: 'Value {{n}}',
  optionLabel: 'Label {{n}} (es)',
  addOption: '＋ Option',
  saveField: 'Save field',
  cancelEdit: 'Cancel editing',
  taskTitle: 'Task {{n}} (es)',
  role: 'Role',
  dueDays: 'Days until due',
  checklist: 'Checklist (one item per line)',
  removeTask: 'Remove task',
  addTask: '＋ Add task',
  saveTasks: 'Save tasks',
  portalIntro: 'Select which fields the customer will see in the portal.',
  savePortal: 'Save portal fields',
  label: 'Label',
  yes: 'Yes',
  no: 'No',
  edit: 'Edit',
  remove: 'Remove',
});
const tr = (key: string, opts?: Record<string, unknown>): string => i18n.t(key, { ns: NS, ...opts });

const PER = 50;
type TypeDraft = {
  code: string; name: I18nText; description: I18nText; icon: string | null;
  category_id: string; brand_ids: string[]; sale_mode: ServiceTypeSaleMode;
  requires_contract: boolean; default_provider_id: string | null;
  component_kind: ServiceComponentKind | null; delivery_tasks: DeliveryTask[]; portal_fields: string[];
};
type FieldDraft = {
  key: string; label: I18nText; help_text: I18nText; field_type: FieldType;
  options: FieldOption[]; validation: Record<string, unknown>; is_required: boolean;
  filled_by: FilledBy; position: number | undefined; is_active: boolean;
};
const KINDS: ServiceComponentKind[] = [
  'server', 'hosting', 'domain', 'dns', 'cdn', 'email', 'bulk_email', 'ssl_certificate', 'database', 'storage',
  'wordpress_site', 'custom_system', 'moodle_platform', 'license', 'other',
];
const FIELD_TYPES: FieldType[] = ['text', 'number', 'select', 'date', 'file', 'checkbox'];
const kindOptions = (): [ServiceComponentKind, string][] => KINDS.map((k) => [k, tr(`kind_${k}`)]);
const fieldTypeOptions = (): [FieldType, string][] => FIELD_TYPES.map((f) => [f, tr(`ft_${f}`)]);
function statusLabel(s: ServiceType['status']): string { return s === 'draft' ? tr('stDraft') : s === 'active' ? tr('stActive') : tr('stArchived'); }
const initialType = (): TypeDraft => ({
  code: '', name: { es: '', en: '' }, description: { es: '', en: '' }, icon: null, category_id: '', brand_ids: [],
  sale_mode: 'online', requires_contract: false, default_provider_id: null, component_kind: null, delivery_tasks: [], portal_fields: [],
});

export function ServiceTypesPanel() {
  const { t } = useTranslation(NS);
  const can = useCan();
  const [q, setQ] = useState('');
  const [qDeb, setQDeb] = useState('');
  const [status, setStatus] = useState('');
  const [categoryId, setCategoryId] = useState('');
  const [cursor, setCursor] = useState<string | null>(null);
  const [editor, setEditor] = useState<{ id?: string } | null>(null);
  const cats = useLoad(() => catalogApi.categories.list().then((r) => r.data), []);
  const categories = cats.data ?? [];
  const filter = useMemo(() => ({ status: status || undefined, category_id: categoryId || undefined }), [status, categoryId]);
  const res = useLoad(() => catalogApi.serviceTypes.list({ q: qDeb, size: PER, cursor, filter }), [qDeb, filter, cursor]);
  const rows = res.data?.data ?? [];
  const meta = res.data?.meta;
  useEffect(() => { const t = setTimeout(() => { setCursor(null); setQDeb(q.trim()); }, 300); return () => clearTimeout(t); }, [q]);
  const categoryName = (id: string) => categories.find((c) => c.id === id)?.name ?? '—';
  const columns: Column<ServiceType>[] = [
    { key: 'code', header: t('code'), className: 'mono nw', render: (x) => x.code },
    { key: 'name', header: t('name'), minWidth: 180, render: (x) => <button type="button" className="rowlink" style={{ background: 'none', border: 0, padding: 0, cursor: 'pointer' }} onClick={() => setEditor({ id: x.id })}>{x.name.es}</button> },
    { key: 'category', header: t('category'), render: (x) => categoryName(x.category_id) },
    { key: 'status', header: t('status'), render: (x) => <Chip kind={x.status === 'active' ? 'ok' : ''} style={x.status === 'archived' ? { opacity: 0.62 } : undefined}>{statusLabel(x.status)}</Chip> },
    { key: 'sale', header: t('sale'), render: (x) => x.sale_mode === 'online' ? t('online') : t('quoteOnly') },
  ];
  return <>
    <Toolbar count={res.loading ? <Spinner size="sm" /> : t('typeCount', { n: `${rows.length}${meta?.next_cursor ? '+' : ''}` })}>
      <SearchBox value={q} onChange={(v) => { setQ(v); setCursor(null); }} placeholder={t('searchPh')} label={t('searchLabel')} />
      <Select value={status} onChange={(v) => { setStatus(v); setCursor(null); }} label={t('status')} options={[['', t('allStatuses')], ['draft', t('stDraft')], ['active', t('stActive')], ['archived', t('stArchived')]]} />
      <Select value={categoryId} onChange={(v) => { setCategoryId(v); setCursor(null); }} label={t('category')} options={[['', t('allCategories')], ...categories.map((c) => [c.id, c.name] as [string, string])]} />
      {can('catalog.service_type.create') ? <button type="button" className="btn primary" onClick={() => setEditor({})}>{t('newTypeBtn')}</button> : null}
    </Toolbar>
    {cats.error ? <Note kind="warn" role="alert">{t('categoriesError', { error: errorText(cats.error) })}</Note> : null}
    <section className="card" aria-busy={res.loading}>
      {res.error ? <div className="card-b"><Note kind="warn" role="alert">{t('typesError', { error: errorText(res.error) })} <button type="button" className="btn sm" onClick={res.reload}>{t('retry')}</button></Note></div>
        : res.loading ? <Skeleton variant="table" rows={6} />
          : rows.length ? <><DataTable columns={columns} rows={rows} rowKey={(x) => x.id} caption={t('serviceTypes')} />
            <div className="card-b" style={{ display: 'flex', justifyContent: 'flex-end', gap: 8 }}>
              <button type="button" className="btn sm" disabled={res.loading || !meta?.prev_cursor} onClick={() => setCursor(meta?.prev_cursor ?? null)}>{t('prev')}</button>
              <button type="button" className="btn sm" disabled={res.loading || !meta?.next_cursor} onClick={() => setCursor(meta?.next_cursor ?? null)}>{t('next')}</button>
            </div></>
          : <EmptyState title={t('empty')} text={q || status || categoryId ? t('adjustFilters') : t('createFirst')} />}
    </section>
    {editor ? <ServiceTypeEditor id={editor.id} categories={categories} onClose={() => setEditor(null)} onChanged={res.reload} onCreated={(id) => { setEditor({ id }); res.reload(); }} /> : null}
  </>;
}

function ServiceTypeEditor({ id, categories, onClose, onChanged, onCreated }: { id?: string; categories: ProductCategory[]; onClose: () => void; onChanged: () => void; onCreated: (id: string) => void }) {
  const { t } = useTranslation(NS);
  const { toast } = useApp();
  const can = useCan();
  const { brands } = useLookups();
  const detail = useLoad(() => id ? catalogApi.serviceTypes.get(id) : Promise.resolve(null), [id]);
  const [input, setInput] = useState<TypeDraft>(initialType);
  const [entity, setEntity] = useState<ServiceType | null>(null);
  const [tab, setTab] = useState('identity');
  const [busy, setBusy] = useState(false);
  const [fieldEdit, setFieldEdit] = useState<ServiceTypeField | null>(null);
  const [fieldForm, setFieldForm] = useState<FieldDraft>(newField());
  const [taskChecklist, setTaskChecklist] = useState<Record<number, string>>({});
  const allowedWrite = id ? can('catalog.service_type.update') : can('catalog.service_type.create');
  const fieldsRes = useLoad(() => id ? catalogApi.serviceTypes.fields.list(id) : Promise.resolve([] as ServiceTypeField[]), [id]);
  const providers = useLoad(() => hub.providers.list({ size: 200 }), []);
  useEffect(() => {
    if (detail.data) {
      setEntity(detail.data);
      const { id: _id, version: _version, status: _status, activated_at: _activated, archived_at: _archived, fields: _fields, ...rest } = detail.data;
      setInput({ ...initialType(), ...rest });
      setTaskChecklist(Object.fromEntries((detail.data.delivery_tasks ?? []).map((t, i) => [i, (t.checklist ?? []).join('\n')])));
    }
  }, [detail.data]);
  const set = <K extends keyof TypeDraft>(key: K, value: TypeDraft[K]) => setInput((prev) => ({ ...prev, [key]: value }));
  const updateI18n = (key: 'name' | 'description', lang: 'es' | 'en', value: string) => set(key, { ...(input[key] ?? {}), [lang]: value });
  const handleError = (e: unknown, title: string) => {
    const conflict = isProblem(e) && e.status === 409;
    toast(title, conflict ? t('conflict') : isProblem(e) && e.status === 422 ? t('checkFields', { error: errorText(e) }) : errorText(e), 'err');
    if (conflict) { detail.reload(); fieldsRes.reload(); }
  };
  const save = async () => {
    if (!allowedWrite) return;
    setBusy(true);
    try {
      if (entity) {
        const saved = await catalogApi.serviceTypes.update(entity.id, entity.version, input);
        setEntity(saved); toast(t('typeSaved'), saved.name.es); detail.reload(); onChanged();
      } else {
        const created = await catalogApi.serviceTypes.create(input);
        toast(t('typeCreated'), created.name.es); onCreated(created.id);
      }
    } catch (e) { handleError(e, t('typeSaveFailed')); }
    finally { setBusy(false); }
  };
  const changeStatus = async (action: 'activate' | 'archive') => {
    if (!entity || !can('catalog.service_type.update')) return;
    setBusy(true);
    try {
      const updated = action === 'activate' ? await catalogApi.serviceTypes.activate(entity.id, entity.version) : await catalogApi.serviceTypes.archive(entity.id, entity.version);
      setEntity(updated); toast(action === 'activate' ? t('typeActivated') : t('typeArchived'), updated.name.es); detail.reload(); onChanged();
    } catch (e) { handleError(e, action === 'activate' ? t('activateFailed') : t('archiveFailed')); }
    finally { setBusy(false); }
  };
  const saveTasks = async () => { await save(); };
  const resetField = () => { setFieldEdit(null); setFieldForm(newField()); };
  const saveField = async () => {
    if (!id || !entity || !can('catalog.service_type.update')) return;
    const options = fieldForm.field_type === 'select' ? fieldForm.options : [];
    if (fieldForm.field_type === 'select' && !options?.length) { toast(t('checkFieldsTitle'), t('addOneOption'), 'err'); return; }
    setBusy(true);
    try {
      if (fieldEdit) await catalogApi.serviceTypes.fields.update(id, fieldEdit.id, fieldEdit.version, { label: fieldForm.label, help_text: fieldForm.help_text, is_required: fieldForm.is_required, filled_by: fieldForm.filled_by, position: fieldForm.position, is_active: fieldForm.is_active, options });
      else await catalogApi.serviceTypes.fields.create(id, { ...fieldForm, options });
      toast(fieldEdit ? t('fieldUpdated') : t('fieldAdded')); resetField(); fieldsRes.reload(); detail.reload();
    } catch (e) { handleError(e, t('fieldSaveFailed')); }
    finally { setBusy(false); }
  };
  const removeField = async (f: ServiceTypeField) => {
    if (!id || !can('catalog.service_type.delete')) return;
    try { await catalogApi.serviceTypes.fields.remove(id, f.id); toast(t('fieldRemoved'), f.label.es); fieldsRes.reload(); detail.reload(); }
    catch (e) { if (isProblem(e) && e.status === 409) toast(t('cannotRemove'), t('fieldHasValues'), 'err'); else handleError(e, t('fieldRemoveFailed')); }
  };
  const setTask = (i: number, value: Partial<DeliveryTask>) => set('delivery_tasks', (input.delivery_tasks ?? []).map((t, n) => n === i ? { ...t, ...value } : t));
  const tabs = [{ id: 'identity', label: t('tabIdentity') }, ...(entity ? [{ id: 'status', label: t('status') }, { id: 'fields', label: t('tabFields') }, { id: 'tasks', label: t('tabTasks') }, { id: 'portal', label: t('tabPortal') }] : [])];
  const stLabel: Record<string, string> = { draft: t('stDraft'), active: t('stActive'), archived: t('stArchived') };
  return <Sheet open onClose={onClose} title={entity?.name.es ?? (id ? t('serviceType') : t('newServiceType'))} sub={entity ? `${entity.code} · ${stLabel[entity.status] ?? entity.status}` : t('stDraft')}>
    {id && detail.loading && !detail.data ? <Spinner centered label={t('loadingType')} /> : detail.error ? <Note kind="warn" role="alert">{errorText(detail.error)} <button type="button" className="btn sm" onClick={detail.reload}>{t('retry')}</button></Note> : <>
      {entity ? <Tabs tabs={tabs} value={tab} onChange={setTab} label={t('sectionsLabel')} style={{ marginBottom: 16 }} /> : null}
      {tab === 'identity' ? <div style={{ display: 'grid', gap: 12 }}>
        <FieldText label={t('code')} value={input.code} disabled={!allowedWrite || !!entity} hint={t('codeHint')} onChange={(v) => set('code', v)} />
        <div className="grid g-2"><FieldText label={t('nameEs')} value={input.name.es ?? ''} disabled={!allowedWrite} onChange={(v) => updateI18n('name', 'es', v)} /><FieldText label={t('nameEn')} value={input.name.en ?? ''} disabled={!allowedWrite} onChange={(v) => updateI18n('name', 'en', v)} /></div>
        <div className="grid g-2"><FieldText label={t('descEs')} value={input.description.es ?? ''} disabled={!allowedWrite} multiline onChange={(v) => updateI18n('description', 'es', v)} /><FieldText label={t('descEn')} value={input.description.en ?? ''} disabled={!allowedWrite} multiline onChange={(v) => updateI18n('description', 'en', v)} /></div>
        <div className="grid g-2"><FieldText label={t('icon')} value={input.icon ?? ''} disabled={!allowedWrite} hint={t('iconHint')} onChange={(v) => set('icon', v || null)} /><label className="field">{t('category')}<Select value={input.category_id} disabled={!allowedWrite} options={[['', t('selectCategory')], ...categories.map((c) => [c.id, c.name] as [string, string])]} onChange={(v) => set('category_id', v)} /></label></div>
        <div className="grid g-2"><label className="field">{t('saleMode')}<Select value={input.sale_mode} disabled={!allowedWrite} options={[["online", t('online')], ['quote_only', t('quoteOnly')]]} onChange={(v) => set('sale_mode', v as ServiceTypeSaleMode)} /></label><label className="field">{t('component')}<Select value={input.component_kind ?? ''} disabled={!allowedWrite} options={[['', t('none')], ...kindOptions()]} onChange={(v) => set('component_kind', (v || null) as ServiceComponentKind | null)} /></label></div>
        <div style={{ display: 'flex', alignItems: 'center', gap: 10 }}><span>{t('requiresContract')}</span><Switch checked={input.requires_contract} disabled={!allowedWrite} label={t('requiresContract')} onChange={(v) => set('requires_contract', v)} /></div>
        <label className="field">{t('defaultProvider')}<Select value={input.default_provider_id ?? ''} disabled={!allowedWrite} options={[['', t('none')], ...(providers.data?.data ?? []).map((p) => [p.id, `${p.name} (${p.code})`] as [string, string])]} onChange={(v) => set('default_provider_id', v || null)} /></label>
        <div><b>{t('brands')}</b><div style={{ display: 'grid', gridTemplateColumns: 'repeat(auto-fit,minmax(150px,1fr))', gap: 6, marginTop: 6 }}>{brands.map((b) => <label key={b.id} style={{ display: 'flex', gap: 8, alignItems: 'center' }}><input type="checkbox" disabled={!allowedWrite} checked={input.brand_ids.includes(b.id)} onChange={(e) => set('brand_ids', e.target.checked ? [...input.brand_ids, b.id] : input.brand_ids.filter((x) => x !== b.id))} />{b.name}</label>)}</div></div>
        {allowedWrite ? <button type="button" className="btn primary" disabled={busy || !input.code.trim() || !input.name.es?.trim() || !input.category_id} onClick={() => void save()}>{busy ? t('saving') : t('save')}</button> : null}
      </div> : null}
      {entity && tab === 'status' ? <div style={{ display: 'grid', gap: 14 }}><Chip kind={entity.status === 'active' ? 'ok' : ''} style={entity.status === 'archived' ? { opacity: 0.62 } : undefined}>{statusLabel(entity.status)}</Chip><Note>{t('activationNote')}</Note><div style={{ display: 'flex', gap: 8 }}>{can('catalog.service_type.update') ? <button type="button" className="btn primary" disabled={busy || !input.brand_ids.length || entity.status === 'active'} onClick={() => void changeStatus('activate')}>{t('activate')}</button> : null}{can('catalog.service_type.update') ? <button type="button" className="btn" disabled={busy} onClick={() => void changeStatus('archive')}>{t('archive')}</button> : null}</div></div> : null}
      {entity && tab === 'fields' ? <div style={{ display: 'grid', gap: 12 }}>
        {fieldsRes.error ? <Note kind="warn" role="alert">{errorText(fieldsRes.error)}</Note> : fieldsRes.loading ? <Spinner centered label={t('loadingFields')} /> : (fieldsRes.data ?? []).length ? <DataTable rows={[...(fieldsRes.data ?? [])].sort((a,b) => a.position-b.position)} rowKey={(f) => f.id} caption={t('typeFields')} columns={fieldColumns((f) => { setFieldEdit(f); setFieldForm(fieldToInput(f)); }, removeField, can('catalog.service_type.update'), can('catalog.service_type.delete'))} /> : <EmptyState title={t('noFields')} text={t('noFieldsText')} />}
        {can('catalog.service_type.update') ? <div className="card" style={{ padding: 14, display: 'grid', gap: 10 }}><h3 style={{ margin: 0 }}>{fieldEdit ? t('editField') : t('addField')}</h3>{!fieldEdit ? <div className="grid g-2"><FieldText label={t('key')} value={fieldForm.key} hint="Regex: ^[a-z][a-z0-9_]*$" onChange={(v) => setFieldForm({ ...fieldForm, key: v })} /><label className="field">{t('type')}<Select value={fieldForm.field_type} options={fieldTypeOptions()} onChange={(v) => setFieldForm({ ...fieldForm, field_type: v as FieldType, options: v === 'select' ? fieldForm.options : [] })} /></label></div> : <p className="sub">{fieldEdit.key} · {fieldEdit.field_type}</p>}
          <FieldText label={t('labelEs')} value={fieldForm.label.es ?? ''} onChange={(v) => setFieldForm({ ...fieldForm, label: { ...fieldForm.label, es: v } })} />
          <div className="grid g-2"><label className="field">{t('filledBy')}<Select value={fieldForm.filled_by} options={[["customer", t('customer')], ['staff', t('support')]]} onChange={(v) => setFieldForm({ ...fieldForm, filled_by: v as FilledBy })} /></label><FieldText label={t('position')} type="number" value={fieldForm.position == null ? '' : String(fieldForm.position)} hint={t('positionHint')} onChange={(v) => setFieldForm({ ...fieldForm, position: v === '' ? undefined : Number(v) })} /></div>
          <div style={{ display: 'flex', flexWrap: 'wrap', gap: 16 }}><span>{t('required')} <Switch checked={fieldForm.is_required} label={t('requiredField')} onChange={(v) => setFieldForm({ ...fieldForm, is_required: v })} /></span>{fieldEdit ? <span>{t('active')} <Switch checked={fieldForm.is_active ?? true} label={t('activeField')} onChange={(v) => setFieldForm({ ...fieldForm, is_active: v })} /></span> : null}</div>
          {fieldForm.field_type === 'select' ? <div style={{ display: 'grid', gap: 8 }}><b>{t('options')}</b>{(fieldForm.options ?? []).map((o, i) => <div key={i} className="grid g-2"><FieldText label={t('optionValue', { n: i + 1 })} value={o.value} onChange={(v) => setFieldForm({ ...fieldForm, options: fieldForm.options?.map((x,n) => n === i ? { ...x, value: v } : x) })} /><FieldText label={t('optionLabel', { n: i + 1 })} value={o.label.es ?? ''} onChange={(v) => setFieldForm({ ...fieldForm, options: fieldForm.options?.map((x,n) => n === i ? { ...x, label: { ...x.label, es: v } } : x) })} /></div>)}<button type="button" className="btn sm" onClick={() => setFieldForm({ ...fieldForm, options: [...(fieldForm.options ?? []), { value: '', label: { es: '' } }] })}>{t('addOption')}</button></div> : null}
          <div style={{ display: 'flex', gap: 8 }}><button type="button" className="btn primary" disabled={busy || !fieldForm.label.es?.trim() || (!fieldEdit && (!fieldForm.key.trim() || !/^[a-z][a-z0-9_]*$/.test(fieldForm.key)))} onClick={() => void saveField()}>{fieldEdit ? t('saveField') : t('addField')}</button>{fieldEdit ? <button type="button" className="btn" onClick={resetField}>{t('cancelEdit')}</button> : null}</div>
        </div> : null}
      </div> : null}
      {entity && tab === 'tasks' ? <div style={{ display: 'grid', gap: 12 }}>{(input.delivery_tasks ?? []).map((task, i) => <div key={i} className="card" style={{ padding: 12, display: 'grid', gap: 8 }}><div className="grid g-2"><FieldText label={t('taskTitle', { n: i + 1 })} value={task.title.es ?? ''} onChange={(v) => setTask(i, { title: { ...task.title, es: v } })} /><FieldText label={t('role')} value={task.role ?? ''} onChange={(v) => setTask(i, { role: v || null })} /></div><FieldText label={t('dueDays')} type="number" value={task.due_days == null ? '' : String(task.due_days)} onChange={(v) => setTask(i, { due_days: v === '' ? null : Math.max(0, Number(v)) })} /><FieldText label={t('checklist')} multiline value={taskChecklist[i] ?? (task.checklist ?? []).join('\n')} onChange={(v) => { setTaskChecklist({ ...taskChecklist, [i]: v }); setTask(i, { checklist: v.split('\n').map((x) => x.trim()).filter(Boolean) }); }} /><button type="button" className="btn sm" disabled={!can('catalog.service_type.update')} onClick={() => set('delivery_tasks', (input.delivery_tasks ?? []).filter((_, n) => n !== i))}>{t('removeTask')}</button></div>)}<div style={{ display: 'flex', gap: 8 }}><button type="button" className="btn" disabled={!can('catalog.service_type.update')} onClick={() => set('delivery_tasks', [...(input.delivery_tasks ?? []), { title: { es: '' }, role: null, due_days: null, checklist: [] }])}>{t('addTask')}</button><button type="button" className="btn primary" disabled={busy || !can('catalog.service_type.update')} onClick={() => void saveTasks()}>{t('saveTasks')}</button></div></div> : null}
      {entity && tab === 'portal' ? <div style={{ display: 'grid', gap: 12 }}><p className="sub">{t('portalIntro')}</p>{(fieldsRes.data ?? []).map((f) => <label key={f.id} style={{ display: 'flex', gap: 8, alignItems: 'center' }}><input type="checkbox" disabled={!can('catalog.service_type.update')} checked={(input.portal_fields ?? []).includes(f.key)} onChange={(e) => set('portal_fields', e.target.checked ? [...(input.portal_fields ?? []), f.key] : (input.portal_fields ?? []).filter((k) => k !== f.key))} />{f.label.es} <span className="sub mono">{f.key}</span></label>)}<button type="button" className="btn primary" disabled={busy || !can('catalog.service_type.update')} onClick={() => void save()}>{t('savePortal')}</button></div> : null}
    </>}
  </Sheet>;
}

function newField(): FieldDraft { return { key: '', label: { es: '' }, help_text: {}, field_type: 'text', options: [], validation: {}, is_required: false, filled_by: 'customer', position: undefined, is_active: true }; }
function fieldToInput(f: ServiceTypeField): FieldDraft { return { key: f.key, label: f.label, help_text: f.help_text, field_type: f.field_type, options: f.options, validation: f.validation, is_required: f.is_required, filled_by: f.filled_by, position: f.position, is_active: f.is_active }; }
function FieldText({ label, value, onChange, disabled, hint, multiline, type = 'text' }: { label: string; value: string; onChange: (v: string) => void; disabled?: boolean; hint?: string; multiline?: boolean; type?: string }) {
  return <label className="field">{label}{multiline ? <textarea className="input" value={value} disabled={disabled} onChange={(e) => onChange(e.target.value)} rows={3} /> : <input className="input" type={type} value={value} disabled={disabled} onChange={(e) => onChange(e.target.value)} />}{hint ? <small className="hint">{hint}</small> : null}</label>;
}
function fieldColumns(edit: (f: ServiceTypeField) => void, remove: (f: ServiceTypeField) => void, canUpdate: boolean, canDelete: boolean): Column<ServiceTypeField>[] {
  return [
    { key: 'key', header: tr('key'), className: 'mono', render: (f) => f.key },
    { key: 'label', header: tr('label'), render: (f) => f.label.es },
    { key: 'type', header: tr('type'), render: (f) => f.field_type },
    { key: 'required', header: tr('required'), render: (f) => f.is_required ? tr('yes') : tr('no') },
    { key: 'filled', header: tr('filledBy'), render: (f) => f.filled_by === 'customer' ? tr('customer') : tr('support') },
    { key: 'active', header: tr('active'), render: (f) => <Chip kind={f.is_active ? 'ok' : ''}>{f.is_active ? tr('yes') : tr('no')}</Chip> },
    { key: 'actions', header: '', render: (f) => <span style={{ display: 'flex', gap: 6 }}>{canUpdate ? <button type="button" className="btn sm" onClick={() => edit(f)}>{tr('edit')}</button> : null}{canDelete ? <button type="button" className="btn sm" onClick={() => remove(f)}>{tr('remove')}</button> : null}</span> },
  ];
}
