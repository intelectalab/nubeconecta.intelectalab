<?php

declare(strict_types=1);

namespace App\Modules\Tenancy\Models;

use App\Shared\Database\Casts\PgTextArray;
use App\Shared\Database\Concerns\BelongsToOrganization;
use App\Shared\Database\Concerns\TracksVersionAndActor;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Solicitud de alta de un inquilino (M-TEN): llega de la web comercial
 * (self-signup) o la carga ventas; pasa por verificación de correo y termina
 * en aprovisionamiento. Scope por organización (vive en la operadora).
 */
class TenantSignup extends Model
{
    use BelongsToOrganization, HasUuids, TracksVersionAndActor;

    public const SOURCES = ['website', 'sales'];
    public const STATUSES = ['received', 'email_pending', 'provisioning', 'provisioned', 'rejected', 'duplicate'];
    public const CUSTOMER_COUNT_RANGES = ['lt_100', 'from_100_to_500', 'from_500_to_2000', 'gt_2000'];

    protected $table = 'tenant_signups';

    protected $fillable = [
        'source', 'contact_name', 'contact_email', 'contact_phone', 'company_name',
        'customer_count_range', 'country', 'tax_id', 'subdomain', 'saas_plan_id',
        'billing_cycle', 'extra_customer_blocks', 'status', 'email_verified_at',
        'tenant_account_id', 'rejection_reason', 'legal_document_version_ids',
        'utm', 'ip_hash', 'idempotency_key',
    ];

    protected $attributes = [
        'version' => 1, 'source' => 'website', 'status' => 'received',
        'billing_cycle' => 'monthly', 'extra_customer_blocks' => 0, 'country' => 'PE',
    ];

    protected function casts(): array
    {
        return [
            'extra_customer_blocks' => 'integer',
            'email_verified_at' => 'datetime',
            'legal_document_version_ids' => PgTextArray::class,
            'utm' => 'array',
            'version' => 'integer',
        ];
    }

    public function plan(): BelongsTo
    {
        return $this->belongsTo(SaasPlan::class, 'saas_plan_id');
    }

    public function account(): BelongsTo
    {
        return $this->belongsTo(TenantAccount::class, 'tenant_account_id');
    }
}
