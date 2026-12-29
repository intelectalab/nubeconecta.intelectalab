/**
 * «Mi sitio» (#mi-sitio): la empresa elige una plantilla, escribe sus textos, ve cómo queda en computadora y en
 * celular, y publica. El público sigue viendo lo publicado hasta que vuelva a publicar. Los precios salen del catálogo.
 * Las imágenes se suben al elegirlas y se muestran al guardar el borrador.
 */
import { Trans, useTranslation } from 'react-i18next';
import i18n from '../../i18n';
import { useEffect, useRef, useState } from 'react';
import {
  type MySite,
  type MySiteContent,
  type MySiteField,
  type MySitePair,
  type MySiteTemplate,
  type MySiteValue,
  type SiteCodeBlock,
  type SiteCodeBlockInput,
  type SiteCodeBlockKind,
  type SiteCodeBlockPlacement,
} from '@hub/api';
import { useApp } from '../../app/context';
import type { ViewProps } from '../../app/routes';
import { Icon } from '../../components/Icon';
import { Chip, EmptyState, Note, PageHead, Skeleton, Switch } from '../../components/ui';
import { errorText, fDate, useLoad } from './clientes/shared';
import { useCan } from './configuracion/shared';
import { hub } from '../../auth/client';

const NS = 'mi-sitio-view';
i18n.addResourceBundle('es', NS, {
  kind_javascript: 'JavaScript',
  kind_css: 'CSS (estilos)',
  placement_head: 'En el encabezado (<head>)',
  placement_body_end: 'Al final de la página (antes de </body>)',
  title: 'Mi sitio',
  sub: 'Elija un diseño, escriba sus textos y publique. Los planes y precios salen de su catálogo.',
  onlineSales: 'Ventas en línea',
  colors: 'Colores',
  pickerTitle: 'Elija cómo se verá su página',
  loadError: 'No se pudo cargar:',
  retry: 'Reintentar',
  designChosen: 'Diseño elegido',
  designChosenKeep: 'Sus textos se conservan. Revise y publique cuando quiera.',
  designChosenNew: 'Ahora complete los textos de «{{name}}».',
  designChangeFailed: 'No se pudo cambiar el diseño',
  close: 'Cerrar',
  noDesigns: 'Aún no hay diseños',
  noDesignsText: 'Escriba a soporte para que los activen en su cuenta.',
  inUse: 'En uso',
  applying: 'Aplicando…',
  useDesign: 'Usar este diseño',
  pageHome: 'Inicio',
  pagePlans: 'Planes',
  pageDomains: 'Dominios',
  pageAbout: 'Nosotros',
  pageContact: 'Contacto',
  saveFailed: 'No se pudo guardar',
  published: 'Página publicada',
  publishedText: 'Sus visitantes ya ven los cambios.',
  publishFailed: 'No se pudo publicar',
  templateUpdated: 'Plantilla actualizada',
  templateUpdatedText: 'Revísela y publique cuando quiera.',
  updateFailed: 'No se pudo actualizar',
  stateUnpublished: 'Sin publicar',
  statePending: 'Cambios sin publicar',
  statePublished: 'Publicada',
  yourBrand: 'Su marca',
  template: 'Plantilla',
  lastPublished: 'Última publicación: {{date}}',
  viewPage: 'Ver página',
  changeDesign: 'Cambiar diseño',
  draftSaved: 'Borrador guardado',
  draftSavedText: 'Solo usted lo ve hasta publicar.',
  saveDraft: 'Guardar borrador',
  wait: 'Un momento…',
  publish: 'Publicar',
  upgradeNote: 'Hay una versión nueva de su plantilla, con varias páginas y compra en línea. Sus textos se conservan.',
  useNewVersion: 'Usar la versión nueva',
  plansNote: 'Los planes y precios se editan en <a>Catálogo de productos</a>. Aparecen los que tienen «Venta en línea».',
  preview: 'Vista previa',
  pageLabel: 'Página',
  viewDesktop: 'Ver en computadora',
  viewPhone: 'Ver en celular',
  openFull: 'Ver en grande',
  fullscreen: 'Pantalla completa',
  exitFullscreen: 'Salir',
  sectionsNav: 'Secciones',
  previewTitle: 'Vista previa de su página',
  saveToPreview: 'Guarde el borrador para ver sus últimos cambios aquí.',
  imageUploaded: 'Imagen subida',
  imageUploadedText: 'Guarde el borrador para verla en la página.',
  uploadFailed: 'No se pudo subir',
  currentImage: 'Imagen actual',
  uploading: 'Subiendo…',
  changeImage: 'Cambiar imagen',
  uploadImage: 'Subir imagen',
  remove: 'Quitar',
  imageFormats: 'JPG, PNG o WebP.',
  dropHere: 'Arrastra una imagen o haz clic para cargar',
  dropActive: 'Suelta la imagen para cargarla',
  pairTitleAria: '{{label}}: título {{n}}',
  pairTextAria: '{{label}}: texto {{n}}',
  pairTitle: 'Título',
  pairText: 'Texto',
  removeItem: 'Quitar «{{name}}»',
  add: 'Agregar',
  onePerLine: 'Uno por línea',
  onePerLineHint: 'Un elemento por línea.',
  missingData: 'Faltan datos',
  missingDataText: 'Escribe un nombre y el código.',
  blockSaved: 'Bloque guardado',
  republish: 'Vuelve a publicar tu sitio para que el cambio se vea en línea.',
  confirmDelete: '¿Eliminar el bloque «{{name}}»?',
  blockDeleted: 'Bloque eliminado',
  deleteFailed: 'No se pudo eliminar',
  codeBlocks: 'Bloques de código',
  addBlock: 'Añadir bloque',
  blocksNote: 'Pega aquí código de terceros (analítica, píxel de remarketing, chat o un estilo CSS puntual). Se añade tal cual a tu sitio público, nunca al panel. Tú eres responsable del código que pegues.',
  blocksNoteUnpublished: 'Pega aquí código de terceros (analítica, píxel de remarketing, chat o un estilo CSS puntual). Se añade tal cual a tu sitio público cuando lo publiques, nunca al panel. Tú eres responsable del código que pegues.',
  name: 'Nombre',
  namePh: 'Ej.: Google Analytics',
  type: 'Tipo',
  placement: 'Ubicación',
  code: 'Código',
  codePh: '<script>…</script> o el código tal como te lo dio el proveedor',
  codeHint: 'Si no incluyes etiquetas, lo envolvemos según el tipo (<script> o <style>).',
  activeCheck: 'Activo (se inyecta en el sitio)',
  save: 'Guardar',
  addShort: 'Añadir',
  cancel: 'Cancelar',
  blocksLoadError: 'No se pudieron cargar:',
  noBlocks: 'Sin bloques de código',
  noBlocksText: 'Añade analítica, un píxel o un chat para tu sitio público.',
  header: 'Encabezado',
  pageEnd: 'Fin de página',
  active: 'Activo',
  inactive: 'Inactivo',
  deactivate: 'Desactivar',
  activate: 'Activar',
  edit: 'Editar',
  delete: 'Eliminar',
  discard: 'Descartar cambios',
  discardConfirm: '¿Descartar los cambios sin guardar? Volverá a la última versión guardada.',
  previewUpdating: 'Actualizando vista previa…',
  moveUp: 'Subir',
  moveDown: 'Bajar',
  saveShortcutHint: 'Ctrl/⌘ + S para guardar el borrador',
});
i18n.addResourceBundle('en', NS, {
  kind_javascript: 'JavaScript',
  kind_css: 'CSS (styles)',
  placement_head: 'In the header (<head>)',
  placement_body_end: 'At the end of the page (before </body>)',
  title: 'My site',
  sub: 'Pick a design, write your texts and publish. Plans and prices come from your catalog.',
  onlineSales: 'Online sales',
  colors: 'Colors',
  pickerTitle: 'Choose how your page will look',
  loadError: 'Could not load:',
  retry: 'Retry',
  designChosen: 'Design selected',
  designChosenKeep: 'Your texts are kept. Review and publish whenever you like.',
  designChosenNew: 'Now fill in the texts for “{{name}}”.',
  designChangeFailed: 'Could not change the design',
  close: 'Close',
  noDesigns: 'No designs yet',
  noDesignsText: 'Contact support to have them enabled on your account.',
  inUse: 'In use',
  applying: 'Applying…',
  useDesign: 'Use this design',
  pageHome: 'Home',
  pagePlans: 'Plans',
  pageDomains: 'Domains',
  pageAbout: 'About us',
  pageContact: 'Contact',
  saveFailed: 'Could not save',
  published: 'Page published',
  publishedText: 'Your visitors can now see the changes.',
  publishFailed: 'Could not publish',
  templateUpdated: 'Template updated',
  templateUpdatedText: 'Review it and publish whenever you like.',
  updateFailed: 'Could not update',
  stateUnpublished: 'Not published',
  statePending: 'Unpublished changes',
  statePublished: 'Published',
  yourBrand: 'Your brand',
  template: 'Template',
  lastPublished: 'Last published: {{date}}',
  viewPage: 'View page',
  changeDesign: 'Change design',
  draftSaved: 'Draft saved',
  draftSavedText: 'Only you can see it until you publish.',
  saveDraft: 'Save draft',
  wait: 'One moment…',
  publish: 'Publish',
  upgradeNote: 'There is a new version of your template, with several pages and online purchase. Your texts are kept.',
  useNewVersion: 'Use the new version',
  plansNote: 'Plans and prices are edited in the <a>Product catalog</a>. Those with “Online sale” are shown.',
  preview: 'Preview',
  pageLabel: 'Page',
  viewDesktop: 'View on desktop',
  viewPhone: 'View on phone',
  openFull: 'Open full size',
  fullscreen: 'Fullscreen',
  exitFullscreen: 'Exit',
  sectionsNav: 'Sections',
  previewTitle: 'Preview of your page',
  saveToPreview: 'Save the draft to see your latest changes here.',
  imageUploaded: 'Image uploaded',
  imageUploadedText: 'Save the draft to see it on the page.',
  uploadFailed: 'Could not upload',
  currentImage: 'Current image',
  uploading: 'Uploading…',
  changeImage: 'Change image',
  uploadImage: 'Upload image',
  remove: 'Remove',
  imageFormats: 'JPG, PNG or WebP.',
  dropHere: 'Drag an image or click to upload',
  dropActive: 'Drop the image to upload it',
  pairTitleAria: '{{label}}: title {{n}}',
  pairTextAria: '{{label}}: text {{n}}',
  pairTitle: 'Title',
  pairText: 'Text',
  removeItem: 'Remove “{{name}}”',
  add: 'Add',
  onePerLine: 'One per line',
  onePerLineHint: 'One item per line.',
  missingData: 'Missing information',
  missingDataText: 'Enter a name and the code.',
  blockSaved: 'Block saved',
  republish: 'Publish your site again so the change shows online.',
  confirmDelete: 'Delete the block “{{name}}”?',
  blockDeleted: 'Block deleted',
  deleteFailed: 'Could not delete',
  codeBlocks: 'Code blocks',
  addBlock: 'Add block',
  blocksNote: 'Paste third-party code here (analytics, remarketing pixel, chat or a one-off CSS style). It is added as is to your public site, never to the panel. You are responsible for the code you paste.',
  blocksNoteUnpublished: 'Paste third-party code here (analytics, remarketing pixel, chat or a one-off CSS style). It is added as is to your public site when you publish it, never to the panel. You are responsible for the code you paste.',
  name: 'Name',
  namePh: 'E.g.: Google Analytics',
  type: 'Type',
  placement: 'Placement',
  code: 'Code',
  codePh: '<script>…</script> or the code exactly as your provider gave it to you',
  codeHint: 'If you do not include tags, we wrap it according to the type (<script> or <style>).',
  activeCheck: 'Active (injected into the site)',
  save: 'Save',
  addShort: 'Add',
  cancel: 'Cancel',
  blocksLoadError: 'Could not load them:',
  noBlocks: 'No code blocks',
  noBlocksText: 'Add analytics, a pixel or a chat to your public site.',
  header: 'Header',
  pageEnd: 'End of page',
  active: 'Active',
  inactive: 'Inactive',
  deactivate: 'Deactivate',
  activate: 'Activate',
  edit: 'Edit',
  delete: 'Delete',
  discard: 'Discard changes',
  discardConfirm: 'Discard your unsaved changes? You will return to the last saved version.',
  previewUpdating: 'Updating preview…',
  moveUp: 'Move up',
  moveDown: 'Move down',
  saveShortcutHint: 'Ctrl/⌘ + S to save the draft',
});

