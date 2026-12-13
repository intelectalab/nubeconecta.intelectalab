/** Instalación de plantillas de sitio por marca (M-WCN §15). */
import { useState, type FormEvent } from 'react';
import { isProblem, type CursorPage, type SiteTemplate, type SiteTemplateInstall, type SiteTemplateInstallStatus } from '@hub/api';
import { useApp } from '../../../app/context';
import { DataTable, type Column } from '../../../components/DataTable';
import { Icon } from '../../../components/Icon';
import { Modal } from '../../../components/Modal';
import { Chip, EmptyState, Note, Select, Skeleton, Toolbar } from '../../../components/ui';
import { hub } from '../../../auth/client';
import { errorText, useCan, useLoad } from '../clientes/shared';
import { ScBox } from './shared';

const PER = 25;
const api = hub.webConnector.siteTemplateInstalls;
const LABEL: Record<SiteTemplateInstallStatus, string> = { queued: 'En cola', provisioning: 'Preparando', preview_ready: 'Vista previa lista', published: 'Publicado', failed: 'Con error', cancelled: 'Cancelado' };
const CHIP: Record<SiteTemplateInstallStatus, 'info' | 'warn' | 'ok' | 'danger' | 'neutral'> = { queued: 'neutral', provisioning: 'info', preview_ready: 'warn', published: 'ok', failed: 'danger', cancelled: 'neutral' };
type Next = 'provisioning' | 'preview_ready' | 'failed' | 'cancelled';
const NEXT: Partial<Record<SiteTemplateInstallStatus, Next[]>> = { queued: ['provisioning', 'cancelled'], provisioning: ['preview_ready', 'failed', 'cancelled'], preview_ready: ['provisioning', 'cancelled'] };
const NEXT_LABEL: Record<Next, string> = { provisioning: 'Iniciar preparación', preview_ready: 'Marcar vista previa lista', failed: 'Marcar con error', cancelled: 'Cancelar' };

