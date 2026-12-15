import isotipoColor from '../assets/brand/isotipo-nubeconecta.png';
import { useEffect, useState } from 'react';
import type { FC, FormEvent, ReactNode } from 'react';
import { Icon } from '@hub/ui';
import { isProblem } from '@hub/api';
import type { Me, MfaVerifyMethod, ProblemError } from '@hub/api';
import { hub } from '../auth/client';
import { AuthArt, AuthLogo } from './AuthFrame';

/**
 * Acceso al portal contra /api/v1/auth (Sanctum SPA por cookie):
 * correo y contraseña → segundo factor (TOTP o código de recuperación) si el
 * backend lo pide → cambio de contraseña si password.change_required
 * → onLoggedIn(usuario). Los errores RFC 9457 se muestran en
 * el campo que corresponde o en el aviso general del formulario.
 */
interface LoginViewProps {
  onLoggedIn: (user: Me) => void;
  /** Aviso al volver al acceso (sesión cerrada, sesión vencida, cuenta no válida). */
  notice?: string | null;
  /** Sesión ya iniciada que debe cambiar la contraseña antes de entrar (p. ej. tras recargar). */
  changeFor?: Me | null;
}

const REMEMBER_KEY = 'hub.portal.remember_email';

function readRemembered(): string {
  try {
    return localStorage.getItem(REMEMBER_KEY) ?? '';
  } catch {
    return '';
  }
}

function writeRemembered(email: string | null): void {
  try {
    if (email) localStorage.setItem(REMEMBER_KEY, email);
    else localStorage.removeItem(REMEMBER_KEY);
  } catch {
    /* almacenamiento no disponible: no se recuerda */
  }
}

const problemOf = (e: unknown): ProblemError | null => (isProblem(e) ? e : null);

function generalMessage(e: unknown): string {
  const p = problemOf(e);
  if (!p) return 'Ocurrió un error inesperado. Inténtalo de nuevo.';
  if (p.status === 0) return 'No se pudo conectar con el servidor. Revisa tu conexión e inténtalo de nuevo.';
  if (p.status === 429) return p.detail || 'Demasiados intentos. Espera un momento antes de volver a intentarlo.';
  return p.userMessage;
}

const FieldError: FC<{ msg: string | null | undefined }> = ({ msg }) =>
  msg ? <small className="err" role="alert" style={{ display: 'block', marginTop: 4 }}>{msg}</small> : null;