const KINDS: SiteCodeBlockKind[] = ['javascript', 'css'];
const PLACEMENTS: SiteCodeBlockPlacement[] = ['head', 'body_end'];

const mySite = hub.webConnector.mySite;

export default function MiSitioView(_props: ViewProps) {
  const { t: tr } = useTranslation(NS);
  const res = useLoad(() => mySite.get(), []);
  const noSite = !!res.error && (res.error as { status?: number }).status === 404;

  return (
    <>
      <PageHead
        title={tr('title')}
        sub={tr('sub')}
        actions={<><a className="btn sm" href="#ventas-en-linea">{tr('onlineSales')}</a><a className="btn sm" href="#apariencia">{tr('colors')}</a></>}
      />
      {res.error
        ? noSite
          ? <TemplatePicker title={tr('pickerTitle')} onChosen={res.reload} />
          : <div className="card"><div className="card-b"><Note kind="warn">{tr('loadError')} {errorText(res.error)} <button className="btn sm" onClick={res.reload}>{tr('retry')}</button></Note></div></div>
        : res.loading || !res.data
          ? <div className="card"><div className="card-b"><Skeleton rows={6} /></div></div>
          : <Editor key={res.data.template_version_id} initial={res.data} onTemplate={res.reload} />}
    </>
  );
}

