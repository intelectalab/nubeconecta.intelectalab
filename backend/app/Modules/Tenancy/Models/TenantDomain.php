<?php

declare(strict_types=1);

namespace App\Modules\Tenancy\Models;

use App\Shared\Database\Concerns\BelongsToOrganization;
use App\Shared\Database\Concerns\TracksVersionAndActor;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Dominio o subdominio de un inquilino (M-TEN): el subdominio de plataforma o un
 * dominio propio verificado por DNS con certificado ACME (uso pleno en F4).
 */
class TenantDomain extends Model
{
    use BelongsToOrganization, HasUuids, TracksVersionAndActor;

    public const KINDS = ['platform_subdomain', 'custom_portal', 'custom_panel', 'custom_site'];
    public const STATUSES = ['pending_dns', 'verifying', 'active', 'failed', 'removed'];
    public const SSL_STATUSES = ['pending', 'issued', 'failed'];

    /**
     * Subetiqueta del registro TXT de verificación (p. ej. `_nubeconecta-verify.panel.tu.com`).
     * Va en un nombre propio, no en el hostname, para no chocar con el CNAME del dominio
     * (por RFC un nombre con CNAME no admite otros registros; algunos DNS lo rechazan).
     */
    public const VERIFY_TXT_PREFIX = '_nubeconecta-verify.';

    /** Prefijo del VALOR del TXT: `nubeconecta-verify=<token>`. */
    public const VERIFY_TXT_VALUE_PREFIX = 'nubeconecta-verify=';

    protected $table = 'tenant_domains';

    protected $fillable = [
        'tenant_account_id', 'hostname', 'kind', 'status', 'verification_token',
        'dns_target', 'verified_at', 'last_checked_at', 'ssl_status', 'ssl_expires_at', 'failure_reason',
    ];

    protected $attributes = ['version' => 1, 'status' => 'pending_dns', 'ssl_status' => 'pending'];

    protected function casts(): array
    {
        return [
            'verified_at' => 'datetime',
            'last_checked_at' => 'datetime',
            'ssl_expires_at' => 'datetime',
            'version' => 'integer',
        ];
    }

    public function account(): BelongsTo
    {
        return $this->belongsTo(TenantAccount::class, 'tenant_account_id');
    }
}
