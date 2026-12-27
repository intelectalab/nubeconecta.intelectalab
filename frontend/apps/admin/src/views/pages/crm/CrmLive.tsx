/**
 * CRM conectado a la API (/api/v1/admin/leads, M-SAL): tablero por etapas
 * (arrastrar entre columnas o «Mover a…») y lista con filtros, panel de detalle
 * con datos, origen, actividades e historial, y las acciones ganar (convertir en
 * cliente), perder (motivo obligatorio), asignar responsable y registrar actividad.
 * El modo demo (VITE_DEMO=1) sigue en CrmView con datos de ejemplo.
 */
import { useEffect, useMemo, useRef, useState, type DragEvent } from 'react';
import { useTranslation } from 'react-i18next';
import i18n from '../../../i18n';
import { isProblem, LEAD_ACTIVITY_LABELS, LEAD_STATUS_LABELS, type Lead, type LeadActivityType, type LeadBoardColumn, type LeadDetail, type LeadStatus, type PipelineStage } from '@hub/api';
import { useApp } from '../../../app/context';
import type { ViewProps } from '../../../app/routes';
import { useViewState } from '../../../app/storage';
import { parseFilterParam } from '../../../app/filterParam';
import { hub } from '../../../auth/client';
import { DataTable, type Column } from '../../../components/DataTable';
import { Icon } from '../../../components/Icon';
import { Sheet } from '../../../components/Modal';
import { Chip, EmptyState, Kv, Note, PageHead, SearchBox, Select, Seg, StatLine, Toolbar, type ChipKind } from '../../../components/ui';
import { errorText, fDate, fDateTime, isUuid, moneyMinor, useCan, useLoad } from '../clientes/shared';

