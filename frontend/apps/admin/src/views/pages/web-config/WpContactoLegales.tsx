/**
 * WordPress › Contacto por marca y Documentos legales (prototipo vWp,
 * pestañas «contacto» y «legales»; handlers ctF, ctSave, lgEdit, lgPub;
 * l.2487-2490 y l.2513-2518).
 */
import { useEffect, useState, type FormEvent } from 'react';
import { useTranslation } from 'react-i18next';
import i18n from '../../../i18n';
import { type BrandContactKind, type BrandContactPoint, type BrandContactPointInput, type LegalDocument, type LegalKind, type LegalVersion } from '@hub/api';
import { useApp } from '../../../app/context';
import { Icon } from '../../../components/Icon';
import { Modal, Sheet } from '../../../components/Modal';
import { Chip, Note } from '../../../components/ui';
import { ScBox, copyText } from './shared';
import { errorText, useCan, useLoad, useLookups } from '../clientes/shared';
import { hub } from '../../../auth/client';

const NS = 'wp-contacto-legales';
i18n.addResourceBundle('es', NS, {
  kind_phone: 'Teléfono',
  kind_email: 'Correo',
  kind_whatsapp: 'WhatsApp',
  kind_address: 'Dirección',
  kind_hours: 'Horario',
  ph_email: 'ventas@marca.pe',
  ph_address: 'Av. Ejemplo 123, Lima',
  ph_hours: 'Lun–Vie 9:00–18:00',
  contactRemoved: 'Contacto eliminado',
  failed: 'No se pudo',
  brand: 'Marca',
  newContact: 'Nuevo contacto',
  loadError: 'No se pudo cargar:',
  retry: 'Reintentar',
  loading: 'Cargando…',
  noContacts: 'Sin puntos de contacto para esta marca. Agrega el primero.',
  primary: 'Principal',
  hiddenOnWeb: 'Oculto en la web',
  edit: 'Editar',
  remove: 'Quitar',
  shortcode: 'Shortcode',
  primaryNoteStart: 'El contacto marcado como',
  primaryNoteMid: 'es el que muestra',
  primaryNoteEnd: 'sin etiqueta. Solo uno por tipo.',
  contactUpdated: 'Contacto actualizado',
  contactCreated: 'Contacto creado',
  reflected: 'Se refleja en las webs de la marca.',
  saveFailed: 'No se pudo guardar',
  editContact: 'Editar contacto',
  typeReq: 'Tipo*',
  tag: 'Etiqueta',
  tagPh: 'Ventas, Soporte…',
  valueReq: 'Valor*',
  primaryOfType: 'Principal (de su tipo)',
  visibleOnWeb: 'Visible en la web',
  cancel: 'Cancelar',
  save: 'Guardar',
  legal_terms: 'Términos y condiciones',
  legal_privacy: 'Política de privacidad',
  legal_refunds: 'Reembolsos y cancelaciones',
  legal_sla: 'Acuerdo de nivel de servicio (SLA)',
  legal_acceptable_use: 'Uso aceptable',
  legal_legal_notice: 'Aviso legal',
  vs_draft: 'Borrador',
  vs_published: 'Vigente',
  vs_superseded: 'Reemplazada',
  confirmDeleteDoc: '¿Eliminar «{{title}}» y todas sus versiones? Esta acción no se puede deshacer.',
  docDeleted: 'Documento eliminado',
  newDoc: 'Nuevo documento',
  noDocs: 'Esta marca aún no tiene documentos legales. Crea el primero con «Nuevo documento» o parte de una plantilla.',
  fromTemplate: 'Crear desde plantilla',
  tplCreated: 'Borrador creado desde plantilla',
  tplExists: 'Esa marca ya tenía ese documento',
  tplHint: '¿No tienes tus textos? Parte de una plantilla editable (términos, privacidad o reembolsos). Quedará como borrador; un abogado debe revisarla antes de publicarla.',
  colDocument: 'Documento',
  colType: 'Tipo',
  colCurrentVersion: 'Versión vigente',
  colEffective: 'Vigente desde',
  colWebCode: 'Código para la web',
  colActions: 'Acciones',
  unpublishedDraft: 'Borrador sin publicar',
  noCurrentVersion: 'Sin versión vigente',
  copyCode: 'Copiar código',
  manage: 'Gestionar',
  view: 'Ver',
  invalidSlug: 'Identificador inválido',
  invalidSlugHint: 'Usa minúsculas, números y guiones (ej. terminos-y-condiciones).',
  docCreated: 'Documento creado',
  docCreatedHint: 'Se creó con un primer borrador. Edítalo y publícalo cuando esté listo.',
  createFailed: 'No se pudo crear',
  newLegalDoc: 'Nuevo documento legal',
  titleReq: 'Título*',
  titlePh: 'Términos y condiciones',
  slugReq: 'Identificador para el sitio web*',
  slugPh: 'terminos-y-condiciones',
  firstLabelReq: 'Etiqueta de la primera versión*',
  draftContent: 'Contenido (borrador)',
  htmlPh: 'HTML sencillo: <p>…</p>, <ul>, <strong>…',
  draftNote: 'Se guarda como borrador. Publícalo desde «Gestionar» para que entre en vigencia; publicar exige la revisión legal y la fecha de vigencia.',
  createDoc: 'Crear documento',
  confirmDeleteDraft: '¿Eliminar el borrador «{{label}}»?',
  draftDeleted: 'Borrador eliminado',
  legalDocument: 'Documento legal',
  versions: 'Versiones',
  newVersion: 'Nueva versión',
  effectiveSince: 'Vigente desde {{date}}',
  supersededOn: 'Reemplazada {{date}}',
  notPublished: 'Sin publicar',
  reviewedBy: 'Revisó: {{name}}',
  publish: 'Publicar',
  noApprove: 'No tienes permiso para publicar (requiere aprobación legal). Puedes dejar el borrador listo para quien apruebe.',
  missingLabel: 'Falta la etiqueta',
  missingLabelHint: 'Dale una etiqueta a la versión (ej. 2026-06).',
  versionSaved: 'Versión guardada',
  draftCreated: 'Borrador creado',
  viewVersion: 'Ver versión',
  editVersion: 'Editar versión',
  close: 'Cerrar',
  saveDraft: 'Guardar borrador',
  versionLabel: 'Etiqueta de la versión',
  changeSummary: 'Resumen de cambios',
  changeSummaryPh: 'Qué cambió respecto a la versión anterior',
  reviewer: 'Revisado por (asesoría legal)',
  reviewerReq: 'Revisado por (asesoría legal)*',
  reviewerPh: 'Estudio jurídico / abogado',
  content: 'Contenido',
  sanitizeNote: 'El contenido se sanea al guardar: solo se conservan etiquetas de texto seguras (sin scripts ni estilos).',
  missingReview: 'Falta la revisión legal',
  missingReviewHint: 'Indica quién validó el texto.',
  versionPublished: 'Versión publicada',
  versionPublishedHint: '{{label}} entra en vigencia el {{date}}. Reemplaza a la anterior.',
  publishFailed: 'No se pudo publicar',
  publishVersion: 'Publicar versión',
  publishIntroStart: 'Vas a publicar',
  publishIntroEnd: '. Pasará a ser la versión vigente y la anterior quedará como reemplazada.',
  effectiveReq: 'Vigente desde*',
  publishNote: 'Una versión publicada ya no se puede editar. El carrito registra qué versión aceptó cada cliente, por eso cada cambio es una versión nueva.',
});
i18n.addResourceBundle('en', NS, {
  kind_phone: 'Phone',
  kind_email: 'Email',
  kind_whatsapp: 'WhatsApp',
  kind_address: 'Address',
  kind_hours: 'Opening hours',
  ph_email: 'sales@brand.pe',
  ph_address: '123 Example Ave, Lima',
  ph_hours: 'Mon–Fri 9:00–18:00',
  contactRemoved: 'Contact removed',
  failed: 'Something went wrong',
  brand: 'Brand',
  newContact: 'New contact',
  loadError: 'Could not load:',
  retry: 'Retry',
  loading: 'Loading…',
  noContacts: 'This brand has no contact points. Add the first one.',
  primary: 'Primary',
  hiddenOnWeb: 'Hidden on website',
  edit: 'Edit',
  remove: 'Remove',
  shortcode: 'Shortcode',
  primaryNoteStart: 'The contact marked as',
  primaryNoteMid: 'is the one shown by',
  primaryNoteEnd: 'without a label. Only one per type.',
  contactUpdated: 'Contact updated',
  contactCreated: 'Contact created',
  reflected: 'It shows on the brand\'s websites.',
  saveFailed: 'Could not save',
  editContact: 'Edit contact',
  typeReq: 'Type*',
  tag: 'Label',
  tagPh: 'Sales, Support…',
  valueReq: 'Value*',
  primaryOfType: 'Primary (of its type)',
  visibleOnWeb: 'Visible on website',
  cancel: 'Cancel',
  save: 'Save',
  legal_terms: 'Terms and conditions',
  legal_privacy: 'Privacy policy',
  legal_refunds: 'Refunds and cancellations',
  legal_sla: 'Service level agreement (SLA)',
  legal_acceptable_use: 'Acceptable use',
  legal_legal_notice: 'Legal notice',
  vs_draft: 'Draft',
  vs_published: 'In force',
  vs_superseded: 'Superseded',
  confirmDeleteDoc: 'Delete “{{title}}” and all its versions? This cannot be undone.',
  docDeleted: 'Document deleted',
  newDoc: 'New document',
  noDocs: 'This brand has no legal documents yet. Create the first one with “New document” or start from a template.',
  fromTemplate: 'Create from template',
  tplCreated: 'Draft created from template',
  tplExists: 'That brand already had that document',
  tplHint: 'No texts yet? Start from an editable template (terms, privacy or refunds). It stays as a draft; a lawyer must review it before publishing.',
  colDocument: 'Document',
  colType: 'Type',
  colCurrentVersion: 'Current version',
  colEffective: 'Effective from',
  colWebCode: 'Website code',
  colActions: 'Actions',
  unpublishedDraft: 'Unpublished draft',
  noCurrentVersion: 'No version in force',
  copyCode: 'Copy code',
  manage: 'Manage',
  view: 'View',
  invalidSlug: 'Invalid identifier',
  invalidSlugHint: 'Use lowercase letters, numbers and hyphens (e.g. terms-and-conditions).',
  docCreated: 'Document created',
  docCreatedHint: 'It was created with a first draft. Edit it and publish it when ready.',
  createFailed: 'Could not create',
  newLegalDoc: 'New legal document',
  titleReq: 'Title*',
  titlePh: 'Terms and conditions',
  slugReq: 'Website identifier*',
  slugPh: 'terms-and-conditions',
  firstLabelReq: 'First version label*',
  draftContent: 'Content (draft)',
  htmlPh: 'Simple HTML: <p>…</p>, <ul>, <strong>…',
  draftNote: 'It is saved as a draft. Publish it from “Manage” to make it take effect; publishing requires the legal review and the effective date.',
  createDoc: 'Create document',
  confirmDeleteDraft: 'Delete the draft “{{label}}”?',
  draftDeleted: 'Draft deleted',
  legalDocument: 'Legal document',
  versions: 'Versions',
  newVersion: 'New version',
  effectiveSince: 'Effective from {{date}}',
  supersededOn: 'Superseded {{date}}',
  notPublished: 'Not published',
  reviewedBy: 'Reviewed by: {{name}}',
  publish: 'Publish',
  noApprove: 'You do not have permission to publish (legal approval is required). You can leave the draft ready for the approver.',
  missingLabel: 'Label missing',
  missingLabelHint: 'Give the version a label (e.g. 2026-06).',
  versionSaved: 'Version saved',
  draftCreated: 'Draft created',
  viewVersion: 'View version',
  editVersion: 'Edit version',
  close: 'Close',
  saveDraft: 'Save draft',
  versionLabel: 'Version label',
  changeSummary: 'Summary of changes',
  changeSummaryPh: 'What changed from the previous version',
  reviewer: 'Reviewed by (legal counsel)',
  reviewerReq: 'Reviewed by (legal counsel)*',
  reviewerPh: 'Law firm / lawyer',
  content: 'Content',
  sanitizeNote: 'Content is sanitized on save: only safe text tags are kept (no scripts or styles).',
  missingReview: 'Legal review missing',
  missingReviewHint: 'State who validated the text.',
  versionPublished: 'Version published',
  versionPublishedHint: '{{label}} takes effect on {{date}}. It replaces the previous one.',
  publishFailed: 'Could not publish',
  publishVersion: 'Publish version',
  publishIntroStart: 'You are about to publish',
  publishIntroEnd: '. It will become the version in force and the previous one will be marked as superseded.',
  effectiveReq: 'Effective from*',
  publishNote: 'A published version can no longer be edited. The cart records which version each customer accepted, so every change is a new version.',
});

