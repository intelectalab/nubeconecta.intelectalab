# Backlog

Generado desde `backlog_jira.csv` con `tools/verificar_backlog.py`. Sin estimaciones: el ingeniero a cargo las define.

77 épicas y 457 historias, etiquetadas por bloque de construcción (A–I, ver docs/00 sección 13) y módulo.

## Centro de configuración · `bloque-A Settings`

### 250 · Ajustes por niveles con herencia (Highest)

Como administrador, quiero definir ajustes generales y sobrescribirlos por marca, producto, cliente o contrato, para adaptar reglas sin programar.

Criterios de aceptación:
- Gana el nivel más específico
- La pantalla muestra de dónde viene el valor vigente
- Ningún día, porcentaje ni texto de aviso está en el código

### 251 · Editor de la secuencia de avisos de cobranza (Highest)

Como finanzas, quiero agregar, quitar, editar y desactivar etapas de aviso, para administrar la cobranza según la necesidad.

Criterios de aceptación:
- Cada etapa: momento, acción, canales, plantilla, destinatario, copia interna, hora, días no hábiles y estado
- Por defecto 30, 15, 7 y 3 días antes, el día y suspensión 1 día después

### 252 · Simulador de calendario de avisos (High)

Como finanzas, quiero ver qué avisos y acciones se ejecutarán para una factura de ejemplo, para validar los cambios antes de guardarlos.

Criterios de aceptación:
- Muestra fechas, canales y acciones resultantes

### 253 · Plantillas por marca e idioma con envío de prueba (High)

Como administrador, quiero editar plantillas con variables y probarlas, para comunicar con la marca correcta.

Criterios de aceptación:
- Variables documentadas
- Envío de prueba a un correo interno

### 254 · Auditoría y reversión de ajustes (High)

Como administrador, quiero ver quién cambió un ajuste y revertirlo, para corregir errores de configuración.

Criterios de aceptación:
- Registra valor anterior y nuevo
- Reversión con un clic

### 255 · Catálogo de ajustes administrables (Highest)

Como administrador, quiero administrar plazos de dominios, SSL, licencias, proveedores, capacidad, tickets, panel, seguridad y sistema, para no depender del área de desarrollo para cambiarlos.

Criterios de aceptación:
- Todos los ajustes de la sección 23 del kit disponibles en el panel
- Cada ajuste con valor por defecto

### 256 · Registro de avisos enviados (High)

Como finanzas, quiero ver cada aviso enviado al cliente con su estado de entrega, para responder reclamos.

Criterios de aceptación:
- Fecha, canal, destinatario, plantilla y estado
- Reenvío y aviso manual desde la factura

## Cimientos de plataforma · `bloque-A Shared`

### 2 · Repositorio, Docker y pipeline CI/CD (Highest)

Como desarrollador, quiero un entorno reproducible con pipeline, para desplegar cada cambio con pruebas.

Criterios de aceptación:
- docker compose levanta app, web, worker, scheduler, PostgreSQL y Redis
- El pipeline ejecuta análisis estático, pruebas y construcción de imágenes
- Staging se despliega automáticamente y producción requiere aprobación

### 3 · Estructura modular y reglas de dependencia (High)

Como desarrollador, quiero módulos con interfaces públicas, para evitar acoplamiento entre módulos.

Criterios de aceptación:
- Existe app/Modules con la plantilla de carpetas del kit
- Una prueba de arquitectura falla si un módulo usa modelos de otro

### 4 · Value object de dinero y monedas (Highest)

Como desarrollador, quiero importes en unidad menor con moneda, para evitar errores de redondeo.

Criterios de aceptación:
- Money suma, resta, prorratea y reparte sin perder céntimos
- No se puede operar entre monedas distintas sin conversión explícita

### 5 · Auditoría de solo inserción (Highest)

Como auditor, quiero un registro inalterable de acciones, para investigar cualquier cambio.

Criterios de aceptación:
- Cada escritura registra usuario, fecha, entidad, cambios, resultado e IP
- El usuario de BD de la aplicación no puede actualizar ni borrar audit_events
- Los eventos se encadenan por hash y existe un comando que verifica la cadena

### 6 · Middleware de idempotencia (Highest)

Como desarrollador, quiero repetir una petición sin duplicar efectos, para soportar reintentos.

Criterios de aceptación:
- La misma Idempotency-Key devuelve la misma respuesta
- La misma clave con otro cuerpo responde 422

### 7 · Componentes base del frontend (High)

Como usuario interno, quiero tablas, formularios y diálogos consistentes, para trabajar igual en todos los módulos.

Criterios de aceptación:
- DataTable filtra, ordena y pagina en servidor
- EntityForm valida con Zod y avisa cambios sin guardar
- Existen estados de carga, vacío y error
- Modo claro y oscuro y tema por marca

### 8 · Exportación a Excel, CSV y PDF (Medium)

Como usuario interno, quiero exportar cualquier listado con sus filtros, para analizar o compartir la información.

Criterios de aceptación:
- La exportación corre en cola y entrega un enlace firmado
- Requiere el permiso export del módulo
- Queda registrada en auditoría

### 9 · Internacionalización español e inglés (Medium)

Como usuario, quiero ver el sistema en mi idioma, para usarlo sin barreras.

Criterios de aceptación:
- Ningún texto visible está escrito en el componente
- La API traduce mensajes según Accept-Language

## Editor de textos enriquecido · `bloque-A Automation`

### 451 · Componente de editor enriquecido con variables y vista previa (Highest)

Como redactor del equipo, quiero un editor con formato, tablas, imágenes y variables, para escribir textos claros sin saber HTML.

Criterios de aceptación:
- Negrita, cursiva, listas, enlaces, tablas e imágenes, con navegación por teclado y textos es/en
- Inserta variables del contexto (por ejemplo complaint.code) desde una lista y avisa las desconocidas
- Vista previa con datos de ejemplo o de un registro real que el usuario puede ver
- Un único componente reutilizado por todas las pantallas que editan textos

### 452 · Saneado del HTML enriquecido (Highest)

Como responsable de seguridad, quiero que todo texto enriquecido se guarde limpio de código peligroso, para evitar ataques a quien lo lea.

Criterios de aceptación:
- El backend sanea al guardar con editor.html.allowed_tags, editor.html.allowed_attributes y editor.html.allowed_link_schemes
- Se eliminan scripts, iframes, estilos en línea, atributos de evento y enlaces javascript: o data:
- El editor avisa qué se quitó y la base rechaza lo evidente como defensa adicional
- Pruebas con una batería de cargas XSS conocidas

### 453 · Imágenes del editor en almacenamiento propio (Medium)

Como redactor del equipo, quiero insertar imágenes subidas al sistema, para no depender de enlaces externos.

Criterios de aceptación:
- La imagen se sube a files con antivirus y tamaño máximo editor.images.max_mb
- Exige texto alternativo
- No se aceptan imágenes de dominios externos

### 454 · Historial de versiones de textos enriquecidos (High)

Como redactor del equipo, quiero ver y restaurar versiones anteriores de un texto, para recuperar cambios sin perder la trazabilidad.

Criterios de aceptación:
- Cada guardado crea una versión en rich_text_versions con autor, fecha y resumen del cambio
- Restaurar crea una versión nueva; nunca se borra ni edita una versión
- Aplica a plantillas de correo y avisos, cláusulas y plantillas de contrato, artículos, mensajes de formularios y descripciones; documentos legales y contratos usan sus propias versiones

### 455 · Plantillas de correo, avisos y respuestas predefinidas con editor (High)

Como administrador, quiero redactar avisos, respuestas predefinidas de tickets y cartas del Libro con el editor, para mantener un estilo uniforme por marca.

Criterios de aceptación:
- Plantillas por categoría: aviso, respuesta predefinida, carta de respuesta del Libro y confirmación de formulario
- Las plantillas de WhatsApp siguen en texto plano
- Vista previa y envío de prueba a un correo interno

### 456 · Editor enriquecido en contratos, documentos legales y ayuda (High)

Como documentación, quiero redactar contratos, cláusulas, documentos legales y artículos de ayuda con el editor enriquecido, para entregar textos con formato y variables.

Criterios de aceptación:
- Plantillas de contrato y cláusulas con variables del cliente, servicio y contrato
- Documentos legales de cada marca con vista previa antes de publicar una versión
- Artículos de la base de conocimientos y respuestas de tickets con el mismo editor

### 457 · Mensajes de formularios y descripciones de servicios con editor (Medium)

Como ventas, quiero escribir los mensajes de confirmación de formularios y las descripciones de productos y servicios personalizados con el editor, para que la web los muestre con formato.

Criterios de aceptación:
- Mensaje de confirmación por idioma en el editor de formularios
- Descripción de productos y de tipos de servicio personalizados con formato y vista previa
- El plugin muestra el HTML saneado sin volver a interpretarlo

## Escalamiento y apertura · `bloque-A Platform`

### 163 · Portal personalizado por marca (High)

Como gerencia, quiero que cada marca tenga su portal con dominio y tema, para mantener la identidad de cada marca.

Criterios de aceptación:
- Dominio, logo, colores y catálogo por marca
- Un cliente con varias marcas ve sus servicios según reglas de acceso

### 164 · API pública documentada (Medium)

Como integrador, quiero una API con tokens de alcance limitado, para conectar otros sistemas.

Criterios de aceptación:
- OpenAPI publicado
- Tokens con alcances y límite de peticiones

### 165 · Webhooks salientes (Medium)

Como integrador, quiero recibir eventos del sistema, para reaccionar en tiempo real.

Criterios de aceptación:
- Firma, reintentos y registro de entregas

### 166 · Afiliados y comisiones (Low)

Como ventas, quiero registrar referidos y calcular comisiones, para incentivar ventas.

Criterios de aceptación:
- Reglas por producto
- Liquidación por periodo

### 167 · SSO empresarial (Low)

Como superadministrador, quiero inicio de sesión con el proveedor de identidad, para centralizar accesos.

Criterios de aceptación:
- SAML u OIDC

### 168 · Privacidad y solicitudes de datos personales (Medium)

Como responsable de privacidad, quiero atender solicitudes de acceso y eliminación, para cumplir la normativa aplicable.

Criterios de aceptación:
- Exportación de datos del titular
- Eliminación con retención legal aplicada

### 169 · Idiomas adicionales (Low)

Como administrador, quiero agregar un idioma sin programar, para atender nuevos mercados.

Criterios de aceptación:
- Se agrega con archivos de traducción y plantillas

## Identidad, roles y permisos · `bloque-A Identity`

### 11 · Inicio de sesión con MFA TOTP (Highest)

Como usuario interno, quiero iniciar sesión con segundo factor, para proteger mi cuenta.

Criterios de aceptación:
- Contraseñas con hash Argon2id
- MFA obligatorio para personal con códigos de recuperación
- Límite de intentos por IP y por cuenta

### 12 · Gestión de sesiones y dispositivos (Medium)

Como usuario, quiero ver y cerrar mis sesiones activas, para detectar accesos indebidos.

Criterios de aceptación:
- Lista sesiones con dispositivo, IP y último uso
- Permite cerrar una sesión remota
- Los accesos quedan registrados

### 13 · Roles iniciales y permisos por acción (Highest)

Como superadministrador, quiero roles con permisos granulares, para aplicar mínimo privilegio.

Criterios de aceptación:
- Roles iniciales: administrador, ventas, finanzas, soporte, documentación y tramitación, contador externo, técnico temporal, cliente administrador y cliente usuario
- Los permisos siguen modulo.entidad.accion
- Una prueba recorre cada endpoint contra cada rol

### 14 · Roles personalizados (Medium)

Como superadministrador, quiero crear roles combinando permisos, para adaptar el acceso a mi equipo.

Criterios de aceptación:
- Se crean, editan y asignan desde el panel
- Los roles iniciales no se pueden borrar

### 15 · Reautenticación para acciones sensibles (High)

Como responsable de seguridad, quiero exigir MFA reciente en acciones críticas, para reducir el riesgo de sesiones robadas.

Criterios de aceptación:
- Revelar secretos, ejecutar en servidores y autorizar reembolsos piden MFA de menos de 10 minutos

## Infraestructura del propio sistema · `bloque-A Platform`

### 236 · Despliegue en VPS Contabo (Highest)

Como desarrollador, quiero desplegar el sistema en el VPS definido, para arrancar con la infraestructura elegida.

Criterios de aceptación:
- Contenedores de la sección 12 funcionando
- HTTPS y endurecimiento básico del servidor

### 237 · Correo saliente por Elastic Email (High)

Como desarrollador, quiero enviar avisos y facturas por Elastic Email, para asegurar la entrega.

Criterios de aceptación:
- Dominio con SPF, DKIM y DMARC
- Registro de rebotes

### 238 · Respaldos fuera del VPS (Highest)

Como administrador, quiero copias cifradas del sistema en otro proveedor, para recuperarlo si el VPS falla.

Criterios de aceptación:
- Respaldo diario en AWS S3 con versionado y credenciales que solo pueden escribir
- Prueba de restauración documentada

## Marcas y entidades legales · `bloque-A Brands`

### 17 · Gestión de marcas comerciales (High)

Como gerencia, quiero registrar cada marca con su identidad, para operar varias marcas centralizadas.

Criterios de aceptación:
- Cada marca tiene logo, colores, dominio y remitente de correo
- Los clientes y servicios guardan su marca de origen

### 18 · Entidad emisora única y series (High)

Como facturación, quiero configurar el único RUC con sus series, para emitir documentos correctos para las 4 marcas.

Criterios de aceptación:
- Datos fiscales, cuentas bancarias en PEN y USD y series
- Todas las marcas usan la misma entidad

## Notificaciones y automatizaciones · `bloque-A Automation`

### 104 · Plantillas por idioma, país, marca y servicio (High)

Como administrador, quiero mensajes adaptados a cada cliente, para comunicar con la marca correcta.

Criterios de aceptación:
- Variables documentadas
- Vista previa antes de activar

### 105 · Motor de reglas por evento (High)

Como administrador, quiero definir qué pasa ante cada evento, para automatizar sin programar.

Criterios de aceptación:
- Evento, condiciones y acciones (notificar, crear tarea, crear ticket, webhook)
- Registro de cada ejecución

### 106 · Registro de entregas y prevención de duplicados (High)

Como administrador, quiero saber si un aviso llegó, para responder reclamos.

Criterios de aceptación:
- Estado de entrega y rebotes
- Clave de deduplicación por evento, destinatario y periodo

## Política de seguridad administrable · `bloque-A Identity`

### 420 · Política de contraseñas administrable (Highest)

Como administrador, quiero fijar longitud mínima, complejidad, caducidad e historial de las contraseñas, para proteger las cuentas según la política de la empresa.

Criterios de aceptación:
- Longitud mínima por defecto 10
- No se repiten las últimas contraseñas del historial
- Al caducar se pide cambiarla al iniciar sesión

### 421 · Segundo factor por código al correo (Highest)

Como usuario, quiero recibir un código en mi correo como segundo factor, para entrar sin una aplicación de autenticación.

Criterios de aceptación:
- El código vence, admite pocos intentos y se usa una sola vez
- Pedir otro invalida el anterior
- Se puede deshabilitar en la política

### 422 · Alta, verificación y baja del segundo factor por aplicación (Highest)

Como usuario, quiero activar, verificar y desactivar el segundo factor con una aplicación TOTP, para proteger mi cuenta.

Criterios de aceptación:
- Alta con código QR y confirmación
- Desactivar exige MFA reciente
- Si la política me obliga, solo con otro método activo

### 423 · Obligatoriedad del segundo factor por rol y tipo de usuario (Highest)

Como administrador, quiero decidir si el segundo factor es obligatorio u opcional por rol y por tipo de usuario personal o cliente, para exigirlo donde hace falta.

Criterios de aceptación:
- La regla del rol gana a la del tipo de usuario
- El administrador siempre lo exige
- Un usuario obligado sin segundo factor solo puede enrolarse

### 424 · Bloqueo por intentos y duración de sesión (High)

Como administrador, quiero fijar los intentos antes del bloqueo, su duración y la duración de la sesión, para frenar ataques de fuerza bruta.

Criterios de aceptación:
- Bloqueo con la misma respuesta que una credencial inválida
- El administrador desbloquea con auditoría
- Cambiar la contraseña cierra las otras sesiones

### 425 · Dispositivos de confianza (High)

Como usuario, quiero marcar mi navegador como de confianza por un plazo, para no escribir el segundo factor cada vez.

Criterios de aceptación:
- Plazo administrable; 0 lo desactiva
- Nunca evita el MFA reciente de acciones sensibles
- El usuario y el administrador lo revocan

## Preparación para SaaS · `bloque-A Shared`

### 171 · organization_id en todas las tablas de negocio (Highest)

Como desarrollador, quiero un filtro global por organización, para poder ofrecer el sistema como SaaS sin rehacerlo.

Criterios de aceptación:
- Toda tabla de negocio tiene organization_id con índice
- Un filtro global lo aplica en cada consulta
- Una prueba falla si una consulta devuelve datos de otra organización

### 172 · Configuración por organización (High)

Como desarrollador, quiero que llaves API, marcas, series y ajustes pertenezcan a la organización, para no dejar datos de la empresa escritos en el código.

Criterios de aceptación:
- Los conectores reciben credenciales por parámetro
- Archivos, colas y caché llevan el identificador de la organización

## Roles y permisos personalizados · `bloque-A Identity`

### 427 · Crear roles con matriz de permisos por módulo y acción (Highest)

Como administrador, quiero crear un rol y marcarle permisos uno por uno en una matriz por módulo y acción, para dar a cada persona solo lo que necesita.

Criterios de aceptación:
- La matriz muestra módulos, entidades y acciones con los permisos que exigen MFA reciente
- Un rol de cliente solo admite permisos del portal
- Cada cambio queda en auditoría con la lista anterior

### 428 · Copiar un rol existente como base (High)

Como administrador, quiero copiar un rol existente y ajustarlo, para no armar los permisos desde cero.

Criterios de aceptación:
- La copia tiene los mismos permisos y audiencia
- Queda registrado de qué rol se copió
- La copia es un rol personalizado

### 429 · Roles del sistema protegidos (High)

Como administrador, quiero que los roles iniciales no se puedan borrar ni cambiar de código, para no romper el sistema por error.

Criterios de aceptación:
- Borrar o renombrar un rol del sistema → rechazado también por la base
- Un rol con usuarios no se borra
- Un rol personalizado no se convierte en rol del sistema

## SaaS: organizaciones inquilinas y aislamiento · `bloque-A Tenancy`

### 472 · Organización operadora e inquilinas (Highest)

Como operador de NubeConecta, quiero distinguir mi organización de las de cada proveedor, para que ningún proveedor vea datos de otro.

Criterios de aceptación:
- organizations.kind con valores operator y tenant y una sola operadora (índice único parcial)
- El trigger tenant_accounts_guard rechaza una cuenta en una organización tenant o apuntando a la operadora
- Las tablas de TEN solo se consultan desde la organización operadora

### 473 · Política de seguridad de filas por organización (Highest)

Como operador de NubeConecta, quiero una segunda barrera de aislamiento en PostgreSQL, para que un error de filtro no exponga datos de otro proveedor.

Criterios de aceptación:
- Cada conexión fija app.organization_id al inicio de la petición o del job
- Las tablas con organization_id tienen política RLS activa; los jobs de TEN usan un rol con BYPASSRLS
- Prueba automática de aislamiento sobre todas las tablas con organization_id entre dos inquilinos

### 474 · Funciones habilitadas por plan (High)

Como operador de NubeConecta, quiero activar o no cada función según el plan del proveedor, para vender planes con alcances distintos.

Criterios de aceptación:
- Una función fuera de saas_plans.features responde 403 feature_not_in_plan
- El panel oculta menús y botones de funciones no incluidas
- La organización operadora tiene todas las funciones

## Bóveda de credenciales · `bloque-B Vault`

### 73 · Cifrado de accesos y llaves API (Highest)

Como responsable de seguridad, quiero accesos de clientes y llaves API cifrados, para que una fuga de la base no exponga credenciales.

Criterios de aceptación:
- AES-256-GCM antes de guardar
- La clave vive en el gestor de secretos del servidor, fuera del repositorio y de la base
- Clave distinta por entorno

### 74 · Registro de secretos por tipo (Highest)

Como administrador de infraestructura, quiero guardar accesos SSH, WHM, cPanel, API y otros, para dejar de usar archivos sueltos.

Criterios de aceptación:
- Tipos definidos con sus campos
- Se asocian a proveedor, cuenta, servidor, cliente, servicio o proyecto

### 75 · Revelación con MFA y bitácora (Highest)

Como técnico, quiero revelar un secreto cuando lo necesito, para hacer mi trabajo dejando rastro.

Criterios de aceptación:
- Exige permiso, concesión vigente, MFA reciente y motivo
- Registra usuario, secreto, IP y fecha; nunca el valor
- El listado nunca devuelve valores

### 76 · Concesiones temporales y revocación (High)

Como responsable de seguridad, quiero dar acceso por tiempo limitado, para aplicar mínimo privilegio.

Criterios de aceptación:
- La concesión caduca sola
- La revocación es inmediata

### 77 · Rotación y caducidad (Medium)

Como responsable de seguridad, quiero saber qué credenciales toca rotar, para reducir la exposición.

Criterios de aceptación:
- Cada secreto tiene fecha de rotación
- Un job crea tareas de rotación

### 78 · Límite de revelaciones y sin exportación masiva (High)

