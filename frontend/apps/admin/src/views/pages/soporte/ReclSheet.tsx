/**
 * Hoja de reclamación en panel lateral (prototipo ACT2.reclDetail l.3194):
 * datos del consumidor, bien, detalle y respuesta enriquecida con plantillas,
 * vista previa de la carta y envío con confirmación.
 */
import { useRef, useState, type ReactNode } from 'react';
import { useTranslation } from 'react-i18next';
import i18n from '../../../i18n';
import { useApp } from '../../../app/context';
import { useActions } from '../../../app/actions';
import { Icon } from '../../../components/Icon';
import { Sheet } from '../../../components/Modal';
import { Chip, Kv, Note } from '../../../components/ui';
import { BR, CBY, ME, TODAY, addD, fD, moneyRaw, reclCfg, reclDue, reclLeft } from '../../../data';
import { RichText, html2txt, txt2html, type RteHandle } from './RichText';
import { Letter, type ReclX } from './shared';

const NS = 'soporte-recl-sheet';
i18n.addResourceBundle('es', NS, {
  tplValid: 'Procedente — solución',
  tplInvalid: 'Improcedente — explicación',
  tplInfo: 'Solicitud de información',
  inProgress: 'Hoja en atención',
  minLength: 'La respuesta debe tener al menos 40 caracteres.',
  sendResponse: 'Enviar respuesta',
  confirmBefore: 'Se enviará la carta de respuesta a',
  confirmAfter: 'y quedará registrada con fecha {{date}} y responsable',
  send: 'Enviar',
  sent: 'Respuesta enviada',
  sentText: '{{id}} · {{mail}} · registrada por {{by}}',
  noText: '(Sin texto aún)',
  letterPreview: 'Vista previa de la carta',
  responseTo: 'Respuesta a la hoja {{id}}',
  backToEdit: 'Volver a editar',
  close: 'Cerrar',
  markInProgress: 'Marcar en atención',
  claim: 'Reclamo',
  complaint: 'Queja',
  test: 'Prueba',
  received: 'recibido {{date}}',
  originPublic: 'Vista pública (simulación)',
  overdue: 'El plazo venció hace {{n}} días.',
  daysLeft: 'Quedan {{n}} días {{unit}} (vence {{date}}).',
  unitBusiness: 'hábiles',
  unitCalendar: 'calendario',
  sec1: '1. Consumidor',
  name: 'Nombre',
  document: 'Documento',
  docForeign: 'Carné de extranjería',
  docPassport: 'Pasaporte',
  address: 'Domicilio',
  phone: 'Teléfono',
  email: 'Correo',
  minor: 'Menor de edad',
  minorYes: 'Sí · apoderado: {{name}} ({{doc}})',
  no: 'No',
  sec2: '2. Bien contratado',
  type: 'Tipo',
  product: 'Producto',
  service: 'Servicio',
  amount: 'Monto reclamado',
  description: 'Descripción',
  linkedCustomer: 'Cliente vinculado',
  sec3: '3. Detalle',
  detail: 'Detalle',
  request: 'Pedido',
  sec4: '4. Respuesta del proveedor',
  careArea: 'Área de Atención al Cliente',
  answered: 'Respondido el {{date}} por {{by}} · enviado a {{mail}}.',
  sentFile: 'Respuesta enviada (archivo).',
  template: 'Plantilla',
  chooseTemplate: '— Elegir plantilla —',
  responseLabel: 'Respuesta al consumidor',
  responsePh: 'Redacte la respuesta o elija una plantilla…',
}, true, true);
i18n.addResourceBundle('en', NS, {
  tplValid: 'Upheld — resolution',
  tplInvalid: 'Not upheld — explanation',
  tplInfo: 'Request for information',
  inProgress: 'Sheet in progress',
  minLength: 'The response must be at least 40 characters long.',
  sendResponse: 'Send response',
  confirmBefore: 'The response letter will be sent to',
  confirmAfter: 'and will be recorded with date {{date}} and owner',
  send: 'Send',
  sent: 'Response sent',
  sentText: '{{id}} · {{mail}} · recorded by {{by}}',
  noText: '(No text yet)',
  letterPreview: 'Letter preview',
  responseTo: 'Response to sheet {{id}}',
  backToEdit: 'Back to editing',
  close: 'Close',
  markInProgress: 'Mark as in progress',
  claim: 'Claim',
  complaint: 'Complaint',
  test: 'Test',
  received: 'received {{date}}',
  originPublic: 'Public view (simulation)',
  overdue: 'The deadline passed {{n}} days ago.',
  daysLeft: '{{n}} {{unit}} days left (due {{date}}).',
  unitBusiness: 'business',
  unitCalendar: 'calendar',
  sec1: '1. Consumer',
  name: 'Name',
  document: 'Document',
  docForeign: 'Foreign resident card',
  docPassport: 'Passport',
  address: 'Address',
  phone: 'Phone',
  email: 'Email',
  minor: 'Minor',
  minorYes: 'Yes · guardian: {{name}} ({{doc}})',
  no: 'No',
  sec2: '2. Contracted product or service',
  type: 'Type',
  product: 'Product',
  service: 'Service',
  amount: 'Amount claimed',
  description: 'Description',
  linkedCustomer: 'Linked customer',
  sec3: '3. Details',
  detail: 'Details',
  request: 'Request',
  sec4: '4. Provider response',
  careArea: 'Customer Care',
  answered: 'Answered on {{date}} by {{by}} · sent to {{mail}}.',
  sentFile: 'Response sent (file).',
  template: 'Template',
  chooseTemplate: '— Choose a template —',
  responseLabel: 'Response to the consumer',
  responsePh: 'Write the response or choose a template…',
}, true, true);

