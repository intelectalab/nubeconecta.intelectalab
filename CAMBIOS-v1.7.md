# Cambios de la versión 1.7

Alcance nuevo: widget embebible `hub-embed.js` para webs a medida que no son WordPress (`docs/15-widget-embebible.md`), pendiente desde el análisis comercial §23.

| Pieza | Cambio |
| --- | --- |
| Documento nuevo | `docs/15-widget-embebible.md`: instalación, 16 bloques equivalentes a los shortcodes, arquitectura del script (Shadow DOM, caché, tema de la marca), seguridad y pruebas |
| Esquema | Columna `wp_sites.kind` (`wordpress`, `embed`); alcance `embed` en `wp_site_tokens.scope`; un sitio `embed` exige origen permitido y no usa webhook |
| API | La seguridad `wpSiteToken` acepta la clave publicable `embed` desde el navegador solo en las operaciones del widget y desde los orígenes del sitio |
| Reglas | RN-WCN-023 y RN-WCN-024 (298 en total) |
| Ajustes | `web_connector.embed.cache_seconds`, `web_connector.embed.max_origins`, `web_connector.embed.requests_per_minute` (221 en total) |
| Pantallas | P-WCN-01, P-WCN-02 y P-WCN-03 con las acciones de web a medida |
| Decisiones | T-46: clave publicable en el navegador en lugar de un proxy en el servidor del proveedor |
| Backlog | Épica "Widget embebible para webs a medida" con 6 historias (76 épicas y 416 historias); `backlog/HUB_Jira_Importacion_v1.7.csv` |
| Pruebas del esquema | 5 pruebas nuevas (219 en total) |

Los cambios de la v1.6 siguen en `CAMBIOS-v1.6.md`. `make verify` pasa completo.
