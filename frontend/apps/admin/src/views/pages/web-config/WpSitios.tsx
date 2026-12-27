/** WordPress: administración de sitios, credenciales de plugin y avisos de caché. */
import { useEffect, useState, type FormEvent } from 'react';
import { isProblem, type CursorPage, type WpCacheInvalidation, type WpSite, type WpSiteInput, type WpSiteKind, type WpSiteToken } from '@hub/api';
import { useApp } from '../../../app/context';
import { DataTable, type Column } from '../../../components/DataTable';
import { Icon } from '../../../components/Icon';
import { Modal } from '../../../components/Modal';
import { Chip, EmptyState, Note, SearchBox, Select, Skeleton, Toolbar } from '../../../components/ui';
import { hub } from '../../../auth/client';
import { SCUSE, WPS } from '../../../data';
import { errorText, fDateTime, LIVE, useCan, useLoad } from '../clientes/shared';
import { ScBox, SoonNote } from './shared';
import { useTranslation } from 'react-i18next';
import i18n from '../../../i18n';

const NS = 'wp-sitios';
i18n.addResourceBundle('es', NS, {
  siteStatus_pending: 'Pendiente',
  siteStatus_active: 'Activo',
  siteStatus_disabled: 'Desactivado',
  inv_pending: 'Pendiente',
  inv_delivered: 'Entregada',
  inv_failed: 'Fallida',
  colSite: 'Sitio',
  colKind: 'Tipo',
  colStatus: 'Estado',
  colSecret: 'Secreto webhook',
  colSeen: 'Última actividad',
  kindEmbed: 'Web a medida',
  notApplicable: 'No aplica',
  configured: 'Configurado',
  pending: 'Pendiente',
  edit: 'Editar',
  testHint: 'Configura la ruta del plugin (Editar) y genera el secreto (Rotar secreto) antes de probar.',
  testWebhook: 'Probar webhook',
  rotateSecret: 'Rotar secreto',
  disable: 'Desactivar',
  activate: 'Activar',
  closeTokens: 'Cerrar tokens',
  tokens: 'Tokens',
  delete: 'Eliminar',
  testTitle: 'Prueba de aviso automático',
  delivered: 'Entregado',
  failed: 'Falló',
  testReal: 'Disponible con la conexión real',
  testError: 'No se pudo probar el aviso automático',
  copySecret: 'Copie el secreto ahora. Por seguridad no se volverá a mostrar.',
  secretLabel: 'Secreto webhook',
  previousSecret: 'El secreto anterior sigue siendo válido hasta {{date}}.',
  secretGenerated: 'Secreto webhook generado',
  done: 'Listo',
  rotateError: 'No se pudo rotar el secreto',
  siteActivated: 'Sitio activado',
  activateError: 'No se pudo activar',
  disableTitle: 'Desactivar sitio',
  reason: 'Motivo',
  siteDisabled: 'Sitio desactivado',
  disableError: 'No se pudo desactivar',
  removeTitle: 'Eliminar sitio',
  removeBody: 'Se dará de baja {{url}} y se revocarán sus tokens.',
  siteRemoved: 'Sitio eliminado',
  removeError: 'No se pudo eliminar',
  intro: 'Administre los sitios conectados, los secretos de firma y los tokens de solo lectura usados por el plugin de WordPress.',
  noViewSites: 'No tiene permiso para consultar sitios conectados.',
  loading: 'Cargando…',
  sitesCount: '{{n}} sitios',
  searchLabel: 'Buscar sitios WordPress',
  searchPlaceholder: 'Buscar nombre o dominio',
  allStatuses: 'Todos los estados',
  newSite: 'Nuevo sitio',
  loadSitesError: 'No se pudieron cargar sitios:',
  retry: 'Reintentar',
  emptyTitle: 'Sin sitios conectados',
  emptyText: 'Registre un sitio para vincular el plugin de WordPress.',
  tableCaption: 'Sitios conectados de WordPress',
  previous: 'Anterior',
  next: 'Siguiente',
  blocksTitle: 'Bloques usados por sitio',
  blocksSub: 'detectados por el plugin',
  sampleData: 'Datos de ejemplo',
  blocksSoon: 'El uso de bloques por sitio se mostrará cuando el plugin lo reporte al sistema.',
  colBlock: 'Bloque',
  colPage: 'Página',
  colLastView: 'Última vista',
  siteUpdated: 'Sitio actualizado',
  siteCreated: 'Sitio creado',
  listReloaded: '{{error}} Se recargó el listado.',
  editSite: 'Editar {{name}}',
  newEmbedSite: 'Nuevo sitio · Web a medida',
  newWpSite: 'Nuevo sitio WordPress',
  siteType: 'Tipo de sitio*',
  optWordpress: 'WordPress (plugin Hub Connector)',
  optEmbed: 'Web a medida (widget hub-embed.js)',
  brandReq: 'Marca*',
  select: 'Seleccione…',
  nameReq: 'Nombre*',
  baseUrlReq: 'URL base HTTPS*',
  baseUrlPlaceholder: 'https://www.ejemplo.com',
  originsReq: 'Orígenes permitidos* (uno por línea · HTTPS, p. ej. https://www.miempresa.pe)',
  networkId: 'ID del sitio en Multisite',
  webhookUrl: 'URL del aviso automático del plugin',
  origins: 'Orígenes permitidos (uno por línea)',
  thankYouUrl: 'URL de agradecimiento',
  embedNoteA: 'Una web a medida no usa aviso automático: se activa al guardar con al menos un origen. Después crea una',
  publishableKeyLower: 'clave publicable',
  embedNoteB: 'en «Tokens» para obtener el fragmento a pegar.',
  cancel: 'Cancelar',
  saving: 'Guardando…',
  save: 'Guardar',
  copyKey: 'Copia la clave ahora. No se volverá a mostrar después de cerrar este cuadro.',
  publishableKey: 'Clave publicable',
  pasteSnippet: 'Pega este fragmento en tu web (cambia el bloque por los que necesites; el generador tiene todos):',
  snippetAria: 'Fragmento para la web',
  copyToken: 'Copie el token ahora. No se volverá a mostrar después de cerrar este cuadro.',
  pluginToken: 'Token del plugin',
  keyCreated: 'Clave publicable creada',
  tokenCreated: 'Token creado',
  keyCreateError: 'No se pudo crear la clave',
  tokenCreateError: 'No se pudo crear el token',
  revokeTitle: 'Revocar token',
  revoke: 'Revocar',
  tokenRevoked: 'Token revocado',
  revokeError: 'No se pudo revocar',
  colName: 'Nombre',
  colScope: 'Alcance',
  colCreated: 'Creado',
  colLastUsed: 'Último uso',
  revoked: 'Revocado',
  publishableKeys: 'Claves publicables',
  keyName: 'Nombre de la clave',
  tokenName: 'Nombre del token',
  createKey: 'Crear clave publicable',
  createToken: 'Crear token',
  loadKeysError: 'No se pudieron cargar las claves:',
  loadTokensError: 'No se pudieron cargar los tokens:',
  noKeys: 'Sin claves publicables',
  noTokens: 'Sin tokens',
  noKeysText: 'Crea una clave publicable para obtener el fragmento del widget.',
  noTokensText: 'Cree un token para autenticar el plugin de este sitio.',
  keysCaption: 'Claves publicables del sitio',
  tokensCaption: 'Tokens del sitio',
  colRequested: 'Solicitada',
  brandOrUnavailable: 'Marca / no disponible',
  colAttempts: 'Intentos',
  colLastError: 'Último error',
  retried: 'Aviso reintentado',
  retryError: 'No se pudo reintentar',
  invalidations: 'Invalidaciones',
  loadInvError: 'No se pudieron cargar invalidaciones:',
  noInv: 'Sin avisos de caché',
  noInvText: 'Los avisos enviados al plugin aparecerán aquí.',
  invCaption: 'Avisos de invalidación de caché',
});
i18n.addResourceBundle('en', NS, {
  siteStatus_pending: 'Pending',
  siteStatus_active: 'Active',
  siteStatus_disabled: 'Disabled',
  inv_pending: 'Pending',
  inv_delivered: 'Delivered',
  inv_failed: 'Failed',
  colSite: 'Site',
  colKind: 'Type',
  colStatus: 'Status',
  colSecret: 'Webhook secret',
  colSeen: 'Last activity',
  kindEmbed: 'Custom website',
  notApplicable: 'Not applicable',
  configured: 'Configured',
  pending: 'Pending',
  edit: 'Edit',
  testHint: 'Set the plugin URL (Edit) and generate the secret (Rotate secret) before testing.',
  testWebhook: 'Test webhook',
  rotateSecret: 'Rotate secret',
  disable: 'Disable',
  activate: 'Activate',
  closeTokens: 'Close tokens',
  tokens: 'Tokens',
  delete: 'Delete',
  testTitle: 'Automatic notification test',
  delivered: 'Delivered',
  failed: 'Failed',
  testReal: 'Available with a live connection',
  testError: 'Could not test the automatic notification',
  copySecret: 'Copy the secret now. For security reasons it will not be shown again.',
  secretLabel: 'Webhook secret',
  previousSecret: 'The previous secret remains valid until {{date}}.',
  secretGenerated: 'Webhook secret generated',
  done: 'Done',
  rotateError: 'Could not rotate the secret',
  siteActivated: 'Site activated',
  activateError: 'Could not activate',
  disableTitle: 'Disable site',
  reason: 'Reason',
  siteDisabled: 'Site disabled',
  disableError: 'Could not disable',
  removeTitle: 'Delete site',
  removeBody: '{{url}} will be removed and its tokens revoked.',
  siteRemoved: 'Site deleted',
  removeError: 'Could not delete',
  intro: 'Manage connected sites, signing secrets and the read-only tokens used by the WordPress plugin.',
  noViewSites: 'You do not have permission to view connected sites.',
  loading: 'Loading…',
  sitesCount: '{{n}} sites',
  searchLabel: 'Search WordPress sites',
  searchPlaceholder: 'Search name or domain',
  allStatuses: 'All statuses',
  newSite: 'New site',
  loadSitesError: 'Could not load sites:',
  retry: 'Retry',
  emptyTitle: 'No connected sites',
  emptyText: 'Register a site to link the WordPress plugin.',
  tableCaption: 'Connected WordPress sites',
  previous: 'Previous',
  next: 'Next',
  blocksTitle: 'Blocks used per site',
  blocksSub: 'detected by the plugin',
  sampleData: 'Sample data',
  blocksSoon: 'Block usage per site will be shown once the plugin reports it to the system.',
  colBlock: 'Block',
  colPage: 'Page',
  colLastView: 'Last view',
  siteUpdated: 'Site updated',
  siteCreated: 'Site created',
  listReloaded: '{{error}} The list was reloaded.',
  editSite: 'Edit {{name}}',
  newEmbedSite: 'New site · Custom website',
  newWpSite: 'New WordPress site',
  siteType: 'Site type*',
  optWordpress: 'WordPress (Hub Connector plugin)',
  optEmbed: 'Custom website (hub-embed.js widget)',
  brandReq: 'Brand*',
  select: 'Select…',
  nameReq: 'Name*',
  baseUrlReq: 'HTTPS base URL*',
  baseUrlPlaceholder: 'https://www.example.com',
  originsReq: 'Allowed origins* (one per line · HTTPS, e.g. https://www.miempresa.pe)',
  networkId: 'Multisite site ID',
  webhookUrl: 'Plugin automatic notification URL',
  origins: 'Allowed origins (one per line)',
  thankYouUrl: 'Thank-you URL',
  embedNoteA: 'A custom website does not use automatic notifications: it is activated on save with at least one origin. Then create a',
  publishableKeyLower: 'publishable key',
  embedNoteB: 'under “Tokens” to get the snippet to paste.',
  cancel: 'Cancel',
  saving: 'Saving…',
  save: 'Save',
  copyKey: 'Copy the key now. It will not be shown again after you close this dialog.',
  publishableKey: 'Publishable key',
  pasteSnippet: 'Paste this snippet into your website (swap the block for the ones you need; the generator has them all):',
  snippetAria: 'Website snippet',
  copyToken: 'Copy the token now. It will not be shown again after you close this dialog.',
  pluginToken: 'Plugin token',
  keyCreated: 'Publishable key created',
  tokenCreated: 'Token created',
  keyCreateError: 'Could not create the key',
  tokenCreateError: 'Could not create the token',
  revokeTitle: 'Revoke token',
  revoke: 'Revoke',
  tokenRevoked: 'Token revoked',
  revokeError: 'Could not revoke',
  colName: 'Name',
  colScope: 'Scope',
  colCreated: 'Created',
  colLastUsed: 'Last used',
  revoked: 'Revoked',
  publishableKeys: 'Publishable keys',
  keyName: 'Key name',
  tokenName: 'Token name',
  createKey: 'Create publishable key',
  createToken: 'Create token',
  loadKeysError: 'Could not load the keys:',
  loadTokensError: 'Could not load the tokens:',
  noKeys: 'No publishable keys',
  noTokens: 'No tokens',
  noKeysText: 'Create a publishable key to get the widget snippet.',
  noTokensText: 'Create a token to authenticate this site\'s plugin.',
  keysCaption: 'Site publishable keys',
  tokensCaption: 'Site tokens',
  colRequested: 'Requested',
  brandOrUnavailable: 'Brand / unavailable',
  colAttempts: 'Attempts',
  colLastError: 'Last error',
  retried: 'Notification retried',
  retryError: 'Could not retry',
  invalidations: 'Invalidations',
  loadInvError: 'Could not load invalidations:',
  noInv: 'No cache notifications',
  noInvText: 'Notifications sent to the plugin will appear here.',
  invCaption: 'Cache invalidation notifications',
});

