# Cambios de la versión 1.8

Alcance nuevo: soporte de NubeConecta al proveedor. El personal de cada proveedor (inquilino) abre, sigue y responde tickets a NubeConecta desde su propio panel, sin otra cuenta ni otro inicio de sesión. Hasta la v1.7 el kit no definía cómo un proveedor pedía ayuda al operador, aunque los planes ya incluían la función `priority_support`.

## Diseño

- Los tickets viven en la mesa de ayuda (HLP) de la organización operadora, a nombre del cliente con que se factura al proveedor (`tenant_accounts.operator_customer_id`), y llevan la cuenta del proveedor en `tickets.tenant_account_id`. El equipo de NubeConecta los atiende en su bandeja de siempre, con SLA, asignación, escalamiento y notas internas.
- El proveedor no necesita un usuario en el portal del operador: lo hace desde su panel por `/admin/tenancy/my-support-tickets`, igual que "Mi suscripción" lee su `tenant_accounts`.
- Solo ve sus tickets y sus mensajes públicos. Facturación va al departamento `billing` y lo demás a `support`. Los planes con `priority_support` usan `tenancy.support.priority_sla_targets`.
- El soporte sigue disponible con la cuenta suspendida, que es cuando más se necesita. Con la cuenta cancelada solo se responden los tickets abiertos.

## Piezas

| Pieza | Cambio |
| --- | --- |
| Requerimientos | `docs/00` §28: subsección "Soporte de NubeConecta al proveedor"; la solo lectura de una cuenta suspendida exceptúa pedir soporte |
| Esquema | Columna `tickets.tenant_account_id` (FK diferida a `tenant_accounts`) con `CHECK` que exige cliente e índice parcial |
| API | `/admin/tenancy/my-support-tickets` (listar y abrir), `/{id}` (ver) y `/{id}/messages` (responder): 3 rutas y 4 operaciones (785 y 1160 en total); esquemas `TenantSupportTicket`, `TenantSupportTicketInput`, `TenantSupportTicketCollection` y `TenantSupportTicketResource`; `Ticket.tenant_account_id` |
| Permisos | `tenancy.tenant_support_ticket.view` y `tenancy.tenant_support_ticket.create` (694 en total), del admin del inquilino |
| Reglas | RN-TEN-017 a RN-TEN-021 (303 en total); RN-TEN-009 remite a la excepción de soporte |
| Ajustes | `tenancy.support.priority_sla_targets`, por definir (225 en total) |
| Pantallas | P-TEN-06 "Soporte de NubeConecta" (252 en total); P-HLP-01 muestra proveedor y plan y filtra por proveedor en la organización operadora |
| Backlog | Historia 517 "Soporte de NubeConecta desde el panel del proveedor" en la épica 485 (76 épicas y 417 historias), también en `backlog/HUB_Jira_Importacion_v1.7.csv` |
| Pruebas del esquema | 2 pruebas nuevas (221 en total) |
| Correcciones | Los totales de `docs/06` (rutas y operaciones por prefijo y total general) estaban en 733 y 1090 desde antes de la v1.6; ahora coinciden con el `openapi.yaml` |

## Qué queda por definir

- Los tiempos de `tenancy.support.priority_sla_targets`. Mientras no se definan, los planes con soporte prioritario usan los tiempos normales del operador.

## Dependencias

La historia 517 necesita `tenant_accounts`, que hoy no existe en el código (el repositorio usa la Fase 1 de Tenancy). Se programa después de resolver ese conflicto y de las épicas 471 y 479.

Los cambios de la v1.7 siguen en `CAMBIOS-v1.7.md`.
