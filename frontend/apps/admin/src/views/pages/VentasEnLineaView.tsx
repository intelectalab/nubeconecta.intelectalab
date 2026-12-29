/**
 * Ventas en línea: qué falta para cobrar y los interruptores de lo que el cliente puede comprar o hacer
 * por su cuenta, en la web y en su área. Cada interruptor es un ajuste del sistema (docs/09).
 */
import { useState } from 'react';
import { isProblem, type OnlineSalesReadiness, type SettingDefinition, type StorePublishStatus } from '@hub/api';
import { useApp } from '../../app/context';
import { Icon } from '../../components/Icon';
import { Note, PageHead, Skeleton, Switch } from '../../components/ui';
import { hub } from '../../auth/client';
import { errorText, settingsApi, useCan, useLoad } from './configuracion/shared';
import { useTranslation } from 'react-i18next';
import i18n from '../../i18n';
import { OnboardingModePicker } from './OnboardingModePicker';

const NS = 'ventas-en-linea';
i18n.addResourceBundle('es', NS, {
  sub: 'Prepare el cobro y elija qué pueden hacer sus clientes por su cuenta.',
  modeTitle: 'Cómo vendes',
  modeSub: 'Define qué te pide el asistente de arranque y qué pasos de venta aplican.',
  confirmDomains: 'Cada dominio pagado se comprará de verdad en su registrador, con el saldo de su cuenta. ¿Activar?',
  toastOn: 'Activado',
  toastOff: 'Desactivado',
  saveFailed: 'No se pudo guardar',
  conflict: 'Otra persona lo cambió. Vuelva a intentarlo.',
  headStart: 'Para empezar a vender',
  headReady: 'Todo listo para vender',
  headMissing_one: 'Falta 1 paso para vender',
  headMissing_other: 'Faltan {{count}} pasos para vender',
  retry: 'Reintentar',
  done: ': listo',
  pending: ': pendiente',
  resolve: 'Resolver',
  webTitle: 'En su página web',
  webSub: 'Vale para «Mi sitio» y para una web propia conectada.',
  portalTitle: 'En el área de clientes',
  portalSub: 'Lo que cada cliente puede hacer sin pedir ayuda.',
  saving: 'Guardando…',
  on: 'Activado',
  off: 'Apagado',
  sellingTitle: 'Vender en línea',
  sellingHelp: 'Interruptor general. Apagado, nadie puede comprar.',
  webCheckoutTitle: 'Comprar desde la página web',
  webCheckoutHelp: 'Los botones «Contratar» abren la compra y cobran con Mercado Pago.',
  domainsTitle: 'Comprar dominios',
  domainsHelp: 'El dominio se registra solo cuando el pago se confirma. Es una compra real en su registrador.',
  purchaseTitle: 'Contratar más servicios',
  purchaseHelp: 'Ve sus planes y compra con sus datos ya puestos.',
  renewalTitle: 'Renovar antes del vencimiento',
  renewalHelp: 'Paga el siguiente periodo por adelantado.',
  planChangeTitle: 'Cambiar de plan',
  planChangeHelp: 'Al subir paga la diferencia. Al bajar, el cambio se aplica al vencer.',
  cancellationTitle: 'Pedir la cancelación',
  cancellationHelp: 'Usted la confirma en «Solicitudes de clientes».',
  transferTitle: 'Traer un dominio de otra empresa',
  transferHelp: 'Antes, cargue el precio de traslado de cada extensión.',
  publishTitle: 'Publicar mi tienda',
  publishHelp: 'Deja tu tienda en línea para que tus clientes compren. Generamos la clave de tu tienda y encendemos la venta en la web.',
  publishBtn: 'Publicar mi tienda',
  publishing: 'Publicando…',
  publishedHead: '¡Listo para vender!',
  publishedHelp: 'Tu tienda está en línea. Compártela con tus clientes.',
  viewStore: 'Ver mi tienda',
  copyLink: 'Copiar enlace',
  copied: 'Enlace copiado',
  unpublishBtn: 'Despublicar',
  unpublishing: 'Despublicando…',
  unpublished: 'Tienda despublicada',
  publishBlocked: 'Completa los pasos de abajo para poder publicar tu tienda.',
  publishFailed: 'No se pudo publicar',
  published_ok: 'Tu tienda quedó publicada',
  noStoreUrl: 'Publica tu sitio en «Mi sitio» para tener un enlace que compartir.',
}, true, true);
i18n.addResourceBundle('en', NS, {
  sub: 'Set up payments and choose what your customers can do on their own.',
  modeTitle: 'How you sell',
  modeSub: 'Sets what the setup assistant asks you for and which selling steps apply.',
  confirmDomains: 'Every paid domain will actually be bought at your registrar, using your account balance. Turn on?',
  toastOn: 'Turned on',
  toastOff: 'Turned off',
  saveFailed: 'Could not save',
  conflict: 'Someone else changed it. Please try again.',
  headStart: 'To start selling',
  headReady: 'All set to sell',
  headMissing_one: '1 step left before you can sell',
  headMissing_other: '{{count}} steps left before you can sell',
  retry: 'Retry',
  done: ': done',
  pending: ': pending',
  resolve: 'Resolve',
  webTitle: 'On your website',
  webSub: 'Applies to “My site” and to your own connected website.',
  portalTitle: 'In the customer area',
  portalSub: 'What each customer can do without asking for help.',
  saving: 'Saving…',
  on: 'On',
  off: 'Off',
  sellingTitle: 'Sell online',
  sellingHelp: 'Main switch. When off, nobody can buy.',
  webCheckoutTitle: 'Buy from the website',
  webCheckoutHelp: 'The “Order” buttons open the checkout and charge through Mercado Pago.',
  domainsTitle: 'Buy domains',
  domainsHelp: 'The domain is registered only once payment is confirmed. It is a real purchase at your registrar.',
  purchaseTitle: 'Order more services',
  purchaseHelp: 'They see your plans and buy with their details already filled in.',
  renewalTitle: 'Renew before expiry',
  renewalHelp: 'Pays the next period in advance.',
  planChangeTitle: 'Change plan',
  planChangeHelp: 'Upgrading pays the difference. Downgrading applies when the current period ends.',
  cancellationTitle: 'Request cancellation',
  cancellationHelp: 'You confirm it under “Customer requests”.',
  transferTitle: 'Transfer in a domain from another company',
  transferHelp: 'First, enter the transfer price for each extension.',
  publishTitle: 'Publish my store',
  publishHelp: 'Put your store online so customers can buy. We generate your store key and turn on web selling.',
  publishBtn: 'Publish my store',
  publishing: 'Publishing…',
  publishedHead: 'Ready to sell!',
  publishedHelp: 'Your store is live. Share it with your customers.',
  viewStore: 'View my store',
  copyLink: 'Copy link',
  copied: 'Link copied',
  unpublishBtn: 'Unpublish',
  unpublishing: 'Unpublishing…',
  unpublished: 'Store unpublished',
  publishBlocked: 'Complete the steps below to publish your store.',
  publishFailed: 'Could not publish',
  published_ok: 'Your store is now published',
  noStoreUrl: 'Publish your site in “My site” to get a shareable link.',
}, true, true);

