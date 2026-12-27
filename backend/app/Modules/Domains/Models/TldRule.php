<?php

declare(strict_types=1);

namespace App\Modules\Domains\Models;

use App\Shared\Database\Concerns\BelongsToOrganization;
use App\Shared\Database\Concerns\TracksVersionAndActor;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * Reglas por extensión (TLD) que habilitan o inhabilitan las operaciones de dominio
 * del cliente y fijan los plazos de bloqueo (RN-DOM-004, RN-DOM-006, RN-DOM-009).
 * Las operaciones iniciadas desde el portal solo se habilitan para un TLD con una
 * fila aquí y `customer_operations_enabled` = true (que exige `rules_documented`).
 */
class TldRule extends Model
{
    use BelongsToOrganization, HasUuids, TracksVersionAndActor;

    protected $table = 'tld_rules';

    protected $fillable = [
        'tld', 'country', 'allows_contact_change', 'allows_owner_change', 'allows_transfer_out',
        'transfer_lock_days_after_register', 'transfer_lock_days_after_transfer', 'owner_change_lock_days',
        'requires_documents', 'rules_documented', 'customer_operations_enabled', 'notes',
        'owner_change_requirements', 'renewal_rules', 'docs_url', 'verified_at',
    ];

    protected $attributes = [
        'version' => 1,
        'allows_contact_change' => true,
        'allows_owner_change' => true,
        'allows_transfer_out' => true,
        'requires_documents' => false,
        'rules_documented' => false,
        'customer_operations_enabled' => false,
    ];

    protected function casts(): array
    {
        return [
            'allows_contact_change' => 'boolean',
            'allows_owner_change' => 'boolean',
            'allows_transfer_out' => 'boolean',
            'requires_documents' => 'boolean',
            'rules_documented' => 'boolean',
            'customer_operations_enabled' => 'boolean',
            'transfer_lock_days_after_register' => 'integer',
            'transfer_lock_days_after_transfer' => 'integer',
            'owner_change_lock_days' => 'integer',
            'verified_at' => 'datetime',
            'version' => 'integer',
        ];
    }

    /** TLD normalizado de un nombre de dominio (p. ej. "mi.tienda.pe" → "pe"). */
    public static function tldOf(string $domainName): string
    {
        $parts = explode('.', mb_strtolower(trim($domainName)));

        return (string) end($parts);
    }
}
