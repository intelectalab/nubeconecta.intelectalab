/**
 * P-CUS-03 · Ficha 360° del cliente contra la API real
 * (GET /api/v1/admin/customers/{id}/overview).
 *
 * Pestañas con datos reales: resumen (datos, documento, dirección), contactos
 * (P-CUS-04), notas, servicios (M-SRV), facturas (M-BIL) e historial. Las pestañas de módulos que aún no existen las
 * pinta la vista con datos de ejemplo (`mockTab`).
 */
import { useEffect, useRef, useState, type FormEvent, type ReactNode } from 'react';
import { useTranslation } from 'react-i18next';
import type { TFunction } from 'i18next';
import i18n from '../../../i18n';
import { AGING_LABELS, SERVICE_STATUS_LABELS, BILLING_ALIGNMENT_EXCLUDED_LABELS, isProblem, newIdempotencyKey, CONTACT_ROLES, type AgingBucket, type AuditEvent, type BillingAlignment, type Contact, type ContactInput, type ContactRole, type Contract, type Customer, type CustomerNote, type PortalInvitationLink, type PortalRole, type Service, type TicketPriority, type TicketStatus } from '@hub/api';
import { useApp } from '../../../app/context';
import { Icon } from '../../../components/Icon';
import { Modal } from '../../../components/Modal';
import { Chip, Crumbs, EmptyState, Kv, Note, PageHead, PageSkeleton, Tabs } from '../../../components/ui';
import { CustomerForm } from './CustomerForm';
import ServiceList from '../servicios/ServiceList';
import DomainList from '../dominios/DomainList';
import InvoiceList from '../facturas/InvoiceList';
import { invoicesApi } from '../facturas/shared';
import { contractsApi, CONTRACT_CHIP } from '../contratos/shared';
import { servicesApi, SERVICE_CHIP } from '../servicios/shared';
import { CustomerServiceMapLive } from '../operacion/serviceMapLive';
import { supportApi } from '../soporte/api';
import { href } from '../../../app/routeMeta';
import { actorLabel, auditActionLabel, countryName, customersApi, displayName, docOf, errorText, fDate, fDateTime, fieldErrors, moneyMinor, roleLabel, statusLabel, taxLabel, typeLabel, useCan, useLoad, useLookups } from './shared';

export type MockTabId = 'mapa' | 'servicios' | 'dominios' | 'facturas' | 'tickets' | 'contratos';
type TabId = 'resumen' | 'contactos' | 'notas' | 'historial' | MockTabId;
/** Pestañas ya conectadas a su módulo (el resto de MOCK_TABS sigue con datos de ejemplo). */
const LIVE_TABS: Partial<Record<MockTabId, string>> = { servicios: 'services.service.view', facturas: 'billing.invoice.view', tickets: 'helpdesk.ticket.view', contratos: 'contracts.contract.view', mapa: 'services.service.view', dominios: 'domains.domain.view' };

const MOCK_TABS: { id: MockTabId; count: string }[] = [
  { id: 'servicios', count: 'services' },
  { id: 'mapa', count: '' },
  { id: 'dominios', count: 'domains' },
  { id: 'facturas', count: 'invoices' },
  { id: 'tickets', count: 'tickets' },
  { id: 'contratos', count: 'contracts' },
];

