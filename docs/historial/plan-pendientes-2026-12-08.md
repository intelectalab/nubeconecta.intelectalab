# Plan de pendientes — NubeConecta

> Escrito para: tú (decisión de prioridades), reutilizable para el jefe.
> Fecha: 2026-12-08. Rama actual: `feat/checkout-fixes-upsell`.
> Base: auditoría doc↔código verificada a mano (rutas, `routes/console.php`, modelos) + pendientes conocidos.

El sistema es un **MVP en producción**. Lo que sigue separa (A) lo que depende de ti fuera del código, (B) brechas reales de código priorizadas, y (C) lo que siempre fue "futuro" y conviene aparcar formalmente.

---

## A. Pendientes tuyos (externos — no son código)

Sin esto, lo ya construido no llega a producción o queda en riesgo.

1. **Abrir el PR** de `feat/checkout-fixes-upsell` → `main`. Requiere `gh auth login` de tu parte; luego yo corro `gh pr create`.
2. **Desplegar la rama**, recordando en el deploy:
   - Re-sembrar `NotificationsSeeder` (plantillas nuevas de avisos).
   - Rebuild de la imagen por el paquete S3 (`league/flysystem-aws-s3-v3`).
   - **No activar Contabo** sin una prueba supervisada (cada activación = compra real).
   - **Revertir Mercado Pago** a credenciales de PRODUCCIÓN + webhook secret de producción.
   - **Revocar** el token cPanel/WHM que quedó expuesto.
3. **Go-live de integraciones** (cuando tengas credenciales):
   - **S3**: crear bucket + `AWS_*` + `*_DISK=s3` + rebuild.
   - **Hosting WHM**: `WHM_*` + `HUB_HOSTING_PROVISIONER=whm` + `HostingPackageSpec.whm_package` por producto + prueba.
   - **VPS Contabo**: 4 credenciales + `provider_plan_ref` por producto + prueba de compra supervisada.
   - **Dominios**: cargar credenciales de registrador en la Bóveda + autorizar la IP del VPS en Namecheap + confirmar puntos NO VERIFICADOS (ver §B6).

---

## B. Brechas reales de código (priorizadas: core y barato primero)

Orden recomendado por relación valor/esfuerzo y dependencias.

### B1. CRUD de cupones (admin) — **ESFUERZO BAJO, VALOR ALTO**
- **Estado:** la lógica de cupones ya existe y se aplica en `CheckoutService` e `InvoiceService`; hay tabla `coupons` y se exponen en la landing. **Falta solo** el CRUD de administración para crearlos/editarlos/desactivarlos desde el panel.
- **Alcance mínimo:** `CouponController` (admin) + rutas + Resource + validación + pestaña en la SPA admin. Permiso `billing.coupon.*` (verificar si ya existe en roles).
- **Dependencias:** ninguna. **Riesgo:** bajo (no toca el flujo de cobro, solo lo alimenta).
- **Prueba de terminado:** crear un cupón desde el panel → aplicarlo en un checkout → se refleja en la factura.

### B2. Evaluación automática de SLA — **ESFUERZO MEDIO, VALOR ALTO (core soporte)**
- **Estado:** hay CRUD de `sla-policies` y sus `targets`, pero **nadie las evalúa**: no hay job, ni alerta al acercarse al límite, ni marca de incumplimiento.
- **Alcance mínimo:** job `CheckSlaBreaches` (cada 5–15 min en `routes/console.php`) que, por ticket abierto, calcule el tiempo contra su política y marque `sla_breached` + emita alerta/notificación al 75 % y al 100 %. Columna/campo de estado SLA en `tickets` (verificar si el esquema canónico ya lo tiene).
- **Dependencias:** ninguna. **Riesgo:** medio (definir bien el reloj: horario laboral vs 24/7, pausas por "esperando al cliente").
- **Prueba:** ticket que supera el objetivo → queda marcado y genera alerta; uno dentro de plazo, no.

### B3. Suspensión automática de servicios por mora — **ESFUERZO MEDIO, VALOR ALTO**
- **Estado:** la suspensión depende hoy de la secuencia de cobranza (`DunningSuspendDue`) + acción manual. No existe `SuspendOverdueServices` ni propuesta de baja (`ProposeTerminations`).
- **Alcance mínimo:** job diario `SuspendOverdueServices` que suspenda servicios con factura vencida pasado el umbral (ajuste), usando `ServiceLifecycle::suspend` ya existente; respetar la regla "dominios no se suspenden". Opcional fase 2: `ProposeTerminations` con aprobación.
- **Dependencias:** se apoya en Billing/dunning ya hecho. **Riesgo:** medio-alto (es destructivo para el cliente; debe ser conservador y auditable, con aviso previo — los avisos de estado de servicio ya están cableados).
- **Prueba:** servicio con factura vencida + umbral cumplido → suspendido con auditoría y correo; sin mora, intacto.

