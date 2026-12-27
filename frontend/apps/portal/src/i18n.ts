/**
 * i18n del portal del cliente (es/en, regla es/en del contrato). i18next +
 * react-i18next. El idioma sale, en orden: preferencia guardada por el usuario
 * (localStorage), idioma del navegador, y por defecto español. Cuando la sesión
 * real carga, si el usuario no eligió idioma a mano, se adopta el de su perfil
 * (`users.locale`) con `adoptUserLocale`.
 */
import i18n from 'i18next';
import { initReactI18next } from 'react-i18next';
import { API_LABELS, setApiLabelTranslator } from '@hub/api';
import { es } from './locales/es';
import { en } from './locales/en';

export const SUPPORTED_LANGS = ['es', 'en'] as const;
export type Lang = (typeof SUPPORTED_LANGS)[number];

const STORAGE_KEY = 'portal_lang';

function normalize(value: string | null | undefined): Lang | null {
  if (!value) return null;
  const base = value.toLowerCase().split('-')[0];
  return (SUPPORTED_LANGS as readonly string[]).includes(base) ? (base as Lang) : null;
}

/** Preferencia explícita guardada por el usuario (el selector la escribe). */
export function savedLang(): Lang | null {
  try {
    return normalize(localStorage.getItem(STORAGE_KEY));
  } catch {
    return null;
  }
}

function initialLang(): Lang {
  return savedLang() ?? normalize(typeof navigator !== 'undefined' ? navigator.language : null) ?? 'es';
}

/** Cambia el idioma y lo recuerda como preferencia explícita del usuario. */
export function setLang(lang: Lang): void {
  try {
    localStorage.setItem(STORAGE_KEY, lang);
  } catch {
    /* almacenamiento no disponible: el cambio aplica solo a esta sesión */
  }
  void i18n.changeLanguage(lang);
}

/**
 * Adopta el idioma del perfil del usuario (`users.locale`) SOLO si no eligió uno
 * a mano antes. No lo guarda como preferencia explícita: si el usuario cambia su
 * locale en el panel, el portal lo seguirá hasta que use el selector.
 */
export function adoptUserLocale(locale: string | null | undefined): void {
  if (savedLang()) return;
  const lang = normalize(locale);
  if (lang && lang !== i18n.language) void i18n.changeLanguage(lang);
}

void i18n.use(initReactI18next).init({
  resources: { es: { translation: es }, en: { translation: en } },
  lng: initialLang(),
  fallbackLng: 'es',
  interpolation: { escapeValue: false },
  returnNull: false,
});

// Etiquetas del paquete @hub/api (estados de pedidos, comprobantes, etc.).
i18n.addResourceBundle('es', 'api', API_LABELS.es, true, true);
i18n.addResourceBundle('en', 'api', API_LABELS.en, true, true);
setApiLabelTranslator((key) => i18n.t(key));

export default i18n;
