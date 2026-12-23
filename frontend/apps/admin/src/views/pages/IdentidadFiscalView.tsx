/**
 * Datos fiscales y de cobro (H1): el inquilino configura su entidad emisora (RUC),
 * cuentas bancarias y series de comprobante, y revisa sus medios de pago.
 * Sin esto no puede facturar ni cobrar. Backend: M-BRD (legal-entities,
 * bank-accounts, document-series) y M-BIL (payment-methods, solo lectura).
 */
import { useState, type FormEvent } from 'react';
import {
  type BankAccount, type BankAccountInput, type BankAccountType, type Brand, type CursorPage, type DocumentSeries, type DocumentSeriesInput,
  type DocumentType, type LegalEntity, type LegalEntityInput,
} from '@hub/api';
import { hub } from '../../auth/client';
import { useApp } from '../../app/context';
import { Chip, EmptyState, Note, PageHead, Skeleton } from '../../components/ui';
import { errorText, useCan, useLoad, type Loadable } from './clientes/shared';

const api = hub.brands;
type Tab = 'entidades' | 'bancos' | 'series' | 'correo' | 'pagos';
const TABS: [Tab, string][] = [['entidades', 'Entidades emisoras'], ['bancos', 'Cuentas bancarias'], ['series', 'Series de comprobante'], ['correo', 'Correo de la marca'], ['pagos', 'Medios de pago']];

const CURRENCIES: [string, string][] = [['PEN', 'Soles (PEN)'], ['USD', 'Dólares (USD)']];
const ACCOUNT_TYPES: [BankAccountType, string][] = [['checking', 'Corriente'], ['savings', 'Ahorros'], ['detraction', 'Detracciones']];
const DOC_TYPES: [DocumentType, string][] = [['invoice', 'Factura'], ['receipt', 'Boleta'], ['credit_note', 'Nota de crédito'], ['debit_note', 'Nota de débito']];
const label = (pairs: [string, string][], v: string) => pairs.find(([k]) => k === v)?.[1] ?? v;

export default function IdentidadFiscalView() {
  const can = useCan();
  const [tab, setTab] = useState<Tab>('entidades');
  // Las entidades emisoras son la base de cuentas y series: se cargan siempre.
  const entities = useLoad(() => can('brands.legal_entity.view') ? api.legalEntities.list({ size: 100 }) : Promise.resolve(null), []);
  const entityRows = entities.data?.data ?? [];

  if (!can('brands.legal_entity.view')) {
    return <><PageHead crumbs={[['Configuración', 'ajustes'], ['Datos fiscales y de cobro', 'identidad']]} title="Datos fiscales y de cobro" />
      <Note kind="warn" role="alert">No tiene permiso para ver los datos fiscales.</Note></>;
  }

  return <>
    <PageHead crumbs={[['Configuración', 'ajustes'], ['Datos fiscales y de cobro', 'identidad']]} title="Datos fiscales y de cobro"
      sub="Configure la entidad emisora (RUC), las cuentas bancarias y las series de comprobante con las que facturará y cobrará." />
    <div className="tabs" role="tablist" style={{ display: 'flex', gap: 6, flexWrap: 'wrap', marginBottom: 16 }}>
      {TABS.map(([v, l]) => <button key={v} role="tab" aria-selected={tab === v} className={`btn sm ${tab === v ? 'primary' : ''}`} type="button" onClick={() => setTab(v)}>{l}</button>)}
    </div>
    {tab === 'entidades' ? <LegalEntitiesSection load={entities} rows={entityRows} />
      : tab === 'bancos' ? <BankAccountsSection entities={entityRows} />
        : tab === 'series' ? <DocumentSeriesSection entities={entityRows} />
          : tab === 'correo' ? <BrandSenderSection />
            : <PaymentMethodsSection />}
  </>;
}