/** Construye el borrador editable combinando el contenido guardado con los valores por defecto del esquema. */
function initDraft(site: MySite): MySiteContent {
  const d: MySiteContent = {};
  for (const sec of site.schema) {
    d[sec.key] = {};
    for (const f of sec.campos) {
      const saved = site.content?.[sec.key]?.[f.key];
      d[sec.key][f.key] = saved !== undefined ? saved : f.default;
    }
  }
  return d;
}

/** Miniatura del diseño: dibuja su estilo y su portada, sin imágenes. */
function Mini({ design }: { design: MySiteTemplate['design'] }) {
  const dark = design.estilo === 'oscuro';
  const [bg, ink, soft, main] = dark ? ['#0f172a', '#e6ebf5', '#22304d', '#4c7dff'] : ['#ffffff', '#1c2536', '#e5ebf5', '#1d4fd7'];
  const r = { claro: 4, oscuro: 6, suave: 11, editorial: 0 }[design.estilo ?? 'claro'] ?? 4;
  const band = design.portada === 'franja';
  const mid = design.portada === 'centrada';
  const x = (w: number) => (mid ? 120 - w / 2 : 18);
  return (
    <svg viewBox="0 0 240 150" aria-hidden="true" style={{ width: '100%', display: 'block', background: bg }}>
      <rect x="18" y="10" width="44" height="7" rx="2" fill={ink} /><rect x="184" y="8" width="38" height="11" rx={r} fill={main} />
      <rect x={band ? 0 : mid ? 0 : 0} y="26" width="240" height="62" rx={design.estilo === 'suave' ? 14 : 0} fill={band ? main : design.estilo === 'suave' ? soft : 'transparent'} />
      <rect x={x(110)} y="38" width="110" height="9" rx="2" fill={band ? '#fff' : ink} /><rect x={x(80)} y="52" width="80" height="6" rx="2" fill={band ? '#fff' : ink} opacity=".45" />
      <rect x={x(42)} y="66" width="42" height="13" rx={r} fill={band ? '#f0a32c' : main} />
      {design.portada === 'dividida' ? [36, 53, 70].map((y) => <rect key={y} x="160" y={y} width="62" height="13" rx={r} fill={soft} />) : null}
      {[18, 89, 160].map((px, i) => <g key={px}><rect x={px} y="98" width="62" height="42" rx={r} fill={dark ? soft : bg} stroke={i === 1 ? main : soft} strokeWidth={i === 1 ? 2 : 1.5} /><rect x={px + 8} y="106" width="28" height="5" rx="2" fill={ink} /><rect x={px + 8} y="126" width="46" height="8" rx={r / 2} fill={i === 1 ? main : soft} /></g>)}
    </svg>
  );
}

function TemplatePicker({ title, site, onChosen, onClose }: { title: string; site?: MySite; onChosen: () => void; onClose?: () => void }) {
  const { t: tr } = useTranslation(NS);
  const { toast } = useApp();
  const can = useCan();
  const res = useLoad(() => mySite.templates(), []);
  const [busy, setBusy] = useState('');
  const choose = async (t: MySiteTemplate) => {
    setBusy(t.version_id);
    try {
      await mySite.chooseTemplate(t.version_id, site?.version);
      toast(tr('designChosen'), site ? tr('designChosenKeep') : tr('designChosenNew', { name: t.name }));
      onChosen();
    } catch (e) { toast(tr('designChangeFailed'), errorText(e), 'err'); setBusy(''); }
  };
  return (
    <section className="card" style={{ marginTop: 12 }}>
      <div className="card-h"><h2 className="sec">{title}</h2>{onClose ? <button className="btn sm" onClick={onClose}>{tr('close')}</button> : null}</div>
      <div className="card-b">
        {res.error ? <Note kind="warn">{errorText(res.error)} <button className="btn sm" onClick={res.reload}>{tr('retry')}</button></Note>
          : !res.data ? <Skeleton rows={4} />
          : res.data.length === 0 ? <EmptyState title={tr('noDesigns')} text={tr('noDesignsText')} icon="globe" />
          : <div style={{ display: 'grid', gridTemplateColumns: 'repeat(auto-fill, minmax(230px, 1fr))', gap: 16 }}>{res.data.map((t) => {
            const current = site?.template_version_id === t.version_id;
            return (
              <article key={t.version_id} style={{ border: `${current ? 2 : 1}px solid ${current ? 'var(--brand)' : 'var(--border)'}`, borderRadius: 12, overflow: 'hidden', display: 'flex', flexDirection: 'column' }}>
                <Mini design={t.design} />
                <div style={{ padding: 14, display: 'grid', gap: 8, flex: 1, borderTop: '1px solid var(--border)' }}>
                  <strong>{t.name}</strong><small className="sub">{t.description}</small>
                  {can('web_connector.my_site.update') ? <button className="btn primary sm" style={{ marginTop: 'auto', justifySelf: 'start' }} disabled={busy !== '' || current} onClick={() => void choose(t)}>{current ? tr('inUse') : busy === t.version_id ? tr('applying') : tr('useDesign')}</button> : null}
                </div>
              </article>
            );
          })}</div>}
      </div>
    </section>
  );
}

