<?php

declare(strict_types=1);

namespace App\Modules\Tenancy\Models;

use App\Shared\Database\Casts\PgTextArray;
use App\Shared\Database\Concerns\BelongsToOrganization;
use App\Shared\Database\Concerns\TracksVersionAndActor;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * Complemento SaaS (M-TEN): bloque de clientes, marca o usuario adicional, o
 * migración asistida, que la operadora vende sobre un plan. Scope por organización.
 */
class SaasAddon extends Model
{
    use BelongsToOrganization, HasUuids, TracksVersionAndActor;

    public const KINDS = ['extra_customers_block', 'extra_brand', 'extra_staff_user', 'assisted_migration', 'feature', 'other'];
    public const STATUSES = ['active', 'retired'];

    protected $table = 'saas_addons';

    protected $fillable = [
        'code', 'name', 'kind', 'feature_code', 'unit_size', 'price_minor', 'currency',
        'billing_period', 'max_quantity', 'plan_codes', 'status',
    ];

    protected $attributes = ['version' => 1, 'status' => 'active', 'currency' => 'USD'];

    protected function casts(): array
    {
        return [
            'unit_size' => 'integer',
            'price_minor' => 'integer',
            'max_quantity' => 'integer',
            'plan_codes' => PgTextArray::class,
            'version' => 'integer',
        ];
    }
}
