/**
 * Detalle de un dominio (panel lateral) con contactos editables por rol
 * (registrant / admin / tech / billing) contra la API real de M-DOM.
 */
import { Trans, useTranslation } from 'react-i18next';
import i18n from '../../../i18n';
import { useState, type FormEvent } from 'react';
import { DOMAIN_CONTACT_ROLES, isProblem, type Domain, type DomainContact, type DomainContactInput, type DomainContactRole, type DomainHolder, type DomainStatus, type DomainUpdateInput } from '@hub/api';
import { useApp } from '../../../app/context';
import { hub } from '../../../auth/client';
import { Modal, Sheet } from '../../../components/Modal';
import { Chip, DayChip, Kv, Note } from '../../../components/ui';
import { countryOptions, errorText, fDateTime, fieldErrors, useCan, useLoad } from '../clientes/shared';
import { CustomerField, RegistrarField } from './DomainFields';
import { contactRoleLabel, domainStatusLabel, domainsApi, fDay, holderLabel, useRegistrarAccounts } from './shared';

const NS = 'domain-detail';
i18n.addResourceBundle('es', NS, {
  yes: 'Sí',
  no: 'No',
  deleteDomain: 'Eliminar dominio',
  deleteDomainBody: '¿Eliminar el dominio <b>{{name}}</b>? Esta acción no se puede deshacer.',
  delete: 'Eliminar',
  edit: 'Editar',
  domainDeleted: 'Dominio eliminado',
  domainDeleteFailed: 'No se pudo eliminar el dominio',
  domain: 'Dominio',
  subtitle: '{{status}} · Titular: {{holder}}',
  loadFailed: 'No se pudo cargar el dominio:',
  retry: 'Reintentar',
  loadingDomain: 'Cargando dominio…',
  registrar: 'Registrador',
  customer: 'Cliente',
  service: 'Servicio',
  registered: 'Registrado',
  expiresReal: 'Vence (real)',
  expiresCommercial: 'Vence (comercial)',
  daysLeft: 'Días restantes',
  autoRenew: 'Renovación automática',
  transferLock: 'Bloqueo de transferencia',
  whoisPrivacy: 'Privacidad WHOIS',
  lastSync: 'Última sincronización',
  mail_other: 'Otro',
  mailStatus_active: 'Activo',
  mailStatus_suspended: 'Suspendido',
  mailStatus_pending: 'Pendiente',
  mailStatus_cancelled: 'Cancelado',
  mailStatus_canceled: 'Cancelado',
  ssl_valid: 'Válido',
  ssl_expiring: 'Por vencer',
  ssl_expired: 'Vencido',
  ssl_revoked: 'Revocado',
  ssl_unknown: 'Desconocido',
  mail: 'Correos',
  loading: 'Cargando…',
  noMail: 'Sin servicios de correo para este dominio.',
  mailboxes_one: '{{count}} buzón',
  mailboxes_other: '{{count}} buzones',
  mailboxesUnknown: 'Buzones: —',
  inUse: '· {{n}} en uso',
  renews: 'Renueva {{date}}',
  sslTitle: 'Certificados SSL',
  noSsl: 'Sin certificados SSL para este dominio.',
  wildcard: 'comodín',
  noIssuer: 'Emisor —',
  names: '· {{n}} nombres',
  expires: 'Vence {{date}}',
  maxNs: 'Máximo {{max}} nameservers.',
  domainUpdated: 'Dominio actualizado',
  domainConflict: 'Dominio modificado por otra persona',
  reloaded: 'Se recargó el detalle; vuelva a intentarlo.',
  checkFields: 'Revise los campos marcados.',
  editDomain: 'Editar dominio',
  holder: 'Titular',
  holderCustomer: 'Cliente',
  holderCompany: 'Empresa',
  status: 'Estado',
  nameserversLabel: 'Nameservers (uno por línea, máx. {{max}})',
  cancel: 'Cancelar',
  saving: 'Guardando…',
  save: 'Guardar',
  deleteContact: 'Eliminar contacto',
  deleteContactBody: '¿Eliminar el contacto {{role}} <b>{{name}}</b>? Esta acción no se puede deshacer.',
  contactDeleted: 'Contacto eliminado',
  contactDeleteFailed: 'No se pudo eliminar el contacto',
  contacts: 'Contactos',
  add: 'Agregar',
  synced: 'Sincronizado con el registrador',
  noContact: 'Sin contacto registrado.',
  completeNameEmail: 'Complete el nombre y el correo.',
  contactUpdated: 'Contacto actualizado',
  contactAdded: 'Contacto agregado',
  contactConflict: 'Contacto modificado por otra persona',
  editContact: 'Editar contacto',
  addContact: 'Agregar contacto',
  role: 'Rol',
  nameReq: 'Nombre*',
  emailReq: 'Correo*',
  phone: 'Teléfono',
  company: 'Empresa',
  address: 'Dirección',
  address2: 'Dirección (línea 2)',
  city: 'Ciudad',
  region: 'Región / estado',
  postal: 'Código postal',
  country: 'País',
});
i18n.addResourceBundle('en', NS, {
  yes: 'Yes',
  no: 'No',
  deleteDomain: 'Delete domain',
  deleteDomainBody: 'Delete the domain <b>{{name}}</b>? This action cannot be undone.',
  delete: 'Delete',
  edit: 'Edit',
  domainDeleted: 'Domain deleted',
  domainDeleteFailed: 'Could not delete the domain',
  domain: 'Domain',
  subtitle: '{{status}} · Holder: {{holder}}',
  loadFailed: 'Could not load the domain:',
  retry: 'Retry',
  loadingDomain: 'Loading domain…',
  registrar: 'Registrar',
  customer: 'Customer',
  service: 'Service',
  registered: 'Registered',
  expiresReal: 'Expires (registry)',
  expiresCommercial: 'Expires (commercial)',
  daysLeft: 'Days remaining',
  autoRenew: 'Auto-renewal',
  transferLock: 'Transfer lock',
  whoisPrivacy: 'WHOIS privacy',
  lastSync: 'Last synced',
  mail_other: 'Other',
  mailStatus_active: 'Active',
  mailStatus_suspended: 'Suspended',
  mailStatus_pending: 'Pending',
  mailStatus_cancelled: 'Cancelled',
  mailStatus_canceled: 'Cancelled',
  ssl_valid: 'Valid',
  ssl_expiring: 'Expiring soon',
  ssl_expired: 'Expired',
  ssl_revoked: 'Revoked',
  ssl_unknown: 'Unknown',
  mail: 'Email',
  loading: 'Loading…',
  noMail: 'No email services for this domain.',
  mailboxes_one: '{{count}} mailbox',
  mailboxes_other: '{{count}} mailboxes',
  mailboxesUnknown: 'Mailboxes: —',
  inUse: '· {{n}} in use',
  renews: 'Renews {{date}}',
  sslTitle: 'SSL certificates',
  noSsl: 'No SSL certificates for this domain.',
  wildcard: 'wildcard',
  noIssuer: 'Issuer —',
  names: '· {{n}} names',
  expires: 'Expires {{date}}',
  maxNs: 'Maximum {{max}} nameservers.',
  domainUpdated: 'Domain updated',
  domainConflict: 'Domain modified by someone else',
  reloaded: 'The details were reloaded; please try again.',
  checkFields: 'Check the highlighted fields.',
  editDomain: 'Edit domain',
  holder: 'Holder',
  holderCustomer: 'Customer',
  holderCompany: 'Company',
  status: 'Status',
  nameserversLabel: 'Nameservers (one per line, max. {{max}})',
  cancel: 'Cancel',
  saving: 'Saving…',
  save: 'Save',
  deleteContact: 'Delete contact',
  deleteContactBody: 'Delete the {{role}} contact <b>{{name}}</b>? This action cannot be undone.',
  contactDeleted: 'Contact deleted',
  contactDeleteFailed: 'Could not delete the contact',
  contacts: 'Contacts',
  add: 'Add',
  synced: 'Synced with the registrar',
  noContact: 'No contact registered.',
  completeNameEmail: 'Enter the name and email.',
  contactUpdated: 'Contact updated',
  contactAdded: 'Contact added',
  contactConflict: 'Contact modified by someone else',
  editContact: 'Edit contact',
  addContact: 'Add contact',
  role: 'Role',
  nameReq: 'Name*',
  emailReq: 'Email*',
  phone: 'Phone',
  company: 'Company',
  address: 'Address',
  address2: 'Address (line 2)',
  city: 'City',
  region: 'Region / state',
  postal: 'Postal code',
  country: 'Country',
});

