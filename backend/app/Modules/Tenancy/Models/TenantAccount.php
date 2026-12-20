<?php

declare(strict_types=1);

namespace App\Modules\Tenancy\Models;

use App\Modules\Identity\Models\Organization;
use App\Shared\Database\Concerns\BelongsToOrganization;
use App\Shared\Database\Concerns\TracksVersionAndActor;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Cuenta de suscripción de un inquilino (M-TEN): el proveedor que usa
 * NubeConecta, con su organización propia, subdominio, plan, ciclo y estado del
 * ciclo de vida. Solo existe en la organización operadora (scope por organización).
 */
class TenantAccount extends Model
{
    use BelongsToOrganization, HasUuids, TracksVersionAndActor;

    public const STATUSES = ['trial', 'active', 'past_due', 'suspended', 'cancelled', 'closed'];
    public const BILLING_CYCLES = ['monthly', 'annual'];

    protected $table = 'tenant_accounts';

    protected $fillable = [
        'tenant_organization_id', 'legal_name', 'tax_id', 'country',
        'contact_name', 'contact_email', 'contact_phone', 'subdomain',
        'saas_plan_id', 'billing_cycle', 'status',
        'trial_ends_at', 'activated_at', 'past_due_since', 'suspended_at',
        'cancelled_at', 'closed_at', 'cancellation_reason',
        'operator_customer_id', 'operator_service_id', 'data_export_file_id', 'data_purge_after', 'data_purged_at',
        'cancel_at',
    ];

    protected $attributes = ['version' => 1, 'status' => 'trial', 'billing_cycle' => 'monthly', 'country' => 'PE'];

    protected function casts(): array
    {
        return [
            'trial_ends_at' => 'datetime',
            'activated_at' => 'datetime',
            'past_due_since' => 'datetime',
            'suspended_at' => 'datetime',
            'cancelled_at' => 'datetime',
            'closed_at' => 'datetime',
            'data_purge_after' => 'date',
            'data_purged_at' => 'datetime',
            'cancel_at' => 'datetime',
            'version' => 'integer',
        ];
    }

    public function plan(): BelongsTo
    {
        return $this->belongsTo(SaasPlan::class, 'saas_plan_id');
    }

    public function tenantOrganization(): BelongsTo
    {
        return $this->belongsTo(Organization::class, 'tenant_organization_id');
    }
}