const KINDS: BrandContactKind[] = ['phone', 'email', 'whatsapp', 'address', 'hours'];
const kindPlaceholder = (k: BrandContactKind): string =>
  k === 'phone' ? '+5115551234' : k === 'whatsapp' ? '+519XXXXXXXX' : i18n.t(`${NS}:ph_${k}`);

export function WpContacto() {
  const { t } = useTranslation(NS);
  const { toast } = useApp();
  const can = useCan();
  const { brands } = useLookups();
  const [brandId, setBrandId] = useState('');
  useEffect(() => {
    if (!brandId && brands[0]) setBrandId(brands[0].id);
  }, [brands, brandId]);
  const res = useLoad(() => (brandId ? hub.brands.contactPoints.list(brandId).then((r) => r.data) : Promise.resolve([] as BrandContactPoint[])), [brandId]);
  const points = res.data ?? [];
  const canEdit = can('brands.brand.update');
  const brand = brands.find((b) => b.id === brandId);
  const [form, setForm] = useState<BrandContactPoint | 'new' | null>(null);

  const remove = async (p: BrandContactPoint) => {
    try {
      await hub.brands.contactPoints.remove(p.id);
      toast(t('contactRemoved'));
      res.reload();
    } catch (e) {
      toast(t('failed'), errorText(e), 'err');
    }
  };

  return (
    <div className="card-b" style={{ paddingTop: 16 }}>
      <div className="grid g-2">
        <div className="stack">
          <div style={{ display: 'flex', gap: 10, alignItems: 'flex-end', flexWrap: 'wrap' }}>
            <label className="field" htmlFor="ctB" style={{ flex: 1, minWidth: 180 }}>
              {t('brand')}
              <select id="ctB" className="select" value={brandId} onChange={(e) => setBrandId(e.target.value)}>
                {brands.map((b) => (
                  <option key={b.id} value={b.id}>{b.name}</option>
                ))}
              </select>
            </label>
            {canEdit ? (
              <button type="button" className="btn primary" disabled={!brandId} onClick={() => setForm('new')}>
                <Icon name="plus" size="sm" /> {t('newContact')}
              </button>
            ) : null}
          </div>
          {res.error ? (
            <Note kind="warn">{t('loadError')} {errorText(res.error)} <button type="button" className="btn sm" onClick={res.reload}>{t('retry')}</button></Note>
          ) : res.loading ? (
            <p className="sub">{t('loading')}</p>
          ) : points.length === 0 ? (
            <p className="sub">{t('noContacts')}</p>
          ) : (
            <ul className="rows" style={{ marginTop: 8 }}>
              {points.map((p) => (
                <li key={p.id} style={{ display: 'flex', alignItems: 'center', gap: 8 }}>
                  <div className="grow">
                    <b>{t(`kind_${p.kind}`)}</b>
                    {p.label?.es ? <span className="sub"> · {p.label.es}</span> : null}{' '}
                    {p.is_primary ? <Chip kind="ok">{t('primary')}</Chip> : null}
                    {!p.is_public ? <Chip kind="">{t('hiddenOnWeb')}</Chip> : null}
                    <div className="mono">{p.value}</div>
                  </div>
                  {canEdit ? (
                    <>
                      <button type="button" className="btn sm" onClick={() => setForm(p)}>{t('edit')}</button>
                      <button type="button" className="btn sm danger" onClick={() => void remove(p)}>{t('remove')}</button>
                    </>
                  ) : null}
                </li>
              ))}
            </ul>
          )}
        </div>
        <div className="stack">
          <div className="field">
            {t('shortcode')}
            <ScBox code={`[hub_contacto marca="${brand?.code ?? ''}"]`} id="scCt" />
          </div>
          <Note kind="warn" icon="info">{t('primaryNoteStart')} <b>{t('primary')}</b> {t('primaryNoteMid')} <code>[hub_contacto campo="…"]</code> {t('primaryNoteEnd')}</Note>
        </div>
      </div>
      {form && brandId ? <ContactForm brandId={brandId} point={form === 'new' ? null : form} onClose={() => setForm(null)} onSaved={() => { setForm(null); res.reload(); }} /> : null}
    </div>
  );
}

