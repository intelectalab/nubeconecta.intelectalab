# Manual de usuario — Portal del cliente

> **Para quién es este manual:** clientes de NubeConecta que usan el portal para gestionar sus servicios de hosting, dominios, facturas y soporte.
> **Qué cubre:** cómo acceder al portal y realizar las tareas más habituales, paso a paso.
> Fuente: Centro de ayuda del sistema (artículos públicos). Última actualización: 2026-12-11.

---

## Índice

1. [Acceder al portal de cliente](#1-acceder-al-portal-de-cliente)
2. [Hosting y correo](#2-hosting-y-correo)
   - 2.1 Acceder a cPanel
   - 2.2 Crear una cuenta de correo
   - 2.3 Subir tu sitio web
3. [Dominios](#3-dominios)
   - 3.1 Apuntar tu dominio al hosting
   - 3.2 Renovar tu dominio
   - 3.3 Activar el certificado SSL
4. [Facturación y pagos](#4-facturación-y-pagos)
   - 4.1 Pagar tu factura
   - 4.2 Descargar tu comprobante electrónico
5. [Cuenta y seguridad](#5-cuenta-y-seguridad)
   - 5.1 Activar la verificación en dos pasos (2FA)
   - 5.2 Agregar usuarios de tu empresa

---

## 1. Acceder al portal de cliente

Inicia sesión en el portal de cliente con los datos de acceso de tu cuenta. Si no recuerdas la contraseña, usa la opción para recuperarla y sigue las instrucciones que recibas para definir una nueva.

En el portal encontrarás tus servicios y podrás gestionar tu cuenta. Secciones disponibles:

- **Resumen** — vista general de tu cuenta.
- **Mis servicios** — tus servicios de hosting, VPS y correo.
- **Dominios** — consulta de tus dominios.
- **Facturas y pagos** — tus facturas, pagos y comprobantes.
- **Centro de soporte** — tickets y Libro de Reclamaciones.
- **Contratos**, **Usuarios del equipo**, **Seguridad y 2FA**, **Datos fiscales (RUC)** y **Respaldos** — la información y opciones indicadas por cada sección.

---

## 2. Hosting y correo

### 2.1 Acceder a cPanel

cPanel es el panel de control de tu servicio de hosting. Desde allí administras archivos y cuentas de correo de tu sitio.

Cuando tu servicio se activa, recibes un correo de bienvenida con un **enlace de un solo uso**. Ábrelo para acceder con las credenciales incluidas en el mensaje.

Guarda tus credenciales en un lugar seguro. Si el enlace de bienvenida ya se utilizó o no puedes entrar, contacta al equipo desde el **Centro de soporte** del portal.

### 2.2 Crear una cuenta de correo

Puedes crear buzones para tu dominio desde cPanel. Antes de empezar, asegúrate de tener acceso al panel de control de tu servicio.

1. Inicia sesión en cPanel.
2. Abre **Cuentas de correo electrónico**.
3. Elige la opción para crear una cuenta, escribe el nombre que aparecerá antes de tu dominio y define una contraseña segura.
4. Confirma la creación y comparte la dirección y la contraseña solo con la persona autorizada.

Si no ves la opción o no puedes completar el proceso, solicita ayuda desde el Centro de soporte del portal.

### 2.3 Subir tu sitio web

Los archivos públicos de tu sitio deben quedar en la carpeta **public_html** de tu hosting. Puedes transferirlos con el Administrador de archivos de cPanel o mediante FTP.

1. Accede a cPanel y abre el Administrador de archivos, o conecta tu cliente FTP con los datos de acceso de tu servicio.
2. Abre la carpeta **public_html**.
3. Sube allí los archivos del sitio y conserva la estructura de carpetas necesaria.
4. Visita tu dominio para comprobar que el sitio se muestra correctamente.

Si el dominio todavía no apunta al hosting, primero configura sus nameservers o DNS (ver §3.1). Para ayuda con los datos de conexión, abre un ticket en el Centro de soporte.

---

## 3. Dominios

### 3.1 Apuntar tu dominio al hosting

Para que tu dominio dirija a tu hosting, actualiza sus nameservers o registros DNS con los valores indicados para tu servicio. La administración del dominio se realiza desde el portal en la sección **Dominios**; si el dominio está gestionado en otro proveedor, realiza el cambio allí.

1. Consulta los nameservers o datos DNS que corresponden a tu hosting.
2. Entra al panel donde administras el dominio y reemplaza los nameservers actuales o actualiza los registros DNS solicitados.
3. Guarda los cambios y espera a que se propaguen.

La propagación puede tardar hasta **24–48 horas**. Durante ese periodo, el dominio podría no mostrar el mismo destino desde todas las redes.

### 3.2 Renovar tu dominio

Revisa la fecha de vencimiento de tu dominio en la sección **Dominios** del portal y solicita la renovación antes de esa fecha.

1. Abre el portal y entra en **Dominios**.
2. Selecciona el dominio que deseas renovar y sigue las opciones disponibles para completar la renovación y el pago.
3. Comprueba en el portal que la renovación figure registrada.

Si no renuevas a tiempo, el dominio puede vencer y dejar de estar disponible para tus servicios, lo que puede interrumpir el acceso al sitio y al correo asociado. Si no encuentras la opción de renovación, contacta al Centro de soporte.

### 3.3 Activar el certificado SSL

El hosting usa **AutoSSL de cPanel** para gestionar el certificado SSL. Antes de solicitarlo, verifica que el dominio ya apunte al hosting y que el sitio esté disponible desde ese dominio.

1. Inicia sesión en cPanel.
2. Busca la opción de SSL o AutoSSL y revisa el estado de los dominios incluidos en tu servicio.
3. Si la opción está disponible, ejecuta AutoSSL y espera a que termine la comprobación.
4. Cuando el certificado esté activo, visita el sitio usando **https** y confirma que el navegador lo carga de forma segura.

Si AutoSSL no puede emitir el certificado, comprueba primero la configuración DNS y luego abre un ticket en el Centro de soporte.

---

## 4. Facturación y pagos

### 4.1 Pagar tu factura

Paga tus facturas desde la sección **Facturas y pagos** del portal. Allí revisas los documentos pendientes y eliges una forma de pago:

- **Tarjeta:** selecciona el pago con tarjeta para continuar en **Mercado Pago** (Checkout Pro) y completa las instrucciones de pago.
- **Transferencia o depósito:** realiza el pago y envía el voucher o constancia desde las opciones de la factura en el portal.

Cuando envías un voucher, el equipo de Finanzas lo contrasta con el banco **antes** de aplicar el pago a la factura. El envío del comprobante de transferencia no significa que el pago ya esté validado. Revisa el estado de la factura en el portal.

### 4.2 Descargar tu comprobante electrónico

Tus comprobantes electrónicos, emitidos como **factura o boleta conforme a SUNAT**, se descargan desde el portal.

1. Inicia sesión en el portal.
2. Abre **Facturas y pagos** y localiza el documento que necesitas.
3. Selecciona la opción de descarga del comprobante.

Si necesitas una factura, revisa que tus datos fiscales, incluido el **RUC**, estén actualizados en la sección **Datos fiscales (RUC)**. Si no encuentras un comprobante, solicita ayuda desde el Centro de soporte.

---

## 5. Cuenta y seguridad

### 5.1 Activar la verificación en dos pasos (2FA)

La verificación en dos pasos añade un código temporal a tu inicio de sesión. Se configura en el portal desde **Seguridad y 2FA** usando una aplicación compatible con **TOTP**.

1. Abre la sección **Seguridad y 2FA** del portal e inicia la configuración.
2. Escanea el código de configuración con tu aplicación TOTP y escribe el código temporal para confirmar.
3. Guarda los **códigos de recuperación** en un lugar seguro y separado de tu contraseña.

Los códigos de recuperación te permiten recuperar el acceso si no puedes usar la aplicación. No los compartas con otras personas.

### 5.2 Agregar usuarios de tu empresa

La sección **Usuarios del equipo** del portal permite incorporar a otras personas de tu empresa para que accedan a la cuenta.

1. Abre **Usuarios del equipo** en el portal.
2. Elige la opción para agregar un usuario e indica los datos solicitados.
3. Asigna el rol o los permisos que correspondan a las tareas de esa persona y confirma la invitación o el alta.

Concede solo los permisos que cada persona necesita. Revisa los usuarios y sus permisos cuando cambien las responsabilidades de tu equipo.

---

*¿Necesitas ayuda con algo que no está aquí? Abre un ticket desde el **Centro de soporte** del portal.*
