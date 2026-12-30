<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Carrito de la compra en línea (módulo Orders, historias 346/347; §24 docs/00):
 * - carts              (ORD): carrito anónimo hasta el inicio de sesión; marca de origen,
 *                             cupón, totales en PEN o USD y estado.
 * - cart_items         (ORD): líneas (plan y ciclo, y el dominio a registrar/transferir/propio).
 * - checkout_sessions  (ORD): compra confirmada por un cliente con sesión; total congelado,
 *                             términos, verificación de correo y captcha, pago y pedido único.
 *
 * Reproduce database/schema.sql tal cual. Idempotente (IF NOT EXISTS): en una base
 * nueva ya las creó el esquema canónico; en una base previa (prod) las añade aquí.
 *
 * Aislamiento por organización a nivel de aplicación (scope global BelongsToOrganization),
 * en paridad con el resto de tablas de prod. La seguridad de filas (RLS, T-45) no se
 * habilita aquí (decisión go/no-go pendiente); se activará de forma uniforme cuando se decida.
 */
return new class extends Migration
{
    public function up(): void
    {
        $db = DB::connection($this->getConnection());
        if ($db->getDriverName() !== 'pgsql') {
            return;
        }

        $db->unprepared(<<<'SQL'
            CREATE TABLE IF NOT EXISTS carts (
                id                    uuid PRIMARY KEY DEFAULT gen_random_uuid(),
                organization_id       uuid NOT NULL REFERENCES organizations(id),
                brand_id              uuid NOT NULL REFERENCES brands(id),     -- marca de origen (web donde se armó el carrito)
                wp_site_id            uuid NULL REFERENCES wp_sites(id),        -- sitio WordPress donde se pulsó "Contratar"
                token_hash            char(64) NOT NULL UNIQUE,                -- sha256 del token del carrito (cookie); el token no se guarda
                customer_id           uuid NULL REFERENCES customers(id),      -- al iniciar sesión
                user_id               uuid NULL REFERENCES users(id),
                currency              char(3) NOT NULL CHECK (currency IN ('PEN','USD')),
                status                text NOT NULL DEFAULT 'open' CHECK (status IN ('open','abandoned','converted','expired')),
                coupon_id             uuid NULL REFERENCES coupons(id),
                subtotal_minor        bigint NOT NULL DEFAULT 0 CHECK (subtotal_minor >= 0),
                discount_minor        bigint NOT NULL DEFAULT 0 CHECK (discount_minor >= 0),
                tax_minor             bigint NOT NULL DEFAULT 0 CHECK (tax_minor >= 0),
                total_minor           bigint NOT NULL DEFAULT 0 CHECK (total_minor >= 0),
                contact_email         text NULL,                               -- solo para el aviso de carrito abandonado, con consentimiento
                attribution           jsonb NOT NULL DEFAULT '{}',             -- página de origen, campaña, UTM
                last_activity_at      timestamptz NOT NULL DEFAULT now(),
                abandoned_at          timestamptz NULL,
                abandoned_notice_sent_at timestamptz NULL,
                expires_at            timestamptz NOT NULL,
                converted_at          timestamptz NULL,
                version         integer NOT NULL DEFAULT 1 CHECK (version >= 1),   -- concurrencia optimista: PATCH con versión vieja responde 409
                created_at timestamptz NOT NULL DEFAULT now(), updated_at timestamptz NOT NULL DEFAULT now(),
                created_by uuid NULL, updated_by uuid NULL,
                CHECK (total_minor = subtotal_minor - discount_minor + tax_minor),
                CHECK (status <> 'abandoned' OR abandoned_at IS NOT NULL),
                CHECK (status <> 'converted' OR (converted_at IS NOT NULL AND customer_id IS NOT NULL)),
                CHECK (abandoned_notice_sent_at IS NULL OR contact_email IS NOT NULL)
            );
            CREATE INDEX IF NOT EXISTS carts_org_status_activity_idx ON carts (organization_id, status, last_activity_at) WHERE status IN ('open','abandoned');
            CREATE INDEX IF NOT EXISTS carts_org_customer_idx ON carts (organization_id, customer_id);
            COMMENT ON TABLE carts IS 'Carrito de la compra en línea: marca de origen, cupón, totales en PEN o USD y estado (abierto, abandonado, convertido, vencido). Anónimo hasta que el cliente inicia sesión.';

            CREATE TABLE IF NOT EXISTS cart_items (
                id               uuid PRIMARY KEY DEFAULT gen_random_uuid(),
                organization_id  uuid NOT NULL REFERENCES organizations(id),
                cart_id          uuid NOT NULL REFERENCES carts(id),
                product_id       uuid NOT NULL REFERENCES products(id),     -- solo productos con sellable_online
                plan_id          uuid NULL REFERENCES plans(id),            -- plan y ciclo elegidos
                parent_item_id   uuid NULL REFERENCES cart_items(id),       -- dominio, SSL o correo ligado al hosting
                quantity         numeric(12,3) NOT NULL DEFAULT 1 CHECK (quantity > 0),
                unit_price_minor bigint NOT NULL CHECK (unit_price_minor >= 0),   -- precio vigente de plan_prices o domain_tld_prices
                currency         char(3) NOT NULL CHECK (currency IN ('PEN','USD')),
                domain_name      text NULL,
                domain_action    text NULL CHECK (domain_action IN ('register','transfer','existing')),
                availability_checked_at timestamptz NULL,                   -- consulta al registrador en el momento de agregar
                config           jsonb NOT NULL DEFAULT '{}',
                version         integer NOT NULL DEFAULT 1 CHECK (version >= 1),   -- concurrencia optimista: PATCH con versión vieja responde 409
                created_at timestamptz NOT NULL DEFAULT now(), updated_at timestamptz NOT NULL DEFAULT now(),
                created_by uuid NULL, updated_by uuid NULL,
                CHECK ((domain_action IS NULL) = (domain_name IS NULL)),
                CHECK (domain_action <> 'register' OR availability_checked_at IS NOT NULL)
            );
            CREATE INDEX IF NOT EXISTS cart_items_org_cart_idx ON cart_items (organization_id, cart_id);
            COMMENT ON TABLE cart_items IS 'Líneas del carrito: plan y ciclo, y el dominio a registrar (con consulta de disponibilidad), transferir o propio.';

            CREATE TABLE IF NOT EXISTS checkout_sessions (
                id                  uuid PRIMARY KEY DEFAULT gen_random_uuid(),
                organization_id     uuid NOT NULL REFERENCES organizations(id),
                cart_id             uuid NOT NULL REFERENCES carts(id),
                customer_id         uuid NOT NULL REFERENCES customers(id),
                user_id             uuid NULL REFERENCES users(id),           -- con sesión de portal; NULL en compra de invitado (el usuario y sus credenciales nacen al pagar)
                brand_id            uuid NOT NULL REFERENCES brands(id),     -- marca de origen: pasa al pedido y a la factura
                idempotency_key     text NOT NULL,
                status              text NOT NULL DEFAULT 'open' CHECK (status IN ('open','manual_review','awaiting_payment','awaiting_validation','paid','completed','expired','cancelled')),
                currency            char(3) NOT NULL CHECK (currency IN ('PEN','USD')),
                total_minor         bigint NOT NULL CHECK (total_minor > 0),  -- total congelado al confirmar
                snapshot            jsonb NOT NULL,                           -- líneas, precios, cupón e impuestos al confirmar
                terms_contract_id   uuid NULL REFERENCES contracts(id),       -- términos aceptados (contracts.kind = terms)
                terms_accepted_at   timestamptz NOT NULL,
                email_verified_at   timestamptz NULL,
                email_verification_code_hash text NULL,                       -- compra de invitado: código enviado al correo (hash), su vencimiento y envío
                email_verification_expires_at timestamptz NULL,
                email_verification_sent_at    timestamptz NULL,
                captcha_verified_at timestamptz NOT NULL,
                risk_flags          jsonb NOT NULL DEFAULT '[]',             -- motivos de revisión manual detectados
                review_reason       text NULL,
                reviewed_by         uuid NULL REFERENCES users(id),
                reviewed_at         timestamptz NULL,
                payment_method_id   uuid NULL REFERENCES payment_methods(id),
                payment_id          uuid NULL REFERENCES payments(id),
                order_id            uuid NULL REFERENCES orders(id),
                ip_hash             char(64) NULL,
                expires_at          timestamptz NOT NULL,
                paid_at             timestamptz NULL,
                completed_at        timestamptz NULL,
                version         integer NOT NULL DEFAULT 1 CHECK (version >= 1),   -- concurrencia optimista: PATCH con versión vieja responde 409
                created_at timestamptz NOT NULL DEFAULT now(), updated_at timestamptz NOT NULL DEFAULT now(),
                created_by uuid NULL, updated_by uuid NULL,
                UNIQUE (organization_id, idempotency_key),
                UNIQUE (organization_id, order_id),
                CHECK (status NOT IN ('awaiting_payment','awaiting_validation','paid','completed') OR email_verified_at IS NOT NULL),
                CHECK (status <> 'manual_review' OR review_reason IS NOT NULL),
                CHECK (status NOT IN ('paid','completed') OR (payment_id IS NOT NULL AND paid_at IS NOT NULL)),
                CHECK (status <> 'completed' OR (order_id IS NOT NULL AND completed_at IS NOT NULL))
            );
            CREATE UNIQUE INDEX IF NOT EXISTS checkout_sessions_one_active_per_cart ON checkout_sessions (cart_id)
                WHERE status IN ('open','manual_review','awaiting_payment','awaiting_validation','paid');
            CREATE INDEX IF NOT EXISTS checkout_sessions_org_status_idx ON checkout_sessions (organization_id, status, created_at DESC);
            CREATE INDEX IF NOT EXISTS checkout_sessions_org_customer_idx ON checkout_sessions (organization_id, customer_id, created_at DESC);
            COMMENT ON TABLE checkout_sessions IS 'Compra en línea confirmada por un cliente con sesión: total congelado, términos, verificación de correo y captcha, revisión manual de compras atípicas, pago y el único pedido que genera.';
            SQL);

        // En una base previa (prod) checkout_sessions YA existía sin la compra de invitado:
        // el CREATE TABLE IF NOT EXISTS de arriba no la altera. Añade aquí, idempotente y en
        // paridad con database/schema.sql, lo que el invitado necesita: user_id NULL (el usuario
        // y sus credenciales nacen al pagar) y las columnas del código de verificación de correo.
        // En una base nueva el esquema canónico ya las trae, así que estos ALTER son no-ops.
        $db->unprepared(<<<'SQL'
            ALTER TABLE checkout_sessions ALTER COLUMN user_id DROP NOT NULL;
            ALTER TABLE checkout_sessions ADD COLUMN IF NOT EXISTS email_verification_code_hash text NULL;
            ALTER TABLE checkout_sessions ADD COLUMN IF NOT EXISTS email_verification_expires_at timestamptz NULL;
            ALTER TABLE checkout_sessions ADD COLUMN IF NOT EXISTS email_verification_sent_at timestamptz NULL;
            SQL);

        // El runtime (hub_app_login, miembro de hub_app) necesita acceso a las tablas nuevas.
        if ($db->selectOne("SELECT 1 FROM pg_roles WHERE rolname = 'hub_app'") !== null) {
            $db->unprepared('GRANT SELECT, INSERT, UPDATE, DELETE ON carts, cart_items, checkout_sessions TO hub_app;');
        }
    }

    public function down(): void
    {
        $db = DB::connection($this->getConnection());
        if ($db->getDriverName() !== 'pgsql') {
            return;
        }
        // Orden inverso de dependencias. legal_acceptances referencia checkout_sessions;
        // en un rollback de desarrollo con esa tabla presente, suéltela antes a mano.
        $db->unprepared('DROP TABLE IF EXISTS checkout_sessions; DROP TABLE IF EXISTS cart_items; DROP TABLE IF EXISTS carts;');
    }
};
