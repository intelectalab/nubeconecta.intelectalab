<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Convergencia W0: crea la cuenta canónica (tenant_accounts) para los inquilinos
 * que ya existían antes de que el alta la creara (los creados por el operador por la
 * ruta manual). Sin cuenta, su "Mi suscripción" daba 404 y los lectores (PlanLimits,
 * TenantResource) no veían su plan/estado reales. Deriva los datos del espejo
 * organizations.saas_* y de su primer administrador. Idempotente (solo inquilinos sin
 * cuenta). Solo PostgreSQL. No borra ni toca las columnas saas_* (quedan como espejo).
 */
return new class extends Migration
{
    public function up(): void
    {
        $db = DB::connection($this->getConnection());
        if ($db->getDriverName() !== 'pgsql') {
            return;
        }

        $operatorId = $db->table('organizations')->where('kind', 'operator')->orderBy('created_at')->value('id')
            ?? $db->table('organizations')->where('is_operator', true)->orderBy('created_at')->value('id');
        if ($operatorId === null) {
            return;
        }

        $defaultPlanId = $db->table('saas_plans')->where('organization_id', $operatorId)
            ->where('status', 'active')->whereNull('deleted_at')->orderBy('created_at')->value('id');

        $tenants = $db->table('organizations')
            ->where('kind', 'tenant')->where('is_operator', false)->whereNull('deleted_at')
            ->whereNotExists(function ($q) {
                $q->select(DB::raw(1))->from('tenant_accounts')
                    ->whereColumn('tenant_accounts.tenant_organization_id', 'organizations.id');
            })
            ->get(['id', 'name', 'slug', 'subdomain', 'country', 'saas_plan_id', 'saas_status']);

        foreach ($tenants as $t) {
            $planId = $t->saas_plan_id ?? $defaultPlanId;
            if ($planId === null) {
                continue;   // sin plan no se puede crear la cuenta (columna NOT NULL)
            }

            $email = $db->table('users')->where('organization_id', $t->id)->where('type', 'staff')
                ->whereNull('deleted_at')->orderBy('created_at')->value('email');
            if (! is_string($email) || preg_match('/^[^@\s]+@[^@\s]+\.[^@\s]+$/', $email) !== 1) {
                $email = 'admin@'.$this->subdomainFrom($t->slug).'.local';
            }

            $sub = $this->uniqueSubdomain($db, $operatorId, $t->subdomain, $t->slug);

            $now = now();
            $status = match ($t->saas_status) {
                'trial' => 'trial',
                'suspended' => 'suspended',
                'cancelled' => 'cancelled',
                default => 'active',
            };
            $row = [
                'id' => (string) Str::uuid(),
                'organization_id' => $operatorId,
                'tenant_organization_id' => $t->id,
                'legal_name' => $t->name,
                'country' => $t->country ?? 'PE',
                'contact_name' => $t->name,
                'contact_email' => $email,
                'subdomain' => $sub,
                'saas_plan_id' => $planId,
                'billing_cycle' => 'monthly',
                'status' => $status,
                'version' => 1,
                'created_at' => $now,
                'updated_at' => $now,
            ];
            if ($status === 'trial') {
                $row['trial_ends_at'] = $now;
            }
            if (in_array($status, ['active', 'past_due'], true)) {
                $row['activated_at'] = $now;
            }
            if ($status === 'suspended') {
                $row['suspended_at'] = $now;
            }
            if ($status === 'cancelled') {
                $row['cancelled_at'] = $now;
            }

            $db->table('tenant_accounts')->insert($row);
            $db->table('tenant_lifecycle_events')->insert([
                'organization_id' => $operatorId,
                'tenant_account_id' => $row['id'],
                'from_status' => null,
                'to_status' => $status,
                'reason' => 'Backfill de convergencia W0',
                'actor_type' => 'system',
                'created_at' => $now,
            ]);
        }
    }

    public function down(): void
    {
        // Backfill de datos: no se revierte (no se puede distinguir lo sembrado aquí).
    }

    /** Subdominio válido (3–30, empieza/termina alfanumérico) desde un texto base. */
    private function subdomainFrom(?string $base): string
    {
        $s = preg_replace('/[^a-z0-9-]/', '', strtolower((string) ($base ?? 'tenant')));
        $s = trim((string) $s, '-');
        $s = substr($s, 0, 30);
        $s = rtrim($s, '-');

        return strlen($s) < 3 ? str_pad($s, 3, '0') : $s;
    }

    /** Deriva un subdominio y evita colisión con (organization_id, subdomain). */
    private function uniqueSubdomain(\Illuminate\Database\ConnectionInterface $db, string $operatorId, ?string $preferred, ?string $slug): string
    {
        $candidate = (string) ($preferred ?? '');
        if (preg_match('/^[a-z0-9]([a-z0-9-]{1,28}[a-z0-9])$/', $candidate) !== 1) {
            $candidate = $this->subdomainFrom($slug);
        }
        $base = $candidate;
        $i = 0;
        while ($db->table('tenant_accounts')->where('organization_id', $operatorId)->where('subdomain', $candidate)->exists()) {
            $i++;
            $suffix = '-'.substr(bin2hex(random_bytes(2)), 0, 4);
            $candidate = substr($base, 0, 30 - strlen($suffix)).$suffix;
        }

        return $candidate;
    }
};