Como responsable de seguridad, quiero bloquear extracciones anómalas, para detectar abuso.

Criterios de aceptación:
- Límite por usuario y hora con alerta
- No existe exportación de valores

## Catálogo completo por categorías · `bloque-B Catalog`

### 414 · Categorías fijas del catálogo completo (High)

Como administrador, quiero tener las categorías de hosting compartido, reseller, VPS, servidores dedicados, cloud, dominios, SSL, correo, páginas web, tiendas, Moodle, licencias, soporte, desarrollo a medida y personalizados, para ordenar todo lo que vendo.

Criterios de aceptación:
- Las categorías fijas vienen del seeder y no se borran ni cambian de tipo
- Una raíz por tipo fijo y tipo de shortcode único
- Se pueden agregar subcategorías y categorías personalizadas

### 415 · Correo corporativo con cPanel, Google Workspace y Microsoft 365 (Medium)

Como ventas, quiero vender correo corporativo de cPanel, Google Workspace y Microsoft 365 desde la categoría de correo, para ofrecer las tres opciones.

Criterios de aceptación:
- Productos de correo con su proveedor y licencias por usuario
- Se muestran con `[hub_planes tipo="correo"]`
- El costo y el proveedor no salen en la web

### 416 · Páginas web, tiendas virtuales, Moodle y licencias en el catálogo (Medium)

Como ventas, quiero publicar planes de páginas web, tiendas virtuales, plataformas Moodle y licencias, para cotizarlos o venderlos desde la web.

Criterios de aceptación:
- Cada categoría con su tipo de shortcode
- Pueden venderse por cotización
- Se enlazan con su componente del mapa

### 417 · Soporte, mantenimiento y desarrollo a medida en el catálogo (Medium)

Como ventas, quiero publicar planes de soporte y mantenimiento y servicios de desarrollo a medida, para venderlos con el mismo flujo.

Criterios de aceptación:
- Cobro único o recurrente
- Solo por cotización cuando corresponde
- Tareas de entrega desde un tipo de servicio

### 418 · Catálogo por categoría para el plugin (Highest)

Como plugin Hub Connector, quiero leer las categorías y los planes por categoría o tipo personalizado con precio vigente, para pintar `[hub_planes]` y `[hub_comparador]`.

Criterios de aceptación:
- Filtros por tipo, ids, destacados, ciclo y moneda
- Solo planes activos con precio vigente de la marca
- Sin costos ni proveedor

## Catálogo de hosting, VPS y dominios · `bloque-B Catalog`

### 337 · Productos marcados para venta en línea (Highest)

Como ventas, quiero marcar qué productos se venden en línea, para que la web muestre Contratar o Solicitar cotización según corresponda.

Criterios de aceptación:
- Solo hosting compartido, dominios, SSL y correo se marcan por defecto
- El catálogo público expone solo planes activos con precio vigente, sin costos ni proveedor
- Un producto sin venta en línea no entra al carrito

### 338 · Paquetes de hosting con recursos, paquete WHM y nodo preferido (Highest)

Como ventas, quiero definir los recursos de cada paquete, su paquete de WHM y el nodo preferido, para que la compra cree la cuenta correcta sin intervención.

Criterios de aceptación:
- Paquete de WHM obligatorio
- Si el nodo preferido no tiene capacidad se usa otro con capacidad o pasa a revisión manual según el ajuste
- El público nunca ve WHM ni nodo

### 339 · Planes VPS con proveedor y plan de origen (High)

Como ventas, quiero definir CPU, RAM, disco, transferencia, sistemas operativos y si es administrado, con su proveedor y plan de origen, para vender VPS con el costo controlado.

Criterios de aceptación:
- Plan de origen obligatorio
- El costo por ciclo solo lo ve finanzas
- Complementos de respaldos, licencia cPanel e IP adicional

### 340 · Dominios por extensión con costos, precios y margen mínimo (High)

Como finanzas, quiero mantener por extensión el registrador por defecto, los costos de registro, renovación y transferencia y el precio por moneda, para no vender dominios bajo el margen.

Criterios de aceptación:
- Una ficha por extensión
- Alerta cuando el margen cae bajo el mínimo con el tipo de cambio del día
- Una extensión en venta en línea exige precio de registro y renovación

### 341 · Ficha comercial por marca: nombre, orden, destacado y vigencia (High)

Como ventas, quiero decidir cómo se vende cada producto en cada marca, para adaptar la oferta de cada web.

Criterios de aceptación:
- Una ficha por producto y marca
- Venta en línea solo si además el producto la tiene
- Fuera de vigencia no aparece en la web

### 342 · Paquete combinado de hosting, dominio, SSL y correo en la web (Medium)

Como visitante, quiero contratar un paquete combinado con precio propio, para resolver todo en una compra.

Criterios de aceptación:
- Precio del paquete distinto a la suma
- Se vende en línea solo si todos sus componentes lo permiten
- Genera un servicio por componente

### 343 · Cambios de precio con vigencia y aviso al cliente (High)

Como finanzas, quiero programar cambios de precio de planes y extensiones con fecha de vigencia, para avisar a los clientes antes de su renovación.

Criterios de aceptación:
- Vigencias sin superposición
- Aviso una sola vez por servicio o dominio antes de la siguiente renovación
- Nunca cambia facturas emitidas

### 344 · Catálogo publicado al instante en la web (Medium)

Como ventas, quiero que un cambio de precio, ficha o venta en línea se vea al instante en las webs WordPress de la marca, para no mostrar precios viejos.

Criterios de aceptación:
- Guardar el cambio envía un aviso firmado de invalidación a cada sitio activo de la marca
- El plugin renueva solo las entradas afectadas de su caché
- Un aviso fallido se reintenta y alerta

## Catálogo de productos y servicios · `bloque-B Catalog`

### 26 · Productos, categorías y planes (Highest)

Como administrador, quiero definir productos con precio, costo y ciclo, para vender de forma consistente.

Criterios de aceptación:
- Soporta modalidad única y recurrente con ciclos mensual, trimestral, semestral, anual y personalizado
- Precio por moneda, impuesto, costo interno y proveedor
- Catálogo filtrable por marca

### 27 · Complementos y paquetes combinados (Medium)

Como ventas, quiero vender paquetes como hosting + dominio + SSL + correo, para simplificar la oferta.

Criterios de aceptación:
- Un paquete genera un servicio por componente
- Admite precio de paquete distinto a la suma

### 28 · Políticas por producto (Medium)

Como administrador, quiero definir suspensión, cancelación, SLA y avisos por producto, para automatizar según el tipo de servicio.

Criterios de aceptación:
- Cada producto tiene días de aviso y política de suspensión propios
- Se puede sobrescribir por cliente o contrato

## Clientes y ficha 360 · `bloque-B Customers`

### 20 · Alta y edición de clientes (Highest)

Como ventas, quiero registrar personas y empresas de cualquier país, para centralizar la cartera.

Criterios de aceptación:
- Valida el documento según tipo y país (RUC, DNI, NIF, RFC, otro)
- Guarda moneda, idioma, zona horaria, marca de origen y responsable
- Detecta posibles duplicados antes de guardar

### 21 · Contactos y usuarios de la organización (High)

Como cliente administrador, quiero dar acceso a varias personas de mi empresa, para repartir responsabilidades.

Criterios de aceptación:
- Contactos técnicos, administrativos y autorizados
- Cada contacto puede tener usuario de portal con permisos propios

### 22 · Ficha 360 del cliente (High)

Como usuario interno, quiero ver todo lo del cliente en una pantalla, para atenderlo sin buscar en varios lugares.

Criterios de aceptación:
- Pestañas de servicios, dominios, infraestructura, facturas, pagos, tickets, tareas, contratos, documentos e historial
- Muestra rentabilidad solo a roles con permiso
- Cada sección enlaza a su detalle

### 23 · Importación y deduplicación de clientes (High)

Como administrador, quiero importar clientes desde Excel, para migrar sin volver a digitar.

Criterios de aceptación:
- Vista previa con validación fila por fila
- Reporte de errores descargable
- Fusión manual de duplicados conservando historial

### 24 · Etiquetas y campos personalizados (Medium)

Como administrador, quiero agregar datos propios a clientes y servicios, para adaptar el sistema sin programar.

Criterios de aceptación:
- Campos de texto, número, fecha y lista
- Se pueden usar como filtro y en exportaciones

## Proveedores y cuentas · `bloque-B Providers`

### 30 · Ficha de proveedor (High)

Como administrador de infraestructura, quiero registrar cada proveedor con sus datos y contratos, para saber con quién trabajo y cuánto cuesta.

Criterios de aceptación:
- Datos comerciales, portal, contactos, moneda, SLA y notas internas
- Historial de incidencias y facturas recibidas

### 31 · Múltiples cuentas por proveedor (Highest)

Como administrador de infraestructura, quiero administrar cada cuenta de forma independiente, para controlar Reseller 01, 02, 03 y futuras.

Criterios de aceptación:
- Cada cuenta tiene costo, renovación, estado y credenciales en la bóveda
- Se agregan cuentas nuevas sin cambios de código

### 32 · Alertas de renovación de proveedores (Medium)

Como finanzas, quiero saber qué costos vencen pronto, para no perder un servicio por falta de pago.

Criterios de aceptación:
- Listado de costos próximos a vencer por fecha
- Aviso configurable antes de la renovación

## Servicios contratados y renovaciones · `bloque-B Services`

### 34 · Alta de servicio contratado (Highest)

Como usuario interno, quiero asociar un producto a un cliente, para controlar lo que tiene contratado.

Criterios de aceptación:
- El servicio guarda cliente, marca, plan, estado y fecha de vencimiento comercial
- Se enlaza a uno o varios recursos técnicos

### 35 · Suscripciones y próxima facturación (Highest)

Como facturación, quiero definir el ciclo de cobro de cada servicio, para facturar sin olvidos.

Criterios de aceptación:
- Cada suscripción tiene ciclo, precio, moneda y próxima fecha
- Cambiar de plan calcula prorrateo

### 36 · Panel de renovaciones (High)

Como ventas, quiero ver todo lo que vence en los próximos días, para gestionar renovaciones a tiempo.

Criterios de aceptación:
- Filtros por fecha, cliente, marca, categoría y proveedor
- Permite agrupar renovaciones de un cliente en una sola factura

### 37 · Estados del servicio con historial (High)

Como usuario interno, quiero suspender, reactivar y cancelar con registro, para saber qué pasó y quién lo hizo.

Criterios de aceptación:
- Transiciones validadas por máquina de estados
- Suspender y cancelar piden confirmación y permiso
- Cada cambio queda en el historial

### 538 · Cambio de plan desde el área del cliente (High)

Como cliente, quiero subir o bajar de plan, para pagar solo lo que uso.

Criterios de aceptación:
- Subir: paga la diferencia de los días que quedan y se aplica con el pago confirmado
- Bajar: se aplica al vencer, sin cobro ni devolución
- El importe cambió desde que lo vio: 409 y vuelve a mostrarlo
- Sin conector o con error: tarea para soporte y el cliente ve que está en proceso

### 539 · Renovación por adelantado (Medium)

Como cliente, quiero renovar antes del vencimiento, para no preocuparme después.

Criterios de aceptación:
- El vencimiento avanza solo con el pago confirmado
- El periodo pagado no se vuelve a facturar
- Pasado el límite de meses por delante no se ofrece

### 540 · Cancelación pedida por el cliente (High)

Como cliente, quiero pedir la cancelación de un servicio, para no recibir otro cobro.

Criterios de aceptación:
- Elige al vencer o cuanto antes y escribe el motivo
- La confirma o rechaza un administrador; soporte recibe 403
- Confirmada al vencer: no se factura otro periodo y puede conservarlo hasta esa fecha

## Servicios personalizados · `bloque-B Catalog`

### 407 · Tipos de servicio personalizados sin programar (Highest)

Como administrador, quiero crear un servicio nuevo con nombre, categoría existente o nueva, descripción, icono y marcas donde se ofrece, para vender servicios que el catálogo estándar no tiene.

Criterios de aceptación:
- Código único
- Activar exige marcas y un producto con precio
- Un tipo archivado deja de venderse y sus servicios se conservan

### 408 · Campos propios del servicio con tipos validados (Highest)

Como administrador, quiero definir los datos que se piden al contratar o que completa soporte: texto, número, lista, fecha, archivo o casilla, para tener la información de cada servicio ordenada.

Criterios de aceptación:
- Una lista exige opciones
- Cada valor se guarda en la columna de su tipo y la base rechaza un tipo distinto
- Un campo con valores no cambia de tipo: se desactiva

### 409 · Precio, ciclo, costo y proveedor del servicio personalizado (High)

Como administrador, quiero fijar precio único o recurrente, ciclos, precios en soles y dólares, y costo y proveedor opcionales, para cobrarlo y medir su rentabilidad.

Criterios de aceptación:
- Producto y planes creados desde el tipo
- El costo solo lo ve quien tiene permiso de costos
- Los precios siguen las vigencias y avisos del catálogo

### 410 · Entrega con tareas plantilla y contrato obligatorio (High)

Como soporte, quiero que al activarse un servicio personalizado se creen sus tareas de entrega y se exija contrato si corresponde, para entregarlo siempre igual.

Criterios de aceptación:
- Las tareas plantilla se crean con responsable y plazo
- Sin contrato vigente el servicio no se activa si el tipo lo exige
- Los campos que completa soporte son obligatorios antes de activar

### 411 · Componente del mapa y datos visibles en el portal (High)

Como soporte y cliente, quiero que el servicio cree su componente en el mapa del cliente y que el portal muestre solo los datos elegidos, para ver el servicio en contexto sin exponer datos internos.

Criterios de aceptación:
- El tipo de componente sale del tipo de servicio
- El portal muestra solo los campos visibles
- Nunca muestra costo ni proveedor

### 412 · Venta en línea o por cotización con shortcode inmediato (High)

Como ventas, quiero que un tipo nuevo se venda en línea o solo por cotización y aparezca al instante en las webs, para publicarlo sin esperar desarrollo.

Criterios de aceptación:
- Aparece en el generador y en `[hub_planes tipo="..."]` sin cambiar el plugin
- Con venta en línea entra al carrito; si no, "Solicitar cotización"
- Activarlo envía el aviso de invalidación a los sitios de sus marcas

## Arquitecturas multi-nube y SaaS sobre cloud · `bloque-C Cloud`

### 201 · Conector Azure de solo lectura (High)

Como administrador de infraestructura, quiero descubrir recursos y costos por suscripción, para inventariar arquitecturas en Azure.

Criterios de aceptación:
- Entidad de servicio con rol Lector
- Importa recursos por grupo de recursos y costos

### 202 · Conector Google Cloud de solo lectura (High)

Como administrador de infraestructura, quiero descubrir recursos y costos por proyecto, para inventariar arquitecturas en Google Cloud.

Criterios de aceptación:
- Cuenta de servicio con rol Visor
- Importa recursos y facturación por proyecto

### 203 · Modelo cloud unificado (High)

Como desarrollador, quiero un mismo modelo de proyecto, recurso y costo para las tres nubes, para mostrar cualquier arquitectura igual.

Criterios de aceptación:
- Los tipos de recurso se normalizan (servidor, base de datos, almacenamiento, DNS, red)
- Se conserva el tipo original del proveedor

### 204 · Asignación por etiquetas (High)

Como administrador de infraestructura, quiero asignar recursos a cliente, proyecto y ambiente por etiquetas, para no asignar a mano.

Criterios de aceptación:
- Un recurso sin etiquetas aparece como sin cliente asignado

### 205 · Modalidad y titular de la cuenta cloud (High)

Como finanzas, quiero registrar si la cuenta es de la empresa o del cliente, para facturar correctamente.

Criterios de aceptación:
- Tres modalidades: dedicada en cuenta propia, administrada en cuenta del cliente, SaaS compartido
- En cuenta del cliente se registra su autorización de acceso

### 206 · Plataformas SaaS e instancias por cliente (High)

Como administrador, quiero registrar cada plataforma SaaS y la instancia de cada cliente, para controlar planes, uso y renovaciones.

Criterios de aceptación:
- La instancia tiene plan, usuarios, almacenamiento, dominio y renovación
- Aparece como un solo componente en el mapa del cliente

### 207 · Reparto del costo de arquitectura compartida (High)

Como finanzas, quiero repartir el costo cloud entre las instancias, para conocer la rentabilidad por cliente SaaS.

Criterios de aceptación:
- Por usuarios activos, almacenamiento o porcentaje fijo
- La suma repartida iguala el costo

### 208 · Impacto de incidentes en recursos compartidos (Medium)

Como jefe técnico, quiero ver qué instancias y clientes afecta un recurso, para avisar a tiempo.

Criterios de aceptación:
- El incidente lista las instancias y clientes afectados

### 209 · Límites de plan y excedentes (Medium)

Como ventas, quiero saber cuándo una instancia supera su plan, para facturar el excedente o proponer ampliación.

Criterios de aceptación:
- Alerta al superar usuarios o almacenamiento contratados

## CMDB y gestión de cambios · `bloque-C Inventory`

### 147 · Grafo de dependencias (Medium)

Como administrador de infraestructura, quiero relacionar recursos entre sí, para medir el impacto de un cambio.

Criterios de aceptación:
- Dependencias entre recursos, servicios y clientes
- Consulta de impacto aguas abajo

### 148 · Gestión de cambios con aprobación (Medium)

Como jefe técnico, quiero solicitar, aprobar y registrar cambios, para reducir incidentes por cambios.

Criterios de aceptación:
- Riesgo, plan, reversión y ventana
- No se ejecuta sin aprobación

### 149 · Problemas recurrentes e incidentes de seguridad (Medium)

Como jefe técnico, quiero agrupar incidentes y registrar los de seguridad, para atacar la causa raíz.

Criterios de aceptación:
- Un problema agrupa tickets e incidentes
- Los incidentes de seguridad tienen acceso restringido

### 150 · Baja definitiva y eliminación segura (High)

Como administrador, quiero ejecutar el flujo de baja con respaldo y retención, para cumplir obligaciones y privacidad.

Criterios de aceptación:
- Valida obligaciones pendientes
- Exige respaldo y autorización
- Registra la eliminación en auditoría

## Correo, licencias y certificados SSL · `bloque-C Mail`

### 195 · Conector Google Workspace (High)

Como soporte, quiero leer usuarios, licencias y almacenamiento, para mantener el inventario al día.

Criterios de aceptación:
- Solo lectura
- Registra si el titular de la cuenta es la empresa o el cliente

### 196 · Conector Microsoft 365 (Azure) (High)

Como soporte, quiero leer dominios, usuarios y licencias, para mantener el inventario al día.

Criterios de aceptación:
- Solo lectura por Microsoft Graph
- Registra el titular de la cuenta

### 197 · Alerta de licencias no facturadas (High)

Como finanzas, quiero saber cuándo hay más licencias asignadas que facturadas, para no regalar licencias.

Criterios de aceptación:
- Compara licencias del proveedor con la suscripción del cliente

### 198 · Inventario de certificados SSL (High)

Como soporte, quiero registrar cada certificado con emisor, fechas y dónde está instalado, para no dejar vencer ninguno.

Criterios de aceptación:
- Un job diario lee el certificado publicado en cada dominio
- Avisos a 30, 15 y 7 días para renovación manual
- Alerta si un certificado gratuito no se renovó a 10 días de expirar

### 199 · Conectores Bunny.net y Elastic Email (Medium)

Como soporte, quiero leer tráfico del CDN y volumen de envíos, para mostrar consumo en el mapa de servicios.

Criterios de aceptación:
- Solo lectura
- Sin API disponible, el componente se registra a mano

## Dominios · `bloque-C Domains`

### 49 · Registro e importación masiva de dominios (Highest)

Como administrador, quiero cargar los más de 150 dominios, para dejar el Excel.

Criterios de aceptación:
- Importa por CSV con validación
- Guarda registrador, cuenta, cliente, fechas, renovación automática, nameservers, bloqueo, DNSSEC y privacidad

### 50 · Fecha real y fecha comercial separadas (Highest)

Como facturación, quiero distinguir la expiración en el registrador del vencimiento pactado, para cobrar a tiempo sin perder el dominio.

Criterios de aceptación:
- El dominio muestra ambas fechas
- Los avisos al cliente usan la fecha comercial y las alertas internas la fecha real

### 51 · Alertas de vencimiento de dominios (Highest)

Como administrador, quiero avisos escalonados antes de que expire un dominio, para no perder ningún dominio.

Criterios de aceptación:
- Avisos internos por defecto a 30, 15, 7 y 3 días (domains.internal_notice_days), configurables
- Tablero de dominios por vencer con estado de pago

### 52 · Costo, precio y margen por dominio (Medium)

Como finanzas, quiero ver el margen de cada dominio, para revisar precios.

Criterios de aceptación:
- Guarda costo de adquisición y precio de venta por moneda
- Calcula el margen

### 53 · Dominios huérfanos (Medium)

Como administrador, quiero detectar dominios sin cliente o sin servicio, para no pagar dominios que nadie usa.

Criterios de aceptación:
- Reporte de dominios sin cliente, sin servicio o sin hosting relacionado

### 54 · Transferencias e historial de registrador (Low)

Como administrador, quiero registrar transferencias, para saber por qué registradores pasó un dominio.

Criterios de aceptación:
- Estado de transferencia con fechas
- Historial de registradores por dominio

### 521 · Renovación interna de dominios cubiertos por la fecha comercial (High)

