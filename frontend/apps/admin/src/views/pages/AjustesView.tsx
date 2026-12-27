import { useMemo, useState } from 'react';
import { useTranslation } from 'react-i18next';
import i18n from '../../i18n';
import { isProblem, type BusinessHourInterval, type BusinessHours, type Holiday, type HolidayInput, type SettingDefinition, type SettingValue } from '@hub/api';
import { useApp } from '../../app/context';
import { DataTable, type Column } from '../../components/DataTable';
import { Icon } from '../../components/Icon';
import { EmptyState, Note, PageHead, Select, Skeleton, Switch } from '../../components/ui';
import { errorText, settingsApi, useCan, useLoad } from './configuracion/shared';
import { DunningEditor } from './configuracion/DunningEditor';
import { SlaEditor } from './configuracion/SlaEditor';
import { ScopeOverridesSheet } from './configuracion/ScopeOverrides';

const NS = 'ajustes-view';
i18n.addResourceBundle('es', NS, {
  monday: 'Lunes',
  tuesday: 'Martes',
  wednesday: 'Miércoles',
  thursday: 'Jueves',
  friday: 'Viernes',
  saturday: 'Sábado',
  sunday: 'Domingo',
  autoSuspend: 'Suspender servicios automáticamente',
  dunningSequence: 'Secuencia de avisos de cobranza',
  lateFeePercentage: 'Porcentaje del saldo vencido',
  lateFeeFixed: 'Monto fijo',
  debitNote: 'Nota de débito',
  nextInvoice: 'Próxima factura',
  checkFields: 'Revise los campos.',
  hoursSaved: 'Horario guardado',
  hoursSavedText: 'Se actualizó el calendario de atención.',
  hoursFailed: 'No se pudo guardar el horario',
  promptCountry: 'País (ISO alfa-2)',
  promptDate: 'Fecha (AAAA-MM-DD)',
  promptName: 'Nombre del feriado',
  confirmRecurring: '¿Se repite cada año? Acepte para recurrente; cancele para una sola fecha.',
  holidayUpdated: 'Feriado actualizado',
  holidayCreated: 'Feriado creado',
  holidaySaveFailed: 'No se pudo guardar el feriado',
  confirmDelete: '¿Eliminar «{{name}}» ({{date}})?',
  holidayDeleted: 'Feriado eliminado',
  holidayDeleteFailed: 'No se pudo eliminar el feriado',
  settingSaved: 'Ajuste guardado',
  settingFailed: 'No se pudo guardar el ajuste',
  colDate: 'Fecha',
  colName: 'Nombre',
  colCountry: 'País',
  colRecurring: 'Recurrente',
  colActions: 'Acciones',
  yes: 'Sí',
  no: 'No',
  edit: 'Editar',
  deleteAria: 'Eliminar {{name}}',
  crumbConfig: 'Configuración',
  title: 'Cobranza y tiempos de respuesta',
  sub: 'Horario, feriados y ajustes de cobranza que gobiernan los vencimientos.',
  hoursTitle: 'Horario de atención',
  saveHours: 'Guardar horario',
  noHoursPermission: 'No tiene permiso para consultar el horario (settings.business_hours.view).',
  retry: 'Reintentar',
  hoursHelp: 'Define los rangos de atención por día (p. ej. 9:00 a 18:00). Un día sin tramos cuenta como cerrado. Se usa para calcular plazos en días hábiles.',
  timezone: 'Zona horaria',
  closed: 'Cerrado',
  opensAria: '{{day}}: apertura',
  closesAria: '{{day}}: cierre',
  to: 'a',
  removeSlotAria: 'Quitar tramo {{day}}',
  addSlot: 'Agregar tramo',
  legalNote: 'Los feriados y los tramos de este calendario permiten calcular plazos en días hábiles del Libro de Reclamaciones.',
  holidays: 'Feriados',
  addHoliday: 'Agregar feriado',
  noHolidayPermission: 'No tiene permiso para consultar feriados (settings.holiday.view).',
  noHolidays: 'Sin feriados',
  noHolidaysText: 'Agregue feriados para el calendario legal.',
  collections: 'Cobranza',
  noSettingsPermission: 'No tiene permiso para consultar ajustes (settings.setting.view).',
  noBillingSettings: 'Sin ajustes de cobranza',
  saving: 'Guardando…',
  on: 'Activado',
  off: 'Desactivado',
  invalidJson: 'JSON inválido',
  invalidJsonText: 'Revise el contenido antes de guardar.',
  readOnly: 'Solo lectura: requiere {{permission}}.',
  scopes: 'Ámbitos (marca, cliente…)',
}, true, true);
i18n.addResourceBundle('en', NS, {
  monday: 'Monday',
  tuesday: 'Tuesday',
  wednesday: 'Wednesday',
  thursday: 'Thursday',
  friday: 'Friday',
  saturday: 'Saturday',
  sunday: 'Sunday',
  autoSuspend: 'Suspend services automatically',
  dunningSequence: 'Dunning notice sequence',
  lateFeePercentage: 'Percentage of the overdue balance',
  lateFeeFixed: 'Fixed amount',
  debitNote: 'Debit note',
  nextInvoice: 'Next invoice',
  checkFields: 'Check the fields.',
  hoursSaved: 'Schedule saved',
  hoursSavedText: 'The business hours calendar was updated.',
  hoursFailed: 'Could not save the schedule',
  promptCountry: 'Country (ISO alpha-2)',
  promptDate: 'Date (YYYY-MM-DD)',
  promptName: 'Holiday name',
  confirmRecurring: 'Does it repeat every year? Press OK for recurring, or Cancel for a single date.',
  holidayUpdated: 'Holiday updated',
  holidayCreated: 'Holiday created',
  holidaySaveFailed: 'Could not save the holiday',
  confirmDelete: 'Delete “{{name}}” ({{date}})?',
  holidayDeleted: 'Holiday deleted',
  holidayDeleteFailed: 'Could not delete the holiday',
  settingSaved: 'Setting saved',
  settingFailed: 'Could not save the setting',
  colDate: 'Date',
  colName: 'Name',
  colCountry: 'Country',
  colRecurring: 'Recurring',
  colActions: 'Actions',
  yes: 'Yes',
  no: 'No',
  edit: 'Edit',
  deleteAria: 'Delete {{name}}',
  crumbConfig: 'Settings',
  title: 'Collections and response times',
  sub: 'Business hours, holidays and collection settings that govern due dates.',
  hoursTitle: 'Business hours',
  saveHours: 'Save schedule',
  noHoursPermission: 'You do not have permission to view business hours (settings.business_hours.view).',
  retry: 'Retry',
  hoursHelp: 'Set the opening ranges for each day (e.g. 9:00 to 18:00). A day without ranges counts as closed. Used to calculate deadlines in business days.',
  timezone: 'Time zone',
  closed: 'Closed',
  opensAria: '{{day}}: opening time',
  closesAria: '{{day}}: closing time',
  to: 'to',
  removeSlotAria: 'Remove {{day}} range',
  addSlot: 'Add range',
  legalNote: 'The holidays and ranges in this calendar are used to calculate business-day deadlines for the Complaints Book.',
  holidays: 'Holidays',
  addHoliday: 'Add holiday',
  noHolidayPermission: 'You do not have permission to view holidays (settings.holiday.view).',
  noHolidays: 'No holidays',
  noHolidaysText: 'Add holidays to the legal calendar.',
  collections: 'Collections',
  noSettingsPermission: 'You do not have permission to view settings (settings.setting.view).',
  noBillingSettings: 'No collection settings',
  saving: 'Saving…',
  on: 'On',
  off: 'Off',
  invalidJson: 'Invalid JSON',
  invalidJsonText: 'Check the content before saving.',
  readOnly: 'Read-only: requires {{permission}}.',
  scopes: 'Scopes (brand, customer…)',
}, true, true);
const tr = (key: string): string => i18n.t(key, { ns: NS });

