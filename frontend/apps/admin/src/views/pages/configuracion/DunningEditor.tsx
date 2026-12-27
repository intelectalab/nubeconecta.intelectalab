import { useMemo, useState } from 'react';
import { useTranslation } from 'react-i18next';
import i18n from '../../../i18n';
import type { SettingValue } from '@hub/api';
import { Icon } from '../../../components/Icon';
import { Select, Switch } from '../../../components/ui';

/**
 * Editor interactivo de la secuencia de avisos de cobranza
 * (billing.dunning.default_sequence), en lugar del JSON crudo. Cada etapa se
 * edita con controles; los campos no mostrados se conservan tal cual al guardar.
 */

type Stage = Record<string, unknown> & {
  code?: string; days?: number; active?: boolean; timing?: string;
  actions?: string[]; channels?: string[];
};
type DunningValue = { stages: Stage[]; options: Record<string, string[]> };

const NS = 'config-dunning-editor';
i18n.addResourceBundle('es', NS, {
  timingBeforeDue: 'antes del vencimiento',
  timingOnDue: 'el día del vencimiento',
  timingAfterDue: 'después del vencimiento',
  chEmail: 'Correo',
  chPortal: 'Portal',
  chWhatsapp: 'WhatsApp (todavía no se envía)',
  acSendNotice: 'Enviar aviso',
  acFinanceTask: 'Crear tarea de finanzas',
  acSuspend: 'Suspender servicio',
  copyFinance: 'Copia a Finanzas',
  copyManager: 'Copia al ejecutivo de cuenta',
  copyNone: 'Sin copia interna',
  nbSendAnyway: 'Enviar igual',
  nbNextDay: 'Pasar al siguiente día hábil',
  roleBilling: 'Contacto de facturación',
  roleAdmin: 'Contacto administrativo',
  roleTech: 'Contacto técnico',
  onDueCap: 'El día del vencimiento',
  offBeforeOne: '{{n}} día antes',
  offBeforeMany: '{{n}} días antes',
  offAfterOne: '{{n}} día después',
  offAfterMany: '{{n}} días después',
  simTitle: 'Simulador',
  simLive: 'se actualiza en vivo',
  dueDate: 'Fecha de vencimiento',
  amount: 'Monto',
  currency: 'Moneda',
  simEmpty: 'Agregue etapas activas para ver la simulación.',
  simSummaryOne: '{{n}} etapa · monto simulado {{money}}.',
  simSummaryMany: '{{n}} etapas · monto simulado {{money}}.',
  textBeforeOne: '{{n}} día antes del vencimiento',
  textBeforeMany: '{{n}} días antes del vencimiento',
  textAfterOne: '{{n}} día después del vencimiento',
  textAfterMany: '{{n}} días después del vencimiento',
  noStages: 'No hay etapas configuradas. Agregue la primera.',
  stageActiveAria: 'Etapa {{code}} activa',
  inactive: 'Inactiva',
  active: 'Activa',
  removeStageAria: 'Quitar etapa {{code}}',
  whenSent: 'Cuándo se envía',
  moment: 'Momento',
  days: 'Días',
  daysAria: 'Días de la etapa {{code}}',
  channels: 'Canales',
  actions: 'Acciones',
  advanced: 'Opciones avanzadas',
  internalCopy: 'Copia interna',
  nonBusinessLabel: 'Si cae en día no hábil',
  nonBusinessShort: 'Día no hábil',
  recipient: 'Destinatario',
  sendTime: 'Hora de envío',
  sendTimeAria: 'Hora de envío de la etapa {{code}}',
  template: 'Plantilla de correo',
  templateAria: 'Plantilla de la etapa {{code}}',
  paymentLink: 'Incluir enlace de pago',
  voucher: 'Permitir subir comprobante',
  addStage: 'Agregar etapa',
  discard: 'Descartar',
  saving: 'Guardando…',
  saveSequence: 'Guardar secuencia',
}, true, true);
i18n.addResourceBundle('en', NS, {
  timingBeforeDue: 'before the due date',
  timingOnDue: 'on the due date',
  timingAfterDue: 'after the due date',
  chEmail: 'Email',
  chPortal: 'Portal',
  chWhatsapp: 'WhatsApp (not sent yet)',
  acSendNotice: 'Send notice',
  acFinanceTask: 'Create finance task',
  acSuspend: 'Suspend service',
  copyFinance: 'Copy to Finance',
  copyManager: 'Copy to account manager',
  copyNone: 'No internal copy',
  nbSendAnyway: 'Send anyway',
  nbNextDay: 'Move to the next business day',
  roleBilling: 'Billing contact',
  roleAdmin: 'Administrative contact',
  roleTech: 'Technical contact',
  onDueCap: 'On the due date',
  offBeforeOne: '{{n}} day before',
  offBeforeMany: '{{n}} days before',
  offAfterOne: '{{n}} day after',
  offAfterMany: '{{n}} days after',
  simTitle: 'Simulator',
  simLive: 'updates live',
  dueDate: 'Due date',
  amount: 'Amount',
  currency: 'Currency',
  simEmpty: 'Add active stages to see the simulation.',
  simSummaryOne: '{{n}} stage · simulated amount {{money}}.',
  simSummaryMany: '{{n}} stages · simulated amount {{money}}.',
  textBeforeOne: '{{n}} day before the due date',
  textBeforeMany: '{{n}} days before the due date',
  textAfterOne: '{{n}} day after the due date',
  textAfterMany: '{{n}} days after the due date',
  noStages: 'No stages configured. Add the first one.',
  stageActiveAria: 'Stage {{code}} active',
  inactive: 'Inactive',
  active: 'Active',
  removeStageAria: 'Remove stage {{code}}',
  whenSent: 'When it is sent',
  moment: 'Timing',
  days: 'Days',
  daysAria: 'Days for stage {{code}}',
  channels: 'Channels',
  actions: 'Actions',
  advanced: 'Advanced options',
  internalCopy: 'Internal copy',
  nonBusinessLabel: 'If it falls on a non-business day',
  nonBusinessShort: 'Non-business day',
  recipient: 'Recipient',
  sendTime: 'Send time',
  sendTimeAria: 'Send time for stage {{code}}',
  template: 'Email template',
  templateAria: 'Template for stage {{code}}',
  paymentLink: 'Include payment link',
  voucher: 'Allow proof of payment upload',
  addStage: 'Add stage',
  discard: 'Discard',
  saving: 'Saving…',
  saveSequence: 'Save sequence',
}, true, true);
const tr = (key: string): string => i18n.t(key, { ns: NS });