const PAGES: [string, string][] = [['', 'pageHome'], ['planes', 'pagePlans'], ['dominios', 'pageDomains'], ['nosotros', 'pageAbout'], ['contacto', 'pageContact']];

function Editor({ initial, onTemplate }: { initial: MySite; onTemplate: () => void }) {
  const { t: tr } = useTranslation(NS);
  const { toast } = useApp();
  const can = useCan();
  const editable = can('web_connector.my_site.update');
  const [site, setSite] = useState<MySite>(initial);
  const [draft, setDraft] = useState<MySiteContent>(() => initDraft(initial));
  const [dirty, setDirty] = useState(false);
  const [busy, setBusy] = useState(false);
  const [previewKey, setPreviewKey] = useState(0);
  const [page, setPage] = useState('');
  const [phone, setPhone] = useState(false);
  const [picking, setPicking] = useState(false);
  const [previewLoading, setPreviewLoading] = useState(false);
  const [full, setFull] = useState(false);
  const [openSecs, setOpenSecs] = useState<Set<string>>(() => new Set(initial.schema.slice(0, 2).map((s) => s.key)));
  const multi = Object.keys(site.design ?? {}).length > 0;

  const setField = (sec: string, field: string, value: MySiteValue) => {
    setDirty(true);
    setDraft((d) => ({ ...d, [sec]: { ...d[sec], [field]: value } }));
  };

  const save = async (): Promise<MySite | null> => {
    setBusy(true);
    try {
      const updated = await mySite.saveContent(site.version, draft);
      setSite(updated);
      setDraft(initDraft(updated));
      setDirty(false);
      setPreviewLoading(true);
      setPreviewKey((k) => k + 1); // recarga la vista previa para que refleje lo guardado
      return updated;
    } catch (e) {
      toast(tr('saveFailed'), errorText(e), 'err');
      return null;
    } finally { setBusy(false); }
  };

  const publish = async () => {
    const latest = dirty || !site.content_published_at ? await save() : site;
    if (!latest) return;
    setBusy(true);
    try {
      setSite(await mySite.publish(latest.version));
      toast(tr('published'), tr('publishedText'));
    } catch (e) {
      toast(tr('publishFailed'), errorText(e), 'err');
    } finally { setBusy(false); }
  };

  const upgrade = async () => {
    if (!site.upgrade_version_id) return;
    setBusy(true);
    try { await mySite.chooseTemplate(site.upgrade_version_id, site.version); toast(tr('templateUpdated'), tr('templateUpdatedText')); onTemplate(); }
    catch (e) { toast(tr('updateFailed'), errorText(e), 'err'); setBusy(false); }
  };

  const discard = () => {
    if (!dirty || !window.confirm(tr('discardConfirm'))) return;
    setDraft(initDraft(site));
    setDirty(false);
  };

  // Atajo Ctrl/⌘+S: guarda el borrador sin abrir el diálogo del navegador. Un ref
  // mantiene la acción al día sin volver a enlazar el listener en cada tecla.
  const saveDraftRef = useRef<() => void>(() => {});
  saveDraftRef.current = () => {
    if (!editable || !dirty || busy) return;
    void save().then((s) => { if (s) toast(tr('draftSaved'), tr('draftSavedText')); });
  };
  useEffect(() => {
    const onKey = (e: KeyboardEvent) => {
      if ((e.metaKey || e.ctrlKey) && (e.key === 's' || e.key === 'S')) {
        e.preventDefault();
        saveDraftRef.current();
      }
    };
    window.addEventListener('keydown', onKey);
    return () => window.removeEventListener('keydown', onKey);
  }, []);

  // Aviso del navegador al cerrar/recargar con cambios sin guardar.
  useEffect(() => {
    if (!dirty || !editable) return;
    const onLeave = (e: BeforeUnloadEvent) => { e.preventDefault(); e.returnValue = ''; };
    window.addEventListener('beforeunload', onLeave);
    return () => window.removeEventListener('beforeunload', onLeave);
  }, [dirty, editable]);

  // Salir de la vista a pantalla completa con Escape.
  useEffect(() => {
    if (!full) return;
    const onEsc = (e: KeyboardEvent) => { if (e.key === 'Escape') setFull(false); };
    window.addEventListener('keydown', onEsc);
    return () => window.removeEventListener('keydown', onEsc);
  }, [full]);

  const state = !site.is_published ? <Chip kind="info">{tr('stateUnpublished')}</Chip> : dirty || site.has_unpublished_changes ? <Chip kind="warn">{tr('statePending')}</Chip> : <Chip kind="ok">{tr('statePublished')}</Chip>;
  const previewHost = (() => { try { return new URL(site.render_public_url || site.render_preview_url).host; } catch { return site.brand?.name ?? tr('yourBrand'); } })();

  const deviceFrame = (height: number | string, maxW: number | string) => (
    <div style={{ width: phone ? 408 : '100%', maxWidth: maxW, border: '1px solid var(--border)', borderRadius: phone ? 24 : 12, overflow: 'hidden', background: '#fff', boxShadow: '0 8px 28px rgba(16,24,40,.10)', transition: 'width .18s ease', margin: '0 auto' }}>
      <div style={{ display: 'flex', alignItems: 'center', gap: 10, padding: '8px 12px', background: 'var(--surface-2)', borderBottom: '1px solid var(--border)' }}>
        <span style={{ display: 'inline-flex', gap: 5 }} aria-hidden="true">{['#f87171', '#fbbf24', '#34d399'].map((c) => <span key={c} style={{ width: 10, height: 10, borderRadius: '50%', background: c, opacity: .85 }} />)}</span>
        <div style={{ flex: 1, minWidth: 0, display: 'flex', alignItems: 'center', gap: 6, padding: '4px 10px', background: '#fff', border: '1px solid var(--border)', borderRadius: 999 }}>
          <Icon name="lock" size="sm" />
          <small className="sub" style={{ overflow: 'hidden', textOverflow: 'ellipsis', whiteSpace: 'nowrap' }}>{previewHost}</small>
        </div>
      </div>
      <div style={{ position: 'relative' }}>
        {previewLoading ? <div style={{ position: 'absolute', inset: 0, display: 'flex', alignItems: 'center', justifyContent: 'center', gap: 8, background: 'color-mix(in srgb, #fff 72%, transparent)', zIndex: 2 }}><span className="spinner spinner--sm" /><small className="sub">{tr('previewUpdating')}</small></div> : null}
        <iframe key={`${previewKey}-${page}-${full ? 'f' : 'n'}`} title={tr('previewTitle')} src={site.render_preview_url + (page ? `&p=${page}` : '')} onLoad={() => setPreviewLoading(false)} style={{ width: '100%', height, border: 0, display: 'block', background: '#fff' }} />
      </div>
    </div>
  );

  const previewControls = (inFull: boolean) => (
    <div style={{ display: 'flex', gap: 8, alignItems: 'center', flexWrap: 'wrap' }}>
      {multi ? <select className="select" aria-label={tr('pageLabel')} value={page} onChange={(e) => { setPreviewLoading(true); setPage(e.target.value); }}>{PAGES.map(([k, l]) => <option key={k} value={k}>{tr(l)}</option>)}</select> : null}
      <div role="group" aria-label={tr('preview')} style={{ display: 'inline-flex', border: '1px solid var(--border)', borderRadius: 8, overflow: 'hidden' }}>
        <button type="button" className="btn sm" aria-pressed={!phone} title={tr('viewDesktop')} aria-label={tr('viewDesktop')} onClick={() => setPhone(false)} style={{ border: 0, borderRadius: 0, background: !phone ? 'var(--brand)' : 'transparent', color: !phone ? '#fff' : 'inherit' }}><Icon name="browser" size="sm" /></button>
        <button type="button" className="btn sm" aria-pressed={phone} title={tr('viewPhone')} aria-label={tr('viewPhone')} onClick={() => setPhone(true)} style={{ border: 0, borderRadius: 0, background: phone ? 'var(--brand)' : 'transparent', color: phone ? '#fff' : 'inherit' }}><Icon name="phone" size="sm" /></button>
      </div>
      <a className="btn sm" href={site.render_preview_url + (page ? `&p=${page}` : '')} target="_blank" rel="noopener noreferrer" title={tr('openFull')} aria-label={tr('openFull')}><Icon name="external" size="sm" /></a>
      <button type="button" className="btn sm" onClick={() => { setPreviewLoading(true); setFull(!inFull); }} title={inFull ? tr('exitFullscreen') : tr('fullscreen')}>{inFull ? <><Icon name="x" size="sm" /> {tr('exitFullscreen')}</> : <><Icon name="cols" size="sm" /> {tr('fullscreen')}</>}</button>
    </div>
  );

  return (
    <>
      <div className="card" style={{ marginTop: 12, position: 'sticky', top: 0, zIndex: 5 }}><div className="card-b" style={{ display: 'flex', alignItems: 'center', gap: '10px 14px', flexWrap: 'wrap' }}>
        <div style={{ marginRight: 'auto' }}><strong>{site.brand?.name ?? tr('yourBrand')}</strong> <span className="sub">· {site.template_name ?? tr('template')}</span><div style={{ marginTop: 4 }}>{state}{site.content_published_at ? <small className="sub"> {tr('lastPublished', { date: fDate(site.content_published_at) })}</small> : null}</div></div>
        {site.is_published ? <a className="btn" href={site.render_public_url} target="_blank" rel="noopener noreferrer">{tr('viewPage')}</a> : null}
        {editable ? <><button className="btn" onClick={() => setPicking((v) => !v)} disabled={busy}>{tr('changeDesign')}</button>
          {dirty ? <button className="btn" onClick={discard} disabled={busy}>{tr('discard')}</button> : null}
          <button className="btn" title={tr('saveShortcutHint')} onClick={() => void save().then((s) => { if (s) toast(tr('draftSaved'), tr('draftSavedText')); })} disabled={busy || !dirty}>{tr('saveDraft')}</button>
          <button className="btn primary" onClick={() => void publish()} disabled={busy}>{busy ? tr('wait') : tr('publish')}</button></> : null}
      </div></div>

      {picking ? <TemplatePicker title={tr('changeDesign')} site={site} onChosen={onTemplate} onClose={() => setPicking(false)} /> : null}
      {site.upgrade_version_id ? <Note style={{ marginTop: 12 }}>{tr('upgradeNote')} {editable ? <button className="btn sm" onClick={() => void upgrade()} disabled={busy}>{tr('useNewVersion')}</button> : null}</Note> : null}

      <div style={{ display: 'grid', gridTemplateColumns: 'repeat(auto-fit, minmax(min(100%, 420px), 1fr))', gap: 16, marginTop: 12, alignItems: 'start' }}>
        <div style={{ display: 'grid', gap: 10 }}>
          {site.schema.length > 1 ? (
            <nav aria-label={tr('sectionsNav')} style={{ display: 'flex', flexWrap: 'wrap', gap: 6, position: 'sticky', top: 92, zIndex: 4, padding: 8, background: 'var(--surface-2)', border: '1px solid var(--border)', borderRadius: 10 }}>
              {site.schema.map((sec) => (
                <button key={sec.key} type="button" className="btn sm" onClick={() => { setOpenSecs((p) => new Set(p).add(sec.key)); const el = document.getElementById(`sec-${sec.key}`); if (el) requestAnimationFrame(() => el.scrollIntoView({ behavior: 'smooth', block: 'start' })); }}>{sec.titulo}</button>
              ))}
            </nav>
          ) : null}
          {site.schema.map((sec) => (
            <details className="card" id={`sec-${sec.key}`} key={sec.key} open={openSecs.has(sec.key)} onToggle={(e) => { const isOpen = e.currentTarget.open; setOpenSecs((p) => { if (p.has(sec.key) === isOpen) return p; const n = new Set(p); if (isOpen) n.add(sec.key); else n.delete(sec.key); return n; }); }}>
              <summary style={{ cursor: 'pointer', fontWeight: 700, padding: '14px 16px' }}>{sec.titulo}</summary>
              <div className="card-b" style={{ display: 'grid', gap: 14 }}>
                {sec.key === 'planes' ? <Note><Trans t={tr} i18nKey="plansNote" components={{ a: <a href="#catalogo" /> }} /></Note> : null}
                {sec.campos.map((f) => <FieldEditor key={f.key} field={f} imageBase={site.image_base_url} value={draft[sec.key]?.[f.key]} disabled={!editable} onChange={(v) => setField(sec.key, f.key, v)} />)}
              </div>
            </details>
          ))}
          <CodeBlocksCard isPublished={site.is_published} />
        </div>

        <div className="card" style={{ position: 'sticky', top: 92 }}>
          <div className="card-h" style={{ flexWrap: 'wrap', gap: 8 }}>
            <h2 className="sec">{tr('preview')}</h2>
            {previewControls(false)}
          </div>
          <div className="card-b" style={{ padding: 16, background: 'var(--surface-2)', display: 'flex', justifyContent: 'center' }}>
            {full ? <small className="sub">{tr('fullscreen')}…</small> : deviceFrame(phone ? 700 : 620, '100%')}
          </div>
          {dirty ? <div className="card-b" style={{ paddingTop: 0 }}><small className="sub">{tr('saveToPreview')}</small></div> : null}
        </div>
      </div>

      {full ? (
        <div role="dialog" aria-modal="true" aria-label={tr('preview')} style={{ position: 'fixed', inset: 0, zIndex: 50, background: 'var(--surface-2)', display: 'flex', flexDirection: 'column' }}>
          <div className="card-h" style={{ flexWrap: 'wrap', gap: 8, background: 'var(--surface)', borderBottom: '1px solid var(--border)' }}>
            <h2 className="sec" style={{ marginRight: 'auto' }}>{tr('preview')}</h2>
            {previewControls(true)}
          </div>
          <div style={{ flex: 1, overflow: 'auto', padding: 16, display: 'flex', justifyContent: 'center', alignItems: 'flex-start' }}>
            {deviceFrame('calc(100vh - 150px)', phone ? 408 : 1200)}
          </div>
        </div>
      ) : null}
    </>
  );
}

