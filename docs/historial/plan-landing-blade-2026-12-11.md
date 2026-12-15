# Plan — Landing/web comercial en Blade (fuera de WordPress)

Fecha: 2026-12-11 · Rama destino: por crear (`feat/landing-blade`) · Prototipo: `nubeconecta_landing_colores.zip` (DESIGN.md + 9 pantallas HTML, Tailwind v3 compilado, Sora/Inter/JetBrains Mono, Material Symbols).

## Decisión
Servir la web comercial **renderizada en el servidor (Blade)** dentro del Laravel actual (`hub_app`), cableando los trozos dinámicos a la API/servicios que ya existen. Sin infra nueva. SEO completo. Alcance: **toda la web comercial**, **una sola marca (NubeConecta)**, layout preparado para multimarca sin construirla.

## Principio de negocio (define las CTAs)
NubeConecta **es un SaaS**: vende por suscripción su **plataforma de gestión** a agencias/revendedores ("tú pones la marca, nosotros el software"). La infraestructura real (hosting/VPS/dominios) la provee **AlojamientoPlus**, un **sistema de ventas EXTERNO y aparte (fuera de este repo): solo enlazamos**.

- **Lo que NubeConecta cobra/convierte = sus planes SaaS** → módulo Multitenancy, tabla `saas_plans` (`SaasPlanController`, hoy operador-only; exponer lectura pública para la landing). La página de precios muestra ESTOS planes.
- **Secciones de hosting/VPS/dominios** = marketing de lo que la agencia puede revender con la plataforma; sus CTAs de compra de infraestructura **enlazan a alojamientoplus.com** (NO checkout interno).
- Enlaces salientes en **ajuste configurable** (`commercial.alojamientoplus.*`: base + plantilla de deep-link por categoría/plan), sin hardcodear hasta tener el formato. Sin deep-link → enlace base.
- CTA propia de la landing ("Empieza gratis / 14 días"): registro/alta SaaS. OJO: el **self-signup + cobro SaaS son externos pendientes** del Multitenancy (F2 de ese módulo) — hasta construirlos, la CTA puede quedar como lead/registro.
- ⚠ El trabajo reciente de "vendibles online + checkout interno" NO aplica a esta web comercial bajo la visión SaaS.

## Estado del terreno (verificado)
- Caddy: `panel.* → web:80` (sistema), `www → wordpress:80` (WP). Apagar WP = repuntar `{$WP_DOMAIN}` a `web:80`.
- Backend ya trae Blade + Vite + `@tailwindcss/vite` v4 + `resources/{views,css,js}`.
- Datos dinámicos ya disponibles: `WpPublicController::{site,plans,servers,bundle,promotions,domainPrices}`, KB pública (M-HLP), Libro de Reclamaciones (M-LRC), canal ARCO, checkout/registro (Orders + Identity).
- `routes/web.php` solo `/` → `/admin/`.

---

## F0 — Cimientos de la capa pública (una vez)
1. **Tema Tailwind** desde `DESIGN.md`: portar colores semánticos (surface*, primary/secondary/tertiary, on-*), tipografía (Sora display/headline, Inter body/eyebrow, JetBrains Mono técnico), radios 4/8/12, spacing, sombras. Definirlo en el build del backend (decidir `@theme` v4 vs config v3; el prototipo es v3).
2. **Fuentes e íconos**: self-host Sora/Inter/JetBrains Mono + Material Symbols (rendimiento/privacidad) en vez de CDN runtime.
3. **Layout base Blade** `layouts/public.blade.php`: `<head>` (meta/OG, vite css), **nav** y **footer** compartidos (se repiten en las 9 pantallas), partials de componentes del design system (botón primario/secundario/link, tarjeta, chip de estado, "browser mockup frame").
4. **Enrutado por host**: `www.nubeconecta.com` → landing; `panel.*` mantiene admin/portal. Grupo de rutas público; `/` del host comercial = inicio. No romper el redirect actual del panel.
5. **Servicio de catálogo compartido**: extraer el query de `plans/servers/bundle` a un servicio que los controladores Blade llamen server-side (no auto-HTTP). El plugin WP sigue usando el JSON.

## F1 — Portada + Precios (lo que vende = SaaS)
- `inicio` (14 secciones del prototipo): marketing estático casi tal cual. Cablear: bloque **Precios (§11) a los planes SaaS** (`saas_plans`); "qué puedes vender" = showcase de categorías revendibles (CTAs de infra → alojamientoplus.com); selector de moneda PEN/USD.
- `precios`: toggle ciclo + moneda, **planes SaaS** desde `saas_plans`, tabla comparativa de features del plan, FAQ. (Exponer lectura pública de `saas_plans`.)
- CTAs: **"Empieza gratis / prueba" → registro/alta SaaS** (lead o self-signup según esté construido el cobro SaaS). CTAs de **hosting/VPS/dominios → enlaces salientes a alojamientoplus.com** (ajuste `commercial.alojamientoplus.*`).
- **Unificar `inicio` e `inicio-movil`** en una sola plantilla responsive (no mantener dos).
- SEO base por página: title/meta/OG, HTML SSR completo.

## F2 — Servicio / legales / conversión
- `ayuda`: centro de ayuda leyendo **KB pública (M-HLP)**.
- `libro-de-reclamaciones`: formulario público al **módulo M-LRC** (constancia PDF ya existe).
- `registro`: crear cuenta / login del sistema central (Identity + `checkout_sessions`).
- **ARCO / datos personales**: enlazar el canal público ya construido.
- `videos`: galería estática por ahora (CRUD opcional si la quieren administrar).

## F3 — Blog y contenido
- `blog` + `articulo`: **decidir fuente** — (a) CRUD mínimo de artículos en el sistema [recomendado], (b) puente temporal leyendo la API REST del WP actual, (c) markdown en repo. Migrar el contenido existente.
- SEO de artículos: canonical, sitemap, meta por artículo (equivalente mínimo a Yoast).

## F4 — Corte y apagado de WordPress
- Caddy `{$WP_DOMAIN}`: `wordpress:80` → `web:80`. **Redirecciones 301** de URLs viejas de WP a las nuevas (preservar SEO).
- Cookies/consentimiento + píxeles (GA4/Meta) integrados o por fuera.
- Verificar: sitemap, robots, canonical, OG, rendimiento, AA. Recién entonces apagar `hub_wordpress`. El plugin `hub-connector` sigue existiendo (otras marcas podrían usar WP).
- Pruebas: Feature de rutas públicas (200, precios reales, formularios) + Playwright de flujos clave.

## Transversal / decisiones abiertas
- **i18n es/en**: el prototipo está en español; docs piden bilingüe. ¿Desde F1 o después?
- **Multimarca**: solo NubeConecta ahora; layout resuelve marca por host, 4 marcas no se construyen aún.
- **Fuente del blog** (F3): decisión pendiente.
- Trabajo principal de F0 = portar tokens v3→tema del backend.

## Riesgos
- Tailwind v4 (backend) vs v3 (prototipo): porte de tokens es el grueso de F0.
- No romper panel/portal al enrutar `/` por host.
- Fuentes Google en runtime → self-host.
