<?php

declare(strict_types=1);

namespace App\Modules\Domains\Models;

use App\Shared\Database\Concerns\BelongsToOrganization;
use App\Shared\Database\Concerns\TracksVersionAndActor;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Operación sobre un dominio (cambio de contactos/titular/nameservers, transferencia
 * o renovación). Máquina de estados en docs/03; la renovación va
 * `requested → sent → completed`. Idempotente por (organization_id, idempotency_key).
 */
class DomainOperation extends Model
{
    use BelongsToOrganization, HasUuids, TracksVersionAndActor;

    protected $table = 'domain_operations';

    protected $fillable = [
        'domain_id', 'type', 'status', 'requested_by_user_id', 'requested_by_contact_id',
        'payload', 'idempotency_key', 'confirmation_token_hash', 'confirmation_expires_at',
        'email_confirmed_at', 'reviewed_by', 'reviewed_at', 'sent_at', 'completed_at',
        'rejection_reason', 'one_time_link_id', 'task_id',
    ];

    protected $attributes = ['version' => 1, 'status' => 'requested', 'payload' => '{}'];

    protected function casts(): array
    {
        return [
            'payload' => 'array',
            'confirmation_expires_at' => 'datetime',
            'email_confirmed_at' => 'datetime',
            'reviewed_at' => 'datetime',
            'sent_at' => 'datetime',
            'completed_at' => 'datetime',
            'version' => 'integer',
        ];
    }

    public function domain(): BelongsTo
    {
        return $this->belongsTo(Domain::class);
    }
}
