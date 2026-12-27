import type { HttpClient } from './http';
import { apiLabels } from './labels';

/**
 * M-MAP (mapa de servicios del cliente): /api/v1/admin/customers/{id}/service-map.
 * Vista de PANEL: incluye componentes no visibles al cliente y notas internas.
 * Devuelve los proyectos del cliente con sus componentes (nodos), las métricas
 * de cada uno y las dependencias entre componentes (aristas).
 */
export type ServiceMapComponentKind =
  | 'server' | 'hosting' | 'domain' | 'dns' | 'cdn' | 'email' | 'bulk_email'
  | 'ssl_certificate' | 'database' | 'storage' | 'wordpress_site'
  | 'custom_system' | 'moodle_platform' | 'license' | 'other';

export type ServiceMapEnvironment = 'production' | 'staging' | 'testing' | 'development';
export type ServiceMapSyncMode = 'api' | 'manual';
export type ServiceMapDependencyKind =
  | 'hosted_on' | 'depends_on' | 'resolves_via' | 'delivers_via' | 'sends_via' | 'secured_by' | 'other';
export type ServiceMapProjectStatus = 'active' | 'inactive' | 'archived';

export interface ServiceMapMetric {
  metric: string;
  value: string;
  unit: string | null;
  is_public: boolean;
  source: string | null;
  measured_at: string | null;
}

export interface ServiceMapComponent {
  id: string;
  kind: ServiceMapComponentKind;
  public_label: string;
  internal_name: string | null;
  environment: ServiceMapEnvironment | null;
  visible_to_customer: boolean;
  sync_mode: ServiceMapSyncMode;
  last_reviewed_at: string | null;
  service_id: string | null;
  resource_id: string | null;
  provider_account_id: string | null;
  usage_info: string | null;
  notes_internal: string | null;
  sort_order: number;
  version: number;
  metrics: ServiceMapMetric[];
}

export interface ServiceMapDependency {
  id: string;
  from_component_id: string;
  to_component_id: string;
  kind: ServiceMapDependencyKind;
}

export interface ServiceMapProject {
  id: string;
  customer_id: string;
  name: string;
  description: string | null;
  status: ServiceMapProjectStatus;
  technical_owner_id: string | null;
  version: number;
  components: ServiceMapComponent[];
  dependencies: ServiceMapDependency[];
}

export const SERVICE_MAP_KIND_LABELS = apiLabels<ServiceMapComponentKind>('serviceMapKind', ['server', 'hosting', 'domain', 'dns', 'cdn', 'email', 'bulk_email', 'ssl_certificate', 'database', 'storage', 'wordpress_site', 'custom_system', 'moodle_platform', 'license', 'other']);

export const SERVICE_MAP_DEPENDENCY_LABELS = apiLabels<ServiceMapDependencyKind>('serviceMapDependency', ['hosted_on', 'depends_on', 'resolves_via', 'delivers_via', 'sends_via', 'secured_by', 'other']);

export const SERVICE_MAP_ENV_LABELS = apiLabels<ServiceMapEnvironment>('serviceMapEnv', ['production', 'staging', 'testing', 'development']);

export function createServiceMapApi(http: HttpClient) {
  return {
    /** Mapa de servicios de un cliente (panel). 404 si el cliente no existe en la organización. */
    forCustomer: (customerId: string) =>
      http
        .get<{ data: ServiceMapProject[]; meta: { count: number } }>(
          `/api/v1/admin/customers/${encodeURIComponent(customerId)}/service-map`,
        )
        .then((r) => r.data),
  };
}
