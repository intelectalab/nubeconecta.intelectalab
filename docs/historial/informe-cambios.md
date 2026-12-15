# Informe de cambios — AlojamientoPlus Hub

Modo autónomo activo. Reglas: sin commits ni push (rama `main`), sin borrar archivos, decisiones de negocio abiertas (D-xx) solo se anotan.
Respaldo de los archivos previos a los cambios: `scratchpad/backup-punto1/`.

## Iteración 1 — Higiene del repo (punto 1 del mapa)

| Archivo | Cambio | Motivo | Verificación |
|---|---|---|---|
| `backlog/backlog-jira.csv` | Se quitó el texto `composer create-project laravel/laravel backend` pegado en la cabecera | Rompía la importación en Jira | Idéntico byte a byte a HEAD (ya no aparece en `git status`) |
| `frontend/apps/admin/tsconfig.json` | `strict`, `noUnusedLocals` y `noUnusedParameters` vuelven a `true` | Se habían desactivado para ocultar errores | Idéntico a HEAD |
| `frontend/apps/admin/package.json` | Nueva dependencia `recharts@^2.15.4` | `DashboardView` la importaba y la app no arrancaba | Instalada en `frontend/node_modules` |
| `frontend/package-lock.json` | Actualizado por `npm install` (recharts y reinstalación de lucide-react) | — | — |
| `frontend/apps/admin/src/declarations.d.ts` | Contenido reemplazado por `export {};` | Ya no hace falta: lucide-react se reinstaló (la copia local no traía `.d.ts`) y las 3 librerías traen sus tipos | `tsc --noEmit` del admin: 0 errores. **Pendiente: borrarlo (bloqueado para el agente)** |
| `frontend/apps/admin/src/views/CatalogView.tsx` | Quitado `setProducts` e `index` sin uso | Errores con `strict` | tsc OK |
| `frontend/apps/admin/src/views/CobranzaView.tsx` | Quitado import `animate` sin uso; guarda `if (!lineRef.current) return` | Errores con `strict` | tsc OK |
| `frontend/apps/admin/src/views/NOCView.tsx` | El cleanup del `useEffect` ya no devuelve el `Timeline` | Error de tipos de React | tsc OK |

**No se pudo hacer:**
- Borrar `src/views/*.tsx` (4 archivos de 0 bytes en la raíz) y `frontend/apps/admin/src/views/LoginView.tsx` (huérfano): borrado bloqueado por permisos. Requiere al usuario.
- `api/openapi.yaml`: nunca estuvo en git; hay que conseguir el original.
- 389 criterios `#¿NOMBRE?` del backlog: rotos desde el primer commit; hace falta la fuente previa a Excel.

## Iteración 2 — Vistas del panel admin según `prototipo/panel.html` (terminada)

Workflow `wf_a5005081-57d`: base compartida (shell, rutas por hash, datos mock, componentes, CSS del prototipo) → 7 grupos de vistas (28 rutas) → revisión por grupo → integración con tsc + vite build.

### 2a. Base compartida — terminada (14:37)

Verificación: `tsc --noEmit` sin errores; `vite build` OK (264 kB JS, 70 kB CSS); probado en navegador headless (`#cliente/CL-1002`, `#dominios/...`). Datos mock idénticos al prototipo en 18 datasets (412 clientes, 918 servicios, 529 dominios, 963 comprobantes, 64 tickets, 38 prospectos...).

| Archivo / carpeta | Tipo | Contenido |
|---|---|---|
| `frontend/apps/admin/src/App.tsx` | Modificado | Shell completo: topbar (marca, moneda, portal, notificaciones, tema, menú de usuario con rol), sidebar con 7 grupos colapsables y contadores, menú móvil, paleta Ctrl+K |
| `frontend/apps/admin/src/main.tsx` | Modificado | `@hub/ui` se importa antes que App para que `tokens.css` no pise `panel.css` |
| `frontend/apps/admin/src/styles/panel.css` | Nuevo | CSS del prototipo (l.6-907) con tema oscuro. `admin.css` queda sin uso (no se borró) |
| `frontend/apps/admin/src/data/` (types, rng, format, db, catalog, config, ops, web, kpi, index) | Nuevo | Datos mock deterministas y helpers |
| `frontend/apps/admin/src/app/` (context, routes, routeMeta, navCounts, Palette, actions, theme, storage) | Nuevo | Estado global, router por hash, permisos por rol |
| `frontend/apps/admin/src/components/` (Icon, ui, DataTable, Modal, Money, dialogs) | Nuevo | Componentes compartidos |
| `frontend/apps/admin/src/views/pages/*View.tsx` (29) | Nuevo | Una vista por ruta (stubs, en implementación) |

Las vistas antiguas `src/views/*.tsx` y `admin.css` quedan sin uso.

### 2b. Vistas por grupo — terminadas (16:0x), 16 agentes, 0 errores

