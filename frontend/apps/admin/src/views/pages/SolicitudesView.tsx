/**
 * Vista «solicitudes» (#solicitudes[/<uuid>]) — bandeja «Solicitudes web» (M-WCN):
 * envíos de los formularios de contacto y cotización de las webs WordPress.
 * Listado con filtros (estado, formulario, búsqueda) y cursor, panel de detalle
 * con mensaje, página de origen, UTM y consentimiento, y cambio de estado
 * (spam / restaurar) con concurrencia optimista.
 *
 * Con backend usa /api/v1/admin/web-connector/form-submissions; en modo demo
 * (VITE_DEMO=1) trabaja sobre WEB_SUBMISSIONS en memoria.
 * «Convertir en prospecto» crea el lead del CRM (POST .../{id}/lead, idempotente) y
 * deja la solicitud derivada; «Ver prospecto» abre el CRM. Derivar a ticket queda
 * para cuando Helpdesk tenga API.
 */
import { useTranslation } from 'react-i18next';
import i18n from '../../i18n';
import { useEffect, useMemo, useState } from 'react';
import { isProblem, WEB_SUBMISSION_STATUS_LABELS, type CursorPage, type WebSubmission, type WebSubmissionChange, type WebSubmissionStatus, type WebSubmissionSummary } from '@hub/api';
import { useApp } from '../../app/context';
import type { ViewProps } from '../../app/routes';
import { useViewState } from '../../app/storage';
import { filterParam, parseFilterParam } from '../../app/filterParam';
import { hub } from '../../auth/client';
import { DataTable, type Column } from '../../components/DataTable';
import { Icon } from '../../components/Icon';
import { Sheet } from '../../components/Modal';
import { Chip, EmptyState, Kv, Note, PageHead, SearchBox, Select, StatLine, Toolbar, type ChipKind } from '../../components/ui';
import { WEB_SUBMISSIONS, webInBrand } from '../../data/webInbox';
import type { BrandFilter } from '../../data/types';
import { errorText, fDateTime, isUuid, LIVE, useCan, useLoad } from './clientes/shared';