function ImageField({ label, logo, value, base, disabled, onChange }: { label: string; logo: boolean; value: string; base: string; disabled?: boolean; onChange: (v: string) => void }) {
  const { t: tr } = useTranslation(NS);
  const { toast } = useApp();
  const [busy, setBusy] = useState(false);
  const [over, setOver] = useState(false);
  const inputRef = useRef<HTMLInputElement>(null);
  const pick = async (file: File | undefined) => {
    if (!file || !file.type.startsWith('image/')) return;
    setBusy(true);
    try { onChange((await mySite.uploadImage(file, logo ? 'logo' : 'photo')).id); toast(tr('imageUploaded'), tr('imageUploadedText')); }
    catch (e) { toast(tr('uploadFailed'), errorText(e), 'err'); }
    finally { setBusy(false); }
  };
  const open = () => { if (!disabled && !busy) inputRef.current?.click(); };
  const onOver = (e: { preventDefault: () => void }) => { if (disabled || busy) return; e.preventDefault(); setOver(true); };
  const onDrop = (e: { preventDefault: () => void; dataTransfer: DataTransfer }) => { e.preventDefault(); setOver(false); if (!disabled && !busy) void pick(e.dataTransfer.files?.[0]); };
  const brandSoft = 'color-mix(in srgb, var(--brand) 8%, var(--surface-2))';

  return (
    <div className="field full">
      <strong>{label}</strong>
      <input ref={inputRef} type="file" className="sr-only" accept="image/jpeg,image/png,image/webp" disabled={busy} onChange={(e) => { void pick(e.target.files?.[0]); e.target.value = ''; }} />
      {value ? (
        <figure style={{ margin: 0, position: 'relative', border: `1px solid ${over ? 'var(--brand)' : 'var(--border)'}`, borderRadius: 12, overflow: 'hidden', background: 'var(--surface-2)' }}
          onDragOver={onOver} onDragLeave={() => setOver(false)} onDrop={onDrop}>
          <img src={base + value} alt={tr('currentImage')} style={{ display: 'block', width: '100%', maxHeight: logo ? 130 : 260, objectFit: 'contain', objectPosition: 'center', padding: logo ? 14 : 0 }} />
          {busy ? <div style={{ position: 'absolute', inset: 0, display: 'flex', alignItems: 'center', justifyContent: 'center', background: 'color-mix(in srgb, #fff 55%, transparent)' }}><span className="spinner" /></div> : null}
          {disabled ? null : (
            <figcaption style={{ position: 'absolute', top: 8, right: 8, display: 'flex', gap: 6 }}>
              <button type="button" className="btn sm" onClick={open} disabled={busy}><Icon name="upload" size="sm" /> {tr('changeImage')}</button>
              <button type="button" className="btn sm" onClick={() => onChange('')} disabled={busy}><Icon name="trash" size="sm" /> {tr('remove')}</button>
            </figcaption>
          )}
        </figure>
      ) : disabled ? (
        <small className="sub">—</small>
      ) : (
        <button type="button" onClick={open} disabled={busy} aria-label={tr('uploadImage')}
          onDragOver={onOver} onDragLeave={() => setOver(false)} onDrop={onDrop}
          style={{ display: 'flex', flexDirection: 'column', alignItems: 'center', justifyContent: 'center', gap: 8, width: '100%', minHeight: logo ? 120 : 160, padding: 20, border: `2px dashed ${over ? 'var(--brand)' : 'var(--border)'}`, borderRadius: 12, background: over ? brandSoft : 'var(--surface-2)', color: 'var(--text)', cursor: busy ? 'default' : 'pointer', textAlign: 'center', transition: 'border-color .15s, background .15s' }}>
          {busy ? <span className="spinner" /> : <Icon name="upload" size="lg" />}
          <span style={{ fontWeight: 600 }}>{busy ? tr('uploading') : over ? tr('dropActive') : tr('dropHere')}</span>
          <span className="muted sm">{tr('imageFormats')}</span>
        </button>
      )}
    </div>
  );
}

