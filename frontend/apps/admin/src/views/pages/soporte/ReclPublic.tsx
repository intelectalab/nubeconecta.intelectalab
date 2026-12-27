/**
 * Vista pública del Libro de Reclamaciones (prototipo pubForm/pubDoc l.3222-3262):
 * hoja virtual tal como la ve el consumidor en la web de cada marca. Los envíos
 * son simulados y se registran marcados como prueba.
 */
import { useState, type FormEvent, type ReactNode } from 'react';
import { useTranslation } from 'react-i18next';
import i18n from '../../../i18n';
import { useApp } from '../../../app/context';
import { useActions } from '../../../app/actions';
import { EMPRESA, NOW, RCOUNT, RECL, TODAY, fD, fT, moneyRaw, mwBtnCls, reclCfg, reclDue, type BrandId } from '../../../data';
import { MwLogo, type ReclX } from './shared';

const NS = 'soporte-recl-public';
i18n.addResourceBundle('es', NS, {
  required: 'Campo obligatorio.',
  errDni: 'El DNI tiene 8 dígitos.',
  errMail: 'Correo no válido.',
  errPhone: 'Teléfono no válido.',
  errAmount: 'Monto no válido.',
  errKind: 'Elija reclamo o queja.',
  errAccept: 'Debe aceptar la declaración.',
  checkForm: 'Revise el formulario',
  fieldsToFix: '{{n}} campos por corregir',
  registered: 'Hoja de reclamación registrada',
  registeredText: '{{id}} · marcada como prueba en el registro interno',
  bookTitle: 'Libro de Reclamaciones',
  virtualSheet: 'Hoja de reclamación virtual',
  date: 'Fecha:',
  sec1: '1. Identificación del consumidor reclamante',
  firstNames: 'Nombres *',
  lastNames: 'Apellidos *',
  docType: 'Tipo de documento',
  docForeign: 'Carné de extranjería',
  docPassport: 'Pasaporte',
  docNumber: 'Número de documento *',
  docNumberPh: '8 dígitos para DNI',
  address: 'Domicilio *',
  phone: 'Teléfono *',
  email: 'Correo electrónico *',
  minor: 'Soy menor de edad',
  guardianName: 'Nombre del padre, madre o apoderado *',
  guardianDoc: 'Documento del apoderado *',
  sec2: '2. Identificación del bien contratado',
  goodType: 'Tipo de bien',
  type: 'Tipo',
  product: 'Producto',
  service: 'Servicio',
  amountSoles: 'Monto reclamado (S/)',
  serviceDesc: 'Descripción del servicio *',
  serviceDescPh: 'Ej. Hosting Pyme, dominio .pe',
  sec3: '3. Detalle de la reclamación y pedido del consumidor',
  sheetType: 'Tipo de hoja',
  typeReq: 'Tipo *',
  claim: 'Reclamo',
  complaint: 'Queja',
  claimLabel: 'Reclamo:',
  claimText: 'disconformidad relacionada con los productos o servicios.',
  complaintLabel: 'Queja:',
  complaintText: 'disconformidad no relacionada con los productos o servicios, o malestar respecto a la atención.',
  detailReq: 'Detalle *',
  requestReq: 'Pedido *',
  accept: 'Declaro que los datos consignados son verdaderos y acepto el tratamiento de mis datos para atender esta hoja. *',
  legal: 'La formulación del reclamo no impide acudir a otras vías de solución de controversias ni es requisito previo para interponer una denuncia ante el INDECOPI. El proveedor deberá dar respuesta en un plazo no mayor a {{days}} días {{unit}}.',
  unitBusiness: 'hábiles',
  unitCalendar: 'calendario',
  submit: 'Enviar hoja de reclamación',
  fillSample: 'Autocompletar ejemplo',
  sheetNo: 'Hoja de reclamación N.° {{id}}',
  docSec1: '1. Identificación del consumidor',
  name: 'Nombre',
  document: 'Documento',
  addressCol: 'Domicilio',
  phoneMail: 'Teléfono · correo',
  guardian: 'Apoderado',
  docSec2: '2. Bien contratado',
  amount: 'Monto reclamado',
  description: 'Descripción',
  docSec3: '3. Detalle',
  detail: 'Detalle',
  request: 'Pedido',
  docSec4: '4. Observaciones y acciones del proveedor',
  pending: 'Pendiente · plazo de respuesta hasta el {{date}}',
  copySent: 'Enviamos una constancia de esta hoja a',
  keepNumber: 'Conserve el número {{id}} para su seguimiento.',
  download: 'Descargar constancia (PDF)',
  another: 'Registrar otra hoja',
  seeInternal: 'Ver en el registro interno',
}, true, true);
i18n.addResourceBundle('en', NS, {
  required: 'This field is required.',
  errDni: 'The DNI has 8 digits.',
  errMail: 'Invalid email.',
  errPhone: 'Invalid phone number.',
  errAmount: 'Invalid amount.',
  errKind: 'Choose claim or complaint.',
  errAccept: 'You must accept the statement.',
  checkForm: 'Check the form',
  fieldsToFix: '{{n}} fields to fix',
  registered: 'Complaint sheet registered',
  registeredText: '{{id}} · marked as a test in the internal register',
  bookTitle: 'Complaints Book',
  virtualSheet: 'Online complaint sheet',
  date: 'Date:',
  sec1: '1. Consumer filing the complaint',
  firstNames: 'First names *',
  lastNames: 'Last names *',
  docType: 'Document type',
  docForeign: 'Foreign resident card',
  docPassport: 'Passport',
  docNumber: 'Document number *',
  docNumberPh: '8 digits for DNI',
  address: 'Address *',
  phone: 'Phone *',
  email: 'Email *',
  minor: 'I am a minor',
  guardianName: 'Name of parent or legal guardian *',
  guardianDoc: 'Guardian document *',
  sec2: '2. Contracted product or service',
  goodType: 'Item type',
  type: 'Type',
  product: 'Product',
  service: 'Service',
  amountSoles: 'Amount claimed (S/)',
  serviceDesc: 'Service description *',
  serviceDescPh: 'E.g. SMB hosting, .pe domain',
  sec3: '3. Complaint details and consumer request',
  sheetType: 'Sheet type',
  typeReq: 'Type *',
  claim: 'Claim',
  complaint: 'Complaint',
  claimLabel: 'Claim:',
  claimText: 'dissatisfaction related to the products or services.',
  complaintLabel: 'Complaint:',
  complaintText: 'dissatisfaction not related to the products or services, or discontent with the customer care.',
  detailReq: 'Details *',
  requestReq: 'Request *',
  accept: 'I declare that the information provided is true and I consent to the processing of my data to handle this sheet. *',
  legal: 'Filing a claim does not prevent you from using other dispute resolution channels, nor is it a prerequisite for filing a report with INDECOPI. The provider must respond within no more than {{days}} {{unit}} days.',
  unitBusiness: 'business',
  unitCalendar: 'calendar',
  submit: 'Submit complaint sheet',
  fillSample: 'Fill in example',
  sheetNo: 'Complaint sheet No. {{id}}',
  docSec1: '1. Consumer identification',
  name: 'Name',
  document: 'Document',
  addressCol: 'Address',
  phoneMail: 'Phone · email',
  guardian: 'Guardian',
  docSec2: '2. Contracted product or service',
  amount: 'Amount claimed',
  description: 'Description',
  docSec3: '3. Details',
  detail: 'Details',
  request: 'Request',
  docSec4: '4. Provider notes and actions',
  pending: 'Pending · response due by {{date}}',
  copySent: 'We sent a copy of this sheet to',
  keepNumber: 'Keep number {{id}} for follow-up.',
  download: 'Download copy (PDF)',
  another: 'File another sheet',
  seeInternal: 'View in the internal register',
}, true, true);

