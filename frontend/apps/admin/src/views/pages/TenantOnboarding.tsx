/**
 * Asistente «Activa tu tienda» (historia 550): la puerta de entrada del inquilino para
 * empezar a vender. Lee OnlineSalesReadiness (fuente única) y muestra cada paso con su
 * estado, una mini guía en lenguaje llano y un acceso directo a la pantalla que lo
 * resuelve. Reúne lo que antes estaba disperso entre el checklist fiscal y «Ventas en
 * línea», sin duplicar listas. Desaparece solo cuando todo está listo para vender.
 */
import { useState } from 'react';
import { useTranslation } from 'react-i18next';
import type { OnlineSalesReadiness } from '@hub/api';
import i18n from '../../i18n';
import { Icon } from '../../components/Icon';
import { Skeleton } from '../../components/ui';
import { useLoad } from './clientes/shared';
import { hub } from '../../auth/client';
import { OnboardingModePicker } from './OnboardingModePicker';

const NS = 'tenant-onboarding';
i18n.addResourceBundle('es', NS, {
  heading: 'Activa tu tienda',
  sub: 'Elige cómo vendes y completa los pasos. Puedes hacerlos en el orden que prefieras.',
  progress: '{{done}} de {{total}} listos',
  stepsHeading: 'Completa los pasos',
  doIt: 'Resolver',
  doneChip: 'Listo',
  platformChip: 'Lo hace la plataforma',
  how: '¿Cómo hago esto?',
  platform: 'De esto se encarga el soporte de la plataforma.',
  footer: 'Cuando completes los pasos, este asistente desaparece solo.',
  loadError: 'No pudimos cargar tus pasos. Reintenta en un momento.',
  retry: 'Reintentar',
  // Mini guías por paso (clave del motor OnlineSalesReadiness).
  help_legal_entity: 'Registra tu RUC y la razón social con la que emitirás comprobantes, en «Datos fiscales y de cobro». Si no recuerdas la razón social exacta, búscala por tu RUC y el sistema la completa.',
  help_tax_rate: 'La tasa de IGV la registra el soporte de la plataforma. De tu lado, asegúrate de cargar tus precios sin IGV: el sistema lo agrega al cobrar.',
  help_series: 'En Perú, cada boleta y factura lleva una numeración oficial (por ejemplo F001-00000123). El sistema necesita saber con qué número emitir las tuyas, por eso hay que crear una «serie» para boletas y otra para facturas: es solo la etiqueta con la que se numeran, no cobra nada ni te compromete. Con el botón «Crear B001 y F001» las creamos por ti con los nombres estándar. Si dudas, consúltalo con tu contador.',
  help_einvoice: 'Conecta tu proveedor de facturación electrónica (Nubefact o propio) en «Servicios externos». Sin él no puedes emitir boletas ni facturas válidas ante SUNAT: es el paso que te deja entregar comprobante por cada venta.',
  help_gateway: 'Conecta la cuenta de Mercado Pago de tu empresa: ahí llega tu dinero. Necesitas las credenciales de tu panel de Mercado Pago; al pegarlas, el sistema las valida.',
  help_products: 'Carga los planes que vas a vender y marca «Venta en línea» en cada uno. Mientras tu catálogo esté vacío, tu página muestra planes de ejemplo.',
  help_terms: 'Publica tus términos y condiciones en la sección legal. El comprador debe aceptarlos antes de pagar; conviene que un abogado los revise.',
  help_switch: 'Es el interruptor final. Cuando lo demás esté listo, actívalo en «Ventas en línea» para que los botones «Contratar» cobren de verdad.',
});
i18n.addResourceBundle('en', NS, {
  heading: 'Set up your store',
  sub: 'Choose how you sell and complete the steps. You can do them in any order.',
  progress: '{{done}} of {{total}} done',
  stepsHeading: 'Complete the steps',
  doIt: 'Resolve',
  doneChip: 'Done',
  platformChip: 'Handled by the platform',
  how: 'How do I do this?',
  platform: 'The platform support team handles this.',
  footer: 'Once you complete the steps, this assistant disappears on its own.',
  loadError: 'We could not load your steps. Please try again shortly.',
  retry: 'Retry',
  help_legal_entity: 'Register your RUC (tax ID) and the legal name you will issue documents with, under "Tax and billing details". If you do not recall the exact legal name, look it up by your RUC and the system fills it in.',
  help_tax_rate: 'The VAT (IGV) rate is set by the platform support team. On your side, make sure your prices are loaded without VAT: the system adds it at checkout.',
  help_series: 'In Peru, every receipt and invoice carries an official numbering (e.g. F001-00000123). The system needs to know what number to issue yours with, so you create one «series» for receipts and another for invoices: it is just the label they are numbered with, it costs nothing and commits you to nothing. The «Create B001 and F001» button creates them for you with the standard names. If unsure, check with your accountant.',
  help_einvoice: 'Connect your electronic invoicing provider (Nubefact or your own) under "External services". Without it you cannot issue receipts or invoices that are valid before SUNAT (the tax authority): it is the step that lets you hand over a receipt for each sale.',
  help_gateway: 'Connect your company\u2019s Mercado Pago account: that is where your money arrives. You need the credentials from your Mercado Pago panel; the system validates them when you paste them.',
  help_products: 'Load the plans you will sell and turn on "Online sales" for each. While your catalog is empty, your page shows sample plans.',
  help_terms: 'Publish your terms and conditions in the legal section. The buyer must accept them before paying; a lawyer should review them.',
  help_switch: 'This is the final switch. Once everything else is ready, turn it on under "Online sales" so the "Buy" buttons actually charge.',
});