Como operación, quiero que un dominio ya pagado por el cliente se renueve solo en su fecha real con el registrador, para cobrar una vez al año sin dejar vencer nada.

Criterios de aceptación:
- RenewCoveredDomains crea la operación renewal domains.covered_renewal_days_before días antes de la fecha real cuando la fecha comercial es posterior
- No emite factura al cliente y registra el costo del registrador en el servicio
- Servicio suspendido o cancelado: no renueva y avisa a soporte según domains.internal_notice_days
- Un reintento no crea una segunda operación

### 534 · Registrar un dominio nuevo en el registrador (High)

Como soporte, quiero que un dominio pagado se registre solo en el registrador de su extensión, para entregarlo sin trabajo manual.

Criterios de aceptación:
- RegistrarGateway gana la capacidad register; Namecheap y NameSilo la declaran solo si la cuenta tiene escritura habilitada
- Se registra solo con la factura pagada y tras comprobar que sigue libre
- Corte después de comprar y reintento: una sola compra
- Sin capacidad register o con rechazo: tarea para soporte con los datos y aviso, nunca error al cliente
- En desarrollo y pruebas solo conectores simulados

### 541 · Traslado de un dominio desde otra empresa (Medium)

Como cliente, quiero traer mi dominio, para tener todo en un solo lugar.

Criterios de aceptación:
- Dominio bloqueado, libre o sin respuesta del registro: no se cobra
- El código de autorización se guarda cifrado y se borra al terminar
- Corte después de pedirlo: no se pide dos veces
- Código inválido: el cliente envía otro sin pagar de nuevo
- Registrador sin la capacidad: tarea para soporte

## Inventario de infraestructura · `bloque-C Inventory`

### 39 · Cuentas reseller con capacidad (Highest)

Como administrador de infraestructura, quiero registrar cada reseller con sus límites y uso, para saber dónde hay espacio.

Criterios de aceptación:
- Guarda espacio contratado, usado, disponible, número de cuentas y costo
- Muestra porcentaje de uso y clientes alojados

### 40 · Cuentas de hosting asociadas a clientes (Highest)

Como soporte, quiero saber en qué reseller está cada cliente, para atender y migrar con certeza.

Criterios de aceptación:
- Cada cuenta de hosting se enlaza a un servicio
- Las cuentas sin servicio aparecen como no registradas

### 41 · Alertas de saturación por umbrales (High)

Como administrador de infraestructura, quiero recibir avisos al 70, 85 y 95 por ciento, para actuar antes de quedarme sin espacio.

Criterios de aceptación:
- Umbrales configurables por cuenta
- Cada alerta puede generar una tarea

### 42 · Recomendación de reseller con capacidad (Medium)

Como soporte, quiero que el sistema sugiera dónde alojar un cliente nuevo, para repartir la carga.

Criterios de aceptación:
- Ordena las cuentas por capacidad disponible y cantidad de cuentas
- Excluye cuentas sobre el umbral crítico

### 43 · Registro de migraciones entre reseller (Medium)

Como soporte, quiero registrar cada migración, para mantener el historial de dónde estuvo cada cliente.

Criterios de aceptación:
- Guarda origen, destino, fecha, responsable y resultado

### 44 · Ficha de servidor VPS o dedicado (Highest)

Como administrador de infraestructura, quiero registrar cada servidor con sus datos técnicos, para centralizar Contabo, DigitalOcean y otros.

Criterios de aceptación:
- Proveedor, tipo, sistema operativo, IP, CPU, RAM, disco, región, costo y renovación
- Distingue servidor dedicado a un cliente de servidor compartido
- Lista los servicios y clientes alojados

### 45 · Mantenimientos e inventario de software (Medium)

Como administrador de infraestructura, quiero registrar mantenimientos y software instalado, para planificar actualizaciones.

Criterios de aceptación:
- Historial de mantenimiento por servidor
- Inventario de aplicaciones y licencias

### 46 · Proyectos y recursos cloud (High)

Como administrador de infraestructura, quiero registrar arquitecturas con sus componentes, para conocer qué compone cada proyecto.

Criterios de aceptación:
- Un proyecto agrupa recursos por ambiente y región
- Los recursos forman un árbol (VPC, instancias, bases de datos, almacenamiento, balanceadores)
- Cada componente guarda su costo

### 47 · Diagrama de arquitectura (Medium)

Como administrador de infraestructura, quiero ver el diagrama de un proyecto cloud, para entender dependencias de un vistazo.

Criterios de aceptación:
- Se genera desde los recursos y sus dependencias
- Marca los recursos compartidos entre clientes

## Mapa de servicios del cliente · `bloque-C ServiceMap`

### 174 · Proyectos del cliente (Highest)

Como soporte, quiero agrupar los servicios de un cliente por proyecto, para saber qué compone cada solución.

Criterios de aceptación:
- Un cliente tiene uno o varios proyectos con responsable técnico
- Cada proyecto lista sus componentes

### 175 · Componentes con proveedor y cuenta (Highest)

Como soporte, quiero registrar cada pieza con su tipo, proveedor y cuenta, para ubicarla al instante en una emergencia.

Criterios de aceptación:
- Tipos: servidor, hosting, dominio, DNS, CDN, correo, envíos masivos, SSL, base de datos, sitio, sistema a medida y otros
- Cada componente se enlaza a su recurso, cuenta de proveedor y servicio facturado
- Los componentes sin API se registran a mano y se marcan sin sincronización

### 176 · Dependencias entre componentes (High)

Como soporte, quiero registrar qué depende de qué, para medir el impacto de un cambio o caída.

Criterios de aceptación:
- Se registran dependencias entre componentes
- Un ticket o incidente muestra los componentes afectados aguas abajo

### 177 · Vista de soporte del mapa (Highest)

Como soporte, quiero ver el mapa completo con datos técnicos, para dar mantenimiento sin buscar en varios paneles.

Criterios de aceptación:
- Muestra proveedor, cuenta, datos técnicos, accesos disponibles, costo y notas internas
- Diagrama del proyecto generado desde las dependencias

### 178 · Vista del cliente del mapa (Highest)

Como cliente, quiero ver mis servicios con nombres simples y su consumo, para entender qué tengo contratado.

Criterios de aceptación:
- Usa la etiqueta pública de cada componente
- Muestra espacio usado, características básicas, estado y vencimiento
- Nunca incluye costos, cuentas, accesos ni notas internas

### 179 · Mostrar u ocultar el proveedor real (High)

Como gerencia, quiero decidir si el cliente ve el nombre del proveedor, para mantener la marca propia.

Criterios de aceptación:
- Ajuste general, por cliente y por servicio; por defecto solo la marca propia

### 180 · Consumo por componente (High)

Como cliente, quiero ver el consumo actualizado de mis servicios, para anticipar ampliaciones.

Criterios de aceptación:
- Un job diario guarda las métricas leídas por API
- El panel muestra el último valor y su fecha

### 181 · Ficha de traspaso (High)

Como soporte, quiero generar un documento con todos los servicios del cliente, para entregarlos de forma ordenada si se muda.

Criterios de aceptación:
- PDF con componentes, proveedor y configuración no sensible
- Los accesos no se incluyen; se entregan por canal seguro
- La generación queda en auditoría

### 182 · Reporte de mapas incompletos (Medium)

Como jefe técnico, quiero ver qué clientes no tienen su mapa registrado, para completar la documentación.

Criterios de aceptación:
- Lista clientes con servicios activos sin proyecto o sin componentes

### 528 · Arquitecturas de referencia que combinan proveedores (Medium)

Como soporte o ventas, quiero guardar combinaciones probadas de servidor, almacenamiento de objetos, CDN, DNS y respaldos de distintos proveedores, para cotizar rápido y registrar el mapa del cliente sin empezar de cero.

Criterios de aceptación:
- Plantillas con componentes, proveedores y productos sugeridos, tamaño, costo mensual, salida de datos y conexiones (architecture_templates y architecture_template_components)
- Costo mensual por proveedor en una sola moneda con el tipo de cambio del día, incluida la salida de datos, y lista de componentes sin costo (RN-MAP-011)
- Aplicar una plantilla publicada crea el proyecto del cliente con sus componentes y dependencias (RN-MAP-010)
- Conexiones a claves inexistentes se rechazan (RN-MAP-012)
- Las cinco arquitecturas de ejemplo de docs/00 §29 se cargan como borradores al crear la organización

## Moodle y servicios SaaS · `bloque-C Saas`

### 158 · Ficha de plataforma Moodle (High)

Como soporte, quiero registrar cada plataforma con sus datos técnicos, para atender con contexto.

Criterios de aceptación:
- Institución, URL, modalidad, versión, servidor, base de datos, usuarios, almacenamiento, complementos, tema, SSL, backup y SLA

### 159 · Seguimiento de versiones y actualizaciones (Medium)

Como jefe técnico, quiero saber qué plataformas están desactualizadas, para planificar actualizaciones.

Criterios de aceptación:
- Alerta de versión sin soporte
- Calendario de actualizaciones

### 160 · Conector Moodle por servicios web (Medium)

Como soporte, quiero leer versión, usuarios activos y complementos, para mantener la ficha al día.

Criterios de aceptación:
- Token de alcance limitado guardado en la bóveda
- Solo lectura

### 161 · Planes y límites de SaaS propios (Medium)

Como administrador, quiero controlar usuarios, almacenamiento y licencias por plan, para facturar excedentes.

Criterios de aceptación:
- Alerta al acercarse al límite contratado

## Nodos de hosting propios y migración · `bloque-C Inventory`

### 190 · Nodo de hosting unificado (High)

Como administrador de infraestructura, quiero tratar reseller y VPS propio como nodos, para administrar ambos igual.

Criterios de aceptación:
- Un nodo tiene tipo, capacidad, cuentas y clientes
- El conector WHM usa acceso completo en los VPS propios

### 191 · Migración por lotes de BanaHosting a VPS propios (High)

Como administrador de infraestructura, quiero migrar cuentas en lotes con estado por cuenta, para controlar el avance sin perder ninguna.

Criterios de aceptación:
- Valida la capacidad del nodo destino
- Estados por cuenta: pendiente, copiada, en prueba, DNS cambiado, verificada, cerrada, revertida
- Al cerrar, actualiza el mapa de servicios del cliente

### 192 · Tablero de avance de migración (Medium)

Como gerencia, quiero ver cuentas migradas, pendientes y espacio liberado, para decidir cuándo dar de baja un reseller.

Criterios de aceptación:
- Avance por reseller y por nodo destino

### 193 · Tareas operativas de nodos propios (Medium)

Como administrador de infraestructura, quiero tareas recurrentes de respaldo, actualización y licencias, para asumir lo que antes hacía el proveedor.

Criterios de aceptación:
- Plantillas de tareas por nodo
- Control de licencias de cPanel por número de cuentas

## Operaciones de dominio del cliente · `bloque-C Domains`

### 184 · Cambio de contactos del dominio (High)

Como cliente administrador, quiero actualizar mis datos como contacto del dominio, para figurar correctamente.

Criterios de aceptación:
- Confirmación por correo antes de aplicar
- Se envía al registrador por API o crea una tarea si no hay API
- Queda en auditoría

### 185 · Cambio de titular con validación (High)

Como cliente administrador, quiero solicitar que el dominio pase a mi nombre, para ser el dueño legal.

Criterios de aceptación:
- Soporte valida la solicitud
- Se advierte el posible bloqueo de transferencia de 60 días
- El dominio registra si el titular es la empresa o el cliente

### 186 · Solicitud de transferencia de salida (High)

Como cliente administrador, quiero pedir la transferencia de mi dominio, para moverlo a otro registrador.

Criterios de aceptación:
- Verifica identidad, deudas y antigüedad mínima
- Soporte o la API desbloquea y entrega el código de autorización
- Confirmación por correo al titular

### 187 · Cambio de servidores DNS desde el panel (Medium)

Como cliente administrador, quiero cambiar los DNS de mi dominio, para apuntarlo a otro servicio.

Criterios de aceptación:
- Confirmación por correo
- Aviso de posible caída del sitio y del correo

### 188 · Reglas por extensión de dominio (Medium)

Como administrador, quiero documentar las reglas de .pe y otros dominios de país, para no ofrecer operaciones que la extensión no permite.

Criterios de aceptación:
- Cada extensión define qué operaciones están habilitadas

## SaaS: dominios del proveedor · `bloque-C Tenancy`

### 493 · Subdominio de NubeConecta por proveedor (High)

Como proveedor, quiero entrar a mi panel y portal en mi subdominio, para usar el sistema desde el primer día.

Criterios de aceptación:
- tenant_domains de tipo platform_subdomain activo al aprovisionar
- Certificado comodín de la plataforma
- La organización se resuelve por el host de la petición

### 494 · Dominio propio verificado por DNS (Medium)

Como proveedor, quiero usar mi propio dominio para el portal de mis clientes, para mostrar mi marca.

Criterios de aceptación:
- El sistema muestra TXT y CNAME a configurar
- CheckTenantDomains verifica y pide el certificado ACME
- Sin verificar en tenancy.domains.verification_max_hours horas pasa a failed con motivo; mismo dominio en otra cuenta responde 409

## Apariencia del portal, panel y correos · `bloque-D Brands`

### 319 · Tokens de diseño por marca (High)

Como ventas, quiero definir logo, favicon, colores, tipografías, botones, bordes, encabezado y pie de cada marca para el portal, el panel y los correos, para cambiar la apariencia sin programar.

Criterios de aceptación:
- Un tema por marca con versiones
- Solo colores hexadecimales y tipografías de la lista permitida
- Sin CSS ni JavaScript libres en los tokens
- Superficies solo portal, panel y correos; la web pública usa el tema de WordPress

### 320 · Vista previa y verificación de contraste del tema (High)

Como ventas, quiero ver el borrador del tema en la web, el carrito, el portal, el panel y un correo, y verificar su contraste, para publicar solo temas legibles.

Criterios de aceptación:
- Enlace de vista previa firmado y vencible, nunca indexado
- Cada par texto/fondo se mide en modo claro y oscuro contra el mínimo administrable
- Editar los tokens borra la verificación

### 321 · Publicación, historial y reversión del tema (High)

Como administrador, quiero publicar un tema o volver a una versión anterior, para corregir un cambio de apariencia en un clic.

Criterios de aceptación:
- Una sola versión publicada por marca
- Revertir crea una versión nueva y la publica con el contraste vigente
- Ventas recibe 403 al publicar o revertir

### 322 · Tema aplicado al portal, carrito, panel y correos (Medium)

Como cliente, quiero ver la identidad de mi marca en el portal, el carrito y los correos, para reconocer a la empresa con la que contraté.

Criterios de aceptación:
- El portal y el carrito usan el tema de la marca según la identidad del sistema central
- El panel usa color principal, logo y modo por defecto
- Correos y comprobantes cambian logo, colores y pie sin alterar datos fiscales

## Arranque guiado del inquilino para vender en línea · `bloque-D Tenancy`

### 550 · Asistente «Activa tu tienda» unificado (High)

Como proveedor nuevo, quiero un solo asistente que me muestre qué me falta para vender y me lleve a resolver cada paso, para empezar sin saber de programación.

Criterios de aceptación:
- Lee OnlineSalesReadiness como fuente única y muestra cada paso como hecho o pendiente
- Cada paso enlaza a la pantalla que lo resuelve y ofrece una mini guía en lenguaje llano
- Reúne el checklist fiscal y «Ventas en línea» en una sola vista, sin duplicar listas
- Textos en español e inglés, con barra de progreso

### 551 · El asistente de arranque aparece al ingresar y se oculta al quedar listo (Medium)

Como proveedor nuevo, quiero ver el asistente al entrar al panel y que desaparezca cuando ya puedo vender, para no distraerme cuando no hace falta.

Criterios de aceptación:
- Aparece en el inicio mientras falte algún paso
- Se oculta solo cuando el estado es listo para vender
- Respeta permisos y el aislamiento por organización

### 552 · Plantillas de catálogo por rubro (High)

Como proveedor nuevo, quiero elegir un conjunto de productos por rubro y cargarlo a mi catálogo con un clic, para tener qué vender sin crear todo a mano.

Criterios de aceptación:
- Ofrece varios conjuntos por rubro (por ejemplo hosting, agencia, SaaS) con precios de referencia editables
- Al elegir uno, crea los productos en el catálogo del proveedor, editables y listos para activar la venta en línea
- Montos en enteros con su moneda y el IGV configurable, sin valores fijos en el código
- Registra la creación en la auditoría y respeta el aislamiento por organización

### 553 · «Mi sitio» muestra el catálogo real tras cargar la plantilla (Medium)

Como proveedor nuevo, quiero que mi página deje de mostrar planes de ejemplo y muestre mis productos reales, para que la tienda se vea seria.

Criterios de aceptación:
- Con catálogo cargado, «Mi sitio» muestra los productos reales del proveedor
- Sin catálogo, mantiene el marcador de ejemplo con una invitación a cargar la plantilla
- No expone costos, márgenes ni datos internos

### 554 · Conexión guiada y validada de Mercado Pago (High)

Como proveedor nuevo, quiero conectar mi cuenta de Mercado Pago con una guía paso a paso, para cobrar sin pelearme con configuraciones técnicas.

Criterios de aceptación:
- Guía en lenguaje llano para obtener las credenciales de la propia cuenta del proveedor
- El sistema valida las credenciales con una llamada de prueba antes de guardarlas
- Las credenciales se guardan cifradas en la Bóveda, nunca en registros ni respuestas
- Al validar, el paso de cobro queda en verde; ofrece modo de prueba visible y alternativa manual

### 555 · Series de boleta y factura en un paso (Medium)

Como proveedor nuevo, quiero crear mis series de boleta y factura con un paso sencillo, para poder emitir comprobantes sin conocer la numeración.

Criterios de aceptación:
- Sugiere una serie de boleta y otra de factura y las crea tras confirmar
- Explica en lenguaje llano para qué sirve cada una
- Respeta la numeración con bloqueo de serie y el aislamiento por organización

### 556 · Conexión guiada de Nubefact para facturar (High)

Como proveedor nuevo, quiero conectar Nubefact con una guía, para emitir comprobantes electrónicos sin integrar SUNAT por mi cuenta.

Criterios de aceptación:
- Ofrece Nubefact como opción recomendada y SUNAT propio como alternativa
- Guía para obtener y pegar las credenciales, que se guardan cifradas en la Bóveda
- Emite un comprobante de prueba en el entorno de pruebas antes de activar
- Al confirmar, el paso de facturación queda en verde

### 557 · Adoptar una plantilla de términos y condiciones editable (Medium)

Como proveedor nuevo, quiero partir de una plantilla de términos y condiciones que pueda editar, para no redactarlos desde cero.

Criterios de aceptación:
- Ofrece una plantilla editable basada en las páginas legales del sistema
- Avisa de forma clara que un abogado debe revisarlas antes de publicar
- Al publicar, el paso de términos queda en verde y el comprador debe aceptarlas
- Conserva el historial de versiones del texto

### 558 · Publicar la tienda y verla en vivo (Medium)

Como proveedor nuevo, quiero publicar mi tienda con un botón y verla en vivo, para confirmar que quedó lista.

Criterios de aceptación:
- Un botón de publicar genera la clave publicable y deja la tienda en línea
- Ofrece ver la tienda en vivo y copiar su enlace
- Cuando el estado es listo para vender, muestra un mensaje de confirmación

## Asistente con IA · `bloque-D Assistant`

### 356 · Perfil del asistente por marca (High)

Como administrador, quiero configurar el asistente de cada marca para la web y el portal, para controlar qué dice y qué puede hacer.

Criterios de aceptación:
- Nombre, saludo e instrucciones por idioma
- Herramientas y fuentes habilitadas
- No se activa sin modelo ni instrucciones definidos

### 357 · Asistente en la web de la marca (High)

Como visitante, quiero conversar con el asistente en la web WordPress de la marca (`[hub_asistente]`), para resolver dudas y elegir un plan.

Criterios de aceptación:
- Se presenta como asistente automático y ofrece una persona
- Usa solo fuentes públicas de la marca
- Límite por IP y captcha
- El widget habla directo con el sistema central y la conversación registra el sitio

### 358 · Asistente en el portal con los servicios del cliente (High)

Como cliente, quiero preguntar al asistente por mis servicios, para obtener respuestas sin abrir un ticket.

Criterios de aceptación:
- Lee solo los servicios del cliente de la sesión
- Nunca ve facturas, accesos ni datos de otros clientes
- Para cualquier acción abre un ticket

### 359 · Herramientas del asistente: plan, dominio, prospecto y ticket (High)

Como visitante, quiero que el asistente recomiende un plan, consulte un dominio, cree un prospecto o un ticket, para avanzar sin cambiar de canal.

Criterios de aceptación:
- Solo herramientas de la lista habilitada
- Cada parámetro se valida en el servidor
- Ninguna herramienta actúa sobre servicios

### 360 · Derivación a una persona o a WhatsApp (High)

Como visitante, quiero pasar a una persona o a WhatsApp desde el asistente, para hablar con alguien cuando lo necesite.

Criterios de aceptación:
- Crea o actualiza el prospecto o ticket con la conversación
- Enlace al número de WhatsApp de la marca
- La conversación queda enlazada

### 361 · Topes de uso por conversación y mensual (Medium)

Como administrador, quiero limitar mensajes por conversación y tokens por mes y marca, para controlar el costo.