function ContactForm({ brandId, point, onClose, onSaved }: { brandId: string; point: BrandContactPoint | null; onClose: () => void; onSaved: () => void }) {
  const { t } = useTranslation(NS);
  const { toast } = useApp();
  const [kind, setKind] = useState<BrandContactKind>(point?.kind ?? 'phone');
  const [value, setValue] = useState(point?.value ?? '');
  const [label, setLabel] = useState(point?.label?.es ?? '');
  const [primary, setPrimary] = useState(point?.is_primary ?? false);
  const [pub, setPub] = useState(point?.is_public ?? true);
  const [busy, setBusy] = useState(false);

  async function submit(e: FormEvent) {
    e.preventDefault();
    setBusy(true);
    const v = kind === 'phone' || kind === 'whatsapp' ? value.replace(/\s/g, '') : value.trim();
    const lbl: Record<string, string> = label.trim() ? { es: label.trim() } : {};
    const input: BrandContactPointInput = { brand_id: brandId, kind, value: v, label: lbl, is_primary: primary, is_public: pub };
    try {
      if (point) await hub.brands.contactPoints.update(point.id, point.version, input);
      else await hub.brands.contactPoints.create(input);
      toast(point ? t('contactUpdated') : t('contactCreated'), t('reflected'));
      onSaved();
    } catch (err) {
      toast(t('saveFailed'), errorText(err), 'err');
    } finally {
      setBusy(false);
    }
  }

  return (
    <Modal open bare onClose={onClose} title={point ? t('editContact') : t('newContact')}>
      <form className="modal-b" onSubmit={(e) => void submit(e)}>
        <label className="field">{t('typeReq')}<select className="input" value={kind} onChange={(e) => setKind(e.target.value as BrandContactKind)}>{KINDS.map((k) => <option key={k} value={k}>{t(`kind_${k}`)}</option>)}</select></label>
        <label className="field">{t('tag')}<input className="input" value={label} placeholder={t('tagPh')} onChange={(e) => setLabel(e.target.value)} /></label>
        <label className="field full">{t('valueReq')}<input required className="input" value={value} placeholder={kindPlaceholder(kind)} onChange={(e) => setValue(e.target.value)} /></label>
        <label className="field" style={{ flexDirection: 'row', alignItems: 'center', gap: 8 }}><input type="checkbox" checked={primary} onChange={(e) => setPrimary(e.target.checked)} /> {t('primaryOfType')}</label>
        <label className="field" style={{ flexDirection: 'row', alignItems: 'center', gap: 8 }}><input type="checkbox" checked={pub} onChange={(e) => setPub(e.target.checked)} /> {t('visibleOnWeb')}</label>
        <div className="modal-f"><button type="button" className="btn" onClick={onClose}>{t('cancel')}</button><button className="btn primary" disabled={busy}>{t('save')}</button></div>
      </form>
    </Modal>
  );
}

