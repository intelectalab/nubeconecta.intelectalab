/**
 * Puente de internacionalización para las etiquetas del paquete @hub/api.
 *
 * Las constantes de etiquetas (ORDER_STATUS_LABELS, INVOICE_STATUS_LABELS, …) se
 * exponen como objetos que resuelven su texto en el idioma actual al momento de
 * leerlos, sin que el paquete dependa de react ni de una instancia concreta de
 * i18next. Cada app (admin, portal) registra el catálogo `api` en SU instancia y
 * conecta el traductor con setApiLabelTranslator() al iniciar.
 *
 * Mantiene la forma Record<clave, string>: `CONST[valor]` y `Object.entries(CONST)`
 * siguen funcionando, por lo que los consumidores no cambian.
 */

let translator: ((key: string) => string) | null = null;

/** La app conecta aquí su i18n: fn('api:grupo.clave') -> texto en el idioma actual. */
export function setApiLabelTranslator(fn: (key: string) => string): void {
  translator = fn;
}

/** Traduce una clave del catálogo `api`. Antes de registrarse, devuelve la clave. */
export function tApi(key: string): string {
  return translator ? translator(key) : key;
}

/**
 * Objeto de etiquetas respaldado por i18n para un grupo (p.ej. 'orderStatus').
 * Se comporta como Record<K, string> para lectura e iteración.
 */
export function apiLabels<K extends string>(group: string, keys: readonly K[]): Record<K, string> {
  const keyList = keys.slice();
  return new Proxy({} as Record<K, string>, {
    get: (_o, prop) => (typeof prop === 'string' ? tApi(`api:${group}.${prop}`) : undefined),
    has: (_o, prop) => typeof prop === 'string' && (keyList as string[]).includes(prop),
    ownKeys: () => keyList.slice(),
    getOwnPropertyDescriptor: (_o, prop) =>
      typeof prop === 'string' && (keyList as string[]).includes(prop)
        ? { enumerable: true, configurable: true, writable: true, value: tApi(`api:${group}.${prop}`) }
        : undefined,
  });
}

