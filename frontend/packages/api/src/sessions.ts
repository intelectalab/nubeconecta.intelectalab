import type { HttpClient } from './http';

/** Sesión propia del cliente en el portal (nunca incluye datos secretos). */
export interface PortalSession {
  id: string;
  device: string;
  ip: string | null;
  last_activity_at: string | null;
  created_at: string | null;
  is_current: boolean;
}

export function createSessionsApi(http: HttpClient) {
  return {
    portalListSessions: () => http.get<{ data: PortalSession[] }>('/api/v1/portal/sessions').then((r) => r.data),
    /** Cierra la sesión de otro dispositivo (la actual no se puede cerrar desde aquí). */
    portalRevokeSession: (id: string) => http.delete<void>(`/api/v1/portal/sessions/${encodeURIComponent(id)}`),
  };
}