const PER = 25;
const api = hub.webConnector;
const page = <T,>(rows: T[]): CursorPage<T> => ({ data: rows, meta: { next_cursor: null, prev_cursor: null, has_more: false, page_size: PER }, links: { next: null, prev: null } });
const demoSites: WpSite[] = WPS.map((w, i) => ({ id: w.id, organization_id: '', brand_id: w.brand, name: w.host, base_url: `https://${w.host}`, kind: 'wordpress', network_site_id: null, webhook_url: w.wh || null, allowed_origins: [`https://${w.host}`], thank_you_url: null, status: w.st === 'Conectado' ? 'active' : 'pending', plugin_version: w.plugin || null, wordpress_version: w.wp || null, disabled_reason: null, has_webhook_secret: !!w.wh, last_seen_at: null, last_invalidation_at: w.inv?.toISOString() ?? null, version: 1, created_at: new Date(Date.now() - i * 86400000).toISOString(), updated_at: new Date().toISOString(), created_by: null, updated_by: null }));
const SITE_CHIP = { pending: 'warn', active: 'ok', disabled: 'neutral' } as const;
const INVALIDATION_CHIP: Record<string, 'info' | 'ok' | 'danger' | 'neutral'> = { pending: 'info', delivered: 'ok', failed: 'danger' };
const INVALIDATION_LABEL: Record<string, string> = { pending: 'inv_pending', delivered: 'inv_delivered', failed: 'inv_failed' };

