/** Piezas que comparten las pantallas reales del portal: formato, carga de datos y errores. */
import { useCallback, useEffect, useState } from 'react';
import { CYCLE_LABELS, isProblem, type PlanCycle } from '@hub/api';
import { Alert } from '../components/ui';

const MONEY: Record<string, Intl.NumberFormat> = {
  PEN: new Intl.NumberFormat('es-PE', { style: 'currency', currency: 'PEN' }),
  USD: new Intl.NumberFormat('es-PE', { style: 'currency', currency: 'USD' }),
};
export const money = (minor: number, cur: string) => (MONEY[cur] ?? MONEY.PEN).format(minor / 100);
export const cycleLabel = (cycle: string | null | undefined) => (cycle ? (CYCLE_LABELS[cycle as PlanCycle] ?? cycle) : '—');
/** Fechas YYYY-MM-DD sin desplazamiento de zona. */
export const fDate = (iso: string | null | undefined) => {
  if (!iso) return '—';
  const [y, m, d] = iso.slice(0, 10).split('-');
  return `${d}/${m}/${y}`;
};
export function errorText(e: unknown): string {
  if (isProblem(e)) return e.status === 403 ? 'No tiene permiso para esta acción.' : e.userMessage;
  return 'Ocurrió un error inesperado. Intente de nuevo.';
}

export function useLoad<T>(fn: () => Promise<T>, deps: unknown[]) {
  const [data, setData] = useState<T | null>(null);
  const [error, setError] = useState<unknown>(null);
  const [loading, setLoading] = useState(true);
  const [tick, setTick] = useState(0);
  useEffect(() => {
    let alive = true;
    setLoading(true);
    setError(null);
    fn()
      .then((d) => alive && setData(d))
      .catch((e) => alive && setError(e))
      .finally(() => alive && setLoading(false));
    return () => {
      alive = false;
    };
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [...deps, tick]);
  return { data, error, loading, reload: useCallback(() => setTick((t) => t + 1), []) };
}

export function Failed({ error, onRetry }: { error: unknown; onRetry: () => void }) {
  return (
    <Alert
      tone="warn"
      role="alert"
      title="No se pudo cargar"
      text={errorText(error)}
      action={
        <button type="button" className="btn sm" onClick={onRetry}>
          Reintentar
        </button>
      }
    />
  );
}
