<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * M-TEN Fase 1 — capa de datos de NubeConecta como SaaS comercial.
 *
 * Añade `organizations.kind` (operator|tenant) y las 7 tablas nuevas del módulo
 * Tenancy del kit v1.7: saas_addons, tenant_accounts, tenant_addons,
 * tenant_signups, tenant_domains, tenant_usage_snapshots y
 * tenant_lifecycle_events (solo inserción). Extiende `saas_plans` con las
 * columnas que la API pública necesita para exponer los planes comerciales.
 *
 * El esquema canónico database/schema.sql refleja todo esto. Idempotente. Solo
 * PostgreSQL. DDL copiado fiel de HUB_NubeConecta_Kit_v1.7/database/schema.sql.
 */
return new class extends Migration
{
    public function up(): void
    {
        $db = DB::connection($this->getConnection());
        if ($db->getDriverName() !== 'pgsql') {
            return;
        }

        // 1) organizations.kind (operator|tenant). Se rellena desde is_operator
        //    ya existente: la operadora queda 'operator', el resto 'tenant'.
        $db->unprepared(<<<'SQL'
            ALTER TABLE organizations ADD COLUMN IF NOT EXISTS kind text NOT NULL DEFAULT 'tenant';
            SQL);
        if ($db->selectOne("SELECT 1 FROM pg_constraint WHERE conname = 'organizations_kind_check'") === null) {
            $db->unprepared("ALTER TABLE organizations ADD CONSTRAINT organizations_kind_check CHECK (kind IN ('operator','tenant'));");
        }
        $db->statement("UPDATE organizations SET kind = CASE WHEN is_operator THEN 'operator' ELSE 'tenant' END;");

        // 2) Extiende saas_plans con las columnas comerciales del kit que la API
        //    pública usa (se conservan las columnas previas y el enum de status).
        $db->unprepared(<<<'SQL'
            ALTER TABLE saas_plans ADD COLUMN IF NOT EXISTS audience            text NULL;
            ALTER TABLE saas_plans ADD COLUMN IF NOT EXISTS annual_free_months  integer NOT NULL DEFAULT 0 CHECK (annual_free_months >= 0 AND annual_free_months <= 12);
            ALTER TABLE saas_plans ADD COLUMN IF NOT EXISTS max_brands          integer NULL CHECK (max_brands IS NULL OR max_brands > 0);
            ALTER TABLE saas_plans ADD COLUMN IF NOT EXISTS features            jsonb NOT NULL DEFAULT '[]';
            ALTER TABLE saas_plans ADD COLUMN IF NOT EXISTS is_public           boolean NOT NULL DEFAULT false;
            ALTER TABLE saas_plans ADD COLUMN IF NOT EXISTS is_featured         boolean NOT NULL DEFAULT false;
            ALTER TABLE saas_plans ADD COLUMN IF NOT EXISTS sort_order          integer NOT NULL DEFAULT 0;
            SQL);

        // 3) Las 7 tablas nuevas del módulo (DDL fiel del kit v1.7).
        $db->unprepared(<<<'SQL'
            CREATE TABLE IF NOT EXISTS saas_addons (
                id                         uuid PRIMARY KEY DEFAULT gen_random_uuid(),
                organization_id            uuid NOT NULL REFERENCES organizations(id),
                code                       text NOT NULL CHECK (code ~ '^[a-z][a-z0-9_-]{1,40}$'),
                name                       text NOT NULL,
                kind                       text NOT NULL CHECK (kind IN ('extra_customers_block','extra_brand','extra_staff_user','assisted_migration','other')),
                unit_size                  integer NULL CHECK (unit_size > 0),
                price_minor                bigint NOT NULL CHECK (price_minor >= 0),
                currency                   char(3) NOT NULL DEFAULT 'USD' CHECK (currency IN ('PEN','USD')),
                billing_period             text NOT NULL CHECK (billing_period IN ('monthly','one_time')),
                max_quantity               integer NULL CHECK (max_quantity > 0),
                plan_codes                 text[] NOT NULL DEFAULT '{}',
                status                     text NOT NULL DEFAULT 'active' CHECK (status IN ('active','retired')),
                version         integer NOT NULL DEFAULT 1 CHECK (version >= 1),
                created_at timestamptz NOT NULL DEFAULT now(), updated_at timestamptz NOT NULL DEFAULT now(),
                created_by uuid NULL, updated_by uuid NULL,
                UNIQUE (organization_id, code),
                CHECK (kind <> 'extra_customers_block' OR unit_size IS NOT NULL)
            );

            CREATE TABLE IF NOT EXISTS tenant_accounts (
                id                         uuid PRIMARY KEY DEFAULT gen_random_uuid(),
                organization_id            uuid NOT NULL REFERENCES organizations(id),
                tenant_organization_id     uuid NOT NULL REFERENCES organizations(id),
                legal_name                 text NOT NULL,
                tax_id                     text NULL CHECK (tax_id ~ '^[0-9A-Z-]{6,20}$'),
                country                    char(2) NOT NULL DEFAULT 'PE' CHECK (country ~ '^[A-Z]{2}$'),
                contact_name               text NOT NULL,
                contact_email              text NOT NULL CHECK (contact_email ~ '^[^@\s]+@[^@\s]+\.[^@\s]+$'),
                contact_phone              text NULL,
                subdomain                  text NOT NULL CHECK (subdomain ~ '^[a-z0-9]([a-z0-9-]{1,28}[a-z0-9])$'),
                saas_plan_id               uuid NOT NULL REFERENCES saas_plans(id),
                billing_cycle              text NOT NULL DEFAULT 'monthly' CHECK (billing_cycle IN ('monthly','annual')),
                status                     text NOT NULL DEFAULT 'trial' CHECK (status IN ('trial','active','past_due','suspended','cancelled','closed')),
                trial_ends_at              timestamptz NULL,
                activated_at               timestamptz NULL,
                past_due_since             timestamptz NULL,
                suspended_at               timestamptz NULL,
                cancelled_at               timestamptz NULL,
                closed_at                  timestamptz NULL,
                cancellation_reason        text NULL,
                operator_customer_id       uuid NULL REFERENCES customers(id),
                operator_service_id        uuid NULL REFERENCES services(id),
                data_export_file_id        uuid NULL REFERENCES files(id),
                data_purge_after           date NULL,
                version         integer NOT NULL DEFAULT 1 CHECK (version >= 1),
                created_at timestamptz NOT NULL DEFAULT now(), updated_at timestamptz NOT NULL DEFAULT now(),
                created_by uuid NULL, updated_by uuid NULL,
                UNIQUE (organization_id, subdomain),
                UNIQUE (tenant_organization_id),
                CHECK (status <> 'trial' OR trial_ends_at IS NOT NULL),
                CHECK (status NOT IN ('active','past_due') OR activated_at IS NOT NULL),
                CHECK (status <> 'past_due' OR past_due_since IS NOT NULL),
                CHECK (status <> 'suspended' OR suspended_at IS NOT NULL),
                CHECK (status NOT IN ('cancelled','closed') OR cancelled_at IS NOT NULL),
                CHECK (status <> 'closed' OR (closed_at IS NOT NULL AND data_purge_after IS NOT NULL))
            );

            CREATE TABLE IF NOT EXISTS tenant_addons (
                id                         uuid PRIMARY KEY DEFAULT gen_random_uuid(),
                organization_id            uuid NOT NULL REFERENCES organizations(id),
                tenant_account_id          uuid NOT NULL REFERENCES tenant_accounts(id),
                saas_addon_id              uuid NOT NULL REFERENCES saas_addons(id),
                quantity                   integer NOT NULL DEFAULT 1 CHECK (quantity > 0),
                status                     text NOT NULL DEFAULT 'active' CHECK (status IN ('active','ended')),
                starts_at                  timestamptz NOT NULL DEFAULT now(),
                ends_at                    timestamptz NULL,
                version         integer NOT NULL DEFAULT 1 CHECK (version >= 1),
                created_at timestamptz NOT NULL DEFAULT now(), updated_at timestamptz NOT NULL DEFAULT now(),
                created_by uuid NULL, updated_by uuid NULL,
                CHECK (status <> 'ended' OR ends_at IS NOT NULL),
                CHECK (ends_at IS NULL OR ends_at >= starts_at)
            );

            CREATE TABLE IF NOT EXISTS tenant_signups (
                id                         uuid PRIMARY KEY DEFAULT gen_random_uuid(),
                organization_id            uuid NOT NULL REFERENCES organizations(id),
                source                     text NOT NULL DEFAULT 'website' CHECK (source IN ('website','sales')),
                contact_name               text NOT NULL,
                contact_email              text NOT NULL CHECK (contact_email ~ '^[^@\s]+@[^@\s]+\.[^@\s]+$'),
                contact_phone              text NOT NULL,
                company_name               text NOT NULL,
                customer_count_range       text NOT NULL CHECK (customer_count_range IN ('lt_100','from_100_to_500','from_500_to_2000','gt_2000')),
                country                    char(2) NOT NULL DEFAULT 'PE' CHECK (country ~ '^[A-Z]{2}$'),
                tax_id                     text NULL,
                subdomain                  text NOT NULL CHECK (subdomain ~ '^[a-z0-9]([a-z0-9-]{1,28}[a-z0-9])$'),
                saas_plan_id               uuid NULL REFERENCES saas_plans(id),
                billing_cycle              text NOT NULL DEFAULT 'monthly' CHECK (billing_cycle IN ('monthly','annual')),
                extra_customer_blocks      integer NOT NULL DEFAULT 0 CHECK (extra_customer_blocks >= 0),
                status                     text NOT NULL DEFAULT 'received' CHECK (status IN ('received','email_pending','provisioning','provisioned','rejected','duplicate')),
                email_verified_at          timestamptz NULL,
                tenant_account_id          uuid NULL REFERENCES tenant_accounts(id),
                rejection_reason           text NULL,
                legal_document_version_ids uuid[] NOT NULL DEFAULT '{}',
                utm                        jsonb NOT NULL DEFAULT '{}',
                ip_hash                    char(64) NULL,
                idempotency_key            text NOT NULL,
                version         integer NOT NULL DEFAULT 1 CHECK (version >= 1),
                created_at timestamptz NOT NULL DEFAULT now(), updated_at timestamptz NOT NULL DEFAULT now(),
                created_by uuid NULL, updated_by uuid NULL,
                UNIQUE (organization_id, idempotency_key),
                CHECK (status <> 'provisioned' OR tenant_account_id IS NOT NULL),
                CHECK (status <> 'rejected' OR rejection_reason IS NOT NULL)
            );

            CREATE TABLE IF NOT EXISTS tenant_domains (
                id                         uuid PRIMARY KEY DEFAULT gen_random_uuid(),
                organization_id            uuid NOT NULL REFERENCES organizations(id),
                tenant_account_id          uuid NOT NULL REFERENCES tenant_accounts(id),
                hostname                   text NOT NULL CHECK (hostname ~ '^[a-z0-9]([a-z0-9-]{0,61}[a-z0-9])?(\.[a-z0-9]([a-z0-9-]{0,61}[a-z0-9])?)+$'),
                kind                       text NOT NULL CHECK (kind IN ('platform_subdomain','custom_portal','custom_panel')),
                status                     text NOT NULL DEFAULT 'pending_dns' CHECK (status IN ('pending_dns','verifying','active','failed','removed')),
                verification_token         text NOT NULL,
                dns_target                 text NOT NULL,
                verified_at                timestamptz NULL,
                last_checked_at            timestamptz NULL,
                ssl_status                 text NOT NULL DEFAULT 'pending' CHECK (ssl_status IN ('pending','issued','failed')),
                ssl_expires_at             timestamptz NULL,
                failure_reason             text NULL,
                version         integer NOT NULL DEFAULT 1 CHECK (version >= 1),
                created_at timestamptz NOT NULL DEFAULT now(), updated_at timestamptz NOT NULL DEFAULT now(),
                created_by uuid NULL, updated_by uuid NULL,
                CHECK (status <> 'active' OR (verified_at IS NOT NULL AND ssl_status = 'issued')),
                CHECK (status <> 'failed' OR failure_reason IS NOT NULL)
            );

            CREATE TABLE IF NOT EXISTS tenant_usage_snapshots (
                id                         uuid PRIMARY KEY DEFAULT gen_random_uuid(),
                organization_id            uuid NOT NULL REFERENCES organizations(id),
                tenant_account_id          uuid NOT NULL REFERENCES tenant_accounts(id),
                snapshot_date              date NOT NULL,
                active_customers           integer NOT NULL CHECK (active_customers >= 0),
                brands                     integer NOT NULL CHECK (brands >= 0),
                staff_users                integer NOT NULL CHECK (staff_users >= 0),
                storage_mb                 integer NOT NULL DEFAULT 0 CHECK (storage_mb >= 0),
                over_limit                 boolean NOT NULL DEFAULT false,
                version         integer NOT NULL DEFAULT 1 CHECK (version >= 1),
                created_at timestamptz NOT NULL DEFAULT now(), updated_at timestamptz NOT NULL DEFAULT now(),
                created_by uuid NULL, updated_by uuid NULL,
                UNIQUE (organization_id, tenant_account_id, snapshot_date)
            );

            CREATE TABLE IF NOT EXISTS tenant_lifecycle_events (
                id                         uuid PRIMARY KEY DEFAULT gen_random_uuid(),
                organization_id            uuid NOT NULL REFERENCES organizations(id),
                tenant_account_id          uuid NOT NULL REFERENCES tenant_accounts(id),
                from_status                text NULL CHECK (from_status IN ('trial','active','past_due','suspended','cancelled','closed')),
                to_status                  text NOT NULL CHECK (to_status IN ('trial','active','past_due','suspended','cancelled','closed')),
                reason                     text NULL,
                actor_type                 text NOT NULL CHECK (actor_type IN ('system','staff','tenant')),
                created_at timestamptz NOT NULL DEFAULT now(),
                created_by uuid NULL
            );
            SQL);

        // 4) Guarda de coherencia de organización en tenant_accounts.
        $db->unprepared(<<<'SQL'
            CREATE OR REPLACE FUNCTION hub_tenant_accounts_guard() RETURNS trigger LANGUAGE plpgsql AS $fn$
            BEGIN
                IF (SELECT kind FROM organizations WHERE id = NEW.organization_id) <> 'operator' THEN
                    RAISE EXCEPTION 'tenant_accounts.organization_id debe ser la organizacion operadora';
                END IF;
                IF (SELECT kind FROM organizations WHERE id = NEW.tenant_organization_id) <> 'tenant' THEN
                    RAISE EXCEPTION 'tenant_accounts.tenant_organization_id debe ser una organizacion inquilina';
                END IF;
                RETURN NEW;
            END;
            $fn$;
            SQL);
        if ($db->selectOne("SELECT 1 FROM pg_trigger WHERE tgname = 'tenant_accounts_guard'") === null) {
            $db->unprepared(<<<'SQL'
                CREATE TRIGGER tenant_accounts_guard BEFORE INSERT OR UPDATE OF organization_id, tenant_organization_id ON tenant_accounts
                    FOR EACH ROW EXECUTE FUNCTION hub_tenant_accounts_guard();
                SQL);
        }

        // 5) Índices.
        $db->unprepared(<<<'SQL'
            CREATE INDEX IF NOT EXISTS tenant_accounts_org_status_trial_idx ON tenant_accounts (organization_id, status, trial_ends_at);
            CREATE INDEX IF NOT EXISTS tenant_signups_org_status_created_idx ON tenant_signups (organization_id, status, created_at DESC);
            CREATE INDEX IF NOT EXISTS tenant_signups_org_email_idx ON tenant_signups (organization_id, lower(contact_email));
            CREATE UNIQUE INDEX IF NOT EXISTS tenant_domains_hostname_live ON tenant_domains (hostname) WHERE status <> 'removed';
            CREATE INDEX IF NOT EXISTS tenant_lifecycle_events_org_acct_created_idx ON tenant_lifecycle_events (organization_id, tenant_account_id, created_at DESC);
            SQL);

        // 6) GRANT al rol de aplicación (solo si existe; en desarrollo se usa hub_owner).
        if ($db->selectOne("SELECT 1 FROM pg_roles WHERE rolname = 'hub_app'") !== null) {
            foreach (['saas_addons', 'tenant_accounts', 'tenant_addons', 'tenant_signups', 'tenant_domains', 'tenant_usage_snapshots'] as $t) {
                $db->unprepared("GRANT SELECT, INSERT, UPDATE, DELETE ON {$t} TO hub_app;");
            }
            // tenant_lifecycle_events: solo inserción y lectura.
            $db->unprepared('GRANT SELECT, INSERT ON tenant_lifecycle_events TO hub_app;');
        }
    }

    public function down(): void
    {
        $db = DB::connection($this->getConnection());
        if ($db->getDriverName() !== 'pgsql') {
            return;
        }
        $db->unprepared(<<<'SQL'
            DROP TABLE IF EXISTS tenant_lifecycle_events;
            DROP TABLE IF EXISTS tenant_usage_snapshots;
            DROP TABLE IF EXISTS tenant_domains;
            DROP TABLE IF EXISTS tenant_signups;
            DROP TABLE IF EXISTS tenant_addons;
            DROP TABLE IF EXISTS tenant_accounts;
            DROP TABLE IF EXISTS saas_addons;
            DROP FUNCTION IF EXISTS hub_tenant_accounts_guard();
            ALTER TABLE saas_plans DROP COLUMN IF EXISTS sort_order;
            ALTER TABLE saas_plans DROP COLUMN IF EXISTS is_featured;
            ALTER TABLE saas_plans DROP COLUMN IF EXISTS is_public;
            ALTER TABLE saas_plans DROP COLUMN IF EXISTS features;
            ALTER TABLE saas_plans DROP COLUMN IF EXISTS max_brands;
            ALTER TABLE saas_plans DROP COLUMN IF EXISTS annual_free_months;
            ALTER TABLE saas_plans DROP COLUMN IF EXISTS audience;
            ALTER TABLE organizations DROP CONSTRAINT IF EXISTS organizations_kind_check;
            ALTER TABLE organizations DROP COLUMN IF EXISTS kind;
            SQL);
    }
};