export const LoginView: FC<LoginViewProps> = ({ onLoggedIn, notice, changeFor }) => {
  const remembered = readRemembered();
  const [authStep, setAuthStep] = useState<1 | 2 | 3>(changeFor ? 3 : 1);
  const [currentPw, setCurrentPw] = useState('');
  const [newPw, setNewPw] = useState('');
  const [newPw2, setNewPw2] = useState('');
  const [minLength, setMinLength] = useState<number | null>(null);
  const [email, setEmail] = useState(remembered);
  const [password, setPassword] = useState('');
  const [showPassword, setShowPassword] = useState(false);
  const [showCur, setShowCur] = useState(false);
  const [showNew, setShowNew] = useState(false);
  const [showNew2, setShowNew2] = useState(false);
  const [remember, setRemember] = useState(remembered !== '');
  const [methods, setMethods] = useState<string[]>(['totp', 'recovery']);
  const [authMethod, setAuthMethod] = useState<MfaVerifyMethod>('totp');
  const [otpCode, setOtpCode] = useState('');
  const [error, setError] = useState('');
  const [fieldErrors, setFieldErrors] = useState<Record<string, string>>({});
  const [info, setInfo] = useState<string | null>(notice ?? null);
  const [isLoading, setIsLoading] = useState(false);
  const [emailSent, setEmailSent] = useState(false);
  const [sendingEmail, setSendingEmail] = useState(false);

  const fail = (e: unknown, fields: string[]) => {
    const p = problemOf(e);
    const fe: Record<string, string> = {};
    for (const f of fields) {
      const m = p?.fieldError(f);
      if (m) fe[f] = m;
    }
    setFieldErrors(fe);
    // Si el error ya está en un campo, no se repite en el aviso general.
    setError(Object.keys(fe).length > 0 && p && Object.keys(p.errors).every((k) => k in fe) ? '' : generalMessage(e));
  };

  const reset = () => {
    setError('');
    setFieldErrors({});
    setInfo(null);
  };

  const handleStep1Submit = async (e: FormEvent) => {
    e.preventDefault();
    reset();
    const fe: Record<string, string> = {};
    if (!/^\S+@\S+\.\S+$/.test(email.trim())) fe.email = 'Escribe un correo válido.';
    if (password === '') fe.password = 'Escribe tu contraseña.';
    if (Object.keys(fe).length > 0) {
      setFieldErrors(fe);
      return;
    }

    setIsLoading(true);
    try {
      const r = await hub.auth.login(email.trim(), password);
      writeRemembered(remember ? email.trim() : null);
      setPassword('');
      if (r.mfa_required) {
        const m = r.methods.length > 0 ? r.methods : ['totp'];
        setMethods(m);
        setAuthMethod(m.includes('totp') ? 'totp' : m.includes('email') ? 'email' : 'recovery');
        setOtpCode('');
        setEmailSent(false);
        setAuthStep(2);
      } else {
        finish(r.user);
      }
    } catch (err) {
      // Fallos de credenciales: un único mensaje, sin revelar si el correo existe ni qué campo falló.
      const p = problemOf(err);
      // Solo credenciales/validación se enmascaran (anti-enumeración); 403 (bloqueo/deshabilitado),
      // 419 (sesión) y demás muestran su motivo real para no confundir al usuario.
      if (p && (p.status === 401 || p.status === 422)) {
        setFieldErrors({});
        setError('Credenciales incorrectas.');
      } else {
        setFieldErrors({});
        setError(generalMessage(err));
      }
    } finally {
      setIsLoading(false);
    }
  };

  /** Cuenta de cliente con contraseña puesta por un administrador o vencida: primero debe cambiarla. */
  const finish = (user: Me) => {
    if (user.type === 'customer' && user.password.change_required) {
      setAuthStep(3);
      return;
    }
    onLoggedIn(user);
  };

  useEffect(() => {
    if (authStep !== 3 || minLength !== null) return;
    hub.auth.passwordPolicy().then(
      (p) => setMinLength(p.min_length),
      () => undefined,
    );
  }, [authStep, minLength]);

  const handleStep3Submit = async (e: FormEvent) => {
    e.preventDefault();
    reset();
    if (newPw !== newPw2) {
      setFieldErrors({ password_confirmation: 'Las contraseñas nuevas no coinciden.' });
      return;
    }
    setIsLoading(true);
    try {
      await hub.auth.changePassword(currentPw, newPw, newPw2);
      setCurrentPw('');
      setNewPw('');
      setNewPw2('');
      onLoggedIn(await hub.auth.me());
    } catch (err) {
      const p = problemOf(err);
      if (p && p.status === 401) {
        setAuthStep(1);
        setError('Tu sesión terminó. Vuelve a ingresar.');
      } else {
        fail(err, ['current_password', 'password', 'password_confirmation']);
      }
    } finally {
      setIsLoading(false);
    }
  };

  const cancelChange = async () => {
    setIsLoading(true);
    try {
      await hub.auth.logout();
    } catch {
      /* la sesión puede haber expirado ya */
    }
    setIsLoading(false);
    setCurrentPw('');
    setNewPw('');
    setNewPw2('');
    reset();
    setAuthStep(1);
  };

  const handleStep2Submit = async (e: FormEvent) => {
    e.preventDefault();
    reset();
    const code = otpCode.trim();
    const numericCode = authMethod === 'totp' || authMethod === 'email';
    if (numericCode && code.length !== 6) {
      setFieldErrors({ code: 'Ingresa el código completo de 6 dígitos.' });
      return;
    }
    if (authMethod === 'recovery' && code === '') {
      setFieldErrors({ code: 'Escribe el código de recuperación completo.' });
      return;
    }

    setIsLoading(true);
    try {
      finish(await hub.auth.verifyMfa(authMethod, code));
    } catch (err) {
      const p = problemOf(err);
      // El paso pendiente venció o se agotaron los intentos: volver a empezar.
      if (p && (p.status === 401 || p.status === 419)) {
        setAuthStep(1);
        setOtpCode('');
        setError(p.status === 401 ? 'La verificación venció. Vuelve a ingresar tu correo y contraseña.' : generalMessage(err));
      } else {
        fail(err, ['code', 'method']);
      }
    } finally {
      setIsLoading(false);
    }
  };

  const switchMethod = (m: MfaVerifyMethod) => {
    setAuthMethod(m);
    setOtpCode('');
    setEmailSent(false);
    reset();
  };

  const sendEmailCode = async () => {
    reset();
    setSendingEmail(true);
    try {
      await hub.auth.sendMfaEmail();
      setEmailSent(true);
      setInfo('Te enviamos un código a tu correo. Revísalo (y la carpeta de no deseados).');
    } catch (err) {
      setError(generalMessage(err));
    } finally {
      setSendingEmail(false);
    }
  };

  const backToStep1 = () => {
    setAuthStep(1);
    setOtpCode('');
    reset();
  };

  const submitLabel = (busy: boolean, children: ReactNode) => (busy ? <span className="spin" /> : children);

  const logo = (
    <span className="auth-logo">
      <img className="logo-mark" src={isotipoColor} alt="" aria-hidden="true" />
      <b>
        Nube<span>Conecta</span>
      </b>
    </span>
  );

  return (
    <div className="auth open" style={{ display: 'grid', position: 'fixed', inset: 0, zIndex: 100 }}>
      <AuthArt />

      {/* Lado Derecho: Formulario conectado a /api/v1/auth */}
      <div className="auth-side">
        {authStep === 1 ? (
          <form className="card auth-card" onSubmit={handleStep1Submit} noValidate>
            <div className="auth-top">
              <AuthLogo />
              <span className="badge-client">Portal del Cliente</span>
            </div>

            <div>
              <h1>Ingresa a tu cuenta</h1>
              <p className="s">Escribe tu correo y contraseña.</p>
            </div>

            {info && (
              <div className="note" role="status" style={{ background: 'var(--surface-2)', border: '1px solid var(--border)', fontSize: 13 }}>
                <Icon name="shield" className="sm" /> <span>{info}</span>
              </div>
            )}

            <div style={{ display: 'grid', gap: 14 }}>
              <label className="field" htmlFor="auMail">
                <span>Correo</span>
                <div className="input-ic">
                  <Icon name="mail" />
                  <input
                    className="input"
                    id="auMail"
                    type="email"
                    value={email}
                    onChange={(e) => setEmail(e.target.value)}
                    autoComplete="username"
                    placeholder="usuario@empresa.com"
                    aria-invalid={fieldErrors.email ? true : undefined}
                    autoFocus={email === ''}
                    required
                  />
                </div>
                <FieldError msg={fieldErrors.email} />
              </label>

              <label className="field" htmlFor="auPw">
                <span>Contraseña</span>
                <div className="pw">
                  <input
                    className="input"
                    id="auPw"
                    type={showPassword ? 'text' : 'password'}
                    value={password}
                    onChange={(e) => setPassword(e.target.value)}
                    placeholder="Escribe tu contraseña"
                    autoComplete="current-password"
                    aria-invalid={fieldErrors.password ? true : undefined}
                    autoFocus={email !== ''}
                    required
                  />
                  <button
                    type="button"
                    onClick={() => setShowPassword(!showPassword)}
                    aria-label={showPassword ? 'Ocultar contraseña' : 'Ver contraseña'}
                  >
                    <Icon name={showPassword ? 'eyeOff' : 'eye'} className="sm" />
                  </button>
                </div>
                <FieldError msg={fieldErrors.password} />
              </label>

              <div className="row-b">
                <label className="check">
                  <input type="checkbox" checked={remember} onChange={(e) => setRemember(e.target.checked)} />
                  Recordar correo en este equipo
                </label>
                <button
                  type="button"
                  className="linkbtn"
                  onClick={() => {
                    window.location.hash = '#/olvide';
                  }}
                >
                  ¿Olvidaste tu contraseña?
                </button>
              </div>

              {error && <div className="err" role="alert" style={{ padding: '6px 0' }}>{error}</div>}

              <button className="btn primary lg block" type="submit" disabled={isLoading} style={{ marginTop: 4 }}>
                {submitLabel(
                  isLoading,
                  <>
                    Ingresar <Icon name="arrow" className="sm" />
                  </>,
                )}
              </button>
            </div>
          </form>
        ) : authStep === 3 ? (
          <form className="card auth-card" onSubmit={handleStep3Submit} noValidate>
            <div className="auth-top">
              <AuthLogo />
              <span className="badge-client">Portal del Cliente</span>
            </div>

            <div>
              <h1>Cambia tu contraseña</h1>
              <p className="s">Por seguridad debes definir una contraseña nueva antes de continuar.</p>
            </div>

            <div style={{ display: 'grid', gap: 14 }}>
              <label className="field" htmlFor="auPwCur">
                <span>Contraseña actual</span>
                <div className="pw">
                  <input
                    className="input"
                    id="auPwCur"
                    type={showCur ? 'text' : 'password'}
                    value={currentPw}
                    onChange={(e) => setCurrentPw(e.target.value)}
                    autoComplete="current-password"
                    aria-invalid={fieldErrors.current_password ? true : undefined}
                    autoFocus
                    required
                  />
                  <button type="button" onClick={() => setShowCur(!showCur)} aria-label={showCur ? 'Ocultar contraseña' : 'Ver contraseña'}>
                    <Icon name={showCur ? 'eyeOff' : 'eye'} className="sm" />
                  </button>
                </div>
                <FieldError msg={fieldErrors.current_password} />
              </label>

              <label className="field" htmlFor="auPwNew">
                <span>Contraseña nueva</span>
                <div className="pw">
                  <input
                    className="input"
                    id="auPwNew"
                    type={showNew ? 'text' : 'password'}
                    value={newPw}
                    onChange={(e) => setNewPw(e.target.value)}
                    autoComplete="new-password"
                    minLength={minLength ?? undefined}
                    aria-invalid={fieldErrors.password ? true : undefined}
                    aria-describedby="auPwHelp"
                    required
                  />
                  <button type="button" onClick={() => setShowNew(!showNew)} aria-label={showNew ? 'Ocultar contraseña' : 'Ver contraseña'}>
                    <Icon name={showNew ? 'eyeOff' : 'eye'} className="sm" />
                  </button>
                </div>
                {fieldErrors.password ? (
                  <FieldError msg={fieldErrors.password} />
                ) : (
                  <small id="auPwHelp" style={{ display: 'block', marginTop: 4, color: 'var(--muted)' }}>
                    {minLength ? `Mínimo ${minLength} caracteres. No puede repetir contraseñas recientes.` : 'No puede repetir contraseñas recientes.'}
                  </small>
                )}
              </label>

              <label className="field" htmlFor="auPwNew2">
                <span>Repite la contraseña nueva</span>
                <div className="pw">
                  <input
                    className="input"
                    id="auPwNew2"
                    type={showNew2 ? 'text' : 'password'}
                    value={newPw2}
                    onChange={(e) => setNewPw2(e.target.value)}
                    autoComplete="new-password"
                    aria-invalid={fieldErrors.password_confirmation ? true : undefined}
                    required
                  />
                  <button type="button" onClick={() => setShowNew2(!showNew2)} aria-label={showNew2 ? 'Ocultar contraseña' : 'Ver contraseña'}>
                    <Icon name={showNew2 ? 'eyeOff' : 'eye'} className="sm" />
                  </button>
                </div>
                <FieldError msg={fieldErrors.password_confirmation} />
              </label>

              {error && <div className="err" role="alert" style={{ padding: '6px 0' }}>{error}</div>}

              <button className="btn primary lg block" type="submit" disabled={isLoading}>
                {submitLabel(
                  isLoading,
                  <>
                    <Icon name="check" className="sm" /> Guardar y continuar
                  </>,
                )}
              </button>
            </div>

            <div className="row-b" style={{ borderTop: '1px solid var(--border)', paddingTop: 14 }}>
              <button type="button" className="linkbtn" onClick={() => void cancelChange()} disabled={isLoading}>
                Cerrar sesión
              </button>
            </div>
          </form>
        ) : (
          <form className="card auth-card" onSubmit={handleStep2Submit} noValidate>
            <div className="auth-top">
              <AuthLogo />
              <span className="chip ok" style={{ gap: 4 }}>
                <Icon name="shield" className="sm" /> Verificación en dos pasos activa
              </span>
            </div>

            <div>
              <h1>Verificación de identidad</h1>
              <p className="s">
                {authMethod === 'totp'
                  ? 'Confirma que eres tú con el código de 6 dígitos de tu aplicación autenticadora.'
                  : authMethod === 'email'
                    ? 'Te enviamos un código de 6 dígitos a tu correo. Vence a los pocos minutos y sirve una sola vez.'
                    : 'Escribe uno de tus códigos de recuperación. Cada código se usa una sola vez.'}
              </p>
            </div>

            {methods.length > 1 && (
              <div className="seg" role="group" aria-label="Método de verificación" style={{ alignSelf: 'start', flexWrap: 'wrap' }}>
                {methods.includes('totp') && (
                  <button type="button" aria-pressed={authMethod === 'totp'} onClick={() => switchMethod('totp')}>
                    <Icon name="phonem" className="sm" /> App autenticadora
                  </button>
                )}
                {methods.includes('email') && (
                  <button type="button" aria-pressed={authMethod === 'email'} onClick={() => switchMethod('email')}>
                    <Icon name="mail" className="sm" /> Código por correo
                  </button>
                )}
                {methods.includes('recovery') && (
                  <button type="button" aria-pressed={authMethod === 'recovery'} onClick={() => switchMethod('recovery')}>
                    <Icon name="shield" className="sm" /> Código de recuperación
                  </button>
                )}
              </div>
            )}

            {authMethod === 'totp' && (
              <div className="note" style={{ background: 'var(--surface-2)', border: '1px solid var(--border)' }}>
                <Icon name="shield" className="sm" />
                <div style={{ fontSize: 13, lineHeight: 1.4 }}>
                  Abre tu aplicación (Google Authenticator, Microsoft Authenticator o 1Password) y copia el código de <b>NubeConecta</b>.
                </div>
              </div>
            )}

            {authMethod === 'email' && !emailSent ? (
              <>
                {error && <div className="err" role="alert" style={{ textAlign: 'center' }}>{error}</div>}
                <button type="button" className="btn primary lg block" onClick={() => void sendEmailCode()} disabled={sendingEmail}>
                  {submitLabel(
                    sendingEmail,
                    <>
                      <Icon name="mail" className="sm" /> Enviar código a mi correo
                    </>,
                  )}
                </button>
              </>
            ) : (
              <>
                <div className="otp-box">
                  <label className="field" htmlFor="auCode" style={{ textAlign: 'center' }}>
                    <span style={{ fontSize: 13, fontWeight: 700, color: 'var(--text)' }}>
                      {authMethod === 'recovery' ? 'Código de recuperación' : 'Código de 6 dígitos'}
                    </span>
                    {authMethod === 'recovery' ? (
                      <input
                        key="recovery"
                        className="input"
                        id="auCode"
                        autoComplete="off"
                        spellCheck={false}
                        maxLength={64}
                        value={otpCode}
                        onChange={(e) => setOtpCode(e.target.value)}
                        placeholder="Código de recuperación"
                        aria-invalid={fieldErrors.code ? true : undefined}
                        style={{ textAlign: 'center', fontFamily: 'monospace' }}
                        autoFocus
                        required
                      />
                    ) : (
                      <input
                        key={authMethod}
                        className="input otp-in"
                        id="auCode"
                        inputMode="numeric"
                        autoComplete="one-time-code"
                        maxLength={6}
                        value={otpCode}
                        onChange={(e) => setOtpCode(e.target.value.replace(/\D/g, '').slice(0, 6))}
                        placeholder="000000"
                        aria-invalid={fieldErrors.code ? true : undefined}
                        autoFocus
                        required
                      />
                    )}
                  </label>
                  <FieldError msg={fieldErrors.code ?? fieldErrors.method} />
                </div>

                {error && <div className="err" role="alert" style={{ textAlign: 'center' }}>{error}</div>}

                <button className="btn primary lg block" type="submit" disabled={isLoading}>
                  {submitLabel(
                    isLoading,
                    <>
                      <Icon name="check" className="sm" /> Verificar e iniciar sesión
                    </>,
                  )}
                </button>

                {authMethod === 'email' && (
                  <button type="button" className="linkbtn" onClick={() => void sendEmailCode()} disabled={sendingEmail} style={{ justifySelf: 'center' }}>
                    {sendingEmail ? 'Enviando…' : 'Reenviar código'}
                  </button>
                )}
              </>
            )}

            <div className="row-b" style={{ borderTop: '1px solid var(--border)', paddingTop: 14 }}>
              <button type="button" className="linkbtn" onClick={backToStep1}>
                ← Usar otra cuenta
              </button>
            </div>
          </form>
        )}
      </div>
    </div>
  );
};
