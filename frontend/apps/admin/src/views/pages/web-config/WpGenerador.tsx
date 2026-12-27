/**
 * WordPress › Generador de shortcodes (prototipo vWp, pestaña «generador»;
 * handlers scName, scOpt, scBrand; l.2479-2481 y l.2500-2502).
 */
import { useState } from 'react';
import { BRANDS, SCDEF, type BrandId } from '../../../data';
import { catName } from '../comercial/catalogData';
import { ScPreview } from './previews';
import { ScBox, SoonNote } from './shared';
import { embedCode, scCode, scOpts, scValues, type ScVals } from './wpData';
import { Note } from '../../../components/ui';
import { useTranslation } from 'react-i18next';
import i18n from '../../../i18n';

const NS = 'wp-generador';
i18n.addResourceBundle('es', NS, {
  soon: 'La configuración de los bloques se leerá y guardará desde el plugin cuando esté disponible la administración del sistema.',
  block: 'Bloque',
  yes: 'Sí',
  optional: '(opcional)',
  opt_tipo: 'Tipo',
  opt_ids: 'Ids',
  opt_ciclo: 'Ciclo',
  opt_moneda: 'Moneda',
  opt_columnas: 'Columnas',
  opt_destacados: 'Destacados',
  opt_id: 'Id',
  opt_extensiones: 'Extensiones',
  opt_mostrar: 'Mostrar',
  opt_boton: 'Boton',
  opt_texto: 'Texto',
  opt_estilo: 'Estilo',
  opt_marca: 'Marca',
  opt_doc: 'Doc',
  opt_version: 'Version',
  opt_pasos: 'Pasos',
  opt_grupo: 'Grupo',
  opt_historial: 'Historial',
  opt_cuenta_regresiva: 'Cuenta regresiva',
  opt_predeterminada: 'Predeterminada',
  brandStyle: 'Ver con estilo de la marca',
  code: 'Código para pegar',
  codeFormat: 'Formato del código',
  embed: 'Web a medida',
  embedNoteA: 'Pega este bloque en tu web a medida. Una sola vez por página, agrega también el',
  embedNoteB: 'con tu',
  publishableKey: 'clave publicable',
  embedNoteC: '(lo entrega «Sitios → Web a medida → clave publicable»).',
  customIncluded: 'Incluidos los productos personalizados del catálogo (tipo «{{type}}» y categorías nuevas).',
  previewTitle: 'Vista previa en la web de la marca',
});
i18n.addResourceBundle('en', NS, {
  soon: 'Block settings will be read and saved from the plugin once system administration is available.',
  block: 'Block',
  yes: 'Yes',
  optional: '(optional)',
  opt_tipo: 'Type',
  opt_ids: 'IDs',
  opt_ciclo: 'Billing cycle',
  opt_moneda: 'Currency',
  opt_columnas: 'Columns',
  opt_destacados: 'Featured',
  opt_id: 'ID',
  opt_extensiones: 'Extensions',
  opt_mostrar: 'Show',
  opt_boton: 'Button',
  opt_texto: 'Text',
  opt_estilo: 'Style',
  opt_marca: 'Brand',
  opt_doc: 'Document',
  opt_version: 'Version',
  opt_pasos: 'Steps',
  opt_grupo: 'Group',
  opt_historial: 'History',
  opt_cuenta_regresiva: 'Countdown',
  opt_predeterminada: 'Default',
  brandStyle: 'Preview with brand style',
  code: 'Code to paste',
  codeFormat: 'Code format',
  embed: 'Custom website',
  embedNoteA: 'Paste this block into your custom website. Once per page, also add the',
  embedNoteB: 'with your',
  publishableKey: 'publishable key',
  embedNoteC: '(you get it from “Sites → Custom website → publishable key”).',
  customIncluded: 'Custom catalog products are included (type “{{type}}” and new categories).',
  previewTitle: 'Preview on the brand website',
});

const lbl = (k: string): string => {
  const l = k.replace('_', ' ');
  return l[0].toUpperCase() + l.slice(1);
};