**Verificación propia:** `npx tsc --noEmit -p .` → 0 errores (strict). `npx vite build` → OK, 2033 módulos; aviso: bundle de 739 kB (228 kB gzip), mayor que el umbral de 500 kB. Las pantallas se revisaron contra el prototipo en el código; aún no se probaron en el navegador (salvo el shell).

| Carpeta | Archivos | Líneas |
|---|---|---|
| `frontend/apps/admin/src/app/` | 8 | 1 106 |
| `frontend/apps/admin/src/components/` (+ `RichText.tsx`, `MwLogo.tsx` nuevos en la integración) | 8 | 1 545 |
| `frontend/apps/admin/src/data/` | 10 | 2 238 |
| `frontend/apps/admin/src/styles/` | 1 | 919 |
| `frontend/apps/admin/src/views/pages/` (29 vistas + subcarpetas `operacion-kpi/`, `operacion/`, `comercial/`, `finanzas/`, `soporte/`, `infraestructura/`, `web-config/`) | 57 | 15 672 |

| Grupo | Rutas | Estado |
|---|---|---|
| Operación | inicio, kpi, kpid, clientes, cliente, dominios, pedidos, tareas | Completas: KPI con filtros, fijados, metas y gráficos SVG; ficha 360 con mapa de servicios; tablero de tareas con arrastre y teclado |
| Comercial | crm, cotizaciones, contratos, catalogo | Completas: tablero CRM con acciones en lote, editor de cotizaciones, contratos con texto enriquecido, asistente de catálogo de 6 pasos |
| Finanzas | cobranza, facturas, reportes | Completas: 5 pestañas de cobranza, emisión simulada a SUNAT, 3 reportes |
| Soporte | tickets, reclamos, plantillas | Completas: filtros guardados, tablero, compositor con borrador, hoja y vista pública de reclamos, editor de plantillas |
| Infraestructura | infra, monitoreo, proveedores, cloud, correo, boveda | Completas, con acciones simuladas |
| Web y configuración | wp, ajustes, apariencia, seguridad, roles | Completas: generador de shortcodes, color del panel en vivo, matriz de permisos |

**Diferencias que quedan respecto al prototipo:**
- Ajustes: falta activar o desactivar etapas de la secuencia, el umbral de alerta SLA (75 %) y el horario y los feriados del SLA. El recargo por mora no lo leen Cobranza ni Facturas.
- SLA: los valores de fábrica son los del prototipo. Los de `docs/modulos/M-HLP.md` se cargan con «Cargar valores iniciales del kit». **Decisión pendiente para el equipo: cuál es la fuente oficial.**
- Pedidos, Tareas, Cotizaciones, Contratos, Cloud, Correo y Bóveda también filtran por la marca global; el prototipo no lo hace.
- El informe de deuda conserva los montos de demostración fijos del prototipo.
- Las exportaciones (CSV/PDF) solo muestran un toast; metas, filtros y configuraciones viven en memoria.
- WP importa `views/pages/comercial/catalogData.ts`: conviene moverlo a `src/data`.

**Código sin uso (no borrado):** `src/views/{DashboardView,NOCView,CatalogView,CobranzaView,CRMView,HelpDeskView,SLAView,LoginView}.tsx` y `src/admin.css`. Los arreglos de la iteración 1 en `CatalogView`, `CobranzaView` y `NOCView` quedaron, por lo tanto, en archivos que ya no se usan.

Resultado completo del workflow: `scratchpad/wf-vistas-result.json`.


## Iteración 3 — Prueba en navegador del admin y backend alineado con Docker (terminada, 4 agentes)

Mi verificación de cierre: `php artisan test` → 3 pasan (19 aserciones); `docker compose -f infra/docker-compose.yml config --quiet` → OK; `tsc --noEmit` del admin → 0 errores.

### 3A. Panel admin

| Archivo | Tipo | Cambio |
|---|---|---|
| `frontend/apps/admin/src/app/routes.tsx` | Modificado | Las 29 vistas se cargan con `React.lazy`: el bundle inicial baja de 728 kB a 292 kB (95 kB gzip) y desaparece el aviso de Vite |
| `frontend/apps/admin/src/App.tsx` | Modificado | `Suspense` con el esqueleto de carga, envuelto en `ViewBoundary` |
| `frontend/apps/admin/src/components/ViewBoundary.tsx` | Nuevo | Si falla la descarga de una vista, solo esa área muestra «No se pudo cargar esta sección» con un botón para recargar. Antes, todo el panel quedaba en blanco (lo encontró el revisor) |
| `frontend/apps/admin/src/styles/panel.css` | Modificado | Los nombres largos del menú se cortan con «…» y los contadores ya no se recortan; se quitó la barra de desplazamiento falsa de las pestañas |
| `frontend/apps/admin/index.html` | Modificado | Favicon SVG provisional (antes, cada carga daba un 404 en `/favicon.ico`) |