// Claves de RTPL y valores guardados (no se traducen) → clave de su etiqueta.
// El texto de las cartas al consumidor queda en español: es el documento que se le envía.
const TPL_KEY: Record<string, string> = { 'Procedente — solución': 'tplValid', 'Improcedente — explicación': 'tplInvalid', 'Solicitud de información': 'tplInfo' };
const KIND_KEY: Record<string, string> = { Reclamo: 'claim', Queja: 'complaint' };
const GOOD_KEY: Record<string, string> = { Producto: 'product', Servicio: 'service' };
const DOC_KEY: Record<string, string> = { 'Carné de extranjería': 'docForeign', Pasaporte: 'docPassport' };

/** Plantillas de respuesta (RTPL l.2220). */
export const RTPL: Record<string, (r: ReclX) => string> = {
  'Procedente — solución': (r) =>
    `Estimado(a) ${r.nombre}:\n\nEn atención a su ${r.tipo.toLowerCase()} N.° ${r.id}, le informamos que este resulta PROCEDENTE. ${r.monto ? `Hemos dispuesto la devolución de ${moneyRaw(r.monto, 'PEN')} en un plazo de 5 días hábiles.` : 'Hemos tomado las medidas correctivas correspondientes.'}\n\nAtentamente,\nÁrea de Atención al Cliente — ${BR[r.brand].n}`,
  'Improcedente — explicación': (r) =>
    `Estimado(a) ${r.nombre}:\n\nTras revisar su ${r.tipo.toLowerCase()} N.° ${r.id}, le informamos que no resulta procedente por los siguientes motivos:\n\n- \n\nQuedamos atentos a cualquier consulta.\n\nAtentamente,\n${BR[r.brand].n}`,
  'Solicitud de información': (r) =>
    `Estimado(a) ${r.nombre}:\n\nPara atender su ${r.tipo.toLowerCase()} N.° ${r.id} necesitamos que nos envíe:\n\n- Comprobante de pago\n- Capturas del inconveniente\n\nAtentamente,\n${BR[r.brand].n}`,
};

