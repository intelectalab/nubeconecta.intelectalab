# Cambios de la versión 1.8

Alcance nuevo: soporte de NubeConecta al proveedor; respuesta automática al recibir un ticket; asignación por departamento y aviso inmediato de ticket crítico. El personal de cada proveedor (inquilino) abre, sigue y responde tickets a NubeConecta desde su propio panel, sin otra cuenta ni otro inicio de sesión. Hasta la v1.7 el kit no definía cómo un proveedor pedía ayuda al operador, aunque los planes ya incluían la función `priority_support`.

## Diseño

- Los tickets viven en la mesa de ayuda (HLP) de la organización operadora, a nombre del cliente con que se factura al proveedor (`tenant_accounts.operator_customer_id`), y llevan la cuenta del proveedor en `tickets.tenant_account_id`. El equipo de NubeConecta los atiende en su bandeja de siempre, con SLA, asignación, escalamiento y notas internas.
- El proveedor no necesita un usuario en el portal del operador: lo hace desde su panel por `/admin/tenancy/my-support-tickets`, igual que "Mi suscripción" lee su `tenant_accounts`.
- Solo ve sus tickets y sus mensajes públicos. Facturación va al departamento `billing` y lo demás a `support`. Los planes con `priority_support` usan `tenancy.support.priority_sla_targets`.
- El soporte sigue disponible con la cuenta suspendida, que es cuando más se necesita. Con la cuenta cancelada solo se responden los tickets abiertos.
- SLA del soporte prioritario, dentro del horario de atención (no agrega atención fuera de horario):

| Prioridad | Primera respuesta | Solución |
| --- | --- | --- |
| Crítica | 30 minutos | 2 horas |
| Alta | 2 horas | 4 horas |
| Media | 4 horas | 1 día hábil |
| Baja | 8 horas | 3 días hábiles |

- Respuesta automática al recibir un ticket (HLP, para todos los tickets, no solo los de proveedores): confirma número, asunto, prioridad y plazo de la primera respuesta, y avisa si llegó fuera de horario. Se activa por marca y por canal de origen; el texto es la plantilla `ticket.received`. No cuenta como primera respuesta y nunca se envía a tickets del personal, de monitoreo ni a correos automáticos. Cada proveedor la configura también para sus propios clientes.

- Asignación por departamento (HLP): cada persona tiene en su ficha los departamentos que atiende (`users.helpdesk_departments`); el ticket entra al departamento de su tipo (`helpdesk.assignment.department_by_type`) y se asigna solo a quien tenga menos tickets abiertos, por turnos o a nadie (`helpdesk.assignment.mode`). Nunca quita un ticket a quien ya lo tiene. Concreta la historia 88, que ya pedía "asignación por reglas" sin definir cómo.
- Aviso inmediato de ticket crítico (HLP): al entrar un ticket crítico o subir a crítico, aviso por correo y dentro del panel al responsable, al departamento y a destinatarios adicionales (`helpdesk.critical_alert.*`).

## Piezas

| Pieza | Cambio |
| --- | --- |
| Requerimientos | `docs/00` §28: subsección "Soporte de NubeConecta al proveedor"; la solo lectura de una cuenta suspendida exceptúa pedir soporte. `docs/00` §23: subsección "Respuesta automática al recibir un ticket" |
| Esquema | Columna `tickets.tenant_account_id` (FK diferida a `tenant_accounts`) con `CHECK` que exige cliente e índice parcial; columna `users.helpdesk_departments` |
| API | `/admin/tenancy/my-support-tickets` (listar y abrir), `/{id}` (ver) y `/{id}/messages` (responder): 3 rutas y 4 operaciones (785 y 1160 en total); esquemas `TenantSupportTicket`, `TenantSupportTicketInput`, `TenantSupportTicketCollection` y `TenantSupportTicketResource`; `Ticket.tenant_account_id`; `User.helpdesk_departments` y `UserInput.helpdesk_departments` |
| Permisos | `tenancy.tenant_support_ticket.view` y `tenancy.tenant_support_ticket.create` (694 en total), del admin del inquilino |
| Reglas | RN-TEN-017 a RN-TEN-021 y RN-HLP-011 a RN-HLP-015 (308 en total); RN-TEN-009 remite a la excepción de soporte; RN-TEN-019 usa la asignación general |
| Ajustes | `tenancy.support.priority_sla_targets` con los tiempos de arriba, `helpdesk.auto_reply.enabled`, `helpdesk.auto_reply.channels`, `helpdesk.assignment.mode`, `helpdesk.assignment.department_by_type`, `helpdesk.critical_alert.enabled`, `helpdesk.critical_alert.extra_recipients` y `helpdesk.critical_alert.channels` (232 en total) |
| Pantallas | P-TEN-06 "Soporte de NubeConecta" (252 en total); P-HLP-01 muestra proveedor y plan y filtra por proveedor en la organización operadora; la respuesta automática se configura en el centro de configuración y su texto en las plantillas de AUT; P-IDN-03 edita los departamentos de soporte de cada usuario |
| Backlog | Historia 517 "Soporte de NubeConecta desde el panel del proveedor" en la épica 485 ; historia 518 "Respuesta automática al recibir un ticket" en la épica 434; historia 519 "Aviso inmediato de ticket crítico" en la épica 270; criterios concretos en la historia 88 "Asignación automática y escalamiento" (76 épicas y 419 historias), también en `backlog/HUB_Jira_Importacion_v1.7.csv` |
| Pruebas del esquema | 2 pruebas nuevas (221 en total) |
| Correcciones | Los totales de `docs/06` (rutas y operaciones por prefijo y total general) estaban en 733 y 1090 desde antes de la v1.6; ahora coinciden con el `openapi.yaml` |

## Dependencias

Las historias 518 (respuesta automática), 519 (aviso de crítico) y 88 (asignación) no dependen de Tenancy: se puede programar ya sobre el módulo Support que existe. La historia 517 necesita `tenant_accounts`, que hoy no existe en el código (el repositorio usa la Fase 1 de Tenancy). Se programa después de resolver ese conflicto y de las épicas 471 y 479.

Los cambios de la v1.7 siguen en `CAMBIOS-v1.7.md`.
