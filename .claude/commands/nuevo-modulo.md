Prepara el esqueleto del módulo: $ARGUMENTS (código corto, por ejemplo BIL)

1. Lee `docs/modulos/M-$ARGUMENTS.md` completo y la fila del módulo en `docs/01-contrato-de-nombres.md`.
2. Crea `backend/app/Modules/<Nombre>/` con Contracts, Domain, Application, Infrastructure, Http, Policies, Database, Tests.
3. Genera las migraciones de las tablas del módulo reproduciendo exactamente `database/schema.sql` (columnas, CHECK, índices, únicos, comentarios).
4. Crea modelos con enums respaldados para cada estado, scope global por `organization_id` y policies vacías con los códigos de permiso del OpenAPI.
5. Registra rutas solo para las operaciones del módulo en `api/openapi.yaml`, respondiendo 501 hasta implementarlas, y una prueba que compare rutas registradas contra el OpenAPI.
6. No implementes lógica de negocio todavía. Informa qué creaste y qué historias del backlog quedan habilitadas.