const DAYS = ['monday', 'tuesday', 'wednesday', 'thursday', 'friday', 'saturday', 'sunday'];
/**
 * Etiquetas legibles para los ajustes de cobranza (evita mostrar la clave técnica cruda). La mora
 * (billing.late_fee.*) y billing.collections_inbox_days no se muestran: aún no los usa ningún proceso.
 */
const billingLabels = (): Record<string, string> => ({
  'billing.dunning.auto_suspend': tr('autoSuspend'),
  'billing.dunning.default_sequence': tr('dunningSequence'),
});
/** Etiquetas traducidas para los valores enum (el cliente no ve claves crudas como «percentage»). */
const enumLabelMap = (): Record<string, Record<string, string>> => ({
  'billing.late_fee.type': { percentage: tr('lateFeePercentage'), fixed_amount: tr('lateFeeFixed') },
  'billing.late_fee.document': { debit_note: tr('debitNote'), next_invoice: tr('nextInvoice') },
});
const HOLIDAY_INPUT: HolidayInput = { country: 'PE', date: '', name: '', recurring: false };
const emptyHours: BusinessHours = { calendar: 'default', timezone: 'America/Lima', version: 0, intervals: [] };

function messageFor(e: unknown) {
  if (isProblem(e) && e.status === 422) return tr('checkFields');
  return errorText(e);
}

