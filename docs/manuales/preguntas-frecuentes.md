# Preguntas frecuentes y solución de errores — NubeConecta

> **Para quién:** personas que usan el sistema a diario (equipo interno y clientes).
> **Objetivo:** resolver los tropiezos habituales sin abrir un ticket.
> Para el detalle de cada función, ver el [manual del sistema](manual-del-sistema.md) y el [manual de administrador](manual-de-administrador.md).

---

## Acceso y contraseñas

**Olvidé mi contraseña.**
En la pantalla de inicio de sesión usa **"¿Olvidaste tu contraseña?"**. Llega un correo con un enlace temporal (vence en ~60 minutos) para crear una nueva. Importante: el enlace del **equipo interno** lleva al **panel** y el del **cliente** al **portal**; si entraste por el acceso equivocado, el correo no servirá.

**No me llega el correo de invitación / recuperación.**
Revisa spam y correo no deseado. El enlace de invitación **vence a las 72 horas** y el de recuperación a los ~60 minutos; si venció, pide uno nuevo (un administrador puede reenviar la invitación). Verifica también que el correo esté bien escrito en tu usuario.

**El sistema me pide el código de 6 dígitos cada vez.**
Es correcto: el segundo factor (2FA) es **obligatorio para el equipo interno** en cada inicio de sesión. No se desactiva.

**Perdí el teléfono con la app de autenticación.**
Usa uno de tus **códigos de recuperación** que guardaste al activar el 2FA. Si no los tienes, un **administrador** puede restablecer tu 2FA desde la gestión de usuarios para que lo vuelvas a configurar.

**Quiero cambiar de app de autenticación (cambié de teléfono).**
Desde el **menú de tu usuario → Seguridad** puedes volver a registrar el 2FA (te pedirá confirmar con un código vigente).

**Para una acción sensible me vuelve a pedir el 2FA aunque ya inicié sesión.**
Normal. Revelar un secreto de la bóveda, ejecutar algo en un servidor o hacer un reembolso exigen **2FA reciente**: confírmalo de nuevo y continúa.

---

## "No puedo guardar" / errores en formularios

**Le doy guardar y no pasa nada / marca error.**
Casi siempre es **validación**: hay un campo obligatorio vacío o con formato inválido (correo, RUC, monto, fecha). Busca el mensaje en rojo junto al campo. Los textos de validación salen en español e inglés según tu idioma.

**Dejé un campo opcional vacío y aun así da error.**
Un campo vacío se guarda como "sin valor". Si el error persiste en un campo que crees opcional, probablemente sí es obligatorio para ese registro; revisa el mensaje del campo.

**Escribí un monto con decimales y se ve raro.**
El dinero se maneja en **enteros de la moneda** (sin problemas de redondeo). Escribe el monto normal; el sistema lo guarda con precisión. Cada importe tiene su moneda **PEN** o **USD**: verifica que elegiste la correcta.

**Se me cerró la sesión mientras llenaba un formulario largo.**
La sesión tiene un tiempo de vida. Si tardas mucho, vuelve a iniciar sesión; para no perder trabajo, guarda por partes cuando el formulario lo permita.

---

## "No veo un botón / una pantalla / un módulo"

**A un compañero le aparece una opción y a mí no.**
Lo que ves depende de tu **rol y permisos**. Los permisos se validan en el servidor; el sistema **oculta** lo que no puedes usar en lugar de mostrarte botones que fallarían. Si necesitas esa opción, pídele a un administrador que revise tu rol.

**Antes veía un módulo y ahora no (cuentas SaaS / NubeConecta).**
La disponibilidad de ciertos módulos depende del **plan contratado**. Si una función no está en tu plan, el sistema la oculta o responde "función no incluida en tu plan". Para habilitarla, hay que ajustar el plan o agregar el complemento correspondiente.

**Me dice que llegué al límite de mi plan.**
Algunos recursos (p. ej. cantidad de servicios o clientes) tienen un **tope por plan**. Al alcanzarlo, el sistema lo impide y lo avisa. Hay que subir de plan o liberar recursos.

**Un botón de una acción no aparece.**
Si una acción no está disponible para tu caso (por estado, permiso o configuración), **no se muestra**: no hay botones decorativos. Revisa el estado del registro (ver abajo).

---

## Estados y flujos

**No puedo pasar un registro al siguiente estado.**
Los estados cambian **solo por transiciones permitidas** (un pedido pagado no vuelve a "borrador", etc.). Cada transición exige permiso y que se cumplan sus condiciones. Si el botón no está, es que esa transición no aplica ahora.

**Emití un comprobante y me equivoqué.**
Un comprobante emitido **no se edita**. Se corrige con una **nota de crédito o débito**. Búscalas en el módulo de facturación.

**Aprobé un pedido y no se activó el servicio.**
Si el conector de aprovisionamiento está en **modo manual** o no soporta la operación, el sistema crea una **tarea asistida** para que alguien la haga a mano; no se queda a medias en silencio. Revisa las tareas pendientes del módulo de trabajo.

---

## Pagos y facturación (cliente)

**Pagué y la factura sigue como pendiente.**
El pago con tarjeta se confirma por aviso de la pasarela; puede tardar unos minutos. Si pagaste por transferencia, sube la **constancia** y espera la conciliación. Si pasado un rato sigue pendiente, abre un ticket adjuntando el comprobante.

**No veo el botón "Pagar con tarjeta".**
Aparece solo si la organización tiene activa la pasarela de pago. Si no está, usa el otro medio disponible (transferencia/constancia) o consulta con soporte.

---

## Correo y notificaciones

**No llegan los correos del sistema (avisos, facturas).**
Revisa spam. Si es generalizado, puede ser configuración del correo saliente de la organización: avísale a un administrador (ver [manual de administrador](manual-de-administrador.md), sección "Correo").

---

## ¿Sigo trabado?

1. Busca en el **Centro de ayuda** dentro del sistema (artículos y *Guía del sistema*).
2. Revisa la **[Guía de inicio rápido](guia-de-inicio-rapido.md)**.
3. Abre un **ticket de soporte** desde el propio sistema, describiendo qué hacías, qué esperabas y el mensaje exacto que viste (una captura ayuda).