/** Catálogo es/en de las etiquetas del paquete. Las apps lo registran en el namespace `api`. */
export const API_LABELS = {
  es: {
    orderStatus: { draft: 'Borrador', approved: 'Aprobado', payment_validated: 'Pago validado', provisioning: 'Aprovisionando', testing: 'En pruebas', active: 'Activo', manual_review: 'Revisión manual', failed: 'Fallido', cancelled: 'Anulado' },
    serviceStatus: { pending: 'Pendiente de aprovisionar', active: 'Activo', suspended: 'Suspendido', terminated: 'Dado de baja', cancelled: 'Cancelado', handed_over: 'Entregado' },
    cycle: { monthly: 'Mensual', quarterly: 'Trimestral', semiannual: 'Semestral', annual: 'Anual', biennial: 'Bienal', triennial: 'Trienal', one_time: 'Único', per_hour: 'Por hora' },
    invoiceType: { invoice: 'Factura', receipt: 'Boleta', credit_note: 'Nota de crédito', debit_note: 'Nota de débito' },
    invoiceStatus: { draft: 'Borrador', issued: 'Emitido', partially_paid: 'Pagado parcialmente', paid: 'Pagado', overdue: 'Vencido', void: 'Anulado' },
    fiscalStatus: { not_applicable: 'Sin envío', pending: 'Pendiente de envío', accepted: 'Aceptado por SUNAT', rejected: 'Rechazado', voided: 'Dado de baja' },
    creditNoteReason: {
      '01': 'Anulación de la operación', '02': 'Anulación por error en el RUC', '03': 'Corrección por error en la descripción',
      '04': 'Descuento global', '05': 'Descuento por ítem', '06': 'Devolución total', '07': 'Devolución por ítem',
      '08': 'Bonificación', '09': 'Disminución en el valor', '10': 'Otros conceptos', '11': 'Ajustes de operaciones de exportación',
      '12': 'Ajustes afectos al IVAP', '13': 'Corrección del monto neto pendiente de pago y/o fechas de vencimiento',
    },
    debitNoteReason: { '01': 'Intereses por mora', '02': 'Aumento en el valor', '03': 'Penalidades u otros conceptos' },
    paymentStatus: { reported: 'En revisión', validated: 'Validado', rejected: 'Rechazado', refunded: 'Reembolsado', charged_back: 'Contracargo', voided: 'Anulado' },
    aging: { current: 'Al día', d1_30: '1-30 días', d31_60: '31-60 días', d61_90: '61-90 días', d90_plus: 'Más de 90' },
    leadStatus: { open: 'Abierto', won: 'Ganado', lost: 'Perdido' },
    leadActivity: { call: 'Llamada', whatsapp: 'WhatsApp', email: 'Correo', meeting: 'Reunión', note: 'Nota', follow_up: 'Seguimiento' },
    quoteStatus: { draft: 'Borrador', sent: 'Enviada', accepted: 'Aceptada', rejected: 'Rechazada', expired: 'Vencida' },
    externalMigrationSystem: { whmcs: 'WHMCS', blesta: 'Blesta', boxbilling: 'BoxBilling', hostbill: 'HostBill', clientexec: 'Clientexec', whm: 'WHM / cPanel', custom_api: 'API de sistema propio', csv: 'Archivos CSV' },
    externalMigrationKind: { database_dump: 'Volcado de base de datos', api: 'API del sistema de origen', csv_bundle: 'Paquete de archivos CSV' },
    externalMigrationEntity: { customers: 'Clientes', contacts: 'Contactos', products: 'Productos', services: 'Servicios', domains: 'Dominios', invoices: 'Facturas (historial)', payments: 'Pagos', tickets: 'Tickets' },
    externalMigrationStatus: { draft: 'Borrador', analyzing: 'Analizando', mapped: 'Mapeada', dry_run_ready: 'Simulada', importing: 'Importando', completed: 'Completada', failed: 'Con error', cancelled: 'Cancelada' },
    externalMigrationItemStatus: { pending: 'Pendiente', imported: 'Importado', skipped: 'Omitido', error: 'Con error' },
    webhookEvent: {
      order: { created: 'Pedido creado', approved: 'Pedido aprobado', cancelled: 'Pedido cancelado' },
      invoice: { issued: 'Factura emitida', voided: 'Factura anulada', credited: 'Nota de crédito' },
      payment: { validated: 'Pago validado', refunded: 'Pago reembolsado' },
      service: { created: 'Servicio creado', renewed: 'Servicio renovado' },
      domain: { created: 'Dominio creado', renewed: 'Dominio renovado' },
      ticket: { created: 'Ticket creado', updated: 'Ticket actualizado', assigned: 'Ticket asignado' },
      contract: { created: 'Contrato creado' },
      lead: { created: 'Prospecto creado', won: 'Prospecto ganado', lost: 'Prospecto perdido' },
      customer: { created: 'Cliente creado', updated: 'Cliente actualizado' },
      complaint: { created: 'Reclamo creado', responded: 'Reclamo respondido' },
    },
    billingAlignmentExcluded: { service_not_active: 'Servicio sin suscripción activa', cycle_not_eligible: 'Ciclo no elegible para fecha única', already_aligned: 'Ya está en la fecha única' },
    discountType: { percent: 'Porcentaje', fixed: 'Monto fijo' },
    settlementStatus: { matched: 'Cuadrada', difference: 'Con diferencia', unmatched: 'Sin pago' },
    settlementType: { charge: 'Cobro', refund: 'Reembolso', chargeback: 'Contracargo', adjustment: 'Ajuste' },
    phaseActivation: { always: 'Siempre', on_trigger: 'Al cumplirse una condición', optional: 'Opcional' },
    clauseKind: { includes: 'Incluye', excludes: 'No incluye', assumption: 'Supuesto', clarification: 'Aclaración', condition: 'Condición' },
    serviceMapKind: { server: 'Servidor', hosting: 'Alojamiento', domain: 'Dominio', dns: 'DNS', cdn: 'CDN', email: 'Correo', bulk_email: 'Correo masivo', ssl_certificate: 'Certificado SSL', database: 'Base de datos', storage: 'Almacenamiento', wordpress_site: 'Sitio WordPress', custom_system: 'Sistema a medida', moodle_platform: 'Aula Moodle', license: 'Licencia', other: 'Otro' },
    serviceMapDependency: { hosted_on: 'alojado en', depends_on: 'depende de', resolves_via: 'resuelve vía', delivers_via: 'entrega vía', sends_via: 'envía vía', secured_by: 'protegido por', other: ' ' },
    serviceMapEnv: { production: 'Producción', staging: 'Staging', testing: 'Pruebas', development: 'Desarrollo' },
    webSubmissionStatus: { received: 'Nueva', routed: 'Derivada', failed: 'Falló la derivación', spam: 'Spam' },
    milestoneStatus: { pending: 'Pendiente', active: 'En curso', delivered: 'Entregado', accepted: 'Aceptado', skipped: 'Descartado' },
  },
  en: {
    orderStatus: { draft: 'Draft', approved: 'Approved', payment_validated: 'Payment validated', provisioning: 'Provisioning', testing: 'Testing', active: 'Active', manual_review: 'Manual review', failed: 'Failed', cancelled: 'Cancelled' },
    serviceStatus: { pending: 'Pending provisioning', active: 'Active', suspended: 'Suspended', terminated: 'Terminated', cancelled: 'Cancelled', handed_over: 'Handed over' },
    cycle: { monthly: 'Monthly', quarterly: 'Quarterly', semiannual: 'Semiannual', annual: 'Annual', biennial: 'Biennial', triennial: 'Triennial', one_time: 'One-time', per_hour: 'Per hour' },
    invoiceType: { invoice: 'Invoice', receipt: 'Receipt', credit_note: 'Credit note', debit_note: 'Debit note' },
    invoiceStatus: { draft: 'Draft', issued: 'Issued', partially_paid: 'Partially paid', paid: 'Paid', overdue: 'Overdue', void: 'Void' },
    fiscalStatus: { not_applicable: 'Not sent', pending: 'Pending submission', accepted: 'Accepted by SUNAT', rejected: 'Rejected', voided: 'Voided' },
    creditNoteReason: {
      '01': 'Cancellation of the transaction', '02': 'Cancellation due to RUC error', '03': 'Correction due to description error',
      '04': 'Global discount', '05': 'Per-item discount', '06': 'Full return', '07': 'Per-item return',
      '08': 'Bonus', '09': 'Decrease in value', '10': 'Other concepts', '11': 'Export transaction adjustments',
      '12': 'Adjustments subject to IVAP', '13': 'Correction of net amount pending payment and/or due dates',
    },
    debitNoteReason: { '01': 'Late-payment interest', '02': 'Increase in value', '03': 'Penalties or other concepts' },
    paymentStatus: { reported: 'Under review', validated: 'Validated', rejected: 'Rejected', refunded: 'Refunded', charged_back: 'Chargeback', voided: 'Voided' },
    aging: { current: 'Current', d1_30: '1-30 days', d31_60: '31-60 days', d61_90: '61-90 days', d90_plus: 'Over 90' },
    leadStatus: { open: 'Open', won: 'Won', lost: 'Lost' },
    leadActivity: { call: 'Call', whatsapp: 'WhatsApp', email: 'Email', meeting: 'Meeting', note: 'Note', follow_up: 'Follow-up' },
    quoteStatus: { draft: 'Draft', sent: 'Sent', accepted: 'Accepted', rejected: 'Rejected', expired: 'Expired' },
    externalMigrationSystem: { whmcs: 'WHMCS', blesta: 'Blesta', boxbilling: 'BoxBilling', hostbill: 'HostBill', clientexec: 'Clientexec', whm: 'WHM / cPanel', custom_api: 'Custom-system API', csv: 'CSV files' },
    externalMigrationKind: { database_dump: 'Database dump', api: 'Source-system API', csv_bundle: 'CSV file bundle' },
    externalMigrationEntity: { customers: 'Customers', contacts: 'Contacts', products: 'Products', services: 'Services', domains: 'Domains', invoices: 'Invoices (history)', payments: 'Payments', tickets: 'Tickets' },
    externalMigrationStatus: { draft: 'Draft', analyzing: 'Analyzing', mapped: 'Mapped', dry_run_ready: 'Dry run ready', importing: 'Importing', completed: 'Completed', failed: 'Failed', cancelled: 'Cancelled' },
    externalMigrationItemStatus: { pending: 'Pending', imported: 'Imported', skipped: 'Skipped', error: 'Error' },
    webhookEvent: {
      order: { created: 'Order created', approved: 'Order approved', cancelled: 'Order cancelled' },
      invoice: { issued: 'Invoice issued', voided: 'Invoice voided', credited: 'Credit note' },
      payment: { validated: 'Payment validated', refunded: 'Payment refunded' },
      service: { created: 'Service created', renewed: 'Service renewed' },
      domain: { created: 'Domain created', renewed: 'Domain renewed' },
      ticket: { created: 'Ticket created', updated: 'Ticket updated', assigned: 'Ticket assigned' },
      contract: { created: 'Contract created' },
      lead: { created: 'Lead created', won: 'Lead won', lost: 'Lead lost' },
      customer: { created: 'Customer created', updated: 'Customer updated' },
      complaint: { created: 'Complaint created', responded: 'Complaint responded' },
    },
    billingAlignmentExcluded: { service_not_active: 'Service without an active subscription', cycle_not_eligible: 'Cycle not eligible for the single date', already_aligned: 'Already on the single date' },
    discountType: { percent: 'Percentage', fixed: 'Fixed amount' },
    settlementStatus: { matched: 'Matched', difference: 'With difference', unmatched: 'No payment' },
    settlementType: { charge: 'Charge', refund: 'Refund', chargeback: 'Chargeback', adjustment: 'Adjustment' },
    phaseActivation: { always: 'Always', on_trigger: 'When a condition is met', optional: 'Optional' },
    clauseKind: { includes: 'Includes', excludes: 'Excludes', assumption: 'Assumption', clarification: 'Clarification', condition: 'Condition' },
    serviceMapKind: { server: 'Server', hosting: 'Hosting', domain: 'Domain', dns: 'DNS', cdn: 'CDN', email: 'Email', bulk_email: 'Bulk email', ssl_certificate: 'SSL certificate', database: 'Database', storage: 'Storage', wordpress_site: 'WordPress site', custom_system: 'Custom system', moodle_platform: 'Moodle classroom', license: 'License', other: 'Other' },
    serviceMapDependency: { hosted_on: 'hosted on', depends_on: 'depends on', resolves_via: 'resolves via', delivers_via: 'delivers via', sends_via: 'sends via', secured_by: 'secured by', other: ' ' },
    serviceMapEnv: { production: 'Production', staging: 'Staging', testing: 'Testing', development: 'Development' },
    webSubmissionStatus: { received: 'New', routed: 'Routed', failed: 'Routing failed', spam: 'Spam' },
    milestoneStatus: { pending: 'Pending', active: 'In progress', delivered: 'Delivered', accepted: 'Accepted', skipped: 'Skipped' },
  },
} as const;
