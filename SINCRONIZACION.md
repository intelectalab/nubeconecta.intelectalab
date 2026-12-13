# Sincronización del kit v1.7

Qué trae esta rama, qué quedó abierto y en qué orden seguir. El análisis completo que la originó está en el informe de comparación del kit v1.7 con el repositorio.

## Qué cambió

| Área | Cambio |
| --- | --- |
| Documentación | Los 17 documentos que estaban en la versión anterior se actualizaron a la v1.7, y se agregaron `docs/15-widget-embebible.md` y `docs/modulos/M-TEN.md`, que no existían |
| Contratos | `database/schema.sql` pasó de 206 a 216 tablas y `api/openapi.yaml` de 131 a 782 rutas |
| Semillas | Fusionadas, no sobrescritas: el kit manda, pero se conservan las entradas propias del repositorio que el código usa (ver abajo) |
| Backlog | Se agregaron `backlog.json`, `backlog.md`, `backlog_jira.csv` y `HUB_Jira_Importacion_v1.7.csv`, con 76 épicas y 416 historias |
| Verificación | Se agregaron `Makefile` y los cuatro verificadores de `tools/`. Antes no había forma de comprobar que un cambio respetara el contrato |
| Guías | Se agregaron `CLAUDE.md` (con una sección nueva sobre el estado real de este repositorio), `PROMPTS.md`, los comandos de `.claude/commands/` y los `CAMBIOS-v1.6.md` y `CAMBIOS-v1.7.md` |
| Código | Cinco permisos del Libro de Reclamaciones renombrados a los nombres del contrato (ver abajo) |

`docs/11a-propuesta-valores-peru.md` es propio de este repositorio y se conservó. Solo se reformuló una frase que nombraba un ajuste inexistente como si ya existiera.

## Lo que se conservó del repositorio

El kit no los trae, pero **el código los usa**, así que sobrescribir las semillas habría roto el sistema:

- Permisos: `customers.customer.impersonate`, `identity.file.delete`, `portal.complaint.create`, `portal.complaint.view` y los cinco de la Fase 1 de Tenancy (`tenancy.plan.view`, `tenancy.plan.manage`, `tenancy.tenant.view`, `tenancy.tenant.create`, `tenancy.tenant.update`).
- Ajustes: `billing.initial_invoice_due_days`, `portal.login_branding`, `security.mfa.required_for_admin`.
- Rol: `superadmin`.

Resultado: 692 permisos, 224 ajustes y 10 roles.

## Permisos renombrados

El módulo del Libro de Reclamaciones es `complaints` (LRC) en el contrato, pero el código usaba nombres de `helpdesk`. Se renombraron en `ReclamosView.tsx`, `Support/routes/api.php` (las cinco rutas de `/admin/complaints` y la de respuestas) y `KpiController.php`:

| Antes | Ahora |
| --- | --- |
| `helpdesk.complaint.create` | `complaints.complaint.create` |
| `helpdesk.complaint.delete` | `complaints.complaint.delete` |
| `helpdesk.complaint.update` | `complaints.complaint.update` |
| `helpdesk.complaint.view` | `complaints.complaint.view` |
| `helpdesk.complaint.respond` | `complaints.complaint_response.create` |

**Hay que volver a sembrar los permisos** en cualquier base existente, o los usuarios perderán el acceso a Reclamos.

### Corrección del 13-12-2026

La primera entrega de esta rama dejó sin renombrar la línea `$crud('complaints', ComplaintController::class, 'helpdesk.complaint')` de `Support/routes/api.php`. Las rutas de listar, ver, crear, editar y borrar hojas seguían pidiendo `helpdesk.complaint.*`, que ya no existe en `permissions.json`. Al volver a sembrar, los roles `support` y `documentation` habrían recibido 403 en Reclamos mientras la pantalla les mostraba el menú; solo `admin` y `superadmin` seguían entrando por el comodín. Ahora pide `complaints.complaint.*`, y no queda ninguna referencia a `helpdesk.complaint` en el código.

En el mismo commit se agregaron a la tabla de `docs/09-centro-de-configuracion.md` los tres ajustes propios del repositorio que se conservaron en la fusión de semillas. Sin ellos `make settings` fallaba, y no se veía porque `make verify` se detiene en el primer paso que falla (`coherence`). `settings.json` volvió al orden del kit, sin cambiar su contenido.

Si ya creaste la rama con la primera entrega, actualízala con el bundle nuevo:

```bash
git checkout feat/sincronizar-kit-v1.7
git pull /ruta/al/paquete/1-sincronizacion-kit/sincronizacion-kit-v1.7.bundle feat/sincronizar-kit-v1.7
```

Es un avance directo (fast-forward): el commit nuevo va encima del anterior.

## Los 10 hallazgos que `make verify` reporta hoy

Antes de esta rama no había verificador, así que esta deriva existía sin que nadie la viera. Ninguno se resuelve solo: cada uno necesita una decisión. No los silencies tocando el verificador.