// Valores guardados en la hoja (no se traducen) → clave de su etiqueta.
const GOOD_KEY: Record<string, string> = { Producto: 'product', Servicio: 'service' };
const KIND_KEY: Record<string, string> = { Reclamo: 'claim', Queja: 'complaint' };
const DOC_KEY: Record<string, string> = { 'Carné de extranjería': 'docForeign', Pasaporte: 'docPassport' };

type FormState = Record<'pb_nom' | 'pb_ape' | 'pb_dt' | 'pb_dn' | 'pb_dom' | 'pb_tel' | 'pb_mail' | 'pb_ap' | 'pb_apd' | 'pb_mon' | 'pb_bd' | 'pb_det' | 'pb_ped' | 'tipo' | 'bien', string> & { acc: boolean; menor: boolean };
const EMPTY: FormState = { pb_nom: '', pb_ape: '', pb_dt: 'DNI', pb_dn: '', pb_dom: '', pb_tel: '', pb_mail: '', pb_ap: '', pb_apd: '', pb_mon: '', pb_bd: '', pb_det: '', pb_ped: '', tipo: '', bien: 'Servicio', acc: false, menor: false };
const SAMPLE: Partial<FormState> = {
  pb_nom: 'Lucía', pb_ape: 'Ramos Quispe', pb_dt: 'DNI', pb_dn: '45879123', pb_dom: 'Jr. Puno 455, Cercado de Lima', pb_tel: '987 654 321', pb_mail: 'lucia.ramos@correo.pe', pb_mon: '89',
  pb_bd: 'Certificado SSL DV estándar', pb_det: 'Pagué la renovación del SSL hace 5 días y el sitio sigue mostrando «no seguro».', pb_ped: 'Instalación inmediata del certificado o devolución del pago.', tipo: 'Reclamo', bien: 'Servicio', acc: true, pb_ap: '', pb_apd: '',
};