export default function AjustesView() {
  const { t } = useTranslation(NS);
  const { toast } = useApp();
  const can = useCan();
  const canSettingsView = can('settings.setting.view');
  const canBusinessView = can('settings.business_hours.view');
  const canHolidayView = can('settings.holiday.view');
  const canHolidayCreate = can('settings.holiday.create');
  const canHolidayUpdate = can('settings.holiday.update');
  const canHolidayDelete = can('settings.holiday.delete');
  const [hoursDraft, setHoursDraft] = useState<BusinessHours | null>(null);
  const [savingHours, setSavingHours] = useState(false);
  const [savingKey, setSavingKey] = useState<string | null>(null);
  const [holidayBusy, setHolidayBusy] = useState(false);
  const [scopeSetting, setScopeSetting] = useState<SettingDefinition | null>(null);

  const hours = useLoad<BusinessHours>(() => (canBusinessView ? settingsApi.businessHours.get('default') : Promise.resolve(emptyHours)), [canBusinessView]);
  const holidayList = useLoad<{ data: Holiday[] }>(() => (canHolidayView ? settingsApi.holidays.list() : Promise.resolve({ data: [] })), [canHolidayView]);
  const settings = useLoad<{ data: SettingDefinition[]; meta: { total: number } }>(() => (canSettingsView ? settingsApi.settings.list() : Promise.resolve({ data: [], meta: { total: 0 } })), [canSettingsView]);
  const holidays = holidayList.data?.data ?? [];
  const billingSettings = useMemo(() => (settings.data?.data ?? []).filter((s) => /^(billing\.|collections\.)/.test(s.key) && /dunning\.(auto_suspend|default_sequence)$/.test(s.key)), [settings.data]);
  const currentHours = hoursDraft ?? hours.data ?? emptyHours;

  const updateIntervals = (weekday: number, transform: (rows: BusinessHourInterval[]) => BusinessHourInterval[]) => {
    const next = { ...currentHours, intervals: [...currentHours.intervals] };
    const rows = next.intervals.filter((i) => i.weekday === weekday);
    const updated = transform(rows).map((r) => ({ ...r, weekday }));
    next.intervals = next.intervals.filter((i) => i.weekday !== weekday).concat(updated);
    setHoursDraft(next);
  };
  const saveHours = async () => {
    setSavingHours(true);
    try {
      const saved = await settingsApi.businessHours.put('default', { version: currentHours.version, timezone: currentHours.timezone || 'America/Lima', intervals: currentHours.intervals.map(({ weekday, opens_at, closes_at }) => ({ weekday, opens_at, closes_at })) });
      hours.setData(saved);
      setHoursDraft(null);
      toast(t('hoursSaved'), t('hoursSavedText'));
    } catch (e) {
      toast(t('hoursFailed'), messageFor(e), 'err');
      if (isProblem(e) && e.status === 409) { setHoursDraft(null); hours.reload(); }
    } finally { setSavingHours(false); }
  };

  const upsertHoliday = async (holiday?: Holiday) => {
    const country = window.prompt(t('promptCountry'), holiday?.country ?? HOLIDAY_INPUT.country);
    if (country === null) return;
    const date = window.prompt(t('promptDate'), holiday?.date ?? '');
    if (date === null) return;
    const name = window.prompt(t('promptName'), holiday?.name ?? '');
    if (name === null) return;
    const recurring = window.confirm(t('confirmRecurring'));
    const input = { country: country.trim().toUpperCase(), date: date.trim(), name: name.trim(), recurring };
    setHolidayBusy(true);
    try {
      if (holiday) await settingsApi.holidays.update(holiday.id, holiday.version, input);
      else await settingsApi.holidays.create(input);
      toast(holiday ? t('holidayUpdated') : t('holidayCreated'));
      holidayList.reload();
    } catch (e) {
      toast(t('holidaySaveFailed'), messageFor(e), 'err');
      if (isProblem(e) && e.status === 409) holidayList.reload();
    } finally { setHolidayBusy(false); }
  };
  const removeHoliday = async (holiday: Holiday) => {
    if (!window.confirm(t('confirmDelete', { name: holiday.name, date: holiday.date }))) return;
    setHolidayBusy(true);
    try { await settingsApi.holidays.remove(holiday.id); toast(t('holidayDeleted')); holidayList.reload(); }
    catch (e) { toast(t('holidayDeleteFailed'), messageFor(e), 'err'); if (isProblem(e) && e.status === 409) holidayList.reload(); }
    finally { setHolidayBusy(false); }
  };

  const saveSetting = async (definition: SettingDefinition, value: SettingValue) => {
    setSavingKey(definition.key);
    try {
      await settingsApi.settings.put(definition.key, { scope_type: 'global', value, version: definition.effective.version ?? undefined });
      toast(t('settingSaved'), definition.key);
      settings.reload();
    } catch (e) {
      toast(t('settingFailed'), messageFor(e), 'err');
      if (isProblem(e) && e.status === 409) settings.reload();
    } finally { setSavingKey(null); }
  };

  const holidayColumns: Column<Holiday>[] = [
    { key: 'date', header: t('colDate'), render: (h) => h.date, sort: (h) => h.date },
    { key: 'name', header: t('colName'), render: (h) => h.name, sort: (h) => h.name },
    { key: 'country', header: t('colCountry'), render: (h) => h.country },
    { key: 'recurring', header: t('colRecurring'), render: (h) => h.recurring ? t('yes') : t('no') },
    { key: 'actions', header: t('colActions'), render: (h) => <span style={{ display: 'flex', gap: 6 }}>{canHolidayUpdate ? <button className="btn sm" type="button" disabled={holidayBusy} onClick={() => void upsertHoliday(h)}>{t('edit')}</button> : null}{canHolidayDelete ? <button className="btn sm" type="button" disabled={holidayBusy} onClick={() => void removeHoliday(h)} aria-label={t('deleteAria', { name: h.name })}><Icon name="trash" size="sm" /></button> : null}</span> },
  ];

  return <>
    <PageHead crumbs={[[ t('crumbConfig'), 'ajustes' ], [ t('title'), 'ajustes' ]]} title={t('title')} sub={t('sub')} />

    <section className="card" style={{ marginBottom: 16 }}>
      <div className="card-h"><h2 className="sec">{t('hoursTitle')}</h2><button className="btn primary" type="button" onClick={() => void saveHours()} disabled={!can('settings.business_hours.update') || savingHours || hours.loading || !!hours.error}><Icon name="check" size="sm" />{t('saveHours')}</button></div>
      <div className="card-b">
        {!canBusinessView ? <Note kind="warn" icon="lock">{t('noHoursPermission')}</Note> : hours.loading ? <Skeleton rows={5} /> : hours.error ? <Note kind="warn" role="alert">{messageFor(hours.error)} <button className="btn sm" onClick={hours.reload}>{t('retry')}</button></Note> : <>
          <p className="sub" style={{ margin: '0 0 12px' }}>{t('hoursHelp')}</p>
          <label className="field" style={{ maxWidth: 360 }}>{t('timezone')}<input className="input" value={currentHours.timezone ?? ''} onChange={(e) => setHoursDraft({ ...currentHours, timezone: e.target.value })} disabled={!can('settings.business_hours.update')} placeholder="America/Lima" /></label>
          <div style={{ display: 'grid', gap: 10, marginTop: 14 }}>{DAYS.map((dayKey, idx) => {
            const day = t(dayKey);
            const weekday = idx + 1;
            const rows = currentHours.intervals.filter((i) => i.weekday === weekday);
            return <div key={weekday} style={{ display: 'grid', gridTemplateColumns: '100px 1fr auto', alignItems: 'center', gap: 10 }}><strong>{day}</strong><div style={{ display: 'grid', gap: 6 }}>{rows.length === 0 ? <span className="sub">{t('closed')}</span> : null}{rows.map((interval, i) => <div key={`${weekday}-${i}`} style={{ display: 'flex', gap: 8, alignItems: 'center' }}><input aria-label={t('opensAria', { day })} className="input" type="time" value={interval.opens_at} disabled={!can('settings.business_hours.update')} onChange={(e) => updateIntervals(weekday, (rs) => rs.map((r, j) => j === i ? { ...r, opens_at: e.target.value } : r))} /><span>{t('to')}</span><input aria-label={t('closesAria', { day })} className="input" type="time" value={interval.closes_at} disabled={!can('settings.business_hours.update')} onChange={(e) => updateIntervals(weekday, (rs) => rs.map((r, j) => j === i ? { ...r, closes_at: e.target.value } : r))} /><button className="btn sm" type="button" disabled={!can('settings.business_hours.update')} onClick={() => updateIntervals(weekday, (rs) => rs.filter((_, j) => j !== i))} aria-label={t('removeSlotAria', { day })}><Icon name="trash" size="sm" /></button></div>)}</div><button className="btn sm" type="button" disabled={!can('settings.business_hours.update')} onClick={() => updateIntervals(weekday, (rs) => [...rs, { weekday, opens_at: '09:00', closes_at: '18:00' }])}>{t('addSlot')}</button></div>;
          })}</div>
          <Note style={{ marginTop: 14 }}>{t('legalNote')}</Note>
        </>}
      </div>
    </section>

    <section className="card" style={{ marginBottom: 16 }}>
      <div className="card-h"><h2 className="sec">{t('holidays')}</h2>{canHolidayCreate ? <button className="btn primary" type="button" disabled={holidayBusy} onClick={() => void upsertHoliday()}><Icon name="plus" size="sm" />{t('addHoliday')}</button> : null}</div>
      <div className="card-b">{!canHolidayView ? <Note kind="warn" icon="lock">{t('noHolidayPermission')}</Note> : holidayList.loading ? <Skeleton rows={4} /> : holidayList.error ? <Note kind="warn" role="alert">{messageFor(holidayList.error)} <button className="btn sm" onClick={holidayList.reload}>{t('retry')}</button></Note> : <DataTable rows={holidays} rowKey={(h) => h.id} columns={holidayColumns} empty={<EmptyState title={t('noHolidays')} text={t('noHolidaysText')} />} />}</div>
    </section>

    <section className="card" style={{ marginBottom: 16 }}>
      <div className="card-h"><h2 className="sec">{t('collections')}</h2></div>
      <div className="card-b">{!canSettingsView ? <Note kind="warn" icon="lock">{t('noSettingsPermission')}</Note> : settings.loading ? <Skeleton rows={5} /> : settings.error ? <Note kind="warn" role="alert">{messageFor(settings.error)} <button className="btn sm" onClick={settings.reload}>{t('retry')}</button></Note> : billingSettings.length === 0 ? <EmptyState title={t('noBillingSettings')} /> : <div className="form-grid">{billingSettings.map((s) => {
        const value = s.effective.value ?? s.default;
        const editable = can(s.edit_permission);
        const busy = savingKey === s.key;
        const label = billingLabels()[s.key] ?? s.key.replace(/^billing\./, '').replace(/\./g, ' · ');
        return <div className="field" key={s.key} style={{ minWidth: 260, gridColumn: s.key === 'billing.dunning.default_sequence' ? '1 / -1' : undefined }}><strong>{label}</strong><small className="sub">{s.description}</small>{s.key === 'billing.dunning.default_sequence' ? <DunningEditor value={value} disabled={!editable || busy} saving={busy} onSave={(next) => void saveSetting(s, next as SettingValue)} /> : s.type === 'boolean' ? <Switch checked={value === true} onChange={(v) => void saveSetting(s, v)} disabled={!editable || busy}>{busy ? t('saving') : value === true ? t('on') : t('off')}</Switch> : s.type === 'enum' ? <Select value={String(value ?? '')} onChange={(v) => void saveSetting(s, v === '' ? null : v)} options={[[ '', '—' ], ...(s.enum_values ?? []).map((v) => [v, enumLabelMap()[s.key]?.[v] ?? v] as [string, string])]} disabled={!editable || busy} /> : ['integer', 'decimal', 'number'].includes(s.type) ? <input key={String(value ?? '')} className="input" type="number" step={s.type === 'integer' ? 1 : 'any'} defaultValue={value == null ? '' : String(value)} disabled={!editable || busy} aria-label={label} onBlur={(e) => { if (e.target.value !== '' && Number(e.target.value) !== Number(value)) void saveSetting(s, Number(e.target.value)); }} onKeyDown={(e) => { if (e.key === 'Enter') e.currentTarget.blur(); }} /> : s.type === 'json' ? <textarea className="input" rows={5} defaultValue={JSON.stringify(value ?? {}, null, 2)} aria-label={label} disabled={!editable || busy} onBlur={(e) => { try { const parsed = JSON.parse(e.target.value) as SettingValue; if (JSON.stringify(parsed) !== JSON.stringify(value)) void saveSetting(s, parsed); } catch { toast(t('invalidJson'), t('invalidJsonText'), 'err'); } }} /> : <input key={String(value ?? '')} className="input" defaultValue={String(value ?? '')} aria-label={label} disabled={!editable || busy} onBlur={(e) => { if (e.target.value !== String(value ?? '')) void saveSetting(s, e.target.value); }} />}{!editable ? <small className="sub">{t('readOnly', { permission: s.edit_permission })}</small> : null}{s.levels.some((l) => l !== 'global') ? <button type="button" className="btn sm" style={{ marginTop: 6, alignSelf: 'flex-start' }} onClick={() => setScopeSetting(s)}><Icon name="layers" size="sm" />{t('scopes')}</button> : null}</div>;
      })}</div>}</div>
    </section>

    <SlaEditor />

    {scopeSetting ? (
      <ScopeOverridesSheet
        settingKey={scopeSetting.key}
        label={billingLabels()[scopeSetting.key] ?? scopeSetting.key}
        enumLabels={enumLabelMap()[scopeSetting.key]}
        onClose={() => setScopeSetting(null)}
        onChanged={() => settings.reload()}
      />
    ) : null}
  </>;
}