function FieldEditor({ field, value, disabled, imageBase, onChange }: { field: MySiteField; imageBase: string; value: MySiteValue | undefined; disabled?: boolean; onChange: (v: MySiteValue) => void }) {
  const { t: tr } = useTranslation(NS);
  if (field.type === 'si_no') return <div className="field full">{field.label}<Switch checked={value === true} label={field.label} disabled={disabled} onChange={onChange} /></div>;
  if (field.type === 'imagen') return <ImageField label={field.label} logo={field.key === 'logo'} value={typeof value === 'string' ? value : ''} base={imageBase} disabled={disabled} onChange={onChange} />;
  if (field.type === 'pares') {
    const rows = (Array.isArray(value) ? value : []) as MySitePair[];
    const set = (i: number, patch: Partial<MySitePair>) => onChange(rows.map((r, k) => (k === i ? { ...r, ...patch } : r)));
    const move = (i: number, dir: -1 | 1) => {
      const j = i + dir;
      if (j < 0 || j >= rows.length) return;
      const next = rows.slice();
      [next[i], next[j]] = [next[j], next[i]];
      onChange(next);
    };
    return (
      <fieldset style={{ border: 0, padding: 0, margin: 0, display: 'grid', gap: 10 }}>
        <legend style={{ fontWeight: 600, marginBottom: 6 }}>{field.label}</legend>
        {rows.map((r, i) => (
          <div key={i} style={{ display: 'grid', gap: 6, border: '1px solid var(--border)', borderRadius: 10, padding: 10 }}>
            <div style={{ display: 'flex', gap: 8 }}><input className="input" style={{ flex: 1 }} aria-label={tr('pairTitleAria', { label: field.label, n: i + 1 })} placeholder={tr('pairTitle')} maxLength={200} value={r.titulo} disabled={disabled} onChange={(e) => set(i, { titulo: e.target.value })} />
              {disabled ? null : <>
                {rows.length > 1 ? <>
                  <button type="button" className="btn sm" aria-label={tr('moveUp')} title={tr('moveUp')} disabled={i === 0} onClick={() => move(i, -1)}><Icon name="cu" size="sm" /></button>
                  <button type="button" className="btn sm" aria-label={tr('moveDown')} title={tr('moveDown')} disabled={i === rows.length - 1} onClick={() => move(i, 1)}><Icon name="cd" size="sm" /></button>
                </> : null}
                <button type="button" className="btn sm" aria-label={tr('removeItem', { name: r.titulo || i + 1 })} onClick={() => onChange(rows.filter((_, k) => k !== i))}><Icon name="trash" size="sm" /></button>
              </>}</div>
            <textarea className="input" rows={2} aria-label={tr('pairTextAria', { label: field.label, n: i + 1 })} placeholder={tr('pairText')} maxLength={2000} value={r.texto} disabled={disabled} onChange={(e) => set(i, { texto: e.target.value })} />
          </div>
        ))}
        {disabled || rows.length >= 20 ? null : <button type="button" className="btn sm" style={{ justifySelf: 'start' }} onClick={() => onChange([...rows, { titulo: '', texto: '' }])}><Icon name="plus" size="sm" /> {tr('add')}</button>}
      </fieldset>
    );
  }
  if (field.type === 'lista') {
    const arr = (Array.isArray(value) ? value : []) as string[];
    return (
      <label className="field full">
        {field.label}
        <textarea className="input" rows={4} value={arr.join('\n')} placeholder={tr('onePerLine')} disabled={disabled} onChange={(e) => onChange(e.target.value.split('\n'))} />
        <span className="muted sm">{tr('onePerLineHint')}</span>
      </label>
    );
  }
  const str = typeof value === 'string' ? value : '';
  if (field.type === 'textarea') return <label className="field full">{field.label}<textarea className="input" rows={3} maxLength={2000} value={str} disabled={disabled} onChange={(e) => onChange(e.target.value)} /></label>;
  return <label className="field full">{field.label}<input className="input" maxLength={200} value={str} disabled={disabled} onChange={(e) => onChange(e.target.value)} /></label>;
}

