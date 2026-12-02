/**
 * Editor de "Tiempos de respuesta por severidad" (#ajustes): tiempos de primera
 * respuesta y solución por prioridad de una política de SLA (helpdesk.sla_*).
 * Los tiempos se editan en HORAS (más claro para el operador) y se guardan en minutos.
 */
import { useEffect, useState, type ReactNode } from 'react';
import { type SlaPolicy, type SlaPriority, type SlaTargetInput } from '@hub/api';
import { useApp } from '../../../app/context';
import { hub } from '../../../auth/client';
import { Note, Skeleton } from '../../../components/ui';
import { errorText, useCan, useLoad } from './shared';

const PRIORITIES: { key: SlaPriority; label: string }[] = [
  { key: 'critical', label: 'Crítica' },
  { key: 'high', label: 'Alta' },
  { key: 'medium', label: 'Media' },
  { key: 'low', label: 'Baja' },
];
const DEFAULTS: Record<SlaPriority, [number, number]> = { critical: [30, 240], high: [60, 480], medium: [240, 1440], low: [480, 2880] };
const toH = (min: number) => String(Math.round((min / 60) * 100) / 100);
const toMin = (h: number) => Math.max(1, Math.round(h * 60));
type Draft = Record<SlaPriority, { fr: string; res: string }>;
const draftFrom = (policy?: SlaPolicy): Draft => {
  const d = {} as Draft;
  for (const p of PRIORITIES) {
    const t = policy?.targets.find((x) => x.priority === p.key);
    const [fr, rs] = t ? [t.first_response_minutes, t.resolution_minutes] : DEFAULTS[p.key];
    d[p.key] = { fr: toH(fr), res: toH(rs) };
  }
  return d;
};

export function SlaEditor() {
  const { toast } = useApp();
  const can = useCan();
  const canView = can('helpdesk.sla_policy.view');
  const canEdit = can('helpdesk.sla_target.update');
  const canCreate = can('helpdesk.sla_policy.create');
  const res = useLoad(() => (canView ? hub.support.sla.list() : Promise.resolve(null)), []);
  const policy = res.data?.data?.[0];
  const [draft, setDraft] = useState<Draft>(() => draftFrom());
  const [warn, setWarn] = useState('75');
  const [busy, setBusy] = useState(false);

  useEffect(() => {
    if (!policy) return;
    setDraft(draftFrom(policy));
    setWarn(String(policy.warn_at_percent));
  }, [policy?.id, policy?.version]);

  if (!canView) return null;

  const section = (body: ReactNode) => (
    <section className="card">
      <div className="card-h"><h2 className="sec">Tiempos de respuesta por severidad</h2><small className="sub">Cuánto puede tardar el equipo según la urgencia del caso.</small></div>
      <div className="card-b">{body}</div>
    </section>
  );

  if (res.loading && !res.data) return section(<Skeleton variant="table" rows={4} />);
  if (res.error) return section(<Note kind="warn">No se pudo cargar: {errorText(res.error)} <button className="btn sm" onClick={res.reload}>Reintentar</button></Note>);

  if (!policy) {
    return section(
      <div style={{ display: 'grid', gap: 10 }}>
        <Note>Aún no hay una política de tiempos de respuesta.</Note>
        {canCreate ? (
          <button className="btn primary" style={{ justifySelf: 'start' }} disabled={busy} onClick={async () => {
            setBusy(true);
            try { await hub.support.sla.create({ name: 'Tiempos de respuesta', warn_at_percent: 75 }); toast('Política creada'); res.reload(); }
            catch (e) { toast('No se pudo crear', errorText(e), 'err'); } finally { setBusy(false); }
          }}>Crear política de tiempos</button>
        ) : <span className="sub">Pide a un administrador que la cree.</span>}
      </div>,
    );
  }

  const set = (p: SlaPriority, k: 'fr' | 'res', v: string) => setDraft((d) => ({ ...d, [p]: { ...d[p], [k]: v } }));

  const save = async () => {
    const targets: SlaTargetInput[] = PRIORITIES.map((p) => ({
      priority: p.key,
      first_response_minutes: toMin(Number(draft[p.key].fr) || 0),
      resolution_minutes: toMin(Number(draft[p.key].res) || 0),
    }));
    const bad = targets.find((t) => t.resolution_minutes < t.first_response_minutes);
    if (bad) { toast('Revise los tiempos', `En "${PRIORITIES.find((p) => p.key === bad.priority)?.label}" la solución no puede ser menor que la primera respuesta.`, 'err'); return; }
    setBusy(true);
    try {
      await hub.support.sla.setTargets(policy.id, targets);
      const w = Math.max(1, Math.min(99, Math.round(Number(warn) || 75)));
      if (w !== policy.warn_at_percent) await hub.support.sla.update(policy.id, policy.version, { warn_at_percent: w });
      toast('Tiempos de respuesta guardados');
      res.reload();
    } catch (e) { toast('No se pudo guardar', errorText(e), 'err'); } finally { setBusy(false); }
  };

  return section(
    <div style={{ display: 'grid', gap: 14 }}>
      <p className="sub" style={{ margin: 0 }}>Para cada nivel de urgencia, en cuántas <b>horas</b> hábiles debe darse la primera respuesta y resolverse el caso.</p>
      <div className="tw">
        <table className="t">
          <thead><tr><th>Urgencia</th><th>Primera respuesta (h)</th><th>Solución (h)</th></tr></thead>
          <tbody>
            {PRIORITIES.map((p) => (
              <tr key={p.key}>
                <td className="strong">{p.label}</td>
                <td><input className="input" type="number" min={0.25} step={0.25} value={draft[p.key].fr} disabled={!canEdit} onChange={(e) => set(p.key, 'fr', e.target.value)} style={{ maxWidth: 120 }} /></td>
                <td><input className="input" type="number" min={0.25} step={0.25} value={draft[p.key].res} disabled={!canEdit} onChange={(e) => set(p.key, 'res', e.target.value)} style={{ maxWidth: 120 }} /></td>
              </tr>
            ))}
          </tbody>
        </table>
      </div>
      <label className="field" style={{ maxWidth: 320 }}>Avisar cuando se consuma este % del tiempo
        <input className="input" type="number" min={1} max={99} value={warn} disabled={!canEdit} onChange={(e) => setWarn(e.target.value)} />
      </label>
      {canEdit ? (
        <div><button className="btn primary" disabled={busy} onClick={() => void save()}>{busy ? 'Guardando…' : 'Guardar tiempos'}</button></div>
      ) : <Note>No tienes permiso para cambiar estos tiempos.</Note>}
    </div>,
  );
}