Criterios de aceptación:
- Los topes se aplican antes de llamar a la API
- Al alcanzarlos solo se ofrece contacto humano
- Aviso al administrador al llegar al tope mensual

### 362 · Registro y enlace de conversaciones (Medium)

Como ventas, quiero ver cada conversación enlazada al prospecto, cliente o ticket, para dar seguimiento comercial.

Criterios de aceptación:
- Cada mensaje queda registrado sin poder editarse
- Consumo mensual por marca
- Anonimización al vencer la retención

### 363 · Protección del asistente contra inyección de instrucciones (Highest)

Como administrador, quiero que el asistente no obedezca instrucciones escondidas en mensajes, artículos o páginas, para proteger los datos de los clientes.

Criterios de aceptación:
- El contenido va como datos delimitados
- Los intentos detectados se registran
- Batería de pruebas de inyección en CI

## CRM básico · `bloque-D Sales`

### 275 · Registro de prospectos con origen (Highest)

Como ventas, quiero registrar prospectos con marca y canal de origen, para dejar de avisar por WhatsApp.

Criterios de aceptación:
- Campos: nombre, empresa, contacto, servicio de interés, marca, canal
- Detecta duplicados contra clientes existentes

### 276 · Embudo de ventas por etapas (Highest)

Como ventas, quiero mover prospectos por etapas, para ver qué está en curso.

Criterios de aceptación:
- Etapas administrables; por defecto nuevo, contactado, propuesta, negociación, ganado o perdido
- Motivo obligatorio al perder

### 277 · Seguimientos y recordatorios (High)

Como ventas, quiero programar seguimientos con recordatorio, para no dejar prospectos sin respuesta.

Criterios de aceptación:
- Actividad con fecha
- Alerta de prospectos sin seguimiento en N días, administrable

### 278 · Conversión a cliente y pedido (Highest)

Como ventas, quiero convertir un prospecto ganado con un clic, para no volver a digitar.

Criterios de aceptación:
- Crea cliente y pedido
- Avisa a finanzas, soporte y documentación si el servicio es complejo

### 279 · Oportunidades sobre clientes actuales (Medium)

Como ventas, quiero ver renovaciones y ventas adicionales sugeridas, para crecer con la cartera actual.

Criterios de aceptación:
- Sugerencias desde el mapa de servicios (por ejemplo, hosting sin SSL)

### 280 · Tablero de ventas (Medium)

Como administrador, quiero ver el embudo y los seguimientos del día, para dar seguimiento al área comercial.

Criterios de aceptación:
- Valor estimado por etapa y moneda

## CRM lista y Kanban · `bloque-D Sales`

### 431 · Vista de lista de prospectos con filtros (High)

Como ventas, quiero ver los prospectos en una lista con filtros y cambiar su etapa, para trabajar rápido con muchos prospectos.

Criterios de aceptación:
- Mismos prospectos y filtros que el Kanban
- Cambio de etapa desde la lista
- Exportación según permiso

### 432 · Kanban de prospectos arrastrable por etapa (Highest)

Como ventas, quiero arrastrar las tarjetas de prospectos entre etapas, para mover el embudo de un vistazo.

Criterios de aceptación:
- Columnas por etapa activa con valor por moneda
- Soltar en perdido pide motivo y en ganado abre la conversión
- Un conflicto de versión devuelve la tarjeta a su columna

### 433 · Historial de cambios de etapa (High)

Como gerencia, quiero ver cada cambio de etapa de un prospecto con usuario, origen y fecha, para entender cómo avanza el embudo.

Criterios de aceptación:
- Cada arrastre o edición crea una fila
- El historial no se edita ni se borra
- Se ve en el detalle del prospecto

## Canales de captación · `bloque-D Sales`

### 289 · Formularios para landing y webs por marca (Highest)

Como ventas, quiero recibir prospectos desde los formularios de cada web, para no perder contactos que llegan por la web.

Criterios de aceptación:
- Formulario insertable y endpoint con clave por formulario
- Protección anti-spam
- Guarda marca, página, campaña y UTM

### 290 · Bandeja compartida de WhatsApp (High)

Como ventas, quiero atender WhatsApp desde el sistema, para convertir conversaciones en prospectos o tickets.

Criterios de aceptación:
- WhatsApp Business Platform
- Desde la conversación se crea prospecto, ticket o se vincula a un cliente
- Marca según el número

### 291 · Sincronización de listas con Elastic Email (High)

Como ventas, quiero mantener listas por marca, servicio y estado en Elastic Email, para enviar campañas sin listas desactualizadas.

Criterios de aceptación:
- Sincronización automática
- Recibe bajas y rebotes

### 292 · Formularios de Facebook e Instagram (Medium)

Como ventas, quiero recibir prospectos de formularios de redes sociales, para centralizar todos los canales.

Criterios de aceptación:
- Webhook de Meta
- Guarda página, formulario y campaña

### 293 · Referidos y registro manual por canal (Medium)

Como ventas, quiero registrar prospectos de referidos, llamadas y eventos, para medir todos los canales.

Criterios de aceptación:
- Canales administrables
- Enlace de referido por cliente

### 294 · Consentimiento de comunicaciones (High)

Como administrador, quiero respetar las bajas en todos los canales, para cumplir con los contactos.

Criterios de aceptación:
- Consentimiento por contacto
- Una baja se aplica en todos los canales

### 295 · Reporte por canal (High)

Como administrador, quiero ver prospectos, conversiones y facturación por canal, para invertir en los canales que funcionan.

Criterios de aceptación:
- Por canal, marca y periodo

### 296 · Asignación automática de prospectos (Medium)

Como administrador, quiero asignar prospectos por marca o canal, para responder rápido.

Criterios de aceptación:
- Reglas administrables
- Aviso inmediato al asignado

## Compra en línea · `bloque-D Orders`

### 346 · Carrito con plan, ciclo y cupón (Highest)

Como visitante, quiero elegir plan y ciclo en la web de cualquier marca, aplicar un cupón y ver el total en soles o dólares, para saber cuánto pagaré antes de registrarme.

Criterios de aceptación:
- El servidor fija el precio desde el catálogo vigente
- La marca de origen queda en el carrito
- Cupón vencido o de otra marca → 422

### 347 · Configuración del dominio con consulta de disponibilidad (Highest)

Como visitante, quiero registrar un dominio nuevo, transferir uno o usar uno propio, para completar mi hosting con su dominio.

Criterios de aceptación:
- Un dominio a registrar se agrega solo tras consultar al registrador
- Si el registrador no responde no se da por disponible
- Límite de consultas por IP

### 348 · Cuenta, verificación de correo y aceptación de términos (Highest)

Como visitante, quiero crear mi cuenta o iniciar sesión en el sistema central y aceptar los términos, para confirmar la compra.

Criterios de aceptación:
- Correo verificado antes de pagar
- Captcha verificado en el servidor
- La aceptación de la versión vigente queda registrada

### 349 · Pago de la compra con tarjeta, PayPal o voucher (Highest)

Como cliente, quiero pagar la compra con tarjeta, PayPal o transferencia con voucher, para activar mi servicio.

Criterios de aceptación:
- Recargo visible antes de confirmar
- Tarjeta y PayPal se validan por webhook firmado con importe coincidente
- Con voucher la compra queda pendiente hasta la validación de finanzas

### 350 · Pedido, factura y aprovisionamiento tras el pago validado (Highest)

Como cliente, quiero que al validarse el pago se creen el pedido, la factura, la cuenta y el dominio, para usar el servicio sin esperar a una persona.

Criterios de aceptación:
- Una compra genera un solo pedido aunque el webhook se repita
- Pedido y factura con la marca de origen
- Sin API, tarea asistida y pedido en revisión manual

### 351 · Controles antifraude de la compra en línea (High)

Como finanzas, quiero que la compra en línea tenga verificación de correo, captcha y límite para clientes nuevos, para evitar fraudes y abusos.

Criterios de aceptación:
- Límite de compras en curso de clientes nuevos
- Precio nunca tomado del navegador
- IP guardada solo como hash

### 352 · Revisión manual de compras atípicas (High)

Como finanzas, quiero revisar las compras que cumplen reglas de riesgo antes de cobrar, para no aprovisionar pedidos sospechosos.

Criterios de aceptación:
- Reglas administrables por monto, dominios, país e email desechable
- Aprobar o rechazar exige motivo
- Ventas no aprueba

### 353 · Aviso de carrito abandonado con consentimiento (Medium)

Como ventas, quiero avisar una vez a quien dejó un carrito y aceptó comunicaciones, para recuperar ventas sin molestar.

Criterios de aceptación:
- Solo con consentimiento comercial
- Un solo aviso por carrito
- El carrito puede convertirse en prospecto

### 354 · Solicitar cotización para productos sin venta en línea (Medium)

Como visitante, quiero pedir una cotización de un servicio complejo desde la web, para que ventas me contacte.

Criterios de aceptación:
- Entra al CRM con producto, página y marca de origen
- Respeta el consentimiento del formulario
- Asignación con las reglas de la marca

### 535 · Datos del titular al comprar un dominio (High)

Como comprador, quiero indicar a nombre de quién queda el dominio, para ser su titular.

Criterios de aceptación:
- Se piden solo los datos que exige la extensión según tld_rules
- El titular por defecto es el cliente (domains.holder = customer)
- Los datos se guardan en domain_contacts y no salen en el WHOIS público del sistema
- Faltan datos obligatorios: 422 antes de pagar

### 537 · Contratar desde el área del cliente (High)

Como cliente, quiero contratar planes y dominios desde mi área, para no volver a escribir mis datos.

Criterios de aceptación:
- Precio, IGV, moneda y cliente los pone el servidor
- Compra apagada en ajustes: la pantalla lo explica y el servidor la rechaza
- Usa el mismo cobro que la web y no crea un cliente duplicado

## Conexión de sitios WordPress y shortcodes · `bloque-D WebConnector`

### 315 · Enlaces al sistema central con marca de origen (Highest)

Como visitante, quiero que "Mi cuenta", "Contratar", "Pagar" y "Soporte" de la web WordPress de la marca me lleven al sistema central, para comprar y gestionar mis servicios.

Criterios de aceptación:
- Los enlaces de los shortcodes llevan la marca de origen y el sitio
- La marca queda en el prospecto, el cliente, el pedido y la factura
- Los subdominios del sistema central salen de un ajuste

### 316 · Identidad del sistema central por marca (High)

Como cliente, quiero ver en el sistema central la identidad que corresponde a la marca desde la que llegué, para no confundirme al pasar de la web al portal.

Criterios de aceptación:
- La identidad sale de `portal.central_identity` de la marca
- Por defecto, NubeConecta con la marca de origen en el encabezado
- El portal y el carrito usan el tema de la marca de origen solo con `origin_brand`

### 392 · Sitios WordPress conectados por marca (Highest)

Como administrador, quiero registrar el sitio WordPress de cada marca con su URL, id en la red y ruta del plugin, para conectar la web de la marca al sistema.

Criterios de aceptación:
- URL HTTPS única en todo el sistema
- Activar exige token, secreto de firma y una prueba de webhook entregada
- Desactivar exige motivo y el plugin sigue con su última copia

### 393 · Tokens de solo lectura revocables por sitio (Highest)

Como administrador, quiero crear, ver y revocar el token del plugin de cada sitio, para controlar qué web lee el sistema.

Criterios de aceptación:
- El token se guarda solo como hash y se muestra una vez
- Crear exige MFA reciente; revocar exige motivo y no se puede reactivar
- Ventas recibe 403 en los tokens

### 394 · Webhooks de invalidación de caché al cambiar datos (Highest)

Como ventas, quiero que la web se actualice sola al cambiar un precio, un plan, un contacto, un documento legal o un formulario, para no mostrar datos viejos.

Criterios de aceptación:
- Cada cambio encola un aviso firmado por sitio activo de la marca
- Reintentos con espera creciente y alerta si falla
- Invalidación manual desde el panel

### 395 · API de lectura para el plugin (Highest)

Como plugin Hub Connector, quiero leer configuración, catálogo por categoría, planes, paquetes, dominios, promociones, contacto, documentos legales, formularios y estado de servicios con el token del sitio, para mostrar el contenido del sistema.

Criterios de aceptación:
- La marca y el sitio salen del token
- Nunca devuelve costos, proveedor, notas internas ni datos personales
- Una versión del plugin menor que la mínima recibe 426

### 396 · Generador de shortcodes en el panel (High)

Como ventas, quiero elegir un servicio, el formato y las opciones y copiar el shortcode o el bloque, para insertarlo en WordPress sin escribir código.

Criterios de aceptación:
- Lista los 15 shortcodes con sus atributos y valores permitidos
- Valida que el plan, formulario o tipo exista y sea de la marca
- Muestra la vista previa con datos reales

### 397 · Página de agradecimiento con conversión tras la compra (High)

Como marketing, quiero que al terminar una compra el cliente vuelva a una página de agradecimiento de la web WordPress con el pedido, el importe y la moneda, para que los píxeles registren la conversión.

Criterios de aceptación:
- La URL de agradecimiento se configura por sitio
- Se envía una sola vez por compra
- El sistema no carga píxeles en el carrito ni en el portal

## Constructor de formularios · `bloque-D WebConnector`

### 399 · Formularios con campos y validaciones administrables (High)

Como ventas, quiero armar formularios con campos de texto, correo, teléfono, lista, casillas y archivo, con obligatoriedad y validaciones, para captar lo que necesito sin programar.

Criterios de aceptación:
- Claves únicas y listas con opciones
- Etiquetas y ayudas en español e inglés
- Activar exige campos y mensaje de confirmación

### 400 · Consentimiento y captcha en los formularios (High)

Como responsable de privacidad, quiero que cada formulario pida el consentimiento con su texto y verifique el captcha, para cumplir la Ley 29733 y evitar spam.

Criterios de aceptación:
- Sin la casilla obligatoria el envío responde 422
- Se guarda el texto aceptado con el envío
- Captcha verificado en el servidor, origen permitido y límite por IP

### 401 · Destino del envío: prospecto, ticket o correo (High)

Como ventas y soporte, quiero que cada envío llegue como prospecto con su canal y responsable, como ticket con su tipo y SLA o como correo, para atenderlo sin copiar datos.

Criterios de aceptación:
- Derivación en cola sin duplicar
- El prospecto guarda página, campaña, UTM y consentimiento
- Un fallo queda en la bandeja con su error y se reintenta

### 402 · Bandeja de envíos de formularios (Medium)

Como ventas, quiero ver los envíos de cada formulario con su estado y a dónde se derivaron, para no perder ningún contacto.

Criterios de aceptación:
- Filtros por marca, sitio, formulario, estado y fechas
- Reintentar y marcar como spam
- Conservación según ajuste y sin datos en WordPress

### 548 · Integrar un proveedor real de captcha en los formularios públicos (High)

Como responsable de seguridad, quiero verificar un captcha real en los formularios públicos y las consultas de dominio, para cumplir las historias 400 y 466 y frenar el abuso.

Criterios de aceptación:
- Un CaptchaVerifier real (p. ej. Turnstile/hCaptcha/reCAPTCHA) reemplaza al NullCaptchaVerifier de paso
- La verificación es en el servidor; el proveedor y las claves se configuran por ajuste y las claves viven en la Bóveda
- Sin configuración válida cae de forma segura (rechaza o limita), nunca deja pasar en silencio

## Contratos editables · `bloque-D Contracts`

### 282 · Plantillas de contrato con variables (High)

Como documentación, quiero redactar plantillas por tipo de servicio y marca, para generar contratos sin Word.

Criterios de aceptación:
- Editor de texto enriquecido
- Variables de cliente, servicios, montos, porcentaje, plazos y SLA

### 283 · Biblioteca de cláusulas (High)

Como documentación, quiero administrar cláusulas reutilizables, para armar contratos consistentes.

Criterios de aceptación:
- Confidencialidad, SLA, impuestos fuera de Perú, mora, entrega de cuenta, autorización cloud

### 284 · Borrador editable con historial (High)

Como documentación, quiero editar el contrato en borrador con comentarios, para negociar con el cliente.

Criterios de aceptación:
- Historial de cambios y comentarios internos

### 285 · Aprobación y envío (High)

Como administrador, quiero aprobar el contrato antes de enviarlo, para controlar lo que se firma.

Criterios de aceptación:
- Estados: borrador, en revisión, aprobado, enviado, firmado y vigente, vencido, terminado

### 286 · Firma y bloqueo (Highest)

Como documentación, quiero subir el contrato firmado y bloquearlo, para proteger lo acordado.

Criterios de aceptación:
- Firmado no se edita
- Cambios por adenda enlazada como nueva versión
- Servicio con requiere contrato no se activa sin contrato vigente

### 287 · Avisos de vencimiento de contratos (Medium)

Como documentación, quiero recibir avisos antes del fin del contrato, para renovar a tiempo.

Criterios de aceptación:
- Días administrables en el centro de configuración

## Cumplimiento legal de las webs · `bloque-D Complaints`

### 371 · Libro de Reclamaciones virtual por marca (Highest)

Como consumidor, quiero registrar un reclamo o una queja desde la web WordPress de la marca, para ejercer mi derecho como consumidor.

Criterios de aceptación:
- Enlace visible en todas las páginas de cada sitio (pie del tema con `[hub_libro_reclamaciones]`)
- Formulario con datos del consumidor, servicio, monto, tipo, detalle y pedido
- Número correlativo por marca sin huecos ni repeticiones
- El navegador envía la hoja directo al sistema; WordPress no la guarda

### 372 · Constancia y ticket con plazo del reclamo (Highest)

Como consumidor, quiero recibir una constancia en mi correo al registrar la hoja, para tener prueba de mi reclamo.

Criterios de aceptación:
- Constancia en PDF con razón social, RUC, número, fecha y plazo
- Ticket interno con el plazo en días hábiles
- Si el correo falla, la hoja queda registrada y se reintenta

### 373 · Respuesta, alertas de vencimiento y exportación del Libro (Highest)

Como documentación, quiero responder cada hoja dentro del plazo con alertas previas y exportar el Libro, para cumplir ante una fiscalización.

Criterios de aceptación:
- Alertas antes del vencimiento y diarias si venció
- La respuesta no se edita y las hojas no se borran
- Exportación por marca y rango con respuestas

### 376 · Política de privacidad y solicitudes de datos personales (High)

Como titular de datos, quiero ejercer mis derechos de acceso, rectificación, cancelación u oposición, para controlar mis datos personales (Ley 29733).

Criterios de aceptación:
- Canal desde la política de privacidad con acuse y código
- No se responde sin verificar la identidad
- La cancelación respeta las retenciones legales

## Datos de contacto y documentos legales por marca · `bloque-D WebConnector`

### 374 · Términos y condiciones por marca y servicio con versiones (Highest)

Como ventas, quiero publicar los términos y condiciones de cada marca, generales y por tipo de servicio, con versiones, para que el cliente sepa qué acepta.

Criterios de aceptación:
- Publicar exige validación de la asesoría legal y fecha de vigencia
- Una sola versión vigente; el historial con fechas es público
- La web los muestra con `[hub_documento_legal]`

### 375 · Aceptación registrada de la versión vigente de los términos (Highest)

Como cliente, quiero aceptar la versión vigente de los términos al comprar y en el portal, para que quede claro qué acepté y cuándo.

Criterios de aceptación:
- Registro de solo inserción con versión, usuario, cliente, contexto y fecha
- La compra exige aceptar la versión vigente
- El portal pide aceptar términos nuevos

### 378 · Políticas de reembolsos, SLA, uso aceptable y aviso legal (High)

Como ventas, quiero publicar las políticas de privacidad, reembolsos y cancelaciones, SLA, uso aceptable y el aviso legal de cada marca, para cumplir lo que exige la venta en línea.

Criterios de aceptación:
- Cada documento con versiones y una sola vigente
- El aviso legal muestra razón social y RUC
- La política de cookies se publica en WordPress

### 404 · Datos de contacto por marca (High)

Como ventas, quiero editar en un solo lugar los teléfonos, correos, WhatsApp, dirección y horario de cada marca, para que todas las webs los muestren iguales.

Criterios de aceptación:
- Un dato principal por tipo y marca
- Teléfono y WhatsApp en formato internacional
- Un cambio actualiza al instante las webs de la marca

### 405 · Documentos legales vigentes en la web por shortcode (High)

Como visitante, quiero leer en la web de la marca la versión vigente de cada documento legal con su fecha, para saber qué condiciones rigen.

Criterios de aceptación:
- `[hub_documento_legal tipo="..."]` muestra la versión vigente
- Al publicar una versión nueva la web se actualiza al instante
- El historial de versiones anteriores se puede consultar

## Libro de Reclamaciones: vista pública y respuesta · `bloque-D Complaints`

### 459 · Vista pública del Libro de Reclamaciones (Highest)

Como documentación, quiero ver el formulario del Libro tal como lo ve el consumidor en cada web, para revisar que cumpla el reglamento sin registrar hojas.

Criterios de aceptación:
- Muestra los datos del proveedor (razón social, RUC y dirección), los campos del consumidor, del bien contratado, del detalle y del pedido, y la declaración
- Es la misma definición que lee el plugin en GET /public/wp/complaint-form
- Indica si el Libro está habilitado y el plazo de respuesta vigente

### 460 · Hoja de reclamación numerada como constancia (Highest)

Como consumidor, quiero recibir la hoja de reclamación con su número, para tener constancia de lo que registré.

