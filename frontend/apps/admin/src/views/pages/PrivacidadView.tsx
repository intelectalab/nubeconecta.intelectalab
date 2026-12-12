import { useState, type FormEvent } from 'react';
import { isProblem, type PrivacyDocumentType, type PrivacyRequest, type PrivacyRequestInput, type PrivacyRequestStatus, type PrivacyRequestType } from '@hub/api';
import { useApp } from '../../app/context';
import type { ViewProps } from '../../app/routes';
import { Icon } from '../../components/Icon';
import { Chip, EmptyState, Note, PageHead, Select, Skeleton } from '../../components/ui';
import { errorText, useCan, useLoad, useLookups } from './clientes/shared';
import { supportApi } from './soporte/api';

const STATUS: [PrivacyRequestStatus, string][] = [['received', 'Recibida'], ['in_progress', 'En atención'], ['answered', 'Respondida'], ['rejected', 'Rechazada']];
const TYPE: [PrivacyRequestType, string][] = [['access', 'Acceso'], ['rectification', 'Rectificación'], ['cancellation', 'Cancelación'], ['opposition', 'Oposición']];
const statusLabel = (s: PrivacyRequestStatus) => STATUS.find(([v]) => v === s)?.[1] ?? s;
const typeLabel = (t: PrivacyRequestType) => TYPE.find(([v]) => v === t)?.[1] ?? t;
const statusTone = (s: PrivacyRequestStatus) => s === 'answered' ? 'ok' : s === 'rejected' ? 'warn' : s === 'received' ? 'info' : 'warn';
const dateTime = (s: string | null) => s ? new Date(s).toLocaleString('es-PE') : '—';
const isClosed = (s: PrivacyRequestStatus) => s === 'answered' || s === 'rejected';

export default function PrivacidadView({ param }: ViewProps) {
  return param ? <RequestDetail id={param} /> : <RequestInbox />;
}

