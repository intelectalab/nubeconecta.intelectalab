/**
 * Vista «correo» (#correo) contra la API real: servicios de correo (licencias asignadas
 * frente a facturadas) y certificados SSL. Parámetro opcional: pestaña inicial ('lic' | 'ssl').
 */
import { useEffect, useMemo, useState } from 'react';
import { isProblem, type MailProviderKind, type MailService, type MailServiceFilters, type SslCertificate, type SslFilters } from '@hub/api';
import { useApp } from '../../app/context';
import type { ViewProps } from '../../app/routes';
import { href } from '../../app/routeMeta';
import { useViewState } from '../../app/storage';
import { filterParam, parseFilterParam } from '../../app/filterParam';
import { hub } from '../../auth/client';
import { DataTable, type Column } from '../../components/DataTable';
import { Icon } from '../../components/Icon';
import { Chip, DayChip, EmptyState, Note, PageHead, StatLine, Tabs } from '../../components/ui';
import { BusyButton, NoRows } from './infraestructura/shared';
import { errorText, fDate, useCan, useLoad } from './clientes/shared';
import { useTranslation } from 'react-i18next';
import i18n from '../../i18n';

// Textos propios de la vista, co-ubicados en su espacio de nombres.
const NS = 'correo-view';
i18n.addResourceBundle('es', NS, {
  providerOther: 'Otro',
  sslPaid: 'De pago',
  sslFree: 'Gratuito (auto)',
  previous: 'Anterior',
  next: 'Siguiente',
  conflictTitle: 'Registro modificado por otra persona',
  conflictText: 'Se recargó el listado; vuelva a intentarlo.',
  actionFailed: 'No se pudo completar la acción',
  seatsFixed: 'Licencias cuadradas',
  serviceFallback: 'Servicio',
  seatsSummary: '{{who}} · {{n}} licencias',
  certRenewed: 'Certificado renovado',
  colCustomer: 'Cliente',
  colProduct: 'Producto',
  colDomain: 'Dominio',
  colAssigned: 'Asignadas (consola)',
  colBilled: 'Facturadas',
  colDiff: 'Diferencia',
  unbilled: '+{{n}} sin facturar',
  overbilled: '{{n}} facturadas de más',
  matches: 'Cuadra',
  colActions: 'Acciones',
  saving: 'Guardando…',
  billDiff: 'Facturar diferencia',
  adjustBilling: 'Ajustar facturación',
  colType: 'Tipo',
  colExpires: 'Vence',
  colAutoRenew: 'Renovación automática',
  yes: 'Sí',
  noManual: 'No · manual',
  renewing: 'Renovando…',
  forceRenew: 'Forzar renovación',
  renewInstall: 'Renovar e instalar',
  loadFailed: 'No se pudo cargar {{what}}: {{error}}',
  retry: 'Reintentar',
  crumbInfra: 'Infraestructura',
  title: 'Correo y SSL',
  sub: 'Licencias de Google Workspace y Microsoft 365 asignadas frente a facturadas, y certificados por vencer.',
  noPermTitle: 'Sin permiso',
  noPermText: 'Su usuario no tiene permiso para ver el módulo Correo y SSL.',
  theSummary: 'el resumen',
  statServices: 'Servicios de correo',
  statDiff: 'Con diferencia',
  statExpiring: 'Certificados por vencer (30 d)',
  sections: 'Secciones',
  tabLic: 'Licencias de correo',
  tabSsl: 'Certificados SSL',
  onlyDiff: 'Solo con diferencia',
  theLicenses: 'las licencias',
  loadingLicenses: 'Cargando licencias…',
  expiring30: 'Vencen en 30 días',
  theCerts: 'los certificados',
  loadingCerts: 'Cargando certificados…',
});
i18n.addResourceBundle('en', NS, {
  providerOther: 'Other',
  sslPaid: 'Paid',
  sslFree: 'Free (auto)',
  previous: 'Previous',
  next: 'Next',
  conflictTitle: 'Record changed by someone else',
  conflictText: 'The list was reloaded; please try again.',
  actionFailed: 'The action could not be completed',
  seatsFixed: 'Licenses reconciled',
  serviceFallback: 'Service',
  seatsSummary: '{{who}} · {{n}} licenses',
  certRenewed: 'Certificate renewed',
  colCustomer: 'Customer',
  colProduct: 'Product',
  colDomain: 'Domain',
  colAssigned: 'Assigned (console)',
  colBilled: 'Billed',
  colDiff: 'Difference',
  unbilled: '+{{n}} unbilled',
  overbilled: '{{n}} overbilled',
  matches: 'Matches',
  colActions: 'Actions',
  saving: 'Saving…',
  billDiff: 'Bill difference',
  adjustBilling: 'Adjust billing',
  colType: 'Type',
  colExpires: 'Expires',
  colAutoRenew: 'Auto-renewal',
  yes: 'Yes',
  noManual: 'No · manual',
  renewing: 'Renewing…',
  forceRenew: 'Force renewal',
  renewInstall: 'Renew and install',
  loadFailed: 'Could not load {{what}}: {{error}}',
  retry: 'Retry',
  crumbInfra: 'Infrastructure',
  title: 'Email and SSL',
  sub: 'Google Workspace and Microsoft 365 licenses assigned versus billed, and certificates about to expire.',
  noPermTitle: 'No permission',
  noPermText: 'Your user does not have permission to view the Email and SSL module.',
  theSummary: 'the summary',
  statServices: 'Email services',
  statDiff: 'With differences',
  statExpiring: 'Certificates expiring (30 d)',
  sections: 'Sections',
  tabLic: 'Email licenses',
  tabSsl: 'SSL certificates',
  onlyDiff: 'Only with differences',
  theLicenses: 'the licenses',
  loadingLicenses: 'Loading licenses…',
  expiring30: 'Expiring within 30 days',
  theCerts: 'the certificates',
  loadingCerts: 'Loading certificates…',
});