Criterios de aceptación:
- La hoja numerada se envía al correo con un enlace propio y en PDF
- El enlace usa un token que solo se guarda como hash y no revela otras hojas
- La hoja muestra los mismos campos del formulario, la fecha y el plazo de respuesta
- Documentación ve y reenvía la misma hoja desde el panel

### 461 · Respuesta al consumidor con editor y plantillas (Highest)

Como documentación, quiero responder una hoja partiendo de una plantilla y con el editor enriquecido, para contestar rápido y con buen formato.

Criterios de aceptación:
- Plantillas de carta por marca con variables de la hoja y del consumidor
- El texto se sanea y queda con fecha de envío y quién respondió
- Una respuesta enviada no se edita ni se borra

### 462 · Vista previa de la carta y envío al correo del consumidor (Highest)

Como documentación, quiero ver la carta completa antes de enviarla, para no mandar errores al consumidor.

Criterios de aceptación:
- La vista previa muestra membrete de la marca, datos de la hoja, cuerpo y firma, y avisa si se enviaría fuera de plazo
- El envío exige el hash de la última vista previa: se envía exactamente lo que se vio
- La carta llega al correo del consumidor con PDF y la hoja pasa a respondida si es final

## Pedidos y aprovisionamiento · `bloque-D Orders`

### 134 · Flujo de pedido completo (High)

Como ventas, quiero seguir un pedido desde la aprobación hasta la activación, para saber en qué estado está.

Criterios de aceptación:
- Estados: aprobado, pago validado, aprovisionando, pruebas, activo
- Cada paso notifica a quien corresponde

### 135 · Aprovisionamiento manual o automático (High)

Como soporte, quiero elegir el modo según el proveedor, para operar aunque no haya API.

Criterios de aceptación:
- El modo manual crea tareas con lista de verificación
- El automático registra cada intento

### 136 · Reintentos controlados y revisión humana (High)

Como soporte, quiero que un error no deje el pedido perdido, para recuperar fallos.

Criterios de aceptación:
- Tras 3 intentos pasa a revisión humana
- Antes de reintentar verifica si el recurso ya existe

### 137 · Detección de inconsistencias (High)

Como gerencia, quiero reportes de servicios sin facturar, sin contrato y recursos sin cliente, para cerrar fugas de ingresos.

Criterios de aceptación:
- Job diario
- Cada hallazgo puede generar una tarea

## Plantillas de sitio WordPress · `bloque-D WebConnector`

### 506 · Biblioteca de plantillas de sitio (Medium)

Como administrador, quiero mantener plantillas de sitio por segmento, para ofrecer webs listas a cada marca.

Criterios de aceptación:
- CRUD de site_templates con segmento, descripción, vista previa y estado
- Retirar una plantilla no afecta los sitios ya instalados

### 507 · Versiones de plantilla con manifiesto (Medium)

Como diseñador web, quiero subir versiones nuevas de una plantilla, para mejorarla sin romper lo publicado.

Criterios de aceptación:
- Manifiesto validado con tema, patrones, páginas y shortcodes requeridos
- Paquete con antivirus
- Una sola versión publicada; la anterior pasa a superseded

### 508 · Instalación de plantilla con vista previa (Medium)

Como vendedor, quiero instalar una plantilla para una marca y revisarla, para entregar una web en minutos.

Criterios de aceptación:
- InstallSiteTemplate crea el subsitio, instala tema, patrones y páginas y el token del Hub Connector
- Vista previa vigente web_connector.site_templates.preview_hours horas
- Reintento desde el paso fallido hasta web_connector.site_templates.max_attempts

### 509 · Publicación del sitio instalado (Medium)

Como administrador, quiero publicar el sitio con el dominio de la marca, para ponerlo en línea con SSL.

Criterios de aceptación:
- Exige que el dominio apunte a la red
- Crea el sitio en wp_sites como active
- La plantilla no contiene precios escritos: se muestran por shortcode

## Plugin WordPress Hub Connector · `bloque-D WebConnector`

### 380 · Arquitectura del plugin para WordPress Multisite (Highest)

Como área de desarrollo, quiero un plugin PHP para WordPress Multisite con activación por red, cliente HTTP, caché, shortcodes y bloques separados en clases, para mantenerlo y probarlo sin tocar el sistema.

Criterios de aceptación:
- Se activa por red y se configura por sitio
- Requisitos mínimos de PHP y WordPress declarados en la cabecera
- Ninguna tabla propia: opciones y transients del sitio
- Desinstalar borra sus opciones y transients

### 381 · Configuración del plugin por sitio con token de solo lectura (Highest)

Como administrador de WordPress, quiero pegar la URL del sistema, el token del sitio y el secreto de firma en la configuración del plugin y probar la conexión, para conectar la web de la marca.

Criterios de aceptación:
- El token y el secreto se guardan cifrados y nunca se muestran completos
- La prueba muestra la marca, las monedas y la versión mínima del plugin
- Un token revocado muestra un aviso al administrador y la web sigue con la última copia

### 382 · Caché del plugin con invalidación por webhook firmado (Highest)

Como visitante, quiero que la web cargue rápido y muestre siempre el precio vigente, para comparar planes sin errores.

Criterios de aceptación:
- Las respuestas se guardan en transients con la duración que entrega el sistema
- Un aviso con firma HMAC válida borra solo las entradas afectadas y purga la caché de página compatible
- Firma inválida, marca de tiempo vieja o evento repetido → 401 o descarte sin tocar la caché

### 383 · Última copia cuando el sistema no responde (High)

Como visitante, quiero ver los planes y datos de contacto aunque el sistema esté caído, para no encontrar una web rota.

Criterios de aceptación:
- Si el sistema no responde se muestra la última copia guardada
- Pasado el plazo máximo se muestra un aviso con los datos de contacto
- Nunca se muestra un error técnico al visitante

### 384 · Shortcodes de catálogo, dominios y contratación (Highest)

Como editor de WordPress, quiero insertar `[hub_planes]`, `[hub_plan]`, `[hub_comparador]`, `[hub_paquete]`, `[hub_dominios]`, `[hub_buscar_dominio]` y `[hub_boton_contratar]` con sus atributos, para mostrar el catálogo sin copiar precios.

Criterios de aceptación:
- Los atributos se validan contra listas cerradas
- Un tipo de servicio personalizado activo funciona sin cambiar el plugin
- Contratar lleva al carrito del sistema con la marca de origen

### 385 · Shortcodes de formularios, contacto, documentos legales y Libro de Reclamaciones (High)

Como editor de WordPress, quiero insertar `[hub_formulario]`, `[hub_contacto]`, `[hub_documento_legal]` y `[hub_libro_reclamaciones]`, para mostrar datos legales y de contacto siempre al día.

Criterios de aceptación:
- El formulario y el Libro envían los datos directo al sistema o los reenvían sin guardarlos
- El documento legal muestra la versión vigente con fecha
- El contacto ofrece enlaces tel, mailto y WhatsApp accesibles

### 386 · Shortcodes de asistente, estado de servicios, promociones y moneda (High)

Como editor de WordPress, quiero insertar `[hub_asistente]`, `[hub_estado_servicios]`, `[hub_promocion]` y `[hub_selector_moneda]`, para completar la web sin programar.

Criterios de aceptación:
- El asistente se carga solo si la marca lo tiene activo
- Una promoción fuera de vigencia no muestra nada
- El selector de moneda cambia todos los precios de la página y recuerda la elección sin datos personales

### 387 · Bloques de Gutenberg equivalentes a los shortcodes (High)

Como editor de WordPress, quiero insertar cada shortcode como bloque con sus opciones en el panel lateral y vista previa, para no escribir shortcodes a mano.

Criterios de aceptación:
- Un bloque por shortcode con los mismos atributos
- El bloque se guarda como contenido dinámico renderizado en el servidor
- El generador del panel entrega también el marcado del bloque

### 388 · Seguridad, accesibilidad e idiomas del plugin (Highest)

Como administrador de WordPress, quiero un plugin que escape toda salida, use nonces y capacidades, cumpla WCAG 2.1 AA y esté en español e inglés, para publicarlo sin riesgos.

Criterios de aceptación:
- Toda salida escapada y atributos validados
- Ajustes protegidos con capacidad y nonce
- Textos traducibles con dominio de texto propio en español e inglés
- Ningún dato personal guardado en WordPress

### 389 · Compatibilidad con Rank Math, Yoast y plugins de caché (High)

Como administrador de WordPress, quiero que el plugin conviva con el plugin de SEO y con la caché de página, para no duplicar metaetiquetas ni servir precios viejos.

Criterios de aceptación:
- El plugin no genera metaetiquetas ni sitemaps
- El contenido de los shortcodes se renderiza en el servidor para los buscadores
- Un aviso de invalidación purga la caché de página de los plugins compatibles

### 390 · Pruebas, empaquetado y actualización del plugin (High)

Como área de desarrollo, quiero pruebas unitarias y de integración, análisis de estilo y un paquete versionado con actualización desde un repositorio privado, para entregar versiones seguras.

Criterios de aceptación:
- PHPUnit con la suite de WordPress y prueba de extremo a extremo contra un sistema simulado
- PHPCS con las reglas de WordPress
- Paquete zip firmado con versión semántica y aviso de actualización en el panel de WordPress

## Reclamos de prueba · `bloque-D Complaints`

### 440 · Marcar una hoja del Libro como prueba (High)

Como administrador, quiero marcar como prueba una hoja creada al probar el formulario, con motivo, para separarla de los reclamos reales.

Criterios de aceptación:
- Solo una hoja sin respuesta enviada al consumidor
- Exige MFA reciente y queda quién, cuándo y por qué
- Una hoja de prueba no vuelve a ser real

### 441 · Eliminar solo hojas de prueba con constancia (High)

Como administrador, quiero eliminar las hojas marcadas como prueba, para mantener limpio el Libro sin perder la trazabilidad.

Criterios de aceptación:
- Una hoja real no se elimina (la base lo rechaza)
- Al eliminar queda la constancia con número, motivo y responsables
- La exportación del Libro muestra el número sin hoja como prueba eliminada

## SaaS: API pública para la web comercial · `bloque-D Tenancy`

### 496 · Planes públicos para la web comercial (High)

Como editor de la web comercial, quiero que los precios de la web salgan del sistema, para no actualizarlos a mano.

Criterios de aceptación:
- GET /public/saas/plans con planes active y públicos, complementos y precio mensual y anual
- Caché de tenancy.public.cache_minutes minutos
- Nunca devuelve datos de proveedores

### 497 · Tipo de cambio público (Medium)

Como visitante de la web comercial, quiero ver precios en dólares con el tipo de cambio del día, para comparar en mi moneda.

Criterios de aceptación:
- GET /public/exchange-rates/latest con el tipo vigente de BIL, fecha y fuente
- Sin tipo de cambio del día devuelve el último con su fecha

### 498 · Estado público de la plataforma (Medium)

Como visitante de la web comercial, quiero ver si la plataforma funciona, para confiar antes de contratar.

Criterios de aceptación:
- GET /public/platform-status con estado general y por componente desde MON
- Sin nombres de servidores ni datos internos

### 499 · Token de servicio de la web comercial (High)

Como administrador del operador, quiero emitir y rotar el token con que la web registra pruebas, para que nadie más pueda registrar en nombre de la web.

Criterios de aceptación:
- Token de la operadora con la habilidad saas:signup y nada más
- Se muestra una sola vez y se puede revocar
- Sin token o con otra habilidad responde 401 o 403

## SaaS: registro desde la web y aprovisionamiento · `bloque-D Tenancy`

### 480 · Verificación de subdominio para la web (High)

Como visitante de la web comercial, quiero saber al instante si mi subdominio está libre, para elegir uno válido antes de registrarme.

Criterios de aceptación:
- GET /public/saas/subdomain-availability con token saas:signup
- Valida longitud, caracteres, reservados y dominios vivos
- Nunca revela quién usa un subdominio ocupado

### 481 · Registro de prueba gratuita desde la web (Highest)

Como visitante de la web comercial, quiero registrar mi empresa con el plan elegido, para probar NubeConecta sin hablar con ventas.

Criterios de aceptación:
- POST /public/saas/signups con token saas:signup e Idempotency-Key
- Guarda la aceptación de términos y privacidad vigentes
- Límite por HMAC de la IP y bloqueo de correos desechables
- La contraseña solo se guarda como hash del usuario

### 482 · Verificación del correo del registro (High)

Como visitante de la web comercial, quiero confirmar mi correo con un enlace, para que se cree mi cuenta.

Criterios de aceptación:
- Token firmado vigente tenancy.signup.email_token_hours horas; vencido responde 410
- Sin correo verificado no se aprovisiona
- Al verificar devuelve el estado y, si ya está listo, la URL del panel

### 483 · Aprovisionamiento automático del proveedor (Highest)

Como proveedor, quiero tener mi panel listo minutos después de registrarme, para empezar a probar de inmediato.

Criterios de aceptación:
- ProvisionTenant crea organización, marca, administrador, subdominio y cuenta en prueba
- Crea en la operadora el cliente y el servicio del plan
- Es idempotente: un reintento no crea otra organización

### 484 · Revisión de registros por ventas (Medium)

Como vendedor, quiero aprobar o rechazar registros cuando la aprobación no es automática, para filtrar registros dudosos.

Criterios de aceptación:
- P-TEN-03 lista registros con empresa, país, clientes declarados, plan y UTM
- Aprobar aprovisiona; rechazar exige motivo
- Correo o subdominio repetido queda como duplicado

## Shortcodes de WHOIS y servidores · `bloque-D WebConnector`

### 464 · Shortcode de búsqueda de dominio y WHOIS (Highest)

Como visitante de la web, quiero buscar un dominio y ver si está libre, su precio por extensión y alternativas, para registrarlo o transferirlo en el momento.

Criterios de aceptación:
- [hub_whois] con atributos extensiones, sugerencias, mostrar_whois y moneda
- Muestra disponibilidad, precio de registro, renovación y transferencia, y sugerencias de nombres y extensiones
- Botones Registrar y Transferir que llevan al carrito del sistema central con la marca de origen
- Resultados anunciados con aria-live y sin caché de página

### 465 · Consulta WHOIS y disponibilidad contra registradores (Highest)

Como visitante de la web, quiero ver los datos públicos de un dominio ya registrado, para saber cuándo vence y dónde está registrado.

Criterios de aceptación:
- La consulta se hace en el sistema contra los registradores conectados, con caché web_connector.whois.cache_minutes
- Solo se muestran los campos de web_connector.whois.public_fields; nunca nombre, correo, teléfono ni dirección del titular
- Si el registrador no responde se informa que no se pudo verificar; nunca se da por disponible
- Cada consulta queda en whois_lookups sin la IP del visitante

### 466 · Límite por visitante y captcha en consultas de dominio (Highest)

Como administrador, quiero limitar las consultas de dominio por visitante y pedir captcha ante abuso, para proteger las cuentas de los registradores.

Criterios de aceptación:
- Límite web_connector.whois.limit_per_visitor_per_hour con respuesta 429 y Retry-After
- Captcha exigido tras web_connector.whois.captcha_after_lookups consultas en la hora
- Las consultas frenadas no llegan al registrador y se ven en el panel de consultas WHOIS
- Purga de consultas según web_connector.whois.retention_days

### 467 · Shortcode de servidores VPS y dedicados (High)

Como visitante de la web, quiero comparar planes de VPS y servidores dedicados con sus características, para elegir el que necesito.

Criterios de aceptación:
- [hub_servidores] con atributos tipo, ids, filtros, configurador, ciclo y moneda
- Muestra CPU, RAM, disco y tipo de disco, transferencia, sistema operativo, ubicación y si es administrado
- Filtros por ubicación, sistema operativo, RAM y administración
- Nunca muestra proveedor, plan de origen ni costo

### 468 · Configurador de complementos con precio en vivo (High)

Como visitante de la web, quiero agregar respaldos, licencia cPanel o IP adicional y ver el precio total al instante, para contratar el servidor completo.

Criterios de aceptación:
- Los complementos y sus precios por ciclo y moneda vienen del sistema
- El total en pantalla suma solo importes entregados por el sistema y coincide con el del carrito
- Contratar lleva al carrito con el plan, el ciclo y los complementos elegidos

### 469 · Bloques de Gutenberg de WHOIS y servidores (Medium)

Como editor de la web, quiero insertar el buscador de dominios y los servidores como bloques, para armar las páginas sin escribir shortcodes.

Criterios de aceptación:
- Bloques hub-connector/whois y hub-connector/servidores con los mismos atributos que sus shortcodes
- Vista previa en el editor y mismo HTML que el shortcode
- El generador del panel entrega el shortcode y el bloque de ambos

## Ventas, cotizaciones y contratos · `bloque-D Sales`

### 99 · Cotizaciones con cargos únicos y recurrentes (High)

Como ventas, quiero cotizar implementación más servicio mensual, para presentar una propuesta completa.

Criterios de aceptación:
- Plantilla por marca e idioma
- Vigencia y versiones
- PDF profesional

### 100 · Conversión de cotización a contrato y pedido (High)

Como ventas, quiero convertir sin volver a digitar, para acelerar el cierre.

Criterios de aceptación:
- La conversión conserva líneas, precios y condiciones

### 101 · Contratos, adendas y renovaciones (Medium)

Como administrador, quiero controlar vigencias y versiones, para no operar sin contrato.

Criterios de aceptación:
- Versionado por adenda
- Alerta de contrato por finalizar
- Reporte de servicios activos sin contrato

### 102 · Registro de aceptación de términos (Low)

Como administrador, quiero guardar quién aceptó y cuándo, para tener evidencia.

Criterios de aceptación:
- Guarda usuario, fecha, IP y versión del documento

### 530 · Propuesta de proyecto por fases con escenarios (High)

Como ventas o soporte, quiero armar la propuesta de un proyecto a medida con fases, alcance detallado y escenarios, para documentarla y enviarla sin hojas de cálculo aparte.

Criterios de aceptación:
- Cotización kind = project sin productos del catálogo, nunca publicada en la web, el carrito ni los shortcodes (RN-SAL-012)
- Fases con semanas mínimas y máximas, horas, monto y activación siempre, por condición u opcional; alcance por componente con actividades y horas
- Escenarios con precio del servicio y consumo del proveedor marcado como lo factura el proveedor, sin sumar al total; uno recomendado
- Soporte posterior por fase y tras la salida en vivo con los valores de sales.project_quotes.*
- Versiones, envío y PDF como cualquier cotización; aceptar exige el escenario elegido (RN-SAL-014)

### 531 · Biblioteca de condiciones para propuestas (Medium)

Como ventas, quiero reutilizar lo que incluye, lo que no incluye, los supuestos y las aclaraciones de propuestas anteriores, para no reescribirlos en cada proyecto.

Criterios de aceptación:
- Condiciones por tipo con etiquetas, activables y desactivables
- Al agregarlas a una propuesta se copia el texto; editar la biblioteca no cambia propuestas creadas (RN-SAL-015)
- Biblioteca inicial con database/seeds/proposal_clauses.json al activar la función

### 532 · Plano de arquitectura en la propuesta (Medium)

Como ventas, quiero que la propuesta lleve el plano de la arquitectura, para que el cliente vea qué se construye en cada fase.

Criterios de aceptación:
- generateQuoteDiagram dibuja desde la arquitectura por zonas, servicios, conexiones y color por fase (RN-MAP-013), o toma un plano subido
- El plano se congela en la versión al enviarla y el PDF lo incluye (RN-SAL-013)
- Enviar sin plano muestra una advertencia, no lo impide

## Widget embebible para webs a medida · `bloque-D WebConnector`

### 511 · Sitio de tipo web a medida y clave publicable (Medium)

Como administrador, quiero conectar una web que no es WordPress, para que el proveedor muestre su catálogo con un script.

Criterios de aceptación:
- wp_sites.kind = embed con orígenes permitidos HTTPS, sin webhook
- Clave publicable de alcance embed que se muestra una vez con el fragmento listo para copiar
- Un sitio wordpress no admite claves embed y un sitio embed no admite tokens read

### 512 · Validación de origen y límites de la clave publicable (High)

Como administrador, quiero que la clave publicable solo funcione desde mis dominios, para que nadie la use en otro sitio.

Criterios de aceptación:
- Origin fuera de allowed_origins o ausente responde 403 origin_not_allowed
- La clave solo vale en las operaciones del widget, WHOIS y formularios; en /admin y /portal responde 401
- Límite web_connector.embed.requests_per_minute por HMAC de la IP con 429 y Retry-After
- CORS solo al origen permitido y Cache-Control según web_connector.embed.cache_seconds

### 513 · Script hub-embed.js con Shadow DOM (Medium)

Como desarrollador del proveedor, quiero pegar un solo script en mi web, para mostrar los bloques sin que choquen con mis estilos.

Criterios de aceptación:
- Archivo único sin dependencias servido en /embed/v1/ con versión fija opcional e integridad
- Cada bloque dentro de Shadow DOM con variables CSS documentadas del tema de la marca
- Una sola petición por endpoint y parámetros aunque haya varios bloques iguales
- Texto de respaldo cuando no hay JavaScript o el sistema no responde

### 514 · Bloques del widget equivalentes a los shortcodes (Medium)

Como visitante de la web del proveedor, quiero ver planes, dominios, servidores, contacto y legales en una web a medida, para contratar igual que en WordPress.