const yn = (b: boolean) => i18n.t(b ? `${NS}:yes` : `${NS}:no`);

const MAX_NS = 13;
const STATUSES = Object.keys(domainStatusLabel()) as DomainStatus[];

export function DomainDetail({ id, onClose, onChanged }: { id: string; onClose: () => void; onChanged: () => void }) {
  const { t } = useTranslation(NS);
  const res = useLoad(() => domainsApi.get(id), [id]);
  const { dialogs, toast } = useApp();
  const can = useCan();
  const [editing, setEditing] = useState(false);
  const d = res.data;
  const canUpdate = can('domains.domain.update');
  const canDelete = can('domains.domain.delete');

  const remove = (dom: Domain) =>
    dialogs.confirm({
      title: t('deleteDomain'),
      body: (
        <p style={{ margin: 0 }}>
          <Trans t={t} i18nKey="deleteDomainBody" values={{ name: dom.name }} components={{ b: <b /> }} />
        </p>
      ),
      okLabel: t('delete'),
      danger: true,
      onOk: () => {
        domainsApi.remove(dom.id).then(
          () => {
            toast(t('domainDeleted'), dom.name);
            onChanged();
            onClose();
          },
          (e: unknown) => toast(t('domainDeleteFailed'), errorText(e), 'err'),
        );
      },
    });

  const footer =
    d && (canUpdate || canDelete) ? (
      <>
        {canDelete ? <button type="button" className="btn" onClick={() => remove(d)}>{t('delete')}</button> : null}
        {canUpdate ? <button type="button" className="btn primary" onClick={() => setEditing(true)}>{t('edit')}</button> : null}
      </>
    ) : undefined;

  return (
    <Sheet open onClose={onClose} title={d?.name ?? t('domain')} sub={d ? t('subtitle', { status: domainStatusLabel()[d.status], holder: holderLabel()[d.holder] }) : undefined} footer={footer}>
      {d && editing ? (
        <DomainEditForm
          domain={d}
          onClose={() => setEditing(false)}
          onSaved={() => {
            setEditing(false);
            res.reload();
            onChanged();
          }}
          onConflict={() => {
            res.reload();
            onChanged();
          }}
        />
      ) : null}
      {res.error ? (
        <Note kind="warn" icon="tri" role="alert">
          {t('loadFailed')} {errorText(res.error)}{' '}
          <button type="button" className="btn sm" onClick={res.reload}>{t('retry')}</button>
        </Note>
      ) : !d ? (
        <p className="sub">{t('loadingDomain')}</p>
      ) : (
        <>
          <Kv
            items={[
              [t('registrar'), d.registrar ? `${d.registrar.name} · ${d.registrar.account_label}` : '—'],
              [t('customer'), d.customer ? `${d.customer.name} (${d.customer.code})` : '—'],
              [t('service'), d.service ? `${d.service.label} (${d.service.code})` : '—'],
              [t('registered'), fDay(d.registered_at)],
              [t('expiresReal'), fDay(d.registry_expires_at)],
              [t('expiresCommercial'), fDay(d.commercial_due_date)],
              [t('daysLeft'), d.days_remaining === null ? '—' : String(d.days_remaining)],
              [t('autoRenew'), yn(d.auto_renew)],
              [t('transferLock'), yn(d.lock)],
              ['DNSSEC', yn(d.dnssec)],
              [t('whoisPrivacy'), yn(d.privacy)],
              ['Nameservers', d.nameservers.length ? <span className="mono">{d.nameservers.join(', ')}</span> : '—'],
              [t('lastSync'), fDateTime(d.last_synced_at)],
            ]}
          />
          {d.contacts === undefined ? null : (
            <Contacts
              domain={d}
              contacts={d.contacts}
              reload={() => {
                res.reload();
                onChanged();
              }}
            />
          )}
          <DomainMailSsl domainId={d.id} />
        </>
      )}
    </Sheet>
  );
}

