<?php

declare(strict_types=1);

namespace App\Modules\WebConnector\Models;

use App\Modules\Brands\Models\Brand;
use App\Shared\Database\Concerns\BelongsToOrganization;
use App\Shared\Database\Concerns\TracksVersionAndActor;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Instalación de una plantilla para una marca (tabla `site_template_installs`):
 * máquina de estados queued → provisioning → preview_ready → published (o failed /
 * cancelled). En modo manual el administrador avanza los estados; al publicar se crea
 * el sitio en `wp_sites` con su token de solo lectura. El aprovisionamiento en vivo
 * contra la red WordPress Multisite es un conector externo pendiente.
 */
class SiteTemplateInstall extends Model
{
    use BelongsToOrganization, HasUuids, TracksVersionAndActor;

    public const STATUSES = ['queued', 'provisioning', 'preview_ready', 'published', 'failed', 'cancelled'];

    /** Transiciones permitidas en modo manual (la publicación va por su propia acción). */
    public const TRANSITIONS = [
        'queued' => ['provisioning', 'cancelled'],
        'provisioning' => ['preview_ready', 'failed', 'cancelled'],
        'preview_ready' => ['provisioning', 'cancelled'],
        'failed' => ['provisioning', 'cancelled'],
        'published' => [],
        'cancelled' => [],
    ];

    protected $table = 'site_template_installs';

    protected $fillable = [
        'brand_id', 'site_template_version_id', 'wp_site_id', 'brand_theme_version_id',
        'status', 'preview_url', 'steps', 'attempts', 'error_message',
        'started_at', 'finished_at', 'published_at', 'idempotency_key',
    ];

    protected $attributes = ['version' => 1, 'status' => 'queued', 'attempts' => 0, 'steps' => '[]'];

    protected function casts(): array
    {
        return [
            'steps' => 'array',
            'attempts' => 'integer',
            'started_at' => 'immutable_datetime',
            'finished_at' => 'immutable_datetime',
            'published_at' => 'immutable_datetime',
            'version' => 'integer',
        ];
    }

    /** @return BelongsTo<SiteTemplateVersion, SiteTemplateInstall> */
    public function templateVersion(): BelongsTo
    {
        return $this->belongsTo(SiteTemplateVersion::class, 'site_template_version_id');
    }

    /** @return BelongsTo<Brand, SiteTemplateInstall> */
    public function brand(): BelongsTo
    {
        return $this->belongsTo(Brand::class);
    }
}