// Textos propios de la vista, co-ubicados en su espacio de nombres.
const NS = 'customer-ficha';
i18n.addResourceBundle('es', NS, {
  crumbCustomers: 'Clientes',
  crumbCustomer: 'Cliente',
  retry: 'Reintentar',
  loading: 'Cargando…',
  cancel: 'Cancelar',
  close: 'Cerrar',
  save: 'Guardar',
  saving: 'Guardando…',
  delete: 'Eliminar',
  yes: 'Sí',
  no: 'No',
  unassigned: 'Sin asignar',
  actionFailed: 'No se pudo completar',
  load: {
    mergedTitle: 'Cliente fusionado',
    failedTitle: 'No se pudo abrir el cliente',
    merged: 'Este cliente fue fusionado',
    notFound: 'No encontramos este cliente',
    error: 'Error al cargar la ficha',
    redirecting: 'Redirigiendo al cliente que lo absorbió…',
    back: 'Volver a clientes',
  },
  header: {
    label: 'Cabecera del cliente',
    exempt: 'Exento de suspensión',
    manager: 'Responsable: {{name}}',
    since: 'Cliente desde {{date}}',
    balance: 'Saldo pendiente',
    viewAs: 'Ver como cliente',
    edit: 'Editar cliente',
    viewOn: 'Vista de cliente activada',
    viewOnText: 'El portal se abrió en otra pestaña (solo lectura, 30 min).',
    mfaTitle: 'Reingresa tu 2FA',
    mfaText: 'Esta acción exige un segundo factor reciente: verifícalo desde tu menú de usuario y vuelve a intentarlo.',
    viewFailed: 'No se pudo abrir la vista',
    updated: 'Cliente actualizado',
    updatedText: '{{code}} · versión {{version}}',
  },
  tabs: {
    label: 'Secciones de la ficha',
    resumen: 'Resumen',
    contactos: 'Contactos',
    notas: 'Notas',
    servicios: 'Servicios',
    mapa: 'Mapa de servicios',
    dominios: 'Dominios',
    facturas: 'Facturas',
    tickets: 'Tickets',
    contratos: 'Contratos',
    historial: 'Historial',
    mockNote: 'Datos de ejemplo: el módulo de {{module}} aún no está conectado.',
  },
  tickets: {
    title: 'Tickets',
    loading: 'Cargando tickets…',
    empty: 'Sin tickets',
    emptyText: 'No hay tickets registrados para este cliente.',
    number: 'Número',
    subject: 'Asunto',
    type: 'Tipo',
    status: 'Estado',
    priority: 'Prioridad',
    date: 'Fecha',
  },
  ticketStatus: {
    new: 'Nuevo',
    open: 'Abierto',
    in_progress: 'En curso',
    waiting_customer: 'Espera cliente',
    waiting_provider: 'Espera proveedor',
    escalated: 'Escalado',
    resolved: 'Resuelto',
    closed: 'Cerrado',
    reopened: 'Reabierto',
  },
  ticketType: {
    incident: 'Incidente',
    request: 'Solicitud',
    question: 'Consulta',
    billing: 'Facturación',
    complaint: 'Reclamo',
    security: 'Seguridad',
  },
  ticketPriority: {
    critical: 'Crítica',
    high: 'Alta',
    medium: 'Media',
    low: 'Baja',
  },
  contracts: {
    title: 'Contratos',
    loading: 'Cargando contratos…',
    empty: 'Sin contratos',
    emptyText: 'No hay contratos registrados para este cliente.',
    code: 'Código / título',
    status: 'Estado',
    validity: 'Vigencia',
    version: 'Versión',
    terms: 'Términos y condiciones',
    contract: 'Contrato',
  },
  contractStatus: {
    draft: 'Borrador',
    in_review: 'En revisión',
    approved: 'Aprobado',
    sent: 'Enviado',
    signed_active: 'Vigente firmado',
    expired: 'Vencido',
    terminated: 'Terminado',
  },
  map: {
    title: 'Mapa de servicios',
    loading: 'Cargando servicios…',
    empty: 'Sin servicios',
    emptyText: 'Este cliente aún no tiene servicios registrados.',
    nextDue: 'Próximo vencimiento: {{date}}',
  },
  months: {
    '1': 'enero',
    '2': 'febrero',
    '3': 'marzo',
    '4': 'abril',
    '5': 'mayo',
    '6': 'junio',
    '7': 'julio',
    '8': 'agosto',
    '9': 'septiembre',
    '10': 'octubre',
    '11': 'noviembre',
    '12': 'diciembre',
  },
  billingMode: {
    perService: 'Por servicio',
    unifiedOn: 'Fecha única anual ({{d}} de {{month}})',
    unified: 'Fecha única anual',
    consolidated: 'Consolidada',
  },
  summary: {
    dataTitle: 'Datos del cliente',
    type: 'Tipo',
    legalName: 'Razón social',
    tradeName: 'Nombre comercial',
    email: 'Correo',
    phone: 'Teléfono',
    originBrand: 'Marca de origen',
    manager: 'Responsable',
    localeZone: 'Idioma / zona',
    spanish: 'Español',
    english: 'Inglés',
    docTitle: 'Documento y facturación',
    document: 'Documento',
    number: 'Número',
    country: 'País',
    currency: 'Moneda',
    pen: 'Soles (S/)',
    usd: 'Dólares (US$)',
    treatment: 'Tratamiento',
    export: 'Exportación',
    taxed: 'Gravado',
    withholding: 'Agente de retención',
    billing: 'Facturación',
    align: 'Alinear servicios a la fecha única',
    alignHint: 'Lleva cada servicio anual a su fecha única cobrando el tramo prorrateado.',
    addressTitle: 'Dirección y actividad',
    address: 'Dirección fiscal',
    contacts: 'Contactos',
    notes: 'Notas',
    updated: 'Última modificación',
    version: 'Versión',
    noBilling: 'Sin contacto de facturación: los avisos de cobranza no tendrían destinatario.',
  },
  alignment: {
    title: 'Alinear a la fecha única',
    sub: 'Fecha única: {{date}}',
    calculating: 'Calculando…',
    applied: 'Alineación aplicada.',
    invoiced: 'Se emitió la factura de ajuste (visible en la pestaña Facturas).',
    notInvoiced: 'No se emitió factura (sin monto a cobrar o alineación sin cargo).',
    service: 'Servicio',
    currentDue: 'Vence hoy',
    newDue: 'Nueva fecha',
    days: 'Días',
    amount: 'Importe',
    totalCharge: 'Total a cobrar',
    totalFree: 'Total (sin cargo)',
    empty: 'Nada que alinear',
    emptyText: 'Ningún servicio anual del cliente necesita moverse a la fecha única.',
    courtesy: 'El ajuste se registra como cortesía (sin cobro), según la configuración de la fecha única.',
    excluded: 'No se alinean',
    applying: 'Aplicando…',
    applyInvoice: 'Alinear y emitir factura',
    apply: 'Alinear servicios',
  },
  debt: {
    title: 'Deuda y antigüedad',
    loading: 'Cargando deuda…',
    none: 'Sin saldo pendiente.',
    currency: 'Moneda',
    total: 'Saldo total',
    overdue: 'Vencido',
    open: 'Comprobantes abiertos',
    oldest: 'Vencimiento más antiguo',
    lastPayment: 'Último pago',
  },
  contacts: {
    title: 'Contactos',
    roleFilter: 'Rol de contacto',
    allRoles: 'Todos los roles',
    add: 'Agregar contacto',
    noBilling: 'No hay contacto de facturación: los avisos de cobranza no tendrían destinatario.',
    empty: 'Sin contactos',
    emptyText: 'Agregue al menos un contacto de facturación.',
    name: 'Nombre',
    emailPhone: 'Correo / teléfono',
    roles: 'Roles',
    portal: 'Portal',
    marketing: 'Comercial',
    lastLogin: 'Último acceso',
    actions: 'Acciones',
    primary: 'Principal',
    admin: 'Administrador',
    user: 'Usuario',
    noAccess: 'Sin acceso',
    edit: 'Editar',
    viewInvite: 'Ver enlace de invitación',
    resend: 'Reenviar por correo',
    resent: 'Invitación reenviada por correo',
    revokeTitle: 'Quitar acceso al portal',
    revokeBody: '{{name}} ya no podrá entrar al portal.',
    revoke: 'Quitar acceso',
    revoked: 'Acceso al portal retirado',
    portalRole: 'Rol en el portal',
    grant: 'Dar acceso',
    granted: 'Acceso al portal concedido',
    roleUpdated: 'Rol del portal actualizado',
    toUser: 'Pasar a usuario',
    toAdmin: 'Hacer administrador',
    deleteAria: 'Eliminar {{name}}',
    deleteTitle: 'Eliminar contacto',
    deleteBody: 'Se eliminará {{name}}.',
    deleted: 'Contacto eliminado',
    added: 'Contacto agregado',
    updated: 'Contacto actualizado',
  },
  invite: {
    before: 'Envíale este enlace a',
    after: 'para que cree su contraseña y entre al portal. Es de un solo uso y vence en {{hours}} h.',
    aria: 'Enlace de invitación',
    copied: 'Enlace copiado',
    copy: 'Copiar',
    warning: 'Al generar este enlace, cualquier enlace de invitación anterior deja de funcionar.',
    title: 'Enlace de invitación al portal',
    failed: 'No se pudo generar el enlace',
  },
  form: {
    editTitle: 'Editar contacto',
    addTitle: 'Agregar contacto',
    checkFields: 'Revise los campos marcados.',
    name: 'Nombre *',
    email: 'Correo',
    phone: 'Teléfono',
    language: 'Idioma',
    customerLanguage: 'El del cliente',
    spanish: 'Español',
    english: 'Inglés',
    roles: 'Roles de contacto',
    primary: 'Contacto principal',
  },
  notes: {
    title: 'Notas internas',
    hint: 'Nunca se muestran en el portal.',
    new: 'Nueva nota',
    add: 'Agregar nota',
    empty: 'Sin notas',
    pinned: 'Fijada',
    pin: 'Fijar',
    unpin: 'Desfijar',
    delete: 'Eliminar nota',
  },
  history: {
    empty: 'Sin eventos registrados.',
    more: 'Cargar más',
  },
}, true, true);
i18n.addResourceBundle('en', NS, {
  crumbCustomers: 'Customers',
  crumbCustomer: 'Customer',
  retry: 'Retry',
  loading: 'Loading…',
  cancel: 'Cancel',
  close: 'Close',
  save: 'Save',
  saving: 'Saving…',
  delete: 'Delete',
  yes: 'Yes',
  no: 'No',
  unassigned: 'Unassigned',
  actionFailed: 'The action could not be completed',
  load: {
    mergedTitle: 'Merged customer',
    failedTitle: 'The customer could not be opened',
    merged: 'This customer was merged',
    notFound: 'We could not find this customer',
    error: 'Error loading the customer record',
    redirecting: 'Redirecting to the customer that absorbed it…',
    back: 'Back to customers',
  },
  header: {
    label: 'Customer header',
    exempt: 'Exempt from suspension',
    manager: 'Account manager: {{name}}',
    since: 'Customer since {{date}}',
    balance: 'Outstanding balance',
    viewAs: 'View as customer',
    edit: 'Edit customer',
    viewOn: 'Customer view enabled',
    viewOnText: 'The portal opened in another tab (read-only, 30 min).',
    mfaTitle: 'Re-enter your 2FA',
    mfaText: 'This action requires a recent second factor: verify it from your user menu and try again.',
    viewFailed: 'The view could not be opened',
    updated: 'Customer updated',
    updatedText: '{{code}} · version {{version}}',
  },
  tabs: {
    label: 'Customer record sections',
    resumen: 'Overview',
    contactos: 'Contacts',
    notas: 'Notes',
    servicios: 'Services',
    mapa: 'Service map',
    dominios: 'Domains',
    facturas: 'Invoices',
    tickets: 'Tickets',
    contratos: 'Contracts',
    historial: 'History',
    mockNote: 'Sample data: the {{module}} module is not connected yet.',
  },
  tickets: {
    title: 'Tickets',
    loading: 'Loading tickets…',
    empty: 'No tickets',
    emptyText: 'There are no tickets for this customer.',
    number: 'Number',
    subject: 'Subject',
    type: 'Type',
    status: 'Status',
    priority: 'Priority',
    date: 'Date',
  },
  ticketStatus: {
    new: 'New',
    open: 'Open',
    in_progress: 'In progress',
    waiting_customer: 'Waiting on customer',
    waiting_provider: 'Waiting on provider',
    escalated: 'Escalated',
    resolved: 'Resolved',
    closed: 'Closed',
    reopened: 'Reopened',
  },
  ticketType: {
    incident: 'Incident',
    request: 'Request',
    question: 'Question',
    billing: 'Billing',
    complaint: 'Complaint',
    security: 'Security',
  },
  ticketPriority: {
    critical: 'Critical',
    high: 'High',
    medium: 'Medium',
    low: 'Low',
  },
  contracts: {
    title: 'Contracts',
    loading: 'Loading contracts…',
    empty: 'No contracts',
    emptyText: 'There are no contracts for this customer.',
    code: 'Code / title',
    status: 'Status',
    validity: 'Validity',
    version: 'Version',
    terms: 'Terms and conditions',
    contract: 'Contract',
  },
  contractStatus: {
    draft: 'Draft',
    in_review: 'In review',
    approved: 'Approved',
    sent: 'Sent',
    signed_active: 'Signed and active',
    expired: 'Expired',
    terminated: 'Terminated',
  },
  map: {
    title: 'Service map',
    loading: 'Loading services…',
    empty: 'No services',
    emptyText: 'This customer has no services yet.',
    nextDue: 'Next due date: {{date}}',
  },
  months: {
    '1': 'January',
    '2': 'February',
    '3': 'March',
    '4': 'April',
    '5': 'May',
    '6': 'June',
    '7': 'July',
    '8': 'August',
    '9': 'September',
    '10': 'October',
    '11': 'November',
    '12': 'December',
  },
  billingMode: {
    perService: 'Per service',
    unifiedOn: 'Single annual date ({{d}} {{month}})',
    unified: 'Single annual date',
    consolidated: 'Consolidated',
  },
  summary: {
    dataTitle: 'Customer details',
    type: 'Type',
    legalName: 'Legal name',
    tradeName: 'Trade name',
    email: 'Email',
    phone: 'Phone',
    originBrand: 'Origin brand',
    manager: 'Account manager',
    localeZone: 'Language / time zone',
    spanish: 'Spanish',
    english: 'English',
    docTitle: 'Document and billing',
    document: 'Document',
    number: 'Number',
    country: 'Country',
    currency: 'Currency',
    pen: 'Soles (S/)',
    usd: 'US dollars (US$)',
    treatment: 'Tax treatment',
    export: 'Export',
    taxed: 'Taxed',
    withholding: 'Withholding agent',
    billing: 'Billing',
    align: 'Align services to the single date',
    alignHint: 'Moves each annual service to its single date, charging the prorated period.',
    addressTitle: 'Address and activity',
    address: 'Fiscal address',
    contacts: 'Contacts',
    notes: 'Notes',
    updated: 'Last modified',
    version: 'Version',
    noBilling: 'No billing contact: collection notices would have no recipient.',
  },
  alignment: {
    title: 'Align to the single date',
    sub: 'Single date: {{date}}',
    calculating: 'Calculating…',
    applied: 'Alignment applied.',
    invoiced: 'The adjustment invoice was issued (visible in the Invoices tab).',
    notInvoiced: 'No invoice was issued (nothing to charge or free alignment).',
    service: 'Service',
    currentDue: 'Current due date',
    newDue: 'New date',
    days: 'Days',
    amount: 'Amount',
    totalCharge: 'Total to charge',
    totalFree: 'Total (no charge)',
    empty: 'Nothing to align',
    emptyText: 'None of the customer\'s annual services needs to move to the single date.',
    courtesy: 'The adjustment is recorded as a courtesy (no charge), based on the single date settings.',
    excluded: 'Not aligned',
    applying: 'Applying…',
    applyInvoice: 'Align and issue invoice',
    apply: 'Align services',
  },
  debt: {
    title: 'Debt and aging',
    loading: 'Loading debt…',
    none: 'No outstanding balance.',
    currency: 'Currency',
    total: 'Total balance',
    overdue: 'Overdue',
    open: 'Open documents',
    oldest: 'Oldest due date',
    lastPayment: 'Last payment',
  },
  contacts: {
    title: 'Contacts',
    roleFilter: 'Contact role',
    allRoles: 'All roles',
    add: 'Add contact',
    noBilling: 'There is no billing contact: collection notices would have no recipient.',
    empty: 'No contacts',
    emptyText: 'Add at least one billing contact.',
    name: 'Name',
    emailPhone: 'Email / phone',
    roles: 'Roles',
    portal: 'Portal',
    marketing: 'Marketing',
    lastLogin: 'Last sign-in',
    actions: 'Actions',
    primary: 'Primary',
    admin: 'Administrator',
    user: 'User',
    noAccess: 'No access',
    edit: 'Edit',
    viewInvite: 'View invitation link',
    resend: 'Resend by email',
    resent: 'Invitation resent by email',
    revokeTitle: 'Remove portal access',
    revokeBody: '{{name}} will no longer be able to sign in to the portal.',
    revoke: 'Remove access',
    revoked: 'Portal access removed',
    portalRole: 'Portal role',
    grant: 'Grant access',
    granted: 'Portal access granted',
    roleUpdated: 'Portal role updated',
    toUser: 'Change to user',
    toAdmin: 'Make administrator',
    deleteAria: 'Delete {{name}}',
    deleteTitle: 'Delete contact',
    deleteBody: '{{name}} will be deleted.',
    deleted: 'Contact deleted',
    added: 'Contact added',
    updated: 'Contact updated',
  },
  invite: {
    before: 'Send this link to',
    after: 'so they can create their password and sign in to the portal. It can be used once and expires in {{hours}} h.',
    aria: 'Invitation link',
    copied: 'Link copied',
    copy: 'Copy',
    warning: 'Generating this link disables any previous invitation link.',
    title: 'Portal invitation link',
    failed: 'The link could not be generated',
  },
  form: {
    editTitle: 'Edit contact',
    addTitle: 'Add contact',
    checkFields: 'Check the highlighted fields.',
    name: 'Name *',
    email: 'Email',
    phone: 'Phone',
    language: 'Language',
    customerLanguage: 'Same as the customer',
    spanish: 'Spanish',
    english: 'English',
    roles: 'Contact roles',
    primary: 'Primary contact',
  },
  notes: {
    title: 'Internal notes',
    hint: 'Never shown in the portal.',
    new: 'New note',
    add: 'Add note',
    empty: 'No notes',
    pinned: 'Pinned',
    pin: 'Pin',
    unpin: 'Unpin',
    delete: 'Delete note',
  },
  history: {
    empty: 'No events recorded.',
    more: 'Load more',
  },
}, true, true);