const timingLabels = (): Record<string, string> => ({ before_due: tr('timingBeforeDue'), on_due: tr('timingOnDue'), after_due: tr('timingAfterDue') });
const channelLabels = (): Record<string, string> => ({ email: tr('chEmail'), portal: tr('chPortal'), whatsapp: tr('chWhatsapp') });
const actionLabels = (): Record<string, string> => ({ send_notice: tr('acSendNotice'), create_finance_task: tr('acFinanceTask'), suspend_service: tr('acSuspend') });
const copyLabels = (): Record<string, string> => ({ finance: tr('copyFinance'), account_manager: tr('copyManager'), none: tr('copyNone') });
const nonBusinessLabels = (): Record<string, string> => ({ send_anyway: tr('nbSendAnyway'), next_business_day: tr('nbNextDay') });
const roleLabels = (): Record<string, string> => ({ billing: tr('roleBilling'), administrative: tr('roleAdmin'), technical: tr('roleTech') });
const lbl = (map: Record<string, string>, v: string) => map[v] ?? v;
const opts = (values: string[] | undefined, map: Record<string, string>): [string, string][] => (values ?? []).map((v) => [v, lbl(map, v)]);

/** Acepta el valor ya desenvuelto ({stages,options}) o, por robustez, el envoltorio antiguo. */
function normalize(value: SettingValue): DunningValue {
  const raw = (value && typeof value === 'object' && !Array.isArray(value) ? (value as Record<string, unknown>) : {}) as Record<string, unknown>;
  const inner = (raw.stages === undefined && raw.value && typeof raw.value === 'object' ? (raw.value as Record<string, unknown>) : raw);
  const stages = Array.isArray(inner.stages) ? (inner.stages as Stage[]) : [];
  const options = (inner.options && typeof inner.options === 'object' ? inner.options : {}) as Record<string, string[]>;
  return { stages, options };
}

