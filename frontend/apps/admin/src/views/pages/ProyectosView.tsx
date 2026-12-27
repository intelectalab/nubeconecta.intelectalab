import { useTranslation } from 'react-i18next';
import i18n from '../../i18n';
import { useEffect, useMemo, useState, type FormEvent } from 'react';
import {
  CLAUSE_KIND_LABELS, isProblem, MILESTONE_STATUS_LABELS, PHASE_ACTIVATION_LABELS, QUOTE_STATUS_LABELS,
  type ClauseKind, type Currency, type Lead, type PhaseActivation, type ProjectQuote, type ProjectQuoteFilters, type ProjectQuoteInput,
  type ProposalClause, type QuoteClauseInput, type QuotePhaseInput, type QuoteScenarioInput, type QuoteStatus, type ScenarioPeriod, type WorkMilestone,
} from '@hub/api';
import { useApp } from '../../app/context';
import { toastEmail } from '../../app/emailOutcome';
import type { ViewProps } from '../../app/routes';
import { DataTable, type Column } from '../../components/DataTable';
import { Icon } from '../../components/Icon';
import { Modal } from '../../components/Modal';
import { Chip, EmptyState, Note, PageHead, SearchBox, Select, Skeleton, StatLine, Toolbar } from '../../components/ui';
import { CustomerSearch } from './clientes/CustomerSearch';
import { downloadBlob, errorText, fDate, fDateTime, moneyMinor, useCan, useLoad, useLookups } from './clientes/shared';
import { QUOTE_CHIP } from './cotizaciones/shared';
import { hub } from '../../auth/client';