const MAIL_PROVIDER_LABEL: Record<string, string> = { cpanel: 'cPanel', google_workspace: 'Google Workspace', microsoft_365: 'Microsoft 365' };
const SSL_STATUS_CHIP: Record<string, 'ok' | 'warn' | 'danger' | 'outline'> = { valid: 'ok', expiring: 'warn', expired: 'danger', revoked: 'danger', unknown: 'outline' };

/** Correos y certificados SSL asociados al dominio (solo lectura; cada bloque según permiso). */
function DomainMailSsl({ domainId }: { domainId: string }) {
  const { t } = useTranslation(NS);
  const can = useCan();
  const canMail = can('mail.mail_service.view');
  const canSsl = can('mail.ssl_certificate.view');
  const mail = useLoad(() => (canMail ? hub.mail.services.list({ filter: { domain_id: domainId }, size: 50 }) : Promise.resolve(null)), [domainId]);
  const ssl = useLoad(() => (canSsl ? hub.mail.ssl.list({ filter: { domain_id: domainId }, size: 50, sort: 'expires_at' }) : Promise.resolve(null)), [domainId]);
  if (!canMail && !canSsl) return null;
  const mailRows = mail.data?.data ?? [];
  const sslRows = ssl.data?.data ?? [];

  return (
    <>
      {canMail ? (
        <section style={{ marginTop: 20 }}>
          <h3 className="sec" style={{ margin: '0 0 8px' }}>{t('mail')}</h3>
          {mail.loading && !mail.data ? (
            <p className="sub">{t('loading')}</p>
          ) : !mailRows.length ? (
            <p className="sub">{t('noMail')}</p>
          ) : (
            <div style={{ display: 'grid', gap: 8 }}>
              {mailRows.map((m) => (
                <div key={m.id} className="card">
                  <div className="card-b" style={{ display: 'flex', justifyContent: 'space-between', gap: 8, flexWrap: 'wrap' }}>
                    <div>
                      <b>{m.provider_kind === 'other' ? t('mail_other') : MAIL_PROVIDER_LABEL[m.provider_kind] ?? m.provider_kind}</b>{m.plan ? <span className="sub"> · {m.plan}</span> : null}
                      <div className="sub">{m.mailboxes_count != null ? t('mailboxes', { count: m.mailboxes_count }) : t('mailboxesUnknown')}{m.seats_used != null ? ` ${t('inUse', { n: m.seats_used })}` : ''}</div>
                    </div>
                    <div style={{ textAlign: 'right' }}>
                      <Chip kind={m.status === 'active' ? 'ok' : 'warn'}>{t(`mailStatus_${m.status}`, { defaultValue: m.status })}</Chip>
                      {m.renewal_date ? <div className="sub">{t('renews', { date: fDay(m.renewal_date) })} {m.days_to_renewal != null ? <DayChip n={m.days_to_renewal} /> : null}</div> : null}
                    </div>
                  </div>
                </div>
              ))}
            </div>
          )}
        </section>
      ) : null}
      {canSsl ? (
        <section style={{ marginTop: 20 }}>
          <h3 className="sec" style={{ margin: '0 0 8px' }}>{t('sslTitle')}</h3>
          {ssl.loading && !ssl.data ? (
            <p className="sub">{t('loading')}</p>
          ) : !sslRows.length ? (
            <p className="sub">{t('noSsl')}</p>
          ) : (
            <div style={{ display: 'grid', gap: 8 }}>
              {sslRows.map((c) => (
                <div key={c.id} className="card">
                  <div className="card-b" style={{ display: 'flex', justifyContent: 'space-between', gap: 8, flexWrap: 'wrap' }}>
                    <div>
                      <b className="mono">{c.common_name}</b> {c.is_wildcard ? <Chip kind="outline">{t('wildcard')}</Chip> : null}
                      <div className="sub">{c.issuer ?? t('noIssuer')}{c.covered_names.length > 1 ? ` ${t('names', { n: c.covered_names.length })}` : ''}</div>
                    </div>
                    <div style={{ textAlign: 'right' }}>
                      <Chip kind={SSL_STATUS_CHIP[c.status] ?? 'outline'}>{t(`ssl_${c.status}`, { defaultValue: c.status })}</Chip>
                      {c.expires_at ? <div className="sub">{t('expires', { date: fDay(c.expires_at) })} {c.days_remaining != null ? <DayChip n={c.days_remaining} /> : null}</div> : null}
                    </div>
                  </div>
                </div>
              ))}
            </div>
          )}
        </section>
      ) : null}
    </>
  );
}

