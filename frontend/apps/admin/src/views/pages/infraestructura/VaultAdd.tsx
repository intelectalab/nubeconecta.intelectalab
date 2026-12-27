/**
 * Modal «Agregar acceso» de la Bóveda (bvAdd del prototipo). Se implementa
 * aparte del FormDialog compartido porque necesita un campo de contraseña.
 */
import { useTranslation } from 'react-i18next';
import i18n from '../../../i18n';
import { useEffect, useState, type FormEvent } from 'react';
import { ClientDatalist } from '../../../app/actions';
import { Modal } from '../../../components/Modal';
import { findClient } from '../../../data';

const NS = 'vault-add';
i18n.addResourceBundle('es', NS, {
  type_wp: 'WordPress (admin)',
  type_registrar: 'Registrador',
  type_dns: 'DNS (Route 53)',
  type_db: 'Base de datos',
  customer: 'Cliente',
  user: 'Usuario',
  hostUrl: 'Host / URL',
  password: 'Contraseña',
  completeField: 'Complete el campo «{{field}}».',
  pickCustomer: 'Seleccione un cliente existente.',
  addAccess: 'Agregar acceso',
  required: '{{field}} *',
  searchPlaceholder: 'Escriba para buscar…',
  type: 'Tipo',
  cancel: 'Cancelar',
  saveEncrypted: 'Guardar cifrado',
});
i18n.addResourceBundle('en', NS, {
  type_wp: 'WordPress (admin)',
  type_registrar: 'Registrar',
  type_dns: 'DNS (Route 53)',
  type_db: 'Database',
  customer: 'Customer',
  user: 'Username',
  hostUrl: 'Host / URL',
  password: 'Password',
  completeField: 'Fill in the “{{field}}” field.',
  pickCustomer: 'Select an existing customer.',
  addAccess: 'Add access',
  required: '{{field}} *',
  searchPlaceholder: 'Type to search…',
  type: 'Type',
  cancel: 'Cancel',
  saveEncrypted: 'Save encrypted',
});

export const VAULT_TYPES = ['cPanel', 'FTP', 'SSH', 'WordPress (admin)', 'Registrador', 'DNS (Route 53)', 'Base de datos'];

// El valor de cada tipo se guarda tal cual; solo cambia la etiqueta mostrada.
const VAULT_TYPE_KEY: Record<string, string> = { 'WordPress (admin)': 'type_wp', Registrador: 'type_registrar', 'DNS (Route 53)': 'type_dns', 'Base de datos': 'type_db' };

export interface VaultAddValues {
  cid: string;
  type: string;
  user: string;
  host: string;
}

export function VaultAddDialog({ open, onClose, onSave }: { open: boolean; onClose: () => void; onSave: (v: VaultAddValues) => void }) {
  const { t } = useTranslation(NS);
  const [c, setC] = useState('');
  const [type, setType] = useState('cPanel');
  const [u, setU] = useState('');
  const [h, setH] = useState('');
  const [p, setP] = useState('');
  const [err, setErr] = useState('');

  useEffect(() => {
    if (open) {
      setC('');
      setType('cPanel');
      setU('');
      setH('');
      setP('');
      setErr('');
    }
  }, [open]);

  const submit = (e: FormEvent) => {
    e.preventDefault();
    const req: [string, string, string][] = [
      [t('customer'), c.trim(), 'bvC'],
      [t('user'), u.trim(), 'bvU'],
      [t('hostUrl'), h.trim(), 'bvH'],
      [t('password'), p, 'bvP'],
    ];
    const miss = req.find((x) => !x[1]);
    if (miss) {
      setErr(t('completeField', { field: miss[0] }));
      document.getElementById(miss[2])?.focus();
      return;
    }
    const cl = findClient(c.trim());
    if (!cl) {
      setErr(t('pickCustomer'));
      document.getElementById('bvC')?.focus();
      return;
    }
    onClose();
    onSave({ cid: cl.id, type, user: u.trim(), host: h.trim() });
  };

  return (
    <Modal open={open} onClose={onClose} title={t('addAccess')} bare initialFocus="#bvC">
      <form onSubmit={submit} noValidate style={{ display: 'contents' }}>
        <div className="modal-b">
          <div className="form-grid">
            <label className="field full" htmlFor="bvC">
              {t('required', { field: t('customer') })}
              <input className="input" id="bvC" list="dlClients" placeholder={t('searchPlaceholder')} value={c} onChange={(e) => { setC(e.target.value); setErr(''); }} autoComplete="off" />
              <ClientDatalist />
            </label>
            <label className="field" htmlFor="bvT">
              {t('type')}
              <select className="select" id="bvT" value={type} onChange={(e) => setType(e.target.value)}>
                {VAULT_TYPES.map((x) => (
                  <option key={x} value={x}>{VAULT_TYPE_KEY[x] ? t(VAULT_TYPE_KEY[x]) : x}</option>
                ))}
              </select>
            </label>
            <label className="field" htmlFor="bvU">
              {t('required', { field: t('user') })}
              <input className="input" id="bvU" value={u} onChange={(e) => { setU(e.target.value); setErr(''); }} autoComplete="off" />
            </label>
            <label className="field full" htmlFor="bvH">
              {t('required', { field: t('hostUrl') })}
              <input className="input" id="bvH" value={h} onChange={(e) => { setH(e.target.value); setErr(''); }} autoComplete="off" />
            </label>
            <label className="field full" htmlFor="bvP">
              {t('required', { field: t('password') })}
              <input className="input" id="bvP" type="password" value={p} onChange={(e) => { setP(e.target.value); setErr(''); }} autoComplete="new-password" />
            </label>
          </div>
          <div className="err" role="alert">
            {err}
          </div>
        </div>
        <div className="modal-f">
          <button type="button" className="btn" onClick={onClose}>
            {t('cancel')}
          </button>
          <button type="submit" className="btn primary">
            {t('saveEncrypted')}
          </button>
        </div>
      </form>
    </Modal>
  );
}
