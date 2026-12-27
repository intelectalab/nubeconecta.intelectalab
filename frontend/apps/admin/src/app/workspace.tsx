/**
 * Escritorio de la persona: qué rol está usando, qué herramientas fijó y qué tiene pendiente.
 * Lo comparten el menú, el inicio y «Todas las herramientas».
 */
import { createContext, useCallback, useContext, useEffect, useMemo, useRef, useState, type ReactNode } from 'react';
import type { WorkQueue, Workspace } from '@hub/api';
import { DEMO_MODE, hub } from '../auth/client';
import { useSession } from '../auth/session';
import { useApp } from './context';
import { desksFor, pinsFor, toolsFor, type Desk } from './desks';
import type { RouteId } from './routeMeta';

/** Cuántas herramientas caben en «Mi trabajo» sin volver a hacer un menú largo. */
export const MAX_PINS = 6;

interface WorkspaceValue {
  desks: Desk[];
  desk: Desk;
  setDesk: (id: string) => void;
  /** Todas las que su permiso le deja abrir. */
  tools: RouteId[];
  pins: RouteId[];
  custom: boolean;
  togglePin: (r: RouteId) => void;
  resetPins: () => void;
  queue: WorkQueue | null;
  queueError: unknown;
  reloadQueue: () => void;
}

const Ctx = createContext<WorkspaceValue | null>(null);

export function useWorkspace(): WorkspaceValue {
  const v = useContext(Ctx);
  if (!v) throw new Error('useWorkspace fuera de WorkspaceProvider');
  return v;
}

export function WorkspaceProvider({ children }: { children: ReactNode }) {
  const { allowed, route, dataVersion, toast } = useApp();
  const { user, demo } = useSession();
  const [ws, setWs] = useState<Workspace | null>(null);
  const [queue, setQueue] = useState<WorkQueue | null>(null);
  const [queueError, setQueueError] = useState<unknown>(null);
  const [tick, setTick] = useState(0);
  const last = useRef({ at: 0, key: '' });

  useEffect(() => {
    // Sin escritorio guardado (o sin red) se usa el punto de partida: el menú nunca queda vacío.
    if (!DEMO_MODE) hub.dashboard.workspace().then(setWs, () => undefined);
  }, []);

  useEffect(() => {
    if (DEMO_MODE) return;
    // Al navegar rápido no se repite la consulta; en el inicio, tras un cambio o al recargar, sí.
    const key = `${dataVersion}|${tick}`;
    if (route !== 'inicio' && key === last.current.key && Date.now() - last.current.at < 20000) return;
    last.current = { at: Date.now(), key };
    hub.dashboard.workQueue().then(
      (q) => { setQueue(q); setQueueError(null); },
      setQueueError,
    );
  }, [route, dataVersion, tick]);

  const desks = useMemo(() => desksFor(user.roles.map((r) => r.code), demo), [user.roles, demo]);
  const desk = desks.find((d) => d.id === ws?.desk) ?? desks[0];
  const tools = useMemo(() => toolsFor(allowed), [allowed]);
  const pins = useMemo(() => pinsFor(desk, ws, allowed), [desk, ws, allowed]);

  const save = useCallback(
    (deskId: string, next?: string[] | null) => {
      const prev = ws;
      const base: Workspace = ws ?? { desk: null, pins: {}, defaults: {} };
      const own = { ...base.pins };
      if (next === null) delete own[deskId];
      else if (next) own[deskId] = next;
      setWs({ ...base, desk: deskId, pins: own });
      if (DEMO_MODE) return;
      hub.dashboard.saveWorkspace(next === undefined ? { desk: deskId } : { desk: deskId, pins: next }).then(setWs, () => {
        setWs(prev);
        toast('No se pudo guardar', 'Su escritorio quedó como estaba. Inténtelo otra vez.', 'err');
      });
    },
    [ws, toast],
  );

  const value = useMemo<WorkspaceValue>(
    () => ({
      desks, desk, tools, pins, queue, queueError,
      custom: !!ws?.pins?.[desk.id],
      setDesk: (id) => save(id),
      togglePin: (r) => {
        if (pins.includes(r)) return save(desk.id, pins.filter((x) => x !== r));
        if (pins.length >= MAX_PINS) return toast(`Ya tiene ${MAX_PINS} herramientas en «Mi trabajo»`, 'Quite una para fijar esta.', 'warn');
        save(desk.id, [...pins, r]);
      },
      resetPins: () => save(desk.id, null),
      reloadQueue: () => setTick((n) => n + 1),
    }),
    [desks, desk, tools, pins, queue, queueError, ws, save, toast],
  );
  return <Ctx.Provider value={value}>{children}</Ctx.Provider>;
}