const PER = 25;
const api = hub.webConnector.submissions;
const NS = 'solicitudes-view';
i18n.addResourceBundle('es', NS, {
  allForms: 'Todos los formularios',
  formContact: 'Contacto',
  formQuote: 'Cotización',
  stAll: 'Todas (sin spam)',
  stNew: 'Nuevas',
  stRouted: 'Derivadas',
  stFailed: 'Con error',
  spam: 'Spam',
  utmSource: 'Fuente',
  utmMedium: 'Medio',
  utmCampaign: 'Campaña',
  utmTerm: 'Término',
  utmContent: 'Contenido',
  date: 'Fecha',
  form: 'Formulario',
  name: 'Nombre',
  company: 'Empresa',
  email: 'Correo',
  phone: 'Teléfono',
  status: 'Estado',
  crumbSales: 'Comercial',
  title: 'Solicitudes web',
  sub: 'Mensajes de los formularios de contacto y cotización de las webs WordPress.',
  loading: 'Cargando…',
  countOne: '{{n}} solicitud',
  countMany: '{{n}} solicitudes',
  searchLabel: 'Buscar solicitudes',
  searchPh: 'Nombre, correo o empresa',
  loadError: 'No se pudo cargar la bandeja:',
  retry: 'Reintentar',
  emptyFiltered: 'Sin solicitudes que coincidan',
  empty: 'Aún no hay solicitudes',
  emptyFilteredText: 'Ajuste los filtros.',
  emptyText: 'Aquí llegan los formularios de contacto y cotización enviados desde las webs.',
  clearFilters: 'Limpiar filtros',
  prev: 'Anterior',
  next: 'Siguiente',
  markedSpam: 'Marcada como spam',
  restored: 'Solicitud restaurada',
  leadCreated: 'Prospecto creado',
  leadExisted: 'La solicitud ya tenía prospecto',
  mailSubject: 'Re: su solicitud',
  mailSubjectBrand: 'Re: su solicitud en {{brand}}',
  sheetTitle: 'Solicitud web',
  reply: 'Responder por correo',
  call: 'Llamar',
  viewLead: 'Ver prospecto',
  processing: 'Procesando…',
  toLead: 'Convertir en prospecto',
  notSpam: 'No es spam',
  markSpam: 'Marcar como spam',
  notFound: 'Solicitud no encontrada.',
  received: 'Recibida',
  message: 'Mensaje',
  noMessage: 'Sin mensaje.',
  origin: 'Origen',
  page: 'Página',
  declaredOrigin: 'Origen declarado',
  utmCampaignRow: 'Campaña (UTM)',
  noCampaign: 'Sin datos de campaña',
  consent: 'Consentimiento',
  accepted: 'Aceptó',
  yes: 'Sí',
  no: 'No',
  acceptedText: 'Texto aceptado',
  routeFailed: 'La derivación automática falló: {{error}}',
  routedLead: 'Derivada el {{date}} a un prospecto del CRM.',
  routedTicket: 'Derivada el {{date}} a un ticket de soporte.',
  routedMail: 'Derivada el {{date}} por correo.',
}, true, true);
i18n.addResourceBundle('en', NS, {
  allForms: 'All forms',
  formContact: 'Contact',
  formQuote: 'Quote request',
  stAll: 'All (excluding spam)',
  stNew: 'New',
  stRouted: 'Routed',
  stFailed: 'Failed',
  spam: 'Spam',
  utmSource: 'Source',
  utmMedium: 'Medium',
  utmCampaign: 'Campaign',
  utmTerm: 'Term',
  utmContent: 'Content',
  date: 'Date',
  form: 'Form',
  name: 'Name',
  company: 'Company',
  email: 'Email',
  phone: 'Phone',
  status: 'Status',
  crumbSales: 'Sales',
  title: 'Web inquiries',
  sub: 'Messages from the contact and quote forms on the WordPress websites.',
  loading: 'Loading…',
  countOne: '{{n}} inquiry',
  countMany: '{{n}} inquiries',
  searchLabel: 'Search inquiries',
  searchPh: 'Name, email or company',
  loadError: 'Could not load the inbox:',
  retry: 'Retry',
  emptyFiltered: 'No matching inquiries',
  empty: 'No inquiries yet',
  emptyFilteredText: 'Adjust the filters.',
  emptyText: 'Contact and quote forms sent from the websites show up here.',
  clearFilters: 'Clear filters',
  prev: 'Previous',
  next: 'Next',
  markedSpam: 'Marked as spam',
  restored: 'Inquiry restored',
  leadCreated: 'Lead created',
  leadExisted: 'The inquiry already had a lead',
  mailSubject: 'Re: your inquiry',
  mailSubjectBrand: 'Re: your inquiry at {{brand}}',
  sheetTitle: 'Web inquiry',
  reply: 'Reply by email',
  call: 'Call',
  viewLead: 'View lead',
  processing: 'Processing…',
  toLead: 'Convert to lead',
  notSpam: 'Not spam',
  markSpam: 'Mark as spam',
  notFound: 'Inquiry not found.',
  received: 'Received',
  message: 'Message',
  noMessage: 'No message.',
  origin: 'Source',
  page: 'Page',
  declaredOrigin: 'Declared source',
  utmCampaignRow: 'Campaign (UTM)',
  noCampaign: 'No campaign data',
  consent: 'Consent',
  accepted: 'Accepted',
  yes: 'Yes',
  no: 'No',
  acceptedText: 'Accepted text',
  routeFailed: 'Automatic routing failed: {{error}}',
  routedLead: 'Routed on {{date}} to a CRM lead.',
  routedTicket: 'Routed on {{date}} to a support ticket.',
  routedMail: 'Routed on {{date}} by email.',
}, true, true);

