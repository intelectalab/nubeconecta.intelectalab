/**
 * Selector de modo de operación del inquilino: cómo vende (`onboarding.sales_mode`: panel u
 * online) y qué página comercial usa (`onboarding.web_presence`). Define qué pasos le pide el
 * asistente «Activa tu tienda» (OnlineSalesReadiness). Vive en el propio asistente y, como hogar
 * persistente, en «Ventas en línea». Escribe por el API de ajustes (permiso settings.setting.update);
 * sin permiso solo muestra la elección actual. Al guardar, avisa al padre para recargar el readiness.
 */
import { useState } from 'react';
import { useTranslation } from 'react-i18next';
import { isProblem, type SettingDefinition } from '@hub/api';
import i18n from '../../i18n';
import { Skeleton } from '../../components/ui';
import { useApp } from '../../app/context';
import { errorText, settingsApi, useCan, useLoad } from './configuracion/shared';

const NS = 'onboarding-mode';
i18n.addResourceBundle('es', NS, {
  q1: '¿Cómo vendes?',
  q2: 'Tu página comercial',
  mode_panel: 'Todo en el panel',
  mode_panel_d: 'Tu equipo registra cada venta y emite el comprobante.',
  mode_online: 'Venta en línea',
  mode_online_d: 'Tus clientes compran solos desde la web.',
  web_external: 'Tengo mi propia web',
  web_mysite: 'La que arma el sistema',
  web_wordpress: 'Uso WordPress',
  web_none: 'Ninguna por ahora',
  hintPanel: 'En este modo no hace falta publicar la tienda web: te pedimos solo lo necesario para facturar desde el panel.',
  saved: 'Guardado',
  saveFailed: 'No se pudo guardar',
  conflict: 'Otra persona lo cambió. Reintenta.',
}, true, true);
i18n.addResourceBundle('en', NS, {
  q1: 'How do you sell?',
  q2: 'Your commercial page',
  mode_panel: 'All from the panel',
  mode_panel_d: 'Your team records each sale and issues the receipt.',
  mode_online: 'Online sales',
  mode_online_d: 'Your customers buy on their own from the web.',
  web_external: 'I have my own website',
  web_mysite: 'The one the system builds',
  web_wordpress: 'I use WordPress',
  web_none: 'None for now',
  hintPanel: 'In this mode you do not need to publish the web store: we only ask for what you need to bill from the panel.',
  saved: 'Saved',
  saveFailed: 'Could not save',
  conflict: 'Someone else changed it. Try again.',
}, true, true);

const SALES = ['panel', 'online'] as const;
const WEB = ['external', 'mysite', 'wordpress', 'none'] as const;

export function OnboardingModePicker({ onChanged }: { onChanged?: () => void }) {
  const { t } = useTranslation(NS);
  const { toast } = useApp();
  const can = useCan();
  const picks = useLoad<{ data: SettingDefinition[]; meta: { total: number } }>(() => settingsApi.settings.list('Puesta en marcha'), []);
  const [busy, setBusy] = useState<string | null>(null);

  if (picks.loading && !picks.data) return <Skeleton rows={2} />;
  if (picks.error || !picks.data) return null;

  const byKey = new Map(picks.data.data.map((s) => [s.key, s]));
  const sales = byKey.get('onboarding.sales_mode');
  const web = byKey.get('onboarding.web_presence');
  if (!sales || !web) return null;
  const canUpdate = can('settings.setting.update');
  const salesValue = (sales.effective.value ?? sales.default) as string;
  const webValue = (web.effective.value ?? web.default) as string;

  const save = async (s: SettingDefinition, value: string) => {
    if (!canUpdate || busy) return;
    setBusy(s.key);
    try {
      await settingsApi.settings.put(s.key, { scope_type: 'global', value, version: s.effective.version ?? undefined });
      toast(t('saved'));
      picks.reload();
      onChanged?.();
    } catch (e) {
      toast(t('saveFailed'), isProblem(e) && e.status === 409 ? t('conflict') : errorText(e), 'err');
      if (isProblem(e) && e.status === 409) picks.reload();
    } finally { setBusy(null); }
  };

  return (
    <div style={{ display: 'grid', gap: 14 }}>
      <fieldset style={{ border: 0, margin: 0, padding: 0, display: 'grid', gap: 8 }}>
        <legend style={{ fontWeight: 600, fontSize: 13, padding: 0 }}>{t('q1')}</legend>
        <div style={{ display: 'grid', gridTemplateColumns: 'repeat(auto-fit, minmax(210px, 1fr))', gap: 10 }}>
          {SALES.map((m) => {
            const on = salesValue === m;
            return (
              <button
                key={m}
                type="button"
                aria-pressed={on}
                disabled={!canUpdate || busy !== null}
                onClick={() => void save(sales, m)}
                style={{
                  textAlign: 'left',
                  cursor: canUpdate ? 'pointer' : 'default',
                  padding: '10px 12px',
                  borderRadius: 'var(--r-sm)',
                  border: `1.5px solid ${on ? 'var(--brand)' : 'var(--border-strong)'}`,
                  background: on ? 'var(--surface-2)' : 'var(--surface)',
                  display: 'grid',
                  gap: 3,
                }}
              >
                <span style={{ display: 'flex', alignItems: 'center', gap: 8, fontWeight: 600, color: 'var(--text)' }}>
                  <span aria-hidden="true" style={{ flex: 'none', width: 16, height: 16, borderRadius: 999, display: 'inline-flex', alignItems: 'center', justifyContent: 'center', background: on ? 'var(--brand)' : 'transparent', border: on ? 'none' : '1.5px solid var(--border-strong)', color: '#fff', fontSize: 10 }}>{on ? '✓' : ''}</span>
                  {t(`mode_${m}`)}
                </span>
                <span className="muted sm" style={{ paddingLeft: 24 }}>{t(`mode_${m}_d`)}</span>
              </button>
            );
          })}
        </div>
        {salesValue === 'panel' ? <div className="muted sm">{t('hintPanel')}</div> : null}
      </fieldset>

      <label style={{ display: 'grid', gap: 6, maxWidth: 360 }}>
        <span style={{ fontWeight: 600, fontSize: 13 }}>{t('q2')}</span>
        <select
          className="select"
          value={webValue}
          disabled={!canUpdate || busy !== null}
          onChange={(e) => void save(web, e.target.value)}
        >
          {WEB.map((w) => <option key={w} value={w}>{t(`web_${w}`)}</option>)}
        </select>
      </label>
    </div>
  );
}