// Textos propios de la vista, co-ubicados en su espacio de nombres.
const NS = 'crm-live';
i18n.addResourceBundle('es', NS, {
  stOpen: 'Abiertos',
  stAll: 'Todos',
  stWon: 'Ganados',
  stLost: 'Perdidos',
  utm_source: 'Fuente',
  utm_medium: 'Medio',
  utm_campaign: 'Campaña',
  utm_term: 'Término',
  utm_content: 'Contenido',
  src_board_drag: 'tablero',
  src_form: 'formulario',
  src_created: 'alta',
  src_conversion: 'conversión',
  src_automation: 'automatización',
  src_api: 'API',
  actionFailed: 'No se pudo completar la acción',
  loseTitle: 'Marcar como perdido',
  reason: 'Motivo',
  reasonPh: 'Por qué se perdió (precio, eligió a otro proveedor, sin respuesta…)',
  markLost: 'Marcar perdido',
  reasonRequired: 'El motivo es obligatorio.',
  leadLost: 'Prospecto perdido',
  convertTitle: 'Ganar y convertir en cliente',
  convertNote: 'Se crea el cliente con su contacto principal. Si el correo o el documento ya pertenecen a un cliente, se vincula en lugar de duplicar. No se da acceso al portal: se otorga a mano desde la ficha del contacto.',
  convertNoteShort: 'Se crea el cliente con su contacto principal; si el correo o el documento ya son de un cliente, se vincula. No se da acceso al portal: se otorga desde la ficha del contacto.',
  taxType: 'Tipo de documento (opcional)',
  noDoc: 'Sin documento',
  taxRuc: 'RUC',
  taxDni: 'DNI',
  taxCe: 'Carné de extranjería',
  taxPassport: 'Pasaporte',
  taxNumber: 'Número de documento',
  convertSubmit: 'Ganar y crear cliente',
  taxNumberRequired: 'Indique el número de documento.',
  leadWon: 'Prospecto ganado',
  leadWonSub: '{{company}} · cliente creado o vinculado',
  leadWonReady: 'Prospecto ganado: cliente listo',
  movedTo: 'Movido a «{{stage}}»',
  newLead: 'Nuevo prospecto',
  contact: 'Contacto',
  company: 'Empresa',
  email: 'Correo',
  phone: 'Teléfono',
  brand: 'Marca',
  sourceChannel: 'Canal de origen',
  estValue: 'Valor estimado',
  currency: 'Moneda',
  owner: 'Responsable',
  unassigned: 'Sin asignar',
  createLead: 'Crear prospecto',
  pickBrand: 'Elija la marca.',
  leadCreated: 'Prospecto creado',
  kbHelp: 'Arrastre las tarjetas entre etapas o use el selector «Mover a…» de cada tarjeta. Al soltar en «Ganado» se convierte en cliente; en «Perdido» se pide el motivo.',
  columnAria: '{{name}}: {{n}} prospectos',
  cardAria: '{{company}}, {{value}}, etapa {{stage}}',
  moveAria: 'Mover {{company}} a…',
  dropWon: 'Suelte aquí para ganar',
  dropLost: 'Suelte aquí para perder',
  noLeads: 'Sin prospectos',
  colCode: 'Código',
  colLead: 'Prospecto',
  colStage: 'Etapa',
  colChannel: 'Canal',
  colValue: 'Valor',
  colNext: 'Próx. seguimiento',
  colCustomer: 'Cliente',
  listError: 'No se pudo cargar la lista:',
  boardError: 'No se pudo cargar el tablero:',
  retry: 'Reintentar',
  noMatch: 'Ningún prospecto coincide con los filtros.',
  leads: 'Prospectos',
  prev: 'Anterior',
  next: 'Siguiente',
  crumbSales: 'Comercial',
  title: 'Embudo de ventas',
  sub: 'Prospectos del embudo comercial: desde la solicitud web hasta el cliente.',
  openLeads: 'Prospectos abiertos',
  openPipelineCur: 'Embudo abierto ({{cur}})',
  openPipeline: 'Embudo abierto',
  wonMonth: 'Ganados (mes)',
  closeRate: 'Tasa de cierre',
  followupsToday: 'Seguimientos hoy',
  pipeline: 'Embudo',
  view: 'Vista',
  board: 'Tablero',
  list: 'Lista',
  loading: 'Cargando…',
  countLeads: '{{n}} prospectos',
  search: 'Buscar prospectos',
  searchPh: 'Nombre, correo o empresa',
  status: 'Estado',
  allStages: 'Todas las etapas',
  allChannels: 'Todos los canales',
  allOwners: 'Todos los responsables',
  editLead: 'Editar prospecto',
  nextFollowUp: 'Próximo seguimiento',
  save: 'Guardar',
  leadUpdated: 'Prospecto actualizado',
  logActivity: 'Registrar actividad',
  type: 'Tipo',
  subject: 'Asunto',
  detail: 'Detalle',
  dueDate: 'Fecha de seguimiento (solo seguimientos)',
  register: 'Registrar',
  dueRequired: 'Indique la fecha del seguimiento.',
  subjectRequired: 'Escriba un asunto o un detalle.',
  activityLogged: 'Actividad registrada',
  edit: 'Editar',
  viewCustomer: 'Ver cliente {{code}}',
  notFound: 'Prospecto no encontrado.',
  ownerAssigned: 'Responsable asignado',
  stageUpdated: 'Etapa actualizada',
  lostReason: 'Motivo de pérdida',
  converted: 'Convertido',
  origin: 'Origen',
  page: 'Página',
  form: 'Formulario',
  consent: 'Consentimiento comercial',
  yes: 'Sí',
  no: 'No',
  activities: 'Actividades',
  dueFor: 'para el {{date}}',
  followReopened: 'Seguimiento reabierto',
  followDone: 'Seguimiento completado',
  reopen: 'Reabrir',
  markDone: 'Marcar hecho',
  done: 'Hecho',
  pending: 'Pendiente',
  noActivities: 'Sin actividades todavía.',
  stageHistory: 'Historial de etapas',
}, true, true);
i18n.addResourceBundle('en', NS, {
  stOpen: 'Open',
  stAll: 'All',
  stWon: 'Won',
  stLost: 'Lost',
  utm_source: 'Source',
  utm_medium: 'Medium',
  utm_campaign: 'Campaign',
  utm_term: 'Term',
  utm_content: 'Content',
  src_board_drag: 'board',
  src_form: 'form',
  src_created: 'creation',
  src_conversion: 'conversion',
  src_automation: 'automation',
  src_api: 'API',
  actionFailed: 'The action could not be completed',
  loseTitle: 'Mark as lost',
  reason: 'Reason',
  reasonPh: 'Why it was lost (price, chose another provider, no response…)',
  markLost: 'Mark as lost',
  reasonRequired: 'A reason is required.',
  leadLost: 'Lead lost',
  convertTitle: 'Win and convert to customer',
  convertNote: 'The customer is created with its primary contact. If the email or document already belongs to a customer, it is linked instead of duplicated. Portal access is not granted: it is given manually from the contact record.',
  convertNoteShort: 'The customer is created with its primary contact; if the email or document already belongs to a customer, it is linked. Portal access is not granted: it is given from the contact record.',
  taxType: 'Document type (optional)',
  noDoc: 'No document',
  taxRuc: 'RUC',
  taxDni: 'DNI',
  taxCe: 'Foreign ID card',
  taxPassport: 'Passport',
  taxNumber: 'Document number',
  convertSubmit: 'Win and create customer',
  taxNumberRequired: 'Enter the document number.',
  leadWon: 'Lead won',
  leadWonSub: '{{company}} · customer created or linked',
  leadWonReady: 'Lead won: customer ready',
  movedTo: 'Moved to “{{stage}}”',
  newLead: 'New lead',
  contact: 'Contact',
  company: 'Company',
  email: 'Email',
  phone: 'Phone',
  brand: 'Brand',
  sourceChannel: 'Source channel',
  estValue: 'Estimated value',
  currency: 'Currency',
  owner: 'Owner',
  unassigned: 'Unassigned',
  createLead: 'Create lead',
  pickBrand: 'Choose a brand.',
  leadCreated: 'Lead created',
  kbHelp: 'Drag cards between stages or use the “Move to…” selector on each card. Dropping on “Won” converts to a customer; dropping on “Lost” asks for the reason.',
  columnAria: '{{name}}: {{n}} leads',
  cardAria: '{{company}}, {{value}}, stage {{stage}}',
  moveAria: 'Move {{company}} to…',
  dropWon: 'Drop here to win',
  dropLost: 'Drop here to lose',
  noLeads: 'No leads',
  colCode: 'Code',
  colLead: 'Lead',
  colStage: 'Stage',
  colChannel: 'Channel',
  colValue: 'Value',
  colNext: 'Next follow-up',
  colCustomer: 'Customer',
  listError: 'Could not load the list:',
  boardError: 'Could not load the board:',
  retry: 'Retry',
  noMatch: 'No leads match the filters.',
  leads: 'Leads',
  prev: 'Previous',
  next: 'Next',
  crumbSales: 'Sales',
  title: 'Sales pipeline',
  sub: 'Sales pipeline leads: from the web request to the customer.',
  openLeads: 'Open leads',
  openPipelineCur: 'Open pipeline ({{cur}})',
  openPipeline: 'Open pipeline',
  wonMonth: 'Won (month)',
  closeRate: 'Close rate',
  followupsToday: 'Follow-ups today',
  pipeline: 'Pipeline',
  view: 'View',
  board: 'Board',
  list: 'List',
  loading: 'Loading…',
  countLeads: '{{n}} leads',
  search: 'Search leads',
  searchPh: 'Name, email or company',
  status: 'Status',
  allStages: 'All stages',
  allChannels: 'All channels',
  allOwners: 'All owners',
  editLead: 'Edit lead',
  nextFollowUp: 'Next follow-up',
  save: 'Save',
  leadUpdated: 'Lead updated',
  logActivity: 'Log activity',
  type: 'Type',
  subject: 'Subject',
  detail: 'Details',
  dueDate: 'Follow-up date (follow-ups only)',
  register: 'Log',
  dueRequired: 'Enter the follow-up date.',
  subjectRequired: 'Enter a subject or details.',
  activityLogged: 'Activity logged',
  edit: 'Edit',
  viewCustomer: 'View customer {{code}}',
  notFound: 'Lead not found.',
  ownerAssigned: 'Owner assigned',
  stageUpdated: 'Stage updated',
  lostReason: 'Loss reason',
  converted: 'Converted',
  origin: 'Source',
  page: 'Page',
  form: 'Form',
  consent: 'Marketing consent',
  yes: 'Yes',
  no: 'No',
  activities: 'Activities',
  dueFor: 'due {{date}}',
  followReopened: 'Follow-up reopened',
  followDone: 'Follow-up completed',
  reopen: 'Reopen',
  markDone: 'Mark done',
  done: 'Done',
  pending: 'Pending',
  noActivities: 'No activities yet.',
  stageHistory: 'Stage history',
}, true, true);