export default function CustomerFicha({ id, mockTab }: { id: string; mockTab: (tab: MockTabId) => ReactNode }) {
  const { t } = useTranslation(NS);
  const { navigate } = useApp();
  const ov = useLoad(() => customersApi.overview(id), [id]);
  const e = ov.error;
  const merged = isProblem(e) && e.code === 'customer_merged' ? (e.extensions.merged_into_id as string | undefined) : undefined;
  // 404 por fusión: se redirige al cliente sobreviviente (P-CUS-03).
  useEffect(() => {
    if (merged) navigate('cliente', merged);
  }, [merged, navigate]);

  if (ov.loading && !ov.data) return <PageSkeleton />;
  if (ov.error || !ov.data) {
    return (
      <>
        <PageHead crumbs={[[t('crumbCustomers'), 'clientes'], [t('crumbCustomer')]]} title={merged ? t('load.mergedTitle') : t('load.failedTitle')} />
        <section className="card">
          <EmptyState
            title={merged ? t('load.merged') : isProblem(e) && e.status === 404 ? t('load.notFound') : t('load.error')}
            text={merged ? t('load.redirecting') : errorText(e)}
            action={
              <>
                <button type="button" className="btn" onClick={ov.reload}>
                  {t('retry')}
                </button>{' '}
                <a className="btn primary" href="#clientes">
                  {t('load.back')}
                </a>
              </>
            }
          />
        </section>
      </>
    );
  }
  return <Ficha key={id} ov={ov.data} reload={ov.reload} mockTab={mockTab} />;
}