export default function WpSitios({ onCount }: { onCount?: (n: number | null) => void }) {
  const { t } = useTranslation(NS);
  const can = useCan();
  const { brand, toast, dialogs, refresh } = useApp();
  const [query, setQuery] = useState('');
  const [cursor, setCursor] = useState<string | null>(null);
  const [reload, setReload] = useState(0);
  const [editing, setEditing] = useState<WpSite | 'new' | null>(null);
  const [openSite, setOpenSite] = useState<string | null>(null);
  const [filterStatus, setFilterStatus] = useState('');
  const [busyId, setBusyId] = useState<string | null>(null);
  const brands = useLoad(() => hub.customers.brands(), []);
  const brandId = brands.data?.find((b) => b.code === brand)?.id;
  const res = useLoad(() => !can('web_connector.site.view') ? Promise.resolve(page<WpSite>([])) : LIVE
    ? brand !== 'all' && !brandId ? Promise.resolve(page<WpSite>([])) : api.sites.list({ q: query.trim() || undefined, filter: { brand_id: brand === 'all' ? undefined : brandId, status: (filterStatus || undefined) as WpSite['status'] | undefined }, cursor, size: PER, sort: '-created_at' })
    : Promise.resolve(page(demoSites.filter((s) => (brand === 'all' || s.brand_id === brand) && (!filterStatus || s.status === filterStatus) && (!query || `${s.name} ${s.base_url}`.toLowerCase().includes(query.toLowerCase()))))),
  [query, filterStatus, brand, brandId, cursor, reload]);
  const inv = useLoad(() => !can('web_connector.cache_invalidation.view') || !LIVE ? Promise.resolve(page<WpCacheInvalidation>([])) : api.cacheInvalidations.list({ size: PER, sort: '-created_at' }), [reload, can('web_connector.cache_invalidation.view')]);
  const rows = res.data?.data ?? [];
  useEffect(() => { onCount?.(res.data ? res.data.data.length : null); }, [res.data]); // eslint-disable-line react-hooks/exhaustive-deps
  const meta = res.data?.meta;
  const changed = () => { setReload((n) => n + 1); refresh(); };

  const columns: Column<WpSite>[] = [
    { key: 'site', header: t('colSite'), className: 'strong', render: (s) => <><span>{s.name}</span><div className="sub">{s.base_url}</div></> },
    { key: 'kind', header: t('colKind'), render: (s) => s.kind === 'embed' ? <Chip kind="info">{t('kindEmbed')}</Chip> : <Chip kind="neutral">WordPress</Chip> },
    { key: 'status', header: t('colStatus'), render: (s) => <Chip kind={SITE_CHIP[s.status]}>{t(`siteStatus_${s.status}`)}</Chip> },
    { key: 'secret', header: t('colSecret'), render: (s) => s.kind === 'embed' ? <span className="sub">{t('notApplicable')}</span> : s.has_webhook_secret ? <Chip kind="ok">{t('configured')}</Chip> : <Chip kind="warn">{t('pending')}</Chip> },
    { key: 'seen', header: t('colSeen'), className: 'nw', render: (s) => fDateTime(s.last_seen_at) },
    { key: 'actions', header: '', align: 'r', render: (s) => <div style={{ display: 'flex', gap: 5, justifyContent: 'flex-end', flexWrap: 'wrap' }}>
      {can('web_connector.site.update') ? <><button className="btn sm" onClick={() => setEditing(s)}>{t('edit')}</button>{s.kind === 'wordpress' ? <><button className="btn sm" disabled={busyId === s.id || !s.webhook_url || !s.has_webhook_secret} title={!s.webhook_url || !s.has_webhook_secret ? t('testHint') : undefined} onClick={() => void test(s)}><Icon name="activity" size="sm" /> {t('testWebhook')}</button><button className="btn sm" disabled={busyId === s.id} onClick={() => void rotate(s)}><Icon name="lock" size="sm" /> {t('rotateSecret')}</button></> : null}{s.status === 'active' ? <button className="btn sm" disabled={busyId === s.id} onClick={() => void disable(s)}>{t('disable')}</button> : <button className="btn sm" disabled={busyId === s.id} onClick={() => void activate(s)}>{t('activate')}</button>}</> : null}
      {can('web_connector.site_token.view') ? <button className="btn sm" onClick={() => setOpenSite(openSite === s.id ? null : s.id)}>{openSite === s.id ? t('closeTokens') : t('tokens')}</button> : null}
      {can('web_connector.site.delete') ? <button className="btn sm danger" onClick={() => removeSite(s)}>{t('delete')}</button> : null}
    </div> },
  ];

  async function test(s: WpSite) {
    setBusyId(s.id);
    try { const result = LIVE ? await api.sites.testWebhook(s.id) : null; toast(t('testTitle'), result ? `${result.status === 'delivered' ? t('delivered') : result.status === 'failed' ? t('failed') : result.status} · HTTP ${result.response_status ?? '—'}${result.last_error ? ` · ${result.last_error}` : ''}` : t('testReal'), result?.status === 'failed' ? 'warn' : 'ok'); changed(); }
    catch (e) { toast(t('testError'), errorText(e), 'err'); if (isProblem(e) && e.code === 'version_conflict') res.reload(); }
    finally { setBusyId(null); }
  }
  async function rotate(s: WpSite) {
    setBusyId(s.id);
    try {
      const result = await api.sites.rotateSecret(s.id);
      dialogs.open(<><Note kind="warn" icon="tri">{t('copySecret')}</Note><ScBox code={result.webhook_secret} label={t('secretLabel')} /><p className="sub">{t('previousSecret', { date: fDateTime(result.previous_secret_valid_until) })}</p></>, { title: t('secretGenerated'), sub: s.base_url, footer: <button className="btn primary" onClick={() => dialogs.close()}>{t('done')}</button> });
      changed();
    } catch (e) { toast(t('rotateError'), errorText(e), 'err'); if (isProblem(e) && e.code === 'version_conflict') res.reload(); }
    finally { setBusyId(null); }
  }
  async function activate(s: WpSite) {
    setBusyId(s.id); try { await api.sites.activate(s.id, s.version); toast(t('siteActivated'), s.name); changed(); }
    catch (e) { toast(t('activateError'), errorText(e), 'err'); if (isProblem(e) && e.code === 'version_conflict') res.reload(); } finally { setBusyId(null); }
  }
  async function disable(s: WpSite) {
    dialogs.form({ title: t('disableTitle'), sub: s.name, fields: [{ id: 'reason', label: t('reason'), type: 'textarea', req: true, full: true }], submit: t('disable'), onSubmit: async ({ reason }) => {
      setBusyId(s.id); try { await api.sites.disable(s.id, s.version, reason); toast(t('siteDisabled'), s.name, 'warn'); changed(); }
      catch (e) { toast(t('disableError'), errorText(e), 'err'); if (isProblem(e) && e.code === 'version_conflict') res.reload(); } finally { setBusyId(null); }
    } });
  }
  function removeSite(s: WpSite) { dialogs.confirm({ title: t('removeTitle'), body: <p>{t('removeBody', { url: s.base_url })}</p>, okLabel: t('delete'), danger: true, onOk: async () => { try { await api.sites.remove(s.id); toast(t('siteRemoved'), s.name, 'warn'); changed(); } catch (e) { toast(t('removeError'), errorText(e), 'err'); } } }); }

  return <div className="card-b" style={{ paddingTop: 16, display: 'grid', gap: 16 }}>
    <Note>{t('intro')}</Note>
    {!can('web_connector.site.view') ? <Note kind="warn">{t('noViewSites')}</Note> : null}
    <section className="card">
      <Toolbar count={res.loading ? t('loading') : t('sitesCount', { n: `${rows.length}${meta?.has_more ? '+' : ''}` })}><SearchBox label={t('searchLabel')} placeholder={t('searchPlaceholder')} value={query} onChange={(v) => { setQuery(v); setCursor(null); }} />
        
        <Select label={t('colStatus')} value={filterStatus} onChange={(v) => { setFilterStatus(v); setCursor(null); }} options={ [['', t('allStatuses')], ['pending', t('siteStatus_pending')], ['active', t('siteStatus_active')], ['disabled', t('siteStatus_disabled')]] } />
        {can('web_connector.site.create') ? <button className="btn primary" onClick={() => setEditing('new')}><Icon name="plus" size="sm" /> {t('newSite')}</button> : null}
      </Toolbar>
      {res.error ? <div className="card-b"><Note kind="warn" icon="tri">{t('loadSitesError')} {errorText(res.error)} <button className="btn sm" onClick={res.reload}>{t('retry')}</button></Note></div>
        : res.loading && !res.data ? <Skeleton variant="table" rows={4} />
          : !rows.length ? <EmptyState title={t('emptyTitle')} text={t('emptyText')} />
            : <><DataTable columns={columns} rows={rows} rowKey={(s) => s.id} caption={t('tableCaption')} />{meta?.prev_cursor || meta?.next_cursor ? <div className="card-b" style={{ display: 'flex', justifyContent: 'flex-end', gap: 8 }}><button className="btn sm" disabled={res.loading || !meta.prev_cursor} onClick={() => setCursor(meta.prev_cursor ?? null)}>{t('previous')}</button><button className="btn sm" disabled={res.loading || !meta.next_cursor} onClick={() => setCursor(meta.next_cursor ?? null)}>{t('next')}</button></div> : null}</>}
    </section>
    {openSite ? <TokenPanel siteId={openSite} site={rows.find((s) => s.id === openSite)} onChanged={changed} /> : null}
    <CacheInvalidations result={inv} can={can} onChanged={changed} />
    <section>
      <h3 className="fs">{t('blocksTitle')} <span className="sub" style={{ fontWeight: 500 }}>{t('blocksSub')}</span></h3>
      <SoonNote label={t('sampleData')}>{t('blocksSoon')}</SoonNote>
      <div className="tw" style={{ border: '1px solid var(--border)', borderRadius: 8 }}><table className="t"><thead><tr><th>{t('colSite')}</th><th>{t('colBlock')}</th><th>{t('colPage')}</th><th>{t('colLastView')}</th></tr></thead><tbody>{SCUSE.filter((r) => brand === 'all' || WPS.find((w) => w.id === r[0])?.brand === brand).map((r, i) => <tr key={i}><td className="nw">{WPS.find((w) => w.id === r[0])?.host ?? r[0]}</td><td className="mono" style={{ minWidth: 220 }}>[{r[1]}]</td><td className="mono">{r[2]}</td><td className="num">{r[3]}</td></tr>)}</tbody></table></div>
    </section>
    {editing ? <SiteForm site={editing === 'new' ? undefined : editing} onClose={() => setEditing(null)} onSaved={changed} /> : null}
  </div>;
}

