import { useTranslation } from 'react-i18next';
import i18n from '../../i18n';
import { useState, type FormEvent } from 'react';
import { isProblem, type Complaint, type ComplaintDocumentType, type ComplaintInput, type ComplaintStatus, type ComplaintType } from '@hub/api';
import { hub } from '../../auth/client';
import { useApp } from '../../app/context';
import type { ViewProps } from '../../app/routes';
import { Icon } from '../../components/Icon';
import { Chip, EmptyState, Note, PageHead, Select, Skeleton } from '../../components/ui';
import { errorText, useCan, useLoad, useLookups } from './clientes/shared';
import { supportApi } from './soporte/api';

// Textos propios de la vista, co-ubicados en su espacio de nombres.
const NS = 'reclamos-view';
i18n.addResourceBundle('es', NS, {
  locale: 'es-PE',
  received: 'Recibido',
  inProgress: 'En atención',
  answered: 'Respondido',
  closed: 'Cerrado',
  sheetCreated: 'Hoja creada',
  checkFields: 'Revise los campos',
  createFailed: 'No se pudo crear la hoja',
  support: 'Soporte',
  book: 'Libro de Reclamaciones',
  sub: 'Hojas recibidas y respuestas oficiales.',
  newSheet: 'Nueva hoja',
  sheetData: 'Datos de la hoja',
  brand: 'Marca',
  selectBrand: 'Seleccione una marca',
  type: 'Tipo',
  claim: 'Reclamo',
  grievance: 'Queja',
  responseDays: 'Plazo de respuesta (días)',
  consumerData: 'Datos del consumidor',
  fullName: 'Nombre completo',
  documentType: 'Tipo de documento',
  ce: 'Carné de extranjería',
  passport: 'Pasaporte',
  documentNumber: 'Número de documento',
  email: 'Correo',
  phone: 'Teléfono',
  address: 'Domicilio',
  isMinor: 'El consumidor es menor de edad',
  guardian: 'Nombre del padre, madre o tutor (si es menor)',
  serviceAndRequest: 'Servicio y solicitud',
  product: 'Producto o servicio',
  amountCents: 'Importe en céntimos (opcional)',
  currency: 'Moneda',
  facts: 'Detalle de los hechos',
  consumerRequest: 'Pedido del consumidor',
  asTest: 'Crear como registro de prueba',
  testReason: 'Motivo de prueba (obligatorio si se marca)',
  creating: 'Creando…',
  createSheet: 'Crear hoja',
  cancel: 'Cancelar',
  noBrands: 'No hay marcas disponibles para seleccionar.',
  status: 'Estado',
  allStatuses: 'Todos los estados',
  sheetOne: 'hoja',
  sheetMany: 'hojas',
  listError: 'No se pudieron cargar las hojas:',
  retry: 'Reintentar',
  code: 'Código',
  consumer: 'Consumidor',
  detail: 'Detalle',
  receivedDue: 'Recepción / vence',
  test: 'Prueba',
  due: 'Vence {{date}}',
  view: 'Ver',
  empty: 'Sin hojas',
  emptyText: 'No hay hojas que coincidan con este estado.',
  attachmentUnavailable: 'El adjunto no está disponible',
  attachmentFailed: 'No se pudo abrir el adjunto',
  updateFailed: 'No se pudo actualizar',
  responseSent: 'Respuesta oficial enviada',
  emailSentTo: 'Correo enviado a {{email}}',
  responseFailed: 'No se pudo registrar la respuesta',
  confirmDelete: '¿Eliminar la hoja de prueba {{code}}? Esta acción no se puede deshacer.',
  deleted: 'Hoja de prueba eliminada',
  deleteFailed: 'No se pudo eliminar',
  back: 'Volver a hojas',
  sheetDetail: 'Detalle de hoja',
  receivedAt: 'Recibido {{date}}',
  detailError: 'No se pudo cargar la hoja:',
  management: 'Estado y gestión',
  changeStatus: 'Cambiar estado',
  statusUpdated: 'Estado actualizado',
  close: 'Cerrar',
  testRecord: 'Registro de prueba',
  reasonToMark: 'Motivo para marcar como prueba',
  markedTest: 'Marcada como prueba',
  markTest: 'Marcar como prueba',
  deleteTest: 'Eliminar prueba',
  deadline: 'Plazo: {{n}} días · vence {{date}} · ticket {{ticket}}',
  name: 'Nombre',
  document: 'Documento',
  minor: 'Menor de edad',
  yesGuardian: 'Sí · tutor: {{name}}',
  no: 'No',
  service: 'Servicio',
  amount: 'Importe',
  responses: 'Respuestas oficiales',
  response: 'Respuesta oficial',
  sentTo: 'Enviada a {{email}}',
  final: 'Final',
  viewAttachment: 'Ver adjunto',
  noResponses: 'Todavía no hay respuestas registradas.',
  replyLabel: 'Respuesta al consumidor',
  evidence: 'Evidencia adjunta (opcional · imagen o PDF, máx. 10 MB)',
  previewReply: 'Previsualizar respuesta',
  preview: 'Vista previa',
  willAttach: 'Se adjuntará: {{name}}',
  recording: 'Registrando…',
  sendResponse: 'Registrar y enviar respuesta oficial',
  edit: 'Editar',
}, true, true);
i18n.addResourceBundle('en', NS, {
  locale: 'en-US',
  received: 'Received',
  inProgress: 'In progress',
  answered: 'Answered',
  closed: 'Closed',
  sheetCreated: 'Sheet created',
  checkFields: 'Check the fields',
  createFailed: 'Could not create the sheet',
  support: 'Support',
  book: 'Complaints Book',
  sub: 'Received sheets and official responses.',
  newSheet: 'New sheet',
  sheetData: 'Sheet details',
  brand: 'Brand',
  selectBrand: 'Select a brand',
  type: 'Type',
  claim: 'Claim',
  grievance: 'Grievance',
  responseDays: 'Response deadline (days)',
  consumerData: 'Consumer details',
  fullName: 'Full name',
  documentType: 'Document type',
  ce: 'Foreign resident card',
  passport: 'Passport',
  documentNumber: 'Document number',
  email: 'Email',
  phone: 'Phone',
  address: 'Address',
  isMinor: 'The consumer is a minor',
  guardian: 'Name of parent or guardian (if a minor)',
  serviceAndRequest: 'Service and request',
  product: 'Product or service',
  amountCents: 'Amount in cents (optional)',
  currency: 'Currency',
  facts: 'Description of the facts',
  consumerRequest: 'Consumer request',
  asTest: 'Create as a test record',
  testReason: 'Test reason (required if checked)',
  creating: 'Creating…',
  createSheet: 'Create sheet',
  cancel: 'Cancel',
  noBrands: 'There are no brands available to select.',
  status: 'Status',
  allStatuses: 'All statuses',
  sheetOne: 'sheet',
  sheetMany: 'sheets',
  listError: 'Could not load the sheets:',
  retry: 'Retry',
  code: 'Code',
  consumer: 'Consumer',
  detail: 'Details',
  receivedDue: 'Received / due',
  test: 'Test',
  due: 'Due {{date}}',
  view: 'View',
  empty: 'No sheets',
  emptyText: 'No sheets match this status.',
  attachmentUnavailable: 'The attachment is not available',
  attachmentFailed: 'Could not open the attachment',
  updateFailed: 'Could not update',
  responseSent: 'Official response sent',
  emailSentTo: 'Email sent to {{email}}',
  responseFailed: 'Could not record the response',
  confirmDelete: 'Delete test sheet {{code}}? This action cannot be undone.',
  deleted: 'Test sheet deleted',
  deleteFailed: 'Could not delete',
  back: 'Back to sheets',
  sheetDetail: 'Sheet details',
  receivedAt: 'Received {{date}}',
  detailError: 'Could not load the sheet:',
  management: 'Status and handling',
  changeStatus: 'Change status',
  statusUpdated: 'Status updated',
  close: 'Close',
  testRecord: 'Test record',
  reasonToMark: 'Reason for marking as test',
  markedTest: 'Marked as test',
  markTest: 'Mark as test',
  deleteTest: 'Delete test',
  deadline: 'Deadline: {{n}} days · due {{date}} · ticket {{ticket}}',
  name: 'Name',
  document: 'Document',
  minor: 'Minor',
  yesGuardian: 'Yes · guardian: {{name}}',
  no: 'No',
  service: 'Service',
  amount: 'Amount',
  responses: 'Official responses',
  response: 'Official response',
  sentTo: 'Sent to {{email}}',
  final: 'Final',
  viewAttachment: 'View attachment',
  noResponses: 'No responses recorded yet.',
  replyLabel: 'Response to the consumer',
  evidence: 'Attached evidence (optional · image or PDF, max. 10 MB)',
  previewReply: 'Preview response',
  preview: 'Preview',
  willAttach: 'Will be attached: {{name}}',
  recording: 'Recording…',
  sendResponse: 'Record and send official response',
  edit: 'Edit',
}, true, true);
const tr = (key: string, opts?: Record<string, unknown>): string => String(i18n.t(key, { ns: NS, ...opts }));

