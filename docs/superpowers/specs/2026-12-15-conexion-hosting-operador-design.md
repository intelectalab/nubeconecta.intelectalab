# Diseño · Conexión rápida de hosting por el operador (descubrimiento WHM + enlace)

**Fecha:** 2026-12-15 · **Rama destino:** `feat/landing-blade` (o rama nueva `feat/inv-sync-hosting`)
**Módulos:** Inventory (M-INV), conector WHM (bloque H), panel admin.
**Enfoque elegido:** B (descubrimiento + pantalla pulida P-INV-03).

---

## 1. Intención y porqué

Hoy un cliente ve su portal vacío (sin servicios, sin cPanel) hasta que alguien aprovisiona a mano;
los servicios solo nacen al aprobar un pedido, y para que el botón "Entrar a cPanel" funcione hace
falta una fila `hosting_accounts` enlazada a una cuenta WHM real. Enlazarla hoy exige teclear el
usuario a mano (o, como se hizo con bryan costa, insertar por SQL).

El objetivo es que **el operador conecte servicios de hosting rápido**, descubriéndolos
automáticamente desde WHM y asignándolos al cliente con un par de clics, para que el cliente —que no
es técnico— vea su hosting y su cPanel ya funcionando **sin hacer nada técnico**. El cliente no
"conecta" nada: lo ve ya conectado.

Esta es la vía que **la documentación ya diseña** (M-INV: `SyncResellerAccounts`, pantalla P-INV-03
"Cuentas de hosting"; docs/08 y docs/00: `listAccounts()` del conector WHM). Se descartó el
autoservicio del cliente por ir contra el modelo del portal (M-PRT: "panel de consulta", lista
cerrada de acciones; la asignación de recursos la hace una persona, a propósito, por ser la frontera
de confianza).

## 2. Objetivos / No-objetivos / Anti-objetivos

**Objetivos**
- `listAccounts()` en el conector WHM: traer las cuentas reales del reseller.
- "Sincronizar ahora": crear/actualizar `hosting_accounts` desde WHM (upsert, sin borrar; lo ausente
  pasa a `not_found`).
- Pantalla P-INV-03 pulida: columnas de la spec (cliente, servicio, disco, suspendida, `not_found`,
  última sincronización) y acción **"Enlazar a cliente/servicio" con sugerencia automática por
  correo** (empata el correo de contacto de la cuenta WHM con la ficha del cliente).
- Acciones por cuenta: Entrar a cPanel, Suspender/Reactivar.
- Resultado medible: tras sincronizar, el operador ve las ~76 cuentas reales y, al enlazar una al
  servicio del cliente, el botón "Abrir mi panel de hosting" del portal funciona de verdad.

**No-objetivos (fase siguiente)**
- Job programado `SyncResellerAccounts` cada 6 h + tabla `sync_runs` + alertas de `not_found`
  (queda como seguimiento corto; la sincronización por ahora es manual con un botón).
- Descubrimiento de dominios (ya existe el import CSV / `import-domains`; no se toca).
- "Crear cuenta en el proveedor" desde esta pantalla (el conector ya tiene `createAccount`; se
  puede sumar después, pero no es necesario para el onboarding de cuentas existentes).
- Autoservicio del cliente en el portal.

**Anti-objetivos (sería un fracaso aunque "funcione")**
- Auto-asignar un cliente sin que una persona confirme (riesgo de enlazar la cuenta a quien no es).
- Que la sincronización **borre** o pise asignaciones (`service_id`/`customer_id`) ya hechas a mano.
- Filtrar el token WHM o la URL de sesión en logs/respuestas.

## 3. Restricciones