const PER = 25;
const NS = 'proyectos-view';
i18n.addResourceBundle('es', NS, {
  number: 'Propuesta',
  project: 'Proyecto',
  party: 'Cliente / prospecto',
  brand: 'Marca',
  total: 'Total',
  version: 'Versión',
  status: 'Estado',
  crumbSales: 'Comercial',
  title: 'Proyectos a medida',
  sub: 'Propuestas por fases con su plano, escenarios y condiciones.',
  newProposal: 'Nueva propuesta',
  onThisPageLabel: 'En esta página',
  drafts: 'Borradores',
  sent: 'Enviadas',
  accepted: 'Aceptadas',
  loading: 'Cargando…',
  onPage: '{{n}} en esta página',
  searchLabel: 'Buscar propuestas',
  searchPh: 'Buscar número o cliente…',
  allStatuses: 'Todos los estados',
  currency: 'Moneda',
  allCurrencies: 'Todas las monedas',
  soles: 'Soles',
  dollars: 'Dólares',
  loadError: 'No se pudo cargar:',
  retry: 'Reintentar',
  emptyTitle: 'Sin propuestas de proyecto',
  emptyText: 'No hay propuestas que coincidan con los filtros.',
  listCaption: 'Propuestas de proyecto',
  prev: 'Anterior',
  next: 'Siguiente',
  confirmDelete: '¿Eliminar el borrador {{number}}?',
  proposalSent: 'Propuesta enviada',
  proposalMarkedSent: 'Propuesta marcada como enviada',
  draftDeleted: 'Borrador eliminado',
  proposalAccepted: 'Propuesta aceptada',
  proposalReloaded: 'Propuesta recargada',
  checkFields: 'Revise los campos',
  updateFailed: 'No se pudo actualizar',
  pdfFailed: 'No se pudo descargar el PDF',
  diagramUnavailable: 'El plano no está disponible',
  diagramOpenFailed: 'No se pudo abrir el plano',
  detailTitle: 'Propuesta de proyecto',
  back: 'Volver',
  noName: 'Sin nombre',
  validUntilText: 'válida hasta {{date}}',
  downloadPdf: 'Descargar PDF',
  editDraft: 'Editar borrador',
  send: 'Enviar',
  remove: 'Eliminar',
  accept: 'Aceptar',
  diagramMissing: 'Esta propuesta no tiene plano. Se puede enviar así, pero conviene adjuntarlo.',
  noVersion: 'La API no devolvió la versión vigente.',
  phases: 'Fases',
  versionCreated: 'Versión {{n}} · creada {{date}}',
  noPhases: 'Sin fases',
  noPhasesText: 'Esta versión no tiene fases.',
  phase: 'Fase',
  activation: 'Se activa',
  weeks: 'Semanas',
  hours: 'Horas',
  amount: 'Monto',
  committed: 'Comprometido',
  conditional: 'Condicionado u opcional',
  igv: 'IGV',
  projectTotal: 'Total del proyecto',
  data: 'Datos',
  statusPrefix: 'Estado:',
  currencyLine: 'Moneda: {{v}}',
  serviceLine: 'Servicio: {{v}}',
  modalityLine: 'Modalidad: {{v}}',
  ownerLine: 'Responsable: {{v}}',
  createdLine: 'Creada: {{v}}',
  supportPrefix: 'Soporte:',
  supportDaysAfter: '{{n}} días tras cada fase',
  supportMonthsAfter: '{{n}} meses tras la salida a producción',
  diagramPrefix: 'Plano:',
  viewDiagram: 'Ver plano',
  noDiagram: 'Sin plano',
  rejectionLine: 'Motivo de rechazo: {{v}}',
  scenarios: 'Escenarios',
  scenariosSub: 'Lo factura el proveedor; no suma al total.',
  noScenarios: 'Sin escenarios',
  noScenariosText: 'Esta propuesta no plantea escenarios.',
  scenario: 'Escenario',
  ourService: 'Nuestro servicio',
  providerEstimate: 'Estimado del proveedor',
  note: 'Nota',
  recommended: 'Recomendado',
  chosen: 'Elegido',
  perMonth: 'al mes',
  oneTimeSuffix: 'pago único',
  conditions: 'Condiciones',
  noConditions: 'Sin condiciones',
  noConditionsText: 'Esta propuesta no tiene condiciones.',
  acceptTitle: 'Aceptar propuesta',
  acceptSub: 'Elija el escenario que acepta el cliente.',
  cancel: 'Cancelar',
  confirmAccept: 'Confirmar aceptación',
  select: 'Seleccione…',
  recommendedSuffix: '(recomendado)',
  fieldsCheck: 'Revise los campos',
  milestoneFailed: 'No se pudo actualizar el hito',
  msActivated: 'Hito activado',
  msSkipped: 'Hito descartado',
  msAccepted: 'Hito aceptado',
  msDelivered: 'Hito entregado',
  milestones: 'Hitos del proyecto',
  milestonesSub: 'Cada hito se factura al aceptarse con su acta.',
  msUnavailable: 'Hitos no disponibles',
  msUnavailableText: 'La propuesta fue aceptada, pero todavía no se puede mostrar el proyecto creado.',
  msLoadError: 'No se pudieron cargar los hitos:',
  noMilestones: 'Sin hitos',
  noMilestonesText: 'El proyecto aún no tiene hitos.',
  milestone: 'Hito',
  billing: 'Facturación',
  skippedLine: 'Descartado: {{v}}',
  reasonLine: 'Motivo: {{v}}',
  invoiced: 'Facturado',
  toInvoice: 'Por facturar',
  invoicedOnAccept: 'Se factura al aceptar',
  supportUntil: 'Soporte hasta {{date}}',
  activate: 'Activar',
  deliver: 'Entregar',
  acceptWithCert: 'Aceptar con acta',
  skip: 'Descartar',
  activateTitle: 'Activar hito',
  skipTitle: 'Descartar hito',
  acceptMsTitle: 'Aceptar hito con acta',
  saving: 'Guardando…',
  confirm: 'Confirmar',
  skipReason: 'Motivo del descarte',
  activationReason: 'Motivo de la activación',
  signedCert: 'Acta firmada por el cliente',
  formError: 'Revise los campos: marca, cliente, nombre del proyecto y el nombre de cada fase, escenario y condición.',
  chooseDiagram: 'Elija el archivo del plano.',
  diagramAttachFailed: 'La propuesta se guardó, pero no se pudo adjuntar el plano',
  versionSaved: 'Nueva versión guardada',
  proposalCreated: 'Propuesta creada',
  reloadRecord: '{{error}} Recargue la ficha.',
  checkFieldsError: 'Revise los campos. {{error}}',
  newTitle: 'Nueva propuesta de proyecto',
  formSub: 'El precio lo define el equipo comercial; el total sale de las fases.',
  currencyPen: 'PEN · Soles',
  currencyUsd: 'USD · Dólares',
  contactType: 'Tipo de contacto',
  customer: 'Cliente',
  lead: 'Prospecto',
  projectName: 'Nombre del proyecto',
  modality: 'Modalidad',
  modalityPh: 'Por fases, a precio cerrado…',
  serviceType: 'Tipo de servicio',
  serviceTypePh: 'Tienda en línea, sistema a medida…',
  validUntil: 'Válida hasta',
  supportDays: 'Días de soporte tras cada fase',
  supportMonths: 'Meses de soporte tras la salida a producción',
  changeNote: 'Nota del cambio',
  phaseName: 'Nombre de la fase',
  summary: 'Resumen',
  minWeeks: 'Semanas (mínimo)',
  maxWeeks: 'Semanas (máximo)',
  amountCur: 'Monto ({{currency}})',
  trigger: 'Qué debe ocurrir para activarla',
  component: 'Componente',
  activities: 'Actividades',
  removeComponent: 'Quitar componente',
  addComponent: 'Agregar componente',
  removePhase: 'Quitar fase',
  addPhase: 'Agregar fase',
  totalLine: 'Total del proyecto: {{v}}',
  sumOfPhases: '(suma de las fases)',
  scenariosHelp: 'El estimado del proveedor lo factura el proveedor al cliente; no suma al total.',
  name: 'Nombre',
  mechanism: 'Criterio o mecanismo',
  serviceAmount: 'Monto de nuestro servicio ({{currency}})',
  estMin: 'Estimado del proveedor, mínimo',
  estMax: 'Estimado del proveedor, máximo',
  period: 'Periodo del estimado',
  monthly: 'Al mes',
  oneTime: 'Pago único',
  removeScenario: 'Quitar escenario',
  addScenario: 'Agregar escenario',
  type: 'Tipo',
  text: 'Texto',
  removeCondition: 'Quitar condición',
  addCondition: 'Agregar condición',
  fromLibrary: 'Insertar de la biblioteca',
  insert: 'Insertar',
  diagram: 'Plano',
  proposalDiagram: 'Plano de la propuesta',
  keepDiagram: 'Conservar el plano actual',
  fromArchitecture: 'Generarlo desde la arquitectura del cliente',
  uploadFile: 'Subir un archivo',
  file: 'Archivo',
  saveVersion: 'Guardar nueva versión',
  createProposal: 'Crear propuesta',
}, true, true);
i18n.addResourceBundle('en', NS, {
  number: 'Proposal',
  project: 'Project',
  party: 'Customer / lead',
  brand: 'Brand',
  total: 'Total',
  version: 'Version',
  status: 'Status',
  crumbSales: 'Sales',
  title: 'Custom projects',
  sub: 'Phased proposals with their diagram, scenarios and terms.',
  newProposal: 'New proposal',
  onThisPageLabel: 'On this page',
  drafts: 'Drafts',
  sent: 'Sent',
  accepted: 'Accepted',
  loading: 'Loading…',
  onPage: '{{n}} on this page',
  searchLabel: 'Search proposals',
  searchPh: 'Search by number or customer…',
  allStatuses: 'All statuses',
  currency: 'Currency',
  allCurrencies: 'All currencies',
  soles: 'Soles',
  dollars: 'US dollars',
  loadError: 'Could not load:',
  retry: 'Retry',
  emptyTitle: 'No project proposals',
  emptyText: 'No proposals match the filters.',
  listCaption: 'Project proposals',
  prev: 'Previous',
  next: 'Next',
  confirmDelete: 'Delete draft {{number}}?',
  proposalSent: 'Proposal sent',
  proposalMarkedSent: 'Proposal marked as sent',
  draftDeleted: 'Draft deleted',
  proposalAccepted: 'Proposal accepted',
  proposalReloaded: 'Proposal reloaded',
  checkFields: 'Check the fields',
  updateFailed: 'Could not update',
  pdfFailed: 'Could not download the PDF',
  diagramUnavailable: 'The diagram is not available',
  diagramOpenFailed: 'Could not open the diagram',
  detailTitle: 'Project proposal',
  back: 'Back',
  noName: 'Unnamed',
  validUntilText: 'valid until {{date}}',
  downloadPdf: 'Download PDF',
  editDraft: 'Edit draft',
  send: 'Send',
  remove: 'Delete',
  accept: 'Accept',
  diagramMissing: 'This proposal has no diagram. It can be sent as is, but attaching one is advisable.',
  noVersion: 'The API did not return the current version.',
  phases: 'Phases',
  versionCreated: 'Version {{n}} · created {{date}}',
  noPhases: 'No phases',
  noPhasesText: 'This version has no phases.',
  phase: 'Phase',
  activation: 'Activation',
  weeks: 'Weeks',
  hours: 'Hours',
  amount: 'Amount',
  committed: 'Committed',
  conditional: 'Conditional or optional',
  igv: 'IGV (VAT)',
  projectTotal: 'Project total',
  data: 'Details',
  statusPrefix: 'Status:',
  currencyLine: 'Currency: {{v}}',
  serviceLine: 'Service: {{v}}',
  modalityLine: 'Engagement model: {{v}}',
  ownerLine: 'Owner: {{v}}',
  createdLine: 'Created: {{v}}',
  supportPrefix: 'Support:',
  supportDaysAfter: '{{n}} days after each phase',
  supportMonthsAfter: '{{n}} months after go-live',
  diagramPrefix: 'Diagram:',
  viewDiagram: 'View diagram',
  noDiagram: 'No diagram',
  rejectionLine: 'Rejection reason: {{v}}',
  scenarios: 'Scenarios',
  scenariosSub: 'Billed by the provider; not added to the total.',
  noScenarios: 'No scenarios',
  noScenariosText: 'This proposal has no scenarios.',
  scenario: 'Scenario',
  ourService: 'Our service',
  providerEstimate: 'Provider estimate',
  note: 'Note',
  recommended: 'Recommended',
  chosen: 'Chosen',
  perMonth: 'per month',
  oneTimeSuffix: 'one-time',
  conditions: 'Terms',
  noConditions: 'No terms',
  noConditionsText: 'This proposal has no terms.',
  acceptTitle: 'Accept proposal',
  acceptSub: 'Choose the scenario the customer accepts.',
  cancel: 'Cancel',
  confirmAccept: 'Confirm acceptance',
  select: 'Select…',
  recommendedSuffix: '(recommended)',
  fieldsCheck: 'Check the fields',
  milestoneFailed: 'Could not update the milestone',
  msActivated: 'Milestone activated',
  msSkipped: 'Milestone skipped',
  msAccepted: 'Milestone accepted',
  msDelivered: 'Milestone delivered',
  milestones: 'Project milestones',
  milestonesSub: 'Each milestone is invoiced once accepted with its signed certificate.',
  msUnavailable: 'Milestones unavailable',
  msUnavailableText: 'The proposal was accepted, but the created project cannot be shown yet.',
  msLoadError: 'Could not load the milestones:',
  noMilestones: 'No milestones',
  noMilestonesText: 'The project has no milestones yet.',
  milestone: 'Milestone',
  billing: 'Billing',
  skippedLine: 'Skipped: {{v}}',
  reasonLine: 'Reason: {{v}}',
  invoiced: 'Invoiced',
  toInvoice: 'To be invoiced',
  invoicedOnAccept: 'Invoiced on acceptance',
  supportUntil: 'Support until {{date}}',
  activate: 'Activate',
  deliver: 'Deliver',
  acceptWithCert: 'Accept with certificate',
  skip: 'Skip',
  activateTitle: 'Activate milestone',
  skipTitle: 'Skip milestone',
  acceptMsTitle: 'Accept milestone with certificate',
  saving: 'Saving…',
  confirm: 'Confirm',
  skipReason: 'Reason for skipping',
  activationReason: 'Reason for activation',
  signedCert: 'Certificate signed by the customer',
  formError: 'Check the fields: brand, customer, project name and the name of each phase, scenario and term.',
  chooseDiagram: 'Choose the diagram file.',
  diagramAttachFailed: 'The proposal was saved, but the diagram could not be attached',
  versionSaved: 'New version saved',
  proposalCreated: 'Proposal created',
  reloadRecord: '{{error}} Reload the record.',
  checkFieldsError: 'Check the fields. {{error}}',
  newTitle: 'New project proposal',
  formSub: 'The sales team sets the price; the total comes from the phases.',
  currencyPen: 'PEN · Soles',
  currencyUsd: 'USD · US dollars',
  contactType: 'Contact type',
  customer: 'Customer',
  lead: 'Lead',
  projectName: 'Project name',
  modality: 'Engagement model',
  modalityPh: 'Phased, fixed price…',
  serviceType: 'Service type',
  serviceTypePh: 'Online store, custom system…',
  validUntil: 'Valid until',
  supportDays: 'Support days after each phase',
  supportMonths: 'Support months after go-live',
  changeNote: 'Change note',
  phaseName: 'Phase name',
  summary: 'Summary',
  minWeeks: 'Weeks (minimum)',
  maxWeeks: 'Weeks (maximum)',
  amountCur: 'Amount ({{currency}})',
  trigger: 'What must happen to activate it',
  component: 'Component',
  activities: 'Activities',
  removeComponent: 'Remove component',
  addComponent: 'Add component',
  removePhase: 'Remove phase',
  addPhase: 'Add phase',
  totalLine: 'Project total: {{v}}',
  sumOfPhases: '(sum of the phases)',
  scenariosHelp: 'The provider estimate is billed by the provider to the customer; it is not added to the total.',
  name: 'Name',
  mechanism: 'Criterion or mechanism',
  serviceAmount: 'Our service amount ({{currency}})',
  estMin: 'Provider estimate, minimum',
  estMax: 'Provider estimate, maximum',
  period: 'Estimate period',
  monthly: 'Per month',
  oneTime: 'One-time',
  removeScenario: 'Remove scenario',
  addScenario: 'Add scenario',
  type: 'Type',
  text: 'Text',
  removeCondition: 'Remove term',
  addCondition: 'Add term',
  fromLibrary: 'Insert from library',
  insert: 'Insert',
  diagram: 'Diagram',
  proposalDiagram: 'Proposal diagram',
  keepDiagram: 'Keep the current diagram',
  fromArchitecture: 'Generate it from the customer architecture',
  uploadFile: 'Upload a file',
  file: 'File',
  saveVersion: 'Save new version',
  createProposal: 'Create proposal',
}, true, true);
const projectsApi = hub.sales.projectQuotes;
const toMinor = (amount: string) => Math.round((Number(amount) || 0) * 100);
const fromMinor = (minor: number | null | undefined) => (minor == null ? '' : (minor / 100).toFixed(2));
const numOrNull = (v: string) => (v.trim() === '' ? null : Number(v));
const MILESTONE_CHIP: Record<WorkMilestone['status'], 'info' | 'warn' | 'ok' | 'danger' | ''> = { pending: '', active: 'info', delivered: 'warn', accepted: 'ok', skipped: 'danger' };
const KINDS = Object.keys(CLAUSE_KIND_LABELS) as ClauseKind[];
const ACTIVATIONS = Object.keys(PHASE_ACTIVATION_LABELS) as PhaseActivation[];

