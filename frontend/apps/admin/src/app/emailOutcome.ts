import type { EmailOutcome } from '@hub/api';

type Toast = (title: string, text?: string, kind?: 'info' | 'warn' | 'err') => void;

/** Aviso tras una acción "enviar": solo dice que se envió el correo cuando de verdad salió. */
export function toastEmail(toast: Toast, email: EmailOutcome, sent: string, saved: string) {
  if (email.status === 'queued') toast(sent, `Correo enviado a ${email.to}`);
  else if (email.status === 'no_recipient') toast(saved, 'No se envió ningún correo: el cliente no tiene correo registrado. Agréguelo en su ficha.', 'warn');
  else if (email.status === 'failed') toast(saved, 'No se pudo enviar el correo al cliente. Avísele por otro medio.', 'warn');
  else toast(saved);
}