const mailApi = hub.mail;
const PER = 25;

type Tab = 'lic' | 'ssl';

/** Marcas de producto (no se traducen); `other` sale de i18n. */
const PROVIDER_LABEL: Partial<Record<MailProviderKind, string>> = { cpanel: 'cPanel', google_workspace: 'Google Workspace', microsoft_365: 'Microsoft 365' };
const SSL_KIND_KEY: Record<string, string> = { paid: 'sslPaid', free_auto: 'sslFree' };

const customerCell = (c: { id: string; name: string } | null) =>
  c ? (
    <a className="rowlink" href={href('cliente', c.id)}>
      {c.name}
    </a>
  ) : (
    <span className="sub">—</span>
  );

function Pager({ loading, prev, next, onPage }: { loading: boolean; prev: string | null | undefined; next: string | null | undefined; onPage: (c: string | null) => void }) {
  const { t } = useTranslation(NS);
  return (
    <div className="card-b" style={{ display: 'flex', justifyContent: 'flex-end', gap: 8 }}>
      <button type="button" className="btn sm" disabled={loading || !prev} onClick={() => onPage(prev ?? null)}>
        <Icon name="cl" size="sm" />
        {t('previous')}
      </button>
      <button type="button" className="btn sm" disabled={loading || !next} onClick={() => onPage(next ?? null)}>
        {t('next')}
        <Icon name="cr" size="sm" />
      </button>
    </div>
  );
}

