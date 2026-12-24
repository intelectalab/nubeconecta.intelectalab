import { useEffect } from 'react';
import { useSession } from '../auth/session';
import { useApp } from './context';
import { filterParam, parseFilterParam } from './filterParam';

/** Parámetro que abre directamente el formulario de alta de una lista: `#clientes/f~nuevo=1`. */
export const NEW = filterParam({ nuevo: 1 });

/** Abre el alta si la persona llegó desde un acceso directo (inicio o buscador). */
export function useCreateIntent(perm: string, open: () => void) {
  const { param, navSeq } = useApp();
  const { user } = useSession();
  useEffect(() => {
    if (parseFilterParam(param)?.nuevo === '1' && user.permissions.includes(perm)) open();
    // Solo al llegar: volver a renderizar no reabre el formulario.
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [navSeq]);
}