export const WEB_CHIP: Record<WebSubmissionStatus, ChipKind> = { received: 'info', routed: 'ok', failed: 'danger', spam: 'neutral' };
const UTM_KEY: Record<string, string> = { source: 'utmSource', medium: 'utmMedium', campaign: 'utmCampaign', term: 'utmTerm', content: 'utmContent' };

interface Query {
  q: string;
  status: string;
  form: string;
  cursor: string | null;
  brand: BrandFilter;
}

/* ---------- Fuente de datos: API real o datos de ejemplo ---------- */
const demo = {
  list(p: Query): CursorPage<WebSubmission> {
    const q = p.q.trim().toLowerCase();
    const rows = WEB_SUBMISSIONS.filter(
      (s) =>
        webInBrand(p.brand, s) &&
        (p.status ? s.status === p.status : s.status !== 'spam') &&
        (!p.form || s.form_code === p.form) &&
        (!q || [s.payload.name, s.payload.email, s.payload.company].some((x) => (x ?? '').toLowerCase().includes(q))),
    ).sort((a, b) => b.created_at.localeCompare(a.created_at));
    return { data: rows, meta: { next_cursor: null, prev_cursor: null, has_more: false, page_size: PER }, links: { next: null, prev: null } } as CursorPage<WebSubmission>;
  },
  summary(brand: BrandFilter): WebSubmissionSummary {
    const out: WebSubmissionSummary = { received: 0, routed: 0, failed: 0, spam: 0 };
    WEB_SUBMISSIONS.filter((s) => webInBrand(brand, s)).forEach((s) => (out[s.status] += 1));
    return out;
  },
  update(id: string, change: WebSubmissionChange): WebSubmission {
    const s = WEB_SUBMISSIONS.find((x) => x.id === id);
    if (!s) throw new Error('not found');
    s.status = change.status;
    s.version += 1;
    s.updated_at = new Date().toISOString();
    return { ...s };
  },
};

const who = (s: WebSubmission) => s.payload.name || s.payload.email || '—';

