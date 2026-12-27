import i18n from '../../../i18n';
import type { HostingAccountStatus, HostingNodeStatus, ResourceStatus, ResourceType } from '@hub/api';
import type { ChipKind } from '../../../components/ui';
import { hub } from '../../../auth/client';

export const inventoryApi = hub.inventory;

const NS = 'infra-shared';
i18n.addResourceBundle('es', NS, {
  type_hosting_node: 'Nodo de hosting',
  type_hosting_account: 'Cuenta de hosting',
  type_server: 'Servidor',
  type_cloud_resource: 'Recurso cloud',
  type_domain: 'Dominio',
  type_mail_service: 'Correo',
  type_ssl_certificate: 'Certificado SSL',
  type_cdn_zone: 'Zona CDN',
  type_bulk_email_account: 'Email masivo',
  type_dns_zone: 'Zona DNS',
  type_saas_instance: 'Instancia SaaS',
  type_database: 'Base de datos',
  type_storage: 'Almacenamiento',
  type_license: 'Licencia',
  type_other: 'Otro',
  resource_active: 'Activo',
  resource_suspended: 'Suspendido',
  resource_stopped: 'Detenido',
  resource_terminated: 'Terminado',
  resource_not_found: 'No encontrado',
  node_active: 'Activo',
  node_migrating_out: 'En migración',
  node_retired: 'Retirado',
  account_active: 'Activa',
  account_suspended: 'Suspendida',
  account_terminated: 'Terminada',
  account_not_found: 'No encontrada',
});
i18n.addResourceBundle('en', NS, {
  type_hosting_node: 'Hosting node',
  type_hosting_account: 'Hosting account',
  type_server: 'Server',
  type_cloud_resource: 'Cloud resource',
  type_domain: 'Domain',
  type_mail_service: 'Email',
  type_ssl_certificate: 'SSL certificate',
  type_cdn_zone: 'CDN zone',
  type_bulk_email_account: 'Bulk email',
  type_dns_zone: 'DNS zone',
  type_saas_instance: 'SaaS instance',
  type_database: 'Database',
  type_storage: 'Storage',
  type_license: 'License',
  type_other: 'Other',
  resource_active: 'Active',
  resource_suspended: 'Suspended',
  resource_stopped: 'Stopped',
  resource_terminated: 'Terminated',
  resource_not_found: 'Not found',
  node_active: 'Active',
  node_migrating_out: 'Migrating out',
  node_retired: 'Retired',
  account_active: 'Active',
  account_suspended: 'Suspended',
  account_terminated: 'Terminated',
  account_not_found: 'Not found',
});

export const resourceTypeLabel = (): Record<ResourceType, string> => ({
  hosting_node: i18n.t(`${NS}:type_hosting_node`),
  hosting_account: i18n.t(`${NS}:type_hosting_account`),
  server: i18n.t(`${NS}:type_server`),
  cloud_resource: i18n.t(`${NS}:type_cloud_resource`),
  domain: i18n.t(`${NS}:type_domain`),
  mail_service: i18n.t(`${NS}:type_mail_service`),
  ssl_certificate: i18n.t(`${NS}:type_ssl_certificate`),
  cdn_zone: i18n.t(`${NS}:type_cdn_zone`),
  bulk_email_account: i18n.t(`${NS}:type_bulk_email_account`),
  dns_zone: i18n.t(`${NS}:type_dns_zone`),
  saas_instance: i18n.t(`${NS}:type_saas_instance`),
  database: i18n.t(`${NS}:type_database`),
  storage: i18n.t(`${NS}:type_storage`),
  license: i18n.t(`${NS}:type_license`),
  other: i18n.t(`${NS}:type_other`),
});
export const resourceStatusLabel = (): Record<ResourceStatus, string> => ({
  active: i18n.t(`${NS}:resource_active`),
  suspended: i18n.t(`${NS}:resource_suspended`),
  stopped: i18n.t(`${NS}:resource_stopped`),
  terminated: i18n.t(`${NS}:resource_terminated`),
  not_found: i18n.t(`${NS}:resource_not_found`),
});
export const RESOURCE_STATUS_CHIP: Record<ResourceStatus, ChipKind> = {
  active: 'ok', suspended: 'warn', stopped: '', terminated: 'danger', not_found: 'danger',
};
export const nodeStatusLabel = (): Record<HostingNodeStatus, string> => ({
  active: i18n.t(`${NS}:node_active`),
  migrating_out: i18n.t(`${NS}:node_migrating_out`),
  retired: i18n.t(`${NS}:node_retired`),
});
export const NODE_STATUS_CHIP: Record<HostingNodeStatus, ChipKind> = { active: 'ok', migrating_out: 'warn', retired: '' };
export const accountStatusLabel = (): Record<HostingAccountStatus, string> => ({
  active: i18n.t(`${NS}:account_active`),
  suspended: i18n.t(`${NS}:account_suspended`),
  terminated: i18n.t(`${NS}:account_terminated`),
  not_found: i18n.t(`${NS}:account_not_found`),
});
export const ACCOUNT_STATUS_CHIP: Record<HostingAccountStatus, ChipKind> = { active: 'ok', suspended: 'warn', terminated: 'danger', not_found: 'danger' };

/** Estados editables por API (el backend no acepta not_found). */
export const RESOURCE_STATUS_EDIT: ResourceStatus[] = ['active', 'suspended', 'stopped', 'terminated'];
export const ACCOUNT_STATUS_EDIT: HostingAccountStatus[] = ['active', 'suspended', 'terminated'];
