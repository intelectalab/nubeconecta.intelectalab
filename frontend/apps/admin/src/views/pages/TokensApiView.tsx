/**
 * Vista «tokens-api» (#tokens-api) — Tokens de la API pública (M-IDN §10, función del
 * plan `api_access`). El personal del inquilino (y la operadora, que tiene todas las
 * funciones) emite tokens bearer con alcances acotados para que sus programas llamen a
 * la API como su organización. El valor en claro se muestra UNA sola vez al crearlo;
 * después solo se puede revocar. El backend acota cada token a una lista blanca de
 * lecturas (y alta de tickets) y lo filtra por la organización de la sesión.
 */
import { useState } from 'react';
import type { ApiToken, ApiTokenAbility, ApiTokenInput } from '@hub/api';
import { useApp } from '../../app/context';
import type { ViewProps } from '../../app/routes';
import { Chip, EmptyState, Note, PageHead, Skeleton } from '../../components/ui';
import { errorText, fDateTime, useCan, useLoad } from './clientes/shared';
import { hub } from '../../auth/client';

const api = hub.identity.apiTokens;

const ABILITIES: { code: ApiTokenAbility; label: string; hint: string }[] = [
  { code: 'services:read', label: 'Ver servicios', hint: 'Consultar la lista y el detalle de servicios.' },
  { code: 'domains:read', label: 'Ver dominios', hint: 'Consultar dominios y sus contactos.' },
  { code: 'invoices:read', label: 'Ver facturas', hint: 'Consultar facturas y descargar su comprobante.' },
  { code: 'tickets:read', label: 'Ver tickets', hint: 'Consultar los tickets de soporte.' },
  { code: 'tickets:write', label: 'Crear tickets', hint: 'Abrir tickets y responder mensajes.' },
];
const ABILITY_LABEL: Record<string, string> = Object.fromEntries(ABILITIES.map((a) => [a.code, a.label]));

export default function TokensApiView(_props: ViewProps) {
  const list = useLoad(() => api.list(), []);
  const notTenant = list.error && (list.error as { status?: number }).status === 403;

  return (
    <>
      <PageHead title="Tokens de API" sub="Crea tokens para que tus propios programas consulten tu información (servicios, dominios, facturas, tickets) a través de nuestra API. Cada token usa solo los permisos que le des." />
      {notTenant
        ? <div className="card"><div className="card-b"><EmptyState title="Tu plan no incluye acceso por API" text="Para emitir tokens de API, contrata un plan que incluya esta función." icon="key" /></div></div>
        : list.error
          ? <div className="card"><div className="card-b"><Note kind="warn">No se pudo cargar: {errorText(list.error)} <button className="btn sm" onClick={list.reload}>Reintentar</button></Note></div></div>
          : list.loading && !list.data
            ? <div className="card"><div className="card-b"><Skeleton rows={5} /></div></div>
            : <Loaded tokens={list.data ?? []} reload={list.reload} />}
    </>
  );
}

function Loaded({ tokens, reload }: { tokens: ApiToken[]; reload: () => void }) {
  const can = useCan();
  const canCreate = can('identity.api_token.create');
  const [creating, setCreating] = useState(false);
  const [justCreated, setJustCreated] = useState<ApiToken | null>(null);

  return (
    <div style={{ display: 'grid', gap: 16, marginTop: 12 }}>
      <div style={{ display: 'flex', justifyContent: 'flex-end' }}>
        {canCreate ? <button type="button" className="btn primary" onClick={() => { setCreating((v) => !v); setJustCreated(null); }}>{creating ? 'Cancelar' : 'Crear un token'}</button> : null}
      </div>

      {justCreated ? <NewTokenReveal token={justCreated} onClose={() => setJustCreated(null)} /> : null}

      {creating && canCreate
        ? <NewToken onCreated={(t) => { setCreating(false); setJustCreated(t); reload(); }} />
        : null}

      {tokens.length === 0
        ? <div className="card"><div className="card-b"><EmptyState title="Aún no tienes tokens de API" text={canCreate ? 'Usa “Crear un token” para empezar; el valor se muestra una sola vez.' : 'Pídele a un administrador de tu empresa que cree un token.'} icon="key" /></div></div>
        : (
          <div className="card">
            <div className="card-h"><strong>Tokens activos</strong></div>
            <div className="card-b" style={{ display: 'grid', gap: 10 }}>
              {tokens.map((t) => <TokenRow key={t.id} token={t} reload={reload} />)}
            </div>
          </div>
        )}
    </div>
  );
}

