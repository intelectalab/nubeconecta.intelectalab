Implementa la historia del backlog: $ARGUMENTS

1. Busca la historia en `backlog/backlog.md` (por número o título) y copia aquí sus criterios de aceptación.
2. Identifica el módulo por la etiqueta y lee `docs/modulos/M-<CÓDIGO>.md` (si la etiqueta es `Shared`, `Platform`, `Operations` o `Integrations`, que no tienen especificación propia, busca el título de la historia en `docs/modulos/`: cada historia está citada en al menos un `M-*.md`), las reglas RN que apliquen en `docs/04-reglas-de-negocio.md` y las transiciones de `docs/03-maquinas-de-estado.md`.
3. Lista las tablas (`database/schema.sql`), operaciones (`api/openapi.yaml`, con su `x-permission`) y ajustes (`database/seeds/settings.json`) que vas a usar. Si falta alguno, detente y propón el cambio antes de programar.
4. Presenta un plan corto y espera confirmación.
5. Escribe primero las pruebas: cada criterio de aceptación, un caso de rechazo, permisos por rol y aislamiento por `organization_id`.
6. Implementa siguiendo CLAUDE.md (reglas no negociables). Nada de valores de negocio en el código.
7. Ejecuta las pruebas del módulo y `make verify`. Informa qué pasó y qué no.
8. Si cambiaste nombres, estados, permisos o ajustes, actualiza docs/01, openapi.yaml, permissions.json, settings.json y el M-*.md correspondiente.