export default function ProyectosView({ param }: ViewProps) {
  return param ? <ProjectDetail id={param} onBack={() => { window.location.hash = '#proyectos'; }} /> : <ProjectList />;
}

function ProjectList() {
  const { t } = useTranslation(NS);
  const can = useCan();
  const [status, setStatus] = useState('');
  const [currency, setCurrency] = useState('');
  const [q, setQ] = useState('');
  const [cursor, setCursor] = useState<string | null>(null);
  const [creating, setCreating] = useState(false);
  const [refresh, setRefresh] = useState(0);
  const filter = useMemo<ProjectQuoteFilters>(() => ({ status: status as QuoteStatus | '', currency: currency as Currency | '' }), [status, currency]);
  const res = useLoad(() => projectsApi.list({ filter, q: q || undefined, cursor, size: PER, sort: '-created_at' }), [filter, q, cursor, refresh]);
  const rows = res.data?.data ?? [];
  const meta = res.data?.meta;
  const count = (s: QuoteStatus) => rows.filter((x) => x.status === s).length;
  const columns: Column<ProjectQuote>[] = [
    { key: 'number', header: t('number'), className: 'nw', render: (x) => <a className="rowlink mono" href={`#proyectos/${x.id}`}>{x.number}</a> },
    { key: 'name', header: t('project'), minWidth: 190, render: (x) => x.current_version_data?.project_name ?? '—' },
    { key: 'party', header: t('party'), minWidth: 190, render: (x) => x.customer ? <>{x.customer.name}<div className="sub mono">{x.customer.code}</div></> : x.lead?.name ?? '—' },
    { key: 'brand', header: t('brand'), render: (x) => x.brand?.name ?? '—' },
    { key: 'total', header: t('total'), align: 'r', className: 'nw', render: (x) => x.current_version_data ? moneyMinor(x.current_version_data.total_minor, x.currency) : '—' },
    { key: 'version', header: t('version'), render: (x) => `v${x.current_version}` },
    { key: 'status', header: t('status'), render: (x) => <Chip kind={QUOTE_CHIP[x.status]}>{QUOTE_STATUS_LABELS[x.status]}</Chip> },
  ];
  const changeFilter = (fn: (s: string) => void) => (value: string) => { fn(value); setCursor(null); };
  return <>
    <PageHead crumbs={[[t('crumbSales'), 'proyectos'], [t('title')]]} title={t('title')} sub={t('sub')}
      actions={can('sales.quote.create') ? <button type="button" className="btn primary" onClick={() => setCreating(true)}><Icon name="plus" size="sm" />{t('newProposal')}</button> : null} />
    {res.data ? <StatLine items={[
      { label: t('onThisPageLabel'), value: rows.length },
      { label: t('drafts'), value: count('draft') },
      { label: t('sent'), value: count('sent'), tone: 'info' },
      { label: t('accepted'), value: count('accepted'), tone: 'ok' },
    ]} /> : null}
    <section className="card">
      <Toolbar count={res.loading ? t('loading') : t('onPage', { n: `${rows.length}${meta?.has_more ? '+' : ''}` })}><SearchBox label={t('searchLabel')} placeholder={t('searchPh')} value={q} onChange={(v) => { setQ(v); setCursor(null); }} />
        <Select value={status} onChange={changeFilter(setStatus)} label={t('status')} options={[['', t('allStatuses')], ...Object.entries(QUOTE_STATUS_LABELS)]} />
        <Select value={currency} onChange={changeFilter(setCurrency)} label={t('currency')} options={[['', t('allCurrencies')], ['PEN', t('soles')], ['USD', t('dollars')]]} />
      </Toolbar>
      {res.error ? <div className="card-b"><Note kind="warn" role="alert">{t('loadError')} {errorText(res.error)} <button type="button" className="btn sm" onClick={res.reload}>{t('retry')}</button></Note></div>
        : res.loading && !res.data ? <Skeleton variant="table" rows={5} />
        : !rows.length ? <EmptyState title={t('emptyTitle')} text={t('emptyText')} />
        : <><DataTable columns={columns} rows={rows} rowKey={(x) => x.id} caption={t('listCaption')} />
          <div className="card-b" style={{ display: 'flex', justifyContent: 'flex-end', gap: 8 }}>
            <button type="button" className="btn sm" disabled={res.loading || !meta?.prev_cursor} onClick={() => setCursor(meta?.prev_cursor ?? null)}>{t('prev')}</button>
            <button type="button" className="btn sm" disabled={res.loading || !meta?.next_cursor} onClick={() => setCursor(meta?.next_cursor ?? null)}>{t('next')}</button>
          </div></>}
    </section>
    {creating ? <ProjectForm onClose={() => setCreating(false)} onSaved={(p) => { setCreating(false); setRefresh((n) => n + 1); window.location.hash = `#proyectos/${p.id}`; }} /> : null}
  </>;
}

