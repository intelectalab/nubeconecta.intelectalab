/**
 * Selector de idioma del portal (es/en). Guarda la elección como preferencia
 * explícita del usuario (localStorage) y cambia i18next en el acto. Mismo estilo
 * que el selector de moneda de la cabecera.
 */
import { useTranslation } from 'react-i18next';
import { setLang, SUPPORTED_LANGS, type Lang } from '../i18n';

export function LanguageSwitcher() {
  const { t, i18n } = useTranslation();
  const current = (SUPPORTED_LANGS as readonly string[]).includes(i18n.language) ? (i18n.language as Lang) : 'es';

  return (
    <div className="tb-select">
      <label htmlFor="selLang">{t('common.language')}</label>
      <select
        id="selLang"
        aria-label={t('common.language')}
        value={current}
        onChange={(e) => setLang(e.target.value as Lang)}
      >
        <option value="es">{t('common.spanish')}</option>
        <option value="en">{t('common.english')}</option>
      </select>
    </div>
  );
}
