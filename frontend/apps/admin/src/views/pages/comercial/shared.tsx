/**
 * Utilidades propias de las vistas comerciales (CRM, Cotizaciones, Contratos y
 * Catálogo): chip de margen (mgChip), caja de shortcode con copia (scBox),
 * diálogo de cambio de precio (priceChangeDlg) y copia al portapapeles.
 */
import { useState } from 'react';
import { useTranslation } from 'react-i18next';
import i18n from '../../../i18n';
import { useApp } from '../../../app/context';
import { Icon } from '../../../components/Icon';
import { Modal } from '../../../components/Modal';
import { addD, diffD, fromIso, iso, NF2, plural, TODAY } from '../../../data';

// Textos propios de la vista, co-ubicados en su espacio de nombres.
const NS = 'comercial-shared';
i18n.addResourceBundle('es', NS, {
  copied: 'Copiado al portapapeles',
  copyManually: 'Copie manualmente',
  copyManuallyText: 'El texto quedó seleccionado: use Ctrl+C.',
  copy: 'Copiar',
  errPastDate: 'La fecha no puede ser anterior a hoy.',
  priceChange: 'Cambio de precio',
  cancel: 'Cancelar',
  schedule: 'Programar cambio',
  clientOne: 'cliente activo',
  clientMany: 'clientes activos',
  willReceiveOne: 'recibirá',
  willReceiveMany: 'recibirán',
  noticeRest: 'aviso antes de su renovación. El precio actual se respeta hasta la fecha de vigencia.',
  effectiveDate: 'Fecha de vigencia del nuevo precio',
  sendNotice: 'Enviar aviso por correo 30 días antes de cada renovación',
}, true, true);
i18n.addResourceBundle('en', NS, {
  copied: 'Copied to clipboard',
  copyManually: 'Copy manually',
  copyManuallyText: 'The text is selected: press Ctrl+C.',
  copy: 'Copy',
  errPastDate: 'The date cannot be earlier than today.',
  priceChange: 'Price change',
  cancel: 'Cancel',
  schedule: 'Schedule change',
  clientOne: 'active customer',
  clientMany: 'active customers',
  willReceiveOne: 'will receive',
  willReceiveMany: 'will receive',
  noticeRest: 'a notice before renewal. The current price applies until the effective date.',
  effectiveDate: 'Effective date of the new price',
  sendNotice: 'Send an email notice 30 days before each renewal',
}, true, true);

/** Chip de margen: rojo bajo el mínimo, ámbar hasta mínimo + 10, verde el resto. */
export function MgChip({ m, min }: { m: number; min: number }) {
  return (
    <span className={`chip ${m < min ? 'danger' : m < min + 10 ? 'warn' : 'ok'}`}>
      {m < min ? <Icon name="tri" /> : null}
      {NF2.format(m).replace(/\.00$/, '')} %
    </span>
  );
}

/** Copia texto al portapapeles con respaldo por execCommand (copyText del prototipo). */
export function useCopy() {
  const { toast } = useApp();
  const { t } = useTranslation(NS);
  return (text: string, input?: HTMLInputElement | null) => {
    const done = () => toast(t('copied'), text.length > 70 ? text.slice(0, 67) + '…' : text);
    const fb = () => {
      let ok = false;
      const ta = document.createElement('textarea');
      ta.value = text;
      ta.setAttribute('readonly', '');
      ta.style.position = 'fixed';
      ta.style.top = '0';
      ta.style.opacity = '0';
      document.body.appendChild(ta);
      ta.select();
      try {
        ok = document.execCommand('copy');
      } catch {
        ok = false;
      }
      ta.remove();
      if (ok) done();
      else {
        if (input) {
          input.focus();
          input.select();
        }
        toast(t('copyManually'), t('copyManuallyText'), 'warn');
      }
    };
    try {
      if (navigator.clipboard && window.isSecureContext) navigator.clipboard.writeText(text).then(done, fb);
      else fb();
    } catch {
      fb();
    }
  };
}

/** Caja de shortcode de solo lectura con botón «Copiar». */
export function ScBox({ code, id }: { code: string; id?: string }) {
  const { t } = useTranslation(NS);
  const copy = useCopy();
  const [el, setEl] = useState<HTMLInputElement | null>(null);
  return (
    <div className="scbox">
      <input ref={setEl} className="input mono" id={id} readOnly value={code} aria-label="Shortcode" />
      <button type="button" className="btn sm" onClick={() => copy(code, el)}>
        <Icon name="layers" size="sm" />
        {t('copy')}
      </button>
    </div>
  );
}

/** Solicitud de cambio de precio con clientes activos (priceChangeDlg). */
export interface PriceAsk {
  name: string;
  n: number;
  onOk: (d: Date) => void;
  onCancel?: () => void;
}
export type AskPrice = (a: PriceAsk) => void;

export function PriceChangeModal({ ask, onDone }: { ask: PriceAsk | null; onDone: () => void }) {
  return ask ? <PriceChangeBody key={ask.name + ask.n} ask={ask} onDone={onDone} /> : null;
}
function PriceChangeBody({ ask, onDone }: { ask: PriceAsk; onDone: () => void }) {
  const { t } = useTranslation(NS);
  const [d, setD] = useState(iso(addD(TODAY, 30)));
  const [mail, setMail] = useState(true);
  const [err, setErr] = useState('');
  const cancel = () => {
    onDone();
    ask.onCancel?.();
  };
  const ok = () => {
    const x = fromIso(d || iso(TODAY));
    if (diffD(x, TODAY) < 0) {
      setErr(t('errPastDate'));
      return;
    }
    onDone();
    ask.onOk(x);
  };
  return (
    <Modal
      open
      onClose={cancel}
      title={t('priceChange')}
      sub={ask.name}
      footer={
        <>
          <button type="button" className="btn" onClick={cancel}>
            {t('cancel')}
          </button>
          <button type="button" className="btn primary" onClick={ok}>
            {t('schedule')}
          </button>
        </>
      }
    >
      <div className="note warn">
        <Icon name="bell" size="sm" />
        <span>
          <b>{plural(ask.n, t('clientOne'), t('clientMany'))}</b> {ask.n === 1 ? t('willReceiveOne') : t('willReceiveMany')} {t('noticeRest')}
        </span>
      </div>
      <label className="field">
        {t('effectiveDate')}
        <input className="input" type="date" value={d} min={iso(TODAY)} onChange={(e) => setD(e.target.value)} />
      </label>
      <label className="check">
        <input type="checkbox" checked={mail} onChange={(e) => setMail(e.target.checked)} />
        {t('sendNotice')}
      </label>
      <span className="err" role="alert">
        {err}
      </span>
    </Modal>
  );
}

/** Número de un input (vacío o inválido => NaN). */
export const num = (s: string): number => (s.trim() === '' ? NaN : parseFloat(s));