const LEGAL_KINDS: LegalKind[] = ['terms', 'privacy', 'refunds', 'sla', 'acceptable_use', 'legal_notice'];
const VSTATUS_KIND: Record<LegalVersion['status'], '' | 'ok' | 'warn'> = { draft: 'warn', published: 'ok', superseded: '' };
const fDate = (iso: string | null | undefined) => (iso ? new Date(iso).toLocaleDateString(i18n.language.startsWith('en') ? 'en-US' : 'es-PE', { day: '2-digit', month: 'short', year: 'numeric' }) : '—');
const slugify = (s: string) => s.toLowerCase().normalize('NFD').replace(/[̀-ͯ]/g, '').replace(/[^a-z0-9]+/g, '-').replace(/^-+|-+$/g, '');

export function WpLegales() {
  const { t } = useTranslation(NS);
  const { toast } = useApp();
  const can = useCan();
  const canEdit = can('web_connector.legal_document.create') || can('web_connector.legal_document.update');
  const { brands } = useLookups();
  const [brandId, setBrandId] = useState('');
  useEffect(() => {
    if (!brandId && brands[0]) setBrandId(brands[0].id);
  }, [brands, brandId]);
  const res = useLoad(() => (brandId ? hub.webConnector.legalDocuments.list(brandId).then((r) => r.data) : Promise.resolve([] as LegalDocument[])), [brandId]);
  const docs = res.data ?? [];
  const brand = brands.find((b) => b.id === brandId);
  const [newDoc, setNewDoc] = useState(false);
  const [openId, setOpenId] = useState<string | null>(null);
  const [tplKind, setTplKind] = useState<'terms' | 'privacy' | 'refunds'>('terms');
  const [tplBusy, setTplBusy] = useState(false);

  const fromTemplate = async () => {
    if (!brandId) return;
    setTplBusy(true);
    try {
      const r = await hub.webConnector.legalDocuments.fromTemplate(brandId, tplKind);
      toast(r.meta.already_exists ? t('tplExists') : t('tplCreated'), r.data.title);
      res.reload();
      setOpenId(r.data.id);
    } catch (e) { toast(t('createFailed'), errorText(e), 'err'); }
    finally { setTplBusy(false); }
  };

  const remove = async (d: LegalDocument) => {
    if (!window.confirm(t('confirmDeleteDoc', { title: d.title }))) return;
    try {
      await hub.webConnector.legalDocuments.remove(d.id);
      toast(t('docDeleted'));
      res.reload();
    } catch (e) {
      toast(t('failed'), errorText(e), 'err');
    }
  };

  return (
    <div className="card-b" style={{ paddingTop: 16 }}>
      <div style={{ display: 'flex', gap: 10, alignItems: 'flex-end', flexWrap: 'wrap', marginBottom: 14 }}>
        <label className="field" htmlFor="lgB" style={{ minWidth: 200 }}>
          {t('brand')}
          <select id="lgB" className="select" value={brandId} onChange={(e) => setBrandId(e.target.value)}>
            {brands.map((b) => (
              <option key={b.id} value={b.id}>{b.name}</option>
            ))}
          </select>
        </label>
        <span style={{ flex: 1 }} />
        {can('web_connector.legal_document.create') ? (
          <div className="acts">
            <select className="select" value={tplKind} onChange={(e) => setTplKind(e.target.value as 'terms' | 'privacy' | 'refunds')} aria-label={t('fromTemplate')} disabled={!brandId}>
              <option value="terms">{t('legal_terms')}</option>
              <option value="privacy">{t('legal_privacy')}</option>
              <option value="refunds">{t('legal_refunds')}</option>
            </select>
            <button type="button" className="btn" disabled={!brandId || tplBusy} onClick={() => void fromTemplate()}>{tplBusy ? t('loading') : t('fromTemplate')}</button>
            <button type="button" className="btn primary" disabled={!brandId} onClick={() => setNewDoc(true)}>
              <Icon name="plus" size="sm" /> {t('newDoc')}
            </button>
          </div>
        ) : null}
      </div>
      {can('web_connector.legal_document.create') && brandId && !res.loading && docs.length === 0 ? <Note>{t('tplHint')}</Note> : null}

      {res.error ? (
        <Note kind="warn">{t('loadError')} {errorText(res.error)} <button type="button" className="btn sm" onClick={res.reload}>{t('retry')}</button></Note>
      ) : res.loading ? (
        <p className="sub">{t('loading')}</p>
      ) : docs.length === 0 ? (
        <p className="sub">{t('noDocs')}</p>
      ) : (
        <div className="tw">
          <table className="t">
            <thead>
              <tr><th>{t('colDocument')}</th><th>{t('colType')}</th><th>{t('colCurrentVersion')}</th><th>{t('colEffective')}</th><th>{t('colWebCode')}</th><th className="r">{t('colActions')}</th></tr>
            </thead>
            <tbody>
              {docs.map((d) => {
                const code = `[hub_documento_legal doc="${d.slug}" marca="${brand?.code ?? ''}"]`;
                const hasDraft = (d.versions ?? []).some((v) => v.status === 'draft');
                return (
                  <tr key={d.id}>
                    <td>
                      <b style={{ display: 'inline-flex', alignItems: 'center', gap: 6 }}><Icon name="contract" size="sm" />{d.title}</b>
                      {hasDraft ? <> <Chip kind="warn">{t('unpublishedDraft')}</Chip></> : null}
                    </td>
                    <td className="sub">{t(`legal_${d.kind}`)}</td>
                    <td>{d.published_label ? <span className="mono">{d.published_label}</span> : <span className="sub">{t('noCurrentVersion')}</span>}</td>
                    <td className="num">{fDate(d.effective_at)}</td>
                    <td>
                      <button type="button" className="btn sm ghost mono" title={t('copyCode')} onClick={() => copyText(code, toast)}>
                        [hub_documento_legal doc="{d.slug}"]
                      </button>
                    </td>
                    <td>
                      <div className="acts">
                        <button type="button" className="btn sm" onClick={() => setOpenId(d.id)}>{canEdit ? <><Icon name="edit" size="sm" /> {t('manage')}</> : t('view')}</button>
                        {can('web_connector.legal_document.delete') ? <button type="button" className="btn sm danger" onClick={() => void remove(d)}>{t('remove')}</button> : null}
                      </div>
                    </td>
                  </tr>
                );
              })}
            </tbody>
          </table>
        </div>
      )}

      {newDoc && brandId ? <NewDocModal brandId={brandId} onClose={() => setNewDoc(false)} onSaved={(id) => { setNewDoc(false); res.reload(); setOpenId(id); }} /> : null}
      {openId ? <DocSheet id={openId} readOnly={!canEdit} onClose={() => setOpenId(null)} onChanged={() => res.reload()} /> : null}
    </div>
  );
}