function SiteForm({ site, onClose, onSaved }: { site?: WpSite; onClose: () => void; onSaved: () => void }) {
  const { t } = useTranslation(NS);
  const { toast } = useApp();
  const can = useCan();
  const brands = useLoad(() => hub.customers.brands(), []);
  const [kind, setKind] = useState<WpSiteKind>(site?.kind ?? 'wordpress');
  const [brandId, setBrandId] = useState(site?.brand_id ?? '');
  const [name, setName] = useState(site?.name ?? '');
  const [baseUrl, setBaseUrl] = useState(site?.base_url ?? 'https://');
  const [networkId, setNetworkId] = useState(site?.network_site_id == null ? '' : String(site.network_site_id));
  const [webhookUrl, setWebhookUrl] = useState(site?.webhook_url ?? '');
  const [origins, setOrigins] = useState(site?.allowed_origins.join('\n') ?? '');
  const [thankYouUrl, setThankYouUrl] = useState(site?.thank_you_url ?? '');
  const [message, setMessage] = useState('');
  const [busy, setBusy] = useState(false);
  const embed = kind === 'embed';
  const submit = async (e: FormEvent) => {
    e.preventDefault(); setBusy(true); setMessage('');
    const list = origins.split('\n').map((x) => x.trim()).filter(Boolean);
    const input: WpSiteInput = embed
      ? { brand_id: brandId, name: name.trim(), base_url: baseUrl.trim(), kind, allowed_origins: list, webhook_url: null, network_site_id: null, thank_you_url: null }
      : { brand_id: brandId, name: name.trim(), base_url: baseUrl.trim(), kind, network_site_id: networkId ? Number(networkId) : null, webhook_url: webhookUrl.trim() || null, allowed_origins: list, thank_you_url: thankYouUrl.trim() || null };
    try { if (site) await api.sites.update(site.id, site.version, input); else await api.sites.create(input); toast(site ? t('siteUpdated') : t('siteCreated'), name); onSaved(); onClose(); }
    catch (e) { setMessage(errorText(e)); if (isProblem(e) && e.code === 'version_conflict') { setMessage(t('listReloaded', { error: errorText(e) })); onSaved(); } }
    finally { setBusy(false); }
  };
  return <Modal open wide bare onClose={onClose} title={site ? t('editSite', { name: site.name }) : embed ? t('newEmbedSite') : t('newWpSite')}>
    <form className="modal-b" onSubmit={(e) => void submit(e)}><div className="form-grid">
      <label className="field">{t('siteType')}<select className="select" value={kind} disabled={!!site} onChange={(e) => setKind(e.target.value as WpSiteKind)}><option value="wordpress">{t('optWordpress')}</option><option value="embed">{t('optEmbed')}</option></select></label>
      <label className="field">{t('brandReq')}<select required className="select" value={brandId} onChange={(e) => setBrandId(e.target.value)}><option value="">{t('select')}</option>{(brands.data ?? []).map((b) => <option key={b.id} value={b.id}>{b.name}</option>)}</select></label>
      <label className="field full">{t('nameReq')}<input required className="input" maxLength={200} value={name} onChange={(e) => setName(e.target.value)} /></label>
      <label className="field full">{t('baseUrlReq')}<input required type="url" className="input" value={baseUrl} onChange={(e) => setBaseUrl(e.target.value)} placeholder={t('baseUrlPlaceholder')} /></label>
      {embed ? <label className="field full">{t('originsReq')}<textarea required className="input" rows={3} value={origins} onChange={(e) => setOrigins(e.target.value)} placeholder={'https://www.miempresa.pe\nhttps://miempresa.pe'} /></label>
        : <>
          <label className="field">{t('networkId')}<input type="number" min={1} className="input" value={networkId} onChange={(e) => setNetworkId(e.target.value)} /></label>
          <label className="field">{t('webhookUrl')}<input type="url" className="input" value={webhookUrl} onChange={(e) => setWebhookUrl(e.target.value)} placeholder="https://…" /></label>
          <label className="field full">{t('origins')}<textarea className="input" rows={3} value={origins} onChange={(e) => setOrigins(e.target.value)} /></label>
          <label className="field full">{t('thankYouUrl')}<input type="url" className="input" value={thankYouUrl} onChange={(e) => setThankYouUrl(e.target.value)} /></label>
        </>}
      {embed ? <div className="field full"><Note icon="info">{t('embedNoteA')} <b>{t('publishableKeyLower')}</b> {t('embedNoteB')}</Note></div> : null}
    </div><div className="err" role="alert">{message}</div><div className="modal-f"><button type="button" className="btn" onClick={onClose}>{t('cancel')}</button><button className="btn primary" disabled={busy || !can(site ? 'web_connector.site.update' : 'web_connector.site.create')}>{busy ? t('saving') : t('save')}</button></div></form>
  </Modal>;
}

