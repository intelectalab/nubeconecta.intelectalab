# Arquitectura del sistema — NubeConecta

> **Para quién:** desarrolladores y soporte técnico.
> **Qué es:** vista de conjunto de cómo se conectan las piezas (frontend, backend, base de datos, servicios externos). El detalle por módulo está en [docs/modulos/](modulos/) y el modelo de datos en [02-modelo-de-datos.md](02-modelo-de-datos.md).

---

## 1. En una frase

NubeConecta es un **monolito modular de Laravel** (una sola API REST organizada en 26 módulos de dominio) con **dos SPA de React** (panel interno y portal del cliente), **PostgreSQL** como base de datos, **Redis + Horizon** para colas y caché, y una **web comercial** (landing Blade + WordPress con el plugin propio). Todo corre en **Docker** detrás de **Caddy** (TLS automático) sobre un VPS.

---

## 2. Diagrama de contenedores

```mermaid
flowchart TB
    subgraph clientes["Navegadores / clientes"]
        admin["Panel interno<br/>(React SPA)"]
        portal["Portal del cliente<br/>(React SPA)"]
        webcom["Web comercial<br/>(landing + WordPress)"]
        widget["Widget embebible<br/>+ Plugin WP en sitios de clientes"]
    end

    caddy["Caddy<br/>(proxy inverso · TLS automático ·<br/>TLS bajo demanda por subdominio de inquilino)"]

    subgraph vps["VPS (Docker Compose)"]
        web["web<br/>(nginx + php-fpm):<br/>sirve API, SPA y landing"]
        app["app<br/>(Laravel API REST)"]
        worker["worker<br/>(Horizon: colas)"]
        scheduler["scheduler<br/>(tareas programadas)"]
        pg[("PostgreSQL 16<br/>216 tablas · RLS por organización")]
        redis[("Redis<br/>sesiones · caché · colas")]
        wp["WordPress<br/>+ Hub Connector"]
        wpdb[("MariaDB<br/>(WordPress)")]
    end

    subgraph ext["Servicios externos"]
        mp["Mercado Pago<br/>(pagos con tarjeta)"]
        ee["Elastic Email<br/>(correo saliente/entrante)"]
        s3["AWS S3 / compatible<br/>(archivos y respaldos)"]
        whm["WHM / cPanel<br/>(hosting)"]
        contabo["Contabo / DigitalOcean<br/>(VPS)"]
        namecheap["Namecheap<br/>(dominios)"]
        sunat["SUNAT / OSE<br/>(facturación electrónica)"]
    end

    admin --> caddy
    portal --> caddy
    webcom --> caddy
    widget --> caddy
    caddy --> web
    web --> app
    app <--> pg
    app <--> redis
    worker <--> redis
    worker <--> pg
    scheduler --> app
    web --> wp
    wp --> wpdb
    wp -->|API /public/wp| app

    app --> mp
    app --> ee
    app --> s3
    worker --> whm
    worker --> contabo
    worker --> namecheap
    app --> sunat
```

> Si tu visor no renderiza Mermaid, el bloque de arriba sigue siendo legible como texto. En GitHub y en VS Code (con extensión) se ve como diagrama.

---

## 3. Las piezas, una por una

### Frontend (`frontend/`, monorepo npm)
- **`apps/admin`** — panel interno (React + TypeScript + Vite + Tailwind). ~101 pantallas. Dev en `http://localhost:3000`.
- **`apps/portal`** — portal del cliente. Dev en `http://localhost:3001`.
- **`packages/ui`** (`@hub/ui`) — componentes compartidos.
- **`packages/api`** (`@hub/api`) — cliente de la API **generado** a partir de [`api/openapi.yaml`](../api/openapi.yaml).
- Librerías transversales: TanStack Query/Table, React Hook Form + Zod, i18next (es/en).

Las SPA se autentican con **Sanctum por cookie de sesión** (no tokens en el navegador). El frontend **solo oculta**; cada permiso se valida de nuevo en el backend.

### Backend (`backend/`, Laravel sobre PHP 8.3+)
- Un módulo por carpeta en `backend/app/Modules/<Modulo>/` con capas `Contracts / Domain / Application / Infrastructure / Http / Policies / Database / Tests`.
- Un módulo usa a otro **solo** por su carpeta `Contracts/` o por **eventos de dominio**; nunca importa modelos de otro módulo.
- Código compartido (dinero, auditoría, idempotencia, ajustes, exportación) en `backend/app/Shared/`.
- Expone la **API REST** (contrato en `api/openapi.yaml`) consumida por las SPA (cookie) y por integraciones y el plugin (tokens/`/public/wp`).