function NewDocModal({ brandId, onClose, onSaved }: { brandId: string; onClose: () => void; onSaved: (id: string) => void }) {
  const { t } = useTranslation(NS);
  const { toast } = useApp();
  const [kind, setKind] = useState<LegalKind>('terms');
  const [title, setTitle] = useState('');
  const [slug, setSlug] = useState('');
  const [slugTouched, setSlugTouched] = useState(false);
  const [label, setLabel] = useState('2026-01');
  const [body, setBody] = useState('<p></p>');
  const [busy, setBusy] = useState(false);

  async function submit(e: FormEvent) {
    e.preventDefault();
    const s = (slugTouched ? slug : slugify(title)).trim();
    if (!/^[a-z0-9]+(-[a-z0-9]+)*$/.test(s)) {
      toast(t('invalidSlug'), t('invalidSlugHint'), 'err');
      return;
    }
    setBusy(true);
    try {
      const doc = await hub.webConnector.legalDocuments.create({ brand_id: brandId, kind, title: title.trim(), slug: s, version_label: label.trim(), body });
      toast(t('docCreated'), t('docCreatedHint'));
      onSaved(doc.id);
    } catch (err) {
      toast(t('createFailed'), errorText(err), 'err');
    } finally {
      setBusy(false);
    }
  }

  return (
    <Modal open bare onClose={onClose} title={t('newLegalDoc')}>
      <form className="modal-b" onSubmit={(e) => void submit(e)}>
        <label className="field">{t('typeReq')}<select className="input" value={kind} onChange={(e) => setKind(e.target.value as LegalKind)}>{LEGAL_KINDS.map((k) => <option key={k} value={k}>{t(`legal_${k}`)}</option>)}</select></label>
        <label className="field">{t('titleReq')}<input required className="input" value={title} onChange={(e) => { setTitle(e.target.value); if (!slugTouched) setSlug(slugify(e.target.value)); }} placeholder={t('titlePh')} /></label>
        <label className="field">{t('slugReq')}<input required className="input mono" value={slugTouched ? slug : slugify(title)} onChange={(e) => { setSlugTouched(true); setSlug(e.target.value); }} placeholder={t('slugPh')} /></label>
        <label className="field">{t('firstLabelReq')}<input required className="input" value={label} onChange={(e) => setLabel(e.target.value)} placeholder="2026-01" /></label>
        <label className="field full">{t('draftContent')}<textarea className="input" rows={8} value={body} onChange={(e) => setBody(e.target.value)} placeholder={t('htmlPh')} /></label>
        <Note icon="info">{t('draftNote')}</Note>
        <div className="modal-f"><button type="button" className="btn" onClick={onClose}>{t('cancel')}</button><button className="btn primary" disabled={busy}>{t('createDoc')}</button></div>
      </form>
    </Modal>
  );
}