function DomainEditForm({ domain, onClose, onSaved, onConflict }: { domain: Domain; onClose: () => void; onSaved: () => void; onConflict: () => void }) {
  const { t } = useTranslation(NS);
  const { toast } = useApp();
  const registrars = useRegistrarAccounts();
  const [holder, setHolder] = useState<DomainHolder>(domain.holder);
  const [customer, setCustomer] = useState(domain.customer_id ?? '');
  const [account, setAccount] = useState(domain.provider_account_id ?? '');
  const [registered, setRegistered] = useState(domain.registered_at?.slice(0, 10) ?? '');
  const [expires, setExpires] = useState(domain.registry_expires_at?.slice(0, 10) ?? '');
  const [auto, setAuto] = useState(domain.auto_renew);
  const [lock, setLock] = useState(domain.lock);
  const [dnssec, setDnssec] = useState(domain.dnssec);
  const [privacy, setPrivacy] = useState(domain.privacy);
  const [ns, setNs] = useState(domain.nameservers.join('\n'));
  const [status, setStatus] = useState<DomainStatus>(domain.status);
  const [busy, setBusy] = useState(false);
  const [message, setMessage] = useState('');
  const [errs, setErrs] = useState<Record<string, string>>({});

  const submit = async (ev: FormEvent) => {
    ev.preventDefault();
    setMessage('');
    setErrs({});
    const nameservers = ns.split(/[\s,]+/).map((s) => s.trim().toLowerCase()).filter(Boolean);
    if (nameservers.length > MAX_NS) {
      setErrs({ nameservers: t('maxNs', { max: MAX_NS }) });
      return;
    }
    const input: DomainUpdateInput = {
      holder,
      customer_id: customer || null,
      provider_account_id: account || null,
      registered_at: registered || null,
      registry_expires_at: expires || null,
      auto_renew: auto,
      lock,
      dnssec,
      privacy,
      nameservers,
      status,
    };
    setBusy(true);
    try {
      await domainsApi.update(domain.id, domain.version, input);
      toast(t('domainUpdated'), domain.name);
      onSaved();
    } catch (e) {
      if (isProblem(e) && e.code === 'version_conflict') {
        toast(t('domainConflict'), t('reloaded'), 'info');
        onConflict();
        onClose();
      } else {
        setErrs(fieldErrors(e));
        setMessage(isProblem(e) && e.status === 422 ? t('checkFields') : errorText(e));
      }
    } finally {
      setBusy(false);
    }
  };

  const err = (k: string) => (errs[k] ? <span className="err" role="alert">{errs[k]}</span> : null);
  return (
    <Modal open wide onClose={onClose} title={t('editDomain')} sub={domain.name} bare>
      <form className="modal-b" onSubmit={(e) => void submit(e)}>
        <div className="form-grid">
          <label className="field">{t('holder')}
            <select className="select" value={holder} onChange={(e) => setHolder(e.target.value as DomainHolder)}>
              <option value="customer">{t('holderCustomer')}</option>
              <option value="company">{t('holderCompany')}</option>
            </select>
            {err('holder')}
          </label>
          <label className="field">{t('status')}
            <select className="select" value={status} onChange={(e) => setStatus(e.target.value as DomainStatus)}>
              {STATUSES.map((s) => <option key={s} value={s}>{domainStatusLabel()[s]}</option>)}
            </select>
            {err('status')}
          </label>
          <CustomerField value={customer} onChange={setCustomer} error={err('customer_id')} />
          <RegistrarField value={account} onChange={setAccount} registrars={registrars} error={err('provider_account_id')} />
          <label className="field">{t('registered')}<input className="input" type="date" value={registered} onChange={(e) => setRegistered(e.target.value)} />{err('registered_at')}</label>
          <label className="field">{t('expiresReal')}<input className="input" type="date" value={expires} onChange={(e) => setExpires(e.target.value)} />{err('registry_expires_at')}</label>
          <label className="field full">{t('nameserversLabel', { max: MAX_NS })}
            <textarea className="input mono" rows={4} value={ns} onChange={(e) => setNs(e.target.value)} />
            {err('nameservers')}
          </label>
          <div className="field full" style={{ display: 'flex', gap: 16, flexWrap: 'wrap' }}>
            <label className="check"><input type="checkbox" checked={auto} onChange={(e) => setAuto(e.target.checked)} /> {t('autoRenew')}</label>
            <label className="check"><input type="checkbox" checked={lock} onChange={(e) => setLock(e.target.checked)} /> {t('transferLock')}</label>
            <label className="check"><input type="checkbox" checked={dnssec} onChange={(e) => setDnssec(e.target.checked)} /> DNSSEC</label>
            <label className="check"><input type="checkbox" checked={privacy} onChange={(e) => setPrivacy(e.target.checked)} /> {t('whoisPrivacy')}</label>
          </div>
        </div>
        <div className="err" role="alert">{message}</div>
        <div className="modal-f">
          <button type="button" className="btn" onClick={onClose}>{t('cancel')}</button>
          <button type="submit" className="btn primary" disabled={busy}>{busy ? t('saving') : t('save')}</button>
        </div>
      </form>
    </Modal>
  );
}

