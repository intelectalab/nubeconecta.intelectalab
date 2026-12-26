<?php

declare(strict_types=1);

namespace App\Modules\Automation\Models;

use App\Shared\Database\Concerns\BelongsToOrganization;
use App\Shared\Database\Concerns\TracksVersionAndActor;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/** Trabajo de exportación en cola (AUT, tabla `exports`). */
class Export extends Model
{
    use BelongsToOrganization, HasUuids, TracksVersionAndActor;

    public const REPORTS = [
        'customers', 'leads', 'quotes', 'services', 'client_projects', 'resources', 'cloud_resources', 'domains',
        'mail_services', 'ssl_certificates', 'saas_instances', 'providers', 'products', 'contracts', 'orders',
        'invoices', 'payments', 'costs', 'tickets', 'tasks', 'time_entries', 'users', 'audit_events', 'setting_changes',
        'complaints', 'legal_acceptances', 'kpi_values', 'kpi_records',
    ];

    public const FORMATS = ['csv', 'xlsx', 'pdf'];

    public const STATUSES = ['queued', 'running', 'completed', 'failed', 'expired'];

    public const TRANSITIONS = [
        'queued' => ['running', 'failed'],
        'running' => ['completed', 'failed'],
        'completed' => ['expired'],
        'failed' => [],
        'expired' => [],
    ];

    protected $table = 'exports';

    // `status`, `file_id`, `expires_at` y `error` solo cambian por transición.
    protected $fillable = ['report', 'filters', 'format'];

    protected $attributes = ['version' => 1, 'status' => 'queued', 'filters' => '{}'];

    protected function casts(): array
    {
        return ['filters' => 'array', 'expires_at' => 'datetime', 'version' => 'integer'];
    }

    public function isExpired(): bool
    {
        return $this->status === 'expired'
            || ($this->status === 'completed' && $this->expires_at !== null && $this->expires_at->isPast());
    }
}
