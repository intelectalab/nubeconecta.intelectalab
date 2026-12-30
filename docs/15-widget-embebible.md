# 15 — Widget embebible `hub-embed.js` para webs a medida

> Módulo WCN. Fuente: `docs/00` §28 y el análisis comercial §23 ("Situación del reseller: tiene web a medida"). Complementa el plugin Hub Connector (`docs/13`): mismos datos, mismas reglas, pero para cualquier página HTML, React, Vue, Laravel o Next.js que no sea WordPress.

## 1. Propósito y límites

- Mostrar en una web que no es WordPress los mismos bloques que dan los shortcodes: planes y precios, comparador, buscador de dominios con WHOIS, servidores, paquetes, promociones, contacto, documentos legales, estado del servicio, formularios y el botón de contratar que lleva al carrito del sistema.
- Todo se lee del sistema en vivo: ningún precio ni dato se copia a la web del proveedor.
- **No incluye:** el asistente con IA dentro del widget (se abre el del portal en otra pestaña), escribir datos que no sean formularios o la hoja del Libro de Reclamaciones, ni personalizar el HTML interno de los bloques (solo tokens de diseño).

## 2. Cómo lo instala el proveedor

1. En P-WCN-01 elige **Conectar sitio → Web a medida**: nombre, URL pública y orígenes permitidos (hasta `web_connector.embed.max_origins`, por ejemplo `https://www.miempresa.pe` y `https://miempresa.pe`). El sitio se crea con `wp_sites.kind = embed` y queda `active` sin prueba de webhook.
2. En P-WCN-02 crea una **clave publicable** (`wp_site_tokens.scope = embed`). Se muestra una sola vez junto al fragmento listo para copiar.
3. Pega el fragmento en su web:

```html
<script src="https://<dominio-del-sistema>/embed/v1/hub-embed.js"
        data-hub-key="pk_live_XXXXXXXXXXXXXXXX" defer></script>

<div data-hub-block="planes" data-tipo="hosting" data-ciclo="anual" data-columnas="3"></div>
<div data-hub-block="whois"></div>
```

4. El generador de shortcodes (P-WCN-03) tiene la pestaña **Web a medida**, que entrega para cada bloque el `<div data-hub-block>` equivalente con sus atributos.

## 3. Bloques

Cada bloque equivale a un shortcode y acepta sus mismos atributos, en `data-*` con guiones (`docs/13` §8).

| `data-hub-block` | Shortcode equivalente | Endpoint que lee |
| --- | --- | --- |
| `planes` | `[hub_planes]` | `GET /public/wp/catalog/plans` |
| `plan` | `[hub_plan]` | `GET /public/wp/catalog/plans/{id}` |
| `comparador` | `[hub_comparador]` | `GET /public/wp/catalog/compare` |
| `paquete` | `[hub_paquete]` | `GET /public/wp/catalog/bundles/{id}` |
| `dominios` | `[hub_dominios]` | `GET /public/wp/catalog/domain-prices` |
| `buscar-dominio` | `[hub_buscar_dominio]` | `GET /public/domain-availability` |
| `whois` | `[hub_whois]` | `GET /public/wp/whois`. Atributos `data-tlds`, `data-titulo`, `data-sugerencias`, `data-mostrar-whois` y `data-comprar` (página propia de compra o contacto; recibe `?dominio=`). Sin ella, compra en la misma página si está activa |
| `servidores` | `[hub_servidores]` | `GET /public/wp/servers` |
| `promocion` | `[hub_promocion]` | `GET /public/wp/promotions/{id}` |
| `contacto` | `[hub_contacto]` | `GET /public/wp/contact` |
| `documento-legal` | `[hub_documento_legal]` | `GET /public/wp/legal-documents/{kind}` |
| `estado` | `[hub_estado_servicios]` | `GET /public/wp/service-status` |
| `formulario` | `[hub_formulario]` | `GET /public/wp/forms/{code}` y `POST /public/web-forms/{code}/submissions` |
| `libro-reclamaciones` | `[hub_libro_reclamaciones]` | `GET /public/wp/complaint-form` (el envío abre la hoja del sistema) |
| `boton-contratar` | `[hub_boton_contratar]` | `POST /public/wp/checkout` (§4.1). `data-plan` acepta el código del plan |
| `configurador` | — (solo widget) | `GET /public/wp/catalog/plans`, `/checkout/addons`, `/checkout/coupon`, `/checkout/domain` y `POST /public/wp/checkout` (§4.2). Página de compra que personaliza el servicio antes de pagar |
| `moneda` | `[hub_selector_moneda]` | Sin llamada: cambia la moneda de los bloques de la página |

