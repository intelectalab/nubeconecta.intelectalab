import { TODO } from '../../app/desks';
import { href } from '../../app/routeMeta';
import { useApp } from '../../app/context';
import { useWorkspace } from '../../app/workspace';
import { Icon } from '../../components/Icon';
import { EmptyState, Note } from '../../components/ui';
import { NF0 } from '../../data';
import { errorText, useCan } from './clientes/shared';

/** Inicio según el escritorio: qué necesita hacer, qué está pendiente y cómo va. */
export function DeskHome() {
  const { allowed } = useApp();
  const can = useCan();
  const { desk, queue, queueError, reloadQueue } = useWorkspace();
  const actions = desk.actions.filter((a) => allowed(a.r) && (!a.perm || can(a.perm))).slice(0, 4);
  const todo = TODO.filter((t) => desk.todo.includes(t.k) && allowed(t.r) && (queue?.[t.k] ?? 0) > 0);
  const numbers = desk.numbers.filter((n) => allowed(n.r) && queue?.[n.k] !== undefined);

  return (
    <>
      {actions.length ? (
        <section aria-labelledby="hDo" className="desk-sec">
          <h2 className="sec" id="hDo">¿Qué necesita hacer?</h2>
          <div className="desk-acts">
            {actions.map((a) => (
              <a key={a.t} className="desk-act" href={href(a.r, a.p)}>
                <Icon name={a.ic} size="lg" />
                <span><b>{a.t}</b><small>{a.s}</small></span>
              </a>
            ))}
          </div>
        </section>
      ) : null}
      <div className={numbers.length ? 'desk-cols' : undefined}>
        <section className="card" aria-labelledby="hTodo">
          <div className="card-h"><h2 className="sec" id="hTodo">Pendiente hoy</h2></div>
          {queueError ? (
            <Note kind="warn" role="alert" style={{ margin: 12 }}>
              No se pudo cargar lo pendiente: {errorText(queueError)} <button type="button" className="btn sm" onClick={reloadQueue}>Reintentar</button>
            </Note>
          ) : !queue ? (
            <p className="sub" style={{ margin: 16 }}>Cargando…</p>
          ) : !todo.length ? (
            <EmptyState icon="check" title="Todo al día" text="No tiene nada pendiente por ahora." />
          ) : (
            <ul className="todo">
              {todo.map((t) => {
                const n = queue[t.k] ?? 0;
                return (
                  <li key={t.k} className={t.hot ? 'hot' : undefined}>
                    <b className="n">{NF0.format(n)}</b>
                    <span className="tx"><b>{n === 1 ? t.one : t.many}</b><small>{t.s}</small></span>
                    <a className="btn sm" href={href(t.r, t.p)} aria-label={`${t.cta}: ${n} ${n === 1 ? t.one : t.many}`}>{t.cta}</a>
                  </li>
                );
              })}
            </ul>
          )}
        </section>
        {numbers.length ? (
          <section className="card" aria-labelledby="hNum">
            <div className="card-h"><h2 className="sec" id="hNum">Cómo voy</h2></div>
            <ul className="nums">
              {numbers.map((n) => <li key={n.k}><a href={href(n.r, n.p)}><span>{n.l}</span><b>{NF0.format(queue?.[n.k] ?? 0)}</b></a></li>)}
            </ul>
          </section>
        ) : null}
      </div>
    </>
  );
}