export default function CorreoView({ param }: ViewProps) {
  const { t } = useTranslation(NS);
  const { toast } = useApp();
  const can = useCan();
  const [tab, setTab] = useViewState<Tab>('mail.tab', 'lic');
  const [difOnly, setDifOnly] = useViewState('mail.dif', false);
  const [soonOnly, setSoonOnly] = useViewState('mail.soon', false);
  const [licCursor, setLicCursor] = useState<string | null>(null);
  const [sslCursor, setSslCursor] = useState<string | null>(null);
  const [busy, setBusy] = useState<Record<string, boolean>>({});

  useEffect(() => {
    if (param === 'lic' || param === 'ssl') setTab(param);
    const fl = parseFilterParam(param);
    if (fl?.tab === 'lic' || fl?.tab === 'ssl') setTab(fl.tab);
    if (fl) {
      setDifOnly(fl.dif === '1');
      setSoonOnly(fl.soon === '1');
      setLicCursor(null);
      setSslCursor(null);
    }
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [param, setTab]);

  const licFilter = useMemo<MailServiceFilters>(() => ({ with_difference: difOnly || undefined }), [difOnly]);
  const sslFilter = useMemo<SslFilters>(() => ({ expiring_30d: soonOnly || undefined }), [soonOnly]);
  const summary = useLoad(() => mailApi.summary(), []);
  const lic = useLoad(() => mailApi.services.list({ filter: licFilter, size: PER, cursor: licCursor }), [licFilter, licCursor]);
  const ssl = useLoad(() => mailApi.ssl.list({ filter: sslFilter, size: PER, cursor: sslCursor, sort: 'expires_at' }), [sslFilter, sslCursor]);
  const s = summary.data;
  const denied = [summary.error, lic.error, ssl.error].some((e) => isProblem(e) && e.status === 403);

  const reloadAll = () => {
    summary.reload();
    lic.reload();
    ssl.reload();
  };

  /** Ejecuta una acción write con `version`: toast, recarga y manejo de 409. */
  const act = async (key: string, fn: () => Promise<unknown>, okTitle: string, okSub: string) => {
    setBusy((b) => ({ ...b, [key]: true }));
    try {
      await fn();
      toast(okTitle, okSub);
      reloadAll();
    } catch (e) {
      if (isProblem(e) && e.code === 'version_conflict') {
        toast(t('conflictTitle'), t('conflictText'), 'info');
        reloadAll();
      } else toast(t('actionFailed'), errorText(e), 'info');
    } finally {
      setBusy((b) => ({ ...b, [key]: false }));
    }
  };

  const licFix = (l: MailService) =>
    void act(l.id, () => mailApi.services.update(l.id, l.version, { seats_billed: l.seats_used ?? 0 }), t('seatsFixed'), t('seatsSummary', { who: l.customer?.name ?? l.domain?.name ?? t('serviceFallback'), n: l.seats_used ?? 0 }));

  const sslRenew = (c: SslCertificate) => void act(c.id, () => mailApi.ssl.renew(c.id, c.version), t('certRenewed'), c.domain?.name ?? c.common_name);

  const licCols: Column<MailService>[] = [
    { key: 'cli', header: t('colCustomer'), minWidth: 180, render: (l) => customerCell(l.customer), sort: (l) => l.customer?.name },
    { key: 'prod', header: t('colProduct'), render: (l) => (l.provider_kind === 'other' ? t('providerOther') : PROVIDER_LABEL[l.provider_kind] ?? l.provider_kind), sort: (l) => l.provider_kind },
    { key: 'dom', header: t('colDomain'), className: 'mono', render: (l) => l.domain?.name ?? '—', sort: (l) => l.domain?.name },
    { key: 'as', header: t('colAssigned'), align: 'r', className: 'num', render: (l) => l.seats_used ?? '—', sort: (l) => l.seats_used ?? 0 },
    { key: 'bi', header: t('colBilled'), align: 'r', className: 'num', render: (l) => l.seats_billed ?? '—', sort: (l) => l.seats_billed ?? 0 },
    {
      key: 'd',
      header: t('colDiff'),
      sort: (l) => l.seats_difference ?? 0,
      render: (l) => {
        const d = l.seats_difference ?? 0;
        if (d > 0)
          return (
            <Chip kind="danger" icon="tri">
              {t('unbilled', { n: d })}
            </Chip>
          );
        if (d < 0) return <Chip kind="warn">{t('overbilled', { n: -d })}</Chip>;
        return (
          <Chip kind="ok" icon="check">
            {t('matches')}
          </Chip>
        );
      },
    },
    ...(can('mail.mail_service.update')
      ? [
          {
            key: 'act',
            header: t('colActions'),
            align: 'r' as const,
            render: (l: MailService) => {
              const d = l.seats_difference ?? 0;
              return d ? (
                <BusyButton busy={busy[l.id]} busyText={t('saving')} onClick={() => licFix(l)}>
                  {d > 0 ? t('billDiff') : t('adjustBilling')}
                </BusyButton>
              ) : null;
            },
          },
        ]
      : []),
  ];

  const sslCols: Column<SslCertificate>[] = [
    { key: 'd', header: t('colDomain'), className: 'mono strong', render: (c) => c.common_name || c.domain?.name || '—', sort: (c) => c.common_name || c.domain?.name },
    { key: 'cli', header: t('colCustomer'), render: (c) => customerCell(c.customer), sort: (c) => c.customer?.name },
    { key: 'type', header: t('colType'), className: 'nw', render: (c) => (SSL_KIND_KEY[c.kind] ? t(SSL_KIND_KEY[c.kind]) : c.kind), sort: (c) => c.kind },
    {
      key: 'exp',
      header: t('colExpires'),
      className: 'nw num',
      sort: (c) => c.expires_at ?? '',
      render: (c) => (
        <>
          {fDate(c.expires_at)} {c.days_remaining !== null ? <DayChip n={c.days_remaining} /> : null}
        </>
      ),
    },
    { key: 'auto', header: t('colAutoRenew'), render: (c) => (c.auto_renew ? <Chip kind="ok">{t('yes')}</Chip> : <Chip kind="warn">{t('noManual')}</Chip>), sort: (c) => (c.auto_renew ? 1 : 0) },
    ...(can('mail.ssl_certificate.update')
      ? [
          {
            key: 'act',
            header: t('colActions'),
            align: 'r' as const,
            render: (c: SslCertificate) => (
              <BusyButton busy={busy[c.id]} busyText={t('renewing')} icon="refresh" onClick={() => sslRenew(c)}>
                {c.auto_renew ? t('forceRenew') : t('renewInstall')}
              </BusyButton>
            ),
          },
        ]
      : []),
  ];

  const dash = (n: number | undefined) => (n === undefined ? '—' : n);
  const failed = (r: { error: unknown; reload: () => void }, what: string) =>
    r.error ? (
      <div className="card-b">
        <Note kind="warn" icon="tri" role="alert">
          {t('loadFailed', { what, error: errorText(r.error) })}{' '}
          <button type="button" className="btn sm" onClick={r.reload}>{t('retry')}</button>
        </Note>
      </div>
    ) : null;

  return (
    <>
      <PageHead crumbs={[[t('crumbInfra'), 'infra'], [t('title'), 'correo']]} title={t('title')} sub={t('sub')} />
      {denied ? (
        <EmptyState title={t('noPermTitle')} text={t('noPermText')} icon="lock" />
      ) : (
        <>
          {summary.error ? (
            <div className="card" style={{ marginBottom: 16 }}>
              {failed(summary, t('theSummary'))}
            </div>
          ) : (
            <StatLine
              items={[
                { label: t('statServices'), value: dash(s?.mail.total), to: 'correo', param: filterParam({ tab: 'lic' }) },
                { label: t('statDiff'), value: dash(s?.mail.with_difference), tone: s && s.mail.with_difference ? 'danger' : '', to: 'correo', param: filterParam({ tab: 'lic', dif: '1' }) },
                { label: t('statExpiring'), value: dash(s?.ssl.expiring_30d), tone: 'warn', to: 'correo', param: filterParam({ tab: 'ssl', soon: '1' }) },
              ]}
            />
          )}
          <section className="card">
            <Tabs<Tab>
              label={t('sections')}
              value={tab}
              onChange={setTab}
              tabs={[
                { id: 'lic', label: t('tabLic'), count: s?.mail.total },
                { id: 'ssl', label: t('tabSsl'), count: s?.ssl.total },
              ]}
            />
            <div role="tabpanel" aria-label={tab === 'lic' ? t('tabLic') : t('tabSsl')}>
              {tab === 'lic' ? (
                <>
                  <div className="toolbar" style={{ padding: '8px 16px' }}>
                    <label className="check">
                      <input type="checkbox" checked={difOnly} onChange={(e) => { setDifOnly(e.target.checked); setLicCursor(null); }} />
                      {t('onlyDiff')}
                    </label>
                  </div>
                  {failed(lic, t('theLicenses')) ??
                    (!lic.data && lic.loading ? (
                      <div className="card-b">{t('loadingLicenses')}</div>
                    ) : (
                      <>
                        <DataTable key="lic" columns={licCols} rows={lic.data?.data ?? []} rowKey={(l) => l.id} empty={<NoRows />} />
                        <Pager loading={lic.loading} prev={lic.data?.meta.prev_cursor} next={lic.data?.meta.next_cursor} onPage={setLicCursor} />
                      </>
                    ))}
                </>
              ) : (
                <>
                  <div className="toolbar" style={{ padding: '8px 16px' }}>
                    <label className="check">
                      <input type="checkbox" checked={soonOnly} onChange={(e) => { setSoonOnly(e.target.checked); setSslCursor(null); }} />
                      {t('expiring30')}
                    </label>
                  </div>
                  {failed(ssl, t('theCerts')) ??
                    (!ssl.data && ssl.loading ? (
                      <div className="card-b">{t('loadingCerts')}</div>
                    ) : (
                      <>
                        <DataTable key="ssl" columns={sslCols} rows={ssl.data?.data ?? []} rowKey={(c) => c.id} defaultSort={{ key: 'exp', dir: 1 }} empty={<NoRows />} />
                        <Pager loading={ssl.loading} prev={ssl.data?.meta.prev_cursor} next={ssl.data?.meta.next_cursor} onPage={setSslCursor} />
                      </>
                    ))}
                </>
              )}
            </div>
          </section>
        </>
      )}
    </>
  );
}