export default function WpInstalaciones() {
  const can = useCan(); const { toast, dialogs, refresh } = useApp();
  const [cursor, setCursor] = useState<string | null>(null);
  const [brandId, setBrandId] = useState(''); const [status, setStatus] = useState('');
  const [reload, setReload] = useState(0); const [creating, setCreating] = useState(false);
  const [publishing, setPublishing] = useState<SiteTemplateInstall | null>(null);
  const allowed = can('web_connector.site_template_install.view');
  const brands = useLoad(() => hub.customers.brands(), []);
  const empty: CursorPage<SiteTemplateInstall> = { data: [], meta: { next_cursor: null, prev_cursor: null, has_more: false, page_size: PER }, links: { next: null, prev: null } };
  const res = useLoad(() => !allowed ? Promise.resolve(empty) : api.list({ filter: { brand_id: brandId || undefined, status: (status || undefined) as SiteTemplateInstallStatus | undefined }, cursor, size: PER, sort: '-created_at' }), [brandId, status, cursor, reload, allowed]); // eslint-disable-line react-hooks/exhaustive-deps
  const rows = res.data?.data ?? [];
  const meta = res.data?.meta;
  const changed = () => { setReload((n) => n + 1); refresh(); };
  const fail = (title: string, e: unknown) => { toast(title, errorText(e), 'err'); if (isProblem(e) && e.code === 'version_conflict') res.reload(); };

  function advance(i: SiteTemplateInstall, to: Next) {
    const run = async (v: Record<string, string> = {}) => {
      try { await api.update(i.id, i.version, { status: to, ...(v.preview_url ? { preview_url: v.preview_url.trim() } : {}), ...(v.error_message ? { error_message: v.error_message.trim() } : {}) }); toast('Instalación actualizada', LABEL[to]); changed(); } catch (e) { fail('No se pudo actualizar', e); }
    };
    if (to === 'preview_ready') dialogs.form({ title: NEXT_LABEL[to], sub: i.template_name ?? undefined, fields: [{ id: 'preview_url', label: 'Dirección de la vista previa', type: 'url', req: true, full: true, ph: 'https://…' }], submit: 'Guardar', onSubmit: (v) => void run(v) });
    else if (to === 'failed') dialogs.form({ title: NEXT_LABEL[to], sub: i.template_name ?? undefined, fields: [{ id: 'error_message', label: 'Qué falló', type: 'textarea', req: true, full: true }], submit: 'Guardar', onSubmit: (v) => void run(v) });
    else dialogs.confirm({ title: NEXT_LABEL[to], body: <p>La instalación de «{i.template_name ?? 'la plantilla'}» para {i.brand_name ?? 'la marca'} pasará a «{LABEL[to]}».</p>, okLabel: 'Confirmar', danger: to === 'cancelled', onOk: () => void run() });
  }

  const columns: Column<SiteTemplateInstall>[] = [
    { key: 'brand', header: 'Marca', className: 'strong', render: (i) => i.brand_name ?? '—' },
    { key: 'tpl', header: 'Plantilla', render: (i) => <>{i.template_name ?? '—'}{i.version_label ? <div className="sub">Versión {i.version_label}</div> : null}</> },
    { key: 'status', header: 'Estado', render: (i) => <><Chip kind={CHIP[i.status]}>{LABEL[i.status]}</Chip>{i.error_message ? <div className="sub">{i.error_message}</div> : null}</> },
    { key: 'attempts', header: 'Intentos', align: 'r', render: (i) => i.attempts },
    { key: 'preview', header: 'Vista previa', render: (i) => i.preview_url ? <a href={i.preview_url} target="_blank" rel="noopener noreferrer">Abrir vista previa</a> : '—' },
    { key: 'actions', header: '', align: 'r', render: (i) => <div style={{ display: 'flex', gap: 5, justifyContent: 'flex-end', flexWrap: 'wrap' }}>
      {can('web_connector.site_template_install.update') ? (NEXT[i.status] ?? []).map((n) => <button key={n} className={`btn sm${n === 'cancelled' ? ' danger' : ''}`} onClick={() => advance(i, n)}>{NEXT_LABEL[n]}</button>) : null}
      {can('web_connector.site_template_install.approve') && i.status === 'preview_ready' ? <button className="btn sm primary" onClick={() => setPublishing(i)}>Publicar sitio</button> : null}
    </div> },
  ];
  return <div className="card-b" style={{ paddingTop: 16, display: 'grid', gap: 16 }}>
    <Note>Instale una plantilla publicada para una marca, revise la vista previa y publique el sitio.</Note>
    {!allowed ? <Note kind="warn">No tiene permiso para consultar las instalaciones.</Note> : null}
    <section className="card">
      <Toolbar count={res.loading ? 'Cargando…' : `${rows.length}${meta?.has_more ? '+' : ''} instalaciones`}>
        <Select label="Marca" value={brandId} onChange={(v) => { setBrandId(v); setCursor(null); }} options={[['', 'Todas las marcas'], ...(brands.data ?? []).map((b) => [b.id, b.name] as [string, string])]} />
        <Select label="Estado" value={status} onChange={(v) => { setStatus(v); setCursor(null); }} options={[['', 'Todos los estados'], ...(Object.entries(LABEL) as [string, string][])]} />
        {can('web_connector.site_template_install.create') ? <button className="btn primary" onClick={() => setCreating(true)}><Icon name="plus" size="sm" /> Instalar plantilla para una marca</button> : null}
      </Toolbar>
      {res.error ? <div className="card-b"><Note kind="warn" icon="tri">No se pudieron cargar las instalaciones: {errorText(res.error)} <button className="btn sm" onClick={res.reload}>Reintentar</button></Note></div>
        : res.loading && !res.data ? <Skeleton variant="table" rows={4} />
          : !rows.length ? <EmptyState title="Sin instalaciones" text="Instale una plantilla publicada para una marca." />
            : <><DataTable columns={columns} rows={rows} rowKey={(i) => i.id} caption="Instalaciones de plantillas" />{meta?.prev_cursor || meta?.next_cursor ? <div className="card-b" style={{ display: 'flex', justifyContent: 'flex-end', gap: 8 }}><button className="btn sm" disabled={res.loading || !meta.prev_cursor} onClick={() => setCursor(meta.prev_cursor ?? null)}>Anterior</button><button className="btn sm" disabled={res.loading || !meta.next_cursor} onClick={() => setCursor(meta.next_cursor ?? null)}>Siguiente</button></div> : null}</>}
    </section>
    {creating ? <InstalarForm onClose={() => setCreating(false)} onSaved={() => { toast('Instalación creada', 'Quedó en cola.'); changed(); }} /> : null}
    {publishing ? <PublicarForm install={publishing} onClose={() => setPublishing(null)} onPublished={(token, url) => {
      changed();
      dialogs.open(<><Note kind="warn" icon="tri">Copie el token ahora. Por seguridad no se volverá a mostrar.</Note><ScBox code={token} label="Token del plugin" /></>, { title: 'Sitio publicado', sub: url, footer: <button className="btn primary" onClick={() => dialogs.close()}>Listo</button> });
    }} /> : null}
  </div>;
}