const api = hub.sales.leads;
const PER = 25;

const STATUS_CHIP: Record<LeadStatus, ChipKind> = { open: 'info', won: 'ok', lost: 'danger' };
const statusFilter = (t: (k: string) => string): [string, string][] => [
  ['open', t('stOpen')],
  ['', t('stAll')],
  ['won', t('stWon')],
  ['lost', t('stLost')],
];
const UTM_KEYS = ['source', 'medium', 'campaign', 'term', 'content'];
const SOURCES = ['board_drag', 'form', 'created', 'conversion', 'automation', 'api'];

const money = (l: Pick<Lead, 'estimated_amount_minor' | 'currency'>) => (l.estimated_amount_minor != null && l.currency ? moneyMinor(l.estimated_amount_minor, l.currency) : '—');
const company = (l: Lead) => l.company_name || l.name;

export default function CrmLive({ param }: ViewProps) {
  const { t } = useTranslation(NS);
  const { toast, dialogs, dataVersion, href } = useApp();
  const can = useCan();
  const canUpdate = can('sales.lead.update');
  const canCreate = can('sales.lead.create');
  const [view, setView] = useViewState<'kanban' | 'lista'>('crm.live.view', 'kanban');
  const [q, setQ] = useViewState('crm.live.q', '');
  const [status, setStatus] = useViewState('crm.live.st', 'open');
  const [stageF, setStageF] = useViewState('crm.live.stage', '');
  const [channelF, setChannelF] = useViewState('crm.live.ch', '');
  const [ownerF, setOwnerF] = useViewState('crm.live.ow', '');
  const [cursor, setCursor] = useState<string | null>(null);
  const [openId, setOpenId] = useState<string | null>(isUuid(param) ? param : null);
  const [tick, setTick] = useState(0);
  const [dragId, setDragId] = useState<string | null>(null);
  const [overId, setOverId] = useState<string | null>(null);

  useEffect(() => {
    if (isUuid(param)) setOpenId(param);
    const f = parseFilterParam(param);
    if (f) {
      // Token de filtro (f~st=open,stage=…,ch=…,ow=…): abre la lista ya filtrada.
      setStatus(f.st ?? 'open');
      setStageF(f.stage ?? '');
      setChannelF(f.ch ?? '');
      setOwnerF(f.ow ?? '');
      setQ(f.q ?? '');
      setCursor(null);
      setView('lista');
    }
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [param]);

  // Búsqueda con debounce (300 ms): el término enviado a la API no cambia en cada tecla.
  const [qDeb, setQDeb] = useState(q.trim());
  useEffect(() => {
    const t = setTimeout(() => {
      setCursor(null);
      setQDeb(q.trim());
    }, 300);
    return () => clearTimeout(t);
  }, [q]);

  const opts = useLoad(() => api.options(), []);
  const board = useLoad(() => (view === 'kanban' ? api.board({ owner_id: ownerF && ownerF !== 'none' ? ownerF : undefined, q: qDeb || undefined }) : Promise.resolve(null)), [view, ownerF, qDeb, dataVersion, tick]);
  const list = useLoad(
    () =>
      view === 'lista'
        ? api.list({ q: qDeb || undefined, filter: { status: status || undefined, stage_id: stageF || undefined, channel_id: channelF || undefined, owner_id: ownerF || undefined }, cursor, size: PER })
        : Promise.resolve(null),
    [view, qDeb, status, stageF, channelF, ownerF, cursor, dataVersion, tick],
  );
  const summary = useLoad(() => api.summary(), [dataVersion, tick]);
  const sm = summary.data;
  const reload = () => setTick((t) => t + 1);
  const stages: PipelineStage[] = opts.data?.stages ?? [];
  const openStages = stages.filter((s) => s.outcome === 'open');

  const cols = board.data ?? [];
  const boardLeads = useMemo(() => cols.flatMap((c) => c.leads), [cols]);
  const totals = useMemo(() => {
    const out: Record<string, number> = {};
    cols.forEach((c) => Object.entries(c.totals).forEach(([cur, v]) => (out[cur] = (out[cur] ?? 0) + v)));
    return out;
  }, [cols]);

  /** Ejecuta una llamada de la API con aviso de error; ante un conflicto de versión recarga. */
  const run = async <T,>(fn: () => Promise<T>, okTitle?: string, okSub?: string): Promise<T | null> => {
    try {
      const r = await fn();
      if (okTitle) toast(okTitle, okSub);
      reload();
      return r;
    } catch (e) {
      toast(t('actionFailed'), errorText(e), 'err');
      if (isProblem(e) && (e.code === 'version_conflict' || e.code === 'lead_closed')) reload();
      return null;
    }
  };

  const loseDialog = (l: Lead, source: 'board_drag' | 'form' = 'form') =>
    dialogs.form({
      title: t('loseTitle'),
      sub: company(l),
      fields: [{ id: 'reason', label: t('reason'), type: 'textarea', req: true, full: true, ph: t('reasonPh') }],
      submit: t('markLost'),
      validate: (v) => (v.reason.trim() ? null : t('reasonRequired')),
      onSubmit: (v) => {
        void run(() => api.lose(l.id, l.version, v.reason.trim(), source), t('leadLost'), company(l));
      },
    });

  const convertDialog = (l: Lead) =>
    dialogs.form({
      title: t('convertTitle'),
      sub: company(l),
      pre: (
        <Note icon="info">
          {t('convertNote')}
        </Note>
      ),
      fields: [
        { id: 'tax_id_type', label: t('taxType'), type: 'select', options: [['', t('noDoc')], ['ruc', t('taxRuc')], ['dni', t('taxDni')], ['ce', t('taxCe')], ['passport', t('taxPassport')]], value: '' },
        { id: 'tax_id', label: t('taxNumber'), value: '' },
      ],
      submit: t('convertSubmit'),
      validate: (v) => (v.tax_id_type && !v.tax_id.trim() ? t('taxNumberRequired') : null),
      onSubmit: (v) => {
        void run(
          () => api.convert(l.id, { version: l.version, ...(v.tax_id_type && v.tax_id.trim() ? { tax_id_type: v.tax_id_type, tax_id: v.tax_id.trim() } : {}) }),
          t('leadWon'),
          t('leadWonSub', { company: company(l) }),
        );
      },
    });

  /** Mover una tarjeta: etapas abiertas por la API; ganado y perdido abren su diálogo. */
  const moveTo = (l: Lead, stage: PipelineStage, source: 'board_drag' | 'form') => {
    if (stage.id === l.pipeline_stage_id) return;
    if (stage.outcome === 'won') return convertDialog(l);
    if (stage.outcome === 'lost') return loseDialog(l, source);
    void run(() => api.move(l.id, l.version, stage.id, source), t('movedTo', { stage: stage.name }), company(l));
  };

  const newLeadDialog = () =>
    dialogs.form({
      title: t('newLead'),
      fields: [
        { id: 'name', label: t('contact'), req: true },
        { id: 'company_name', label: t('company') },
        { id: 'email', label: t('email'), type: 'email' },
        { id: 'phone', label: t('phone'), type: 'tel' },
        { id: 'brand_id', label: t('brand'), type: 'select', options: (opts.data?.brands ?? []).map((b) => [b.id, b.name] as [string, string]), value: opts.data?.brands[0]?.id ?? '' },
        { id: 'lead_channel_id', label: t('sourceChannel'), type: 'select', options: (opts.data?.channels ?? []).map((c) => [c.id, c.name] as [string, string]), value: opts.data?.channels.find((c) => c.code === 'manual')?.id ?? '' },
        { id: 'amount', label: t('estValue'), type: 'number', min: 0, step: '0.01' },
        { id: 'currency', label: t('currency'), type: 'select', options: ['PEN', 'USD'], value: 'PEN' },
        { id: 'owner_id', label: t('owner'), type: 'select', options: [['', t('unassigned')], ...(opts.data?.owners ?? []).map((o) => [o.id, o.name] as [string, string])], value: '' },
      ],
      submit: t('createLead'),
      validate: (v) => (!v.brand_id ? t('pickBrand') : null),
      onSubmit: (v) => {
        void run(
          () =>
            api.create({
              name: v.name,
              company_name: v.company_name || null,
              email: v.email || null,
              phone: v.phone || null,
              brand_id: v.brand_id,
              lead_channel_id: v.lead_channel_id || null,
              owner_id: v.owner_id || null,
              ...(v.amount ? { estimated_amount_minor: Math.round(Number(v.amount) * 100), currency: v.currency as 'PEN' | 'USD' } : {}),
            }),
          t('leadCreated'),
          v.company_name || v.name,
        ).then((d) => d && setOpenId(d.id));
      },
    });

  // Alta directa desde el inicio: espera a tener las marcas, que el formulario necesita.
  const wantsNew = parseFilterParam(param)?.nuevo === '1';
  const opened = useRef(false);
  useEffect(() => {
    if (!wantsNew || !canCreate || !opts.data || opened.current) return;
    opened.current = true;
    newLeadDialog();
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [wantsNew, canCreate, opts.data]);

  /* ---------- Tablero ---------- */
  const dropOn = (e: DragEvent, col: LeadBoardColumn) => {
    e.preventDefault();
    setOverId(null);
    const id = e.dataTransfer.getData('text/plain') || dragId;
    setDragId(null);
    const lead = cols.flatMap((c) => c.leads).find((l) => l.id === id);
    if (lead && canUpdate) moveTo(lead, col, 'board_drag');
  };

  const kanban = (
    <div className="card-b" style={{ paddingTop: 14 }}>
      <p className="kb-help">{t('kbHelp')}</p>
      <div className="kb">
        {cols.map((col) => {
          const items = col.leads.filter((l) => boardLeads.includes(l));
          const terminal = col.outcome !== 'open';
          return (
            <section
              className={`kcol${overId === col.id ? ' drop-on' : ''}`}
              key={col.id}
              aria-label={t('columnAria', { name: col.name, n: items.length })}
              onDragOver={(e) => {
                if (!canUpdate) return;
                e.preventDefault();
                setOverId(col.id);
              }}
              onDragLeave={() => setOverId((c) => (c === col.id ? null : c))}
              onDrop={(e) => dropOn(e, col)}
            >
              <div className="kcol-h">
                <b>
                  {col.name} <small>({items.length})</small>
                </b>
                <small>{Object.entries(col.totals).map(([cur, v]) => moneyMinor(v, cur)).join(' · ') || '—'}</small>
              </div>
              <div className="kcol-b">
                {items.length ? (
                  items.map((l) => (
                    <article
                      key={l.id}
                      className="kcard dcard"
                      tabIndex={0}
                      role="button"
                      draggable={canUpdate}
                      onDragStart={(e) => {
                        e.dataTransfer.setData('text/plain', l.id);
                        e.dataTransfer.effectAllowed = 'move';
                        setDragId(l.id);
                      }}
                      onDragEnd={() => {
                        setDragId(null);
                        setOverId(null);
                      }}
                      aria-label={t('cardAria', { company: company(l), value: money(l), stage: col.name })}
                      onClick={() => setOpenId(l.id)}
                      onKeyDown={(e) => {
                        if (e.target === e.currentTarget && (e.key === 'Enter' || e.key === ' ')) {
                          e.preventDefault();
                          setOpenId(l.id);
                        }
                      }}
                      style={dragId === l.id ? { opacity: 0.5 } : undefined}
                    >
                      <span className="meta" style={{ justifyContent: 'space-between' }}>
                        <span className="t1" style={{ color: 'var(--text)' }}>
                          {company(l)}
                        </span>
                        <span className="sub">{l.code}</span>
                      </span>
                      {l.company_name ? <span className="meta">{l.name}</span> : null}
                      <span className="meta">
                        <b className="num" style={{ color: 'var(--text)' }}>
                          {money(l)}
                        </b>
                        <Chip kind="outline">{l.channel_name ?? '—'}</Chip>
                      </span>
                      <span className="meta">
                        <Icon name="user" size="sm" />
                        {l.owner_name ?? t('unassigned')}
                        {l.next_follow_up_at ? ` · ${fDate(l.next_follow_up_at)}` : ''}
                      </span>
                      {canUpdate ? (
                        <select
                          className="select"
                          aria-label={t('moveAria', { company: company(l) })}
                          value={l.pipeline_stage_id}
                          onClick={(e) => e.stopPropagation()}
                          onKeyDown={(e) => e.stopPropagation()}
                          onChange={(e) => {
                            const s = stages.find((x) => x.id === e.target.value);
                            if (s) moveTo(l, s, 'form');
                          }}
                        >
                          {stages.map((s) => (
                            <option key={s.id} value={s.id}>
                              {s.name}
                            </option>
                          ))}
                        </select>
                      ) : null}
                    </article>
                  ))
                ) : (
                  <p className="kb-empty">{terminal ? (col.outcome === 'won' ? t('dropWon') : t('dropLost')) : t('noLeads')}</p>
                )}
              </div>
            </section>
          );
        })}
      </div>
    </div>
  );

  /* ---------- Lista ---------- */
  const columns: Column<Lead>[] = useMemo(
    () => [
      { key: 'c', header: t('colCode'), className: 'nw mono', render: (l) => l.code },
      {
        key: 'n',
        header: t('colLead'),
        minWidth: 190,
        render: (l) => (
          <>
            <button type="button" className="rowlink" style={{ background: 'none', border: 0, padding: 0, cursor: 'pointer', textAlign: 'left' }} onClick={() => setOpenId(l.id)}>
              {company(l)}
            </button>
            {l.company_name ? <div className="sub">{l.name}</div> : null}
          </>
        ),
      },
      { key: 's', header: t('colStage'), render: (l) => <Chip kind={STATUS_CHIP[l.status]}>{l.stage_name ?? '—'}</Chip> },
      { key: 'ch', header: t('colChannel'), render: (l) => l.channel_name ?? '—' },
      { key: 'o', header: t('owner'), className: 'nw', render: (l) => l.owner_name ?? <span className="sub">{t('unassigned')}</span> },
      { key: 'v', header: t('colValue'), align: 'r', className: 'num nw', render: (l) => money(l) },
      { key: 'f', header: t('colNext'), className: 'nw', render: (l) => (l.next_follow_up_at ? fDate(l.next_follow_up_at) : <span className="sub">—</span>) },
      { key: 'cu', header: t('colCustomer'), className: 'nw', render: (l) => (l.customer_id ? <a href={href('cliente', l.customer_id)}>{l.customer_code}</a> : <span className="sub">—</span>) },
    ],
    [href, t],
  );
  const rows = list.data?.data ?? [];
  const meta = list.data?.meta;

  const listView = (
    <>
      {list.error ? (
        <div className="card-b">
          <Note kind="warn" icon="tri" role="alert">
            {t('listError')} {errorText(list.error)}{' '}
            <button type="button" className="btn sm" onClick={list.reload}>
              {t('retry')}
            </button>
          </Note>
        </div>
      ) : !list.loading && !rows.length ? (
        <EmptyState icon="inbox" title={t('noLeads')} text={t('noMatch')} />
      ) : (
        <>
          <DataTable columns={columns} rows={rows} rowKey={(l) => l.id} caption={t('leads')} />
          {meta?.prev_cursor || meta?.next_cursor ? (
            <div className="card-b" style={{ display: 'flex', justifyContent: 'flex-end', gap: 8 }}>
              <button type="button" className="btn sm" disabled={list.loading || !meta?.prev_cursor} onClick={() => setCursor(meta?.prev_cursor ?? null)}>
                <Icon name="cl" size="sm" />
                {t('prev')}
              </button>
              <button type="button" className="btn sm" disabled={list.loading || !meta?.next_cursor} onClick={() => setCursor(meta?.next_cursor ?? null)}>
                {t('next')}
                <Icon name="cr" size="sm" />
              </button>
            </div>
          ) : null}
        </>
      )}
    </>
  );

  const reset = (f: (v: string) => void) => (v: string) => {
    f(v);
    setCursor(null);
  };
  const openCount = cols.reduce((a, c) => a + (c.outcome === 'open' ? c.leads.length : 0), 0);

  return (
    <>
      <PageHead
        crumbs={[[t('crumbSales'), 'crm'], ['CRM']]}
        title={t('title')}
        sub={t('sub')}
        actions={
          canCreate ? (
            <button type="button" className="btn primary" onClick={newLeadDialog} disabled={!opts.data}>
              <Icon name="plus" size="sm" />
              {t('newLead')}
            </button>
          ) : undefined
        }
      />
      {view === 'kanban' ? (
        <StatLine
          items={[
            { label: t('openLeads'), value: board.data ? openCount : '—' },
            ...(Object.keys(totals).length ? Object.entries(totals).map(([cur, v]) => ({ label: t('openPipelineCur', { cur }), value: moneyMinor(v, cur) })) : [{ label: t('openPipeline'), value: '—' }]),
            { label: t('wonMonth'), value: sm ? `${sm.won_month}${Object.keys(sm.won_month_amounts).length ? ' · ' + Object.entries(sm.won_month_amounts).map(([c, v]) => moneyMinor(v, c)).join(' + ') : ''}` : '—', tone: 'ok' as const },
            { label: t('closeRate'), value: sm ? `${sm.close_rate} %` : '—' },
            { label: t('followupsToday'), value: sm ? sm.followups_today : '—', tone: sm && sm.followups_today > 0 ? ('warn' as const) : undefined },
          ]}
        />
      ) : null}
      <section className="card" style={{ marginBottom: 16 }} aria-labelledby="hFun">
        <div className="card-h">
          <h2 className="sec" id="hFun">
            {t('pipeline')}
          </h2>
          <Seg<'kanban' | 'lista'>
            label={t('view')}
            value={view}
            onChange={(v) => {
              setView(v);
              setCursor(null);
            }}
            options={[
              ['kanban', t('board'), 'cols'],
              ['lista', t('list'), 'list'],
            ]}
          />
        </div>
        <Toolbar count={view === 'lista' ? (list.loading ? t('loading') : t('countLeads', { n: `${rows.length}${meta?.has_more ? '+' : ''}` })) : board.loading ? t('loading') : undefined}>
          <SearchBox value={q} onChange={reset(setQ)} label={t('search')} placeholder={t('searchPh')} />
          {view === 'lista' ? (
            <>
              <Select value={status} onChange={reset(setStatus)} label={t('status')} options={statusFilter((k) => t(k))} />
              <Select value={stageF} onChange={reset(setStageF)} label={t('colStage')} options={[['', t('allStages')], ...stages.map((s) => [s.id, s.name] as [string, string])]} />
              <Select value={channelF} onChange={reset(setChannelF)} label={t('colChannel')} options={[['', t('allChannels')], ...(opts.data?.channels ?? []).map((c) => [c.id, c.name] as [string, string])]} />
            </>
          ) : null}
          <Select value={ownerF} onChange={reset(setOwnerF)} label={t('owner')} options={[['', t('allOwners')], ...(view === 'lista' ? ([['none', t('unassigned')]] as [string, string][]) : []), ...(opts.data?.owners ?? []).map((o) => [o.id, o.name] as [string, string])]} />
        </Toolbar>
        {view === 'kanban' ? (
          board.error ? (
            <div className="card-b">
              <Note kind="warn" icon="tri" role="alert">
                {t('boardError')} {errorText(board.error)}{' '}
                <button type="button" className="btn sm" onClick={board.reload}>
                  {t('retry')}
                </button>
              </Note>
            </div>
          ) : (
            kanban
          )
        ) : (
          listView
        )}
      </section>
      {openId ? <LeadSheet id={openId} stages={openStages} onClose={() => setOpenId(null)} onChanged={reload} /> : null}
    </>
  );
}

/* =================== Panel de detalle =================== */
function LeadSheet({ id, stages, onClose, onChanged }: { id: string; stages: PipelineStage[]; onClose: () => void; onChanged: () => void }) {
  const { t } = useTranslation(NS);
  const { toast, dialogs, href } = useApp();
  const can = useCan();
  const res = useLoad(() => api.get(id), [id]);
  const opts = useLoad(() => api.options(), []);
  const [busy, setBusy] = useState(false);
  const l = res.data;
  const canUpdate = can('sales.lead.update') && l?.status === 'open';
  const canActivity = can('sales.lead_activity.create');
  const canConvert = canUpdate && can('customers.customer.create');

  const apply = async (fn: (d: LeadDetail) => Promise<LeadDetail>, okTitle: string) => {
    if (!l) return;
    setBusy(true);
    try {
      const d = await fn(l);
      res.setData(d);
      toast(okTitle, d.code);
      onChanged();
    } catch (e) {
      toast(t('actionFailed'), errorText(e), 'err');
      if (isProblem(e) && (e.code === 'version_conflict' || e.code === 'lead_closed')) res.reload();
    } finally {
      setBusy(false);
    }
  };

  const editDialog = () => {
    if (!l) return;
    dialogs.form({
      title: t('editLead'),
      sub: l.code,
      fields: [
        { id: 'name', label: t('contact'), req: true, value: l.name },
        { id: 'company_name', label: t('company'), value: l.company_name ?? '' },
        { id: 'email', label: t('email'), type: 'email', value: l.email ?? '' },
        { id: 'phone', label: t('phone'), type: 'tel', value: l.phone ?? '' },
        { id: 'amount', label: t('estValue'), type: 'number', min: 0, step: '0.01', value: l.estimated_amount_minor != null ? l.estimated_amount_minor / 100 : '' },
        { id: 'currency', label: t('currency'), type: 'select', options: ['PEN', 'USD'], value: l.currency ?? 'PEN' },
        { id: 'next', label: t('nextFollowUp'), type: 'date', value: l.next_follow_up_at ? l.next_follow_up_at.slice(0, 10) : '' },
      ],
      submit: t('save'),
      onSubmit: (v) =>
        void apply(
          (cur) =>
            api.update(cur.id, cur.version, {
              name: v.name,
              company_name: v.company_name || null,
              email: v.email || null,
              phone: v.phone || null,
              next_follow_up_at: v.next || null,
              ...(v.amount ? { estimated_amount_minor: Math.round(Number(v.amount) * 100), currency: v.currency as 'PEN' | 'USD' } : { clear_amount: true, estimated_amount_minor: null, currency: null }),
            }),
          t('leadUpdated'),
        ),
    });
  };

  const activityDialog = () => {
    if (!l) return;
    dialogs.form({
      title: t('logActivity'),
      sub: company(l),
      fields: [
        { id: 'type', label: t('type'), type: 'select', options: (Object.entries(LEAD_ACTIVITY_LABELS) as [LeadActivityType, string][]).map(([k, n]) => [k, n] as [string, string]), value: 'note' },
        { id: 'subject', label: t('subject') },
        { id: 'notes', label: t('detail'), type: 'textarea', full: true },
        { id: 'due', label: t('dueDate'), type: 'date' },
      ],
      submit: t('register'),
      validate: (v) => (v.type === 'follow_up' && !v.due ? t('dueRequired') : !v.subject.trim() && !v.notes.trim() ? t('subjectRequired') : null),
      onSubmit: (v) => void apply((cur) => api.addActivity(cur.id, { type: v.type as LeadActivityType, subject: v.subject.trim() || null, notes: v.notes.trim() || null, due_at: v.type === 'follow_up' ? v.due : null }), t('activityLogged')),
    });
  };

  const loseDialog = () => {
    if (!l) return;
    dialogs.form({
      title: t('loseTitle'),
      sub: company(l),
      fields: [{ id: 'reason', label: t('reason'), type: 'textarea', req: true, full: true }],
      submit: t('markLost'),
      validate: (v) => (v.reason.trim() ? null : t('reasonRequired')),
      onSubmit: (v) => void apply((cur) => api.lose(cur.id, cur.version, v.reason.trim()), t('leadLost')),
    });
  };

  const convertDialog = () => {
    if (!l) return;
    dialogs.form({
      title: t('convertTitle'),
      sub: company(l),
      pre: <Note icon="info">{t('convertNoteShort')}</Note>,
      fields: [
        { id: 'tax_id_type', label: t('taxType'), type: 'select', options: [['', t('noDoc')], ['ruc', t('taxRuc')], ['dni', t('taxDni')], ['ce', t('taxCe')], ['passport', t('taxPassport')]], value: '' },
        { id: 'tax_id', label: t('taxNumber'), value: '' },
      ],
      submit: t('convertSubmit'),
      validate: (v) => (v.tax_id_type && !v.tax_id.trim() ? t('taxNumberRequired') : null),
      onSubmit: (v) =>
        void apply((cur) => api.convert(cur.id, { version: cur.version, ...(v.tax_id_type && v.tax_id.trim() ? { tax_id_type: v.tax_id_type, tax_id: v.tax_id.trim() } : {}) }), t('leadWonReady')),
    });
  };

  const attribution = l && l.attribution && !Array.isArray(l.attribution) ? (l.attribution as Record<string, string>) : {};
  const utm = Object.entries(attribution).filter(([k, v]) => v && UTM_KEYS.includes(k));

  return (
    <Sheet
      open
      onClose={onClose}
      title={l ? company(l) : t('colLead')}
      sub={l ? <Chip kind={STATUS_CHIP[l.status]}>{l.status === 'open' ? l.stage_name : LEAD_STATUS_LABELS[l.status]}</Chip> : undefined}
      footer={
        l ? (
          <>
            {canConvert ? (
              <button type="button" className="btn primary" disabled={busy} onClick={convertDialog}>
                <Icon name="check" size="sm" />
                {t('convertTitle')}
              </button>
            ) : null}
            {canUpdate ? (
              <button type="button" className="btn" disabled={busy} onClick={editDialog}>
                {t('edit')}
              </button>
            ) : null}
            {canUpdate ? (
              <button type="button" className="btn" disabled={busy} onClick={loseDialog}>
                {t('markLost')}
              </button>
            ) : null}
            {l.customer_id ? (
              <a className="btn primary" href={href('cliente', l.customer_id)}>
                {t('viewCustomer', { code: l.customer_code })}
              </a>
            ) : null}
          </>
        ) : undefined
      }
    >
      {res.error ? (
        <Note kind="warn" icon="tri" role="alert">
          {isProblem(res.error) ? errorText(res.error) : t('notFound')}
        </Note>
      ) : !l ? (
        <p className="sub">{t('loading')}</p>
      ) : (
        <>
          <Kv
            items={[
              [t('colCode'), l.code],
              [t('contact'), l.name],
              [t('company'), l.company_name || '—'],
              [t('email'), l.email ? <a key="e" href={`mailto:${l.email}`}>{l.email}</a> : '—'],
              [t('phone'), l.phone ? <a key="t" href={`tel:${l.phone.replace(/[^\d+]/g, '')}`}>{l.phone}</a> : '—'],
              [t('brand'), l.brand_name ?? '—'],
              [t('colChannel'), l.channel_name ?? '—'],
              [t('estValue'), money(l)],
              [t('nextFollowUp'), fDate(l.next_follow_up_at)],
              [
                t('owner'),
                canUpdate ? (
                  <Select
                    key="o"
                    value={l.owner_id ?? ''}
                    label={t('owner')}
                    options={[['', t('unassigned')], ...(opts.data?.owners ?? []).map((o) => [o.id, o.name] as [string, string])]}
                    onChange={(v) => void apply((cur) => api.update(cur.id, cur.version, { owner_id: v || null }), t('ownerAssigned'))}
                    disabled={busy}
                  />
                ) : (
                  (l.owner_name ?? t('unassigned'))
                ),
              ],
              ...(canUpdate && stages.length
                ? ([
                    [
                      t('colStage'),
                      <Select
                        key="s"
                        value={l.pipeline_stage_id}
                        label={t('colStage')}
                        options={stages.map((s) => [s.id, s.name] as [string, string])}
                        onChange={(v) => void apply((cur) => api.move(cur.id, cur.version, v), t('stageUpdated'))}
                        disabled={busy}
                      />,
                    ],
                  ] as [string, JSX.Element][])
                : []),
              ...(l.status === 'lost' ? ([[t('lostReason'), l.lost_reason ?? '—']] as [string, string][]) : []),
              ...(l.status === 'won' ? ([[t('converted'), fDateTime(l.converted_at)]] as [string, string][]) : []),
            ]}
          />
          <h3 style={{ margin: '16px 0 8px' }}>{t('origin')}</h3>
          <Kv
            items={[
              [
                t('page'),
                attribution.page_url ? (
                  <a key="u" href={attribution.page_url} target="_blank" rel="noopener noreferrer" style={{ overflowWrap: 'anywhere' }}>
                    {attribution.page_url.replace(/^https?:\/\//, '')} <Icon name="external" size="sm" />
                  </a>
                ) : (
                  '—'
                ),
              ],
              [t('form'), attribution.form_code || '—'],
              ...utm.map(([k, v]): [string, string] => [`UTM ${t(`utm_${k}`)}`, String(v)]),
              [t('consent'), l.marketing_consent ? t('yes') : t('no')],
            ]}
          />
          <div style={{ display: 'flex', justifyContent: 'space-between', alignItems: 'center', margin: '16px 0 8px' }}>
            <h3 style={{ margin: 0 }}>{t('activities')}</h3>
            {canActivity ? (
              <button type="button" className="btn sm" disabled={busy} onClick={activityDialog}>
                <Icon name="plus" size="sm" />
                {t('logActivity')}
              </button>
            ) : null}
          </div>
          {l.activities.length ? (
            <ul className="rows">
              {l.activities.map((a) => (
                <li key={a.id}>
                  <div className="grow">
                    <b>
                      {LEAD_ACTIVITY_LABELS[a.type]}
                      {a.subject ? ` · ${a.subject}` : ''}
                    </b>
                    {a.notes ? <div style={{ whiteSpace: 'pre-wrap', overflowWrap: 'anywhere' }}>{a.notes}</div> : null}
                    <small>
                      {fDateTime(a.created_at)}
                      {a.due_at ? ` · ${t('dueFor', { date: fDate(a.due_at) })}` : ''}
                    </small>
                  </div>
                  {a.type === 'follow_up' ? (
                    canActivity && can('sales.lead_activity.update') ? (
                      <button type="button" className="btn sm" disabled={busy} onClick={() => void apply(() => api.completeActivity(a.id, a.version, !a.completed_at), a.completed_at ? t('followReopened') : t('followDone'))}>
                        {a.completed_at ? t('reopen') : t('markDone')}
                      </button>
                    ) : (
                      <Chip kind={a.completed_at ? 'ok' : 'warn'}>{a.completed_at ? t('done') : t('pending')}</Chip>
                    )
                  ) : null}
                </li>
              ))}
            </ul>
          ) : (
            <p className="sub">{t('noActivities')}</p>
          )}
          <h3 style={{ margin: '16px 0 8px' }}>{t('stageHistory')}</h3>
          <ul className="rows">
            {l.stage_changes.map((c) => (
              <li key={c.id}>
                <div className="grow">
                  <b>
                    {c.from_stage ? `${c.from_stage} → ` : ''}
                    {c.to_stage}
                  </b>
                  <small>
                    {fDateTime(c.created_at)} · {SOURCES.includes(c.source) ? t(`src_${c.source}`) : c.source}
                    {c.changed_by_name ? ` · ${c.changed_by_name}` : ''}
                  </small>
                </div>
              </li>
            ))}
          </ul>
        </>
      )}
    </Sheet>
  );
}
