/**
 * Buscador de prospecto (escribir nombre / empresa / código / correo → elegir), al
 * estilo de CustomerSearch. Devuelve el UUID del prospecto elegido (o null) por
 * `onChange`; nunca pide el UUID a mano. `value` es el lead_id actual.
 *
 * Sustituye al antiguo <select> plano que listaba TODOS los prospectos: cuando hay
 * muchos, una lista larga es inmanejable. Aquí se busca contra la API (q) y se eligen
 * hasta 8 coincidencias.
 */
import { useEffect, useRef, useState, type ReactNode } from 'react';
import { useTranslation } from 'react-i18next';
import i18n from '../../../i18n';
import type { Lead } from '@hub/api';
import { hub } from '../../../auth/client';

const NS = 'lead-search';
i18n.addResourceBundle('es', NS, {
  label: 'Prospecto',
  change: 'Cambiar',
  searchPh: 'Buscar por nombre, empresa, código o correo…',
  searchLabel: 'Buscar prospecto',
  noResults: 'Sin prospectos que coincidan.',
}, true, true);
i18n.addResourceBundle('en', NS, {
  label: 'Lead',
  change: 'Change',
  searchPh: 'Search by name, company, code or email…',
  searchLabel: 'Search lead',
  noResults: 'No matching leads.',
}, true, true);

const leadLine = (l: Lead) => [l.name, l.company_name, l.email].filter(Boolean).join(' · ');

export function LeadSearch({ value, onChange, error, label, disabled = false }: {
  value: string;
  onChange: (id: string | null) => void;
  error?: ReactNode;
  label?: string;
  disabled?: boolean;
}) {
  const { t } = useTranslation(NS);
  const [selected, setSelected] = useState<Lead | null>(null);
  const [cq, setCq] = useState('');
  const [cqDeb, setCqDeb] = useState('');
  const [found, setFound] = useState<Lead[]>([]);
  const [loading, setLoading] = useState(false);
  const selRef = useRef(selected);
  selRef.current = selected;

  // Si llega un value (p. ej. al editar), carga el prospecto para mostrar su nombre.
  useEffect(() => {
    if (!value) { setSelected(null); return; }
    if (selRef.current && selRef.current.id === value) return;
    let active = true;
    void hub.sales.leads.get(value).then((l) => { if (active) setSelected(l); }).catch(() => { /* se mostrará solo el buscador */ });
    return () => { active = false; };
  }, [value]);

  useEffect(() => {
    const timer = setTimeout(() => setCqDeb(cq.trim()), 300);
    return () => clearTimeout(timer);
  }, [cq]);

  useEffect(() => {
    if (selected || !cqDeb) { setFound([]); return; }
    let active = true;
    setLoading(true);
    void hub.sales.leads.list({ q: cqDeb, size: 8, sort: '-created_at' })
      .then((page) => { if (active) setFound(page.data); })
      .catch(() => { if (active) setFound([]); })
      .finally(() => { if (active) setLoading(false); });
    return () => { active = false; };
  }, [cqDeb, selected]);

  const pick = (l: Lead) => { setSelected(l); onChange(l.id); };
  const clear = () => { setSelected(null); setCq(''); setCqDeb(''); onChange(null); };

  return (
    <div className="field full">
      {label ?? t('label')}
      {selected ? (
        <div style={{ display: 'flex', gap: 8, alignItems: 'center' }}>
          <b>{selected.name}</b>
          <span className="sub"><span className="mono">{selected.code}</span>{selected.company_name ? ` · ${selected.company_name}` : ''}</span>
          {!disabled ? <button type="button" className="btn sm" onClick={clear}>{t('change')}</button> : null}
        </div>
      ) : disabled ? (
        <span className="sub">—</span>
      ) : (
        <>
          <input className="input" type="search" value={cq} placeholder={t('searchPh')} aria-label={t('searchLabel')} onChange={(e) => setCq(e.target.value)} />
          {found.length ? (
            <ul style={{ listStyle: 'none', margin: '6px 0 0', padding: 0, display: 'grid', gap: 4 }}>
              {found.map((l) => (
                <li key={l.id}>
                  <button type="button" className="btn sm" style={{ width: '100%', justifyContent: 'flex-start' }} onClick={() => pick(l)}>
                    {leadLine(l)} · <span className="mono">{l.code}</span>
                  </button>
                </li>
              ))}
            </ul>
          ) : cqDeb && !loading ? (
            <small className="hint">{t('noResults')}</small>
          ) : null}
        </>
      )}
      {error}
    </div>
  );
}