function Ficha({ ov, reload, mockTab }: { ov: Awaited<ReturnType<typeof customersApi.overview>>; reload: () => void; mockTab: (tab: MockTabId) => ReactNode }) {
  const { t } = useTranslation(NS);
  const { toast } = useApp();
  const can = useCan();
  const { brands, staff } = useLookups();
  const [tab, setTab] = useState<TabId>('resumen');
  const [editing, setEditing] = useState(false);
  const c = ov.customer;
  const balances = Object.entries(ov.balance_minor).filter(([, v]) => v);

  /** Vista "ver como cliente": activa la vista de solo lectura y abre el portal en otra pestaña. */
  const viewAsCustomer = async () => {
    try {
      const r = await customersApi.impersonation.start(c.id);
      window.open(r.portal_url, '_blank', 'noopener');
      toast(t('header.viewOn'), t('header.viewOnText'));
    } catch (e) {
      if (isProblem(e) && e.code === 'mfa_required') {
        toast(t('header.mfaTitle'), t('header.mfaText'), 'err');
      } else {
        toast(t('header.viewFailed'), errorText(e), 'err');
      }
    }
  };

  const tabs: { id: TabId; label: string; count?: number }[] = [
    { id: 'resumen', label: t('tabs.resumen') },
    ...(can('customers.contact.view') ? [{ id: 'contactos' as TabId, label: t('tabs.contactos'), count: ov.counts.contacts }] : []),
    ...(can('customers.customer_note.view') ? [{ id: 'notas' as TabId, label: t('tabs.notas'), count: ov.counts.customer_notes }] : []),
    ...MOCK_TABS.filter((m) => !LIVE_TABS[m.id] || can(LIVE_TABS[m.id] as string)).map((m) => ({ id: m.id as TabId, label: t(`tabs.${m.id}`), count: m.count ? ov.counts[m.count] : undefined })),
    { id: 'historial', label: t('tabs.historial') },
  ];

  let body: ReactNode;
  if (tab === 'resumen') body = <Resumen c={c} ov={ov} brand={brands.find((b) => b.id === c.origin_brand_id)?.name} manager={staff.find((u) => u.id === c.account_manager_id)?.name} />;
  else if (tab === 'contactos') body = <Contactos customer={c} billingMissing={ov.billing_contact_missing} onChange={reload} />;
  else if (tab === 'notas') body = <Notas customerId={c.id} />;
  else if (tab === 'historial') body = <Historial customerId={c.id} />;
  else if (tab === 'servicios') body = <ServiceList customerId={c.id} />;
  else if (tab === 'facturas') body = <InvoiceList customerId={c.id} />;
  else if (tab === 'tickets') body = <CustomerTickets customerId={c.id} />;
  else if (tab === 'contratos') body = <CustomerContracts customerId={c.id} />;
  else if (tab === 'mapa') body = <CustomerServiceMapLive customerId={c.id} fallback={<CustomerServiceMap customerId={c.id} />} />;
  else if (tab === 'dominios') body = <CustomerDomains customerId={c.id} />;
  else
    body = (
      <>
        <Note icon="info" style={{ marginBottom: 12 }}>
          {t('tabs.mockNote', { module: t(`tabs.${tab as MockTabId}`).toLowerCase() })}
        </Note>
        {mockTab(tab)}
      </>
    );

  return (
    <>
      <Crumbs items={[[t('crumbCustomers'), 'clientes'], [displayName(c)]]} />
      <section className="card c360" aria-label={t('header.label')} style={{ marginBottom: 14 }}>
        <div>
          <div style={{ display: 'flex', gap: 8, flexWrap: 'wrap', alignItems: 'center', marginBottom: 6 }}>
            <Chip kind={c.status === 'active' ? 'ok' : ''}>{statusLabel(c.status)}</Chip>
            {ov.suspension_exempt ? <Chip kind="info">{t('header.exempt')}</Chip> : null}
            <span className="mono" style={{ color: 'var(--muted)', fontSize: 12 }}>
              {c.code}
            </span>
          </div>
          <h1 tabIndex={-1} id="ph1">
            {displayName(c)}
          </h1>
          <div className="meta">
            <span>
              <Icon name="file" size="sm" />
              {docOf(c)}
            </span>
            <span>
              <Icon name="globe" size="sm" />
              {countryName(c.country)}
            </span>
            <span>
              <Icon name="user" size="sm" />
              {t('header.manager', { name: staff.find((u) => u.id === c.account_manager_id)?.name ?? (c.account_manager_id ? '—' : t('unassigned')) })}
            </span>
            <span>
              <Icon name="cal" size="sm" />
              {t('header.since', { date: fDate(c.created_at) })}
            </span>
          </div>
        </div>
        <div style={{ display: 'grid', gap: 12, justifyItems: 'end' }}>
          <div className="money">
            <div>
              <small>{t('header.balance')}</small>
              <b>{balances.length ? balances.map(([cur, v]) => moneyMinor(v ?? 0, cur)).join(' · ') : '—'}</b>
            </div>
          </div>
          <div style={{ display: 'flex', gap: 8 }}>
            {can('customers.customer.impersonate') ? (
              <button type="button" className="btn" onClick={() => void viewAsCustomer()}>
                <Icon name="external" size="sm" />
                {t('header.viewAs')}
              </button>
            ) : null}
            {can('customers.customer.update') ? (
              <button type="button" className="btn primary" onClick={() => setEditing(true)}>
                <Icon name="edit" size="sm" />
                {t('header.edit')}
              </button>
            ) : null}
          </div>
        </div>
      </section>
      <Tabs tabs={tabs} value={tab} onChange={setTab} label={t('tabs.label')} style={{ marginBottom: 14 }} />
      <div role="tabpanel">{body}</div>
      {editing ? (
        <CustomerForm
          open
          customer={c}
          onClose={() => setEditing(false)}
          onReload={() => {
            setEditing(false);
            reload();
          }}
          onSaved={(saved) => {
            setEditing(false);
            toast(t('header.updated'), t('header.updatedText', { code: saved.code, version: saved.version }));
            reload();
          }}
        />
      ) : null}
    </>
  );
}

/* ---------- Tickets del cliente (HLP) ---------- */
const ticketStatusKind = (status: TicketStatus) => status === 'resolved' || status === 'closed' ? 'ok' : status === 'escalated' ? 'danger' : status === 'waiting_customer' || status === 'waiting_provider' ? 'warn' : 'info';
const ticketPriorityKind = (priority: TicketPriority) => priority === 'critical' ? 'danger' : priority === 'high' ? 'warn' : priority === 'medium' ? 'info' : 'neutral';

function CustomerTickets({ customerId }: { customerId: string }) {
  const { t } = useTranslation(NS);
  const res = useLoad(() => supportApi.tickets.list({ filter: { customer_id: customerId }, size: 50 }), [customerId]);
  const rows = res.data?.data ?? [];
  return (
    <section className="card">
      <div className="card-h"><h2 className="sec">{t('tickets.title')}</h2></div>
      {res.error ? <div className="card-b"><Note kind="warn" icon="tri" role="alert">{errorText(res.error)}{' '}<button type="button" className="btn sm" onClick={res.reload}>{t('retry')}</button></Note></div> : res.loading ? <div className="card-b">{t('tickets.loading')}</div> : !rows.length ? <EmptyState title={t('tickets.empty')} text={t('tickets.emptyText')} /> : (
        <div className="tw"><table className="t"><thead><tr><th>{t('tickets.number')}</th><th>{t('tickets.subject')}</th><th>{t('tickets.type')}</th><th>{t('tickets.status')}</th><th>{t('tickets.priority')}</th><th>{t('tickets.date')}</th></tr></thead><tbody>
          {rows.map((ticket) => <tr key={ticket.id}><td className="nw"><a className="rowlink mono" href={href('tickets', ticket.id)}>{ticket.number}</a></td><td>{ticket.subject}</td><td>{t(`ticketType.${ticket.type}`)}</td><td><Chip kind={ticketStatusKind(ticket.status)}>{t(`ticketStatus.${ticket.status}`)}</Chip></td><td><Chip kind={ticketPriorityKind(ticket.priority)}>{t(`ticketPriority.${ticket.priority}`)}</Chip></td><td className="nw">{fDateTime(ticket.created_at)}</td></tr>)}
        </tbody></table></div>
      )}
    </section>
  );
}

/* ---------- Dominios del cliente (DOM) ---------- */
function CustomerDomains({ customerId }: { customerId: string }) {
  return <DomainList customerId={customerId} />;
}