Prueba de humo en Edge headless: 82 visitas (29 rutas con el rol Administrador, más las rutas de Ventas, Finanzas y Soporte, las rutas prohibidas de cada rol y el tema oscuro) con 0 errores de consola. La repitió por su cuenta el revisor. Capturas: `scratchpad/smoke/shots/`.

### 3B. Backend e infraestructura

| Archivo | Tipo | Cambio |
|---|---|---|
| `backend/.env.example` | Modificado | pgsql + Redis (predis) para colas, caché y sesión, y `SANCTUM_STATEFUL_DOMAINS` en localhost:3000/3001 |
| `backend/bootstrap/app.php` | Modificado | Registra `routes/api.php` y activa `statefulApi()` de Sanctum |
| `backend/bootstrap/providers.php` | Modificado | Agrega `HorizonServiceProvider` |
| `backend/config/queue.php` | Modificado | `retry_after` de redis pasa a 300 s (por encima del timeout de 240 s) |
| `backend/database/migrations/0001_01_01_00000{0,1,2}_*.php` | Modificado | No crean tablas que ya existen; en Postgres, `down()` no borra `users`; `sessions.user_id` admite uuid |
| `backend/phpunit.xml` | Modificado | `APP_KEY` solo para pruebas (los tests fallaban sin ella) |
| `backend/README.md` | Modificado | Arranque, colas, API y estrategia de esquema |
| `backend/config/horizon.php` | Nuevo | 8 supervisores: critical, webhooks, provisioning, billing, sync, notifications, monitoring, default |
| `backend/config/sanctum.php` | Nuevo | Publicado |
| `backend/app/Providers/HorizonServiceProvider.php` | Nuevo | Generado |
| `backend/routes/api.php` y `backend/app/Http/Controllers/Api/V1/HealthController.php` | Nuevo | `GET /api/v1/health`: comprueba la BD y Redis; responde 200 o 503 |
| `backend/tests/Feature/HealthEndpointTest.php` | Nuevo | Prueba del endpoint de salud |
| `backend/database/migrations/0000_00_00_000000_load_canonical_schema.php` | Nuevo | Carga `database/schema.sql` si falta `users` (solo en Postgres) y revoca a `hub_app` los permisos sobre `migrations` |
| `backend/database/migrations/0001_01_01_000003_grant_hub_app_on_framework_tables.php` | Nuevo | Da a `hub_app` permisos sobre las tablas de sesiones, caché y colas |
| `infra/docker-compose.yml` | Modificado | Credenciales de WordPress y MariaDB pasadas a variables; Postgres y Redis publicados solo en 127.0.0.1; bloque de entorno común para app, worker y scheduler; scheduler con `schedule:work`; comentarios corregidos |
| `infra/docker/php/Dockerfile` | Modificado | `composer install` dentro de la imagen, con pdo_pgsql, pgsql y pcntl, y el entrypoint |
| `infra/docker/nginx/default.conf` | Modificado | Solo ejecuta `index.php`, con cabeceras actualizadas y `client_max_body_size 20m` |
| `infra/.env.example`, `infra/.gitattributes`, `infra/docker/php/entrypoint.sh`, `infra/docker/php/Dockerfile.dockerignore` | Nuevo | Variables del compose, saltos de línea LF y `composer install` con bloqueo si falta `vendor/` |

**Decisión técnica tomada:** `database/schema.sql` sigue siendo la fuente de verdad. Una migración base lo carga si la BD está vacía y no hace nada si initdb ya lo cargó. Los cambios futuros van como migración nueva y se reflejan también en `schema.sql`. Se descartó pasar las 203 tablas a Blueprint (se perderían los CHECK, los índices parciales, los triggers y los REVOKE).

**Verificado en Docker real** (por el revisor, en un proyecto aparte que luego se limpió): el build de la imagen funciona; `migrate` en una BD vacía crea 211 tablas en unos 29 s; `migrate` en una BD cargada por initdb no cambia nada; los `pg_dump -s` de ambos caminos coinciden; rollback y `migrate:fresh` funcionan; health responde 200 con pgsql y Redis arriba y 503 sin Redis; Horizon tiene 8 supervisores en marcha.

**Pendientes para el usuario:**
- Ejecutar `php artisan key:generate` sobre `backend/.env` (falta `APP_KEY`; no toqué `.env`).
- **El repo está dentro de OneDrive:** dentro del contenedor, cada comando `artisan` tarda unos 80 s. Conviene mover el repo fuera de OneDrive o a WSL2.
- El PHP de XAMPP no tiene `pdo_pgsql`, así que artisan desde el host no se conecta a Postgres.
- La app se conecta como `hub_owner`, que ignora los REVOKE. Falta un usuario de conexión que herede de `hub_app` para producción.
- `App\Models\User` sigue siendo el de Laravel (la tabla canónica usa uuid y `password_hash`): se adapta en el módulo Identity.
- Nginx todavía no sirve los builds de las SPA (docs/00 §12).

