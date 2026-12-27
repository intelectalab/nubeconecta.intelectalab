/**
 * Piezas compartidas de Soporte (Tickets, Libro de Reclamaciones y Plantillas):
 * respuestas predefinidas enriquecidas, plantillas de correo (MAILT l.3164),
 * logo de mini web (mwLogo l.2020), vista previa de correo y carta de respuesta.
 */
import type { CSSProperties } from 'react';
import { useTranslation } from 'react-i18next';
import i18n from '../../../i18n';
import { MwLogo } from '../../../components/MwLogo';
import { BR, CANNED, CONTACT, EMPRESA, ME, MESL, TODAY, fD, mwVars, type BrandId, type Reclamo, type TicketMsg } from '../../../data';
import { VARS, fillVars, sanitize, txt2html } from './RichText';

const NS = 'soporte-shared';
i18n.addResourceBundle('es', NS, {
  subject: 'Asunto: {{subject}}',
  channelEmail: 'Correo',
  name_rec30: 'Recordatorio 30 días',
  event_rec30: 'Recordatorio (−30 d)',
  name_rec7: 'Recordatorio 7 días',
  event_rec7: 'Recordatorio (−7 d)',
  name_venc: 'Aviso de vencimiento',
  event_venc: 'Aviso de vencimiento (día 0)',
  name_susp: 'Suspensión de servicio',
  event_susp: 'Suspender servicio (+1 d)',
  name_mora: 'Nota de débito por mora',
  event_mora: 'Emitir nota de débito por mora',
  name_baja: 'Baja de servicio',
  event_baja: 'Dar de baja (+11 d)',
  name_bienv: 'Bienvenida',
  event_bienv: 'Alta de cliente',
  name_vouch: 'Voucher validado',
  event_vouch: 'Validación de voucher',
  name_tk: 'Respuesta de ticket',
  event_tk: 'Respuesta de agente',
  name_2fa: 'Código de verificación',
  event_2fa: 'Inicio de sesión (2FA)',
}, true, true);
i18n.addResourceBundle('en', NS, {
  subject: 'Subject: {{subject}}',
  channelEmail: 'Email',
  name_rec30: '30-day reminder',
  event_rec30: 'Reminder (−30 d)',
  name_rec7: '7-day reminder',
  event_rec7: 'Reminder (−7 d)',
  name_venc: 'Due date notice',
  event_venc: 'Due date notice (day 0)',
  name_susp: 'Service suspension',
  event_susp: 'Suspend service (+1 d)',
  name_mora: 'Late fee debit note',
  event_mora: 'Issue late fee debit note',
  name_baja: 'Service cancellation',
  event_baja: 'Cancel service (+11 d)',
  name_bienv: 'Welcome',
  event_bienv: 'New customer',
  name_vouch: 'Payment receipt validated',
  event_vouch: 'Payment receipt validation',
  name_tk: 'Ticket reply',
  event_tk: 'Agent reply',
  name_2fa: 'Verification code',
  event_2fa: 'Sign-in (2FA)',
}, true, true);

/* ---------- Tipos extendidos (campos que el prototipo agrega en memoria) ---------- */
export type MsgX = TicketMsg & { html?: string };
export type ReclX = Reclamo & {
  docT?: string;
  menor?: boolean;
  apod?: string;
  apodDoc?: string;
  bien?: string;
  bienDesc?: string;
  respHtml?: string | null;
  respBy?: string;
  origin?: string;
  at?: Date;
};

/* ---------- Respuestas predefinidas: HTML enriquecido (CANNED c[2] del prototipo) ---------- */
const CANNED_HTML = new WeakMap<[string, string], string>();
export const cannedHtml = (c: [string, string]): string => CANNED_HTML.get(c) ?? txt2html(c[1]);
export const setCannedHtml = (c: [string, string], h: string): void => {
  CANNED_HTML.set(c, h);
};
export { CANNED };

