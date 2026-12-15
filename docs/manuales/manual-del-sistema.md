# Manual del sistema — Panel de NubeConecta

> **Para quién es este manual:** el equipo interno (Ventas, Soporte, Finanzas, Operaciones y técnico) que trabaja en el panel de administración.
> **Qué cubre:** referencia completa, un apartado por módulo/sección de la barra lateral, con para qué sirve, quién lo usa y las acciones principales.
> Fuente: Guía del sistema del Centro de ayuda (26 artículos internos). Última actualización: 2026-12-11.
>
> **Nota de permisos:** lo que ves en el menú depende de tu rol. Si no aparece una sección, tu rol no tiene acceso a ella.
> **Nota de estado:** las secciones marcadas **(en preparación)** muestran datos de muestra y todavía no operan con datos reales.
> La administración y configuración (Cobranza y SLA, Apariencia, Acceso del portal, Plantillas de correo, Seguridad, Usuarios y roles) se detalla en el [Manual de administrador](manual-de-administrador.md).

---

## Índice

- [Mapa general: los grupos del panel](#mapa-general-los-grupos-del-panel)
- **Operación:** [Inicio e indicadores](#inicio-y-panel-de-indicadores-en-preparación) · [Clientes](#clientes) · [Dominios](#dominios-en-preparación) · [Pedidos y Servicios](#pedidos-y-servicios) · [Tareas](#tareas)
- **Comercial:** [CRM y Solicitudes web](#crm-y-solicitudes-web) · [Cotizaciones y Contratos](#cotizaciones-y-contratos) · [Catálogo de productos](#catálogo-de-productos)
- **Finanzas:** [Bandeja de cobranza](#bandeja-de-cobranza) · [Facturas y pagos](#facturas-y-pagos) · [Finanzas: costos y rentabilidad](#finanzas-costos-y-rentabilidad)
- **Soporte:** [Tickets](#tickets) · [Libro de Reclamaciones](#libro-de-reclamaciones) · [Centro de ayuda](#centro-de-ayuda-administración)
- **Infraestructura:** [Inventario y Proveedores](#inventario-y-proveedores) · [Monitoreo](#monitoreo) · [Cloud y Correo y SSL](#cloud-y-correo-y-ssl-en-preparación) · [Bóveda](#bóveda-en-preparación)
- **Web:** [WordPress y shortcodes](#wordpress-y-shortcodes)
- **Configuración:** ver el [Manual de administrador](manual-de-administrador.md)

---

## Mapa general: los grupos del panel

El panel se organiza en siete grupos de la barra lateral:

- **Operación** — Inicio, Panel de indicadores, Clientes, Dominios, Pedidos, Servicios, Tareas.
- **Comercial** — CRM, Solicitudes web, Cotizaciones, Contratos, Catálogo de productos.
- **Finanzas** — Bandeja de cobranza, Facturas y pagos, Finanzas (costos y rentabilidad).
- **Soporte** — Tickets, Libro de Reclamaciones, Centro de ayuda.
- **Infraestructura** — Inventario, Monitoreo, Proveedores, Cloud, Correo y SSL, Bóveda.
- **Web** — WordPress y shortcodes.
- **Configuración** — Cobranza y SLA, Apariencia, Acceso del portal, Plantillas de correo, Seguridad, Usuarios y roles.

---

## Operación

### Inicio y Panel de indicadores *(en preparación)*

**Inicio** es el resumen del día: los asuntos que requieren atención y accesos rápidos a otras secciones. El **Panel de indicadores** reúne indicadores del negocio comparados contra el periodo anterior, con filtro por marca y detalle por indicador.

Ambas pantallas funcionan hoy con datos de muestra, por lo que las cifras no reflejan todavía la operación real. Para datos reales usa las secciones de cada área (Clientes, Facturas y pagos, Tickets, etc.). Las ven todos los roles del personal; el filtro de marca del encabezado acota lo que se muestra.

### Clientes

Es la **cartera única de clientes** para todas las marcas. Sirve para buscar clientes, ver su estado y deuda, y abrir su **ficha** con todo lo relacionado. La usan Ventas, Soporte y Finanzas.

Acciones principales:

- Buscar y filtrar por marca, país, responsable, estado y deuda.
- Crear o editar un cliente; el sistema valida el documento (RUC, DNI, etc.) y avisa de posibles duplicados.
- En la ficha: **Resumen**, **Contactos** (incluido el acceso al portal), **Notas** internas e **Historial**, además de los servicios y facturas del cliente.
- Fusionar duplicados, exportar e importar desde CSV, según tus permisos.

Algunas pestañas de la ficha (Mapa de servicios, Dominios, Tickets y Contratos) todavía muestran datos de muestra: están en preparación.

### Dominios *(en preparación)*

Pensada para controlar los dominios de los clientes: registrador, titular y dos fechas — la fecha real de vencimiento del registrador y la fecha comercial comunicada al cliente (15 días antes).

La lista actual usa datos de muestra. Lo que sí funciona con datos reales es el **catálogo de extensiones y precios de dominios**, que se gestiona en **Catálogo de productos** (pestaña Dominios).

### Pedidos y Servicios

**Pedidos** registra las ventas del equipo comercial: un pedido de un cliente existente con el precio congelado e IGV. Sigue el flujo borrador → aprobado → cancelado. **Servicios** lista lo que los clientes tienen contratado.

Cómo se relacionan:

1. Creas el pedido para un cliente desde Pedidos.
2. Al **aprobarlo**, el sistema crea un servicio pendiente por cada línea y genera el comprobante (borrador) en Facturas y pagos.
3. Desde Servicios se activa el servicio (hoy el aprovisionamiento es manual: el personal confirma el recurso), y se puede suspender, reactivar o cancelar; suspender y cancelar piden un motivo.

Cada acción queda en el historial del servicio. Lo usan Ventas y Operaciones; las transiciones dependen de tus permisos.

### Tareas

El trabajo interno del equipo: pendientes operativos con número propio y estados por los que van pasando. Sirve para coordinar quién hace qué y dar seguimiento.

Puedes crear y editar tareas, cambiar su estado y eliminarlas si tu rol lo permite. Si dos personas editan a la vez, el sistema recarga la tarea y te avisa del conflicto. La usa todo el personal operativo.

---

## Comercial

### CRM y Solicitudes web

**Solicitudes web** recibe los mensajes de los formularios de contacto y cotización de las webs WordPress. Muestra contadores (nuevas, derivadas, con error, spam) y permite cambiar el estado de cada solicitud. Si corresponde, la conviertes en prospecto.

**CRM** es el embudo comercial: los prospectos van desde la solicitud web hasta el cliente.

- Vista de tablero por etapas o en lista, con filtros por canal, responsable y estado.
- Mover un prospecto entre etapas; al marcarlo como **ganado** se convierte en cliente, y al perderlo se pide el motivo.
- Cada prospecto guarda datos, origen, actividades e historial.

Lo usa el equipo de Ventas.

### Cotizaciones y Contratos

**Cotizaciones** reúne las propuestas comerciales enviadas a clientes y sus versiones vigentes. **Contratos** reúne los contratos y sus versiones.

- Ambas son listas con detalle; en Contratos puedes filtrar por estado.
- Los contratos en borrador o en revisión se pueden editar; los demás se consultan.
- Si alguien más modificó el registro, el sistema lo recarga y te avisa.

Las usan Ventas y Administración. El alcance de lo que puedes editar depende de tu rol.

### Catálogo de productos

El catálogo es todo lo que se vende. Lo que defines aquí alimenta las webs WordPress (shortcodes), las cotizaciones y los pedidos. Tiene tres pestañas:

- **Productos** — categorías, productos, planes y precios en soles y dólares, con vigencias.
- **Tipos de servicio.**
- **Dominios** — extensiones y precios por extensión.

Al cambiar un plan o su precio, las webs conectadas reciben un aviso para actualizarse. Cuida los precios: afectan a lo que ven los clientes. Lo gestiona Producto o Administración.

---

## Finanzas

### Bandeja de cobranza

El puesto de trabajo de Finanzas para cobrar. Pestañas:

- **Vouchers por validar** — constancias que subieron los clientes; se validan o rechazan contrastando con el banco.
- **Pagos** — pagos registrados; puedes registrar un pago manual y aplicarlo a uno o varios comprobantes.
- **Antigüedad de deuda** — deuda pendiente por tramos de atraso.
- **Avisos** — recordatorios de cobranza enviados (solo con permiso).

El sistema envía avisos diarios automáticos según la secuencia de cobranza. Un voucher **no** confirma el pago hasta que Finanzas lo valida (ver procedimiento en el [Manual de administrador](manual-de-administrador.md#validar-un-voucher-de-pago)).

### Facturas y pagos

Lista los comprobantes electrónicos (facturas y boletas) de las marcas. Se generan en borrador al aprobar un pedido y en cada renovación.

- Filtra por tipo, estado, estado SUNAT y moneda.
- Emite el comprobante: la numeración sale de las series de la marca, con IGV y saldo pendiente.
- Consulta la representación impresa y descárgala.
- Anula un comprobante solo si no tiene pagos aplicados.

La conexión de emisión electrónica opera en **modo simulado** mientras no se active la integración real; confirma el estado con Administración antes de tratarlo como emisión válida ante SUNAT. Lo usa Finanzas.

### Finanzas: costos y rentabilidad

La sección **Finanzas** registra los costos por periodo, cómo se reparten entre los servicios y la rentabilidad resultante.

- **Costos** — alta, edición y baja de costos por periodo, con el monto asignado y el disponible por repartir.
- **Rentabilidad** — resultado calculado a partir de los ingresos y los costos asignados.

Es información sensible: solo la ve el personal con permiso de costos (Finanzas y Administración).

---

## Soporte

### Tickets

La bandeja de soporte. Cada ticket tiene asunto, tipo (incidente, solicitud, consulta, facturación, reclamo, seguridad), canal de origen, prioridad y estado (nuevo, abierto, en progreso, esperando cliente o proveedor, escalado, resuelto, cerrado, reabierto).

- Filtra la bandeja por estado y prioridad.
- Crea un ticket nuevo indicando asunto, tipo y canal.
- En el detalle: lee el hilo, responde al cliente, añade **notas internas** (no las ve el cliente) y gestiona los **adjuntos**.

Lo usa el equipo de Soporte.

### Libro de Reclamaciones

Reúne las hojas de reclamación recibidas y sus respuestas oficiales. Sirve para cumplir el plazo legal de atención.

- Abre una hoja para leer el detalle y ponerla **en atención**.
- Registra la respuesta oficial; al enviarla queda constancia en la hoja.
- Puedes crear una hoja manualmente cuando el reclamo llega por otro medio.

Lo atiende Soporte con apoyo de Administración (ver procedimiento en el [Manual de administrador](manual-de-administrador.md#atender-un-reclamo-del-libro-de-reclamaciones)).

### Centro de ayuda (administración)

Aquí administras la base de conocimientos: **categorías** y **artículos**. Cada uno tiene visibilidad — *pública* (la ven los clientes en el portal) o *interna* (solo el personal, como esta guía) — y un estado (borrador o publicado).

- Crea, edita y elimina categorías y artículos.
- Redacta el contenido y publícalo cuando esté listo.

Revisa la visibilidad antes de publicar: un artículo público lo puede leer cualquier cliente. Lo mantiene Soporte.

---

## Infraestructura

### Inventario y Proveedores

**Inventario** registra los activos técnicos en cuatro pestañas: **Recursos**, **Servidores**, **Nodos de hosting** y **Cuentas**. Cada una permite crear, editar y eliminar registros.

**Proveedores** mantiene los proveedores externos (registradores, hosting, etc.) y sus cuentas.

Mantén estos datos al día: el resto de la operación (servicios, monitoreo) se apoya en ellos. Los usa el equipo técnico; no guardes contraseñas aquí, para eso existe la Bóveda.

### Monitoreo

Dos pestañas:

- **Monitores** — comprobaciones configuradas (web, palabra clave, ping, puerto, DNS, SSL, latido, reputación de correo, externo), con su estado, intervalo y si están activos.
- **Incidentes** — registro de caídas o problemas, con severidad, tipo y estado (abierto, en seguimiento, resuelto).

Puedes crear, editar y eliminar monitores e incidentes, y mover un incidente por sus estados. Lo usa el equipo técnico y de guardia.

### Cloud y Correo y SSL *(en preparación)*

**Cloud** está pensado para seguir proyectos y cuentas cloud administradas por cliente, con costo del mes y presupuesto. **Correo y SSL** para comparar licencias de Google Workspace y Microsoft 365 asignadas frente a facturadas, y vigilar certificados por vencer.

Ambas pantallas usan datos de muestra y no están conectadas todavía a datos reales.

### Bóveda *(en preparación)*

Pensada para custodiar credenciales de servicios de clientes, cifradas, de modo que revelar una exija indicar un motivo y quede auditado.

Hoy es un prototipo: no guarda ni muestra credenciales reales. Mientras tanto, no pegues contraseñas en tickets, notas ni tareas; usa el gestor de credenciales aprobado por la empresa.

---

## Web

### WordPress y shortcodes

Las webs públicas viven en WordPress; esta sección conecta esos sitios con el sistema. Cinco pestañas:

- **Sitios conectados** *(operativa)* — alta de sitios, activación y desactivación, rotación de su secreto, prueba de aviso y gestión de tokens. Un sitio solo se activa tras una prueba de aviso correcta.
- **Generador de shortcodes**, **Formularios**, **Contacto por marca** y **Documentos legales** *(en preparación)* — faltan sus endpoints de administración y usan datos de muestra.

Los secretos y tokens se muestran **una sola vez** al generarlos: cópialos a un lugar seguro en ese momento. Lo gestiona el equipo técnico.

---

## Configuración

El grupo **Configuración** (Cobranza y SLA, Apariencia, Acceso del portal, Plantillas de correo, Seguridad, Usuarios y roles) es materia de administración y se documenta en el **[Manual de administrador](manual-de-administrador.md)**.