function InstalarForm({ onClose, onSaved }: { onClose: () => void; onSaved: () => void }) {
  const brands = useLoad(() => hub.customers.brands(), []);
  const templates = useLoad(() => hub.webConnector.siteTemplates.list({ filter: { status: 'published' }, size: 100, sort: 'sort_order' }), []);
  const [brandId, setBrandId] = useState(''); const [tplId, setTplId] = useState(''); const [versionId, setVersionId] = useState('');
  const [tpl, setTpl] = useState<SiteTemplate | null>(null);
  const [message, setMessage] = useState(''); const [busy, setBusy] = useState(false);
  const pick = async (id: string) => {
    setTplId(id); setVersionId(''); setTpl(null); setMessage(''); if (!id) return;
    try { const t = await hub.webConnector.siteTemplates.get(id); setTpl(t); setVersionId(t.versions?.find((v) => v.status === 'published')?.id ?? ''); } catch (e) { setMessage(errorText(e)); }
  };
  const published = tpl?.versions?.find((v) => v.status === 'published');
  const submit = async (e: FormEvent) => {
    e.preventDefault(); setBusy(true); setMessage('');
    try { await api.create({ brand_id: brandId, site_template_version_id: versionId }); onSaved(); onClose(); } catch (err) { setMessage(errorText(err)); } finally { setBusy(false); }
  };
  return <Modal open wide bare onClose={onClose} title="Instalar plantilla para una marca">
    <form className="modal-b" onSubmit={(e) => void submit(e)}><div className="form-grid">
      <label className="field full">Marca*<select required className="select" value={brandId} onChange={(e) => setBrandId(e.target.value)}><option value="">Seleccione…</option>{(brands.data ?? []).map((b) => <option key={b.id} value={b.id}>{b.name}</option>)}</select></label>
      <label className="field full">Plantilla*<select required className="select" value={tplId} onChange={(e) => void pick(e.target.value)}><option value="">Seleccione…</option>{(templates.data?.data ?? []).map((t) => <option key={t.id} value={t.id}>{t.name}</option>)}</select></label>
      {tplId && tpl ? <div className="field full">{published ? <Note icon="info">Se instalará la versión publicada «{published.version_label}».</Note> : <Note kind="warn" icon="tri">Esta plantilla no tiene una versión publicada. Publique una versión primero.</Note>}</div> : null}
    </div><div className="err" role="alert">{message}</div><div className="modal-f"><button type="button" className="btn" onClick={onClose}>Cancelar</button><button className="btn primary" disabled={busy || !brandId || !versionId}>{busy ? 'Creando…' : 'Instalar'}</button></div></form>
  </Modal>;
}

function PublicarForm({ install, onClose, onPublished }: { install: SiteTemplateInstall; onClose: () => void; onPublished: (token: string, url: string) => void }) {
  const [baseUrl, setBaseUrl] = useState('https://'); const [siteName, setSiteName] = useState(install.brand_name ?? '');
  const [message, setMessage] = useState(''); const [busy, setBusy] = useState(false);
  const submit = async (e: FormEvent) => {
    e.preventDefault(); setMessage('');
    if (!baseUrl.trim().startsWith('https://')) { setMessage('La dirección debe empezar con https://'); return; }
    setBusy(true);
    try { const r = await api.publish(install.id, install.version, { base_url: baseUrl.trim(), site_name: siteName.trim() }); onClose(); onPublished(r.token, baseUrl.trim()); }
    catch (err) { setMessage(errorText(err)); } finally { setBusy(false); }
  };
  return <Modal open wide bare onClose={onClose} title="Publicar sitio" sub={`${install.template_name ?? ''} · ${install.brand_name ?? ''}`}>
    <form className="modal-b" onSubmit={(e) => void submit(e)}><div className="form-grid">
      <label className="field full">Nombre del sitio*<input required className="input" maxLength={200} value={siteName} onChange={(e) => setSiteName(e.target.value)} /></label>
      <label className="field full">Dirección del sitio (https)*<input required type="url" className="input" value={baseUrl} onChange={(e) => setBaseUrl(e.target.value)} placeholder="https://www.ejemplo.com" /></label>
    </div><div className="err" role="alert">{message}</div><div className="modal-f"><button type="button" className="btn" onClick={onClose}>Cancelar</button><button className="btn primary" disabled={busy}>{busy ? 'Publicando…' : 'Publicar sitio'}</button></div></form>
  </Modal>;
}