const statusOptions = (): [ComplaintStatus, string][] => [['received', tr('received')], ['in_progress', tr('inProgress')], ['answered', tr('answered')], ['closed', tr('closed')]];
const statusLabel = (s: ComplaintStatus) => statusOptions().find(([value]) => value === s)?.[1] ?? s;
const dateTime = (s: string | null) => s ? new Date(s).toLocaleString(tr('locale')) : '—';
const escapeHtml = (value: string) => value.replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;').replace(/'/g, '&#39;');
const bodyHtml = (value: string) => value.split(/\r?\n\s*\r?\n/).map((p) => `<p>${escapeHtml(p).replace(/\r?\n/g, '<br>')}</p>`).join('');

export default function ReclamosView({ param }: ViewProps) {
  return param ? <ComplaintDetail id={param} /> : <ComplaintInbox />;
}

function ComplaintInbox() {
  const { t } = useTranslation(NS);
  const { toast, navigate } = useApp();
  const can = useCan();
  const { brands } = useLookups();
  const [status, setStatus] = useState<ComplaintStatus | ''>('');
  const [creating, setCreating] = useState(false);
  const [busy, setBusy] = useState(false);
  const [isMinor, setIsMinor] = useState(false);
  const list = useLoad(() => supportApi.complaints.list({ size: 50, filter: { status } }), [status]);
  const rows = list.data?.data ?? [];

  const create = async (e: FormEvent<HTMLFormElement>) => {
    e.preventDefault(); setBusy(true);
    const form = new FormData(e.currentTarget);
    const amount = String(form.get('amount_minor') ?? '').trim();
    const minor = form.get('is_minor') === 'on';
    const isTest = form.get('is_test') === 'on';
    const input: ComplaintInput = {
      brand_id: String(form.get('brand_id') ?? ''), complaint_type: String(form.get('complaint_type')) as ComplaintType,
      consumer_name: String(form.get('consumer_name') ?? '').trim(), consumer_document_type: String(form.get('consumer_document_type')) as ComplaintDocumentType,
      consumer_document_number: String(form.get('consumer_document_number') ?? '').trim(), consumer_address: String(form.get('consumer_address') ?? '').trim(),
      consumer_email: String(form.get('consumer_email') ?? '').trim(), consumer_phone: String(form.get('consumer_phone') ?? '').trim() || null,
      is_minor: minor, guardian_name: String(form.get('guardian_name') ?? '').trim() || null,
      service_description: String(form.get('service_description') ?? '').trim(), amount_minor: amount ? Number(amount) : null,
      currency: amount ? String(form.get('currency')) as 'PEN' | 'USD' : null,
      detail: String(form.get('detail') ?? '').trim(), consumer_request: String(form.get('consumer_request') ?? '').trim(),
      response_days: Number(form.get('response_days')), is_test: isTest,
      test_reason: isTest ? String(form.get('test_reason') ?? '').trim() : null,
    };
    try {
      const complaint = await supportApi.complaints.create(input);
      toast(t('sheetCreated'), complaint.code);
      setCreating(false); list.reload(); navigate('reclamos', complaint.id);
    } catch (err) { toast(isProblem(err) && err.status === 422 ? t('checkFields') : t('createFailed'), errorText(err), 'err'); }
    finally { setBusy(false); }
  };

  return <>
    <PageHead crumbs={ [[t('support'), 'tickets'], [t('book'), 'reclamos']] } title={t('book')} sub={t('sub')} actions={can('complaints.complaint.create') ? <button className="btn primary" type="button" onClick={() => setCreating((v) => !v)}><Icon name="plus" size="sm" /> {t('newSheet')}</button> : null} />
    {creating ? <form className="card card-b" onSubmit={create} style={{ display: 'grid', gap: 14, marginBottom: 16 }}>
      <h2 className="sec">{t('sheetData')}</h2>
      <div className="grid g-3">
        <label className="field">{t('brand')}<select className="select" name="brand_id" required defaultValue=""><option value="" disabled>{t('selectBrand')}</option>{brands.map((b) => <option key={b.id} value={b.id}>{b.name}</option>)}</select></label>
        <label className="field">{t('type')}<select className="select" name="complaint_type"><option value="claim">{t('claim')}</option><option value="grievance">{t('grievance')}</option></select></label>
        <label className="field">{t('responseDays')}<input className="input" name="response_days" type="number" min="1" max="365" defaultValue="30" required /></label>
      </div>
      <h3 className="sec">{t('consumerData')}</h3>
      <div className="grid g-3">
        <label className="field">{t('fullName')}<input className="input" name="consumer_name" maxLength={255} required /></label>
        <label className="field">{t('documentType')}<select className="select" name="consumer_document_type"><option value="dni">DNI</option><option value="ce">{t('ce')}</option><option value="passport">{t('passport')}</option><option value="ruc">RUC</option></select></label>
        <label className="field">{t('documentNumber')}<input className="input" name="consumer_document_number" maxLength={40} required /></label>
        <label className="field">{t('email')}<input className="input" name="consumer_email" type="email" maxLength={255} required /></label>
        <label className="field">{t('phone')}<input className="input" name="consumer_phone" maxLength={50} /></label>
        <label className="field">{t('address')}<input className="input" name="consumer_address" maxLength={1000} required /></label>
      </div>
      <label className="check"><input type="checkbox" name="is_minor" checked={isMinor} onChange={(e) => setIsMinor(e.target.checked)} /> {t('isMinor')}</label>
      <label className="field">{t('guardian')}<input className="input" name="guardian_name" maxLength={255} required={isMinor} /></label>
      <h3 className="sec">{t('serviceAndRequest')}</h3>
      <label className="field">{t('product')}<input className="input" name="service_description" required /></label>
      <div className="grid g-3">
        <label className="field">{t('amountCents')}<input className="input" name="amount_minor" type="number" min="0" step="1" /></label>
        <label className="field">{t('currency')}<select className="select" name="currency"><option value="PEN">PEN</option><option value="USD">USD</option></select></label>
      </div>
      <label className="field">{t('facts')}<textarea className="textarea" name="detail" rows={4} required /></label>
      <label className="field">{t('consumerRequest')}<textarea className="textarea" name="consumer_request" rows={3} required /></label>
      <label className="check"><input type="checkbox" name="is_test" /> {t('asTest')}</label>
      <label className="field">{t('testReason')}<input className="input" name="test_reason" maxLength={1000} /></label>
      <div><button className="btn primary" disabled={busy || brands.length === 0}>{busy ? t('creating') : t('createSheet')}</button>{' '}<button className="btn" type="button" onClick={() => setCreating(false)}>{t('cancel')}</button>{brands.length === 0 ? <span className="sub"> {t('noBrands')}</span> : null}</div>
    </form> : null}
    <section className="card" aria-busy={list.loading}>
      <div className="toolbar"><Select value={status} onChange={(v) => setStatus(v as ComplaintStatus | '')} label={t('status')} options={[['', t('allStatuses')], ...statusOptions()]} /><span className="count">{rows.length} {rows.length === 1 ? t('sheetOne') : t('sheetMany')}</span></div>
      {list.error ? <div className="card-b"><Note kind="warn" role="alert">{t('listError')} {errorText(list.error)} <button className="btn sm" type="button" onClick={list.reload}>{t('retry')}</button></Note></div>
        : list.loading ? <Skeleton variant="table" rows={6} />
          : rows.length ? <div className="tw"><table className="t"><thead><tr><th>{t('code')}</th><th>{t('type')}</th><th>{t('consumer')}</th><th>{t('detail')}</th><th>{t('receivedDue')}</th><th>{t('status')}</th><th /></tr></thead><tbody>{rows.map((c) => <tr key={c.id}>
            <td><button type="button" className="rowlink mono" onClick={() => navigate('reclamos', c.id)}>{c.code}</button>{c.is_test ? <div><Chip kind="warn">{t('test')}</Chip></div> : null}</td>
            <td>{c.complaint_type === 'claim' ? t('claim') : t('grievance')}</td><td>{c.consumer_name}<div className="sub">{c.consumer_document_type.toUpperCase()} {c.consumer_document_number}</div></td>
            <td className="sub">{c.detail}</td><td className="nw">{dateTime(c.received_at)}<div className="sub">{t('due', { date: dateTime(c.due_at) })}</div></td><td><Chip kind={c.status === 'answered' || c.status === 'closed' ? 'ok' : c.status === 'received' ? 'info' : 'warn'}>{statusLabel(c.status)}</Chip></td>
            <td>{can('complaints.complaint.view') ? <button className="btn sm" type="button" onClick={() => navigate('reclamos', c.id)}>{t('view')}</button> : null}</td>
          </tr>)}</tbody></table></div> : <EmptyState title={t('empty')} text={t('emptyText')} />}
    </section>
  </>;
}