function RequestInbox() {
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
      toast('Solicitud registrada', r.code);
      setCreating(false); list.reload(); navigate('privacidad', r.id);
    } catch (err) { toast(isProblem(err) && err.status === 422 ? 'Revise los campos' : 'No se pudo registrar la solicitud', errorText(err), 'err'); }
    finally { setBusy(false); }
  };

  return <>
    <PageHead crumbs={ [['Soporte', 'tickets'], ['Datos personales (ARCO)', 'privacidad']] } title="Datos personales (ARCO)" sub="Solicitudes de acceso, rectificación, cancelación u oposición (Ley 29733)." actions={can('complaints.privacy_request.create') ? <button className="btn primary" type="button" onClick={() => setCreating((v) => !v)}><Icon name="plus" size="sm" /> Registrar solicitud</button> : null} />
    {creating ? <form className="card card-b" onSubmit={create} style={{ display: 'grid', gap: 14, marginBottom: 16 }}>
      <h2 className="sec">Datos de la solicitud</h2>
      <div className="grid g-3">
        <label className="field">Marca<select className="select" name="brand_id" required defaultValue=""><option value="" disabled>Seleccione una marca</option>{brands.map((b) => <option key={b.id} value={b.id}>{b.name}</option>)}</select></label>
        <label className="field">Tipo (ARCO)<select className="select" name="request_type">{TYPE.map(([v, l]) => <option key={v} value={v}>{l}</option>)}</select></label>
        <label className="field">Canal de recepción<select className="select" name="channel" defaultValue="email"><option value="email">Correo</option><option value="web_form">Formulario web</option><option value="phone">Teléfono</option><option value="portal">Portal</option><option value="internal">Interno</option></select></label>
      </div>
      <h3 className="sec">Datos del titular</h3>
      <div className="grid g-3">
        <label className="field">Nombre completo<input className="input" name="requester_name" maxLength={255} required /></label>
        <label className="field">Tipo de documento<select className="select" name="requester_document_type"><option value="dni">DNI</option><option value="ce">Carné de extranjería</option><option value="passport">Pasaporte</option><option value="ruc">RUC</option></select></label>
        <label className="field">Número de documento<input className="input" name="requester_document_number" maxLength={40} required /></label>
        <label className="field">Correo<input className="input" name="requester_email" type="email" maxLength={255} required /></label>
        <label className="field">Plazo de respuesta en días (opcional)<input className="input" name="response_days" type="number" min="1" max="365" placeholder="Por defecto del sistema" /></label>
      </div>
      <label className="field">Detalle de la solicitud<textarea className="textarea" name="detail" rows={4} required /></label>
      <div><button className="btn primary" disabled={busy || brands.length === 0}>{busy ? 'Registrando…' : 'Registrar solicitud'}</button>{' '}<button className="btn" type="button" onClick={() => setCreating(false)}>Cancelar</button>{brands.length === 0 ? <span className="sub"> No hay marcas disponibles.</span> : null}</div>
    </form> : null}
    <section className="card" aria-busy={list.loading}>
      <div className="toolbar"><Select value={status} onChange={(v) => setStatus(v as PrivacyRequestStatus | '')} label="Estado" options={[['', 'Todos los estados'], ...STATUS]} /><Select value={type} onChange={(v) => setType(v as PrivacyRequestType | '')} label="Tipo" options={[['', 'Todos los tipos'], ...TYPE]} /><span className="count">{rows.length} {rows.length === 1 ? 'solicitud' : 'solicitudes'}</span></div>
      {list.error ? <div className="card-b"><Note kind="warn" role="alert">No se pudieron cargar las solicitudes: {errorText(list.error)} <button className="btn sm" type="button" onClick={list.reload}>Reintentar</button></Note></div>
        : list.loading ? <Skeleton variant="table" rows={6} />
          : rows.length ? <div className="tw"><table className="t"><thead><tr><th>Código</th><th>Tipo</th><th>Titular</th><th>Recepción / vence</th><th>Identidad</th><th>Estado</th><th /></tr></thead><tbody>{rows.map((r) => <tr key={r.id}>
            <td><button type="button" className="rowlink mono" onClick={() => navigate('privacidad', r.id)}>{r.code}</button></td>
            <td>{typeLabel(r.request_type)}</td>
            <td>{r.requester_name}<div className="sub">{r.requester_document_type.toUpperCase()} {r.requester_document_number}</div></td>
            <td className="nw">{dateTime(r.received_at)}<div className="sub">Vence {dateTime(r.due_at)}</div></td>
            <td>{r.identity_verified_at ? <Chip kind="ok">Verificada</Chip> : <Chip kind="warn">Sin verificar</Chip>}</td>
            <td><Chip kind={statusTone(r.status)}>{statusLabel(r.status)}</Chip></td>
            <td>{can('complaints.privacy_request.view') ? <button className="btn sm" type="button" onClick={() => navigate('privacidad', r.id)}>Ver</button> : null}</td>
          </tr>)}</tbody></table></div> : <EmptyState title="Sin solicitudes" text="No hay solicitudes que coincidan con el filtro." />}
    </section>
  </>;
}