## Decisiones abiertas anotadas (no inventadas)

- **SLA:** valores del prototipo frente a los de `docs/modulos/M-HLP.md`. Hay que decidir cuál es el oficial.
- **Cola `reports` de M-DSH:** no figura en docs/00 §10.
- **Reintentos de la cola `webhooks`:** docs/00 no los fija. Se dejó `tries=3` como valor por defecto; según docs/06, el máximo real sale del ajuste `web_connector.webhook.max_attempts`.
- **D-17:** nombre comercial (`APP_NAME=hub`).
- **D-19:** subdominios y `SANCTUM_STATEFUL_DOMAINS`.
- **D-29:** WordPress Multisite (el servicio actual es WordPress simple).
- **D-10:** bucket de S3.

## Cola de tareas acordada con el usuario (modo ahorro: ~40 % de tokens, 3-4 agentes por workflow)

1. Bloque A del backend: Shared, Identity, Settings y Brands. En curso (`wf_9bf9690f-90a`).
2. Login real con 2FA: el portal se conecta a `/api/v1/auth` y el admin recibe una pantalla de login nueva, con TOTP real.
3. WordPress: módulo Web Connector (`/api/v1/public/wp/*` con token por sitio) y plugin con los shortcodes de la página comercial, verificación HMAC en `/invalidate` y caché, probado en el WordPress de Docker.

## Iteración 4: bloque A del backend (terminada, modo ahorro con 3 agentes, unos 134 000 tokens al reanudar)

**Verificación (revisor, proyecto Docker `hubfinal` limpio):**
- 36 tests OK (732 aserciones).
- `migrate` OK.
- Seeders dos veces sin duplicar datos: 641 permisos, 9 roles, 120 ajustes.
- Cadena de auditoría íntegra.

**Prueba con curl:**

| Paso | Resultado |
|---|---|
| `health` | 200 |
| Login con contraseña mala o correo inexistente | 422 idéntico (no permite enumerar usuarios) |
| Login del admin | 200 |
| `admin/users` antes de cambiar la contraseña | 403 `password_change_required` |
| `admin/users` sin segundo factor | 403 `mfa_required` |
| Alta de TOTP y luego `admin/users` | 200 |
| Usuario sin permiso | 403 en formato RFC 9457 |
| Sin sesión | 401 |

| Archivo / carpeta | Tipo | Contenido |
|---|---|---|
| `backend/app/Shared/` | Nuevo | Errores RFC 9457 con `X-Request-Id`, middleware `idempotency`, auditoría encadenada con el comando `hub:audit:verify`, paginación por cursor, middleware `permission:`, `mfa.recent`, `hub.auth`, organización actual y control de versión (409 si está desactualizada) |
| `backend/app/Modules/Identity/` | Nuevo | Login en 2 pasos con Sanctum SPA, Argon2id, bloqueo por intentos, MFA TOTP con 10 códigos de recuperación y step-up, administración de usuarios, roles y permisos, `IdentitySeeder` (lee `database/seeds`), comando `hub:create-admin` |
| `backend/app/Modules/Settings/` | Nuevo | `SettingsResolver` (contrato → cliente → producto → marca → general), historial y reversión, permiso por clave, seeder (omite las 65 claves `requires_definition`), feriados, horario y `BusinessCalendar` |
| `backend/app/Modules/Brands/` | Nuevo | Entidad emisora, marcas, cuentas bancarias, series (`hub_take_document_number`, 409 si la serie ya está en uso) y temas versionados (contraste WCAG, vista previa, publicación y reversión), más un endpoint público de temas |
| `backend/config/{hub,hashing}.php`, `backend/lang/{es,en}/problems.php` | Nuevo | Ajustes técnicos `HUB_*`, Argon2id y mensajes de error en es/en |
| `backend/tests/Feature/{Identity,Settings,Brands}/` | Nuevo | 33 tests de los módulos (36 en total con los de salud y ejemplo) |
| `backend/app/Models/User.php`, `database/factories/UserFactory.php`, `database/seeders/DatabaseSeeder.php`, `bootstrap/*`, `phpunit.xml`, `.env.example`, `README.md` | Modificado | User sobre la tabla canónica (uuid, `password_hash`), registro de módulos, variables de sesión, Argon y `HUB_*`, sección «Contratos compartidos» en el README |

**Corrección de seguridad del revisor:** quien podía editar roles podía quitarle permisos que él mismo no tenía a cualquier rol, incluso vaciar el rol `admin`. Ahora quitar un permiso exige tenerlo, y se añadió un test para ese caso.