function NewToken({ onCreated }: { onCreated: (t: ApiToken) => void }) {
  const { toast } = useApp();
  const [input, setInput] = useState<ApiTokenInput>({ name: '', abilities: [] });
  const [busy, setBusy] = useState(false);
  const name = input.name.trim();
  const toggle = (code: ApiTokenAbility) =>
    setInput((p) => ({ ...p, abilities: p.abilities.includes(code) ? p.abilities.filter((a) => a !== code) : [...p.abilities, code] }));

  const submit = async (e: React.FormEvent) => {
    e.preventDefault();
    if (!name || input.abilities.length === 0) return;
    setBusy(true);
    try {
      const token = await api.create({
        name,
        abilities: input.abilities,
        expires_at: input.expires_at ? new Date(input.expires_at).toISOString() : undefined,
      });
      toast('Token creado', 'Cópialo ahora: no se vuelve a mostrar.');
      onCreated(token);
    } catch (err) {
      const status = (err as { status?: number }).status;
      const msg = status === 403 ? 'Tu plan no incluye acceso por API.'
        : status === 422 ? 'Revisa el nombre, los permisos y la fecha de expiración.'
          : errorText(err);
      toast('No se pudo crear', msg, 'err');
    } finally {
      setBusy(false);
    }
  };

  return (
    <form className="card" onSubmit={(e) => void submit(e)}>
      <div className="card-h"><strong>Crear un token de API</strong></div>
      <div className="card-b" style={{ display: 'grid', gap: 12 }}>
        <label className="field full">Nombre*
          <input className="input" required maxLength={120} value={input.name} disabled={busy}
            onChange={(e) => setInput((p) => ({ ...p, name: e.target.value }))} placeholder="p. ej. Integración facturación" />
          <small className="sub">Un nombre para reconocer dónde se usa este token.</small>
        </label>

        <fieldset className="field full" style={{ border: 0, padding: 0, margin: 0 }}>
          <legend style={{ padding: 0, marginBottom: 6, fontWeight: 600 }}>Permisos*</legend>
          <div style={{ display: 'grid', gap: 6 }}>
            {ABILITIES.map((a) => (
              <label key={a.code} style={{ display: 'flex', gap: 8, alignItems: 'flex-start', cursor: 'pointer' }}>
                <input type="checkbox" checked={input.abilities.includes(a.code)} disabled={busy} onChange={() => toggle(a.code)} style={{ marginTop: 3 }} />
                <span style={{ display: 'grid', gap: 1 }}>
                  <span>{a.label}</span>
                  <small className="sub">{a.hint}</small>
                </span>
              </label>
            ))}
          </div>
        </fieldset>

        <label className="field full">Expira (opcional)
          <input className="input" type="date" value={input.expires_at ?? ''} disabled={busy}
            min={new Date(Date.now() + 86400000).toISOString().slice(0, 10)}
            onChange={(e) => setInput((p) => ({ ...p, expires_at: e.target.value || undefined }))} />
          <small className="sub">Si lo dejas vacío, el token no caduca. Puedes revocarlo cuando quieras.</small>
        </label>
      </div>
      <div className="card-f" style={{ display: 'flex', justifyContent: 'flex-end' }}>
        <button type="submit" className="btn primary" disabled={busy || !name || input.abilities.length === 0}>{busy ? 'Creando…' : 'Crear token'}</button>
      </div>
    </form>
  );
}