function DocSheet({ id, readOnly, onClose, onChanged }: { id: string; readOnly: boolean; onClose: () => void; onChanged: () => void }) {
  const { t } = useTranslation(NS);
  const { toast } = useApp();
  const can = useCan();
  const canApprove = can('web_connector.legal_document.approve');
  const res = useLoad(() => hub.webConnector.legalDocuments.get(id), [id]);
  const doc = res.data;
  const [verEdit, setVerEdit] = useState<LegalVersion | 'new' | null>(null);
  const [publishVer, setPublishVer] = useState<LegalVersion | null>(null);

  const reload = () => { res.reload(); onChanged(); };

  const removeVersion = async (v: LegalVersion) => {
    if (!window.confirm(t('confirmDeleteDraft', { label: v.version_label }))) return;
    try {
      await hub.webConnector.legalDocuments.removeVersion(id, v.id);
      toast(t('draftDeleted'));
      reload();
    } catch (e) {
      toast(t('failed'), errorText(e), 'err');
    }
  };

  return (
    <>
      <Sheet open onClose={onClose} title={doc ? doc.title : t('legalDocument')} sub={doc ? `${t(`legal_${doc.kind}`)} · [hub_documento_legal doc="${doc.slug}"]` : undefined}>
        {res.error ? (
          <Note kind="warn">{t('loadError')} {errorText(res.error)} <button type="button" className="btn sm" onClick={res.reload}>{t('retry')}</button></Note>
        ) : !doc ? (
          <p className="sub">{t('loading')}</p>
        ) : (
          <>
            <div style={{ display: 'flex', justifyContent: 'space-between', alignItems: 'center', gap: 8, marginBottom: 8 }}>
              <h3 className="fs" style={{ margin: 0 }}>{t('versions')}</h3>
              {!readOnly ? <button type="button" className="btn sm" onClick={() => setVerEdit('new')}><Icon name="plus" size="sm" /> {t('newVersion')}</button> : null}
            </div>
            <ul className="rows">
              {(doc.versions ?? []).map((v) => (
                <li key={v.id} style={{ display: 'flex', alignItems: 'center', gap: 8 }}>
                  <div className="grow">
                    <b className="mono">{v.version_label}</b> <Chip kind={VSTATUS_KIND[v.status]}>{t(`vs_${v.status}`)}</Chip>
                    <div className="sub">
                      {v.status === 'published' ? t('effectiveSince', { date: fDate(v.effective_at) }) : v.status === 'superseded' ? t('supersededOn', { date: fDate(v.superseded_at) }) : t('notPublished')}
                      {v.legal_reviewed_by ? ` · ${t('reviewedBy', { name: v.legal_reviewed_by })}` : ''}
                    </div>
                    {v.change_summary ? <div className="sub">{v.change_summary}</div> : null}
                  </div>
                  {!readOnly && v.status === 'draft' ? (
                    <>
                      <button type="button" className="btn sm" onClick={() => setVerEdit(v)}>{t('edit')}</button>
                      {canApprove ? <button type="button" className="btn sm primary" onClick={() => setPublishVer(v)}><Icon name="upload" size="sm" /> {t('publish')}</button> : null}
                      {can('web_connector.legal_document.delete') ? <button type="button" className="btn sm danger" onClick={() => void removeVersion(v)}>{t('remove')}</button> : null}
                    </>
                  ) : (
                    <button type="button" className="btn sm" onClick={() => setVerEdit(v)}>{t('view')}</button>
                  )}
                </li>
              ))}
            </ul>
            {!canApprove ? <Note kind="warn" icon="info" style={{ marginTop: 10 }}>{t('noApprove')}</Note> : null}
          </>
        )}
      </Sheet>
      {verEdit && doc ? <VersionEditor docId={id} version={verEdit === 'new' ? null : verEdit} readOnly={readOnly || (verEdit !== 'new' && verEdit.status !== 'draft')} onClose={() => setVerEdit(null)} onSaved={() => { setVerEdit(null); reload(); }} /> : null}
      {publishVer ? <PublishModal docId={id} version={publishVer} onClose={() => setPublishVer(null)} onPublished={() => { setPublishVer(null); reload(); }} /> : null}
    </>
  );
}