function TokenPanel({ siteId, site, onChanged }: { siteId: string; site?: WpSite; onChanged: () => void }) {
  const { t } = useTranslation(NS);
  const can = useCan(); const { toast, dialogs } = useApp();
  const [reload, setReload] = useState(0); const [name, setName] = useState(''); const [busy, setBusy] = useState(false);
  const res = useLoad(() => api.tokens.list(siteId, { size: PER, sort: '-created_at' }), [siteId, reload]);
  const rows = res.data?.data ?? [];
  const embed = site?.kind === 'embed';
  const snippet = (key: string) => `<script src="${location.origin}/embed/v1/hub-embed.js" data-hub-key="${key}" defer></script>\n<div data-hub-block="planes" data-tipo="hosting" data-columnas="3"></div>`;
  async function create() {
    if (!name.trim()) return; setBusy(true);
    try {
      const token = await api.tokens.create(siteId, { name: name.trim(), scope: embed ? 'embed' : 'read' }); setName(''); setReload((x) => x + 1); onChanged();
      const key = token.token ?? '';
      dialogs.open(embed
        ? <><Note kind="warn" icon="tri">{t('copyKey')}</Note><ScBox code={key} label={t('publishableKey')} /><p className="sub" style={{ marginTop: 12 }}>{t('pasteSnippet')}</p><textarea className="input mono" readOnly rows={3} value={snippet(key)} aria-label={t('snippetAria')} onFocus={(e) => e.currentTarget.select()} /></>
        : <><Note kind="warn" icon="tri">{t('copyToken')}</Note><ScBox code={key} label={t('pluginToken')} /></>,
        { title: embed ? t('keyCreated') : t('tokenCreated'), sub: site?.base_url, footer: <button className="btn primary" onClick={() => dialogs.close()}>{t('done')}</button> });
    }
    catch (e) { toast(embed ? t('keyCreateError') : t('tokenCreateError'), errorText(e), 'err'); } finally { setBusy(false); }
  }
  function revoke(token: WpSiteToken) { dialogs.form({ title: t('revokeTitle'), sub: token.name, fields: [{ id: 'reason', label: t('reason'), type: 'textarea', req: true, full: true }], submit: t('revoke'), onSubmit: async ({ reason }) => { try { await api.tokens.remove(siteId, token.id, reason); toast(t('tokenRevoked'), token.name, 'warn'); setReload((x) => x + 1); onChanged(); } catch (e) { toast(t('revokeError'), errorText(e), 'err'); } } }); }
  const columns: Column<WpSiteToken>[] = [
    { key: 'name', header: t('colName'), className: 'strong', render: (row) => row.name }, { key: 'scope', header: t('colScope'), render: (row) => row.scope },
    { key: 'created', header: t('colCreated'), className: 'nw', render: (row) => fDateTime(row.created_at) }, { key: 'used', header: t('colLastUsed'), className: 'nw', render: (row) => fDateTime(row.last_used_at) },
    { key: 'state', header: t('colStatus'), render: (row) => row.revoked_at ? <Chip kind="neutral">{t('revoked')}</Chip> : <Chip kind="ok">{t('siteStatus_active')}</Chip> },
    { key: 'actions', header: '', align: 'r', render: (row) => can('web_connector.site_token.delete') && !row.revoked_at ? <button className="btn sm danger" onClick={() => revoke(row)}>{t('revoke')}</button> : null },
  ];
  return <section className="card"><Toolbar count={`${embed ? t('publishableKeys') : t('tokens')} · ${rows.length}`}>
    {can('web_connector.site_token.create') ? <><input className="input" aria-label={embed ? t('keyName') : t('tokenName')} placeholder={embed ? t('keyName') : t('tokenName')} value={name} onChange={(e) => setName(e.target.value)} /><button className="btn primary" disabled={busy || !name.trim()} onClick={() => void create()}><Icon name="plus" size="sm" /> {embed ? t('createKey') : t('createToken')}</button></> : null}
  </Toolbar>
  {res.error ? <div className="card-b"><Note kind="warn">{embed ? t('loadKeysError') : t('loadTokensError')} {errorText(res.error)} <button className="btn sm" onClick={res.reload}>{t('retry')}</button></Note></div> : !rows.length ? <EmptyState title={embed ? t('noKeys') : t('noTokens')} text={embed ? t('noKeysText') : t('noTokensText')} /> : <DataTable columns={columns} rows={rows} rowKey={(t) => t.id} caption={embed ? t('keysCaption') : t('tokensCaption')} />}
  </section>;
}