function addressText(c: DomainContact): string {
  const a = c.address;
  return [a.line1, a.line2, a.city, a.state, a.postal_code, a.country].filter(Boolean).join(', ');
}

function Contacts({ domain, contacts, reload }: { domain: Domain; contacts: DomainContact[]; reload: () => void }) {
  const { t } = useTranslation(NS);
  const { dialogs, toast } = useApp();
  const can = useCan();
  const canEdit = can('domains.domain_contact.update');
  const [form, setForm] = useState<{ contact: DomainContact | null; role: DomainContactRole } | null>(null);

  const remove = (c: DomainContact) =>
    dialogs.confirm({
      title: t('deleteContact'),
      body: (
        <p style={{ margin: 0 }}>
          <Trans t={t} i18nKey="deleteContactBody" values={{ role: contactRoleLabel()[c.role].toLowerCase(), name: c.name }} components={{ b: <b /> }} />
        </p>
      ),
      okLabel: t('delete'),
      danger: true,
      onOk: () => {
        domainsApi.removeContact(domain.id, c.id).then(
          () => {
            toast(t('contactDeleted'), c.name);
            reload();
          },
          (e: unknown) => toast(t('contactDeleteFailed'), errorText(e), 'err'),
        );
      },
    });

  return (
    <section style={{ marginTop: 20 }}>
      <h3 className="sec" style={{ margin: '0 0 8px' }}>{t('contacts')}</h3>
      <div style={{ display: 'grid', gap: 10 }}>
        {DOMAIN_CONTACT_ROLES.map((role) => {
          const list = contacts.filter((c) => c.role === role);
          return (
            <div key={role} className="card">
              <div className="card-b" style={{ display: 'grid', gap: 8 }}>
                <div style={{ display: 'flex', justifyContent: 'space-between', alignItems: 'center', gap: 8 }}>
                  <b>{contactRoleLabel()[role]}</b>
                  {canEdit && !list.length ? <button type="button" className="btn sm" onClick={() => setForm({ contact: null, role })}>{t('add')}</button> : null}
                </div>
                {list.length ? (
                  list.map((c) => (
                    <div key={c.id} style={{ display: 'grid', gap: 2 }}>
                      <div>{c.name}{c.company ? <span className="sub"> · {c.company}</span> : null}</div>
                      <div className="sub">{c.email}{c.phone ? ` · ${c.phone}` : ''}</div>
                      {addressText(c) ? <div className="sub">{addressText(c)}</div> : null}
                      {c.synced_at ? <div><Chip kind="outline">{t('synced')}</Chip></div> : null}
                      {canEdit ? (
                        <div style={{ display: 'flex', gap: 6, marginTop: 4 }}>
                          <button type="button" className="btn sm" onClick={() => setForm({ contact: c, role: c.role })}>{t('edit')}</button>
                          <button type="button" className="btn sm" onClick={() => remove(c)}>{t('delete')}</button>
                        </div>
                      ) : null}
                    </div>
                  ))
                ) : (
                  <span className="sub">{t('noContact')}</span>
                )}
              </div>
            </div>
          );
        })}
      </div>
      {form ? (
        <ContactForm
          domainId={domain.id}
          contact={form.contact}
          role={form.role}
          onClose={() => setForm(null)}
          onSaved={() => {
            setForm(null);
            reload();
          }}
          onConflict={reload}
        />
      ) : null}
    </section>
  );
}