/* ------------------------------------------------------------------ Entidades */
function LegalEntitiesSection({ load, rows }: { load: Loadable<CursorPage<LegalEntity> | null>; rows: LegalEntity[] }) {
  const { toast } = useApp();
  const can = useCan();
  const [editing, setEditing] = useState<LegalEntity | 'new' | null>(null);
  const [busy, setBusy] = useState(false);
  const canCreate = can('brands.legal_entity.create');
  const canUpdate = can('brands.legal_entity.update');
  const canDelete = can('brands.legal_entity.delete');

  const submit = async (ev: FormEvent<HTMLFormElement>) => {
    ev.preventDefault();
    const f = new FormData(ev.currentTarget);
    const input: LegalEntityInput = {
      legal_name: String(f.get('legal_name') ?? '').trim(),
      tax_id: String(f.get('tax_id') ?? '').trim(),
      tax_id_type: String(f.get('tax_id_type') ?? '').trim() || null,
      country: String(f.get('country') ?? 'PE').trim() || 'PE',
      currency: String(f.get('currency') ?? 'PEN') as LegalEntityInput['currency'],
      fiscal_address: String(f.get('fiscal_address') ?? '').trim() || null,
      is_services_exporter: f.get('is_services_exporter') === 'on',
      detraction_account: String(f.get('detraction_account') ?? '').trim() || null,
    };
    setBusy(true);
    try {
      if (editing === 'new') await api.legalEntities.create(input);
      else if (editing) await api.legalEntities.update(editing.id, editing.version, input);
      toast('Entidad emisora guardada', input.legal_name);
      setEditing(null); load.reload();
    } catch (err) { toast('No se pudo guardar la entidad', errorText(err), 'err'); }
    finally { setBusy(false); }
  };
  const remove = async (e: LegalEntity) => {
    if (!window.confirm(`¿Eliminar la entidad «${e.legal_name}»? No podrá eliminarla si tiene comprobantes emitidos.`)) return;
    try { await api.legalEntities.remove(e.id, e.version); toast('Entidad eliminada'); load.reload(); }
    catch (err) { toast('No se pudo eliminar', errorText(err), 'err'); }
  };

  const ed = editing && editing !== 'new' ? editing : null;
  return <>
    <section className="card card-b" style={{ marginBottom: 16 }}>
      <div className="card-h"><h2 className="sec">Entidades emisoras</h2>
        {canCreate ? <button className="btn primary sm" type="button" onClick={() => setEditing('new')}>Nueva entidad</button> : null}</div>
      {editing ? <form className="card-b" onSubmit={submit} style={{ display: 'grid', gap: 12, background: 'var(--surface-2, transparent)', borderRadius: 8 }}>
        <div className="grid g-3">
          <label className="field">Razón social<input className="input" name="legal_name" defaultValue={ed?.legal_name ?? ''} required maxLength={200} /></label>
          <label className="field">Tipo de documento<input className="input" name="tax_id_type" defaultValue={ed?.tax_id_type ?? 'RUC'} maxLength={20} /></label>
          <label className="field">RUC / documento<input className="input" name="tax_id" defaultValue={ed?.tax_id ?? ''} required maxLength={20} /></label>
          <label className="field">País<input className="input" name="country" defaultValue={ed?.country ?? 'PE'} maxLength={2} /></label>
          <label className="field">Moneda<select className="select" name="currency" defaultValue={ed?.currency ?? 'PEN'}>{CURRENCIES.map(([v, l]) => <option key={v} value={v}>{l}</option>)}</select></label>
          <label className="field">Cuenta de detracciones<input className="input" name="detraction_account" defaultValue={ed?.detraction_account ?? ''} maxLength={40} /></label>
        </div>
        <label className="field">Dirección fiscal<input className="input" name="fiscal_address" defaultValue={ed?.fiscal_address ?? ''} maxLength={300} /></label>
        <label className="check"><input type="checkbox" name="is_services_exporter" defaultChecked={ed?.is_services_exporter ?? false} /> Exportadora de servicios</label>
        <div><button className="btn primary" disabled={busy}>{busy ? 'Guardando…' : 'Guardar'}</button>{' '}<button className="btn" type="button" onClick={() => setEditing(null)}>Cancelar</button></div>
      </form> : null}
    </section>
    <section className="card" aria-busy={load.loading}>
      {load.error ? <div className="card-b"><Note kind="warn" role="alert">No se pudieron cargar las entidades: {errorText(load.error)} <button className="btn sm" type="button" onClick={load.reload}>Reintentar</button></Note></div>
        : load.loading ? <Skeleton variant="table" rows={3} />
          : rows.length ? <div className="tw"><table className="t"><thead><tr><th>Razón social</th><th>RUC</th><th>Moneda</th><th>País</th><th /></tr></thead><tbody>{rows.map((e) => <tr key={e.id}>
            <td>{e.legal_name}{e.is_services_exporter ? <Chip kind="info">Exporta servicios</Chip> : null}</td>
            <td className="mono">{e.tax_id}</td><td>{e.currency}</td><td>{e.country}</td>
            <td className="nw">{canUpdate ? <button className="btn sm" type="button" onClick={() => setEditing(e)}>Editar</button> : null}{' '}{canDelete ? <button className="btn sm danger" type="button" onClick={() => void remove(e)}>Eliminar</button> : null}</td>
          </tr>)}</tbody></table></div>
            : <EmptyState title="Sin entidad emisora" text="Registre su empresa (RUC y datos fiscales) para poder emitir comprobantes." />}
    </section>
  </>;
}