function VersionEditor({ docId, version, readOnly, onClose, onSaved }: { docId: string; version: LegalVersion | null; readOnly: boolean; onClose: () => void; onSaved: () => void }) {
  const { t } = useTranslation(NS);
  const { toast } = useApp();
  const [label, setLabel] = useState(version?.version_label ?? '');
  const [body, setBody] = useState(version?.body ?? '<p></p>');
  const [summary, setSummary] = useState(version?.change_summary ?? '');
  const [reviewer, setReviewer] = useState(version?.legal_reviewed_by ?? '');
  const [busy, setBusy] = useState(false);

  async function save() {
    if (!label.trim()) { toast(t('missingLabel'), t('missingLabelHint'), 'err'); return; }
    setBusy(true);
    try {
      if (version) {
        await hub.webConnector.legalDocuments.updateVersion(docId, version.id, version.version, { version_label: label.trim(), body, change_summary: summary.trim() || null, legal_reviewed_by: reviewer.trim() || null });
      } else {
        await hub.webConnector.legalDocuments.createVersion(docId, { version_label: label.trim(), body, change_summary: summary.trim() || null });
      }
      toast(version ? t('versionSaved') : t('draftCreated'));
      onSaved();
    } catch (e) {
      toast(t('saveFailed'), errorText(e), 'err');
    } finally {
      setBusy(false);
    }
  }

  return (
    <Sheet
      open
      onClose={onClose}
      title={version ? (readOnly ? t('viewVersion') : t('editVersion')) : t('newVersion')}
      footer={
        <>
          <button type="button" className="btn" onClick={onClose}>{readOnly ? t('close') : t('cancel')}</button>
          {!readOnly ? <button type="button" className="btn primary" disabled={busy} onClick={() => void save()}>{t('saveDraft')}</button> : null}
        </>
      }
    >
      <label className="field">{t('versionLabel')}<input className="input" value={label} disabled={readOnly} onChange={(e) => setLabel(e.target.value)} placeholder="2026-06" /></label>
      <label className="field">{t('changeSummary')}<input className="input" value={summary} disabled={readOnly} onChange={(e) => setSummary(e.target.value)} placeholder={t('changeSummaryPh')} /></label>
      <label className="field">{t('reviewer')}<input className="input" value={reviewer} disabled={readOnly} onChange={(e) => setReviewer(e.target.value)} placeholder={t('reviewerPh')} /></label>
      <label className="field">{t('content')}<textarea className="input" rows={16} value={body} disabled={readOnly} onChange={(e) => setBody(e.target.value)} /></label>
      <Note icon="info">{t('sanitizeNote')}</Note>
    </Sheet>
  );
}

