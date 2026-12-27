import { useMemo, useState } from 'react';
import { useTranslation } from 'react-i18next';
import i18n from '../../i18n';
import { toolHelp } from '../../app/desks';
import { GROUPS, ROUTE_META, href, type RouteId } from '../../app/routeMeta';
import type { ViewProps } from '../../app/routes';
import { MAX_PINS, useWorkspace } from '../../app/workspace';
import { Icon } from '../../components/Icon';
import { EmptyState, PageHead, SearchBox } from '../../components/ui';
import { norm } from '../../data/format';

// Textos propios de la vista, co-ubicados: el espacio de nombres se registra al
// importar el módulo. Los nombres de ruta/grupo salen del catálogo central (Fase 1).
const NS = 'herramientas';
i18n.addResourceBundle('es', NS, {
  crumb: 'Todas las herramientas',
  title: 'Todas las herramientas',
  sub: 'Fije las que más usa y aparecerán en «Mi trabajo» ({{pins}} de {{max}}).',
  resetTo: 'Volver a las sugeridas para {{desk}}',
  searchLabel: 'Buscar herramienta',
  searchPh: '¿Qué necesita hacer? Ej. cobrar, dominio, contrato',
  emptyTitle: 'Sin resultados',
  emptyText: 'Ninguna de sus herramientas coincide con «{{q}}».',
  pin: 'Fijar',
  unpin: 'Quitar',
  pinAria: 'Fijar en Mi trabajo: {{name}}',
  unpinAria: 'Quitar de Mi trabajo: {{name}}',
}, true, true);
i18n.addResourceBundle('en', NS, {
  crumb: 'All tools',
  title: 'All tools',
  sub: 'Pin the ones you use most and they will show under “My work” ({{pins}} of {{max}}).',
  resetTo: 'Reset to the suggestions for {{desk}}',
  searchLabel: 'Search tools',
  searchPh: 'What do you need to do? E.g. collect, domain, contract',
  emptyTitle: 'No results',
  emptyText: 'None of your tools match “{{q}}”.',
  pin: 'Pin',
  unpin: 'Unpin',
  pinAria: 'Pin to My work: {{name}}',
  unpinAria: 'Remove from My work: {{name}}',
}, true, true);

/** Todas las herramientas de la persona, con qué hace cada una y el botón para acercarla. */
export default function HerramientasView(_: ViewProps) {
  const { t } = useTranslation(NS);
  const { t: tc } = useTranslation();
  const { desk, tools, pins, custom, togglePin, resetPins } = useWorkspace();
  const [q, setQ] = useState('');
  const found = useMemo(() => {
    const n = norm(q).trim();
    return tools.filter((r) => !n || norm(`${tc(`nav.routes.${r}`)} ${toolHelp(r) ?? ''} ${tc(`nav.groups.${ROUTE_META[r].g}`)}`).includes(n));
  }, [q, tools, tc]);

  return (
    <>
      <PageHead
        crumbs={[[tc('nav.groups.Operación'), 'inicio'], [t('crumb')]]}
        title={t('title')}
        sub={t('sub', { pins: pins.length, max: MAX_PINS })}
        actions={custom ? <button type="button" className="btn" onClick={resetPins}>{t('resetTo', { desk: tc(desk.name) })}</button> : null}
      />
      <div style={{ maxWidth: 520, marginBottom: 18 }}><SearchBox value={q} onChange={setQ} label={t('searchLabel')} placeholder={t('searchPh')} /></div>
      {!found.length ? <EmptyState title={t('emptyTitle')} text={t('emptyText', { q })} /> : null}
      {GROUPS.map((g) => {
        const items = found.filter((r) => ROUTE_META[r].g === g);
        return items.length ? (
          <section key={g} className="tool-group" aria-label={tc(`nav.groups.${g}`)}>
            <h2 className="sec">{tc(`nav.groups.${g}`)}</h2>
            <ul className="tools">{items.map((r) => <Tool key={r} r={r} pinned={pins.includes(r)} onPin={() => togglePin(r)} />)}</ul>
          </section>
        ) : null;
      })}
    </>
  );
}

function Tool({ r, pinned, onPin }: { r: RouteId; pinned: boolean; onPin: () => void }) {
  const { t } = useTranslation(NS);
  const { t: tc } = useTranslation();
  const m = ROUTE_META[r];
  const name = tc(`nav.routes.${r}`);
  return (
    <li className="tool">
      <a href={href(r)}>
        <Icon name={m.ic} />
        <span><b>{name}</b>{toolHelp(r) ? <small>{toolHelp(r)}</small> : null}</span>
      </a>
      <button type="button" className={`btn sm${pinned ? '' : ' ghost'}`} aria-pressed={pinned} aria-label={pinned ? t('unpinAria', { name }) : t('pinAria', { name })} onClick={onPin}>
        {pinned ? t('unpin') : t('pin')}
      </button>
    </li>
  );
}
