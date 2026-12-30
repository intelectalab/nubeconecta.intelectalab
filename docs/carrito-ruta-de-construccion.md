# Ruta para construir el carrito — primero hosting + dominio

> Documento de trabajo para quien construya el carrito (épica 345). Resume el orden de
> construcción, qué deja funcionando cada tramo y las pruebas mínimas. El detalle completo está en
> el brief `nubeconecta-carrito-brief` (documentos 01–14). En caso de duda manda el brief y las
> fuentes de verdad del kit (`docs/01`, `schema.sql`, `openapi.yaml`).

La meta del **primer hito**: que un cliente pueda meter **hosting + dominio en un carrito,
confirmar y pagar**, de punta a punta. Lo demás (más tipos de producto, carrito abandonado, modo
por marca) viene después sin bloquear esto.

## Estado (30-12-2026)

- **Tramo 0 — HECHO** (sin desplegar). Migración idempotente `2026_12_30_100000_create_cart_tables.php`
  (reproduce `schema.sql`, grants a `hub_app`), modelos `Cart`/`CartItem`/`CheckoutSession`
  (módulo Orders, scope por organización), pruebas `CartTablesTest` (aislamiento + `CHECK`).
- **Tramo 1 — HECHO** (sin desplegar). `CartService` + `PublicCartController` + `PublicCartResource`,
  rutas `public/carts*` (ya en el contrato), limitador `public-carts`. Pruebas `PublicCartTest`
  (flujo, RN-ORD-019, cupón de otra marca 422, cuadre de totales, aislamiento).
- **Tramo 2 — HECHO** (sin desplegar). `CartService::addDomain` para `register`/`transfer`/`existing`;
  disponibilidad real con `DomainLookup` (Contract de Domains; RN-ORD-020: nunca «disponible» sin
  confirmación), precio NETO de `domain_tld_prices` (años 1–10), el dominio cuelga del hosting por
  `parent_item_id` (quitar el hosting lo quita). **El código EPP de un traslado NO se guarda en el
  carrito**: se pide al pagar (Tramo 3), y el precheck estricto del registrador también. Pruebas
  `PublicCartDomainTest` (register ligado al hosting, registrador sin confirmar → 422, quitar hosting
  quita dominio, dominio propio sin cargo).
- **Tramo 3a — HECHO** (sin desplegar). La **confirmación** de la compra, sin cobro todavía.
  `CheckoutSessionService::createFromCart` congela el carrito en una `checkout_session` (snapshot +
  total), exige términos y captcha (si está activo), acepta los documentos legales
  (`legal_acceptances`), aplica las reglas de **revisión manual** (`orders.online.manual_review_rules`:
  tope por monto, por nº de dominios; país y correo desechable quedan marcados para el 3b) y el límite
  de compras abiertas de cliente nuevo, e impone **una sola compra activa por carrito** e
  **idempotencia** por `Idempotency-Key`. Superficie de portal: `POST/GET /portal/checkout-sessions`
  y `/cancel` (permisos `portal.order.create/view`), `PortalCheckoutSessionResource` sin datos
  internos. Pruebas `CheckoutSessionTest` (crea sesión con total congelado, una activa por carrito 409,
  idempotencia, revisión manual por tope, carrito vacío 422, términos obligatorios, cancelar).
- **Tramo 3b — HECHO** (sin desplegar). El **cobro** con tarjeta y la **finalización**.
  `POST /portal/checkout-sessions/{id}/pay` → contrato `Orders\Contracts\CheckoutPayments`,
  implementado en `WebConnector\Services\CheckoutSessionPayments` (el orquestador de venta en línea).
  Arma el borrador de factura con el **total CONGELADO** del `snapshot` (líneas, no catálogo: lo
  mostrado es lo que se cobra; el cupón rebaja la línea del plan principal), lo marca autoservicio con
  `custom.checkout_session_id`, reserva el cupón y arranca Mercado Pago (`CardPaymentService::start`,
  RN-BIL-074: el comprobante se emite al pagarse). La sesión pasa a `awaiting_payment`. Al pagarse
  (webhook → `InvoicePaid`), el **mismo** listener `FulfillSelfServiceCheckout` crea el pedido y los
  servicios `pending`, deja la **tarea asistida** del dominio (ya verificado disponible en T2) y
  **cierra la sesión** (`completed` con pedido/pago/fechas, o `paid` si el plan ya no existe), en el
  mismo commit (sin carrera entre listeners). Solo tarjeta en este tramo; PayPal/voucher/revisión-admin
  después. Pruebas `CheckoutPaymentTest` (total congelado 2348 + `awaiting_payment`; pago completo →
  `completed` + pedido + comprobante `paid`; doble pago reusa el borrador; sesión anulada no se paga).

**Pendiente del Hito 1:** UI (Hito 2, el configurador/landing que redirige al carrito y la página del
carrito) y carrito abandonado/modo marca (Hito 3). Aprobación de `manual_review` desde el panel
(rutas `admin/checkout-sessions/{id}/approve|reject` del contrato) para cobrar una compra marcada.

**Decisión de superficie (clave):** el carrito es la superficie **central por host**
(`/public/carts/{token}`, mismo origen, organización por `ResolveTenantFromHost`, precio por el
servidor), **no** el widget embebido. El allowlist del token embed (`AuthenticateWpSite::isEmbedRoute`)
solo permite ciertos GET/POST y CORS `GET, POST`: el widget cross-origin **no** puede hacer
PATCH/DELETE. Por eso el widget/configurador solo arma la selección y **redirige** a la página del
carrito (el «modo redirección» del Hito 3). El `CartService` es agnóstico de superficie: una variante
con token embed se puede añadir luego sin cambiar el servicio.

