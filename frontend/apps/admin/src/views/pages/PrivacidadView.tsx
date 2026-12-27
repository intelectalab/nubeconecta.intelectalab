import { useTranslation } from 'react-i18next';
import i18n from '../../i18n';
import { useState, type FormEvent } from 'react';
import { isProblem, type PrivacyDocumentType, type PrivacyRequest, type PrivacyRequestInput, type PrivacyRequestStatus, type PrivacyRequestType } from '@hub/api';
import { useApp } from '../../app/context';
import type { ViewProps } from '../../app/routes';
import { Icon } from '../../components/Icon';
import { Chip, EmptyState, Note, PageHead, Select, Skeleton } from '../../components/ui';
import { errorText, useCan, useLoad, useLookups } from './clientes/shared';
import { supportApi } from './soporte/api';

// Textos propios de la vista, co-ubicados en su espacio de nombres.
const NS = 'privacidad-view';
i18n.addResourceBundle('es', NS, {
  locale: 'es-PE',
  received: 'Recibida',
  inProgress: 'En atención',
  answered: 'Respondida',
  rejected: 'Rechazada',
  access: 'Acceso',
  rectification: 'Rectificación',
  cancellation: 'Cancelación',
  opposition: 'Oposición',
  registered: 'Solicitud registrada',
  checkFields: 'Revise los campos',
  registerFailed: 'No se pudo registrar la solicitud',
  support: 'Soporte',
  title: 'Datos personales (ARCO)',
  sub: 'Solicitudes de acceso, rectificación, cancelación u oposición (Ley 29733).',
  register: 'Registrar solicitud',
  requestData: 'Datos de la solicitud',
  brand: 'Marca',
  selectBrand: 'Seleccione una marca',
  typeArco: 'Tipo (ARCO)',
  channel: 'Canal de recepción',
  email: 'Correo',
  webForm: 'Formulario web',
  phone: 'Teléfono',
  portal: 'Portal',
  internal: 'Interno',
  holderData: 'Datos del titular',
  fullName: 'Nombre completo',
  documentType: 'Tipo de documento',
  ce: 'Carné de extranjería',
  passport: 'Pasaporte',
  documentNumber: 'Número de documento',
  daysOptional: 'Plazo de respuesta en días (opcional)',
  systemDefault: 'Por defecto del sistema',
  requestDetail: 'Detalle de la solicitud',
  registering: 'Registrando…',
  cancel: 'Cancelar',
  noBrands: 'No hay marcas disponibles.',
  status: 'Estado',
  allStatuses: 'Todos los estados',
  type: 'Tipo',
  allTypes: 'Todos los tipos',
  requestOne: 'solicitud',
  requestMany: 'solicitudes',
  listError: 'No se pudieron cargar las solicitudes:',
  retry: 'Reintentar',
  code: 'Código',
  holder: 'Titular',
  receivedDue: 'Recepción / vence',
  identity: 'Identidad',
  due: 'Vence {{date}}',
  verified: 'Verificada',
  unverified: 'Sin verificar',
  view: 'Ver',
  empty: 'Sin solicitudes',
  emptyText: 'No hay solicitudes que coincidan con el filtro.',
  checkData: 'Revise los datos',
  actionFailed: 'No se pudo completar la acción',
  confirmVerify: '¿Confirmas que verificaste la identidad del titular de {{code}}?',
  identityVerified: 'Identidad verificada',
  requestAnswered: 'Solicitud respondida',
  requestRejected: 'Solicitud rechazada',
  back: 'Volver a solicitudes',
  detailTitle: 'Detalle de solicitud',
  receivedDueAt: 'Recibida {{received}} · Vence {{due}}',
  detailError: 'No se pudo cargar la solicitud:',
  identityVerifiedAt: 'Identidad verificada · {{date}}',
  identityUnverified: 'Identidad sin verificar',
  verifyIdentity: 'Verificar identidad',
  name: 'Nombre',
  document: 'Documento',
  response: 'Respuesta',
  answeredOn: 'Respondida el {{date}}.',
  rejectedOn: 'Rechazada el {{date}}.',
  summaryLabel: 'Resumen de la respuesta o del motivo de rechazo',
  saving: 'Guardando…',
  recordAnswer: 'Registrar respuesta',
  reject: 'Rechazar solicitud',
  identityRequired: 'Para responder o rechazar es obligatorio haber verificado antes la identidad del titular.',
  verifyFirst: 'Verifica la identidad del titular para poder responder o rechazar.',
  noPermission: 'No tienes permiso para gestionar esta solicitud.',
}, true, true);
i18n.addResourceBundle('en', NS, {
  locale: 'en-US',
  received: 'Received',
  inProgress: 'In progress',
  answered: 'Answered',
  rejected: 'Rejected',
  access: 'Access',
  rectification: 'Rectification',
  cancellation: 'Cancellation',
  opposition: 'Objection',
  registered: 'Request recorded',
  checkFields: 'Check the fields',
  registerFailed: 'Could not record the request',
  support: 'Support',
  title: 'Personal data (ARCO)',
  sub: 'Access, rectification, cancellation or objection requests (Law 29733).',
  register: 'Record request',
  requestData: 'Request details',
  brand: 'Brand',
  selectBrand: 'Select a brand',
  typeArco: 'Type (ARCO)',
  channel: 'Intake channel',
  email: 'Email',
  webForm: 'Web form',
  phone: 'Phone',
  portal: 'Portal',
  internal: 'Internal',
  holderData: 'Data subject details',
  fullName: 'Full name',
  documentType: 'Document type',
  ce: 'Foreign resident card',
  passport: 'Passport',
  documentNumber: 'Document number',
  daysOptional: 'Response deadline in days (optional)',
  systemDefault: 'System default',
  requestDetail: 'Request description',
  registering: 'Recording…',
  cancel: 'Cancel',
  noBrands: 'There are no brands available.',
  status: 'Status',
  allStatuses: 'All statuses',
  type: 'Type',
  allTypes: 'All types',
  requestOne: 'request',
  requestMany: 'requests',
  listError: 'Could not load the requests:',
  retry: 'Retry',
  code: 'Code',
  holder: 'Data subject',
  receivedDue: 'Received / due',
  identity: 'Identity',
  due: 'Due {{date}}',
  verified: 'Verified',
  unverified: 'Unverified',
  view: 'View',
  empty: 'No requests',
  emptyText: 'No requests match the filter.',
  checkData: 'Check the data',
  actionFailed: 'Could not complete the action',
  confirmVerify: 'Do you confirm that you verified the identity of the data subject of {{code}}?',
  identityVerified: 'Identity verified',
  requestAnswered: 'Request answered',
  requestRejected: 'Request rejected',
  back: 'Back to requests',
  detailTitle: 'Request details',
  receivedDueAt: 'Received {{received}} · Due {{due}}',
  detailError: 'Could not load the request:',
  identityVerifiedAt: 'Identity verified · {{date}}',
  identityUnverified: 'Identity not verified',
  verifyIdentity: 'Verify identity',
  name: 'Name',
  document: 'Document',
  response: 'Response',
  answeredOn: 'Answered on {{date}}.',
  rejectedOn: 'Rejected on {{date}}.',
  summaryLabel: 'Summary of the response or reason for rejection',
  saving: 'Saving…',
  recordAnswer: 'Record response',
  reject: 'Reject request',
  identityRequired: 'You must verify the data subject identity before answering or rejecting.',
  verifyFirst: 'Verify the data subject identity to answer or reject.',
  noPermission: 'You do not have permission to manage this request.',
}, true, true);
const tr = (key: string, opts?: Record<string, unknown>): string => String(i18n.t(key, { ns: NS, ...opts }));