**Pendientes:**
- **Imagen Docker:** `docker compose build app` falla cuando PECL (`redis`) no responde. Hay que fijar la versión o tener una alternativa. Queda la imagen temporal `hub-php:review`.
- **Login y seguridad:** faltan el código por correo, los dispositivos de confianza, `/auth/sessions`, la verificación contra contraseñas filtradas, SSO y la expiración de los tokens de API (`sanctum.expiration` es `null`).
- **Ajustes:** `SettingsReader` del núcleo lee solo el nivel general; hay que pasarlo a `SettingsResolver`.
- **Marcas:** no hay datos para sembrar las 4 marcas ni la entidad emisora.

**Decisiones abiertas nuevas:**
- Códigos de error que no están en docs/06 §5 (`conflict`, `system_role_protected`, `idempotency_in_progress`, `csrf_token_mismatch`, `server_error`).
- Las credenciales inválidas responden 422.
- `permissions.module` guarda la clave del módulo (`identity`), no el código de 3 letras.
- `users.expires_at` aparece en la documentación pero no existe en `schema.sql`.
- `finance` y las cuentas bancarias: M-BRD §7 dice que puede leerlas y `roles.json` no se lo permite.
- Falta definir si el rol `admin` debe tener un mínimo de permisos protegido.

## Correcciones críticas (fuera del workflow)

| Archivo | Cambio | Verificación |
|---|---|---|
| `plugins/hub-connector/src/Plugin.php` | `/invalidate` deja de ser abierto. Lee el cuerpo crudo (máximo 64 KB) y verifica la firma HMAC-SHA256 de `X-Hub-Signature` (`t=…,v1=…`) con `hash_equals`; acepta también el secreto anterior durante una rotación. Rechaza firmas de más de 5 min, descarta `event_id` repetidos (lista de 24 h) y comprueba la marca del sitio (docs/13 §6). Ajustes nuevos: `brand`, `webhook_secret` y `previous_webhook_secret`; un secreto vacío en el formulario conserva el guardado. | `php -l` OK. Script con funciones de WordPress simuladas: sin firma → 401, secreto malo → 401, válida → 200, repetida → 200 `duplicate`, secreto anterior → 200, firma de hace 10 min → 401, otra marca → 409, cuerpo inválido → 400 |
| `backend/.env` | `php artisan key:generate`: se creó `APP_KEY`, que estaba vacía. Autorizado por el usuario («corrige los más críticos»); no se leyó ni se mostró ningún otro valor. | `APP_KEY=base64:` presente |

Pendiente del plugin: guardar los secretos cifrados con openssl (docs/13 §2) y borrar la caché por alcance cuando exista la caché por claves (tarea de WordPress).
| `backlog/backlog-jira.csv` | Reemplazado por el original `HUB_Jira_Importacion_v1.5.csv` que aportó el usuario. El del repo lo había estropeado Excel: estaba en UTF-16, separado por tabuladores, con cada línea entre comillas y con 389 criterios convertidos en `#¿NOMBRE?`. Respaldo en `scratchpad/backup-backlog/`. | Mismas 446 incidencias (67 épicas y 379 historias), 8 columnas en todas las filas, 0 `#¿NOMBRE?`, UTF-8 con BOM y separado por comas (formato que importa Jira) |

## openapi.yaml generado desde el código (2026-10-21)

| Archivo | Tipo | Contenido |
|---|---|---|
| `api/openapi.yaml` | Nuevo | OpenAPI 3.1: 48 rutas y 76 operaciones (Health, Auth, Identity, Settings, Brands). Incluye `x-permission`, Idempotency-Key, errores RFC 9457 y `security: []` en los endpoints públicos |

Verificación: `redocly lint` válido, con 0 errores y 2 avisos menores (falta `license`; health no declara 4XX).
Inferido o supuesto: los esquemas de lectura de Brands y Settings (`additionalProperties: true`), los enums de status, la cookie `laravel_session` y `Retry-After`. Sin verificar: que el guard de token Bearer de Sanctum esté conectado.
Nota: el backlog ya es la v1.5 y no tiene `#¿NOMBRE?`; ese pendiente está resuelto.
                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                       
## Traspaso a C:\dev\hub (2026-10-21)

