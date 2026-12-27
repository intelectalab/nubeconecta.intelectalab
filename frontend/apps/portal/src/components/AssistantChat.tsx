/**
 * Asistente del portal: botón flotante abajo a la derecha que abre un panel de chat
 * (pantalla completa en móvil). Las respuestas son las mismas reglas locales de antes;
 * aquí solo se cuida la experiencia: burbujas, «escribiendo…», sugerencias, teclado y foco.
 */
import { useEffect, useId, useRef, useState } from 'react';
import type { FC, KeyboardEvent as ReactKeyboardEvent } from 'react';
import type { TFunction } from 'i18next';
import { useTranslation } from 'react-i18next';
import { Icon } from '@hub/ui';

interface Msg {
  from: 'bot' | 'user';
  text: string;
  at: string;
}

const now = () => new Date().toLocaleTimeString([], { hour: '2-digit', minute: '2-digit' });

/** Sugerencias rápidas: lo que el portal ya permite hacer. */
const suggestions = (t: TFunction): { label: string; icon: string; text: string }[] => [
  { label: t('assistant.sug.servicesLabel'), icon: 'server', text: t('assistant.sug.servicesText') },
  { label: t('assistant.sug.invoicesLabel'), icon: 'receipt', text: t('assistant.sug.invoicesText') },
  { label: t('assistant.sug.voucherLabel'), icon: 'card', text: t('assistant.sug.voucherText') },
  { label: t('assistant.sug.ticketLabel'), icon: 'msg', text: t('assistant.sug.ticketText') },
];

/**
 * Reglas de respuesta: guía NAVEGACIONAL únicamente. No inventa datos del cliente
 * (facturas, montos, fechas): solo indica en qué sección hacer cada cosa y, para lo
 * que no resuelve, deriva a un ticket. Mientras no exista el asistente de IA real
 * (módulo AIA), este ayudante no debe afirmar nada sobre la cuenta del cliente.
 * El emparejamiento reconoce palabras clave en español y en inglés.
 */
function replyFor(userMsg: string, t: TFunction): string {
  const m = userMsg.toLowerCase();
  if (m.includes('pagar') || m.includes('pago') || m.includes('factura') || m.includes('pay') || m.includes('invoice') || m.includes('bill')) {
    return t('assistant.reply.billing');
  }
  if (m.includes('cpanel') || m.includes('correo') || m.includes('mail') || m.includes('email')) {
    return t('assistant.reply.cpanel');
  }
  if (m.includes('respaldo') || m.includes('backup') || m.includes('restore')) {
    return t('assistant.reply.backups');
  }
  if (m.includes('dominio') || m.includes('domain')) {
    return t('assistant.reply.domains');
  }
  return t('assistant.reply.default');
}

function ChatIcon() {
  return (
    <svg className="i" viewBox="0 0 24 24" aria-hidden="true" focusable="false">
      <path d="M21 11.5a8.4 8.4 0 0 1-9 8.4 9.3 9.3 0 0 1-3.6-.7L3 21l1.6-4.6A8 8 0 0 1 3 11.5 8.4 8.4 0 0 1 12 3a8.4 8.4 0 0 1 9 8.5z" />
      <path d="M8 11.5h.01M12 11.5h.01M16 11.5h.01" />
    </svg>
  );
}

function CloseIcon() {
  return (
    <svg className="i" viewBox="0 0 24 24" aria-hidden="true" focusable="false">
      <path d="M6 6l12 12M18 6 6 18" />
    </svg>
  );
}

function SendIcon() {
  return (
    <svg className="i" viewBox="0 0 24 24" aria-hidden="true" focusable="false">
      <path d="M22 2 11 13" />
      <path d="M22 2 15 22l-4-9-9-4z" />
    </svg>
  );
}

export interface AssistantChatProps {
  /** Nombre de pila para el saludo. */
  userName?: string;
  /** Marca del portal (marca blanca): el asistente nunca muestra el nombre del operador. */
  brandName?: string;
  /** Lleva al centro de soporte para hablar con una persona. */
  onOpenTicket?: () => void;
}

