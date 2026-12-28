<?php

declare(strict_types=1);

/*
| Configuración propia del hub (no de negocio: los ajustes de negocio viven en
| la tabla `settings`, docs/09). Todo lo que aquí aparece es técnico o es una
| decisión abierta que se deja configurable.
*/

return [
    // Retención máxima de exportaciones de datos personales cifradas.
    'privacy' => [
        'export_ttl_days' => (int) env('HUB_PRIVACY_EXPORT_TTL_DAYS', 7),
        // Disco de las exportaciones de datos personales (cifradas). 'local' sirve en un
        // solo host; en multi-host o para que sobrevivan a un rebuild, usar un disco
        // compartido (p. ej. 's3'). Lectura, escritura y purga deben usar el mismo.
        'exports_disk' => env('HUB_PRIVACY_EXPORTS_DISK', 'local'),
        // Solicitudes ARCO del titular (Ley 29733). Plazo de respuesta por defecto en
        // DÍAS HÁBILES y antelación de la alerta interna. CONFIRMAR con asesoría legal
        // el plazo exacto por tipo (acceso vs. rectificación/cancelación/oposición).
        'arco_response_days' => (int) env('HUB_PRIVACY_ARCO_RESPONSE_DAYS', 15),
        'arco_warn_days' => (int) env('HUB_PRIVACY_ARCO_WARN_DAYS', 3),
    ],

    // Carpeta de los seeds canónicos (roles.json, permissions.json, settings.json).
    'seeds_path' => env('HUB_SEEDS_PATH', base_path('../database/seeds')),

    // Organización operadora única (docs/00 §19). Si hay varias filas se usa esta.
    'organization' => [
        'id' => env('HUB_ORGANIZATION_ID'),
        // Solo se usan al crear la primera organización (seeder / hub:create-superadmin).
        'name' => env('HUB_ORGANIZATION_NAME', 'Hub'),
        'slug' => env('HUB_ORGANIZATION_SLUG', 'hub'),
    ],

    // Multitenancy Fase 2: dominio base para subdominios por inquilino. Si está
    // vacío, la resolución por host queda desactivada (hasta configurar DNS
    // wildcard + certificado). Host `<subdomain>.<base_domain>` → su organización.
    'tenancy' => [
        'base_domain' => env('HUB_TENANT_BASE_DOMAIN'),
        // Multitenancy Fase 2 / Tramo 4: servir el sitio comercial PUBLICADO del
        // inquilino en la raíz de su host (subdominio `<sub>.<base_domain>` o dominio
        // propio de la marca) en vez de redirigir al panel. Requiere DNS + TLS wildcard;
        // por eso queda apagado hasta que la infra esté lista. El panel sigue en /admin/.
        'serve_tenant_sites' => filter_var(env('HUB_SERVE_TENANT_SITES', false), FILTER_VALIDATE_BOOL),
    ],

    // Errores RFC 9457: base del URI `type` de cada problema.
    'problem_base_uri' => rtrim((string) env('HUB_PROBLEM_BASE_URI', 'https://hub.example/problems'), '/'),

    'idempotency' => [
        'ttl_hours' => (int) env('HUB_IDEMPOTENCY_TTL_HOURS', 24),
        'lock_seconds' => (int) env('HUB_IDEMPOTENCY_LOCK_SECONDS', 30),
    ],

    'auth' => [
        // Límite de intentos por IP en login y MFA (por minuto). El límite por cuenta
        // lo dan security.login_max_attempts / security.login_lockout_minutes.
        'ip_attempts_per_minute' => (int) env('HUB_LOGIN_IP_ATTEMPTS_PER_MINUTE', 20),
        'mfa_pending_minutes' => (int) env('HUB_MFA_PENDING_MINUTES', 10),
        'mfa_max_attempts' => (int) env('HUB_MFA_MAX_ATTEMPTS', 5),
        'totp_issuer' => env('HUB_TOTP_ISSUER', env('APP_NAME', 'Hub')),
        'recovery_codes' => 10,
        // Código de verificación enviado por correo (alternativa a la app de autenticación).
        'mfa_email_minutes' => (int) env('HUB_MFA_EMAIL_MINUTES', 10),
        'mfa_email_resend_seconds' => (int) env('HUB_MFA_EMAIL_RESEND_SECONDS', 45),
        // Enlaces de un solo uso del portal (invitación y olvidé mi contraseña).
        'invitation_hours' => (int) env('HUB_INVITATION_HOURS', 72),
        'password_reset_minutes' => (int) env('HUB_PASSWORD_RESET_MINUTES', 60),
        'forgot_per_minute_ip' => (int) env('HUB_FORGOT_PER_MINUTE_IP', 5),
        'forgot_per_hour_email' => (int) env('HUB_FORGOT_PER_HOUR_EMAIL', 3),
    ],

    // Portal del cliente: URL base de los enlaces de los correos ({url}/#/activar?token=...).
    'portal' => [
        'url' => env('HUB_PORTAL_URL', 'http://localhost:3001'),
        'brand' => env('HUB_PORTAL_BRAND', 'NubeConecta'),
    ],

    // Web comercial (landing Blade). Ajustes no secretos usados por las vistas públicas:
    // - alojamientoplus_url: sistema de ventas EXTERNO de infraestructura (hosting/VPS/dominios);
    //   la landing solo enlaza allí (CTAs de infra y 301 de las URLs viejas de producto).
    // - contact_email: correo mostrado en las páginas legales (privacidad/ARCO, términos, libro).
    //   CONFIRMAR el buzón real monitoreado antes del corte de producción.
    // - panel_url: destino del enlace "Entra a tu panel" tras verificar el registro.
    'commercial' => [
        'alojamientoplus_url' => env('COMMERCIAL_ALOJAMIENTOPLUS_URL', 'https://alojamientoplus.com'),
        'contact_email' => env('COMMERCIAL_CONTACT_EMAIL', 'soporte@nubeconecta.com'),
        'panel_url' => env('COMMERCIAL_PANEL_URL', 'https://panel.nubeconecta.com/admin/'),
        // Número de WhatsApp de atención (solo dígitos con código de país) para el botón flotante de la landing.
        'whatsapp' => env('COMMERCIAL_WHATSAPP', '51957269431'),
        // Analítica de la landing (solo web comercial; panel/portal nunca la cargan). Vacío = apagada.
        // Los scripts de terceros solo se cargan tras el consentimiento de cookies del visitante.
        'analytics' => [
            'ga4_id' => env('HUB_GA4_ID', ''),
            'meta_pixel_id' => env('HUB_META_PIXEL_ID', ''),
        ],
        // Tasa referencial S/ -> US$ usada SOLO para mostrar precios en dólares en la landing (no para facturar).
        'pen_usd_rate' => (float) env('COMMERCIAL_PEN_USD_RATE', 3.70),
    ],

    // Soporte: buzón de la empresa que recibe POR CORREO las entradas de clientes
    // (quejas, tickets nuevos y respuestas del cliente). Vacío = no se envían esos
    // avisos internos (el staff igual los ve en el feed del panel). "Por el momento"
    // es un único buzón global; a futuro podría resolverse por marca/inquilino.
    'support' => [
        'company_inbox' => env('HUB_COMPANY_INBOX'),
        // Correo entrante → ticket (webhook de Elastic Email). Elastic Email NO firma el
        // inbound: la única protección es un token secreto imposible de adivinar, que viaja
        // en la URL (?token=) o en la cabecera X-Inbound-Token. Deshabilitado por defecto.
        'inbound_mail' => [
            'enabled' => (bool) env('HUB_INBOUND_MAIL_ENABLED', false),
            'secret' => env('HUB_INBOUND_MAIL_SECRET'),
        ],
    ],

    'files' => [
        'disk' => env('FILES_DISK', 'local'),
        'max_bytes' => 10485760,
        'mime_whitelist' => ['image/jpeg', 'image/png', 'image/webp', 'application/pdf'],
        // Antivirus de subidas (CLAUDE.md regla 11: integración con alternativa manual).
        // Activo: cada archivo se sube como scan_status=pending y un job lo escanea por
        // ClamAV (protocolo INSTREAM); si da positivo queda 'infected', se borra el binario
        // y nunca se entrega. Desactivado (por defecto): los archivos quedan 'pending' como
        // hasta ahora y se sirven. ClamAV caído → el job reintenta; si agota, queda 'failed'
        // (se sigue sirviendo; solo 'infected' se bloquea). Credenciales/host desde el entorno.
        'scan' => [
            'enabled' => (bool) env('FILES_SCAN_ENABLED', false),
            'driver' => env('FILES_SCAN_DRIVER', 'clamav'),
            'host' => env('CLAMAV_HOST', 'clamav'),
            'port' => (int) env('CLAMAV_PORT', 3310),
            'timeout' => (int) env('CLAMAV_TIMEOUT', 30),
        ],
    ],

    // Logo del branding del portal. Disco donde se guarda la imagen subida en
    // «Acceso del portal». En desarrollo y por defecto es `public` (volumen de la
    // app, servido por la ruta pública de la app). En producción se pone `s3`
    // (Backblaze B2, bucket privado) con BRANDING_DISK=s3: la imagen se guarda en
    // el bucket y la sigue sirviendo la app (que la baja de B2 con las llaves).
    'branding' => [
        'disk' => env('BRANDING_DISK', 'public'),
    ],

    // Claves que nunca se guardan en before/after de la auditoría.
    'audit' => [
        'redact' => ['password', 'password_confirmation', 'current_password', 'new_password', 'password_hash', 'session_token_hash', 'preview_token', 'mfa_secret', 'token', 'code_hash', 'secret', 'recovery_codes'],
    ],
    // Bóveda mínima (docs/10 §1) hasta que exista VLT: clave AES-256-GCM fuera de la
    // base (base64 de 32 bytes). Vacía: se deriva de APP_KEY con HKDF (solo desarrollo).
    'vault' => [
        'key' => env('HUB_VAULT_KEY'),
        'key_version' => (int) env('HUB_VAULT_KEY_VERSION', 1),
    ],

    // Usuario de BD restringido (php artisan hub:db:app-user): rol LOGIN que hereda de hub_app.
    // La contraseña solo viene del entorno; nunca del repositorio.
    'database' => [
        'app_username' => env('HUB_DB_APP_USERNAME', 'hub_app_login'),
        'app_password' => env('HUB_DB_APP_PASSWORD'),
    ],

    // Rol admin del sistema (SystemAdminGuard): permisos que nunca puede perder para que la
    // organización no quede sin quien administre accesos. La doc no fija la lista: mínimo seguro.
    'identity' => [
        'admin_minimum_permissions' => [
            'identity.user.view', 'identity.user.update', 'identity.role.view', 'identity.role.update', 'identity.permission.view',
        ],
    ],

    // Llamadas salientes a URL de usuarios (SSRF): permitir destinos privados o no
    // resolubles solo tiene efecto en APP_ENV local/testing (App\Shared\Http\OutboundUrlGuard).
    'outbound' => [
        'allow_private_targets' => (bool) env('HUB_OUTBOUND_ALLOW_PRIVATE', false),
    ],

    // WebConnector (M-WCN): límite de la API del plugin por token (la doc no lo fija).
    'web_connector' => [
        'requests_per_minute' => (int) env('HUB_WP_REQUESTS_PER_MINUTE', 120),
        'embed' => [
            'cache_seconds' => 60,
            'max_origins' => 5,
            'requests_per_minute' => 120,
        ],
    ],

    // Disponibilidad de dominios con RDAP/WHOIS públicos (D-35, solución inicial).
    // `whois`: servidor fijo por extensión; el resto va por RDAP y, si no tiene, por el WHOIS que publica IANA.
    'domain_availability' => [
        'rdap_bootstrap_url' => 'https://data.iana.org/rdap/dns.json',
        // Para extensiones sin RDAP: IANA indica su servidor WHOIS. Vacío = no se consulta.
        'iana_whois' => env('HUB_IANA_WHOIS', 'whois.iana.org'),
        'whois' => [
            'pe' => 'whois.nic.pe',
            'com.pe' => 'whois.nic.pe',
            'org.pe' => 'whois.nic.pe',
            'net.pe' => 'whois.nic.pe',
            'gob.pe' => 'whois.nic.pe',
            'edu.pe' => 'whois.nic.pe',
            'nom.pe' => 'whois.nic.pe',
        ],
        'timeout_seconds' => 4,
        'requests_per_ip_per_10min' => (int) env('HUB_DOMAIN_CHECKS_PER_IP', 30),
        // Segundos de caché por resultado (0 = no se cachea; un fallo nunca se cachea).
        'cache_seconds' => ['available' => 60, 'registered' => 3600, 'unknown' => 0],
    ],

    // Temas por marca (M-BRD). Estructura de tokens propuesta por el código, no por
    // los documentos: colores por modo en tokens.colors.<modo>.<nombre> y pares
    // texto/fondo que se miden contra brands.theme.min_contrast_ratio. Revisar con diseño.
    'brands' => [
        'theme' => [
            'modes' => ['light', 'dark'],
            'contrast_pairs' => [
                ['text', 'background'],
                ['text_muted', 'background'],
                ['on_primary', 'primary'],
                ['on_secondary', 'secondary'],
                ['on_accent', 'accent'],
            ],
            // Pares obligatorios en cada modo para poder verificar el contraste.
            'required_pairs' => [['text', 'background']],
            'max_depth' => 5,
        ],
    ],

    // Services (M-SRV, franja MVP): con true, el aprovisionamiento manual activa los
    // servicios al aprobar el pedido (demostración); por defecto quedan `pending`.
    'services' => [
        'auto_activate' => (bool) env('HUB_SERVICES_AUTO_ACTIVATE', false),
    ],

    // Aprovisionamiento (Services). hosting.driver: 'manual' (el personal crea la
    // cuenta fuera del sistema) | 'whm' (crea la cuenta en WHM/cPanel por API).
    // El token de WHM solo vive en el entorno; nunca en logs ni auditoría.
    'provisioning' => [
        'hosting' => [
            'driver' => env('HUB_HOSTING_PROVISIONER', 'manual'),
            'whm' => [
                'host' => env('WHM_HOST'),
                'username' => env('WHM_USERNAME'),
                'token' => env('WHM_API_TOKEN'),
                'verify_tls' => env('WHM_VERIFY_TLS', true),
                'timeout' => (int) env('WHM_TIMEOUT', 20),
            ],
        ],
        // Crear una instancia en Contabo es una COMPRA REAL: por defecto 'manual' (sin llamadas a la API).
        'vps' => [
            'driver' => env('HUB_VPS_PROVISIONER', 'manual'), // 'manual' | 'contabo'
            'contabo' => [
                'client_id' => env('CONTABO_CLIENT_ID', ''),
                'client_secret' => env('CONTABO_CLIENT_SECRET', ''),
                'api_user' => env('CONTABO_API_USER', ''),
                'api_password' => env('CONTABO_API_PASSWORD', ''),
                'token_url' => env('CONTABO_TOKEN_URL', 'https://auth.contabo.com/auth/realms/contabo/protocol/openid-connect/token'),
                'api_url' => env('CONTABO_API_URL', 'https://api.contabo.com'),
                'default_region' => env('CONTABO_DEFAULT_REGION', 'EU'),
                'default_period' => (int) env('CONTABO_DEFAULT_PERIOD', 1), // meses; Contabo solo admite 1, 12 o 24
                'default_image' => env('CONTABO_DEFAULT_IMAGE', 'afecbb85-e2fc-46f0-9684-b46b1faf00bb'), // Ubuntu 22.04
                'default_user' => env('CONTABO_DEFAULT_USER', 'root'), // root | admin | administrator
                'verify_tls' => (bool) env('CONTABO_VERIFY_TLS', true),
                'timeout' => (int) env('CONTABO_TIMEOUT', 20),
            ],
            // DigitalOcean (historia 523, §29). El token NO va aquí: sale de la
            // Bóveda de la cuenta de la organización. Solo config no secreta +
            // predeterminados de creación (tamaño/imagen/región). Inerte por defecto.
            'digitalocean' => [
                'api_url' => env('DIGITALOCEAN_API_URL', 'https://api.digitalocean.com'),
                'default_region' => env('DIGITALOCEAN_DEFAULT_REGION', 'nyc3'),
                'default_image' => env('DIGITALOCEAN_DEFAULT_IMAGE', 'ubuntu-22-04-x64'),
                'default_size' => env('DIGITALOCEAN_DEFAULT_SIZE', 's-1vcpu-1gb'),
                'default_user' => env('DIGITALOCEAN_DEFAULT_USER', 'root'),
                'verify_tls' => (bool) env('DIGITALOCEAN_VERIFY_TLS', true),
                'timeout' => (int) env('DIGITALOCEAN_TIMEOUT', 20),
            ],
            // AWS EC2 (historia 525, §29). Las credenciales (access key) NO van
            // aquí: salen de la Bóveda de la cuenta de la organización (con su
            // región). Solo config no secreta + predeterminados de creación.
            // `endpoint` vacío = endpoint regional estándar. Inerte por defecto.
            'aws' => [
                'endpoint' => env('AWS_EC2_ENDPOINT', ''),
                'default_image' => env('AWS_EC2_DEFAULT_IMAGE', ''), // AMI id (por región)
                'default_size' => env('AWS_EC2_DEFAULT_SIZE', 't3.micro'),
                'default_user' => env('AWS_EC2_DEFAULT_USER', 'root'),
                'verify_tls' => (bool) env('AWS_EC2_VERIFY_TLS', true),
                'timeout' => (int) env('AWS_EC2_TIMEOUT', 20),
            ],
        ],
        // Almacenamiento de objetos S3-compatible (historia 526, §29). Las
        // credenciales y el endpoint NO van aquí: salen de la Bóveda de la cuenta
        // de la organización. Solo config no secreta. Inerte por defecto.
        'storage' => [
            // Horas de validez del enlace de un uso con que se entrega la clave del
            // bucket al cliente (RN-INV-016). Parámetro técnico de entrega segura.
            'key_link_ttl_hours' => (int) env('OBJECT_STORAGE_KEY_LINK_TTL_HOURS', 72),
            's3' => [
                'verify_tls' => (bool) env('OBJECT_STORAGE_VERIFY_TLS', true),
                'timeout' => (int) env('OBJECT_STORAGE_TIMEOUT', 20),
            ],
        ],
        // Respaldos automáticos (lectura por API de la herramienta del nodo). Driver
        // 'manual' por defecto (inocuo: nada se sincroniza aunque el job corra).
        // 'simulated' = sandbox determinista (dev/pruebas). 'live' = nodo real.
        'backup' => [
            'driver' => env('HUB_BACKUP_DRIVER', 'manual'), // 'manual' | 'simulated' | 'live'
            'simulate_points' => (int) env('HUB_BACKUP_SIMULATE_POINTS', 7),
            'verify_tls' => (bool) env('HUB_BACKUP_VERIFY_TLS', true),
            'timeout' => (int) env('HUB_BACKUP_TIMEOUT', 20),
            // Disparar respaldos reales (escritura en el nodo) solo cuando el operador
            // lo habilita expresamente. Apagado = el conector solo lee; disparar cae a
            // tarea asistida. Leer copias es seguro y no depende de esta bandera.
            'allow_trigger' => (bool) env('HUB_BACKUP_ALLOW_TRIGGER', false),
        ],
    ],

    // Registradores de dominio (M-DOM / docs/08 fichas 11-13). Aquí solo van
    // AJUSTES NO SECRETOS (sandbox, timeout): las credenciales (ApiKey de
    // Namecheap, key de NameSilo, …) salen de la Bóveda por `provider_account` en
    // el momento de la llamada y NUNCA de .env/config (docs/08 "Reglas comunes").
    // PoloDomains no tiene API pública confirmada: queda en modo manual.
    'registrars' => [
        // Nameservers por defecto del hosting (p. ej. los de AlojamientoPlus/WHM) que
        // se aplican al "apuntar" un dominio al registrador. NO son secretos.
        'default_nameservers' => array_values(array_filter(array_map(
            // Saneo defensivo: aceptar valores con esquema/ruta/puerto (p. ej. "http://ns1.x.com/")
            // y devolver siempre el hostname limpio.
            static function ($ns) {
                if (! is_string($ns)) {
                    return '';
                }
                $ns = strtolower(trim($ns));
                $ns = preg_replace('#^[a-z][a-z0-9+.-]*://#', '', $ns);
                $ns = preg_replace('#[/:].*$#', '', (string) $ns);

                return trim((string) $ns);
            },
            [env('REGISTRAR_DEFAULT_NS1'), env('REGISTRAR_DEFAULT_NS2')]
        ), static fn ($ns) => $ns !== '')),
        'namecheap' => [
            'sandbox' => (bool) env('NAMECHEAP_SANDBOX', true),
            'timeout' => (int) env('NAMECHEAP_TIMEOUT', 20),
        ],
        'namesilo' => [
            'sandbox' => (bool) env('NAMESILO_SANDBOX', true),
            'timeout' => (int) env('NAMESILO_TIMEOUT', 20),
        ],
    ],

    // Billing (M-BIL, franja MVP). auto_issue: emitir en el acto los borradores
    // generados (pedido aprobado y renovaciones); la doc lo deja a una "regla de
    // automatización" (D-xx pendiente). einvoice.driver: conector OSE/PSE
    // (D-01 sin decidir); 'fake' simula la aceptación con un CDR ficticio y no
    // funciona en producción.
    'billing' => [
        'auto_issue' => (bool) env('HUB_BILLING_AUTO_ISSUE', false),
        // Cobranza: la etapa `suspend_service` de la secuencia solo suspende el
        // servicio en vivo cuando este interruptor está activo (apagado por
        // defecto, porque la suspensión corta el servicio del cliente; la
        // decisión queda manual en Finanzas). Apagado, la etapa no se procesa ni
        // deja evento, para que al encenderlo la suspensión sí se dispare.
        'dunning' => [
            'auto_suspend' => (bool) env('HUB_BILLING_AUTO_SUSPEND', false),
        ],
        'einvoice' => [
            // Solo sin cuenta conectada y fuera de producción: 'fake' simula. El proveedor real sale de Servicios externos.
            'driver' => env('HUB_EINVOICE_DRIVER', 'fake'),
            'timeout_seconds' => (int) env('HUB_EINVOICE_TIMEOUT', 30),
        ],
        // Constancias de pago (vouchers y comprobantes adjuntos): disco privado,
        // tipos verificados por contenido y tamaño máximo en KB (docs/10 §Archivos).
        'proofs' => [
            'disk' => env('HUB_BILLING_PROOFS_DISK', 'local'),
            'max_kb' => (int) env('HUB_BILLING_PROOF_MAX_KB', 5120),
            'mimes' => ['pdf', 'jpg', 'jpeg', 'png', 'webp'],
        ],
        // Pasarela de tarjetas (D-18): Mercado Pago Checkout Pro. Desactivada (el
        // portal oculta el botón) mientras falten MP_ACCESS_TOKEN o MP_WEBHOOK_SECRET.
        // Las llaves solo viven en el entorno; nunca en logs ni auditoría.
        'card_gateway' => [
            'driver' => env('HUB_CARD_GATEWAY_DRIVER', 'mercadopago'),   // mercadopago | none
            'portal_url' => env('HUB_PORTAL_URL', 'http://localhost:3001'),  // back_urls de retorno (mismo portal que hub.portal.url)
            'checkout_expiry_minutes' => (int) env('HUB_CARD_CHECKOUT_EXPIRY_MINUTES', 60),
            'mercadopago' => [
                'access_token' => env('MP_ACCESS_TOKEN'),
                'public_key' => env('MP_PUBLIC_KEY'),
                'webhook_secret' => env('MP_WEBHOOK_SECRET'),
                'sandbox' => (bool) env('MP_SANDBOX', true),
                'currencies' => env('MP_CURRENCIES', 'PEN'),
                'notification_url' => env('MP_NOTIFICATION_URL'),   // vacío: APP_URL/api/v1/webhooks/mercadopago (solo https)
                'statement_descriptor' => env('MP_STATEMENT_DESCRIPTOR'),
                'webhook_tolerance_seconds' => (int) env('MP_WEBHOOK_TOLERANCE_SECONDS', 300),
                'base_url' => 'https://api.mercadopago.com',
                'timeout' => 15,
            ],
        ],
    ],
];
