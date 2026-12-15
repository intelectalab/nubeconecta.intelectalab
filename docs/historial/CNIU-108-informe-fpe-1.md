# CNIU-108 — Informe FPE (1): Avance de las últimas dos semanas

**Proyecto:** NubeConecta — plataforma SaaS de gestión de hosting, VPS, dominios y correo
**Periodo reportado:** 24 de noviembre al 8 de diciembre de 2026
**Fecha del informe:** 8 de diciembre de 2026
**Fuentes de verificación:** historial de cambios del repositorio (44 entregas en el periodo) y bitácora de despliegues del proyecto.

---

## 1. Resumen ejecutivo

Durante las últimas dos semanas NubeConecta pasó de ser un sistema operado en una infraestructura compartida a una plataforma **con infraestructura y dominio propios (nubeconecta.com), cobro real con tarjeta y correo saliente verificado**. Además se habilitó la **compra directa de planes desde la web comercial** (pago en línea, alta automática del cliente y envío de credenciales por correo), se completó el backlog de mejoras del panel administrativo y se avanzó el portal del cliente y la seguridad. El hito pendiente más importante es la **prueba de un pago real de punta a punta** del autoservicio.

## 2. Objetivos del periodo

1. Dejar la plataforma en infraestructura y dominio propios, con certificados de seguridad automáticos.
2. Habilitar el cobro real en línea y las comunicaciones por correo.
3. Permitir que un cliente nuevo compre un plan sin intervención del equipo (autoservicio).
4. Mejorar la usabilidad del panel administrativo (lenguaje claro, filtros, facturas descargables).
5. Completar funciones del portal del cliente y reforzar la seguridad.

## 3. Avances por línea de trabajo

### 3.1 Infraestructura y despliegue
- **Migración completa** de sistema y web comercial a un servidor propio nuevo, con dominio propio: `panel.nubeconecta.com` (sistema: administración, portal del cliente y API) y `www.nubeconecta.com` (web comercial; el dominio raíz redirige a www).
- **Certificados TLS automáticos** (HTTPS) para los tres nombres; verificado el acceso en producción.
- Migración de datos mediante respaldo lógico, con verificación de integridad; se documentaron las lecciones aprendidas para futuras migraciones.
- Releases versionados con verificación posterior a cada despliegue (hasta la versión 2026.12.08-1).
- **Estado:** operativo en producción.

### 3.2 Pagos en línea
- **Pasarela Mercado Pago en producción** (cobros reales con tarjeta, moneda PEN), con confirmación automática del pago (webhook) y firma de seguridad verificada.
- Se validó primero en modo de pruebas y luego se pasó a credenciales productivas.
- **Estado:** en producción; pendiente la prueba con un cobro real de punta a punta (ver sección 5).

### 3.3 Comunicaciones y correo
- **Correo saliente transaccional** configurado con un proveedor especializado (Elastic Email).
- Dominio `nubeconecta.com` **autenticado con SPF, DKIM y DMARC**, lo que mejora la entrega y reduce el riesgo de que los correos caigan en spam.
- Envío probado hasta una bandeja real (invitaciones al portal, restablecimiento de contraseña, avisos).
- **Estado:** operativo y verificado.

### 3.4 Comercialización y autoservicio
- **Checkout de autoservicio:** el cliente elige un plan en la web comercial, ingresa datos mínimos (nombre, correo, documento, dominio) y paga en línea sin solicitar cotización. Tras el pago se crea al cliente, se emite su factura y se le envían las credenciales por correo; el equipo recibe aviso para la activación del servicio. El precio lo determina siempre el servidor (no el navegador).
- **Nueva función de precios:** promoción del primer periodo y precio de renovación diferenciado; precios con IGV incluido y distintivo "Recomendado".
- **Rediseño de la web comercial** y renombre a NubeConecta: paleta de marca (verde, ámbar y carbón), consola de estado del servicio, franja de confianza, comparador de planes más claro y botón de WhatsApp.
- **Libro de Reclamaciones** público en el sitio comercial (cumplimiento normativo).
- **Estado:** checkout desplegado en producción (pruebas automatizadas del flujo y suite completa de 337 pruebas en verde); **pendiente la prueba de pago real**.