export default function SolicitudesView({ param }: ViewProps) {
  const { t } = useTranslation(NS);
  const { brand, dataVersion, refresh } = useApp();
  const formOptions: [string, string][] = [
    ['', t('allForms')],
    ['contacto', t('formContact')],
    ['cotizacion', t('formQuote')],
  ];
  const statusOptions: [string, string][] = [
    ['', t('stAll')],
    ['received', t('stNew')],
    ['routed', t('stRouted')],
    ['failed', t('stFailed')],
    ['spam', t('spam')],
  ];
  const [q, setQ] = useViewState('web.inbox.q', '');
  const [status, setStatus] = useViewState('web.inbox.st', '');
  const [form, setForm] = useViewState('web.inbox.form', '');
  const [cursor, setCursor] = useState<string | null>(null);
  const [openId, setOpenId] = useState<string | null>(isUuid(param) ? param : null);
  const [tick, setTick] = useState(0);

  useEffect(() => {
    if (isUuid(param)) setOpenId(param);
    const fl = parseFilterParam(param);
    if (fl) {
      setStatus(fl.st ?? '');
      setForm(fl.form ?? '');
      setQ('');
      setCursor(null);
    }
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [param]);

  const query: Query = { q, status, form, cursor, brand };
  const res = useLoad(
    () => (LIVE ? api.list({ q: q.trim() || undefined, filter: { status: status || undefined, form_code: form || undefined }, cursor, size: PER }) : Promise.resolve(demo.list(query))),
    [q, status, form, cursor, brand, dataVersion, tick],
  );
  const sum = useLoad(() => (LIVE ? api.summary() : Promise.resolve(demo.summary(brand))), [brand, dataVersion, tick]);
  const rows = res.data?.data ?? [];
  const meta = res.data?.meta;
  const filtered = !!(q || status || form);
  const counts = sum.data;

  const upd = (f: (v: string) => void) => (v: string) => {
    f(v);
    setCursor(null);
  };
  const clear = () => {
    setQ('');
    setStatus('');
    setForm('');
    setCursor(null);
  };
  const changed = () => {
    setTick((n) => n + 1);
    refresh(); // contador del menú
  };

  const columns: Column<WebSubmission>[] = useMemo(
    () => [
      { key: 'd', header: t('date'), className: 'nw', render: (s) => fDateTime(s.created_at) },
      {
        key: 'f',
        header: t('form'),
        render: (s) => (
          <>
            {s.form_name ?? s.form_code ?? '—'}
            {s.brand_name ? <div className="sub">{s.brand_name}</div> : null}
          </>
        ),
      },
      {
        key: 'n',
        header: t('name'),
        minWidth: 160,
        render: (s) => (
          <button type="button" className="rowlink" style={{ background: 'none', border: 0, padding: 0, cursor: 'pointer', textAlign: 'left', fontWeight: s.status === 'received' ? 700 : undefined }} onClick={() => setOpenId(s.id)}>
            {who(s)}
          </button>
        ),
      },
      { key: 'c', header: t('company'), render: (s) => s.payload.company || <span className="sub">—</span> },
      { key: 'e', header: t('email'), render: (s) => (s.payload.email ? <a href={`mailto:${s.payload.email}`}>{s.payload.email}</a> : '—') },
      { key: 't', header: t('phone'), className: 'nw', render: (s) => (s.payload.phone ? <a href={`tel:${s.payload.phone.replace(/[^\d+]/g, '')}`}>{s.payload.phone}</a> : <span className="sub">—</span>) },
      { key: 's', header: t('status'), render: (s) => <Chip kind={WEB_CHIP[s.status]}>{WEB_SUBMISSION_STATUS_LABELS[s.status]}</Chip> },
    ],
    [t],
  );

  return (
    <>
      <PageHead crumbs={[[t('crumbSales'), 'solicitudes'], [t('title')]]} title={t('title')} sub={t('sub')} />
      <StatLine
        items={[
          { label: t('stNew'), value: counts ? counts.received : '—', tone: counts?.received ? 'info' : '', to: 'solicitudes', param: filterParam({ st: 'received' }) },
          { label: t('stRouted'), value: counts ? counts.routed : '—', tone: 'ok', to: 'solicitudes', param: filterParam({ st: 'routed' }) },
          { label: t('stFailed'), value: counts ? counts.failed : '—', tone: counts?.failed ? 'danger' : '', to: 'solicitudes', param: filterParam({ st: 'failed' }) },
          { label: t('spam'), value: counts ? counts.spam : '—', to: 'solicitudes', param: filterParam({ st: 'spam' }) },
        ]}
      />
      <section className="card">
        <Toolbar count={res.loading ? t('loading') : t(rows.length === 1 ? 'countOne' : 'countMany', { n: `${rows.length}${meta?.has_more ? '+' : ''}` })}>
          <SearchBox value={q} onChange={upd(setQ)} label={t('searchLabel')} placeholder={t('searchPh')} />
          <Select value={status} onChange={upd(setStatus)} label={t('status')} options={statusOptions} />
          <Select value={form} onChange={upd(setForm)} label={t('form')} options={formOptions} />
        </Toolbar>
        {res.error ? (
          <div className="card-b">
            <Note kind="warn" icon="tri" role="alert">
              {t('loadError')} {errorText(res.error)}{' '}
              <button type="button" className="btn sm" onClick={res.reload}>
                {t('retry')}
              </button>
            </Note>
          </div>
        ) : !res.loading && !rows.length ? (
          <EmptyState
            icon="inbox"
            title={filtered ? t('emptyFiltered') : t('empty')}
            text={filtered ? t('emptyFilteredText') : t('emptyText')}
            action={
              filtered ? (
                <button type="button" className="btn sm" onClick={clear}>
                  {t('clearFilters')}
                </button>
              ) : undefined
            }
          />
        ) : (
          <>
            <DataTable columns={columns} rows={rows} rowKey={(s) => s.id} caption={t('title')} />
            {LIVE && (meta?.prev_cursor || meta?.next_cursor) ? (
              <div className="card-b" style={{ display: 'flex', justifyContent: 'flex-end', gap: 8 }}>
                <button type="button" className="btn sm" disabled={res.loading || !meta?.prev_cursor} onClick={() => setCursor(meta?.prev_cursor ?? null)}>
                  <Icon name="cl" size="sm" />
                  {t('prev')}
                </button>
                <button type="button" className="btn sm" disabled={res.loading || !meta?.next_cursor} onClick={() => setCursor(meta?.next_cursor ?? null)}>
                  {t('next')}
                  <Icon name="cr" size="sm" />
                </button>
              </div>
            ) : null}
          </>
        )}
      </section>
      {openId ? <SubmissionSheet id={openId} onClose={() => setOpenId(null)} onChanged={changed} /> : null}
    </>
  );
}

/** Panel de detalle: datos de contacto, mensaje completo, origen, UTM, consentimiento y acciones. */
function SubmissionSheet({ id, onClose, onChanged }: { id: string; onClose: () => void; onChanged: () => void }) {
  const { t } = useTranslation(NS);
  const { toast, href } = useApp();
  const can = useCan();
  const res = useLoad(() => {
    if (LIVE) return api.get(id);
    const s = WEB_SUBMISSIONS.find((x) => x.id === id);
    return s ? Promise.resolve({ ...s }) : Promise.reject(new Error('not found'));
  }, [id]);
  const [busy, setBusy] = useState(false);
  const [msg, setMsg] = useState<string | null>(null);
  const s = res.data;
  const canManage = !LIVE || can('web_connector.form_submission.update');

  const setStatus = async (status: 'received' | 'spam') => {
    if (!s) return;
    setBusy(true);
    setMsg(null);
    try {
      const next = LIVE ? await api.update(s.id, { status, version: s.version }) : demo.update(s.id, { status, version: s.version });
      res.setData(next);
      toast(status === 'spam' ? t('markedSpam') : t('restored'), who(next), status === 'spam' ? 'warn' : 'ok');
      onChanged();
    } catch (e) {
      setMsg(errorText(e));
      if (isProblem(e) && e.code === 'version_conflict') res.reload();
    } finally {
      setBusy(false);
    }
  };

  /** «Convertir en prospecto»: crea el prospecto en el CRM (idempotente) y deja la solicitud derivada. */
  const toLead = async () => {
    if (!s) return;
    setBusy(true);
    setMsg(null);
    try {
      const r = await hub.sales.leads.fromSubmission(s.id);
      toast(r.created ? t('leadCreated') : t('leadExisted'), r.code);
      res.reload();
      onChanged();
    } catch (e) {
      setMsg(errorText(e));
    } finally {
      setBusy(false);
    }
  };
  const canLead = LIVE && can('sales.lead.create');

  const p = s?.payload;
  const utm = s && s.attribution && !Array.isArray(s.attribution) ? Object.entries(s.attribution).filter(([, v]) => v) : [];
  const mail = p?.email
    ? `mailto:${p.email}?subject=${encodeURIComponent(s?.brand_name ? t('mailSubjectBrand', { brand: s.brand_name }) : t('mailSubject'))}`
    : null;

  return (
    <Sheet
      open
      onClose={onClose}
      title={s ? who(s) : t('sheetTitle')}
      sub={s ? <Chip kind={WEB_CHIP[s.status]}>{WEB_SUBMISSION_STATUS_LABELS[s.status]}</Chip> : undefined}
      footer={
        s ? (
          <>
            {mail ? (
              <a className="btn primary" href={mail}>
                <Icon name="mail" size="sm" />
                {t('reply')}
              </a>
            ) : null}
            {p?.phone ? (
              <a className="btn" href={`tel:${p.phone.replace(/[^\d+]/g, '')}`}>
                <Icon name="phone" size="sm" />
                {t('call')}
              </a>
            ) : null}
            {s.lead_id ? (
              <a className="btn primary" href={href('crm', s.lead_id)}>
                {t('viewLead')}
              </a>
            ) : canLead && s.status !== 'spam' && !s.ticket_id ? (
              <button type="button" className="btn primary" disabled={busy} onClick={() => void toLead()}>
                {busy ? t('processing') : t('toLead')}
              </button>
            ) : null}
            {canManage && s.status !== 'routed' ? (
              s.status === 'spam' ? (
                <button type="button" className="btn" disabled={busy} onClick={() => void setStatus('received')}>
                  {busy ? t('processing') : t('notSpam')}
                </button>
              ) : (
                <button type="button" className="btn" disabled={busy} onClick={() => void setStatus('spam')}>
                  {busy ? t('processing') : t('markSpam')}
                </button>
              )
            ) : null}
          </>
        ) : undefined
      }
    >
      {res.error ? (
        <Note kind="warn" icon="tri" role="alert">
          {isProblem(res.error) ? errorText(res.error) : t('notFound')}
        </Note>
      ) : !s || !p ? (
        <p className="sub">{t('loading')}</p>
      ) : (
        <>
          <Kv
            items={[
              [t('received'), fDateTime(s.created_at)],
              [t('form'), `${s.form_name ?? s.form_code ?? '—'}${s.brand_name ? ` · ${s.brand_name}` : ''}`],
              [t('name'), p.name || '—'],
              [t('company'), p.company || '—'],
              [t('email'), p.email ? <a key="e" href={`mailto:${p.email}`}>{p.email}</a> : '—'],
              [t('phone'), p.phone ? <a key="t" href={`tel:${p.phone.replace(/[^\d+]/g, '')}`}>{p.phone}</a> : '—'],
            ]}
          />
          <h3 style={{ margin: '16px 0 8px' }}>{t('message')}</h3>
          <div className="card" style={{ padding: 12, whiteSpace: 'pre-wrap', overflowWrap: 'anywhere', lineHeight: 1.5 }}>
            {p.message || <span className="sub">{t('noMessage')}</span>}
          </div>
          <h3 style={{ margin: '16px 0 8px' }}>{t('origin')}</h3>
          <Kv
            items={[
              [
                t('page'),
                s.page_url ? (
                  <a key="u" href={s.page_url} target="_blank" rel="noopener noreferrer" style={{ overflowWrap: 'anywhere' }}>
                    {s.page_url.replace(/^https?:\/\//, '')} <Icon name="external" size="sm" />
                  </a>
                ) : (
                  '—'
                ),
              ],
              [t('declaredOrigin'), p.source || '—'],
              ...utm.map(([k, v]): [string, string] => [`UTM ${UTM_KEY[k] ? t(UTM_KEY[k]) : k}`, String(v)]),
              ...(utm.length ? [] : [[t('utmCampaignRow'), <span key="n" className="sub">{t('noCampaign')}</span>] as [string, JSX.Element]]),
            ]}
          />
          <h3 style={{ margin: '16px 0 8px' }}>{t('consent')}</h3>
          <Kv
            items={[
              [t('accepted'), s.consent_given ? <Chip key="c" kind="ok" icon="check">{t('yes')}</Chip> : <Chip key="c" kind="warn">{t('no')}</Chip>],
              [t('acceptedText'), s.consent_text ? <span key="x" className="sub">{s.consent_text}</span> : '—'],
            ]}
          />
          {s.status === 'failed' && s.last_error ? (
            <Note kind="warn" icon="tri" style={{ marginTop: 12 }}>
              {t('routeFailed', { error: s.last_error })}
            </Note>
          ) : null}
          {s.status === 'routed' ? (
            <Note icon="info" style={{ marginTop: 12 }}>
              {t(s.lead_id ? 'routedLead' : s.ticket_id ? 'routedTicket' : 'routedMail', { date: fDateTime(s.routed_at) })}
            </Note>
          ) : null}
          <div className="err" role="alert">
            {msg}
          </div>
        </>
      )}
    </Sheet>
  );
}
