import { useMemo, useState } from 'react';
import { TOOL_HELP } from '../../app/desks';
import { GROUPS, ROUTE_META, href, type RouteId } from '../../app/routeMeta';
import type { ViewProps } from '../../app/routes';
import { MAX_PINS, useWorkspace } from '../../app/workspace';
import { Icon } from '../../components/Icon';
import { EmptyState, PageHead, SearchBox } from '../../components/ui';
import { norm } from '../../data/format';

/** Todas las herramientas de la persona, con qué hace cada una y el botón para acercarla. */
export default function HerramientasView(_: ViewProps) {
  const { desk, tools, pins, custom, togglePin, resetPins } = useWorkspace();
  const [q, setQ] = useState('');
  const found = useMemo(() => {
    const n = norm(q).trim();
    return tools.filter((r) => !n || norm(`${ROUTE_META[r].t} ${TOOL_HELP[r] ?? ''} ${ROUTE_META[r].g}`).includes(n));
  }, [q, tools]);

  return (
    <>
      <PageHead
        crumbs={[['Operación', 'inicio'], ['Todas las herramientas']]}
        title="Todas las herramientas"
        sub={`Fije las que más usa y aparecerán en «Mi trabajo» (${pins.length} de ${MAX_PINS}).`}
        actions={custom ? <button type="button" className="btn" onClick={resetPins}>Volver a las sugeridas para {desk.name}</button> : null}
      />
      <div style={{ maxWidth: 520, marginBottom: 18 }}><SearchBox value={q} onChange={setQ} label="Buscar herramienta" placeholder="¿Qué necesita hacer? Ej. cobrar, dominio, contrato" /></div>
      {!found.length ? <EmptyState title="Sin resultados" text={`Ninguna de sus herramientas coincide con «${q}».`} /> : null}
      {GROUPS.map((g) => {
        const items = found.filter((r) => ROUTE_META[r].g === g);
        return items.length ? (
          <section key={g} className="tool-group" aria-label={g}>
            <h2 className="sec">{g}</h2>
            <ul className="tools">{items.map((r) => <Tool key={r} r={r} pinned={pins.includes(r)} onPin={() => togglePin(r)} />)}</ul>
          </section>
        ) : null;
      })}
    </>
  );
}

function Tool({ r, pinned, onPin }: { r: RouteId; pinned: boolean; onPin: () => void }) {
  const m = ROUTE_META[r];
  return (
    <li className="tool">
      <a href={href(r)}>
        <Icon name={m.ic} />
        <span><b>{m.t}</b>{TOOL_HELP[r] ? <small>{TOOL_HELP[r]}</small> : null}</span>
      </a>
      <button type="button" className={`btn sm${pinned ? '' : ' ghost'}`} aria-pressed={pinned} aria-label={`${pinned ? 'Quitar de' : 'Fijar en'} Mi trabajo: ${m.t}`} onClick={onPin}>
        {pinned ? 'Quitar' : 'Fijar'}
      </button>
    </li>
  );
}
