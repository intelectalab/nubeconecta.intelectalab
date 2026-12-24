# WHOIS propio y compra de dominios

Cómo busca un dominio el visitante y cómo termina comprándolo. La búsqueda, el pago y el registro automático están **construidos**. El registro se probó con un registrador simulado; falta la prueba con uno real.

## 1. Qué es propio y qué no

| Parte | ¿Propia? | Por qué |
| --- | --- | --- |
| Buscar si está libre | Sí | El sistema pregunta directo al registro de cada extensión |
| Ver datos públicos (WHOIS) | Sí | Igual, sin pagar a un tercero |
| Precio, web, cobro y factura | Sí | Salen del catálogo y de Billing |
| Registrar el dominio | No | Solo puede hacerlo un registrador acreditado (Namecheap, NameSilo u otro). El cliente no ve su nombre |

## 2. Recorrido completo

| Paso | Qué ve el visitante | Qué hace el sistema | Estado |
| --- | --- | --- | --- |
| 1 | Escribe `panaderialuz` y pulsa Buscar | Consulta cada extensión en venta | Hecho |
| 2 | Libre con precio, u ocupado con datos públicos y otras opciones libres | Precio vigente de `domain_tld_prices` | Hecho |
| 3 | Pulsa **Adquirir dominio** | Abre la página de compra con el dominio | Hecho |
| 4 | Ve el total con IGV y llena los datos del titular | Vuelve a comprobar que sigue libre y fija el precio | Hecho |
| 5 | Paga en Mercado Pago | Valida el pago y crea el pedido | Hecho |
| 6 | Recibe la confirmación | Registra en el registrador, una sola vez | Hecho; probado con simulador |
| 7 | Lo ve en su portal | Guarda el dominio, su vencimiento y su renovación anual | Hecho |

## 3. Motor de búsqueda (construido)

`backend/app/Modules/Domains/Services/Whois/`

| Clase | Hace |
| --- | --- |
| `DomainName` | Limpia lo escrito, separa nombre y extensión, admite tildes y ñ |
| `RegistryLookup` | Pregunta por RDAP (lista de IANA) y, si no hay, por WHOIS en el puerto 43 |
| `WhoisText` | Lee la respuesta de texto de cada registro |
| `WhoisService` | Caché, límites por visitante, sugerencias, campos públicos y registro de uso |

Otros módulos usan solo `Domains/Contracts/DomainLookup`.

Reglas (RN-DOM-015 a 017):

- **Si el registro no responde, el resultado es `unknown`. Nunca «disponible».**
- No se muestra ni se guarda nombre, correo, teléfono ni dirección del titular.
- No se guarda la IP, solo un código que no permite recuperarla.
- Límites y caché: ajustes `web_connector.whois.*`.

### Rutas

| Ruta | Uso |
| --- | --- |
| `GET /api/v1/admin/whois?domain=` | Panel, pantalla WHOIS de dominios (P-DOM-08) |
| `GET /api/v1/admin/whois-lookups` | Búsquedas hechas en las webs |
| `GET /api/v1/public/wp/whois?domain=&tlds=` | Plugin y widget |

### Ponerlo en una web

WordPress (plugin 1.6.0):

```
[hub_whois extensiones=".pe,.com.pe,.com" url_compra="/comprar-dominio/"]
```

Otra web, con el `<script>` del widget ya puesto:

```html
<div data-hub-block="whois" data-tlds="pe,com.pe,com" data-comprar="/comprar-dominio"></div>
```

El botón lleva a esa página con el dominio en la dirección: `nombre=` en WordPress y `dominio=` en el widget. La página debe tener un formulario que lo reciba; sin `data-comprar` el widget no muestra el botón.

### Requisitos del servidor

1. Salida a internet por HTTPS (443) y por el **puerto TCP 43**. Muchos servidores cierran el 43: sin él, `.pe` saldrá como «no pudimos verificar».
2. Extensiones activas, con precio vigente, en **Catálogo de productos**.
3. El programador de tareas de Laravel activo.

Comprobación desde el servidor: `nc -vz whois.nic.pe 43`.

## 4. Compra y registro (construidos)

### Piezas

| Archivo | Hace |
| --- | --- |
| `WebConnector/Services/DomainPurchaseService` | Cotiza, cobra y, con el pago validado, crea pedido y servicio |
| `Domains/Services/DomainRegistrationService` | Compra en el registrador sin repetir y guarda el dominio |
| `Domains/Jobs/RegisterPurchasedDomain` | Intento en cola; si no hay respuesta, repite a los 5, 15, 60 y 180 minutos |
| `Domains/Jobs/ResumeDomainRegistrations` | Cada 15 minutos retoma compras pagadas que quedaron a medias |
| `NamecheapConnector` y `NameSiloConnector` | Capacidad nueva `register` |
| `SimulatedRegistrarConnector` | Registrador de mentira; no existe en producción |