/* ------------------------------------------------------------------ Cuentas bancarias */
function BankAccountsSection({ entities }: { entities: LegalEntity[] }) {
  const { toast } = useApp();
  const can = useCan();
  const load = useLoad(() => api.bankAccounts.list({ size: 100 }), []);
  const rows = load.data?.data ?? [];
  const [editing, setEditing] = useState<BankAccount | 'new' | null>(null);
  const [busy, setBusy] = useState(false);
  const canCreate = can('brands.bank_account.create');
  const canUpdate = can('brands.bank_account.update');
  const canDelete = can('brands.bank_account.delete');
  const entityName = (id: string) => entities.find((e) => e.id === id)?.legal_name ?? '—';

  const submit = async (ev: FormEvent<HTMLFormElement>) => {
    ev.preventDefault();
    const f = new FormData(ev.currentTarget);
    const input: BankAccountInput = {
      legal_entity_id: String(f.get('legal_entity_id') ?? ''),
      bank_name: String(f.get('bank_name') ?? '').trim(),
      account_type: String(f.get('account_type') ?? 'checking') as BankAccountType,
      account_number: String(f.get('account_number') ?? '').trim(),
      cci: String(f.get('cci') ?? '').trim() || null,
      currency: String(f.get('currency') ?? 'PEN') as BankAccountInput['currency'],
      show_on_invoice: f.get('show_on_invoice') === 'on',
      is_active: f.get('is_active') === 'on',
    };
    if (!input.legal_entity_id) { toast('Elija la entidad emisora', '', 'err'); return; }
    setBusy(true);
    try {
      if (editing === 'new') await api.bankAccounts.create(input);
      else if (editing) await api.bankAccounts.update(editing.id, editing.version, input);
      toast('Cuenta bancaria guardada', input.bank_name);
      setEditing(null); load.reload();
    } catch (err) { toast('No se pudo guardar la cuenta', errorText(err), 'err'); }
    finally { setBusy(false); }
  };
  const remove = async (a: BankAccount) => {
    if (!window.confirm(`¿Eliminar la cuenta ${a.bank_name} ${a.account_number}?`)) return;
    try { await api.bankAccounts.remove(a.id, a.version); toast('Cuenta eliminada'); load.reload(); }
    catch (err) { toast('No se pudo eliminar', errorText(err), 'err'); }
  };

  const ed = editing && editing !== 'new' ? editing : null;
  const noEntities = entities.length === 0;
  return <>
    <section className="card card-b" style={{ marginBottom: 16 }}>
      <div className="card-h"><h2 className="sec">Cuentas bancarias</h2>
        {canCreate && !noEntities ? <button className="btn primary sm" type="button" onClick={() => setEditing('new')}>Nueva cuenta</button> : null}</div>
      {noEntities ? <Note kind="warn">Primero registre una entidad emisora en la pestaña «Entidades emisoras».</Note> : null}
      {editing ? <form className="card-b" onSubmit={submit} style={{ display: 'grid', gap: 12 }}>
        <div className="grid g-3">
          <label className="field">Entidad emisora<select className="select" name="legal_entity_id" defaultValue={ed?.legal_entity_id ?? entities[0]?.id ?? ''}>{entities.map((e) => <option key={e.id} value={e.id}>{e.legal_name}</option>)}</select></label>
          <label className="field">Banco<input className="input" name="bank_name" defaultValue={ed?.bank_name ?? ''} required maxLength={120} /></label>
          <label className="field">Tipo de cuenta<select className="select" name="account_type" defaultValue={ed?.account_type ?? 'checking'}>{ACCOUNT_TYPES.map(([v, l]) => <option key={v} value={v}>{l}</option>)}</select></label>
          <label className="field">Número de cuenta<input className="input" name="account_number" defaultValue={ed?.account_number ?? ''} required maxLength={40} /></label>
          <label className="field">CCI<input className="input" name="cci" defaultValue={ed?.cci ?? ''} maxLength={40} /></label>
          <label className="field">Moneda<select className="select" name="currency" defaultValue={ed?.currency ?? 'PEN'}>{CURRENCIES.map(([v, l]) => <option key={v} value={v}>{l}</option>)}</select></label>
        </div>
        <div style={{ display: 'flex', gap: 16, flexWrap: 'wrap' }}>
          <label className="check"><input type="checkbox" name="show_on_invoice" defaultChecked={ed?.show_on_invoice ?? true} /> Mostrar en el comprobante</label>
          <label className="check"><input type="checkbox" name="is_active" defaultChecked={ed?.is_active ?? true} /> Activa</label>
        </div>
        <div><button className="btn primary" disabled={busy}>{busy ? 'Guardando…' : 'Guardar'}</button>{' '}<button className="btn" type="button" onClick={() => setEditing(null)}>Cancelar</button></div>
      </form> : null}
    </section>
    <section className="card" aria-busy={load.loading}>
      {load.error ? <div className="card-b"><Note kind="warn" role="alert">No se pudieron cargar las cuentas: {errorText(load.error)} <button className="btn sm" type="button" onClick={load.reload}>Reintentar</button></Note></div>
        : load.loading ? <Skeleton variant="table" rows={3} />
          : rows.length ? <div className="tw"><table className="t"><thead><tr><th>Banco</th><th>Cuenta</th><th>CCI</th><th>Tipo</th><th>Moneda</th><th>Entidad</th><th>Estado</th><th /></tr></thead><tbody>{rows.map((a) => <tr key={a.id}>
            <td>{a.bank_name}</td><td className="mono">{a.account_number}</td><td className="mono sub">{a.cci ?? '—'}</td>
            <td>{label(ACCOUNT_TYPES, a.account_type)}</td><td>{a.currency}</td><td className="sub">{entityName(a.legal_entity_id)}</td>
            <td><Chip kind={a.is_active ? 'ok' : 'neutral'}>{a.is_active ? 'Activa' : 'Inactiva'}</Chip>{a.show_on_invoice ? <Chip kind="info">En comprobante</Chip> : null}</td>
            <td className="nw">{canUpdate ? <button className="btn sm" type="button" onClick={() => setEditing(a)}>Editar</button> : null}{' '}{canDelete ? <button className="btn sm danger" type="button" onClick={() => void remove(a)}>Eliminar</button> : null}</td>
          </tr>)}</tbody></table></div>
            : <EmptyState title="Sin cuentas bancarias" text="Agregue las cuentas donde recibirá los pagos de sus clientes." />}
    </section>
  </>;
}

