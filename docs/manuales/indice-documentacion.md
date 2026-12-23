# Índice de documentación por fecha — NubeConecta

> **Qué es:** inventario cronológico de toda la documentación del proyecto, con su fecha y ubicación.
> **Dos acervos, ahora unificados bajo `docs/`:**
> - `docs/` — documentación técnica versionada con el repo.
> - `docs/historial/` — copia versionada de los runbooks de despliegue, planes, auditorías e informes que antes vivían solo en `.claude/` (no versionado). Son el mismo contenido; `.claude/` se conserva como copia de trabajo.
>
> Generado: 2026-12-11.

---

## Resumen por fecha

| Fecha | Documento | Tipo | Ruta |
| --- | --- | --- | --- |
| 2026-10-16 | **Kit técnico base (16 docs 00–14)** | Técnica | `docs/00`…`docs/14` |
| 2026-10-16 | **Fichas de módulo (28: M-AIA … M-WRK)** | Técnica | `docs/modulos/M-*.md` |
| 2026-10-21 | Mapa del sistema (AlojamientoPlus, Hub Central) | Mapa | `.claude/mapa-sistema.md` |
| 2026-10-22 | Propuesta de valores Perú (IGV, plazos, etc.) | Técnica | `docs/11a-propuesta-valores-peru.md` |
| 2026-10-28 | Informe de cambios | Informe | `.claude/informe-cambios.md` |
| 2026-11-05 | Plan — Módulo Files (adjuntos/fotos sobre S3) | Plan | `.claude/files-module-plan.md` |
| 2026-11-25 | Runbook de despliegue — Multitenancy Fase 1 (17 commits) | Despliegue | `.claude/despliegue-multitenancy-fase1.md` |
| 2026-12-07 | CNIU-108 — Informe FPE (1): avance de dos semanas | Informe | `.claude/CNIU-108-informe-fpe-1.md` |
| 2026-12-08 | Plan de pendientes — NubeConecta | Plan | `.claude/plan-pendientes-2026-12-08.md` |
| 2026-12-09 | Runbook de despliegue — PR #1 checkout-fixes-upsell (13 commits) | Despliegue | `.claude/despliegue-checkout-fixes-upsell.md` |
| 2026-12-10 | Runbook de despliegue — release 2026.12.10-2 (7 commits) | Despliegue | `.claude/despliegue-2026.12.10-2.md` |
| 2026-12-11 | Auditoría repo ↔ Kit v1.7 | Auditoría | `.claude/auditoria-kit-v1.7-2026-12-11.md` |
| 2026-12-11 | Despliegue — release 2026.12.11-1 (hotfix frontend) | Despliegue | `.claude/despliegue-2026.12.11-1.md` |
| 2026-12-11 | Plan — Landing/web comercial en Blade | Plan | `.claude/plan-landing-blade-2026-12-11.md` |
| 2026-12-11 | **Manuales (usuario, sistema, administrador, programadores, biblioteca de datos)** | Manual | `docs/manuales/*.md` |
| 2026-12-21 | Guía de inicio rápido (Quick Start) | Manual | `docs/manuales/guia-de-inicio-rapido.md` |
| 2026-12-21 | Preguntas frecuentes y solución de errores (FAQ) | Manual | `docs/manuales/preguntas-frecuentes.md` |
| 2026-12-21 | Arquitectura del sistema (diagrama de contenedores) | Técnica | `docs/arquitectura.md` |
| 2026-12-21 | Manual de instalación y despliegue en producción | Operaciones | `docs/despliegue-produccion.md` |
| 2026-12-21 | Plan de respaldo y recuperación | Operaciones | `docs/respaldo-y-recuperacion.md` |

---

## Detalle por acervo

### `docs/` — documentación técnica base (2026-10-16, salvo nota)

El "kit" técnico con el que arrancó el proyecto. Es la referencia de arquitectura y contrato:

