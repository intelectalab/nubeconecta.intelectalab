# Informes del sistema — recopilación

Fecha: 2026-12-11

## Índice

1. [Mapa del sistema: AlojamientoPlus, Hub Central](mapa-sistema.md) — 2026-10-21
2. [Informe de cambios — AlojamientoPlus Hub](informe-cambios.md) — 2026-10-21 al 2026-10-28
3. [CNIU-108 — Informe FPE (1): Avance de las últimas dos semanas](CNIU-108-informe-fpe-1.md) — 2026-12-07/08
4. [Auditoría repo ↔ Kit v1.7](auditoria-kit-v1.7-2026-12-11.md) — 2026-12-11
5. [Otros documentos](#otros-documentos)

---

## 2026-10-21 — Mapa del sistema: AlojamientoPlus, Hub Central

**Propósito:** auditoría inicial del repositorio: qué está especificado, qué existe de verdad y qué riesgos hay antes de empezar a construir.

- Es una plataforma interna para unos 400 clientes (hosting, VPS, cloud, dominios, correo, SSL, Moodle, WordPress), con 4 marcas, 1 RUC emisor y monedas PEN y USD.
- La especificación es muy completa: 28 fichas de módulo, 277 reglas de negocio, 31 máquinas de estado, 241 pantallas, esquema SQL de 203 tablas con 166 pruebas, 641 permisos y 446 ítems de backlog.
- La implementación era casi nula: el backend era el esqueleto de Laravel 12 sin ningún módulo, y el admin y el portal eran maquetas con datos ficticios, sin llamadas a la API. El plugin de WordPress también era una maqueta (4 de 17 shortcodes).
- Riesgo bloqueante: el archivo `api/openapi.yaml` que citan los documentos no existía en el repo, así que no se podían regenerar permisos ni generar el cliente de API.
- Otros riesgos: el admin no arrancaba porque faltaba `recharts`; había cambios sin commitear que relajaban el tipado y dañaban la cabecera del backlog; y varias inconsistencias entre documentos y código (SLA, avisos de cobranza, KPI 78 frente a 52, login mock, webhook de WordPress sin autenticación).
- Se detectó código huérfano o duplicado (4 archivos de 0 bytes, `LoginView.tsx` sin uso, CSS duplicado).

---

## 2026-10-21 al 2026-10-28 — Informe de cambios — AlojamientoPlus Hub

**Propósito:** bitácora de lo hecho por iteraciones tras el mapa inicial, con verificación de cada paso (modo autónomo, sin commits hasta el MVP).

- Iteración 1: higiene del repo. Se restauró la cabecera del backlog y el tipado estricto, y se agregó `recharts` para que el admin arrancara. Quedó pendiente borrar archivos huérfanos, bloqueado por permisos.
- Iteraciones 2 y 3: panel admin completo según el prototipo (29 vistas, unas 15 700 líneas, `tsc` sin errores y `vite build` correcto), probado en navegador, y backend alineado con Docker.
- Iteración 4 y correcciones críticas: bloque A del backend con 36 pruebas y 641 permisos sembrados; el endpoint `/invalidate` del plugin pasó a verificar firma HMAC. Se reemplazó el backlog dañado por el original v1.5 (446 incidencias, 0 `#¿NOMBRE?`) y se generó `api/openapi.yaml` (OpenAPI 3.1, 48 rutas y 76 operaciones).
- Iteraciones 6 a 11 (franja del MVP, commit `dad2fe0` el 23-10): WordPress y plugin, Clientes, Catálogo y Pedidos, Servicios y Facturación, Cobranza y Portal, y pago con tarjeta por Mercado Pago (78 pruebas, 2.530 aserciones).
- 26-10: revisión independiente con 33 hallazgos corregidos (6 de dinero, como doble cobro con tarjeta) y rediseño del portal. El despliegue de Gordon se verificó y se commiteó el 27-10.
- 28-10: la conexión web a sistema se probó en vivo (contacto y cotización llegan al sistema), se agregó la bandeja «Solicitudes web» y quedó cableada la invalidación de caché. Pendiente: activarla en producción.

---

## 2026-12-07 — CNIU-108 — Informe FPE (1): Avance de las últimas dos semanas

**Propósito:** informe de avance del periodo 24 de noviembre al 8 de diciembre de 2026 (el archivo lo fecha el 8 de diciembre), basado en 44 entregas del repositorio y la bitácora de despliegues.

- NubeConecta pasó a infraestructura y dominio propios: `panel.nubeconecta.com` (sistema) y `www.nubeconecta.com` (web comercial), con HTTPS automático y releases verificados hasta la 2026.12.08-1.
- Cobro real con tarjeta por Mercado Pago en producción (PEN, con confirmación por webhook) y correo saliente por Elastic Email con SPF, DKIM y DMARC.
- Se habilitó el checkout de autoservicio en la web comercial (pago en línea, alta automática del cliente, factura y credenciales por correo). El precio lo fija siempre el servidor. Se rediseñó la web y se publicó el Libro de Reclamaciones.
- Se cerró el backlog de 13 mejoras del panel: lenguaje claro, tarjetas clicables, facturas en PDF, SLA configurable y vista de actividad del sistema. En el portal hay respaldos, contrato descargable y dominios y contratos con datos reales.
- Seguridad: rol superadmin dedicado, 2FA de autoservicio y revisión de seguridad resuelta. La Bóveda y el multitenancy fase 1 funcionaban en desarrollo y estaban pendientes de puesta en producción formal.
- Calidad: 337 pruebas en verde. El hito pendiente más importante es una prueba de pago real de punta a punta.
- Próximos pasos: prueba de pago real, módulo de respaldos, integración con el hosting AlojamientoPlus (WHM/cPanel), almacenamiento S3 para imágenes y multitenancy fase 2.

---

## 2026-12-11 — Auditoría repo ↔ Kit v1.7

**Propósito:** comparar el repo con el kit de desarrollo v1.7 en tablas, permisos, ajustes y documentos de módulos.

- Faltan 12 tablas (216 en el kit frente a 206 en el repo), 42 permisos (683 frente a 655), 26 ajustes (221 frente a 198) y 1 documento de módulo (M-TEN.md).
- El repo tiene extras que no son error: las tablas `user_notifications` y `user_tokens`, los módulos `Files` y `Notifications`, 14 permisos y el backend y script del widget embebible.
- El gap se concentra en un módulo grande, Tenancy (M-TEN), y dos funciones add-on. De Tenancy solo está la versión ligera (login por inquilino, consola de operador, CRUD de `saas_plans` y `TenantProvisioner`). Faltan 7 tablas, 27 permisos, 20 ajustes y toda la API pública `/public/saas/*`, el self-signup y la facturación al inquilino.
- Plantillas de sitio (M-WCN §15): faltan 3 tablas y sus permisos y ajustes. Migración desde competidores (M-AUT §15): faltan 2 tablas, unos 5 permisos y 3 ajustes.
- Conclusión: el núcleo de gestión (bloques A–I, 23 módulos) está completo y desplegado. Lo que falta es la capa para vender NubeConecta como SaaS.
- Límite declarado: no se verificó campo por campo cada tabla existente. Siguiente paso sugerido: priorizar M-TEN.

---

## Otros documentos

No se encontraron otros informes o auditorías en `docs/historial/` ni en `.claude/`. Estos documentos son planes o runbooks de despliegue y no se resumen aquí:

- [plan-pendientes-2026-12-08.md](plan-pendientes-2026-12-08.md)
- [plan-landing-blade-2026-12-11.md](plan-landing-blade-2026-12-11.md)
- [files-module-plan.md](files-module-plan.md)
- [despliegue-checkout-fixes-upsell.md](despliegue-checkout-fixes-upsell.md)
- [despliegue-multitenancy-fase1.md](despliegue-multitenancy-fase1.md)
- [despliegue-2026.12.10-2.md](despliegue-2026.12.10-2.md)
- [despliegue-2026.12.11-1.md](despliegue-2026.12.11-1.md)
