/**
 * Tabla de dominios compartida por «Dominios» y la ficha 360 (domTable del prototipo l.1806),
 * con las acciones autoRen y renewDom.
 */
import { useState } from 'react';
import { useTranslation } from 'react-i18next';
import i18n from '../../../i18n';
import { isProblem, type Domain as ApiDomain } from '@hub/api';
import { useApp } from '../../../app/context';
import { Modal } from '../../../components/Modal';
import { ClientLink, Chip, DayChip, Switch } from '../../../components/ui';
import { href } from '../../../app/routeMeta';
import { domainsApi, fDay as fDate, holderLabel } from '../dominios/shared';
import { errorText, useCan } from '../clientes/shared';
import { Icon } from '../../../components/Icon';
import { addD, diffD, fD, TODAY } from '../../../data';
import type { Domain } from '../../../data';

// Textos propios de la vista, co-ubicados en su espacio de nombres.
const NS = 'op-dom-table';
i18n.addResourceBundle('es', NS, {
  autoOn: 'Renovación automática activada',
  autoOff: 'Renovación automática desactivada',
  renewDomain: 'Renovar dominio',
  renewWord: 'Renovar',
  renewOneYear: ' por 1 año en {{reg}}. Nueva fecha real: ',
  commercialSep: ' · comercial: ',
  renew: 'Renovar',
  renewed: 'Dominio renovado',
  expiresOn: '{{name}} · vence {{date}}',
  colDomain: 'Dominio',
  colCustomer: 'Cliente',
  colRegistrar: 'Registrador',
  colExpiresReal: 'Vence (real)',
  colExpiresCom: 'Vence (comercial)',
  colHolder: 'Titular',
  colAutoRenew: 'Renov. automática',
  colDaysLeft: 'Días restantes',
  colActions: 'Acciones',
  comDateTip: 'Fecha que se comunica al cliente (15 días antes de la real)',
  comDateTipService: 'Fecha que se comunica al cliente (del servicio asociado)',
  autoRenewOf: 'Renovación automática de {{name}}',
  conflictTitle: 'Dominio modificado por otra persona',
  conflictText: 'Se recargó la lista con los datos actuales; vuelva a intentarlo.',
  autoFailed: 'No se pudo cambiar la renovación automática',
  renewFailed: 'No se pudo renovar el dominio',
  renewedAtRegistrar: 'Dominio renovado en el registrador',
  dateRecorded: 'Fecha registrada',
  recordRenewal: 'Registrar renovación',
  cancel: 'Cancelar',
  processing: 'Procesando…',
  buyRenewal: 'Comprar renovación',
  saveDate: 'Ya lo renové, guardar fecha',
  currentExpiry: 'Vence actualmente el ',
  buyIn: 'Se comprará la renovación en ',
  theRegistrar: 'el registrador',
  buyWarn: ' con el saldo de esa cuenta. No se puede deshacer.',
  notConnected: 'Este dominio no está conectado a un registrador.',
  renewFirst: ' Renuévelo primero en su registrador; aquí solo se guarda la nueva fecha.',
  years: 'Años',
  view: 'Ver',
});
i18n.addResourceBundle('en', NS, {
  autoOn: 'Auto-renewal enabled',
  autoOff: 'Auto-renewal disabled',
  renewDomain: 'Renew domain',
  renewWord: 'Renew',
  renewOneYear: ' for 1 year at {{reg}}. New actual date: ',
  commercialSep: ' · commercial: ',
  renew: 'Renew',
  renewed: 'Domain renewed',
  expiresOn: '{{name}} · expires {{date}}',
  colDomain: 'Domain',
  colCustomer: 'Customer',
  colRegistrar: 'Registrar',
  colExpiresReal: 'Expires (actual)',
  colExpiresCom: 'Expires (commercial)',
  colHolder: 'Holder',
  colAutoRenew: 'Auto-renewal',
  colDaysLeft: 'Days left',
  colActions: 'Actions',
  comDateTip: 'Date communicated to the customer (15 days before the actual one)',
  comDateTipService: 'Date communicated to the customer (from the linked service)',
  autoRenewOf: 'Auto-renewal for {{name}}',
  conflictTitle: 'Domain changed by someone else',
  conflictText: 'The list was reloaded with current data; please try again.',
  autoFailed: 'Could not change auto-renewal',
  renewFailed: 'Could not renew the domain',
  renewedAtRegistrar: 'Domain renewed at the registrar',
  dateRecorded: 'Date recorded',
  recordRenewal: 'Record renewal',
  cancel: 'Cancel',
  processing: 'Processing…',
  buyRenewal: 'Buy renewal',
  saveDate: 'I already renewed it, save date',
  currentExpiry: 'Currently expires on ',
  buyIn: 'The renewal will be bought from ',
  theRegistrar: 'the registrar',
  buyWarn: ' using that account\'s balance. This cannot be undone.',
  notConnected: 'This domain is not connected to a registrar.',
  renewFirst: ' Renew it at its registrar first; only the new date is saved here.',
  years: 'Years',
  view: 'View',
});