function CacheInvalidations({ result, can, onChanged }: { result: ReturnType<typeof useLoad<CursorPage<WpCacheInvalidation>>>; can: (p: string) => boolean; onChanged: () => void }) {
  const { t } = useTranslation(NS);
  const { toast } = useApp();
  const rows = result.data?.data ?? [];
  const cols: Column<WpCacheInvalidation>[] = [
    { key: 'date', header: t('colRequested'), className: 'nw', render: (r) => fDateTime(r.created_at) },
    { key: 'site', header: t('colSite'), render: (r) => r.wp_site_id ?? t('brandOrUnavailable') }, { key: 'scope', header: t('colScope'), render: (r) => r.scope },
    { key: 'state', header: t('colStatus'), render: (r) => <Chip kind={INVALIDATION_CHIP[r.status] ?? 'neutral'}>{INVALIDATION_LABEL[r.status] ? t(INVALIDATION_LABEL[r.status]) : r.status}</Chip> },
    { key: 'attempts', header: t('colAttempts'), align: 'r', render: (r) => r.attempts }, { key: 'error', header: t('colLastError'), render: (r) => r.last_error || '—' },
    { key: 'retry', header: '', align: 'r', render: (r) => can('web_connector.cache_invalidation.create') && r.status === 'failed' ? <button className="btn sm" onClick={() => void retry(r)}>{t('retry')}</button> : null },
  ];
  async function retry(r: WpCacheInvalidation) { try { await api.cacheInvalidations.retry(r.id); toast(t('retried'), r.scope); onChanged(); } catch (e) { toast(t('retryError'), errorText(e), 'err'); if (isProblem(e) && e.code === 'version_conflict') result.reload(); } }
  if (!can('web_connector.cache_invalidation.view')) return null;
  return <section className="card"><Toolbar count={`${t('invalidations')} · ${rows.length}`} />{result.error ? <div className="card-b"><Note kind="warn">{t('loadInvError')} {errorText(result.error)} <button className="btn sm" onClick={result.reload}>{t('retry')}</button></Note></div> : result.loading && !result.data ? <Skeleton variant="table" rows={3} /> : !rows.length ? <EmptyState title={t('noInv')} text={t('noInvText')} /> : <DataTable columns={cols} rows={rows} rowKey={(r) => r.id} caption={t('invCaption')} />}</section>;
}