### 3.5 Panel administrativo y experiencia de usuario
Se cerró el backlog de mejoras solicitado por la dirección (13 puntos), todo desplegado:
- **Lenguaje claro** en todo el sistema (menos jerga técnica), orientado al cliente.
- **Tarjetas y KPIs clicables** que llevan a la lista ya filtrada, en 10 módulos (facturas, clientes, tickets, servicios, etc.); buscador unificado en Pedidos.
- **Facturas en PDF descargable** y vista previa del comprobante.
- **Tiempos de respuesta (SLA) configurables por severidad** en soporte.
- **Vista global "Actividad del sistema"** (auditoría) para el rol superadmin.
- **Formularios con selectores** en lugar de identificadores escritos a mano; corrección de un defecto que impedía editar campos de cobranza.
- **Editor de avisos de cobranza** interactivo, apariencia/branding que se aplica en un clic, notificaciones más claras, correos y certificados SSL visibles en la ficha de cada dominio, y diseño adaptado a móvil verificado.

### 3.6 Portal del cliente
- Páginas reales de **respaldos y solicitudes de restauración** (con bandeja y ejecución en el administrador).
- **Contrato descargable** y aceptación de términos y condiciones.
- Dominios y contratos conectados a datos reales (se retiraron los prototipos de muestra).
- Facturas descargables en PDF.
- **Administración de la web (WordPress):** contacto por marca, formularios y documentos legales con backend real (con sanitizado de contenido).
- **Estado:** desplegado, salvo elementos puntuales indicados en la sección 5.

### 3.7 Seguridad y control de acceso
- **Rol superadmin dedicado** (acceso de emergencia) y rol administrador reducido; la suplantación de cliente queda restringida al superadmin.
- **Autoservicio de 2FA:** cada usuario puede cambiar su aplicación de verificación en dos pasos desde su cuenta, con confirmación reciente de identidad.
- **Revisión de seguridad** con hallazgos resueltos; endurecimiento de cabeceras, límites de uso y protección contra enumeración.
- **Módulo Bóveda** (credenciales cifradas): almacenamiento cifrado, revelado con motivo y confirmación 2FA, concesiones por rol/usuario, bitácora de accesos, enlaces de un solo uso e interfaz administrativa.
- **Multitenancy (fase 1):** inicio de sesión por inquilino y gestión de organizaciones por el operador, con aislamiento de datos verificado por pruebas.
- **Estado:** desplegado lo referente a superadmin, 2FA y revisión de seguridad; Bóveda y multitenancy funcionales y probados en entorno de desarrollo, pendientes de su puesta en producción formal.

## 4. Resultados y estado actual

**Operativo y verificado en producción**
- Plataforma completa en infraestructura y dominio propios con HTTPS.
- Cobro con tarjeta (Mercado Pago) activo y recepción de confirmaciones.
- Correo saliente autenticado y entregando a bandeja real.
- Web comercial rediseñada con catálogo sincronizado y checkout de autoservicio publicado.
- Panel administrativo con el backlog de usabilidad cerrado; portal del cliente con facturas, contratos, respaldos y soporte.

**En pruebas / pendiente de confirmación**
- Pago real de punta a punta del autoservicio.
- Puesta en producción de Bóveda y multitenancy fase 1.

**Calidad:** suite automatizada con 337 pruebas en verde al último despliegue; cada release se verifica después de publicarse.

## 5. Próximos pasos

1. **Prueba de pago real** del checkout (compra de monto bajo y reembolso) para cerrar el flujo comercial.
2. **Módulo de respaldos:** definir alcance y completar el sistema de respaldos.
3. **Integración de aprovisionamiento con el sistema de hosting AlojamientoPlus** (WHM/cPanel) para pasar de activación manual a automática.
4. **Almacenamiento S3** para la carga real de imágenes (logos y branding).
5. **Multitenancy fase 2:** subdominios y branding por inquilino, registro autoservicio y cobro del servicio SaaS.
6. Conectar el acceso al servicio del portal con la Bóveda y completar pantallas del panel aún con datos de muestra (Rentabilidad, Cloud, Correo).