/* ---------- Plantillas de correo y avisos ---------- */
export interface MailTpl {
  id: string;
  n: string;
  ev: string;
  subj: string;
  html: string;
  ch: string;
}
// Nombre, evento y canal siguen el idioma activo (salvo que se hayan reasignado).
// Asunto y cuerpo quedan en español: son el texto que recibe el cliente.
function localizedTpl(tpl: MailTpl): MailTpl {
  const keys = { n: `name_${tpl.id}`, ev: `event_${tpl.id}`, ch: 'channelEmail' } as const;
  (Object.keys(keys) as (keyof typeof keys)[]).forEach((field) => {
    let own: string | null = null;
    Object.defineProperty(tpl, field, {
      enumerable: true,
      get: () => own ?? i18n.t(keys[field], { ns: NS }),
      set: (v: string) => {
        own = v;
      },
    });
  });
  return tpl;
}
export const MAILT: MailTpl[] = (
  [
    ['rec30', 'Recordatorio 30 días', 'Recordatorio (−30 d)', 'Tu servicio {{servicio.nombre}} vence pronto', '<p>Hola {{cliente.contacto}}:</p><p>Te recordamos que tu servicio <b>{{servicio.nombre}}</b> vence el <b>{{factura.vence}}</b>. Puedes renovarlo desde tu portal en un minuto.</p><p><a href="https://portal.nubeconecta.pe">Ir a mi portal</a></p>'],
    ['rec7', 'Recordatorio 7 días', 'Recordatorio (−7 d)', 'Faltan 7 días para el vencimiento de {{factura.numero}}', '<p>Hola {{cliente.contacto}}:</p><p>Tu factura <b>{{factura.numero}}</b> por <b>{{factura.total}}</b> vence el {{factura.vence}}.</p><ul><li>Tarjeta o PayPal: pago inmediato.</li><li>Transferencia: sube tu voucher en el portal.</li></ul>'],
    ['venc', 'Aviso de vencimiento', 'Aviso de vencimiento (día 0)', 'Hoy vence tu factura {{factura.numero}}', '<p>Hola {{cliente.contacto}}:</p><p>Hoy vence tu factura <b>{{factura.numero}}</b>. Si no registramos el pago, el servicio se suspenderá mañana.</p><p><a href="https://portal.nubeconecta.pe/pagar">Pagar ahora</a></p>'],
    ['susp', 'Suspensión de servicio', 'Suspender servicio (+1 d)', 'Servicio suspendido: {{servicio.nombre}}', '<p>Hola {{cliente.contacto}}:</p><p>Suspendimos <b>{{servicio.nombre}}</b> por falta de pago. Se reactivará automáticamente al registrar el pago.</p><p><b>Importante:</b> a los 10 días de suspensión el servicio se da de baja.</p>'],
    ['mora', 'Nota de débito por mora', 'Emitir nota de débito por mora', 'Recargo por mora aplicado', '<p>Se emitió una nota de débito por recargo de mora asociada a la factura {{factura.numero}}.</p>'],
    ['baja', 'Baja de servicio', 'Dar de baja (+11 d)', 'Baja de {{servicio.nombre}}', '<p>Hola {{cliente.contacto}}:</p><p>Dimos de baja <b>{{servicio.nombre}}</b>. Conservaremos una copia por 15 días por si deseas recuperarlo.</p>'],
    ['bienv', 'Bienvenida', 'Alta de cliente', '¡Bienvenido a {{marca.nombre}}!', '<h2>¡Hola {{cliente.contacto}}!</h2><p>Gracias por confiar en {{marca.nombre}}. Desde tu portal puedes ver tus servicios, pagar y abrir tickets.</p>'],
    ['vouch', 'Voucher validado', 'Validación de voucher', 'Recibimos tu pago', '<p>Validamos tu transferencia por <b>{{factura.total}}</b> para la factura {{factura.numero}}. ¡Gracias!</p>'],
    ['tk', 'Respuesta de ticket', 'Respuesta de agente', '[{{ticket.numero}}] Respuesta de soporte', '<p>Hola {{cliente.contacto}}:</p><p>{{agente.nombre}} respondió tu ticket <b>{{ticket.numero}}</b>.</p>'],
    ['2fa', 'Código de verificación', 'Inicio de sesión (2FA)', 'Tu código de verificación', '<p>Tu código es <b>482 913</b>. Vence en 10 minutos. Si no fuiste tú, cambia tu contraseña.</p>'],
  ] as [string, string, string, string, string][]
).map((r) => localizedTpl({ id: r[0], n: r[1], ev: r[2], subj: r[3], html: r[4], ch: 'Correo' }));

/* ---------- Logo de mini web ---------- */
export { MwLogo };
export const mwStyle = (brand: BrandId, target?: string): CSSProperties => mwVars(brand, target) as unknown as CSSProperties;

/* ---------- Vista previa de correo (mailPreview l.3177) ---------- */
export function MailPreview({ subj, html, brand }: { subj: string; html: string; brand: BrandId }) {
  const { t } = useTranslation(NS);
  const subjTxt = subj.replace(/\{\{\s*([a-z.]+)\s*\}\}/g, (m, k: string) => (VARS.find((x) => x[0] === k) || [])[1] ?? m);
  return (
    <div className="mw mw-mail" style={mwStyle(brand, 'Correos')}>
      <div className="mw-bar">
        <i />
        <i />
        <i />
        <span>{t('subject', { subject: subjTxt })}</span>
      </div>
      <div className="mm-head">
        <MwLogo brand={brand} target="Correos" />
      </div>
      <div className="mp-main rt-out" dangerouslySetInnerHTML={{ __html: fillVars(sanitize(html), { 'marca.nombre': BR[brand].n, 'marca.telefono': CONTACT[brand].tel }) }} />
      <div className="mw-foot">
        {BR[brand].n} · {CONTACT[brand].tel} · {CONTACT[brand].mail2}
      </div>
    </div>
  );
}

/* ---------- Carta de respuesta del Libro de Reclamaciones (letterHtml l.3192) ---------- */
export const reclVars = (r: ReclX): Record<string, string> => ({
  'cliente.nombre': r.nombre,
  'cliente.contacto': r.nombre,
  'reclamo.numero': r.id,
  'marca.nombre': BR[r.brand].n,
  'marca.telefono': CONTACT[r.brand].tel,
  'agente.nombre': r.respBy || ME,
});
export function Letter({ r, html }: { r: ReclX; html: string }) {
  const d = r.respDate || TODAY;
  return (
    <article className="letter" style={mwStyle(r.brand, 'Correos')}>
      <header>
        <MwLogo brand={r.brand} target="Correos" />
        <small>
          {EMPRESA.rs} · RUC {EMPRESA.ruc}
          <br />
          {EMPRESA.dir}
        </small>
      </header>
      <p className="lt-date">
        Lima, {d.getDate()} de {MESL[d.getMonth()]} de {d.getFullYear()}
      </p>
      <p>
        Señor(a)
        <br />
        <b>{r.nombre}</b>
        <br />
        DNI {r.dni}
        <br />
        {r.dom}
      </p>
      <p>
        <b>Referencia:</b> Hoja de reclamación N.° {r.id} del {fD(r.date)} ({r.tipo.toLowerCase()})
      </p>
      <div className="rt-out" dangerouslySetInnerHTML={{ __html: fillVars(sanitize(html), reclVars(r)) }} />
      <p className="lt-sign">
        Atentamente,
        <br />
        <b>{r.respBy || ME}</b>
        <br />
        Área de Atención al Cliente · {BR[r.brand].n}
      </p>
    </article>
  );
}