**Base de partida (verificado contra el código, 30-12-2026):** las 3 tablas (`carts`, `cart_items`,
`checkout_sessions`) **ya están en `database/schema.sql`**; los 6 permisos (`orders.cart.view`,
`orders.checkout_session.view/approve/update`, `portal.order.create/view`) y los 12 ajustes
`orders.online.*` **ya existen** en los seeds; y **no hay nada de código** (solo las menciona
`KpiSpecs`). Se copia el esquema a una migración y se programa encima, reutilizando dominios,
cupones, pago y aprovisionamiento ya construidos.

---

## Hito 1 — Hosting + dominio vendibles por carrito

### Tramo 0 · Cimiento (dentro de la historia 346)
- **Migración** de `carts`, `cart_items`, `checkout_sessions` copiada tal cual de `schema.sql`.
  **Sin RLS** (decidido 29-12): aislamiento por el scope global de la app, como el resto de
  producción. Permiso del usuario de la app sobre las 3 tablas (`hub:db:app-user`).
- **Modelos** (módulo Orders) con scope por `organization_id`.
- *Pruebas:* aislamiento por organización; los `CHECK` del esquema se respetan.

### Tramo 1 · Carrito de hosting (historia 346)
- **Servicio del carrito** + endpoints públicos: `POST /public/carts`, `GET /public/carts/current`,
  `POST/PATCH/DELETE .../items`, `.../coupon`, `PATCH .../current` (moneda, correo de contacto).
- Carrito **anónimo** por token (solo su `sha256` en `token_hash`): cookie en el carrito central,
  cabecera `X-Hub-Cart` desde el widget.
- **El precio lo fija el servidor** desde el catálogo vigente (el navegador nunca lo envía). La
  **marca de origen** queda en el carrito. Cupón reutiliza el endpoint existente.
- *Deja funcionando:* armar un carrito de hosting, ver líneas y total.
- *Pruebas:* un precio enviado por el navegador se ignora (**RN-ORD-019**); cupón de otra marca →
  **422**; `total = subtotal − descuento + impuesto`; aislamiento por org.

### Tramo 2 · El dominio dentro del carrito (historia 347)
- `POST .../items` con `domain_action`: **`register`** (consulta real a `DomainPurchaseService`,
  guarda `availability_checked_at`; si el registrador no responde → **422**, no se agrega),
  **`transfer`** (código EPP), **`existing`** (usar el mío, no se cobra).
- El dominio **cuelga del hosting** (`parent_item_id`): quitar el hosting quita su dominio.
- Periodo de registro **1–10 años** leyendo `domain_tld_prices.years`. Límite de consultas por
  IP/hora (ajuste ya existe).
- *Deja funcionando:* hosting **+ dominio** en el mismo carrito.
- *Pruebas:* no se guarda un `register` sin consulta previa (lo impide el `CHECK`); registrador
  caído no da disponible (**RN-ORD-020**); quitar hosting quita su dominio.

### Tramo 3 · Confirmar y pagar (historias 348, 349, 350)
- `POST /portal/checkout-sessions` **congela el total** en `snapshot`, liga al cliente, registra
  **términos + correo verificado + captcha** (ya construidos), evalúa riesgo.
- **Pago** con tarjeta / PayPal / voucher **reutilizando lo existente** (`CardPaymentService`,
  webhooks). Comprobante solo con pago confirmado (`draftForCheckout`, RN-BIL-074/075).
- Al validarse el pago → **pedido + factura + aprovisionamiento + bienvenida** con
  `OnlineOrderService`. **Un solo pedido aunque el webhook se repita** (índice único).
- *Deja funcionando:* **compra real de hosting + dominio de principio a fin.**
- *Pruebas:* no se paga sin correo verificado (lo impide el `CHECK`); webhook repetido no crea
  segundo pedido (**RN-ORD-022**); la IP se guarda solo como hash (**RN-ORD-021**).

> **Al terminar el Hito 1 ya se vende hosting+dominio por carrito.** Los demás tipos siguen
> mostrando «Solicitar cotización», como hoy.

---

## Hito 2 — Pantallas y gestión interna
- **UI del carrito** (P-ORD-08/09/10/11): configurar, revisar, cuenta, pagar, confirmación.
- **Panel interno:** «Carritos» (P-ORD-06, ventas) y «Compras en línea / revisión manual»
  (P-ORD-07, finanzas). Antifraude y revisión de compras atípicas (351, 352). Aprobar/rechazar
  exige motivo; ventas no aprueba.

## Hito 3 — Recuperación y modo por marca
- **Carrito abandonado** con un solo aviso y solo con consentimiento (353).
- **Modo por marca** (`web_connector.embed.cart_mode` = `redirect`/`embedded`): primero redirigir
  en todas, y a AlojamientoPlus el modo embebido cuando esté probado.

## Después — ampliar el catálogo
- Más tipos al carrito (correo, SSL, reseller…), y **VPS/servidores con región** (opción A +
  columna `products.family_code`) e imágenes de SO. Tramo 4+ del brief.

---

## No es parte de construir el carrito, pero gatea el cobro real
- **Mercado Pago productivo** (hoy sandbox) — para cobrar de verdad.
- **Aprovisionamiento automático WHM** (`hosting_package_specs.whm_package` + driver=whm) — si no,
  cada venta cae en tarea asistida (estado de hoy).

Ambos son independientes: el carrito se construye y se prueba entero en sandbox antes de
encenderlos.
