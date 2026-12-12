# Cambios de la versión 1.6

Alcance nuevo: `docs/00-requerimientos.md` §28, "NubeConecta como SaaS comercial, migración desde otros sistemas y plantillas de sitio".

## Qué se agregó

| Pieza | Cambio |
| --- | --- |
| Módulo nuevo TEN (Tenancy) | `docs/modulos/M-TEN.md`: planes y complementos de NubeConecta, proveedores como inquilinos con organización propia, registro de prueba desde la web comercial, aprovisionamiento, ciclo de vida, consumo, dominios propios, "Mi suscripción" del proveedor y API pública para la web |
| AUT | Migración desde WHMCS, Blesta, BoxBilling, HostBill, Clientexec y CSV (`M-AUT.md` §15) |
| WCN | Plantillas de sitio WordPress con versiones e instalación con vista previa (`M-WCN.md` §15) |
| Esquema | `organizations.kind` y 13 tablas nuevas (216 en total); trigger `tenant_accounts_guard`; `tenant_lifecycle_events` solo de inserción |
| API | 49 rutas y 66 operaciones nuevas (782 y 1156 en total), con 6 endpoints públicos para la web comercial y la habilidad de token `saas:signup` |
| Permisos y roles | 42 permisos nuevos (683); patrones nuevos en `sales`, `finance` y `support`; MFA reciente para suspender, cerrar y exportar proveedores |
| Ajustes | 26 ajustes nuevos (218); 3 por definir (D-37, D-38, D-39) |
| Estados y flujos | Máquinas 32 a 36 y flujos U, V y W en `docs/03` |
| Reglas | RN-TEN-001 a 016, RN-AUT-021, RN-WCN-021 y 022 (296 en total) |
| Pantallas | P-TEN-01 a 05, P-AUT-13 y 14, P-WCN-14 a 16 (251 en total) |
| Integraciones | Fichas 38 (web comercial), 39 (DNS y ACME de dominios de proveedores) y 40 (migración) en `docs/08` |
| Decisiones | D-37, D-38, D-39 y T-45 (seguridad de filas en PostgreSQL) en `docs/11` |
| Backlog | 8 épicas y 31 historias nuevas (75 y 410 en total), sin tiempos ni responsables; `backlog/HUB_Jira_Importacion_v1.6.csv` |
| Pruebas del esquema | 21 pruebas nuevas (214 en total) |

`make verify` pasa completo.