export function PubForm({ brand, onCreated }: { brand: BrandId; onCreated: (id: string) => void }) {
  const { t } = useTranslation(NS);
  const { toast, refresh } = useApp();
  const [f, setF] = useState<FormState>(EMPTY);
  const [err, setErr] = useState<Record<string, string>>({});
  const set = <K extends keyof FormState>(k: K, v: FormState[K]) => setF((o) => ({ ...o, [k]: v }));

  const F = (id: keyof FormState & string, l: string, inp: ReactNode, full?: boolean) => (
    <label className={`field${full ? ' full' : ''}`} htmlFor={id}>
      {l}
      {inp}
      <span className="err" id={`pe_${id}`}>
        {err[id] || ''}
      </span>
    </label>
  );
  const I = (id: 'pb_nom' | 'pb_ape' | 'pb_dn' | 'pb_dom' | 'pb_tel' | 'pb_mail' | 'pb_ap' | 'pb_apd' | 'pb_bd', type = 'text', ph?: string) => (
    <input className="input" id={id} type={type} placeholder={ph} value={f[id]} aria-invalid={err[id] ? true : undefined} aria-describedby={`pe_${id}`} onChange={(e) => set(id, e.target.value)} />
  );

  const submit = (e: FormEvent) => {
    e.preventDefault();
    const o = f;
    const er: Record<string, string> = {};
    const req = (k: keyof FormState & string) => {
      if (!String(o[k] || '').trim()) er[k] = t('required');
    };
    (['pb_nom', 'pb_ape', 'pb_dn', 'pb_dom', 'pb_tel', 'pb_mail', 'pb_bd', 'pb_det', 'pb_ped'] as const).forEach((k) => req(k));
    if (o.pb_dt === 'DNI' && o.pb_dn && !/^\d{8}$/.test(o.pb_dn)) er.pb_dn = t('errDni');
    if (o.pb_mail && !/^[^@\s]+@[^@\s]+\.[a-z]{2,}$/i.test(o.pb_mail)) er.pb_mail = t('errMail');
    if (o.pb_tel && !/^[\d\s+()-]{7,}$/.test(o.pb_tel)) er.pb_tel = t('errPhone');
    if (o.menor) {
      req('pb_ap');
      req('pb_apd');
    }
    if (o.pb_mon && !(+o.pb_mon >= 0)) er.pb_mon = t('errAmount');
    if (!o.tipo) er.pb_tipo = t('errKind');
    if (!o.acc) er.pb_acc = t('errAccept');
    setErr(er);
    const k0 = Object.keys(er)[0];
    if (k0) {
      const el = document.getElementById(k0) || document.querySelector<HTMLElement>(`input[name="${k0}"]`);
      el?.focus();
      toast(t('checkForm'), t('fieldsToFix', { n: Object.keys(er).length }), 'err');
      return;
    }
    RCOUNT[brand]++;
    const r: ReclX = {
      id: `${brand.toUpperCase()}-2026-${String(RCOUNT[brand]).padStart(6, '0')}`, brand, tipo: o.tipo as 'Reclamo' | 'Queja', det: o.pb_det.trim(), monto: +o.pb_mon || 0, pedido: o.pb_ped.trim(), date: TODAY, at: new Date(), st: 'Nuevo',
      nombre: `${o.pb_nom.trim()} ${o.pb_ape.trim()}`, docT: o.pb_dt, dni: o.pb_dn.trim(), dom: o.pb_dom.trim(), tel: o.pb_tel.trim(), mail: o.pb_mail.trim(), menor: o.menor, apod: o.pb_ap || '', apodDoc: o.pb_apd || '',
      bien: o.bien, bienDesc: o.pb_bd.trim(), cid: null, resp: '', test: true, origin: 'Vista pública (simulación)',
    };
    RECL.push(r);
    toast(t('registered'), t('registeredText', { id: r.id }));
    onCreated(r.id);
    refresh();
  };

  return (
    <form className="lr-form" noValidate onSubmit={submit}>
      <div className="lr-head">
        <MwLogo brand={brand} />
        <div>
          <h2 className="mw-h">{t('bookTitle')}</h2>
          <small className="mw-mut">
            {t('virtualSheet')} · {EMPRESA.rs} · RUC {EMPRESA.ruc}
          </small>
        </div>
        <span className="lr-date">{t('date')} {fD(TODAY)}</span>
      </div>
      <fieldset>
        <legend>{t('sec1')}</legend>
        <div className="form-grid">
          {F('pb_nom', t('firstNames'), I('pb_nom'))}
          {F('pb_ape', t('lastNames'), I('pb_ape'))}
          {F(
            'pb_dt',
            t('docType'),
            <select className="select" id="pb_dt" value={f.pb_dt} onChange={(e) => set('pb_dt', e.target.value)}>
              <option>DNI</option>
              <option value="Carné de extranjería">{t('docForeign')}</option>
              <option value="Pasaporte">{t('docPassport')}</option>
            </select>,
          )}
          {F('pb_dn', t('docNumber'), I('pb_dn', 'text', t('docNumberPh')))}
          {F('pb_dom', t('address'), I('pb_dom'), true)}
          {F('pb_tel', t('phone'), I('pb_tel', 'tel'))}
          {F('pb_mail', t('email'), I('pb_mail', 'email'))}
          <label className="check full">
            <input type="checkbox" id="pb_men" checked={f.menor} onChange={(e) => set('menor', e.target.checked)} />
            {t('minor')}
          </label>
          {f.menor ? (
            <>
              {F('pb_ap', t('guardianName'), I('pb_ap'))}
              {F('pb_apd', t('guardianDoc'), I('pb_apd'))}
            </>
          ) : null}
        </div>
      </fieldset>
      <fieldset>
        <legend>{t('sec2')}</legend>
        <div className="form-grid">
          <div className="field" role="radiogroup" aria-label={t('goodType')}>
            {t('type')}
            <div className="lr-radios">
              {['Producto', 'Servicio'].map((v) => (
                <label key={v} className="check">
                  <input type="radio" name="pb_bien" value={v} checked={f.bien === v} onChange={() => set('bien', v)} />
                  {t(GOOD_KEY[v])}
                </label>
              ))}
            </div>
          </div>
          {F('pb_mon', t('amountSoles'), <input className="input" id="pb_mon" type="number" min={0} step="0.01" value={f.pb_mon} onChange={(e) => set('pb_mon', e.target.value)} />)}
          {F('pb_bd', t('serviceDesc'), I('pb_bd', 'text', t('serviceDescPh')), true)}
        </div>
      </fieldset>
      <fieldset>
        <legend>{t('sec3')}</legend>
        <div className="form-grid">
          <div className="field full" role="radiogroup" aria-label={t('sheetType')} aria-describedby="pe_pb_tipo">
            {t('typeReq')}
            <div className="lr-radios">
              <label className="check">
                <input type="radio" name="pb_tipo" value="Reclamo" checked={f.tipo === 'Reclamo'} onChange={() => set('tipo', 'Reclamo')} />
                <span>
                  <b>{t('claimLabel')}</b> {t('claimText')}
                </span>
              </label>
              <label className="check">
                <input type="radio" name="pb_tipo" value="Queja" checked={f.tipo === 'Queja'} onChange={() => set('tipo', 'Queja')} />
                <span>
                  <b>{t('complaintLabel')}</b> {t('complaintText')}
                </span>
              </label>
            </div>
            <span className="err" id="pe_pb_tipo">
              {err.pb_tipo || ''}
            </span>
          </div>
          {F('pb_det', t('detailReq'), <textarea className="input" id="pb_det" rows={3} value={f.pb_det} onChange={(e) => set('pb_det', e.target.value)} />, true)}
          {F('pb_ped', t('requestReq'), <textarea className="input" id="pb_ped" rows={2} value={f.pb_ped} onChange={(e) => set('pb_ped', e.target.value)} />, true)}
        </div>
      </fieldset>
      <label className="check">
        <input type="checkbox" id="pb_acc" checked={f.acc} onChange={(e) => set('acc', e.target.checked)} aria-describedby="pe_pb_acc" />
        <span>{t('accept')}</span>
      </label>
      <span className="err" id="pe_pb_acc">
        {err.pb_acc || ''}
      </span>
      <p className="mw-mut lr-legal">
        {t('legal', { days: reclCfg.plazo, unit: t(reclCfg.unit === 'hábiles' ? 'unitBusiness' : 'unitCalendar') })}
      </p>
      <div style={{ display: 'flex', gap: 8, flexWrap: 'wrap' }}>
        <button type="submit" className={`${mwBtnCls(brand)} lr-send`}>
          {t('submit')}
        </button>
        <button
          type="button"
          className="mw-b o"
          onClick={() => {
            setF((o) => ({ ...o, ...SAMPLE }));
            setErr({});
          }}
        >
          {t('fillSample')}
        </button>
      </div>
    </form>
  );
}

