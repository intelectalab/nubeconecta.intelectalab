# Manual de administrador — NubeConecta

> **Para quién es este manual:** administradores y superadministradores responsables de la configuración, la seguridad y el gobierno del sistema.
> **Qué cubre:** referencia completa del grupo **Configuración** del panel, el modelo de roles (incluido superadmin) y los procedimientos internos críticos.
> Fuente: Guía del sistema y Procedimientos internos del Centro de ayuda. Última actualización: 2026-12-11.
>
> La operación diaria módulo por módulo está en el [Manual del sistema](manual-del-sistema.md). El uso del portal por parte del cliente está en el [Manual de usuario](manual-de-usuario.md).

---

## Índice

1. [Configuración del sistema](#1-configuración-del-sistema)
   - 1.1 [Cobranza y SLA](#11-cobranza-y-sla)
   - 1.2 [Apariencia](#12-apariencia)
   - 1.3 [Acceso del portal](#13-acceso-del-portal)
   - 1.4 [Plantillas de correo](#14-plantillas-de-correo)
   - 1.5 [Seguridad](#15-seguridad)
   - 1.6 [Usuarios y roles](#16-usuarios-y-roles)
2. [Roles y superadmin](#2-roles-y-superadmin)
3. [Procedimientos internos](#3-procedimientos-internos)
   - 3.1 [Aprovisionar un servicio (WHM/cPanel)](#31-aprovisionar-un-servicio-whmcpanel)
   - 3.2 [Validar un voucher de pago](#32-validar-un-voucher-de-pago)
   - 3.3 [Atender un reclamo del Libro de Reclamaciones](#33-atender-un-reclamo-del-libro-de-reclamaciones)

---

## 1. Configuración del sistema

El grupo **Configuración** de la barra lateral reúne los ajustes que gobiernan a toda la organización. Son cambios sensibles: quedan registrados y, en su mayoría, los realiza solo Administración.

### 1.1 Cobranza y SLA

Define el calendario y los ajustes que gobiernan los vencimientos: el **horario de atención**, los **feriados** y los ajustes de cobranza. Con ellos el sistema calcula días hábiles y plazos.

Puedes añadir o quitar feriados, editar el horario y cambiar los valores de cobranza. Estos cambios afectan a los plazos de toda la organización, así que los gestiona solo Administración y quedan registrados.

### 1.2 Apariencia

Gestiona el tema visual de cada marca como versiones publicables, por superficie: **Portal del cliente**, **Panel interno** y **Correos**.

1. Edita colores y logo en un borrador; el sistema verifica el contraste.
2. Revisa con el enlace de vista previa.
3. Publica el tema. Si algo sale mal, puedes **revertir** a una versión anterior.

La publicación cambia lo que ven los clientes; revisa la vista previa antes. Lo gestiona Administración o Marketing.

### 1.3 Acceso del portal

Configura la pantalla de acceso que ven los clientes: el branding global del login (textos e imágenes) y los ajustes de activación de cuenta y restablecimiento de contraseña.

Es un **único login para todas las marcas**. Guarda los cambios con el botón de la sección y prueba el acceso después. Lo gestiona Administración.

### 1.4 Plantillas de correo

Contiene las plantillas de los correos automáticos: avisos al cliente y respuestas de soporte. Cada plantilla tiene un código, categoría, canal y audiencia.

- Busca y filtra por categoría, canal y estado.
- Crea, edita o elimina plantillas.
- Usa **Enviar correo de prueba** antes de dejar una plantilla en uso.

Un cambio afecta a todos los correos futuros de ese tipo. Lo gestionan Soporte y Administración.

### 1.5 Seguridad

Concentra las políticas de seguridad de la organización, agrupadas en:

- **Contraseñas** — longitud, complejidad, caducidad e historial.
- **MFA (doble factor)** — a quién se exige.
- **Acceso y sesión** — intentos de inicio de sesión, bloqueo, duración de la sesión y dispositivos de confianza.
- **Bóveda** — límite de revelaciones por hora.

Son ajustes globales y críticos: endurecerlos es seguro, relajarlos reduce la protección de todas las cuentas. Cambia solo con aprobación de Administración; los cambios quedan registrados.

### 1.6 Usuarios y roles

Administra quién entra al panel y qué puede hacer. Dos pestañas:

- **Usuarios** — invitar personal, editar sus datos y roles, y eliminar usuarios. La contraseña inicial debe cambiarse al ingresar.
- **Roles y permisos** — ver y ajustar los permisos de cada rol. Los roles del sistema están protegidos.

Buenas prácticas:

- Da a cada persona solo el rol que necesita.
- Usa cuentas nominales (no compartidas).
- Revisa los accesos cuando alguien cambie de funciones y retira el acceso a quien se va.

El sistema impide dejar la organización sin un administrador activo.

---

## 2. Roles y superadmin

El sistema distingue dos niveles de administración:

- **superadmin** — rol *break-glass* con todos los permisos (`*`). Reservado para cuentas dedicadas de emergencia y tareas de plataforma. No debe usarse para la operación diaria.
- **admin** — administración operativa, con un conjunto amplio pero acotado de permisos. Es el rol habitual de quienes administran el negocio día a día.

Principios:

- Los roles del sistema están **protegidos**: su definición no se altera desde la pestaña de Roles.
- Mantén el número de superadmins al mínimo imprescindible y con 2FA activo.
- El resto del personal recibe roles operativos (Ventas, Soporte, Finanzas, técnico) según sus funciones.

> La sección **Plataforma** (gestión de inquilinos y planes SaaS de la multitenancy) solo es accesible al operador de la plataforma; el rol admin tiene esa capacidad denegada.

---

## 3. Procedimientos internos

Estos procedimientos son internos (visibilidad interna en el Centro de ayuda) y describen el orden correcto de pasos para operaciones que cruzan varias áreas.

### 3.1 Aprovisionar un servicio (WHM/cPanel)

Inicia el aprovisionamiento cuando el pago del servicio ya esté **validado**. Comprueba la orden y los datos del servicio antes de enviar la solicitud al conector de WHM/cPanel.

1. Confirma que Finanzas haya validado el pago y que la factura o el pedido correspondan al servicio.
2. Ejecuta el aprovisionamiento mediante el conector WHM/cPanel y revisa el resultado.
3. Al activarse el servicio, asegúrate de que el cliente reciba el **correo de bienvenida con el enlace de un solo uso**.
4. Si el conector no puede completar el aprovisionamiento, deja la tarea manual para el equipo responsable y registra el estado para su seguimiento.

Verifica que el estado del servicio y la comunicación al cliente reflejen el resultado real del aprovisionamiento.

### 3.2 Validar un voucher de pago

Finanzas valida cada voucher contrastando la constancia de transferencia o depósito con los movimientos del banco. El archivo enviado por el cliente es evidencia para revisar; por sí solo **no** confirma el pago.

1. Localiza la factura y el voucher asociado en el portal.
2. Compara en el banco los datos disponibles de la operación con el importe y la información de la constancia.
3. Si el abono coincide, aprueba el voucher y aplica el pago a la factura.
4. Si no coincide o no puede verificarse, recházalo y deja el estado de la factura pendiente de pago validado.

Actualiza el estado para que el cliente pueda consultar el resultado en Facturas y pagos. El aprovisionamiento procede **después** de que el pago haya sido validado.

### 3.3 Atender un reclamo del Libro de Reclamaciones

Atiende los reclamos recibidos por el Libro de Reclamaciones desde el Centro de soporte. Revisa el registro y controla el **plazo de respuesta** aplicable para que la atención y la respuesta oficial se emitan dentro del plazo correspondiente.

1. Lee el reclamo y verifica que el registro contenga la información necesaria para entender lo ocurrido.
2. Coordina con el equipo relacionado y reúne los antecedentes antes de preparar la respuesta.
3. Redacta una respuesta oficial, clara y basada en la revisión del caso, y envíala por el canal de atención correspondiente.
4. Registra la respuesta y el estado del reclamo, y ciérralo una vez completada la atención.

Si falta información o se requiere coordinación, da seguimiento al caso sin perder de vista el plazo de respuesta.

---

*Este manual refleja la configuración y los procedimientos vigentes del sistema. Cuando cambie una política o un flujo, actualiza también el artículo correspondiente del Centro de ayuda para mantener una sola fuente de verdad.*