function PublishModal({ docId, version, onClose, onPublished }: { docId: string; version: LegalVersion; onClose: () => void; onPublished: () => void }) {
  const { t } = useTranslation(NS);
  const { toast } = useApp();
  const [reviewer, setReviewer] = useState(version.legal_reviewed_by ?? '');
  const [effective, setEffective] = useState(new Date(Date.now() + 15 * 864e5).toISOString().slice(0, 10));
  const [busy, setBusy] = useState(false);

  async function submit(e: FormEvent) {
    e.preventDefault();
    if (!reviewer.trim()) { toast(t('missingReview'), t('missingReviewHint'), 'err'); return; }
    setBusy(true);
    try {
      await hub.webConnector.legalDocuments.publishVersion(docId, version.id, version.version, { legal_reviewed_by: reviewer.trim(), effective_at: effective });
      toast(t('versionPublished'), t('versionPublishedHint', { label: version.version_label, date: fDate(effective) }));
      onPublished();
    } catch (err) {
      toast(t('publishFailed'), errorText(err), 'err');
    } finally {
      setBusy(false);
    }
  }

  return (
    <Modal open bare onClose={onClose} title={t('publishVersion')} >
      <form className="modal-b" onSubmit={(e) => void submit(e)}>
        <p className="sub">{t('publishIntroStart')} <b className="mono">{version.version_label}</b>{t('publishIntroEnd')}</p>
        <label className="field full">{t('reviewerReq')}<input required className="input" value={reviewer} onChange={(e) => setReviewer(e.target.value)} placeholder={t('reviewerPh')} /></label>
        <label className="field">{t('effectiveReq')}<input required type="date" className="input" value={effective} onChange={(e) => setEffective(e.target.value)} /></label>
        <Note kind="warn" icon="info">{t('publishNote')}</Note>
        <div className="modal-f"><button type="button" className="btn" onClick={onClose}>{t('cancel')}</button><button className="btn primary" disabled={busy}><Icon name="upload" size="sm" /> {t('publish')}</button></div>
      </form>
    </Modal>
  );
}