Criterios de aceptación:
- Cada data-hub-block acepta los atributos de su shortcode (docs/13 §8)
- Mismos precios y textos que el shortcode para la misma marca, moneda y ciclo
- Contratar lleva al carrito del sistema central de la marca
- Accesibilidad WCAG 2.1 AA

### 515 · Código para web a medida en el generador (Low)

Como vendedor, quiero copiar el código del widget desde el generador de shortcodes, para entregarlo al desarrollador del cliente.

Criterios de aceptación:
- Pestaña Web a medida en P-WCN-03 con el div data-hub-block de cada bloque
- Incluye el script con la clave del sitio elegido sin mostrar claves de otros sitios

### 516 · Página de prueba y pruebas del widget (Medium)

Como desarrollador, quiero una página de prueba del widget, para comprobar que funciona en cualquier web.

Criterios de aceptación:
- Página con estilos agresivos que no altera los bloques ni es alterada por ellos
- Prueba desde un origen no permitido y con un token read en el navegador: ambos 403
- Lighthouse sin bloqueo de renderizado ni errores nuevos de accesibilidad

### 542 · Comprar desde una web a medida (High)

Como proveedor con web propia, quiero que mis botones de compra cobren en línea, para vender sin rehacer mi web.

Criterios de aceptación:
- Apagada por defecto; apagada, los enlaces de la web funcionan como siempre
- Solo se venden productos marcados como vendibles en línea y con precio del servidor
- Exige aceptar las condiciones y un origen permitido
- Máximo de compras iniciadas por visitante y hora
- Al volver del pago la web muestra el resultado

### 543 · Página web de la empresa con plantillas (High)

Como empresa que usa NubeConecta, quiero elegir un diseño y escribir mis textos, para tener mi web sin programar.

Criterios de aceptación:
- Elige entre las plantillas publicadas y puede cambiar sin perder sus textos
- Ve cómo queda cada página en computadora y en celular antes de publicar
- El público no ve cambios hasta que se publica
- Una página sin contenido no aparece en el menú
- Puede usar su propio dominio
- Puede subir su logotipo y sus fotos

### 544 · Vender desde la página web de la empresa (High)

Como empresa que usa NubeConecta, quiero que mi web cobre en línea, para vender planes y dominios a toda hora.

Criterios de aceptación:
- Solo aparecen planes activos y vendibles en línea, con precio final con IGV
- El pago llega a la cuenta de Mercado Pago de la empresa
- Sin cuenta de pago o sin condiciones publicadas no se cobra
- El mensaje de contacto llega como prospecto
- La web incluye el Libro de Reclamaciones

### 545 · Pantalla de ventas en línea (High)

Como administrador, quiero ver qué me falta para cobrar y qué pueden comprar mis clientes, para activar la venta con seguridad.

Criterios de aceptación:
- Muestra cada requisito como listo o pendiente, con enlace para resolverlo
- Cada tipo de compra tiene su interruptor
- Activar la compra de dominios pide confirmación
- Sin permiso los interruptores no se pueden usar

## Dashboard ejecutivo · `bloque-E Dashboard`

### 80 · Indicadores comerciales (High)

Como gerencia, quiero ver clientes, servicios, MRR, ARR y renovaciones, para conocer el estado del negocio.

Criterios de aceptación:
- Filtros por fecha, marca, país, proveedor, vendedor y estado
- Cada indicador abre su detalle

### 81 · Indicadores financieros (Medium)

Como gerencia, quiero ver costos, margen y cuentas por cobrar, para decidir con datos.

Criterios de aceptación:
- Separa facturado, cobrado y reconocido
- Consolida monedas con tipo de cambio

### 82 · Indicadores operativos (Medium)

Como gerencia, quiero ver tickets, tareas, alertas y uso de reseller, para anticipar problemas.

Criterios de aceptación:
- Tickets abiertos y críticos, tiempos de respuesta, backups fallidos, incidentes

## Definiciones finales de cobro, dominios y cloud · `bloque-E Operations`

### 240 · Cuatro marcas bajo un RUC (Highest)

Como administrador, quiero configurar las 4 marcas con la misma entidad emisora, para emitir bajo un RUC con la imagen de cada marca.

Criterios de aceptación:
- Plantillas, portal y correos por marca
- Numeración única del RUC

### 241 · Secuencia de avisos 30, 15, 7 y 3 días (Highest)

Como finanzas, quiero avisos por defecto a 30, 15, 7 y 3 días del vencimiento, para que el cliente pague a tiempo.

Criterios de aceptación:
- Editable por producto, cliente o contrato

### 242 · Suspensión al terminar el plazo (Highest)

Como finanzas, quiero suspender el día siguiente al vencimiento, para cumplir la política de cobro.

Criterios de aceptación:
- Editable
- No aplica a dominios
- Respeta compromisos de pago y clientes exentos

### 243 · Línea de comisión por medio de pago (High)

Como facturación, quiero agregar la comisión del medio como línea aparte del comprobante, para trasladar el costo de PayPal u otros.

Criterios de aceptación:
- Se genera al pagar con un medio con recargo
- Usa la configuración del medio

### 244 · Porcentaje de administración antes de impuestos (High)

Como facturación, quiero calcular el porcentaje sobre el monto del proveedor sin impuestos, para respetar los contratos.

Criterios de aceptación:
- Porcentaje y mínimo opcional por contrato
- El IGV se aplica sobre el total

### 245 · Proveedor oculto por defecto (High)

Como cliente, quiero ver solo el servicio, sin el nombre del proveedor, para recibir el servicio con la marca de la empresa.

Criterios de aceptación:
- Ajuste por cliente y por servicio, apagado por defecto

### 246 · Regularización de titularidad de dominios (Medium)

Como administrador, quiero pasar a nombre del cliente los dominios que están a nombre de la empresa, para ordenar la propiedad.

Criterios de aceptación:
- Estado por dominio: pendiente, solicitado, confirmado
- Respeta las reglas de cada extensión

### 247 · Documento de autorización para cuentas cloud del cliente (High)

Como documentación, quiero adjuntar la autorización expresa del cliente, para sustentar el acceso a su cuenta.

Criterios de aceptación:
- No se registra la cuenta sin el documento
- El documento queda en la ficha del cliente

### 248 · Etiquetado previo a la sincronización cloud (Medium)

Como soporte, quiero una tarea de etiquetado por cuenta cloud, para asignar recursos a clientes sin errores.

Criterios de aceptación:
- Se crea al registrar la cuenta
- La sincronización avisa si hay recursos sin etiquetas

## Facturación · `bloque-E Billing`

### 56 · Generación de facturas recurrentes (Highest)

Como facturación, quiero que el sistema genere las facturas de renovación, para no depender de recordatorios manuales.

Criterios de aceptación:
- Un job diario genera borradores según la anticipación configurada
- Dos ejecuciones no duplican facturas

### 57 · Factura manual y cargos únicos (High)

Como facturación, quiero emitir facturas por servicios puntuales o proyectos, para cobrar trabajos no recurrentes.

Criterios de aceptación:
- Líneas libres o desde el catálogo
- Una factura combina cargos únicos y recurrentes

### 58 · Numeración por entidad y serie (Highest)

Como facturación, quiero numeración correlativa sin saltos ni repeticiones, para cumplir requisitos fiscales.

Criterios de aceptación:
- Unicidad por entidad, serie y número
- Dos emisiones simultáneas no repiten número

### 59 · Impuestos por jurisdicción (High)

Como facturación, quiero aplicar el impuesto correcto según emisor y cliente, para facturar a varios países.

Criterios de aceptación:
- Tasas con fecha de vigencia en tax_rates
- IGV para clientes en Perú; exportación de servicios cuando el producto y el cliente califiquen

### 60 · Descuentos, cupones y saldo a favor (Medium)

Como facturación, quiero aplicar descuentos y créditos, para reflejar acuerdos comerciales.

Criterios de aceptación:
- Cupones con vigencia y límite de uso
- El saldo a favor se aplica automáticamente si el cliente lo permite

### 61 · Notas de crédito y débito (High)

Como facturación, quiero corregir una factura emitida, para mantener la trazabilidad.

Criterios de aceptación:
- Una factura emitida no se edita
- La nota se enlaza a la factura y ajusta su saldo

### 62 · PDF por marca e idioma (High)

Como cliente, quiero recibir documentos con la marca que contraté, para reconocer al emisor.

Criterios de aceptación:
- Plantilla por marca, entidad e idioma
- Los clientes del extranjero reciben comprobante electrónico del mismo RUC, como exportación cuando califique

### 63 · Facturación consolidada o separada (Medium)

Como facturación, quiero elegir por cliente cómo agrupar, para adaptarme a cada cliente.

Criterios de aceptación:
- Preferencia por cliente: una factura por servicio o consolidada por ventana
- Tercera opción, fecha única anual, según la historia Fecha única de facturación anual por cliente

### 520 · Fecha única de facturación anual por cliente (High)

Como cliente con servicios que vencen en fechas distintas, quiero pagar todo una sola vez al año, para no recibir facturas en fechas diferentes.

Criterios de aceptación:
- El cliente puede estar en modo por servicio, agrupado o fecha única con día y mes (1 a 28)
- Alinear a la fecha única muestra antes, por servicio, la fecha actual, la nueva y el tramo prorrateado, y al confirmar emite una sola factura de ajuste (sin cobro si billing.unified_date.charge_alignment es falso)
- Solo se alinean los ciclos de billing.unified_date.cycles; los demás quedan excluidos con su motivo
- Desde la alineación GenerateRenewalInvoices emite una sola factura anual por cliente y una sola secuencia de avisos
- Un servicio nuevo se prorratea hasta la fecha única, o hasta la del año siguiente si faltan menos de billing.unified_date.min_prorated_days días
- Volver a otro modo no mueve fechas

### 536 · Comprobante de la compra en línea solo con pago confirmado (Highest)

Como finanzas, quiero que la compra en la web emita su comprobante al confirmarse el pago, para no enviar a SUNAT ventas que nadie pagó.

Criterios de aceptación:
- Compra sin pagar: borrador sin número y nada enviado a SUNAT
- Pago aprobado: comprobante emitido y pagado una sola vez
- Sin serie activa no se inicia el cobro
- Borrador vencido: se consulta a la pasarela antes de descartarlo y se libera el cupón
- Cobro que no pudo emitirse: aviso a Finanzas y reintento automático

## Finanzas y rentabilidad · `bloque-E Finance`

### 152 · Registro de costos por recurso y periodo (High)

Como finanzas, quiero cargar el costo de cada reseller, VPS, cuenta cloud y dominio, para conocer el costo real.

Criterios de aceptación:
- Costo por periodo y moneda
- Incluye comisiones de pasarela y horas de soporte

### 153 · Distribución de costos compartidos (High)

Como finanzas, quiero repartir el costo de un recurso entre sus clientes, para medir la rentabilidad real.

Criterios de aceptación:
- Métodos: recursos, porcentaje, consumo y manual
- La suma repartida iguala el costo sin perder céntimos

### 154 · Reportes de rentabilidad (High)

Como gerencia, quiero margen por cliente, servicio, proveedor, país y marca, para decidir precios y prioridades.

Criterios de aceptación:
- Filtros por periodo y moneda
- Exportable

### 155 · Ingreso facturado, cobrado y reconocido (Medium)

Como finanzas, quiero ver los tres importes por separado, para no confundir caja con ingreso.

Criterios de aceptación:
- El reconocido se prorratea en el periodo del servicio

### 156 · Proyección de caja y renovaciones (Medium)

Como gerencia, quiero proyectar ingresos y costos próximos, para planificar.

Criterios de aceptación:
- Basada en suscripciones activas y costos por vencer

## Funciones del mercado incorporadas · `bloque-E Billing`

### 258 · Terminación tras suspensión (High)

Como administrador, quiero dar de baja servicios suspendidos tras N días, para liberar recursos de clientes que no pagan.

Criterios de aceptación:
- Por defecto 10 días de suspendido, administrable
- Respaldo previo obligatorio
- Requiere aprobación del administrador

### 259 · Recargo por mora administrable (High)

Como finanzas, quiero aplicar recargo por mora con monto administrable, para desincentivar atrasos.

Criterios de aceptación:
- Activo por defecto
- Porcentaje o monto fijo, días de gracia y límite máximo
- Por defecto en nota de débito; opción de agregarlo en la siguiente factura
- Desactivable por cliente o contrato

### 260 · Estado de cuenta y antigüedad de deuda (High)

Como finanzas, quiero emitir estado de cuenta y ver deuda por tramos, para priorizar la cobranza.

Criterios de aceptación:
- Estado de cuenta en PDF por cliente
- Tramos 0-30, 31-60, 61-90 y más de 90 días

### 261 · Detracciones y retenciones de IGV (High)

Como facturación, quiero marcar detracción en el comprobante y registrar pagos con retención, para cumplir las reglas peruanas.

Criterios de aceptación:
- Detracción solo en facturas nacionales según normativa peruana
- Porcentaje, monto mínimo, productos y cuenta del Banco de la Nación administrables
- Leyenda y monto en el comprobante
- Pago parcial por retención aplicado a la factura
- Comprobantes de exportación con nota: impuestos y comisiones del país del cliente corren por su cuenta

### 262 · Precios de dominios por extensión (High)

Como finanzas, quiero mantener costo y precio por extensión y registrador, para proteger el margen.

Criterios de aceptación:
- Alerta si el costo sube y el margen cae bajo el mínimo

### 263 · Ajuste masivo de precios con aviso (Medium)

Como finanzas, quiero cambiar precios de un producto y avisar a los clientes, para trasladar aumentos de proveedores.

Criterios de aceptación:
- Aviso antes de la siguiente renovación
- Aplica en la renovación siguiente

### 264 · Correo de bienvenida al activar (High)

Como soporte, quiero enviar los datos del servicio al activarlo, para que el cliente empiece sin consultas.

Criterios de aceptación:
- Plantilla por producto
- Accesos por enlace de un solo uso

### 265 · Destinatarios por tipo de aviso (High)

Como administrador, quiero enviar cada aviso al rol de contacto correcto, para que facturación y técnica reciban lo suyo.

Criterios de aceptación:
- Roles: facturación, técnico, administrativo

### 266 · Procedimientos por proyecto del cliente (High)

Como soporte, quiero documentar cómo atender cada proyecto, para resolver emergencias sin depender de una persona.

Criterios de aceptación:
- Pestaña de procedimientos en el mapa de servicios
- Versiones e historial

### 267 · Entrega segura de accesos al cliente (Medium)

Como soporte, quiero compartir un acceso con un enlace de un solo uso, para no enviar contraseñas por WhatsApp.

Criterios de aceptación:
- El enlace vence y se registra su apertura

### 268 · Avisos de cobranza por WhatsApp (Medium)

Como finanzas, quiero enviar avisos por WhatsApp Business, para llegar al canal que usa el cliente.

Criterios de aceptación:
- Plantillas aprobadas por Meta
- Canal seleccionable por etapa

### 269 · Cierre automático de tickets inactivos (Medium)

Como soporte, quiero cerrar tickets sin respuesta del cliente tras N días, para mantener la bandeja limpia.

Criterios de aceptación:
- Días configurables
- Aviso previo al cliente

## Medios de pago y facturación electrónica (definiciones) · `bloque-E Billing`

### 224 · Medios de pago configurables con comisión (Highest)

Como finanzas, quiero configurar cada medio con su comisión y si se traslada al cliente, para agregar medios sin programar.

Criterios de aceptación:
- Porcentaje y monto fijo por medio
- Recargo mostrado al cliente antes de pagar
- La comisión real se registra como gasto

### 225 · Pago en línea desde el panel (Highest)

Como cliente, quiero pagar mis facturas desde el panel, para no tener que transferir.

Criterios de aceptación:
- Disponible con tarjeta de crédito o débito mediante la pasarela local y con PayPal
- Permite pagar una o varias facturas de la misma moneda
- Muestra el recargo antes de confirmar

### 226 · Voucher de transferencia desde el panel (Highest)

Como cliente, quiero enviar el comprobante de mi transferencia, para que registren mi pago.

Criterios de aceptación:
- El pago queda reportado hasta que finanzas lo valide

### 227 · Evaluar Global66 como medio de cobro (Medium)

Como finanzas, quiero saber si Global66 ofrece API para cobrar, para automatizar o dejarlo manual.

Criterios de aceptación:
- Se documenta si existe API, enlaces de cobro y webhooks
- Sin API, queda como medio manual con voucher

### 228 · Elegir proveedor de facturación electrónica (High)

Como gerencia, quiero comparar proveedores con los requisitos del kit, para decidir antes de la integración.

Criterios de aceptación:
- Tabla comparativa con API, documentos, monedas, clientes del extranjero, XML y CDR, precio y soporte
- Decisión registrada

### 229 · Producto y cliente gravado o exportación de servicios (High)

Como facturación, quiero marcar qué productos y clientes califican como exportación de servicios, para aplicar el IGV correcto.

Criterios de aceptación:
- Marca por producto y por cliente
- El criterio lo valida el contador

### 230 · Solo PEN y USD con tipo de cambio diario (High)

Como finanzas, quiero facturar en soles y dólares, para reflejar las monedas reales.

Criterios de aceptación:
- Solo dos monedas activas
- Tipo de cambio SUNAT actualizado a diario

### 301 · Pago con tarjeta mediante pasarela local (Highest)

Como cliente, quiero pagar una o varias facturas con tarjeta de crédito o débito desde el panel, para pagar al momento sin transferir.

Criterios de aceptación:
- Elijo una o varias facturas de la misma moneda (PEN o USD) y veo el recargo antes de confirmar
- Escribo la tarjeta en el formulario alojado o tokenizado de la pasarela, con 3-D Secure; el sistema nunca recibe ni guarda datos de tarjeta
- Se aceptan Visa, Mastercard, American Express y Diners, y Yape u otras billeteras si la pasarela las ofrece
- El pago queda validado solo con la confirmación de la pasarela, sin pasar por finanzas; al volver veo el resultado
- Si se traslada la comisión, va como línea aparte "Comisión por medio de pago"
- No se guardan tarjetas ni hay cobro automático recurrente

### 302 · Webhooks de la pasarela de tarjetas (Highest)

Como desarrollador, quiero procesar una sola vez los avisos firmados de la pasarela de tarjetas, para validar pagos sin duplicarlos.

Criterios de aceptación:
- Valida la firma HMAC; con firma inválida responde 401 y no procesa
- El mismo evento recibido varias veces registra un solo pago (id externo único)
- Pago aprobado con importe y moneda iguales al intento: pago validado y aplicado a las facturas
- Importe distinto: pago reportado y alerta a finanzas
- Procesa también rechazo, reembolso y contracargo

### 303 · Reembolsos y contracargos con tarjeta (High)

Como finanzas, quiero reembolsar pagos con tarjeta y atender contracargos desde el sistema, para mantener el control de la deuda y del dinero devuelto.

Criterios de aceptación:
- Reembolso total o parcial por API: finanzas solicita y el administrador autoriza con MFA reciente
- Cada reembolso emite su nota de crédito y la suma no supera el pago
- Un contracargo abre una alerta para finanzas y deja la factura con saldo pendiente
- Se registran los descargos y el resultado; si se gana, el pago vuelve a aplicarse
- Si la pasarela no avisa el contracargo, finanzas lo registra a mano

### 304 · Conciliación de liquidaciones de la pasarela (High)

Como finanzas, quiero cruzar el reporte de liquidación de la pasarela con los pagos y el banco, para confirmar lo abonado y la comisión real.

Criterios de aceptación:
- Lee las liquidaciones por API o importa el reporte en CSV sin duplicar líneas
- Empareja cada transacción con su pago por id externo y marca las diferencias
- La comisión real reemplaza a la calculada al validar y queda como gasto
- Muestra los pagos sin liquidar después del plazo de abono

### 305 · Elegir pasarela de pago con tarjeta (High)

Como gerencia, quiero comparar pasarelas locales con los requisitos del kit, para elegir con cuál cobrar con tarjeta antes de la integración.

Criterios de aceptación:
- Tabla comparativa de Niubiz, Izipay, Culqi, Mercado Pago u otras: formulario alojado o tokenizado, PEN y USD, API con entorno de pruebas, webhooks firmados, reembolso parcial, reporte de liquidación, marcas y billeteras, 3-D Secure
- Comisión porcentual y fija, traslado al cliente y plazo de abono cargados como ajustes
- Decisión registrada

## Orden operativo inicial (prioridad del negocio) · `bloque-E Operations`

### 218 · Pedido de cliente nuevo desde ventas (Highest)

Como ventas, quiero registrar el cliente nuevo y su pedido en el sistema, para dejar de avisar por WhatsApp.

Criterios de aceptación:
- El pedido notifica a finanzas y crea las tareas de soporte
- Productos marcados como requiere contrato no se activan sin contrato firmado

### 219 · Bandeja diaria de cobranza para finanzas (Highest)

Como finanzas, quiero ver cada mañana qué vence, qué se avisó y quién no pagó, para no olvidar ningún cobro.

Criterios de aceptación:
- Lista vencimientos de los próximos 15 días, facturas vencidas y avisos enviados
- Acceso directo a registrar pago o validar voucher

### 220 · Compromisos de pago (High)

Como finanzas, quiero registrar la fecha en que el cliente promete pagar, para dar seguimiento y suspender si incumple.

Criterios de aceptación:
- El compromiso posterga la suspensión hasta su fecha; los avisos continúan
- Si vence sin pago, la cobranza continúa y se propone la suspensión

### 221 · Help desk mínimo para soporte (Highest)