`[hub_asistente]` no tiene bloque: el widget no incluye el asistente (§1).

## 4. Arquitectura del script

- Un solo archivo `hub-embed.js` (ES2019, sin dependencias, menos de 45 KB comprimido), servido por el sistema con versión en la ruta (`/embed/v1/`) e integridad publicada (`integrity` opcional para quien fije versión, `/embed/v1.2.0/hub-embed.js`).
- Cada bloque se dibuja dentro de un **Shadow DOM** para que el CSS de la web del proveedor no lo rompa ni lo rompa el widget.
- Estilos con variables CSS que toman el tema publicado de la marca (`brand_theme_versions`); el proveedor puede sobreescribir solo las variables documentadas (`--hub-color-primario`, `--hub-color-texto`, `--hub-fuente`, `--hub-radio`) desde su propia hoja de estilos.
- Las peticiones van al sistema con `Authorization: Bearer <clave publicable>` desde el navegador. El sistema exige que `Origin` esté en `wp_sites.allowed_origins` y responde CORS solo a ese origen.
- Caché en el navegador según `Cache-Control` y `ETag` del sistema (`web_connector.embed.cache_seconds`); una sola petición por endpoint y combinación de parámetros aunque haya varios bloques iguales.
- Botón de contratar: abre una ventana de compra en la misma página (§4.1). El carrito central (`/cart`) todavía no existe.
- Moneda e idioma: `data-moneda` (`PEN`, `USD`) y `data-idioma` (`es`, `en`) en el `<script>` o en cada bloque; selector de moneda opcional con `data-hub-block="moneda"`.
- Accesibilidad WCAG 2.1 AA igual que el plugin (`docs/13` §11). Sin cookies propias; ningún píxel ni script de marketing.
- Sin JavaScript o sin conexión: cada bloque muestra el texto de respaldo que el proveedor ponga dentro del `<div>` (por ejemplo, "Ver planes" con enlace a su portal).

### 4.1 Vender desde la web (RN-WCN-026)

Hacen falta las tres cosas; si falta una, no aparecen botones de compra:

1. `web_connector.embed.checkout_enabled` activo y Mercado Pago configurado.
2. El producto marcado como **vendible en línea**.
3. `data-condiciones` en el `<script>`, con la página de condiciones de la web.

```html
<script src="https://<dominio-del-sistema>/embed/v1/hub-embed.js"
        data-hub-key="CLAVE" data-condiciones="/terminos-y-condiciones" defer></script>
```

**Botones propios.** Si la web ya tiene los suyos, basta con agregarles un atributo:

```html
<a href="/solicitar?plan=44" data-hub-comprar="CODIGO-DEL-PLAN">ADQUIRIR</a>
<a href="/contacto" data-hub-comprar-dominio="miempresa.pe">Comprar dominio</a>
```

Con la compra apagada o sin conexión, el enlace funciona como siempre. Si ese plan no se vende en línea, la ventana ofrece el enlace original.

**Formulario propio.** `embed/v1/hub-checkout.js` conecta un formulario hecho a mano (`<form data-hub-checkout>`) con la misma compra. Pide lo mismo que el widget: compra activa y la casilla `accept_terms`. El ejemplo está al final de ese archivo. Úselo solo si la ventana del widget no sirve para esa página.

**Vuelta del pago.** Se usa `wp_sites.thank_you_url`; sin ella, el inicio de la web con `?hub_compra=1`, donde el widget muestra el resultado. Ese aviso solo informa: el pago lo confirma el aviso firmado de Mercado Pago.

**Color.** La ventana de compra siempre es clara. En webs de fondo oscuro defina `--hub-color-texto` para los textos sueltos, como los resultados del WHOIS.

### 4.2 Configurador de compra (estilo Hetzner)

El bloque `configurador` dibuja, en la propia página, un flujo de compra que **personaliza el servicio antes de pagar**: elegir el **nivel** (los planes vendibles en línea de la misma categoría, como quien sube o baja de plan), el **periodo** (los ciclos del nivel; se oculta si solo hay uno), el **dominio** (opcional, con comprobación de disponibilidad si está activa la venta de dominios), los **servicios adicionales**, un **cupón**, y los datos del comprador, con el **total en vivo**. Al pagar usa el mismo `POST /public/wp/checkout` que el resto (§4.1): emite el comprobante solo al confirmarse el pago y, con el aprovisionamiento automático configurado, da de alta el servicio sin intervención.

