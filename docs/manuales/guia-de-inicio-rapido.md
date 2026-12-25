# Guía de inicio rápido — NubeConecta

> **Para quién:** cualquier persona que entra por primera vez, sea del equipo interno (panel) o cliente (portal).
> **Objetivo:** dejarte operando el primer día. 5 minutos de lectura.
> Guías completas: [manual del sistema](manual-del-sistema.md) (panel, por módulo), [manual de administrador](manual-de-administrador.md), [manual de usuario](manual-de-usuario.md) (portal).

---

## 1. ¿Qué voy a usar? Hay dos accesos distintos

| Si eres… | Entras al… | Dirección |
| --- | --- | --- |
| Equipo interno (administrador, ventas, finanzas, soporte) | **Panel** | el dominio del sistema que te dio tu administrador (p. ej. `https://panel.tu-dominio`) |
| Cliente | **Portal del cliente** | el mismo dominio, ruta `/portal` (p. ej. `https://panel.tu-dominio/portal/`) |

No intentes entrar al panel con una cuenta de cliente ni al revés: son cuentas separadas.

---

## 2. Primer acceso del equipo interno (panel)

1. **Recibes una invitación por correo.** Abre el enlace; sirve una sola vez y vence (por defecto a las 72 horas). Allí **creas tu contraseña**.
2. **Inicia sesión** con tu correo y tu contraseña nueva.
3. **Configura tu segundo factor (2FA).** Es **obligatorio** para el equipo interno:
   - Instala una app de autenticación (Google Authenticator, Microsoft Authenticator, Authy…).
   - Escanea el código QR que te muestra el sistema.
   - Escribe el código de 6 dígitos para confirmar.
   - **Guarda los códigos de recuperación** en un lugar seguro: te salvan si pierdes el teléfono.
4. A partir de ahí, en cada inicio de sesión pedirá tu contraseña **y** el código de 6 dígitos.

> Lo que ves en el panel depende de tu **rol** (administrador, ventas, finanzas, soporte). Si no ves un módulo o un botón, es porque tu rol no tiene ese permiso: es normal, no es una falla.

---

## 3. Primer acceso del cliente (portal)

1. Recibes un correo de **activación de cuenta**; el enlace te lleva a crear tu contraseña.
2. Inicia sesión en el portal con tu correo y contraseña.
3. Desde el portal puedes: ver **tus servicios** y su consumo, **pagar facturas** (en soles o dólares), abrir **tickets de soporte**, ver tus **dominios** y descargar comprobantes. No verás costos internos ni datos de otros clientes.

---

## 4. Cambiar tu contraseña

- **En el panel:** menú de tu usuario (arriba a la derecha) → *Mi cuenta* / *Seguridad* → **Cambiar contraseña**.
- **En el portal:** menú de tu usuario → *Perfil* / *Seguridad*.
- **¿La olvidaste?** En la pantalla de inicio de sesión usa **"¿Olvidaste tu contraseña?"**. Llega un correo con un enlace temporal (vence en ~60 minutos) para crear una nueva. El enlace del equipo interno lleva al **panel**; el del cliente, al **portal**.

---

## 5. Lo mínimo que un administrador configura el día uno

En orden, desde el panel (ver [manual de administrador](manual-de-administrador.md) para el detalle):

1. **Datos de la organización y marcas** — razón social, RUC, logos, monedas (PEN/USD).
2. **Usuarios y roles** — invita a tu equipo y asígnale el rol correcto. Da permisos por rol, no uno por uno.
3. **Centro de configuración** — revisa los valores que usa el negocio (plazos, IGV, avisos). El sistema **no** trae valores "quemados" en el código: todo sale de aquí.
4. **Catálogo** — tus productos/servicios y precios.
5. **Conectores** (opcional) — pasarela de pago, correo, aprovisionamiento. Empiezan en modo manual; actívalos cuando tengas las credenciales.

---

## 6. Si algo no funciona

- Primero mira las **[Preguntas frecuentes](preguntas-frecuentes.md)**: cubre los tropiezos más comunes (no puedo guardar, no veo un botón, me pide el código otra vez, etc.).
- Dentro del sistema tienes el **Centro de ayuda** con artículos y la *Guía del sistema*.
- Si sigues trabado, abre un **ticket de soporte** desde el propio sistema.