function ProjectDetail({ id, onBack }: { id: string; onBack: () => void }) {
  const { t } = useTranslation(NS);
  const { toast } = useApp();
  const can = useCan();
  const [reload, setReload] = useState(0);
  const [editing, setEditing] = useState(false);
  const [accepting, setAccepting] = useState(false);
  const [scenarioId, setScenarioId] = useState('');
  const [busy, setBusy] = useState(false);
  const res = useLoad(() => projectsApi.get(id), [id, reload]);
  const quote = res.data;
  const version = quote?.current_version_data;
  const act = async (action: 'send' | 'accept' | 'remove') => {
    if (!quote) return;
    if (action === 'remove' && !window.confirm(t('confirmDelete', { number: quote.number }))) return;
    setBusy(true);
    try {
      if (action === 'send') toastEmail(toast, await projectsApi.send(id, quote.version), t('proposalSent'), t('proposalMarkedSent'));
      else if (action === 'accept') await projectsApi.accept(id, quote.version, scenarioId || null);
      else await projectsApi.remove(id, quote.version);
      if (action === 'remove') { toast(t('draftDeleted'), quote.number); onBack(); }
      else { if (action === 'accept') toast(t('proposalAccepted'), quote.number); setAccepting(false); setReload((n) => n + 1); }
    } catch (e) {
      if (isProblem(e) && e.status === 409) { setReload((n) => n + 1); toast(t('proposalReloaded'), errorText(e), 'warn'); }
      else toast(isProblem(e) && e.status === 422 ? t('checkFields') : t('updateFailed'), errorText(e), 'err');
    } finally { setBusy(false); }
  };
  const downloadPdf = async () => {
    if (!quote) return;
    try { downloadBlob(await projectsApi.documentPdf(id), `${quote.number}.pdf`); }
    catch (e) { toast(t('pdfFailed'), errorText(e), 'err'); }
  };
  const openDiagram = async (fileId: string) => {
    try { const f = await hub.files.get(fileId); if (f.url) window.open(f.url, '_blank', 'noopener'); else toast(t('diagramUnavailable'), '', 'err'); }
    catch (e) { toast(t('diagramOpenFailed'), errorText(e), 'err'); }
  };
  if (res.error) return <><PageHead title={t('detailTitle')} /><Note kind="warn" role="alert">{t('loadError')} {errorText(res.error)} <button className="btn sm" onClick={res.reload}>{t('retry')}</button> <button className="btn sm" onClick={onBack}>{t('back')}</button></Note></>;
  if (res.loading || !quote) return <><PageHead title={t('detailTitle')} /><Skeleton variant="detail" rows={5} /></>;
  const party = quote.customer?.name ?? quote.lead?.name ?? t('noName');
  const cur = quote.currency;
  const canEdit = can('sales.quote.update');
  const clauseGroups = KINDS.map((k) => [k, (version?.clauses ?? []).filter((c) => c.kind === k)] as const).filter(([, list]) => list.length);
  // Id del proyecto de Work creado al aceptar (lo resuelve el backend en el detalle); habilita el panel de hitos.
  const workProjectId = quote.work_project_id ?? null;
  return <>
    <PageHead crumbs={[[t('crumbSales'), 'proyectos'], [t('title'), 'proyectos'], [quote.number]]} title={version?.project_name ?? quote.number} sub={`${quote.number} · ${party} · ${quote.brand?.name ?? ''} · v${quote.current_version} · ${t('validUntilText', { date: fDate(quote.valid_until) })}`}
      actions={<><Chip kind={QUOTE_CHIP[quote.status]}>{QUOTE_STATUS_LABELS[quote.status]}</Chip>
        {can('sales.quote.view') ? <button className="btn" onClick={() => void downloadPdf()}>{t('downloadPdf')}</button> : null}
        {quote.status === 'draft' && canEdit ? <button className="btn" onClick={() => setEditing(true)}>{t('editDraft')}</button> : null}
        {quote.status === 'draft' && canEdit ? <button className="btn primary" disabled={busy} onClick={() => void act('send')}>{t('send')}</button> : null}
        {quote.status === 'draft' && can('sales.quote.delete') ? <button className="btn danger" disabled={busy} onClick={() => void act('remove')}>{t('remove')}</button> : null}
        {quote.status === 'sent' && canEdit ? <button className="btn success" disabled={busy} onClick={() => (version?.scenarios.length ? setAccepting(true) : void act('accept'))}>{t('accept')}</button> : null}</>} />
    {quote.warnings?.includes('diagram_missing') ? <Note kind="warn">{t('diagramMissing')}</Note> : null}
    {!version ? <Note kind="warn">{t('noVersion')}</Note> : <>
      <div className="grid g-2">
        <section className="card"><div className="card-h"><h2 className="sec">{t('phases')}</h2><span className="sub">{t('versionCreated', { n: version.version_number, date: fDateTime(version.created_at) })}</span></div>
          {version.change_note ? <div className="card-b"><Note>{version.change_note}</Note></div> : null}
          {!version.phases.length ? <EmptyState title={t('noPhases')} text={t('noPhasesText')} /> : <div className="tw"><table className="t"><thead><tr><th>{t('phase')}</th><th>{t('activation')}</th><th className="r">{t('weeks')}</th><th className="r">{t('hours')}</th><th className="r">{t('amount')}</th></tr></thead><tbody>
            {version.phases.map((p) => <tr key={p.id}>
              <td><b>{p.name}</b>{p.summary ? <div className="sub">{p.summary}</div> : null}{p.items.length ? <ul className="sub" style={{ margin: '4px 0 0 16px' }}>{p.items.map((i) => <li key={i.id}>{i.component}: {i.activities}{i.hours ? ` (${i.hours} h)` : ''}</li>)}</ul> : null}</td>
              <td>{p.activation === 'always' ? PHASE_ACTIVATION_LABELS.always : <Chip kind="warn">{PHASE_ACTIVATION_LABELS[p.activation]}</Chip>}{p.trigger_description ? <div className="sub">{p.trigger_description}</div> : null}</td>
              <td className="r nw">{p.min_weeks != null || p.max_weeks != null ? `${p.min_weeks ?? '?'}–${p.max_weeks ?? '?'}` : '—'}</td>
              <td className="r">{p.hours ?? '—'}</td>
              <td className="r nw strong">{moneyMinor(p.amount_minor, cur)}</td></tr>)}
          </tbody></table></div>}
          <div className="card-b" style={{ marginLeft: 'auto', maxWidth: 380 }}><div className="kv">
            <dt>{t('committed')}</dt><dd>{moneyMinor(version.committed_subtotal_minor, cur)}</dd>
            <dt>{t('conditional')}</dt><dd>{moneyMinor(version.conditional_subtotal_minor, cur)}</dd>
            <dt>{t('igv')}</dt><dd>{moneyMinor(version.tax_minor, cur)}</dd>
            <dt><b>{t('projectTotal')}</b></dt><dd><b>{moneyMinor(version.total_minor, cur)}</b></dd></div></div>
        </section>
        <aside className="card"><div className="card-h"><h2 className="sec">{t('data')}</h2></div><div className="card-b">
          <p>{t('statusPrefix')} <Chip kind={QUOTE_CHIP[quote.status]}>{QUOTE_STATUS_LABELS[quote.status]}</Chip></p>
          <p>{t('currencyLine', { v: quote.currency })}</p>
          {version.service_label ? <p>{t('serviceLine', { v: version.service_label })}</p> : null}
          {version.modality ? <p>{t('modalityLine', { v: version.modality })}</p> : null}
          <p>{t('ownerLine', { v: quote.owner?.name ?? '—' })}</p>
          <p>{t('createdLine', { v: fDateTime(quote.created_at) })}</p>
          <p>{t('supportPrefix')} {version.support_days_per_phase != null ? t('supportDaysAfter', { n: version.support_days_per_phase }) : '—'}{version.golive_support_months != null ? ` · ${t('supportMonthsAfter', { n: version.golive_support_months })}` : ''}</p>
          <p>{t('diagramPrefix')} {version.diagram_file_id ? <button type="button" className="btn sm" onClick={() => void openDiagram(version.diagram_file_id!)}>{t('viewDiagram')}</button> : t('noDiagram')}</p>
          {quote.rejection_reason ? <p>{t('rejectionLine', { v: quote.rejection_reason })}</p> : null}
        </div></aside>
      </div>
      <section className="card"><div className="card-h"><h2 className="sec">{t('scenarios')}</h2><span className="sub">{t('scenariosSub')}</span></div>
        {!version.scenarios.length ? <EmptyState title={t('noScenarios')} text={t('noScenariosText')} /> : <div className="tw"><table className="t"><thead><tr><th>{t('scenario')}</th><th className="r">{t('ourService')}</th><th className="r">{t('providerEstimate')}</th><th>{t('note')}</th></tr></thead><tbody>
          {version.scenarios.map((s) => <tr key={s.id}>
            <td><b>{s.name}</b>{s.is_recommended ? <> <Chip kind="ok">{t('recommended')}</Chip></> : null}{quote.accepted_scenario_id === s.id ? <> <Chip kind="info">{t('chosen')}</Chip></> : null}{s.mechanism ? <div className="sub">{s.mechanism}</div> : null}</td>
            <td className="r nw">{moneyMinor(s.service_amount.amount_minor, s.service_amount.currency)}</td>
            <td className="r nw">{s.provider_estimate_min && s.provider_estimate_max ? `${moneyMinor(s.provider_estimate_min.amount_minor, s.provider_estimate_min.currency)} – ${moneyMinor(s.provider_estimate_max.amount_minor, s.provider_estimate_max.currency)}${s.provider_period === 'monthly' ? ` ${t('perMonth')}` : s.provider_period === 'one_time' ? ` ${t('oneTimeSuffix')}` : ''}` : '—'}</td>
            <td>{s.note ?? '—'}</td></tr>)}
        </tbody></table></div>}
      </section>
      <section className="card"><div className="card-h"><h2 className="sec">{t('conditions')}</h2></div>
        {!clauseGroups.length ? <EmptyState title={t('noConditions')} text={t('noConditionsText')} /> : <div className="card-b">
          {clauseGroups.map(([k, list]) => <div key={k} style={{ marginBottom: 12 }}><h3 className="sec">{CLAUSE_KIND_LABELS[k]}</h3><ul style={{ margin: '4px 0 0 16px' }}>{list.map((c) => <li key={c.id}>{c.body}</li>)}</ul></div>)}
        </div>}
      </section>
      {quote.status === 'accepted' ? <Milestones projectId={workProjectId} currency={cur} /> : null}
    </>}
    {accepting && version ? <Modal open onClose={() => setAccepting(false)} title={t('acceptTitle')} sub={t('acceptSub')} footer={<><button className="btn" onClick={() => setAccepting(false)}>{t('cancel')}</button><button className="btn success" disabled={busy || !scenarioId} onClick={() => void act('accept')}>{t('confirmAccept')}</button></>}>
      <label className="field full">{t('scenario')}<select className="select" value={scenarioId} onChange={(e) => setScenarioId(e.target.value)}><option value="">{t('select')}</option>{version.scenarios.map((s) => <option key={s.id} value={s.id}>{s.name}{s.is_recommended ? ` ${t('recommendedSuffix')}` : ''}</option>)}</select></label>
    </Modal> : null}
    {editing ? <ProjectForm quote={quote} onClose={() => setEditing(false)} onSaved={() => { setEditing(false); setReload((n) => n + 1); }} /> : null}
  </>;
}