function CheckGroup({ legend, all, selected, onToggle, disabled, labels }: {
  legend: string; all: string[]; selected: string[]; onToggle: (v: string) => void; disabled: boolean; labels: Record<string, string>;
}) {
  return (
    <fieldset style={{ border: 0, padding: 0, margin: 0, minWidth: 0 }}>
      <legend className="sub" style={{ marginBottom: 6 }}>{legend}</legend>
      <div style={{ display: 'flex', flexWrap: 'wrap', gap: 10 }}>
        {all.map((v) => (
          <label key={v} style={{ display: 'inline-flex', alignItems: 'center', gap: 6, cursor: disabled ? 'default' : 'pointer' }}>
            <input type="checkbox" checked={selected.includes(v)} disabled={disabled} onChange={() => onToggle(v)} />
            {lbl(labels, v)}
          </label>
        ))}
      </div>
    </fieldset>
  );
}

/** Simulador en vivo: fecha de vencimiento + monto → cuándo caería cada etapa activa. */
function DunningSimulator({ stages }: { stages: Stage[] }) {
  const { t, i18n: lng } = useTranslation(NS);
  const [due, setDue] = useState(() => new Date(Date.now() + 15 * 86400000).toISOString().slice(0, 10));
  const [amount, setAmount] = useState('349');
  const [cur, setCur] = useState('PEN');
  const rows = useMemo(() => {
    const base = new Date(due + 'T00:00:00');
    if (Number.isNaN(base.getTime())) return [];
    return stages.filter((s) => s.active !== false).map((s) => {
      const timing = s.timing ?? 'after_due';
      const days = typeof s.days === 'number' ? s.days : Number(s.days ?? 0);
      const d = new Date(base);
      if (timing === 'before_due') d.setDate(d.getDate() - days);
      else if (timing === 'after_due') d.setDate(d.getDate() + days);
      const off = timing === 'on_due' ? t('onDueCap') : t(`${timing === 'before_due' ? 'offBefore' : 'offAfter'}${days === 1 ? 'One' : 'Many'}`, { n: days });
      const chans = (s.channels ?? []).map((c) => lbl(channelLabels(), c)).join(' + ') || '—';
      const act = (s.actions ?? []).map((a) => lbl(actionLabels(), a)).join(', ') || String(s.code ?? '');
      const suspend = (s.actions ?? []).includes('suspend_service');
      return { date: d, off, chans, act, suspend, code: String(s.code ?? '') };
    }).sort((a, b) => a.date.getTime() - b.date.getTime());
  }, [stages, due, t]);
  const fmt = (d: Date) => d.toLocaleDateString(lng.language?.startsWith('en') ? 'en-US' : 'es-PE', { day: '2-digit', month: 'short', year: 'numeric' });
  return (
    <aside className="card" style={{ margin: 0, position: 'sticky', top: 8 }}>
      <div className="card-h" style={{ justifyContent: 'space-between' }}><h3 className="sec">{t('simTitle')}</h3><small className="sub">{t('simLive')}</small></div>
      <div className="card-b" style={{ display: 'grid', gap: 12 }}>
        <label className="field">{t('dueDate')}<input className="input" type="date" value={due} onChange={(e) => setDue(e.target.value)} /></label>
        <div style={{ display: 'flex', gap: 8 }}>
          <label className="field" style={{ flex: 1 }}>{t('amount')}<input className="input" type="number" min={0} value={amount} onChange={(e) => setAmount(e.target.value)} /></label>
          <label className="field" style={{ width: 90 }}>{t('currency')}<Select value={cur} onChange={setCur} options={[['PEN', 'S/'], ['USD', 'US$']]} label={t('currency')} /></label>
        </div>
        {rows.length === 0 ? <p className="sub">{t('simEmpty')}</p> : (
          <ol style={{ listStyle: 'none', margin: 0, padding: 0, display: 'grid', gap: 10 }}>
            {rows.map((r, i) => (
              <li key={i} style={{ display: 'flex', gap: 10, alignItems: 'flex-start' }}>
                <span aria-hidden style={{ marginTop: 4, width: 10, height: 10, borderRadius: '50%', flex: '0 0 auto', background: r.suspend ? 'var(--danger-text)' : 'var(--muted)' }} />
                <div style={{ flex: 1, minWidth: 0 }}>
                  <div style={{ display: 'flex', justifyContent: 'space-between', gap: 8 }}><strong>{r.act}</strong><small className="sub">{fmt(r.date)}</small></div>
                  <small className="sub">{r.off} · {r.chans}</small>
                </div>
              </li>
            ))}
          </ol>
        )}
        <small className="sub">{t(rows.length === 1 ? 'simSummaryOne' : 'simSummaryMany', { n: rows.length, money: `${cur === 'USD' ? 'US$' : 'S/'} ${amount || '0'}` })}</small>
      </div>
    </aside>
  );
}

