<?php

declare(strict_types=1);

namespace App\Modules\Monitoring\Models;

use App\Models\User;
use App\Modules\Customers\Models\Customer;
use App\Shared\Database\Concerns\BelongsToOrganization;
use App\Shared\Database\Concerns\TracksVersionAndActor;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Alerta técnica/operativa (tabla `alerts`): capacidad, sincronización, SSL, presupuestos, etc.
 * Una sola abierta por `dedupe_key` (índice único parcial). Insert idempotente vía ese dedupe.
 */
class Alert extends Model
{
    use BelongsToOrganization, HasUuids, TracksVersionAndActor;

    public const TYPES = ['capacity', 'sync_failure', 'connector_error', 'credential_error', 'not_found', 'orphan', 'ssl_expiring', 'dns_change', 'budget', 'license_overuse', 'plan_limit', 'sla', 'security', 'reveal_limit', 'margin', 'chargeback', 'other'];
    public const SEVERITIES = ['critical', 'high', 'medium', 'low'];
    public const STATUSES = ['open', 'acknowledged', 'resolved'];

    protected $table = 'alerts';
    protected $fillable = ['type', 'severity', 'source_type', 'source_id', 'customer_id', 'title', 'detail', 'dedupe_key', 'status', 'acknowledged_by', 'acknowledged_at', 'resolved_at', 'task_id'];
    protected $attributes = ['status' => 'open', 'detail' => '{}', 'version' => 1];

    protected function casts(): array
    {
        return ['detail' => 'array', 'acknowledged_at' => 'datetime', 'resolved_at' => 'datetime', 'version' => 'integer'];
    }

    public function acknowledgedBy(): BelongsTo { return $this->belongsTo(User::class, 'acknowledged_by'); }
    public function customer(): BelongsTo { return $this->belongsTo(Customer::class); }
}
