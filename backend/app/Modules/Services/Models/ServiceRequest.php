<?php

declare(strict_types=1);

namespace App\Modules\Services\Models;

use App\Modules\Catalog\Models\Plan;
use App\Modules\Customers\Models\Customer;
use App\Shared\Database\Concerns\BelongsToOrganization;
use App\Shared\Database\Concerns\TracksVersionAndActor;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Solicitud del cliente sobre un servicio (tabla `service_requests`): cambio de plan o cancelación. */
class ServiceRequest extends Model
{
    use BelongsToOrganization, HasUuids, TracksVersionAndActor;

    public const STATUSES = ['requested', 'pending_payment', 'scheduled', 'applying', 'needs_attention', 'completed', 'rejected', 'cancelled'];

    /** Mientras haya una así, el servicio no admite otra solicitud. */
    public const OPEN = ['requested', 'pending_payment', 'scheduled', 'applying', 'needs_attention'];

    protected $table = 'service_requests';

    protected $fillable = [];

    protected $attributes = ['version' => 1];

    protected function casts(): array
    {
        return [
            'credit_minor' => 'integer', 'charge_minor' => 'integer', 'difference_minor' => 'integer', 'new_price_minor' => 'integer', 'version' => 'integer',
            'effective_on' => 'date:Y-m-d', 'reviewed_at' => 'datetime', 'completed_at' => 'datetime',
        ];
    }

    public function service(): BelongsTo
    {
        return $this->belongsTo(Service::class);
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    public function toPlan(): BelongsTo
    {
        return $this->belongsTo(Plan::class, 'to_plan_id')->withTrashed();
    }

    public function fromPlan(): BelongsTo
    {
        return $this->belongsTo(Plan::class, 'from_plan_id')->withTrashed();
    }
}