export function PubDoc({ r, onNew, onSeeInternal }: { r: ReclX; onNew: () => void; onSeeInternal: () => void }) {
  const { t } = useTranslation(NS);
  const { fakeDownload } = useActions();
  return (
    <article className="lr-doc">
      <div className="lr-head">
        <MwLogo brand={r.brand} />
        <div>
          <h2 className="mw-h">{t('sheetNo', { id: r.id })}</h2>
          <small className="mw-mut">
            {EMPRESA.rs} · RUC {EMPRESA.ruc} · {EMPRESA.dir}
          </small>
        </div>
        <span className="lr-date">
          {fD(r.date)} {fT(r.at || NOW)}
        </span>
      </div>
      <table className="lr-tbl">
        <tbody>
          <tr>
            <th colSpan={2}>{t('docSec1')}</th>
          </tr>
          <tr>
            <td>{t('name')}</td>
            <td>{r.nombre}</td>
          </tr>
          <tr>
            <td>{t('document')}</td>
            <td>
              {r.docT ? (DOC_KEY[r.docT] ? t(DOC_KEY[r.docT]) : r.docT) : r.docT} {r.dni}
            </td>
          </tr>
          <tr>
            <td>{t('addressCol')}</td>
            <td>{r.dom}</td>
          </tr>
          <tr>
            <td>{t('phoneMail')}</td>
            <td>
              {r.tel} · {r.mail}
            </td>
          </tr>
          {r.menor ? (
            <tr>
              <td>{t('guardian')}</td>
              <td>
                {r.apod} · {r.apodDoc}
              </td>
            </tr>
          ) : null}
          <tr>
            <th colSpan={2}>{t('docSec2')}</th>
          </tr>
          <tr>
            <td>{t('type')}</td>
            <td>{r.bien ? t(GOOD_KEY[r.bien] ?? r.bien) : r.bien}</td>
          </tr>
          <tr>
            <td>{t('amount')}</td>
            <td>{r.monto ? moneyRaw(r.monto, 'PEN') : '—'}</td>
          </tr>
          <tr>
            <td>{t('description')}</td>
            <td>{r.bienDesc}</td>
          </tr>
          <tr>
            <th colSpan={2}>{t('docSec3')}</th>
          </tr>
          <tr>
            <td>{t('type')}</td>
            <td>{t(KIND_KEY[r.tipo] ?? r.tipo)}</td>
          </tr>
          <tr>
            <td>{t('detail')}</td>
            <td>{r.det}</td>
          </tr>
          <tr>
            <td>{t('request')}</td>
            <td>{r.pedido}</td>
          </tr>
          <tr>
            <th colSpan={2}>{t('docSec4')}</th>
          </tr>
          <tr>
            <td colSpan={2} className="mw-mut">
              {t('pending', { date: fD(reclDue(r)) })}
            </td>
          </tr>
        </tbody>
      </table>
      <div className="lr-ok" role="status">
        ✓ {t('copySent')} <b>{r.mail}</b>. {t('keepNumber', { id: r.id })}
      </div>
      <div style={{ display: 'flex', gap: 8, flexWrap: 'wrap' }}>
        <button type="button" className="mw-b o" onClick={() => fakeDownload(r.id)}>
          {t('download')}
        </button>
        <button type="button" className="mw-b o" onClick={onNew}>
          {t('another')}
        </button>
        <button type="button" className={mwBtnCls(r.brand)} onClick={onSeeInternal}>
          {t('seeInternal')}
        </button>
      </div>
    </article>
  );
}
