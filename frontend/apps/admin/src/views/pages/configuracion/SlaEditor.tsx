/**
 * Editor de "Tiempos de respuesta por severidad" (#ajustes): tiempos de primera
 * respuesta y solución por prioridad de una política de SLA (helpdesk.sla_*).
 * Los tiempos se editan en HORAS (más claro para el operador) y se guardan en minutos.
 */
import { useEffect, useState, type ReactNode } from 'react';
import { Trans, useTranslation } from 'react-i18next';
import i18n from '../../../i18n';
import { type SlaPolicy, type SlaPriority, type SlaTargetInput } from '@hub/api';
import { useApp } from '../../../app/context';
import { hub } from '../../../auth/client';
import { Note, Skeleton } from '../../../components/ui';
import { errorText, useCan, useLoad } from './shared';

const NS = 'config-sla-editor';
i18n.addResourceBundle('es', NS, {
  prCritical: 'Crítica',
  prHigh: 'Alta',
  prMedium: 'Media',
  prLow: 'Baja',
  title: 'Tiempos de respuesta por severidad',
  sub: 'Cuánto puede tardar el equipo según la urgencia del caso.',
  loadFailed: 'No se pudo cargar:',
  retry: 'Reintentar',
  noPolicy: 'Aún no hay una política de tiempos de respuesta.',
  policyCreated: 'Política creada',
  createFailed: 'No se pudo crear',
  createPolicy: 'Crear política de tiempos',
  askAdmin: 'Pide a un administrador que la cree.',
  checkTimes: 'Revise los tiempos',
  badTimes: 'En "{{priority}}" la solución no puede ser menor que la primera respuesta.',
  saved: 'Tiempos de respuesta guardados',
  saveFailed: 'No se pudo guardar',
  intro: 'Para cada nivel de urgencia, en cuántas <b>horas</b> hábiles debe darse la primera respuesta y resolverse el caso.',
  colUrgency: 'Urgencia',
  colFirst: 'Primera respuesta (h)',
  colResolution: 'Solución (h)',
  warnAt: 'Avisar cuando se consuma este % del tiempo',
  saving: 'Guardando…',
  saveTimes: 'Guardar tiempos',
  noPermission: 'No tienes permiso para cambiar estos tiempos.',
}, true, true);
i18n.addResourceBundle('en', NS, {
  prCritical: 'Critical',
  prHigh: 'High',
  prMedium: 'Medium',
  prLow: 'Low',
  title: 'Response times by severity',
  sub: 'How long the team may take depending on how urgent the case is.',
  loadFailed: 'Could not load:',
  retry: 'Retry',
  noPolicy: 'There is no response time policy yet.',
  policyCreated: 'Policy created',
  createFailed: 'Could not create',
  createPolicy: 'Create response time policy',
  askAdmin: 'Ask an administrator to create it.',
  checkTimes: 'Check the times',
  badTimes: 'In "{{priority}}" the resolution time cannot be shorter than the first response.',
  saved: 'Response times saved',
  saveFailed: 'Could not save',
  intro: 'For each urgency level, how many business <b>hours</b> there are to send the first response and resolve the case.',
  colUrgency: 'Urgency',
  colFirst: 'First response (h)',
  colResolution: 'Resolution (h)',
  warnAt: 'Warn when this % of the time has elapsed',
  saving: 'Saving…',
  saveTimes: 'Save times',
  noPermission: 'You do not have permission to change these times.',
}, true, true);

const PRIORITIES: { key: SlaPriority; labelKey: string }[] = [
  { key: 'critical', labelKey: 'prCritical' },
  { key: 'high', labelKey: 'prHigh' },
  { key: 'medium', labelKey: 'prMedium' },
  { key: 'low', labelKey: 'prLow' },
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
  const { t } = useTranslation(NS);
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
      <div className="card-h"><h2 className="sec">{t('title')}</h2><small className="sub">{t('sub')}</small></div>
      <div className="card-b">{body}</div>
    </section>
  );

  if (res.loading && !res.data) return section(<Skeleton variant="table" rows={4} />);
  if (res.error) return section(<Note kind="warn">{t('loadFailed')} {errorText(res.error)} <button className="btn sm" onClick={res.reload}>{t('retry')}</button></Note>);

  if (!policy) {
    return section(
      <div style={{ display: 'grid', gap: 10 }}>
        <Note>{t('noPolicy')}</Note>
        {canCreate ? (
          <button className="btn primary" style={{ justifySelf: 'start' }} disabled={busy} onClick={async () => {
            setBusy(true);
            try { await hub.support.sla.create({ name: 'Tiempos de respuesta', warn_at_percent: 75 }); toast(t('policyCreated')); res.reload(); }
            catch (e) { toast(t('createFailed'), errorText(e), 'err'); } finally { setBusy(false); }
          }}>{t('createPolicy')}</button>
        ) : <span className="sub">{t('askAdmin')}</span>}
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
    const bad = targets.find((x) => x.resolution_minutes < x.first_response_minutes);
    if (bad) { toast(t('checkTimes'), t('badTimes', { priority: t(PRIORITIES.find((p) => p.key === bad.priority)?.labelKey ?? '') }), 'err'); return; }
    setBusy(true);
    try {
      await hub.support.sla.setTargets(policy.id, targets);
      const w = Math.max(1, Math.min(99, Math.round(Number(warn) || 75)));
      if (w !== policy.warn_at_percent) await hub.support.sla.update(policy.id, policy.version, { warn_at_percent: w });
      toast(t('saved'));
      res.reload();
    } catch (e) { toast(t('saveFailed'), errorText(e), 'err'); } finally { setBusy(false); }
  };

  return section(
    <div style={{ display: 'grid', gap: 14 }}>
      <p className="sub" style={{ margin: 0 }}><Trans t={t} i18nKey="intro" components={{ b: <b /> }} /></p>
      <div className="tw">
        <table className="t">
          <thead><tr><th>{t('colUrgency')}</th><th>{t('colFirst')}</th><th>{t('colResolution')}</th></tr></thead>
          <tbody>
            {PRIORITIES.map((p) => (
              <tr key={p.key}>
                <td className="strong">{t(p.labelKey)}</td>
                <td><input className="input" type="number" min={0.25} step={0.25} value={draft[p.key].fr} disabled={!canEdit} onChange={(e) => set(p.key, 'fr', e.target.value)} style={{ maxWidth: 120 }} /></td>
                <td><input className="input" type="number" min={0.25} step={0.25} value={draft[p.key].res} disabled={!canEdit} onChange={(e) => set(p.key, 'res', e.target.value)} style={{ maxWidth: 120 }} /></td>
              </tr>
            ))}
          </tbody>
        </table>
      </div>
      <label className="field" style={{ maxWidth: 320 }}>{t('warnAt')}
        <input className="input" type="number" min={1} max={99} value={warn} disabled={!canEdit} onChange={(e) => setWarn(e.target.value)} />
      </label>
      {canEdit ? (
        <div><button className="btn primary" disabled={busy} onClick={() => void save()}>{busy ? t('saving') : t('saveTimes')}</button></div>
      ) : <Note>{t('noPermission')}</Note>}
    </div>,
  );
}