const statusOptions = (): [PrivacyRequestStatus, string][] => [['received', tr('received')], ['in_progress', tr('inProgress')], ['answered', tr('answered')], ['rejected', tr('rejected')]];
const typeOptions = (): [PrivacyRequestType, string][] => [['access', tr('access')], ['rectification', tr('rectification')], ['cancellation', tr('cancellation')], ['opposition', tr('opposition')]];
const statusLabel = (s: PrivacyRequestStatus) => statusOptions().find(([v]) => v === s)?.[1] ?? s;
const typeLabel = (t: PrivacyRequestType) => typeOptions().find(([v]) => v === t)?.[1] ?? t;
const statusTone = (s: PrivacyRequestStatus) => s === 'answered' ? 'ok' : s === 'rejected' ? 'warn' : s === 'received' ? 'info' : 'warn';
const dateTime = (s: string | null) => s ? new Date(s).toLocaleString(tr('locale')) : '—';
const isClosed = (s: PrivacyRequestStatus) => s === 'answered' || s === 'rejected';

export default function PrivacidadView({ param }: ViewProps) {
  return param ? <RequestDetail id={param} /> : <RequestInbox />;
}

function RequestInbox() {
  const { t } = useTranslation(NS);
  const { toast, navigate } = useApp();
  const can = useCan();
  const { brands } = useLookups();
  const [status, setStatus] = useState<PrivacyRequestStatus | ''>('');
  const [type, setType] = useState<PrivacyRequestType | ''>('');
  const [creating, setCreating] = useState(false);
  const [busy, setBusy] = useState(false);
  const list = useLoad(() => supportApi.privacyRequests.list({ size: 50, filter: { status, request_type: type } }), [status, type]);
  const rows = list.data?.data ?? [];

  const create = async (e: FormEvent<HTMLFormElement>) => {
    e.preventDefault(); setBusy(true);
    const form = new FormData(e.currentTarget);
    const days = String(form.get('response_days') ?? '').trim();
    const input: PrivacyRequestInput = {
      brand_id: String(form.get('brand_id') ?? ''), request_type: String(form.get('request_type')) as PrivacyRequestType,
      requester_name: String(form.get('requester_name') ?? '').trim(), requester_email: String(form.get('requester_email') ?? '').trim(),
      requester_document_type: String(form.get('requester_document_type')) as PrivacyDocumentType, requester_document_number: String(form.get('requester_document_number') ?? '').trim(),
      detail: String(form.get('detail') ?? '').trim(), channel: String(form.get('channel')) as PrivacyRequestInput['channel'],
      ...(days ? { response_days: Number(days) } : {}),
    };
    try {
      const r = await supportApi.privacyRequests.create(input);
      toast(t('registered'), r.code);
      setCreating(false); list.reload(); navigate('privacidad', r.id);
    } catch (err) { toast(isProblem(err) && err.status === 422 ? t('checkFields') : t('registerFailed'), errorText(err), 'err'); }
    finally { setBusy(false); }
  };

  return <>
    <PageHead crumbs={ [[t('support'), 'tickets'], [t('title'), 'privacidad']] } title={t('title')} sub={t('sub')} actions={can('complaints.privacy_request.create') ? <button className="btn primary" type="button" onClick={() => setCreating((v) => !v)}><Icon name="plus" size="sm" /> {t('register')}</button> : null} />
    {creating ? <form className="card card-b" onSubmit={create} style={{ display: 'grid', gap: 14, marginBottom: 16 }}>
      <h2 className="sec">{t('requestData')}</h2>
      <div className="grid g-3">
        <label className="field">{t('brand')}<select className="select" name="brand_id" required defaultValue=""><option value="" disabled>{t('selectBrand')}</option>{brands.map((b) => <option key={b.id} value={b.id}>{b.name}</option>)}</select></label>
        <label className="field">{t('typeArco')}<select className="select" name="request_type">{typeOptions().map(([v, l]) => <option key={v} value={v}>{l}</option>)}</select></label>
        <label className="field">{t('channel')}<select className="select" name="channel" defaultValue="email"><option value="email">{t('email')}</option><option value="web_form">{t('webForm')}</option><option value="phone">{t('phone')}</option><option value="portal">{t('portal')}</option><option value="internal">{t('internal')}</option></select></label>
      </div>
      <h3 className="sec">{t('holderData')}</h3>
      <div className="grid g-3">
        <label className="field">{t('fullName')}<input className="input" name="requester_name" maxLength={255} required /></label>
        <label className="field">{t('documentType')}<select className="select" name="requester_document_type"><option value="dni">DNI</option><option value="ce">{t('ce')}</option><option value="passport">{t('passport')}</option><option value="ruc">RUC</option></select></label>
        <label className="field">{t('documentNumber')}<input className="input" name="requester_document_number" maxLength={40} required /></label>
        <label className="field">{t('email')}<input className="input" name="requester_email" type="email" maxLength={255} required /></label>
        <label className="field">{t('daysOptional')}<input className="input" name="response_days" type="number" min="1" max="365" placeholder={t('systemDefault')} /></label>
      </div>
      <label className="field">{t('requestDetail')}<textarea className="textarea" name="detail" rows={4} required /></label>
      <div><button className="btn primary" disabled={busy || brands.length === 0}>{busy ? t('registering') : t('register')}</button>{' '}<button className="btn" type="button" onClick={() => setCreating(false)}>{t('cancel')}</button>{brands.length === 0 ? <span className="sub"> {t('noBrands')}</span> : null}</div>
    </form> : null}
    <section className="card" aria-busy={list.loading}>
      <div className="toolbar"><Select value={status} onChange={(v) => setStatus(v as PrivacyRequestStatus | '')} label={t('status')} options={[['', t('allStatuses')], ...statusOptions()]} /><Select value={type} onChange={(v) => setType(v as PrivacyRequestType | '')} label={t('type')} options={[['', t('allTypes')], ...typeOptions()]} /><span className="count">{rows.length} {rows.length === 1 ? t('requestOne') : t('requestMany')}</span></div>
      {list.error ? <div className="card-b"><Note kind="warn" role="alert">{t('listError')} {errorText(list.error)} <button className="btn sm" type="button" onClick={list.reload}>{t('retry')}</button></Note></div>
        : list.loading ? <Skeleton variant="table" rows={6} />
          : rows.length ? <div className="tw"><table className="t"><thead><tr><th>{t('code')}</th><th>{t('type')}</th><th>{t('holder')}</th><th>{t('receivedDue')}</th><th>{t('identity')}</th><th>{t('status')}</th><th /></tr></thead><tbody>{rows.map((r) => <tr key={r.id}>
            <td><button type="button" className="rowlink mono" onClick={() => navigate('privacidad', r.id)}>{r.code}</button></td>
            <td>{typeLabel(r.request_type)}</td>
            <td>{r.requester_name}<div className="sub">{r.requester_document_type.toUpperCase()} {r.requester_document_number}</div></td>
            <td className="nw">{dateTime(r.received_at)}<div className="sub">{t('due', { date: dateTime(r.due_at) })}</div></td>
            <td>{r.identity_verified_at ? <Chip kind="ok">{t('verified')}</Chip> : <Chip kind="warn">{t('unverified')}</Chip>}</td>
            <td><Chip kind={statusTone(r.status)}>{statusLabel(r.status)}</Chip></td>
            <td>{can('complaints.privacy_request.view') ? <button className="btn sm" type="button" onClick={() => navigate('privacidad', r.id)}>{t('view')}</button> : null}</td>
          </tr>)}</tbody></table></div> : <EmptyState title={t('empty')} text={t('emptyText')} />}
    </section>
  </>;
}

