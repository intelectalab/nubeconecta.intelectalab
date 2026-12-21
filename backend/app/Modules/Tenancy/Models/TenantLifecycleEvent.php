<?php

declare(strict_types=1);

namespace App\Modules\Tenancy\Models;

use App\Shared\Database\Concerns\BelongsToOrganization;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Auth;

/**
 * Historial de SOLO INSERCIÓN de los cambios de estado de una suscripción
 * inquilina (M-TEN). No tiene `version`, `updated_at` ni `updated_by`: nunca se
 * actualiza. Solo rellena created_by (actor) y organization_id al insertar.
 */
class TenantLifecycleEvent extends Model
{
    use BelongsToOrganization, HasUuids;

    public const UPDATED_AT = null;

    public const ACTOR_TYPES = ['system', 'staff', 'tenant'];

    protected $table = 'tenant_lifecycle_events';

    protected $fillable = [
        'tenant_account_id', 'from_status', 'to_status', 'reason', 'actor_type',
    ];

    protected static function booted(): void
    {
        static::creating(static function (self $event): void {
            $event->created_by ??= Auth::id();
        });
        // Solo inserción (RN-TEN-016): la base lo impide al rol de la app (REVOKE); aquí también el modelo.
        static::updating(static fn () => throw new \LogicException('tenant_lifecycle_events es de solo inserción.'));
        static::deleting(static fn () => throw new \LogicException('tenant_lifecycle_events es de solo inserción.'));
    }

    public function account(): BelongsTo
    {
        return $this->belongsTo(TenantAccount::class, 'tenant_account_id');
    }
}