function Milestones({ projectId, currency }: { projectId: string | null; currency: Currency }) {
  const { t } = useTranslation(NS);
  const { toast } = useApp();
  const can = useCan();
  const [reload, setReload] = useState(0);
  const [busy, setBusy] = useState(false);
  const [dialog, setDialog] = useState<{ kind: 'activate' | 'skip' | 'accept'; m: WorkMilestone } | null>(null);
  const [reason, setReason] = useState('');
  const [acta, setActa] = useState<File | null>(null);
  const res = useLoad(() => (projectId ? hub.work.milestones.list(projectId, { sort: 'sort_order' }) : Promise.resolve(null)), [projectId, reload]);
  const canUpdate = can('work.work_milestone.update');
  const canAccept = can('work.work_milestone.accept');
  const close = () => { setDialog(null); setReason(''); setActa(null); };
  const run = async (fn: () => Promise<unknown>, okMsg: string) => {
    setBusy(true);
    try { await fn(); toast(okMsg, ''); close(); setReload((n) => n + 1); }
    catch (e) { toast(isProblem(e) && e.status === 422 ? t('fieldsCheck') : t('milestoneFailed'), errorText(e), 'err'); if (isProblem(e) && e.status === 409) setReload((n) => n + 1); }
    finally { setBusy(false); }
  };
  const submitDialog = () => {
    if (!dialog) return;
    const { kind, m } = dialog;
    if (kind === 'activate') return run(() => hub.work.milestones.activate(m.id, { reason: reason.trim() || null, version: m.version }), t('msActivated'));
    if (kind === 'skip') return run(() => hub.work.milestones.skip(m.id, { reason: reason.trim(), version: m.version }), t('msSkipped'));
    if (!acta) return;
    return run(async () => { const f = await hub.files.upload(acta, { visibility: 'internal' }); await hub.work.milestones.accept(m.id, { acceptance_file_id: f.id, version: m.version }); }, t('msAccepted'));
  };
  const needsReason = dialog?.kind === 'skip' || (dialog?.kind === 'activate' && dialog.m.activation !== 'always');
  return <section className="card"><div className="card-h"><h2 className="sec">{t('milestones')}</h2><span className="sub">{t('milestonesSub')}</span></div>
    {!projectId ? <EmptyState title={t('msUnavailable')} text={t('msUnavailableText')} />
      : res.error ? <div className="card-b"><Note kind="warn" role="alert">{t('msLoadError')} {errorText(res.error)} <button className="btn sm" onClick={res.reload}>{t('retry')}</button></Note></div>
      : res.loading && !res.data ? <Skeleton variant="table" rows={3} />
      : !res.data?.data.length ? <EmptyState title={t('noMilestones')} text={t('noMilestonesText')} />
      : <div className="tw"><table className="t"><thead><tr><th>{t('milestone')}</th><th>{t('activation')}</th><th>{t('status')}</th><th className="r">{t('amount')}</th><th>{t('billing')}</th><th /></tr></thead><tbody>
        {res.data.data.map((m) => <tr key={m.id}>
          <td><b>{m.name}</b>{m.skipped_reason ? <div className="sub">{t('skippedLine', { v: m.skipped_reason })}</div> : null}{m.activation_reason ? <div className="sub">{t('reasonLine', { v: m.activation_reason })}</div> : null}</td>
          <td>{PHASE_ACTIVATION_LABELS[m.activation]}</td>
          <td><Chip kind={MILESTONE_CHIP[m.status]}>{MILESTONE_STATUS_LABELS[m.status]}</Chip></td>
          <td className="r nw">{m.amount ? moneyMinor(m.amount.amount_minor, m.amount.currency ?? currency) : '—'}</td>
          <td>{m.invoice_id ? <Chip kind="ok">{t('invoiced')}</Chip> : m.status === 'accepted' ? <Chip kind="warn">{t('toInvoice')}</Chip> : <span className="sub">{t('invoicedOnAccept')}</span>}{m.support_until ? <div className="sub">{t('supportUntil', { date: fDate(m.support_until) })}</div> : null}</td>
          <td className="r nw">{canUpdate || canAccept ? <>
            {m.status === 'pending' && canUpdate ? <button className="btn sm" disabled={busy} onClick={() => setDialog({ kind: 'activate', m })}>{t('activate')}</button> : null}
            {m.status === 'active' && canUpdate ? <button className="btn sm" disabled={busy} onClick={() => void run(() => hub.work.milestones.deliver(m.id, { version: m.version }), t('msDelivered'))}>{t('deliver')}</button> : null}
            {m.status === 'delivered' && canAccept ? <button className="btn sm success" disabled={busy} onClick={() => setDialog({ kind: 'accept', m })}>{t('acceptWithCert')}</button> : null}
            {(m.status === 'pending' || m.status === 'active') && canUpdate ? <button className="btn sm" disabled={busy} onClick={() => setDialog({ kind: 'skip', m })}>{t('skip')}</button> : null}</> : null}</td></tr>)}
      </tbody></table></div>}
    {dialog ? <Modal open onClose={close} title={dialog.kind === 'activate' ? t('activateTitle') : dialog.kind === 'skip' ? t('skipTitle') : t('acceptMsTitle')} sub={dialog.m.name}
      footer={<><button className="btn" onClick={close}>{t('cancel')}</button><button className="btn primary" disabled={busy || (dialog.kind === 'skip' && !reason.trim()) || (dialog.kind === 'activate' && needsReason && !reason.trim()) || (dialog.kind === 'accept' && !acta)} onClick={() => void submitDialog()}>{busy ? t('saving') : t('confirm')}</button></>}>
      {needsReason ? <label className="field full">{dialog.kind === 'skip' ? t('skipReason') : t('activationReason')}<textarea className="input" rows={3} value={reason} onChange={(e) => setReason(e.target.value)} /></label> : null}
      {dialog.kind === 'accept' ? <label className="field full">{t('signedCert')}<input className="input" type="file" onChange={(e) => setActa(e.target.files?.[0] ?? null)} /></label> : null}
    </Modal> : null}
  </section>;
}