function ContactForm({ domainId, contact, role: initialRole, onClose, onSaved, onConflict }: { domainId: string; contact: DomainContact | null; role: DomainContactRole; onClose: () => void; onSaved: () => void; onConflict: () => void }) {
  const { t } = useTranslation(NS);
  const { toast } = useApp();
  const a = contact?.address ?? {};
  const [role, setRole] = useState<DomainContactRole>(initialRole);
  const [name, setName] = useState(contact?.name ?? '');
  const [company, setCompany] = useState(contact?.company ?? '');
  const [email, setEmail] = useState(contact?.email ?? '');
  const [phone, setPhone] = useState(contact?.phone ?? '');
  const [line1, setLine1] = useState(a.line1 ?? '');
  const [line2, setLine2] = useState(a.line2 ?? '');
  const [city, setCity] = useState(a.city ?? '');
  const [state, setState] = useState(a.state ?? '');
  const [postal, setPostal] = useState(a.postal_code ?? '');
  const [country, setCountry] = useState(a.country ?? '');
  const [busy, setBusy] = useState(false);
  const [message, setMessage] = useState('');
  const [errs, setErrs] = useState<Record<string, string>>({});
  const nn = (v: string) => (v.trim() ? v.trim() : null);

  const submit = async (ev: FormEvent) => {
    ev.preventDefault();
    setMessage('');
    setErrs({});
    if (!name.trim() || !email.trim()) {
      setMessage(t('completeNameEmail'));
      return;
    }
    const input: DomainContactInput = {
      role,
      name: name.trim(),
      email: email.trim(),
      company: nn(company),
      phone: nn(phone),
      address: { line1: nn(line1), line2: nn(line2), city: nn(city), state: nn(state), postal_code: nn(postal), country: country ? country.trim().toUpperCase() : null },
    };
    setBusy(true);
    try {
      if (contact) await domainsApi.updateContact(domainId, contact.id, contact.version, input);
      else await domainsApi.createContact(domainId, input);
      toast(contact ? t('contactUpdated') : t('contactAdded'), input.name);
      onSaved();
    } catch (e) {
      if (isProblem(e) && e.code === 'version_conflict') {
        toast(t('contactConflict'), t('reloaded'), 'info');
        onConflict();
        onClose();
      } else {
        setErrs(fieldErrors(e));
        setMessage(isProblem(e) && e.status === 422 ? t('checkFields') : errorText(e));
      }
    } finally {
      setBusy(false);
    }
  };

  const err = (k: string) => (errs[k] ? <span className="err" role="alert">{errs[k]}</span> : null);
  return (
    <Modal open wide onClose={onClose} title={contact ? t('editContact') : t('addContact')} sub={contactRoleLabel()[role]} bare>
      <form className="modal-b" onSubmit={(e) => void submit(e)}>
        <div className="form-grid">
          <label className="field">{t('role')}
            <select className="select" value={role} onChange={(e) => setRole(e.target.value as DomainContactRole)}>
              {DOMAIN_CONTACT_ROLES.map((r) => <option key={r} value={r}>{contactRoleLabel()[r]}</option>)}
            </select>
            {err('role')}
          </label>
          <label className="field">{t('nameReq')}<input className="input" required value={name} onChange={(e) => setName(e.target.value)} />{err('name')}</label>
          <label className="field">{t('emailReq')}<input className="input" type="email" required value={email} onChange={(e) => setEmail(e.target.value)} />{err('email')}</label>
          <label className="field">{t('phone')}<input className="input" value={phone} onChange={(e) => setPhone(e.target.value)} />{err('phone')}</label>
          <label className="field full">{t('company')}<input className="input" value={company} onChange={(e) => setCompany(e.target.value)} />{err('company')}</label>
          <label className="field full">{t('address')}<input className="input" value={line1} onChange={(e) => setLine1(e.target.value)} />{err('address.line1')}</label>
          <label className="field full">{t('address2')}<input className="input" value={line2} onChange={(e) => setLine2(e.target.value)} />{err('address.line2')}</label>
          <label className="field">{t('city')}<input className="input" value={city} onChange={(e) => setCity(e.target.value)} />{err('address.city')}</label>
          <label className="field">{t('region')}<input className="input" value={state} onChange={(e) => setState(e.target.value)} />{err('address.state')}</label>
          <label className="field">{t('postal')}<input className="input" value={postal} onChange={(e) => setPostal(e.target.value)} />{err('address.postal_code')}</label>
          <label className="field">{t('country')}
            <select className="select" value={country} onChange={(e) => setCountry(e.target.value)}>
              <option value="">—</option>
              {countryOptions().map(([c, n]) => <option key={c} value={c}>{n}</option>)}
              {country && !countryOptions().some(([c]) => c === country) ? <option value={country}>{country}</option> : null}
            </select>
            {err('address.country')}
          </label>
        </div>
        <div className="err" role="alert">{message}</div>
        <div className="modal-f">
          <button type="button" className="btn" onClick={onClose}>{t('cancel')}</button>
          <button type="submit" className="btn primary" disabled={busy}>{busy ? t('saving') : t('save')}</button>
        </div>
      </form>
    </Modal>
  );
}
