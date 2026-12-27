/**
 * Mapa de servicios del cliente (M-MAP) en vivo: consume
 * GET /admin/customers/{id}/service-map y dibuja el mapa topológico real
 * (proyectos → componentes → dependencias) reutilizando MapSvg.
 *
 * El layout (col/row) se calcula por capas desde el grafo de dependencias:
 * col = profundidad máxima desde una raíz (camino más largo), row = orden
 * estable dentro de la columna. Si el cliente aún no tiene proyectos cargados
 * (o falta el permiso service_map.client_project.view → 403), cae al `fallback`
 * (la lista de servicios por estado), sin regresionar la UX.
 */
import { useState, type ReactNode } from 'react';
import { useTranslation } from 'react-i18next';
import i18n from '../../../i18n';
import {
  SERVICE_MAP_DEPENDENCY_LABELS,
  SERVICE_MAP_ENV_LABELS,
  SERVICE_MAP_KIND_LABELS,
  type ServiceMapComponent,
  type ServiceMapComponentKind,
  type ServiceMapProject,
} from '@hub/api';
import { Chip, EmptyState, Note } from '../../../components/ui';
import { hub } from '../../../auth/client';
import { fDate, useLoad } from '../clientes/shared';
import { MapSvg, type MapNode, type MapProject } from './clientMap';

// Textos propios de la vista, co-ubicados en su espacio de nombres.
const NS = 'op-service-map';
i18n.addResourceBundle('es', NS, {
  stActive: 'Activo',
  stInactive: 'Inactivo',
  stArchived: 'Archivado',
  type: 'Tipo',
  environment: 'Entorno',
  sync: 'Sincronización',
  syncApi: 'Automática (API)',
  syncManual: 'Manual',
  visible: 'Visible al cliente',
  yes: 'Sí',
  no: 'No',
  lastReview: 'Última revisión',
  usage: 'Uso',
  internalNote: 'Nota interna',
  loading: 'Cargando mapa de servicios…',
  note: 'Mapa topológico de los componentes de cada proyecto del cliente. Haga clic en un componente para ver su detalle.',
  emptyTitle: 'Proyecto sin componentes',
  emptyText: 'Aún no se registraron componentes en este proyecto.',
});
i18n.addResourceBundle('en', NS, {
  stActive: 'Active',
  stInactive: 'Inactive',
  stArchived: 'Archived',
  type: 'Type',
  environment: 'Environment',
  sync: 'Sync',
  syncApi: 'Automatic (API)',
  syncManual: 'Manual',
  visible: 'Visible to customer',
  yes: 'Yes',
  no: 'No',
  lastReview: 'Last review',
  usage: 'Usage',
  internalNote: 'Internal note',
  loading: 'Loading service map…',
  note: 'Topology map of the components in each of the customer\'s projects. Click a component to see its details.',
  emptyTitle: 'Project without components',
  emptyText: 'No components have been registered in this project yet.',
});
const tr = (key: string): string => String(i18n.t(`${NS}:${key}`));

const KIND_ICON: Record<ServiceMapComponentKind, string> = {
  server: 'server',
  hosting: 'server',
  domain: 'globe',
  dns: 'net',
  cdn: 'layers',
  email: 'mail',
  bulk_email: 'send',
  ssl_certificate: 'lock',
  database: 'box',
  storage: 'cloud',
  wordpress_site: 'code',
  custom_system: 'code',
  moodle_platform: 'book',
  license: 'key',
  other: 'dot',
};

const PROJECT_STATUS_KEYS: Record<ServiceMapProject['status'], string> = {
  active: 'stActive',
  inactive: 'stInactive',
  archived: 'stArchived',
};

/** Pares etiqueta/valor para el panel de detalle del componente seleccionado. */
function componentInfo(c: ServiceMapComponent): [string, string][] {
  const info: [string, string][] = [[tr('type'), SERVICE_MAP_KIND_LABELS[c.kind]]];
  if (c.environment) info.push([tr('environment'), SERVICE_MAP_ENV_LABELS[c.environment]]);
  info.push([tr('sync'), c.sync_mode === 'api' ? tr('syncApi') : tr('syncManual')]);
  info.push([tr('visible'), c.visible_to_customer ? tr('yes') : tr('no')]);
  if (c.last_reviewed_at) info.push([tr('lastReview'), fDate(c.last_reviewed_at)]);
  if (c.usage_info) info.push([tr('usage'), c.usage_info]);
  for (const m of c.metrics) info.push([m.metric, `${m.value}${m.unit ? ' ' + m.unit : ''}`]);
  if (c.notes_internal) info.push([tr('internalNote'), c.notes_internal]);
  return info;
}