### Procesos de ejecución (contenedores)
| Contenedor | Rol |
| --- | --- |
| `web` | nginx + php-fpm; sirve la API, los *builds* de las SPA y la landing Blade. |
| `app` | servicio PHP de Laravel (plantilla de los anteriores). |
| `worker` | **Horizon**: procesa las colas de Redis (correo, aprovisionamiento, webhooks, jobs). |
| `scheduler` | ejecuta las tareas programadas (`schedule:run`): cobranza, plazos, consumo, ciclo de vida de inquilinos, etc. |
| `postgres` | PostgreSQL 16, base de datos principal (216 tablas). |
| `redis` | sesiones, caché y colas. |
| `wordpress` + `wordpress_db` | web comercial en WordPress + MariaDB, con el plugin **Hub Connector**. |
| `proxy` (Caddy) | reverse proxy y TLS. |

### Base de datos
- **PostgreSQL 16**; el esquema probado es [`database/schema.sql`](../database/schema.sql) (las migraciones de Laravel lo reproducen).
- **`organization_id` en toda tabla de negocio**, con *scope* global y, además, **seguridad de filas (RLS, T-45)** activada: ninguna consulta cruza organizaciones fuera del módulo Tenancy.
- Dos usuarios de BD: `hub_owner` (dueño, migraciones y permisos) y `hub_app` / `hub_app_login` (runtime, restringido).
- Diccionario de datos: [docs/manuales/biblioteca-de-datos.md](manuales/biblioteca-de-datos.md).

### Servicios externos (todos con alternativa manual)
Antes de llamar a un conector el sistema consulta `capabilities()`; si no soporta la operación, crea una **tarea asistida**. Los conectores son de solo lectura salvo habilitación explícita por cuenta.

| Servicio | Para qué | Nota |
| --- | --- | --- |
| **Mercado Pago** | pagos con tarjeta (Checkout Pro) | webhooks deduplicados; sandbox en pruebas. |
| **Elastic Email** | correo saliente y entrante→ticket | credenciales en bóveda / por organización. |
| **AWS S3** (o compatible) | archivos (módulo Files) y respaldos off-site | `FILESYSTEM_DISK=s3`. |
| **WHM / cPanel** | aprovisionar hosting | conector `whm`. |
| **Contabo / DigitalOcean** | aprovisionar VPS | contrato `ServerProvisioner`; crear un servidor es una compra real. |
| **Namecheap** | registrar/renovar dominios | conector de dominios. |
| **SUNAT / OSE** | facturación electrónica peruana | en desarrollo/staging va simulado (CDR ficticio, D-01). |

**Las credenciales de los conectores salen de la bóveda cifrada por organización**, nunca de `.env` (AES-256-GCM, clave fuera del repo y de la BD).

---

## 4. Multi-inquilino (SaaS NubeConecta)
El sistema se vende como SaaS: el módulo **Tenancy** opera a cada proveedor como **inquilino** en su propia organización (`organizations.kind`). Cada inquilino puede tener su **subdominio** (`<cliente>.nubeconecta.com`), con **TLS bajo demanda**: Caddy pregunta a `/internal/tls-check` si el subdominio es un inquilino válido antes de emitir el certificado. Toda consulta filtra por `organization_id` y la base lo refuerza con RLS.

---

## 5. Flujos clave (resumen)
- **Compra en línea:** portal/landing → pedido (idempotente) → pago (Mercado Pago) → al aprobar, aprovisionamiento por conector o tarea asistida → activación del servicio → comprobante (numeración con bloqueo de serie).
- **Soporte:** correo entrante o formulario web → ticket (ruteo, SLA, asignación por departamento, avisos).
- **Web pública ↔ sistema:** WordPress/landing/widget consumen `/public/wp` (catálogo, precios, formularios, documentos legales, estado) **sin** exponer costos, márgenes ni datos internos.

---

## 6. Para profundizar
- Requerimientos y visión: [docs/00-requerimientos.md](00-requerimientos.md).
- Contrato de nombres (tablas, estados, permisos, eventos): [docs/01-contrato-de-nombres.md](01-contrato-de-nombres.md).
- Integraciones y conectores: [docs/08-integraciones.md](08-integraciones.md).
- API: [api/openapi.yaml](../api/openapi.yaml) y [docs/06-api.md](06-api.md).
- Despliegue: [docs/despliegue-produccion.md](despliegue-produccion.md). Respaldos: [docs/respaldo-y-recuperacion.md](respaldo-y-recuperacion.md).
