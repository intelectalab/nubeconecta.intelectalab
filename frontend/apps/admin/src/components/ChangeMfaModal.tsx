import { useEffect, useRef, useState, type FormEvent } from 'react';
import { isProblem, type TotpConfirmation, type TotpEnrollment } from '@hub/api';
import { hub } from '../auth/client';
import { errorText } from '../views/pages/clientes/shared';
import { QrCode } from '../auth/QrCode';
import { Icon } from './Icon';
import { Modal } from './Modal';

/**
 * Cambiar/reconfigurar la aplicación de verificación en dos pasos desde la propia
 * cuenta (menú de usuario). Genera un secreto TOTP nuevo (QR + clave), el usuario
 * lo escanea en su app y al confirmar con un código se reemplaza el anterior; se
 * muestran nuevos códigos de recuperación una sola vez.
 */
export function ChangeMfaModal({ email, onClose, onDone }: { email: string; onClose: () => void; onDone?: () => void }) {
  const [enroll, setEnroll] = useState<TotpEnrollment | null>(null);
  const [done, setDone] = useState<TotpConfirmation | null>(null);
  const [code, setCode] = useState('');
  const [busy, setBusy] = useState(false);
  const [err, setErr] = useState<string | null>(null);
  const [copied, setCopied] = useState('');
  const [saved, setSaved] = useState(false);
  const [needStepUp, setNeedStepUp] = useState(false);
  const [stepCode, setStepCode] = useState('');
  const started = useRef(false);

  const begin = async () => {
    setErr(null);
    setBusy(true);
    try {
      setEnroll(await hub.auth.startTotp());
      setNeedStepUp(false);
    } catch (e) {
      // El backend exige confirmar el código de la app actual antes de cambiarla.
      if (isProblem(e) && e.code === 'mfa_required') setNeedStepUp(true);
      else setErr(errorText(e));
    } finally {
      setBusy(false);
    }
  };

  const verifyStepUp = async (e: FormEvent) => {
    e.preventDefault();
    setErr(null);
    setBusy(true);
    try {
      await hub.auth.stepUp(stepCode.trim());
      setNeedStepUp(false);
      await begin();
    } catch (e2) {
      setErr(isProblem(e2) && e2.status === 422 ? 'El código no es válido. Vuelve a intentarlo.' : errorText(e2));
    } finally {
      setBusy(false);
    }
  };

  useEffect(() => {
    if (started.current) return;
    started.current = true;
    void begin();
  }, []);

  const confirm = async (e: FormEvent) => {
    e.preventDefault();
    setErr(null);
    setBusy(true);
    try {
      setDone(await hub.auth.confirmTotp(code.trim()));
    } catch (e2) {
      setErr(isProblem(e2) && e2.status === 422 ? 'El código no es válido. Vuelve a intentarlo.' : errorText(e2));
    } finally {
      setBusy(false);
    }
  };

  const copy = (key: string, text: string) => {
    navigator.clipboard?.writeText(text).then(() => setCopied(key), () => undefined);
  };

  return (
    <Modal open onClose={onClose} title="Verificación en dos pasos" sub="Cambia o reconfigura tu aplicación de autenticación.">
      {done ? (
        <div className="modal-b" style={{ display: 'grid', gap: 12 }}>
          <p className="sub">Listo: tu nueva aplicación quedó activa. Guarda estos códigos de recuperación — sirven una sola vez y no se volverán a mostrar.</p>
          <ul className="auth-codes" aria-label="Códigos de recuperación">
            {done.recovery_codes.map((c) => <li key={c}>{c}</li>)}
          </ul>
          <div>
            <button type="button" className="btn sm" onClick={() => copy('rec', done.recovery_codes.join('\n'))}>
              <Icon name={copied === 'rec' ? 'check' : 'file'} size="sm" />{copied === 'rec' ? 'Copiados' : 'Copiar códigos'}
            </button>
          </div>
          <label className="field"><span style={{ display: 'inline-flex', gap: 8, alignItems: 'center' }}>
            <input type="checkbox" checked={saved} onChange={(e) => setSaved(e.target.checked)} /> Guardé los códigos en un lugar seguro
          </span></label>
          <div className="modal-f">
            <button type="button" className="btn primary" disabled={!saved} onClick={() => { onDone?.(); onClose(); }}>Terminar</button>
          </div>
        </div>
      ) : needStepUp && !enroll ? (
        <form className="modal-b" onSubmit={verifyStepUp} noValidate style={{ display: 'grid', gap: 12 }}>
          <p className="sub">Para cambiar tu aplicación, confirma primero un código de tu aplicación <b>actual</b>.</p>
          {err ? <div className="err" role="alert">{err}</div> : null}
          <label className="field">Código actual de 6 dígitos
            <input className="input" inputMode="numeric" autoComplete="one-time-code" required maxLength={6} value={stepCode} onChange={(e) => setStepCode(e.target.value.replace(/\D/g, '').slice(0, 6))} />
          </label>
          <div className="modal-f">
            <button type="button" className="btn" onClick={onClose}>Cancelar</button>
            <button className="btn primary" disabled={busy || stepCode.length !== 6}>{busy ? 'Verificando…' : 'Continuar'}</button>
          </div>
        </form>
      ) : (
        <form className="modal-b" onSubmit={confirm} noValidate style={{ display: 'grid', gap: 12 }}>
          <p className="sub">Para la cuenta {email}. Escanea el código con tu aplicación (Google Authenticator, Microsoft Authenticator, 1Password…). Al confirmar, se reemplaza la configuración anterior.</p>
          {err ? <div className="err" role="alert">{err} {!enroll ? <button type="button" className="btn sm" onClick={() => void begin()}>Reintentar</button> : null}</div> : null}
          {busy && !enroll ? <p className="sub">Generando clave…</p> : null}
          {enroll ? (
            <>
              <div className="auth-enroll">
                <QrCode value={enroll.otpauth_uri} label="Código QR para la aplicación de autenticación" />
                <div className="auth-secret">
                  <span className="field">Clave para ingreso manual</span>
                  <code>{enroll.secret.replace(/(.{4})/g, '$1 ').trim()}</code>
                  <button type="button" className="btn sm" onClick={() => copy('key', enroll.secret)}>
                    <Icon name={copied === 'key' ? 'check' : 'file'} size="sm" />{copied === 'key' ? 'Copiada' : 'Copiar clave'}
                  </button>
                  <details>
                    <summary>Ver URI otpauth</summary>
                    <code className="auth-uri">{enroll.otpauth_uri}</code>
                  </details>
                </div>
              </div>
              <label className="field">Código de 6 dígitos
                <input className="input" inputMode="numeric" autoComplete="one-time-code" required maxLength={6} value={code} onChange={(e) => setCode(e.target.value.replace(/\D/g, '').slice(0, 6))} />
              </label>
              <div className="modal-f">
                <button type="button" className="btn" onClick={onClose}>Cancelar</button>
                <button className="btn primary" disabled={busy || code.length !== 6}>{busy ? 'Confirmando…' : 'Confirmar'}</button>
              </div>
            </>
          ) : null}
        </form>
      )}
    </Modal>
  );
}
