Revisa los cambios pendientes (git diff contra la rama principal) como revisor exigente. Enfoque: $ARGUMENTS

Comprueba y reporta solo hallazgos concretos, con archivo y línea:
- Reglas no negociables de CLAUDE.md (valores de negocio en código, dinero en float, falta de organization_id, permisos solo en frontend, datos internos en respuestas del portal, falta de idempotencia o auditoría, cambios de estado fuera de transiciones, secretos en logs).
- Coherencia con docs/01, schema.sql, openapi.yaml, permissions.json y settings.json.
- Pruebas: cada criterio cubierto, caso de rechazo, permisos, aislamiento.
- Seguridad: checklist de `docs/10-seguridad-y-privacidad.md`.
No corrijas nada sin que se te pida; entrega la lista ordenada por gravedad.