const EMPTY_BLOCK: SiteCodeBlockInput = { name: '', kind: 'javascript', placement: 'head', code: '', is_active: true };

/**
 * Bloques de código de terceros (analítica, píxel de remarketing, chat, verificación de
 * dominio o un CSS puntual). Se pegan tal cual y se inyectan SOLO en el sitio público
 * publicado del inquilino; nunca en el panel. Gestión propia (lista + alta/edición/baja),
 * independiente del contenido del sitio.
 */
function CodeBlocksCard({ isPublished }: { isPublished: boolean }) {
  const { t: tr } = useTranslation(NS);
  const blocksApi = mySite.codeBlocks;
  const { toast } = useApp();
  const res = useLoad(() => blocksApi.list(), []);
  const [editing, setEditing] = useState<SiteCodeBlock | null | undefined>(undefined); // undefined=cerrado, null=nuevo
  const [form, setForm] = useState<SiteCodeBlockInput>(EMPTY_BLOCK);
  const [busy, setBusy] = useState(false);

  const openNew = () => { setForm(EMPTY_BLOCK); setEditing(null); };
  const openEdit = (b: SiteCodeBlock) => {
    setForm({ name: b.name, kind: b.kind, placement: b.placement, position: b.position, code: b.code, is_active: b.is_active });
    setEditing(b);
  };
  const close = () => setEditing(undefined);

  const submit = async () => {
    if (!form.name.trim() || !form.code.trim()) { toast(tr('missingData'), tr('missingDataText'), 'err'); return; }
    setBusy(true);
    try {
      if (editing) await blocksApi.update(editing.id, editing.version, form);
      else await blocksApi.create(form);
      toast(tr('blockSaved'), tr('republish'));
      close();
      res.reload();
    } catch (e) {
      toast(tr('saveFailed'), errorText(e), 'err');
    } finally { setBusy(false); }
  };

  const toggleActive = async (b: SiteCodeBlock) => {
    setBusy(true);
    try {
      await blocksApi.update(b.id, b.version, { name: b.name, kind: b.kind, placement: b.placement, position: b.position, code: b.code, is_active: !b.is_active });
      res.reload();
    } catch (e) {
      toast(tr('updateFailed'), errorText(e), 'err');
    } finally { setBusy(false); }
  };

  const remove = async (b: SiteCodeBlock) => {
    if (!window.confirm(tr('confirmDelete', { name: b.name }))) return;
    setBusy(true);
    try {
      await blocksApi.remove(b.id, b.version);
      toast(tr('blockDeleted'), tr('republish'));
      res.reload();
    } catch (e) {
      toast(tr('deleteFailed'), errorText(e), 'err');
    } finally { setBusy(false); }
  };

  return (
    <div className="card">
      <div className="card-h" style={{ display: 'flex', alignItems: 'center', justifyContent: 'space-between', gap: 8 }}>
        <span>{tr('codeBlocks')}</span>
        {editing === undefined ? <button className="btn sm" onClick={openNew}>{tr('addBlock')}</button> : null}
      </div>
      <div className="card-b" style={{ display: 'grid', gap: 12 }}>
        <Note>{isPublished ? tr('blocksNote') : tr('blocksNoteUnpublished')}</Note>

        {editing !== undefined ? (
          <div style={{ display: 'grid', gap: 10, border: '1px solid var(--line, #e5e7eb)', borderRadius: 10, padding: 12 }}>
            <label className="field full">{tr('name')}
              <input className="input" value={form.name} placeholder={tr('namePh')} onChange={(e) => setForm({ ...form, name: e.target.value })} />
            </label>
            <div style={{ display: 'grid', gridTemplateColumns: '1fr 1fr', gap: 10 }}>
              <label className="field">{tr('type')}
                <select className="input" value={form.kind} onChange={(e) => setForm({ ...form, kind: e.target.value as SiteCodeBlockKind })}>
                  {KINDS.map((k) => <option key={k} value={k}>{tr(`kind_${k}`)}</option>)}
                </select>
              </label>
              <label className="field">{tr('placement')}
                <select className="input" value={form.placement} onChange={(e) => setForm({ ...form, placement: e.target.value as SiteCodeBlockPlacement })}>
                  {PLACEMENTS.map((p) => <option key={p} value={p}>{tr(`placement_${p}`)}</option>)}
                </select>
              </label>
            </div>
            <label className="field full">{tr('code')}
              <textarea className="input" rows={6} style={{ fontFamily: 'monospace' }} value={form.code} placeholder={tr('codePh')} onChange={(e) => setForm({ ...form, code: e.target.value })} />
              <span className="muted sm">{tr('codeHint')}</span>
            </label>
            <label style={{ display: 'flex', alignItems: 'center', gap: 8 }}>
              <input type="checkbox" checked={form.is_active ?? true} onChange={(e) => setForm({ ...form, is_active: e.target.checked })} />
              {tr('activeCheck')}
            </label>
            <div style={{ display: 'flex', gap: 8 }}>
              <button className="btn primary sm" onClick={submit} disabled={busy}>{editing ? tr('save') : tr('addShort')}</button>
              <button className="btn sm" onClick={close} disabled={busy}>{tr('cancel')}</button>
            </div>
          </div>
        ) : null}

        {res.loading ? <Skeleton rows={3} />
          : res.error ? <Note kind="warn">{tr('blocksLoadError')} {errorText(res.error)} <button className="btn sm" onClick={res.reload}>{tr('retry')}</button></Note>
          : (res.data?.length ?? 0) === 0
            ? (editing === undefined ? <EmptyState title={tr('noBlocks')} text={tr('noBlocksText')} icon="code" /> : null)
            : (
              <div style={{ display: 'grid', gap: 8 }}>
                {res.data!.map((b) => (
                  <div key={b.id} style={{ display: 'flex', alignItems: 'center', justifyContent: 'space-between', gap: 8, border: '1px solid var(--line, #e5e7eb)', borderRadius: 8, padding: '8px 10px' }}>
                    <div style={{ minWidth: 0 }}>
                      <div style={{ fontWeight: 600, overflow: 'hidden', textOverflow: 'ellipsis', whiteSpace: 'nowrap' }}>{b.name}</div>
                      <div className="muted sm">{tr(`kind_${b.kind}`)} · {b.placement === 'head' ? tr('header') : tr('pageEnd')}</div>
                    </div>
                    <div style={{ display: 'flex', alignItems: 'center', gap: 6, flexShrink: 0 }}>
                      {b.is_active ? <Chip kind="ok">{tr('active')}</Chip> : <Chip kind="neutral">{tr('inactive')}</Chip>}
                      <button className="btn sm" onClick={() => toggleActive(b)} disabled={busy}>{b.is_active ? tr('deactivate') : tr('activate')}</button>
                      <button className="btn sm" onClick={() => openEdit(b)} disabled={busy}>{tr('edit')}</button>
                      <button className="btn sm danger" onClick={() => remove(b)} disabled={busy}>{tr('delete')}</button>
                    </div>
                  </div>
                ))}
              </div>
            )}
      </div>
    </div>
  );
}