/* ---------- Contratos del cliente (CON) ---------- */
function CustomerContracts({ customerId }: { customerId: string }) {
  const { t } = useTranslation(NS);
  const res = useLoad(() => contractsApi.list({ filter: { customer_id: customerId }, size: 50 }), [customerId]);
  const rows: Contract[] = res.data?.data ?? [];
  return (
    <section className="card">
      <div className="card-h"><h2 className="sec">{t('contracts.title')}</h2></div>
      {res.error ? <div className="card-b"><Note kind="warn" icon="tri" role="alert">{errorText(res.error)}{' '}<button type="button" className="btn sm" onClick={res.reload}>{t('retry')}</button></Note></div> : res.loading ? <div className="card-b">{t('contracts.loading')}</div> : !rows.length ? <EmptyState title={t('contracts.empty')} text={t('contracts.emptyText')} /> : (
        <div className="tw"><table className="t"><thead><tr><th>{t('contracts.code')}</th><th>{t('contracts.status')}</th><th>{t('contracts.validity')}</th><th>{t('contracts.version')}</th></tr></thead><tbody>
          {rows.map((contract) => <tr key={contract.id}><td><a className="rowlink mono" href={href('contratos', contract.id)}>{contract.number}</a><div className="sub">{contract.kind === 'terms' ? t('contracts.terms') : t('contracts.contract')}</div></td><td><Chip kind={CONTRACT_CHIP[contract.status]}>{t(`contractStatus.${contract.status}`)}</Chip></td><td className="nw">{fDate(contract.starts_on)} – {fDate(contract.ends_on)}</td><td>v{contract.current_version}</td></tr>)}
        </tbody></table></div>
      )}
    </section>
  );
}

/* ---------- Mapa visual de servicios del cliente (M-SRV) ---------- */
function CustomerServiceMap({ customerId }: { customerId: string }) {
  const { t } = useTranslation(NS);
  const res = useLoad(() => servicesApi.list({ filter: { customer_id: customerId }, size: 100 }), [customerId]);
  const rows: Service[] = res.data?.data ?? [];
  const groups = rows.reduce<Partial<Record<Service['status'], Service[]>>>((result, service) => {
    (result[service.status] ??= []).push(service);
    return result;
  }, {});
  const orderedStatuses: Service['status'][] = ['active', 'pending', 'suspended', 'handed_over', 'terminated', 'cancelled'];
  return (
    <section className="card">
      <div className="card-h"><h2 className="sec">{t('map.title')}</h2></div>
      {res.error ? <div className="card-b"><Note kind="warn" icon="tri" role="alert">{errorText(res.error)}{' '}<button type="button" className="btn sm" onClick={res.reload}>{t('retry')}</button></Note></div> : res.loading ? <div className="card-b">{t('map.loading')}</div> : !rows.length ? <EmptyState title={t('map.empty')} text={t('map.emptyText')} /> : (
        <div className="card-b" style={{ display: 'grid', gap: 16 }}>
          {orderedStatuses.filter((status) => groups[status]?.length).map((status) => <div key={status}>
            <h3 className="sec" style={{ margin: '0 0 8px' }}>{SERVICE_STATUS_LABELS[status]}</h3>
            <div className="grid g-3">{(groups[status] ?? []).map((service) => <article className="card" key={service.id}>
              <div className="card-b" style={{ display: 'grid', gap: 6 }}><div style={{ display: 'flex', justifyContent: 'space-between', gap: 8, alignItems: 'start' }}><b>{service.label}</b><Chip kind={SERVICE_CHIP[service.status]}>{SERVICE_STATUS_LABELS[service.status]}</Chip></div><div className="sub">{service.plan?.name ?? service.product?.name ?? service.code}</div><div className="sub">{t('map.nextDue', { date: fDate(service.commercial_due_date ?? service.subscription?.next_invoice_date) })}</div></div>
            </article>)}</div>
          </div>)}
        </div>
      )}
    </section>
  );
}

/** Etiqueta en claro del modo de facturación, con la fecha única si aplica. */
function billingModeLabel(c: Customer, t: TFunction): string {
  if (c.invoice_consolidation === 'per_service') return t('billingMode.perService');
  if (c.invoice_consolidation === 'unified_date') {
    const d = c.billing_anchor_day;
    const m = c.billing_anchor_month;
    return d && m ? t('billingMode.unifiedOn', { d, month: t(`months.${m}`, { defaultValue: String(m) }) }) : t('billingMode.unified');
  }
  return t('billingMode.consolidated');
}

/* ---------- Resumen: datos, documento y dirección ---------- */
function Resumen({ c, ov, brand, manager }: { c: Customer; ov: { counts: Record<string, number>; billing_contact_missing: boolean }; brand?: string; manager?: string }) {
  const { t } = useTranslation(NS);
  const can = useCan();
  const [align, setAlign] = useState(false);
  return (
    <div className="grid g-3">
      <section className="card">
        <div className="card-h">
          <h2 className="sec">{t('summary.dataTitle')}</h2>
        </div>
        <div className="card-b">
          <Kv
            items={[
              [t('summary.type'), typeLabel(c.type)],
              [t('summary.legalName'), c.legal_name],
              [t('summary.tradeName'), c.trade_name ?? '—'],
              [t('summary.email'), <span className="mono">{c.email ?? '—'}</span>],
              [t('summary.phone'), <span className="mono">{c.phone ?? '—'}</span>],
              [t('summary.originBrand'), brand ?? '—'],
              [t('summary.manager'), manager ?? (c.account_manager_id ? '—' : t('unassigned'))],
              [t('summary.localeZone'), `${c.locale === 'en' ? t('summary.english') : t('summary.spanish')} · ${c.timezone}`],
            ]}
          />
        </div>
      </section>
      <section className="card">
        <div className="card-h">
          <h2 className="sec">{t('summary.docTitle')}</h2>
        </div>
        <div className="card-b">
          <Kv
            items={[
              [t('summary.document'), c.tax_id_type ? taxLabel(c.tax_id_type) : '—'],
              [t('summary.number'), <span className="mono">{c.tax_id ?? '—'}</span>],
              [t('summary.country'), countryName(c.country)],
              [t('summary.currency'), c.currency === 'PEN' ? t('summary.pen') : t('summary.usd')],
              [t('summary.treatment'), c.tax_treatment === 'export' ? t('summary.export') : t('summary.taxed')],
              [t('summary.withholding'), c.is_withholding_agent ? t('yes') : t('no')],
              [t('summary.billing'), billingModeLabel(c, t)],
            ]}
          />
          {c.invoice_consolidation === 'unified_date' && c.billing_anchor_month && c.billing_anchor_day ? (
            <div style={{ marginTop: 10 }}>
              {can('billing.invoice.create') ? (
                <button type="button" className="btn sm" onClick={() => setAlign(true)}>
                  {t('summary.align')}
                </button>
              ) : null}
              <small className="hint" style={{ display: 'block', marginTop: 6 }}>
                {t('summary.alignHint')}
              </small>
            </div>
          ) : null}
        </div>
      </section>
      {align ? <AlignmentModal customer={c} onClose={() => setAlign(false)} /> : null}
      <section className="card">
        <div className="card-h">
          <h2 className="sec">{t('summary.addressTitle')}</h2>
        </div>
        <div className="card-b">
          <Kv
            items={[
              [t('summary.address'), c.address ?? '—'],
              [t('summary.contacts'), ov.counts.contacts ?? 0],
              [t('summary.notes'), ov.counts.customer_notes ?? 0],
              [t('summary.updated'), fDateTime(c.updated_at)],
              [t('summary.version'), c.version],
            ]}
          />
          {c.tags.length ? (
            <div style={{ display: 'flex', gap: 4, flexWrap: 'wrap', marginTop: 8 }}>
              {c.tags.map((tag) => (
                <Chip key={tag.id}>{tag.name}</Chip>
              ))}
            </div>
          ) : null}
          {ov.billing_contact_missing ? (
            <Note kind="warn" icon="tri" style={{ marginTop: 10 }}>
              {t('summary.noBilling')}
            </Note>
          ) : null}
        </div>
      </section>
      <CustomerDebt customerId={c.id} />
    </div>
  );
}