/** `title`, `sub` y `help` son claves de traducción del espacio de nombres de la vista. */
interface Option { key: string; title: string; help: string }
const GROUPS: { title: string; sub: string; options: Option[] }[] = [
  { title: 'webTitle', sub: 'webSub', options: [
    { key: 'orders.online.enabled', title: 'sellingTitle', help: 'sellingHelp' },
    { key: 'web_connector.embed.checkout_enabled', title: 'webCheckoutTitle', help: 'webCheckoutHelp' },
    { key: 'orders.online.domain_purchase_enabled', title: 'domainsTitle', help: 'domainsHelp' },
  ] },
  { title: 'portalTitle', sub: 'portalSub', options: [
    { key: 'portal.actions.purchase.enabled', title: 'purchaseTitle', help: 'purchaseHelp' },
    { key: 'portal.actions.renewal.enabled', title: 'renewalTitle', help: 'renewalHelp' },
    { key: 'portal.actions.plan_change.enabled', title: 'planChangeTitle', help: 'planChangeHelp' },
    { key: 'portal.actions.cancellation.enabled', title: 'cancellationTitle', help: 'cancellationHelp' },
    { key: 'portal.actions.domain_transfer.enabled', title: 'transferTitle', help: 'transferHelp' },
  ] },
];

export default function VentasEnLineaView() {
  const { t } = useTranslation(NS);
  const { t: tc } = useTranslation();
  const can = useCan();
  const { toast } = useApp();
  const [busy, setBusy] = useState<string | null>(null);
  const ready = useLoad<OnlineSalesReadiness>(() => hub.webConnector.salesReadiness(), []);
  const store = useLoad<StorePublishStatus>(() => hub.webConnector.storePublish.status(), []);
  const settings = useLoad<{ data: SettingDefinition[]; meta: { total: number } }>(() => settingsApi.settings.list(), []);
  const byKey = new Map((settings.data?.data ?? []).map((s) => [s.key, s]));
  const [pub, setPub] = useState(false);

  const canUpdate = can('settings.setting.update');
  const publish = async () => {
    setPub(true);
    try {
      await hub.webConnector.storePublish.publish();
      toast(t('published_ok'));
      store.reload(); ready.reload(); settings.reload();
    } catch (e) {
      toast(t('publishFailed'), isProblem(e) && e.status === 409 ? t('conflict') : errorText(e), 'err');
    } finally { setPub(false); }
  };
  const unpublish = async () => {
    setPub(true);
    try {
      await hub.webConnector.storePublish.unpublish();
      toast(t('unpublished'));
      store.reload(); ready.reload(); settings.reload();
    } catch (e) { toast(t('saveFailed'), errorText(e), 'err'); }
    finally { setPub(false); }
  };
  const copyLink = async (url: string) => { try { await navigator.clipboard.writeText(url); toast(t('copied'), url); } catch { /* sin portapapeles */ } };

  const change = async (s: SettingDefinition, title: string, value: boolean) => {
    if (value && s.key === 'orders.online.domain_purchase_enabled' && !window.confirm(t('confirmDomains'))) return;
    setBusy(s.key);
    try {
      await settingsApi.settings.put(s.key, { scope_type: 'global', value, version: s.effective.version ?? undefined });
      toast(value ? t('toastOn') : t('toastOff'), title);
      settings.reload();
      ready.reload();
    } catch (e) {
      toast(t('saveFailed'), isProblem(e) && e.status === 409 ? t('conflict') : errorText(e), 'err');
      if (isProblem(e) && e.status === 409) settings.reload();
    } finally { setBusy(null); }
  };

  const missing = (ready.data?.items ?? []).filter((i) => !i.done).length;
  return <>
    <PageHead crumbs={[[tc('nav.groups.Configuración'), 'ventas-en-linea'], [tc('nav.routes.ventas-en-linea'), 'ventas-en-linea']]} title={tc('nav.routes.ventas-en-linea')} sub={t('sub')} />

    <section className="card" style={{ marginBottom: 16 }}>
      <div className="card-h"><div><h2 className="sec">{t('modeTitle')}</h2><small className="sub">{t('modeSub')}</small></div></div>
      <div className="card-b"><OnboardingModePicker onChanged={() => { ready.reload(); store.reload(); settings.reload(); }} /></div>
    </section>

    <section className="card" style={{ marginBottom: 16 }}>
      <div className="card-h"><h2 className="sec">{!ready.data ? t('headStart') : ready.data.ready ? t('headReady') : t('headMissing', { count: missing })}</h2></div>
      <div className="card-b">
        {ready.error ? <Note kind="warn" role="alert">{errorText(ready.error)} <button className="btn sm" onClick={ready.reload}>{t('retry')}</button></Note> : !ready.data ? <Skeleton rows={6} /> : (
          <ol style={{ listStyle: 'none', margin: 0, padding: 0 }}>{ready.data.items.map((i) => (
            <li key={i.key} style={{ display: 'flex', gap: 12, alignItems: 'center', padding: '11px 0', borderBottom: '1px solid var(--border)' }}>
              <span style={{ color: i.done ? 'var(--ok)' : 'var(--muted)', display: 'inline-flex' }}><Icon name={i.done ? 'check' : 'clock'} /></span>
              <span style={{ flex: 1 }}><strong>{i.title}</strong><span className="sr-only">{i.done ? t('done') : t('pending')}</span>{i.done ? null : <small className="sub" style={{ display: 'block' }}>{i.help}</small>}</span>
              {!i.done && i.screen && i.screen !== 'ventas-en-linea' ? <a className="btn sm" href={`#${i.screen}`}>{t('resolve')}</a> : null}
            </li>
          ))}</ol>
        )}
      </div>
    </section>

    <section className="card" style={{ marginBottom: 16, borderLeft: `4px solid ${store.data?.published ? 'var(--ok, #16a34a)' : 'var(--brand, #2563eb)'}` }}>
      <div className="card-h"><h2 className="sec">{store.data?.published ? t('publishedHead') : t('publishTitle')}</h2></div>
      <div className="card-b" style={{ display: 'grid', gap: 12 }}>
        {store.error ? <Note kind="warn" role="alert">{errorText(store.error)} <button className="btn sm" onClick={store.reload}>{t('retry')}</button></Note> : !store.data ? <Skeleton rows={2} /> : store.data.published ? (
          <>
            <div className="muted sm">{t('publishedHelp')}</div>
            <div style={{ display: 'flex', gap: 8, alignItems: 'center', flexWrap: 'wrap' }}>
              {store.data.store_url ? <>
                <a className="btn primary" href={store.data.store_url} target="_blank" rel="noreferrer"><Icon name="external" size="sm" /> {t('viewStore')}</a>
                <button type="button" className="btn" onClick={() => void copyLink(store.data!.store_url!)}>{t('copyLink')}</button>
              </> : <Note>{t('noStoreUrl')}</Note>}
              {canUpdate ? <button type="button" className="btn sm" disabled={pub} onClick={() => void unpublish()}>{pub ? t('unpublishing') : t('unpublishBtn')}</button> : null}
            </div>
          </>
        ) : (
          <>
            <div className="muted sm">{t('publishHelp')}</div>
            {store.data.can_publish
              ? (canUpdate ? <div><button type="button" className="btn primary" disabled={pub} onClick={() => void publish()}><Icon name="check" size="sm" /> {pub ? t('publishing') : t('publishBtn')}</button></div> : null)
              : <Note kind="warn">{t('publishBlocked')}</Note>}
          </>
        )}
      </div>
    </section>

    {GROUPS.map((g) => (
      <section className="card" style={{ marginBottom: 16 }} key={g.title}>
        <div className="card-h"><div><h2 className="sec">{t(g.title)}</h2><small className="sub">{t(g.sub)}</small></div></div>
        <div className="card-b">
          {settings.error ? <Note kind="warn" role="alert">{errorText(settings.error)} <button className="btn sm" onClick={settings.reload}>{t('retry')}</button></Note> : !settings.data ? <Skeleton rows={g.options.length} /> : g.options.map((o) => {
            const s = byKey.get(o.key);
            if (!s) return null;
            const on = (s.effective.value ?? s.default) === true;
            return (
              <div key={o.key} style={{ display: 'flex', gap: 16, alignItems: 'center', justifyContent: 'space-between', padding: '11px 0', borderBottom: '1px solid var(--border)' }}>
                <div><strong>{t(o.title)}</strong><small className="sub" style={{ display: 'block' }}>{t(o.help)}</small></div>
                <Switch checked={on} label={t(o.title)} disabled={busy !== null || !can(s.edit_permission)} onChange={(v) => void change(s, t(o.title), v)}>{busy === o.key ? t('saving') : on ? t('on') : t('off')}</Switch>
              </div>
            );
          })}
        </div>
      </section>
    ))}
  </>;
}