function RequestDetail({ id }: { id: string }) {
  const { t } = useTranslation(NS);
  const { navigate, toast } = useApp();
  const can = useCan();
  const detail = useLoad(() => supportApi.privacyRequests.get(id), [id]);
  const [summary, setSummary] = useState('');
  const [busy, setBusy] = useState(false);
  const r = detail.data;
  const canManage = can('complaints.privacy_request.update');

  const run = async (fn: () => Promise<PrivacyRequest>, success: string) => {
    setBusy(true);
    try { await fn(); toast(success); detail.reload(); }
    catch (err) {
      toast(isProblem(err) && err.status === 422 ? t('checkData') : t('actionFailed'), errorText(err), 'err');
      if (isProblem(err) && (err.status === 409 || err.code === 'version_conflict')) detail.reload();
    } finally { setBusy(false); }
  };
  const verify = () => { if (r && window.confirm(t('confirmVerify', { code: r.code }))) void run(() => supportApi.privacyRequests.verifyIdentity(r.id, r.version), t('identityVerified')); };
  const resolve = (kind: 'answer' | 'reject') => {
    if (!r || !summary.trim()) return;
    const label = kind === 'answer' ? t('requestAnswered') : t('requestRejected');
    void run(() => supportApi.privacyRequests[kind](r.id, r.version, { response_summary: summary.trim() }), label).then(() => setSummary(''));
  };

  return <>
    <div className="phead"><div><button className="btn sm ghost" type="button" onClick={() => navigate('privacidad')}><Icon name="cl" size="sm" /> {t('back')}</button><h1>{r?.code ?? t('detailTitle')}</h1>{r ? <p>{typeLabel(r.request_type)} · {t('receivedDueAt', { received: dateTime(r.received_at), due: dateTime(r.due_at) })}</p> : null}</div></div>
    {detail.error ? <Note kind="warn" role="alert">{t('detailError')} {errorText(detail.error)} <button className="btn sm" type="button" onClick={detail.reload}>{t('retry')}</button></Note>
      : detail.loading || !r ? <Skeleton variant="table" rows={5} /> : <>
        <section className="card" style={{ marginBottom: 16 }}><div className="card-h"><h2 className="sec">{t('status')}</h2><Chip kind={statusTone(r.status)}>{statusLabel(r.status)}</Chip></div>
          <div className="card-b" style={{ display: 'flex', gap: 12, flexWrap: 'wrap', alignItems: 'center' }}>
            {r.identity_verified_at ? <Chip kind="ok">{t('identityVerifiedAt', { date: dateTime(r.identity_verified_at) })}</Chip> : <Chip kind="warn">{t('identityUnverified')}</Chip>}
            {canManage && !isClosed(r.status) && !r.identity_verified_at ? <button className="btn" type="button" disabled={busy} onClick={verify}><Icon name="shield" size="sm" /> {t('verifyIdentity')}</button> : null}
            <span className="sub">Ticket {r.ticket_id}</span>
          </div>
        </section>
        <section className="card" style={{ marginBottom: 16 }}><div className="card-h"><h2 className="sec">{t('holderData')}</h2></div><div className="card-b" style={{ display: 'grid', gridTemplateColumns: 'repeat(auto-fit, minmax(210px, 1fr))', gap: 14 }}>
          <Info label={t('name')} value={r.requester_name} /><Info label={t('document')} value={`${r.requester_document_type.toUpperCase()} ${r.requester_document_number}`} /><Info label={t('email')} value={r.requester_email} />
          <div style={{ gridColumn: '1 / -1' }}><small className="sub">{t('requestDetail')}</small><p style={{ whiteSpace: 'pre-wrap' }}>{r.detail}</p></div>
        </div></section>
        <section className="card"><div className="card-h"><h2 className="sec">{t('response')}</h2></div>
          {isClosed(r.status) ? <div className="card-b"><p className="sub">{t(r.status === 'answered' ? 'answeredOn' : 'rejectedOn', { date: dateTime(r.answered_at) })}</p><p style={{ whiteSpace: 'pre-wrap' }}>{r.response_summary}</p></div>
            : canManage ? (r.identity_verified_at
              ? <div className="card-b" style={{ display: 'grid', gap: 12 }}>
                  <label className="field">{t('summaryLabel')}<textarea className="textarea" rows={5} value={summary} onChange={(e) => setSummary(e.target.value)} maxLength={5000} /></label>
                  <div style={{ display: 'flex', gap: 10, flexWrap: 'wrap' }}>
                    <button className="btn primary" type="button" disabled={busy || !summary.trim()} onClick={() => resolve('answer')}>{busy ? t('saving') : t('recordAnswer')}</button>
                    <button className="btn danger" type="button" disabled={busy || !summary.trim()} onClick={() => resolve('reject')}>{t('reject')}</button>
                  </div>
                  <p className="sub">{t('identityRequired')}</p>
                </div>
              : <div className="card-b sub">{t('verifyFirst')}</div>)
            : <div className="card-b sub">{t('noPermission')}</div>}
        </section>
      </>}
  </>;
}

function Info({ label, value }: { label: string; value: string | null }) { return <div><small className="sub">{label}</small><div>{value || '—'}</div></div>; }