- El conector WHM es **configuración global** (`hub.provisioning.hosting.whm`, vía
  `WhmConnector::fromConfig()`): hay **un** reseller, sin vínculo a una fila `hosting_nodes`. Para
  el MVP la sincronización exige **exactamente un nodo tipo `reseller`** y sincroniza contra ese; si
  hay cero o más de uno, el endpoint **rechaza** con un mensaje claro ("Configure un único nodo
  reseller para sincronizar") en vez de arriesgar importar las cuentas del reseller global sobre el
  nodo equivocado. (El conector por-nodo queda para una fase futura.)
- **Nunca marcar en masa `not_found`:** el upsert solo marca ausentes como `not_found` cuando la
  llamada a WHM **tuvo éxito y devolvió ≥1 cuenta**. Si el conector no está configurado, devuelve
  error, o la lista viene vacía, el sync **aborta sin tocar nada** (no mass-flag).
- Idempotencia: el upsert empata por `(hosting_node_id, username)` (índice único ya existente). No
  duplica; no borra; una cuenta que desaparece en WHM queda `not_found` y nunca se elimina.
- **Concurrencia:** el sync actualiza directo dentro de su transacción (no usa el PATCH con versión
  optimista) para no provocar 409 falsos a un operador que edita a la vez; bumpea `version`.
- **Transiciones de estado en el sync:** una cuenta `terminated` que reaparece en WHM **se deja
  `terminated`** (no se revive); una `not_found` que vuelve se revive a `active`/`suspended` según
  WHM.
- Nunca sobrescribir `service_id`/`customer_id` de una cuenta ya enlazada durante la sincronización.
- Acciones de escritura del conector (suspender/reactivar) siguen apagadas por defecto y auditadas.
- Pruebas solo en dev contra el Postgres desechable (`hub_test`), nunca contra prod. Despliegue por
  bundle.
- Lenguaje llano orientado al cliente/operador en la UI (sin siglas crudas).

## 4. Enfoques considerados

- **A — Solo descubrimiento (MVP mínimo).** `listAccounts()` + "Sincronizar ahora"; se reutiliza la
  pantalla tal cual (el operador enlaza con el formulario actual por UUID). Lo más rápido, pero sin
  la sugerencia por correo ni las columnas/acciones de la spec; el enlace sigue siendo tosco.
- **B — Descubrimiento + pantalla pulida (ELEGIDO).** A, más la pantalla a nivel P-INV-03: columnas
  de la spec, "Enlazar" con sugerencia por correo (el operador confirma en vez de buscar), y
  acciones Entrar a cPanel / Suspender-reactivar. Es la experiencia de onboarding completa que
  diseña la doc; la sincronización sigue siendo manual. **Por qué:** logra el "conectar rápido" con
  el auto-sugerido, hace funcionar el cPanel, y no se sale del modelo de la doc.
- **C — Spec completa.** B + job programado cada 6 h + `sync_runs` + alertas `not_found`. Más fiel a
  la doc pero más de lo necesario para desbloquear el onboarding ahora; su parte barata (el
  programado) se deja como seguimiento.

## 5. Cómo se construye (decisiones tomadas)

### 5.1 Backend

1. **`WhmGateway::listAccounts(): array`** + implementación en `WhmConnector`:
   - Llama `listaccts` (el conector ya lo usa en `testConnection()`; los datos vienen en
     `raw.data.acct`).
   - Devuelve una lista normalizada por cuenta: `username`, `primary_domain`, `contact_email`,
     `suspended` (bool desde 0/1), `disk_used_mb`, `disk_quota_mb`, `plan`.
   - **Parseo de WHM:** `diskused`/`disklimit` llegan como cadenas ("12M", "500M", "unlimited",
     "0") → convertir a enteros MB; `"unlimited"`/vacío → `null` (cuota ilimitada). `email`/
     `contactemail` vacío o placeholder → `null`. Si WHM no trae `domain` (raro), `primary_domain`
     cae al `username` (la columna es NOT NULL).
   - `UnconfiguredWhmConnector::listAccounts()` devuelve `[]`.
2. **Migración** `add_hosting_accounts_contact_email`: añade `contact_email text NULL` a
   `hosting_accounts` (idempotente, patrón raw PostgreSQL) + al `$fillable`/`casts` del modelo y a
   `database/schema.sql`. (`last_synced_at` ya existe.)
3. **`SyncResellerAccountsService`** (acción): recibe un `hosting_node` reseller; llama
   `listAccounts()`; en transacción, por cada cuenta hace upsert por `(hosting_node_id, username)`:
   - Nueva: `status` = `suspended? 'suspended' : 'active'`, `primary_domain`, `disk_used_mb`,
     `disk_quota_mb`, `contact_email`, `last_synced_at=now`, `service_id=null`, `customer_id=null`.
   - Existente: actualiza disco/estado/dominio/contact_email/last_synced_at **sin tocar**
     `service_id`/`customer_id`.
   - Las cuentas del nodo que estaban y ya no vienen → `status='not_found'` (no se borran).
   - Devuelve conteos `{creadas, actualizadas, no_encontradas}`.
4. **Endpoint** `POST /api/v1/admin/inventory/hosting-nodes/{id}/sync-accounts` (whereUuid), que
   resuelve el nodo, exige que sea `reseller`, ejecuta el servicio y responde los conteos.
   **Permiso:** `inventory.hosting_account.create` (ya existe; evita tocar los seeds de permisos).
   Idempotente; registra en auditoría (sin secretos).
5. **Sugerencia por correo:** `HostingAccountResource` incluye `suggested_customer`
   (`{id, name}` o `null`) cuando `customer_id` es null: busca en `customers` por
   `lower(email) = lower(contact_email)` dentro de la organización. Reglas: `contact_email` vacío →
   `null`; **si empatan varios clientes (correo compartido/duplicado) → `null`** (ambiguo, el
   operador elige). Se precarga en el índice con un `whereIn` de los `contact_email` de la página
   (sin N+1).
6. **Enlace consistente (validación de servidor en el `update`/enlazar):**
   - Al enlazar con un `service_id`, el `customer_id` se **deriva del servicio** (se ignora/valida
     contra el enviado): nunca se enlaza a un cliente que no sea el dueño del servicio
     (anti-objetivo).
   - **Un servicio no puede tener dos cuentas de hosting activas** (el portal resuelve el cPanel con
     `service_id → first()`): rechazar el enlace si el servicio ya tiene otra cuenta activa.
   - `resource_id` queda `null` para las cuentas sincronizadas (la fila base en `resources`/CMDB no
     es parte del MVP).
7. **Entrar a cPanel (admin):** nuevo endpoint `POST /inventory/hosting-accounts/{id}/cpanel-session`
   gateado por `inventory.hosting_account.login` (ya existe en permissions.json). Reusa
   `WhmGateway::createUserSession(username)` directamente por **usuario de la cuenta** (no por
   servicio, así sirve también para cuentas aún sin enlazar). Mismas salvaguardas que el portal:
   auditoría, `Cache-Control: no-store`, y **la URL de sesión nunca se registra**.
8. **Suspender/Reactivar:** solo afectan la **cuenta de hosting** (WHM `suspendAccount`/
   `unsuspendAccount` + `hosting_accounts.status`); **no** cascada a facturación ni a
   `services.status` (eso es ciclo de vida de Services, aparte). Gateado por permiso. Si añade
   fricción, puede quedar para el final de la implementación.

### 5.2 Frontend (panel · Infraestructura → Inventario → pestaña **Cuentas**)

Se amplía el componente `Accounts`/`AccountForm` de `InfraView.tsx` (ya existe):
1. **"Sincronizar ahora":** botón que, si hay varios nodos reseller, pide elegir nodo; si hay uno,
   lo usa directo → llama al endpoint → toast con los conteos → refresca. Gated por
   `inventory.hosting_account.create`.
2. **Columnas P-INV-03:** cliente, servicio, disco usado/cuota, suspendida, estado con `not_found`
   resaltado, última sincronización (además de usuario/dominio/nodo ya presentes). Se añade un
   filtro **"Sin enlazar"** (`filter.unlinked` = `customer_id` null) para el caso de onboarding
   (ver solo las que faltan por asignar), más el filtro de estado ya existente.
3. **"Enlazar a cliente/servicio":** diálogo que muestra la **sugerencia** ("Parece de: *bryan
   costa* — Confirmar") cuando hay `suggested_customer`, con selector para elegir/cambiar cliente y
   servicio; guarda con el endpoint `update` existente. (Sustituye los inputs de UUID crudos.)
4. **Acciones por fila:** Entrar a cPanel (admin) y Suspender/Reactivar, según permisos.

### 5.3 Pruebas (dev, Postgres desechable)

- `WhmConnector`/gateway falso: `listAccounts()` mapea correctamente `data.acct`.
- `SyncResellerAccountsService`: crea nuevas, actualiza sin pisar asignaciones, marca `not_found`,
  conteos correctos, idempotente al reejecutar.
- `suggested_customer`: empata por correo (case-insensitive), null si no hay match o ya está
  asignada.
- Endpoint: 404 nodo ajeno/otro tipo; permiso; respuesta con conteos.

## 6. Decisiones resueltas en la revisión de constructor

Tras una revisión del diseño, estas se fijaron (antes estaban abiertas):

- **Permiso de sincronizar y de enlazar:** reutilizar `inventory.hosting_account.create` para
  sincronizar (sin tocar seeds de permisos); el enlace usa el `update` existente.
- **Un solo nodo reseller** para el MVP; rechazar si hay cero o varios (ver §3).
- **No mass-flag `not_found`:** abortar el sync ante error/no-configurado/lista vacía (ver §3).
- **Entrar a cPanel (admin):** se construye un endpoint nuevo por usuario de cuenta (ver §5.1.7).
- **Suspender/Reactivar:** solo la cuenta de hosting, sin cascada a facturación (ver §5.1.8).
- **Enlace:** `customer_id` derivado del servicio; una sola cuenta activa por servicio;
  `resource_id` null (ver §5.1.6).
- **Sugerencia por correo:** vacío o empate múltiple → `null` (ver §5.1.5).

## 7. Qué queda a criterio del constructor

- Detalle de UI de la selección cuando (más adelante) haya varios nodos reseller; en el MVP es uno.
- Forma exacta del diálogo "Enlazar" (modal con sugerencia + selectores) y de las columnas en móvil.
- Si Suspender/Reactivar se incluye en el primer corte o se cierra al final (ver §5.1.8).