export function useDomainActions() {
  const { dialogs, toast, refresh } = useApp();
  const { t } = useTranslation(NS);
  const toggleAuto = (d: Domain) => {
    d.auto = !d.auto;
    toast(d.auto ? t('autoOn') : t('autoOff'), d.d, 'info');
    refresh();
  };
  const renew = (d: Domain) => {
    dialogs.confirm({
      title: t('renewDomain'),
      body: (
        <p style={{ margin: 0 }}>
          {t('renewWord')} <b className="mono">{d.d}</b>{t('renewOneYear', { reg: d.reg })}<b>{fD(addD(d.real, 365))}</b>{t('commercialSep')}<b>{fD(addD(d.com, 365))}</b>.
        </p>
      ),
      okLabel: t('renew'),
      onOk: () => {
        d.real = addD(d.real, 365);
        d.com = addD(d.com, 365);
        toast(t('renewed'), t('expiresOn', { name: d.d, date: fD(d.real) }));
        refresh();
      },
    });
  };
  return { toggleAuto, renew };
}

export function MockDomTable({ list, compact }: { list: Domain[]; compact?: boolean }) {
  const { toggleAuto, renew } = useDomainActions();
  const { t } = useTranslation(NS);
  return (
    <div className="tw">
      <table className="t">
        <thead>
          <tr>
            <th>{t('colDomain')}</th>
            {compact ? null : <th>{t('colCustomer')}</th>}
            <th>{t('colRegistrar')}</th>
            <th>{t('colExpiresReal')}</th>
            <th>{t('colExpiresCom')}</th>
            <th>{t('colHolder')}</th>
            <th>{t('colAutoRenew')}</th>
            <th>{t('colDaysLeft')}</th>
            <th className="r">{t('colActions')}</th>
          </tr>
        </thead>
        <tbody>
          {list.map((d) => (
            <tr key={d.id}>
              <td className="mono strong nw">{d.d}</td>
              {compact ? null : (
                <td>
                  <ClientLink cid={d.cid} />
                </td>
              )}
              <td className="nw">{d.reg}</td>
              <td className="num nw">{fD(d.real)}</td>
              <td className="num nw">
                <span title={t('comDateTip')}>{fD(d.com)}</span>
              </td>
              <td>
                <Chip kind={d.tit === 'Empresa' ? 'info' : 'outline'} icon={d.tit === 'Empresa' ? 'building' : 'user'}>
                  {d.tit}
                </Chip>
              </td>
              <td>
                <Switch checked={d.auto} onChange={() => toggleAuto(d)} label={t('autoRenewOf', { name: d.d })} />
              </td>
              <td>
                <DayChip n={diffD(d.real, TODAY)} />
              </td>
              <td className="r">
                <button type="button" className="btn sm" onClick={() => renew(d)}>
                  <Icon name="refresh" size="sm" />
                  {t('renew')}
                </button>
              </td>
            </tr>
          ))}
        </tbody>
      </table>
    </div>
  );
}

/* ---------- Tabla con filas reales (M-DOM) ---------- */

/** Acciones de fila reales: renovar (POST renew) y renovación automática (PATCH). */
export function useDomainRowActions(onChanged: (d: ApiDomain) => void, onConflict: () => void) {
  const { toast } = useApp();
  const { t } = useTranslation(NS);
  const [renewing, setRenewing] = useState<ApiDomain | null>(null);
  const [busy, setBusy] = useState<string | null>(null);

  const handle = (e: unknown, title: string) => {
    if (isProblem(e) && e.code === 'version_conflict') {
      onConflict();
      toast(t('conflictTitle'), t('conflictText'), 'info');
    } else toast(title, errorText(e), 'err');
  };

  const toggleAuto = async (d: ApiDomain) => {
    setBusy(d.id);
    try {
      const u = await domainsApi.update(d.id, d.version, { auto_renew: !d.auto_renew });
      toast(u.auto_renew ? t('autoOn') : t('autoOff'), u.name, 'info');
      onChanged(u);
    } catch (e) {
      handle(e, t('autoFailed'));
    } finally {
      setBusy(null);
    }
  };

  const renewDialog = renewing ? (
    <RenewDialog
      domain={renewing}
      onClose={() => setRenewing(null)}
      onDone={(u) => {
        setRenewing(null);
        onChanged(u);
      }}
      onError={(e) => {
        setRenewing(null);
        handle(e, t('renewFailed'));
      }}
    />
  ) : null;
  return { toggleAuto, renew: setRenewing, busy, renewDialog };
}

