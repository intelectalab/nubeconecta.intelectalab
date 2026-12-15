# Plan — Módulo Files (adjuntos/fotos) sobre S3

Estado: **BACKEND CONSTRUIDO Y COMMITEADO** (637ccb4, 2026-11-05, 191 tests verdes). Antivirus **diferido** (scan_status 'pending' + stub markScanned). FALTA: enganche con ticket_messages (file_ids en create de mensaje) y widget de subida en frontend (admin+portal). Disco: local en dev, s3 en prod (FILES_DISK=s3 + credenciales en .env del VPS, las pone el usuario).
Objetivo: permitir adjuntar imágenes/archivos a tickets (y reutilizable por reclamos, contratos, etc.) guardando el binario en object storage S3-compatible y solo la metadata en la BD.

## Infraestructura ya lista (no hay que crearla)
- Tabla `files` ya existe en el schema canónico (database/schema.sql:436): polimórfica (`attachable_type`/`attachable_id`), con `disk`, `path`, `original_name`, `mime_type`, `size_bytes`, `checksum_sha256`, `scan_status` (pending/clean/infected/failed), `visibility` (internal/customer), `retention_until`, version, soft delete. UNIQUE(disk, path).
- Disco `s3` configurado en backend/config/filesystems.php (key/secret/region/bucket/url/endpoint/use_path_style_endpoint) → sirve con Contabo Object Storage, Backblaze B2, DO Spaces, AWS o MinIO.
- Adaptador `league/flysystem-aws-s3-v3` YA instalado (composer.lock).
- `.env.example` ya tiene AWS_ACCESS_KEY_ID / AWS_SECRET_ACCESS_KEY / AWS_DEFAULT_REGION / AWS_BUCKET / AWS_USE_PATH_STYLE_ENDPOINT (+ AWS_ENDPOINT / AWS_URL vía config).
- Permiso `identity.file.*` ya existe en permissions.json.
- Referencia existente: ComplaintController ya acepta `file_id` opcional (Rule::exists files) en la respuesta — hoy no hay forma de poblarlo; este módulo lo habilita.

## Lo que debe aportar el USUARIO antes de activar en prod
Crear el bucket en el proveedor S3 y cargar credenciales en .env/secrets del VPS:
`AWS_ACCESS_KEY_ID`, `AWS_SECRET_ACCESS_KEY`, `AWS_BUCKET`, `AWS_DEFAULT_REGION`, `AWS_ENDPOINT`, `AWS_USE_PATH_STYLE_ENDPOINT=true`. (Claude nunca toca esos valores.)
En dev/tests se puede correr contra disco local sin tocar nada de esto.

## Alcance a construir (cuando se retome)
### Backend — módulo nuevo `backend/app/Modules/Files/`
1. **Modelo `File`** sobre `files`: BelongsToOrganization, HasUuids, TracksVersionAndActor, SoftDeletes. $fillable mínimo; los campos de sistema (disk, path, checksum, scan_status, size_bytes, mime_type) los fija el servicio, no el usuario. Relación morphTo `attachable`.
2. **FileService**:
   - `upload(UploadedFile $file, string $attachableType, string $attachableId, string $visibility)`:
     - Validar **mime real** con finfo (no confiar en la extensión), contra lista blanca: image/jpeg, image/png, image/webp, application/pdf (configurable).
     - Validar tamaño ≤ ~10 MB (configurable vía settings).
     - Validar que el attachable pertenece a la org del usuario (anti-IDOR) y que el usuario puede adjuntar ahí.
     - Generar `path` = `organizations/<org>/<attachableType>/<uuid>.<ext>` (nombre saneado, no usar el original en la ruta).
     - Subir a Storage::disk('s3')->put(path, contents, 'private'). Calcular sha256.
     - Crear fila `files` con scan_status='pending' (antivirus diferido → un job no-op o marcar 'clean' directamente en MVP; dejar el gancho para ClamAV).
   - `temporaryUrl(File $f)`: Storage::disk('s3')->temporaryUrl(path, now()->addMinutes(5)) para descarga firmada de corta vida.
   - `delete(File $f, version)`: soft delete + (opcional) borrar del disco; VersionGuard; audit.
3. **FileController** (rutas admin + portal):
   - `POST /api/v1/admin/files` (staff) y `POST /api/v1/portal/files` (cliente): multipart, permission identity.file.create (staff) / gate del portal (cliente solo sobre SUS entidades). Devuelve el recurso File (sin exponer disk/path crudos al cliente).
   - `GET /api/v1/admin/files/{id}` / portal: verifica permiso + **visibility** (un archivo `internal` NUNCA se entrega en el portal del cliente) + que el attachable sea de su org/suyo → devuelve `{ url: <firmada temporal> }` o hace stream.
   - `DELETE` solo staff con permiso.
4. **Enganche con tickets**: en el create de mensaje (TicketController y PortalTicketController `addMessage`) aceptar `file_ids: uuid[]` opcional; validar que cada file existe, es de la org, no está ya adjunto a otra cosa, y setear attachable_type='ticket_message'/attachable_id. Devolver los adjuntos en PortalTicketMessageResource / TicketMessageResource (solo los visibles al público en el portal).
5. **Seguridad (revisar yo mismo, no delegar)**: mime real, tope tamaño, nombres saneados, path con organization_id, URL firmada corta, nunca servir `internal` al cliente, rate-limit de subida, no listar archivos de otra org (scope global), borrar/limpiar en fallo de subida (transacción: si falla el put a S3 no dejar fila huérfana y viceversa).
6. **Tests** backend/tests/Feature/Files/: subir imagen (crea fila + path con org), rechazar mime no permitido, rechazar tamaño excedido, descargar da URL firmada, cliente NO puede ver adjunto internal (403/404), aislamiento por org (404 cross-org), adjuntar file a mensaje de ticket y verlo en el hilo.

### Frontend
- Cliente API `@hub/api/files.ts`: `upload(file, {attachableType, attachableId, visibility})` (multipart), `downloadUrl(id)`, `remove(id, version)`. Registrar en index.ts.
- Widget de adjuntar/arrastrar reutilizable (admin + portal) con vista previa de imágenes y barra de progreso; mostrar adjuntos en el hilo del ticket (miniatura clicable → abre URL firmada).
- Enganchar en los compositores de mensaje de ticket (admin TicketsView y portal).

### Antivirus (fase 2, diferido)
- Servicio ClamAV (contenedor) + job en cola `ScanFile` que lee de S3, escanea, setea scan_status clean/infected/failed. Mientras tanto no servir archivos 'infected'. El campo y el flujo ya quedan preparados en la fase 1.

## Notas
- Empezar directo con `disk='s3'` (decisión del usuario), pero en dev/tests usar disco local para no depender del bucket.
- Reutilizable: el mismo módulo sirve a reclamos (file_id ya existe), contratos (evidencias), etc. Construir general, enganchar primero en tickets.
- Codex sin cupo hasta 2026-11-28 → construir a mano cuando se retome.