export default function WpGenerador({ name, setName, vals, setVals, brand, setBrand }: { name: string; setName: (v: string) => void; vals: ScVals; setVals: (v: ScVals) => void; brand: BrandId; setBrand: (b: BrandId) => void }) {
  const { t } = useTranslation(NS);
  const sc = SCDEF[name] ? name : 'hub_planes';
  const d = SCDEF[sc];
  const v = scValues(sc, vals);
  const set = (k: string, x: string | number | boolean) => setVals({ ...vals, [sc + '.' + k]: x });
  const [fmt, setFmt] = useState<'wp' | 'embed'>('wp');
  return (
    <div className="card-b" style={{ paddingTop: 16 }}>
      <SoonNote>{t('soon')}</SoonNote>
      <div className="grid g-2">
        <div className="stack">
          <div className="form-grid">
            <label className="field full" htmlFor="scN">
              {t('block')}
              <select id="scN" className="select" value={sc} onChange={(e) => setName(e.target.value)}>
                {Object.keys(SCDEF).map((k) => (
                  <option key={k} value={k}>
                    {k} — {SCDEF[k].d}
                  </option>
                ))}
              </select>
            </label>
            {d.o.map(([k, ty]) => {
              const id = 'sco_' + k;
              if (ty === 'sel') {
                const opts = scOpts(k, sc);
                const cur = String(v[k]);
                return (
                  <label className="field" htmlFor={id} key={sc + k}>
                    {t(`opt_${k}`, { defaultValue: lbl(k) })}
                    <select id={id} className="select" value={opts.some((o) => o[0] === cur) ? cur : opts[0]?.[0] ?? ''} onChange={(e) => set(k, e.target.value)}>
                      {opts.map(([ov, ol]) => (
                        <option key={ov} value={ov}>
                          {ol}
                        </option>
                      ))}
                    </select>
                  </label>
                );
              }
              if (ty === 'chk')
                return (
                  <div className="field" key={sc + k}>
                    {t(`opt_${k}`, { defaultValue: lbl(k) })}
                    <label className="check">
                      <input type="checkbox" checked={!!v[k]} onChange={(e) => set(k, e.target.checked)} />
                      {t('yes')}
                    </label>
                  </div>
                );
              return (
                <label className="field" htmlFor={id} key={sc + k}>
                  {t(`opt_${k}`, { defaultValue: lbl(k) }) + (k === 'ids' ? ` ${t('optional')}` : '')}
                  <input
                    id={id}
                    className={`input${k === 'ids' || k === 'extensiones' ? ' mono' : ''}`}
                    type={ty === 'num' ? 'number' : 'text'}
                    min={ty === 'num' ? 1 : undefined}
                    max={ty === 'num' ? (k === 'historial' ? 90 : 6) : undefined}
                    value={String(v[k] ?? '')}
                    placeholder={k === 'ids' ? 'HP1,HP2' : undefined}
                    onChange={(e) => set(k, e.target.value)}
                  />
                </label>
              );
            })}
            <label className="field" htmlFor="scB">
              {t('brandStyle')}
              <select id="scB" className="select" value={brand} onChange={(e) => setBrand(e.target.value as BrandId)}>
                {BRANDS.map((b) => (
                  <option key={b.id} value={b.id}>
                    {b.n}
                  </option>
                ))}
              </select>
            </label>
          </div>
          <div className="field">
            <div style={{ display: 'flex', justifyContent: 'space-between', alignItems: 'center', gap: 8, flexWrap: 'wrap' }}>
              <span>{t('code')}</span>
              <div className="seg" role="group" aria-label={t('codeFormat')}>
                <button type="button" aria-pressed={fmt === 'wp'} onClick={() => setFmt('wp')}>WordPress</button>
                <button type="button" aria-pressed={fmt === 'embed'} onClick={() => setFmt('embed')}>{t('embed')}</button>
              </div>
            </div>
            <ScBox code={fmt === 'embed' ? embedCode(sc, vals) : scCode(sc, vals)} id="scOut" />
          </div>
          {fmt === 'embed' ? <Note icon="info">{t('embedNoteA')} <code>&lt;script&gt;</code> {t('embedNoteB')} <b>{t('publishableKey')}</b> {t('embedNoteC')}</Note> : null}
          <p style={{ margin: 0, fontSize: 12.5, color: 'var(--muted)' }}>{t('customIncluded', { type: catName('personalizados') })}</p>
        </div>
        <div>
          <h3 className="fs">{t('previewTitle')}</h3>
          <div>
            <ScPreview name={sc} vals={vals} brand={brand} />
          </div>
        </div>
      </div>
    </div>
  );
}