### B4. Reembolsos / contracargos / conciliación (Billing) — **ESFUERZO ALTO, core financiero**
- **Estado:** `refund` existe solo en el conector Mercado Pago y el contrato; **no hay flujo ni endpoint**. Sin contracargos (`payment_disputes`) ni conciliación de extracto/pasarela.
- **Alcance mínimo (por fases):**
  1. Reembolso: `POST /admin/payments/{id}/refunds` (permiso `billing.refund.authorize` + MFA reciente) → llama al conector → registra el reembolso y ajusta saldos.
  2. Contracargos: ingesta por webhook de la pasarela → `payment_disputes` + alerta a finanzas.
  3. Conciliación: `SyncCardGatewaySettlements` + importar extracto CSV.
- **Dependencias:** Mercado Pago en vivo (ya está). **Riesgo:** alto (dinero real; idempotencia y auditoría estrictas).

### B5. LRC: plazos de reclamos + flujo ARCO — **ESFUERZO MEDIO-ALTO, cumplimiento legal (Perú)**
- **Estado:** existe exportar/borrar datos (`PrivacyController` en Customers) y reclamos (`Complaint`). Falta el **flujo ARCO formal** (solicitud con verificación de identidad, plazos legales, anonimización) y los jobs `CheckComplaintDeadlines` / `CheckPrivacyRequestDeadlines` / `AnonymizeExpiredComplaints`.
- **Alcance mínimo:** modelo `PrivacyRequest` + flujo de verificación + jobs de plazo (acuse, alerta por vencer, anonimización) en el cron.
- **Dependencias:** notificaciones (hecho). **Riesgo:** medio; es sensible legalmente, conviene validar el detalle con el negocio.

### B6. Enchufar los conectores ya andamiados (Dominios/Hosting/VPS) — **ESFUERZO MEDIO, bloqueado por credenciales**
- **Estado:** conectores Namecheap/NameSilo (nuevo), WHM y Contabo ya construidos en modo manual. Falta el **job que los use**: `SyncDomains` (vencimiento/estado), disponibilidad en el carrito, y el cableado de credenciales desde la Bóveda por `provider_account`.
- **Alcance mínimo:** `SyncDomains` diario (lee credenciales de la Bóveda, actualiza `registry_expires_at`, marca desaparecidos) + conciliación/huérfanos. No construir sin confirmar los puntos NO VERIFICADOS de `docs/08` (requisitos de API en producción, tasas, operaciones exactas).
- **Dependencias:** §A3 (credenciales). **Riesgo:** medio.

### B7. Correo entrante → ticket + macros — **ESFUERZO MEDIO-ALTO**
- **Estado:** sin `FetchInboundMail` ni ruta inbound; sin respuestas predefinidas/macros.
- **Alcance mínimo:** ingesta de correo entrante (buzón/webhook del proveedor) → crea/añade al ticket; macros = plantillas de respuesta reutilizables.
- **Dependencias:** proveedor de correo entrante (definir). **Riesgo:** medio.

---

## C. Futuro / no-MVP (aparcar formalmente)

Están ausentes y **siempre fueron fuera del MVP**. Construir solo cuando el negocio lo justifique:

- **AIA** — asistente con IA.
- **MAP** — mapa de servicios (habilita impacto en tickets y oportunidades).
- **SAA** — instancias SaaS (hoy Tenancy solo tiene planes/inquilinos).
- **WRK** — horas, bolsa de horas, tareas recurrentes, solicitudes de cambio.
- **SAL** — PDF de cotización, WhatsApp, Meta Lead Ads, afiliados/comisiones.
- **FIN** — reconocimiento de ingresos y costos automáticos (depende de B4/WRK).
- **DSH** — snapshots históricos de KPI (hoy se calculan en vivo).
- **Jobs de sincronización** de inventario/cloud/correo (dependen de conectores y credenciales).

---

## Orden sugerido de ataque (código)
1. **B1 cupones** (rápido, valor inmediato).
2. **B2 SLA** (core soporte, las políticas ya existen).
3. **B3 suspensión por mora** (cierra el ciclo de cobranza).
4. **B6 SyncDomains** cuando lleguen credenciales.
5. **B4 reembolsos** (alto valor pero mayor cuidado).
6. **B5 ARCO** y **B7 correo entrante** según prioridad del negocio.

Cada ítem se entrega en su propio commit con la suite verde antes de commitear (tests en dev contra `hub_test`, nunca `hub_app`).