/* ---------- Alineación a la fecha única (RN-BIL-067) ---------- */
function AlignmentModal({ customer, onClose }: { customer: Customer; onClose: () => void }) {
  const { t } = useTranslation(NS);
  const [preview, setPreview] = useState<BillingAlignment | null>(null);
  const [result, setResult] = useState<BillingAlignment | null>(null);
  const [loading, setLoading] = useState(true);
  const [busy, setBusy] = useState(false);
  const [err, setErr] = useState<string | null>(null);
  const idem = useRef(newIdempotencyKey());

  useEffect(() => {
    let alive = true;
    setLoading(true);
    invoicesApi
      .previewAlignment(customer.id)
      .then((p) => alive && setPreview(p))
      .catch((e) => alive && setErr(errorText(e)))
      .finally(() => alive && setLoading(false));
    return () => {
      alive = false;
    };
  }, [customer.id]);

  const apply = async () => {
    setBusy(true);
    setErr(null);
    try {
      const r = await invoicesApi.applyAlignment(customer.id, undefined, idem.current);
      setResult(r);
    } catch (e) {
      if (isProblem(e) && e.status >= 400 && e.status < 500) idem.current = newIdempotencyKey();
      setErr(errorText(e));
    } finally {
      setBusy(false);
    }
  };

  const view = result ?? preview;
  const money = (m: { amount_minor: number; currency: string }) => moneyMinor(m.amount_minor, m.currency as Customer['currency']);

  return (
    <Modal open onClose={onClose} title={t('alignment.title')} sub={view ? t('alignment.sub', { date: fDate(view.anchor_date) }) : undefined} wide bare>
      <div className="modal-b">
        {loading ? (
          <div>{t('alignment.calculating')}</div>
        ) : err && !view ? (
          <Note kind="warn" icon="tri" role="alert">
            {err}
          </Note>
        ) : view ? (
          <>
            {result ? (
              <Note icon="check" role="status">
                {t('alignment.applied')}{' '}
                {result.invoice_id
                  ? t('alignment.invoiced')
                  : t('alignment.notInvoiced')}
              </Note>
            ) : null}
            {err ? (
              <Note kind="warn" icon="tri" role="alert">
                {err}
              </Note>
            ) : null}
            {view.lines.length ? (
              <div className="tw"><table className="t">
                <thead>
                  <tr>
                    <th>{t('alignment.service')}</th>
                    <th>{t('alignment.currentDue')}</th>
                    <th>{t('alignment.newDue')}</th>
                    <th className="num">{t('alignment.days')}</th>
                    <th className="num">{t('alignment.amount')}</th>
                  </tr>
                </thead>
                <tbody>
                  {view.lines.map((l) => (
                    <tr key={l.service_id}>
                      <td>{l.service_label}</td>
                      <td>{fDate(l.current_due_date)}</td>
                      <td>{fDate(l.new_due_date)}</td>
                      <td className="num">{l.days}</td>
                      <td className="num">{money(l.amount)}</td>
                    </tr>
                  ))}
                </tbody>
                <tfoot>
                  <tr>
                    <td colSpan={4}>
                      <b>{view.charged ? t('alignment.totalCharge') : t('alignment.totalFree')}</b>
                    </td>
                    <td className="num">
                      <b>{money(view.total)}</b>
                    </td>
                  </tr>
                </tfoot>
              </table></div>
            ) : (
              <EmptyState title={t('alignment.empty')} text={t('alignment.emptyText')} />
            )}
            {!view.charged && view.lines.length ? (
              <Note icon="info" style={{ marginTop: 10 }}>
                {t('alignment.courtesy')}
              </Note>
            ) : null}
            {view.excluded.length ? (
              <div style={{ marginTop: 12 }}>
                <h3 className="sec" style={{ margin: '0 0 6px' }}>{t('alignment.excluded')}</h3>
                <ul className="sub" style={{ margin: 0, paddingLeft: 18 }}>
                  {view.excluded.map((x) => (
                    <li key={x.service_id}>
                      {x.service_label} — {BILLING_ALIGNMENT_EXCLUDED_LABELS[x.reason] ?? x.reason}
                    </li>
                  ))}
                </ul>
              </div>
            ) : null}
          </>
        ) : null}
      </div>
      <div className="modal-f">
        <button type="button" className="btn" onClick={onClose}>
          {result ? t('close') : t('cancel')}
        </button>
        {!result ? (
          <button type="button" className="btn primary" disabled={busy || loading || !preview || !preview.lines.length} onClick={() => void apply()}>
            {busy ? t('alignment.applying') : preview?.charged ? t('alignment.applyInvoice') : t('alignment.apply')}
          </button>
        ) : null}
      </div>
    </Modal>
  );
}

/* ---------- Deuda real por antigüedad (M-BIL /admin/collections/aging) ---------- */
function CustomerDebt({ customerId }: { customerId: string }) {
  const { t } = useTranslation(NS);
  const can = useCan();
  const allowed = can('billing.invoice.view');
  const { data, error, loading } = useLoad(() => (allowed ? invoicesApi.aging({ customer_id: customerId }) : Promise.resolve(null)), [customerId, allowed]);
  if (!allowed) return null;
  const rows = data?.data ?? [];
  return (
    <section className="card">
      <div className="card-h">
        <h2 className="sec">{t('debt.title')}</h2>
      </div>
      <div className="card-b">
        {loading ? (
          <p className="muted">{t('debt.loading')}</p>
        ) : error ? (
          <Note kind="warn" icon="tri">{errorText(error)}</Note>
        ) : !rows.length ? (
          <p className="muted">{t('debt.none')}</p>
        ) : (
          rows.map((r) => (
            <Kv
              key={r.currency}
              items={[
                [t('debt.currency'), r.currency],
                [t('debt.total'), <strong>{moneyMinor(r.total_minor, r.currency)}</strong>],
                [t('debt.overdue'), moneyMinor(r.overdue_minor, r.currency)],
                ...(Object.keys(AGING_LABELS) as AgingBucket[]).map((b): [string, string] => [AGING_LABELS[b], moneyMinor(r.buckets[b] ?? 0, r.currency)]),
                [t('debt.open'), r.invoices],
                [t('debt.oldest'), fDate(r.oldest_due_date)],
                [t('debt.lastPayment'), fDate(r.last_payment_at)],
              ]}
            />
          ))
        )}
      </div>
    </section>
  );
}