export const AssistantChat: FC<AssistantChatProps> = ({ userName, brandName, onOpenTicket }) => {
  const { t } = useTranslation();
  const brand = brandName?.trim() || t('assistant.defaultBrand');
  const [open, setOpen] = useState(false);
  const [msgs, setMsgs] = useState<Msg[]>(() => [
    { from: 'bot', text: t('assistant.greeting', { name: userName ? `, ${userName}` : '', brand }), at: now() },
  ]);
  const [input, setInput] = useState('');
  const [typing, setTyping] = useState(false);
  const launcherRef = useRef<HTMLButtonElement>(null);
  const inputRef = useRef<HTMLTextAreaElement>(null);
  const listRef = useRef<HTMLDivElement>(null);
  const timers = useRef<number[]>([]);
  const titleId = useId();
  const panelId = useId();

  useEffect(() => () => timers.current.forEach((t) => window.clearTimeout(t)), []);

  /* Al abrir, foco en el campo de texto. */
  useEffect(() => {
    if (open) inputRef.current?.focus();
  }, [open]);

  /* Autoscroll al último mensaje. */
  useEffect(() => {
    const el = listRef.current;
    if (el) el.scrollTop = el.scrollHeight;
  }, [msgs, typing, open]);

  /* Textarea que crece con el contenido (hasta 4 líneas aprox.). */
  useEffect(() => {
    const el = inputRef.current;
    if (!el) return;
    el.style.height = 'auto';
    el.style.height = `${Math.min(el.scrollHeight, 112)}px`;
  }, [input]);

  const close = () => {
    setOpen(false);
    launcherRef.current?.focus();
  };

  /* Escape también cierra si el foco quedó en el documento (p. ej. tras un clic fuera de un control). */
  useEffect(() => {
    if (!open) return;
    const onKey = (e: KeyboardEvent) => {
      if (e.key !== 'Escape' || e.defaultPrevented) return;
      const a = document.activeElement;
      if (!a || a === document.body || a === launcherRef.current) {
        setOpen(false);
        launcherRef.current?.focus();
      }
    };
    document.addEventListener('keydown', onKey);
    return () => document.removeEventListener('keydown', onKey);
  }, [open]);

  const send = (txt: string) => {
    const userMsg = txt.trim();
    if (!userMsg || typing) return;
    setMsgs((prev) => [...prev, { from: 'user', text: userMsg, at: now() }]);
    setInput('');
    setTyping(true);
    /* Las sugerencias desaparecen al enviar: el foco pasa al campo de texto y no se pierde. */
    inputRef.current?.focus();
    timers.current.push(
      window.setTimeout(() => {
        setMsgs((prev) => [...prev, { from: 'bot', text: replyFor(userMsg, t), at: now() }]);
        setTyping(false);
      }, 600),
    );
  };

  const onKeyDown = (e: ReactKeyboardEvent<HTMLTextAreaElement>) => {
    if (e.key === 'Enter' && !e.shiftKey && !e.nativeEvent.isComposing) {
      e.preventDefault();
      send(input);
    }
  };

  const empty = !msgs.some((m) => m.from === 'user');

  return (
    <>
      <button
        ref={launcherRef}
        type="button"
        className={`chat-launcher${open ? ' is-open' : ''}`}
        onClick={() => (open ? close() : setOpen(true))}
        aria-label={open ? t('assistant.closeLabel') : t('assistant.openLabel', { brand })}
        aria-expanded={open}
        aria-controls={panelId}
        title={t('assistant.title', { brand })}
      >
        {open ? <CloseIcon /> : <ChatIcon />}
      </button>

      <section
        id={panelId}
        className={`chat${open ? ' open' : ''}`}
        role="dialog"
        aria-modal="false"
        aria-label={t('assistant.title', { brand })}
        hidden={!open}
        onKeyDown={(e) => {
          if (e.key === 'Escape') {
            e.stopPropagation();
            close();
          }
        }}
      >
        <header className="chat-h">
          <span className="ico" aria-hidden="true">
            <ChatIcon />
          </span>
          <div className="ttl">
            <b id={titleId}>{t('assistant.title', { brand })}</b>
            <small>
              <i className="online" aria-hidden="true" /> {typing ? t('assistant.typing') : t('assistant.online')}
            </small>
          </div>
          <button type="button" className="x" onClick={close} aria-label={t('assistant.closeLabel')}>
            <CloseIcon />
          </button>
        </header>

        <div ref={listRef} className="chat-b" role="log" aria-live="polite" aria-relevant="additions" aria-label={t('assistant.messagesLabel')}>
          {msgs.map((m, idx) => (
            <div key={idx} className={`cmsg ${m.from === 'bot' ? 'bot' : 'me'}`}>
              {m.from === 'bot' ? (
                <span className="av" aria-hidden="true">
                  <ChatIcon />
                </span>
              ) : null}
              <div className="cmsg-c">
                <span className="sr-only">{m.from === 'bot' ? t('assistant.botSays') : t('assistant.youSays')}</span>
                <div className={`bub ${m.from === 'bot' ? 'bot' : 'me'}`}>{m.text}</div>
                <time className="at">{m.at}</time>
              </div>
            </div>
          ))}
          {typing ? (
            <div className="cmsg bot" aria-label={t('assistant.isTyping')}>
              <span className="av" aria-hidden="true">
                <ChatIcon />
              </span>
              <div className="bub bot typing">
                <span className="dots" aria-hidden="true">
                  <i />
                  <i />
                  <i />
                </span>
                <span className="sr-only">{t('assistant.typing')}</span>
              </div>
            </div>
          ) : null}
          {empty && !typing ? (
            <div className="sugs" role="group" aria-label={t('assistant.suggestionsLabel')}>
              <span className="sugs-t">{t('assistant.canHelp')}</span>
              {suggestions(t).map((s) => (
                <button key={s.label} type="button" onClick={() => send(s.text)}>
                  <Icon name={s.icon} className="sm" />
                  {s.label}
                </button>
              ))}
            </div>
          ) : null}
        </div>

        {onOpenTicket ? (
          <div className="chat-human">
            <button
              type="button"
              onClick={() => {
                close();
                onOpenTicket();
              }}
            >
              <Icon name="user" className="sm" /> {t('assistant.human')}
            </button>
          </div>
        ) : null}

        <form
          className="chat-f"
          onSubmit={(e) => {
            e.preventDefault();
            send(input);
          }}
        >
          <label className="sr-only" htmlFor={`${panelId}-in`}>
            {t('assistant.inputLabel')}
          </label>
          <textarea
            id={`${panelId}-in`}
            ref={inputRef}
            rows={1}
            placeholder={t('assistant.placeholder')}
            value={input}
            onChange={(e) => setInput(e.target.value)}
            onKeyDown={onKeyDown}
            aria-describedby={`${panelId}-hint`}
          />
          <button type="submit" className="send" disabled={!input.trim() || typing} aria-label={t('assistant.send')}>
            <SendIcon />
          </button>
        </form>
        <p className="chat-hint" id={`${panelId}-hint`}>
          {t('assistant.hint')}
        </p>
      </section>
    </>
  );
};
