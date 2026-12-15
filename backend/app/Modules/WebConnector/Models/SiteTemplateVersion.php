<?php

declare(strict_types=1);

namespace App\Modules\WebConnector\Models;

use App\Shared\Database\Concerns\BelongsToOrganization;
use App\Shared\Database\Concerns\TracksVersionAndActor;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Versión de una plantilla de sitio (tabla `site_template_versions`): manifiesto y
 * paquete del tema. Una sola versión publicada por plantilla (índice único parcial).
 */
class SiteTemplateVersion extends Model
{
    use BelongsToOrganization, HasUuids, TracksVersionAndActor;

    public const STATUSES = ['draft', 'published', 'superseded'];

    protected $table = 'site_template_versions';

    protected $fillable = ['site_template_id', 'version_label', 'manifest', 'package_file_id', 'changelog', 'status', 'published_at', 'published_by'];

    protected $attributes = ['version' => 1, 'status' => 'draft'];

    protected function casts(): array
    {
        return [
            'manifest' => 'array',
            'published_at' => 'immutable_datetime',
            'version' => 'integer',
        ];
    }

    /** @return BelongsTo<SiteTemplate, SiteTemplateVersion> */
    public function template(): BelongsTo
    {
        return $this->belongsTo(SiteTemplate::class, 'site_template_id');
    }
}
