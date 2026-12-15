Construye el conector: $ARGUMENTS (por ejemplo "Namecheap")

1. Lee su ficha en `docs/08-integraciones.md`, incluida la sección "Qué verificar antes de construir". Si algo figura como NO VERIFICADO, detente y pide confirmación o documentación oficial antes de programar.
2. Implementa la interfaz indicada en la ficha (`HostingConnector`, `RegistrarConnector`, etc.) con `capabilities()` honesto: solo lo que la API realmente permite.
3. Credenciales desde la bóveda en el momento de la llamada; nunca en `.env` ni en logs (oculta parámetros sensibles, incluso si viajan en la URL).
4. Limitador de peticiones, reintentos solo para errores transitorios, clasificación de errores (transient, credentials, validation, unknown), escrituras con clave de idempotencia o consulta previa de estado.
5. Sincronización: job con frecuencia leída de `settings`, registro en `sync_runs`, nunca borrar (marcar "no encontrado" y alertar).
6. Pruebas de contrato con respuestas grabadas; ninguna prueba llama a producción.
7. Alternativa manual: para cada operación no soportada, la tarea asistida con su lista de pasos.
