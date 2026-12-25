import { useMemo, useState } from 'react';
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

const TIMING: Record<string, string> = { before_due: 'antes del vencimiento', on_due: 'el día del vencimiento', after_due: 'después del vencimiento' };
const CHANNEL: Record<string, string> = { email: 'Correo', portal: 'Portal', whatsapp: 'WhatsApp (todavía no se envía)' };
const ACTION: Record<string, string> = { send_notice: 'Enviar aviso', create_finance_task: 'Crear tarea de finanzas', suspend_service: 'Suspender servicio' };
const COPY: Record<string, string> = { finance: 'Copia a Finanzas', account_manager: 'Copia al ejecutivo de cuenta', none: 'Sin copia interna' };
const NON_BUSINESS: Record<string, string> = { send_anyway: 'Enviar igual', next_business_day: 'Pasar al siguiente día hábil' };
const ROLE: Record<string, string> = { billing: 'Contacto de facturación', administrative: 'Contacto administrativo', technical: 'Contacto técnico' };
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
      const off = timing === 'on_due' ? 'El día del vencimiento' : `${days} ${days === 1 ? 'día' : 'días'} ${timing === 'before_due' ? 'antes' : 'después'}`;
      const chans = (s.channels ?? []).map((c) => lbl(CHANNEL, c)).join(' + ') || '—';
      const act = (s.actions ?? []).map((a) => lbl(ACTION, a)).join(', ') || String(s.code ?? '');
      const suspend = (s.actions ?? []).includes('suspend_service');
      return { date: d, off, chans, act, suspend, code: String(s.code ?? '') };
    }).sort((a, b) => a.date.getTime() - b.date.getTime());
  }, [stages, due]);
  const fmt = (d: Date) => d.toLocaleDateString('es-PE', { day: '2-digit', month: 'short', year: 'numeric' });
  return (
    <aside className="card" style={{ margin: 0, position: 'sticky', top: 8 }}>
      <div className="card-h" style={{ justifyContent: 'space-between' }}><h3 className="sec">Simulador</h3><small className="sub">se actualiza en vivo</small></div>
      <div className="card-b" style={{ display: 'grid', gap: 12 }}>
        <label className="field">Fecha de vencimiento<input className="input" type="date" value={due} onChange={(e) => setDue(e.target.value)} /></label>
        <div style={{ display: 'flex', gap: 8 }}>
          <label className="field" style={{ flex: 1 }}>Monto<input className="input" type="number" min={0} value={amount} onChange={(e) => setAmount(e.target.value)} /></label>
          <label className="field" style={{ width: 90 }}>Moneda<Select value={cur} onChange={setCur} options={[['PEN', 'S/'], ['USD', 'US$']]} label="Moneda" /></label>
        </div>
        {rows.length === 0 ? <p className="sub">Agregue etapas activas para ver la simulación.</p> : (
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
        <small className="sub">{rows.length} etapa{rows.length === 1 ? '' : 's'} · monto simulado {cur === 'USD' ? 'US$' : 'S/'} {amount || '0'}.</small>
      </div>
    </aside>
  );
}

export function DunningEditor({ value, disabled, saving, onSave }: {
  value: SettingValue; disabled: boolean; saving: boolean; onSave: (next: DunningValue) => void;
}) {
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
    const t = st.timing ?? 'after_due';
    if (t === 'on_due') return 'El día del vencimiento';
    const d = typeof st.days === 'number' ? st.days : Number(st.days ?? 0);
    return `${d} ${d === 1 ? 'día' : 'días'} ${t === 'before_due' ? 'antes del' : 'después del'} vencimiento`;
  };

  return (
    <div style={{ display: 'grid', gridTemplateColumns: 'minmax(0, 1fr) minmax(280px, 340px)', gap: 16, alignItems: 'start' }}>
      <div style={{ display: 'grid', gap: 12 }}>
      {stages.length === 0 ? <p className="sub">No hay etapas configuradas. Agregue la primera.</p> : null}
      {stages.map((st, i) => {
        const timing = st.timing ?? 'after_due';
        const code = String(st.code ?? `etapa_${i + 1}`);
        return (
          <div key={i} className="card" style={{ margin: 0, opacity: st.active === false ? 0.6 : 1 }}>
            <div className="card-h" style={{ gap: 10, alignItems: 'center', flexWrap: 'wrap' }}>
              <span className="chip">{code}</span>
              <strong style={{ flex: 1, minWidth: 140 }}>{timingText(st)}</strong>
              <Switch checked={st.active !== false} onChange={(v) => patch(i, { active: v })} disabled={disabled} label={`Etapa ${code} activa`}>
                {st.active === false ? 'Inactiva' : 'Activa'}
              </Switch>
              <button className="btn sm" type="button" disabled={disabled} onClick={() => removeStage(i)} aria-label={`Quitar etapa ${code}`}><Icon name="trash" size="sm" /></button>
            </div>
            <div className="card-b" style={{ display: 'grid', gap: 12 }}>
              <div style={{ display: 'flex', gap: 10, flexWrap: 'wrap', alignItems: 'flex-end' }}>
                <label className="field" style={{ maxWidth: 230 }}>Cuándo se envía
                  <Select value={timing} onChange={(v) => patch(i, { timing: v })} options={opts(options.timing ?? Object.keys(TIMING), TIMING)} disabled={disabled} label="Momento" />
                </label>
                {timing !== 'on_due' ? (
                  <label className="field" style={{ maxWidth: 130 }}>Días
                    <input className="input" type="number" min={0} value={st.days == null ? '' : String(st.days)} disabled={disabled} aria-label={`Días de la etapa ${code}`} onChange={(e) => patch(i, { days: e.target.value === '' ? 0 : Number(e.target.value) })} />
                  </label>
                ) : null}
              </div>
              <CheckGroup legend="Canales" all={(options.channels ?? Object.keys(CHANNEL)).filter((c) => c !== 'whatsapp' || (st.channels ?? []).includes('whatsapp'))} selected={st.channels ?? []} onToggle={(v) => patch(i, { channels: toggleIn(st.channels, v) })} disabled={disabled} labels={CHANNEL} />
              <CheckGroup legend="Acciones" all={options.actions ?? Object.keys(ACTION)} selected={st.actions ?? []} onToggle={(v) => patch(i, { actions: toggleIn(st.actions, v) })} disabled={disabled} labels={ACTION} />
              <details>
                <summary className="sub" style={{ cursor: 'pointer' }}>Opciones avanzadas</summary>
                <div style={{ display: 'grid', gap: 10, marginTop: 10, gridTemplateColumns: 'repeat(auto-fit, minmax(210px, 1fr))' }}>
                  <label className="field">Copia interna
                    <Select value={String(st.internal_copy ?? 'none')} onChange={(v) => patch(i, { internal_copy: v })} options={opts(options.internal_copy ?? Object.keys(COPY), COPY)} disabled={disabled} label="Copia interna" />
                  </label>
                  <label className="field">Si cae en día no hábil
                    <Select value={String(st.non_business_day ?? 'send_anyway')} onChange={(v) => patch(i, { non_business_day: v })} options={opts(options.non_business_day ?? Object.keys(NON_BUSINESS), NON_BUSINESS)} disabled={disabled} label="Día no hábil" />
                  </label>
                  <label className="field">Destinatario
                    <Select value={String(st.recipient_contact_role ?? 'billing')} onChange={(v) => patch(i, { recipient_contact_role: v })} options={opts(options.recipient_contact_role ?? Object.keys(ROLE), ROLE)} disabled={disabled} label="Destinatario" />
                  </label>
                  <label className="field">Hora de envío
                    <input className="input" type="time" value={String(st.send_time ?? '09:00')} disabled={disabled} aria-label={`Hora de envío de la etapa ${code}`} onChange={(e) => patch(i, { send_time: e.target.value })} />
                  </label>
                  <label className="field" style={{ gridColumn: '1 / -1' }}>Plantilla de correo
                    <input className="input" value={String(st.template ?? '')} disabled={disabled} aria-label={`Plantilla de la etapa ${code}`} onChange={(e) => patch(i, { template: e.target.value })} />
                  </label>
                  <Switch checked={st.include_payment_link !== false} onChange={(v) => patch(i, { include_payment_link: v })} disabled={disabled}>Incluir enlace de pago</Switch>
                  <Switch checked={st.allow_voucher_upload !== false} onChange={(v) => patch(i, { allow_voucher_upload: v })} disabled={disabled}>Permitir subir comprobante</Switch>
                </div>
              </details>
            </div>
          </div>
        );
      })}
      <div style={{ display: 'flex', gap: 8, flexWrap: 'wrap' }}>
        <button className="btn" type="button" disabled={disabled} onClick={addStage}><Icon name="plus" size="sm" />Agregar etapa</button>
        <span style={{ flex: 1 }} />
        {dirty ? <button className="btn" type="button" disabled={saving} onClick={reset}>Descartar</button> : null}
        <button className="btn primary" type="button" disabled={disabled || saving || !dirty} onClick={() => { onSave({ ...initial, stages, options }); setDirty(false); }}>
          <Icon name="check" size="sm" />{saving ? 'Guardando…' : 'Guardar secuencia'}
        </button>
      </div>
      </div>
      <DunningSimulator stages={stages} />
    </div>
  );
}