function NewTokenReveal({ token, onClose }: { token: ApiToken; onClose: () => void }) {
  const { toast } = useApp();
  const value = token.plain_text_token ?? '';
  const copy = async () => {
    try {
      await navigator.clipboard.writeText(value);
      toast('Copiado', 'El token está en tu portapapeles.');
    } catch {
      toast('No se pudo copiar', 'Selecciónalo y cópialo manualmente.', 'warn');
    }
  };
  return (
    <div className="card" style={{ borderColor: 'var(--ok, #16a34a)' }}>
      <div className="card-h"><strong>Tu nuevo token: {token.name}</strong></div>
      <div className="card-b" style={{ display: 'grid', gap: 10 }}>
        <Note kind="warn">Guárdalo ahora en un lugar seguro. Por seguridad no lo volveremos a mostrar; si lo pierdes, revócalo y crea otro.</Note>
        <div style={{ display: 'flex', gap: 8, alignItems: 'center' }}>
          <code className="mono" style={{ flex: 1, wordBreak: 'break-all', border: '1px solid var(--border)', borderRadius: 8, padding: '8px 10px', fontSize: 13 }}>{value}</code>
          <button type="button" className="btn sm" onClick={() => void copy()}>Copiar</button>
        </div>
      </div>
      <div className="card-f" style={{ display: 'flex', justifyContent: 'flex-end' }}>
        <button type="button" className="btn ghost sm" onClick={onClose}>Ya lo guardé</button>
      </div>
    </div>
  );
}

function TokenRow({ token, reload }: { token: ApiToken; reload: () => void }) {
  const { toast, dialogs } = useApp();
  const can = useCan();
  const [busy, setBusy] = useState(false);
  const expired = token.expires_at !== null && new Date(token.expires_at) < new Date();

  const revoke = () => {
    dialogs.confirm({
      title: 'Revocar token',
      body: <p>El token <strong>{token.name}</strong> dejará de funcionar de inmediato. Los programas que lo usen dejarán de tener acceso. Esto no se puede deshacer.</p>,
      okLabel: 'Revocar',
      danger: true,
      onOk: async () => {
        setBusy(true);
        try {
          await api.remove(token.id);
          toast('Token revocado', `${token.name} ya no tiene acceso.`);
          reload();
        } catch (err) {
          toast('No se pudo revocar', errorText(err), 'err');
        } finally {
          setBusy(false);
        }
      },
    });
  };

  return (
    <div style={{ display: 'flex', gap: 12, alignItems: 'center', justifyContent: 'space-between', flexWrap: 'wrap', border: '1px solid var(--border)', borderRadius: 8, padding: '10px 12px' }}>
      <div style={{ display: 'grid', gap: 4, minWidth: 0 }}>
        <div style={{ display: 'flex', gap: 8, alignItems: 'center', flexWrap: 'wrap' }}>
          <strong style={{ wordBreak: 'break-word' }}>{token.name}</strong>
          {expired ? <Chip kind="danger">Expirado</Chip> : null}
        </div>
        <div style={{ display: 'flex', gap: 6, flexWrap: 'wrap' }}>
          {token.abilities.map((a) => <Chip key={a}>{ABILITY_LABEL[a] ?? a}</Chip>)}
        </div>
        <small className="sub">
          {token.last_used_at ? `Último uso: ${fDateTime(token.last_used_at)}` : 'Nunca se ha usado.'}
          {token.expires_at ? ` · Expira: ${fDateTime(token.expires_at)}` : ' · No caduca'}
        </small>
      </div>
      {can('identity.api_token.delete')
        ? <button type="button" className="btn ghost sm" onClick={revoke} disabled={busy}>Revocar</button> : null}
    </div>
  );
}
