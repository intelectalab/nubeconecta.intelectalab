<?php

declare(strict_types=1);

namespace App\Modules\WebConnector\Models;

use App\Shared\Database\Concerns\BelongsToOrganization;
use App\Shared\Database\Concerns\TracksVersionAndActor;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * Plantilla de sitio WordPress por segmento (tabla `site_templates`, M-WCN §15):
 * entrada de la biblioteca que el diseño publica y ventas instala para una marca.
 */
class SiteTemplate extends Model
{
    use BelongsToOrganization, HasUuids, SoftDeletes, TracksVersionAndActor;

    public const SEGMENTS = ['smb_b2b', 'cloud_vps', 'entrepreneurs', 'education', 'agency', 'enterprise'];

    public const STATUSES = ['draft', 'published', 'retired'];

    protected $table = 'site_templates';

    protected $fillable = ['code', 'name', 'segment', 'description', 'preview_file_id', 'status', 'sort_order'];

    protected $attributes = ['version' => 1, 'status' => 'draft', 'sort_order' => 0];

    protected function casts(): array
    {
        return ['sort_order' => 'integer', 'version' => 'integer'];
    }

    /** @return HasMany<SiteTemplateVersion> */
    public function versions(): HasMany
    {
        return $this->hasMany(SiteTemplateVersion::class)->orderByDesc('created_at');
    }
}