Los 10 salen del paso `coherence`. Los demás pasos (`schema`, `settings`, `kpis` y `backlog`) pasan en verde. Como `make verify` se detiene en el primer paso que falla, usa `make -k verify` para que corra todos y confirmar que no hay nada más.

### Tenancy (5) — los resuelve la decisión de fondo

`tenancy.plan.view`, `tenancy.plan.manage`, `tenancy.tenant.view`, `tenancy.tenant.create` y `tenancy.tenant.update` están en las semillas porque el código los usa, pero no son de ninguna operación del contrato: el contrato tiene 27 permisos de tenancy con otra estructura.

Se resuelven al migrar TEN al diseño del kit (`organizations.kind` más `tenant_accounts`), que renombra `tenancy.plan.*` a `tenancy.saas_plan.*` y `tenancy.tenant.*` a `tenancy.tenant_account.*`. Hasta entonces quedan así.

### Portal y reclamaciones (2)

`portal.complaint.create` y `portal.complaint.view` existen en el código pero no en el contrato, que resuelve el Libro de Reclamaciones del cliente por la vía pública (`/public/wp/complaints`). Hay que decidir si el portal autenticado tiene su propia vista de reclamos (entonces van al `openapi.yaml`) o si se elimina esa ruta.

### Dos funciones fuera del contrato (2)

- `customers.customer.impersonate`: suplantar a un cliente está implementado y no figura en el contrato. Es una función sensible: si se queda, necesita su operación en el `openapi.yaml`, su registro en auditoría y exigencia de MFA reciente.
- `identity.file.delete`: el contrato solo contempla crear y ver archivos. Hay que decidir si borrar es legítimo y con qué reglas de conservación.

### El rol superadmin (1)

`roles.json` define `superadmin` con permiso `*`, y el verificador solo acepta el comodín en `admin`. Hay que decidir si `superadmin` se mantiene como rol de plataforma (y se ajusta la regla del verificador, documentándolo) o si sus atribuciones se funden en `admin`.

## Por dónde seguir

El orden importa: cada paso depende del anterior.

1. **Revisar y fusionar esta rama.** No cambia comportamiento salvo el renombrado de permisos.
2. **Decidir el diseño de Tenancy:** migrar a `organizations.kind` más `tenant_accounts`, o rebajar el kit a la Fase 1. Sin esto, los pasos 4 a 7 no se pueden escribir. Hoy `is_operator` y las columnas `saas_*` aparecen en nueve archivos: `PlataformaView.tsx`, `EnsureOperator`, `TenantProvisioner`, `TenantController`, `TenantResource`, `ExpireSubscriptionsCommand`, `PlanLimits`, el modelo `Organization` y `IdentitySeeder`, más los cinco permisos. Siguen siendo pocos, y cuanto más se tarde, más caro sale.
3. **Resolver los otros 5 hallazgos** de la lista de arriba.
4. **Capa de datos del SaaS:** las siete tablas de tenancy, los campos nuevos de `saas_plans` y los 27 permisos. Épicas 471 y 475.
5. **Registro y aprovisionamiento:** el job `ProvisionTenant`, verificación de subdominio y de correo. Épica 479.
6. **API pública para la web comercial:** las cinco rutas de `/public/saas/*` y `/public/platform-status`. Épica 495. Desde aquí el landing ya puede avanzar en paralelo.
7. **Consola del operador y «Mi suscripción»:** las cinco pantallas P-TEN-01 a P-TEN-05 en lugar de `PlataformaView.tsx`. Épicas 485 y 492.
8. **Cerrar el widget y los shortcodes:** `GET /public/wp/whois`, el bloque `whois` y los ocho shortcodes pendientes del plugin, más las seis rutas con nombre distinto. Historia 514.
9. **Migración desde otros sistemas y plantillas de sitio.** Épicas 500 y 505.

## Decisiones del kit que siguen abiertas

| Código | Decisión | Qué bloquea |
| --- | --- | --- |
| D-37 | Producto y entidad emisora con que el operador factura a los proveedores | Épica 475 |
| D-38 | Plazos legales de conservación de datos de un proveedor cerrado | Épica 485 |
| D-39 | Hosting y URL de la red WordPress Multisite de plantillas | Épica 505 |
| T-45 | Política de seguridad de filas en PostgreSQL | Épica 471 |

## Cómo comprobar

```bash
make verify                       # contrato: documentación, esquema, API, permisos, ajustes, KPI, backlog
cd backend && ./vendor/bin/pest   # 88 archivos de prueba
cd frontend && npm run build      # TypeScript de admin y portal
```

`make verify` necesita Python 3 y `openapi-spec-validator`:

```bash
pip install openapi-spec-validator
```

Ten presente que `make verify` **no mira el código**: compara el kit consigo mismo. Que pase en verde no significa que el backend cumpla el contrato.