- Commit `cdea3f6` con push a `origin/main`. `C:\dev\hub` es un clon de ese commit más `backend/.env`. La carpeta `.claude/` queda fuera de git mediante `.git/info/exclude`.
- Verificado: `npm ci` y `tsc --noEmit` de admin y portal sin errores; imagen `hub-php:dev` construida; suite del backend con 37 tests y 744 aserciones, todos pasan.
- Para correr los tests: `bash <scratchpad>/run-tests.sh`, que levanta Postgres y Redis efímeros y usa la app sin montajes.
- Hallazgo: montar `C:\` como volumen en Docker sigue siendo lento fuera de OneDrive (composer pasó de 300 s y falló). Ese intento dejó `backend/vendor/` a medias en el host.

## Iteración 6: módulo WordPress (WCN) y plugin (terminada)

- **Backend `app/Modules/WebConnector/`:**
  - API del plugin `/api/v1/public/wp/*` (site, categorías, planes, contacto) con token Bearer del sitio, como dice la doc; ETag/304, límite de 120 peticiones por minuto, aislamiento por marca.
  - Admin `/api/v1/admin/web-connector/*`: sitios, secretos cifrados con AES-256-GCM y rotación, tokens, avisos.
  - Webhook firmado de invalidación en la cola `webhooks`, con reintentos.
  - 15 rutas nuevas en openapi. Nuevas variables `HUB_VAULT_KEY` y `HUB_WP_REQUESTS_PER_MINUTE`.
- **Plugin 1.1.0:**
  - Secretos cifrados, cliente de 5 s, caché por alcance con última copia y pausa de 60 s si el HUB cae.
  - Shortcodes reales `[hub_planes]`, `[hub_plan]`, `[hub_boton_contratar]`, `[hub_contacto]` y `[hub_selector_moneda]`. Otros 12 quedan registrados sin datos.
- **Verificado:**
  - Suite del backend: 41 tests y 979 aserciones; prueba del plugin: 61/61.
  - De punta a punta con WordPress real: firma mala, vieja o alterada → 401; cambio de precio → webhook → página actualizada.
  - Sin XSS y sin secretos en claro.
- **Pendientes:**
  - Filtro SSRF en la URL del webhook.
  - Endpoints de los 12 shortcodes restantes, que dependen de CAT, BIL, DOM y LRC.
  - Botón de contratar (D-19/D-20), job `ExpireWpSiteTokens` y alerta de avisos fallidos.

## Metas KPI (D-34)

- `database/seeds/settings.json`: 14 metas `dashboard.targets.*` cargadas con la propuesta de `docs/11a` (editables).
- `first_response_minutes` y `node_usage_max_percent` siguen en null a propósito: se derivan del SLA y de la capacidad.
- Nuevo `docs/11a-propuesta-valores-peru.md`: propuesta D-01..D-36 con fuentes. Confianza: 1 alta, 9 media, 26 baja. La deben confirmar el contador y la asesoría legal.

## Iteración 7: Clientes (M-CUS) y seguridad para producción (terminada; 5,7 h y 668 mil tokens)

- **Backend `app/Modules/Customers/`:**
  - Admin: clientes, duplicados, fusión, importación y exportación, ficha 360°, privacidad, contactos, acceso al portal, consentimientos y notas.
  - Portal (`user.type:customer`): la cuenta, los contactos y los consentimientos del propio cliente.
- **Seguridad:**
  - Comando `hub:db:app-user` (rol con login que hereda de `hub_app`).
  - Sanctum vence a los 480 min, con poda diaria.
  - `SystemAdminGuard`: 409 `admin_role_protected` si el rol admin pierde sus permisos mínimos o se queda sin usuarios.
  - `Shared/Http/OutboundUrlGuard` contra SSRF, con la IP fijada al enviar.
- **Frontend:**
  - `@hub/api` `customers.ts` y `views/pages/clientes/*`: lista, formulario y ficha reales.
  - Con `VITE_DEMO=1` siguen los datos mock.
- **Verificado:**
  - Backend: 51 tests y 1.266 aserciones en verde.
  - E2E con Edge, con la app conectada como `hub_app_login`.
  - IDOR del portal: probado, sin acceso a datos de otro cliente.
  - Corregidos: la Idempotency-Key reusada tras 4xx, la marca vacía y la auditoría de borrado con datos personales.
- **Pendientes:**
  - Las auditorías guardan los datos personales completos de antes y después (falta decidir cómo encaja con docs/10).
  - Errores de validación en inglés y el rol `sales` con permiso de borrar (pasan a la iteración 8).
  - Filtros guardados y oyentes LeadWon y MailingUnsubscribed.

## Iteración 8: Catálogo + Pedidos, franja del MVP (en curso desde el 21-10 a las 23:25)
Terminada el 22-10 a las 00:45, en 1,3 h y con 446 mil tokens.

- **Backend:**
  - `Modules/Catalog`: CRUD con precios PEN/USD y vigencia; mismas tablas que el plugin.
  - `Modules/Orders`: PED-000123, precio congelado, IGV desde `tax_rates`, aprobar y anular con Idempotency-Key, eventos OrderCreated, OrderApproved y OrderCancelled.
  - `hub:demo:catalog` (catálogo del prototipo): 55 productos, 78 planes y 96 precios.
  - `roles.json`: sales ya no puede borrar clientes.
  - `lang/es/validation.php`; locale `es`.
- **Frontend:** `views/pages/catalogo/*` y `views/pages/pedidos/*` conectados; `@hub/api` `catalog.ts` y `orders.ts`.
- **Verificado:** 58 tests y 1.531 aserciones. Flujo por curl: totales e IGV correctos, idempotencia, 409 en transiciones inválidas, 403 sin permiso.
- **Decisiones abiertas:**
  - Quién aprueba pedidos: M-ORD dice admin y sales, docs/03 dice admin o finance. Hoy solo admin.
  - El ciclo «por hora» no está en el esquema.
  - Contrato obligatorio al aprobar.
- **Pendientes:** vista previa de totales y edición de borradores.

## Iteración 9: Servicios + Facturación, franja del MVP (en curso desde el 22-10 a las 00:47)
Terminada el 22-10 a las 07:55: 1,1 h más 35 min para repetir la verificación tras un corte de internet; 545 mil tokens.

- **Backend `Modules/Services`:** al aprobar el pedido se crea un servicio `pending` por línea; activar, suspender, reactivar y cancelar; aprovisionamiento manual; portal `/portal/services`.
- **Backend `Modules/Billing`:**
  - Factura para RUC y boleta para DNI, con serie y correlativo de Brands e IGV entero con half-up.
  - Conector SUNAT `fake` (CDR «SIMULACIÓN», da error en producción).
  - Imprimible HTML, anulación, renovación diaria con `hub:billing:renewals` y portal `/portal/invoices`.
- **Banderas para la demo:** `HUB_SERVICES_AUTO_ACTIVATE` y `HUB_BILLING_AUTO_ISSUE`.
- **Webs:** un cambio de plan o precio invalida su caché (`InvalidateCatalogSites`).
- **Frontend:** ruta nueva `#servicios`, Facturas real, la ficha del pedido enlaza el servicio y el comprobante, y la ficha del cliente muestra pestañas reales.
- **Verificado:**
  - 69 tests y 2.025 aserciones.
  - Por curl: F001-1, F001-2 y B001-1 correlativos; la renovación no duplica.
  - 3 aprobaciones o emisiones concurrentes dan 200/409/409, sin huecos.
  - IDOR del portal: 404.
- **Pendientes:**
  - Anular un borrador da 409 por el CHECK del esquema.
  - La regla de factura o boleta no está en la doc.
  - El driver `fake` es el predeterminado: hay que exigir uno explícito en producción.
  - Notas de crédito, OSE real (D-01) y el PDF con la plantilla de la marca.

## Siguiente (22-10): Cobranza + Portal → revisión independiente → prueba completa → commit y push

## Iteración 10: Cobranza + Portal (terminada el 22-10 a las ~15:10; 1,5 h y 424 mil tokens)

- **Billing:**
  - Pagos manuales con aplicación parcial o total a varios comprobantes; validar, rechazar y anular (devuelve el saldo).
  - Vouchers desde el portal (PDF/JPG/PNG/WEBP de hasta 5 MB, en disco privado con nombre UUID).
  - Cobranza diaria a las 07:00 con `hub:billing:dunning` y deuda por tramos, sin recargo por mora.
  - Interfaz `CardGatewayConnector`.
- **Admin:** `cobranza/*` (deuda, pagos, vouchers, avisos); la ficha de factura muestra sus pagos y «Registrar pago»; la ficha del cliente muestra «Deuda y antigüedad».
- **Portal:** `live/LivePortal.tsx` con resumen, servicios, comprobantes y pagos, voucher con barra de progreso y datos de facturación (solo lectura).
- **Verificado:**
  - 75 tests y 2.361 aserciones.
  - Por curl: pago parcial → voucher → `paid`; la anulación devuelve el saldo; cobranza idempotente.
  - IDOR: 404. Archivos disfrazados: 422.
- **Decisiones abiertas:**
  - El esquema no tiene el estado «anulado» para un pago (hoy queda `rejected` + `voided`).
  - Auto-validación al registrar frente a la regla de roles.
- **Pendientes:** envío real de los avisos, que queda pendiente hasta que exista el canal de correo.

## Iteración 11: pago con tarjeta por Mercado Pago (terminada el 22-10 a las 23:45; 324 mil tokens; se interrumpió una vez por el límite de sesión)

- `Modules/Billing`: `Connectors/MercadoPagoConnector`, `Services/CardPaymentService`, `Models/PaymentCheckout`, controlador del portal `card-payment` y webhook `/api/v1/webhooks/mercadopago`.
- Checkout Pro: preferencia por el saldo pendiente; el retorno y el webhook consultan siempre el pago a la API de MP (nunca confían en la URL); firma `x-signature` HMAC-SHA256 con ventana de 5 min, contrastada con los SDK oficiales; un mismo pago nunca se registra dos veces.
- Variables: `MP_ACCESS_TOKEN`, `MP_PUBLIC_KEY`, `MP_WEBHOOK_SECRET`, `MP_SANDBOX`, `MP_CURRENCIES`, `MP_NOTIFICATION_URL`, `HUB_PORTAL_URL`. Sin llaves, el botón se oculta.
- Portal: botón «Pagar con tarjeta» y pantalla de retorno.
- Verificado: 78 tests y 2.530 aserciones; tsc y build del portal; sin secretos en logs ni auditoría; SSRF imposible (URL base fija).
- Pendientes: comisión al cliente como línea del comprobante, reembolsos y contracargos, vencimiento de intentos. Sin probar contra la API real hasta tener las llaves de prueba.

## Commit del MVP (23-10 a las 00:05)

- `dad2fe0` en `main`, con push a `origin`. Incluye todo lo de las iteraciones 6 a 11 (WCN, Clientes, Catálogo, Pedidos, Servicios, Facturación, Cobranza, Mercado Pago, portal).
- Pendiente: la revisión independiente (iteración 12) se detuvo al llegar el límite de uso; se relanza cuando se renueve. Script: `workflows/scripts/iter12-revision-independiente-wf_b2de3cec-d8a.js`.

## 26-10: revisión independiente y rediseño del portal

- **Revisión (iteración 12, 892 mil tokens):** 33 hallazgos verificados y corregidos; 6 de dinero (renovación anulada sin refacturar, voucher aplicado a factura anulada, pedido anulado con factura viva, vencimiento comercial sin avanzar al pagar, factura inicial vencida el mismo día → `billing.initial_invoice_due_days`=7, doble cobro con tarjeta). Suite: 82 tests y 2.688 aserciones. Commit `644014e`.
- `dd08fa2`: se retiraron del repo 6 archivos de Gordon incluidos por error (siguen en disco).
- **Portal (iteración 13):** `shell/PortalShell.tsx`, `shell/routes.ts`, `components/ui.tsx`; `App.tsx` y `live/LivePortal.tsx` sobre el mismo armazón. Corregidos: asistente tapando «Respaldos», etiqueta demo/vivo, hash. Verificado solo en modo demo (tsc 0, build OK, 2 capturas); **pendiente** la verificación con backend real (se detuvo por el límite de uso) y el botón «Pagar pendientes» del saludo, que quedó en estilo secundario.
- Gordon: la suite no arranca con su `backend/config/database.php` actual; se corre restaurando HEAD dentro del contenedor (`scratchpad/run-tests-rev.sh`).
- Portal verificado con backend real (voucher por la interfaz OK) y cabecera alineada con el admin: ☰ con cajón móvil, buscador Ctrl K, «Moneda», Asistente, campana, tema ☀/☾, usuario con empresa; paginador oculto con una sola página. Commits `4b84cf0` y el siguiente. Pendiente: el buscador real no incluye dominios (no hay llamada en @hub/api) y abrir un servicio lleva a la lista, no al detalle.
- WordPress (hub_wordpress): tema Twenty Twenty-Five; plugins activos hub-connector, Kadence Blocks, PublishPress, Post Expirator. Gordon dejó `public-site` (páginas de arranque) sin commit. Siguiente: sitio comercial completo con Kadence + shortcodes (decisión pendiente: sobre public-site o desde cero).
- Gordon dejó el proyecto el 26-10; sus archivos de despliegue siguen sin commit y el usuario pidió no tocarlos por ahora.
- 27-10: emisor real en el seed de demo (legal_entities) y en el portal: GRUPO DE SOLUCIONES CREATIVAS, RUC 20607431117 (dígito verificador OK). Falta la dirección fiscal y las cuentas bancarias.
- 27-10: despliegue de Gordon verificado (suite 82, imágenes nginx/redis/wp/php, compose válido) y commiteado con 3 arreglos: build del frontend en la imagen nginx, sin puertos publicados en prod salvo Caddy, credenciales y backups ignorados. Pendiente: HSTS y cabeceras de seguridad en Caddy/nginx (media).

## 2026-10-28 — Conexión web ↔ sistema probada en vivo
- Contacto y cotización desde la web llegan al sistema (202, guardado en web_form_submissions).
- Corregido: «Elegir plan» perdía el plan; ahora el mensaje de cotización llega con el plan (9f9c3b2).
- Nuevo módulo: bandeja «Solicitudes web» en el admin (API admin list/summary/detail/PATCH estado con versión y auditoría + vista live/demo). 86 tests OK.
- Invalidación de caché: cableada (PlanPriceChanged → aviso firmado), solo a sitios activos; en local el sitio sigue «pending». Activar en producción.
- Pendiente (decisión): estado «atendida» sin vincular requiere añadir un estado (p. ej. closed) al CHECK de web_form_submissions; CRM/Helpdesk aún sin API.

- Decisión (usuario, 2026-10-28): el acceso al portal se da a mano desde la ficha del contacto, antes del pago; el servicio se activa solo con el pago confirmado. Sin automatizar por ahora.