/* ------------------------------------------------------------------ Series */
function DocumentSeriesSection({ entities }: { entities: LegalEntity[] }) {
  const { toast } = useApp();
  const can = useCan();
  const load = useLoad(() => api.documentSeries.list({ size: 100 }), []);
  const rows = load.data?.data ?? [];
  const [editing, setEditing] = useState<DocumentSeries | 'new' | null>(null);
  const [busy, setBusy] = useState(false);
  const canCreate = can('brands.document_series.create');
  const canUpdate = can('brands.document_series.update');
  const canDelete = can('brands.document_series.delete');
  const entityName = (id: string) => entities.find((e) => e.id === id)?.legal_name ?? '—';

  const submit = async (ev: FormEvent<HTMLFormElement>) => {
    ev.preventDefault();
    const f = new FormData(ev.currentTarget);
    const input: DocumentSeriesInput = {
      legal_entity_id: String(f.get('legal_entity_id') ?? ''),
      document_type: String(f.get('document_type') ?? 'invoice') as DocumentType,
      series: String(f.get('series') ?? '').trim().toUpperCase(),
      is_active: f.get('is_active') === 'on',
    };
    if (!input.legal_entity_id) { toast('Elija la entidad emisora', '', 'err'); return; }
    setBusy(true);
    try {
      if (editing === 'new') await api.documentSeries.create(input);
      else if (editing) await api.documentSeries.update(editing.id, editing.version, { is_active: input.is_active });
      toast('Serie guardada', input.series);
      setEditing(null); load.reload();
    } catch (err) { toast('No se pudo guardar la serie', errorText(err), 'err'); }
    finally { setBusy(false); }
  };
  const remove = async (s: DocumentSeries) => {
    if (!window.confirm(`¿Eliminar la serie ${s.series}? Solo es posible si aún no tiene correlativo usado.`)) return;
    try { await api.documentSeries.remove(s.id, s.version); toast('Serie eliminada'); load.reload(); }
    catch (err) { toast('No se pudo eliminar', errorText(err), 'err'); }
  };

  const ed = editing && editing !== 'new' ? editing : null;
  const noEntities = entities.length === 0;
  return <>
    <section className="card card-b" style={{ marginBottom: 16 }}>
      <div className="card-h"><h2 className="sec">Series de comprobante</h2>
        {canCreate && !noEntities ? <button className="btn primary sm" type="button" onClick={() => setEditing('new')}>Nueva serie</button> : null}</div>
      {noEntities ? <Note kind="warn">Primero registre una entidad emisora en la pestaña «Entidades emisoras».</Note> : null}
      {ed ? <Note>El número de serie y el tipo no se editan una vez creada la serie: solo puede activarla o desactivarla.</Note> : null}
      {editing ? <form className="card-b" onSubmit={submit} style={{ display: 'grid', gap: 12 }}>
        <div className="grid g-3">
          <label className="field">Entidad emisora<select className="select" name="legal_entity_id" defaultValue={ed?.legal_entity_id ?? entities[0]?.id ?? ''} disabled={!!ed}>{entities.map((e) => <option key={e.id} value={e.id}>{e.legal_name}</option>)}</select></label>
          <label className="field">Tipo de comprobante<select className="select" name="document_type" defaultValue={ed?.document_type ?? 'invoice'} disabled={!!ed}>{DOC_TYPES.map(([v, l]) => <option key={v} value={v}>{l}</option>)}</select></label>
          <label className="field">Serie (ej. F001, B001)<input className="input" name="series" defaultValue={ed?.series ?? ''} required maxLength={8} disabled={!!ed} style={{ textTransform: 'uppercase' }} /></label>
        </div>
        <label className="check"><input type="checkbox" name="is_active" defaultChecked={ed?.is_active ?? true} /> Activa</label>
        <div><button className="btn primary" disabled={busy}>{busy ? 'Guardando…' : 'Guardar'}</button>{' '}<button className="btn" type="button" onClick={() => setEditing(null)}>Cancelar</button></div>
      </form> : null}
    </section>
    <section className="card" aria-busy={load.loading}>
      {load.error ? <div className="card-b"><Note kind="warn" role="alert">No se pudieron cargar las series: {errorText(load.error)} <button className="btn sm" type="button" onClick={load.reload}>Reintentar</button></Note></div>
        : load.loading ? <Skeleton variant="table" rows={3} />
          : rows.length ? <div className="tw"><table className="t"><thead><tr><th>Serie</th><th>Comprobante</th><th>Correlativo</th><th>Entidad</th><th>Estado</th><th /></tr></thead><tbody>{rows.map((s) => <tr key={s.id}>
            <td className="mono">{s.series}</td><td>{label(DOC_TYPES, s.document_type)}</td><td className="mono sub">próx. {s.next_number}</td><td className="sub">{entityName(s.legal_entity_id)}</td>
            <td><Chip kind={s.is_active ? 'ok' : 'neutral'}>{s.is_active ? 'Activa' : 'Inactiva'}</Chip></td>
            <td className="nw">{canUpdate ? <button className="btn sm" type="button" onClick={() => setEditing(s)}>Editar</button> : null}{' '}{canDelete ? <button className="btn sm danger" type="button" onClick={() => void remove(s)}>Eliminar</button> : null}</td>
          </tr>)}</tbody></table></div>
            : <EmptyState title="Sin series de comprobante" text="Cree al menos una serie (por ejemplo F001 para facturas) para poder emitir." />}
    </section>
  </>;
}