export function DunningEditor({ value, disabled, saving, onSave }: {
  value: SettingValue; disabled: boolean; saving: boolean; onSave: (next: DunningValue) => void;
}) {
  const { t } = useTranslation(NS);
  const initial = useMemo(() => normalize(value), [value]);
  const [stages, setStages] = useState<Stage[]>(initial.stages);
  const [dirty, setDirty] = useState(false);
  const options = initial.options;

  const patch = (i: number, p: Partial<Stage>) => { setStages((s) => s.map((st, j) => (j === i ? { ...st, ...p } : st))); setDirty(true); };
  const toggleIn = (arr: string[] | undefined, v: string) => { const a = Array.isArray(arr) ? arr : []; return a.includes(v) ? a.filter((x) => x !== v) : [...a, v]; };
  const addStage = () => {
    setStages((s) => [...s, { code: `etapa_${s.length + 1}`, days: 0, active: true, timing: options.timing?.[0] ?? 'after_due', actions: ['send_notice'], channels: ['email'] }]);
    setDirty(true);
  };
  const removeStage = (i: number) => { setStages((s) => s.filter((_, j) => j !== i)); setDirty(true); };
  const reset = () => { setStages(initial.stages); setDirty(false); };

  const timingText = (st: Stage) => {
    const tm = st.timing ?? 'after_due';
    if (tm === 'on_due') return t('onDueCap');
    const d = typeof st.days === 'number' ? st.days : Number(st.days ?? 0);
    return t(`${tm === 'before_due' ? 'textBefore' : 'textAfter'}${d === 1 ? 'One' : 'Many'}`, { n: d });
  };

  return (
    <div style={{ display: 'grid', gridTemplateColumns: 'minmax(0, 1fr) minmax(280px, 340px)', gap: 16, alignItems: 'start' }}>
      <div style={{ display: 'grid', gap: 12 }}>
      {stages.length === 0 ? <p className="sub">{t('noStages')}</p> : null}
      {stages.map((st, i) => {
        const timing = st.timing ?? 'after_due';
        const code = String(st.code ?? `etapa_${i + 1}`);
        return (
          <div key={i} className="card" style={{ margin: 0, opacity: st.active === false ? 0.6 : 1 }}>
            <div className="card-h" style={{ gap: 10, alignItems: 'center', flexWrap: 'wrap' }}>
              <span className="chip">{code}</span>
              <strong style={{ flex: 1, minWidth: 140 }}>{timingText(st)}</strong>
              <Switch checked={st.active !== false} onChange={(v) => patch(i, { active: v })} disabled={disabled} label={t('stageActiveAria', { code })}>
                {st.active === false ? t('inactive') : t('active')}
              </Switch>
              <button className="btn sm" type="button" disabled={disabled} onClick={() => removeStage(i)} aria-label={t('removeStageAria', { code })}><Icon name="trash" size="sm" /></button>
            </div>
            <div className="card-b" style={{ display: 'grid', gap: 12 }}>
              <div style={{ display: 'flex', gap: 10, flexWrap: 'wrap', alignItems: 'flex-end' }}>
                <label className="field" style={{ maxWidth: 230 }}>{t('whenSent')}
                  <Select value={timing} onChange={(v) => patch(i, { timing: v })} options={opts(options.timing ?? Object.keys(timingLabels()), timingLabels())} disabled={disabled} label={t('moment')} />
                </label>
                {timing !== 'on_due' ? (
                  <label className="field" style={{ maxWidth: 130 }}>{t('days')}
                    <input className="input" type="number" min={0} value={st.days == null ? '' : String(st.days)} disabled={disabled} aria-label={t('daysAria', { code })} onChange={(e) => patch(i, { days: e.target.value === '' ? 0 : Number(e.target.value) })} />
                  </label>
                ) : null}
              </div>
              <CheckGroup legend={t('channels')} all={(options.channels ?? Object.keys(channelLabels())).filter((c) => c !== 'whatsapp' || (st.channels ?? []).includes('whatsapp'))} selected={st.channels ?? []} onToggle={(v) => patch(i, { channels: toggleIn(st.channels, v) })} disabled={disabled} labels={channelLabels()} />
              <CheckGroup legend={t('actions')} all={options.actions ?? Object.keys(actionLabels())} selected={st.actions ?? []} onToggle={(v) => patch(i, { actions: toggleIn(st.actions, v) })} disabled={disabled} labels={actionLabels()} />
              <details>
                <summary className="sub" style={{ cursor: 'pointer' }}>{t('advanced')}</summary>
                <div style={{ display: 'grid', gap: 10, marginTop: 10, gridTemplateColumns: 'repeat(auto-fit, minmax(210px, 1fr))' }}>
                  <label className="field">{t('internalCopy')}
                    <Select value={String(st.internal_copy ?? 'none')} onChange={(v) => patch(i, { internal_copy: v })} options={opts(options.internal_copy ?? Object.keys(copyLabels()), copyLabels())} disabled={disabled} label={t('internalCopy')} />
                  </label>
                  <label className="field">{t('nonBusinessLabel')}
                    <Select value={String(st.non_business_day ?? 'send_anyway')} onChange={(v) => patch(i, { non_business_day: v })} options={opts(options.non_business_day ?? Object.keys(nonBusinessLabels()), nonBusinessLabels())} disabled={disabled} label={t('nonBusinessShort')} />
                  </label>
                  <label className="field">{t('recipient')}
                    <Select value={String(st.recipient_contact_role ?? 'billing')} onChange={(v) => patch(i, { recipient_contact_role: v })} options={opts(options.recipient_contact_role ?? Object.keys(roleLabels()), roleLabels())} disabled={disabled} label={t('recipient')} />
                  </label>
                  <label className="field">{t('sendTime')}
                    <input className="input" type="time" value={String(st.send_time ?? '09:00')} disabled={disabled} aria-label={t('sendTimeAria', { code })} onChange={(e) => patch(i, { send_time: e.target.value })} />
                  </label>
                  <label className="field" style={{ gridColumn: '1 / -1' }}>{t('template')}
                    <input className="input" value={String(st.template ?? '')} disabled={disabled} aria-label={t('templateAria', { code })} onChange={(e) => patch(i, { template: e.target.value })} />
                  </label>
                  <Switch checked={st.include_payment_link !== false} onChange={(v) => patch(i, { include_payment_link: v })} disabled={disabled}>{t('paymentLink')}</Switch>
                  <Switch checked={st.allow_voucher_upload !== false} onChange={(v) => patch(i, { allow_voucher_upload: v })} disabled={disabled}>{t('voucher')}</Switch>
                </div>
              </details>
            </div>
          </div>
        );
      })}
      <div style={{ display: 'flex', gap: 8, flexWrap: 'wrap' }}>
        <button className="btn" type="button" disabled={disabled} onClick={addStage}><Icon name="plus" size="sm" />{t('addStage')}</button>
        <span style={{ flex: 1 }} />
        {dirty ? <button className="btn" type="button" disabled={saving} onClick={reset}>{t('discard')}</button> : null}
        <button className="btn primary" type="button" disabled={disabled || saving || !dirty} onClick={() => { onSave({ ...initial, stages, options }); setDirty(false); }}>
          <Icon name="check" size="sm" />{saving ? t('saving') : t('saveSequence')}
        </button>
      </div>
      </div>
      <DunningSimulator stages={stages} />
    </div>
  );
}