function toNode(c: ServiceMapComponent, col: number, row: number): MapNode {
  const sub = c.internal_name && c.internal_name !== c.public_label
    ? c.internal_name
    : c.environment ? SERVICE_MAP_ENV_LABELS[c.environment] : '';
  return {
    k: c.id,
    col,
    row,
    ic: KIND_ICON[c.kind] ?? 'dot',
    t: c.public_label || c.internal_name || SERVICE_MAP_KIND_LABELS[c.kind],
    cli: SERVICE_MAP_KIND_LABELS[c.kind],
    sub,
    prov: '',
    st: 'ok',
    info: componentInfo(c),
    cost: '',
    price: '',
  };
}

/** Convierte un proyecto del API en un MapProject con layout por capas. */
export function layoutProject(project: ServiceMapProject): MapProject {
  const comps = project.components;
  const ids = new Set(comps.map((c) => c.id));
  const deps = project.dependencies.filter((d) => ids.has(d.from_component_id) && ids.has(d.to_component_id));

  // col = camino más largo desde una raíz. Relajación acotada por nº de nodos (seguro ante ciclos).
  const col = new Map<string, number>(comps.map((c) => [c.id, 0]));
  for (let iter = 0; iter < comps.length; iter++) {
    let changed = false;
    for (const d of deps) {
      const want = (col.get(d.from_component_id) ?? 0) + 1;
      if (want > (col.get(d.to_component_id) ?? 0)) {
        col.set(d.to_component_id, want);
        changed = true;
      }
    }
    if (!changed) break;
  }

  const sorted = [...comps].sort((a, b) => a.sort_order - b.sort_order || a.public_label.localeCompare(b.public_label));
  const rowByCol = new Map<number, number>();
  const nodes = sorted.map((c) => {
    const cc = col.get(c.id) ?? 0;
    const row = rowByCol.get(cc) ?? 0;
    rowByCol.set(cc, row + 1);
    return toNode(c, cc, row);
  });

  const edges: [string, string, string][] = deps.map((d) => [
    d.from_component_id,
    d.to_component_id,
    SERVICE_MAP_DEPENDENCY_LABELS[d.kind] ?? '',
  ]);

  return { n: project.name, d: project.description ?? '', nodes, edges };
}

export function CustomerServiceMapLive({ customerId, fallback }: { customerId: string; fallback: ReactNode }) {
  const { t } = useTranslation(NS);
  const res = useLoad(() => hub.serviceMap.forCustomer(customerId), [customerId]);
  const [sel, setSel] = useState<string | null>(null);

  if (res.loading) return <section className="card"><div className="card-b">{t('loading')}</div></section>;
  // 403 (sin permiso) o 404 o cualquier error → la lista por estado sigue siendo útil.
  if (res.error) return <>{fallback}</>;

  const projects = res.data ?? [];
  if (!projects.length) return <>{fallback}</>;

  const maps = projects.map(layoutProject);
  const selNode = maps.flatMap((m) => m.nodes).find((n) => n.k === sel) ?? null;

  return (
    <div style={{ display: 'grid', gap: 16 }}>
      <Note icon="info">{t('note')}</Note>
      {maps.map((m, i) => (
        <section className="card" key={projects[i].id}>
          <div className="card-h" style={{ display: 'flex', justifyContent: 'space-between', alignItems: 'center', gap: 8 }}>
            <h2 className="sec">{m.n}</h2>
            {projects[i].status !== 'active' ? <Chip>{t(PROJECT_STATUS_KEYS[projects[i].status])}</Chip> : null}
          </div>
          <div className="card-b" style={{ overflowX: 'auto' }}>
            {m.d ? <p className="sub" style={{ marginTop: 0 }}>{m.d}</p> : null}
            {m.nodes.length
              ? <MapSvg p={m} sel={sel} clientView={false} onSel={(k) => setSel((s) => (s === k ? null : k))} />
              : <EmptyState title={t('emptyTitle')} text={t('emptyText')} />}
          </div>
        </section>
      ))}
      {selNode ? (
        <section className="card">
          <div className="card-h" style={{ display: 'flex', justifyContent: 'space-between', alignItems: 'center', gap: 8 }}>
            <h2 className="sec">{selNode.t}</h2>
            <Chip kind="info">{selNode.cli}</Chip>
          </div>
          <div className="card-b">
            <dl style={{ display: 'grid', gridTemplateColumns: 'max-content 1fr', gap: '6px 16px', margin: 0 }}>
              {selNode.info.map(([k, v]) => (
                <div key={k} style={{ display: 'contents' }}>
                  <dt className="sub" style={{ margin: 0 }}>{k}</dt>
                  <dd style={{ margin: 0 }}>{v}</dd>
                </div>
              ))}
            </dl>
          </div>
        </section>
      ) : null}
    </div>
  );
}