Como soporte, quiero registrar como ticket todo pedido de cliente, aunque llegue por WhatsApp, para llevar orden en el trabajo.

Criterios de aceptación:
- Alta rápida de ticket con cliente, servicio, canal de origen y prioridad
- Estados, responsable y notas internas
- Conversión a tarea

### 222 · Roles de documentación, contador externo y técnico temporal (Medium)

Como administrador, quiero dar acceso a otras áreas con permisos acotados, para no compartir la cuenta de administrador.

Criterios de aceptación:
- Documentación y tramitación: contratos, actas y documentos
- Contador externo: solo lectura financiera
- Técnico temporal: acceso con fecha de vencimiento

## Pagos y cobranza · `bloque-E Billing`

### 65 · Registro de pago por transferencia (Highest)

Como facturación, quiero registrar un depósito con su comprobante, para dejar constancia.

Criterios de aceptación:
- El pago nace en estado reportado
- El comprobante se guarda como archivo protegido

### 66 · Validación de pagos con separación de funciones (Highest)

Como finanzas, quiero validar un pago contra el banco, para evitar pagos ficticios.

Criterios de aceptación:
- Solo finanzas (billing.payment.validate) puede validar
- Los vouchers del cliente o de ventas los valida finanzas
- El servicio no se reactiva hasta la validación

### 67 · Pagos parciales y anticipos (High)

Como facturación, quiero aplicar un pago a varias facturas, para reflejar cómo paga el cliente.

Criterios de aceptación:
- Un pago se reparte entre facturas
- El excedente pasa a saldo a favor

### 68 · Conciliación bancaria (Medium)

Como finanzas, quiero cruzar el extracto con los pagos registrados, para detectar diferencias.

Criterios de aceptación:
- Importa extracto en CSV
- Propone coincidencias por importe, fecha y referencia

### 69 · Secuencia de cobranza configurable (High)

Como finanzas, quiero avisos automáticos antes y después del vencimiento, para reducir la mora.

Criterios de aceptación:
- Por defecto 30, 15, 7 y 3 días antes y el día del vencimiento
- Días configurables por producto, cliente o contrato
- No se envía dos veces el mismo aviso

### 70 · Reactivación tras pago y clientes exentos (High)

Como finanzas, quiero que el servicio se reactive al validar el pago y poder marcar exentos, para evitar suspensiones indebidas.

Criterios de aceptación:
- El pago validado reactiva el servicio
- El administrador marca clientes exentos de suspensión

### 71 · Reembolsos (Medium)

Como finanzas, quiero registrar y autorizar reembolsos, para devolver dinero con control.

Criterios de aceptación:
- Solicitar y autorizar son permisos distintos
- Genera nota de crédito

## Panel de indicadores (KPI) · `bloque-E Dashboard`

### 443 · Catálogo de indicadores con definición y fórmula (Highest)

Como gerencia, quiero ver qué mide cada indicador y cómo se calcula, para confiar en los números del panel.

Criterios de aceptación:
- El seeder carga en kpi_definitions los indicadores de database/seeds/kpis.json (código, grupo, definición, fórmula, unidad, dirección deseada, frecuencia, dimensiones, meta por defecto y pantalla de detalle)
- Cada indicador muestra su definición y su fórmula en español e inglés
- El administrador activa, desactiva u ordena indicadores; la fórmula no se edita desde el panel
- tools/verificar_kpis.py valida el catálogo contra el esquema, los ajustes y docs/14

### 444 · Cálculo programado de indicadores (Highest)

Como gerencia, quiero que los indicadores se calculen solos con la frecuencia definida, para abrir el panel sin esperas.

Criterios de aceptación:
- El job ComputeKpiSnapshots calcula cada indicador según su frecuencia (dashboard.calculation.intraday_minutes y dashboard.calculation.daily_time)
- Recalcula cada noche los últimos dashboard.calculation.history_months meses sin duplicar valores
- Guarda numerador y denominador de las razones y marca el periodo en curso como parcial
- Un indicador que falla conserva su último valor, muestra la hora del cálculo y genera una alerta

### 445 · Panel de indicadores por grupo con filtros y comparación (Highest)

Como gerencia, quiero ver los indicadores de cada grupo filtrados por periodo, marca, moneda, categoría y responsable, para comparar con el periodo anterior.

Criterios de aceptación:
- Grupos Comercial, CRM, Finanzas, Cobranza, Operación, Soporte, Reclamos y Web
- Comparación con el periodo anterior de igual duración con variación absoluta y porcentual
- Montos por moneda o consolidados en dashboard.consolidation_currency con la fecha del tipo de cambio
- Un indicador sin datos muestra "Sin datos en el periodo" y el error de una tarjeta no bloquea las demás

### 446 · Metas administrables por indicador (High)

Como administrador, quiero fijar metas por indicador, marca y periodo, para ver en el panel si se cumplen.

Criterios de aceptación:
- Meta por mes, trimestre o año, para una marca o para todas, en la unidad del indicador o en dinero con moneda
- Sin meta propia se usa la key dashboard.targets.* del indicador; si también es null el indicador se muestra sin meta
- Semáforo según la dirección deseada (sube o baja)
- Cada cambio de meta queda en auditoría

### 447 · Detalle de indicador con enlace al módulo dueño (High)

Como usuario del panel, quiero abrir el detalle de un indicador, para entender su valor y llegar a los registros que lo forman.

Criterios de aceptación:
- Muestra definición, fórmula, fuente, frecuencia, meta vigente y serie por día o mes
- Enlaza al listado del módulo dueño con los filtros equivalentes
- El total del listado coincide con el valor del indicador con los mismos filtros

### 448 · Exportación de indicadores (Medium)

Como gerencia, quiero exportar los indicadores con los filtros aplicados, para compartirlos fuera del sistema.

Criterios de aceptación:
- Exporta en CSV, Excel o PDF en cola con enlace firmado (reporte kpi_values)
- Incluye valor, periodo anterior, variación, meta y estado de cada indicador
- Solo incluye los grupos que el usuario puede ver y exige dashboard.kpi.export

### 449 · Indicadores visibles según el grupo del rol (High)

Como administrador, quiero que cada rol vea solo los indicadores de su área, para proteger la información sensible.

Criterios de aceptación:
- Finanzas ve Finanzas y Cobranza; ventas ve Comercial, CRM y Web; soporte ve Soporte, Operación y Reclamos; el administrador ve todo
- Un grupo sin permiso no aparece en el panel, el catálogo ni la exportación (no se muestra en cero)
- Los roles personalizados reciben los permisos de grupo desde la matriz

### 470 · Tablero propio por indicador con registros y filtros (High)

Como usuario del panel, quiero que cada indicador abra su propio tablero con la tabla de registros que lo forman, para analizar el dato sin salir del panel.