function RequestDetail({ id }: { id: string }) {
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
      toast(isProblem(err) && err.status === 422 ? 'Revise los datos' : 'No se pudo completar la acción', errorText(err), 'err');
      if (isProblem(err) && (err.status === 409 || err.code === 'version_conflict')) detail.reload();
    } finally { setBusy(false); }
  };
  const verify = () => { if (r && window.confirm(`¿Confirmas que verificaste la identidad del titular de ${r.code}?`)) void run(() => supportApi.privacyRequests.verifyIdentity(r.id, r.version), 'Identidad verificada'); };
  const resolve = (kind: 'answer' | 'reject') => {
    if (!r || !summary.trim()) return;
    const label = kind === 'answer' ? 'Solicitud respondida' : 'Solicitud rechazada';
    void run(() => supportApi.privacyRequests[kind](r.id, r.version, { response_summary: summary.trim() }), label).then(() => setSummary(''));
  };

  return <>
    <div className="phead"><div><button className="btn sm ghost" type="button" onClick={() => navigate('privacidad')}><Icon name="cl" size="sm" /> Volver a solicitudes</button><h1>{r?.code ?? 'Detalle de solicitud'}</h1>{r ? <p>{typeLabel(r.request_type)} · Recibida {dateTime(r.received_at)} · Vence {dateTime(r.due_at)}</p> : null}</div></div>
    {detail.error ? <Note kind="warn" role="alert">No se pudo cargar la solicitud: {errorText(detail.error)} <button className="btn sm" type="button" onClick={detail.reload}>Reintentar</button></Note>
      : detail.loading || !r ? <Skeleton variant="table" rows={5} /> : <>
        <section className="card" style={{ marginBottom: 16 }}><div className="card-h"><h2 className="sec">Estado</h2><Chip kind={statusTone(r.status)}>{statusLabel(r.status)}</Chip></div>
          <div className="card-b" style={{ display: 'flex', gap: 12, flexWrap: 'wrap', alignItems: 'center' }}>
            {r.identity_verified_at ? <Chip kind="ok">Identidad verificada · {dateTime(r.identity_verified_at)}</Chip> : <Chip kind="warn">Identidad sin verificar</Chip>}
            {canManage && !isClosed(r.status) && !r.identity_verified_at ? <button className="btn" type="button" disabled={busy} onClick={verify}><Icon name="shield" size="sm" /> Verificar identidad</button> : null}
            <span className="sub">Ticket {r.ticket_id}</span>
          </div>
        </section>
        <section className="card" style={{ marginBottom: 16 }}><div className="card-h"><h2 className="sec">Datos del titular</h2></div><div className="card-b" style={{ display: 'grid', gridTemplateColumns: 'repeat(auto-fit, minmax(210px, 1fr))', gap: 14 }}>
          <Info label="Nombre" value={r.requester_name} /><Info label="Documento" value={`${r.requester_document_type.toUpperCase()} ${r.requester_document_number}`} /><Info label="Correo" value={r.requester_email} />
          <div style={{ gridColumn: '1 / -1' }}><small className="sub">Detalle de la solicitud</small><p style={{ whiteSpace: 'pre-wrap' }}>{r.detail}</p></div>
        </div></section>
        <section className="card"><div className="card-h"><h2 className="sec">Respuesta</h2></div>
          {isClosed(r.status) ? <div className="card-b"><p className="sub">{r.status === 'answered' ? 'Respondida' : 'Rechazada'} el {dateTime(r.answered_at)}.</p><p style={{ whiteSpace: 'pre-wrap' }}>{r.response_summary}</p></div>
            : canManage ? (r.identity_verified_at
              ? <div className="card-b" style={{ display: 'grid', gap: 12 }}>
                  <label className="field">Resumen de la respuesta o del motivo de rechazo<textarea className="textarea" rows={5} value={summary} onChange={(e) => setSummary(e.target.value)} maxLength={5000} /></label>
                  <div style={{ display: 'flex', gap: 10, flexWrap: 'wrap' }}>
                    <button className="btn primary" type="button" disabled={busy || !summary.trim()} onClick={() => resolve('answer')}>{busy ? 'Guardando…' : 'Registrar respuesta'}</button>
                    <button className="btn danger" type="button" disabled={busy || !summary.trim()} onClick={() => resolve('reject')}>Rechazar solicitud</button>
                  </div>
                  <p className="sub">Para responder o rechazar es obligatorio haber verificado antes la identidad del titular.</p>
                </div>
              : <div className="card-b sub">Verifica la identidad del titular para poder responder o rechazar.</div>)
            : <div className="card-b sub">No tienes permiso para gestionar esta solicitud.</div>}
        </section>
      </>}
  </>;
}

function Info({ label, value }: { label: string; value: string | null }) { return <div><small className="sub">{label}</small><div>{value || '—'}</div></div>; }
