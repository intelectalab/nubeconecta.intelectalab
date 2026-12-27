<?php

declare(strict_types=1);

namespace App\Modules\Monitoring\Models;

use App\Shared\Database\Concerns\BelongsToOrganization;
use App\Shared\Database\Concerns\TracksVersionAndActor;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * Cuenta de la herramienta de respaldos de un nodo (tabla `backup_tool_accounts`):
 * JetBackup, el backup de cPanel u otra. Guarda a qué nodo pertenece, qué
 * credencial de la Bóveda usa (`provider_account_id`), si su API está habilitada
 * (`api_enabled`) y qué sabe hacer (`capabilities`). Con `api_enabled=false` la
 * lectura y la restauración se resuelven como tarea asistida (regla 11 del kit).
 */
class BackupToolAccount extends Model
{
    use BelongsToOrganization, HasUuids, TracksVersionAndActor;

    public const TOOLS = ['jetbackup', 'cpanel_backup', 'other'];

    public const STATUSES = ['active', 'inactive'];

    /** Lo que una herramienta puede ofrecer por su API. */
    public const CAPABILITIES = ['list', 'trigger', 'restore'];

    protected $table = 'backup_tool_accounts';

    protected $fillable = [
        'hosting_node_id', 'tool', 'provider_account_id', 'api_enabled', 'capabilities', 'status', 'notes',
    ];

    protected $attributes = [
        'version' => 1, 'tool' => 'cpanel_backup', 'api_enabled' => false, 'status' => 'active', 'capabilities' => '[]',
    ];

    protected function casts(): array
    {
        return [
            'api_enabled' => 'boolean',
            'capabilities' => 'array',
            'last_synced_at' => 'immutable_datetime',
            'version' => 'integer',
        ];
    }
}