function ComplaintDetail({ id }: { id: string }) {
  const { t } = useTranslation(NS);
  const { navigate, toast } = useApp();
  const can = useCan();
  const detail = useLoad(() => supportApi.complaints.get(id), [id]);
  const [reply, setReply] = useState('');
  const [preview, setPreview] = useState<{ body: string; previewedAt: string } | null>(null);
  const [testReason, setTestReason] = useState('');
  const [evidence, setEvidence] = useState<File | null>(null);
  const [busy, setBusy] = useState(false);
  const c = detail.data;
  const canAttach = can('identity.file.create');
  const openFile = async (fileId: string) => {
    try { const f = await hub.files.get(fileId); if (f.url) window.open(f.url, '_blank', 'noopener'); else toast(t('attachmentUnavailable'), '', 'err'); }
    catch (err) { toast(t('attachmentFailed'), errorText(err), 'err'); }
  };
  const update = async (input: Partial<Pick<Complaint, 'status' | 'is_test' | 'test_reason'>>, success: string) => {
    if (!c) return;
    setBusy(true);
    try { await supportApi.complaints.update(c.id, c.version, input); toast(success); detail.reload(); }
    catch (err) { toast(isProblem(err) && err.status === 422 ? t('checkFields') : t('updateFailed'), errorText(err), 'err'); if (isProblem(err) && (err.status === 409 || err.code === 'version_conflict')) detail.reload(); }
    finally { setBusy(false); }
  };
  const sendResponse = async () => {
    if (!c || !preview) return;
    setBusy(true);
    try {
      let file_id: string | undefined;
      if (evidence) { const f = await hub.files.upload(evidence, { visibility: 'customer' }); file_id = f.id; }
      await supportApi.complaints.responses.add(c.id, { body: preview.body, body_html: bodyHtml(preview.body), previewed_at: preview.previewedAt, is_final: true, file_id });
      toast(t('responseSent'), t('emailSentTo', { email: c.consumer_email })); setReply(''); setPreview(null); setEvidence(null); detail.reload();
    } catch (err) { toast(isProblem(err) && err.status === 422 ? t('checkFields') : t('responseFailed'), errorText(err), 'err'); if (isProblem(err) && (err.status === 409 || err.code === 'version_conflict')) detail.reload(); }
    finally { setBusy(false); }
  };
  const remove = async () => {
    if (!c || !c.is_test || !window.confirm(t('confirmDelete', { code: c.code }))) return;
    setBusy(true);
    try { await supportApi.complaints.remove(c.id, c.version); toast(t('deleted'), c.code, 'warn'); navigate('reclamos'); }
    catch (err) { toast(isProblem(err) && err.status === 422 ? t('checkFields') : t('deleteFailed'), errorText(err), 'err'); if (isProblem(err) && (err.status === 409 || err.code === 'version_conflict')) detail.reload(); }
    finally { setBusy(false); }
  };
  return <>
    <div className="phead"><div><button className="btn sm ghost" type="button" onClick={() => navigate('reclamos')}><Icon name="cl" size="sm" /> {t('back')}</button><h1>{c?.code ?? t('sheetDetail')}</h1>{c ? <p>{c.number} · {c.complaint_type === 'claim' ? t('claim') : t('grievance')} · {t('receivedAt', { date: dateTime(c.received_at) })}</p> : null}</div></div>
    {detail.error ? <Note kind="warn" role="alert">{t('detailError')} {errorText(detail.error)} <button className="btn sm" type="button" onClick={detail.reload}>{t('retry')}</button></Note>
      : detail.loading || !c ? <Skeleton variant="table" rows={5} /> : <>
        <section className="card" style={{ marginBottom: 16 }}><div className="card-h"><h2 className="sec">{t('management')}</h2><Chip kind={c.status === 'answered' || c.status === 'closed' ? 'ok' : 'warn'}>{statusLabel(c.status)}</Chip></div>
          <div className="card-b" style={{ display: 'flex', gap: 12, flexWrap: 'wrap', alignItems: 'end' }}>
            {can('complaints.complaint.update') ? <label className="field">{t('changeStatus')}<select className="select" value={c.status} disabled={busy} onChange={(e) => void update({ status: e.target.value as ComplaintStatus }, t('statusUpdated'))}>
              <option value={c.status}>{statusLabel(c.status)}</option>{c.status === 'received' ? <option value="in_progress">{t('inProgress')}</option> : null}{c.status === 'answered' ? <option value="closed">{t('close')}</option> : null}</select></label> : null}
            {c.is_test ? <Chip kind="warn">{t('testRecord')}{c.test_reason ? `: ${c.test_reason}` : ''}</Chip> : null}
            {can('complaints.complaint.update') && !c.is_test ? <><label className="field">{t('reasonToMark')}<input className="input" value={testReason} onChange={(e) => setTestReason(e.target.value)} maxLength={1000} /></label><button className="btn" type="button" disabled={busy || !testReason.trim()} onClick={() => void update({ is_test: true, test_reason: testReason.trim() }, t('markedTest'))}>{t('markTest')}</button></> : null}
            {c.is_test && can('complaints.complaint.delete') ? <button className="btn danger" type="button" disabled={busy} onClick={() => void remove()}><Icon name="trash" size="sm" /> {t('deleteTest')}</button> : null}
            <span className="sub">{t('deadline', { n: c.response_days, date: dateTime(c.due_at), ticket: c.ticket_id })}</span>
          </div>
        </section>
        <section className="card" style={{ marginBottom: 16 }}><div className="card-h"><h2 className="sec">{t('consumerData')}</h2></div><div className="card-b" style={{ display: 'grid', gridTemplateColumns: 'repeat(auto-fit, minmax(210px, 1fr))', gap: 14 }}>
          <Info label={t('name')} value={c.consumer_name} /><Info label={t('document')} value={`${c.consumer_document_type.toUpperCase()} ${c.consumer_document_number}`} /><Info label={t('email')} value={c.consumer_email} /><Info label={t('phone')} value={c.consumer_phone} /><Info label={t('address')} value={c.consumer_address} /><Info label={t('minor')} value={c.is_minor ? t('yesGuardian', { name: c.guardian_name ?? '—' }) : t('no')} /><Info label={t('service')} value={c.service_description} /><Info label={t('amount')} value={c.amount_minor === null ? null : `${(c.amount_minor / 100).toFixed(2)} ${c.currency ?? ''}`} />
          <div style={{ gridColumn: '1 / -1' }}><small className="sub">{t('detail')}</small><p style={{ whiteSpace: 'pre-wrap' }}>{c.detail}</p></div><div style={{ gridColumn: '1 / -1' }}><small className="sub">{t('consumerRequest')}</small><p style={{ whiteSpace: 'pre-wrap' }}>{c.consumer_request}</p></div>
        </div></section>
        <section className="card" style={{ marginBottom: 16 }}><div className="card-h"><h2 className="sec">{t('responses')}</h2></div>
          {c.responses.length ? <ol className="thread" aria-label={t('responses')}>{c.responses.map((r) => <li key={r.id} className="msg agente"><div className="mh"><b>{t('response')}</b><time>{dateTime(r.sent_at)}</time></div><p style={{ whiteSpace: 'pre-wrap' }}>{r.body}</p><div className="sub">{t('sentTo', { email: r.sent_to_email })}{r.is_final ? ` · ${t('final')}` : ''}{r.file_id ? <> · <button type="button" className="rowlink" onClick={() => void openFile(r.file_id!)}>{t('viewAttachment')}</button></> : ''}</div></li>)}</ol> : <div className="card-b sub">{t('noResponses')}</div>}
          {can('complaints.complaint_response.create') && c.status !== 'answered' && c.status !== 'closed' ? <form className="composer" onSubmit={(e) => { e.preventDefault(); setPreview({ body: reply.trim(), previewedAt: new Date().toISOString() }); }}><label className="field">{t('replyLabel')}<textarea className="textarea" rows={5} required value={reply} onChange={(e) => { setReply(e.target.value); setPreview(null); }} /></label>{canAttach ? <label className="field">{t('evidence')}<input className="input" type="file" accept="image/jpeg,image/png,image/webp,application/pdf" onChange={(e) => setEvidence(e.target.files?.[0] ?? null)} /></label> : null}<div style={{ display: 'flex', justifyContent: 'flex-end' }}><button className="btn" type="submit" disabled={!reply.trim()}>{t('previewReply')}</button></div></form> : null}
          {preview ? <div className="card-b" style={{ borderTop: '1px solid var(--line)' }}><h3 className="sec">{t('preview')} · {dateTime(preview.previewedAt)}</h3><p style={{ whiteSpace: 'pre-wrap' }}>{preview.body}</p>{evidence ? <p className="sub">{t('willAttach', { name: evidence.name })}</p> : null}<button className="btn primary" type="button" disabled={busy} onClick={() => void sendResponse()}>{busy ? t('recording') : t('sendResponse')}</button>{' '}<button className="btn" type="button" onClick={() => setPreview(null)}>{t('edit')}</button></div> : null}
        </section>
      </>}
  </>;
}

function Info({ label, value }: { label: string; value: string | null }) { return <div><small className="sub">{label}</small><div>{value || '—'}</div></div>; }