Criterios de aceptación:
- Un clic en la tarjeta abre la página del indicador (#/kpi/{code}) con resumen, evolución, dos desgloses y la tabla de registros; por ejemplo, Clientes activos muestra la tabla de clientes activos
- La tabla tiene búsqueda, filtro por dimensión principal, por estado o resultado y por segunda dimensión, orden por columna, paginación y fila de totales
- Sin filtros de tabla, el total de la tabla coincide con el valor de la tarjeta y se muestra el aviso de conciliación; con filtros, el indicador se recalcula sobre las filas filtradas con su fórmula
- Un clic en una barra del desglose filtra la tabla; la fila enlaza a la ficha del cliente o del documento
- Exporta los registros con los filtros aplicados (reporte kpi_records) y exige el permiso del grupo y la lectura del módulo dueño

## Refacturación, entrega de cuentas y proveedores genéricos · `bloque-E Billing`

### 211 · Alta de cualquier proveedor desde el panel (High)

Como administrador, quiero registrar un proveedor nuevo sin programar, para atender clientes que traen su propio proveedor.

Criterios de aceptación:
- Proveedor con cuentas, contactos, moneda y costos
- Funciona completo en modo manual sin conector
- Registra si es propio o aportado por el cliente

### 212 · Modalidades de servicio configurables (High)

Como administrador, quiero definir modalidades con titular, forma de facturar y visibilidad, para adaptar el sistema a cada acuerdo.

Criterios de aceptación:
- Catálogo editable de modalidades
- Cada servicio indica su modalidad

### 213 · Carga de la factura del proveedor (High)

Como facturación, quiero cargar la factura mensual del proveedor por API o archivo, para usarla como base de la refacturación.

Criterios de aceptación:
- Guarda importe, moneda, periodo y documento adjunto

### 214 · Refacturación con porcentaje de administración (Highest)

Como facturación, quiero generar la factura al cliente con el costo del proveedor más el porcentaje, para cobrar la administración sin cálculos manuales.

Criterios de aceptación:
- Porcentaje por contrato con mínimo mensual opcional
- Aplica tipo de cambio de la fecha de la factura
- Adjunta la factura del proveedor como sustento visible al cliente

### 215 · Reporte de facturas de proveedor sin refacturar (High)

Como finanzas, quiero comparar lo facturado por el proveedor con lo refacturado, para detectar meses sin cobrar.

Criterios de aceptación:
- Lista periodos con factura de proveedor y sin factura al cliente

### 216 · Entrega de cuenta al finalizar el periodo (High)

Como soporte, quiero un flujo de entrega con lista de verificación, para traspasar la cuenta al cliente de forma ordenada.

Criterios de aceptación:
- Aviso antes del fin del periodo
- Pasos: cambio de titular y medio de pago, retiro de accesos, rotación de credenciales, acta firmada
- El servicio pasa a entregado y conserva su historial

## SaaS: ciclo de vida, consumo y salida · `bloque-E Tenancy`

### 486 · Prueba gratuita y fin de prueba (High)

Como operador de NubeConecta, quiero que la prueba venza sola con avisos previos, para convertir pruebas en clientes sin seguimiento manual.

Criterios de aceptación:
- Avisos a los días de tenancy.trial_reminder_days
- Al vencer con pago pasa a active y sin pago a past_due
- Cada cambio deja un evento en tenant_lifecycle_events

### 487 · Morosidad, suspensión y reactivación del proveedor (High)

Como finanzas del operador, quiero suspender a un proveedor moroso y reactivarlo al pagar, para cobrar sin perseguir.

Criterios de aceptación:
- Suspensión tras tenancy.past_due_grace_days días de mora
- Cuenta suspendida recibe 423 en toda escritura salvo pagar, exportar y ver su suscripción
- Un pago validado reactiva la cuenta

### 488 · Consumo diario contra límites del plan (High)

Como proveedor, quiero ver cuánto consumo de mi plan, para subir de plan antes de quedarme corto.

Criterios de aceptación:
- ComputeTenantUsage guarda clientes activos, marcas, usuarios y almacenamiento cada día
- Aviso al llegar a tenancy.usage.warning_percent
- Tras el plazo solo se impide crear por encima del límite (422 plan_limit_reached); nunca se borran ni bloquean datos

### 489 · Cancelación, exportación y cierre del proveedor (High)

Como proveedor, quiero cancelar y llevarme todos mis datos, para no quedar atado al sistema.

Criterios de aceptación:
- Cancelar al fin del periodo o por el operador con motivo
- Exportación completa con enlace de un solo uso por tenancy.offboarding.export_retention_days días
- Cierre con fecha de purga; la purga conserva comprobantes y hojas del Libro exportados

### 490 · Mi suscripción en el panel del proveedor (High)

Como proveedor, quiero ver y cambiar mi plan desde mi panel, para no escribir a ventas para cada cambio.

Criterios de aceptación:
- P-TEN-05 con plan, ciclo, estado, consumo, próxima factura y dominios
- Cambiar plan o ciclo, sumar bloques y cancelar con tenancy.tenant_subscription.update
- Aviso fijo en todo el panel en prueba, mora o suspensión con botón Pagar ahora

### 491 · Consola de proveedores del operador (High)

Como administrador del operador, quiero ver y operar todos los proveedores, para atender su ciclo de vida desde un solo lugar.

Criterios de aceptación:
- P-TEN-01 con filtros por estado, plan, prueba por vencer, sobre el límite y morosos
- P-TEN-02 con datos, plan, consumo de 30 días, dominios, facturas, eventos y migraciones
- Suspender, cerrar y exportar exigen MFA reciente

### 517 · Soporte de NubeConecta desde el panel del proveedor (High)

Como proveedor, quiero pedir ayuda a NubeConecta desde mi panel, para resolver problemas sin otra cuenta ni depender del correo.

Criterios de aceptación:
- P-TEN-06 abre, lista y muestra tickets con /admin/tenancy/my-support-tickets y los permisos tenancy.tenant_support_ticket.view y tenancy.tenant_support_ticket.create
- El ticket se crea en la organización operadora a nombre de tenant_accounts.operator_customer_id con tickets.tenant_account_id; facturación va al departamento billing y lo demás a support
- El proveedor solo ve sus propios tickets y nunca las notas internas; el ticket de otro proveedor responde 404
- Plan con priority_support usa tenancy.support.priority_sla_targets; los demás, helpdesk.sla.default_targets
- Con la cuenta suspendida abre y responde; cancelada solo responde los abiertos (crear → 423); al cerrarse la cuenta sus tickets abiertos se cierran
- La bandeja del operador muestra el proveedor y su plan y filtra por proveedor

## SaaS: planes, complementos y facturación al proveedor · `bloque-E Tenancy`

### 476 · Planes y complementos de NubeConecta (High)

Como administrador del operador, quiero definir planes con precio, límites y funciones y sus complementos, para publicarlos en la web sin tocar código.

Criterios de aceptación:
- CRUD de saas_plans y saas_addons con estados draft, active y retired
- Un solo plan destacado activo; el precio anual es el mensual por 12 menos los meses gratis
- Un plan retirado no se ofrece pero sus cuentas lo conservan

### 477 · Facturación del plan al proveedor (High)

Como finanzas del operador, quiero facturar el plan y los complementos con el mismo módulo de facturación, para no llevar cobros aparte.

Criterios de aceptación:
- Cada cuenta tiene cliente y servicio con suscripción en la organización operadora
- Plan y complementos son líneas de la factura del ciclo mensual o anual
- Cobro con tarjeta, cobranza y avisos son los de BIL

### 478 · Cambio de plan, ciclo y complementos (Medium)

Como proveedor, quiero subir o bajar de plan y sumar bloques, para pagar solo lo que uso.

Criterios de aceptación:
- Subir aplica al instante con prorrateo
- Bajar se programa al fin del periodo y se rechaza con 422 si el consumo no cabe
- Cada cambio deja el plan anterior en el historial

### 529 · Proyectos a medida como función que el operador concede (High)

Como operador de NubeConecta, quiero conceder el módulo de proyectos a medida a un proveedor concreto, con precio o sin costo, para habilitarlo solo a quienes hacen consultoría e implementación sin cambiar su plan.

Criterios de aceptación:
- Función custom_projects en saas_plans.features y complemento saas_addons.kind = feature con feature_code
- Funciones vigentes del proveedor = plan + complementos activos (RN-TEN-022); sin la función, el panel oculta el módulo y la API responde 403 feature_not_in_plan
- Al terminar el complemento, lo creado queda en solo lectura y exportable
- La concesión y el retiro quedan en la consola de proveedores y en auditoría

## Bandeja de soporte completa · `bloque-F Helpdesk`

### 435 · Bandeja de tickets con filtros y SLA visible (Highest)

Como soporte, quiero ver mis tickets con filtros por estado, prioridad, asignado, departamento, cliente y SLA y el tiempo restante, para atender primero lo urgente.

Criterios de aceptación:
- Tiempo restante de primera respuesta y solución
- Filtros guardados
- Tickets en riesgo resaltados

### 436 · Detalle del ticket con conversación y notas internas (Highest)

Como soporte, quiero ver la conversación con el cliente y escribir notas internas en el mismo hilo, para coordinarme sin que el cliente lo vea.

Criterios de aceptación:
- Las notas internas se distinguen y nunca llegan al portal ni al correo
- Solo el personal escribe notas internas
- Una nota no cambia el SLA

### 437 · Asignación y reasignación de tickets (High)

Como soporte, quiero asignar o reasignar un ticket con aviso al responsable, para que nadie quede sin atender.

Criterios de aceptación:
- La asignación queda en auditoría
- El nuevo responsable recibe aviso
- Asignación automática por reglas cuando corresponde

### 438 · Vinculación del ticket con servicios (High)

Como soporte, quiero vincular el ticket con los servicios, dominios, servidores o componentes del cliente, para ver el contexto técnico.

Criterios de aceptación:
- Solo elementos del mismo cliente
- La ficha del servicio lista sus tickets
- Se ve el impacto aguas abajo del componente

### 518 · Respuesta automática al recibir un ticket (Medium)

Como cliente, quiero una confirmación inmediata al enviar un ticket, para saber que llegó y cuándo me responderán.

Criterios de aceptación:
- Con helpdesk.auto_reply.enabled activo para la marca y el canal en helpdesk.auto_reply.channels, se agrega un mensaje público del sistema con la plantilla ticket.received y se envía por el canal de origen
- El mensaje incluye número, asunto, prioridad y vencimiento de la primera respuesta; fuera de horario indica cuándo se atenderá
- No cambia first_responded_at ni detiene el SLA; se envía una sola vez por ticket
- Nunca se envía a tickets creados por el personal desde el panel, por monitoreo ni desde correos automáticos
- Funciona también para los tickets de los proveedores en la organización operadora

## Help desk y base de conocimientos · `bloque-F Helpdesk`

### 84 · Tickets con tipos, estados y prioridades (Highest)

Como soporte, quiero registrar y dar seguimiento a cada solicitud, para no perder ningún caso.

Criterios de aceptación:
- Tipos y estados del prompt configurables
- Enlace a cliente, servicio, servidor, dominio o plataforma

### 85 · Tickets por correo (High)

Como cliente, quiero abrir y responder tickets por correo, para no depender del portal.

Criterios de aceptación:
- Un correo entrante crea o actualiza el ticket
- Los adjuntos se guardan
- Se evita el bucle de respuestas automáticas

### 86 · SLA con alertas (High)

Como jefe de soporte, quiero medir primera respuesta y resolución, para cumplir lo comprometido.

Criterios de aceptación:
- Política por prioridad, producto o contrato
- El reloj se pausa en esperando cliente
- Alertas antes y al incumplir

### 87 · Notas internas, respuestas predefinidas y adjuntos (High)

Como soporte, quiero colaborar sin que el cliente vea lo interno, para responder más rápido.

Criterios de aceptación:
- Las notas internas nunca llegan al portal ni al correo

### 88 · Asignación automática y escalamiento (Medium)

Como jefe de soporte, quiero que cada ticket entre al departamento correcto y se asigne solo, para equilibrar la carga y que nadie quede sin atender.

Criterios de aceptación:
- Cada usuario del personal tiene en su ficha los departamentos que atiende (users.helpdesk_departments), validados contra helpdesk.departments
- Un ticket sin departamento recibe el de su tipo según helpdesk.assignment.department_by_type
- Con helpdesk.assignment.mode en least_loaded se asigna a quien tiene menos tickets abiertos del departamento; en round_robin, por turnos; en manual, a nadie
- Sin personas disponibles el ticket queda sin asignar y se avisa a helpdesk.sla.alert_recipients; nunca se reasigna un ticket que ya tiene responsable
- La asignación automática queda en auditoría y avisa al responsable
- Escalamiento entre niveles 1, 2 y 3

### 89 · Convertir ticket en tarea (High)

Como soporte, quiero crear tareas desde un ticket, para coordinar el trabajo técnico.

Criterios de aceptación:
- La tarea queda enlazada al ticket
- Cerrar las tareas permite resolver el ticket

### 90 · Encuesta de satisfacción (Low)

Como gerencia, quiero medir la satisfacción al cerrar, para mejorar el servicio.

Criterios de aceptación:
- Se envía al resolver
- Resultados por técnico y por periodo

### 91 · Base de conocimientos (Medium)

Como soporte, quiero artículos internos y públicos, para resolver más rápido.

Criterios de aceptación:
- Categorías, versiones, permisos y búsqueda
- Los artículos públicos se muestran en el portal

## Monitoreo, incidentes y backups · `bloque-F Monitoring`

### 139 · Chequeos de disponibilidad, DNS y SSL (High)

Como administrador de infraestructura, quiero monitorear sitios, DNS y certificados, para enterarme antes que el cliente.

Criterios de aceptación:
- Solo sobre objetivos autorizados y registrados
- Historial de disponibilidad

### 140 · Registros de correo SPF, DKIM, DMARC y MX (Medium)

Como soporte, quiero verificar la configuración DNS de correo, para prevenir problemas de entrega.

Criterios de aceptación:
- Chequeo diario con resultado por registro

### 141 · Incidentes con clientes afectados (High)

Como jefe técnico, quiero registrar incidentes y saber a quién afectan, para comunicar a tiempo.

Criterios de aceptación:
- Deriva los servicios afectados desde las dependencias
- Notifica a los clientes afectados

### 142 · Mantenimientos programados (Medium)

Como jefe técnico, quiero programar y avisar mantenimientos, para reducir reclamos.

Criterios de aceptación:
- Visible en el portal y en el panel de estado

### 143 · Portal de estado público (Low)

Como cliente, quiero consultar el estado de los servicios, para saber si hay un incidente.

Criterios de aceptación:
- Por marca
- Sin datos internos

### 144 · Políticas y ejecuciones de backup (High)

Como administrador de infraestructura, quiero registrar política, última ejecución y resultado, para saber si puedo restaurar.

Criterios de aceptación:
- Frecuencia, retención, ubicación, cifrado, RPO y RTO
- Alerta por backup fallido o atrasado

### 145 · Pruebas de restauración (Medium)

Como administrador de infraestructura, quiero registrar pruebas con evidencia, para confiar en los backups.

Criterios de aceptación:
- Fecha, resultado, responsable y evidencia

## Respaldos y restauración ampliados · `bloque-F Monitoring`

### 365 · Solicitud de restauración desde el portal (High)

Como cliente, quiero pedir restaurar un sitio, una base de datos o un buzón a una fecha, para recuperar información sin llamar a soporte.

Criterios de aceptación:
- Solo servicios propios y tipos permitidos
- Confirmación de sobrescritura obligatoria
- Crea un ticket y no se ejecuta sin aprobación

### 366 · Aprobación y ejecución de restauraciones con evidencia (High)

Como soporte, quiero aprobar, ejecutar y cerrar una restauración con evidencia, para dejar constancia en el ticket del cliente.

Criterios de aceptación:
- Quien la registró por el cliente no la aprueba
- Por API si la herramienta lo permite; si no, tarea asistida
- Se completa solo con evidencia

### 367 · Integración con la herramienta de respaldos de cPanel (Medium)

Como soporte, quiero leer los respaldos reales de cada nodo cPanel, para saber qué puntos de restauración existen.

Criterios de aceptación:
- Un respaldo se registra una sola vez por id externo
- Respaldo fallido o atrasado alerta
- Solo lectura hasta habilitar la restauración por cuenta

### 368 · Informe de respaldos para el cliente (Medium)

Como cliente, quiero ver en mi panel el último respaldo exitoso y las restauraciones realizadas, para confiar en mis copias.

Criterios de aceptación:
- Sin nodo, herramienta, ubicación ni proveedor
- Se oculta si el ajuste lo apaga para el cliente
- Las restauraciones completadas aparecen el mismo día

### 369 · Plan de recuperación del sistema con prueba periódica (High)

Como administrador, quiero registrar las pruebas de recuperación del sistema desde AWS S3, para comprobar que podemos levantarlo en otro servidor.

Criterios de aceptación:
- Objetivos de pérdida de datos y tiempo de recuperación administrables
- Una prueba aprobada exige evidencia y medidas dentro de los objetivos
- Si vence la frecuencia sin prueba aprobada, se crea una tarea

### 527 · Respaldos en el almacenamiento de otro proveedor (High)

Como soporte, quiero enviar los respaldos de servidores y cuentas de hosting a un bucket de otro proveedor, para que un problema de un proveedor no se lleve servidor y copias juntos.

Criterios de aceptación:
- Política de respaldo con cuenta y bucket de destino y días de bloqueo de objetos no mayores que la retención
- Advierte si el destino es el mismo proveedor del servidor y si la duración mínima de cobro supera la retención (RN-MON-012)
- Con bloqueo, verifica que el bucket lo tenga activo por conector o con una tarea

### 546 · Ejecución automática de respaldos por la API del nodo (cPanel/JetBackup) (High)

Como soporte, quiero que el sistema lea y dispare los respaldos reales por la API de la herramienta del nodo (cPanel/JetBackup), para no registrarlos a mano.

Criterios de aceptación:
- El conector real (hoy stub CpanelBackupConnector) lee las copias existentes y las concilia en backup_runs de forma idempotente por (organización, cuenta, id externo)
- Dispara un respaldo bajo demanda cuando la capacidad trigger está disponible; si no, abre una tarea asistida
- Las credenciales salen de la Bóveda de la cuenta del proveedor, nunca de .env; con el driver en manual todo cae a tarea asistida

## SLA administrable · `bloque-F Helpdesk`

### 271 · SLA por prioridad, producto y contrato (High)

Como jefe de soporte, quiero administrar tiempos de respuesta y solución, para comprometer tiempos realistas.

Criterios de aceptación:
- Valores iniciales: crítica 1h/4h, alta 4h/1 día, media 8h/3 días, baja 1 día/5 días
- Sobrescribible por producto o contrato

### 272 · Horario de atención y feriados (High)

Como jefe de soporte, quiero definir el horario y los feriados de Perú, para que el SLA cuente solo tiempo hábil.

Criterios de aceptación:
- Horario por día de la semana
- Calendario de feriados editable
- Pausa en esperando cliente y esperando proveedor

### 273 · Alertas de SLA (High)

Como jefe de soporte, quiero recibir alertas al 75 % del tiempo y al incumplir, para actuar antes de fallar.

Criterios de aceptación:
- Destinatarios configurables

### 519 · Aviso inmediato de ticket crítico (High)

Como jefe de soporte, quiero enterarme en el momento en que entra un ticket crítico, para atenderlo antes de que se venza el SLA.

Criterios de aceptación:
- Con helpdesk.critical_alert.enabled activo, un ticket creado como crítico o que sube a crítico avisa al responsable, al departamento y a helpdesk.critical_alert.extra_recipients
- El aviso va por helpdesk.critical_alert.channels (correo y panel por defecto) con número, asunto, cliente o proveedor, soporte prioritario y vencimiento de la primera respuesta, con enlace al ticket
- Un aviso por cada paso a crítico; un reintento no lo duplica
- Vale también para los tickets de los proveedores en la organización operadora

## Tareas y operaciones · `bloque-F Work`

### 93 · Tareas con subtareas y listas de verificación (High)

Como técnico, quiero organizar mi trabajo, para no olvidar pasos.

Criterios de aceptación:
- Responsable, fecha límite, prioridad, dependencias, comentarios y evidencias

### 94 · Vistas Kanban, tabla y calendario (Medium)

Como jefe técnico, quiero ver el trabajo en distintos formatos, para planificar.

Criterios de aceptación:
- Estados configurables
- Arrastrar cambia el estado respetando permisos

### 95 · Registro de horas y bolsas de soporte (Medium)

Como técnico, quiero registrar horas por tarea, para facturar horas y controlar bolsas.

Criterios de aceptación:
- Horas facturables y no facturables
- Descuenta de la bolsa de soporte del cliente

### 96 · Tareas recurrentes y plantillas (Medium)

Como jefe técnico, quiero programar mantenimientos periódicos, para no depender de la memoria.

Criterios de aceptación:
- Plantillas para migración, actualización de Moodle, instalación de SSL y otras

### 97 · Aprobaciones (Medium)

Como gerencia, quiero aprobar tareas sensibles antes de ejecutarlas, para controlar cambios de riesgo.

Criterios de aceptación:
- La tarea no avanza sin aprobación
- Queda registrado quién aprobó

### 533 · Hitos del proyecto a medida con acta y factura por fase (High)

Como soporte y finanzas, quiero que cada fase aceptada sea un hito con su acta y su factura, para cobrar solo lo entregado y saber hasta cuándo corre el soporte.

Criterios de aceptación:
- Aceptar la propuesta crea el proyecto de trabajo con un hito por fase; un reintento no crea otro (RN-SAL-014)
- Fases condicionadas u opcionales se activan o descartan con motivo (RN-WRK-001)
- Aceptar exige el acta firmada y emite la factura de la fase una sola vez (RN-WRK-002 y RN-WRK-003)
- Soporte por fase y tras la salida en vivo; los tickets del cliente se marcan dentro o fuera de soporte (RN-WRK-004)

## Panel del cliente: accesos y acciones con interruptor · `bloque-G Portal`

### 232 · Acceso directo a cPanel (High)

Como cliente, quiero entrar a mi cPanel con un clic desde el panel, para crear buzones y gestionar mi hosting.

Criterios de aceptación:
- Sesión temporal generada por WHM
- No se muestra la contraseña
- El acceso queda registrado

### 233 · Interruptores de acciones del cliente (High)

Como administrador, quiero activar o desactivar acciones a nivel general y por cliente, para habilitarlas cuando lo decidamos.

Criterios de aceptación:
- Cambiar DNS y reiniciar servidor construidas y apagadas
- Activar queda en auditoría

### 234 · Reinicio de servidor con aprobación (Medium)

Como cliente, quiero solicitar el reinicio de mi servidor, para resolver una caída sin esperar a soporte.

Criterios de aceptación:
- Soporte aprueba y el sistema ejecuta por API
- Se notifica el resultado

## Portal del cliente · `bloque-G Portal`

### 108 · Acceso seguro al portal (Highest)

Como cliente, quiero entrar con MFA opcional y ver mis sesiones, para proteger mi cuenta.

Criterios de aceptación:
- Roles por organización
- Nunca muestra datos de otra organización

### 109 · Mis servicios, dominios y renovaciones (Highest)

Como cliente, quiero ver lo que tengo contratado y cuándo vence, para planificar mis pagos.

Criterios de aceptación:
- No muestra costos, márgenes, notas internas ni credenciales

### 110 · Facturas y registro de pagos (High)

Como cliente, quiero descargar facturas y reportar pagos, para estar al día.

Criterios de aceptación:
- Descarga PDF
- Adjunta comprobante de transferencia

### 111 · Tickets desde el portal (High)

Como cliente, quiero abrir y seguir tickets, para recibir soporte.

Criterios de aceptación:
- Adjuntos, respuestas y estado visibles

### 112 · Solicitudes de alta, ampliación y cancelación (Medium)

Como cliente, quiero pedir cambios en mis servicios, para no tener que escribir un correo.

Criterios de aceptación:
- Cada solicitud crea un ticket o una oportunidad

### 113 · Datos de facturación y contactos (Medium)

Como cliente administrador, quiero actualizar mis datos y usuarios, para mantener la información vigente.

Criterios de aceptación:
- Los cambios fiscales quedan auditados

## Conectores de hosting y dominios · `bloque-H Integrations`

### 115 · Marco de conectores con capacidades (Highest)

Como desarrollador, quiero un contrato común por tipo de proveedor, para agregar proveedores sin tocar el núcleo.

Criterios de aceptación:
- Cada conector declara sus capacidades
- Sin capacidad se crea una tarea manual asistida
- Cada sincronización queda en sync_runs

### 116 · Conector WHM/cPanel: sincronización (Highest)

Como administrador de infraestructura, quiero importar cuentas y consumo de cada reseller, para tener el inventario al día.

Criterios de aceptación:
- Importa cuentas, dominios y uso de disco
- Detecta cuentas no registradas
- No borra: marca lo no encontrado

### 117 · Conector WHM/cPanel: crear, suspender y reactivar (High)

Como soporte, quiero ejecutar acciones desde el sistema, para no entrar a cada panel.

Criterios de aceptación:
- Solo si la cuenta lo permite
- Suspender pide permiso y confirmación
- Un reintento no crea dos cuentas

### 118 · Conector Namecheap (High)

Como administrador, quiero sincronizar dominios y renovar, para automatizar renovaciones.

Criterios de aceptación:
- Lee vencimientos y estado
- Renueva tras pago validado con idempotencia

### 119 · Conector NameSilo (High)

Como administrador, quiero sincronizar dominios y renovar, para automatizar renovaciones.

Criterios de aceptación:
- Lee vencimientos y estado
- Renueva tras pago validado con idempotencia

### 120 · PoloDomains: verificación y procedimiento manual (High)

Como administrador, quiero un flujo asistido si no hay API, para no perder dominios de ese registrador.

Criterios de aceptación:
- Se documenta la disponibilidad real de API
- Sin API, la renovación crea una tarea con lista de verificación

### 121 · Conciliación de renovaciones de dominios (Medium)

Como finanzas, quiero cruzar lo cobrado con lo renovado, para detectar renovaciones sin cobrar.

Criterios de aceptación:
- Reporte de dominios renovados sin factura pagada y viceversa

### 547 · Sincronizar cuentas de hosting y servidores desde el proveedor (Medium)

Como soporte, quiero importar y conciliar las cuentas de hosting y los servidores directamente desde el proveedor, para que el inventario refleje la realidad sin captura manual.

Criterios de aceptación:
- ProviderIntegrationManager sincroniza hosting y servidores (hoy solo dominios), en solo lectura
- Antes de llamar al conector consulta capabilities(); si no soporta la operación, crea una tarea asistida
- La conciliación es idempotente por id externo y respeta el aislamiento por organización

## Conectores de servidores y cloud · `bloque-H Integrations`

### 123 · Conector Contabo (Medium)

Como administrador de infraestructura, quiero importar servidores, para evitar el registro manual.

Criterios de aceptación:
- Importa inventario y estado
- Solo lectura por defecto

### 124 · Conector DigitalOcean (Medium)

Como administrador de infraestructura, quiero importar droplets y costos, para evitar el registro manual.

Criterios de aceptación:
- Importa inventario, snapshots y facturación

### 125 · Conector AWS de solo lectura (High)

Como administrador de infraestructura, quiero descubrir recursos y costos por cuenta, para inventariar arquitecturas.

Criterios de aceptación:
- Usa un rol de solo lectura por cuenta
- Importa recursos por región
- Marca recursos sin cliente asignado

### 126 · Presupuestos cloud y alertas de sobrecosto (Medium)

Como finanzas, quiero definir presupuesto por proyecto, para evitar sorpresas.

Criterios de aceptación:
- Alerta al superar umbrales del presupuesto

### 522 · Venta de VPS con cualquier proveedor (Highest)

Como operación, quiero vender VPS y dedicados de cualquier proveedor desde el mismo catálogo, para no depender de Contabo ni programar cada venta a mano.

Criterios de aceptación:
- Contrato ServerProvisioner de docs/08 y adaptación del código actual de Contabo (VpsGateway, ContaboConnector, VpsProvisioner) a ese contrato, con credenciales de la bóveda y no de .env
- Ficha del plan con cuenta, región e imágenes del proveedor (provider_account_id, region_refs, image_refs, provider_billing) llenada con getProviderServerCatalog
- Reventa habilitada por cuenta con setProviderWriteAccess y tope mensual de compras; cuenta del cliente nunca compra (RN-INV-010 y RN-INV-011)
- Sin conector, sin reventa o con inventory.vps.auto_provisioning.enabled apagado, crea tarea y deja el pedido en manual_review (RN-INV-009)
- Clave de idempotencia en el servidor y búsqueda antes de reintentar; espera de IP con inventory.vps.ready_timeout_minutes (RN-INV-014)
- Baja de un plan por hora destruye el servidor y VerifyServerDestroyed alerta si sigue (RN-INV-013); SyncServerCatalogs alerta cambios de costo (RN-INV-015)
- Contabo es el primer proveedor (D-40)

### 523 · Conectores de venta de Hivelocity, Vultr, Hetzner, Akamai y DigitalOcean (Medium)

Como operación, quiero crear servidores por API en los proveedores de creación inmediata, para entregar VPS y dedicados sin pasos manuales.

Criterios de aceptación:
- Un conector ServerProvisioner por proveedor según las fichas 5, 41, 43, 44 y 45 de docs/08; DigitalOcean primero y los demás cuando un cliente lo pida (D-40)
- Límites de tasa de cada proveedor en el limitador de Redis
- Pruebas de contrato con respuestas grabadas; ninguna prueba llama a producción
- Los puntos NO VERIFICADO de cada ficha se confirman antes de habilitar la reventa en ese proveedor

### 524 · Conectores de OVHcloud por pedido y Proxmox VE propio (Low)

Como operación, quiero vender servidores de OVHcloud y de nuestro clúster Proxmox VE, para ofrecer más ubicaciones e infraestructura propia.

Criterios de aceptación:
- OVHcloud: pedido por carrito con pago automático, id del carrito y del pedido en provisioning_runs y espera de entrega con el triple de inventory.vps.ready_timeout_minutes (ficha 42)
- Proxmox VE: clon de plantilla con cloud-init, token con separación de privilegios y verificación TLS sin desactivar (ficha 46)
- Proxmox VE valida capacidad del nodo antes de clonar (RN-INV-007)
- Se construye cuando un cliente lo pida (D-40); mientras tanto, modo manual

### 525 · Venta de instancias en AWS, Azure y Google Cloud desde cuentas de reventa (High)

Como operación, quiero revender instancias de las tres nubes públicas, para atender a clientes que piden una de ellas.

Criterios de aceptación:
- Conectores aws_ec2, azure_vm y gcp_compute con credencial aparte de la de lectura (ficha 47)
- Solo en cuentas propias con resale_enabled; el resto del módulo Cloud sigue en solo lectura (RN-CLD-004)
- La política del proveedor solo permite eliminar instancias con la etiqueta del sistema
- AWS va primero (D-40); Azure y Google Cloud cuando un cliente lo pida

### 526 · Almacenamiento de objetos: inventario y reventa con cuota (High)

Como operación, quiero ver los buckets de los clientes y vender almacenamiento de objetos de Backblaze B2, Wasabi, Cloudflare R2, AWS S3 u otros, para cubrir archivos y respaldos de cualquier arquitectura.

Criterios de aceptación:
- ObjectStorageConnector según la ficha 48 de docs/08 y providers.type = storage
- Ficha del plan en storage_plan_specs con cuota, bloqueo de objetos, duración mínima y política de salida de datos
- El alta crea bucket y clave limitada a ese bucket; la clave va a la bóveda y al cliente por one_time_links (RN-INV-016)
- SyncStorageUsage alerta al cruzar inventory.storage.quota_alert_percent y avisa la duración mínima en la baja (RN-INV-017)
- AWS S3 primero (D-40); Backblaze B2, Wasabi, Cloudflare R2 y otros cuando un cliente lo pida

## Pagos en línea y facturación electrónica · `bloque-H Integrations`

### 128 · Pago con PayPal desde el portal (Highest)

Como cliente internacional, quiero pagar mi factura con PayPal, para pagar sin transferencia.

Criterios de aceptación:
- Crea la orden por el saldo de la factura
- El pago se valida con el webhook de captura
- Registra la comisión

### 129 · Webhooks de PayPal idempotentes (Highest)

Como desarrollador, quiero procesar cada evento una sola vez, para evitar pagos duplicados.

Criterios de aceptación:
- Valida la firma
- El mismo evento recibido varias veces registra un solo pago

### 130 · Reembolsos por PayPal (Medium)

Como finanzas, quiero reembolsar desde el sistema, para no entrar a PayPal.

Criterios de aceptación:
- Requiere autorización
- Actualiza pago y nota de crédito

### 131 · Emisión electrónica SUNAT (Highest)

Como facturación, quiero emitir facturas, boletas y notas electrónicas, para cumplir con SUNAT.

Criterios de aceptación:
- Envío en cola al proveedor autorizado
- Guarda XML, CDR y estado fiscal
- Un rechazo genera alerta y permite corregir y reenviar

### 132 · Arquitectura de pasarelas extensible (Medium)

Como desarrollador, quiero agregar una pasarela sin tocar la facturación, para sumar métodos de pago.

Criterios de aceptación:
- PaymentConnector con crear, capturar, reembolsar y conciliar
- La pasarela de tarjetas local y PayPal usan la misma interfaz

## Migración desde otros sistemas · `bloque-I Automation`

### 501 · Análisis y mapeo de una migración externa (High)

Como administrador, quiero subir el volcado o conectar la API de WHMCS, Blesta, BoxBilling, HostBill o Clientexec y ver qué hay, para preparar la migración sin sorpresas.

Criterios de aceptación:
- Crear migración con archivo hasta automation.external_migration.max_file_mb MB o credenciales en la bóveda
- El análisis cuenta registros por entidad y propone el mapeo
- Mapeo obligatorio de productos, estados y monedas

### 502 · Simulación de migración con reporte (High)

Como administrador, quiero simular la importación, para corregir errores antes de escribir datos.

Criterios de aceptación:
- La simulación no escribe en las tablas de destino
- Reporte descargable con errores por registro
- Errores bloqueantes impiden ejecutar

### 503 · Importación reanudable e idempotente (Highest)

Como administrador, quiero ejecutar la migración por lotes, para que un corte no duplique datos.

Criterios de aceptación:
- Lotes de automation.external_migration.batch_size registros
- Cada registro de origen se importa una sola vez
- No se importan contraseñas ni datos de tarjeta; los usuarios reciben invitación
- Las facturas importadas son historial y no se reemiten

### 504 · Paquete CSV de migración (Medium)

Como proveedor, quiero migrar desde cualquier sistema con plantillas CSV, para no depender de un conector.

Criterios de aceptación:
- Plantillas descargables por entidad
- Mismas validaciones, simulación e idempotencia que los demás orígenes

## Migración y puesta en marcha · `bloque-I Migration`

### 298 · Importación por lotes del resto de entidades (Highest)

Como administrador, quiero importar contactos, servicios, cuentas de hosting, servidores, cuentas cloud y costos desde CSV, para dejar el Excel sin volver a digitar.

Criterios de aceptación:
- Plantilla CSV por entidad
- Vista previa y validación fila por fila
- Reporte de errores descargable
- Reutiliza el asistente de importación de clientes

### 299 · Conciliación contra proveedores (High)

Como soporte, quiero comparar lo importado con cada proveedor, para detectar servicios, dominios o cuentas que faltan o sobran.

Criterios de aceptación:
- Totales por proveedor: dominios, cuentas de hosting, servidores, recursos cloud
- Lista de diferencias con acción sugerida

### 300 · Lista de verificación de puesta en marcha (High)

Como administrador, quiero ver qué falta para operar en producción, para no arrancar con ajustes vacíos.

Criterios de aceptación:
- Lista los ajustes con requires_definition sin valor
- Marcas, series, medios de pago, plantillas y SLA cargados
- Respaldo en AWS S3 probado con restauración