- `00-requerimientos.md` — requisitos, stack, colas y reintentos.
- `01-contrato-de-nombres.md` — nombres de módulos, tablas, estados, permisos, roles, eventos.
- `02-modelo-de-datos.md` — ER del núcleo, tablas por módulo, reglas del esquema.
- `03-maquinas-de-estado.md` — máquinas de estado.
- `04-reglas-de-negocio.md` — reglas de negocio.
- `05-permisos-y-roles.md` — permisos y roles.
- `06-api.md` — contrato de API.
- `07-pantallas.md` — pantallas y rutas.
- `08-integraciones.md` — integraciones y conectores.
- `09-centro-de-configuracion.md` — centro de configuración.
- `10-seguridad-y-privacidad.md` — seguridad y privacidad.
- `11-decisiones-abiertas.md` — decisiones abiertas (D-xx).
- `11a-propuesta-valores-peru.md` *(2026-10-22)* — valores concretos para Perú.
- `12-glosario.md` — glosario.
- `13-plugin-wordpress-hub-connector.md` — plugin de WordPress.
- `14-indicadores.md` — indicadores (KPIs).
- `modulos/M-*.md` — **28 fichas**, una por módulo (M-AIA, M-AUT, M-BIL, M-BRD, M-CAT, M-CFG, M-CLD, M-CTR, M-CUS, M-DOM, M-DSH, M-FIN, M-HLP, M-IDN, M-INV, M-LRC, M-MAI, M-MAP, M-MON, M-ORD, M-PRT, M-PRV, M-SAA, M-SAL, M-SRV, M-VLT, M-WCN, M-WRK).

### `docs/manuales/` — manuales (2026-12-11)

Consolidados a partir del KB del sistema y del código:

- `manual-de-usuario.md` — portal del cliente (para clientes).
- `manual-del-sistema.md` — un apartado por módulo del panel (para el equipo interno).
- `manual-de-administrador.md` — configuración, roles/superadmin y procedimientos internos (para administradores).
- `manual-para-programadores.md` — arquitectura, convenciones y flujo de trabajo (para desarrolladores).
- `biblioteca-de-datos.md` — catálogo de las 206 tablas por módulo (para desarrolladores/analistas).
- `guia-de-inicio-rapido.md` *(2026-12-21)* — primeros pasos del día uno (login, 2FA, cambio de clave), interno y cliente.
- `preguntas-frecuentes.md` *(2026-12-21)* — FAQ y solución de errores comunes.
- `indice-documentacion.md` — este índice.

### `docs/` — arquitectura y operaciones (2026-12-21)

- `arquitectura.md` — diagrama de contenedores y cómo se conectan frontend, backend, BD y servicios externos.
- `despliegue-produccion.md` — instalación inicial en el VPS y procedimiento de cada release.
- `respaldo-y-recuperacion.md` — qué se respalda, dónde, cada cuánto y cómo restaurar.

### `.claude/` — runbooks, planes, auditorías e informes

Documentos de trabajo generados a lo largo del desarrollo (no versionados con el repo):

- **Despliegues (runbooks):** `despliegue-multitenancy-fase1.md` (2026-11-25), `despliegue-checkout-fixes-upsell.md` (2026-12-09), `despliegue-2026.12.10-2.md` (2026-12-10), `despliegue-2026.12.11-1.md` (2026-12-11).
- **Planes:** `files-module-plan.md` (2026-11-05), `plan-pendientes-2026-12-08.md` (2026-12-08), `plan-landing-blade-2026-12-11.md` (2026-12-11).
- **Auditorías e informes:** `mapa-sistema.md` (2026-10-21), `informe-cambios.md` (2026-10-28), `CNIU-108-informe-fpe-1.md` (2026-12-07), `auditoria-kit-v1.7-2026-12-11.md` (2026-12-11).

---

*Nota: las fechas de `docs/` son de commit en git; las de `.claude/` son de última modificación del archivo (esos documentos no se versionan con el repo).*