function RenewDialog({ domain, onClose, onDone, onError }: { domain: ApiDomain; onClose: () => void; onDone: (d: ApiDomain) => void; onError: (e: unknown) => void }) {
  const { toast } = useApp();
  const { t } = useTranslation(NS);
  const [years, setYears] = useState('1');
  const [busy, setBusy] = useState(false);
  const byApi = domain.registrar?.api === true;
  const submit = async () => {
    setBusy(true);
    try {
      const { domain: u, mode } = await domainsApi.renew(domain.id, Number(years), domain.version);
      toast(mode === 'registrar' ? t('renewedAtRegistrar') : t('dateRecorded'), t('expiresOn', { name: u.name, date: fDate(u.registry_expires_at) }));
      onDone(u);
    } catch (e) {
      onError(e);
    } finally {
      setBusy(false);
    }
  };
  return (
    <Modal
      open
      onClose={onClose}
      title={byApi ? t('renewDomain') : t('recordRenewal')}
      sub={domain.name}
      footer={
        <>
          <button type="button" className="btn" onClick={onClose}>{t('cancel')}</button>
          <button type="button" className="btn primary" disabled={busy} onClick={() => void submit()}>{busy ? t('processing') : byApi ? t('buyRenewal') : t('saveDate')}</button>
        </>
      }
    >
      <p style={{ marginTop: 0 }}>{t('currentExpiry')}<b>{fDate(domain.registry_expires_at)}</b>.</p>
      {byApi
        ? <p>{t('buyIn')}<b>{domain.registrar?.name ?? t('theRegistrar')}</b>{t('buyWarn')}</p>
        : <p><b>{t('notConnected')}</b>{t('renewFirst')}</p>}
      <label className="field">{t('years')}<select className="select" value={years} onChange={(e) => setYears(e.target.value)}>{['1', '2', '3', '5'].map((y) => <option key={y} value={y}>{y}</option>)}</select></label>
    </Modal>
  );
}

export function DomTable({ list, compact, onOpen, onChanged, onConflict }: { list: ApiDomain[]; compact?: boolean; onOpen: (d: ApiDomain) => void; onChanged: (d: ApiDomain) => void; onConflict: () => void }) {
  const can = useCan();
  const { t } = useTranslation(NS);
  const canUpdate = can('domains.domain.update');
  const { toggleAuto, renew, busy, renewDialog } = useDomainRowActions(onChanged, onConflict);
  return (
    <div className="tw">
      <table className="t">
        <thead>
          <tr>
            <th>{t('colDomain')}</th>
            {compact ? null : <th>{t('colCustomer')}</th>}
            <th>{t('colRegistrar')}</th>
            <th>{t('colExpiresReal')}</th>
            <th>{t('colExpiresCom')}</th>
            <th>{t('colHolder')}</th>
            <th>{t('colAutoRenew')}</th>
            <th>{t('colDaysLeft')}</th>
            <th className="r">{t('colActions')}</th>
          </tr>
        </thead>
        <tbody>
          {list.map((d) => (
            <tr key={d.id}>
              <td className="nw">
                <button type="button" className="rowlink mono strong" style={{ background: 'none', border: 0, padding: 0, cursor: 'pointer', textAlign: 'left' }} onClick={() => onOpen(d)}>{d.name}</button>
              </td>
              {compact ? null : <td>{d.customer ? <a className="rowlink" href={href('cliente', d.customer.id)}>{d.customer.name}</a> : '—'}</td>}
              <td className="nw" title={d.registrar?.account_label}>
                {d.registrar ? <>{d.registrar.name}<div className="sub">{d.registrar.account_label}</div></> : '—'}
              </td>
              <td className="num nw">{fDate(d.registry_expires_at)}</td>
              <td className="num nw">
                <span title={t('comDateTipService')}>{fDate(d.commercial_due_date)}</span>
              </td>
              <td>
                <Chip kind={d.holder === 'company' ? 'info' : 'outline'} icon={d.holder === 'company' ? 'building' : 'user'}>{holderLabel()[d.holder]}</Chip>
              </td>
              <td>
                <Switch checked={d.auto_renew} disabled={!canUpdate || busy === d.id} onChange={() => void toggleAuto(d)} label={t('autoRenewOf', { name: d.name })} />
              </td>
              <td>{d.days_remaining === null ? '—' : <DayChip n={d.days_remaining} />}</td>
              <td>
                <div className="acts">
                  <button type="button" className="btn sm" onClick={() => onOpen(d)}>{t('view')}</button>
                  {canUpdate ? <button type="button" className="btn sm" onClick={() => renew(d)}><Icon name="refresh" size="sm" />{t('renew')}</button> : null}
                </div>
              </td>
            </tr>
          ))}
        </tbody>
      </table>
      {renewDialog}
    </div>
  );
}
