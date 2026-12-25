<?php

declare(strict_types=1);

namespace App\Modules\Domains\Models;

use App\Shared\Database\Concerns\BelongsToOrganization;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/** Tabla canónica `whois_lookups`: solo inserción (RN-DOM-017). Guarda el HMAC de la IP, nunca la IP ni datos del titular. */
class WhoisLookup extends Model
{
    use BelongsToOrganization, HasUuids;

    public const KINDS = ['availability', 'whois', 'suggestions'];

    public const RESULTS = ['available', 'registered', 'reserved', 'unsupported', 'unknown', 'rate_limited', 'captcha_required'];

    public const UPDATED_AT = null;

    protected $table = 'whois_lookups';

    protected $fillable = ['brand_id', 'wp_site_id', 'visitor_hash', 'query_kind', 'domain_name', 'tld', 'result', 'captcha_verified', 'served_from_cache', 'response_ms'];

    protected function casts(): array
    {
        return ['captcha_verified' => 'boolean', 'served_from_cache' => 'boolean', 'response_ms' => 'integer', 'created_at' => 'datetime'];
    }
}
