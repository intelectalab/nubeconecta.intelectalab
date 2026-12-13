<?php

declare(strict_types=1);

namespace App\Modules\WebConnector\Services;

use App\Modules\WebConnector\Events\SiteTemplateInstallFailed;
use App\Modules\WebConnector\Events\SiteTemplateInstallPreviewReady;
use App\Modules\WebConnector\Events\SiteTemplateInstallPublished;
use App\Modules\WebConnector\Events\SiteTemplateVersionPublished;
use App\Modules\WebConnector\Models\SiteTemplate;
use App\Modules\WebConnector\Models\SiteTemplateInstall;
use App\Modules\WebConnector\Models\SiteTemplateVersion;
use App\Modules\WebConnector\Models\WpSite;
use App\Shared\Audit\AuditLogger;
use App\Shared\Http\Problem\ProblemException;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

/**
 * Reglas de las plantillas de sitio (M-WCN §15, RN-WCN-021/022). Modo manual: los
 * estados de instalación los avanza el administrador; al publicar se crea el sitio
 * en wp_sites con su token. El aprovisionamiento en vivo contra la red WordPress
 * Multisite (web_connector.site_templates.network_url, D-39) es un conector externo.
 */
final class SiteTemplateService
{
    public function __construct(
        private readonly AuditLogger $audit,
        private readonly WpSiteService $sites,
    ) {}

    /** Publica un borrador de versión: reemplaza a la vigente anterior (una sola publicada por plantilla, RN-WCN-021). */
    public function publishVersion(SiteTemplateVersion $version): SiteTemplateVersion
    {
        if ($version->status !== 'draft') {
            throw ProblemException::validation(['status' => ['Solo se publica una versión en borrador.']]);
        }

        return DB::transaction(function () use ($version): SiteTemplateVersion {
            SiteTemplateVersion::query()
                ->where('site_template_id', $version->site_template_id)->where('status', 'published')
                ->update(['status' => 'superseded', 'updated_at' => now(), 'version' => DB::raw('version + 1')]);

            $version->forceFill(['status' => 'published', 'published_at' => now(), 'published_by' => Auth::id()])->save();
            // La plantilla pasa a publicada al tener su primera versión vigente.
            SiteTemplate::query()->whereKey($version->site_template_id)->where('status', 'draft')->update(['status' => 'published', 'updated_at' => now()]);

            $this->audit->record('site_template.version_published', 'site_template_version', $version->id, null, ['site_template_id' => $version->site_template_id]);
            SiteTemplateVersionPublished::dispatch($version->organization_id, $version->id);

            return $version;
        });
    }

    /** Crea una instalación en cola para una marca; exige una versión publicada (instalar un borrador → 422). */
    public function createInstall(string $brandId, SiteTemplateVersion $version, ?string $idempotencyKey): SiteTemplateInstall
    {
        if ($version->status !== 'published') {
            throw ProblemException::validation(['site_template_version_id' => ['Solo se instala una versión publicada de la plantilla.']]);
        }
        if ($idempotencyKey !== null) {
            $existing = SiteTemplateInstall::query()->where('brand_id', $brandId)->where('idempotency_key', $idempotencyKey)->first();
            if ($existing !== null) {
                return $existing;
            }
        }

        return DB::transaction(function () use ($brandId, $version, $idempotencyKey): SiteTemplateInstall {
            $install = new SiteTemplateInstall;
            $install->forceFill([
                'brand_id' => $brandId,
                'site_template_version_id' => $version->id,
                'status' => 'queued',
                'idempotency_key' => $idempotencyKey,
            ])->save();
            $this->audit->record('site_template_install.created', 'site_template_install', $install->id, null, $install->attributesToArray());

            return $install;
        });
    }

    /** Avanza el estado de una instalación en modo manual (sin llegar a `published`, que tiene su propia acción). */
    public function transition(SiteTemplateInstall $install, string $target, array $changes = []): SiteTemplateInstall
    {
        $allowed = SiteTemplateInstall::TRANSITIONS[$install->status] ?? [];
        if (! in_array($target, $allowed, true)) {
            throw ProblemException::validation(['status' => ["No se puede pasar de «{$install->status}» a «{$target}»."]]);
        }

        return DB::transaction(function () use ($install, $target, $changes): SiteTemplateInstall {
            $before = $install->attributesToArray();
            $patch = ['status' => $target];
            foreach (['preview_url', 'steps', 'error_message'] as $field) {
                if (array_key_exists($field, $changes)) {
                    $patch[$field] = $changes[$field];
                }
            }
            if ($target === 'provisioning') {
                $patch['started_at'] = $install->started_at ?? now();
                $patch['attempts'] = (int) $install->attempts + 1;
                $patch['error_message'] = null;
            }
            if ($target === 'preview_ready') {
                $patch['finished_at'] = now();
            }
            if (in_array($target, ['failed', 'cancelled'], true)) {
                $patch['finished_at'] = now();
            }
            $install->forceFill($patch)->save();
            $this->audit->record('site_template_install.transition', 'site_template_install', $install->id, $before, $install->refresh()->attributesToArray(), ['to' => $target]);

            match ($target) {
                'preview_ready' => SiteTemplateInstallPreviewReady::dispatch($install->organization_id, $install->id),
                'failed' => SiteTemplateInstallFailed::dispatch($install->organization_id, $install->id),
                default => null,
            };

            return $install;
        });
    }

    /** Publica el sitio instalado con el dominio de la marca: crea wp_sites + token (RN-WCN-022). */
    public function publishInstall(SiteTemplateInstall $install, string $baseUrl, string $siteName): array
    {
        if ($install->status !== 'preview_ready') {
            throw ProblemException::validation(['status' => ['Solo se publica una instalación con vista previa lista.']]);
        }
        if (! str_starts_with($baseUrl, 'https://')) {
            throw ProblemException::validation(['base_url' => ['El dominio del sitio debe ser HTTPS.']]);
        }
        $taken = WpSite::query()->withoutGlobalScope('organization')->where('base_url', $baseUrl)->exists();
        if ($taken) {
            throw ProblemException::validation(['base_url' => ['Ya existe un sitio con esa URL.']]);
        }

        return DB::transaction(function () use ($install, $baseUrl, $siteName): array {
            $site = new WpSite;
            $site->forceFill([
                'brand_id' => $install->brand_id,
                'name' => $siteName,
                'base_url' => $baseUrl,
                'kind' => 'wordpress',
            ])->save();

            $token = $this->sites->createToken($site, 'Plantilla de sitio', 'read');

            $install->forceFill([
                'status' => 'published',
                'wp_site_id' => $site->id,
                'published_at' => now(),
                'finished_at' => now(),
            ])->save();

            $this->audit->record('site_template_install.published', 'site_template_install', $install->id, null, ['wp_site_id' => $site->id], ['base_url' => $baseUrl]);
            SiteTemplateInstallPublished::dispatch($install->organization_id, $install->id, $site->id);

            return ['install' => $install, 'wp_site' => $site, 'token' => $token['plain']];
        });
    }
}
