<?php

declare(strict_types=1);

namespace App\Modules\WebConnector\Http\Resources;

use App\Modules\WebConnector\Models\SiteTemplateInstall;
use App\Modules\WebConnector\Models\SiteTemplateVersion;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Facades\URL;

/**
 * Vista de «Mi sitio» para el inquilino: su instalación + el esquema editable del
 * manifiesto + el contenido (borrador y publicado). Se construye con un array compuesto
 * ['install'=>..., 'version'=>..., 'schema'=>...] porque la versión de la plantilla vive
 * en otra organización y no se puede cargar como relación normal.
 */
final class MySiteResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        /** @var SiteTemplateInstall $install */
        $install = $this->resource['install'];
        /** @var SiteTemplateVersion|null $version */
        $version = $this->resource['version'] ?? null;
        $schema = $this->resource['schema'] ?? [];

        return [
            'id' => $install->id,
            'status' => $install->status,
            'brand' => $install->relationLoaded('brand') && $install->brand !== null
                ? ['id' => $install->brand->id, 'name' => $install->brand->name, 'domain' => $install->brand->domain]
                : null,
            'template_name' => $version?->template?->name,
            'segment' => $version?->template?->segment,
            'version_label' => $version?->version_label,
            'template_code' => $version?->template?->code,
            'template_version_id' => $install->site_template_version_id,
            'design' => (object) ($this->resource['design'] ?? []),
            // Hay una versión más nueva de esta plantilla: la empresa decide si la usa.
            'upgrade_version_id' => $this->resource['latest'] ?? null,
            'has_unpublished_changes' => $install->content_published_at !== null && (($install->content ?: []) != ($install->published_content ?: []) || $install->published_version_id !== $install->site_template_version_id),
            'schema' => $schema,
            // Las imágenes del contenido se guardan por id: dirección = base + id.
            'image_base_url' => url('/sitio/imagen').'/',
            'content' => (object) ($install->content ?: []),
            'published_content' => (object) ($install->published_content ?: []),
            'is_published' => ($install->published_content ?: []) !== [],
            'content_published_at' => $install->content_published_at?->toIso8601String(),
            // Vista previa del borrador (URL firmada, 2 h) y URL del sitio ya publicado.
            'render_preview_url' => URL::temporarySignedRoute('sitio.preview', now()->addHours(2), ['install' => $install->id]),
            'render_public_url' => $this->resource['url'] ?? url(route('sitio.publico', ['install' => $install->id], false)),
            'preview_url' => $install->preview_url,
            'published_url' => $install->published_url,
            'version' => (int) $install->version,
            'updated_at' => $install->updated_at?->toIso8601String(),
        ];
    }
}