interface PhaseDraft { name: string; summary: string; min_weeks: string; max_weeks: string; hours: string; amount: string; activation: PhaseActivation; trigger_description: string; items: { component: string; activities: string; hours: string }[] }
interface ScenarioDraft { name: string; mechanism: string; amount: string; est_min: string; est_max: string; period: ScenarioPeriod | ''; note: string; is_recommended: boolean }
const emptyPhase = (): PhaseDraft => ({ name: '', summary: '', min_weeks: '', max_weeks: '', hours: '', amount: '', activation: 'always', trigger_description: '', items: [] });
const emptyScenario = (): ScenarioDraft => ({ name: '', mechanism: '', amount: '', est_min: '', est_max: '', period: '', note: '', is_recommended: false });

function ProjectForm({ quote, onClose, onSaved }: { quote?: ProjectQuote; onClose: () => void; onSaved: (q: ProjectQuote) => void }) {
  const { t } = useTranslation(NS);
  const { toast } = useApp();
  const { brands } = useLookups();
  const v = quote?.current_version_data;
  const [leads, setLeads] = useState<Lead[]>([]);
  const [library, setLibrary] = useState<ProposalClause[]>([]);
  const [brand, setBrand] = useState(quote?.brand_id ?? '');
  const [partyType, setPartyType] = useState(quote?.customer_id ? 'customer' : 'lead');
  const [party, setParty] = useState(quote?.customer_id ?? quote?.lead_id ?? '');
  const [currency, setCurrency] = useState<Currency>(quote?.currency ?? 'PEN');
  const [validUntil, setValidUntil] = useState(quote?.valid_until ?? '');
  const [projectName, setProjectName] = useState(v?.project_name ?? '');
  const [modality, setModality] = useState(v?.modality ?? '');
  const [serviceLabel, setServiceLabel] = useState(v?.service_label ?? '');
  const [supportDays, setSupportDays] = useState(v?.support_days_per_phase != null ? String(v.support_days_per_phase) : '');
  const [supportMonths, setSupportMonths] = useState(v?.golive_support_months != null ? String(v.golive_support_months) : '');
  const [changeNote, setChangeNote] = useState('');
  const [phases, setPhases] = useState<PhaseDraft[]>(v?.phases.map((p) => ({ name: p.name, summary: p.summary ?? '', min_weeks: p.min_weeks != null ? String(p.min_weeks) : '', max_weeks: p.max_weeks != null ? String(p.max_weeks) : '', hours: p.hours ?? '', amount: fromMinor(p.amount_minor), activation: p.activation, trigger_description: p.trigger_description ?? '', items: p.items.map((i) => ({ component: i.component, activities: i.activities, hours: i.hours ?? '' })) })) ?? [emptyPhase()]);
  const [scenarios, setScenarios] = useState<ScenarioDraft[]>(v?.scenarios.map((s) => ({ name: s.name, mechanism: s.mechanism ?? '', amount: fromMinor(s.service_amount.amount_minor), est_min: fromMinor(s.provider_estimate_min?.amount_minor), est_max: fromMinor(s.provider_estimate_max?.amount_minor), period: s.provider_period ?? '', note: s.note ?? '', is_recommended: s.is_recommended })) ?? []);
  const [clauses, setClauses] = useState<QuoteClauseInput[]>(v?.clauses.map((c) => ({ kind: c.kind, body: c.body, proposal_clause_id: c.proposal_clause_id })) ?? []);
  const [diagramMode, setDiagramMode] = useState<'keep' | 'architecture' | 'upload'>('keep');
  const [diagramFile, setDiagramFile] = useState<File | null>(null);
  const [pick, setPick] = useState('');
  const [busy, setBusy] = useState(false);
  const [message, setMessage] = useState('');
  useEffect(() => { hub.sales.leads.list({ size: 100, sort: '-created_at' }).then((page) => setLeads(page.data)).catch(() => undefined); }, []);
  useEffect(() => { hub.sales.proposalClauses.list({ size: 100, filter: { is_active: true } }).then((page) => setLibrary(page.data)).catch(() => undefined); }, []);
  const total = phases.reduce((sum, p) => sum + toMinor(p.amount), 0);
  const setPhase = (i: number, patch: Partial<PhaseDraft>) => setPhases((prev) => prev.map((p, k) => (k === i ? { ...p, ...patch } : p)));
  const setScenario = (i: number, patch: Partial<ScenarioDraft>) => setScenarios((prev) => prev.map((s, k) => (k === i ? { ...s, ...patch } : s)));
  const setClause = (i: number, patch: Partial<QuoteClauseInput>) => setClauses((prev) => prev.map((c, k) => (k === i ? { ...c, ...patch } : c)));

  const submit = async (event: FormEvent) => {
    event.preventDefault(); setMessage('');
    if (!brand || !party || !projectName.trim() || !phases.length || phases.some((p) => !p.name.trim() || (p.activation === 'on_trigger' && !p.trigger_description.trim()) || p.items.some((i) => !i.component.trim() || !i.activities.trim()))
      || scenarios.some((s) => !s.name.trim()) || clauses.some((c) => !c.body.trim())) { setMessage(t('formError')); return; }
    if (diagramMode === 'upload' && !diagramFile) { setMessage(t('chooseDiagram')); return; }
    const phasesIn: QuotePhaseInput[] = phases.map((p) => ({ name: p.name.trim(), summary: p.summary.trim() || null, min_weeks: numOrNull(p.min_weeks), max_weeks: numOrNull(p.max_weeks), hours: numOrNull(p.hours), amount_minor: toMinor(p.amount), activation: p.activation, trigger_description: p.activation === 'on_trigger' ? p.trigger_description.trim() : null, items: p.items.map((i) => ({ component: i.component.trim(), activities: i.activities.trim(), hours: numOrNull(i.hours) })) }));
    const scenariosIn: QuoteScenarioInput[] = scenarios.map((s, idx) => {
      const hasEst = s.est_min.trim() !== '' && s.est_max.trim() !== '';
      return { name: s.name.trim(), mechanism: s.mechanism.trim() || null, service_amount: { amount_minor: toMinor(s.amount), currency }, provider_estimate_min: hasEst ? { amount_minor: toMinor(s.est_min), currency } : null, provider_estimate_max: hasEst ? { amount_minor: toMinor(s.est_max), currency } : null, provider_period: hasEst && s.period ? s.period : null, note: s.note.trim() || null, is_recommended: s.is_recommended, sort_order: idx };
    });
    const input: ProjectQuoteInput = {
      brand_id: brand, currency, valid_until: validUntil || null, project_name: projectName.trim(), modality: modality.trim() || null, service_label: serviceLabel.trim() || null,
      ...(partyType === 'customer' ? { customer_id: party, lead_id: null } : { lead_id: party, customer_id: null }),
      phases: phasesIn, scenarios: scenariosIn, clauses: clauses.map((c, idx) => ({ ...c, body: c.body.trim(), sort_order: idx })),
      support_days_per_phase: numOrNull(supportDays), golive_support_months: numOrNull(supportMonths),
    };
    setBusy(true);
    try {
      const saved = quote ? await projectsApi.update(quote.id, quote.version, { ...input, change_note: changeNote || null }) : await projectsApi.create(input);
      if (diagramMode !== 'keep') {
        try {
          if (diagramMode === 'architecture') await projectsApi.setDiagram(saved.id, { source: 'architecture' });
          else { const f = await hub.files.upload(diagramFile!, { visibility: 'internal' }); await projectsApi.setDiagram(saved.id, { source: 'upload', file_id: f.id }); }
        } catch (e) { toast(t('diagramAttachFailed'), errorText(e), 'warn'); }
      }
      toast(quote ? t('versionSaved') : t('proposalCreated'), saved.number);
      onSaved(saved);
    } catch (e) { if (isProblem(e) && e.status === 409) setMessage(t('reloadRecord', { error: errorText(e) })); else if (isProblem(e) && e.status === 422) setMessage(t('checkFieldsError', { error: errorText(e) })); else setMessage(errorText(e)); }
    finally { setBusy(false); }
  };

  return <Modal open wide onClose={onClose} title={quote ? t('editDraft') : t('newTitle')} sub={t('formSub')} bare>
    <form className="modal-b" onSubmit={(e) => void submit(e)}>
      <div className="grid g-2">
        <label className="field">{t('brand')}<select className="select" value={brand} onChange={(e) => setBrand(e.target.value)}><option value="">{t('select')}</option>{brands.map((b) => <option key={b.id} value={b.id}>{b.name}</option>)}</select></label>
        <label className="field">{t('currency')}<select className="select" value={currency} onChange={(e) => setCurrency(e.target.value as Currency)}><option value="PEN">{t('currencyPen')}</option><option value="USD">{t('currencyUsd')}</option></select></label>
        <label className="field">{t('contactType')}<select className="select" value={partyType} onChange={(e) => { setPartyType(e.target.value); setParty(''); }}><option value="customer">{t('customer')}</option><option value="lead">{t('lead')}</option></select></label>
        {partyType === 'customer' ? <CustomerSearch value={party} onChange={(id) => setParty(id ?? '')} /> : <label className="field">{t('lead')}<select className="select" value={party} onChange={(e) => setParty(e.target.value)}><option value="">{t('select')}</option>{leads.map((l) => <option key={l.id} value={l.id}>{l.name}</option>)}</select></label>}
        <label className="field">{t('projectName')}<input className="input" value={projectName} onChange={(e) => setProjectName(e.target.value)} /></label>
        <label className="field">{t('modality')}<input className="input" value={modality} onChange={(e) => setModality(e.target.value)} placeholder={t('modalityPh')} /></label>
        <label className="field">{t('serviceType')}<input className="input" value={serviceLabel} onChange={(e) => setServiceLabel(e.target.value)} placeholder={t('serviceTypePh')} /></label>
        <label className="field">{t('validUntil')}<input className="input" type="date" value={validUntil?.slice(0, 10) ?? ''} onChange={(e) => setValidUntil(e.target.value || '')} /></label>
        <label className="field">{t('supportDays')}<input className="input" type="number" min="0" value={supportDays} onChange={(e) => setSupportDays(e.target.value)} /></label>
        <label className="field">{t('supportMonths')}<input className="input" type="number" min="0" value={supportMonths} onChange={(e) => setSupportMonths(e.target.value)} /></label>
        {quote ? <label className="field">{t('changeNote')}<input className="input" value={changeNote} onChange={(e) => setChangeNote(e.target.value)} /></label> : null}
      </div>

      <h3 className="sec" style={{ marginTop: 16 }}>{t('phases')}</h3>
      {phases.map((p, i) => <div className="grid g-2 card" style={{ padding: 12, marginBottom: 8 }} key={i}>
        <label className="field">{t('phaseName')}<input className="input" value={p.name} onChange={(e) => setPhase(i, { name: e.target.value })} /></label>
        <label className="field">{t('summary')}<input className="input" value={p.summary} onChange={(e) => setPhase(i, { summary: e.target.value })} /></label>
        <label className="field">{t('minWeeks')}<input className="input" type="number" min="0" value={p.min_weeks} onChange={(e) => setPhase(i, { min_weeks: e.target.value })} /></label>
        <label className="field">{t('maxWeeks')}<input className="input" type="number" min="0" value={p.max_weeks} onChange={(e) => setPhase(i, { max_weeks: e.target.value })} /></label>
        <label className="field">{t('hours')}<input className="input" type="number" min="0" step="0.01" value={p.hours} onChange={(e) => setPhase(i, { hours: e.target.value })} /></label>
        <label className="field">{t('amountCur', { currency })}<input className="input" type="number" min="0" step="0.01" value={p.amount} onChange={(e) => setPhase(i, { amount: e.target.value })} /></label>
        <label className="field">{t('activation')}<select className="select" value={p.activation} onChange={(e) => setPhase(i, { activation: e.target.value as PhaseActivation })}>{ACTIVATIONS.map((a) => <option key={a} value={a}>{PHASE_ACTIVATION_LABELS[a]}</option>)}</select></label>
        {p.activation === 'on_trigger' ? <label className="field">{t('trigger')}<input className="input" value={p.trigger_description} onChange={(e) => setPhase(i, { trigger_description: e.target.value })} /></label> : null}
        <div className="full" style={{ gridColumn: '1 / -1' }}>
          {p.items.map((it, k) => <div className="grid g-2" key={k} style={{ marginBottom: 6 }}>
            <label className="field">{t('component')}<input className="input" value={it.component} onChange={(e) => setPhase(i, { items: p.items.map((x, y) => (y === k ? { ...x, component: e.target.value } : x)) })} /></label>
            <label className="field">{t('activities')}<input className="input" value={it.activities} onChange={(e) => setPhase(i, { items: p.items.map((x, y) => (y === k ? { ...x, activities: e.target.value } : x)) })} /></label>
            <label className="field">{t('hours')}<input className="input" type="number" min="0" step="0.01" value={it.hours} onChange={(e) => setPhase(i, { items: p.items.map((x, y) => (y === k ? { ...x, hours: e.target.value } : x)) })} /></label>
            <button className="btn sm" type="button" onClick={() => setPhase(i, { items: p.items.filter((_, y) => y !== k) })}>{t('removeComponent')}</button>
          </div>)}
          <button className="btn sm" type="button" onClick={() => setPhase(i, { items: [...p.items, { component: '', activities: '', hours: '' }] })}><Icon name="plus" size="sm" />{t('addComponent')}</button>{' '}
          <button className="btn sm" type="button" disabled={phases.length < 2} onClick={() => setPhases((prev) => prev.filter((_, k) => k !== i))}>{t('removePhase')}</button>
        </div>
      </div>)}
      <button className="btn sm" type="button" onClick={() => setPhases((prev) => [...prev, emptyPhase()])}><Icon name="plus" size="sm" />{t('addPhase')}</button>
      <p className="strong" style={{ marginTop: 8 }}>{t('totalLine', { v: moneyMinor(total, currency) })} <span className="sub">{t('sumOfPhases')}</span></p>

      <h3 className="sec" style={{ marginTop: 16 }}>{t('scenarios')}</h3>
      <p className="sub">{t('scenariosHelp')}</p>
      {scenarios.map((s, i) => <div className="grid g-2 card" style={{ padding: 12, marginBottom: 8 }} key={i}>
        <label className="field">{t('name')}<input className="input" value={s.name} onChange={(e) => setScenario(i, { name: e.target.value })} /></label>
        <label className="field">{t('mechanism')}<input className="input" value={s.mechanism} onChange={(e) => setScenario(i, { mechanism: e.target.value })} /></label>
        <label className="field">{t('serviceAmount', { currency })}<input className="input" type="number" min="0" step="0.01" value={s.amount} onChange={(e) => setScenario(i, { amount: e.target.value })} /></label>
        <label className="field">{t('estMin')}<input className="input" type="number" min="0" step="0.01" value={s.est_min} onChange={(e) => setScenario(i, { est_min: e.target.value })} /></label>
        <label className="field">{t('estMax')}<input className="input" type="number" min="0" step="0.01" value={s.est_max} onChange={(e) => setScenario(i, { est_max: e.target.value })} /></label>
        <label className="field">{t('period')}<select className="select" value={s.period} onChange={(e) => setScenario(i, { period: e.target.value as ScenarioPeriod | '' })}><option value="">—</option><option value="monthly">{t('monthly')}</option><option value="one_time">{t('oneTime')}</option></select></label>
        <label className="field">{t('note')}<input className="input" value={s.note} onChange={(e) => setScenario(i, { note: e.target.value })} /></label>
        <label className="field"><span>{t('recommended')}</span><input type="checkbox" checked={s.is_recommended} onChange={(e) => setScenarios((prev) => prev.map((x, k) => ({ ...x, is_recommended: k === i ? e.target.checked : e.target.checked ? false : x.is_recommended })))} /></label>
        <button className="btn sm" type="button" onClick={() => setScenarios((prev) => prev.filter((_, k) => k !== i))}>{t('removeScenario')}</button>
      </div>)}
      <button className="btn sm" type="button" onClick={() => setScenarios((prev) => [...prev, emptyScenario()])}><Icon name="plus" size="sm" />{t('addScenario')}</button>

      <h3 className="sec" style={{ marginTop: 16 }}>{t('conditions')}</h3>
      {clauses.map((c, i) => <div className="grid g-2 card" style={{ padding: 12, marginBottom: 8 }} key={i}>
        <label className="field">{t('type')}<select className="select" value={c.kind} onChange={(e) => setClause(i, { kind: e.target.value as ClauseKind })}>{KINDS.map((k) => <option key={k} value={k}>{CLAUSE_KIND_LABELS[k]}</option>)}</select></label>
        <label className="field">{t('text')}<textarea className="input" rows={2} value={c.body} onChange={(e) => setClause(i, { body: e.target.value })} /></label>
        <button className="btn sm" type="button" onClick={() => setClauses((prev) => prev.filter((_, k) => k !== i))}>{t('removeCondition')}</button>
      </div>)}
      <div style={{ display: 'flex', gap: 8, flexWrap: 'wrap', alignItems: 'end' }}>
        <button className="btn sm" type="button" onClick={() => setClauses((prev) => [...prev, { kind: 'includes', body: '' }])}><Icon name="plus" size="sm" />{t('addCondition')}</button>
        {library.length ? <><label className="field" style={{ margin: 0 }}>{t('fromLibrary')}<select className="select" value={pick} onChange={(e) => setPick(e.target.value)}><option value="">{t('select')}</option>{library.map((l) => <option key={l.id} value={l.id}>{CLAUSE_KIND_LABELS[l.kind]}: {l.title ?? l.body.slice(0, 50)}</option>)}</select></label>
          <button className="btn sm" type="button" disabled={!pick} onClick={() => { const l = library.find((x) => x.id === pick); if (l) setClauses((prev) => [...prev, { kind: l.kind, body: l.body, proposal_clause_id: l.id }]); setPick(''); }}>{t('insert')}</button></> : null}
      </div>

      <h3 className="sec" style={{ marginTop: 16 }}>{t('diagram')}</h3>
      <div className="grid g-2">
        <label className="field">{t('proposalDiagram')}<select className="select" value={diagramMode} onChange={(e) => setDiagramMode(e.target.value as typeof diagramMode)}><option value="keep">{v?.diagram_file_id ? t('keepDiagram') : t('noDiagram')}</option><option value="architecture">{t('fromArchitecture')}</option><option value="upload">{t('uploadFile')}</option></select></label>
        {diagramMode === 'upload' ? <label className="field">{t('file')}<input className="input" type="file" accept="image/*,application/pdf" onChange={(e) => setDiagramFile(e.target.files?.[0] ?? null)} /></label> : null}
      </div>

      <div className="err" role="alert">{message}</div>
      <div className="modal-f"><button type="button" className="btn" onClick={onClose}>{t('cancel')}</button><button type="submit" className="btn primary" disabled={busy}>{busy ? t('saving') : quote ? t('saveVersion') : t('createProposal')}</button></div>
    </form>
  </Modal>;
}