/* ------------------------------------------------------------------ Correo de la marca */
function BrandSenderSection() {
  const { toast } = useApp();
  const can = useCan();
  const canView = can('brands.brand.view');
  const canUpdate = can('brands.brand.update');
  const load = useLoad(() => canView ? api.list({ size: 100, sort: 'code' }) : Promise.resolve(null), []);
  const rows = load.data?.data ?? [];
  const [editing, setEditing] = useState<Brand | null>(null);
  const [busy, setBusy] = useState(false);

  if (!canView) return <section className="card card-b"><Note kind="warn">No tiene permiso para ver las marcas.</Note></section>;

  const submit = async (ev: FormEvent<HTMLFormElement>) => {
    ev.preventDefault();
    if (!editing) return;
    const f = new FormData(ev.currentTarget);
    const input = {
      email_from: String(f.get('email_from') ?? '').trim() || null,
      email_from_name: String(f.get('email_from_name') ?? '').trim() || null,
      support_email: String(f.get('support_email') ?? '').trim() || null,
    };
    setBusy(true);
    try {
      await api.update(editing.id, editing.version, input);
      toast('Remitente de correo guardado', editing.name);
      setEditing(null); load.reload();
    } catch (err) { toast('No se pudo guardar', errorText(err), 'err'); }
    finally { setBusy(false); }
  };

  return <>
    <section className="card card-b" style={{ marginBottom: 16 }}>
      <div className="card-h"><h2 className="sec">Correo de la marca</h2></div>
      <p className="sub">Define desde qué dirección salen los correos a tus clientes (confirmaciones, facturas, avisos). Para que se envíen por tu propia cuenta de correo, además carga sus credenciales en «Proveedores», dentro de la conexión de la cuenta.</p>
      {editing ? <form className="card-b" onSubmit={submit} style={{ display: 'grid', gap: 12 }}>
        <div className="grid g-3">
          <label className="field">Remitente (correo)<input className="input" type="email" name="email_from" defaultValue={editing.email_from ?? ''} maxLength={200} placeholder="hola@tudominio.com" /></label>
          <label className="field">Nombre del remitente<input className="input" name="email_from_name" defaultValue={editing.email_from_name ?? ''} maxLength={200} placeholder="Soporte de Tu Marca" /></label>
          <label className="field">Correo de soporte<input className="input" type="email" name="support_email" defaultValue={editing.support_email ?? ''} maxLength={200} placeholder="soporte@tudominio.com" /></label>
        </div>
        <div><button className="btn primary" disabled={busy}>{busy ? 'Guardando…' : 'Guardar'}</button>{' '}<button className="btn" type="button" onClick={() => setEditing(null)}>Cancelar</button></div>
      </form> : null}
    </section>
    <section className="card" aria-busy={load.loading}>
      {load.error ? <div className="card-b"><Note kind="warn" role="alert">No se pudieron cargar las marcas: {errorText(load.error)} <button className="btn sm" type="button" onClick={load.reload}>Reintentar</button></Note></div>
        : load.loading ? <Skeleton variant="table" rows={2} />
          : rows.length ? <div className="tw"><table className="t"><thead><tr><th>Marca</th><th>Remitente</th><th>Nombre</th><th>Soporte</th><th /></tr></thead><tbody>{rows.map((b) => <tr key={b.id}>
            <td>{b.name}</td>
            <td className="mono sub">{b.email_from ?? '—'}</td>
            <td className="sub">{b.email_from_name ?? '—'}</td>
            <td className="mono sub">{b.support_email ?? '—'}</td>
            <td className="nw">{canUpdate ? <button className="btn sm" type="button" onClick={() => setEditing(b)}>Editar</button> : null}</td>
          </tr>)}</tbody></table></div>
            : <EmptyState title="Sin marcas" text="Tu plataforma todavía no tiene una marca configurada." />}
    </section>
  </>;
}