export default function TenantOnboarding() {
  const { t } = useTranslation(NS);
  const ready = useLoad<OnlineSalesReadiness>(() => hub.webConnector.salesReadiness(), []);
  const [openKey, setOpenKey] = useState<string | null>(null);

  if (ready.loading) return <section className="card" style={{ marginBottom: 16 }}><div className="card-b"><Skeleton variant="table" rows={2} /></div></section>;
  // Sin permiso o error de carga: no mostramos un asistente roto (evita falsos «pendiente»).
  if (ready.error || !ready.data) return null;
  // Todo listo: no estorbar.
  if (ready.data.ready) return null;

  const items = ready.data.items;
  const done = items.filter((i) => i.done).length;
  const pct = items.length ? Math.round((done / items.length) * 100) : 0;

  return (
    <section className="card" style={{ marginBottom: 16, borderLeft: '4px solid var(--brand)' }}>
      <div className="card-h">
        <h2 className="sec" style={{ fontWeight: 700 }}><Icon name="bolt" size="sm" /> {t('heading')}</h2>
        <span className={done ? 'chip ok' : 'chip outline'} style={{ fontVariantNumeric: 'tabular-nums' }}>{t('progress', { done, total: items.length })}</span>
      </div>
      <div className="card-b" style={{ display: 'grid', gap: 16 }}>
        <div className="muted sm">{t('sub')}</div>
        <OnboardingModePicker onChanged={ready.reload} />
        <div aria-hidden="true" style={{ height: 1, background: 'var(--border)' }} />
        <div style={{ display: 'grid', gap: 10 }}>
        <div style={{ fontWeight: 600, fontSize: 13 }}>{t('stepsHeading')}</div>
        <div aria-hidden="true" style={{ height: 6, borderRadius: 999, background: 'var(--surface-2)', overflow: 'hidden' }}>
          <div style={{ width: `${pct}%`, height: '100%', background: 'var(--ok)', transition: 'width .3s ease' }} />
        </div>
        <div role="list" style={{ display: 'grid', gap: 8 }}>
          {items.map((it, idx) => {
            const guide = t(`help_${it.key}`, { defaultValue: it.help });
            const isOpen = openKey === it.key;
            return (
              <div
                role="listitem"
                key={it.key}
                style={{
                  display: 'flex',
                  gap: 12,
                  alignItems: 'flex-start',
                  padding: '11px 12px',
                  borderRadius: 'var(--r-sm)',
                  border: '1px solid var(--border)',
                  background: it.done ? 'transparent' : 'var(--surface-2)',
                }}
              >
                <span
                  aria-hidden="true"
                  style={{
                    flex: 'none',
                    width: 24,
                    height: 24,
                    borderRadius: 999,
                    display: 'inline-flex',
                    alignItems: 'center',
                    justifyContent: 'center',
                    fontSize: 12.5,
                    fontWeight: 700,
                    fontVariantNumeric: 'tabular-nums',
                    background: it.done ? 'var(--ok)' : 'var(--surface)',
                    color: it.done ? '#fff' : 'var(--muted)',
                    border: it.done ? 'none' : '1.5px solid var(--border-strong)',
                  }}
                >
                  {it.done ? '✓' : idx + 1}
                </span>
                <div style={{ flex: 1, minWidth: 0, display: 'grid', gap: 6 }}>
                  <div style={{ display: 'flex', alignItems: 'center', gap: 10, flexWrap: 'wrap' }}>
                    <span style={{ flex: 1, minWidth: 140, fontWeight: it.done ? 500 : 600, color: it.done ? 'var(--text-2)' : 'var(--text)' }}>{it.title}</span>
                    {it.done
                      ? <span className="chip ok">{t('doneChip')}</span>
                      : it.screen
                        ? <a className="btn sm primary" href={`#${it.screen}`}>{t('doIt')}</a>
                        : <span className="chip outline">{t('platformChip')}</span>}
                  </div>
                  {!it.done ? (
                    <div>
                      <button
                        type="button"
                        aria-expanded={isOpen}
                        onClick={() => setOpenKey(isOpen ? null : it.key)}
                        style={{ border: 0, background: 'transparent', padding: 0, cursor: 'pointer', color: 'var(--brand)', font: 'inherit', fontSize: 12.5, display: 'inline-flex', alignItems: 'center', gap: 6 }}
                      >
                        <Icon name={isOpen ? 'cu' : 'cd'} size="sm" /> {t('how')}
                      </button>
                      {isOpen ? <div className="muted sm" style={{ marginTop: 6, maxWidth: 620 }}>{guide}</div> : null}
                    </div>
                  ) : null}
                </div>
              </div>
            );
          })}
        </div>
        </div>
        <div className="muted sm">{t('footer')}</div>
      </div>
    </section>
  );
}