/* ---------- Contactos (P-CUS-04) ---------- */
function Contactos({ customer, billingMissing, onChange }: { customer: Customer; billingMissing: boolean; onChange: () => void }) {
  const { t } = useTranslation(NS);
  const { toast, dialogs } = useApp();
  const can = useCan();
  const [role, setRole] = useState<ContactRole | ''>('');
  const list = useLoad(() => customersApi.contacts.list(customer.id, { role: role || undefined, size: 100 }), [customer.id, role]);
  const [form, setForm] = useState<Contact | 'new' | null>(null);
  const [grantRole, setGrantRole] = useState<Record<string, PortalRole>>({});
  const canUpdate = can('customers.contact.update');

  const run = async (fn: () => Promise<unknown>, ok: string) => {
    try {
      await fn();
      toast(ok);
      list.reload();
      onChange();
    } catch (e) {
      toast(t('actionFailed'), errorText(e), 'err');
    }
  };

  /** Modal con el enlace de invitación y botón para copiarlo (para entregarlo a mano). */
  const showInviteLink = (d: PortalInvitationLink) => {
    dialogs.open(
      <div style={{ display: 'grid', gap: 12 }}>
        <p className="sub" style={{ margin: 0 }}>
          {t('invite.before')} <b>{d.email}</b> {t('invite.after', { hours: d.expires_hours })}
        </p>
        <div style={{ display: 'flex', gap: 8 }}>
          <input className="input" readOnly value={d.link} onFocus={(e) => e.currentTarget.select()} style={{ flex: 1 }} aria-label={t('invite.aria')} />
          <button
            type="button"
            className="btn sm primary"
            onClick={() => {
              void navigator.clipboard?.writeText(d.link);
              toast(t('invite.copied'));
            }}
          >
            {t('invite.copy')}
          </button>
        </div>
        <Note kind="warn" icon="tri">
          {t('invite.warning')}
        </Note>
      </div>,
      { title: t('invite.title'), footer: <button type="button" className="btn" onClick={dialogs.close}>{t('close')}</button> },
    );
  };

  /** Genera y muestra el enlace de invitación del contacto. */
  const inviteLink = async (id: string) => {
    try {
      showInviteLink(await customersApi.contacts.portalInvitationLink(id));
    } catch (e) {
      toast(t('invite.failed'), errorText(e), 'err');
    }
  };

  const rows = list.data?.data ?? [];
  return (
    <section className="card">
      <div className="card-h">
        <h2 className="sec">{t('contacts.title')}</h2>
        <div style={{ display: 'flex', gap: 8 }}>
          <select className="select" aria-label={t('contacts.roleFilter')} value={role} onChange={(e) => setRole(e.target.value as ContactRole | '')}>
            <option value="">{t('contacts.allRoles')}</option>
            {CONTACT_ROLES.map((r) => (
              <option key={r} value={r}>
                {roleLabel(r)}
              </option>
            ))}
          </select>
          {can('customers.contact.create') ? (
            <button type="button" className="btn sm primary" onClick={() => setForm('new')}>
              <Icon name="plus" size="sm" />
              {t('contacts.add')}
            </button>
          ) : null}
        </div>
      </div>
      {billingMissing ? (
        <div className="card-b">
          <Note kind="warn" icon="tri">
            {t('contacts.noBilling')}
          </Note>
        </div>
      ) : null}
      {list.error ? (
        <div className="card-b">
          <Note kind="warn" icon="tri" role="alert">
            {errorText(list.error)}{' '}
            <button type="button" className="btn sm" onClick={list.reload}>
              {t('retry')}
            </button>
          </Note>
        </div>
      ) : list.loading ? (
        <div className="card-b">{t('loading')}</div>
      ) : !rows.length ? (
        <EmptyState title={t('contacts.empty')} text={t('contacts.emptyText')} />
      ) : (
        <div className="tw">
          <table className="t">
            <thead>
              <tr>
                <th>{t('contacts.name')}</th>
                <th>{t('contacts.emailPhone')}</th>
                <th>{t('contacts.roles')}</th>
                <th>{t('contacts.portal')}</th>
                <th>MFA</th>
                <th>{t('contacts.marketing')}</th>
                <th>{t('contacts.lastLogin')}</th>
                <th aria-label={t('contacts.actions')} />
              </tr>
            </thead>
            <tbody>
              {rows.map((k) => (
                <tr key={k.id}>
                  <td>
                    <b>{k.name}</b>
                    {k.is_primary ? <div className="sub">{t('contacts.primary')}</div> : null}
                  </td>
                  <td>
                    <span className="mono">{k.email ?? '—'}</span>
                    <div className="sub mono">{k.phone ?? k.whatsapp ?? ''}</div>
                  </td>
                  <td>{k.roles.length ? k.roles.map((r) => roleLabel(r)).join(', ') : '—'}</td>
                  <td>{k.portal_role ? <Chip kind="ok">{k.portal_role === 'customer_admin' ? t('contacts.admin') : t('contacts.user')}</Chip> : t('contacts.noAccess')}</td>
                  <td>{k.portal_role ? (k.mfa_enabled ? t('yes') : t('no')) : '—'}</td>
                  <td>{k.consent.marketing_allowed_channels.length ? k.consent.marketing_allowed_channels.join(', ') : t('no')}</td>
                  <td className="nw">{fDateTime(k.last_login_at)}</td>
                  <td>
                    <div className="acts">
                      {canUpdate ? (
                        <>
                          <button type="button" className="btn sm" onClick={() => setForm(k)}>
                            {t('contacts.edit')}
                          </button>
                          {k.portal_role ? (
                            <>
                              {!k.portal_activated ? (
                                <>
                                  <button type="button" className="btn sm primary" onClick={() => void inviteLink(k.id)}>
                                    {t('contacts.viewInvite')}
                                  </button>
                                  <button type="button" className="btn sm" onClick={() => void run(() => customersApi.contacts.resendInvitation(k.id), t('contacts.resent'))}>
                                    {t('contacts.resend')}
                                  </button>
                                </>
                              ) : null}
                              <button
                                type="button"
                                className="btn sm"
                                onClick={() => dialogs.confirm({ title: t('contacts.revokeTitle'), body: t('contacts.revokeBody', { name: k.name }), okLabel: t('contacts.revoke'), danger: true, onOk: () => void run(() => customersApi.contacts.revokePortal(k.id), t('contacts.revoked')) })}
                              >
                                {t('contacts.revoke')}
                              </button>
                            </>
                          ) : k.email ? (
                            <span style={{ display: 'inline-flex', gap: 6, alignItems: 'center' }}>
                              <select className="select" aria-label={t('contacts.portalRole')} value={grantRole[k.id] ?? 'customer_user'} onChange={(e) => setGrantRole((g) => ({ ...g, [k.id]: e.target.value as PortalRole }))}>
                                <option value="customer_user">{t('contacts.user')}</option>
                                <option value="customer_admin">{t('contacts.admin')}</option>
                              </select>
                              <button type="button" className="btn sm primary" onClick={() => void run(() => customersApi.contacts.grantPortal(k.id, grantRole[k.id] ?? 'customer_user'), t('contacts.granted'))}>
                                {t('contacts.grant')}
                              </button>
                            </span>
                          ) : null}
                          {k.portal_role ? (
                            <button
                              type="button"
                              className="btn sm"
                              onClick={() => void run(() => customersApi.contacts.grantPortal(k.id, k.portal_role === 'customer_admin' ? 'customer_user' : 'customer_admin'), t('contacts.roleUpdated'))}
                            >
                              {k.portal_role === 'customer_admin' ? t('contacts.toUser') : t('contacts.toAdmin')}
                            </button>
                          ) : null}
                        </>
                      ) : null}
                      {can('customers.contact.delete') ? (
                        <button
                          type="button"
                          className="btn sm"
                          aria-label={t('contacts.deleteAria', { name: k.name })}
                          onClick={() => dialogs.confirm({ title: t('contacts.deleteTitle'), body: t('contacts.deleteBody', { name: k.name }), okLabel: t('delete'), danger: true, onOk: () => void run(() => customersApi.contacts.remove(k.id), t('contacts.deleted')) })}
                        >
                          <Icon name="trash" size="sm" />
                        </button>
                      ) : null}
                    </div>
                  </td>
                </tr>
              ))}
            </tbody>
          </table>
        </div>
      )}
      {form ? (
        <ContactForm
          customerId={customer.id}
          contact={form === 'new' ? undefined : form}
          onClose={() => setForm(null)}
          onSaved={() => {
            setForm(null);
            toast(form === 'new' ? t('contacts.added') : t('contacts.updated'));
            list.reload();
            onChange();
          }}
        />
      ) : null}
    </section>
  );
}