Necesita lo mismo que §4.1 (compra activa, producto vendible en línea, `data-condiciones`). Atributos del `<div>`:

- `data-plan`: el plan de entrada (UUID o código). El configurador abre en él y carga a partir de su categoría los demás niveles.
- `data-tipo` (opcional): la categoría (`shortcode_type` o código) de la que se listan los niveles; por defecto la del plan de entrada.
- `data-dominio="no"` (opcional): oculta el paso del dominio.

```html
<div data-hub-block="configurador" data-plan="UUID-DEL-PLAN" data-tipo="hosting"></div>
```

**Desde el botón «Adquirir» de la web.** Lo natural es una página propia (por ejemplo `/configurar`) con el bloque, que toma el plan de la URL, y que los botones de la web enlacen a ella con el **UUID del plan en el sistema** (el mismo emparejamiento que ya hace el bloque de catálogo). Ejemplo de la página `/configurar` y del enlace:

```html
<!-- Página /configurar de la web -->
<div data-hub-block="configurador" data-tipo="hosting"></div>
<script>
  // Toma ?plan= de la URL y lo pasa al bloque antes de que cargue el widget.
  var p = new URLSearchParams(location.search).get('plan');
  if (p) document.querySelector('[data-hub-block="configurador"]').setAttribute('data-plan', p);
</script>

<!-- Botón de la web -->
<a href="/configurar?plan=UUID-DEL-PLAN">ADQUIRIR</a>
```

## 5. Seguridad

| Riesgo | Control |
| --- | --- |
| La clave está a la vista en el código de la página | Es publicable por diseño: alcance `embed`, solo las operaciones de lectura de `/public/wp/*` de la tabla del §3, más WHOIS, envío de formularios y, si se activa, inicio de compras; nunca da acceso a `/admin`, `/portal` ni a datos de clientes |
| Otro sitio copia la clave | Se rechaza (403 `origin_not_allowed`) si `Origin` no está en `allowed_origins`; un abuso desde servidor (sin `Origin` válido) también se rechaza |
| Abuso de consultas | Límite `web_connector.embed.requests_per_minute` por HMAC de la IP del visitante; WHOIS conserva su límite y captcha (`web_connector.whois.*`); formularios con captcha y límite propios |
| Datos internos | Las respuestas son las mismas de `/public/wp/*`: sin costos, proveedor de origen, paquete WHM ni datos de otra marca (RN-WCN-008) |
| Clave filtrada | Revocar en P-WCN-02 y crear otra; revocada no se reactiva (RN-WCN-003) |
| Inyección en la página | El widget nunca inserta HTML sin sanear; el texto enriquecido llega saneado del sistema (RN-WCN-020) y se dibuja dentro del Shadow DOM |

## 6. Reglas

- **RN-WCN-023** — Un sitio `embed` necesita al menos un origen permitido (HTTPS), no usa webhook ni secreto de firma y solo admite claves de alcance `embed`; un sitio `wordpress` solo admite tokens `read`.
- **RN-WCN-024** — Con una clave `embed`, el sistema acepta solo las operaciones de la tabla del §3 y solo si `Origin` está en `allowed_origins`; cualquier otra operación responde 403 y el intento queda en la auditoría del sitio.
- **RN-WCN-026** — La compra desde el widget está apagada por defecto, exige aceptar las condiciones y tiene un máximo por visitante y hora.

## 7. Pruebas obligatorias

- La clave `embed` funciona desde un origen permitido y responde 403 `origin_not_allowed` desde otro origen o sin `Origin`.
- La misma clave en `/admin/*`, `/portal/*` o en una escritura que no sea WHOIS o formulario → 401 o 403.
- Un token `read` de un sitio `wordpress` usado desde el navegador (con `Origin`) → 403.
- El CSS de una página de prueba con estilos agresivos (`* { all: unset }`) no altera los bloques; los bloques no alteran la página.
- Mismo HTML visible y mismos precios que el shortcode equivalente para la misma marca, moneda y ciclo.
- Lighthouse de una página de prueba con tres bloques: sin bloqueos de renderizado (`defer`) y sin errores de accesibilidad nuevos.

## Anexo: nombres fuera del contrato

- Columna `wp_sites.kind` (`wordpress`, `embed`); valor `embed` de `wp_site_tokens.scope`.
- Ajustes `web_connector.embed.cache_seconds`, `web_connector.embed.max_origins` y `web_connector.embed.requests_per_minute`.
- Ruta estática `/embed/v1/hub-embed.js`; atributo `data-hub-block`; código de problema `origin_not_allowed`.