export default function ReclSheet({ r, onClose }: { r: ReclX; onClose: () => void }) {
  const { t } = useTranslation(NS);
  const { toast, refresh, dialogs, href } = useApp();
  const { fakeDownload } = useActions();
  const ed = useRef<RteHandle>(null);
  const [err, setErr] = useState('');
  if (r.respHtml == null) r.respHtml = r.resp ? txt2html(r.resp) : '';
  const l = reclLeft(r);
  const done = r.st === 'Respondido';

  const markAt = () => {
    r.respHtml = ed.current?.get() || '';
    r.st = 'En atención';
    onClose();
    toast(t('inProgress'), r.id, 'info');
    refresh();
  };
  const sendResp = () => {
    const h = ed.current?.get() || '';
    if (html2txt(h).length < 40) {
      setErr(t('minLength'));
      ed.current?.focus();
      return;
    }
    r.respHtml = h;
    dialogs.confirm({
      title: t('sendResponse'),
      body: (
        <p style={{ margin: 0 }}>
          {t('confirmBefore')} <span className="mono">{r.mail}</span> {t('confirmAfter', { date: fD(TODAY) })} <b>{ME}</b>.
        </p>
      ),
      okLabel: t('send'),
      onOk: () => {
        r.st = 'Respondido';
        r.resp = html2txt(h);
        r.respDate = TODAY;
        r.respBy = ME;
        onClose();
        toast(t('sent'), t('sentText', { id: r.id, mail: r.mail, by: ME }));
        refresh();
      },
    });
  };
  const preview = () => {
    const h = ed.current?.get() || '';
    dialogs.open(
      <div className="letter-wrap">
        <Letter r={{ ...r, respBy: ME, respDate: TODAY }} html={h || `<p><i>${t('noText')}</i></p>`} />
      </div>,
      {
        title: t('letterPreview'),
        sub: t('responseTo', { id: r.id }),
        wide: true,
        footer: (
          <button type="button" className="btn primary" onClick={() => dialogs.close()}>
            {t('backToEdit')}
          </button>
        ),
      },
    );
  };

  const footer = done ? (
    <>
      <button type="button" className="btn" onClick={() => fakeDownload(`${r.id}-respuesta`)}>
        <Icon name="download" size="sm" />
        PDF
      </button>
      <button type="button" className="btn" onClick={onClose}>
        {t('close')}
      </button>
    </>
  ) : (
    <>
      <button type="button" className="btn" onClick={preview}>
        <Icon name="eye" size="sm" />
        {t('letterPreview')}
      </button>
      <button type="button" className="btn" onClick={markAt}>
        {t('markInProgress')}
      </button>
      <button type="button" className="btn primary" onClick={sendResp}>
        <Icon name="send" size="sm" />
        {t('sendResponse')}
      </button>
    </>
  );

  return (
    <Sheet
      open
      onClose={onClose}
      title={
        <>
          {t(KIND_KEY[r.tipo] ?? r.tipo)} <span className="mono">{r.id}</span>
          {r.test ? (
            <>
              {' '}
              <Chip kind="warn">{t('test')}</Chip>
            </>
          ) : null}
        </>
      }
      sub={`${BR[r.brand].n} · ${t('received', { date: fD(r.date) })}${r.origin ? ' · ' + (r.origin === 'Vista pública (simulación)' ? t('originPublic') : r.origin) : ''}`}
      footer={footer}
    >
      <div style={{ display: 'grid', gap: 14 }}>
        {!done && l <= 3 ? (
          <Note kind="warn" icon="tri" role="alert">
            {l < 0 ? t('overdue', { n: -l }) : t('daysLeft', { n: l, unit: t(reclCfg.unit === 'hábiles' ? 'unitBusiness' : 'unitCalendar'), date: fD(reclDue(r)) })}
          </Note>
        ) : null}
        <div>
          <h3 className="fs">{t('sec1')}</h3>
          <Kv
            items={[
              [t('name'), r.nombre],
              [t('document'), `${r.docT && DOC_KEY[r.docT] ? t(DOC_KEY[r.docT]) : r.docT || 'DNI'} ${r.dni}`],
              [t('address'), r.dom],
              [t('phone'), <span className="mono">{r.tel}</span>],
              [t('email'), <span className="mono">{r.mail}</span>],
              [t('minor'), r.menor ? t('minorYes', { name: r.apod, doc: r.apodDoc }) : t('no')],
            ]}
          />
        </div>
        <div>
          <h3 className="fs">{t('sec2')}</h3>
          <Kv
            items={[
              [t('type'), r.bien ? t(GOOD_KEY[r.bien] ?? r.bien) : t('service')],
              [t('amount'), r.monto ? moneyRaw(r.monto, 'PEN') : '—'],
              ...(r.bienDesc ? ([[t('description'), r.bienDesc]] as [string, string][]) : []),
              ...(r.cid && CBY[r.cid] ? ([[t('linkedCustomer'), <a href={href('cliente', r.cid)}>{CBY[r.cid].name}</a>]] as [string, ReactNode][]) : []),
            ]}
          />
        </div>
        <div>
          <h3 className="fs">{t('sec3')}</h3>
          <Kv
            items={[
              [t('type'), t(KIND_KEY[r.tipo] ?? r.tipo)],
              [t('detail'), r.det],
              [t('request'), r.pedido],
            ]}
          />
        </div>
        <div>
          <h3 className="fs">{t('sec4')}</h3>
          {done ? (
            <>
              <Note icon="check">
                {t('answered', { date: fD(r.respDate || addD(r.date, 4)), by: r.respBy || t('careArea'), mail: r.mail })}
              </Note>
              <div className="letter-wrap" style={{ marginTop: 10 }}>
                <Letter r={r} html={r.respHtml || txt2html(r.resp || t('sentFile'))} />
              </div>
            </>
          ) : (
            <div style={{ display: 'grid', gap: 10 }}>
              <label className="field">
                {t('template')}
                <select
                  className="select"
                  value=""
                  onChange={(e) => {
                    const k = e.target.value;
                    if (k && RTPL[k]) ed.current?.set(txt2html(RTPL[k](r)));
                  }}
                >
                  <option value="">{t('chooseTemplate')}</option>
                  {Object.keys(RTPL).map((k) => (
                    <option key={k} value={k}>
                      {TPL_KEY[k] ? t(TPL_KEY[k]) : k}
                    </option>
                  ))}
                </select>
              </label>
              <RichText
                ref={ed}
                initial={r.respHtml || ''}
                label={t('responseLabel')}
                min={220}
                ph={t('responsePh')}
                onChange={(h) => {
                  r.respHtml = h;
                  if (err && html2txt(h).length >= 40) setErr('');
                }}
              />
              <span className="err" role={err ? 'alert' : undefined}>
                {err}
              </span>
            </div>
          )}
        </div>
      </div>
    </Sheet>
  );
}