Rutas: `GET` y `POST /public/wp/checkout/domain`, `/admin/orders/{id}/domain-registrations`. Reglas: RN-ORD-017 y RN-DOM-020 a RN-DOM-022.

### Ponerlo en marcha

1. **Catálogo de productos → extensiones:** cada una en venta en línea, con precio de registro y de renovación, **sin IGV**.
2. **Proveedores:** abra la ficha y, en «Conexión», conecte el registrador de esas extensiones. Active la conexión y la escritura.
3. **WordPress:** cree la página `/comprar-dominio/` con `[hub_comprar_dominio]`.
4. En la página del buscador ponga `[hub_whois url_compra="/comprar-dominio/"]`.
5. **Configuración → Ventas en línea:** active la compra de dominios. Viene apagada.

Si la extensión no tiene un registrador conectado, como suele pasar con `.pe`, igual se puede vender: el pago se recibe y Soporte recibe una tarea para registrarlo a mano.

### Probar sin comprar

En el entorno de pruebas elija **Registrador simulado** en la conexión del proveedor. El comienzo del nombre provoca cada caso:

| Nombre | Qué simula |
| --- | --- |
| `ocupado…` | Ya no está libre |
| `premium…` | Precio especial |
| `sinsaldo…` | El registrador rechaza la compra |
| `corte…` | Compra, pero no responde |
| `caido…` | No responde a nada |
| Cualquier otro | Se registra bien |

### Qué pasa si algo falla

| Si ocurre | Entonces |
| --- | --- |
| Alguien lo registró antes | No se compra. Soporte ofrece otro nombre o gestiona la devolución |
| Es premium o cuesta más de lo pagado | No se compra. Tarea para Soporte |
| No hay saldo en el registrador | Tarea. Tras recargar, **Intentar ahora** en el pedido |
| Se corta la red | Se comprueba si ya se compró antes de repetir |
| Se registró a mano | **Ya lo registré a mano** en el pedido, con la fecha de vencimiento |

La devolución del dinero siempre la decide una persona.

### Diferencias con el contrato del carrito

El contrato (RN-ORD-001 a RN-ORD-016) define un carrito con cuenta, captcha y pago antes de la factura. Esto amplía el cobro directo que ya existía en el código, como se hace hoy con los planes. Al construir el carrito (historias 346 y 347), reutilice `DomainRegistrationService`.

## 5. Traer un dominio de otra empresa (construido)

El cliente lo hace en su área: **Contratar → Traer mi dominio**. No está en la web pública.

1. Escribe el dominio. El WHOIS propio comprueba que esté registrado y desbloqueado.
2. Escribe el código de autorización y paga.
3. Con el pago confirmado, el sistema pide el traslado al registrador.
4. Cada hora consulta el avance. El cliente lo ve en **Mis dominios**.
5. Cuando el registrador confirma, el dominio queda a su nombre con su cobro anual.

| Pieza | Hace |
| --- | --- |
| `Domains/Services/PaidDomainOrder` | Base común de registro y traslado: reserva el intento, crea tareas y cierra |
| `Domains/Services/DomainTransferService` | Pide el traslado una vez y guarda el dominio |
| `Domains/Jobs/CheckDomainTransfers` | Consulta los traslados en camino |
| `RegistrarGateway::transferIn` y `transferStatus` | Capacidad `transfer_in` |

| Registrador | Traslado |
| --- | --- |
| Namecheap | Automático. Falta probarlo en su sandbox |
| NameSilo | A mano: no se pudo leer la documentación de esa operación. Soporte recibe una tarea |
| Simulado | Automático |

**Ponerlo en marcha:** cargue el **precio de traslado** de cada extensión, sin IGV, y active `portal.actions.domain_transfer.enabled`. Viene apagado.

**Probar sin pagar un traslado real**, con el registrador simulado: `corte…` se corta tras pedirlo, `caido…` no responde, `lento…` queda en camino y el código `MALCODIGO` es rechazado.

| Si ocurre | Entonces |
| --- | --- |
| El código está mal o venció | El cliente envía otro desde **Mis dominios**, sin pagar de nuevo |
| Tarda más de `domains.transfer_in.alert_days` | Aviso a Soporte |
| Se hizo a mano | **Ya llegó al registrador** en el pedido, con la fecha de vencimiento |

## 6. Decisiones pendientes

- **Comprobante.** Resuelto (D-47): se emite solo al confirmarse el pago (RN-BIL-074). Falta que el contador lo valide.
- Captcha (D-24): el contrato exige tenerlo antes de activar la compra en línea; hoy solo hay límite de consultas.
- Condiciones de uso del WHOIS de `.pe` en una web pública (D-35).
- Días de conservación de las búsquedas (D-36).
- Registrador para cada extensión y cuál acepta `.pe`.