function ContactForm({ customerId, contact, onClose, onSaved }: { customerId: string; contact?: Contact; onClose: () => void; onSaved: () => void }) {
  const { t } = useTranslation(NS);
  const [v, setV] = useState({ name: contact?.name ?? '', email: contact?.email ?? '', phone: contact?.phone ?? '', whatsapp: contact?.whatsapp ?? '', is_primary: contact?.is_primary ?? false, locale: contact?.locale ?? '' });
  const [roles, setRoles] = useState<ContactRole[]>(contact?.roles ?? []);
  const [errs, setErrs] = useState<Record<string, string>>({});
  const [msg, setMsg] = useState<string | null>(null);
  const [busy, setBusy] = useState(false);
  const idem = useRef(newIdempotencyKey());

  const submit = async (ev: FormEvent) => {
    ev.preventDefault();
    setBusy(true);
    setErrs({});
    setMsg(null);
    const input: ContactInput = { name: v.name.trim(), email: v.email.trim() || null, phone: v.phone.trim() || null, whatsapp: v.whatsapp.trim() || null, roles, is_primary: v.is_primary, locale: (v.locale || null) as ContactInput['locale'] };
    try {
      if (contact) await customersApi.contacts.update(contact.id, contact.version, input);
      else await customersApi.contacts.create(customerId, input, idem.current);
      onSaved();
    } catch (e) {
      setErrs(fieldErrors(e));
      if (isProblem(e) && e.status >= 400 && e.status < 500) idem.current = newIdempotencyKey();
      setMsg(isProblem(e) && e.status === 422 ? t('form.checkFields') : errorText(e));
    } finally {
      setBusy(false);
    }
  };

  const text = (k: 'name' | 'email' | 'phone' | 'whatsapp', label: string, type = 'text', full = false) => (
    <label className={`field${full ? ' full' : ''}`} htmlFor={`ct-${k}`}>
      {label}
      <input className="input" id={`ct-${k}`} type={type} value={v[k]} aria-invalid={!!errs[k]} onChange={(e) => setV((p) => ({ ...p, [k]: e.target.value }))} />
      {errs[k] ? <span className="err">{errs[k]}</span> : null}
    </label>
  );

  return (
    <Modal open onClose={onClose} title={contact ? t('form.editTitle') : t('form.addTitle')} bare>
      <form onSubmit={(e) => void submit(e)} noValidate style={{ display: 'contents' }}>
        <div className="modal-b">
          <div className="form-grid">
            {text('name', t('form.name'), 'text', true)}
            {text('email', t('form.email'), 'email')}
            {text('phone', t('form.phone'), 'tel')}
            {text('whatsapp', 'WhatsApp', 'tel')}
            <label className="field" htmlFor="ct-locale">
              {t('form.language')}
              <select className="select" id="ct-locale" value={v.locale} onChange={(e) => setV((p) => ({ ...p, locale: e.target.value }))}>
                <option value="">{t('form.customerLanguage')}</option>
                <option value="es">{t('form.spanish')}</option>
                <option value="en">{t('form.english')}</option>
              </select>
            </label>
            <fieldset className="field full" style={{ border: 0, padding: 0, margin: 0 }}>
              <legend>{t('form.roles')}</legend>
              <div style={{ display: 'flex', gap: 12, flexWrap: 'wrap' }}>
                {CONTACT_ROLES.map((r) => (
                  <label key={r} style={{ display: 'inline-flex', gap: 6, alignItems: 'center', fontWeight: 400 }}>
                    <input type="checkbox" checked={roles.includes(r)} onChange={(e) => setRoles((p) => (e.target.checked ? [...p, r] : p.filter((x) => x !== r)))} />
                    {roleLabel(r)}
                  </label>
                ))}
              </div>
              {errs.roles || errs['roles.0'] ? <span className="err">{errs.roles || errs['roles.0']}</span> : null}
            </fieldset>
            <label className="field full" style={{ display: 'flex', gap: 6, alignItems: 'center' }}>
              <input type="checkbox" checked={v.is_primary} onChange={(e) => setV((p) => ({ ...p, is_primary: e.target.checked }))} />
              {t('form.primary')}
            </label>
          </div>
          <div className="err" role="alert">
            {msg}
          </div>
        </div>
        <div className="modal-f">
          <button type="button" className="btn" onClick={onClose}>
            {t('cancel')}
          </button>
          <button className="btn primary" type="submit" disabled={busy}>
            {busy ? t('saving') : t('save')}
          </button>
        </div>
      </form>
    </Modal>
  );
}

/* ---------- Notas internas ---------- */
function Notas({ customerId }: { customerId: string }) {
  const { t } = useTranslation(NS);
  const { toast, dialogs } = useApp();
  const can = useCan();
  const list = useLoad(() => customersApi.notes.list(customerId, { size: 100 }), [customerId]);
  const [body, setBody] = useState('');
  const [err, setErr] = useState<string | null>(null);
  const [busy, setBusy] = useState(false);

  const add = async (ev: FormEvent) => {
    ev.preventDefault();
    setBusy(true);
    setErr(null);
    try {
      await customersApi.notes.create(customerId, body.trim());
      setBody('');
      list.reload();
    } catch (e) {
      setErr(fieldErrors(e).body ?? errorText(e));
    } finally {
      setBusy(false);
    }
  };
  const act = async (fn: () => Promise<unknown>) => {
    try {
      await fn();
      list.reload();
    } catch (e) {
      toast(t('actionFailed'), errorText(e), 'err');
      if (isProblem(e) && e.code === 'version_conflict') list.reload();
    }
  };

  const rows: CustomerNote[] = list.data?.data ?? [];
  return (
    <section className="card">
      <div className="card-h">
        <h2 className="sec">{t('notes.title')}</h2>
        <small className="sub">{t('notes.hint')}</small>
      </div>
      {can('customers.customer_note.create') ? (
        <form className="card-b" onSubmit={(e) => void add(e)} noValidate>
          <label className="field" htmlFor="note-body">
            {t('notes.new')}
            <textarea className="input" id="note-body" rows={3} value={body} aria-invalid={!!err} onChange={(e) => setBody(e.target.value)} />
            {err ? <span className="err">{err}</span> : null}
          </label>
          <div style={{ display: 'flex', justifyContent: 'flex-end', marginTop: 8 }}>
            <button className="btn sm primary" type="submit" disabled={busy || !body.trim()}>
              {t('notes.add')}
            </button>
          </div>
        </form>
      ) : null}
      {list.error ? (
        <div className="card-b">
          <Note kind="warn" icon="tri">
            {errorText(list.error)}
          </Note>
        </div>
      ) : !rows.length && !list.loading ? (
        <EmptyState title={t('notes.empty')} />
      ) : (
        <ul className="rows">
          {rows.map((n) => (
            <li key={n.id}>
              <Icon name={n.is_pinned ? 'tag' : 'file'} />
              <div className="grow">
                <div style={{ whiteSpace: 'pre-wrap' }}>{n.body}</div>
                <small>
                  {fDateTime(n.created_at)}
                  {n.is_pinned ? ` · ${t('notes.pinned')}` : ''}
                </small>
              </div>
              {can('customers.customer_note.update') ? (
                <button type="button" className="btn sm" onClick={() => void act(() => customersApi.notes.update(n.id, n.version, { is_pinned: !n.is_pinned }))}>
                  {n.is_pinned ? t('notes.unpin') : t('notes.pin')}
                </button>
              ) : null}
              {can('customers.customer_note.delete') ? (
                <button
                  type="button"
                  className="btn sm"
                  aria-label={t('notes.delete')}
                  onClick={() => dialogs.confirm({ title: t('notes.delete'), okLabel: t('delete'), danger: true, onOk: () => void act(() => customersApi.notes.remove(n.id)) })}
                >
                  <Icon name="trash" size="sm" />
                </button>
              ) : null}
            </li>
          ))}
        </ul>
      )}
    </section>
  );
}

/* ---------- Historial (auditoría del cliente y de los absorbidos) ---------- */
function Historial({ customerId }: { customerId: string }) {
  const [pages, setPages] = useState<string[]>(['']);
  return (
    <div className="card">
      <div className="card-b" style={{ paddingTop: 16 }}>
        <ol className="tl">
          {pages.map((cur, i) => (
            <HistoryPage key={cur || 'first'} customerId={customerId} cursor={cur || null} last={i === pages.length - 1} onMore={(next) => setPages((p) => [...p, next])} />
          ))}
        </ol>
      </div>
    </div>
  );
}

function HistoryPage({ customerId, cursor, last, onMore }: { customerId: string; cursor: string | null; last: boolean; onMore: (next: string) => void }) {
  const { t } = useTranslation(NS);
  const res = useLoad(() => customersApi.history(customerId, { cursor, size: 50 }), [customerId, cursor]);
  const rows: AuditEvent[] = res.data?.data ?? [];
  const next = res.data?.meta.next_cursor;
  return (
    <>
      {res.error ? <li>{errorText(res.error)}</li> : null}
      {!res.loading && !rows.length && !cursor ? <li>{t('history.empty')}</li> : null}
      {rows.map((e) => (
        <li key={e.id}>
          <span className="nd now" />
          <div className="w">
            <b>{auditActionLabel(e.action)}</b>
            <span>{fDateTime(e.occurred_at)}</span>
          </div>
          <small>{actorLabel(e.actor_type)}</small>
        </li>
      ))}
      {last && next ? (
        <li>
          <button type="button" className="btn sm" onClick={() => onMore(next)}>
            {t('history.more')}
          </button>
        </li>
      ) : null}
    </>
  );
}