/* ------------------------------------------------------------------ Medios de pago */
function PaymentMethodsSection() {
  const can = useCan();
  const load = useLoad(() => can('billing.payment.create') ? hub.billing.paymentMethods() : Promise.resolve(null), []);
  const rows = load.data ?? [];
  if (!can('billing.payment.create')) return <section className="card card-b"><Note kind="warn">No tiene permiso para ver los medios de pago.</Note></section>;
  return <section className="card" aria-busy={load.loading}>
    <div className="card-h"><h2 className="sec">Medios de pago disponibles</h2></div>
    <div className="card-b"><p className="sub">Los medios de pago (pasarela y transferencia) se habilitan según su plan y la configuración de la plataforma. Para cobrar con su propia pasarela, cargue sus credenciales en la Bóveda.</p></div>
    {load.error ? <div className="card-b"><Note kind="warn" role="alert">No se pudieron cargar los medios de pago: {errorText(load.error)} <button className="btn sm" type="button" onClick={load.reload}>Reintentar</button></Note></div>
      : load.loading ? <Skeleton variant="table" rows={2} />
        : rows.length ? <div className="tw"><table className="t"><thead><tr><th>Medio</th><th>Código</th><th>En portal</th><th>Requiere constancia</th></tr></thead><tbody>{rows.map((m) => <tr key={m.id}>
          <td>{m.name}</td><td className="mono sub">{m.code}</td><td>{m.available_in_portal ? <Chip kind="ok">Sí</Chip> : <Chip kind="neutral">No</Chip>}</td><td className="sub">{m.requires_proof ? 'Sí' : 'No'}</td>
        </tr>)}</tbody></table></div>
          : <EmptyState title="Sin medios de pago" text="Aún no hay medios de pago habilitados para su cuenta." />}
  </section>;
}
