import { useTranslation } from 'react-i18next';
import i18n from '../../i18n';
import { TODO } from '../../app/desks';
import { href } from '../../app/routeMeta';
import { useApp } from '../../app/context';
import { useWorkspace } from '../../app/workspace';
import { Icon } from '../../components/Icon';
import { EmptyState, Note } from '../../components/ui';
import { NF0 } from '../../data';
import { errorText, useCan } from './clientes/shared';

const NS = 'desk-home';
i18n.addResourceBundle('es', NS, {
  doTitle: '¿Qué necesita hacer?',
  todoTitle: 'Pendiente hoy',
  todoError: 'No se pudo cargar lo pendiente:',
  retry: 'Reintentar',
  loading: 'Cargando…',
  emptyTitle: 'Todo al día',
  emptyText: 'No tiene nada pendiente por ahora.',
  numbersTitle: 'Cómo voy',
}, true, true);
i18n.addResourceBundle('en', NS, {
  doTitle: 'What do you need to do?',
  todoTitle: 'Due today',
  todoError: 'Could not load your pending items:',
  retry: 'Retry',
  loading: 'Loading…',
  emptyTitle: 'All caught up',
  emptyText: 'You have nothing pending for now.',
  numbersTitle: 'How I’m doing',
}, true, true);

/** Inicio según el escritorio: qué necesita hacer, qué está pendiente y cómo va. */
export function DeskHome() {
  const { t: tr } = useTranslation(NS);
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
          <h2 className="sec" id="hDo">{tr('doTitle')}</h2>
          <div className="desk-acts">
            {actions.map((a) => (
              <a key={a.t} className="desk-act" href={href(a.r, a.p)}>
                <Icon name={a.ic} size="lg" />
                <span><b>{tr(a.t)}</b><small>{tr(a.s)}</small></span>
              </a>
            ))}
          </div>
        </section>
      ) : null}
      <div className={numbers.length ? 'desk-cols' : undefined}>
        <section className="card" aria-labelledby="hTodo">
          <div className="card-h"><h2 className="sec" id="hTodo">{tr('todoTitle')}</h2></div>
          {queueError ? (
            <Note kind="warn" role="alert" style={{ margin: 12 }}>
              {tr('todoError')} {errorText(queueError)} <button type="button" className="btn sm" onClick={reloadQueue}>{tr('retry')}</button>
            </Note>
          ) : !queue ? (
            <p className="sub" style={{ margin: 16 }}>{tr('loading')}</p>
          ) : !todo.length ? (
            <EmptyState icon="check" title={tr('emptyTitle')} text={tr('emptyText')} />
          ) : (
            <ul className="todo">
              {todo.map((t) => {
                const n = queue[t.k] ?? 0;
                return (
                  <li key={t.k} className={t.hot ? 'hot' : undefined}>
                    <b className="n">{NF0.format(n)}</b>
                    <span className="tx"><b>{tr(n === 1 ? t.one : t.many)}</b><small>{tr(t.s)}</small></span>
                    <a className="btn sm" href={href(t.r, t.p)} aria-label={`${tr(t.cta)}: ${n} ${tr(n === 1 ? t.one : t.many)}`}>{tr(t.cta)}</a>
                  </li>
                );
              })}
            </ul>
          )}
        </section>
        {numbers.length ? (
          <section className="card" aria-labelledby="hNum">
            <div className="card-h"><h2 className="sec" id="hNum">{tr('numbersTitle')}</h2></div>
            <ul className="nums">
              {numbers.map((n) => <li key={n.k}><a href={href(n.r, n.p)}><span>{tr(n.l)}</span><b>{NF0.format(queue?.[n.k] ?? 0)}</b></a></li>)}
            </ul>
          </section>
        ) : null}
      </div>
    </>
  );
}
