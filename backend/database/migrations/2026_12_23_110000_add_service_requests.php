<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Solicitudes del cliente desde su área: cambio de plan y cancelación (RN-SRV-030 a RN-SRV-036).
 * Reproduce database/schema.sql, con acceso del runtime y seguridad de filas (T-45). Idempotente.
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
            CREATE TABLE IF NOT EXISTS service_requests (
                id                  uuid PRIMARY KEY DEFAULT gen_random_uuid(),
                organization_id     uuid NOT NULL REFERENCES organizations(id),
                service_id          uuid NOT NULL REFERENCES services(id),
                customer_id         uuid NOT NULL REFERENCES customers(id),
                type                text NOT NULL CHECK (type IN ('plan_change','cancellation')),
                status              text NOT NULL CHECK (status IN ('requested','pending_payment','scheduled','applying','needs_attention','completed','rejected','cancelled')),
                from_plan_id        uuid NULL REFERENCES plans(id),
                to_plan_id          uuid NULL REFERENCES plans(id),
                direction           text NULL CHECK (direction IN ('upgrade','downgrade')),
                currency            char(3) NULL CHECK (currency IN ('PEN','USD')),
                credit_minor        bigint NULL CHECK (credit_minor >= 0),       -- valor no usado del plan actual, sin IGV
                charge_minor        bigint NULL CHECK (charge_minor >= 0),       -- valor del plan nuevo por los días que quedan, sin IGV
                difference_minor    bigint NULL CHECK (difference_minor >= 0),   -- lo que se cobra, sin IGV; 0 al bajar de plan
                new_price_minor     bigint NULL CHECK (new_price_minor >= 0),    -- precio de renovación del plan nuevo
                effective_on        date NULL,                                   -- fecha en que se aplica
                invoice_id          uuid NULL REFERENCES invoices(id) ON DELETE SET NULL,   -- el borrador sin pagar se elimina
                task_id             uuid NULL REFERENCES tasks(id),
                reason              text NULL,                                   -- motivo que escribe el cliente
                resolution_note     text NULL,                                   -- respuesta visible para el cliente
                last_error          text NULL,                                   -- detalle interno; nunca sale al portal
                requested_by        uuid NULL REFERENCES users(id),
                reviewed_by         uuid NULL REFERENCES users(id),
                reviewed_at         timestamptz NULL,
                completed_at        timestamptz NULL,
                version         integer NOT NULL DEFAULT 1 CHECK (version >= 1),   -- concurrencia optimista: PATCH con versión vieja responde 409
                created_at timestamptz NOT NULL DEFAULT now(), updated_at timestamptz NOT NULL DEFAULT now(),
                created_by uuid NULL, updated_by uuid NULL,
                CHECK (type <> 'plan_change' OR (to_plan_id IS NOT NULL AND direction IS NOT NULL AND currency IS NOT NULL AND new_price_minor IS NOT NULL)),
                CHECK (status <> 'scheduled' OR effective_on IS NOT NULL),
                CHECK (status <> 'rejected' OR resolution_note IS NOT NULL),
                CHECK (status <> 'completed' OR completed_at IS NOT NULL)
            );
            -- una sola solicitud abierta por servicio: cambiar de plan y cancelar a la vez se contradicen
            CREATE UNIQUE INDEX IF NOT EXISTS service_requests_open_uq ON service_requests (service_id) WHERE status IN ('requested','pending_payment','scheduled','applying','needs_attention');
            CREATE INDEX IF NOT EXISTS service_requests_status_idx ON service_requests (organization_id, status, effective_on);
            CREATE INDEX IF NOT EXISTS service_requests_customer_idx ON service_requests (organization_id, customer_id, created_at DESC);
            COMMENT ON TABLE service_requests IS 'Solicitudes del cliente sobre un servicio contratado: cambio de plan y cancelación (RN-SRV-030 a RN-SRV-036).';

            ALTER TABLE service_requests ENABLE ROW LEVEL SECURITY;
            ALTER TABLE service_requests FORCE ROW LEVEL SECURITY;
            DROP POLICY IF EXISTS org_isolation ON service_requests;
            CREATE POLICY org_isolation ON service_requests
                USING (current_setting('app.rls_bypass', true) = 'on' OR organization_id = current_setting('app.current_organization', true)::uuid)
                WITH CHECK (current_setting('app.rls_bypass', true) = 'on' OR organization_id = current_setting('app.current_organization', true)::uuid);
            SQL);
        if ($db->selectOne("SELECT 1 FROM pg_roles WHERE rolname = 'hub_app'") !== null) {
            $db->unprepared('GRANT SELECT, INSERT, UPDATE, DELETE ON service_requests TO hub_app;');
        }
        // Permiso nuevo del cliente administrador. No se vuelve a sembrar el catálogo: eso borraría los roles que el dueño haya ajustado.
        $db->unprepared(<<<'SQL'
            INSERT INTO permissions (code, module, entity, action, description)
            SELECT 'portal.service_request.create', 'portal', 'service_request', 'create', 'Cambiar de plan, cancelar un servicio o anular esa solicitud desde el portal (cliente administrador)'
            WHERE EXISTS (SELECT 1 FROM permissions)
            ON CONFLICT (code) DO NOTHING;
            INSERT INTO role_permissions (organization_id, role_id, permission_id)
            SELECT r.organization_id, r.id, p.id FROM roles r CROSS JOIN permissions p
            WHERE r.code = 'customer_admin' AND p.code = 'portal.service_request.create'
            ON CONFLICT (role_id, permission_id) DO NOTHING;
            SQL);
    }

    public function down(): void
    {
        $db = DB::connection($this->getConnection());
        if ($db->getDriverName() === 'pgsql') {
            $db->unprepared("DELETE FROM role_permissions WHERE permission_id IN (SELECT id FROM permissions WHERE code = 'portal.service_request.create'); DELETE FROM permissions WHERE code = 'portal.service_request.create'; DROP TABLE IF EXISTS service_requests;");
        }
    }
};
